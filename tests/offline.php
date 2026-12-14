<?php
/* Offline tests of the engine with synthetic Open-Meteo / station answers.
 * Run: php tests/offline.php   (no network, no Jeedom) */

require_once __DIR__ . '/../core/php/meteovilleEngine.php';

$fails = 0;
function check($label, $ok) {
  global $fails;
  echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
  if (!$ok) $fails++;
}

// Fixed "now": 2026-12-02 09:20 UTC = 10:20 in Paris.
$now = gmmktime(9, 20, 0, 12, 2, 2026);
$days = array('2026-12-02', '2026-12-03', '2026-12-04');

function forecastFixture($days) {
  $hourly = array('time' => array());
  $daily = array('time' => $days);
  foreach ($days as $di => $d) {
    for ($h = 0; $h < 24; $h++) $hourly['time'][] = sprintf('%sT%02d:00', $d, $h);
  }
  foreach (array('meteofrance_seamless', 'best_match') as $m) {
    $mf = $m === 'meteofrance_seamless';
    foreach ($hourly['time'] as $i => $t) {
      $h = (int) substr($t, 11, 2);
      $late = $i >= 48; // Météo-France has no data on day 3
      $temp = 5 + 5 * sin(($h - 9) / 24 * 2 * M_PI) + ($mf ? 0 : 1);
      $rainy = $i >= 14 && $i <= 17; // rain in the afternoon of day 1
      $hourly['temperature_2m_' . $m][] = $mf && $late ? null : round($temp, 1);
      $hourly['apparent_temperature_' . $m][] = $mf && $late ? null : round($temp - 3, 1);
      $hourly['relative_humidity_2m_' . $m][] = 80;
      $hourly['precipitation_' . $m][] = $rainy ? 0.6 : 0;
      $hourly['precipitation_probability_' . $m][] = $mf ? null : ($rainy ? 70 : 10);
      $hourly['weather_code_' . $m][] = $rainy ? 61 : ($h < 12 ? 3 : 2);
      $hourly['cloud_cover_' . $m][] = 90;
      $hourly['wind_speed_10m_' . $m][] = 15;
      $hourly['wind_direction_10m_' . $m][] = 225;
      $hourly['wind_gusts_10m_' . $m][] = $rainy ? 55 : 25;
      $hourly['is_day_' . $m][] = $h >= 8 && $h < 17 ? 1 : 0;
    }
    foreach ($days as $di => $d) {
      $none = $mf && $di == 2;
      $daily['weather_code_' . $m][] = $di == 0 ? 61 : 2;
      $daily['temperature_2m_max_' . $m][] = $none ? null : 10.0 + ($mf ? 0 : 1);
      $daily['temperature_2m_min_' . $m][] = $none ? null : 0.0 + ($mf ? 0 : 1);
      $daily['apparent_temperature_max_' . $m][] = 7;
      $daily['apparent_temperature_min_' . $m][] = -3;
      $daily['precipitation_sum_' . $m][] = $di == 0 ? 2.4 : 0;
      $daily['precipitation_probability_max_' . $m][] = $mf ? null : ($di == 0 ? 70 : 10);
      $daily['precipitation_hours_' . $m][] = 4;
      $daily['wind_speed_10m_max_' . $m][] = 20;
      $daily['wind_gusts_10m_max_' . $m][] = 55;
      $daily['wind_direction_10m_dominant_' . $m][] = 225;
      $daily['sunrise_' . $m][] = $d . 'T08:21';
      $daily['sunset_' . $m][] = $d . 'T16:54';
      $daily['uv_index_max_' . $m][] = 1;
    }
  }
  return array('timezone' => 'Europe/Paris', 'utc_offset_seconds' => 3600, 'elevation' => 48, 'hourly' => $hourly, 'daily' => $daily);
}

