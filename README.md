# Météo Ville — Jeedom plugin

Jeedom plugin (id `meteoville`) that brings the logic of the static weather site
[ellipse2v/meteo](https://github.com/ellipse2v/meteo) into Jeedom: one equipment per city, Open-Meteo
forecast (Météo-France AROME/ARPEGE by default, model selectable, `best_match` fills the gaps),
temperature correction from a nearby weather station and, optionally, from a local Jeedom sensor (30-day history, by time of day) (Météo-France on data.gouv.fr, Veðurstofa
Íslands), info commands and a French text bulletin that can be sent on a schedule to Telegram or any
message command, and storm alerts (Météo-France vigilance of the département with a free API key,
forecast gusts above a threshold) sent once per episode. The user documentation is in French: [docs/fr_FR/index.md](docs/fr_FR/index.md).

![Widget on a design](docs/images/widget-design.png)

## Layout

| Path | Content |
| --- | --- |
| `core/php/meteovilleEngine.php` | Weather engine, pure PHP with no Jeedom dependency: Open-Meteo requests and model merge, stations and observations, model bias and correction, summaries and bulletin. |
| `core/class/meteoville.class.php` | Jeedom equipment and commands, crons (`cron30` refresh, `cron` scheduled sending), caching of station scores. |
| `core/config/cities.json` | City list, same file and format as the website. |
| `core/template/{dashboard,mobile}/meteoville.html` | Widget: full card or compact band (height ≤ 150 px), using the `jd-meteo-*` classes of the custom design so its stylesheet applies on plans. |
| `core/ajax/meteoville.ajax.php` | Preview and "send now" buttons of the equipment page. |
| `desktop/php`, `desktop/js` | Equipment page. |
| `plugin_info/` | `info.json`, install hooks, plugin configuration page, icon. |
| `tests/offline.php` | Engine tests with synthetic answers (no network). |
| `tests/live.php` | Calls the real services and prints the commands and the bulletin. |
| `tests/jeedom_smoke.php` | Inside a test Jeedom: enables the plugin, creates one city equipment, refreshes it and prints its commands (sends nothing). |

## Alexa skill

`alexa-skill/` holds a private Alexa-hosted skill, « Ma météo » (ASK layout: `skill-package/`, `lambda/`). It calls the
read-only endpoint `core/php/jeeMeteovilleSkill.php?apikey=...` (data built by `meteovilleEngine::skillData`), reads
the bulletin and renders an APL card on Echo Show. `lambda/config.js` holds the endpoint URL with the plugin API key and
is not committed. Tests: `cd alexa-skill/lambda && node --test test/*.test.js`. Setup steps (French):
[docs/fr_FR/index.md](docs/fr_FR/index.md#skill-alexa--ma-météo-).

## Tests

```bash
php tests/offline.php
php tests/live.php france amiens      # needs network access to the APIs
```

## Install on a Jeedom

From GitHub (recommended, updates through Jeedom):

1. *Settings → System → Configuration → Updates/Market*, **GitHub** section: enable it and save (no token
   needed, the repository is public).
2. *Plugins → Plugin management → + Add a plugin*:

   | Field | Value |
   | --- | --- |
   | Source type | GitHub |
   | Plugin logical ID | `meteoville` (exactly) |
   | User or organisation | `ellipse2v` |
   | Repository name | `jeedom-meteo` |
   | Branch | `main` |

3. Save, wait for the installation, reload the page, open **Météo Ville** and click **Enable**.
4. *Plugins → Weather → Météo Ville → Ajouter une ville*. Later versions: *Plugin management → Météo Ville → Update*.

By hand: copy (or clone) this folder to `plugins/meteoville` on the Jeedom, then enable the plugin. The
folder name must be `meteoville`.

The Jeedom needs access to `api.open-meteo.com`, `ensemble-api.open-meteo.com`, `www.data.gouv.fr`,
`tabular-api.data.gouv.fr`, `geo.api.gouv.fr`, `api.vedur.is` and, for the vigilance,
`public-api.meteofrance.fr`.

## License

[GNU AGPL v3](LICENSE).
