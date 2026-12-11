# Gestion des modules — page Modules façon « Extensions » de Paheko

État : **validée par Eric le 28/11/2026** (maquettes, icônes et ADR 0036 à 0038 acceptés) (maquettes à produire en phase 40). Versions visées : **1.11.0 à 1.17.0**. Remplace la ligne « Refonte profonde de la gestion des modules » du jalon 10 de `ROADMAP.md` et le place **avant** le jalon 9, dont il pose les fondations (manifeste, versions par module, catalogue).

Dépend de la refonte des Paramètres généraux (phase 39, `docs/specifications/parametres-generaux.md`), qui crée la sous-page `/admin/parametres/modules` en reprenant le formulaire actuel tel quel : ce document en décrit la refonte profonde.

---

## 1. Constats (1.9.2)

- Un module est décrit uniquement par du PHP (`Module.php`) : `id`, `libelle`, `version`, `dependances` et une trentaine de méthodes de déclaration. Il n'existe ni description, ni auteur, ni licence, ni icône de module, ni lien de documentation.
- Pour lire la version ou les dépendances d'un module, il faut charger son code. C'est impossible pour un module qui n'est pas encore installé (catalogue, mise à jour).
- L'icône de chaque module est un **émoji recopié 3 à 4 fois** (espace, menu d'administration, actions rapides, `_composant.md` de l'aide). Le rendu dépend du système et le contraste n'est pas maîtrisé, comme pour le bouton « Ajouter » corrigé en phase 38.
- L'activation se fait par des cases à cocher (`parametres.modules_actifs`). `ModuleRegistry::activer()` ordonne déjà les dépendances, mais l'écran ne montre ni ce qu'un module apporte, ni ce que sa désactivation retire.
- La page de réglages d'un module suit la convention de route `<id>.reglages`, présente pour la Caisse, les Adhérents et la Messagerie. **Le Stock n'a pas de page de réglages unique** : ses listes, champs et lieux sont dispersés.
- Tous les modules sont livrés dans la même archive que le noyau, et seuls des modules officiels existent.

## 2. Décisions