// Station: measured = 5 °C flat; models at the station: meteofrance 6.5 (bias +1.5), best_match 4 (bias -1).
function stationFixtures($now, $url) {
  if (strpos($url, 'data.gouv.fr/api/2/datasets') !== false) {
    return array('data' => array(
      array('id' => 'old', 'title' => 'HOR_departement_94_periode_2020-2024'),
      array('id' => 'res94', 'title' => 'HOR_departement_94_periode_2025-2026'),
    ));
  }
  if (strpos($url, 'tabular-api') !== false) {
    if (strpos($url, '/res94/') === false) throw new Exception('wrong resource ' . $url);
    $rows = array();
    for ($k = 0; $k < 72; $k++) {
      $t = $now - 3600 * (6 + $k); // data 6 h old
      $rows[] = array('NUM_POSTE' => 94068001, 'NOM_USUEL' => 'ST-MAUR', 'LAT' => 48.81, 'LON' => 2.49, 'ALTI' => 48,
        'AAAAMMJJHH' => (int) gmdate('YmdH', $t), 'T' => 5.0, 'RR1' => 0, 'FF' => 3, 'FXI' => 8, 'DD' => 220, 'U' => 85);
    }
    return array('data' => $rows);
  }
  if (strpos($url, 'past_days=3') !== false) {
    $time = $mf = $bm = array();
    $start = gmmktime(0, 0, 0, (int) gmdate('n', $now), (int) gmdate('j', $now) - 3, (int) gmdate('Y', $now));
    for ($k = 0; $k < 96; $k++) {
      $time[] = gmdate('Y-m-d\TH:00', $start + 3600 * $k);
      $mf[] = 6.5;
      $bm[] = 4.0;
    }
    return array('hourly' => array('time' => $time, 'temperature_2m_meteofrance_seamless' => $mf, 'temperature_2m_best_match' => $bm));
  }
  return null;
}

$calls = array();
$http = function ($url) use ($now, $days, &$calls) {
  $calls[] = $url;
  $st = stationFixtures($now, $url);
  if ($st !== null) return $st;
  if (strpos($url, 'api.open-meteo.com/v1/forecast') !== false) return forecastFixture($days);
  if (strpos($url, 'ensemble-api.open-meteo.com') !== false) {
    // 51 members; the spread of the daily max grows with the lead time: 1, 4 and 8 °C
    $h = array('time' => array());
    foreach ($days as $d) for ($k = 0; $k < 24; $k++) $h['time'][] = sprintf('%sT%02d:00', $d, $k);
    for ($m = 0; $m < 51; $m++) {
      $key = $m === 0 ? 'temperature_2m' : sprintf('temperature_2m_member%02d', $m);
      foreach ($h['time'] as $i => $t) {
        $day = intdiv($i, 24);
        $spread = array(1, 4, 8)[$day];
        $h[$key][] = substr($t, 11, 2) === '14' ? 5 + ($m / 50 - 0.5) * $spread * 1.25 : 0;
        $h[str_replace('temperature_2m', 'precipitation', $key)][] = $m < 20 && $day === 0 ? 0.1 : 0;
      }
    }
    return array('hourly' => $h);
  }
  throw new Exception('unexpected URL ' . $url);
};

$engine = new meteovilleEngine($http);
$countries = meteovilleEngine::loadCities(__DIR__ . '/../core/config/cities.json');
check('cities.json: 2 countries', count($countries) === 2);
$city = $countries[0]['cities'][0];
check('first city is Saint-Maur', $city['id'] === 'saint-maur-des-fosses');
check('Iceland uses DMI', $countries[1]['cities'][0]['models']['shortRange'] === 'dmi_harmonie_arome_europe');

$f = $engine->fetchForecast($city, 3);
check('forecast URL asks both models', strpos($calls[0], 'models=meteofrance_seamless%2Cbest_match') !== false);
check('merge: day 1 from Météo-France', $f['daily']['source'][0] === 'meteofrance_seamless');
check('merge: day 3 from best_match', $f['daily']['source'][2] === 'best_match' && $f['daily']['temperature_2m_max'][2] == 11.0);
check('merge: rain probability filled by best_match', $f['hourly']['precipitation_probability'][15] === 70);

