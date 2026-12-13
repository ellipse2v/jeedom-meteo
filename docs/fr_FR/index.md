# Plugin Météo Ville

Prévisions météo par ville pour Jeedom, avec la même logique que le site
[ellipse2v.github.io/meteo](https://ellipse2v.github.io/meteo/) :

- prévisions [Open-Meteo](https://open-meteo.com/) (sans clé), Météo-France AROME/ARPEGE par défaut,
  DMI HARMONIE en Islande, ou le modèle de votre choix ; le meilleur modèle Open-Meteo complète ce que
  le modèle choisi ne fournit pas (jours suivants, probabilité de pluie) ;
- correction des températures par une station de mesure proche : l'erreur moyenne du modèle à la
  station sur les 3 derniers jours est retirée des prévisions (au plus 5 °C) ;
- commandes info (température, ressenti, conditions, min/max du jour et du lendemain, pluie, vent…) ;
- bulletin texte en français, envoyable à heure fixe vers Telegram ou toute commande de type message ;
- alertes tempête : vigilance Météo-France du département et rafales prévues au-dessus d'un seuil.

## Installation

Plugin hors Market, installé depuis GitHub :

1. *Réglages → Système → Configuration → onglet Mises à jour/Market*, section **GitHub** : activez-la et
   sauvegardez (pas de jeton : le dépôt est public).
2. *Plugins → Gestion des plugins → + Ajouter un plugin* :

   | Champ | Valeur |
   | --- | --- |
   | Type de source | GitHub |
   | ID logique du plugin | `meteoville` (exactement) |
   | Utilisateur ou organisation | `ellipse2v` |
   | Nom du dépôt | `jeedom-meteo` |
   | Branche | `main` |

3. Sauvegardez, attendez la fin de l'installation, rechargez la page, ouvrez **Météo Ville** et cliquez
   sur **Activer**.
4. Mises à jour : *Gestion des plugins → Météo Ville → Mettre à jour*.

À la main : copiez le dossier dans `plugins/meteoville` de Jeedom, puis activez le plugin. Aucune
dépendance : seulement PHP avec curl, déjà présent dans Jeedom.

## Ajouter une ville

*Plugins → Météo → Météo Ville → Ajouter une ville*, puis :

| Champ | Rôle |
| --- | --- |
| Pays / Ville | Liste des villes du site (`core/config/cities.json`) : coordonnées, altitude, modèle et station sont repris automatiquement. Choisissez « Autre lieu » pour saisir des coordonnées. |
| Nom affiché | Nom de la ville dans le bulletin. |
| Latitude / longitude | En degrés décimaux (clic droit sur la plupart des cartes). |
| Altitude | Facultative. Utile en montagne : les modèles sont ramenés à cette altitude. |
| Modèle | Automatique (Météo-France en France, DMI en Islande, meilleur modèle ailleurs) ou un modèle précis. |
| Correction par la station | Active par défaut. |
| Station de mesure | Facultative. Vide : station de la liste des villes, sinon la plus proche à moins de 25 km (France : réseau Météo-France, Islande : Veðurstofa Íslands). Pour forcer une station, indiquez son fournisseur et son numéro (ex. Météo-France `94068001`). |
| Capteur local (humidité, pression) | Facultatifs. Commandes humidité (%) et pression (hPa) du même capteur, par exemple l'Aqara WSDCGQ11LM. Voir ci-dessous. |
| Capteur local (température) | Facultatif, en plus de la station. Commande température d'un capteur extérieur de votre Jeedom (Aqara WSDCGQ11LM, sonde Zigbee…), choisie avec l'icône liste. Voir ci-dessous. |

Les prévisions sont mises à jour toutes les 30 minutes (et à chaque sauvegarde), l'erreur des modèles à
la station toutes les 3 heures. En France les mesures publiées par Météo-France ont 6 à 30 heures de
retard : c'est suffisant pour mesurer l'erreur des modèles, mais la « température mesurée » n'est pas
une valeur en temps réel. En Islande elles sont horaires. Le bulletin ne cite la mesure que si elle a moins de 3 heures.

### Capteur local

Votre propre capteur extérieur est à l'endroit exact de la ville, et ses mesures sont en temps réel
(celles de Météo-France ont 6 à 30 heures de retard). Quand il est configuré :

- dès 12 heures d'historique, la correction se fait avec lui plutôt qu'avec la station. La station
  Météo-France reste affichée et reprend la main si le capteur ne remonte plus ;
- le plugin lit jusqu'à 30 jours d'historique. À partir de 7 jours, la correction dépend aussi de
  l'heure : un modèle trop froid la nuit et trop chaud l'après-midi est corrigé différemment la nuit et
  l'après-midi (le maximum du jour prend la correction de l'après-midi, le minimum celle de la nuit) ;
- le bulletin cite sa dernière mesure (« Mesuré par Aqara jardin : 6,3° à 21h ») et la commande
  *Référence de la correction* indique ce qui a servi (« capteur Aqara jardin » ou « station … »).

Avec l'**humidité** du capteur, l'humidité prévue est corrigée de l'écart moyen des modèles sur
3 jours (au plus 20 %). Elle sert aussi au risque de **brouillard** ou de **gelée blanche** de la
nuit (air presque saturé, vent faible ; gelée si la température descend vers 1 °C ou moins),
calculé dans tous les cas, plus juste avec le capteur.

Avec la **pression**, le plugin la ramène au niveau de la mer (pour la comparer aux cartes et aux
autres stations), calcule sa tendance sur 3 heures (stable, en hausse ou en baisse, lente, rapide ou
très rapide) et peut envoyer une alerte si elle chute d'au moins 3 hPa en 3 heures (réglage
*Chute de pression* dans la section Alertes, réglé à 3 hPa dès que le capteur de pression est renseigné ; videz-le pour désactiver), ce qui annonce souvent un coup de vent. Le bulletin
l'indique : « Pression 1 008 hPa, en baisse rapide (−3,4 hPa en 3 h) ».