| Sujet | Décision | Date |
|---|---|---|
| Présentation | Une carte par module sur le modèle de Paheko (grande icône, nom, rôle, auteur avec lien, accès, boutons), **avec la charte graphique du portail** | 28/11 (demande d'Eric) |
| Bouton « Modifier le code » | **Renommé « Personnaliser »** : il mène aux gabarits modifiables du module dans un langage sûr (jalon 9, à la manière de Brindille). Jamais d'édition de PHP depuis le web. Bouton réservé, masqué tant que l'éditeur de gabarits n'existe pas | 28/11 |
| Mises à jour | Ce jalon apporte la **détection** des nouvelles versions (badge, nouveautés, onglet Mises à jour). **L'installation**, unitaire ou par lot, vient avec le jalon 9 (signature, sauvegarde, retour arrière) | 28/11 |
| Modules d'autres auteurs | **Ouverts aux tiers** : auteur affiché, niveau de confiance visible, modules tiers rangés hors du code du noyau, clés de signature par auteur | 28/11 |
| Documentation d'un module inactif | La **présentation** du module (sa page d'accueil d'aide) reste lisible par l'administrateur même module inactif, pour décider de l'activer | 28/11 |
| Actions par lot | Activer / Désactiver par lot dans ce jalon ; Mettre à jour par lot au jalon 9 | 28/11 |
| Auteur des modules officiels | **Eric Fourchon**, lien vers https://geekmag.fr | 28/11 |
| Icônes | **Dessinées pour le projet, en couleurs**, sur une pastille de fond du thème ; les dessins des maquettes sont **retenus tels quels** (source : `docs/maquettes/modules/source/`) | 28/11 |
| Désactiver un module dont d'autres dépendent | **Désactivation en cascade après confirmation** : les modules dépendants sont listés puis désactivés avec lui ; les données restent | 28/11 |
| Hébergement du catalogue | **Mixte** : publié sur GitHub Releases par la CI, servi d'abord par `https://blobora.geekmag.fr/catalogue.json`, GitHub en secours ; signé sur le poste du mainteneur | 28/11 |
| Ordre des jalons | Jalon 10 (ce document) **avant** le jalon 9 | proposé |

---

## 3. Le manifeste `module.json`

Toutes les métadonnées descriptives d'un module quittent le PHP pour un **fichier déclaratif** à la racine du module. Il se lit **sans exécuter le code du module**, ce qui en fait la base de la page Modules, du catalogue et de la vérification des signatures.

### 3.1. Champs

| Champ | Obligatoire | Exemple | Règle |
|---|---|---|---|
| `id` | oui | `stock` | `^[a-z][a-z0-9_]{1,29}$`, identique au préfixe des tables et des permissions |
| `version` | oui | `1.5.0` | SemVer ; **seule source** de la version (`version()` la lit) |
| `nom` | oui | `stock.module.nom` | clé de traduction (ou texte pour un module tiers sans traduction) |
| `description` | oui | `stock.module.description` | une phrase : le rôle du module (carte) |
| `description_longue` | non | clé ou Markdown court | panneau Détails |
| `icone` | oui | `icone.svg` | SVG du dossier du module, carré, en couleurs, sans script (voir §3.3) |
| `auteur` | oui | `{ "nom": "Eric Fourchon", "url": "https://geekmag.fr" }` | lien affiché « Par … » ; modules officiels : Eric Fourchon → geekmag.fr (décision du 28/11) |
| `licence` | oui | `AGPL-3.0-or-later` | identifiant SPDX |
| `noyau` | oui | `>=1.11 <2` | versions du noyau compatibles |
| `contrat` | oui | `1` | version du contrat de module (§3.4) |
| `dependances` | non | `{ "caisse": ">=1.1" }` | autres modules requis ; remplace `dependances()` |
| `desactivable` | non | `true` | `false` réservé aux modules officiels indispensables (aucun aujourd'hui) |
| `aide` | non | `stock` | composant d'aide (par défaut : `id`) |
| `liens` | non | `{ "site": "…", "depot": "…", "signaler": "…", "documentation": "…" }` | panneau Détails ; `documentation` sert de repli si le module n'a pas d'aide embarquée |
| `catalogue` | non | liste d'URL | catalogues où chercher les nouvelles versions, essayés dans l'ordre (§8) ; par défaut, catalogue officiel |
| `services_externes` | non | `["Paheko"]`, `["Nextcloud Talk"]` | panneau Détails (transparence, RGPD) |
| `composants` | non | `[{"nom": "OpenSSH", "licence": "BSD", "url": "https://www.openssh.com", "usage": "Dépôt du catalogue"}]` | logiciels tiers hors Composer, crédités dans À propos (ajouté en 1.27, phase 65) ; `noyau.json` a le même champ |
| `vocabulaire` | non | `{ "contributeur": { "singulier": "bénévole", "pluriel": "bénévoles", "un": "un bénévole" } }` | mots du noyau que le module propose de remplacer quand il est actif (phase 45, SPECIFICATION.md §17 bis) |
| `qualites_tiers` | non | `{ "emprunteur": { "libelle": "Emprunteur" } }` | qualités des tiers que le module apporte, proposées seulement quand il est actif (CORE-62, ADR 0055, SPECIFICATION.md §8) ; exige `noyau` ≥ 1.33 |
| `espace_de_noms` | tiers seulement | `Rustine\\Parrainage\\` | racine PSR-4 du module tiers (§4.2) |

Exemple :

```json
{
  "id": "stock",
  "version": "1.5.0",
  "nom": "stock.module.nom",
  "description": "stock.module.description",
  "icone": "icone.svg",
  "auteur": { "nom": "Eric Fourchon", "url": "https://geekmag.fr" },
  "licence": "AGPL-3.0-or-later",
  "noyau": ">=1.11 <2",
  "contrat": 1,
  "dependances": {},
  "liens": { "depot": "https://github.com/Geekmagfr/Blobora-Portal", "signaler": "https://github.com/Geekmagfr/Blobora-Portal/issues" }
}
```

### 3.2. Règles

- `ModuleAbstrait` lit le manifeste : `id()`, `version()`, `dependances()` et `libelle()` ne sont plus écrits à la main. Une incohérence entre le manifeste et le code est une erreur de `modules:verifier` (§11).
- Le noyau a son propre manifeste (`src/Core/noyau.json`) avec les mêmes champs utiles (version, auteur, licence, liens, catalogue). `Kernel::VERSION` le lit.
- Lecture par un lecteur JSON strict (`json_decode` avec `JSON_THROW_ON_ERROR`), puis validation de chaque champ. Un manifeste invalide rend le module **indisponible**, et la page Modules l'affiche avec son erreur, jamais une page blanche. Aucune dépendance ajoutée.
- Les manifestes sont mis en cache dans `var/cache/modules.php`. Le cache est invalidé quand un fichier `module.json` change (date et taille).

### 3.3. Icône unique

- Un **SVG par module, dessiné pour le projet** (décision du 28/11), **en couleurs**, lisible à 24 px comme à 72 px. Les dessins partagent une grille et une palette communes (variables de la charte, épaisseur de trait identique) pour former une famille.
- Il est posé sur une **pastille de fond** fournie par le thème, ce qui garantit le contraste (RGAA, 3:1 minimum pour un élément graphique) en thème clair comme en thème sombre, sans dessiner deux versions. Une variante `icone-sombre.svg` reste possible si un dessin ne passe pas.
- Petite taille (barre du bas, menu, 24 px) : la même icône, sans détails fins. `modules:verifier` contrôle qu'aucun trait n'est plus fin que 1,5 px à 24 px.
- Il remplace les émojis dans **tous** les usages : espace, barre du bas, menu d'administration, actions rapides, carte d'aide. `espace()['icone']` et les autres déclarations perdent leur clé `icone` au profit d'une fonction Twig `icone_module(id, taille)`.
- Le SVG est servi **inline après assainissement** : seules les balises `svg`, `g`, `path`, `circle`, `rect`, `ellipse`, `line`, `polyline`, `polygon`, `linearGradient`, `radialGradient`, `stop`, `defs` et `title` sont autorisées ; les couleurs passent par les attributs `fill`, `stroke` et `stop-color` ; aucun attribut `on*`, `href` externe ni `style`. Cela reste compatible avec la CSP stricte et neutralise un SVG piégé d'un module tiers.

### 3.4. Contrat de module

- `contrat: 1` désigne `ModuleInterface` tel qu'au 1.11.0. Le noyau annonce les contrats qu'il accepte (au départ : `[1]`).
- **Tout module étend `ModuleAbstrait`** (vérifié par `modules:verifier`). Ajouter une méthode à `ModuleInterface` reste alors compatible : `ModuleAbstrait` fournit la valeur neutre. Seule une rupture réelle fait passer à `contrat: 2`.
- Ces règles sont rédigées pour les auteurs tiers dans un guide `docs/DEVELOPPER_UN_MODULE.md`.

---

## 4. Modules officiels et modules tiers

### 4.1. Niveaux de confiance

Un module PHP s'exécute **avec tous les droits du portail** (même base, mêmes fichiers). PHP n'offre pas de bac à sable, donc la confiance accordée à un module est une décision de l'administrateur, et l'écran doit la rendre visible.

| Niveau | Condition | Pastille sur la carte |
|---|---|---|
| **Officiel** | livré dans `src/Modules/`, signé par la clé du projet | « Officiel » |
| **Tiers vérifié** | dans `extensions/`, signature valide d'une clé d'auteur **approuvée par l'administrateur** | « Par <auteur> » + « Vérifié » |
| **Tiers non signé** | dans `extensions/`, sans signature ou signé par une clé non approuvée | « Non vérifié » (avertissement) |

Règles :

- Activer un module **tiers** demande une **réauthentification** et une case à cocher : « Je comprends que ce module aura accès à toutes les données du portail ». L'acceptation est journalisée.
- Les clés d'auteur approuvées sont gérées dans Paramètres → Modules → Auteurs de confiance (ajout d'une clé publique Ed25519, empreinte affichée, retrait). Approuver une clé est journalisé.
- La vérification de signature et l'installation par téléversement d'archive relèvent du jalon 9. Dans ce jalon, un module tiers arrive par dépôt de fichiers (FTP, Git) dans `extensions/`. Il apparaît alors **inactif**, avec son niveau de confiance.
- Une option de configuration (`'modules' => ['tiers' => false]` dans `var/config.php`, phase 43) refuse tout module de `extensions/` : ils restent affichés, jamais chargés (pour les hébergeurs prudents).
- **Réalisé en phase 43** : l'acceptation vaut pour une version (une nouvelle version demande une nouvelle acceptation) ; « Vérifié » repose sur `signature.json` (empreintes de tous les fichiers, signées par `bin/catalogue signer-module`).

### 4.2. Emplacement et chargement des modules tiers

- Les modules tiers vivent dans **`extensions/<id>/`**, à la racine, hors de `src/`. Une mise à jour du noyau (remplacement de `src/`) ne les efface donc jamais. Les fichiers `.htaccess` fournis interdisent l'accès web à `extensions/`, comme pour `src/`.
- Pas de Composer sur l'hébergement cible : le noyau enregistre un **chargeur PSR-4 minimal** pour chaque module tiers actif, à partir de `espace_de_noms` → `extensions/<id>/src/`. Un module tiers ne peut pas apporter de dépendance Composer dans ce jalon (à reconsidérer au jalon 9).
- Ses migrations, gabarits, traductions et aide sont rangés dans son propre dossier (`extensions/<id>/migrations`, `templates`, `translations`, `Aide`). La copie de ses ressources publiques vers `public/assets/modules/<id>/` est **reportée au jalon 9**, avec l'installation d'archives.
- **Identifiants réservés** : les identifiants des modules officiels existants et annoncés (`stock`, `caisse`, `adherents`, `messagerie`, `aide`, `dons`, `vestiaire_enfants`, `core`) sont refusés pour un module tiers, ce qui évite les collisions de tables et de permissions. La liste vit dans le noyau et le catalogue officiel peut l'étendre.

---

## 5. Écran Paramètres → Modules (`/admin/parametres/modules`)

Accès : administrateur (permission **`core.modules.gerer`**, nouvelle). Le formulaire repris en phase 39 est remplacé.

### 5.1. Structure de la page

1. **En-tête du noyau** : carte compacte non désactivable, « Portail 1.11.0 — à jour » ou « 1.12.0 disponible », avec un lien vers les nouveautés. La page À propos renvoie ici.
2. **Onglets** : Tous · Actifs · Inactifs · Mises à jour (n) · Auteurs de confiance. Ce sont des liens (les filtres marchent sans JavaScript) avec un compteur.
3. **Barre d'actions par lot** (§7.4) au-dessus de la liste.
4. **Liste de cartes**, une par module, triées : actifs d'abord, puis inactifs, puis indisponibles ; ordre alphabétique à l'intérieur de chaque groupe.

### 5.2. La carte

```
┌──────────────────────────────────────────────────────────────────────────┐
│ ☐  ┌──────┐  Gestion du stock                     Officiel · Actif       │
│    │ icône│  Vélos, accessoires et pièces : enregistrer, prêter,         │
│    │ 72px │  réparer, inventorier, vendre.                               │
│    └──────┘  Par Eric Fourchon ↗ · Version 1.5.0 · Accès : Bénévoles     │
│              et plus · Public                                            │
│                                                                          │
│   [› Ouvrir] [⚙ Configurer] [? Documentation] [✎ Personnaliser]          │
│                                           [≡ Détails]  [⊘ Désactiver]    │
└──────────────────────────────────────────────────────────────────────────┘
```

- Couleurs, rayons, typographie et boutons sont ceux du portail (variables CSS du thème, composants `bouton` existants). Chaque bouton a une icône **et** un libellé ; les cibles tactiles font au moins 44 px.
- **Bureau** : icône à gauche, actions principales en ligne, Détails et Activer/Désactiver à droite (disposition de Paheko).
- **Téléphone** : la carte passe en colonne (icône 48 px et nom sur une ligne, puis description, puis méta-données, puis les boutons en grille de deux colonnes) ; la case de sélection reste à gauche du nom.
- Un module inactif a sa carte atténuée (sans descendre sous le contraste RGAA) et seuls Documentation, Détails et Activer y sont visibles.

### 5.3. Badges d'état

| Badge | Quand |
|---|---|
| Actif / Inactif | état dans la table `modules` |
| Officiel / Vérifié / Non vérifié | §4.1 |
| **Mise à jour disponible : x.y.z** | le catalogue annonce une version plus récente et compatible (§8) |
| **Personnalisé** | au moins un gabarit du module est modifié (jalon 9) |
| **Indisponible** | manifeste invalide, noyau incompatible, contrat non pris en charge : la raison est affichée et Activer est désactivé |
| **Dépendance manquante** | un module requis est absent ou trop ancien : son nom est affiché, avec un lien vers sa carte |

### 5.4. Ligne « Accès » (calculée, jamais déclarée)

| Mention | Calcul |
|---|---|
| « Lecteurs et plus », « Bénévoles et plus », « Gestionnaires », « Administrateurs » | le plus petit rôle de `matrice()` qui reçoit au moins une permission du module |
| « Administration seulement » | `espace()` vaut `null` |
| « Public » | `publications()` non vide (pages publiques, API, shortcode) |
| « Application externe » | `espace()['externe']` vrai (Talk) |

Plusieurs mentions se cumulent. Une icône rappelle chaque mention et son libellé est lu par les lecteurs d'écran.

### 5.5. Boutons

| Bouton | Visible si | Mène à |
|---|---|---|
| **Ouvrir** | module actif, avec un espace, et l'administrateur a accès à sa page d'arrivée | la page d'arrivée de l'espace (déjà calculée par `ModuleRegistry::espaces()`) ; pour un espace externe, l'application externe |
| **Configurer** | module actif, et route `<id>.reglages` déclarée ou entrée de menu en administration | la page de réglages du module ; à défaut de `<id>.reglages`, sa première page déclarée en administration. **Réalisé en phase 42** : pour le Stock, c'est la page **Référentiels du stock**, qui regroupe déjà familles, catégories, lieux et listes ; aucune page nouvelle n'a été nécessaire |
| **Documentation** | le module a une aide embarquée (`dossierAide()`) **et** le module Aide est actif ; sinon `liens.documentation` s'il existe ; sinon masqué | la page d'accueil de l'aide du module (`aide_url(<aide>)`). **Module inactif** : seule la page de présentation (`_composant.md` + l'article `presentation.md` s'il existe) reste lisible par un administrateur (exception au registre d'aide, §5.6) |
| *Version* | toujours | texte « Version 1.5.0 » à côté de Documentation ; en cas de mise à jour, la version disponible s'affiche en badge |
| **Personnaliser** | module actif, au moins un gabarit personnalisable déclaré, **et** éditeur de gabarits livré (jalon 9) | la liste des gabarits du module (état d'origine ou modifié, Remettre à l'origine). Réservé : non affiché dans ce jalon |
| **Détails** | toujours | panneau Détails (§6) |
| **Activer / Désactiver** | `desactivable` vrai (Activer toujours possible si le module est disponible) | §7 |