$station = $engine->loadStation($city, array('meteofrance_seamless', 'best_match'));
check('station found', $station && $station['station']['id'] === '94068001');
check('station resource is the latest period', strpos(implode(' ', $calls), '/res94/') !== false);
check('bias meteofrance +1.5', abs($station['scores']['meteofrance_seamless']['bias'] - 1.5) < 1e-9);
check('bias best_match -1', abs($station['scores']['best_match']['bias'] + 1) < 1e-9);

$fc = meteovilleEngine::applyCorrection($f, $station['scores']);
check('correction: day 1 max 10 -> 8.5', abs($fc['daily']['temperature_2m_max'][0] - 8.5) < 1e-9);
check('correction: day 3 max 11 -> 12 (best_match)', abs($fc['daily']['temperature_2m_max'][2] - 12) < 1e-9);
check('correction capped at 5', meteovilleEngine::correctionFor(array('x' => array('bias' => 9)), 'x') == 5);

$nowKey = meteovilleEngine::localHourKey($fc, $now);
check('local hour key in Paris', $nowKey === '2026-12-02T10:00');
$s = meteovilleEngine::summary($fc, $nowKey);
check('summary today max', $s['today_tmax'] == 8.5);
check('summary tomorrow condition', $s['tomorrow_condition'] === 'Partiellement nuageux');
check('summary sunset', $s['sunset'] === '16h54');
check('summary: next hour rain (index 11, dry)', $s['rain_next_hour'] === 0.0);
check('summary: past 24 h rain needs yesterday', $s['rain_past_24h'] === null);
$rf = array('hourly' => array('precipitation' => array_merge(array_fill(0, 20, 0.5), array(0, 0, 0, 0, 0, 1.2, 3))));
check('rain next hour = index + 1', meteovilleEngine::rainNextHour($rf, 25) === 3.0);
check('rain next hour beyond forecast', meteovilleEngine::rainNextHour($rf, 26) === null);
check('rain past 24 h = indexes i-23..i', meteovilleEngine::rainPast24h($rf, 25) == 18 * 0.5 + 1.2);
check('rain past 24 h too early', meteovilleEngine::rainPast24h($rf, 22) === null);
check('forecast URL without past_days by default', strpos($calls[0], 'past_days') === false);
check('dominant code: rain wins', meteovilleEngine::dominantCode(array(2, 3, 61, 3)) === 61);
check('dominant code: most frequent sky', meteovilleEngine::dominantCode(array(2, 3, 3, 1)) === 3);
check('number format', meteovilleEngine::fmtNum(2.4) === '2,4' && meteovilleEngine::fmtTemp(-0.3) === '0°');
check('French date', meteovilleEngine::frDate('2026-12-01') === 'mardi 1er décembre');

