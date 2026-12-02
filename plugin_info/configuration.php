<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal">
  <fieldset>
    <div class="form-group">
      <div class="col-sm-10 col-sm-offset-1">
        <p>{{Aucune configuration globale : chaque équipement est une ville. Les prévisions sont mises à jour toutes les 30 minutes, l'erreur des modèles à la station toutes les 3 heures.}}</p>
        <p>{{Données : Open-Meteo (open-meteo.com, CC BY 4.0), Météo-France (meteo.data.gouv.fr, Licence Ouverte), Veðurstofa Íslands (vedur.is).}}</p>
      </div>
    </div>
  </fieldset>
</form>
