<?php
/* Live check against the real services, without Jeedom.
 * Run: php tests/live.php [country-id] [city-id]   (default: first city of core/config/cities.json)
 * Inside the Jeedom container: php /var/www/html/plugins/meteoville/tests/live.php islande vik */

require_once __DIR__ . '/../core/php/meteovilleEngine.php';

$countries = meteovilleEngine::loadCities(__DIR__ . '/../core/config/cities.json');
$countryId = isset($argv[1]) ? $argv[1] : $countries[0]['id'];
$cityId = isset($argv[2]) ? $argv[2] : null;
$city = null;
foreach ($countries as $c) {
  if ($c['id'] !== $countryId) continue;
  foreach ($c['cities'] as $x) {
    if ($cityId === null || $x['id'] === $cityId) { $city = $x; break; }
  }
}
if (!$city) {
  fwrite(STDERR, "Ville inconnue\n");
  exit(1);
}

$engine = new meteovilleEngine();
$t0 = microtime(true);
$forecast = $engine->fetchForecast($city, 3);
printf("Prévisions %s : %d heures, fuseau %s, modèles %s (%.1f s)\n", $city['name'], count($forecast['hourly']['time']),
  $forecast['timezone'], implode(' + ', $forecast['models']), microtime(true) - $t0);

$t0 = microtime(true);
$station = $engine->loadStation($city, $forecast['models']);
if ($station) {
  printf("Station %s (%s %s), dernière mesure %s UTC : %s °C (%.1f s)\n", $station['station']['name'], $station['station']['provider'],
    $station['station']['id'], $station['last']['time'], $station['last']['t'], microtime(true) - $t0);
  foreach ($station['scores'] as $m => $s) {
    printf("  %-28s biais %+.2f °C, erreur moyenne %.2f °C (%.2f corrigée), %d h\n", $m, $s['bias'], $s['mae'], $s['maeCorrected'], $s['n']);
  }
} else {
  echo "Aucune station utilisable\n";
}
foreach ($engine->errors as $err) echo "  ! $err\n";

$corrected = $station && $station['scores'];
if ($corrected) $forecast = meteovilleEngine::applyCorrection($forecast, $station['scores']);
$nowKey = meteovilleEngine::localHourKey($forecast);
echo "\nCommandes :\n";
foreach (meteovilleEngine::summary($forecast, $nowKey) as $k => $v) {
  printf("  %-20s %s\n", $k, $v === null ? '(vide)' : $v);
}
echo "\n" . meteovilleEngine::bulletin($forecast, $nowKey, array('name' => $city['name'], 'station' => $station, 'corrected' => $corrected)) . "\n";
