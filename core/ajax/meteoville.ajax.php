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

try {
  require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();

  $eq = meteoville::byId(init('id'));
  if (!is_object($eq) || $eq->getEqType_name() !== 'meteoville') {
    throw new Exception(__('Equipement introuvable, sauvegardez-le d\'abord', __FILE__));
  }
  $mode = in_array(init('mode'), array('auto', 'today', 'tomorrow')) ? init('mode') : null;

  // Bulletin text of the chosen content, refreshed first when older than 10 minutes
  if (init('action') == 'preview') {
    ajax::success($eq->bulletinText($mode));
  }

  // Send the chosen bulletin now to the configured message commands (test button)
  if (init('action') == 'sendNow') {
    ajax::success($eq->sendBulletin($mode));
  }

  // Current alerts (vigilance and gusts), without sending them
  if (init('action') == 'alerts') {
    ajax::success($eq->alertPreview());
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
