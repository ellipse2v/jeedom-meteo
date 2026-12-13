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
      <label class="col-sm-4 control-label">{{Clé API Météo-France}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Facultative, pour les alertes de vigilance. Clé gratuite : portail-api.meteofrance.fr, API « Vigilance » (DPVigilance).}}"></i></sup>
      </label>
      <div class="col-sm-6">
        <input class="configKey form-control" data-l1key="mf_apikey" type="password" autocomplete="off" placeholder="{{Vide : pas de vigilance}}">
      </div>
    </div>
    <legend></legend>
    <div class="form-group">
      <div class="col-sm-10 col-sm-offset-1">
        <p>{{Chaque équipement est une ville. Les prévisions sont mises à jour toutes les 30 minutes, l'erreur des modèles à la station toutes les 3 heures, la vigilance Météo-France toutes les 25 minutes.}}</p>
        <p>{{Données : Open-Meteo (open-meteo.com, CC BY 4.0), Météo-France (meteo.data.gouv.fr, Licence Ouverte), Veðurstofa Íslands (vedur.is).}}</p>
      </div>
    </div>
  </fieldset>
</form>
