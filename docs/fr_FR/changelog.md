# Changelog

## 1.8 (2026-12-14)

- Open-Meteo surchargé (« HTTP 503 The service is overloaded ») : la requête est retentée deux fois (après 5 s puis 20 s). Si elle échoue encore, le rafraîchissement n'est plus qu'un avertissement tant que les données ont moins de 2 h ; il redevient une erreur (centre de messages) au-delà. L'envoi programmé du bulletin utilise alors le dernier bulletin s'il a moins de 2 h.

## 1.7 (2026-12-13)

- La skill Alexa « Ma météo » quitte le plugin : elle est maintenant dans le dépôt du site (ellipse2v/meteo) et calcule la météo elle-même. Le point d'accès `core/php/jeeMeteovilleSkill.php` et la section « Skill Alexa » de la configuration sont supprimés : si vous aviez publié ce chemin sur Internet (nginx), retirez-le.

## 1.6 (2026-12-13)

- Skill Alexa « Ma météo » (dossier `alexa-skill/`) : « Alexa, ouvre ma météo » lit le bulletin du jour et affiche une carte sur Echo Show (maintenant, heures, jours) ; « … pour demain » pour le lendemain. Point d'accès en lecture seule `core/php/jeeMeteovilleSkill.php` protégé par la clé API du plugin ; ville et adresse dans la configuration du plugin.

## 1.5 (2026-12-13)

- Commandes « Pluie heure suivante » et « Pluie 24 h passées » (en mm, historisées), par exemple pour un scénario d'arrosage. La prévision demande aussi la veille à Open-Meteo pour le cumul sur 24 h.

## 1.4 (2026-12-03)

- Humidité et pression du capteur local : correction de l'humidité prévue, risque de brouillard ou de gelée blanche, pression au niveau de la mer, tendance sur 3 h et alerte de chute rapide.
- Capteur local (température d'un capteur Jeedom, par exemple Aqara) en plus de la station : correction en temps réel sur 30 jours d'historique, selon l'heure de la journée ; mesure citée dans le bulletin ; commande « Référence de la correction ».

## 1.3 (2026-12-03)

- Alertes : vigilance Météo-France du département (clé API gratuite) et rafales prévues au-dessus d'un seuil, envoyées une fois par épisode vers Telegram ; commandes « Vigilance Météo-France », « Vigilance (texte) » et « Alertes ».
- Le bulletin ne cite plus la dernière mesure de la station si elle a plus de 3 heures.

## 1.2 (2026-12-02)

- Fichier de licence (AGPL v3) et captures du widget dans la documentation.
- Tendance 15 jours et indice de fiabilité (ensemble ECMWF, comme sur le site) dans le widget, le bulletin et la commande « Fiabilité demain ».
- Le bulletin « Aujourd'hui » couvre toute la journée.

## 1.1 (2026-12-02)

- Widget météo (carte complète ou bande compacte sur un design), aux classes du design personnalisé.
- Boutons « Voir le bulletin » et « Envoyer maintenant » pour le contenu choisi.
- Prévisions sur 5 jours.

## 1.0 (2026-12-02)

- Première version : prévisions Open-Meteo par ville, choix du modèle, correction par station
  (Météo-France, Veðurstofa Íslands), commandes info, bulletin texte et envoi programmé vers une
  commande message (Telegram).
