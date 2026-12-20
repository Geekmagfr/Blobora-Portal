# ID-49 — Module « Scolarité » (Adapté aux standards Blobora Portal)

> **Origine :** cahier des charges du module « Scolarité » rédigé le 12/12/2026 à partir des besoins fonctionnels et des arbitrages d'Eric.
> **Adaptation :** structuré selon les standards architecturaux, ergonomiques et documentaires de **Blobora Portal** (`CLAUDE.md §3`, `SPECIFICATION.md`, `docs/DEVELOPPER_UN_MODULE.md`). Aucun choix de technologie propriétaire ni nom de table physique n'est figé ici ; le module réutilise les services transversaux du noyau (notamment le référentiel enfants **CORE-64**, le coffre-fort de mots de passe CORE, les services de fichiers/photos) et interagit via API publique avec les modules connexes (**Carte**, **Garde alternée**).
> **Nature :** `MODULE` (module natif du portail « Vie scolaire », `modules/sco/`).
> **Maturité :** `CONVERTED` — qualifiée le 20/12/2026 (§9), puis convertie le même jour en tâche **SCO-01** (spécification, [`modules/sco/`](../../modules/sco/ROADMAP.md)). **Priorité :** fixée par Eric (réalisation lancée).

---

## 1. Présentation et objectifs

