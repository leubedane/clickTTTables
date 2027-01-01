# TT Verein – Joomla Content Plugin

Joomla 6 content plugin for embedding league tables, team schedules, line-ups/individual records and upcoming matches from [myTischtennis.de](https://www.mytischtennis.de/click-tt) (formerly click-TT) into Joomla articles.

The old click-tt WebObjects pages are no longer used. The plugin fetches the JSON data used by the new myTischtennis.de site.

## Requirements

- Joomla 6.x (tested with Joomla 6.2 / PHP 8.4, PHP 8.3+ required by Joomla 6)
- Outbound HTTPS access from the Joomla server to `www.mytischtennis.de`
- `curl` PHP extension recommended (`file_get_contents` fallback is included)

## Installation

1. Download the installable plugin zip `plg_content_tt_verein-<version>.zip` from the **Releases** section of this repository.
   - Use the named `plg_content_tt_verein-*.zip` release asset.
   - Do **not** use the zip downloaded from GitHub Actions artifacts — GitHub wraps artifacts in an extra zip, which Joomla cannot install.
2. In Joomla, go to **System → Install → Extensions** and upload the zip under **Upload Package File**.
3. Enable the plugin under **System → Plugins → Content - TT_Verein**.
4. Configure the plugin options.

## Plugin configuration

| Option | Example | Description |
| --- | --- | --- |
| **Vereinsname** | `TTC Borussia Grißheim` | Club name as shown on myTischtennis.de. Used for labels and resolving the club. |
| **Vereinsnummer** | `2062035` | myTischtennis club ID (not the old click-tt club number). |
| **Saison** | `26--27` | Season in myTischtennis format. `26/27`, `2026/27` and `2026` are normalized automatically. |
| **Verband** | `TTBW` | Association short code (`TTBW`, `BaTTV`, `HaTTV`, `TTVWH`, `WTTV`, `BTTV`). |
| **Runde** | `vorrunde` | Default filter for `{ttverein_formation}` and `{ttverein_timeTable}`: `vorrunde` (`vr`), `rueckrunde` (`rr`) or `gesamt`. |
| **Standard-Gruppen-ID** | `527800` | Fallback group ID for shortcodes without `group="..."`. |
| **Standard-Team-ID** | `3094991` | Fallback team ID for shortcodes without `id="..."`. |
| **Championship (Alt)** | _(empty)_ | Legacy compatibility field; if it contains a season like `26/27`, it is used as season fallback. |

### Finding the IDs

Example myTischtennis URL:

```text
https://www.mytischtennis.de/click-tt/TTBW/26--27/ligen/Bezirksliga_Gr._2/gruppe/527800/mannschaft/3094991/TTC_Borussia_Grißheim/spielerbilanzen/gesamt
```

- Association: `TTBW`
- Season: `26--27`
- Group ID: `527800` (the number after `/gruppe/`)
- Team ID: `3094991` (the number after `/mannschaft/`)
- Club ID: `2062035` (from the club page URL `/verein/2062035/...`)

## Shortcodes

Shortcodes are written into any Joomla article. They are rendered by the content plugin; all shortcodes are replaced in the article text.

### League table

```text
{ttverein_table group="527800"}
```

Displays the full league table with rank, team, meetings (Beg., S, U, N), match results (Spiele, +/-) and points.

Optional attributes:

| Attribute | Default | Description |
| --- | --- | --- |
| `group` | Standard-Gruppen-ID | myTischtennis group ID. |
| `season` | Saison | Season, e.g. `26--27`. |
| `filter` | `gesamt` | `gesamt`, `vr` (Vorrunde) or `rr` (Rückrunde). |
| `association` | Verband | Association short code. |
| `champ` | — | Legacy season fallback. |

Examples:

```text
{ttverein_table group="527800" season="26--27"}
{ttverein_table group="527800" filter="rr"}
```

### Team line-up / individual and doubles records

```text
{ttverein_formation id="3094991" group="527800" filter="gesamt"}
```

Displays the team's individual player records (position, player, singles record, appearances) and doubles records from the myTischtennis `spielerbilanzen` page.

Optional attributes:

| Attribute | Default | Description |
| --- | --- | --- |
| `id` | Standard-Team-ID | myTischtennis team ID. |
| `group` | Standard-Gruppen-ID | Group ID (required to resolve the team's group; can be omitted if the team ID is unique in the club). |
| `filter` | Runde option | `gesamt`, `vr` or `rr`; also accepts `vorrunde` / `rueckrunde`. |
| `season` | Saison | Season, e.g. `26--27`. |

### Team schedule

```text
{ttverein_timeTable id="3094991" group="527800" filter="gesamt"}
```

Displays all matches of one team with date, time, home team, away team and result.

Optional attributes: `id`, `group`, `filter`, `season` as above.

### Next matches of the club

```text
{ttverein_matchNext}
```

Displays the next upcoming matches (up to 15) across all teams of the club for the selected season as a table with date, time, home and away team.

Optional attributes:

| Attribute | Default | Description |
| --- | --- | --- |
| `club` | Vereinsnummer | myTischtennis club ID. |
| `season` | Saison | Season, e.g. `26--27`. |

### Next home matches of the club

```text
{ttverein_matchHomeNext}
```

Displays the upcoming home matches of the club as centered paragraphs with date, time and pairing.

Optional attributes: `club`, `season` as above.

### Full article example

```text
<h2>Tabelle</h2>
{ttverein_table group="527800"}

<h2>Spielplan</h2>
{ttverein_timeTable id="3094991" group="527800" filter="gesamt"}

<h2>Aufstellung / Bilanzen</h2>
{ttverein_formation id="3094991" group="527800" filter="gesamt"}

<h2>Nächste Spiele</h2>
{ttverein_matchNext}

<h2>Nächste Heimspiele</h2>
{ttverein_matchHomeNext}
```

Tables use the classes `table table-bordered` / `table-sm table-bordered`, so they inherit Bootstrap styling from the Joomla template. The legacy stylesheet remains in `css/tt_verein.css`; it is not loaded automatically.

## Local testing with Docker Compose

A ready-to-use Joomla 6.2 environment is included in `compose.yaml`.

What it does:

- `package` builds `plg_content_tt_verein.zip` from this repository into a shared volume.
- `database` starts MariaDB.
- `joomla` starts `joomla:6.2-apache`, performs an automatic Joomla installation and automatically installs the plugin zip.

Start the environment:

```bash
docker compose up -d
docker compose logs -f joomla
```

Open the backend:

- URL: <http://localhost:8080/administrator>
- Username: `admin`
- Password: `ChangeMeNow123!`

The plugin is installed but Joomla leaves new content plugins disabled. Enable it under **System → Plugins → Content - TT_Verein**, then create a test article containing the example shortcodes above.

Note: the credentials and database password in `compose.yaml` are for local testing only.

Stop and reset the test environment:

```bash
docker compose down -v
```

## Packaging and GitHub Releases

The workflow `.github/workflows/package-plugin.yml` packages the plugin automatically:

- On pushes to `master`, manual runs (`workflow_dispatch`) and tags `v*`, it builds `dist/plg_content_tt_verein-<version>.zip`.
- It verifies that `tt_verein.xml` is at the zip root and that `services/provider.php`, `src/Extension/TtVerein.php` and `src/Service/ClickTT.php` are included.
- For tags matching `v*`, the zip is attached to a GitHub Release as the installable download.

## Repository structure

```text
tt_verein.xml                      Joomla plugin manifest and configuration
services/provider.php              Joomla DI service provider
src/Extension/TtVerein.php         Content plugin event handler / shortcode rendering
src/Service/ClickTT.php            myTischtennis.de JSON client and HTML rendering
css/tt_verein.css                  Legacy stylesheet (not auto-loaded)
compose.yaml                       Local Joomla 6.2 test environment
docker/package.php                 Builds the installable plugin zip for Docker
.github/workflows/package-plugin.yml  CI packaging and release workflow
```

## myTischtennis data source

The plugin requests the Remix loader JSON of the myTischtennis click-TT pages by appending `_data=routes/...` to the page URL. It does not scrape the rendered HTML. If myTischtennis changes its URL/route structure in the future, the route strings in `src/Service/ClickTT.php` may need to be updated.