L'historique des commandes est activé automatiquement. Placez le capteur dehors, à l'ombre et à
l'abri de la pluie, loin d'un mur chauffé : au soleil, il fausserait la correction.

## Widget

L'équipement s'affiche en carte météo : conditions actuelles, min/max et pluie du jour, 24 prochaines
heures, 5 jours et tendance à 15 jours. Chaque jour porte un indice de fiabilité (Bonne, Moyenne,
Faible) calculé comme sur le site : écart entre le 10e et le 90e percentile du maximum prévu par les
51 membres de l'ensemble ECMWF (moins de 3 °C : bonne, moins de 6 °C : moyenne, au-delà : faible). Sur un design, un widget de 150 px de haut ou moins devient une bande compacte
(température, vent, min/max, pluie, alerte pluie du lendemain). Le widget reprend les classes
`jd-meteo-*` du design personnalisé (custom.css) : sur un design, il prend donc le même style que
l'ancienne carte MeteoFull. Décochez *Widget météo* pour revenir à l'affichage standard des commandes.

Sur le dashboard :

![Widget sur le dashboard](../images/widget-dashboard.png)

Sur un design avec le style personnalisé `jd-meteo-*`, en carte complète puis en bande compacte :

![Widget sur un design](../images/widget-design.png)

![Bande compacte sur un design](../images/widget-bandeau.png)

*Captures réalisées avec des données d'exemple.*

## Commandes