$opts = array('name' => $city['name'], 'station' => $station, 'corrected' => true, 'emoji' => true);
foreach (array('auto', 'today', 'tomorrow') as $mode) {
  echo "\n----- bulletin $mode -----\n" . meteovilleEngine::bulletin($fc, $nowKey, $opts + array('mode' => $mode)) . "\n";
}
$evening = meteovilleEngine::bulletin($fc, '2026-12-02T20:00', array_merge($opts, array('mode' => 'auto', 'emoji' => false)));
echo "\n----- bulletin auto, 20h, sans emoji -----\n$evening\n\n";
check('old measurement left out', strpos(meteovilleEngine::bulletin($fc, '2026-12-02T16:00', $opts), 'Mesuré à') === false);
check('recent measurement shown', strpos(meteovilleEngine::bulletin($fc, '2026-12-02T06:00', $opts), 'Mesuré à Saint-Maur (ST-MAUR) : 5° à 4h') !== false);
// Local sensor (Jeedom history): hourly means, 10 days of scores with time-of-day bands
$pts = array(array(gmmktime(8, 5, 0, 12, 2, 2026), 4.0), array(gmmktime(8, 35, 0, 12, 2, 2026), 6.0), array(gmmktime(9, 10, 0, 12, 2, 2026), 'x'));
$hm = meteovilleEngine::hourlyMeans($pts);
check('sensor: hourly means in UTC', count($hm) === 1 && $hm[0]['time'] === '2026-12-02T08:00' && $hm[0]['t'] == 5.0);
$sensorObs = array();
for ($k = 240; $k >= 1; $k--) $sensorObs[] = array('time' => gmdate('Y-m-d\TH:00', $now - 3600 * $k), 't' => 5.0, 'rain' => null);
$sensorHttp = function ($url) use ($now, &$sensorUrl) {
  $sensorUrl = $url;
  preg_match('/past_days=(\d+)/', $url, $m);
  $start = gmmktime(0, 0, 0, (int) gmdate('n', $now), (int) gmdate('j', $now) - (int) $m[1], (int) gmdate('Y', $now));
  $time = $mf = array();
  for ($k = 0; $k < ((int) $m[1] + 1) * 24; $k++) {
    $t = $start + 3600 * $k;
    $time[] = gmdate('Y-m-d\TH:00', $t);
    $localHour = ((int) gmdate('G', $t) + 1) % 24;
    $mf[] = $localHour < 6 ? 3.0 : 6.0; // 2 °C too cold at night, 1 °C too warm the rest of the day
  }
  return array('hourly' => array('time' => $time, 'temperature_2m' => $mf));
};
$se = new meteovilleEngine($sensorHttp);
$sens = $se->sensorStation($city, $sensorObs, 'Aqara jardin', array('meteofrance_seamless'), 3600, $now);
check('sensor: models asked at the city over the history', strpos($sensorUrl, 'past_days=11') !== false && strpos($sensorUrl, 'latitude=' . $city['lat']) !== false);
check('sensor: station named after the equipment', $sens['station']['name'] === 'Aqara jardin' && $sens['station']['provider'] === 'jeedom' && $sens['days'] === 10);
check('sensor: night band -2, afternoon +1', abs($sens['long']['meteofrance_seamless']['bands'][0]['bias'] + 2) < 1e-9 && abs($sens['long']['meteofrance_seamless']['bands'][2]['bias'] - 1) < 1e-9);
check('correction at 3h removes -2, at 15h +1', abs(meteovilleEngine::correctionAt($sens['scores'], $sens['long'], 'meteofrance_seamless', 3) + 2) < 1e-9
  && abs(meteovilleEngine::correctionAt($sens['scores'], $sens['long'], 'meteofrance_seamless', 15) - 1) < 1e-9);
check('without history the correction is flat', abs(meteovilleEngine::correctionAt($sens['scores'], null, 'meteofrance_seamless', 3) - 0.25) < 1e-9);
$fs = meteovilleEngine::applyCorrection($f, $sens['scores'], $sens['long']);
check('applyCorrection by hour: 3h +2, 15h -1, max -1, min +2', abs($fs['hourly']['temperature_2m'][3] - $f['hourly']['temperature_2m'][3] - 2) < 1e-9
  && abs($fs['hourly']['temperature_2m'][15] - $f['hourly']['temperature_2m'][15] + 1) < 1e-9
  && abs($fs['daily']['temperature_2m_max'][0] - $f['daily']['temperature_2m_max'][0] + 1) < 1e-9
  && abs($fs['daily']['temperature_2m_min'][0] - $f['daily']['temperature_2m_min'][0] - 2) < 1e-9);
