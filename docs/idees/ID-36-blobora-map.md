# ID-36 — Blobora Map : visionneuse cartographique et atelier GPS

> **Origine :** Eric (auteur par défaut du registre) ; date non consignée.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** composant transversal, à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Blobora Map : visionneuse cartographique, atelier GPS et composant géospatial partagé.

---

## 1. Présentation et objectifs

Créer une capacité transversale de Blobora Portal permettant d'afficher, comparer, analyser, rejouer, créer, modifier et partager des données géographiques, principalement des traces GPS. Le composant doit être réutilisable par Blobora Automotive, une future application sportive (vélo, course à pied…), ainsi que par tout autre module ayant besoin de cartes, de positions, de parcours ou de couches géographiques.

## 2. Vision et objectifs

Blobora Map ne doit pas être un simple lecteur GPX ni un module métier isolé. Il doit constituer une brique cartographique commune, utilisable :
- comme application autonome dans Blobora Portal ;
- comme widget ou panneau intégré dans une page d'un module ;
- comme composant embarqué dans les mini-sites des projets Blobora ;
- via une API documentée par des modules consommateurs.

L'ambition fonctionnelle s'inspire notamment de l'approche de MyGPSFiles : lecture multi-traces, fenêtres synchronisées, graphiques liés à la carte, édition et création de parcours, boîte à outils, replay temporel et partage. Ces inspirations décrivent des besoins fonctionnels ; elles ne constituent pas une demande de copie de l'interface, du code ou des ressources de MyGPSFiles.

Principes directeurs :
- séparer le moteur cartographique, les données géographiques, les outils communs et les règles métier des modules consommateurs ;
- laisser chaque module propriétaire de ses données métier et de leur cycle de vie ;
- privilégier le traitement local des fichiers et la confidentialité des parcours ;
- garder une architecture extensible aux fournisseurs de cartes, formats, outils et futurs usages ;
- distinguer clairement visualisation, manipulation géométrique et analyse métier ;
- proposer une expérience moderne, fluide, responsive et utilisable au tactile comme au clavier.

## 3. Fonds cartographiques et fournisseurs

Prévoir une architecture d'adaptateurs permettant de choisir et de combiner plusieurs fournisseurs de fonds :
- OpenStreetMap et ses styles/dérivés ;
- cartes IGN / Géoportail et services compatibles, selon les offres et API disponibles ;
- imagerie satellite et photographies aériennes ;
- Google Maps via son intégration/API officielle et dans le respect de ses conditions ;
- services cartographiques exposant des flux standards, notamment WMS et WMTS ;
- tuiles vectorielles et styles compatibles avec les moteurs retenus ;
- serveurs cartographiques personnels ou internes ;
- fonds personnalisés configurés par l'administrateur.

Fonctions attendues :
- sélection du fournisseur et du style ;
- configuration des sources disponibles et de leurs paramètres ;
- attribution, crédits, licences et mentions obligatoires visibles ;
- gestion des clés API et secrets côté serveur lorsque nécessaire, sans les exposer aux clients ;
- gestion des erreurs, quotas, indisponibilités et limitations de chaque fournisseur ;
- mémorisation des préférences de fond par utilisateur ou par vue ;
- possibilité d'afficher plusieurs vues cartographiques côte à côte ;
- synchronisation optionnelle du centre, du zoom, de l'orientation et du curseur entre les vues ;
- comparaison de deux fonds (par exemple carte IGN et satellite), avec synchronisation des déplacements ;
- prise en charge des projections et transformations de coordonnées nécessaires.

Ne jamais supposer que tous les fournisseurs ont les mêmes droits, modalités d'accès, performances ou conditions de cache. Chaque adaptateur doit déclarer ses capacités et contraintes.

## 4. Formats géographiques et ingestion

Le GPX est le format prioritaire, mais le modèle interne ne doit pas être limité à celui-ci.