| Commande | Type | Contenu |
| --- | --- | --- |
| Température, Ressenti | numérique, °C | Heure en cours, corrigées par la station |
| Conditions, Code météo | texte, numérique | Libellé français et code WMO de l'heure en cours |
| Humidité, Nébulosité | numérique, % | |
| Vent, Rafales, Direction du vent | numérique | km/h, degrés ; « Direction du vent (texte) » : N, NE, E… |
| Pluie (heure), Probabilité de pluie | numérique | mm, % |
| Pluie heure suivante | numérique, mm | Pluie prévue dans l'heure qui vient (historisée) |
| Pluie 24 h passées | numérique, mm | Cumul des 24 dernières heures selon le modèle, pas un pluviomètre (historisée) |
| Min / Max / Pluie / Probabilité pluie / Vent max / Rafales max / Conditions aujourd'hui | | Journée en cours |
| Les mêmes pour demain | | |
| Fiabilité demain | texte | Bonne, Moyenne ou Faible (ensemble ECMWF) |
| Lever / Coucher du soleil, Indice UV max | | Aujourd'hui |
| Station, Température mesurée, Heure de la mesure | | Dernière mesure de la station |
| Correction appliquée | numérique, °C | Décalage appliqué au modèle principal (0 si pas de correction) |
| Référence de la correction | texte | « capteur … » ou « station … » |
| Pression (niveau de la mer), Tendance pression 3 h, Tendance pression (texte) | numérique, hPa / texte | Avec le capteur de pression |
| Brouillard ou gelée cette nuit | texte | Par exemple « Gelée blanche possible vers 5h (0°) » ; vide sinon |
| Modèle | texte | Modèle principal |
| Vigilance Météo-France | numérique | Couleur la plus forte en cours aujourd'hui dans le département : 1 verte, 2 jaune, 3 orange, 4 rouge (0 : pas de donnée) |
| Vigilance (texte) | texte | Par exemple « orange vent violent, jaune orages » ; vide si tout est vert |
| Alertes | texte | Alertes en cours (vigilance au niveau choisi, rafales au-dessus du seuil), une par ligne |
| Bulletin | texte | Reste de la journée puis demain ; demain seulement après 18 h |
| Bulletin aujourd'hui, Bulletin demain | texte | |
| Mise à jour | texte | Date de la dernière mise à jour |
| Rafraîchir | action | Met à jour tout de suite |
| Envoyer le bulletin | action | Envoie le bulletin vers les commandes configurées dans l'équipement |

Exemple de bulletin :

```
📍 Météo Saint-Maur-des-Fossés, mercredi 2 décembre à 7h
☁️ Maintenant : 4° (ressenti 1°), couvert, vent SO 15 km/h

🌧️ Aujourd'hui : Pluie faible, 3° / 9°, 2,4 mm (70 %), vent SO 20 km/h, rafales 55
☁️ Matin : Couvert, 4° à 6°, sec, vent 15 km/h
⛅ Midi : Partiellement nuageux, 7° à 8°, sec, vent 15 km/h
🌧️ Après-midi : Pluie faible, 7° à 9°, 2,4 mm (70 %), vent 15 km/h, rafales 55
⛅ Soirée : Partiellement nuageux, 4° à 6°, sec, vent 15 km/h
🌅 Coucher du soleil 16h54

⛅ Demain jeudi 3 : Partiellement nuageux, 2° / 9°, sec, vent SO 20 km/h
…
ℹ️ Modèle : Météo-France AROME/ARPEGE, corrigé de −0,8 °C (station Saint-Maur (ST-MAUR)).
```

## Recevoir le bulletin sur Telegram

Prérequis : le plugin **Telegram** est installé, son bot configuré, et vous avez écrit au bot une
première fois pour qu'il crée la commande à votre nom (ex. `#[Maison][Telegram][Sylvain]#`).

### Méthode 1 : dans l'équipement (le plus simple)

Dans la section *Bulletin* de la ville :

1. **Envoyer à** : cliquez sur l'icône liste et choisissez la commande Telegram (plusieurs commandes
   possibles, séparées par `&&`).
2. **Programmation** : expression cron, par exemple `0 7 * * *` pour 7 h 00 tous les jours,
   `30 6 * * 1-5` pour 6 h 30 en semaine, `0 7,19 * * *` pour 7 h et 19 h.
3. **Contenu** : reste de la journée puis demain (défaut), journée entière d'aujourd'hui (matin compris) ou demain.
4. **Titre** (facultatif) : passé dans le champ titre de la commande, le plugin Telegram y lit ses
   options, par exemple `disable_notification=1` pour un envoi silencieux.

Sauvegardez. **Voir le bulletin** affiche le texte du contenu choisi et **Envoyer maintenant** l'envoie
tout de suite aux commandes configurées (la commande action *Envoyer le bulletin* fait de même).

