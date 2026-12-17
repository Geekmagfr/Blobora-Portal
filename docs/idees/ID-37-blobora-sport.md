# ID-37 — Blobora Sport : plateforme multisports

> **Origine :** Eric (auteur par défaut du registre) ; date non consignée.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Blobora Sport : plateforme multisports et analyse exhaustive des activités.

---

## 1. Présentation et objectifs

Construire à terme une plateforme libre, gratuite, auto-hébergeable et modulaire de suivi et d'analyse multisports. Elle doit d'abord savoir collecter, synchroniser, préserver et exploiter les données issues des applications de tracking, des appareils sportifs, des capteurs externes et des services environnementaux. Le développement d'une application Android Blobora dédiée est envisagé à long terme, mais ne constitue pas une priorité : les premières versions doivent pouvoir s'appuyer sur des solutions existantes et leurs exports/synchronisations automatiques.

## 2. Vision, philosophie et principes directeurs

- **Logiciel libre et gratuit** : aucune formule Premium, aucun abonnement, aucune fonctionnalité artificiellement verrouillée. Cette règle concerne la sphère Blobora ; les modèles commerciaux des applications tierces étudiées ne sont pas un modèle à reproduire.
- **Auto-hébergement et souveraineté** : chaque utilisateur doit pouvoir déployer sa propre instance et conserver la maîtrise complète de son cloud, de ses données, de ses sauvegardes et de leur suppression.
- **Interopérabilité** : ne pas imposer une application de capture unique. Accepter les applications Android, montres, compteurs, GPS sportifs, capteurs, services et formats ouverts compatibles.
- **Conservation exhaustive** : préserver les données brutes originales, les métadonnées, les horodatages, la provenance et les unités. Les calculs et données dérivées ne doivent jamais remplacer silencieusement les mesures sources.
- **Multisports natif** : ne pas concevoir le modèle autour du seul vélo ou de la course à pied. Les sports, équipements, capteurs et métriques doivent être extensibles.
- **Architecture commune** : mutualiser le socle de collecte et de géolocalisation avec Blobora Automotive et Blobora Map (ID-36), sans fusionner les règles métier de ces projets.
- **Application Android Blobora ultérieure** : conserver la possibilité de créer une application reprenant les meilleurs éléments des solutions Open Source étudiées, mais ne pas en faire un prérequis ni une priorité initiale.

## 3. Collecte et synchronisation des activités

La plateforme doit pouvoir recevoir les activités sans demander à l'utilisateur de récupérer manuellement les fichiers enregistrés localement sur son téléphone.

Moyens de collecte à étudier :
- API HTTP/HTTPS et points d'entrée authentifiés ;
- synchronisation automatique après une séance ou dès que le réseau est disponible ;
- envoi en temps réel ou par lots de positions horodatées ;
- synchronisation différée avec file locale en cas d'absence de réseau ;
- import manuel ponctuel pour les appareils ou services ne proposant pas de synchronisation ;
- connecteurs vers des espaces de stockage auto-hébergés (Nextcloud/WebDAV, SFTP, etc.) lorsque pertinent ;
- ingestion depuis les API de services tiers, sans dépendance obligatoire à ceux-ci ;
- import de fichiers GPX, FIT, TCX, KML/KMZ, GeoJSON et autres formats utiles.

La collecte doit gérer les reprises après interruption, les doublons, les activités partielles, les changements d'heure/fuseau, les données désordonnées et les corrections envoyées ultérieurement par un appareil. La réception d'une position en direct et la finalisation d'une activité sont deux états distincts.

## 4. Inventaire des solutions existantes à étudier

Conserver la liste suivante comme base d'étude comparative, sans décision prématurée de dépendance ou de réutilisation. Vérifier l'état de maintenance, les licences, les fonctions réellement disponibles dans les versions Android, les mécanismes de synchronisation, les API, les formats et les conditions d'intégration au moment de la spécification.

