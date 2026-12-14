<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../php/meteovilleEngine.php';

/* One equipment = one city. Forecast refreshed every 30 minutes, station scores every 3 hours,
 * optional bulletin sent to message commands (Telegram…) on a cron schedule. */
class meteoville extends eqLogic {
  const STATION_TTL = 10800;      // station scores: 3 h
  const SENSOR_TTL = 3600;        // scores against the local sensor: 1 h
  const SENSOR_DAYS = 30;         // history of the local sensor used for the scores
  const NEAREST_TTL = 604800;     // nearest stations and data.gouv.fr resource ids: 7 days
  const FRESH_SECONDS = 600;      // a forecast younger than this is reused before sending
  const STALE_SECONDS = 7200;     // a failed refresh is only an error once the data is older than this
  const VIGILANCE_TTL = 1500;     // vigilance map shared by every equipment: 25 min
  const ALERT_MEMORY = 345600;    // an alert already sent is not sent again for 4 days

  // logicalId => [name, type, subType, unit, visible, generic type, order]
  const COMMANDS = array(
    'temperature' => array('Température', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE'),
    'apparent' => array('Ressenti', 'info', 'numeric', '°C', 1, ''),
    'condition' => array('Conditions', 'info', 'string', '', 1, 'WEATHER_CONDITION'),
    'weather_code' => array('Code météo', 'info', 'numeric', '', 0, 'WEATHER_CONDITION_ID'),
    'humidity' => array('Humidité', 'info', 'numeric', '%', 0, 'WEATHER_HUMIDITY'),
    'cloud_cover' => array('Nébulosité', 'info', 'numeric', '%', 0, ''),
    'wind' => array('Vent', 'info', 'numeric', 'km/h', 1, 'WEATHER_WIND_SPEED'),
    'wind_direction' => array('Direction du vent', 'info', 'numeric', '°', 0, 'WEATHER_WIND_DIRECTION'),
    'wind_cardinal' => array('Direction du vent (texte)', 'info', 'string', '', 0, ''),
    'gust' => array('Rafales', 'info', 'numeric', 'km/h', 0, ''),
    'precipitation' => array('Pluie (heure)', 'info', 'numeric', 'mm', 0, ''),
    'precip_prob' => array('Probabilité de pluie', 'info', 'numeric', '%', 1, ''),
    'rain_next_hour' => array('Pluie heure suivante', 'info', 'numeric', 'mm', 0, ''),
    'rain_past_24h' => array('Pluie 24 h passées', 'info', 'numeric', 'mm', 0, ''),
    'today_tmin' => array('Min aujourd’hui', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MIN'),
    'today_tmax' => array('Max aujourd’hui', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MAX'),
    'today_rain' => array('Pluie aujourd’hui', 'info', 'numeric', 'mm', 0, ''),
    'today_rain_prob' => array('Probabilité pluie aujourd’hui', 'info', 'numeric', '%', 0, ''),
    'today_wind' => array('Vent max aujourd’hui', 'info', 'numeric', 'km/h', 0, ''),
    'today_gust' => array('Rafales max aujourd’hui', 'info', 'numeric', 'km/h', 0, ''),
    'today_condition' => array('Conditions aujourd’hui', 'info', 'string', '', 0, ''),
    'today_code' => array('Code météo aujourd’hui', 'info', 'numeric', '', 0, ''),
    'tomorrow_tmin' => array('Min demain', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MIN_1'),
    'tomorrow_tmax' => array('Max demain', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MAX_1'),
    'tomorrow_rain' => array('Pluie demain', 'info', 'numeric', 'mm', 0, ''),
    'tomorrow_rain_prob' => array('Probabilité pluie demain', 'info', 'numeric', '%', 0, ''),
    'tomorrow_wind' => array('Vent max demain', 'info', 'numeric', 'km/h', 0, ''),
    'tomorrow_gust' => array('Rafales max demain', 'info', 'numeric', 'km/h', 0, ''),
    'tomorrow_condition' => array('Conditions demain', 'info', 'string', '', 1, 'WEATHER_CONDITION_1'),
    'tomorrow_code' => array('Code météo demain', 'info', 'numeric', '', 0, 'WEATHER_CONDITION_ID_1'),
    'tomorrow_reliability' => array('Fiabilité demain', 'info', 'string', '', 0, ''),
    'sunrise' => array('Lever du soleil', 'info', 'string', '', 0, 'WEATHER_SUNRISE'),
    'sunset' => array('Coucher du soleil', 'info', 'string', '', 0, 'WEATHER_SUNSET'),
    'uv' => array('Indice UV max', 'info', 'numeric', '', 0, ''),
    'station_name' => array('Station', 'info', 'string', '', 0, ''),
    'station_temp' => array('Température mesurée', 'info', 'numeric', '°C', 0, ''),
    'station_time' => array('Heure de la mesure', 'info', 'string', '', 0, ''),
    'correction' => array('Correction appliquée', 'info', 'numeric', '°C', 0, ''),
    'correction_source' => array('Référence de la correction', 'info', 'string', '', 0, ''),
    'pressure' => array('Pression (niveau de la mer)', 'info', 'numeric', 'hPa', 0, 'WEATHER_PRESSURE'),
    'pressure_trend' => array('Tendance pression 3 h', 'info', 'numeric', 'hPa', 0, ''),
    'pressure_trend_text' => array('Tendance pression (texte)', 'info', 'string', '', 0, ''),
    'night_risk' => array('Brouillard ou gelée cette nuit', 'info', 'string', '', 0, ''),
    'model' => array('Modèle', 'info', 'string', '', 0, ''),
    'vigilance' => array('Vigilance Météo-France', 'info', 'numeric', '', 0, ''),
    'vigilance_text' => array('Vigilance (texte)', 'info', 'string', '', 0, ''),
    'alert' => array('Alertes', 'info', 'string', '', 0, ''),
    'bulletin' => array('Bulletin', 'info', 'string', '', 0, ''),
    'bulletin_today' => array('Bulletin aujourd’hui', 'info', 'string', '', 0, ''),
    'bulletin_tomorrow' => array('Bulletin demain', 'info', 'string', '', 0, ''),
    'updated' => array('Mise à jour', 'info', 'string', '', 0, ''),
    'refresh' => array('Rafraîchir', 'action', 'other', '', 1, ''),
    'send' => array('Envoyer le bulletin', 'action', 'other', '', 0, ''),
  );

  /* ---------- Jeedom crons ---------- */

  public static function cron() {
    foreach (eqLogic::byType(__CLASS__, true) as $eq) {
      $schedule = trim($eq->getConfiguration('send_cron', ''));
      if ($schedule === '' || trim($eq->getConfiguration('send_cmd', '')) === '') continue;
      try {
        $c = new Cron\CronExpression(checkAndFixCron($schedule), new Cron\FieldFactory);
        if (!$c->isDue()) continue;
        $eq->sendBulletin();
      } catch (Exception $e) {
        log::add(__CLASS__, 'error', $eq->getHumanName() . ' : envoi du bulletin impossible : ' . $e->getMessage());
      }
    }
  }

  public static function cron30() {
    foreach (eqLogic::byType(__CLASS__, true) as $eq) {
      if (!$eq->isConfigured()) continue;
      try {
        $eq->refreshWeather();
      } catch (Exception $e) {
        // a busy Open-Meteo (HTTP 503) is common and already retried: the values on screen stay valid, so
        // only raise an error (Jeedom message centre) once the data is older than STALE_SECONDS
        $level = $eq->dataAge() > self::STALE_SECONDS ? 'error' : 'warning';
        log::add(__CLASS__, $level, $eq->getHumanName() . ' : ' . $e->getMessage());
      }
    }
  }

  /* ---------- presets (core/config/cities.json, same file as the website) ---------- */

  public static function presets() {
    return meteovilleEngine::loadCities(__DIR__ . '/../config/cities.json');
  }

  public static function presetCity($countryId, $cityId) {
    foreach (self::presets() as $country) {
      if ($country['id'] !== $countryId) continue;
      foreach ($country['cities'] as $city) {
        if ($city['id'] === $cityId) return $city;
      }
    }
    return null;
  }

  public static function modelList() {
    return meteovilleEngine::MODELS;
  }

  /* ---------- equipment ---------- */

  public function preSave() {
    $preset = self::presetCity($this->getConfiguration('country'), $this->getConfiguration('city'));
    if ($preset) {
      // a preset city: copy its position, so the equipment keeps working if the list changes
      if ($this->getConfiguration('city_name') == '') $this->setConfiguration('city_name', $preset['name']);
      $this->setConfiguration('lat', $preset['lat']);
      $this->setConfiguration('lon', $preset['lon']);
      $this->setConfiguration('elevation', isset($preset['elevation']) ? $preset['elevation'] : '');
    } else {
      $this->setConfiguration('city', '');
    }
    $lat = $this->getConfiguration('lat');
    $lon = $this->getConfiguration('lon');
    if (($lat !== '' || $lon !== '') && (!is_numeric($lat) || !is_numeric($lon) || abs($lat) > 90 || abs($lon) > 180)) {
      throw new Exception(__('Choisissez une ville ou indiquez une latitude et une longitude valides', __FILE__));
    }
    $elev = $this->getConfiguration('elevation');
    if ($elev !== '' && $elev !== null && !is_numeric($elev)) {
      throw new Exception(__("L'altitude doit être un nombre (mètres)", __FILE__));
    }
    $schedule = trim($this->getConfiguration('send_cron', ''));
    if ($schedule !== '') {
      try {
        new Cron\CronExpression(checkAndFixCron($schedule), new Cron\FieldFactory);
      } catch (Exception $e) {
        throw new Exception(__("Programmation d'envoi invalide : ", __FILE__) . $schedule);
      }
    }
    $gust = trim($this->getConfiguration('alert_gust', ''));
    if ($gust !== '' && (!is_numeric($gust) || $gust < 30 || $gust > 250)) {
      throw new Exception(__('Seuil de rafales invalide (entre 30 et 250 km/h, vide pour désactiver)', __FILE__));
    }
    if ($this->getConfiguration('alert_vigilance') === '') $this->setConfiguration('alert_vigilance', 3);
    // fall alert on by default (3 hPa) the first time a pressure sensor is set; emptied later = off
    if (trim($this->getConfiguration('local_pressure_cmd', '')) !== '' && !$this->getConfiguration('alert_pressure_init', 0)) {
      if (trim($this->getConfiguration('alert_pressure', '')) === '') $this->setConfiguration('alert_pressure', 3);
      $this->setConfiguration('alert_pressure_init', 1);
    }
    $fall = trim($this->getConfiguration('alert_pressure', ''));
    if ($fall !== '' && (!is_numeric($fall) || $fall < 1 || $fall > 20)) {
      throw new Exception(__('Chute de pression invalide (entre 1 et 20 hPa en 3 h, vide pour désactiver)', __FILE__));
    }
    if ($this->getConfiguration('correction') === '') $this->setConfiguration('correction', 1);
    if ($this->getConfiguration('emoji') === '') $this->setConfiguration('emoji', 1);
    if ($this->getConfiguration('widget') === '') $this->setConfiguration('widget', 1);
  }

  public function postSave() {
    $order = 0;
    foreach (self::COMMANDS as $logicalId => $def) {
      list($name, $type, $subType, $unit, $visible, $generic) = $def;
      $cmd = $this->getCmd(null, $logicalId);
      if (!is_object($cmd)) {
        $cmd = new meteovilleCmd();
        $cmd->setLogicalId($logicalId);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setName($name); // typographic apostrophe: the core strips '
        $cmd->setIsVisible($visible);
        $cmd->setOrder($order);
        if ($generic !== '') $cmd->setGeneric_type($generic);
        if ($type === 'info' && $subType === 'numeric' && ($unit === '°C' || strpos($logicalId, 'rain_') === 0)) $cmd->setIsHistorized(1);
      }
      // the core strips ' from names: older versions created "Min aujourdhui"
      if ($cmd->getName() === str_replace('’', '', $name)) $cmd->setName($name);
      $cmd->setType($type);
      $cmd->setSubType($subType);
      $cmd->setUnite($unit);
      $cmd->save();
      $order++;
    }
    // settings changed: forget the station scores and fetch now (errors are only logged)
    cache::delete('meteoville::station::' . $this->getId());
    cache::delete('meteoville::sensor::' . $this->getId());
    cache::delete('meteoville::sensorhum::' . $this->getId());
    if ($this->getIsEnable() && $this->isConfigured()) {
      try {
        $this->refreshWeather();
      } catch (Exception $e) {
        log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . $e->getMessage());
      }
    }
  }

  public function preRemove() {
    cache::delete('meteoville::station::' . $this->getId());
    cache::delete('meteoville::sensor::' . $this->getId());
  }

  public function isConfigured() {
    return is_numeric($this->getConfiguration('lat')) && is_numeric($this->getConfiguration('lon'));
  }

  /** City as the engine expects it. */
  public function city() {
    $lat = (float) $this->getConfiguration('lat');
    $lon = (float) $this->getConfiguration('lon');
    $city = array('id' => 'eq' . $this->getId(), 'name' => $this->getConfiguration('city_name') ?: $this->getName(), 'lat' => $lat, 'lon' => $lon);
    $elev = $this->getConfiguration('elevation');
    if (is_numeric($elev)) $city['elevation'] = (float) $elev;

    $preset = self::presetCity($this->getConfiguration('country'), $this->getConfiguration('city'));
    if ($preset) {
      $models = $preset['models'];
    } else {
      $provider = meteovilleEngine::providerFor($city);
      $short = $provider === 'imo' ? 'dmi_harmonie_arome_europe' : ($provider === 'meteofrance' ? 'meteofrance_seamless' : 'best_match');
      $models = array('shortRange' => $short, 'fallback' => 'best_match', 'ensemble' => 'ecmwf_ifs025');
    }
    $model = $this->getConfiguration('model', 'auto');
    if ($model !== 'auto' && $model !== '' && isset(meteovilleEngine::MODELS[$model])) $models['shortRange'] = $model;
    $city['models'] = $models;

    $stationId = trim($this->getConfiguration('station_id', ''));
    if ($stationId !== '' && preg_match('/^[0-9]{1,10}$/', $stationId)) {
      $city['stations'] = array(array('provider' => $this->getConfiguration('station_provider', 'meteofrance'), 'id' => $stationId));
    } elseif ($preset && !empty($preset['stations'])) {
      $city['stations'] = $preset['stations'];
    } else {
      $nearest = cache::byKey('meteoville::nearest::' . $lat . ',' . $lon)->getValue(null);
      if (is_array($nearest)) $city['stations'] = $nearest;
    }
    return $city;
  }

  private function engine() {
    $engine = new meteovilleEngine();
    $res = cache::byKey('meteoville::mfres')->getValue(null);
    if (is_array($res)) $engine->setMfResources($res);
    return $engine;
  }

  /** Station, last measurement and model scores, cached 3 hours. */
  private function stationData($engine, $city) {
    $key = 'meteoville::station::' . $this->getId();
    $cached = cache::byKey($key)->getValue(null);
    if (is_array($cached) && isset($cached['at']) && time() - $cached['at'] < self::STATION_TTL) return $cached['data'];

    $ids = array_values(array_unique(array($city['models']['shortRange'], $city['models']['fallback'], $city['models']['ensemble'])));
    $data = null;
    try {
      if (empty($city['stations'])) {
        $list = $engine->cityStations($city);
        cache::set('meteoville::nearest::' . $city['lat'] . ',' . $city['lon'], $list, self::NEAREST_TTL);
        $city['stations'] = $list;
      }
      $data = $engine->loadStation($city, $ids);
      cache::set('meteoville::mfres', $engine->getMfResources(), self::NEAREST_TTL);
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', $this->getHumanName() . ' : station indisponible : ' . $e->getMessage());
    }
    foreach ($engine->errors as $err) log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . $err);
    if ($data === null) {
      log::add(__CLASS__, 'info', $this->getHumanName() . ' : aucune station utilisable, prévisions non corrigées');
    } else {
      $s = $data['station'];
      $scores = array();
      foreach ($data['scores'] as $m => $sc) $scores[] = $m . ' biais ' . round($sc['bias'], 2) . ' °C sur ' . $sc['n'] . ' h';
      log::add(__CLASS__, 'debug', $this->getHumanName() . ' : station ' . $s['name'] . ' (' . $s['provider'] . ' ' . $s['id'] . ') ' . implode(', ', $scores));
    }
    cache::set($key, array('at' => time(), 'data' => $data), self::STATION_TTL);
    return $data;
  }

  /**
   * Scores of the models against the local sensor chosen in the equipment (a Jeedom info command with
   * history, for example an Aqara temperature), cached 1 hour; its current value is read live.
   */
  /** Info command of the local sensor set in $configKey (history switched on), or null. */
  private function sensorCmd($configKey) {
    $target = trim($this->getConfiguration($configKey, ''));
    if ($target === '') return null;
    $cmd = cmd::byId(str_replace('#', '', cmd::humanReadableToCmd($target)));
    if (!is_object($cmd) || $cmd->getType() !== 'info') {
      log::add(__CLASS__, 'warning', $this->getHumanName() . ' : commande du capteur local introuvable : ' . $target);
      return null;
    }
    if (!$cmd->getIsHistorized()) {
      // the scores and the pressure trend need its history
      $cmd->setIsHistorized(1);
      $cmd->save();
      log::add(__CLASS__, 'info', $this->getHumanName() . ' : historique activé sur ' . $cmd->getHumanName());
    }
    return $cmd;
  }

  /** [unix time, value] points of a command over the last $seconds. */
  private static function historyPoints($cmd, $seconds) {
    $points = array();
    foreach ($cmd->getHistory(date('Y-m-d H:i:s', time() - $seconds), date('Y-m-d H:i:s')) as $h) {
      $points[] = array(strtotime($h->getDatetime()), $h->getValue());
    }
    return $points;
  }

  /** Current value of a command and the time of that value, or null. */
  private static function currentValue($cmd) {
    $value = $cmd->execCmd();
    $at = strtotime($cmd->getValueDate() ?: $cmd->getCollectDate());
    return is_numeric($value) && $at ? array((float) $value, $at) : null;
  }

  /**
   * Humidity and pressure of the local sensor: current humidity, model humidity scores (cached
   * 1 hour), pressure reduced to sea level and its 3-hour trend.
   */
  private function sensorExtras($engine, $city) {
    $out = array();
    $hum = $this->sensorCmd('local_hum_cmd');
    if ($hum) {
      $cur = self::currentValue($hum);
      if ($cur && time() - $cur[1] < 3 * 3600) $out['humidity'] = $cur[0];
      $key = 'meteoville::sensorhum::' . $this->getId();
      $cached = cache::byKey($key)->getValue(null);
      if (is_array($cached) && isset($cached['at']) && time() - $cached['at'] < self::SENSOR_TTL) {
        $out['humidityScores'] = $cached['data'];
      } else {
        $scores = null;
        try {
          $ids = array_values(array_unique(array($city['models']['shortRange'], $city['models']['fallback'])));
          $scores = $engine->humidityScores($city, meteovilleEngine::hourlyMeans(self::historyPoints($hum, 3 * 86400)), $ids);
        } catch (Exception $e) {
          log::add(__CLASS__, 'warning', $this->getHumanName() . ' : humidité du capteur : ' . $e->getMessage());
        }
        cache::set($key, array('at' => time(), 'data' => $scores), self::SENSOR_TTL);
        $out['humidityScores'] = $scores;
      }
    }
    $pres = $this->sensorCmd('local_pressure_cmd');
    if ($pres) {
      $cur = self::currentValue($pres);
      $points = self::historyPoints($pres, 4 * 3600);
      if ($cur) $points[] = array($cur[1], $cur[0]);
      if ($cur && time() - $cur[1] < 3 * 3600 && $cur[0] > 500) {
        $elev = isset($city['elevation']) ? $city['elevation'] : 0;
        $out['pressure'] = meteovilleEngine::seaLevelPressure($cur[0], $elev);
        $out['pressureTrend'] = meteovilleEngine::pressureTrend($points);
      }
    }
    return $out;
  }

  private function sensorData($engine, $city, $offsetSec) {
    $cmd = $this->sensorCmd('local_temp_cmd');
    if (!$cmd) return null;
    $key = 'meteoville::sensor::' . $this->getId();
    $cached = cache::byKey($key)->getValue(null);
    if (is_array($cached) && isset($cached['at'], $cached['cmd']) && $cached['cmd'] == $cmd->getId() && time() - $cached['at'] < self::SENSOR_TTL) {
      $data = $cached['data'];
    } else {
      $data = null;
      try {
        $obs = meteovilleEngine::hourlyMeans(self::historyPoints($cmd, self::SENSOR_DAYS * 86400));
        $ids = array_values(array_unique(array($city['models']['shortRange'], $city['models']['fallback'], $city['models']['ensemble'])));
        $eq = $cmd->getEqLogic();
        $data = $engine->sensorStation($city, $obs, is_object($eq) ? $eq->getName() : $cmd->getName(), $ids, $offsetSec);
        if ($data === null) {
          log::add(__CLASS__, 'info', $this->getHumanName() . ' : capteur local : ' . count($obs) . ' h d\'historique, il en faut 12');
        } else {
          $sc = array();
          foreach ($data['scores'] as $m => $v) $sc[] = $m . ' biais ' . round($v['bias'], 2) . ' °C sur ' . $v['n'] . ' h';
          log::add(__CLASS__, 'debug', $this->getHumanName() . ' : capteur ' . $cmd->getHumanName() . ' (' . $data['days'] . ' j) ' . implode(', ', $sc));
        }
      } catch (Exception $e) {
        log::add(__CLASS__, 'warning', $this->getHumanName() . ' : capteur local : ' . $e->getMessage());
      }
      cache::set($key, array('at' => time(), 'cmd' => $cmd->getId(), 'data' => $data), self::SENSOR_TTL);
    }
    if ($data !== null) {
      $cur = self::currentValue($cmd);
      if ($cur) $data['last'] = array('time' => gmdate('Y-m-d\TH:00', $cur[1]), 't' => $cur[0], 'rain' => null);
    }
    return $data;
  }

  /** Fetch the forecast, update every info command. Returns [forecast, station, nowKey]. */
  public function refreshWeather() {
    if (!$this->isConfigured()) throw new Exception(__('Ville non configurée', __FILE__));
    $city = $this->city();
    $engine = $this->engine();
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' : prévisions ' . $city['name'] . ' (' . $city['lat'] . ', ' . $city['lon'] . ') modèle ' . $city['models']['shortRange']);
    $forecast = $engine->fetchForecast($city, 15, 1); // 15 days for the widget trend, yesterday for the past 24 h rain
    $ens = null;
    try {
      $ens = $engine->fetchEnsemble($city, 15);
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ensemble indisponible : ' . $e->getMessage());
    }

    // the station is shown even when the correction is off
    $correct = (bool) $this->getConfiguration('correction', 1);
    $station = $this->stationData($engine, $city);
    // the local sensor, when it has enough history, is the reference: it is at the city itself
    $sensor = $this->sensorData($engine, $city, $forecast['utcOffset']);
    $extras = $this->sensorExtras($engine, $city);
    if ($extras) {
      $base = $sensor ?: array('station' => array('provider' => 'jeedom', 'id' => 'capteur', 'name' => __('capteur local', __FILE__)), 'scores' => null);
      $sensor = array_merge($base, $extras);
    }
    if ($correct && !empty($extras['humidityScores'])) $forecast = meteovilleEngine::applyHumidityCorrection($forecast, $extras['humidityScores']);
    $ref = $sensor && $sensor['scores'] ? $sensor : ($station && $station['scores'] ? $station : null);
    $corrected = $correct && $ref !== null;
    if ($corrected) {
      $forecast = meteovilleEngine::applyCorrection($forecast, $ref['scores'], isset($ref['long']) ? $ref['long'] : null);
      $ens = meteovilleEngine::correctEnsemble($ens, $ref['scores'], $city['models']['ensemble']);
    }

    $nowKey = meteovilleEngine::localHourKey($forecast);
    foreach (meteovilleEngine::summary($forecast, $nowKey) as $logicalId => $value) {
      if ($logicalId === 'model_now') continue;
      $this->checkAndUpdateCmd($logicalId, $value);
    }
    $model = $city['models']['shortRange'];
    $this->checkAndUpdateCmd('model', meteovilleEngine::modelName($model));
    $hourNow = (int) substr($nowKey, 11, 2);
    $correction = $corrected ? round(-meteovilleEngine::correctionAt($ref['scores'], isset($ref['long']) ? $ref['long'] : null, $model, $hourNow), 1) : null;
    $this->checkAndUpdateCmd('correction', $correction !== null ? $correction : 0);
    if (isset($sensor['pressure'])) {
      $this->checkAndUpdateCmd('pressure', round($sensor['pressure'], 1));
      $this->checkAndUpdateCmd('pressure_trend', isset($sensor['pressureTrend']) ? $sensor['pressureTrend'][0] : null);
      $this->checkAndUpdateCmd('pressure_trend_text', isset($sensor['pressureTrend']) ? $sensor['pressureTrend'][1] : '');
    }
    $this->checkAndUpdateCmd('night_risk', meteovilleEngine::nightRiskText(meteovilleEngine::nightRisk($forecast, $nowKey)));
    $this->checkAndUpdateCmd('correction_source', $corrected ? ($ref === $sensor ? 'capteur ' : 'station ') . $ref['station']['name'] : '');
    if ($station) {
      $this->checkAndUpdateCmd('station_name', $station['station']['name']);
      $this->checkAndUpdateCmd('station_temp', $station['last']['t']);
      $this->checkAndUpdateCmd('station_time', meteovilleEngine::hhmm(meteovilleEngine::utcToLocal($station['last']['time'], $forecast['utcOffset'])));
    }

    $tomorrow = meteovilleEngine::nextDay(substr($nowKey, 0, 10));
    $rel = isset($ens[$tomorrow]) ? meteovilleEngine::reliability($ens[$tomorrow]) : null;
    $this->checkAndUpdateCmd('tomorrow_reliability', $rel ? $rel[0] : '');
    $opts = array('name' => $city['name'], 'station' => $station, 'sensor' => $sensor, 'reference' => $ref, 'corrected' => $corrected, 'ensemble' => $ens, 'emoji' => (bool) $this->getConfiguration('emoji', 1));
    $this->checkAndUpdateCmd('bulletin', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'auto')));
    $this->checkAndUpdateCmd('bulletin_today', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'today')));
    $this->checkAndUpdateCmd('bulletin_tomorrow', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'tomorrow')));
    try {
      $this->checkAlerts($engine, $city, $forecast, $nowKey, $sensor);
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', $this->getHumanName() . ' : alertes : ' . $e->getMessage());
    }
    $this->checkAndUpdateCmd('updated', date('d/m/Y H:i'));
    $widget = meteovilleEngine::widgetData($forecast, $nowKey, 5, $ens, 15);
    $widget['city'] = $city['name'];
    $widget['model'] = meteovilleEngine::modelName($model);
    $widget['correction'] = $correction;
    $widget['station'] = $corrected ? $ref['station']['name'] : ($station ? $station['station']['name'] : null);
    $widget['updated'] = date('H:i');
    $this->setCache('widget', $widget);
    $this->setCache('lastRefresh', time());
    $this->refreshWidget();
    return array($forecast, $station, $nowKey);
  }

  /** Seconds since the last successful refresh. */
  public function dataAge() {
    return time() - (int) $this->getCache('lastRefresh', 0);
  }

  /** Current text of a bulletin: 'auto', 'today' or 'tomorrow' (refreshed first if older than 10 min). */
  public function bulletinText($mode = null) {
    if ($this->dataAge() > self::FRESH_SECONDS) {
      try {
        $this->refreshWeather();
      } catch (Exception $e) {
        // Open-Meteo busy: send the last bulletin if it is recent enough rather than nothing
        if ($this->dataAge() > self::STALE_SECONDS) throw $e;
        log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . $e->getMessage() . ' ; bulletin de ' . date('H:i', (int) $this->getCache('lastRefresh', 0)) . ' utilisé');
      }
    }
    if ($mode === null || $mode === '') $mode = $this->getConfiguration('send_mode', 'auto');
    $logicalId = $mode === 'today' ? 'bulletin_today' : ($mode === 'tomorrow' ? 'bulletin_tomorrow' : 'bulletin');
    $cmd = $this->getCmd('info', $logicalId);
    return is_object($cmd) ? (string) $cmd->execCmd() : '';
  }

  /* ---------- alerts ---------- */

  /** Vigilance map, fetched at most every 25 minutes for all equipments; null without an API key. */
  private function vigilanceMap($engine) {
    $apiKey = trim(config::byKey('mf_apikey', __CLASS__, ''));
    if ($apiKey === '') return null;
    $cached = cache::byKey('meteoville::vigilance')->getValue(null);
    if (is_array($cached) && isset($cached['at']) && time() - $cached['at'] < self::VIGILANCE_TTL) return $cached['map'];
    $map = $engine->fetchVigilance($apiKey);
    cache::set('meteoville::vigilance', array('at' => time(), 'map' => $map), self::VIGILANCE_TTL);
    return $map;
  }

  private function departement($engine, $city) {
    $key = 'meteoville::dep::' . $city['lat'] . ',' . $city['lon'];
    $dep = cache::byKey($key)->getValue(null);
    if ($dep === null) {
      $dep = (string) $engine->departement($city);
      cache::set($key, $dep, self::NEAREST_TTL);
    }
    return $dep === '' ? null : $dep;
  }

  /** Update the vigilance and alert commands, and send each new alert once to the message commands. */
  private function checkAlerts($engine, $city, $forecast, $nowKey, $sensor = null) {
    $level = (int) $this->getConfiguration('alert_vigilance', 3);
    $vig = array();
    $dep = null;
    $status = array();
    if ($level > 0) {
      $dep = $this->departement($engine, $city);
      if ($dep === null) {
        $status[] = __('Vigilance : uniquement en France métropolitaine', __FILE__);
      } else {
        try {
          $map = $this->vigilanceMap($engine);
          if ($map === null) {
            $status[] = __('Vigilance : clé API Météo-France absente (configuration du plugin)', __FILE__);
          } else {
            $vig = meteovilleEngine::vigilanceFor($map, $dep, $forecast['utcOffset']);
          }
        } catch (Exception $e) {
          $status[] = __('Vigilance indisponible : ', __FILE__) . $e->getMessage();
          log::add(__CLASS__, 'warning', $this->getHumanName() . ' : vigilance indisponible : ' . $e->getMessage());
        }
      }
    }
    // vigilance in force today (1 = green)
    $endOfDay = substr($nowKey, 0, 10) . 'T23:59';
    $todayVig = array_values(array_filter($vig, function ($v) use ($nowKey, $endOfDay) {
      return ($v['begin'] === null || $v['begin'] <= $endOfDay) && ($v['end'] === null || $v['end'] > $nowKey);
    }));
    $this->checkAndUpdateCmd('vigilance', $dep !== null && !$status ? ($todayVig ? $todayVig[0]['color'] : 1) : 0);
    $this->checkAndUpdateCmd('vigilance_text', implode(', ', array_map(function ($v) {
      return meteovilleEngine::VIGILANCE_COLORS[$v['color']] . ' ' . $v['name'];
    }, $todayVig)));

    $emoji = (bool) $this->getConfiguration('emoji', 1);
    $alerts = meteovilleEngine::alerts($forecast, $nowKey, array(
      'name' => $city['name'], 'dep' => $dep, 'vigilance' => $vig, 'vigilanceLevel' => $level,
      'gust' => (float) $this->getConfiguration('alert_gust', 0), 'emoji' => $emoji,
      'pressureFall' => (float) $this->getConfiguration('alert_pressure', 0),
      'pressureTrend' => isset($sensor['pressureTrend']) ? $sensor['pressureTrend'] : null,
      'pressure' => isset($sensor['pressure']) ? $sensor['pressure'] : null,
    ));
    $this->checkAndUpdateCmd('alert', implode("\n", $alerts));
    $this->setCache('alertStatus', implode("\n", $status));

    $sent = $this->getCache('alertSent', array());
    if (!is_array($sent)) $sent = array();
    foreach ($sent as $k => $at) if (time() - $at > self::ALERT_MEMORY) unset($sent[$k]);
    $new = array_diff_key($alerts, $sent);
    if ($this->previewOnly) return;
    if ($new && trim($this->getConfiguration('send_cmd', '')) !== '') {
      $this->sendMessage(meteovilleEngine::alertMessage($city['name'], $new, $emoji), 'alerte');
      foreach ($new as $k => $text) $sent[$k] = time();
    }
    $this->setCache('alertSent', $sent);
  }

  private $previewOnly = false;

  /** Alerts as they stand, checked again now but not sent, for the test button. */
  public function alertPreview() {
    $this->previewOnly = true;
    try {
      $this->refreshWeather();
    } finally {
      $this->previewOnly = false;
    }
    $cmd = $this->getCmd('info', 'alert');
    $text = is_object($cmd) ? (string) $cmd->execCmd() : '';
    $out = $text !== '' ? meteovilleEngine::alertMessage($this->city()['name'], explode("\n", $text), (bool) $this->getConfiguration('emoji', 1))
      : __('Aucune alerte en cours.', __FILE__);
    $status = (string) $this->getCache('alertStatus', '');
    return $status !== '' ? $out . "\n\n" . $status : $out;
  }

  /** Send a bulletin to every configured message command; returns the names of the commands used. */
  public function sendBulletin($mode = null) {
    $text = $this->bulletinText($mode);
    if ($text === '') throw new Exception(__('Bulletin vide : vérifiez le log du plugin', __FILE__));
    return $this->sendMessage($text, 'bulletin');
  }

  /** Send a text to every configured message command; returns the names of the commands used. */
  private function sendMessage($text, $what) {
    $targets = array_filter(array_map('trim', explode('&&', $this->getConfiguration('send_cmd', ''))));
    if (!$targets) throw new Exception(__("Aucune commande d'envoi configurée (champ « Envoyer à »)", __FILE__));
    $title = $this->getConfiguration('send_title', '');
    $sent = array();
    foreach ($targets as $target) {
      $cmd = cmd::byId(str_replace('#', '', cmd::humanReadableToCmd($target)));
      if (!is_object($cmd)) {
        log::add(__CLASS__, 'error', $this->getHumanName() . ' : commande d\'envoi introuvable : ' . $target);
        continue;
      }
      log::add(__CLASS__, 'info', $this->getHumanName() . ' : envoi ' . $what . ' vers ' . $cmd->getHumanName());
      $cmd->execCmd(array('title' => $title, 'message' => $text));
      $sent[] = $cmd->getHumanName();
    }
    if (!$sent) throw new Exception(__("Commande d'envoi introuvable : ", __FILE__) . implode(', ', $targets));
    return $sent;
  }

  /* ---------- widget ---------- */

  public function toHtml($_version = 'dashboard') {
    if (!$this->getConfiguration('widget', 1)) return parent::toHtml($_version);
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) return $replace;
    $version = jeedom::versionAlias($_version);
    $refresh = $this->getCmd('action', 'refresh');
    $replace['#refresh_id#'] = is_object($refresh) ? $refresh->getId() : '';
    $replace['#meteoville#'] = self::widgetHtml($this->getCache('widget', null), $this->getConfiguration('city_name', $this->getName()));
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'meteoville', 'meteoville')));
  }

  private static function e($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
  }

  private static function t($v) {
    return $v === null ? '—' : meteovilleEngine::fmtTemp($v);
  }

  /** Same structure and classes as the custom design (jd-meteo-*), so its stylesheet applies on plans. */
  public static function widgetHtml($w, $cityName) {
    if (!is_array($w) || empty($w['hours'])) {
      return '<div class="jd-meteo-wrapper"><div class="mv-empty">En attente des prévisions…</div></div>';
    }
    $now = $w['hours'][0];
    $d0 = isset($w['days'][0]) ? $w['days'][0] : null;
    $d1 = isset($w['days'][1]) ? $w['days'][1] : null;
    $emoji = meteovilleEngine::codeEmoji($now['code'], (bool) $now['day']);
    $cond = meteovilleEngine::codeLabel($now['code']);
    $wind = $now['wind'] !== null ? $now['wind'] . ' km/h' . ($now['dir'] ? ' ' . $now['dir'] : '') : '—';
    $mm = function ($v) { return meteovilleEngine::fmtNum($v) . ' mm'; };

    // compact band (widget at most 150 px high)
    $band = '<div class="jd-meteo-band">';
    $band .= '<div class="jd-mb-main"><div class="jd-mb-emoji">' . $emoji . '</div><div>';
    $band .= '<div class="jd-mb-temp">' . self::t($now['t']) . '</div><div class="jd-mb-desc">' . self::e($cond) . '</div></div></div>';
    $band .= '<div class="jd-mb-divider"></div><div class="jd-mb-stats">';
    $stat = function ($val, $lbl, $color) {
      return '<div class="jd-mb-stat"><div class="jd-mb-val" style="color:' . $color . '">' . $val . '</div><div class="jd-mb-lbl">' . $lbl . '</div></div>';
    };
    $band .= $stat(self::e($wind), 'Vent', 'var(--jd-muted2, inherit)');
    if ($d0) $band .= $stat(self::t($d0['tmin']) . ' / ' . self::t($d0['tmax']), 'T° min/max', 'var(--jd-text, inherit)');
    if ($d0 && $d0['rain'] >= 0.1) $band .= $stat('💧 ' . $mm($d0['rain']), 'Pluie auj.', 'var(--jd-teal, #00897b)');
    if ($d1 && $d1['rain'] >= 0.1) $band .= $stat('💧 ' . $mm($d1['rain']), 'Demain', 'var(--jd-blue, #0066cc)');
    $band .= '</div>';
    if ($d1 && $d1['rain'] > 1) $band .= '<div class="jd-mb-alert">⚠️ Pluie demain · ' . $mm($d1['rain']) . '</div>';
    $band .= '</div>';

    // full card
    $ms = function ($val, $lbl, $color) {
      return '<div><div class="jd-ms-val" style="color:' . $color . '">' . $val . '</div><div class="jd-ms-lbl">' . $lbl . '</div></div>';
    };
    $full = '<div class="jd-meteo-wrapper"><div class="jd-meteo-hero"><div class="jd-meteo-main"><div class="jd-meteo-emoji">' . $emoji . '</div><div>';
    $full .= '<div class="jd-meteo-temp">' . self::t($now['t']) . '</div><div class="jd-meteo-desc">' . self::e($cond) . '</div>';
    $full .= '<div class="jd-meteo-loc">📍 ' . self::e($cityName ?: $w['city']) . '</div></div></div><div class="jd-meteo-stats">';
    $full .= $ms(self::e($wind), 'Vent', 'var(--jd-muted2, inherit)');
    if ($d0) {
      $full .= $ms(self::t($d0['tmin']), 'T° min', 'var(--jd-blue, #0066cc)') . $ms(self::t($d0['tmax']), 'T° max', 'var(--jd-amber, #f5a623)');
      if ($d0['rain'] >= 0.1) $full .= $ms('💧 ' . $mm($d0['rain']), 'Précip.', 'var(--jd-teal, #00897b)');
      elseif ($d0['prob'] !== null) $full .= $ms($d0['prob'] . ' %', 'Risque pluie', 'var(--jd-teal, #00897b)');
    }
    $full .= '</div></div>';

    $full .= '<div class="jd-meteo-section"><span class="jd-meteo-section-lbl">Heure par heure</span><div class="jd-meteo-section-line"></div></div><div class="jd-hourly-strip">';
    foreach ($w['hours'] as $i => $h) {
      $full .= '<div class="jd-hourly-card' . ($i === 0 ? ' now' : '') . '"><div class="jd-hh-time">' . ($i === 0 ? 'Maint.' : sprintf('%02dh', $h['h'])) . '</div>';
      $full .= '<div class="jd-hh-icon" title="' . self::e(meteovilleEngine::codeLabel($h['code'])) . '">' . meteovilleEngine::codeEmoji($h['code'], (bool) $h['day']) . '</div>';
      $full .= '<div class="jd-hh-temp">' . self::t($h['t']) . '</div>';
      $full .= '<div class="jd-hh-wind">' . ($h['wind'] !== null ? $h['wind'] . ' km/h<br>' . self::e($h['dir']) : '') . '</div>';
      if ($h['rain'] >= 0.1) $full .= '<div class="jd-hh-precip">💧 ' . meteovilleEngine::fmtNum($h['rain']) . 'mm</div>';
      $full .= '</div>';
    }
    $full .= '</div>';

    $full .= '<div class="jd-meteo-section"><span class="jd-meteo-section-lbl">Prévisions ' . count($w['days']) . ' jours</span><div class="jd-meteo-section-line"></div></div>';
    $full .= '<div class="jd-forecast-grid" style="grid-template-columns:repeat(' . max(1, count($w['days'])) . ',1fr)">';
    foreach ($w['days'] as $k => $d) {
      $full .= '<div class="jd-fc-card' . ($k === 0 ? ' today' : '') . '" title="' . self::e(meteovilleEngine::codeLabel($d['code'])) . '">';
      $full .= '<div class="jd-fc-day">' . self::e($d['label']) . '</div><div class="jd-fc-emoji">' . meteovilleEngine::codeEmoji($d['code']) . '</div>';
      $full .= '<div class="jd-fc-temps"><span class="jd-fc-high">' . self::t($d['tmax']) . '</span><span class="jd-fc-low">' . self::t($d['tmin']) . '</span></div>';
      $rain = $d['rain'] >= 0.1 ? '💧 ' . $mm($d['rain']) : ($d['prob'] !== null && $d['prob'] >= 30 ? '💧 ' . $d['prob'] . ' %' : '');
      $full .= '<div class="jd-fc-rain">' . $rain . '</div>';
      if ($d['rel']) $full .= '<div class="mv-rel mv-rel-' . $d['relClass'] . '" title="Écart des 51 membres ECMWF sur le max : ' . self::t($d['maxLo']) . ' à ' . self::t($d['maxHi']) . '">' . self::e($d['rel']) . '</div>';
      $full .= '</div>';
    }
    $full .= '</div>';

    $long = isset($w['long']) ? $w['long'] : array();
    if (count($long) > count($w['days'])) {
      $full .= '<div class="jd-meteo-section"><span class="jd-meteo-section-lbl">Tendance ' . count($long) . ' jours · fiabilité</span><div class="jd-meteo-section-line"></div></div><div class="jd-hourly-strip mv-long">';
      foreach ($long as $k => $d) {
        $range = $d['maxLo'] !== null ? self::t($d['maxLo']) . '–' . self::t($d['maxHi']) : '';
        $full .= '<div class="jd-hourly-card' . ($k === 0 ? ' now' : '') . '" title="' . self::e(meteovilleEngine::codeLabel($d['code'])) . ($range ? ' · max entre ' . $range . ' (80 % des membres)' : '') . '">';
        $full .= '<div class="jd-hh-time">' . self::e($k === 0 ? 'Auj.' : $d['label']) . '</div>';
        $full .= '<div class="jd-hh-icon">' . meteovilleEngine::codeEmoji($d['code']) . '</div>';
        $full .= '<div class="jd-hh-temp">' . self::t($d['tmax']) . ' <span class="mv-low">' . self::t($d['tmin']) . '</span></div>';
        if ($range) $full .= '<div class="jd-hh-wind">' . $range . '</div>';
        $rain = $d['rain'] >= 0.1 ? '💧 ' . meteovilleEngine::fmtNum($d['rain']) . 'mm' : ($d['prob'] !== null && $d['prob'] >= 30 ? '💧 ' . $d['prob'] . '%' : '');
        if ($rain) $full .= '<div class="jd-hh-precip">' . $rain . '</div>';
        if ($d['rel']) $full .= '<div class="mv-rel mv-rel-' . $d['relClass'] . '">' . self::e($d['rel']) . '</div>';
        $full .= '</div>';
      }
      $full .= '</div>';
    }

    $foot = array(self::e($w['model']));
    if ($w['correction'] !== null) $foot[] = 'corrigé de ' . ($w['correction'] >= 0 ? '+' : '−') . meteovilleEngine::fmtNum(abs($w['correction'])) . ' °C (' . self::e($w['station']) . ')';
    $foot[] = 'màj ' . self::e($w['updated']);
    $full .= '<div class="mv-foot">' . implode(' · ', $foot) . '</div></div>';

    return $band . $full;
  }
}

class meteovilleCmd extends cmd {
  public function dontRemoveCmd() {
    return true;
  }

  public function execute($_options = array()) {
    $eq = $this->getEqLogic();
    switch ($this->getLogicalId()) {
      case 'refresh':
        $eq->refreshWeather();
        break;
      case 'send':
        $eq->sendBulletin();
        break;
    }
  }
}