### Méthode 2 : un scénario (pour choisir la ville ou l'heure ailleurs)

Créez un scénario :

- **Mode** : programmé, **Programmation** : `0 7 * * *` (7 h 00 tous les jours).
- **Bloc Action** :
  - `#[Maison][Météo Saint-Maur][Rafraîchir]#` (facultatif : force des données fraîches) ;
  - action `#[Maison][Telegram][Sylvain]#`, **Message** : `#[Maison][Météo Saint-Maur][Bulletin]#`.

Variante avec une ville choisie dans une variable (par exemple réglée par un autre scénario, un
virtuel ou une interaction) :

- **Bloc SI** `variable(ville_meteo) == "islande"`
  - **ALORS** : Telegram, message `#[Maison][Météo Vík][Bulletin demain]#`
  - **SINON** : Telegram, message `#[Maison][Météo Saint-Maur][Bulletin]#`

Variante sur événement (alerte pluie) : scénario déclenché par
`#[Maison][Météo Saint-Maur][Probabilité pluie demain]#`, bloc SI
`#[Maison][Météo Saint-Maur][Probabilité pluie demain]# >= 70`, action Telegram avec le message
`Pluie probable demain : #[Maison][Météo Saint-Maur][Pluie demain]# mm`.

Les noms entre crochets sont ceux de votre installation : utilisez le bouton de sélection de commande
de l'éditeur de scénario plutôt que de les taper.

## Alertes tempête et vigilance Météo-France

Le plugin peut envoyer une alerte, en plus du bulletin, aux mêmes commandes **Envoyer à** :

- **Vigilance Météo-France** du département de la ville (vent violent, orages, pluie-inondation,
  neige-verglas, canicule, grand froid, crues, avalanches, vagues-submersion), pour aujourd'hui et
  demain, à partir du niveau choisi (orange par défaut) ;
- **Chute de pression** mesurée par votre capteur (par exemple 3 hPa en 3 heures), souvent
  le signe d'un coup de vent qui arrive ;
- **Rafales prévues** : si les rafales prévues dans les 48 prochaines heures atteignent le seuil
  choisi (par exemple 80 km/h). Fonctionne partout, sans clé.

La situation est vérifiée toutes les 30 minutes. Chaque épisode n'est envoyé qu'une fois : un
passage de jaune à orange, un nouveau phénomène ou un nouveau jour de rafales donne une nouvelle
alerte. Exemple :

```
⚠️ Alerte météo Saint-Maur-des-Fossés
🟠 Vigilance orange vent violent (94), du mercredi 2 à 13h au jeudi 3 à 6h.
💨 Rafales jusqu’à 95 km/h aujourd'hui vers 14h (au-dessus de 80 km/h de 12h à 17h).
```

### Obtenir la clé API Météo-France (gratuite)

