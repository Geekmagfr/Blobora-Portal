# Référentiel commun des enfants : contrat du noyau et module Famille

État : **décisions d'Eric du 11/12/2026 intégrées (§2) ; validée par Eric le 11/12/2026 (CORE-64, PR #156)**. Composants : **noyau** (contrat) et nouveau module **Famille** (`famille`, préfixe `FAM`, qui fournit le référentiel). ADR : **0056 « Référentiel des enfants fourni par un module, derrière un contrat du noyau »**. Le comportement du module Famille est décrit dans `modules/famille/SPECIFICATION.md`.

---

## 1. Constats

- Le **Vestiaire des enfants** tient sa propre liste d'enfants (prénom, date de naissance, foyers liés) dans ses tables ; aucun autre module ne peut la lire (ADR 0048).
- Le **Coffre à jouets** (JOU-01) a besoin des mêmes enfants ; d'autres idées familiales aussi (ID-01 citations, ID-09 Mission Départ, ID-12 corvées, ID-13 argent de poche, ID-15 capsule temporelle).
- Le **noyau est neutre** (ADR 0039) : il ne peut pas porter lui-même une notion d'« enfant », propre à l'usage familial.
- Le noyau sait déjà publier un **contrat** qu'un module remplace (`EncaissementsInterface`, `AdhesionsInterface`, ADR 0031) et laisser les modules déclarer ce qu'ils rattachent à une donnée commune (`LiensTiersInterface`).

## 2. Décisions d'Eric (11/12/2026)

| Sujet | Décision |
|---|---|
| Emplacement | **Module « Famille »** qui tient les enfants et leurs écrans ; le noyau ne définit qu'un **contrat** avec une implémentation neutre (aucun enfant) |
| Gestion | **Les parents gèrent leurs enfants** (ceux rattachés à leur compte) ; le gestionnaire gère tous les enfants |
| Rattachement | Un enfant est rattaché à **0 à n comptes** du portail (parents, beaux-parents) |
| Données | Prénom, **date de naissance** (facultative), **couleur**, **photo**, **compte de l'enfant** (facultatif) |

## 3. Contrat du noyau

### 3.1. Fournir les enfants : `EnfantsInterface`

Interface du noyau (`src/Core/Domain/Enfant/`), enregistrée dans le conteneur. L'implémentation par défaut du noyau, `AucunReferentielEnfants`, n'a aucun enfant ; le module Famille la remplace dans `services()`, comme la Caisse remplace `EncaissementsInterface`. Le nom technique « enfant » ne figure que dans le code et les contrats, jamais dans un écran du noyau (même règle que `AdhesionsInterface`).

| Méthode | Rôle |
|---|---|
| `disponible(): bool` | un module fournit-il le référentiel ? (faux avec l'implémentation neutre) |
| `visibles(Utilisateur $compte, bool $archives = false): list<Enfant>` | enfants que ce compte peut voir (§3.3), triés par ordre puis prénom ; actifs seulement par défaut |
| `enfant(Utilisateur $compte, int $id): ?Enfant` | un enfant par son identifiant, actif ou archivé, **s'il est visible de ce compte** (règle du §3.3) ; `null` s'il n'existe pas, est à la corbeille ou n'est pas visible. Le compte demandeur est celui de la requête (contexte de session), passé explicitement par le module : le contrat ne le devine jamais |
| `peutVoir(Utilisateur $compte, int $id): bool` | même règle que `visibles` |
| `estRattache(int $id, int $utilisateurId): bool` | le compte est-il rattaché à cet enfant ? |
| `enfantDuCompte(int $utilisateurId): ?int` | enfant dont ce compte est le compte personnel (§3.2) |
| `adresseGestion(): ?string` | page où l'on gère les enfants (pour le lien « Gérer les enfants » d'un module) ; `null` sans référentiel |