check('sensor: needs 12 hours', $se->sensorStation($city, array_slice($sensorObs, 0, 11), 'x', array('meteofrance_seamless'), 3600, $now) === null);
$sens['last'] = array('time' => gmdate('Y-m-d\TH:00', $now), 't' => 6.3);
$bs = meteovilleEngine::bulletin($fc, $nowKey, array_merge($opts, array('sensor' => $sens, 'reference' => $sens, 'mode' => 'auto')));
check('bulletin: sensor measurement and reference', strpos($bs, 'Mesuré par Aqara jardin : 6,3° à 10h') !== false && strpos($bs, '(capteur Aqara jardin)') !== false);

// Humidity, dew point, night risk, pressure
check('dew point 10 °C at 50 % is about 0 °C', abs(meteovilleEngine::dewPoint(10, 50) - 0.0) < 0.2);
$hf = meteovilleEngine::applyHumidityCorrection($f, array('meteofrance_seamless' => array('bias' => 30, 'n' => 50), 'best_match' => array('bias' => -10, 'n' => 50)));
check('humidity: bias capped at 20 % and kept within 100 %', $hf['hourly']['relative_humidity_2m'][0] === 60 && $hf['hourly']['relative_humidity_2m'][60] === 90);
$nf = $f;
foreach ($nf['hourly']['time'] as $i => $t) {
  $nf['hourly']['relative_humidity_2m'][$i] = 98;
  $nf['hourly']['wind_speed_10m'][$i] = 4;
  $nf['hourly']['temperature_2m'][$i] = substr($t, 11, 2) >= '23' || substr($t, 0, 10) === '2026-12-03' ? 0.5 : 6;
}
$risk = meteovilleEngine::nightRisk($nf, '2026-12-02T20:00');
check('night risk: fog first, then white frost wins', $risk && $risk[0] === 'gelée blanche' && $risk[1] === '2026-12-02T23:00');
check('night risk text', meteovilleEngine::nightRiskText($risk) === 'Gelée blanche possible vers 23h (1°)');
$fogOnly = $nf;
foreach ($fogOnly['hourly']['temperature_2m'] as $i => $v) $fogOnly['hourly']['temperature_2m'][$i] = 6;
check('night risk: fog', meteovilleEngine::nightRisk($fogOnly, '2026-12-02T20:00')[0] === 'brouillard');
check('night risk: none when dry', meteovilleEngine::nightRisk($f, '2026-12-02T20:00') === null);
check('sea level pressure at 48 m', abs(meteovilleEngine::seaLevelPressure(1000, 48) - 1005.8) < 0.3);
$pp = array(array($now - 3.5 * 3600, 1012.0), array($now - 3 * 3600, 1011.5), array($now - 3600, 1009.8), array($now, 1007.9));
$tr = meteovilleEngine::pressureTrend($pp, $now);
check('pressure trend: -3.6 hPa in 3 h, fast fall', $tr === array(-3.6, 'en baisse rapide'));
check('pressure trend: needs 3 hours', meteovilleEngine::pressureTrend(array_slice($pp, 2), $now) === null);
check('pressure trend: stable', meteovilleEngine::pressureTrend(array(array($now - 3 * 3600, 1010), array($now, 1010.2)), $now)[1] === 'stable');
$pa = meteovilleEngine::alerts($fc, $nowKey, array('pressureFall' => 3, 'pressureTrend' => $tr, 'pressure' => 1013.4));
check('alert: fast pressure fall', isset($pa['pressure:2026-12-02']) && strpos($pa['pressure:2026-12-02'], '-3,6 hPa en 3 h (1 013 hPa)') !== false);
check('alert: no alert on a slow fall', meteovilleEngine::alerts($fc, $nowKey, array('pressureFall' => 3, 'pressureTrend' => array(-1.2, 'en baisse lente'))) === array());
$bp = meteovilleEngine::bulletin($fc, $nowKey, array_merge($opts, array('mode' => 'auto', 'sensor' => array('station' => array('name' => 'Aqara', 'provider' => 'jeedom'), 'last' => array('time' => gmdate('Y-m-d\TH:00', $now), 't' => 6.3), 'humidity' => 87, 'pressure' => 1013.4, 'pressureTrend' => $tr))));
check('bulletin: humidity and pressure lines', strpos($bp, 'Mesuré par Aqara : 6,3°, 87 % à 10h') !== false && strpos($bp, 'Pression 1 013 hPa, en baisse rapide (−3,6 hPa en 3 h)') !== false);

