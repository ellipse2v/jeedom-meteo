<?php

/* Weather engine of the meteoville plugin.
 *
 * Port of the logic of the static weather site (ellipse2v/meteo): Open-Meteo forecast with two
 * models merged value by value, station observations (Météo-France on data.gouv.fr, Veðurstofa
 * Íslands), model bias at the station and temperature correction, French text bulletin.
 *
 * Pure PHP with no Jeedom dependency, so it can be tested on its own (see tests/). HTTP goes
 * through an injectable callable: function (string $url): array (decoded JSON), throws on error.
 *
 * Times: Open-Meteo forecast times are in the city's local time (timezone=auto); observation
 * times and model values at the station are in UTC. Keys look like "YYYY-MM-DDTHH:00".
 */

class meteovilleEngine {
  // Hours after which the last station measurement is left out of the bulletin (same rule as the site)
  const MAX_MEASURE_AGE = 3;
  const FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';
  const ENSEMBLE_URL = 'https://ensemble-api.open-meteo.com/v1/ensemble';
  const MF_DATASET = '6569b4473bedf2e7abad3b72'; // "Données climatologiques de base - horaires"
  const DATAGOUV_RESOURCES = 'https://www.data.gouv.fr/api/2/datasets/6569b4473bedf2e7abad3b72/resources/';
  const TABULAR = 'https://tabular-api.data.gouv.fr/api/resources';
  const GEO_API = 'https://geo.api.gouv.fr/communes';
  const IMO_API = 'https://api.vedur.is/weather';
  // Météo-France vigilance map (portail-api.meteofrance.fr, free key sent in the "apikey" header)
  const VIGILANCE_URL = 'https://public-api.meteofrance.fr/public/DPVigilance/v1/cartevigilance/encours';
  const VIGILANCE_PHENOMENA = array(
    1 => 'vent violent', 2 => 'pluie-inondation', 3 => 'orages', 4 => 'crues', 5 => 'neige-verglas',
    6 => 'canicule', 7 => 'grand froid', 8 => 'avalanches', 9 => 'vagues-submersion',
  );
  const VIGILANCE_COLORS = array(1 => 'verte', 2 => 'jaune', 3 => 'orange', 4 => 'rouge');
  const VIGILANCE_EMOJI = array(1 => '🟢', 2 => '🟡', 3 => '🟠', 4 => '🔴');
  const MAX_DISTANCE_KM = 25;
  const MAX_CORRECTION = 5;
  const USER_AGENT = 'jeedom-meteoville/1.0';

  const HOURLY = array(
    'temperature_2m', 'apparent_temperature', 'relative_humidity_2m', 'precipitation',
    'precipitation_probability', 'weather_code', 'cloud_cover', 'wind_speed_10m',
    'wind_direction_10m', 'wind_gusts_10m', 'is_day',
  );
  const DAILY = array(
    'weather_code', 'temperature_2m_max', 'temperature_2m_min', 'apparent_temperature_max',
    'apparent_temperature_min', 'precipitation_sum', 'precipitation_probability_max',
    'precipitation_hours', 'wind_speed_10m_max', 'wind_gusts_10m_max',
    'wind_direction_10m_dominant', 'sunrise', 'sunset', 'uv_index_max',
  );

  // Same list as models.js of the site.
  const MODELS = array(
    'meteofrance_seamless' => 'Météo-France AROME/ARPEGE',
    'meteofrance_arome_france_hd' => 'Météo-France AROME HD (1,5 km)',
    'meteofrance_arpege_europe' => 'Météo-France ARPEGE Europe',
    'icon_d2' => 'DWD ICON-D2 (2 km)',
    'icon_eu' => 'DWD ICON-EU',
    'meteoswiss_icon_ch1' => 'MeteoSwiss ICON-CH1 (1 km)',
    'italia_meteo_arpae_icon_2i' => 'ItaliaMeteo ICON-2I',
    'dmi_harmonie_arome_europe' => 'DMI HARMONIE AROME (2 km, Islande et nord)',
    'ecmwf_ifs025' => 'ECMWF IFS',
    'ecmwf_aifs025_single' => 'ECMWF AIFS (IA)',
    'ukmo_seamless' => 'Met Office UKMO',
    'gfs_seamless' => 'NOAA GFS',
  );

  const DEFAULT_MODELS = array('shortRange' => 'meteofrance_seamless', 'fallback' => 'best_match', 'ensemble' => 'ecmwf_ifs025');

  const PROVIDERS = array(
    'meteofrance' => 'Météo-France',
    'imo' => 'Veðurstofa Íslands',
  );

  // WMO code => [French label, kind]
  const CODES = array(
    0 => array('Ciel dégagé', 'clear'), 1 => array('Peu nuageux', 'partly'),
    2 => array('Partiellement nuageux', 'partly'), 3 => array('Couvert', 'cloud'),
    45 => array('Brouillard', 'fog'), 48 => array('Brouillard givrant', 'fog'),
    51 => array('Bruine faible', 'drizzle'), 53 => array('Bruine', 'drizzle'), 55 => array('Bruine forte', 'drizzle'),
    56 => array('Bruine verglaçante', 'sleet'), 57 => array('Bruine verglaçante forte', 'sleet'),
    61 => array('Pluie faible', 'rain'), 63 => array('Pluie', 'rain'), 65 => array('Pluie forte', 'rain'),
    66 => array('Pluie verglaçante', 'sleet'), 67 => array('Pluie verglaçante forte', 'sleet'),
    71 => array('Neige faible', 'snow'), 73 => array('Neige', 'snow'), 75 => array('Neige forte', 'snow'),
    77 => array('Grains de neige', 'snow'),
    80 => array('Averses faibles', 'showers'), 81 => array('Averses', 'showers'), 82 => array('Averses violentes', 'showers'),
    85 => array('Averses de neige', 'snow'), 86 => array('Fortes averses de neige', 'snow'),
    95 => array('Orage', 'storm'), 96 => array('Orage avec grêle', 'storm'), 99 => array('Orage avec forte grêle', 'storm'),
  );

  const EMOJI = array(
    'clear' => '☀️', 'night' => '🌙', 'partly' => '⛅', 'cloud' => '☁️', 'fog' => '🌫️', 'drizzle' => '🌦️',
    'rain' => '🌧️', 'showers' => '🌦️', 'sleet' => '🌨️', 'snow' => '❄️', 'storm' => '⛈️',
  );

  // Parts of the day used by the site: [label, first hour, last hour]
  const PERIODS = array(
    array('Matin', 6, 11), array('Midi', 12, 13), array('Après-midi', 14, 18), array('Soirée', 19, 23),
  );

  /** @var callable */
  private $http;

  /** Problems met while looking for a usable station (for the log). */
  public $errors = array();

  public function __construct($http = null) {
    $this->http = $http ?: array(__CLASS__, 'httpGetJson');
  }

