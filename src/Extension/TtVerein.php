<?php

namespace ClickTT\Plugin\Content\TtVerein\Extension;

defined('_JEXEC') or die;

use ClickTT\Plugin\Content\TtVerein\Service\ClickTT;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

class TtVerein extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepare' => 'onContentPrepare',
        ];
    }

    public function onContentPrepare(ContentPrepareEvent $event): void
    {
        $item = $event->getItem();

        if (!is_object($item) || !isset($item->text) || !is_string($item->text) || $item->text === '') {
            return;
        }

        $patterns = [
            'table' => '/{ttverein_table[^}]*}/',
            'formation' => '/{ttverein_formation[^}]*}/',
            'timeTable' => '/{ttverein_timeTable[^}]*}/',
            'matchNext' => '/{ttverein_matchNext[^}]*}/',
            'matchHomeNext' => '/{ttverein_matchHomeNext[^}]*}/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $item->text)) {
                break;
            }
        }

        $text = $item->text;

        $text = preg_replace_callback(
            $patterns['table'],
            fn(array $matches): string => $this->renderTable($matches[0]),
            $text
        );

        $text = preg_replace_callback(
            $patterns['formation'],
            fn(array $matches): string => $this->renderFormation($matches[0]),
            $text
        );

        $text = preg_replace_callback(
            $patterns['timeTable'],
            fn(array $matches): string => $this->renderTimeTable($matches[0]),
            $text
        );

        $text = preg_replace_callback(
            $patterns['matchNext'],
            fn(array $matches): string => $this->renderNextMatches($matches[0], false),
            $text
        );

        $text = preg_replace_callback(
            $patterns['matchHomeNext'],
            fn(array $matches): string => $this->renderNextMatches($matches[0], true),
            $text
        );

        $item->text = $text;
    }

    private function renderTable(string $shortcode): string
    {
        $group = $this->getParameter('group', $shortcode);
        if ($group === '') {
            $group = (string) $this->params->get('group', '');
        }

        if ($group === '') {
            return '<p>Keine Gruppen-ID konfiguriert.</p>';
        }

        $clickTT = $this->createClickTT($shortcode);
        $championship = $this->getParameter('champ', $shortcode);
        if ($championship === '') {
            $championship = (string) $this->params->get('champ', '');
        }

        $filter = $this->getParameter('filter', $shortcode);
        $filter = $filter !== '' ? $filter : 'gesamt';

        return $clickTT->getTeamTable($championship, $group, $filter);
    }

    private function renderFormation(string $shortcode): string
    {
        $teamId = $this->getParameter('id', $shortcode);
        if ($teamId === '') {
            $teamId = (string) $this->params->get('TeamId', '');
        }

        if ($teamId === '') {
            return '<p>Keine Team-ID konfiguriert.</p>';
        }

        $filter = $this->resolveFilter($shortcode);
        $clickTT = $this->createClickTT($shortcode);
        $championship = $this->getParameter('champ', $shortcode);
        if ($championship === '') {
            $championship = (string) $this->params->get('champ', '');
        }
        $group = $this->getParameter('group', $shortcode);
        if ($group === '') {
            $group = (string) $this->params->get('group', '');
        }

        return $clickTT->getFormation($teamId, $filter, $championship, $group);
    }

    private function renderTimeTable(string $shortcode): string
    {
        $teamId = $this->getParameter('id', $shortcode);
        if ($teamId === '') {
            $teamId = (string) $this->params->get('TeamId', '');
        }

        if ($teamId === '') {
            return '<p>Keine Team-ID konfiguriert.</p>';
        }

        $filter = $this->resolveFilter($shortcode);
        $clickTT = $this->createClickTT($shortcode);
        $championship = $this->getParameter('champ', $shortcode);
        if ($championship === '') {
            $championship = (string) $this->params->get('champ', '');
        }
        $group = $this->getParameter('group', $shortcode);
        if ($group === '') {
            $group = (string) $this->params->get('group', '');
        }

        return $clickTT->getTimeTable($teamId, $filter, $championship, $group);
    }

    private function renderNextMatches(string $shortcode, bool $homeOnly): string
    {
        $club = $this->getParameter('club', $shortcode);
        if ($club === '') {
            $club = (string) $this->params->get('VereinsNummer', '');
        }

        $season = $this->getParameter('season', $shortcode);
        $clickTT = $this->createClickTT($shortcode);

        if ($homeOnly) {
            return $clickTT->getNextHomeMatches($club, $season !== '' ? $season : null);
        }

        return $clickTT->getNextMatches($club, $season !== '' ? $season : null);
    }

    private function createClickTT(string $shortcode): ClickTT
    {
        $verband = $this->params->get('Verband', 'TTBW');
        $verband = $this->getParameter('association', $shortcode) ?: (string) $verband;

        $clubNumber = (string) $this->params->get('VereinsNummer', '');
        $clubName = (string) $this->params->get('VereinsName', '');

        $season = $this->getParameter('season', $shortcode);
        if ($season === '') {
            $champ = $this->getParameter('champ', $shortcode);
            if ($champ !== '' && ClickTT::looksLikeSeason($champ)) {
                $season = $champ;
            }
        }
        if ($season === '') {
            $season = (string) $this->params->get('Saison', '');
        }
        if ($season === '') {
            $champ = (string) $this->params->get('champ', '');
            if (ClickTT::looksLikeSeason($champ)) {
                $season = $champ;
            }
        }

        return new ClickTT($verband, $clubNumber, $clubName, null, $season);
    }

    private function resolveFilter(string $shortcode): string
    {
        $filter = $this->getParameter('filter', $shortcode);
        if ($filter === '') {
            $filter = $this->getParameter('round', $shortcode);
        }
        if ($filter === '') {
            $filter = $this->getParameter('runde', $shortcode);
        }
        if ($filter === '') {
            $filter = (string) $this->params->get('Runde', 'vorrunde');
        }

        return ClickTT::normalizeFilter($filter);
    }

    private function getParameter(string $parameterName, string $word): string
    {
        $regex = '/' . preg_quote($parameterName, '/') . '\s*=\s*["\']([^"\']*)["\']/i';

        if (preg_match($regex, $word, $param) !== 1) {
            return '';
        }

        return trim($param[1]);
    }
}