### 5.6. Exception au registre d'aide

`RegistreAide` gagne une seule règle : un contenu marqué `presentation: true` dans `_composant.md` (ou l'article `presentation.md`) est visible par un administrateur **même si son composant est inactif**, uniquement depuis la page Modules (paramètre `?depuis=modules` contrôlé côté serveur). Il n'apparaît ni dans le centre d'aide, ni dans la recherche, ni dans la FAQ. Le principe « aucune aide d'un module décoché » reste vrai pour les autres utilisateurs.

---

## 6. Panneau Détails

Ouvert par htmx dans un `dialog` (plein écran sur téléphone), et page simple `/admin/parametres/modules/<id>` sans JavaScript (URL partageable). Il est organisé en sections repliables :

1. **Présentation** : description longue, auteur et liens (site, dépôt, signaler un problème), licence, niveau de confiance et empreinte de la clé de signature.
2. **Version** : version installée, date d'installation et d'activation (et par qui), version disponible avec ses nouveautés (lues dans `nouveautes.md` de l'aide du module, ou dans le catalogue).
3. **Dépendances** : modules requis avec leur état ✓ ou ✗ et la contrainte de version ; modules actifs qui dépendent de celui-ci.
4. **Ce que le module ajoute** : espace et entrées de menu, tuiles et « À faire » de l'accueil, actions rapides, tâches planifiées (avec leur dernière exécution), événements émis, contenus publics (pages, API, shortcodes WordPress), commandes `bin/console`.
5. **Droits** : permissions déclarées, en tableau par rôle (lecture de `matrice()`).
6. **Données** : préfixe des tables, migrations appliquées et en attente, présence de données de démonstration, cibles de corbeille et de champs personnalisés.
7. **Confidentialité** : services externes contactés (`services_externes`) et renvoi vers la section du module dans `PRIVACY.md`.

Tout est **lu dans les déclarations existantes** (`Module.php`, manifeste, table `migrations`, `taches_executions`). Aucune information n'est saisie deux fois.

---

### 6.1. Notes de version d'un module (phase 44)

Chaque module vit sa propre vie, indépendamment du noyau et des autres modules. Il tient donc son **journal simplifié** dans `versions.json`, à côté de `module.json`. Ce fichier est lisible sans exécuter de code, comme le manifeste.

```json
[
    { "version": "1.8.0", "date": "2026-11-28", "notes": "Notes de version affichées dans le panneau Détails." },
    { "version": "1.7.0", "date": "2026-11-28", "notes": "Présentation du module pour la page Modules." }
]
```

- Entrées de la plus récente à la plus ancienne, versions SemVer distinctes et décroissantes, date `AAAA-MM-JJ`, note d'une ligne (300 caractères au plus).
- Affichage tout en bas du panneau Détails, après Confidentialité, une ligne par version : **Version 1.8.0 (28/11/2026)** — note.
- Obligatoire pour un module officiel : `modules:verifier` exige que la première entrée soit la version du manifeste. Facultatif pour un module tiers.
- Le `CHANGELOG.md` du projet reste le journal technique ; `versions.json` est la note destinée aux administrateurs.

## 7. Activer et désactiver

### 7.1. Activer

- Si des dépendances sont inactives, mais disponibles, l'écran propose de les activer en même temps (liste affichée, confirmation unique). Si elles sont absentes ou incompatibles, l'activation est refusée avec la raison.
- Si le module (ou une dépendance) a des migrations en attente, l'activation mène à l'écran **Mettre à jour** existant (réauthentification, migrations, retour à la page Modules).
- Pour un module tiers : avertissement et réauthentification (§4.1).
- À l'activation, l'aide est recompilée, les ressources publiques sont copiées et le cache des manifestes est invalidé.

### 7.2. Désactiver

Une confirmation liste les **conséquences**, calculées à partir des déclarations :

- les modules actifs qui en dépendent, directement ou non : ils sont **désactivés avec lui** après cette confirmation unique (décision du 28/11). Exemple : « Adhérents dépend de la Caisse. Il sera désactivé aussi. » ;
- les espaces, tuiles, « À faire » et actions rapides qui disparaissent ;
- les tâches planifiées arrêtées ;
- les contenus publics retirés (pages, API, FAQ publique, shortcode WordPress qui affichera une liste vide) ;
- les événements qui ne seront plus émis (messages Talk, écritures Paheko) ;
- la phrase **« Vos données sont conservées. Réactiver le module les retrouve telles quelles. »**

La suppression des données d'un module est hors périmètre.

### 7.3. Traçabilité

Chaque activation, désactivation, approbation de clé d'auteur et acceptation d'un module tiers produit une ligne de journal (`core.journal.types.module_active`, `module_desactive`, `module_tiers_accepte`, `auteur_approuve`), dans la même transaction que le changement d'état.

### 7.4. Actions par lot

- *(Phase 43.)* Une case de sélection par carte et une case « Tout sélectionner ». La barre propose **Activer** et **Désactiver** (puis **Mettre à jour** au jalon 9).
- Le lot est validé d'un bloc : l'ordre suit les dépendances (`ModuleRegistry::activer()`), et une seule confirmation réunit les conséquences de tous les modules. Pour un lot qui contient un module tiers, la réauthentification est demandée une seule fois.
- Le résultat est affiché module par module (activé, refusé avec sa raison). **Réalisé en phase 43** : un message de synthèse ; les modules tiers pas encore acceptés sont **écartés du lot** et s'acceptent un par un (une acceptation demande le mot de passe et ne charge le module qu'à la requête suivante).
- Le tout est un simple formulaire `POST` avec jeton CSRF et fonctionne sans JavaScript.

---

## 8. Détection des nouvelles versions (sans installation)

- **Catalogue** : un fichier JSON qui liste pour le noyau et chaque module officiel : dernière version, contraintes `noyau`, date, résumé des nouveautés, URL de l'archive (utilisée au jalon 9). Il porte aussi `publie_le`, `expire_le` (30 jours plus tard) et un numéro de séquence croissant. Un module tiers peut déclarer son propre catalogue (`catalogue` dans le manifeste).
- **Hébergement mixte** (décision du 28/11) : `noyau.json` contient une **liste d'URL** essayées dans l'ordre. La première est **`https://blobora.geekmag.fr/catalogue.json`** (décision du 28/11 ; sous-domaine dédié, fichier statique servi par le VPS du mainteneur, DNS et certificat HTTPS à créer avant la phase 45), contrôlée par le mainteneur et hébergée en Europe. La seconde est l'URL de téléchargement direct de GitHub Releases (`…/releases/latest/download/catalogue.json`), **jamais l'API** de GitHub, limitée en requêtes par adresse IP, ce qui pose problème sur un hébergement mutualisé. Une mise à jour du noyau peut changer cette liste.
- **Publication** : la CI produit `catalogue.json` uniquement pour un tag stable `vX.Y.Z` et le joint à la version GitHub. Le mainteneur le **signe sur son poste** (la clé privée ne va jamais sur GitHub) puis dépose le fichier de signature sur la version et sur le domaine. Un script `bin/publier-catalogue` documente ces étapes.
- **Signature** : chaque catalogue est accompagné d'une signature **Ed25519** vérifiée avec l'extension `sodium` de PHP (native, aucune dépendance ajoutée) et la clé publique du projet livrée dans `noyau.json`, ou la clé d'auteur approuvée pour un catalogue tiers. Un catalogue non signé ou mal signé est ignoré et signalé dans Maintenance.
- **Anti-rejeu** : un catalogue expiré, ou dont le numéro de séquence est inférieur au dernier accepté, est refusé. Cela empêche de resservir un ancien catalogue signé pour masquer une mise à jour de sécurité.
- **Réseau** : client HTTP natif (`curl` ou flux PHP), redirections suivies (3 au plus, HTTPS seulement), délai de 10 s par URL, taille bornée (256 Ko). Si aucune URL ne répond, rien n'est bloqué : Maintenance indique « vérification des versions impossible depuis cet hébergement ».
- **Tâche planifiée** `core.modules.versions` (planificateur existant), **une fois par jour**, jamais pendant une requête utilisateur. Délai de 10 s, résultat mémorisé dans la table `modules` (`version_disponible`, `verifie_le`).
- **Désactivable** par la configuration (`MISES_A_JOUR_VERIFIER = false`), parce que la requête révèle l'adresse du serveur. Dans ce cas, l'onglet Mises à jour l'indique.
- **Affichage** : badge sur la carte, compteur sur l'onglet Mises à jour, ligne dans l'en-tête du noyau, et un « À faire » pour l'administrateur sur l'accueil (« 2 mises à jour disponibles »). Le bouton **Mettre à jour** n'existe pas encore. La carte montre « Mise à jour possible en remplaçant les fichiers » avec un lien vers `INSTALLATION.md`, jusqu'au jalon 9.
- Une version disponible mais **incompatible** avec le noyau installé est signalée comme telle (« nécessite le portail 1.18 »).
- **Réalisé en phase 47**, avec ces précisions :
  - le résultat est un cache non journalisé (tables `catalogue_sources` et `catalogue_versions`, en plus de `modules.version_disponible`) ;
  - la tâche n'est jamais lancée par le secours « à la connexion » (`TacheReseauInterface`), seulement par le cron, l'adresse secrète ou « Lancer maintenant » dans Maintenance ;
  - `bin/publier-catalogue` est devenu la sous-commande `php bin/catalogue generer` (même outil que la signature) ; la CI joint le catalogue non signé à chaque version ;
  - la configuration accepte `'mises_a_jour' => ['verifier' => false, 'catalogue' => [...], 'cle_publique' => '…']`.

---

## 9. Personnaliser (réservé pour le jalon 9)

- Le manifeste et `ModuleInterface` n'évoluent pas dans ce jalon. La spécification des personnalisations (jalon 9) définira comment un module déclare ses gabarits personnalisables (reçus, étiquettes, courriels, textes publics, emplacements prévus dans les fiches), le langage sûr retenu et le stockage des modifications.
- Ce jalon réserve seulement l'emplacement du bouton **Personnaliser** et du badge **Personnalisé** sur la carte.
- Principe acté : on ne modifie jamais le code PHP d'un module depuis l'interface. Une personnalisation survit aux mises à jour et peut être remise à l'état d'origine.

---

## 10. Données

### 10.1. Table `modules` (noyau)

> **Réalisé en phase 41 avec un écart** : la liste des modules actifs **reste** `parametres.modules.actifs` (source unique, retour arrière vers 1.10 sans perte). La colonne `actif` n'existe donc pas, et `active_par` s'appelle `modifie_par`. Voir `DATABASE.md` §14.

| Colonne | Type | Rôle |
|---|---|---|
| `id` | VARCHAR(30) PK | identifiant du module |
| `actif` | TINYINT(1) | état demandé par l'administrateur |
| `origine` | ENUM('officiel','tiers') | emplacement |
| `version_installee` | VARCHAR(20) | dernière version dont les migrations sont passées |
| `installe_le`, `active_le`, `desactive_le` | DATETIME NULL | dates |
| `active_par` | INT NULL → `utilisateurs.id` | auteur du dernier changement |
| `tiers_accepte_le`, `tiers_accepte_par` | NULL | acceptation d'un module tiers (§4.1) |
| `version_disponible`, `verifie_le` | NULL | résultat du catalogue (§8) |
| `version` | INT | verrouillage optimiste |

### 10.2. Table `modules_auteurs_confiance` (noyau)

`id`, `nom`, `cle_publique` (base64, unique), `empreinte`, `approuve_le`, `approuve_par`, `retire_le` NULL.

### 10.3. Reprise

La migration `core/NNNN_modules` crée les tables, reprend `parametres.modules_actifs` (une ligne `actif = 1` par module listé, `origine = 'officiel'`, `version_installee` tirée de la table `migrations` ou de la version courante) puis **conserve** `parametres.modules_actifs` en lecture seule pendant une version, pour permettre un retour arrière. Le noyau lit `modules` en priorité. La suppression de l'ancienne clé est documentée dans `CHANGELOG.md` d'une version ultérieure.

---

## 11. Contrôles automatiques (`bin/console modules:verifier`, lancé par la CI)

- Chaque module de `src/Modules/` et de `extensions/` a un `module.json` valide. Son `id` correspond au dossier et à `Module.php`, et sa version est en SemVer.
- La classe `Module` étend `ModuleAbstrait`, et `contrat` fait partie des contrats acceptés.
- `icone.svg` existe et passe l'assainissement sans perte (aucune balise retirée).
- Les clés de traduction `nom` et `description` existent en `fr`.
- Toute route `<id>.reglages` déclarée existe, et toute dépendance citée est un identifiant connu (officiel ou présent).
- Aucun identifiant tiers réservé.
- Tests fonctionnels :
  - un Lecteur, un Bénévole ou un Gestionnaire reçoit 403 sur toute route de la page Modules ;
  - désactiver Caisse avec Adhérents actif annonce et désactive les deux, puis réactiver Adhérents réactive la Caisse ;
  - un module tiers non accepté n'enregistre ni route ni service.

---

## 12. Mise à niveau des modules existants

| Module | Icône SVG en couleurs (dessinée pour le projet) | Configurer | Documentation | À faire |
|---|---|---|---|---|
| Noyau | maison et feuille (maquettes) | Paramètres généraux | aide `core` | `noyau.json` |
| Stock | vélo | **nouvelle page Réglages du Stock** | aide `stock` | manifeste, page de réglages, `presentation.md` |
| Caisse | billet / caisse | `caisse.reglages` | aide `caisse` | manifeste, `presentation.md` |
| Adhérents | carte de membre | `adherents.reglages` | aide `adherents` | manifeste (dépendance `caisse`), `presentation.md` |
| Messagerie | bulles | `messagerie.reglages` | aide `messagerie` | manifeste (`services_externes: Nextcloud Talk`), `presentation.md` |
| Aide | point d'interrogation | — (paramètres de l'Aide, s'il y en a) | aide `aide` | manifeste |

Les émojis disparaissent de `espace()`, `menu()`, `actionsRapides()` et des `_composant.md` au profit de `icone_module()`. Chaque module passe à la version mineure suivante.

---

## 13. Découpage en phases

| Phase | Branche | Contenu | Critère de sortie | Version |
|---|---|---|---|---|
| 40 | `phase-40-specification-modules` | Ce document validé ; ADR 0036 « Manifeste `module.json` », ADR 0037 « Modules tiers : emplacement, confiance et signatures », ADR 0038 « Personnaliser, jamais modifier le code » ; maquettes bureau et téléphone (`docs/maquettes/modules/`) : liste, carte active et inactive, Détails, confirmation de désactivation, actions par lot | Spécification, ADR et maquettes validées par Eric | doc |
| 41 | `phase-41-manifeste-modules` | `module.json` et `icone.svg` pour les 5 modules, `noyau.json` ; `ModuleAbstrait` lit le manifeste ; `icone_module()` remplace les émojis partout ; table `modules` + reprise ; journal des activations ; `bin/console modules:verifier` dans la CI ; guide `DEVELOPPER_UN_MODULE.md` (première version). **Aucun écran ne change, sauf les icônes** | `modules:verifier` vert ; versions lues dans les manifestes ; retour arrière possible vers 1.10 sans perte de l'état des modules | 1.11.0 |
| 42 | `phase-42-page-modules` | Page Modules : en-tête du noyau, onglets, cartes, badges, accès calculé, Ouvrir / Configurer / Documentation, activer et désactiver un module avec dépendances et conséquences, exception d'aide « présentation », page Réglages du Stock, articles d'aide | Désactiver Caisse avec Adhérents actif → confirmation qui annonce et désactive les deux ; la documentation d'un module inactif est lisible par l'administrateur seulement ; carte lisible sur téléphone (390 px) | 1.12.0 |
| 43 | `phase-43-details-lots-tiers` | Panneau Détails ; actions par lot Activer / Désactiver ; découverte de `extensions/`, chargeur PSR-4, identifiants réservés, niveaux de confiance, Auteurs de confiance, réauthentification et acceptation d'un module tiers, `MODULES_TIERS` ; module tiers d'exemple dans les tests | Un module d'exemple déposé dans `extensions/` apparaît « Non vérifié », ne charge rien tant qu'il n'est pas accepté, puis fonctionne ; lot de 3 modules activé en une confirmation | 1.13.0 |
| 44 | `phase-44-details-notes-de-version` | Ajoutée le 28/11 : indicateur de volet (triangle vers le bas fermé, vers le haut ouvert) sur chaque section du panneau Détails ; **notes de version propres à chaque module** (`versions.json`, §6.1), affichées tout en bas du panneau | Chaque module officiel a son journal, dont la première entrée est sa version ; un volet replié se repère d'un coup d'œil | 1.14.0 |
| 45 | `phase-45-blobora` | Ajoutée le 28/11 : le produit devient **Blobora** (ADR 0039) ; noyau neutre (rôle Contributeur, Nom du portail) ; champ `vocabulaire` du manifeste et Paramètres › Vocabulaire (SPECIFICATION.md §17 bis) ; catalogue servi par `blobora.geekmag.fr` | Sans module associatif, le noyau ne dit ni « bénévole » ni « association » ; Adhérents, Stock et Caisse rétablissent « Bénévole » | 1.15.0 |
| 46 | `phase-46-logo-blobora` | Ajoutée le 28/11 : logo Blobora vectoriel (icône du noyau, favicon et icônes de l'appli par défaut, connexion, installateur, À propos) ; `TRADEMARKS.md` | Le logo reste lisible à 16 px | 1.16.0 |
| 47 | `phase-47-versions-disponibles` | Catalogue officiel signé (publication par GitHub Actions), vérification Ed25519 avec `sodium`, tâche quotidienne, onglet Mises à jour, badges, « À faire » de l'administrateur, catalogues tiers, `MISES_A_JOUR_VERIFIER` | Un catalogue falsifié, expiré ou rejoué est rejeté (tests) ; la seconde URL prend le relais si la première ne répond pas ; une version incompatible est signalée ; aucune requête réseau pendant une requête utilisateur | 1.17.0 |
| → jalon 9 | | Installation des mises à jour (noyau, module, lot), téléversement d'un module signé : `docs/specifications/mises-a-jour.md` (phases 48 à 53) ; éditeur de gabarits et bouton Personnaliser : à spécifier | voir `ROADMAP.md` | |

## 14. Hors périmètre

- L'installation ou la mise à jour depuis l'interface, et le téléversement d'archives (jalon 9, spécifiés dans `docs/specifications/mises-a-jour.md`).
- La suppression des données d'un module (désinstallation complète).
- Les dépendances Composer d'un module tiers.
- Un rôle par module (évolution prévue par ADR 0012, indépendante).
- Une place de marché ou un annuaire public de modules tiers.

## 15. Questions ouvertes

Aucune. Validé par Eric le 28/11/2026 : auteur, icônes (dessins des maquettes retenus), désactivation en cascade, hébergement mixte du catalogue (`blobora.geekmag.fr`), maquettes de `docs/maquettes/modules/` et ADR 0036 à 0038.

À prévoir hors du code avant la phase 47 : entrée DNS `blobora.geekmag.fr`, certificat HTTPS et dossier statique sur le VPS ; paire de clés Ed25519 du projet générée sur le poste du mainteneur.