**Applications Android de capture ou de suivi sportif**
1. **OpenTracks** — application de tracking sportif, GPS, activités, capteurs et export de traces ; piste prioritaire pour évaluer la capture multisport et la synchronisation via stockage compatible. Projet déplacé vers Codeberg après archivage de son ancien dépôt GitHub : https://codeberg.org/OpenTracksApp/OpenTracks
2. **RunnerUp** — application orientée entraînement, course et activités sportives, avec métriques, entraînements et intégrations vers des services tiers : https://github.com/jonasoreland/runnerup
3. **GPSLogger** — enregistreur GPS générique, capture en arrière-plan, formats multiples et possibilités d'envoi automatique vers des destinations distantes ou personnalisées : https://github.com/mendhak/gpslogger
4. **FitoTrack** — application de suivi sportif et d'historique des activités, à examiner pour son modèle de données et son expérience utilisateur : https://github.com/SamAmco/FitoTrack
5. **Colota** — outil de suivi de localisation, fonctionnement hors ligne et synchronisation vers des serveurs, intéressant comme source de positions génériques : https://github.com/dietrichmax/colota
6. **Traccar Client Android** — client de remontée GPS vers un serveur Traccar, principalement orienté télématique et suivi d'appareils : https://github.com/traccar/traccar-client

**SDK et moteurs de capture**
7. **Traccar Client SDK** — piste pour intégrer un moteur de tracking dans une future application mobile Blobora plutôt que réécrire immédiatement la gestion du GPS en arrière-plan : https://www.traccar.org/blog/traccar-client-sdk/

**Backends et plateformes auto-hébergeables à étudier**
8. **FitTrackee** — plateforme sportive auto-hébergeable, import d'activités et analyses : https://github.com/SamR1/FitTrackee
9. **Dawarich** — historique géographique auto-hébergeable, ingestion de positions et intégrations avec plusieurs clients de tracking : https://github.com/Freika/dawarich
10. **Traccar Server** — serveur GPS, API, suivi et historique de positions, particulièrement intéressant pour les usages Automotive : https://github.com/traccar/traccar

Cette liste est une base de veille et de comparaison, pas une liste de composants déjà validés. Les possibilités exactes de synchronisation directe, de WebDAV/HTTP, de capteurs et de compatibilité des versions doivent être confirmées dans l'étude. L'architecture Blobora ne doit pas dépendre d'un service cloud commercial tiers.

## 5. Modèle de données : activité, trace, mesures et provenance

Distinguer au minimum :
- **Activité** : séance sportive avec sport, utilisateur, dates, durée, contexte, équipement et métadonnées.
- **Trace** : parcours géographique ordonné, éventuellement constitué de plusieurs segments et portions.
- **Point GPS** : position horodatée avec précision, altitude, vitesse, cap et provenance lorsqu'ils existent.
- **Mesure** : valeur horodatée issue d'un capteur, d'un appareil ou d'un calcul.
- **Capteur/appareil** : source physique ou logicielle, modèle, identifiant logique, caractéristiques, unités et historique d'association.
- **Équipement** : matériel utilisé pour une activité (vélo, chaussures, planche, voile, embarcation, etc.).
- **Contexte environnemental** : observations météo et conditions associées à la séance, avec leur source et leur niveau de confiance.
- **Donnée dérivée** : résultat d'un algorithme, conservant la méthode, les paramètres et la version de calcul.

Chaque mesure devrait pouvoir porter un horodatage UTC, une unité normalisée, une source, une précision/qualité, un identifiant de capteur et un indicateur précisant si elle est brute, corrigée, estimée ou calculée. Les champs absents ne sont jamais inventés. Les données propriétaires non comprises doivent pouvoir être conservées comme extensions opaques lorsque le format le permet.

## 6. Données GPS, déplacement et altimétrie

