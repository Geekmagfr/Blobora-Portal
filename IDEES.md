# IDEES.md — Boîte à idées d'Eric

**Auteur des propositions initiales :** Eric, sauf provenance explicitement indiquée dans une fiche.  
**Règles de pilotage :** voir [Gouvernance et pilotage](docs/IDEES-GOUVERNANCE.md). Une idée n'est ni une spécification, ni une décision d'architecture, ni une tâche. Les identifiants historiques sont stables ; maturité, priorité, destination et réalisation sont suivies séparément.  
**Séparation des contributions :** les propositions spontanées de l'assistant sont conservées dans [IDEES_IA.md](IDEES_IA.md), jamais dans ce fichier par défaut.  
Les agents consultent ce registre lorsque leur tâche touche aux idées, ressources ou décisions qu'il contient ; ils préservent les règles propres à Portal et proposent l'archivage des connaissances durables pertinentes.

**Légende historique :** ☐ en réflexion · ☑ basculée en développement · ⊘ écartée. Les statuts détaillés de maturité et de priorité sont définis dans la gouvernance commune.

**Origine historique :** les premières idées ont été notées par Eric le 05/12/2026 pour un usage **portail de famille**, dans le prolongement du Vestiaire des enfants (ID-01 à ID-16), avec d'anciennes idées « hors feuille de route » (ID-17 à ID-19). Les dépendances et destinations inscrites dans les fiches historiques sont indicatives tant qu'elles n'ont pas été qualifiées.


---

## Jalon d'idées 1 — Interactions rapides et vie de famille (`0/4`)
*Modules légers à fort effet sur l'accueil du portail, sans dépendance complexe.*

- ☐ **ID-01 Mur des citations** (`citations`) — saisie très rapide, depuis l'accueil, des phrases drôles ou touchantes des enfants (auteur, âge calculé à la date, étiquette) ; tuile « citation au hasard » sur l'accueil. — *Dépend de : CORE (tuiles d'accueil), VDE (enfants)*
- ☐ **ID-02 Roue du hasard** (`roue_hasard`) — tirage au sort d'un jeu (filtré par âge ou durée), d'un film ou d'une sortie quand personne ne se décide. — *Dépend de : ID-08 Jouets (facultatif)*
- ☐ **ID-03 Boîte à idées et sondages** (`sondages`) — propositions (vacances, activité du dimanche, thème d'anniversaire), vote par membre, clôture. — *Dépend de : CORE (comptes)*
- ☐ **ID-04 Profils personnalisés** — avatar, couleur de thème de l'interface et « météo du jour » (content, fatigué, excité) visible sur l'accueil. — *Touche le noyau : à arbitrer (module ou CORE)*

## Jalon d'idées 2 — Expression créative et défis (`0/3`)
*Modules éditoriaux et médias, avec validation parentale.*

- ☐ **ID-05 Journal des enfants** (`journal`) — critiques de livres, films ou jeux (note sur 5, trois lignes), blague du jour sur l'accueil ; validation parentale possible avant publication. — *Dépend de : CORE (rôles, tuiles d'accueil)*
- ☐ **ID-06 Défi photo de la semaine** (`defi_photo`) — thème lancé chaque lundi (« une grimace », « quelque chose de bleu »…), une photo par membre, album de la semaine. — *Dépend de : CORE (photos, tâches planifiées)*
- ☐ **ID-07 Énigmes et chasse au trésor** (`enigmes`) — énigme ou code secret glissé sur l'accueil ; le premier qui trouve gagne un bonus ou un indice. — *Dépend de : CORE (tuiles d'accueil), MSG (annonce du gagnant, facultatif), ID-12 (bonus, facultatif)*

## Jalon d'idées 3 — Organisation de la maison (`1/4`)
*Modules pratiques du quotidien, certains liés au planning de garde alternée.*

- ☑ **ID-08 Jouets** (`jouets`) — inventaire : prix, neuf ou d'occasion, occasion de la réception (Noël, anniversaire…), offert par (papa, mamie…), enfant rattaché, catégorie (jeux de société, briques…), date d'acquisition, date et cause de sortie (cassé, perdu, désintérêt) ; galerie, recherche, statistiques. — *Dépend de : CORE (photos, champs personnalisés), VDE (enfants)* → convertie avec ID-47 le 11/12/2026 : JOU-01 ([`modules/coffre_jouets/`](modules/coffre_jouets/ROADMAP.md))
- ☐ **ID-09 Pass'Pass — Mission Départ** — liste des affaires à emporter au changement de maison (doudou, cahier de liaison, médicaments, chargeur, devoirs), liée au planning de garde ; l'enfant coche lui-même, animation à 100 %, points gagnés. — *Dépend de : VDE (foyers, planning), ID-12 (points, facultatif)*
- ☐ **ID-10 Menus et liste de courses** — chacun propose un plat de la semaine ; choisir un repas ajoute les ingrédients manquants à une liste de courses partagée.
- ☐ **ID-11 Coffre-fort administratif et santé** — espace protégé : carnets de vaccination, tailles actuelles (lien avec le Vestiaire), numéros d'urgence, assurance scolaire, ordonnances. — *Dépend de : CORE (fichiers, droits), VDE (tailles) ; données de santé : `PRIVACY.md` à compléter*

## Jalon d'idées 4 — Motivation et argent (`0/3`)
*Ludification du quotidien ; jugé le plus engageant.*