Formats à étudier et prendre en charge selon les capacités des bibliothèques retenues :
- GPX : traces, routes et waypoints ;
- TCX : activités et données sportives ;
- FIT : activités et enregistrements issus d'appareils GPS/sportifs ;
- KML/KMZ ;
- GeoJSON ;
- CSV géolocalisé ;
- formats complémentaires à ajouter par adaptateurs.

Moyens d'import :
- sélection d'un ou plusieurs fichiers ;
- glisser-déposer dans la carte ou la fenêtre de l'application ;
- ouverture depuis un stockage local ;
- chargement depuis une URL explicitement fournie ;
- réception de données via l'API Portal ou un module consommateur ;
- import depuis un espace de stockage connecté, uniquement si un connecteur autorisé est disponible.

Le chargement doit fournir une progression, des erreurs compréhensibles et un bilan des éléments importés/ignorés. Les fichiers locaux doivent être lus et traités dans le navigateur lorsque c'est possible, sans téléversement implicite. Les fichiers volumineux doivent être traités de manière progressive et ne pas bloquer l'interface.

Prévoir validation, détection des fichiers malformés, limites de taille configurables, protection contre les fichiers hostiles et gestion des encodages. Conserver les données originales lorsqu'une transformation est effectuée.

## 5. Gestion multi-traces, couches et objets cartographiques

Fonctions de gestion des traces :
- afficher simultanément plusieurs traces et parcours ;
- liste structurée des éléments chargés, avec nom, source, type et métadonnées ;
- visibilité individuelle et collective ;
- sélection d'une trace pour afficher ses détails ;
- couleur, opacité, épaisseur et style personnalisables ;
- distinction visuelle des segments, pauses, pertes de signal et portions invalides ;
- sens de déplacement, flèches ou marqueurs directionnels ;
- affichage des points de départ, d'arrivée et des waypoints ;
- renommage, duplication, suppression de la vue et regroupement ;
- tri, recherche et filtrage ;
- masquage/suppression en lot des éléments non visibles ;
- zoom sur une trace, un segment, un waypoint ou l'ensemble des éléments visibles ;
- légende et totaux recalculés selon les traces/segments sélectionnés et visibles.

Prévoir un système générique de couches : traces, routes, points d'intérêt, marqueurs, zones/surfaces, données métier et couches fournies par les modules. Chaque couche doit déclarer son type, sa source, son style, sa visibilité, son ordre d'affichage et ses capacités d'interaction.

Prendre en charge les marqueurs personnalisés, annotations, regroupement des marqueurs proches, fenêtres d'information et liens vers les objets métier associés. Les données métier restent stockées et administrées par leur module d'origine.

## 6. Inspection détaillée d'une trace et données associées

À la sélection ou au survol d'un point, afficher les informations disponibles :
- coordonnées et position ;
- date/heure et temps écoulé ;
- distance cumulée ;
- altitude ;
- vitesse instantanée et moyenne ;
- pente ;
- fréquence cardiaque ;
- cadence de pédalage ou de course lorsqu'elle existe ;
- puissance ;
- température ou autres mesures présentes dans le fichier ;
- extensions propres aux appareils, dans la mesure où elles sont reconnues.

Les champs absents ne doivent pas être inventés. L'interface doit adapter les informations et graphiques aux données réellement disponibles.

Prévoir :
- inspection d'un point précis ;
- sélection d'un intervalle ou segment ;
- tableau des points et données, colonnes configurables et triables ;
- totalisation des distances, durées, dénivelés et autres indicateurs pertinents ;
- unités configurables : kilomètres/miles/milles nautiques, mètres/pieds, km/h/mph/nœuds, etc. ;
- gestion des fuseaux horaires et distinction entre heure locale et UTC ;
- signalement des lacunes GPS et des valeurs aberrantes ;
- conservation de la précision des données sources.

Les calculs de distance, durée, vitesse et dénivelé devront documenter leurs conventions, notamment le traitement des pauses, des pertes de signal, du bruit GPS et des altitudes barométriques ou GPS.

