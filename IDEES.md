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