// Alerts: vigilance map (UTC times) and gusts above a threshold
$item = function ($ph, $color, $spans) {
  $t = array();
  foreach ($spans as $sp) $t[] = array('begin_time' => $sp[0], 'end_time' => $sp[1], 'color_id' => $sp[2]);
  return array('phenomenon_id' => (string) $ph, 'phenomenon_max_color_id' => $color, 'timelaps_items' => $t);
};
$map = array('product' => array('periods' => array(
  array('echeance' => 'J', 'timelaps' => array('domain_ids' => array(
    array('domain_id' => '75', 'max_color_id' => 4, 'phenomenon_items' => array($item(1, 4, array(array('2026-12-02T00:00:00Z', '2026-12-02T23:00:00Z', 4))))),
    array('domain_id' => '94', 'max_color_id' => 3, 'phenomenon_items' => array(
      $item(1, 3, array(array('2026-12-01T23:00:00Z', '2026-12-02T12:00:00Z', 2), array('2026-12-02T12:00:00Z', '2026-12-02T23:00:00Z', 3))),
      $item(3, 2, array(array('2026-12-02T14:00:00Z', '2026-12-02T18:00:00Z', 2))),
      $item(6, 1, array()),
    )),
  ))),
  array('echeance' => 'J1', 'timelaps' => array('domain_ids' => array(
    array('domain_id' => '94', 'max_color_id' => 3, 'phenomenon_items' => array(
      $item(1, 3, array(array('2026-12-02T23:00:00Z', '2026-12-03T05:00:00Z', 3), array('2026-12-03T05:00:00Z', '2026-12-03T23:00:00Z', 1))),
    )),
  ))),
)));
$vig = meteovilleEngine::vigilanceFor($map, '94', 3600);
check('vigilance: 2 phenomena for 94, orange first', count($vig) === 2 && $vig[0]['phenomenon'] === 1 && $vig[0]['color'] === 3);
check('vigilance: today and tomorrow merged, local times', $vig[0]['begin'] === '2026-12-02T13:00' && $vig[0]['end'] === '2026-12-03T06:00');
$al = meteovilleEngine::alerts($fc, $nowKey, array('name' => 'Saint-Maur', 'dep' => '94', 'vigilance' => $vig, 'vigilanceLevel' => 3, 'gust' => 50));
echo "\n----- alertes -----\n" . meteovilleEngine::alertMessage('Saint-Maur', $al) . "\n\n";
check('alerts: orange wind only (yellow storms below the level)', isset($al['vig:1:3:2026-12-02']) && !isset($al['vig:3:2:2026-12-02']));
check('alerts: vigilance text', strpos($al['vig:1:3:2026-12-02'], "Vigilance orange vent violent (94), du mercredi 2 à 13h au jeudi 3 à 6h") !== false);
check('alerts: gusts 55 km/h this afternoon', isset($al['gust:2026-12-02']) && strpos($al['gust:2026-12-02'], 'Rafales jusqu’à 55 km/h aujourd\'hui vers 14h (au-dessus de 50 km/h de 14h à 17h)') !== false);
check('alerts: nothing below thresholds', meteovilleEngine::alerts($fc, $nowKey, array('vigilance' => $vig, 'vigilanceLevel' => 4, 'gust' => 80)) === array());
check('alerts: yellow level includes storms', count(meteovilleEngine::alerts($fc, $nowKey, array('vigilance' => $vig, 'vigilanceLevel' => 2))) === 2);
check('alerts: finished vigilance ignored', meteovilleEngine::alerts($fc, '2026-12-03T07:00', array('vigilance' => $vig, 'vigilanceLevel' => 3)) === array());

