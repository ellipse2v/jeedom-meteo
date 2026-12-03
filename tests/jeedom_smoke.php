<?php
/* Smoke test inside a Jeedom installation (test instance only): enables the plugin, creates or
 * updates one equipment for a preset city, refreshes it and prints its commands.
 * Nothing is sent: the "send" command is not executed.
 * Run: php /var/www/html/plugins/meteoville/tests/jeedom_smoke.php [country-id] [city-id] */

require_once __DIR__ . '/../../../core/php/core.inc.php';

// The core autoloader only knows active plugins: enable it first.
$plugin = plugin::byId('meteoville');
if (!$plugin->isActive()) {
  $plugin->setIsEnable(1);
  echo "Plugin activé\n";
}
require_once __DIR__ . '/../core/class/meteoville.class.php';

$countryId = isset($argv[1]) ? $argv[1] : 'france';
$cityId = isset($argv[2]) ? $argv[2] : 'saint-maur-des-fosses';
$preset = meteoville::presetCity($countryId, $cityId);
if (!$preset) {
  fwrite(STDERR, "Ville inconnue\n");
  exit(1);
}

$name = 'Météo test ' . $preset['name'];
$eq = null;
foreach (eqLogic::byType('meteoville') as $e) {
  if ($e->getName() === $name) $eq = $e;
}
if (!$eq) {
  $eq = new meteoville();
  $eq->setEqType_name('meteoville');
  $eq->setName($name);
  $eq->setIsEnable(1);
  $eq->setIsVisible(1);
}
$eq->setConfiguration('country', $countryId);
$eq->setConfiguration('city', $cityId);
$eq->setConfiguration('city_name', $preset['name']);
$eq->setConfiguration('model', 'auto');
// low gust threshold to see an alert, only when nothing can be sent
if (trim($eq->getConfiguration('send_cmd', '')) === '') $eq->setConfiguration('alert_gust', 30);
$t0 = microtime(true);
$eq->save(); // postSave refreshes
printf("Equipement %s (id %d) sauvegardé et rafraîchi en %.1f s\n\n", $eq->getHumanName(), $eq->getId(), microtime(true) - $t0);

foreach ($eq->getCmd() as $cmd) {
  if ($cmd->getType() !== 'info' || strpos($cmd->getLogicalId(), 'bulletin') === 0) continue;
  printf("  %-32s %s %s\n", $cmd->getName(), $cmd->execCmd(), $cmd->getUnite());
}
echo "\n" . $eq->getCmd('info', 'bulletin')->execCmd() . "\n";
echo "\n--- Bulletin demain ---\n" . $eq->getCmd('info', 'bulletin_tomorrow')->execCmd() . "\n";
echo "\n--- Alertes (envoyées : " . (trim($eq->getConfiguration('send_cmd', '')) === '' ? 'non, aucune commande' : 'oui') . ") ---\n" . $eq->alertPreview() . "\n";