- ☐ **ID-12 Corvées et monnaie familiale** (`corvees`) — missions qui rapportent des points (ranger sa chambre, lire 20 minutes, mettre la table, préparer son sac sans râler) ; **boutique de privilèges** validée par les parents (choisir le film du vendredi, temps d'écran en plus, choisir le dîner, joker « pas de légumes »). — *Dépend de : VDE (enfants)*
- ☐ **ID-13 Argent de poche** — mini-banque virtuelle : solde, épargne pour un objectif, bonus gagnés. — *Dépend de : ID-12 (facultatif)*
- ☐ **ID-14 Tournois et badges** (`tournois`) — scores des parties, classements familiaux, badges à débloquer (« Maître du Monopoly », « 10 jeux testés », « Champion de la semaine »). — *Dépend de : ID-08 Jouets (catalogue des jeux)*

## Jalon d'idées 5 — Souvenirs et communication (`0/2`)

- ☐ **ID-15 Capsule temporelle** (`capsule`) — message, photo ou vidéo verrouillé jusqu'à une date choisie (par exemple les 18 ans d'un enfant), lien avec le site WordPress de la famille. — *Dépend de : CORE (fichiers, extension WordPress), VDE (date de naissance)*
- ☐ **ID-16 Chat enfant** — messagerie pour les enfants, sur le modèle de Xooloo Messenger Kids. Emplacement à préciser (note d'origine incomplète : « À mettre dans… »). — *Dépend de : MSG (à étudier)*

## Jalon d'idées 6 — Socle technique (`0/3`)
*Anciennes idées « hors feuille de route tant que non spécifié ».*

- ☐ **ID-17 PWA hors ligne avec file d'actions** — saisir sans réseau, envoyer au retour de la connexion. — *Touche CORE*
- ☐ **ID-18 Synchronisation avec d'autres outils associatifs** — *Touche CORE*
- ☐ **ID-19 Visites guidées de l'aide** — *Touche AID*

## Jalon d'idées 7 — Connecteur Wiki Bookstack (`4/4`)
*Basculé en développement le 05/12/2026 : module `wiki` (préfixe `WIK`), dossier `modules/wiki/` (plutôt que `modules/bookstack/`, pour garder `remplissage-auto/` comme sous-dossier).*

- ☑ ID-20 : Créer la structure du module Bookstack dans `modules/bookstack/` → WIK-01, WIK-02
- ☑ ID-21 : Mettre en place le pont d'authentification entre Blobora Portal et Bookstack (via OIDC / OAuth2 / SSO) → WIK-03
- ☑ ID-22 : Développer le panneau de paramètres du module avec les outils d'administration → WIK-02
- ☑ ID-23 : Intégrer les interactions avec le dossier `modules/wiki/remplissage-auto` (sans modifier ses fichiers sources) → WIK-04

## Jalon d'idées 8 — Objets connectés
- ☐ ID-24 : Redonner vie au Nabaztag en s'appuyant sur Pynab (`modules/nabaztag/`)
- ☐ ID-25 : Récupérer les informations des stations météo Netatmo (`modules/weather/`)
- ☐ ID-26 : Récupérer les statistiques d'applications (Deezer, Kodi, Plex) (`modules/media-stats/`)

## Jalon d'idées 9 — Amélioration de Blobora Portal
- ☐ ID-27 : Implémenter la gestion des groupes utilisateurs dans le portail
- ☐ ID-28 : Intégrer l'authentification au portail via LDAP
- ☐ ID-29 : Transformer l'interface en widgets avec agencement personnalisable (bureau virtuel)
- ☐ ID-30 : Transformer la partie "à propos" en module de personnalisation
- ☐ ID-31 : Rendre le portail thématisable (gestion des thèmes graphiques)
- ☐ ID-32 : Mettre en place la gestion globale des sauvegardes (y compris des outils tiers)
- ☐ ID-33 : Étendre l'API REST du portail

## Jalon d'idées 10 — Écosystème d'applications et découverte
*Faire évoluer Blobora Portal d'un portail de modules vers une plateforme d'applications cohérente, capable d'organiser des modules de natures très différentes (administration informatique, jeux, vie quotidienne, domotique, services en ligne, périphériques connectés), sans imposer une classification rigide ni confondre leur fonction avec leur mode de fonctionnement.*

- ☑ **ID-34 — Classification unifiée des applications, boutique et menu Desktop** — Définir un système commun de métadonnées déclarées par chaque module et exploité par le noyau Portal pour les fiches descriptives, la boutique de téléchargement, le futur mode Desktop et les interfaces futures. → ID-34-01

### Objectifs et principes

- Une seule déclaration dans le module, plusieurs usages dans Portal : éviter de maintenir des classifications indépendantes pour la boutique, le Desktop et les autres interfaces.
- Distinguer clairement la fonction de l'application, son mode d'utilisation, sa nature technique et ses prérequis/capacités.
- Garder une classification hiérarchique, extensible et compréhensible ; ne pas enfermer les modules dans des catégories trop spécifiques.
- Les catégories et identifiants sont définis dans un référentiel central de Portal, indépendamment de leur traduction.
- Une catégorie principale obligatoire par module ; sous-catégorie facultative ; mots-clés libres pour affiner la recherche. Éviter la multiplication des catégories principales pour un même module.
- Les métadonnées descriptives ne constituent jamais à elles seules une autorisation technique : déclarer Bluetooth, réseau ou USB ne donne pas automatiquement accès à ces ressources.
- Séparer les métadonnées fournies par le module des informations calculées par Portal (compatibilité, capacités réellement disponibles, état d'installation, droits de l'utilisateur) et des préférences personnelles du Desktop.
- Préserver le mécanisme existant de déclaration des environnements d'exécution (développement, préproduction, recette, production, etc.). Le mode local/en ligne/hybride est une dimension différente : une application locale peut être déployée en production.

### A. Domaine fonctionnel — à quoi sert l'application ?

Référentiel initial proposé, avec identifiants stables et libellés traduisibles :

1. `administration` — Administration informatique : serveurs, réseaux, systèmes, supervision, sauvegardes, sécurité et infrastructures.
2. `development` — Développement et création : programmation, outils développeurs, gestion de projets, création numérique et IA.
3. `daily-life` — Vie quotidienne : budget, organisation personnelle, démarches, inventaire et gestion familiale.
4. `home-automation` — Maison et domotique : objets connectés, automatisation, énergie et équipements domestiques.
5. `leisure` — Loisirs et jeux : jeux, slot racing, modélisme, musique, rétrogaming et activités ludiques.
6. `productivity` — Gestion et productivité : documents, fichiers, tâches, calendrier, notes et gestion d'activité.
7. `communication` — Communication et services : messagerie, partage, collaboration, services web et réseaux sociaux.
8. `media` — Médias et divertissement : photos, vidéos, streaming, bibliothèques multimédias et contenus.
9. `education` — Éducation et connaissances : documentation, apprentissage, encyclopédies et formations.
10. `utilities` — Outils et utilitaires : calculatrices, conversions, outils génériques et petits services transversaux.

Le référentiel devra pouvoir évoluer sans imposer de modification des identifiants déjà publiés. Les sous-catégories seront rattachées à une catégorie et pourront être enrichies progressivement.

### B. Mode d'utilisation — où et comment fonctionne l'application ?

Valeurs initiales :

- `local` : utilise principalement les ressources de l'installation ou de l'environnement local.
- `online` : repose sur un service distant.
- `hybrid` : combine ressources locales et services distants.

Ajouter une indication distincte de fonctionnement hors ligne :

- `full` : fonctionnement hors ligne complet.
- `partial` : fonctionnement hors ligne partiel ou dégradé.
- `none` : connexion nécessaire au fonctionnement.

La connectivité doit être décrite séparément : Internet, réseau local, Bluetooth, USB et autres moyens pertinents. Ne pas déduire le mode d'utilisation du seul type de connectivité.

### C. Nature technique — de quoi s'agit-il ?

Prévoir un type principal permettant de distinguer notamment :

- application interactive ;
- service en arrière-plan ;
- connecteur ;
- outil système ;
- widget ;
- extension fonctionnelle.

Un module peut exposer plusieurs interfaces ou fonctions, mais sa nature technique ne doit pas être confondue avec son domaine fonctionnel. Un service technique ou un connecteur ne doit pas apparaître automatiquement comme une application lançable.

### D. Capacités, matériel et dépendances — de quoi l'application a-t-elle besoin ?

Déclarer les besoins et intégrations, par exemple :

- Bluetooth, USB, réseau local, Internet ;
- stockage et accès à des périphériques ;
- services externes, API et autres modules ;
- matériel compatible ou connecteur requis.

Distinguer les besoins déclarés de la détection réelle des capacités disponibles. Le noyau reste responsable de la vérification des ressources et de l'application des permissions.

### Informations normalisées de la fiche module

La fiche descriptive devra pouvoir présenter :

| Champ | Rôle |
|---|---|
| Nom et description | Identification de l'application |
| Catégorie | Classement principal obligatoire |
| Sous-catégorie | Classement secondaire facultatif |
| Mots-clés | Recherche complémentaire |
| Mode d'utilisation | Local, en ligne ou hybride |
| Nature technique | Application, service, connecteur, outil, widget, extension… |
| Interfaces utilisateur | Desktop, widget, mobile, tablette, aucune |
| Connectivité | Internet, réseau local, Bluetooth, USB… |
| Prérequis matériels | Matériel ou périphérique nécessaire |
| Services requis | API, service externe, autre module |
| Fonctionnement hors ligne | Complet, partiel ou impossible |
| Environnements autorisés | Développement, préproduction, recette, production… |

Les informations de compatibilité et de disponibilité ne doivent pas être déclarées arbitrairement par le module : elles sont calculées par Portal à partir de l'installation, des droits, des capacités et des dépendances.

### Exemple de déclaration de manifeste

La structure exacte et son schéma seront arrêtés pendant la spécification d'architecture. Exemple illustratif :

```json
{
  "classification": {
    "category": "leisure",
    "subcategory": "slot-racing",
    "tags": ["course", "circuit", "modelisme"]
  },
  "usage": {
    "mode": "local",
    "offline": "full",
    "connectivity": ["bluetooth", "lan"],
    "hardware": ["bluetooth-adapter"]
  },
  "module_type": "application",
  "interfaces": {
    "desktop": true,
    "widget": true,
    "background": false
  },
  "desktop": {
    "menu_visible": true,
    "default_favorite": false
  },
  "requirements": {
    "services": [],
    "modules": []
  }
}
```

Cette proposition est un exemple de travail, pas une contrainte de schéma déjà figée. Le format devra être confronté au manifeste et aux contrats déjà présents dans le dépôt afin de préserver la compatibilité et d'éviter les doublons.

### Exemples de classement

- **Blobora Slot Racing** : Loisirs et jeux / slot racing ; local ; application interactive ; Bluetooth et éventuellement réseau local ; hors ligne complet ; prérequis matériel Bluetooth compatible ; interfaces Desktop et widgets.
- **Blobora Server Manager** : Administration informatique / serveurs ; hybride selon configuration ; application interactive ; accès aux serveurs administrés par réseau local ou Internet ; hors ligne partiel ; interface Desktop.
- **Blobora Calendar** : Vie quotidienne / organisation ; en ligne ou hybride selon l'intégration ; application interactive ; connexion Internet et compte auprès du service ; hors ligne à préciser ; interfaces Desktop et widgets.

Ces exemples illustrent la séparation entre catégorie fonctionnelle, mode d'utilisation, nature technique, connectivité, prérequis et interfaces.

### Exploitation dans la boutique d'applications

La boutique devra exploiter les métadonnées communes pour proposer :

- recherche textuelle ;
- filtres combinables par catégorie et sous-catégorie ;
- filtres par mode d'utilisation (local, en ligne, hybride) ;
- filtres par fonctionnement hors ligne et connectivité/matériel requis ;
- filtres par nature technique ;
- filtres par interfaces proposées ;
- filtres de disponibilité : compatible avec cette installation, installation possible, dépendances ou capacités manquantes, déjà installé, mise à jour disponible.

La boutique doit distinguer une application référencée d'une application immédiatement utilisable sur l'installation courante. Elle doit rendre visibles les prérequis et les incompatibilités plutôt que de présenter à tort une installation comme prête.

### Exploitation dans le futur mode Desktop

Le menu des applications devra proposer au minimum :

- affichage de toutes les applications, sans filtrage, avec classement alphabétique ou par catégorie ;
- affichage filtré par catégorie, ne montrant que les applications correspondantes ;
- affichage Favoris ;
- affichage Récemment utilisées ;
- possibilité de masquer des catégories ;
- choix entre icônes seules et icônes avec libellés ;
- ordre d'affichage personnalisable.

Le menu doit distinguer les applications lançables des services, connecteurs et modules techniques. Un module installé peut ne pas être visible dans le menu. Le filtrage ne désinstalle rien et ne modifie aucune configuration du module.

Les préférences personnelles (favoris, masquage, ordre et présentation) sont stockées séparément du manifeste du module et de ses métadonnées communes.

### Architecture cible et responsabilités

- Le module déclare ses métadonnées dans son manifeste.
- Le référentiel central du noyau Portal définit les catégories, sous-catégories, types, modes et vocabulaires contrôlés.
- Le noyau valide et normalise les déclarations, calcule compatibilité et disponibilité, applique les droits et contrôle les capacités réellement accessibles.
- Le noyau expose une API de découverte des applications, filtrable par catégorie, compatibilité, interface et état d'installation.
- La boutique et le Desktop consomment cette API ; ils ne réimplémentent pas chacun leur propre logique de classification ou de compatibilité.
- Le Desktop ne dépend jamais directement de la structure interne des modules : il interroge le noyau et reçoit une liste normalisée.
- Cette API et ce modèle doivent pouvoir servir d'autres interfaces futures (mobile, tablette ou interfaces spécialisées).

Le noyau décide de ce qui peut être affiché, de ce qui est compatible, de ce qui est accessible à l'utilisateur et de ce qui est réellement installable ou utilisable. Le Desktop est une interface parmi d'autres, pas un système de gestion parallèle.

### Périmètre fonctionnel à préserver

L'idée couvre l'ensemble des éléments suivants, même si leur réalisation est phasée :

1. référentiel de classification central, catégories hiérarchiques, identifiants stables et traductions ;
2. métadonnées communes dans les fiches/manifeste des modules ;
3. distinction des quatre dimensions : domaine fonctionnel, mode d'utilisation, nature technique, capacités/prérequis ;
4. fiche descriptive complète et lisible pour l'utilisateur ;
5. recherche et filtres combinables de la boutique ;
6. calcul de compatibilité, disponibilité, dépendances et état d'installation ;
7. distinction entre application interactive, service, connecteur, outil, widget et extension ;
8. prise en charge des besoins matériels et des services externes, avec vérification effective par le noyau ;
9. déclaration des interfaces Desktop, widget, mobile, tablette ou absence d'interface ;
10. menu Desktop global ou filtré par catégorie ;
11. favoris, récents, masquage de catégories, présentation et ordre personnalisables ;
12. préférences utilisateur séparées des manifestes ;
13. API de découverte normalisée, source commune de la boutique et du Desktop ;
14. conservation de la séparation entre mode local/en ligne/hybride et environnement d'exécution ;
15. extensibilité vers d'autres interfaces et services futurs.

### Découpage envisagé pour le futur développement

Le développement sera planifié dans une roadmap dédiée, après validation d'une spécification d'architecture. Découpage initial indicatif :

1. **Référentiel et contrat de métadonnées** : analyser les contrats existants, définir le vocabulaire, le schéma, la validation, la normalisation, les traductions et la compatibilité ascendante.
2. **Fiches et catalogue** : adapter les fiches de modules et la boutique, afficher les caractéristiques, mettre en place recherche et filtres.
3. **API de découverte** : exposer les applications normalisées, filtrables, avec compatibilité, droits, capacités, dépendances et états calculés.
4. **Intégration Desktop** : construire le menu depuis l'API, implémenter les vues globales et par catégorie ainsi que les préférences utilisateur.
5. **Validation et migration** : tests de contrats, tests d'intégration boutique/API/Desktop, exemples de modules de natures différentes, stratégie de migration et documentation des auteurs de modules.

Le futur jalon devra être exhaustif : tâches atomiques, dépendances, fichiers ou composants concernés, critères d'acceptation vérifiables, tests automatisés/manuels, documentation et stratégie de migration. La première tâche sera la spécification d'architecture à faire valider avant toute implémentation.

**Décision d'Eric :** toutes les propositions de cette idée sont retenues pour archivage intégral. Le phasage de réalisation ne doit pas réduire le périmètre du besoin initial ; les éléments non prioritaires restent explicitement dans le périmètre futur.
 
Note : l'ancienne ligne « caisse / facturation » est retirée, la Caisse existe depuis la version 1.5.0.


## Jalon d'idées 11 — Conception et visualisation 3D paramétrique

- ☐ **ID-35 — Blobora 3D Viewer : visionneuse 3D intégrée et configurateurs paramétriques** — Créer un composant transversal de Blobora Portal permettant aux modules d'afficher, manipuler, configurer et, à terme, assembler des objets 3D. Le composant doit être générique, réutilisable et indépendant du module consommateur, du format source et du moteur de génération géométrique. Première application envisagée : Blobora Slot Racing (châssis, supports, pièces de piste, loopings et assemblages).

### Vision et objectifs

Intégrer directement dans Blobora Portal une véritable expérience de visualisation et de conception 3D interactive, et non une simple visionneuse de fichiers STL ou STEP. Les modules doivent pouvoir déclarer des objets visualisables et, lorsque cela est pertinent, leurs paramètres de conception. Les changements de paramètres doivent mettre à jour la géométrie réelle du modèle en direct, sans se limiter à déformer une image ou une prévisualisation.

Le composant doit pouvoir servir à d'autres domaines que le Slot Racing : pièces imprimées en 3D, supports, objets issus de rétro-ingénierie, assemblages mécaniques et futurs modules de conception.

### A. Visionneuse 3D intégrée au Portal

Prévoir une zone de visualisation 3D intégrable dans les interfaces des modules, avec au minimum :

- rotation de l'objet à la souris ou au doigt ;
- zoom avant/arrière ;
- déplacement de la caméra ;
- vues prédéfinies : dessus, dessous, face et profil ;
- grille et repères XYZ ;
- affichage des dimensions et mesures ;
- affichage avec ou sans matériaux ;
- mode filaire ;
- réinitialisation de la caméra.

L'interface doit être utilisable sur ordinateur et adaptée aux interactions tactiles sur smartphone/tablette. La visionneuse est un composant Portal transversal, pas une fonctionnalité codée en dur dans Blobora Slot Racing.

### B. Configuration paramétrique en direct

Associer à un objet une interface de paramètres générique pouvant proposer, selon la déclaration du module :

- champs numériques avec unités et valeurs ;
- curseurs (sliders) avec bornes et pas ;
- cases à cocher pour activer/désactiver des options ;
- boutons ou choix exclusifs pour des variantes ;
- listes de choix et options de configuration ;
- contraintes, bornes, valeurs par défaut et dépendances entre paramètres ;
- mise à jour immédiate de la géométrie lorsque la valeur change.

Exemple détaillé : configurateur de châssis de voiture slot racing.

Paramètres et comportements envisagés :

- **Empattement** : champ ou curseur, par exemple 65 à 120 mm ; quand il augmente, les essieux s'écartent et le châssis s'allonge.
- **Largeur** : choix en nombre de plots, par exemple 4, 6 ou 8 plots ; les longerons et supports associés s'adaptent.
- **Plots LEGO** : case à cocher ; leur activation ajoute les plots avec positionnement et entraxe normalisés, leur désactivation rend les surfaces lisses.
- **Position du moteur** : choix avant/arrière ; le logement et les fixations changent de position en conséquence.

Le modèle doit rester géométriquement cohérent : modifier une valeur doit recalculer les parties concernées et respecter les relations mécaniques définies par le module. Il ne s'agit pas d'une simple mise à l'échelle globale.

### C. Architecture générique et responsabilités

Prévoir trois niveaux clairement séparés :

1. **Blobora Portal — Blobora 3D Viewer** : composant générique de rendu, navigation caméra, affichage, interactions communes et cycle de vie de la scène.
2. **Interface de configuration** : génération des champs, curseurs, cases à cocher, choix, unités, contraintes, dépendances et transmission des valeurs au moteur géométrique.
3. **Modules consommateurs** : déclaration des objets, paramètres, règles géométriques, variantes et éventuelles contraintes métier.

Le module Slot Racing déclare ses objets et leurs paramètres ; Portal fournit l'expérience commune de visualisation et de configuration. Un autre module doit pouvoir réutiliser le même composant sans dépendance au vocabulaire ou aux règles du Slot Racing.

Le composant doit rester indépendant :
- du format de fichier source ;
- du moteur de génération ou de calcul géométrique ;
- du module consommateur ;
- du domaine métier ;
- de la stratégie de calcul (navigateur ou traitement en arrière-plan).

Les contrats d'intégration doivent être documentés. Les modules déclarent leurs besoins et fournissent les données ou adaptateurs nécessaires ; le noyau Portal contrôle les autorisations, les ressources et les capacités disponibles. Ne pas coupler la visionneuse aux structures internes d'un module.

### D. Technologies et stratégie de génération

Architecture web envisagée :

| Technologie / format | Rôle envisagé |
|---|---|
| Three.js | Affichage et manipulation des scènes 3D |
| WebGL | Rendu 3D dans le navigateur |
| glTF / GLB | Format d'échange et de visualisation des modèles 3D |
| Moteur paramétrique | Génération et modification des géométries réelles |
| JSON | Déclaration des paramètres, valeurs, contraintes et options |

Distinction essentielle à conserver :

- Un modèle GLB classique convient à l'affichage d'un objet, mais ne contient pas nécessairement les règles permettant de le modifier paramétriquement.
- Un objet paramétrique doit disposer d'une définition géométrique et de règles de construction/reconstruction.
- Pour les modifications simples et interactives, privilégier une génération géométrique côté navigateur afin d'obtenir un aperçu instantané.
- Pour les géométries mécaniques plus complexes, étudier un moteur CAO dédié, par exemple CadQuery ou OpenSCAD, avec génération plus lourde en arrière-plan.
- Envisager une approche combinée : aperçu interactif rapide dans le navigateur, puis génération du fichier technique définitif à la validation.

Les technologies ne sont pas figées : elles devront être comparées et validées lors de la spécification d'architecture, en tenant compte des performances, de la compatibilité navigateur, de l'intégration Portal, des contraintes serveur et des formats d'export.

### E. Cas d'usage Blobora Slot Racing

Le premier domaine consommateur envisagé est Blobora Slot Racing, notamment pour :

| Objet | Paramètres et adaptations envisagés |
|---|---|
| Châssis | Empattement, largeur, longueur, position du moteur |
| Adaptateurs LEGO | Nombre de plots, entraxe, position et présence/absence des plots |
| Support moteur | Type de moteur, orientation, position et fixation |
| Supports d'essieux | Diamètre, hauteur, écartement |
| Looping | Diamètre, hauteur, angle d'entrée et de sortie |
| Rails | Longueur, courbure et largeur |
| Supports de piste | Hauteur, inclinaison et type de fixation |

Prévoir des options ou profils de compatibilité, notamment :
- Carrera 1:32 ;
- Carrera 1:24 ;
- compatibilité LEGO ;
- compatibilité Technic ;
- dimensions personnalisées.

Les profils de compatibilité doivent être explicites et vérifiables. L'interface pourra signaler visuellement les incompatibilités : élément qui dépasse, entraxe incorrect, collision avec un autre composant ou contrainte mécanique non respectée.

### F. Assemblage virtuel de plusieurs pièces

À terme, permettre de sélectionner plusieurs pièces et de les assembler dans une scène commune :

1. sélectionner un châssis ;
2. ajouter deux supports d'essieux ;
3. ajouter un moteur ;
4. ajouter les roues ;
5. ajouter les adaptateurs de carrosserie ;
6. vérifier les collisions et les dimensions.

Prévoir une visualisation de l'assemblage complet et, si pertinent, une vue éclatée des composants. Les relations de positionnement et les contraintes d'assemblage devront être déclarées ou calculées selon les capacités du moteur retenu.

L'objectif à long terme est de fournir une petite plateforme de conception mécanique intégrée à Blobora Portal, sans transformer le noyau Portal en logiciel de CAO monolithique.

### G. Export et exploitation des modèles

Prévoir l'export des modèles et géométries générés, notamment vers STL, STEP et GLB, selon les capacités réelles du moteur retenu et les formats effectivement supportés. Distinguer :
- le modèle de visualisation ;
- la définition paramétrique et ses paramètres ;
- la géométrie générée ;
- le fichier technique exporté.

La validation d'une configuration doit pouvoir déclencher la génération définitive du modèle, avec conservation des paramètres utilisés et possibilité de reproduire la configuration.

### H. Découpage envisagé pour le futur développement

Le chantier sera planifié dans une roadmap dédiée après validation d'une spécification d'architecture. Découpage initial indicatif, à conserver intégralement :

1. **Visionneuse 3D générique et intégration Portal** : définir le contrat d'intégration, le cycle de vie, le rendu, les contrôles de caméra, les formats de visualisation et un premier objet de démonstration.
2. **Contrôles de caméra, mesures et annotations** : rotation, zoom, déplacement, vues prédéfinies, grille, axes, dimensions, annotations, matériaux et mode filaire.
3. **Système de paramètres génériques** : champs numériques, unités, curseurs, cases à cocher, choix, valeurs par défaut, bornes, pas, dépendances et validation.
4. **Modification géométrique en temps réel** : relier les paramètres au moteur géométrique et reconstruire les parties concernées sans déformation artificielle du modèle.
5. **Gestion des options et contraintes** : variantes, profils de compatibilité, règles mécaniques, cohérence des paramètres et détection/présentation des incompatibilités.
6. **Export STL, STEP et GLB selon les capacités du moteur** : génération définitive, export, conservation des paramètres et reproductibilité.
7. **Assemblages et détection de collisions** : scènes multi-pièces, positionnement, assemblage, vues éclatées et vérifications géométriques.

### Principes de périmètre à préserver

- La visionneuse est un composant transversal de Blobora Portal, pas une fonctionnalité spécifique au Slot Racing.
- Les modules restent responsables de leurs objets, paramètres, règles métier et contraintes géométriques.
- Portal fournit une expérience commune, des contrats stables et des interfaces de configuration réutilisables.
- La modification paramétrique doit recalculer la géométrie réelle ; elle ne doit pas se limiter à déformer une image ou un maillage sans règles.
- L'aperçu interactif et la génération technique définitive peuvent utiliser des stratégies/moteurs différents.
- Les objets simples et les objets paramétriques doivent tous deux pouvoir être visualisés.
- Les cas d'usage Slot Racing (châssis, plots LEGO, moteur, essieux, rails, loopings, Carrera 1:32 et 1:24, Technic) constituent le premier terrain d'application, sans limiter les usages futurs.
- Les assemblages, contrôles de collision, contraintes et exports font partie de la vision complète, même s'ils arrivent dans des phases ultérieures.
- Le développement ne doit pas commencer par une implémentation prématurée : la première tâche du futur jalon sera une spécification d'architecture à faire valider.

**Décision d'Eric :** conserver 100 % des propositions formulées pour cette idée dans la boîte à idées. Le phasage de réalisation ne doit pas réduire le périmètre du besoin initial ; les éléments non prioritaires restent explicitement dans le périmètre futur.


## Jalon d'idées 12 — Cartographie et données géographiques

- ☐ **ID-36 — Blobora Map : visionneuse cartographique, atelier GPS et composant géospatial partagé** — Créer une capacité transversale de Blobora Portal permettant d'afficher, comparer, analyser, rejouer, créer, modifier et partager des données géographiques, principalement des traces GPS. Le composant doit être réutilisable par Blobora Automotive, une future application sportive (vélo, course à pied…), ainsi que par tout autre module ayant besoin de cartes, de positions, de parcours ou de couches géographiques.

### Vision et objectifs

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

### A. Fonds cartographiques et fournisseurs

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

### B. Formats géographiques et ingestion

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

### C. Gestion multi-traces, couches et objets cartographiques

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

### D. Inspection détaillée d'une trace et données associées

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

### E. Graphiques et profils synchronisés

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

### F. Replay temporel et comparaison de parcours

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

### G. Édition et création de parcours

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

### H. Boîte à outils de manipulation des données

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

### I. Confidentialité, partage et publication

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

### J. Architecture technique et intégration dans Blobora Portal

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

### K. Expérience utilisateur et ergonomie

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

### L. Technologies à étudier

Pistes initiales, à comparer pendant la spécification :
- **OpenLayers** : candidat privilégié pour le socle initial, notamment pour les couches GIS, projections, WMS/WMTS et données vectorielles ;
- **Leaflet** : alternative plus légère pour des usages cartographiques simples ;
- **MapLibre GL** : alternative intéressante pour les fonds vectoriels et le rendu moderne ;
- bibliothèques dédiées au décodage GPX, TCX et FIT ;
- bibliothèque de graphiques capable de synchroniser les curseurs et sélections ;
- moteur de routage externe configurable pour le calcul d'itinéraires ;
- outils de simplification et de traitement géométrique adaptés aux volumes de données.

Aucune technologie n'est imposée avant étude. Comparer les licences, la maintenance, la compatibilité avec la pile Portal, les performances, l'accessibilité, les capacités tactiles, les dépendances, le poids et les contraintes d'hébergement. Les services tiers et les clés API doivent être traités selon leurs conditions d'utilisation.

### M. Performance, fiabilité et sécurité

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

### N. Découpage envisagé pour le futur développement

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

### Principes de périmètre à préserver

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

## Jalon d'idées 11 — Administration multi-utilisateurs, profils et droits d'accès

- ☐ **ID-45 — Gestion des utilisateurs, profils et droits d'accès (RBAC)** — Permettre à une même installation Blobora Portal de proposer une expérience adaptée à chaque membre, par exemple des espaces et applications différents pour les parents et les enfants, tout en appliquant des autorisations réelles et centralisées.

### Objectifs

- Faire évoluer Blobora Portal d'un portail organisé autour des modules vers un portail multi-utilisateurs dans lequel chaque personne dispose d'un environnement cohérent avec son profil et ses droits.
- Permettre à un administrateur de choisir quelles applications sont visibles et accessibles pour chaque utilisateur, sans dupliquer les installations ni les configurations des modules.
- Distinguer strictement la présentation (ce qui apparaît dans le portail) de la sécurité (ce que l'utilisateur est autorisé à consulter ou à exécuter).
- Concevoir un mécanisme générique utilisable dans un cadre familial, associatif ou professionnel.

### A. Comptes, profils et groupes

Prévoir trois niveaux complémentaires de configuration :

1. **Utilisateur individuel** : compte propre à une personne, avec ses préférences et d'éventuelles exceptions.
2. **Profil utilisateur** : modèle réutilisable de configuration et de permissions, par exemple Parent, Enfant, Invité ou un profil personnalisé.
3. **Groupe d'utilisateurs** : ensemble de comptes partageant des règles ou des accès, par exemple Famille, Parents, Enfants, Bureau ou Équipe.

Profils et groupes répondent à des besoins différents : un profil définit un modèle de comportement et de droits ; un groupe rassemble des personnes pour leur appliquer des règles communes. Un utilisateur peut être membre de plusieurs groupes selon les règles qui seront définies dans la future spécification.

Prévoir l'attribution d'un profil à chaque compte, la création de profils personnalisés et la possibilité de déroger individuellement à certaines valeurs héritées. Les règles de priorité et de résolution entre profil, groupes et exceptions individuelles devront être explicites, prévisibles et documentées.

### B. Visibilité et organisation des applications

Fournir une interface d'administration permettant de définir les applications affichées dans le portail selon les profils, les groupes ou les utilisateurs.

Exemple indicatif pour une famille :

| Application | Parent | Enfant |
|---|---|---|
| Gestion familiale | Visible | Masquée |
| Jeux | Visible | Visible |
| Gestion scolaire | Visible | Visible |
| Administration serveur | Visible | Masquée |
| Gestion des finances | Visible | Masquée |
| Bibliothèque familiale | Visible | Visible |

Fonctionnalités à prévoir :

- activer ou masquer une application pour un profil, un groupe ou un utilisateur ;
- appliquer une configuration commune à un profil puis autoriser des exceptions individuelles ;
- définir une page d'accueil et une sélection d'applications différentes selon l'utilisateur ;
- personnaliser l'ordre, les favoris et éventuellement les catégories affichées ;
- désactiver temporairement l'accès à une application sans la désinstaller ;
- distinguer les applications installées, visibles, accessibles et réellement utilisables ;
- prendre en compte les applications compatibles avec le contexte et l'environnement d'exécution courant ;
- permettre à l'administrateur de prévisualiser l'accueil tel qu'il apparaît pour un profil ou un utilisateur.

Le masquage d'une application est une règle d'interface et ne doit jamais être considéré comme une mesure de sécurité.

### C. Autorisations et contrôle d'accès (RBAC)

Mettre en place un contrôle d'accès centralisé fondé sur les rôles et permissions (Role-Based Access Control), extensible si nécessaire à des règles complémentaires.

Distinguer notamment :

- le droit de voir une application dans le portail ;
- le droit d'ouvrir ou de lancer cette application ;
- le droit de consulter certaines données ;
- le droit de créer, modifier ou supprimer des données ;
- le droit d'utiliser des fonctions sensibles ;
- le droit d'administrer l'application ou le portail.

Prévoir des permissions suffisamment fines pour qu'un module puisse protéger ses propres opérations et ressources, sans avoir à développer son propre système de comptes et de rôles. Les permissions devront être vérifiées côté serveur ou dans la couche d'exécution de confiance, et pas uniquement par masquage des éléments d'interface.

Les accès doivent être refusés par défaut lorsqu'aucune autorisation explicite ne permet l'opération. Les changements de rôle, de groupe ou de permission doivent être pris en compte sans laisser subsister des droits obsolètes dans une session ou un cache.

### D. Responsabilités des modules et du noyau

La gestion des utilisateurs, profils, groupes et autorisations relève du noyau de Blobora Portal. Les modules ne doivent pas réinventer chacun leur propre annuaire, leurs propres profils ou leur propre moteur RBAC.

Les modules devront pouvoir déclarer, dans leur manifeste ou contrat normalisé, les permissions et capacités nécessaires à leurs fonctions. Ils pourront également proposer des permissions propres à leur domaine, avec des identifiants stables, une description compréhensible et une granularité adaptée.

Le noyau devra :

- gérer les comptes, profils, groupes et associations ;
- résoudre les droits effectifs d'un utilisateur ;
- centraliser la vérification des permissions ;
- fournir aux interfaces une liste d'applications filtrée selon la visibilité, les droits et la compatibilité ;
- exposer aux modules une API documentée pour connaître le contexte utilisateur et vérifier une permission ;
- appliquer les contrôles d'accès aux routes, API, actions et ressources, et pas seulement aux menus ;
- fournir des mécanismes cohérents de refus d'accès et de journalisation des événements sensibles.

Les modules restent responsables de leurs règles métier et de la protection de leurs opérations spécifiques, mais s'appuient sur les identités et mécanismes d'autorisation du noyau.

### E. Exemple d'expérience attendue

Dans une installation familiale, un administrateur crée les comptes des parents et des enfants, puis attribue les profils correspondants.

- Les parents voient les outils d'administration, les finances et la gestion familiale.
- Les enfants voient les jeux, la bibliothèque et les outils scolaires.
- Certaines applications, comme le calendrier familial, sont communes.
- Un enfant peut disposer d'une exception individuelle sans modifier le profil des autres enfants.
- Une application masquée pour un enfant ne devient pas accessible en saisissant directement son URL : le noyau et le module vérifient également les autorisations.
- L'administrateur peut temporairement suspendre une application ou un droit sans désinstaller le module.

Le même mécanisme doit pouvoir être réutilisé pour une association (administrateurs, bénévoles, adhérents) ou une petite entreprise (direction, équipe, invités), sans intégrer de logique spécifique à la famille dans le noyau.

### F. Articulation avec les autres idées et mécanismes existants

- **ID-27 — Gestion des groupes utilisateurs** : à rapprocher de cette idée et à intégrer dans une vision cohérente des comptes, groupes, profils et droits. Éviter deux systèmes concurrents.
- **ID-34 — Classification unifiée des applications, boutique et menu Desktop** : exploiter les métadonnées et l'API de découverte des applications, en ajoutant le filtrage selon l'utilisateur, ses droits et ses préférences. La classification d'une application ne vaut jamais autorisation.
- **Préférences du Desktop et des widgets** : distinguer les préférences personnelles (favoris, ordre, disposition, masquage visuel) des règles d'administration et des permissions de sécurité.
- **Authentification existante ou future (dont LDAP)** : séparer l'identité et l'authentification de la gestion des profils et autorisations ; un fournisseur d'identité ne doit pas imposer le modèle métier des droits de Portal.

### G. Principes de sécurité et de confidentialité

- Ne jamais assimiler une application masquée à une application protégée.
- Vérifier les autorisations à chaque opération sensible, y compris via API et accès direct.
- Appliquer le principe du moindre privilège.
- Prévoir une séparation claire entre administration du portail, administration d'un module et utilisation courante.
- Éviter qu'un utilisateur puisse s'accorder des droits ou modifier son profil sans autorisation.
- Tracer les changements d'autorisations et les actions d'administration pertinentes, avec une journalisation proportionnée.
- Prévoir une gestion sûre des sessions et la prise en compte des révocations de droits.
- Ne pas exposer dans les interfaces les noms ou données d'autres utilisateurs lorsque cela n'est pas nécessaire.
- Documenter les comportements en cas de module ancien ne déclarant pas encore ses permissions.

### Périmètre à préserver pour la future spécification

L'idée couvre l'ensemble des éléments suivants, même si leur réalisation est phasée :

1. comptes utilisateurs et gestion de leur cycle de vie ;
2. profils prédéfinis et profils personnalisés ;
3. groupes d'utilisateurs et appartenance à plusieurs groupes si retenu ;
4. héritage des règles et exceptions individuelles ;
5. visibilité des applications selon utilisateur, profil et groupe ;
6. préférences d'accueil et d'organisation propres à chaque utilisateur ;
7. permissions RBAC et droits fins par fonctionnalité ou ressource ;
8. API centrale d'identité, de contexte utilisateur et de vérification des permissions ;
9. déclaration des permissions requises par les modules ;
10. contrôle effectif côté serveur/API, indépendamment de l'interface ;
11. intégration avec la découverte des applications et le futur Desktop ;
12. sécurité des sessions, révocation, audit et compatibilité avec les modules existants.

Aucune implémentation ni aucun format de manifeste n'est imposé à ce stade. La première tâche, lorsque l'idée sera basculée en développement, devra être une spécification d'architecture étudiant l'existant (notamment ID-27, ID-34, l'authentification et les contrats de modules), les règles de résolution des droits, les migrations et la compatibilité ascendante.

**Décision d'Eric :** conserver l'ensemble de cette proposition dans la boîte à idées comme évolution transversale du noyau Blobora Portal. Ne pas réduire le besoin à un simple filtre d'affichage des applications.

## Jalon d'idées 13 — Plateforme multisports, collecte exhaustive et exploitation des données GPS

- ☐ **ID-37 — Blobora Sport : plateforme multisports et analyse exhaustive des activités** — Construire à terme une plateforme libre, gratuite, auto-hébergeable et modulaire de suivi et d'analyse multisports. Elle doit d'abord savoir collecter, synchroniser, préserver et exploiter les données issues des applications de tracking, des appareils sportifs, des capteurs externes et des services environnementaux. Le développement d'une application Android Blobora dédiée est envisagé à long terme, mais ne constitue pas une priorité : les premières versions doivent pouvoir s'appuyer sur des solutions existantes et leurs exports/synchronisations automatiques.

### Vision, philosophie et principes directeurs

- **Logiciel libre et gratuit** : aucune formule Premium, aucun abonnement, aucune fonctionnalité artificiellement verrouillée. Cette règle concerne la sphère Blobora ; les modèles commerciaux des applications tierces étudiées ne sont pas un modèle à reproduire.
- **Auto-hébergement et souveraineté** : chaque utilisateur doit pouvoir déployer sa propre instance et conserver la maîtrise complète de son cloud, de ses données, de ses sauvegardes et de leur suppression.
- **Interopérabilité** : ne pas imposer une application de capture unique. Accepter les applications Android, montres, compteurs, GPS sportifs, capteurs, services et formats ouverts compatibles.
- **Conservation exhaustive** : préserver les données brutes originales, les métadonnées, les horodatages, la provenance et les unités. Les calculs et données dérivées ne doivent jamais remplacer silencieusement les mesures sources.
- **Multisports natif** : ne pas concevoir le modèle autour du seul vélo ou de la course à pied. Les sports, équipements, capteurs et métriques doivent être extensibles.
- **Architecture commune** : mutualiser le socle de collecte et de géolocalisation avec Blobora Automotive et Blobora Map (ID-36), sans fusionner les règles métier de ces projets.
- **Application Android Blobora ultérieure** : conserver la possibilité de créer une application reprenant les meilleurs éléments des solutions Open Source étudiées, mais ne pas en faire un prérequis ni une priorité initiale.

### A. Collecte et synchronisation des activités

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

### B. Inventaire des solutions existantes à étudier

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

### C. Modèle de données : activité, trace, mesures et provenance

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

### D. Données GPS, déplacement et altimétrie

Prévoir la collecte et l'exploitation, selon disponibilité :
- latitude, longitude, altitude et précision horizontale/verticale ;
- horodatage, vitesse instantanée, direction/cap et distance cumulée ;
- fréquence d'échantillonnage et intervalles entre points ;
- altitude GPS et altitude barométrique, sans les confondre ;
- dénivelé positif/négatif, pente et profils d'altitude ;
- pauses, arrêts, reprises, pertes de signal et ruptures de trace ;
- distance et vitesse recalculées selon des méthodes documentées.

Conserver les points d'origine. Les traitements de filtrage, lissage, correction d'altitude ou simplification doivent produire des données dérivées identifiables, avec possibilité de comparer le résultat à la source.

### E. Capteurs sportifs et matériels externes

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

### F. Conditions météorologiques et environnementales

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

### G. Gestion des sports et profils de métriques

Le système doit être multisports et extensible : cyclisme (route, VTT, ville, cargo, etc.), course, trail, marche, randonnée, natation, ski, sports nautiques (kitesurf, windsurf, voile, kayak…), et toute discipline ajoutée ultérieurement.

Un profil de sport définit les métriques pertinentes, les capteurs compatibles, les unités, les visualisations et les règles de calcul. Il ne doit pas imposer un schéma fermé à toutes les disciplines. Une séance peut aussi être multisport ou comporter plusieurs phases.

La classification du sport, de la discipline et du type de séance doit être indépendante de la nature des données réellement disponibles.

### H. Inventaire des équipements et compteurs individuels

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

### I. Exploitation, statistiques et visualisations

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

### J. Architecture technique et mutualisation avec Automotive et Blobora Map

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

### K. Stockage, API, sauvegarde et maîtrise du cloud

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

### L. Confidentialité et sécurité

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

### M. Périmètre de l'application Android Blobora à long terme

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

### N. Découpage indicatif des futurs travaux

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

### Principes de périmètre à préserver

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


## Jalon d'idées 14 — API et interopérabilité de l'écosystème

- ☑ **ID-38 — Généraliser la réflexion API et l'interopérabilité dans les projets Blobora** — Faire de l'identification des possibilités d'intégration et d'exposition d'API une étape systématique de conception, lorsque cela apporte une valeur réelle. Les projets doivent pouvoir consommer les services d'autres fournisseurs, rendre leurs propres capacités réutilisables et définir des contrats internes stables, sans imposer une API artificielle à chaque composant. → Spécification transversale : [Blobora-Project-Template — API & interopérabilité](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/API-INTEROPERABILITY.md) (API-01).

### Proposition initiale d'Eric

- Identifier les API proposées par les services tiers et les exploiter lorsqu'elles peuvent enrichir les interfaces et fonctionnalités des applications Blobora.
- Prévoir, lorsque cela a du sens, que les applications Blobora exposent leurs propres fonctionnalités sous forme d'API réutilisables par d'autres interfaces ou projets.
- Ne pas limiter les API à une application ou à un portail : favoriser les échanges entre projets autonomes et services externes.
- Garder une approche pragmatique : proposer une API là où elle apporte une utilité, pas par principe ni pour satisfaire une règle abstraite.

### Compléments d'architecture proposés pendant la discussion

1. **API consommées** : connecter les projets à des services externes et à leurs API officielles.
2. **API exposées** : rendre accessibles les fonctions et données qu'un projet a intérêt à partager.
3. **Contrats internes** : découpler les composants d'une même application au moyen d'interfaces explicites, sans imposer un transport réseau lorsque des appels locaux suffisent.
4. **Adaptateurs de fournisseurs** : isoler chaque service tiers derrière un connecteur afin de pouvoir remplacer un fournisseur sans réécrire les modules consommateurs.
5. **Catalogue et inventaire** : documenter les API utilisées et exposées, leurs propriétaires, versions, dépendances, secrets requis, limites et états de maintenance.
6. **Sécurité et cycle de vie** : traiter authentification, autorisations, confidentialité, quotas, observabilité, tests de contrat, versionnement, dépréciation et remplacement.
7. **Interopérabilité multi-protocoles** : choisir le mécanisme selon le besoin (HTTP/REST, événements, webhooks, SSE/WebSocket, MQTT, GraphQL ou protocoles spécialisés) plutôt que d'imposer REST partout. MCP peut être étudié comme interface destinée aux agents IA, sans le confondre avec un contrat métier universel.

### Principes à préserver

- La réflexion API est obligatoire ; la création d'une API ne l'est pas.
- Une API n'est pas nécessairement un service réseau : une interface locale ou une bibliothèque peut être plus adaptée.
- Ne pas introduire de microservices, passerelle API, bus d'événements ou registre central sans besoin démontré.
- Les projets restent autonomes et ne dépendent pas de l'implémentation interne d'un autre projet ; ils échangent par des contrats documentés et versionnés.
- Les intégrations tierces doivent pouvoir être désactivées ou remplacées et prévoir les indisponibilités, quotas et changements de fournisseur.
- Les secrets ne sont jamais intégrés au code, aux dépôts, aux journaux ou aux clients non fiables.
- La documentation et l'inventaire doivent rester proportionnés à la criticité et à la complexité de l'intégration.

### Décision de développement

**Décision d'Eric :** basculer cette idée en développement transversal. La spécification normative et les règles communes sont portées par `Geekmagfr/Blobora-Project-Template`, et non par un module natif de Blobora Portal. L'idée reste archivée ici pour conserver son origine et son historique. Le premier livrable est la spécification API-01 ; les règles communes ne seront considérées comme adoptées qu'après revue et validation du mainteneur.

---

## Jalon d'idées 15 — Installation accessible et distributions Blobora

*Simplifier radicalement la première installation tout en conservant une voie autonome hors ligne et en permettant à la communauté de fabriquer ses propres distributions. Ces propositions restent en réflexion : elles ne constituent ni une spécification validée ni une autorisation de commencer leur développement.*

- ☐ **ID-39 — Expérience multilingue cohérente, de l'installation à toute l'interface** — Lors de la toute première ouverture de l'installateur, présenter un écran de sélection de langue, dans l'esprit de WordPress. La langue choisie doit être utilisée immédiatement pour l'ensemble du parcours d'installation. Après installation, proposer dans les paramètres du portail un moyen simple et facilement accessible de changer la langue d'affichage. Le changement doit s'appliquer de façon cohérente à toute l'interface, au noyau comme à l'ensemble des modules, sans réglages manuels module par module. Prévoir, si le modèle de comptes et de préférences le permet, une préférence linguistique par utilisateur, avec une langue par défaut définie pour le portail et un comportement compréhensible pour les visiteurs non connectés. Chaque module doit pouvoir embarquer/déclarer ses ressources de traduction et les rendre disponibles automatiquement dans le sélecteur global lorsqu'il est installé.

- ☐ **ID-40 — Préparation simplifiée par un fichier déclencheur et téléchargement automatique** — Permettre à l'utilisateur de déposer un seul fichier de préparation sur son hébergement. Ce fichier déclenche un parcours guidé dans lequel l'installateur identifie les composants nécessaires, télécharge les fichiers requis, les décompresse et prépare l'installation. Afficher une progression compréhensible (étapes, avancement et éventuellement volume transféré) afin que l'utilisateur sache que le processus avance. Prévoir la gestion des erreurs et la reprise lorsque cela est possible. Étudier les garanties de sécurité indispensables : catalogue de sources de confiance, versions explicites, vérification d'intégrité et authenticité des composants, contrôle des dépendances et absence d'exécution de contenu arbitraire.

- ☐ **ID-41 — Installation autonome par archive complète** — Conserver une méthode classique dans laquelle l'utilisateur dépose lui-même une archive contenant l'ensemble des fichiers nécessaires à l'installation et au fonctionnement de la distribution. Cette voie doit permettre les installations sans accès Internet depuis le serveur, sur des environnements isolés ou lorsque les téléchargements automatiques ne sont pas possibles. L'archive doit pouvoir être vérifiée avant installation et son contenu doit être décrit de manière exploitable par l'installateur.

- ☐ **ID-42 — Packs d'usage et distributions Blobora personnalisables** — Proposer des archives préconfigurées correspondant à des besoins concrets, afin que l'utilisateur final n'ait pas à sélectionner lui-même les modules. Exemple : un pack « Association vélo » regroupant uniquement les modules utiles à la gestion du stock, des adhérents, des cotisations et des activités associatives. Ne pas créer pour autant des variantes indépendantes du noyau : un pack reste une distribution du même Portal, composée d'un noyau compatible et d'une sélection cohérente de modules et de ressources.

### Création de distributions par la communauté

Le mécanisme de packaging ne doit pas être réservé à l'équipe officielle Blobora. Un développeur, une association ou une communauté qui construit sa propre version de Portal avec ses propres modules doit pouvoir fabriquer facilement une archive installable et distribuable, sans modifier le noyau ni reproduire manuellement toute la chaîne de construction.

Prévoir à terme :

- un format de manifeste documenté décrivant la distribution, son identité, sa version, le noyau requis, les modules inclus, leurs versions et leurs dépendances ;
- la déclaration des modules officiels, tiers et développés localement (« modules maison »), avec leurs ressources et prérequis ;
- un outil ou une commande de packaging reproductible qui résout les dépendances et assemble les éléments requis ;
- des contrôles de cohérence, de compatibilité et d'intégrité du paquet produit ;
- la possibilité de construire une distribution privée, associative, communautaire ou officielle avec le même mécanisme ;
- des exemples complets et des modèles de packs pour faciliter le démarrage ;
- une documentation de bout en bout : préparer ses modules, décrire la distribution, déclarer les dépendances, construire l'archive, la vérifier, la distribuer, l'installer sur un serveur vierge et préparer ses mises à jour.

La documentation devra permettre à un développeur tiers de réaliser toute cette chaîne sans connaissance interne du dépôt officiel. Le packaging d'une distribution personnalisée ne doit pas nécessiter de fork du noyau ; les extensions maison restent des modules ordinaires respectant les contrats publics de Portal.

### Principes à préserver et questions à étudier

- Les différentes voies d'installation doivent converger vers le même mécanisme d'installation et le même noyau Portal ; elles ne doivent pas créer plusieurs éditions techniquement divergentes.
- Le pack sélectionne et prépare les composants, mais ne fige pas l'installation : l'administrateur doit pouvoir ajouter ultérieurement des modules compatibles depuis Portal.
- Les dépendances doivent être explicites et résolues de façon déterministe ; les versions et sources de chaque composant doivent être traçables.
- Une archive hors ligne doit contenir réellement tous les éléments nécessaires à son installation et à son fonctionnement, dans les limites déclarées par son manifeste.
- La progression de l'installateur doit refléter des étapes réelles et signaler clairement les erreurs ; ne pas afficher un pourcentage artificiel si le volume total n'est pas connu.
- Étudier la signature des manifestes et des archives, les sommes de contrôle, la provenance des paquets, la protection contre les dépendances compromises et les procédures de mise à jour/révocation.
- Le format de distribution et les outils de packaging doivent être publics, versionnés et documentés pour éviter toute dépendance à des outils internes non accessibles à la communauté.
- Étudier la compatibilité des distributions dans le temps : version minimale/maximale du noyau, contraintes PHP/base de données, migrations, mises à jour et stratégie de support.
- Conserver une séparation claire entre le catalogue officiel de composants et les catalogues ou dépôts communautaires ; définir les règles de confiance et d'activation sans présumer qu'un module tiers est sûr parce qu'il est packagé.

### Exemples de distributions à envisager

- **Association vélo** : stock, adhérents, cotisations, prêts et gestion des ateliers, selon les modules disponibles.
- **Portail familial** : noyau et modules familiaux sélectionnés, sans embarquer les modules inutiles.
- **Distribution communautaire personnalisée** : noyau compatible, modules maison, dépendances et ressources déclarées par le créateur du pack.

Ces exemples illustrent le principe ; ils ne constituent pas une liste de packs déjà disponibles ni une validation des modules qui les composeraient.

**Origine :** propositions formulées par Eric au cours d'un échange avec l'assistant, le 09/12/2026 ; compléments d'architecture co-construits pendant la discussion. **Statut :** idées en réflexion, à arbitrer avant toute spécification ou mise en développement.



### Compléments de réflexion pour l'internationalisation

- Prévoir une stratégie de repli explicite lorsqu'une traduction est absente : langue choisie, puis langue de repli du portail, puis langue source du module, sans afficher de clés techniques à l'utilisateur.
- Centraliser les conventions de traduction et les outils communs (format des fichiers, extraction des chaînes, validation et génération des catalogues) afin que les développeurs de modules n'aient pas à réinventer leur méthode.
- Gérer correctement les pluriels, variables, dates, heures, nombres, devises et formats régionaux ; langue et paramètres régionaux (locale) sont liés mais ne doivent pas être confondus.
- Éviter la concaténation de fragments de phrases dans le code : chaque message doit pouvoir être traduit naturellement.
- Étudier la prise en charge de langues s'écrivant de droite à gauche et l'adaptation des composants d'interface concernés.
- Documenter le processus de contribution, de mise à jour et de contrôle qualité des traductions, y compris pour les modules tiers et les distributions communautaires.
- Le changement de langue ne doit pas modifier les données métier ni les valeurs stockées ; seules leur présentation et leur mise en forme localisée changent, sauf cas explicitement documenté.

Ces compléments sont des pistes à étudier, pas des choix de bibliothèque, de format ou d'architecture déjà arrêtés.

## Jalon d'idées 16 — Portabilité des données et ressources des modules

*Permettre à chaque module de sauvegarder, exporter, transporter et restaurer son propre périmètre fonctionnel, sans imposer un dump global de la base de données. Cette proposition reste en réflexion : elle ne constitue ni une spécification validée ni une autorisation de commencer son développement.*

- ☐ **ID-43 — Export et restauration autonomes des données d'un module** — Chaque module doit pouvoir produire une archive portable contenant l'ensemble des données qui lui appartiennent et les ressources nécessaires pour les réutiliser sur une autre installation Blobora Portal. L'export ne doit pas se limiter aux lignes de ses tables : il doit également inclure les fichiers associés (photos, pièces jointes, documents, médias et autres fichiers déposés par l'intermédiaire du module), avec leurs métadonnées et leurs liens vers les enregistrements concernés. Exemple : un module de gestion de stock doit pouvoir exporter les vélos et les pièces, mais aussi toutes leurs photos, afin qu'une restauration reconstruise un inventaire réellement exploitable.

### Périmètre et principes à préserver

- Le module identifie explicitement les données dont il est propriétaire : tables, enregistrements, relations, paramètres métier et ressources fichiers. L'export ne doit pas aspirer les données sans rapport appartenant au noyau ou à d'autres modules.
- Les données doivent être exportées de manière cohérente : les relations internes, identifiants fonctionnels, métadonnées et associations entre enregistrements et fichiers doivent être conservés ou remappés proprement à l'import.
- Tous les fichiers gérés ou déposés via le module doivent être retrouvés, y compris lorsqu'ils sont stockés hors de son répertoire ou dans un service de stockage mutualisé. Le paquet doit préserver leur contenu, leur type, leurs métadonnées utiles et leur rattachement.
- Le module doit pouvoir déclarer les dépendances nécessaires à la compréhension et à la restauration de ses données. Lorsqu'une donnée ou une ressource appartient à un autre module ou au noyau, elle ne doit pas être copiée aveuglément : prévoir un mécanisme explicite de référence, de contribution à l'export ou de dépendance, avec contrôle des droits et de la disponibilité.
- À l'import, vérifier la présence et la compatibilité des dépendances, l'intégrité de l'archive, les versions de format et les éventuelles migrations. Rendre visibles les éléments manquants ou incompatibles avant de modifier les données de destination.
- Prévoir les cas de restauration sur une installation vierge, de transfert vers un autre portail, de duplication d'un environnement et de réimport dans un module déjà alimenté. Les collisions d'identifiants, doublons et conflits de données doivent être traités explicitement.
- L'export doit pouvoir être préparé et vérifié avant son téléchargement ; l'import doit présenter un bilan compréhensible et permettre, autant que possible, une simulation ou une validation préalable.
- Ne pas exporter automatiquement les secrets, jetons, mots de passe, clés privées ou données d'accès à des services externes. Leur réinitialisation ou leur reconfiguration doit suivre un parcours sécurisé distinct.
- Prévoir les volumes importants, les interruptions, la reprise, les contrôles d'intégrité et une progression fidèle aux étapes réellement effectuées.
- Documenter les limites : données externes non maîtrisées par le module, fichiers temporaires, caches, données calculées/reconstructibles et informations relevant d'autres modules.
- Le mécanisme doit être utilisable par les modules tiers et communautaires via un contrat public, sans accès direct aux tables internes d'autres composants.

### Distinction avec la sauvegarde globale du portail

Cette idée complète **ID-32 — Gestion globale des sauvegardes**, mais ne la remplace pas :

- la sauvegarde globale protège une installation complète et son état cohérent ;
- l'export d'un module produit un paquet ciblé, portable et réimportable indépendamment des données des autres modules ;
- une restauration globale peut s'appuyer sur les mécanismes de sauvegarde des modules, tout en conservant la responsabilité de coordonner le noyau, la base, les fichiers partagés et les services transversaux.

Le contrat d'export/import devra donc être conçu comme une capacité standard de la plateforme, et non comme une succession de scripts spécifiques à chaque module.

**Origine :** proposition formulée par Eric le 09/12/2026, à partir de la réflexion sur les sauvegardes et la portabilité des modules. **Statut :** idée en réflexion, à arbitrer avant toute spécification ou mise en développement.

### Contrat commun d'export/import et responsabilités du noyau

- Le noyau Portal fournit un contrat public et des services communs permettant à chaque module de participer à l'export et à la restauration de son périmètre. Un module qui implémente ce contrat bénéficie des mêmes capacités sans devoir réinventer toute la chaîne de sauvegarde.
- Le module décrit ses données propres et les opérations nécessaires pour les exporter et les réimporter. Il reste responsable de la connaissance de son modèle métier ; le noyau orchestre le processus, les contrôles communs et la constitution de l'archive.
- Pour les fichiers stockés dans un espace mutualisé ou un service de stockage géré par le noyau, le module doit pouvoir demander l'inclusion des ressources auxquelles ses données font référence sans connaître leur emplacement physique. Le noyau résout ces références, vérifie les droits et fournit le contenu nécessaire à l'archive.
- Les dépendances intermodules doivent être explicites. Si, par exemple, un module de stock référence les comptes utilisateurs du portail, il ne doit pas exporter clandestinement les comptes ni leurs informations privées. Il déclare cette dépendance et fournit les références nécessaires ; l'import vérifie la présence du module cible et prévoit une stratégie de réassociation, de correspondance ou de signalement des références impossibles à résoudre.
- Distinguer les éléments appartenant au module, les ressources partagées qu'il utilise et les données externes qu'il ne possède pas. Le contrat doit permettre de contribuer à un export coordonné sans créer de copies incohérentes ni contourner les permissions.
- Le noyau orchestre les dépendances, l'ordre de restauration, les contrôles d'intégrité et les rapports d'import. Les modules tiers et communautaires doivent pouvoir implémenter le même contrat public que les modules officiels.
- Étudier la possibilité de réutiliser ces contributions modulaires dans une sauvegarde globale, sans confondre les deux produits : l'export autonome reste ciblé et portable ; la sauvegarde globale doit en plus coordonner l'état complet du noyau, les données transversales et les services partagés.

### Exemple de parcours

Pour un module de gestion de stock, l'archive contient les fiches des vélos et des pièces, leurs relations, les photos et documents associés, ainsi que les métadonnées nécessaires pour les rattacher correctement après restauration. Si les fiches mentionnent des utilisateurs gérés par le noyau, le paquet conserve les références utiles et déclare la dépendance ; il n'embarque pas les comptes eux-mêmes. Lors de l'import sur un autre portail, le système vérifie cette dépendance et permet de faire correspondre les références aux utilisateurs disponibles ou signale clairement ce qui ne peut pas être restauré automatiquement.

Ces précisions complètent l'idée sans figer le format d'archive, les API, le modèle de dépendances ni les choix d'implémentation. Ils seront étudiés seulement lors d'une éventuelle bascule en spécification.


## Jalon d'idées 17 — Gestion du profil d'environnement

*Permettre à l'administrateur d'identifier et de faire évoluer clairement la nature de l'environnement depuis les paramètres de Blobora Portal. Cette proposition reste en réflexion : elle ne constitue ni une spécification validée ni une autorisation de commencer son développement.*

- ☐ **ID-44 — Changement du type d'environnement depuis les paramètres du portail** — Permettre à un administrateur autorisé de consulter et de modifier directement dans les options de Blobora Portal le profil de l'installation : développement, intégration/test, préproduction, homologation/recette ou production. Le type courant doit être visible de manière compréhensible dans l'administration afin d'éviter toute confusion entre plusieurs installations.

### Principes et points de vigilance

- Distinguer le profil d'environnement déclaré dans Portal de la configuration technique réelle de l'installation. Changer le profil ne doit pas reconfigurer implicitement les serveurs, bases de données, URL, services externes, comptes, secrets ou autres paramètres d'infrastructure.
- Rendre le changement explicite, réservé aux administrateurs habilités, avec confirmation et avertissements adaptés, en particulier lors d'un passage vers ou depuis la production.
- Étudier les comportements qui pourraient dépendre du profil : affichage d'avertissements, activation des outils de diagnostic, visibilité des fonctions expérimentales, niveau de journalisation, restrictions sur les données fictives ou les opérations dangereuses. Aucun comportement ne doit être activé ou désactivé silencieusement sans règle définie.
- Prévoir une indication persistante et difficile à manquer du profil courant dans l'administration, éventuellement avec une distinction visuelle pour les environnements non productifs.
- Conserver une valeur sûre lors de l'installation initiale et définir le comportement en cas de profil absent, inconnu ou incompatible avec la version du portail.
- Étudier la traçabilité des changements : auteur, date, ancienne et nouvelle valeur, ainsi que les éventuelles confirmations effectuées.
- Clarifier la relation avec les environnements déclarés par les modules dans **ID-34** : le profil de l'installation Portal constitue un contexte global, tandis que les environnements autorisés/déclarés par un module décrivent sa compatibilité ou ses conditions d'exécution. Ces deux notions doivent rester cohérentes sans être confondues.

**Origine :** proposition formulée par Eric le 09/12/2026. **Statut :** idée en réflexion, à arbitrer avant toute spécification ou mise en développement.

## ID-45 — Pilotage domotique et visualisation 3D

- ☐ **ID-45** — [Fiche originale : Pilotage domotique et visualisation 3D de l’exécution de scénarios](docs/idees/ID-45-domotique-visualisation-3d.md).
- **Origine :** fiche transmise par Eric le 09/12/2026. **Maturité :** brouillon / exploration. **Priorité :** non arbitrée.

## ID-46 — Portail web de gestion pour Apple Containers

- ☐ **ID-46** — [Fiche originale : Portail web de gestion pour Apple Containers](docs/idees/ID-46-portail-apple-containers.md).
- **Origine :** fiche transmise par Eric le 09/12/2026. **Maturité :** exploration. **Priorité :** non arbitrée.

## ID-47 — Module « Coffre à jouets »

- ☑ **ID-47** — [Fiche : Module « Coffre à jouets », adaptée aux standards Blobora Portal](docs/idees/ID-47-coffre-a-jouet.md) — module de gestion de stock familial, sur le modèle d'intégration et de rôles du Stock et du Vestiaire des enfants : inventaire des jouets par coffre d'enfant (saisie mobile en deux champs obligatoires), proches donateurs (tiers du noyau), occasions et catégories (listes de valeurs), photos et notices, transferts entre coffres, prêts et sorties, filtres multicritères, tableau de bord comparant les contributions des proches par enfant, export. Prolonge et détaille **ID-08 Jouets**. → JOU-01 ([`modules/coffre_jouets/`](modules/coffre_jouets/ROADMAP.md))
- **Origine :** cahier des charges transmis par Eric le 11/12/2026 (version d'origine intégrale au commit 39d770a), adapté le même jour à sa demande aux standards du portail. **Nature :** `MODULE`. **Maturité :** convertie le 11/12/2026 en tâche JOU-01, après arbitrage d'Eric des dix questions (fiche, §9). **Priorité :** réalisation lancée par Eric.

## ID-48 — Module « Maison & Patrimoine »

- ☐ **ID-48** — [Fiche : Module « Maison & Patrimoine », adaptée aux standards Blobora Portal](docs/idees/ID-48-maison-patrimoine.md) — module patrimonial, énergétique et domotique du foyer : chantiers de rénovation (PAC, isolation des combles, domotique, photovoltaïque, citerne d'eau) avec jalons, suivi des coûts et des aides, comparateur photo Avant / Après (glissière et fondu) ; frais fixes historisés, historique des tarifs et taxes de l'énergie, suivi du crédit immobilier par import d'échéancier (compte à rebours en années, mois et jours) et ROI énergétique ; statistiques multi-domaines ; tableau de bord domotique quotidien, journal familial, carnet d'entretien ; registre des sinistres ; visionneuse 3D compatible Sweet Home 3D avec points d'intérêt ; coffre-fort documentaire. Recoupe **ID-45**, **ID-11** et le jalon d'idées 11 (3D).
- **Origine :** cahier des charges transmis par Eric le 12/12/2026, déjà rédigé selon les standards du portail. **Nature :** `MODULE` (proposition : `maison_patrimoine`, préfixe `MAI`). **Maturité :** `QUALIFIED` — six questions à arbitrer avant conversion en tâche MAI-01 (fiche, §9). **Priorité :** non arbitrée.

## ID-49 — Module « Scolarité »

- ☐ **ID-49** — [Fiche : Module « Scolarité », adaptée aux standards Blobora Portal](docs/idees/ID-49-scolarite.md) — suivi du parcours scolaire des enfants, de la Petite Section à la Terminale : années, niveaux et classes ; album photo de classe interactif (identification des visages, modes Groupe / Focus individu / Photo pure) ; portail de liens scolaires adossé au coffre-fort d'identifiants du noyau ; archivage des livrets, bulletins et évaluations nationales (PDF) avec vue comparative ; planning hebdomadaire (devoirs, fournitures, professeurs absents) relié à la garde alternée ; carnet de souvenirs des sorties scolaires avec carte. S'appuie sur **CORE-64** (référentiel des enfants).
- **Origine :** cahier des charges transmis par Eric le 12/12/2026, déjà rédigé selon les standards du portail. **Nature :** `MODULE` (proposition : `scolarite`, préfixe `SCO`). **Maturité :** `DRAFT` — fiche non encore passée en revue (revue prévue à la création du module) ; six questions à arbitrer avant conversion en tâche SCO-01 (fiche, §9). **Priorité :** non arbitrée.

## ID-50 — Store de widgets pour le Launcher Automotive

- ☐ **ID-50** — Proposer, sur le modèle des modules de Blobora Portal, un **store de widgets téléchargeables** pour le Launcher Automotive. Le Launcher vérifie périodiquement la présence de nouveaux widgets ou de mises à jour ; l'utilisateur peut aussi importer ses packs de widgets depuis une clé USB branchée sur l'autoradio, comme les packs voiture.
- **Origine :** Eric, 14/12/2026 ; faisabilité étudiée en conversation avec l'assistant. **Nature :** `CROSS` (Launcher Automotive, module Cloud de Portal, catalogue). **Dépôts concernés :** Blobora-Automotive, Blobora-Portal. **Maturité :** `STUDY`. **Priorité :** `UNSET`.
- **Briques existantes réutilisables :** manifeste `module.json` (ADR 0036) → un manifeste `widget.json` (identifiant, version, auteur, version minimale du Launcher, signaux lus, licence) ; catalogue signé Ed25519 et clé publique livrée avec le logiciel (ADR 0037) ; contresignature des auteurs tiers (ADR 0046) ; vérification périodique et mises à jour depuis l'interface (ADR 0040) ; format de pack voiture ZIP format 1, à généraliser en un format commun portant un champ `type` (`vehicle`, `widget`, `oel-clips`…). La signature se vérifie hors ligne : un pack importé par clé USB est aussi sûr qu'un pack téléchargé.
- **Démarche suggérée par paliers :** 1) format de pack commun signé et import local/USB de **widgets déclaratifs** (manifeste, images, animations, liaisons vers des signaux ; moteurs de rendu intégrés au Launcher, aucun code téléchargé) ; 2) catalogue signé consulté périodiquement par le Launcher ; 3) widgets avec code exécutés dans une iframe ou WebView isolée (sans réseau ni fichiers, signaux en lecture seule par `postMessage`, aucune commande véhicule, signature obligatoire, contresignature pour les auteurs tiers).
- **Points à étudier :** règles Google Play sur le code téléchargé si le Launcher y est un jour publié ; restrictions de distraction au volant (Android Automotive OS) et mode « en roulant » des widgets ; accès à une clé USB selon l'autoradio (sélecteur de fichiers Android, AAOS constructeur) ; versionnage d'une API des signaux pour qu'un Launcher plus ancien refuse proprement un widget trop récent ; hébergement du store par Portal (module dérivé de `Catalogue_blobora`) et révision de la règle Cloud « rien n'est envoyé au Portal » (ADR à écrire).

## ID-51 — Bibliothèque serveur de ressources pour Auto Cloud (mode hybride)

- ☐ **ID-51** — Sur le serveur Blobora Portal, une **arborescence normée dans `var/uploads/`** alimente la version web Auto Cloud, pour prévisualiser sur le tableau de bord les widgets et leurs animations activées de manière simulée. L'APK Android garde son fonctionnement actuel (import local ou USB, stockage sur l'appareil). Le même fichier sert aux deux : un pack déposé sur le serveur est celui qu'on copie sur la clé USB, le serveur devenant un banc d'essai des packs.
- **Origine :** Eric, 14/12/2026 ; esquisse technique de l'assistant. **Nature :** `MODULE` (Cloud). **Dépôt concerné :** Blobora-Portal (aucun changement du Launcher). **Maturité :** `CLARIFY`. **Priorité :** `UNSET`. Aucune arborescence n'est modifiée pour l'instant (décision d'Eric du 14/12/2026). **Dépendances :** prépare ID-50 sans en dépendre.
- **Esquisse :** `var/uploads/cloud/vehicules/<id>.zip` (pack format 1), `widgets/oel/<nom>.lkd`, `widgets/audio/<nom>`, `widgets/marques/<nom>`, puis `scenarios/` (séquences simulées rejouables : démarrage, ouvrant, accélération). Deux routes authentifiées avec contrôle des droits : liste JSON (type, nom, taille, empreinte SHA-256) et téléchargement d'un fichier (`Cache-Control: private`, `nosniff`) ; une permission dédiée, par exemple `cloud.bibliotheque.lire`. Le Launcher web étant servi par le même domaine, l'adaptateur Portal écrit les fichiers dans les mêmes bases IndexedDB que l'import manuel (`blobora-cloud-vehicle-packs`, `blobora-cloud-oel-clips`) puis prévient le Launcher par `postMessage` : la copie à l'identique de la référence Automotive est préservée.
- **Décisions à prendre :** dépôt des fichiers par FTP/SSH puis analyse du dossier (revalidation complète à la lecture : `finfo`, tailles, ZIP piégés, `pack.json`) ou écran d'envoi dans Paramètres Cloud (`FichierService`, journal) ; bibliothèque commune à l'instance ou propre à chaque utilisateur ; licences (les clips `.lkd`, de licence indéterminée, restent dans le `var/uploads` privé d'une instance, jamais dans le dépôt ni l'archive distribuée) ; révision de la règle de `modules/cloud/SPECIFICATION.md` « jamais envoyé à une route Portal » et ADR.

