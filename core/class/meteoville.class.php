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
  const NEAREST_TTL = 604800;     // nearest stations and data.gouv.fr resource ids: 7 days
  const FRESH_SECONDS = 600;      // a forecast younger than this is reused before sending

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
    'today_tmin' => array("Min aujourd'hui", 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MIN'),
    'today_tmax' => array("Max aujourd'hui", 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MAX'),
    'today_rain' => array("Pluie aujourd'hui", 'info', 'numeric', 'mm', 0, ''),
    'today_rain_prob' => array("Probabilité pluie aujourd'hui", 'info', 'numeric', '%', 0, ''),
    'today_wind' => array("Vent max aujourd'hui", 'info', 'numeric', 'km/h', 0, ''),
    'today_gust' => array("Rafales max aujourd'hui", 'info', 'numeric', 'km/h', 0, ''),
    'today_condition' => array("Conditions aujourd'hui", 'info', 'string', '', 0, ''),
    'today_code' => array("Code météo aujourd'hui", 'info', 'numeric', '', 0, ''),
    'tomorrow_tmin' => array('Min demain', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MIN_1'),
    'tomorrow_tmax' => array('Max demain', 'info', 'numeric', '°C', 1, 'WEATHER_TEMPERATURE_MAX_1'),
    'tomorrow_rain' => array('Pluie demain', 'info', 'numeric', 'mm', 0, ''),
    'tomorrow_rain_prob' => array('Probabilité pluie demain', 'info', 'numeric', '%', 0, ''),
    'tomorrow_wind' => array('Vent max demain', 'info', 'numeric', 'km/h', 0, ''),
    'tomorrow_gust' => array('Rafales max demain', 'info', 'numeric', 'km/h', 0, ''),
    'tomorrow_condition' => array('Conditions demain', 'info', 'string', '', 1, 'WEATHER_CONDITION_1'),
    'tomorrow_code' => array('Code météo demain', 'info', 'numeric', '', 0, 'WEATHER_CONDITION_ID_1'),
    'sunrise' => array('Lever du soleil', 'info', 'string', '', 0, 'WEATHER_SUNRISE'),
    'sunset' => array('Coucher du soleil', 'info', 'string', '', 0, 'WEATHER_SUNSET'),
    'uv' => array('Indice UV max', 'info', 'numeric', '', 0, ''),
    'station_name' => array('Station', 'info', 'string', '', 0, ''),
    'station_temp' => array('Température mesurée', 'info', 'numeric', '°C', 0, ''),
    'station_time' => array('Heure de la mesure', 'info', 'string', '', 0, ''),
    'correction' => array('Correction appliquée', 'info', 'numeric', '°C', 0, ''),
    'model' => array('Modèle', 'info', 'string', '', 0, ''),
    'bulletin' => array('Bulletin', 'info', 'string', '', 0, ''),
    'bulletin_today' => array("Bulletin aujourd'hui", 'info', 'string', '', 0, ''),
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
        log::add(__CLASS__, 'error', $eq->getHumanName() . ' : ' . $e->getMessage());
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
    if ($this->getConfiguration('correction') === '') $this->setConfiguration('correction', 1);
    if ($this->getConfiguration('emoji') === '') $this->setConfiguration('emoji', 1);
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
        $cmd->setName($name); // not through __(): it would drop the apostrophes
        $cmd->setIsVisible($visible);
        $cmd->setOrder($order);
        if ($generic !== '') $cmd->setGeneric_type($generic);
        if ($type === 'info' && $subType === 'numeric' && $unit === '°C') $cmd->setIsHistorized(1);
      }
      $cmd->setType($type);
      $cmd->setSubType($subType);
      $cmd->setUnite($unit);
      $cmd->save();
      $order++;
    }
    // settings changed: forget the station scores and fetch now (errors are only logged)
    cache::delete('meteoville::station::' . $this->getId());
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
      $models = array('shortRange' => $short, 'fallback' => 'best_match');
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

    $ids = array_values(array_unique(array($city['models']['shortRange'], $city['models']['fallback'])));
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

  /** Fetch the forecast, update every info command. Returns [forecast, station, nowKey]. */
  public function refreshWeather() {
    if (!$this->isConfigured()) throw new Exception(__('Ville non configurée', __FILE__));
    $city = $this->city();
    $engine = $this->engine();
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' : prévisions ' . $city['name'] . ' (' . $city['lat'] . ', ' . $city['lon'] . ') modèle ' . $city['models']['shortRange']);
    $forecast = $engine->fetchForecast($city, 3);

    // the station is shown even when the correction is off
    $correct = (bool) $this->getConfiguration('correction', 1);
    $station = $this->stationData($engine, $city);
    $corrected = $correct && $station && $station['scores'];
    if ($corrected) $forecast = meteovilleEngine::applyCorrection($forecast, $station['scores']);

    $nowKey = meteovilleEngine::localHourKey($forecast);
    foreach (meteovilleEngine::summary($forecast, $nowKey) as $logicalId => $value) {
      if ($logicalId === 'model_now') continue;
      $this->checkAndUpdateCmd($logicalId, $value);
    }
    $model = $city['models']['shortRange'];
    $this->checkAndUpdateCmd('model', meteovilleEngine::modelName($model));
    $this->checkAndUpdateCmd('correction', $corrected ? round(-meteovilleEngine::correctionFor($station['scores'], $model), 1) : 0);
    if ($station) {
      $this->checkAndUpdateCmd('station_name', $station['station']['name']);
      $this->checkAndUpdateCmd('station_temp', $station['last']['t']);
      $this->checkAndUpdateCmd('station_time', meteovilleEngine::hhmm(meteovilleEngine::utcToLocal($station['last']['time'], $forecast['utcOffset'])));
    }

    $opts = array('name' => $city['name'], 'station' => $station, 'corrected' => $corrected, 'emoji' => (bool) $this->getConfiguration('emoji', 1));
    $this->checkAndUpdateCmd('bulletin', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'auto')));
    $this->checkAndUpdateCmd('bulletin_today', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'today')));
    $this->checkAndUpdateCmd('bulletin_tomorrow', meteovilleEngine::bulletin($forecast, $nowKey, $opts + array('mode' => 'tomorrow')));
    $this->checkAndUpdateCmd('updated', date('d/m/Y H:i'));
    $this->setCache('lastRefresh', time());
    $this->refreshWidget();
    return array($forecast, $station, $nowKey);
  }

  /** Send the bulletin chosen in the equipment to every configured message command. */
  public function sendBulletin() {
    if (time() - (int) $this->getCache('lastRefresh', 0) > self::FRESH_SECONDS) $this->refreshWeather();
    $mode = $this->getConfiguration('send_mode', 'auto');
    $logicalId = $mode === 'today' ? 'bulletin_today' : ($mode === 'tomorrow' ? 'bulletin_tomorrow' : 'bulletin');
    $cmd = $this->getCmd('info', $logicalId);
    $text = is_object($cmd) ? $cmd->execCmd() : '';
    if ($text === '') throw new Exception('bulletin vide');
    $targets = array_filter(array_map('trim', explode('&&', $this->getConfiguration('send_cmd', ''))));
    if (!$targets) throw new Exception("aucune commande d'envoi configurée");
    $title = $this->getConfiguration('send_title', '');
    foreach ($targets as $target) {
      $target = cmd::byId(str_replace('#', '', cmd::humanReadableToCmd($target)));
      if (!is_object($target)) {
        log::add(__CLASS__, 'error', $this->getHumanName() . ' : commande d\'envoi introuvable');
        continue;
      }
      log::add(__CLASS__, 'info', $this->getHumanName() . ' : envoi du bulletin vers ' . $target->getHumanName());
      $target->execCmd(array('title' => $title, 'message' => $text));
    }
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
