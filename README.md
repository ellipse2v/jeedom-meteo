# Météo Ville — Jeedom plugin

Jeedom plugin (id `meteoville`) that brings the logic of the static weather site
[ellipse2v/meteo](https://github.com/ellipse2v/meteo) into Jeedom: one equipment per city, Open-Meteo
forecast (Météo-France AROME/ARPEGE by default, model selectable, `best_match` fills the gaps),
temperature correction from a nearby weather station (Météo-France on data.gouv.fr, Veðurstofa
Íslands), info commands and a French text bulletin that can be sent on a schedule to Telegram or any
message command. The user documentation is in French: [docs/fr_FR/index.md](docs/fr_FR/index.md).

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

## Tests

```bash
php tests/offline.php
php tests/live.php france amiens      # needs network access to the APIs
```

## Install on a Jeedom

Copy (or clone) this folder to `plugins/meteoville` on the Jeedom, then enable the plugin in
*Plugins → Plugin management*. The folder name must be `meteoville`.