## 7. Graphiques et profils synchronisés

Créer un espace de graphiques interactifs lié à la carte et à la sélection des traces :
- profil altimétrique ;
- vitesse en fonction de la distance ou du temps ;
- altitude en fonction de la distance ou du temps ;
- fréquence cardiaque ;
- cadence ;
- puissance ;
- pente ;
- autres séries présentes dans les données.

Comportements attendus :
- choix de la donnée représentée et des axes ;
- zoom et déplacement dans le graphique ;
- sélection d'une plage ;
- curseur synchronisé avec la position correspondante sur la carte ;
- déplacement du curseur sur la carte mettant à jour les graphiques ;
- comparaison de plusieurs traces sur un même graphique ;
- affichage des unités, légendes, valeurs et statistiques ;
- fenêtres ou panneaux redimensionnables, déplaçables et organisables lorsque l'interface le permet ;
- mémorisation de dispositions de travail ;
- plusieurs graphiques et vues cartographiques pouvant coexister.

La synchronisation doit rester cohérente même lorsque les traces n'ont pas la même durée, le même nombre de points ou le même système de mesure.

## 8. Replay temporel et comparaison de parcours

Prévoir un lecteur de traces comparable à un lecteur multimédia :
- lecture, pause, arrêt et reprise ;
- barre de progression et déplacement dans le temps ;
- vitesse de lecture réglable ;
- raccourcis clavier, dont espace pour lecture/pause ;
- affichage de la position courante sur la carte et les graphiques ;
- suivi de caméra ou de carte par le curseur ;
- mode caméra embarquée derrière le déplacement et mode de suivi conservant le curseur à une position fixe de l'écran ;
- options de cadrage et d'orientation ;
- lecture d'une ou plusieurs traces simultanément.

Pour comparer plusieurs participants ou trajets :
- alignement temporel absolu ou relatif selon le scénario ;
- possibilité d'aligner les départs ou des points de référence ;
- comparaison de traces réalisées sur un même parcours ;
- positions simultanées des curseurs ;
- classement dynamique fondé sur une métrique explicitement choisie (distance parcourue, progression sur le parcours, temps écoulé, etc.) ;
- écarts de distance et de temps entre participants ;
- comparaison par tronçons/segments ;
- visualisation de courses virtuelles et relecture d'activités.

Ne pas comparer naïvement les horodatages si les activités ont des dates de départ différentes. Le mode d'alignement doit être explicite et compréhensible.

## 9. Édition et création de parcours

Prévoir un véritable éditeur de traces, distinct du simple affichage :
- créer une trace par dessin point à point ;
- ajouter, déplacer et supprimer des points ;
- déplacer les points de départ et d'arrivée ;
- inverser le sens d'un parcours ;
- couper/supprimer une portion ;
- fusionner des segments ;
- prolonger ou raccorder une trace ;
- dupliquer une trace ou un segment ;
- sélectionner des portions à conserver ou à supprimer ;
- utiliser une trace existante comme guide (« suivi de trace ») ;
- afficher des points de référence adaptés au niveau de zoom pour faciliter l'édition ;
- modifier précisément à grande ou petite échelle ;
- annuler/rétablir les opérations avec historique ;
- préserver les données temporelles lorsqu'elles restent valides, et signaler clairement leur perte ou leur recalcul lorsqu'une géométrie est modifiée.

Pour la création assistée, étudier le calcul d'itinéraires entre points avec choix du profil piéton, vélo ou voiture, selon un moteur de routage configuré. Le résultat doit être présenté comme un itinéraire calculé, distinct d'une trace réellement enregistrée. Prévoir l'utilisation de l'altitude d'une source compatible pour compléter les points, avec indication de la provenance et de la précision estimée.

L'éditeur doit pouvoir s'appuyer sur des parcours existants, suivre des portions d'autres traces et proposer des opérations adaptées au contexte. Les modifications ne doivent jamais écraser silencieusement le fichier original.