1. Créez un compte sur [portail-api.meteofrance.fr](https://portail-api.meteofrance.fr/).
2. Dans *API*, choisissez **Données Publiques Vigilance** et cliquez sur *Souscrire*.
3. Générez un jeton de type **API Key** (et non OAuth2) pour cette API, avec la durée de validité la
   plus longue proposée, puis copiez la clé.
4. Dans Jeedom : *Plugins → Gestion des plugins → Météo Ville*, champ **Clé API Météo-France**,
   sauvegardez.

Les intitulés du portail peuvent changer. La clé expire à la date choisie : à ce moment, le log
indique « vigilance indisponible » et il faut en générer une nouvelle.

Dans l'équipement, section *Alertes* : choisissez le niveau de vigilance et, si vous le souhaitez,
un seuil de rafales, puis sauvegardez. **Voir les alertes en cours** affiche ce qui serait envoyé
(rien n'est envoyé) et signale une clé absente ou une vigilance indisponible. La vigilance ne
concerne que la France métropolitaine.

Pour une autre action qu'un message (allumer une lampe, fermer les volets…), déclenchez un scénario
sur la commande `Vigilance Météo-France` (par exemple `>= 3`) ou `Rafales max demain`.

## Skill Alexa « Ma météo »

Une skill Alexa privée, gratuite et hébergée par Amazon, lit le bulletin du plugin. Sur un Echo Show, elle affiche
aussi une carte : l'heure actuelle, les 8 prochaines heures et les 5 prochains jours. Le code est dans le dossier
`alexa-skill/` du dépôt.

- « Alexa, ouvre ma météo » : la météo du jour.
- « Alexa, demande à ma météo pour demain » : la météo de demain.

La skill reste en mode développement : elle n'est pas publiée et ne marche que sur les Echo du compte Amazon qui l'a
créée.

### 1. Côté Jeedom

1. Dans **Plugins → Gestion des plugins → Météo ville → Configuration**, choisissez la **ville lue par la skill**,
   puis copiez l'**adresse à mettre dans la skill**. Cette adresse contient la clé API du plugin : ne la partagez pas.
2. Amazon doit pouvoir joindre cette adresse depuis Internet en HTTPS. Si Jeedom est derrière un reverse proxy,
   publiez uniquement ce chemin, par exemple avec nginx :

   ```nginx
   location = /plugins/meteoville/core/php/jeeMeteovilleSkill.php {
       proxy_pass http://ADRESSE_DE_JEEDOM;
       proxy_set_header Host $host;
   }
   ```

   Avec l'adresse publique, vérifiez depuis un téléphone en 4G que la page affiche du JSON.

### 2. Créer la skill (une fois)

1. Sur [developer.amazon.com/alexa/console/ask](https://developer.amazon.com/alexa/console/ask), connectez-vous avec le
   compte Amazon de vos Echo, puis cliquez sur **Create Skill**. Nom : `Ma météo`, langue **French (FR)**, type
   **Other → Custom**, hébergement **Alexa-hosted (Node.js)**, modèle **Start from scratch**.
2. Onglet **Build → Interaction Model → JSON Editor** : collez `alexa-skill/skill-package/interactionModels/custom/fr-FR.json`,
   puis **Save** et **Build skill**.
3. **Build → Interfaces** : activez **Alexa Presentation Language** (cochez au moins Echo Show), puis **Save**.
4. Onglet **Code** : remplacez `index.js` et `package.json` par ceux de `alexa-skill/lambda/`, puis ajoutez
   `weather.js` et `apl/meteo.json`. Créez enfin `config.js` à partir de `config.example.js`, avec l'adresse copiée dans
   Jeedom. Cliquez sur **Deploy**.
5. Onglet **Test** : choisissez **Development**, puis écrivez « ouvre ma météo ».

Pour la mettre à jour plus tard, recopiez les fichiers modifiés de `alexa-skill/lambda/` dans l'onglet Code, puis
cliquez sur Deploy.

## Ajouter des villes à la liste

La liste vient de `core/config/cities.json`, le même fichier que le site (même format, documenté dans
le README du site). Une mise à jour du plugin écrase ce fichier : pour une ville personnelle, préférez
« Autre lieu » avec ses coordonnées.

## Dépannage

Le log `meteoville` (niveau *Debug* dans *Configuration du plugin → Logs*) indique la station utilisée,
l'erreur de chaque modèle et les appels en échec. Jeedom doit pouvoir joindre `api.open-meteo.com`,
`www.data.gouv.fr`, `tabular-api.data.gouv.fr`, `geo.api.gouv.fr`, `api.vedur.is` et, pour la
vigilance, `public-api.meteofrance.fr`.

## Sources et licences des données

- Prévisions : [Open-Meteo](https://open-meteo.com/), CC BY 4.0, usage non commercial gratuit.
- Mesures France : Météo-France, « Données climatologiques de base horaires » sur
  [meteo.data.gouv.fr](https://meteo.data.gouv.fr/), Licence Ouverte 2.0.
- Mesures Islande : [Veðurstofa Íslands](https://www.vedur.is/).
- Vigilance : Météo-France, API « Données Publiques Vigilance » ([portail-api.meteofrance.fr](https://portail-api.meteofrance.fr/)).

## Licence

Le plugin est distribué sous licence [GNU AGPL v3](../../LICENSE).