  public static function httpGetJson($url, $headers = array()) {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
      CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30,
      CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => self::USER_AGENT,
      CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json'), $headers),
    ));
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $host = parse_url($url, PHP_URL_HOST);
    if ($body === false) throw new Exception($host . ' : ' . $err);
    $json = json_decode($body, true);
    if ($code < 200 || $code >= 300) {
      $reason = is_array($json) && isset($json['reason']) ? ' ' . $json['reason'] : '';
      throw new Exception($host . ' : HTTP ' . $code . $reason);
    }
    if (!is_array($json)) throw new Exception($host . ' : réponse JSON invalide');
    return $json;
  }

  private function get($url, $headers = array()) {
    return $headers ? call_user_func($this->http, $url, $headers) : call_user_func($this->http, $url);
  }

  private static function query($params) {
    $out = array();
    foreach ($params as $k => $v) {
      if ($v === null) continue;
      $out[] = $k . '=' . rawurlencode(is_array($v) ? implode(',', $v) : (string) $v);
    }
    return implode('&', $out);
  }

  // ---------- cities.json ----------

  /** Countries and cities of a cities.json file (same format as the site), models cascaded. */
  public static function loadCities($file) {
    $raw = json_decode(@file_get_contents($file), true);
    if (!is_array($raw)) return array();
    $models = self::cascadeModels(isset($raw['models']) ? $raw['models'] : null, self::DEFAULT_MODELS);
    $groups = isset($raw['countries']) && is_array($raw['countries']) ? $raw['countries'] : array();
    if (isset($raw['cities']) && is_array($raw['cities'])) $groups[] = array('id' => 'autres', 'name' => 'Autres', 'cities' => $raw['cities']);
    $countries = array();
    foreach ($groups as $g) {
      if (!isset($g['id'], $g['name']) || !preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $g['id'])) continue;
      $gm = self::cascadeModels(isset($g['models']) ? $g['models'] : null, $models);
      $cities = array();
      foreach ((isset($g['cities']) ? $g['cities'] : array()) as $c) {
        if (!isset($c['id'], $c['name'], $c['lat'], $c['lon'])) continue;
        $city = array(
          'id' => $c['id'], 'name' => $c['name'], 'lat' => (float) $c['lat'], 'lon' => (float) $c['lon'],
          'models' => self::cascadeModels(isset($c['models']) ? $c['models'] : null, $gm),
        );
        if (isset($c['elevation']) && is_numeric($c['elevation'])) $city['elevation'] = (float) $c['elevation'];
        if (isset($c['stations']) && is_array($c['stations'])) $city['stations'] = $c['stations'];
        $cities[] = $city;
      }
      $countries[] = array('id' => $g['id'], 'name' => $g['name'], 'models' => $gm, 'cities' => $cities);
    }
    return $countries;
  }

  private static function cascadeModels($raw, $base) {
    $out = $base;
    if (is_array($raw)) {
      foreach (array_keys(self::DEFAULT_MODELS) as $k) {
        if (isset($raw[$k]) && preg_match('/^[a-z0-9_]{1,64}$/', $raw[$k])) $out[$k] = $raw[$k];
      }
    }
    return $out;
  }

  public static function modelName($id) {
    if (isset(self::MODELS[$id])) return self::MODELS[$id];
    if ($id === 'best_match') return 'meilleur modèle Open-Meteo';
    return (string) $id;
  }

  // ---------- forecast ----------

  /** Merge "variable_model" series into one series per variable; source[i] = model of sourceVar. */
  public static function mergeModels($block, $vars, $models, $sourceVar) {
    $out = array('time' => $block['time']);
    $source = array();
    $multi = count($models) > 1;
    foreach ($vars as $v) {
      $series = array();
      foreach ($models as $m) {
        $key = $multi ? $v . '_' . $m : $v;
        $series[] = isset($block[$key]) ? $block[$key] : array();
      }
      $values = array();
      foreach ($block['time'] as $i => $t) {
        $val = null;
        foreach ($series as $k => $s) {
          if (isset($s[$i]) && $s[$i] !== null) {
            $val = $s[$i];
            if ($v === $sourceVar) $source[$i] = $models[$k];
            break;
          }
        }
        $values[] = $val;
      }
      $out[$v] = $values;
    }
    $out['source'] = $source;
    return $out;
  }

  /** $city: lat, lon, elevation?, models {shortRange, fallback}. */
  /** $pastDays: hours before today are also returned (for the past 24 h rain). */
  public function fetchForecast($city, $days = 3, $pastDays = 0) {
    $models = array_values(array_unique(array($city['models']['shortRange'], $city['models']['fallback'])));
    $url = self::FORECAST_URL . '?' . self::query(array(
      'latitude' => $city['lat'], 'longitude' => $city['lon'],
      'elevation' => isset($city['elevation']) ? $city['elevation'] : null,
      'hourly' => self::HOURLY, 'daily' => self::DAILY, 'models' => $models,
      'timezone' => 'auto', 'forecast_days' => $days, 'wind_speed_unit' => 'kmh',
      'past_days' => $pastDays ? $pastDays : null,
    ));
    $raw = $this->get($url);
    if (!isset($raw['hourly']['time'], $raw['daily']['time'])) throw new Exception('Open-Meteo : réponse incomplète');
    return array(
      'timezone' => isset($raw['timezone']) ? $raw['timezone'] : 'UTC',
      'utcOffset' => isset($raw['utc_offset_seconds']) ? (int) $raw['utc_offset_seconds'] : 0,
      'elevation' => isset($raw['elevation']) ? $raw['elevation'] : null,
      'models' => $models,
      'hourly' => self::mergeModels($raw['hourly'], self::HOURLY, $models, 'temperature_2m'),
      'daily' => self::mergeModels($raw['daily'], self::DAILY, $models, 'temperature_2m_max'),
    );
  }

  private static function quantile($sorted, $q) {
    $n = count($sorted);
    if (!$n) return null;
    $pos = ($n - 1) * $q;
    $lo = (int) floor($pos);
    $hi = (int) ceil($pos);
    return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($pos - $lo);
  }

  /**
   * Daily statistics over the ensemble members (same as the site): percentiles of Tmin / Tmax /
   * rain and the share of members with at least 1 mm. Keyed by local date.
   */
  public function fetchEnsemble($city, $days = 15) {
    $url = self::ENSEMBLE_URL . '?' . self::query(array(
      'latitude' => $city['lat'], 'longitude' => $city['lon'],
      'elevation' => isset($city['elevation']) ? $city['elevation'] : null,
      'hourly' => array('temperature_2m', 'precipitation'), 'models' => $city['models']['ensemble'],
      'timezone' => 'auto', 'forecast_days' => $days,
    ));
    $raw = $this->get($url);
    $h = $raw['hourly'];
    $tempKeys = array_values(array_filter(array_keys($h), function ($k) { return strpos($k, 'temperature_2m') === 0; }));
    $byDay = array();
    foreach ($h['time'] as $i => $t) $byDay[substr($t, 0, 10)][] = $i;
    $out = array();
    foreach ($byDay as $date => $idx) {
      if (count($idx) !== 24) continue;
      $tmax = $tmin = $rain = array();
      foreach ($tempKeys as $tk) {
        $temps = array();
        foreach ($idx as $i) if (isset($h[$tk][$i])) $temps[] = $h[$tk][$i];
        if (count($temps) < 20) continue;
        $tmax[] = max($temps);
        $tmin[] = min($temps);
        $pk = str_replace('temperature_2m', 'precipitation', $tk);
        if (isset($h[$pk])) {
          $sum = 0;
          foreach ($idx as $i) $sum += isset($h[$pk][$i]) ? $h[$pk][$i] : 0;
          $rain[] = $sum;
        }
      }
      if (!$tmax) continue;
      sort($tmax);
      sort($tmin);
      sort($rain);
      $wet = count(array_filter($rain, function ($r) { return $r >= 1; }));
      $out[$date] = array(
        'members' => count($tmax),
        'tmax' => array('p10' => self::quantile($tmax, 0.1), 'p50' => self::quantile($tmax, 0.5), 'p90' => self::quantile($tmax, 0.9)),
        'tmin' => array('p10' => self::quantile($tmin, 0.1), 'p50' => self::quantile($tmin, 0.5), 'p90' => self::quantile($tmin, 0.9)),
        'rain' => array('p50' => self::quantile($rain, 0.5), 'p90' => self::quantile($rain, 0.9)),
        'rainProb' => $rain ? (int) round(100 * $wet / count($rain)) : null,
      );
    }
    return $out;
  }

  /** Shift the ensemble temperatures by the correction of the ensemble model. */
  public static function correctEnsemble($ens, $scores, $model) {
    $c = self::correctionFor($scores, $model);
    if (!$ens || !$c) return $ens;
    foreach ($ens as $date => $e) {
      foreach (array('tmax', 'tmin') as $k) {
        foreach ($e[$k] as $q => $v) $ens[$date][$k][$q] = $v - $c;
      }
    }
    return $ens;
  }

  /** Reliability from the spread of the ensemble's daily maximum (10th to 90th percentile), as on the site. */
  public static function reliability($e) {
    if (!$e) return null;
    $spread = $e['tmax']['p90'] - $e['tmax']['p10'];
    if ($spread < 3) return array('Bonne', 'good', $spread);
    if ($spread < 6) return array('Moyenne', 'mid', $spread);
    return array('Faible', 'low', $spread);
  }

  // ---------- stations ----------

  public static function distanceKm($lat1, $lon1, $lat2, $lon2) {
    $r = M_PI / 180;
    $a = pow(sin(($lat2 - $lat1) * $r / 2), 2) + cos($lat1 * $r) * cos($lat2 * $r) * pow(sin(($lon2 - $lon1) * $r / 2), 2);
    return 2 * 6371 * asin(sqrt($a));
  }

  public static function providerFor($city) {
    $lat = $city['lat'];
    $lon = $city['lon'];
    if ($lat > 41 && $lat < 51.2 && $lon > -5.3 && $lon < 9.7) return 'meteofrance';
    if ($lat > 63 && $lat < 67 && $lon > -25 && $lon < -13) return 'imo';
    return null;
  }

  private static function mfDepartement($id) {
    return substr(str_pad((string) $id, 8, '0', STR_PAD_LEFT), 0, 2);
  }

  private $mfResources = array();
  private $imoStations = null;

  /** Id of the data.gouv.fr resource holding the latest hourly file of a département. */
  public function mfResource($dep) {
    if (isset($this->mfResources[$dep])) return $this->mfResources[$dep];
    $prefix = 'HOR_departement_' . $dep . '_periode_';
    $j = $this->get(self::DATAGOUV_RESOURCES . '?q=' . rawurlencode($prefix) . '&page_size=50');
    $best = null;
    foreach ((isset($j['data']) ? $j['data'] : array()) as $r) {
      if (!isset($r['title']) || strpos($r['title'], $prefix) !== 0) continue;
      if ($best === null || strcmp($r['title'], $best['title']) > 0) $best = $r;
    }
    if ($best === null) throw new Exception('Météo-France : pas de fichier horaire pour le département ' . $dep);
    return $this->mfResources[$dep] = $best['id'];
  }

  /** Lets the caller provide resource ids it cached itself (département => id). */
  public function setMfResources($map) {
    if (is_array($map)) $this->mfResources = $map + $this->mfResources;
  }

  public function getMfResources() {
    return $this->mfResources;
  }

  private function mfRows($dep, $params) {
    $rid = $this->mfResource($dep);
    $j = $this->get(self::TABULAR . '/' . $rid . '/data/?' . http_build_query($params));
    return isset($j['data']) ? $j['data'] : array();
  }

  private function mfNearest($city) {
    $communes = $this->get(self::GEO_API . '?lat=' . $city['lat'] . '&lon=' . $city['lon'] . '&fields=codeDepartement&format=json');
    $dep = isset($communes[0]['codeDepartement']) ? $communes[0]['codeDepartement'] : null;
    if (!$dep) return array();
    $rows = $this->mfRows(preg_match('/^2[AB]$/', $dep) ? '20' : $dep, array('AAAAMMJJHH__sort' => 'desc', 'page_size' => 200));
    $seen = array();
    foreach ($rows as $r) {
      if (isset($seen[$r['NUM_POSTE']]) || !isset($r['T'])) continue;
      $seen[$r['NUM_POSTE']] = array(
        'provider' => 'meteofrance', 'id' => (string) $r['NUM_POSTE'], 'name' => $r['NOM_USUEL'],
        'lat' => $r['LAT'], 'lon' => $r['LON'], 'elevation' => $r['ALTI'],
      );
    }
    return array_values($seen);
  }

  private function mfObservations(&$station, $hours) {
    $rows = $this->mfRows(self::mfDepartement($station['id']), array(
      'NUM_POSTE__exact' => $station['id'], 'AAAAMMJJHH__sort' => 'desc', 'page_size' => min(200, $hours),
    ));
    if ($rows && !isset($station['lat'])) {
      $station += array('name' => $rows[0]['NOM_USUEL'], 'lat' => $rows[0]['LAT'], 'lon' => $rows[0]['LON'], 'elevation' => $rows[0]['ALTI']);
    }
    $obs = array();
    foreach (array_reverse($rows) as $r) {
      $k = (string) $r['AAAAMMJJHH'];
      $obs[] = array(
        'time' => substr($k, 0, 4) . '-' . substr($k, 4, 2) . '-' . substr($k, 6, 2) . 'T' . substr($k, 8, 2) . ':00', // UTC
        't' => self::num($r, 'T'), 'rain' => self::num($r, 'RR1'),
        'wind' => isset($r['FF']) ? $r['FF'] * 3.6 : null, 'gust' => isset($r['FXI']) ? $r['FXI'] * 3.6 : null,
        'dir' => self::num($r, 'DD'), 'rh' => self::num($r, 'U'),
      );
    }
    return $obs;
  }

  private static function num($row, $key) {
    return isset($row[$key]) && is_numeric($row[$key]) ? (float) $row[$key] : null;
  }

  public function imoStationList() {
    if ($this->imoStations === null) $this->imoStations = $this->get(self::IMO_API . '/stations?active=true');
    return $this->imoStations;
  }

  private function imoNearest() {
    $out = array();
    foreach ($this->imoStationList() as $s) {
      if (!isset($s['type']) || $s['type'] !== 'sj') continue; // automatic stations, hourly
      $out[] = array('provider' => 'imo', 'id' => (string) $s['station'], 'name' => $s['name'], 'lat' => $s['lat'], 'lon' => $s['lon'],
        'elevation' => isset($s['ele']) ? $s['ele'] : null, 'owner' => isset($s['owner']) ? $s['owner'] : null);
    }
    return $out;
  }

  private function imoObservations(&$station, $hours) {
    if (!isset($station['lat'])) {
      foreach ($this->imoStationList() as $s) {
        if ((string) $s['station'] === (string) $station['id']) {
          $station += array('name' => $s['name'], 'lat' => $s['lat'], 'lon' => $s['lon'], 'elevation' => isset($s['ele']) ? $s['ele'] : null);
          break;
        }
      }
    }
    $from = gmdate('Y-m-d\TH:00:00', time() - $hours * 3600);
    $rows = $this->get(self::IMO_API . '/observations/aws/hour?station_id=' . rawurlencode($station['id']) . '&parameters=basic&format=json&day_from=' . $from);
    $obs = array();
    foreach ($rows as $r) {
      $obs[] = array(
        'time' => substr($r['time'], 0, 16), // UTC
        't' => self::num($r, 't'), 'rain' => self::num($r, 'r'),
        'wind' => isset($r['f']) ? $r['f'] * 3.6 : null, 'gust' => isset($r['fg']) ? $r['fg'] * 3.6 : null,
        'dir' => self::num($r, 'd'), 'rh' => self::num($r, 'rh'),
      );
    }
    return $obs;
  }

  /** Stations of a city (pinned ones, or the nearest within 25 km), nearest first, with distance. */
  public function cityStations($city) {
    $list = isset($city['stations']) && $city['stations'] ? $city['stations'] : null;
    if (!$list) {
      $provider = self::providerFor($city);
      $all = $provider === 'meteofrance' ? $this->mfNearest($city) : ($provider === 'imo' ? $this->imoNearest() : array());
      $list = array();
      foreach ($all as $s) {
        $s['distance'] = self::distanceKm($city['lat'], $city['lon'], $s['lat'], $s['lon']);
        if ($s['distance'] <= self::MAX_DISTANCE_KM) $list[] = $s;
      }
      usort($list, function ($a, $b) { return $a['distance'] < $b['distance'] ? -1 : 1; });
      $list = array_slice($list, 0, 3);
    }
    foreach ($list as &$s) {
      $s['id'] = (string) $s['id'];
      if (!isset($s['distance']) && isset($s['lat'], $s['lon'])) $s['distance'] = self::distanceKm($city['lat'], $city['lon'], $s['lat'], $s['lon']);
    }
    return $list;
  }

  /** Hourly observations of the last hours, oldest first, UTC keys. The station may be completed (name, position). */
  public function fetchObservations(&$station, $hours = 96) {
    $obs = $station['provider'] === 'imo' ? $this->imoObservations($station, $hours) : $this->mfObservations($station, $hours);
    return array_values(array_filter($obs, function ($o) { return $o['t'] !== null || $o['rain'] !== null; }));
  }

  /** Temperature of each model at the station over the last days, UTC. */
  public function fetchModelsAtStation($station, $modelIds, $pastDays = 3, $var = 'temperature_2m') {
    $q = array(
      'latitude' => $station['lat'], 'longitude' => $station['lon'], 'hourly' => $var,
      'models' => $modelIds, 'past_days' => $pastDays, 'forecast_days' => 1, 'timezone' => 'GMT',
      'elevation' => isset($station['elevation']) ? $station['elevation'] : null,
    );
    $raw = $this->get(self::FORECAST_URL . '?' . self::query($q));
    $series = array();
    foreach ($modelIds as $m) {
      $key = count($modelIds) > 1 ? $var . '_' . $m : $var;
      if (!isset($raw['hourly'][$key])) continue;
      $v = $raw['hourly'][$key];
      if (count(array_filter($v, function ($x) { return $x !== null; }))) $series[$m] = $v;
    }
    return array('time' => $raw['hourly']['time'], 'series' => $series);
  }

  // Local time of day bands used to refine the correction with a long history (same as the site)
  const BANDS = array('nuit', 'matin', 'après-midi', 'soir');
  const LONG_MIN_HOURS = 168;  // 7 days of measurements before using the time-of-day correction
  const BAND_MIN_HOURS = 30;

  /**
   * Mean error (bias) and mean absolute error of each model; at least 12 matching hours.
   * With $offsetSec (UTC offset of the city), the bias is also given per band of 6 local hours.
   */
  public static function scoreModels($obs, $atStation, $nowUtc, $offsetSec = null) {
    $measured = array();
    foreach ($obs as $o) {
      if ($o['t'] !== null && strcmp($o['time'], $nowUtc) <= 0) $measured[$o['time']] = $o['t'];
    }
    $scores = array();
    foreach ($atStation['series'] as $m => $values) {
      $errors = array();
      $bands = array(array(0, 0), array(0, 0), array(0, 0), array(0, 0));
      foreach ($atStation['time'] as $i => $t) {
        if (!isset($measured[$t]) || !isset($values[$i])) continue;
        $e = $values[$i] - $measured[$t];
        $errors[] = $e;
        if ($offsetSec !== null) {
          $b = intdiv(((((int) substr($t, 11, 2) + (int) round($offsetSec / 3600)) % 24) + 24) % 24, 6);
          $bands[$b][0]++;
          $bands[$b][1] += $e;
        }
      }
      $n = count($errors);
      if ($n < 12) continue;
      $bias = array_sum($errors) / $n;
      $abs = 0;
      $absCorr = 0;
      foreach ($errors as $e) {
        $abs += abs($e);
        $absCorr += abs($e - $bias);
      }
      $scores[$m] = array('n' => $n, 'bias' => $bias, 'mae' => $abs / $n, 'maeCorrected' => $absCorr / $n);
      if ($offsetSec !== null) {
        $scores[$m]['bands'] = array_map(function ($b) {
          return array('n' => $b[0], 'bias' => $b[0] ? $b[1] / $b[0] : null);
        }, $bands);
      }
    }
    return $scores;
  }

  /**
   * Correction at a local hour: the recent bias sets the level; with a long history ($long, scores
   * with bands), the model's usual error at that time of day compared with its mean is added.
   */
  public static function correctionAt($scores, $long, $model, $hour) {
    $recent = isset($scores[$model]) ? $scores[$model] : null;
    $l = isset($long[$model]) ? $long[$model] : null;
    $c = $recent ? $recent['bias'] : ($l ? $l['bias'] : 0.0);
    $band = $l && isset($l['bands'][intdiv($hour, 6)]) ? $l['bands'][intdiv($hour, 6)] : null;
    if ($l && $l['n'] >= self::LONG_MIN_HOURS && $band && $band['n'] >= self::BAND_MIN_HOURS) $c += $band['bias'] - $l['bias'];
    return max(-self::MAX_CORRECTION, min(self::MAX_CORRECTION, $c));
  }

  /** Hourly means ("YYYY-MM-DDTHH:00" UTC => mean) of [unix time, value] points, oldest first. */
  public static function hourlyMeans($points) {
    $sum = array();
    foreach ($points as $p) {
      if (!is_numeric($p[1])) continue;
      $k = gmdate('Y-m-d\TH:00', (int) $p[0]);
      if (!isset($sum[$k])) $sum[$k] = array(0, 0);
      $sum[$k][0] += (float) $p[1];
      $sum[$k][1]++;
    }
    ksort($sum);
    $out = array();
    foreach ($sum as $k => $v) $out[] = array('time' => $k, 't' => $v[0] / $v[1], 'rain' => null);
    return $out;
  }

  /**
   * Scores of the models against a sensor at the city itself (a Jeedom command with history):
   * recent scores over the last 3 days and long scores, with time-of-day bands, over the whole history.
   * $obs: hourly means (hourlyMeans). Returns null without 12 hours of measurements.
   */
  public function sensorStation($city, $obs, $name, $modelIds, $offsetSec, $nowTs = null) {
    $nowTs = $nowTs === null ? time() : $nowTs;
    if (count($obs) < 12) return null;
    $days = (int) min(30, max(3, ceil(($nowTs - self::keyTs($obs[0]['time'])) / 86400)));
    $station = array('provider' => 'jeedom', 'id' => 'capteur', 'name' => $name, 'lat' => $city['lat'], 'lon' => $city['lon']);
    if (isset($city['elevation'])) $station['elevation'] = $city['elevation'];
    $atStation = $this->fetchModelsAtStation($station, $modelIds, $days);
    $nowUtc = gmdate('Y-m-d\TH:00', $nowTs);
    $recentFrom = gmdate('Y-m-d\TH:00', $nowTs - 3 * 86400);
    $recent = array_values(array_filter($obs, function ($o) use ($recentFrom) { return strcmp($o['time'], $recentFrom) >= 0; }));
    $scores = self::scoreModels($recent, $atStation, $nowUtc);
    $long = self::scoreModels($obs, $atStation, $nowUtc, $offsetSec);
    return array(
      'station' => $station, 'last' => end($obs), 'scores' => $scores ?: $long,
      'long' => $long, 'days' => (int) round(count($obs) / 24),
    );
  }

  /* ---------- local humidity and pressure ---------- */

  const MAX_RH_CORRECTION = 20;   // % of relative humidity
  const PRESSURE_FALL = 3.0;      // hPa in 3 hours: a fast fall, often before strong wind

  /** Scores of the models' relative humidity against the sensor over the last 3 days. */
  public function humidityScores($city, $obs, $modelIds, $nowTs = null) {
    $nowTs = $nowTs === null ? time() : $nowTs;
    $from = gmdate('Y-m-d\TH:00', $nowTs - 3 * 86400);
    $recent = array_values(array_filter($obs, function ($o) use ($from) { return strcmp($o['time'], $from) >= 0; }));
    if (count($recent) < 12) return null;
    $station = array('lat' => $city['lat'], 'lon' => $city['lon']);
    if (isset($city['elevation'])) $station['elevation'] = $city['elevation'];
    $at = $this->fetchModelsAtStation($station, $modelIds, 3, 'relative_humidity_2m');
    return self::scoreModels($recent, $at, gmdate('Y-m-d\TH:00', $nowTs)) ?: null;
  }

  /** Remove each model's humidity bias (at most 20 %), keeping values between 0 and 100 %. */
  public static function applyHumidityCorrection($forecast, $scores) {
    if (!$scores) return $forecast;
    $fallback = end($forecast['models']);
    $h = &$forecast['hourly'];
    foreach ($h['relative_humidity_2m'] as $i => $v) {
      if ($v === null) continue;
      $m = isset($h['source'][$i]) ? $h['source'][$i] : $fallback;
      if (!isset($scores[$m])) continue;
      $c = max(-self::MAX_RH_CORRECTION, min(self::MAX_RH_CORRECTION, $scores[$m]['bias']));
      $h['relative_humidity_2m'][$i] = (int) round(max(1, min(100, $v - $c)));
    }
    unset($h);
    return $forecast;
  }

  /** Dew point (°C, Magnus formula). */
  public static function dewPoint($t, $rh) {
    if ($t === null || $rh === null || $rh <= 0) return null;
    $g = log($rh / 100) + 17.62 * $t / (243.12 + $t);
    return 243.12 * $g / (17.62 - $g);
  }

  /**
   * Fog or white frost in the coming night (18h to 9h): air close to saturation, little wind;
   * frost when it is also at or below 1 °C. Returns [kind, first hour key, min temperature] or null.
   */
  public static function nightRisk($forecast, $nowKey) {
    $h = $forecast['hourly'];
    $start = substr($nowKey, 11, 2) < '09' ? substr($nowKey, 0, 10) . 'T00:00' : substr($nowKey, 0, 10) . 'T18:00';
    $end = substr($nowKey, 11, 2) < '09' ? substr($nowKey, 0, 10) . 'T09:00' : self::nextDay(substr($nowKey, 0, 10)) . 'T09:00';
    $fog = $frost = null;
    foreach ($h['time'] as $i => $t) {
      if (strcmp($t, $nowKey) < 0 || strcmp($t, $start) < 0 || strcmp($t, $end) > 0) continue;
      $temp = $h['temperature_2m'][$i];
      $td = self::dewPoint($temp, $h['relative_humidity_2m'][$i]);
      $wind = $h['wind_speed_10m'][$i];
      if ($td === null || $wind === null || $wind > 12 || ($h['precipitation'][$i] ?: 0) > 0) continue;
      if ($temp <= 1 && $temp - $td <= 2) {
        if ($frost === null) $frost = array('gelée blanche', $t, $temp);
        $frost[2] = min($frost[2], $temp);
      } elseif ($temp - $td <= 1 && $fog === null) {
        $fog = array('brouillard', $t, $temp);
      }
    }
    return $frost ?: $fog;
  }

  public static function nightRiskText($risk) {
    if (!$risk) return '';
    return ucfirst($risk[0]) . ' possible vers ' . (int) substr($risk[1], 11, 2) . 'h'
      . ($risk[0] === 'gelée blanche' ? ' (' . self::fmtTemp($risk[2]) . ')' : '');
  }

  /** Station pressure (hPa) reduced to sea level, so that it compares with weather maps. */
  public static function seaLevelPressure($p, $elevation, $t = 10.0) {
    if ($p === null || !$elevation) return $p;
    return $p * pow(1 - 0.0065 * $elevation / ($t + 0.0065 * $elevation + 273.15), -5.257);
  }

  /**
   * Pressure change over the last 3 hours from [unix time, hPa] points: [change, text] or null.
   * Thresholds of the usual barometric tendency scale.
   */
  public static function pressureTrend($points, $nowTs = null) {
    $nowTs = $nowTs === null ? time() : $nowTs;
    $pts = array_values(array_filter($points, function ($p) use ($nowTs) { return is_numeric($p[1]) && $p[0] <= $nowTs && $p[0] >= $nowTs - 4 * 3600; }));
    if (count($pts) < 2) return null;
    usort($pts, function ($a, $b) { return $a[0] - $b[0]; });
    $last = end($pts);
    $ref = null;
    foreach ($pts as $p) if ($p[0] <= $last[0] - 3 * 3600) $ref = $p;
    if ($ref === null) return null; // less than 3 hours of history
    $d = (float) $last[1] - (float) $ref[1];
    $a = abs($d);
    $txt = $a < 0.5 ? 'stable' : ($d > 0 ? 'en hausse' : 'en baisse') . ($a >= 6 ? ' très rapide' : ($a >= 3 ? ' rapide' : ($a < 1.5 ? ' lente' : '')));
    return array(round($d, 1), $txt);
  }

  private static function keyTs($k) {
    return gmmktime((int) substr($k, 11, 2), 0, 0, (int) substr($k, 5, 2), (int) substr($k, 8, 2), (int) substr($k, 0, 4));
  }

  public static function correctionFor($scores, $model) {
    if (!isset($scores[$model])) return 0.0;
    return max(-self::MAX_CORRECTION, min(self::MAX_CORRECTION, $scores[$model]['bias']));
  }

  /**
   * First station of the city with enough measurements, its last observation and the scores of
   * $modelIds. Returns null when no station is usable.
   */
  public function loadStation($city, $modelIds) {
    foreach ($this->cityStations($city) as $station) {
      try {
        $obs = $this->fetchObservations($station, 96);
        $temps = array_filter($obs, function ($o) { return $o['t'] !== null; });
        if (count($temps) < 12 || !isset($station['lat'])) {
          $this->errors[] = 'station ' . $station['provider'] . ' ' . $station['id'] . ' : ' . count($temps) . ' mesures de température seulement';
          continue;
        }
        $atStation = $this->fetchModelsAtStation($station, $modelIds, 3);
        $scores = self::scoreModels($obs, $atStation, gmdate('Y-m-d\TH:00'));
        $last = end($temps);
        return array('station' => $station, 'last' => $last, 'scores' => $scores);
      } catch (Exception $e) {
        $this->errors[] = 'station ' . $station['provider'] . ' ' . $station['id'] . ' : ' . $e->getMessage();
      }
    }
    return null;
  }

  /**
   * Subtract each model's bias from the temperatures it produced. With $long (scores with bands),
   * the correction depends on the local hour; daily maxima take the afternoon one, minima the night one.
   */
  public static function applyCorrection($forecast, $scores, $long = null) {
    if (!$scores) return $forecast;
    $fallback = end($forecast['models']);
    $fix = function ($values, $source, $hourOf) use ($scores, $long, $fallback) {
      foreach ($values as $i => $v) {
        if ($v === null) continue;
        $values[$i] = $v - self::correctionAt($scores, $long, isset($source[$i]) ? $source[$i] : $fallback, $hourOf($i));
      }
      return $values;
    };
    $times = $forecast['hourly']['time'];
    $hourOf = function ($i) use ($times) { return (int) substr($times[$i], 11, 2); };
    foreach (array('temperature_2m', 'apparent_temperature') as $v) {
      $forecast['hourly'][$v] = $fix($forecast['hourly'][$v], $forecast['hourly']['source'], $hourOf);
    }
    foreach (array('temperature_2m_max', 'apparent_temperature_max') as $v) {
      $forecast['daily'][$v] = $fix($forecast['daily'][$v], $forecast['daily']['source'], function () { return 15; });
    }
    foreach (array('temperature_2m_min', 'apparent_temperature_min') as $v) {
      $forecast['daily'][$v] = $fix($forecast['daily'][$v], $forecast['daily']['source'], function () { return 5; });
    }
    $forecast['corrected'] = true;
    return $forecast;
  }

  // ---------- summaries ----------

  /** Current local hour of the forecast's city, "YYYY-MM-DDTHH:00". */
  public static function localHourKey($forecast, $now = null) {
    $now = $now === null ? time() : $now;
    try {
      $d = new DateTime('@' . $now);
      $d->setTimezone(new DateTimeZone($forecast['timezone']));
      return $d->format('Y-m-d\TH:00');
    } catch (Exception $e) {
      return gmdate('Y-m-d\TH:00', $now + $forecast['utcOffset']);
    }
  }

  public static function utcToLocal($utcKey, $offsetSec) {
    $t = gmmktime((int) substr($utcKey, 11, 2), 0, 0, (int) substr($utcKey, 5, 2), (int) substr($utcKey, 8, 2), (int) substr($utcKey, 0, 4));
    return gmdate('Y-m-d\TH:00', $t + $offsetSec);
  }

  /** Whole hours from one "YYYY-MM-DDTHH:00" key to another (same time zone). */
  public static function hoursBetween($from, $to) {
    $t = function ($k) { return gmmktime((int) substr($k, 11, 2), 0, 0, (int) substr($k, 5, 2), (int) substr($k, 8, 2), (int) substr($k, 0, 4)); };
    return (int) round(($t($to) - $t($from)) / 3600);
  }

  public static function codeLabel($code) {
    return $code !== null && isset(self::CODES[(int) $code]) ? self::CODES[(int) $code][0] : '—';
  }

  public static function codeEmoji($code, $isDay = true) {
    $kind = $code !== null && isset(self::CODES[(int) $code]) ? self::CODES[(int) $code][1] : 'cloud';
    if ($kind === 'clear' && !$isDay) $kind = 'night';
    return self::EMOJI[$kind];
  }

  /** Most severe precipitation code if any, else the most frequent sky code. */
  public static function dominantCode($codes) {
    $valid = array_values(array_filter($codes, function ($c) { return $c !== null; }));
    if (!$valid) return null;
    $wet = array_filter($valid, function ($c) { return $c >= 51; });
    if ($wet) return max($wet);
    $counts = array_count_values(array_map('intval', $valid));
    uksort($counts, function ($a, $b) use ($counts) { return $counts[$b] - $counts[$a] ?: $b - $a; });
    return key($counts);
  }

  private static function hourIndex($forecast, $key) {
    $i = array_search($key, $forecast['hourly']['time'], true);
    return $i === false ? null : $i;
  }

  private static function dayIndex($forecast, $date) {
    $i = array_search($date, $forecast['daily']['time'], true);
    return $i === false ? null : $i;
  }

  /** Aggregate of hours [from, to] of a local day. */
  public static function periodStats($forecast, $date, $from, $to) {
    $h = $forecast['hourly'];
    $codes = $temps = $rain = $prob = $wind = $gust = array();
    $isDay = 0;
    for ($hour = $from; $hour <= $to; $hour++) {
      $i = self::hourIndex($forecast, sprintf('%sT%02d:00', $date, $hour));
      if ($i === null) continue;
      $codes[] = $h['weather_code'][$i];
      if ($h['temperature_2m'][$i] !== null) $temps[] = $h['temperature_2m'][$i];
      $rain[] = (float) $h['precipitation'][$i];
      if ($h['precipitation_probability'][$i] !== null) $prob[] = $h['precipitation_probability'][$i];
      if ($h['wind_speed_10m'][$i] !== null) $wind[] = $h['wind_speed_10m'][$i];
      if ($h['wind_gusts_10m'][$i] !== null) $gust[] = $h['wind_gusts_10m'][$i];
      $isDay += (int) $h['is_day'][$i];
    }
    if (!$temps) return null;
    return array(
      'code' => self::dominantCode($codes), 'tmin' => min($temps), 'tmax' => max($temps),
      'rain' => array_sum($rain), 'prob' => $prob ? max($prob) : null,
      'wind' => $wind ? max($wind) : null, 'gust' => $gust ? max($gust) : null,
      'isDay' => $isDay * 2 >= count($temps),
    );
  }

  public static function dayStats($forecast, $date) {
    $i = self::dayIndex($forecast, $date);
    if ($i === null) return null;
    $d = $forecast['daily'];
    return array(
      'date' => $date, 'code' => $d['weather_code'][$i], 'tmin' => $d['temperature_2m_min'][$i], 'tmax' => $d['temperature_2m_max'][$i],
      'rain' => $d['precipitation_sum'][$i], 'prob' => $d['precipitation_probability_max'][$i],
      'wind' => $d['wind_speed_10m_max'][$i], 'gust' => $d['wind_gusts_10m_max'][$i],
      'windDir' => $d['wind_direction_10m_dominant'][$i],
      'sunrise' => $d['sunrise'][$i], 'sunset' => $d['sunset'][$i], 'uv' => $d['uv_index_max'][$i],
      'model' => isset($d['source'][$i]) ? $d['source'][$i] : null,
    );
  }

  const DAYS_SHORT = array('Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam');

  /** Compact data for the widget: next 24 hours from now and up to $nDays days from today. */
  public static function widgetData($forecast, $nowKey, $nDays = 5, $ens = null, $nLong = 15) {
    $h = $forecast['hourly'];
    $start = self::hourIndex($forecast, $nowKey);
    if ($start === null) $start = 0;
    $hours = array();
    for ($i = $start; $i < min($start + 24, count($h['time'])); $i++) {
      if ($h['temperature_2m'][$i] === null) continue;
      $hours[] = array(
        'h' => (int) substr($h['time'][$i], 11, 2), 'code' => $h['weather_code'][$i], 'day' => (int) $h['is_day'][$i],
        't' => round($h['temperature_2m'][$i], 1), 'wind' => $h['wind_speed_10m'][$i] === null ? null : (int) round($h['wind_speed_10m'][$i]),
        'dir' => self::cardinal($h['wind_direction_10m'][$i]), 'rain' => $h['precipitation'][$i], 'prob' => $h['precipitation_probability'][$i],
      );
    }
    $days = array();
    $date = substr($nowKey, 0, 10);
    for ($k = 0; $k < max($nDays, $nLong); $k++) {
      $d = self::dayStats($forecast, $date);
      if ($d && $d['tmax'] !== null) {
        $t = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        $e = isset($ens[$date]) ? $ens[$date] : null;
        $rel = self::reliability($e);
        $days[] = array(
          'date' => $date, 'label' => $k === 0 ? "Aujourd'hui" : ($k === 1 ? 'Demain' : self::DAYS_SHORT[(int) gmdate('w', $t)] . ' ' . (int) gmdate('j', $t)),
          'code' => $d['code'], 'tmin' => round($d['tmin'], 1), 'tmax' => round($d['tmax'], 1), 'rain' => $d['rain'],
          'prob' => $d['prob'] !== null ? $d['prob'] : ($e ? $e['rainProb'] : null),
          'wind' => $d['wind'] === null ? null : (int) round($d['wind']), 'gust' => $d['gust'] === null ? null : (int) round($d['gust']),
          'rel' => $rel ? $rel[0] : null, 'relClass' => $rel ? $rel[1] : null,
          'maxLo' => $e ? round($e['tmax']['p10'], 1) : null, 'maxHi' => $e ? round($e['tmax']['p90'], 1) : null,
        );
      }
      $date = self::nextDay($date);
    }
    return array('hours' => $hours, 'days' => array_slice($days, 0, $nDays), 'long' => array_slice($days, 0, $nLong));
  }

  /** Text read aloud by the Alexa skill: the bulletin without emoji nor line breaks. */
  public static function speechText($text) {
    $t = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', (string) $text);
    $t = preg_replace('/\s*\n+\s*/', '. ', trim($t));
    $t = preg_replace('/\.\s*\./', '.', $t);
    return trim(preg_replace('/[ \t]+/', ' ', $t));
  }

  /** Data of the Alexa skill « Ma météo » (Echo Show card + speech) from the widget data and the bulletins. */
  public static function skillData($widget, $today, $tomorrow, $nHours = 8) {
    if (!is_array($widget) || empty($widget['hours'])) return null;
    $now = $widget['hours'][0];
    $d0 = isset($widget['days'][0]) ? $widget['days'][0] : null;
    $hours = array();
    foreach (array_slice($widget['hours'], 1, $nHours) as $h) {
      $hours[] = array('h' => $h['h'] . 'h', 't' => self::fmtTemp($h['t']), 'emoji' => self::codeEmoji($h['code'], (bool) $h['day']),
        'rain' => $h['prob'] !== null && $h['prob'] >= 20 ? $h['prob'] . ' %' : '');
    }
    $days = array();
    foreach ($widget['days'] as $d) {
      $days[] = array('label' => $d['label'], 'emoji' => self::codeEmoji($d['code'], true), 'cond' => self::codeLabel($d['code']), 'tmax' => self::fmtTemp($d['tmax']),
        'tmin' => self::fmtTemp($d['tmin']), 'rain' => $d['rain'] !== null && $d['rain'] >= 0.5 ? self::fmtNum($d['rain']) . ' mm' : '');
    }
    return array(
      'city' => isset($widget['city']) ? $widget['city'] : '',
      'updated' => isset($widget['updated']) ? $widget['updated'] : '',
      'now' => array(
        't' => self::fmtTemp($now['t']), 'emoji' => self::codeEmoji($now['code'], (bool) $now['day']), 'label' => self::codeLabel($now['code']),
        'wind' => $now['wind'] !== null ? $now['wind'] . ' km/h' . ($now['dir'] ? ' ' . $now['dir'] : '') : '',
        'range' => $d0 ? self::fmtTemp($d0['tmin']) . ' / ' . self::fmtTemp($d0['tmax']) : '',
      ),
      'hours' => $hours,
      'days' => $days,
      'speech' => array('today' => self::speechText($today), 'tomorrow' => self::speechText($tomorrow)),
    );
  }

  /** Values of the info commands. */
  public static function summary($forecast, $nowKey) {
    $h = $forecast['hourly'];
    $i = self::hourIndex($forecast, $nowKey);
    if ($i === null) $i = 0;
    $today = substr($nowKey, 0, 10);
    $tomorrow = self::nextDay($today);
    $out = array(
      'temperature' => self::round1($h['temperature_2m'][$i]),
      'apparent' => self::round1($h['apparent_temperature'][$i]),
      'humidity' => $h['relative_humidity_2m'][$i],
      'weather_code' => $h['weather_code'][$i],
      'condition' => self::codeLabel($h['weather_code'][$i]),
      'cloud_cover' => $h['cloud_cover'][$i],
      'wind' => self::round0($h['wind_speed_10m'][$i]),
      'wind_direction' => $h['wind_direction_10m'][$i],
      'wind_cardinal' => self::cardinal($h['wind_direction_10m'][$i]),
      'gust' => self::round0($h['wind_gusts_10m'][$i]),
      'precipitation' => $h['precipitation'][$i],
      'precip_prob' => $h['precipitation_probability'][$i],
      'rain_next_hour' => self::rainNextHour($forecast, $i),
      'rain_past_24h' => self::rainPast24h($forecast, $i),
      'model_now' => isset($h['source'][$i]) ? self::modelName($h['source'][$i]) : '',
    );
    foreach (array('today' => $today, 'tomorrow' => $tomorrow) as $prefix => $date) {
      $d = self::dayStats($forecast, $date);
      $out[$prefix . '_tmin'] = $d ? self::round1($d['tmin']) : null;
      $out[$prefix . '_tmax'] = $d ? self::round1($d['tmax']) : null;
      $out[$prefix . '_rain'] = $d ? $d['rain'] : null;
      $out[$prefix . '_rain_prob'] = $d ? $d['prob'] : null;
      $out[$prefix . '_wind'] = $d ? self::round0($d['wind']) : null;
      $out[$prefix . '_gust'] = $d ? self::round0($d['gust']) : null;
      $out[$prefix . '_condition'] = $d ? self::codeLabel($d['code']) : '';
      $out[$prefix . '_code'] = $d ? $d['code'] : null;
      if ($prefix === 'today') {
        $out['sunrise'] = $d ? self::hhmm($d['sunrise']) : '';
        $out['sunset'] = $d ? self::hhmm($d['sunset']) : '';
        $out['uv'] = $d ? $d['uv'] : null;
      }
    }
    return $out;
  }

  /**
   * Open-Meteo hourly precipitation at time T is the sum over the hour before T, so the hour to
   * come is at index $i + 1 and the last 24 hours are indexes $i - 23 to $i (the forecast must be
   * fetched with past_days = 1). Null when the hours are not in the forecast.
   */
  public static function rainNextHour($forecast, $i) {
    $p = $forecast['hourly']['precipitation'];
    if ($i === null || !isset($p[$i + 1]) || !is_numeric($p[$i + 1])) return null;
    return round((float) $p[$i + 1], 1);
  }

  public static function rainPast24h($forecast, $i) {
    $p = $forecast['hourly']['precipitation'];
    if ($i === null || $i < 23) return null;
    $sum = 0.0;
    for ($k = $i - 23; $k <= $i; $k++) {
      if (!isset($p[$k]) || !is_numeric($p[$k])) return null;
      $sum += (float) $p[$k];
    }
    return round($sum, 1);
  }

  // ---------- bulletin ----------

  const DAYS = array('dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi');
  const MONTHS = array('', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre');
  const DIRS = array('N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO');

  public static function nextDay($date) {
    return gmdate('Y-m-d', gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2) + 1, (int) substr($date, 0, 4)));
  }

  public static function frDate($date, $withMonth = true) {
    $t = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    $s = self::DAYS[(int) gmdate('w', $t)] . ' ' . (int) gmdate('j', $t);
    if ((int) gmdate('j', $t) === 1) $s = self::DAYS[(int) gmdate('w', $t)] . ' 1er';
    return $withMonth ? $s . ' ' . self::MONTHS[(int) gmdate('n', $t)] : $s;
  }

  public static function cardinal($deg) {
    if ($deg === null) return '';
    return self::DIRS[((int) round($deg / 45)) % 8];
  }

  public static function hhmm($t) {
    return $t ? str_replace(':', 'h', substr($t, 11, 5)) : '';
  }

  private static function round1($v) {
    return $v === null ? null : round($v, 1);
  }

  private static function round0($v) {
    return $v === null ? null : round($v);
  }

  public static function fmtTemp($v) {
    if ($v === null) return '--';
    $r = (int) round($v);
    return ($r === 0 ? '0' : (string) $r) . '°';
  }

  public static function fmtNum($v, $dec = 1) {
    if ($v === null) return '--';
    $s = number_format($v, $dec, ',', ' ');
    if ($dec > 0) $s = rtrim(rtrim($s, '0'), ',');
    return $s === '-0' ? '0' : $s;
  }

  private static function fmtSigned($v) {
    return ($v >= 0 ? '+' : '−') . self::fmtNum(abs($v));
  }

  private static function rainText($rain, $prob) {
    if ($rain !== null && $rain >= 0.1) return self::fmtNum($rain) . ' mm' . ($prob !== null ? ' (' . (int) $prob . ' %)' : '');
    // no amount but a real chance of rain: say so rather than "dry (80 %)"
    if ($prob !== null && $prob >= 30) return 'risque de pluie ' . (int) $prob . ' %';
    return 'sec';
  }

  private static function windText($wind, $gust, $dir = null) {
    if ($wind === null) return '';
    $txt = 'vent ' . ($dir !== null ? self::cardinal($dir) . ' ' : '') . (int) round($wind) . ' km/h';
    if ($gust !== null && $gust >= 40 && $gust > $wind + 10) $txt .= ', rafales ' . (int) round($gust);
    return $txt;
  }

  private static function periodLine($label, $p, $emoji) {
    $temps = (int) round($p['tmin']) === (int) round($p['tmax']) ? self::fmtTemp($p['tmax']) : self::fmtTemp($p['tmin']) . ' à ' . self::fmtTemp($p['tmax']);
    $parts = array(self::codeLabel($p['code']), $temps, self::rainText($p['rain'], $p['prob']));
    $w = self::windText($p['wind'], $p['gust']);
    if ($w) $parts[] = $w;
    return ($emoji ? self::codeEmoji($p['code'], $p['isDay']) . ' ' : '• ') . $label . ' : ' . implode(', ', $parts);
  }

  private static function dayLine($label, $d, $emoji) {
    $parts = array(self::codeLabel($d['code']), self::fmtTemp($d['tmin']) . ' / ' . self::fmtTemp($d['tmax']), self::rainText($d['rain'], $d['prob']));
    $w = self::windText($d['wind'], $d['gust'], $d['windDir']);
    if ($w) $parts[] = $w;
    return ($emoji ? self::codeEmoji($d['code']) . ' ' : '') . $label . ' : ' . implode(', ', $parts);
  }

  /**
   * French text bulletin.
   * $opts: name (city), station (loadStation() result or null), corrected (bool), emoji (bool),
   *        mode: 'auto' (rest of today, then tomorrow), 'today', 'tomorrow'.
   */
  /* ---------- alerts: forecast gusts and Météo-France vigilance ---------- */

  /** Code of the French département of a position (null outside France). */
  public function departement($city) {
    if (self::providerFor($city) !== 'meteofrance') return null;
    $communes = $this->get(self::GEO_API . '?lat=' . $city['lat'] . '&lon=' . $city['lon'] . '&fields=codeDepartement&format=json');
    return isset($communes[0]['codeDepartement']) ? $communes[0]['codeDepartement'] : null;
  }

  /** Current vigilance map (today and tomorrow, every département). */
  public function fetchVigilance($apiKey) {
    return $this->get(self::VIGILANCE_URL, array('apikey: ' . $apiKey));
  }

  private static function utcIsoToKey($iso) {
    return preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2})/', (string) $iso, $m) ? $m[1] . ':00' : null;
  }

  /**
   * Phenomena of a département at yellow or above, from the vigilance map:
   * list of [phenomenon id, name, color id, begin and end of that color in local time].
   * The same phenomenon in today's and tomorrow's map is merged when the periods touch.
   */
  public static function vigilanceFor($map, $dep, $utcOffset) {
    $out = array();
    $periods = isset($map['product']['periods']) ? $map['product']['periods'] : array();
    foreach ($periods as $period) {
      $domains = isset($period['timelaps']['domain_ids']) ? $period['timelaps']['domain_ids'] : array();
      foreach ($domains as $domain) {
        // "94", or "9410" for the coast of a département (waves)
        $id = isset($domain['domain_id']) ? (string) $domain['domain_id'] : '';
        if ($id !== (string) $dep && $id !== $dep . '10') continue;
        foreach ((isset($domain['phenomenon_items']) ? $domain['phenomenon_items'] : array()) as $item) {
          $ph = (int) $item['phenomenon_id'];
          $color = (int) $item['phenomenon_max_color_id'];
          if ($color < 2 || !isset(self::VIGILANCE_PHENOMENA[$ph])) continue;
          $begin = $end = null;
          foreach ((isset($item['timelaps_items']) ? $item['timelaps_items'] : array()) as $t) {
            if ((int) $t['color_id'] !== $color) continue;
            $b = self::utcIsoToKey($t['begin_time']);
            $e = self::utcIsoToKey($t['end_time']);
            if ($b && ($begin === null || $b < $begin)) $begin = $b;
            if ($e && ($end === null || $e > $end)) $end = $e;
          }
          $entry = array(
            'phenomenon' => $ph, 'name' => self::VIGILANCE_PHENOMENA[$ph], 'color' => $color,
            'begin' => $begin ? self::utcToLocal($begin, $utcOffset) : null,
            'end' => $end ? self::utcToLocal($end, $utcOffset) : null,
          );
          $merged = false;
          foreach ($out as &$o) {
            if ($o['phenomenon'] !== $ph || $o['color'] !== $color) continue;
            if ($o['end'] !== null && $entry['begin'] !== null && $entry['begin'] > $o['end']) continue;
            if ($entry['end'] !== null && ($o['end'] === null || $entry['end'] > $o['end'])) $o['end'] = $entry['end'];
            if ($entry['begin'] !== null && ($o['begin'] === null || $entry['begin'] < $o['begin'])) $o['begin'] = $entry['begin'];
            $merged = true;
          }
          unset($o);
          if (!$merged) $out[] = $entry;
        }
      }
    }
    usort($out, function ($a, $b) { return $b['color'] - $a['color'] ?: $a['phenomenon'] - $b['phenomenon']; });
    return $out;
  }

  /** Days of the next $hours hours where forecast gusts reach $threshold: date, peak, hour of the peak, first and last hour. */
  public static function gustAlerts($forecast, $nowKey, $threshold, $hours = 48) {
    $h = $forecast['hourly'];
    $out = array();
    foreach ($h['time'] as $i => $t) {
      if ($t < $nowKey) continue;
      if (self::hoursBetween($nowKey, $t) >= $hours) break;
      $g = $h['wind_gusts_10m'][$i];
      if ($g === null || $g < $threshold) continue;
      $d = substr($t, 0, 10);
      if (!isset($out[$d])) $out[$d] = array('date' => $d, 'peak' => $g, 'peakAt' => $t, 'from' => $t, 'to' => $t);
      if ($g > $out[$d]['peak']) {
        $out[$d]['peak'] = $g;
        $out[$d]['peakAt'] = $t;
      }
      $out[$d]['to'] = $t;
    }
    return array_values($out);
  }

  private static function dayWord($date, $today) {
    if ($date === $today) return "aujourd'hui";
    if ($date === self::nextDay($today)) return 'demain ' . self::frDate($date, false);
    return self::frDate($date, false);
  }

  private static function span($begin, $end, $today) {
    if ($begin === null || $end === null) return '';
    $b = (int) substr($begin, 11, 2) . 'h';
    $e = (int) substr($end, 11, 2) . 'h';
    $bd = substr($begin, 0, 10);
    $ed = substr($end, 0, 10);
    // the vigilance map ends a period at midnight of the next day
    if (substr($end, 11, 2) === '00' && $ed > $bd) {
      $ed = $bd;
      $e = 'minuit';
      if (substr($begin, 11, 2) === '00') return self::dayWord($bd, $today);
    }
    if ($bd === $ed) return self::dayWord($bd, $today) . ' de ' . $b . ' à ' . $e;
    return 'du ' . self::frDate($bd, false) . ' à ' . $b . ' au ' . self::frDate($ed, false) . ' à ' . $e;
  }

  /**
   * Alerts to send, as key => text. A key names one episode (day, phenomenon, color) so the caller
   * sends each one once. $opts: name, gust (threshold in km/h, 0 = off), vigilance (from vigilanceFor),
   * vigilanceLevel (minimum color id, 0 = off), dep, emoji.
   */
  public static function alerts($forecast, $nowKey, $opts) {
    $emoji = !isset($opts['emoji']) || $opts['emoji'];
    $today = substr($nowKey, 0, 10);
    $out = array();
    $level = isset($opts['vigilanceLevel']) ? (int) $opts['vigilanceLevel'] : 0;
    if ($level > 0 && !empty($opts['vigilance'])) {
      foreach ($opts['vigilance'] as $v) {
        if ($v['color'] < $level || ($v['end'] !== null && $v['end'] <= $nowKey)) continue;
        $key = 'vig:' . $v['phenomenon'] . ':' . $v['color'] . ':' . substr($v['begin'] ?: $nowKey, 0, 10);
        $span = self::span($v['begin'], $v['end'], $today);
        $out[$key] = ($emoji ? self::VIGILANCE_EMOJI[$v['color']] . ' ' : '') . 'Vigilance ' . self::VIGILANCE_COLORS[$v['color']]
          . ' ' . $v['name'] . (isset($opts['dep']) ? ' (' . $opts['dep'] . ')' : '') . ($span !== '' ? ', ' . $span : '') . '.';
      }
    }
    if (!empty($opts['pressureFall']) && isset($opts['pressureTrend'][0]) && $opts['pressureTrend'][0] <= -$opts['pressureFall']) {
      $out['pressure:' . $today] = ($emoji ? '📉 ' : '') . 'Chute rapide de la pression : ' . self::fmtNum($opts['pressureTrend'][0]) . ' hPa en 3 h'
        . (isset($opts['pressure']) ? ' (' . self::fmtNum($opts['pressure'], 0) . ' hPa)' : '') . ', coup de vent possible.';
    }
    $threshold = isset($opts['gust']) ? (float) $opts['gust'] : 0;
    if ($threshold > 0) {
      foreach (self::gustAlerts($forecast, $nowKey, $threshold) as $g) {
        $out['gust:' . $g['date']] = ($emoji ? '💨 ' : '') . 'Rafales jusqu’à ' . (int) round($g['peak']) . ' km/h ' . self::dayWord($g['date'], $today)
          . ' vers ' . (int) substr($g['peakAt'], 11, 2) . 'h'
          . ($g['from'] !== $g['to'] ? ' (au-dessus de ' . (int) round($threshold) . ' km/h de ' . (int) substr($g['from'], 11, 2) . 'h à ' . (int) substr($g['to'], 11, 2) . 'h)' : '') . '.';
      }
    }
    return $out;
  }

  /** Message for a set of alert texts. */
  public static function alertMessage($name, $texts, $emoji = true) {
    return ($emoji ? '⚠️ ' : '') . 'Alerte météo ' . $name . "\n" . implode("\n", $texts);
  }

  public static function bulletin($forecast, $nowKey, $opts) {
    $emoji = !isset($opts['emoji']) || $opts['emoji'];
    $mode = isset($opts['mode']) ? $opts['mode'] : 'auto';
    $today = substr($nowKey, 0, 10);
    $hour = (int) substr($nowKey, 11, 2);
    $tomorrow = self::nextDay($today);
    $lines = array();

    $title = 'Météo ' . $opts['name'];
    if ($mode === 'tomorrow') {
      $lines[] = ($emoji ? '📅 ' : '') . $title . ', demain ' . self::frDate($tomorrow);
    } else {
      $lines[] = ($emoji ? '📍 ' : '') . $title . ', ' . self::frDate($today) . ' à ' . $hour . 'h';
      $i = self::hourIndex($forecast, $nowKey);
      if ($i !== null) {
        $h = $forecast['hourly'];
        $now = 'Maintenant : ' . self::fmtTemp($h['temperature_2m'][$i]);
        if ($h['apparent_temperature'][$i] !== null && abs($h['apparent_temperature'][$i] - $h['temperature_2m'][$i]) >= 2) {
          $now .= ' (ressenti ' . self::fmtTemp($h['apparent_temperature'][$i]) . ')';
        }
        $now .= ', ' . mb_strtolower(self::codeLabel($h['weather_code'][$i]), 'UTF-8');
        $w = self::windText($h['wind_speed_10m'][$i], $h['wind_gusts_10m'][$i], $h['wind_direction_10m'][$i]);
        if ($w) $now .= ', ' . $w;
        $lines[] = ($emoji ? self::codeEmoji($h['weather_code'][$i], (bool) $h['is_day'][$i]) . ' ' : '') . $now;
      }
      // Only a recent measurement is worth reading (Météo-France on data.gouv.fr is 6 to 30 h late)
      foreach (array('sensor', 'station') as $src) {
        if (empty($opts[$src]['last'])) continue;
        $st = $opts[$src];
        $local = self::utcToLocal($st['last']['time'], $forecast['utcOffset']);
        if (self::hoursBetween($local, $nowKey) <= self::MAX_MEASURE_AGE) {
          $lines[] = ($emoji ? '🌡️ ' : '') . 'Mesuré ' . ($src === 'sensor' ? 'par ' : 'à ') . $st['station']['name'] . ' : ' . self::fmtNum($st['last']['t']) . '°'
            . ($src === 'sensor' && isset($st['humidity']) ? ', ' . (int) round($st['humidity']) . ' %' : '') . ' à ' . (int) substr($local, 11, 2) . 'h';
        }
      }
      if (isset($opts['sensor']['pressure'])) {
        $ps = $opts['sensor'];
        $lines[] = ($emoji ? '🧭 ' : '') . 'Pression ' . self::fmtNum($ps['pressure'], 0) . ' hPa'
          . (isset($ps['pressureTrend']) ? ', ' . $ps['pressureTrend'][1] . ($ps['pressureTrend'][1] !== 'stable' ? ' (' . self::fmtSigned($ps['pressureTrend'][0]) . ' hPa en 3 h)' : '') : '');
      }
      $risk = self::nightRisk($forecast, $nowKey);
      if ($risk) $lines[] = ($emoji ? ($risk[0] === 'brouillard' ? '🌫️ ' : '❄️ ') : '') . self::nightRiskText($risk) . (substr($nowKey, 11, 2) < '09' ? ' ce matin.' : ' cette nuit.');
    }

    $days = array();
    // 'today' covers the whole day; 'auto' only what is left of it (from the current hour)
    if ($mode === 'today') $days[] = array($today, "Aujourd'hui", 0);
    elseif ($mode === 'auto' && $hour < 18) $days[] = array($today, "Aujourd'hui", $hour);
    if ($mode === 'tomorrow' || $mode === 'auto') $days[] = array($tomorrow, 'Demain ' . self::frDate($tomorrow, false), 0);

    foreach ($days as $day) {
      list($date, $label, $fromHour) = $day;
      $d = self::dayStats($forecast, $date);
      if (!$d) continue;
      $lines[] = '';
      $line = self::dayLine($label, $d, $emoji);
      $rel = isset($opts['ensemble'][$date]) ? self::reliability($opts['ensemble'][$date]) : null;
      if ($rel && $date !== $today) $line .= ', fiabilité ' . mb_strtolower($rel[0], 'UTF-8');
      $lines[] = $line;
      foreach (self::PERIODS as $per) {
        if ($per[2] < $fromHour) continue; // period already over
        $p = self::periodStats($forecast, $date, max($per[1], $fromHour), $per[2]);
        if ($p) $lines[] = self::periodLine($per[0], $p, $emoji);
      }
      if ($date === $today || $mode === 'tomorrow') {
        $extra = array();
        if ($d['sunset'] && $mode !== 'tomorrow') $extra[] = 'coucher du soleil ' . self::hhmm($d['sunset']);
        if ($mode === 'tomorrow' && $d['sunrise']) $extra[] = 'lever ' . self::hhmm($d['sunrise']) . ', coucher ' . self::hhmm($d['sunset']);
        if ($d['uv'] !== null && $d['uv'] >= 3) $extra[] = 'UV ' . self::fmtNum($d['uv'], 0);
        if ($extra) $lines[] = ($emoji ? '🌅 ' : '') . ucfirst(implode(', ', $extra));
      }
    }

    $lines[] = '';
    $models = array_unique(array_filter(array_map(function ($day) use ($forecast) {
      $d = self::dayStats($forecast, $day[0]);
      return $d ? $d['model'] : null;
    }, $days)));
    $foot = 'Modèle : ' . implode(', ', array_map(array(__CLASS__, 'modelName'), $models ?: $forecast['models']));
    $ref = isset($opts['reference']) ? $opts['reference'] : (isset($opts['station']) ? $opts['station'] : null);
    if (!empty($opts['corrected']) && !empty($ref['scores'])) {
      $sc = $ref['scores'];
      $m = $models ? reset($models) : $forecast['models'][0];
      if (isset($sc[$m])) {
        $what = $ref['station']['provider'] === 'jeedom' ? 'capteur ' : 'station ';
        $foot .= ', corrigé de ' . self::fmtSigned(-self::correctionFor($sc, $m)) . ' °C (' . $what . $ref['station']['name'] . ')';
      }
    }
    $lines[] = ($emoji ? 'ℹ️ ' : '') . $foot . '.';
    return implode("\n", $lines);
  }
}