## 10. Boîte à outils de manipulation des données

Créer une boîte à outils extensible, organisée par familles :

**Gestion des traces**
- assembler des traces ou segments ;
- extraire un segment ;
- découper une trace ;
- dupliquer ;
- inverser ;
- fusionner ou séparer ;
- supprimer des points ou portions sélectionnés.

**Taille et simplification**
- simplifier une trace ;
- réduire le nombre de points ;
- respecter une limite de taille ou de nombre de points ;
- prévisualiser la perte de précision avant validation ;
- proposer plusieurs niveaux de simplification.

**Altitude**
- corriger ou compléter les altitudes à partir d'une source externe configurée ;
- lisser ou filtrer le bruit avec paramètres explicites ;
- recalculer le dénivelé selon une méthode documentée ;
- comparer altitude d'origine et altitude corrigée.

**Temps et vitesse**
- décaler la date/heure ;
- corriger le fuseau horaire ;
- accélérer ou ralentir artificiellement une trace ;
- recalculer les temps et vitesses lorsque cela est pertinent ;
- supprimer les informations temporelles ;
- traiter les pauses et ruptures de signal.

**Nettoyage et conversion**
- supprimer les informations personnelles ou certains champs ;
- nettoyer les points aberrants ;
- convertir entre formats supportés ;
- supprimer les extensions ou données non désirées ;
- normaliser les métadonnées.

Chaque outil doit expliquer son action, présenter les paramètres et avertir des pertes éventuelles. Les opérations doivent être prévisualisables et annulables lorsque possible. Conserver l'original et produire une nouvelle version ou un nouvel élément, sauf choix explicite de remplacement.

## 11. Confidentialité, partage et publication

La confidentialité est un principe de conception majeur : les traces peuvent révéler un domicile, des habitudes, des déplacements et des informations personnelles.

Par défaut :
- traitement local dans le navigateur lorsque possible ;
- aucun envoi automatique de fichier vers un serveur ou fournisseur de cartes ;
- avertissement avant tout téléversement ou partage ;
- contrôle explicite des destinataires et des droits ;
- suppression des métadonnées sensibles sur demande ;
- possibilité de masquer ou tronquer les zones de départ et d'arrivée ;
- séparation des données privées, partagées et publiques ;
- journalisation minimale et durée de conservation définie.

Prévoir plusieurs modes de partage :

**Partage temporaire**
- générer un lien privé difficile à deviner ;
- date d'expiration configurable ;
- révocation/suppression possible à tout moment ;
- titre, auteur et description facultatifs ;
- aperçu avant publication ;
- QR code pour ouvrir le partage depuis un smartphone ;
- limites configurables de taille, nombre de fichiers et nombre de points ;
- page de consultation sans obligation de compte si la politique de sécurité le permet ;
- aucun partage public par défaut.

**Partage permanent ou bibliothèque**
- publication dans un espace Blobora autorisé ;
- partage par lien, groupe ou utilisateur ;
- droits lecture/téléchargement/modification distincts ;
- mise à jour et versionnement ;
- possibilité d'intégrer une carte dans un mini-site ou une page d'un module ;
- révocation et gestion des accès.

Un lien de partage ne doit jamais constituer à lui seul une garantie de confidentialité. Prévoir expiration, révocation, contrôle d'accès, protection contre l'énumération et politique de suppression effective.

## 12. Architecture technique et intégration dans Blobora Portal

Séparer les responsabilités :

1. **Moteur cartographique** : rendu des fonds, projections, caméra, contrôles et vues.
2. **Modèle géospatial commun** : traces, segments, points, routes, waypoints, couches, mesures et métadonnées normalisées.
3. **Adaptateurs de formats** : import/export GPX, TCX, FIT, KML/KMZ, GeoJSON et formats futurs.
4. **Outils communs** : inspection, graphiques, replay, édition, boîte à outils et partage.
5. **API et événements Portal** : contrats stables pour les modules consommateurs.
6. **Modules métier** : stockage, contexte, analyses et règles propres à Automotive, Sport ou d'autres applications.