Prévoir la collecte et l'exploitation, selon disponibilité :
- latitude, longitude, altitude et précision horizontale/verticale ;
- horodatage, vitesse instantanée, direction/cap et distance cumulée ;
- fréquence d'échantillonnage et intervalles entre points ;
- altitude GPS et altitude barométrique, sans les confondre ;
- dénivelé positif/négatif, pente et profils d'altitude ;
- pauses, arrêts, reprises, pertes de signal et ruptures de trace ;
- distance et vitesse recalculées selon des méthodes documentées.

Conserver les points d'origine. Les traitements de filtrage, lissage, correction d'altitude ou simplification doivent produire des données dérivées identifiables, avec possibilité de comparer le résultat à la source.

## 7. Capteurs sportifs et matériels externes

Étudier la prise en charge des standards et protocoles disponibles sur les appareils du marché, notamment Bluetooth Low Energy (BLE), ANT+ lorsque l'environnement le permet, ainsi que les formats d'enregistrement des montres, compteurs et GPS sportifs.

Exemples de mesures à prendre en charge selon le sport et les équipements :
- fréquence cardiaque, intervalles RR et zones cardio lorsque disponibles ;
- cadence de pédalage ou de course ;
- puissance, équilibre gauche/droite, couple et métriques associées ;
- vitesse roue, circonférence, distance et odomètre ;
- température, pression atmosphérique et altitude barométrique ;
- accéléromètre, gyroscope et autres mesures de mouvement ;
- capteurs de natation, pagaie, navigation ou autres disciplines ;
- données provenant de plusieurs capteurs simultanément.

Prévoir un registre des capteurs, leur appairage, leur calibration, leur niveau de batterie si exposé, leur association à un utilisateur ou à un équipement, ainsi que la gestion des pertes de connexion et des changements de capteur en cours de séance.

Ne pas figer la liste des métriques : le modèle doit permettre d'ajouter de nouveaux types de mesures et des profils spécifiques à un sport sans migration lourde du cœur.

## 8. Conditions météorologiques et environnementales

Associer à chaque activité un contexte environnemental reconstitué à partir de sources horodatées et géolocalisées :
- température, humidité et pression ;
- précipitations, pluie, neige et intensité ;
- vitesse et direction du vent, rafales ;
- couverture nuageuse, visibilité et phénomènes météorologiques pertinents ;
- conditions marines ou nautiques lorsqu'une source adaptée existe : état de mer, vagues, houle, courants et marées.

Sources à prévoir :
1. services météo fournissant des observations historiques et/ou des données de réanalyse ;
2. stations météo personnelles ou locales, y compris les équipements connectés déjà présents ;
3. capteurs embarqués et capteurs externes associés à la séance ;
4. montages matériels DIY connectés, par exemple anémomètre, girouette, capteur de température ou station embarquée pour kitesurf, planche à voile et voile.

L'association météo doit tenir compte de la position et de l'heure de chaque portion de trace, pas uniquement du lieu de départ. Conserver le fournisseur, l'heure de collecte, la résolution spatiale, la nature de la donnée (observation, mesure locale, prévision ou réanalyse) et une indication de fiabilité. Une donnée météo estimée ne doit jamais être présentée comme une mesure effectuée sur le sportif.

Prévoir une API d'ingestion pour les capteurs DIY et stations personnelles, avec authentification, horodatage, unités, calibration, état du matériel et mode différé hors connexion.

## 9. Gestion des sports et profils de métriques

Le système doit être multisports et extensible : cyclisme (route, VTT, ville, cargo, etc.), course, trail, marche, randonnée, natation, ski, sports nautiques (kitesurf, windsurf, voile, kayak…), et toute discipline ajoutée ultérieurement.

Un profil de sport définit les métriques pertinentes, les capteurs compatibles, les unités, les visualisations et les règles de calcul. Il ne doit pas imposer un schéma fermé à toutes les disciplines. Une séance peut aussi être multisport ou comporter plusieurs phases.

La classification du sport, de la discipline et du type de séance doit être indépendante de la nature des données réellement disponibles.

