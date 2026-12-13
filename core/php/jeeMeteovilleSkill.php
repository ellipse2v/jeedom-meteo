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

/*
 * Read-only endpoint of the Alexa skill « Ma météo » (folder alexa-skill/):
 * GET jeeMeteovilleSkill.php?apikey=<API key of the plugin>[&eq=<equipment id>] -> JSON (meteovilleEngine::skillData).
 * The equipment is the one chosen in the plugin configuration, else the first enabled one.
 */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../class/meteoville.class.php';
header('Content-Type: application/json; charset=utf-8');

if (!jeedom::apiAccess(init('apikey'), 'meteoville')) {
  http_response_code(401);
  echo json_encode(array('error' => 'Clé API invalide'));
  die();
}
$id = init('eq', config::byKey('skill_eq', 'meteoville', ''));
$eq = $id !== '' ? eqLogic::byId($id) : null;
if (!is_object($eq) || $eq->getEqType_name() != 'meteoville' || !$eq->getIsEnable()) {
  $eq = null;
  foreach (eqLogic::byType('meteoville', true) as $candidate) {
    $eq = $candidate;
    break;
  }
}
if (!is_object($eq)) {
  http_response_code(404);
  echo json_encode(array('error' => 'Aucun équipement météo actif'));
  die();
}
try {
  $today = $eq->bulletinText('today');
  $tomorrow = $eq->bulletinText('tomorrow');
  $data = meteovilleEngine::skillData($eq->getCache('widget', null), $today, $tomorrow);
} catch (Exception $e) {
  log::add('meteoville', 'warning', 'Skill Alexa : ' . $e->getMessage());
  $data = null;
}
if ($data === null) {
  http_response_code(503);
  echo json_encode(array('error' => 'Prévisions pas encore disponibles'));
  die();
}
echo json_encode($data, JSON_UNESCAPED_UNICODE);