$wd = meteovilleEngine::widgetData($fc, $nowKey, 5);
check('widget: 24 hours from now', count($wd['hours']) === 24 && $wd['hours'][0]['h'] === 10);
check('widget: days available (3 in fixture)', count($wd['days']) === 3 && $wd['days'][1]['label'] === 'Demain' && $wd['days'][2]['label'] === 'Ven 4');
$late = meteovilleEngine::bulletin($fc, '2026-12-02T17:00', $opts + array('mode' => 'today'));
check('today bulletin keeps the morning at 17h', strpos($late, 'Matin') !== false && strpos($late, 'Midi') !== false);
$late = meteovilleEngine::bulletin($fc, '2026-12-02T17:00', $opts + array('mode' => 'auto'));
check('auto bulletin at 17h: afternoon from 17h, no morning', strpos($late, 'Matin : ') === false || strpos($late, 'Demain') < strpos($late, 'Matin'));
$ens = $engine->fetchEnsemble($city, 3);
check('ensemble: 3 days, 51 members', count($ens) === 3 && $ens['2026-12-02']['members'] === 51);
$rels = array_map(function ($e) { $r = meteovilleEngine::reliability($e); return $r[0]; }, array_values($ens));
check('reliability good / mid / low with the spread', $rels === array('Bonne', 'Moyenne', 'Faible'));
$wd = meteovilleEngine::widgetData($fc, $nowKey, 5, $ens, 15);
check('widget days carry reliability', $wd['days'][1]['rel'] === 'Moyenne' && $wd['days'][1]['relClass'] === 'mid' && count($wd['long']) === 3);
$tb = meteovilleEngine::bulletin($fc, $nowKey, $opts + array('mode' => 'tomorrow', 'ensemble' => $ens));
check('tomorrow bulletin shows reliability', strpos($tb, 'fiabilité moyenne') !== false);
check('evening bulletin skips today', strpos($evening, "Aujourd'hui") === false && strpos($evening, 'Demain') !== false);

// transient Open-Meteo errors (503 "service overloaded") are retried, others are not
$tries = 0;
$busy = new meteovilleEngine(function ($url) use (&$tries) {
  $tries++;
  if ($tries < 3) throw new Exception('api.open-meteo.com : HTTP 503 The service is overloaded', 503);
  throw new Exception('stop', 400);
});
$busy->retryDelays = array(0, 0);
try { $busy->fetchForecast($city, 3); } catch (Exception $e) {}
check('503 retried twice, then the next error is thrown', $tries === 3 && isset($e) && $e->getMessage() === 'stop');
$tries = 0;
$busy = new meteovilleEngine(function ($url) use (&$tries) { $tries++; throw new Exception('api.open-meteo.com : HTTP 400', 400); });
$busy->retryDelays = array(0, 0);
try { $busy->fetchForecast($city, 3); } catch (Exception $e) {}
check('400 not retried', $tries === 1);
$tries = 0;
$busy = new meteovilleEngine(function ($url) use (&$tries) { $tries++; throw new Exception('api.open-meteo.com : HTTP 503', 503); });
$busy->retryDelays = array(0, 0);
try { $busy->fetchForecast($city, 3); } catch (Exception $e) {}
check('503 three times: gives up after 3 attempts', $tries === 3 && $e->getCode() === 503);
check('transient codes', meteovilleEngine::isTransient(new Exception('', 0)) && meteovilleEngine::isTransient(new Exception('', 429))
  && !meteovilleEngine::isTransient(new Exception('', 404)) && !meteovilleEngine::isTransient(new Exception('', 1)));

echo $fails ? "\n$fails test(s) en échec\n" : "\nTous les tests passent\n";
exit($fails ? 1 : 0);