## 10. Inventaire des équipements et compteurs individuels

Permettre à chaque utilisateur de créer et gérer plusieurs équipements, notamment plusieurs vélos ou matériels spécifiques à un sport.

Exemple pour le vélo :
- vélo cargo ;
- vélo de ville ;
- vélo de route ;
- VTT ;
- autres vélos ou équipements personnels.

Pour chaque équipement, prévoir :
- nom, type, marque, modèle, description et photo facultative ;
- date d'acquisition et état ;
- composants et accessoires remplaçables si utile ;
- capteurs associés et historique de leurs associations ;
- date et valeur initiale de l'odomètre ;
- distance totale cumulée, alimentée par les activités validées ;
- historique des sorties et des opérations de maintenance ;
- possibilité de corriger une association ou une distance sans altérer la trace originale.

L'odomètre doit être propre à chaque équipement et calculé à partir des activités qui lui sont affectées, en évitant les doubles comptages. Prévoir un ajustement manuel justifié (par exemple valeur initiale ou correction d'un compteur), conservé dans un historique d'audit. Les changements de composants (pneus, chaîne, cassette, etc.) pourront disposer de compteurs dédiés si cela est pertinent.

La gestion des équipements ne doit pas être limitée au vélo : prévoir des objets extensibles pour chaussures, skis, planches, voiles, embarcations et autres matériels, avec des compteurs ou indicateurs propres à leur usage.

## 11. Exploitation, statistiques et visualisations

La valeur centrale du projet est l'exploitation des données collectées. Prévoir une interface moderne, lisible, interactive et configurable, avec graphiques et tableaux adaptés aux métriques réellement disponibles.

Périodes et agrégations :
- séance individuelle ;
- journée ;
- semaine ;
- mois ;
- année ;
- périodes personnalisées ;
- comparaison entre périodes équivalentes et évolution dans le temps.

Analyses générales :
- nombre d'activités, temps total, distance, dénivelé et répartition par sport ;
- durée active et durée totale ;
- vitesses, allures, intensités et distributions ;
- fréquence cardiaque, zones, cadence, puissance et autres séries ;
- tendances, records personnels et progression ;
- calendrier d'activités, heatmaps et répartition temporelle ;
- comparaison de parcours, séances, conditions et équipements.

Analyses par sport et par matériel :
- filtrer et agréger les statistiques par sport, discipline, équipement, capteur et type de séance ;
- comparer les vélos entre eux ou les usages d'un même vélo ;
- consulter la distance totale et l'évolution de l'odomètre de chaque vélo ;
- suivre les distances par équipement sur des périodes quotidienne, hebdomadaire, mensuelle et annuelle ;
- analyser l'usure et l'entretien du matériel à partir de son utilisation ;
- comparer des sorties réalisées avec des équipements différents, en tenant compte du contexte.

Graphiques et ergonomie :
- graphiques temporels et par distance, profils altimétriques et séries multi-capteurs ;
- tableaux filtrables, triables et exportables ;
- sélections synchronisées avec Blobora Map (ID-36) ;
- tableaux de bord configurables et indicateurs personnalisables ;
- unités et fuseaux horaires configurables ;
- affichage explicite des données manquantes, estimées ou de qualité insuffisante ;
- export des données et rapports dans des formats ouverts.

Les agrégations doivent documenter leurs conventions et ne pas additionner des grandeurs incompatibles. Les statistiques multisports doivent présenter des totaux pertinents sans masquer les différences de discipline.

## 12. Architecture technique et mutualisation avec Automotive et Blobora Map

Distinguer les responsabilités et prévoir des contrats d'intégration stables :