---

## Gouvernance complémentaire — provenance, veille et enseignements

Cette boîte à idées conserve aussi la mémoire des ressources étudiées et des enseignements utiles ; elle n'est pas uniquement un backlog de fonctionnalités. Les règles communes sont définies dans [Blobora Project Template — gouvernance des idées et connaissances](https://github.com/Geekmagfr/Blobora-Project-Template/blob/main/docs/IDEAS-AND-KNOWLEDGE.md).

- Préserver les identifiants, le texte historique et les statuts existants ; ne pas renuméroter ni réécrire rétroactivement l'origine d'une idée.
- Pour toute nouvelle entrée, distinguer la proposition initiale, les compléments, les faits vérifiés et la décision du mainteneur.
- Indiquer l'origine lorsqu'elle est connue : mainteneur, contributeur, agent IA, co-construction, projet tiers ou expérimentation. Si elle est inconnue, le signaler plutôt que la deviner.
- Une idée convertie reste archivée avec un lien vers sa spécification, sa roadmap, son issue ou sa PR.
- Conserver les projets open source intéressants même s'ils ne sont pas adoptés ; documenter leur source officielle, date d'étude, licence et maintenance lorsqu'elles sont vérifiées, ainsi que l'usage envisagé ou le motif de non-adoption.
- Les analyses détaillées et les audits de licence restent dans des fiches de recherche dédiées ; ce registre pointe vers elles au lieu de dupliquer leur contenu.
- Les décisions et enseignements importants doivent pointer vers les ADR, spécifications ou tests qui les étayent.
- Ne pas archiver de secrets, données personnelles ou informations de sécurité exploitables.

### Veille et ressources open source

Aucune fiche de ressource tierce n'est ajoutée à ce stade. Pour chaque ressource pertinente, créer une entrée identifiée et relier sa fiche d'étude détaillée si nécessaire. Ne pas inventer d'évaluation ni considérer une ressource comme validée sans vérification.

### Décisions et enseignements

Les décisions structurantes sont conservées dans les ADR et spécifications ; ajouter ici un résumé et un lien lorsqu'un enseignement est utile à plusieurs projets. Ne pas dupliquer les décisions déjà documentées.