- **Nom proposé :** « Blobora: Scolarité ». L'identifiant technique du module (proposition : `scolarite`) et le préfixe de ses tâches (proposition : `SCO`, sans ambiguïté avec `CAI`, `STK`, `VDE`, `JOU`…) restent à valider.
- **Nature :** **module de suivi familial et scolaire** du portail, couvrant l'intégralité du parcours d'un enfant de la maternelle (Petite Section) jusqu'à la fin du secondaire (Terminale), voire études supérieures.
- **Objectifs :**
  - centraliser le quotidien scolaire hebdomadaire (emploi du temps, devoirs, fournitures spécifiques à préparer, absences d'enseignants, sorties scolaires et accompagnement parental) en lien direct avec la **garde alternée** ;
  - offrir une expérience moderne et dynamique pour les **albums photos de classe**, avec identification interactive des élèves et enseignants ;
  - simplifier l'accès aux **portails numériques scolaires** (ENT, Pronote, ÉcoleDirecte, Rallye Lecture…) en s'appuyant sur le coffre-fort chiffré transversal du noyau ;
  - archiver durablement et comparer dans le temps les **livrets scolaires (LSU), bulletins et évaluations nationales** (PDF) ;
  - conserver la mémoire vivante des **sorties scolaires** (photos, vidéos, anecdotes, perles d'enfants et localisation sur carte).

---

## 2. Intégration au portail (standards communs et interopérabilité)

### 2.1. Ce que le noyau (`CORE`) prend en charge

Conformément à l'architecture modulaire de Blobora Portal (`SPECIFICATION.md`), le module ne réécrit aucune fonction socle :

| Besoin du module Scolarité | Pris en charge par |
|---|---|
| Connexion, comptes, sessions, rôles | **Noyau** (connexion unique, rôles globaux, `Policy`) |
| Enfants suivis | **Référentiel commun des enfants** du noyau (**CORE-64**), partagé avec le Vestiaire des enfants (`VDE`) et le Coffre à jouets (`JOU`) |
| Enseignants, accompagnateurs, contacts scolaires | **Tiers du noyau**, avec qualités apportées par le module (ex. « Enseignant », « Parent accompagnateur », « Établissement ») |
| Niveaux scolaires, matières, types de documents | **Listes de valeurs** du noyau : administrables, triables, désactivables, fusionnables (`SPECIFICATION.md §7.2`) |
| Champs supplémentaires propres à une famille | **Champs personnalisés** du noyau (`SPECIFICATION.md §7.1`) |
| Stockage sécurisé des identifiants (ENT, Pronote, Rallye Lecture…) | **Service transversal « Coffre-fort / Vault / KeePass » du noyau (`CORE`)** : chiffrement fort des secrets partagé entre tous les modules du portail |
| Photos de classe et médias des sorties (photos/vidéos) | **Service de médias/photos** du noyau : vérification MIME, ré-encodage, gestion des miniatures, visionneuse plein écran |
| Livrets scolaires, bulletins et évaluations nationales (PDF) | **Service de fichiers** du noyau : stockage sécurisé hors racine web, servi selon les permissions |
| Historique et traçabilité des modifications | **Journal** du noyau, en ajout seul, écrit dans la même transaction |
| Suppression sécurisée | **Corbeille** du noyau (restauration et suppression définitive réservées aux gestionnaires) |
| Accueil et navigation | **Espace** du module, **tuile**, bloc **« À faire »**, **actions rapides** et **recherche globale** du portail |
| Usage mobile | **Application installable (PWA)** du portail, interface *mobile-first* |
| Sauvegarde et portabilité | Export CSV des listes et sauvegarde globale/autonome du portail (**ID-43**) |
| Aide en ligne | Articles d'aide intégrés au dossier du module, rédigés au vouvoiement |

### 2.2. Dépendances et interactions avec les autres modules du portail

Conformément à l'ADR 0048, le module Scolarité n'accède jamais directement aux tables d'un autre module ; il consomme exclusivement leur **API publique** déclarée dans son manifeste :

- **Module « Carte » (dépendance optionnelle ou requise selon déploiement) :**
  - affichage cartographique des établissements scolaires et des **lieux de sorties scolaires** (musées, fermes pédagogiques, lieux de classe verte, points de rendez-vous) ;
  - carte interactive regroupant l'historique géographique des sorties d'un enfant ou de la fratrie.
- **Module « Garde alternée » (dépendance fonctionnelle pour le planning) :**
  - interrogation du calendrier de garde pour la semaine affichée dans le **Planning hebdomadaire** ;
  - affichage d'un bandeau ou badge explicite indiquant **chez quel parent se trouve l'enfant** chaque jour / semaine (ex. *« Semaine chez Maman »*, *« Changement de résidence vendredi soir »*), afin d'anticiper les affaires et fournitures à glisser dans le sac de transfert.

### 2.3. Règles d'architecture

- Déclaration complète dans la classe du module, son manifeste et `MODULE.md`.
- Isolation de la logique métier (calcul des semaines scolaires, statut des documents attendus, filtrage des tags photos, synthèse hebdomadaire) dans la couche domaine du module avec tests unitaires.
- Verrouillage optimiste sur toutes les fiches éditables (planning, fiches de sortie, album photo) pour éviter l'écrasement simultané par deux parents.
- Respect du marqueur de jeu de démonstration et du versionnement des entités requis par les standards.

### 2.4. Vocabulaire

Le noyau demeure neutre ; le module expose son vocabulaire métier dans son manifeste :

- **[[contributeur]]** : « parent » ;
- **sujet suivi** : « élève » / « enfant » (issu de CORE-64) ;
- **période de référence** : « année scolaire » (ex. `2025-2026`) et « trimestre / semestre » ;
- **groupe pédagogique** : « classe » (ex. `5e B`) et « niveau » (ex. `CM1`, `6e`) ;
- **archive pédagogique** : « livret / évaluation ».

### 2.5. Rôles et permissions

Permissions préfixées par `<module>` (`scolarite.*`), vérifiées côté serveur :

| Permission | Accordée à | Usage |
|---|---|---|
| `scolarite.consulter` | Lecteur (enfant) et plus | consulter le planning, les photos de classe, les souvenirs de sorties et les liens |
| `scolarite.identifiants.lire` | [[Contributeur]] (« parent ») et plus (Lecteur selon arbitrage §10) | consulter et copier les identifiants depuis le Vault CORE |
| `scolarite.documents.consulter` | [[Contributeur]] (« parent ») et plus (Lecteur selon arbitrage §10) | télécharger/visualiser les bulletins et évaluations nationales PDF |
| `scolarite.creer` | [[Contributeur]] et plus | ajouter une photo de classe, un devoir, une sortie, un document PDF |
| `scolarite.modifier` | [[Contributeur]] et plus | taguer des visages, modifier le planning, annoter un livret, s'inscrire comme accompagnateur |
| `scolarite.corbeille` | [[Contributeur]] et plus | placer un élément à la corbeille |
| `scolarite.gerer` | Gestionnaire et plus | gérer les années scolaires, classes, matières, listes de valeurs et réglages |

---

## 3. Périmètre fonctionnel détaillé

### 3.1. Structuration scolaire (Années, Niveaux et Classes)

- **Référentiel des niveaux scolaires** (liste de valeurs pré-remplie et administrable) :
  - *Maternelle :* Petite Section (`PS`), Moyenne Section (`MS`), Grande Section (`GS`) ;
  - *Élémentaire :* `CP`, `CE1`, `CE2`, `CM1`, `CM2` ;
  - *Collège :* `6e`, `5e`, `4e`, `3e` ;
  - *Lycée :* `Seconde`, `Première`, `Terminale` (+ extensible pour études supérieures).
- **Inscription annuelle par enfant :** association d'un enfant (CORE-64) à une **année scolaire** (ex. `2026-2027`), un **niveau** (ex. `5e`), un **nom de classe libre** (ex. `5e B`), un **établissement** (géolocalisable via le module Carte) et un ou plusieurs **enseignants / professeurs principaux** (Tiers du noyau).

### 3.2. Album photo de classe interactif

Une interface moderne, fluide et tactile dédiée aux photos de classe (photo de groupe officielle, photo décalée, photo d'activité) :

- **Métadonnées de la photo :** année scolaire, niveau, nom de la classe (`5e B`), établissement, date de prise de vue.
- **Identification interactive (tagging dynamique) :**
  - positionnement par clic/toucher d'épingles ou de cadres sur chaque visage (élèves et instituteur / professeur) ;
  - saisie du **Prénom**, **Nom**, rôle (*Élève*, *Enseignant*, *ATSEM / AESH*) et lien éventuel vers un enfant de la famille (CORE-64).
- **Modes d'affichage dynamiques :**
  - **Mode « Groupe / Entier » :** affichage élégant des étiquettes *Prénom Nom* à côté ou sous chaque personne identifiée, avec surbrillance interactive au survol/toucher de la liste ou du visage ;
  - **Mode « Focus individu » :** sélection d'un seul individu (par exemple l'enfant de la famille ou son meilleur ami) pour n'afficher que son étiquette, zoomer/recadrer automatiquement sur son portrait et masquer les autres annotations ;
  - **Mode « Photo pure » :** masquage temporaire de toutes les étiquettes pour admirer le cliché plein écran.
- **Filtrage multi-critères & suivi :**
  - filtrage croisé par *Enfant*, *Année scolaire*, *Niveau*, *Nom de classe* et statut *« Photos restant à identifier »* ;
  - **confidentialité familiale :** distinction entre photos visibles par l'ensemble du foyer et photos restreintes, sans aucun lien de partage public externe.

### 3.3. Portail de liens scolaires & coffre-fort d'identifiants (`CORE Vault`)

- **Annuaire de liens contextuels :**
  - enregistrement des portails utilisés par l'école ou le collège : **ENT**, **Pronote**, **ÉcoleDirecte**, **Rallye Lecture**, **Beneylu School**, **Klassly**, cantine/périscolaire, etc. ;
  - filtrage automatique par enfant et par niveau (affichage uniquement des outils pertinents pour la classe en cours).
- **Intégration au service transversal `Vault / KeePass` du noyau (`CORE`) :**
  - **aucun mot de passe n'est stocké dans les tables du module Scolarité** ;
  - chaque entrée de lien référence une entrée sécurisée du **coffre-fort transversal CORE** (base chiffrée de type KeePass / Vault disponible pour tous les modules du portail) ;
  - **ergonomie d'usage :** bouton d'ouverture directe du site externe + boutons **« Copier l'identifiant »** et **« Copier le mot de passe »** (avec effacement automatique du presse-papier après délai configurable, et alerte de renouvellement annuel à la rentrée).

### 3.4. Archivage des livrets scolaires, bulletins et évaluations nationales (PDF)

- **Dépôt et indexation structurée :**
  - téléversement de fichiers PDF (numérisés depuis mobile ou importés depuis l'ENT) ;
  - classement par *Enfant*, *Année scolaire*, *Période* (Trimestre 1/2/3, Semestre 1/2, Début d'année) et *Type de document* :
    - Livret Scolaire Unique (**LSU**) ;
    - **Bulletin trimestriel / semestriel** ;
    - **Évaluations nationales** (`CP`, `CE1`, `CM1`, `6e`, `4e`, `Seconde`) ;
    - **Diplômes / Attestations** (ASSR1, ASSR2, PSC1, Brevet, Bac).
- **Annotation et suivi dans le temps :**
  - ajout de **notes privées parentales** sur chaque document (ex. *« Félicitations en mathématiques, renforcer la lecture fluide »*) ;
  - **checklist des documents attendus par niveau :** indicateur visuel signalant les évaluations nationales ou bilans manquants pour l'année en cours ;
  - **vue comparative chronologique :** consultation côte à côte des bulletins ou évaluations d'une année sur l'autre pour visualiser la progression de l'enfant.

### 3.5. Planning hebdomadaire, devoirs, fournitures et garde alternée

Un tableau de bord opérationnel conçu pour la consultation rapide le matin et la préparation du cartable la veille au soir :

- **Liaison directe avec le module « Garde alternée » :**
  - appel de l'API du module **Garde alternée** pour la semaine affichée ;
  - affichage clair de l'hébergement de l'enfant jour par jour (*ex. Lundi–Jeudi : chez Papa | Vendredi–Dimanche : chez Maman*), permettant aux parents de coordonner les devoirs et les affaires à transporter lors du passage de relais.
- **Emploi du temps & vue « Aujourd'hui / Demain / Semaine » :**
  - grille hebdomadaire des **matières** par enfant (avec code couleur et salle/enseignant) ;
  - bascule rapide en vue **« Préparation du cartable pour demain »** synthétisant en une seule carte tout ce qui est requis le lendemain.
- **Devoirs & rappels de fournitures spécifiques :**
  - saisie des devoirs à faire par matière et date d'échéance, avec case à cocher « Fait » ;
  - **alertes de matériel ponctuel à amener :** étiquettes dédiées et visibles (*Compas*, *Tube de peinture / blouse*, *Instrument de musique*, *Tenue d'EPS / piscine*, *Calculatrice*, *Livre de bibliothèque*) avec rappel la veille au soir.
- **Alertes de vie scolaire & sorties à venir :**
  - **signalement de professeur absent** (ou cours annulé/déplacé) impactant l'heure d'arrivée ou de sortie de l'enfant ;
  - **annonce d'une sortie scolaire** directement dans le planning avec :
    - horaires spécifiques et liste du matériel à prévoir (*pique-nique*, *casquette*, *sac à dos*) ;
    - **module d'engagement parent accompagnateur :** chaque parent peut indiquer en un clic son statut pour cette sortie (*Disponible / Candidat*, *Confirmé accompagnateur*, *Indisponible*), visible par l'autre parent.

### 3.6. Historique des sorties scolaires et cartographie

Chaque sortie passée bascule automatiquement (ou manuellement) du planning vers le **carnet de souvenirs des sorties scolaires** :

- **Fiche souvenir enrichie :**
  - rattachement à l'enfant, à l'année scolaire, à la classe et aux parents accompagnateurs ayant participé ;
  - **galerie multimédia :** ajout illimité de **photos** et **vidéos** prises lors de la sortie (via le service médias du noyau) ;
  - **récits et anecdotes :** champ structuré pour raconter la journée, complété d'un encart dédié aux **« Perles / mots d'enfants »** ;
  - **géolocalisation & affichage sur carte :** association d'un lieu précis (adresse ou coordonnées GPS) et affichage sur la carte interactive via le **module Carte** du portail (vue d'une sortie unique ou carte globale de toutes les sorties de la scolarité).
- **Synthèse de fin d'année :** génération d'une vue chronologique « Carnet des sorties de l'année » consultable en famille.

---

## 4. Accueil du portail et ergonomie (*Mobile-First*)

Conformément aux standards d'interface de Blobora Portal (approche *mobile-first*, accessibilité RGAA, icône **et** libellé sur chaque action, vouvoiement dans l'interface) :

- **Tuile sur l'accueil du portail :** synthèse multi-enfants affichant l'hébergement du jour (via *Garde alternée*), les fournitures particulières du lendemain, les professeurs absents signalés et les prochaines sorties.
- **Bloc « À faire » :** devoirs non cochés pour le lendemain, sorties nécessitant une réponse d'accompagnement, photos de classe récemment ajoutées comportant encore des visages non identifiés, documents PDF annuels manquants.
- **Actions rapides :** « Ajouter un devoir / rappel », « Signaler un prof absent », « Archiver un bulletin PDF », « Ajouter une photo de classe ».
- **Saisie mobile optimisée :** formulaire rapide en deux temps (champs essentiels immédiatement accessibles sur smartphone ; options avancées repliées par défaut).

---

## 5. Exigences non fonctionnelles

- **Sécurité et protection des données mineurs (`SECURITY.md` & `PRIVACY.md`) :**
  - **fermeture totale par défaut :** aucune photo de classe, identité d'élève tiers, bulletin scolaire ou planning d'enfant n'est accessible publiquement ;
  - **délégation stricte des secrets :** les mots de passe scolaires ne transitent jamais en clair dans les journaux applicatifs et sont exclusivement gérés par le service **Vault / KeePass du CORE** ;
  - **protection des tiers (camarades de classe) :** les noms/prénoms tagués sur les photos de classe sont strictement limités à l'usage privé du foyer et soumis aux mécanismes d'export/effacement RGPD du portail ;
  - validation stricte côté serveur des téléversements (JPG, PNG, WebP, MP4/WebM pour les vidéos de sorties, PDF pour les livrets).
- **Performance et médias :**
  - génération automatique de miniatures légères pour les galeries de sorties et les aperçus de visages ;
  - chargement différé (*lazy loading*) sur les albums photos de classe haute définition.
- **Portabilité et sauvegarde :**
  - export CSV des plannings, devoirs et inventaires de documents ;
  - inclusion intégrale des PDF, photos de classe (avec coordonnées de tags), vidéos et anecdotes dans l'export autonome du portail (**ID-43**).

---

## 6. Étude comparative : solutions Open Source vs. solutions propriétaires

Pour éclairer les choix d'ergonomie et valider le positionnement unique de ce module familial, voici l'analyse des solutions existantes distinguant les projets **Open Source** (inspiration technique et auto-hébergement) des solutions **propriétaires / payantes** (inspiration UX et vie scolaire).

### 6.1. Solutions Open Source (auto-hébergeables / libres)

Aucune solution Open Source n'assemble aujourd'hui l'ensemble de ces briques dans une vision « carnet de famille multi-enfants ». En revanche, plusieurs briques de référence servent d'étalon technique et fonctionnel :

| Solution | Dépôt / Site officiel | Périmètre couvert | Apports & limites par rapport au module Scolarité |
|---|---|---|---|
| **Immich** | Site : [immich.app](https://immich.app/)<br>Dépôt : [github.com/immich-app/immich](https://github.com/immich-app/immich) | Gestionnaire de photos et vidéos auto-hébergé haute performance avec reconnaissance faciale et carte géographique des médias. | **Inspiration UX :** fluide sur mobile, gestion native des visages identifiés et affichage des lieux sur carte.<br>**Limite :** pas de notion d'année scolaire, de niveau (`CM1`, `5e B`), ni de bascule dynamique « étiquettes groupe vs individu seul » façon photo de classe. |
| **PhotoPrism** | Site : [photoprism.app](https://www.photoprism.app/)<br>Dépôt : [github.com/photoprism/photoprism](https://github.com/photoprism/photoprism) | Gestionnaire de photothèque intelligent avec classement par lieux, visages et événements. | **Inspiration :** indexation riche et regroupement géographique des souvenirs.<br>**Limite :** photothèque générique non reliée à un planning scolaire ou à des fiches d'anecdotes. |
| **Paperless-ngx** | Site : [docs.paperless-ngx.com](https://docs.paperless-ngx.com/)<br>Dépôt : [github.com/paperless-ngx/paperless-ngx](https://github.com/paperless-ngx/paperless-ngx) | Gestion électronique de documents (GED) avec OCR, étiquettes, correspondants et types de documents. | **Inspiration :** modèle d'indexation rigoureux pour les **bulletins PDF et évaluations nationales**.<br>**Limite :** pas de vue comparative pédagogique d'une année sur l'autre ni de checklist par niveau scolaire. |
| **Vaultwarden** / **KeePassXC** | Vaultwarden : [github.com/dani-garcia/vaultwarden](https://github.com/dani-garcia/vaultwarden)<br>KeePassXC : [keepassxc.org](https://keepassxc.org/) | Coffres-forts de mots de passe chiffrés (standard Bitwarden ou format base KeePass `.kdbx`). | **Inspiration directe :** valide le choix d'isoler les identifiants ENT / Pronote / Rallye Lecture dans le **service transversal Vault / KeePass du CORE** plutôt que dans le module Scolarité. |
| **Nextcloud** (Files + Calendar + Passwords) | Site : [nextcloud.com](https://nextcloud.com/)<br>Dépôt : [github.com/nextcloud/server](https://github.com/nextcloud/server) | Suite collaborative modulaire (stockage PDF, calendriers partagés, gestionnaire de mots de passe). | **Inspiration :** architecture modulaire et partage familial.<br>**Limite :** expérience fragmentée entre plusieurs applications (Agenda, Fichiers, Photos) sans vue unifiée « cartable de demain + garde alternée ». |
| **Gibbon** / **OpenEduCat** | Gibbon : [gibbonedu.org](https://gibbonedu.org/) ([GitHub](https://github.com/GibbonEdu/core))<br>OpenEduCat : [openeducat.org](https://www.openeducat.org/) ([GitHub](https://github.com/openeducat/openeducat_erp)) | ERP scolaires complets destinés aux établissements (gestion des classes, notes, présences). | **Différence majeure :** conçus pour l'administration d'une école entière, beaucoup trop lourds et inadaptés au pilotage quotidien côté parents. |

### 6.2. Solutions propriétaires / payantes (inspiration UX & vie scolaire)

Ces plateformes commerciales constituent des références d'ergonomie pour les parents et les enseignants, mais souffrent d'un cloisonnement (un outil par école/niveau) et d'une absence de maîtrise des données sur le long terme :

| Solution | Site officiel | Positionnement | Ce dont le module s'inspire & pourquoi il les complète |
|---|---|---|---|
| **Pronote** (Index Éducation) | [index-education.com/fr/logiciel-gestion-vie-scolaire.php](https://www.index-education.com/fr/logiciel-gestion-vie-scolaire.php) | Référence française de la vie scolaire dans le secondaire (collège/lycée) : emploi du temps, cahier de textes, absences de professeurs, bulletins. | **Inspiration :** clarté des alertes « Professeur absent », suivi des devoirs par matière et téléchargement des bulletins.<br>**Limite :** couvre rarement la maternelle/élémentaire, données perdus lors du changement d'établissement, aucune gestion de la garde alternée ni des souvenirs de sorties. |
| **ÉcoleDirecte** (Aplon) | [ecoledirecte.com](https://www.ecoledirecte.com/) | Portail vie scolaire et communication famille-établissement (messagerie, cahier de textes, documents). | **Inspiration :** regroupement des portails et accès rapide aux documents officiels.<br>**Limite :** ergonomie datée et cloisonnement par établissement. |
| **Klassly** (Klassroom) | [klassroom.fr](https://klassroom.fr/) | Réseau social éducatif sécurisé pour la classe (fil d'actualité, photos de sorties, sondages accompagnateurs). | **Inspiration :** logique de fil de souvenirs de sorties scolaires et sollicitation des parents accompagnateurs.<br>**Limite :** nécessite l'adhésion de l'enseignant ; les souvenirs disparaissent ou deviennent payants à l'export d'une année sur l'autre. |
| **Beneylu School** | [beneylu.com](https://beneylu.com/) | Environnement numérique de travail (ENT) dédié à l'école primaire (cahier de textes, blog de classe, médiathèque). | **Inspiration :** simplicité visuelle adaptée aux niveaux maternelle et élémentaire (`PS` à `CM2`). |
| **Seesaw** | [seesaw.com](https://seesaw.com/) | Portfolio numérique d'élève permettant de conserver ses travaux, photos et réalisations tout au long de sa scolarité. | **Inspiration :** approche longitudinale « mémoire de la scolarité » de la petite section jusqu'au secondaire. |
| **2houses** / **WeParent** (Garde alternée) | [2houses.com](https://www.2houses.com/fr/) | Applications familiales dédiées à la coparentalité (calendrier de garde alternée, journal d'informations enfants). | **Inspiration :** croisement entre le calendrier de résidence de l'enfant et les besoins logistiques de la semaine (affaires à amener). |

---

## 7. Documentation et livrables attendus lors de la spécification (`SCO-01`)

- Rédaction de `modules/scolarite/SPECIFICATION.md`, `MODULE.md` et `ROADMAP.md` ; ajout de la ligne correspondante dans le tableau général des composants de `ROADMAP.md` ;
- Définition du schéma relationnel et des migrations dans `DATABASE.md` (incluant les coordonnées normalisées des tags sur photos de classe et les références vers le `Vault CORE`) ;
- Rédaction des articles d'aide utilisateur au vouvoiement pour chaque écran ;
- Déclaration des chaînes de traduction et du vocabulaire métier dans le manifeste ;
- Création d'un jeu de démonstration complet (deux enfants à des niveaux différents, ex. `CE2` et `5e B`, une photo de classe interactive pré-taguée, une semaine type avec appel simulé à la garde alternée, un rappel de fourniture et une sortie géolocalisée).

---

## 8. Jalons de réalisation envisagés

1. **Jalon 1 — Socle scolaire, Planning & Garde alternée :** référentiel années/niveaux/classes, planning hebdomadaire (matières, devoirs, rappels de fournitures spécifiques, professeurs absents), intégration API du module **Garde alternée**, tuile d'accueil et bloc « À faire ».
2. **Jalon 2 — Portail de liens (`Vault CORE`) & Archives PDF :** annuaire de liens filtré par niveau, branchement sur le coffre-fort chiffré transversal du noyau, archivage et indexation des livrets/bulletins/évaluations nationales PDF avec vue comparative.
3. **Jalon 3 — Album photo de classe interactif :** téléversement, outil de marquage dynamique des visages (élèves et enseignants), modes d'affichage *Groupe / Individu seul / Photo pure*, filtres multi-critères.
4. **Jalon 4 — Sorties scolaires, Souvenirs & Carte :** inscription des parents accompagnateurs dans le planning, bascule en fiche souvenir (galerie photos/vidéos, anecdotes, perles d'enfants), intégration avec le **module Carte** du portail et export/sauvegarde (**ID-43**).

---

## 9. Arbitrages d'Eric (20/12/2026)

Les six questions ouvertes de la fiche ont été tranchées par Eric le 20/12/2026, lors de la qualification de l'idée. Ces décisions priment sur les propositions des sections précédentes. Les propositions d'origine restent consultables dans l'historique du dépôt.

> **Suite (20/12/2026, ouverture de SCO-01).** Eric a aussi décidé : identifiant `sco` ; garde alternée par un contrat du noyau (CORE-68) ; carte remplacée par adresse et lien externe ; **aucun mot de passe dans le portail** — le « Vault CORE » du §3.3 est remplacé par des renvois vers le fichier KeePass de la famille. Ces décisions et la suite sont dans [`modules/sco/SPECIFICATION.md` §1](../../modules/sco/SPECIFICATION.md).

| # | Question | Décision |
|---|---|---|
| 1 | Nom, identifiant et préfixe des tâches | Module nommé **« Vie scolaire »** (et non plus « Scolarité »), tâches **`SCO`**. Identifiant technique **`sco`** (`modules/sco/`), fixé par Eric à l'ouverture de SCO-01. |
| 2 | Accès des comptes « Lecteur » (enfants) | **Réglable par enfant.** Les permissions `vie_scolaire.identifiants.lire` et `vie_scolaire.documents.consulter` (et la visibilité des notes privées sur les bulletins) s'ouvrent ou se ferment enfant par enfant, par exemple selon l'âge. Réglage par défaut à fixer dans SCO-01 (proposition : accès restreint au planning, à l'album photo et aux souvenirs de sorties). |
| 3 | Couplage avec le module « Carte » | **Optionnel.** Si le module `carte` est actif, affichage de la carte interactive ; sinon, adresse en texte et lien externe. |
| 4 | Couplage avec le module « Garde alternée » | **Optionnel.** L'hébergement du jour n'est affiché que si le module est activé et configuré pour l'enfant concerné. |
| 5 | Notifications et rappels automatiques | **Oui, avec une heure réglable par famille** (18h00 par défaut), la veille d'une fourniture ponctuelle ou d'une sortie scolaire. |
| 6 | Identité des camarades sur les photos | **Nom complet par défaut**, avec une option de masquage partiel (prénom et initiale du nom) selon la préférence de la famille. |