Les modules consommateurs restent propriétaires de leurs données et de leur logique métier. Blobora Map ne doit pas imposer une base métier centrale ni dépendre des schémas internes des modules.

Exemple illustratif de contrat d'intégration :

```javascript
MapViewer.create({
  container: "#map",
  provider: "osm",
  tracks: [{
    id: "trajet-001",
    source: "/data/trajet.gpx",
    color: "#e85d3f",
    visible: true
  }],
  controls: {
    layerSelector: true,
    elevationProfile: true,
    measurement: true
  }
});
```

Le contrat définitif devra être documenté et validé pendant la spécification. Il devra prendre en charge les sources locales, les données fournies en mémoire ou par API, les identifiants stables, les options d'affichage et les capacités disponibles.

Événements communs à étudier :
- `track.loaded`
- `track.selected`
- `track.updated`
- `track.point.selected`
- `track.segment.selected`
- `map.position.changed`
- `layer.visibility.changed`
- `replay.started`, `replay.paused`, `replay.position.changed`
- `selection.changed`

Exemples d'intégration :
- Automotive demande l'affichage des trajets d'une journée et récupère la sélection d'un point pour afficher les informations du véhicule ;
- Sport fournit une activité et ses mesures, puis exploite la sélection d'un segment pour calculer ses propres statistiques ;
- un module associatif fournit des points d'intérêt ou des circuits ;
- un mini-site affiche une carte en lecture seule avec une ou plusieurs traces publiques.

Le composant doit pouvoir fonctionner en mode autonome ou embarqué, avec des capacités activables/désactivables selon le contexte. Un mini-site peut n'exposer que la carte et les traces, sans outils d'édition ni accès aux données privées.

## 13. Expérience utilisateur et ergonomie

Prévoir une interface moderne et configurable :
- carte principale occupant l'espace disponible ;
- panneaux latéraux ou fenêtres pour la liste des traces, propriétés, graphiques et boîte à outils ;
- panneaux déplaçables, redimensionnables et réorganisables si cela reste accessible ;
- vues multiples synchronisées ;
- mode plein écran ;
- dispositions prédéfinies (lecture, analyse, édition, comparaison, replay) ;
- préférences de langue et d'unités ;
- raccourcis clavier documentés ;
- adaptation ordinateur, tablette et smartphone ;
- navigation clavier et exigences d'accessibilité ;
- état de chargement, erreurs, avertissements et aides contextuelles ;
- sauvegarde/restauration de la configuration de vue, séparément des données géographiques.

La carte doit pouvoir être utilisée seule, dans une page complète ou dans un widget compact.

## 14. Technologies à étudier

Pistes initiales, à comparer pendant la spécification :
- **OpenLayers** : candidat privilégié pour le socle initial, notamment pour les couches GIS, projections, WMS/WMTS et données vectorielles ;
- **Leaflet** : alternative plus légère pour des usages cartographiques simples ;
- **MapLibre GL** : alternative intéressante pour les fonds vectoriels et le rendu moderne ;
- bibliothèques dédiées au décodage GPX, TCX et FIT ;
- bibliothèque de graphiques capable de synchroniser les curseurs et sélections ;
- moteur de routage externe configurable pour le calcul d'itinéraires ;
- outils de simplification et de traitement géométrique adaptés aux volumes de données.

Aucune technologie n'est imposée avant étude. Comparer les licences, la maintenance, la compatibilité avec la pile Portal, les performances, l'accessibilité, les capacités tactiles, les dépendances, le poids et les contraintes d'hébergement. Les services tiers et les clés API doivent être traités selon leurs conditions d'utilisation.

## 15. Performance, fiabilité et sécurité

