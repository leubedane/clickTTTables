<?php

namespace ClickTT\Plugin\Content\TtVerein\Service;

defined('_JEXEC') or die;

class ClickTT
{
    private const BASE_URL = 'https://www.mytischtennis.de';
    private const DEFAULT_SEASON = '26--27';
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    private string $association;
    private string $season;
    private string $clubNumber;
    private string $clubName;
    private string $imageUrl = 'https://ttcborussia.de/images/click/';

    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        string $verbandName = 'TTBW',
        string $vereinsNummer = '',
        string $vereinsName = '',
        ?string $id = null,
        string $season = self::DEFAULT_SEASON
    ) {
        $this->association = $this->normalizeAssociation($verbandName);
        $this->clubNumber = trim($vereinsNummer);
        $this->clubName = trim($vereinsName);
        $this->season = $this->normalizeSeason($season);
    }

    public function setImageUrl(string $url): void
    {
        $this->imageUrl = rtrim($url, '/') . '/';
    }

    public static function looksLikeSeason(string $value): bool
    {
        return (bool) preg_match('/(?:^|\D)(\d{2})(?:--|\/)(\d{2})(?:\D|$)/', $value);
    }

    public static function normalizeFilter(string $filter): string
    {
        $filter = strtolower(trim($filter));

        return match ($filter) {
            'vr', 'vorrunde', 'hinrunde', 'first' => 'vr',
            'rr', 'rueckrunde', 'rückrunde', 'second' => 'rr',
            default => 'gesamt',
        };
    }

    public function getTeamTable(string $championship, string $group, string $filter = 'gesamt'): string
    {
        $groupId = $this->extractId($group);

        if ($groupId === '') {
            return '<p>Keine Gruppen-ID angegeben.</p>';
        }

        $season = $this->seasonFrom($championship);
        $data = $this->fetchLeagueTable($groupId, $season, self::normalizeFilter($filter));

        if (!$data || empty($data['league_table']) || !is_array($data['league_table'])) {
            return '<p>Keine Tabelle gefunden.</p>';
        }

        $teamLinks = [];
        $html = '<table class="table table-bordered">';
        $html .= '<thead><tr>'
            . '<th>Rang</th>'
            . '<th>Mannschaft</th>'
            . '<th>Beg.</th>'
            . '<th>S</th>'
            . '<th>U</th>'
            . '<th>N</th>'
            . '<th>Spiele</th>'
            . '<th>+/-</th>'
            . '<th>Punkte</th>'
            . '</tr></thead><tbody>';

        foreach ($data['league_table'] as $row) {
            $rank = $this->escape((string) ($row['table_rank'] ?? ''));
            $icon = $this->riseFallIcon((string) ($row['rise_fall_state'] ?? ''));
            $teamName = $this->escape((string) ($row['team_name'] ?? ''));
            $teamId = (string) ($row['team_id'] ?? '');

            if ($teamId !== '') {
                $url = $this->buildTeamWebUrl($teamId, (string) ($row['team_name'] ?? ''), $groupId, $season, 'infos');
                $teamName = '<a href="' . $this->escape($url) . '" target="_blank" rel="noopener">' . $teamName . '</a>';
            }

            $html .= '<tr>'
                . '<td>' . $icon . $rank . '</td>'
                . '<td>' . $teamName . '</td>'
                . '<td>' . $this->escape((string) ($row['meetings_count'] ?? 0)) . '</td>'
                . '<td>' . $this->escape((string) ($row['meetings_won'] ?? 0)) . '</td>'
                . '<td>' . $this->escape((string) ($row['meetings_tie'] ?? 0)) . '</td>'
                . '<td>' . $this->escape((string) ($row['meetings_lost'] ?? 0)) . '</td>'
                . '<td>' . $this->escape((string) ($row['matches_won'] ?? 0)) . ':' . $this->escape((string) ($row['matches_lost'] ?? 0)) . '</td>'
                . '<td>' . $this->escape((string) ($row['matches_relation'] ?? '')) . '</td>'
                . '<td>' . $this->escape((string) ($row['points_won'] ?? 0)) . ':' . $this->escape((string) ($row['points_lost'] ?? 0)) . '</td>'
                . '</tr>';
        }

        $html .= '</tbody></table>';

        return $html;
    }

    public function getTimeTable(string $teamTable, string $pageState, string $championship, string $group): string
    {
        $teamId = $this->extractId($teamTable);
        if ($teamId === '') {
            $teamId = $this->resolveTeamId($teamTable, $this->seasonFrom($championship));
        }

        if ($teamId === '') {
            return '<p>Keine Team-ID angegeben.</p>';
        }

        $season = $this->seasonFrom($championship);
        $filter = self::normalizeFilter($pageState);
        $groupId = $this->resolveGroupId($group, $teamId, $season);
        $data = $this->fetchTeamSchedule($teamId, $season, $filter, $groupId);

        if (!$data) {
            return '<p>Kein Spielplan gefunden.</p>';
        }

        $meetings = $this->extractMeetings($data['meetings_excerpt']['meetings'] ?? $data['meetings_excerpt'] ?? $data['meetings'] ?? []);
        if (!$meetings) {
            return '<p>Keine Spiele gefunden.</p>';
        }

        usort($meetings, fn(array $a, array $b): int => strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? '')));

        $html = '<table class="table table-bordered">';
        $html .= '<thead><tr><th>Datum</th><th>Uhrzeit</th><th>Heim</th><th>Gast</th><th>Spiele</th></tr></thead><tbody>';

        foreach ($meetings as $meeting) {
            if ($this->isBye($meeting)) {
                continue;
            }

            $result = '';
            if (($meeting['state'] ?? '') === 'done') {
                $result = $this->escape((string) ($meeting['matches_won'] ?? '')) . ':' . $this->escape((string) ($meeting['matches_lost'] ?? ''));
            }

            $html .= '<tr>'
                . '<td>' . $this->escape($this->formatDate((string) ($meeting['date'] ?? ''))) . '</td>'
                . '<td>' . $this->escape($this->formatTime((string) ($meeting['date'] ?? ''))) . '</td>'
                . '<td>' . $this->escape((string) ($meeting['team_home'] ?? '')) . '</td>'
                . '<td>' . $this->escape((string) ($meeting['team_away'] ?? '')) . '</td>'
                . '<td>' . $result . '</td>'
                . '</tr>';
        }

        $html .= '</tbody></table>';

        return $html;
    }

    public function getFormation(string $teamTable, string $pageState, string $championship, string $group): string
    {
        $teamId = $this->extractId($teamTable);
        if ($teamId === '') {
            $teamId = $this->resolveTeamId($teamTable, $this->seasonFrom($championship));
        }

        if ($teamId === '') {
            return '<p>Keine Team-ID angegeben.</p>';
        }

        $season = $this->seasonFrom($championship);
        $filter = self::normalizeFilter($pageState);
        $groupId = $this->resolveGroupId($group, $teamId, $season);
        if ($groupId === '') {
            return '<p>Keine Gruppen-ID angegeben.</p>';
        }
        $data = $this->fetchTeamBalances($teamId, $season, $filter, $groupId);

        if (!$data || empty($data['balancesheet'])) {
            return '<p>Keine Aufstellung gefunden.</p>';
        }

        $sheet = $data['balancesheet'][0] ?? $data['balancesheet'];
        if (!is_array($sheet)) {
            return '<p>Keine Aufstellung gefunden.</p>';
        }

        $html = '';
        $players = $sheet['single_player_statistics'] ?? [];
        if (is_array($players) && $players) {
            usort($players, function (array $a, array $b): int {
                $teamCompare = ((int) ($a['team_number'] ?? 1)) <=> ((int) ($b['team_number'] ?? 1));
                if ($teamCompare !== 0) {
                    return $teamCompare;
                }

                return ((int) ($a['player_rank'] ?? 0)) <=> ((int) ($b['player_rank'] ?? 0));
            });

            $html .= '<table class="table table-bordered">';
            $html .= '<thead><tr><th>Pos.</th><th>Spieler</th><th>Einzel</th><th>Einsätze</th></tr></thead><tbody>';

            foreach ($players as $player) {
                $name = trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
                $html .= '<tr>'
                    . '<td>' . $this->escape((string) ($player['player_rank'] ?? '')) . '</td>'
                    . '<td>' . $this->escape($name) . '</td>'
                    . '<td>' . $this->escape((string) ($player['points_won'] ?? 0)) . ':' . $this->escape((string) ($player['points_lost'] ?? 0)) . '</td>'
                    . '<td>' . $this->escape((string) ($player['meeting_count'] ?? 0)) . '</td>'
                    . '</tr>';
            }

            $html .= '</tbody></table>';
        }

        $doubles = $sheet['double_player_statistics'] ?? [];
        if (is_array($doubles) && $doubles) {
            $html .= '<table class="table table-bordered">';
            $html .= '<thead><tr><th>Doppel</th><th>Bilanz</th><th>Einsätze</th></tr></thead><tbody>';

            foreach ($doubles as $double) {
                $player1 = trim((string) ($double['firstname_player_1'] ?? '') . ' ' . (string) ($double['lastname_player_1'] ?? ''));
                $player2 = trim((string) ($double['firstname_player_2'] ?? '') . ' ' . (string) ($double['lastname_player_2'] ?? ''));
                $html .= '<tr>'
                    . '<td>' . $this->escape($player1 . ' / ' . $player2) . '</td>'
                    . '<td>' . $this->escape((string) ($double['points_won'] ?? 0)) . ':' . $this->escape((string) ($double['points_lost'] ?? 0)) . '</td>'
                    . '<td>' . $this->escape((string) ($double['meeting_count'] ?? 0)) . '</td>'
                    . '</tr>';
            }

            $html .= '</tbody></table>';
        }

        return $html !== '' ? $html : '<p>Keine Aufstellung gefunden.</p>';
    }

    public function getNextMatches(string $clubId = '', ?string $season = null): string
    {
        [$clubNumber, $teams] = $this->resolveClubTeams($clubId, $season);
        if ($clubNumber === '' || !$teams) {
            return 'Keine Spiele gefunden.';
        }

        $meetings = $this->collectUpcomingMatches($clubNumber, $teams, $season);
        if (!$meetings) {
            return 'Keine Spiele gefunden.';
        }

        $html = '<table class="table-sm table-bordered" style="text-align:center; width:100%;">';
        $html .= '<thead><tr><th>Datum</th><th>Uhrzeit</th><th>Heim</th><th>Gast</th></tr></thead><tbody>';
        $counter = 0;

        foreach ($meetings as $meeting) {
            if ($counter >= 15) {
                break;
            }

            $home = $this->formatTeamName((string) ($meeting['team_home'] ?? ''), (string) ($meeting['team_home_id'] ?? ''), $teams);
            $away = $this->formatTeamName((string) ($meeting['team_away'] ?? ''), (string) ($meeting['team_away_id'] ?? ''), $teams);

            $html .= '<tr>'
                . '<td>' . $this->escape($this->formatDate((string) ($meeting['date'] ?? ''))) . '</td>'
                . '<td>' . $this->escape($this->formatTime((string) ($meeting['date'] ?? ''))) . '</td>'
                . '<td>' . $this->escape($home) . '</td>'
                . '<td>' . $this->escape($away) . '</td>'
                . '</tr>';
            $counter++;
        }

        $html .= '</tbody></table>';

        return $html;
    }

    public function getNextHomeMatches(string $clubId = '', ?string $season = null): string
    {
        [$clubNumber, $teams] = $this->resolveClubTeams($clubId, $season);
        if ($clubNumber === '' || !$teams) {
            return 'Aktuell keine Heimspiele';
        }

        $meetings = $this->collectUpcomingMatches($clubNumber, $teams, $season);
        $result = '';

        foreach ($meetings as $meeting) {
            if ((string) ($meeting['team_home_club_id'] ?? '') !== $clubNumber) {
                continue;
            }

            $home = $this->formatTeamName((string) ($meeting['team_home'] ?? ''), (string) ($meeting['team_home_id'] ?? ''), $teams);
            $result .= "<p style='text-align:center;'> <span style='text-decoration: underline;'>"
                . $this->escape($this->formatDate((string) ($meeting['date'] ?? '')))
                . ', ' . $this->escape($this->formatTime((string) ($meeting['date'] ?? ''))) . ' Uhr:</span></p>';
            $result .= "<p style='text-align:center;'><strong>" . $this->escape($home) . '</strong>'
                . ' - ' . $this->escape((string) ($meeting['team_away'] ?? '')) . '</p>';
        }

        return $result !== '' ? $result : 'Aktuell keine Heimspiele';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getClubTeams(string $season = ''): array
    {
        if ($this->clubNumber === '') {
            return [];
        }

        return $this->fetchClubTeams($this->clubNumber, $this->seasonFrom($season));
    }

    /**
     * @return array{0: string, 1: array<int, array<string, mixed>>}
     */
    private function resolveClubTeams(string $clubId, ?string $season = null): array
    {
        $season = $season !== null && $season !== '' ? $this->seasonFrom($season) : $this->season;
        $candidates = [];

        if (trim($clubId) !== '') {
            $candidates[] = trim($clubId);
        }
        if ($this->clubNumber !== '' && !in_array($this->clubNumber, $candidates, true)) {
            $candidates[] = $this->clubNumber;
        }

        foreach ($candidates as $candidate) {
            $teams = $this->fetchClubTeams($candidate, $season);
            if ($teams) {
                return [$candidate, $teams];
            }
        }

        return ['', []];
    }

    /**
     * @param array<int, array<string, mixed>> $teams
     * @return array<int, array<string, mixed>>
     */
    private function collectUpcomingMatches(string $clubNumber, array $teams, ?string $season = null): array
    {
        $season = $season !== null && $season !== '' ? $this->seasonFrom($season) : $this->season;
        $today = date('Y-m-d');
        $meetings = [];
        $seenTeamGroups = [];
        $seenMeetingIds = [];

        foreach ($teams as $team) {
            $teamId = (string) ($team['team_id'] ?? '');
            if ($teamId === '') {
                continue;
            }
            $teamGroupId = (string) ($team['group_id'] ?? '');
            $teamGroupKey = $teamId . ':' . $teamGroupId;
            if (isset($seenTeamGroups[$teamGroupKey])) {
                continue;
            }
            $seenTeamGroups[$teamGroupKey] = true;

            $data = $this->fetchTeamSchedule($teamId, $season, 'gesamt', $teamGroupId);
            if (!$data) {
                continue;
            }

            $teamMeetings = $this->extractMeetings($data['meetings_excerpt']['meetings'] ?? $data['meetings_excerpt'] ?? $data['meetings'] ?? []);
            foreach ($teamMeetings as $meeting) {
                $meetingId = (string) ($meeting['meeting_id'] ?? '');
                if ($meetingId !== '' && isset($seenMeetingIds[$meetingId])) {
                    continue;
                }

                $date = (string) ($meeting['date'] ?? '');
                if ($date === '' || substr($date, 0, 10) < $today) {
                    continue;
                }
                if (($meeting['state'] ?? '') === 'done' || $this->isBye($meeting)) {
                    continue;
                }

                $isOwn = (string) ($meeting['team_home_club_id'] ?? '') === $clubNumber
                    || (string) ($meeting['team_away_club_id'] ?? '') === $clubNumber
                    || in_array((string) ($meeting['team_home_id'] ?? ''), array_column($teams, 'team_id'), true)
                    || in_array((string) ($meeting['team_away_id'] ?? ''), array_column($teams, 'team_id'), true);

                if (!$isOwn) {
                    continue;
                }

                if ($meetingId !== '') {
                    $seenMeetingIds[$meetingId] = true;
                }
                $meetings[] = $meeting;
            }
        }

        usort($meetings, fn(array $a, array $b): int => strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? '')));

        return $meetings;
    }

    /**
     * @param array<int, array<string, mixed>> $teams
     */
    private function formatTeamName(string $name, string $teamId, array $teams): string
    {
        if ($this->clubName === '' || stripos($name, $this->clubName) !== 0) {
            return $name;
        }

        $suffix = trim(substr($name, strlen($this->clubName)));
        $label = '';
        foreach ($teams as $team) {
            if ((string) ($team['team_id'] ?? '') === $teamId) {
                $label = $this->categoryLabel($team);
                break;
            }
        }

        if ($label === '') {
            $label = 'Herren';
        }

        return $suffix !== '' ? $label . ' ' . $suffix : $label;
    }

    /**
     * @param array<string, mixed> $team
     */
    private function categoryLabel(array $team): string
    {
        $name = (string) ($team['team_name'] ?? '');
        $contest = (string) ($team['contest_type'] ?? '');

        if (stripos($contest, 'J 19') !== false || stripos($name, 'Jugend 19') !== false) {
            return 'Jugend';
        }
        if (stripos($contest, 'J 15') !== false || stripos($name, 'Jugend 15') !== false) {
            return 'Schüler';
        }
        if (stripos($name, 'Damen') !== false) {
            return 'Damen';
        }
        if (stripos($name, 'Herren') !== false || stripos($name, 'Erwachsene') !== false) {
            return 'Herren';
        }

        return $name;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchLeagueTable(string $groupId, string $season, string $filter): ?array
    {
        $path = $this->buildLeaguePath($season, $groupId, 'tabelle', $filter);
        $route = 'routes/click-tt+/$association+/$season+/$type+/$groupname.gruppe.$urlid+/tabelle.$filter';

        return $this->fetchData($path, $route);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchTeamSchedule(string $teamId, string $season, string $filter, string $groupId = ''): ?array
    {
        $path = $this->buildTeamPath($season, $groupId, $teamId, 'spielplan', $filter);
        $route = 'routes/click-tt+/$association+/$season+/$type+/($groupname).gruppe.$urlid_.mannschaft.$teamid.$teamname+/spielplan.$filter';

        return $this->fetchData($path, $route);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchTeamBalances(string $teamId, string $season, string $filter, string $groupId = ''): ?array
    {
        $path = $this->buildTeamPath($season, $groupId, $teamId, 'spielerbilanzen', $filter);
        $route = 'routes/click-tt+/$association+/$season+/$type+/($groupname).gruppe.$urlid_.mannschaft.$teamid.$teamname+/spielerbilanzen.$filter';

        return $this->fetchData($path, $route);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchClubTeams(string $clubNumber, string $season): array
    {
        $key = 'club:' . $clubNumber . ':' . $season;
        if (array_key_exists($key, $this->cache)) {
            return is_array($this->cache[$key]) ? $this->cache[$key] : [];
        }

        $path = '/click-tt/' . rawurlencode($this->association) . '/' . $season . '/verein/'
            . rawurlencode($clubNumber) . '/' . rawurlencode($this->clubName !== '' ? $this->clubName : 'verein')
            . '/mannschaften';
        $route = 'routes/click-tt+/$association+/$season+/verein.$clubid.$clubname+/mannschaften';
        $data = $this->fetchData($path, $route);
        $teams = $data['teams_list']['club_teams'] ?? [];

        if (!is_array($teams)) {
            $teams = [];
        }

        $seasonSlash = str_replace('--', '/', $season);
        $teams = array_values(array_filter($teams, function ($team) use ($seasonSlash): bool {
            if (!is_array($team)) {
                return false;
            }

            $teamSeason = (string) ($team['season'] ?? '');
            if ($teamSeason !== '' && $teamSeason !== $seasonSlash) {
                return false;
            }

            $org = (string) ($team['team_organisation_short'] ?? '');
            return $org === '' || $org === $this->association;
        }));

        $this->cache[$key] = $teams;

        return $teams;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchData(string $path, string $route): ?array
    {
        $key = $path . '|' . $route;
        if (array_key_exists($key, $this->cache)) {
            return is_array($this->cache[$key]) ? $this->cache[$key] : null;
        }

        $url = self::BASE_URL . $path . '?_data=' . rawurlencode($route);
        $raw = $this->httpGet($url);
        $result = null;

        if ($raw !== null) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $result = isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : $decoded;
            }
        }

        $this->cache[$key] = $result;

        return $result;
    }

    private function httpGet(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json,text/html;q=0.9,*/*;q=0.8',
                    'Accept-Language: de-DE,de;q=0.9',
                ],
            ]);

            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!is_string($response) || $status >= 400) {
                return null;
            }

            return $response;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 20,
                'header' => "Accept: application/json,text/html;q=0.9,*/*;q=0.8\r\n"
                    . "Accept-Language: de-DE,de;q=0.9\r\n"
                    . 'User-Agent: ' . self::USER_AGENT . "\r\n",
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        return $response === false ? null : $response;
    }

    private function buildLeaguePath(string $season, string $groupId, string $tab, string $filter): string
    {
        return '/click-tt/' . rawurlencode($this->association) . '/' . $season . '/ligen/liga/gruppe/'
            . rawurlencode($groupId) . '/' . $tab . '/' . $filter;
    }

    private function buildTeamPath(string $season, string $groupId, string $teamId, string $tab, string $filter): string
    {
        return '/click-tt/' . rawurlencode($this->association) . '/' . $season . '/ligen/liga/gruppe/'
            . rawurlencode($groupId !== '' ? $groupId : '0') . '/mannschaft/'
            . rawurlencode($teamId) . '/team/' . $tab . '/' . $filter;
    }

    private function buildTeamWebUrl(string $teamId, string $teamName, string $groupId, string $season, string $tab): string
    {
        $slug = preg_replace('/[^A-Za-z0-9._-]+/', '_', $teamName) ?: 'team';

        return self::BASE_URL . '/click-tt/' . rawurlencode($this->association) . '/' . $season
            . '/ligen/liga/gruppe/' . rawurlencode($groupId) . '/mannschaft/'
            . rawurlencode($teamId) . '/' . rawurlencode($slug) . '/' . $tab;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractMeetings(mixed $meetings): array
    {
        $result = [];

        if (!is_array($meetings)) {
            return $result;
        }

        foreach ($meetings as $value) {
            if (!is_array($value)) {
                continue;
            }

            if (isset($value['meeting_id']) || (isset($value['team_home']) && isset($value['team_away']))) {
                $result[] = $value;
                continue;
            }

            $result = array_merge($result, $this->extractMeetings($value));
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $meeting
     */
    private function isBye(array $meeting): bool
    {
        $home = strtolower((string) ($meeting['team_home'] ?? ''));
        $away = strtolower((string) ($meeting['team_away'] ?? ''));

        return str_contains($home, 'spielfrei') || str_contains($away, 'spielfrei');
    }

    private function resolveGroupId(string $groupId, string $teamId, string $season): string
    {
        $id = $this->extractId($groupId);
        if ($id !== '') {
            return $id;
        }

        foreach ($this->fetchClubTeams($this->clubNumber, $season) as $team) {
            if ((string) ($team['team_id'] ?? '') === $teamId && (string) ($team['group_id'] ?? '') !== '') {
                return (string) $team['group_id'];
            }
        }

        return '';
    }

    private function resolveTeamId(string $value, string $season): string
    {
        $id = $this->extractId($value);
        if ($id !== '') {
            return $id;
        }

        if (trim($value) === '') {
            return '';
        }

        foreach ($this->fetchClubTeams($this->clubNumber, $season) as $team) {
            $teamName = (string) ($team['team_name'] ?? '');
            if ($teamName !== '' && (strcasecmp($teamName, trim($value)) === 0 || stripos($teamName, trim($value)) !== false)) {
                return (string) ($team['team_id'] ?? '');
            }
        }

        return '';
    }

    private function extractId(string $value): string
    {
        if (preg_match('/\d+/', $value, $match) === 1) {
            return $match[0];
        }

        return '';
    }

    private function seasonFrom(string $value): string
    {
        if (preg_match('/(\d{2})(?:--|\/)(\d{2})/', $value, $match) === 1) {
            return $match[1] . '--' . $match[2];
        }

        return $this->season;
    }

    private function normalizeSeason(string $season): string
    {
        $season = trim($season);
        if ($season === '') {
            return self::DEFAULT_SEASON;
        }

        if (preg_match('/^(\d{2})--(\d{2})$/', $season, $match) === 1) {
            return $season;
        }

        if (preg_match('/(\d{2})[\/-](\d{2})/', $season, $match) === 1) {
            return $match[1] . '--' . $match[2];
        }

        if (preg_match('/^(\d{4})$/', $season, $match) === 1) {
            $start = (int) $match[1];

            return substr((string) $start, -2) . '--' . substr((string) ($start + 1), -2);
        }

        return $season;
    }

    private function normalizeAssociation(string $association): string
    {
        $association = trim($association);

        return match ($association) {
            '1', 'TTBW' => 'TTBW',
            '2', 'BaTTV', 'TTBVW' => 'BaTTV',
            default => $association !== '' ? $association : 'TTBW',
        };
    }

    private function riseFallIcon(string $state): string
    {
        if ($this->imageUrl === '') {
            return '';
        }

        $file = match ($state) {
            'rise', 'riseRelegation' => 'up.png',
            'fall', 'fallRelegation' => 'down.png',
            default => '',
        };

        if ($file === '') {
            return '';
        }

        return '<img src="' . $this->escape($this->imageUrl . $file)
            . '" alt="" width="11" height="11" style="width:11px;height:11px;vertical-align:middle;" /> ';
    }

    private function formatDate(string $isoDate): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $isoDate, $match) === 1) {
            return $match[3] . '.' . $match[2] . '.' . $match[1];
        }

        return $isoDate;
    }

    private function formatTime(string $isoDate): string
    {
        if (preg_match('/T(\d{2}:\d{2})/', $isoDate, $match) === 1) {
            return $match[1];
        }

        return '';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
