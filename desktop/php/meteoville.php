<?php
if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('meteoville');
sendVarToJS('eqType', $plugin->getId());
sendVarToJS('meteovillePresets', meteoville::presets());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
  <div class="col-xs-12 eqLogicThumbnailDisplay">
    <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
    <div class="eqLogicThumbnailContainer">
      <div class="cursor eqLogicAction logoPrimary" data-action="add">
        <i class="fas fa-plus-circle"></i>
        <br>
        <span>{{Ajouter une ville}}</span>
      </div>
      <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
        <i class="fas fa-wrench"></i>
        <br>
        <span>{{Configuration}}</span>
      </div>
    </div>
    <legend><i class="fas fa-cloud-sun"></i> {{Mes villes}}</legend>
    <?php
    if (count($eqLogics) == 0) {
      echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucune ville, cliquez sur "Ajouter une ville" pour commencer}}</div>';
    } else {
      echo '<div class="input-group" style="margin:5px;">';
      echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
      echo '<div class="input-group-btn">';
      echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
      echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
      echo '</div>';
      echo '</div>';
      echo '<div class="eqLogicThumbnailContainer">';
      foreach ($eqLogics as $eqLogic) {
        $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
        echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
        echo '<img src="' . $plugin->getPathImgIcon() . '">';
        echo '<br>';
        echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
        echo '<span class="hiddenAsCard displayTableRight hidden">';
        echo '<span class="label label-info">' . htmlspecialchars($eqLogic->getConfiguration('city_name', '')) . '</span> ';
        if ($eqLogic->getConfiguration('send_cron', '') != '') {
          echo '<span class="label label-success" title="{{Envoi programmé du bulletin}}"><i class="fas fa-paper-plane"></i> ' . htmlspecialchars($eqLogic->getConfiguration('send_cron')) . '</span> ';
        }
        echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
        echo '</span>';
        echo '</div>';
      }
      echo '</div>';
    }
    ?>
  </div>

  <div class="col-xs-12 eqLogic" style="display: none;">
    <div class="input-group pull-right" style="display:inline-flex">
      <span class="input-group-btn">
        <a class="btn btn-default btn-sm eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a>
        <a class="btn btn-default btn-sm eqLogicAction" data-action="copy"><i class="fas fa-copy"></i> {{Dupliquer}}</a>
        <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
        <a class="btn btn-danger btn-sm eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
      </span>
    </div>
    <ul class="nav nav-tabs" role="tablist">
      <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
      <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
      <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
    </ul>
    <div class="tab-content" style="height:calc(100% - 50px);overflow:auto;overflow-x: hidden;">
      <div role="tabpanel" class="tab-pane active" id="eqlogictab">
        <form class="form-horizontal">
          <fieldset>
            <div class="col-lg-6">
              <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Météo Saint-Maur}}">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="object_id">
                    <option value="">{{Aucun}}</option>
                    <?php
                    foreach ((jeeObject::buildTree(null, false)) as $object) {
                      echo '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                    }
                    ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                <div class="col-sm-6">
                  <?php
                  foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                    echo '<label class="checkbox-inline">';
                    echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
                    echo '</label>';
                  }
                  ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Options}}</label>
                <div class="col-sm-6">
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
                </div>
              </div>

              <legend><i class="fas fa-map-marker-alt"></i> {{Ville}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Pays}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="country" id="sel_meteovilleCountry">
                    <option value="">{{Autre lieu (coordonnées)}}</option>
                  </select>
                </div>
              </div>
              <div class="form-group meteoville-preset">
                <label class="col-sm-4 control-label">{{Ville}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="city" id="sel_meteovilleCity"></select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Nom affiché}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Nom de la ville dans le bulletin}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="city_name" placeholder="{{Saint-Maur-des-Fossés}}">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Latitude / longitude}}</label>
                <div class="col-sm-3">
                  <input type="text" class="eqLogicAttr form-control meteoville-coord" data-l1key="configuration" data-l2key="lat" placeholder="48.7939">
                </div>
                <div class="col-sm-3">
                  <input type="text" class="eqLogicAttr form-control meteoville-coord" data-l1key="configuration" data-l2key="lon" placeholder="2.4932">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Altitude (m)}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Utile en montagne : les températures des modèles sont ramenées à cette altitude.}}"></i></sup>
                </label>
                <div class="col-sm-3">
                  <input type="text" class="eqLogicAttr form-control meteoville-coord" data-l1key="configuration" data-l2key="elevation">
                </div>
              </div>

              <legend><i class="fas fa-satellite-dish"></i> {{Modèle et station}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Modèle}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Modèle des premiers jours. Le meilleur modèle Open-Meteo complète ce qu'il ne fournit pas.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="model">
                    <option value="auto">{{Automatique (Météo-France en France, DMI en Islande)}}</option>
                    <?php
                    foreach (meteoville::modelList() as $id => $name) {
                      echo '<option value="' . $id . '">' . htmlspecialchars($name) . '</option>';
                    }
                    ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Correction par la station}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Retire des températures prévues l'erreur moyenne du modèle au capteur local ou à la station de mesure sur les 3 derniers jours (au plus 5 °C).}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="correction" checked>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Station de mesure}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Vide : station de la liste des villes, sinon la plus proche à moins de 25 km (France et Islande).}}"></i></sup>
                </label>
                <div class="col-sm-3">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="station_provider">
                    <option value="meteofrance">Météo-France</option>
                    <option value="imo">Veðurstofa Íslands</option>
                  </select>
                </div>
                <div class="col-sm-3">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="station_id" placeholder="{{n° de station}}">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Capteur local (température)}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Commande température d'un capteur extérieur de Jeedom (Aqara, Zigbee…), en plus de la station : avec au moins 12 h d'historique, la correction se fait avec lui (jusqu'à 30 jours, selon l'heure de la journée). Son historique est activé automatiquement. Placez-le dehors, à l'ombre.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="local_temp_cmd" placeholder="#[Jardin][Aqara][Température]#">
                    <span class="input-group-btn">
                      <a class="btn btn-default roundedRight bt_meteovilleSelectInfo" data-target="local_temp_cmd" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a>
                    </span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Capteur local (humidité)}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Corrige l'humidité prévue (écart des modèles sur 3 jours) et affine le risque de brouillard ou de gelée blanche.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="local_hum_cmd" placeholder="#[Jardin][Aqara][Humidité]#">
                    <span class="input-group-btn">
                      <a class="btn btn-default roundedRight bt_meteovilleSelectInfo" data-target="local_hum_cmd" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a>
                    </span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Capteur local (pression)}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif, en hPa. Pression ramenée au niveau de la mer, tendance sur 3 heures et alerte en cas de chute rapide.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="local_pressure_cmd" placeholder="#[Jardin][Aqara][Pression]#">
                    <span class="input-group-btn">
                      <a class="btn btn-default roundedRight bt_meteovilleSelectInfo" data-target="local_pressure_cmd" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a>
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <div class="col-lg-6">
              <legend><i class="fas fa-th-large"></i> {{Affichage}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Widget météo}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Carte météo complète (heure par heure, 5 jours). Sur un design, un widget de 150 px de haut ou moins devient une bande compacte. Décoché : affichage standard des commandes Jeedom.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widget" checked>
                </div>
              </div>

              <legend><i class="fas fa-paper-plane"></i> {{Bulletin}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Emojis}}</label>
                <div class="col-sm-6">
                  <input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="emoji" checked>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Envoyer à}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Commande(s) action de type message, par exemple un utilisateur du plugin Telegram. Plusieurs commandes séparées par &&.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="send_cmd" placeholder="#[Maison][Telegram][Sylvain]#">
                    <span class="input-group-btn">
                      <a class="btn btn-default roundedRight" id="bt_meteovilleSelectSendCmd" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a>
                    </span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Programmation}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Expression cron, par exemple 0 7 * * * pour 7h00 tous les jours. Vide : pas d'envoi automatique.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="send_cron" placeholder="0 7 * * *">
                    <span class="input-group-btn">
                      <a class="btn btn-default cursor jeeHelper roundedRight" data-helper="cron" title="{{Assistant cron}}"><i class="fas fa-question-circle"></i></a>
                    </span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Contenu}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="send_mode">
                    <option value="auto">{{Reste de la journée puis demain (demain seul après 18h)}}</option>
                    <option value="today">{{Aujourd'hui (journée entière)}}</option>
                    <option value="tomorrow">{{Demain}}</option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Titre}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Champ titre de la commande message (options Telegram, par exemple disable_notification=1).}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="send_title">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Test}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Utilise le contenu choisi ci-dessus et la configuration sauvegardée.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <a class="btn btn-default" id="bt_meteovillePreview"><i class="fas fa-eye"></i> {{Voir le bulletin}}</a>
                  <a class="btn btn-primary" id="bt_meteovilleSendNow"><i class="fas fa-paper-plane"></i> {{Envoyer maintenant}}</a>
                </div>
              </div>
              <div class="form-group">
                <div class="col-sm-10 col-sm-offset-1">
                  <pre id="pre_meteovilleBulletin" style="display:none;white-space:pre-wrap;"></pre>
                </div>
              </div>

              <legend><i class="fas fa-exclamation-triangle"></i> {{Alertes}}</legend>
              <div class="form-group">
                <div class="col-sm-10 col-sm-offset-1">
                  <p class="help-block">{{Envoyées une seule fois par épisode, dès qu'elles apparaissent (vérification toutes les 30 minutes), aux commandes « Envoyer à » ci-dessus.}}</p>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Vigilance Météo-France}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Vigilance du département de la ville (vent, orages, pluie, neige, canicule…). Demande la clé API Météo-France dans la configuration du plugin.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="alert_vigilance">
                    <option value="3">{{Orange et rouge}}</option>
                    <option value="2">{{Jaune, orange et rouge}}</option>
                    <option value="4">{{Rouge seulement}}</option>
                    <option value="0">{{Désactivée}}</option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Rafales prévues}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Alerte si les rafales prévues dans les 48 prochaines heures atteignent ce seuil. Vide : désactivé.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="number" min="30" max="250" step="5" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="alert_gust" placeholder="80">
                    <span class="input-group-addon roundedRight">km/h</span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Chute de pression}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Avec le capteur de pression : alerte si la pression baisse d'au moins cette valeur en 3 heures (3 hPa : chute rapide). Vide : désactivé.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="number" min="1" max="20" step="0.5" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="alert_pressure" placeholder="3">
                    <span class="input-group-addon roundedRight">{{hPa en 3 h}}</span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Test}}</label>
                <div class="col-sm-6">
                  <a class="btn btn-default" id="bt_meteovilleAlerts"><i class="fas fa-eye"></i> {{Voir les alertes en cours}}</a>
                </div>
              </div>
              <div class="form-group">
                <div class="col-sm-10 col-sm-offset-1">
                  <pre id="pre_meteovilleAlerts" style="display:none;white-space:pre-wrap;"></pre>
                </div>
              </div>
            </div>
          </fieldset>
        </form>
      </div>

      <div role="tabpanel" class="tab-pane" id="commandtab">
        <br><br>
        <table id="table_cmd" class="table table-bordered table-condensed">
          <thead>
            <tr>
              <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
              <th style="min-width:200px;width:300px;">{{Nom}}</th>
              <th style="min-width:140px;width:200px;">{{Type}}</th>
              <th style="min-width:200px;">{{Options}}</th>
              <th>{{Etat}}</th>
              <th style="min-width:80px;width:140px;">{{Actions}}</th>
            </tr>
          </thead>
          <tbody>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
include_file('desktop', 'meteoville', 'js', 'meteoville');
include_file('core', 'plugin.template', 'js');
?>
