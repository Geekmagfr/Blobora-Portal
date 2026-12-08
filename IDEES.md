# IDEES.md — Boîte à idées

**Statut :** en réflexion (5/34 idées basculées en développement)  
**Règle :** une idée n'a ni spécification ni tâche. Quand Eric la bascule en développement, elle reçoit un dossier `modules/<id>/` avec son `MODULE.md` et sa `ROADMAP.md` (tâches `<PRÉFIXE>-01`…, la première étant la spécification à valider) ; elle reste ici, marquée « → <PRÉFIXE>-01 ». Une idée écartée garde son numéro et passe à ⊘ avec la date et la raison.  
Claude ne lit ce fichier que sur demande d'Eric.

Légende : ☐ en réflexion · ☑ basculée en développement · ⊘ écartée

Origine : idées notées par Eric le 05/12/2026 pour un usage **portail de famille**, dans le prolongement du Vestiaire des enfants (ID-01 à ID-16), et anciennes idées « hors feuille de route » (ID-17 à ID-19). Dépendances indicatives : les enfants vivent aujourd'hui dans le Vestiaire des enfants (`VDE`) ; si plusieurs modules familiaux en ont besoin, une tâche du noyau « profils d'enfants partagés » sera ouverte à la première bascule.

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

## Jalon d'idées 3 — Organisation de la maison (`0/4`)
*Modules pratiques du quotidien, certains liés au planning de garde alternée.*

- ☐ **ID-08 Jouets** (`jouets`) — inventaire : prix, neuf ou d'occasion, occasion de la réception (Noël, anniversaire…), offert par (papa, mamie…), enfant rattaché, catégorie (jeux de société, briques…), date d'acquisition, date et cause de sortie (cassé, perdu, désintérêt) ; galerie, recherche, statistiques. — *Dépend de : CORE (photos, champs personnalisés), VDE (enfants)*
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

- ☐ **ID-35 — Gestion des utilisateurs, profils et droits d'accès (RBAC)** — Permettre à une même installation Blobora Portal de proposer une expérience adaptée à chaque membre, par exemple des espaces et applications différents pour les parents et les enfants, tout en appliquant des autorisations réelles et centralisées.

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

