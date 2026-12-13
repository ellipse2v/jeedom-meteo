# CLAUDE.md — jeedom-meteo

Jeedom plugin `meteoville` (PHP, standard Jeedom plugin layout, Jeedom 4.4+). Port of the weather site
ellipse2v/meteo (`github\meteo`); keep the two consistent when changing the logic.

- UI text and user docs (`docs/fr_FR`) are French; code, comments and README are English.
- `core/php/meteovilleEngine.php` has no Jeedom dependency (HTTP is an injectable callable) so it can be
  tested with plain PHP: `php tests/offline.php`. `tests/live.php` needs network access to the APIs.
- Open-Meteo forecast times are local to the city (`timezone=auto`); observations and model values at
  the station are UTC. Keys are strings "YYYY-MM-DDTHH:00"; never parse them with the server time zone.
- `core/config/cities.json` is a copy of the site's file.
- Test instance:  (docker-compose, container `jeedom-dev`, www mounted at
  `/var/www/html`). Do not break it.
- `alexa-skill/`: Alexa skill « Ma météo » (Node, ask-sdk-core, APL card). It reads
  `core/php/jeeMeteovilleSkill.php` (API key of the plugin); `lambda/config.js` holds that URL and is never
  committed. Tests: `node --test test/*.test.js` in `alexa-skill/lambda`.