**Valeur `Enfant`** (lecture seule) : identifiant, prénom, date de naissance (`?DateTimeImmutable`), couleur (code hexadécimal de la palette), actif, démonstration, adresse de la photo (`?string`, miniature servie par le module fournisseur aux seuls comptes qui voient l'enfant, FAM-01), identifiants des comptes rattachés, identifiant du compte de l'enfant. Méthode `age(DateTimeImmutable $le): ?array` : clé de traduction du noyau (`core.dates.age.ans|mois|jours`) et nombre, rendus « 8 mois », « 2 ans » (règle du domaine reprise du Vestiaire ; le domaine ne renvoie pas de texte, FAM-01).

Le contrat **ne permet pas d'écrire** : créer, modifier, archiver ou rattacher un enfant se fait dans les écrans du module Famille.

### 3.2. Comptes rattachés et compte de l'enfant

- **Comptes rattachés** (0 à n) : les adultes qui s'occupent de l'enfant. Servent aux droits (§3.3) et aux filtres « mes enfants » des modules.
- **Compte de l'enfant** (0 ou 1) : le compte que l'enfant utilise lui-même, souvent Lecteur. Un module peut s'en servir pour lui montrer « ses » affaires. Un compte est le compte personnel d'un seul enfant au plus.

### 3.3. Qui voit quel enfant

Règle appliquée par le fournisseur et vérifiée côté serveur :

1. un compte qui a la permission de gestion du référentiel (Gestionnaire et plus, `famille.gerer`) voit **tous** les enfants ;
2. sinon, un compte voit les enfants **auxquels il est rattaché** et l'enfant dont il est le **compte personnel** ;
3. personne d'autre ; un visiteur non connecté, jamais.

Un module applique ensuite ses propres permissions à ses propres données : le contrat dit qui est l'enfant, pas ce qu'un compte peut faire de ses jouets ou de ses vêtements.

### 3.4. Ce que les modules rattachent à un enfant : `LiensEnfantsInterface`

Sur le modèle de `LiensTiersInterface`, un module qui référence des enfants déclare, par une nouvelle méthode `liensEnfants()` de `ModuleInterface` (valeur neutre dans `ModuleAbstrait` : aucun changement pour les modules existants, contrat de module inchangé) :

| Méthode | Rôle |
|---|---|
| `liens(int $enfantId): list<…>` | ce que la fiche de l'enfant montre (« 42 jouets dans son coffre », « 18 vêtements »), avec liens |
| `utilisations(int $enfantId): list<string>` | utilisations qui **empêchent la suppression définitive** de l'enfant (coffre actif, vêtements…), clés de traduction |

Le module Famille interroge toutes ces déclarations, sans jamais lire les tables des autres modules.

### 3.5. Événements diffusés

Le module Famille diffuse (ADR 0024) : `famille.enfant.archive`, `famille.enfant.reactive`, `famille.enfant.supprime` (suppression définitive), avec l'identifiant seul. Un module y réagit s'il le souhaite (par exemple ne plus proposer le coffre d'un enfant archivé).

### 3.6. Références depuis les modules

- Un module garde l'**identifiant** de l'enfant, **sans clé étrangère** vers les tables du module Famille (ADR 0048 : pas de lien entre les tables de deux modules). Il revérifie l'enfant par `enfant($compte, $id)`, avec le compte qui fait la demande, avant toute écriture qui le désigne : un enfant non visible de ce compte est refusé comme absent.
- Un enfant **archivé** reste lisible par `enfant()` pour les comptes qui le voient : les données des modules qui le citent restent cohérentes. Pour un compte qui ne voit pas l'enfant, le module affiche ses propres données (par exemple le nom du coffre) sans rien demander au contrat. Il n'est plus proposé dans les choix.
- Un enfant **supprimé définitivement** n'est possible que si `utilisations()` est vide pour tous les modules actifs ; un module désactivé qui en garde la trace affiche « Enfant supprimé » (comme un tiers anonymisé).

### 3.7. Sans module Famille

`disponible()` est faux. Un module qui a besoin d'enfants (Coffre à jouets) l'indique dans ses écrans (« Activez le module Famille pour gérer les enfants ») ; il ne déclare pas de dépendance dans `module.json` (ADR 0048, cas 1). Le Vestiaire des enfants garde ses propres enfants jusqu'à VDE-03.

## 4. Sécurité

- Le contrat ne renvoie que des enfants visibles du compte qui demande ; un identifiant inconnu ou non visible est traité comme absent (pas de différence observable entre « n'existe pas » et « pas le droit »).
- Date de naissance et photo : jamais publiques, jamais dans une API publique ni dans la consultation publique d'un module.
- Journal : l'enfant est désigné par son identifiant (`E-12`), jamais par son prénom (ADR 0016).

## 5. Découpage

| Tâche | Contenu |
|---|---|
| **CORE-64** | Cette spécification, `modules/famille/SPECIFICATION.md` et l'ADR 0056 (documentation) |
| **FAM-01** | Module Famille 1.0.0 **et** contrat du noyau (`EnfantsInterface`, `AucunReferentielEnfants`, `LiensEnfantsInterface`, `liensEnfants()`), tests, aide — touche aussi CORE (version du noyau) |
| **JOU-02** | Coffre à jouets : utilise le contrat — *Dépend de : FAM-01* |
| **VDE-03** | Vestiaire : enfants et foyers repris dans le module Famille, sans perte de données — *Dépend de : FAM-01* |

## 6. Critères d'acceptation (FAM-01, partie noyau)

- [ ] Sans module Famille, `disponible()` est faux et `visibles()` vide ; aucun module existant ne change de comportement.
- [ ] Un module existant qui ne déclare pas `liensEnfants()` reste compatible (valeur neutre de `ModuleAbstrait`).
- [ ] Un parent ne voit, par le contrat, que les enfants auxquels il est rattaché et son propre enfant ; un gestionnaire les voit tous ; un enfant d'un autre foyer est « absent », y compris par `enfant($compte, $id)` avec son identifiant.
- [ ] La suppression définitive d'un enfant est refusée tant qu'un module actif déclare une utilisation.
- [ ] Le noyau ne contient aucun texte d'écran parlant d'enfant.