1. **Socle de collecte GPS et capteurs** : réception des positions et mesures, synchronisation, normalisation, dédoublonnage et conservation des sources.
2. **Backend de données d'activité** : activités, traces, segments, séries temporelles, capteurs, équipements et contexte.
3. **Moteur de traitement** : calculs, agrégations, indicateurs, enrichissement météo et analyses spécifiques aux sports.
4. **API et événements** : accès authentifié, ingestion, consultation, export, notification de synchronisation et événements d'activité.
5. **Interface Sport** : gestion des séances, équipements, tableaux de bord, statistiques et analyses.
6. **Adaptateurs de capture** : applications existantes, appareils, protocoles et, à terme, application Android Blobora.
7. **Intégration Blobora Map (ID-36)** : affichage des traces, sélection de points/segments, graphiques synchronisés, comparaison et replay.
8. **Intégration Blobora Automotive** : réutilisation du socle GPS, des formats, de l'ingestion et des outils cartographiques, avec un modèle métier automobile distinct.

Le socle GPS doit pouvoir être utilisé par Automotive sans dépendre du module Sport. Les données d'une activité sportive et celles d'un trajet automobile ne doivent pas être mélangées dans un modèle métier unique. Les composants partagés doivent être identifiés et gouvernés comme des capacités transversales.

## 13. Stockage, API, sauvegarde et maîtrise du cloud

- Déploiement auto-hébergé et documenté, sans dépendance obligatoire à un SaaS.
- API d'ingestion et de consultation documentée, authentifiée et versionnée.
- Stockage des fichiers sources et des données normalisées, avec liens de traçabilité.
- Stratégie d'indexation temporelle et géospatiale adaptée au volume.
- Sauvegarde/restauration complète, export et suppression contrôlée.
- Gestion multi-utilisateurs et droits d'accès selon les capacités du noyau Portal.
- Chiffrement des communications et protection des secrets.
- Paramétrage des services externes, clés API et limites de consommation.
- Fonctionnement dégradé et synchronisation différée.
- Possibilité de désactiver tout enrichissement externe et de conserver un fonctionnement entièrement local.
- Aucune transmission implicite des parcours ou mesures à un tiers.

Les données brutes, les données normalisées et les résultats calculés doivent être distingués afin de permettre de rejouer les traitements après évolution des algorithmes.

## 14. Confidentialité et sécurité

Les données de localisation, de santé sportive et les habitudes d'activité sont sensibles. Prévoir :
- propriété et contrôle des données par l'utilisateur ;
- permissions d'accès explicites par utilisateur, activité et équipement ;
- visibilité privée par défaut ;
- partage facultatif, limité et révocable ;
- possibilité de supprimer les données et leurs dérivés conformément à une politique documentée ;
- minimisation des données envoyées aux services météo ou autres fournisseurs ;
- gestion des secrets des capteurs et connecteurs ;
- journalisation proportionnée des accès et modifications ;
- documentation des risques liés aux parcours révélant domicile, habitudes ou lieux fréquentés.

## 15. Périmètre de l'application Android Blobora à long terme

Une application Android native Blobora pourra être développée ultérieurement en s'inspirant des avantages des solutions Open Source recensées. Elle ne constitue pas un préalable au backend ni à la première exploitation des données.

À terme, elle pourra regrouper :
- sélection du sport, de l'équipement et des capteurs ;
- capture GPS complète en arrière-plan ;
- connexion à plusieurs capteurs BLE/ANT+ selon compatibilité ;
- affichage en direct des métriques et de la qualité du signal ;
- pause/reprise et gestion des interruptions ;
- enregistrement local fiable, même sans réseau ;
- synchronisation automatique vers le cloud personnel ;
- gestion des activités et historique ;
- configuration des capteurs et calibrations ;
- prise en charge des profils de sport et des extensions.

L'étude devra comparer la réutilisation d'un SDK/moteur existant et une implémentation native, en examinant les restrictions Android sur le tracking en arrière-plan, la consommation énergétique, la compatibilité des capteurs et les licences. Ne pas développer un moteur de capture propriétaire avant d'avoir démontré qu'aucune solution existante ne répond au besoin.