- chargement progressif et non bloquant des traces volumineuses ;
- simplification d'affichage distincte des données originales ;
- indexation spatiale et temporelle si nécessaire ;
- limitation des recalculs et synchronisation efficace carte/graphes ;
- traitement en arrière-plan ou par lots pour les opérations lourdes lorsque pertinent ;
- gestion des erreurs partielles : un fichier invalide ne doit pas empêcher les autres d'être chargés ;
- tests sur traces longues, multi-traces et fichiers aux données incomplètes ;
- validation stricte des fichiers importés et des URL distantes ;
- protection contre les injections, contenus malformés et épuisements de ressources ;
- contrôle des accès aux partages et données stockées ;
- respect des licences et attributions des fonds cartographiques ;
- aucune transmission de données personnelles à un fournisseur sans nécessité et information explicite.

## 16. Découpage envisagé pour le futur développement

Le chantier sera planifié dans une roadmap dédiée après validation d'une spécification d'architecture. Découpage indicatif, à conserver intégralement :

1. **Étude et contrats d'architecture** : analyse de la pile Portal, choix du moteur, modèle géospatial commun, adaptateurs, API, événements, sécurité, licences et intégration des modules.
2. **Socle cartographique** : affichage de la carte, contrôles, fournisseurs initiaux, configuration, projections et attribution.
3. **Import et modèle multi-traces** : GPX prioritaire, couches, styles, visibilité, waypoints, informations et gestion des erreurs.
4. **Inspection et statistiques génériques** : détails des points, tableaux, calculs, unités et totaux.
5. **Graphiques synchronisés** : profils et séries temporelles, curseurs liés à la carte, comparaison.
6. **Vues multiples et ergonomie avancée** : cartes côte à côte, synchronisation, panneaux et dispositions.
7. **Replay et comparaison temporelle** : lecteur, alignements, curseurs multiples, classements et modes caméra.
8. **Éditeur de parcours** : création, déplacement, découpe, inversion, suivi de trace, historique et calcul d'itinéraires.
9. **Boîte à outils** : assemblage, extraction, simplification, altitude, temps, nettoyage et conversion.
10. **Formats complémentaires** : TCX, FIT, KML/KMZ, GeoJSON et autres adaptateurs validés.
11. **Partage et publication** : liens temporaires, bibliothèque permanente, QR codes, droits, expiration et révocation.
12. **Intégration des modules consommateurs** : démonstrateurs puis contrats d'intégration Automotive, Sport et autres usages.
13. **Durcissement et validation** : performance, sécurité, accessibilité, compatibilité, documentation, tests et migration.

## 17. Principes de périmètre à préserver

- Blobora Map est une brique transversale réutilisable, pas un outil spécifique à Automotive ou au Sport.
- Le GPX est prioritaire, mais l'architecture doit accueillir d'autres formats.
- La lecture multi-traces, les graphiques synchronisés, les vues cartographiques multiples, le replay, l'édition, la boîte à outils et le partage font partie de la vision complète.
- Les modules consommateurs restent propriétaires des données métier et des analyses spécifiques.
- Les fichiers locaux ne sont pas téléversés automatiquement.
- Les fournisseurs cartographiques sont interchangeables via des adaptateurs et leurs contraintes/licences sont respectées.
- La visualisation, la manipulation et l'analyse métier sont des responsabilités distinctes.
- L'expérience doit être utilisable en autonome, widget intégré et mini-site.
- Les fonctionnalités avancées peuvent être phasées, mais ne doivent pas disparaître du périmètre.
- La première tâche du futur jalon sera une spécification d'architecture à faire valider avant toute implémentation.

**Décision d'Eric :** conserver 100 % des propositions initiales concernant la visionneuse cartographique et toutes les fonctionnalités complémentaires inspirées de MyGPSFiles dans la boîte à idées. Le phasage de réalisation ne doit pas réduire le périmètre du besoin ; les éléments non prioritaires restent explicitement dans le périmètre futur.