## 16. Découpage indicatif des futurs travaux

Le phasage ne doit pas réduire le périmètre de la vision. Les tâches seront définies après une spécification d'architecture validée.

1. **Étude comparative et architecture** : auditer les applications et plateformes recensées, leurs licences, maintenances, formats, protocoles, synchronisations et API ; définir le modèle de données et les frontières avec ID-36 et Automotive.
2. **Socle de données et ingestion** : API authentifiée, réception automatique, stockage des sources, normalisation, dédoublonnage et synchronisation différée.
3. **Modèle GPS et formats** : points, segments, traces, horodatage, qualité, GPX, FIT, TCX et formats complémentaires.
4. **Capteurs et mesures** : registre, protocoles, unités, séries temporelles, provenance, calibration et gestion des pertes.
5. **Activités et profils multisports** : disciplines, types de séance, métriques spécifiques et activités multisport.
6. **Équipements et odomètres** : inventaire, affectation aux séances, compteurs individuels, historique et maintenance.
7. **Environnement et météo** : connecteurs météo, observations historiques, stations personnelles et API pour capteurs DIY.
8. **Tableaux de bord et statistiques** : vues séance, jour, semaine, mois, année, périodes personnalisées et filtres par sport/équipement.
9. **Graphiques et analyses avancées** : séries synchronisées, comparaison, tendances, records, qualité et contextualisation.
10. **Intégration Blobora Map** : carte, replay, sélection synchronisée et visualisation des mesures.
11. **Intégration Automotive** : démonstrateur de réutilisation du socle GPS sans couplage aux règles métier Sport.
12. **Connecteurs et automatisation** : applications Android tierces, appareils, espaces de stockage, services météo et protocoles.
13. **Application Android Blobora** : étude puis développement uniquement lorsque le besoin et les limites des solutions existantes le justifieront.
14. **Durcissement et exploitation** : sécurité, confidentialité, performance, sauvegardes, documentation, tests et procédures de déploiement.

## 17. Principes de périmètre à préserver

- La plateforme est multisports dès sa conception, et non une application vélo/course à pied à laquelle on ajouterait des sports plus tard.
- La priorité est la collecte, la conservation et l'exploitation exhaustive des données, pas le développement immédiat d'une application mobile.
- La synchronisation automatique est un objectif central ; la récupération manuelle de GPX ne doit être qu'une solution de secours.
- Les données brutes et leur provenance sont conservées ; les calculs restent traçables et reproductibles.
- Les capteurs du marché et les montages DIY sont des sources de premier ordre, au même titre que les services météo.
- Les conditions environnementales sont associées dans le temps et l'espace, avec distinction entre mesures, observations, prévisions et estimations.
- Les équipements sont gérés individuellement ; les compteurs et statistiques doivent pouvoir être ventilés par matériel, notamment l'odomètre propre à chaque vélo.
- Les statistiques couvrent au minimum la séance, le jour, la semaine, le mois et l'année, avec filtres et comparaisons.
- Blobora Sport, Blobora Map et Automotive partagent des capacités techniques sans fusionner leurs responsabilités métier.
- Le cloud Blobora est libre, gratuit et auto-hébergeable ; aucun abonnement ni verrouillage Premium n'est prévu.
- L'application Android Blobora est une évolution possible à long terme, pas une priorité ni une dépendance du projet.
- La liste des solutions Open Source recensées doit être conservée dans la boîte à idées pour la future étude comparative.

**Décision d'Eric :** conserver l'intégralité de cette vision multisports et de la liste des solutions étudiées dans la boîte à idées. Ne pas réduire le périmètre à la course et au vélo. Prioriser la collecte exhaustive, la synchronisation automatique, les capteurs, le contexte météo/environnemental, la gestion des équipements et l'exploitation statistique. Respecter la philosophie libre, gratuite et auto-hébergeable de Blobora, sans abonnement. L'application Android dédiée reste une perspective à long terme.
