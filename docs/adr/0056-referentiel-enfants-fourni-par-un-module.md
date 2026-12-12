# ADR 0056 — Référentiel des enfants fourni par un module, derrière un contrat du noyau

- **Statut :** accepté (CORE-64, décisions d'Eric du 11/12/2026)
- **Date :** 11 décembre 2026
- **Spécification :** `docs/specifications/referentiel-enfants.md`, `modules/famille/SPECIFICATION.md`

## Contexte

Le Vestiaire des enfants tient sa propre liste d'enfants. Le Coffre à jouets (JOU-01) en a besoin à son tour, et plusieurs idées familiales aussi (ID-01, ID-09, ID-12, ID-13, ID-15). Deux modules ne peuvent pas partager des tables (ADR 0048) : sans référentiel commun, chaque module ferait saisir les mêmes enfants.

Le noyau est neutre (ADR 0039) : une notion d'« enfant » n'y a pas sa place, pas plus que celle d'« association ».

## Options

1. **Chaque module tient ses enfants.** Aucun travail commun ; saisies en double, couleurs et prénoms divergents.
2. **Une entité neutre du noyau** (« personnes suivies », jeton de vocabulaire, écrans d'administration). Pas de module en plus, mais le noyau grossit d'une fonction utile au seul usage familial.
3. **Les tiers du noyau avec une qualité « Enfant ».** Réutilise l'existant, mais les règles des tiers (information obligatoire, anonymisation, accès de tous les contributeurs à tous les tiers) ne conviennent pas aux enfants de la famille.
4. **Un contrat du noyau, fourni par un module « Famille ».** Le noyau définit une interface et une implémentation neutre (aucun enfant), comme `AdhesionsInterface` ou `EncaissementsInterface` (ADR 0031) ; le module Famille la remplace et tient les données et les écrans.

## Décision

Option 4 (choix d'Eric du 11/12/2026).

- **Contrat** `EnfantsInterface` (lecture seule) : disponibilité, enfants visibles d'un compte, enfant par identifiant **pour un compte donné** (la règle de visibilité s'applique à chaque lecture), droits de voir, rattachement, compte personnel de l'enfant, adresse de gestion. Valeur `Enfant` : prénom, date de naissance, couleur, photo, comptes rattachés, compte de l'enfant, actif, démonstration.
- **Implémentation neutre** `AucunReferentielEnfants` : `disponible()` faux, aucun enfant.
- **Visibilité** : le gestionnaire voit tous les enfants ; un compte voit ceux auxquels il est rattaché et celui dont il est le compte personnel ; personne d'autre.
- **Déclarations des modules** `LiensEnfantsInterface` par une nouvelle méthode `liensEnfants()` de `ModuleInterface`, avec une valeur neutre dans `ModuleAbstrait` (contrat de module inchangé) : ce que la fiche de l'enfant montre, et les utilisations qui empêchent sa suppression définitive.
- **Références** : un module garde l'identifiant de l'enfant **sans clé étrangère** vers les tables de Famille et le revérifie par le contrat, avec le compte demandeur, avant d'écrire.
- **Événements diffusés** (ADR 0024) : archivage, réactivation, suppression définitive.
- Aucun module ne déclare de dépendance envers Famille : sans lui, le contrat est vide et le module consommateur l'indique.

## Conséquences

- Nouveau composant **Famille** (`FAM`) ; FAM-01 livre le module et le contrat du noyau ensemble (évolution du noyau).
- Le Coffre à jouets (JOU-02) dépend de FAM-01 ; le Vestiaire reprendra ses enfants et ses foyers dans Famille (VDE-03), par une migration de rétention, sans perte de données.
- Le noyau porte un nom technique « enfant » dans un contrat, jamais dans un écran : même compromis que `AdhesionsInterface`.
- Les références sans clé étrangère demandent aux modules de traiter un enfant absent (supprimé ou module désactivé) comme « Enfant supprimé ».
- L'ordre de chargement des démonstrations doit placer le fournisseur d'un contrat avant ses consommateurs (FAM-01).

## Mise en œuvre (FAM-01, noyau 1.37.0)

Détails techniques choisis à la réalisation, sans changement fonctionnel :

- **Ordre des démonstrations** : un jeu qui fournit un contrat implémente `JeuDemoPrealableInterface` ; `ModuleRegistry::jeuxDemo()` le place en tête, les autres gardent leur ordre.
- **Anonymisation d'un compte** : nouveau point d'extension `ModuleInterface::anonymisationComptes()` (`AnonymisationCompteInterface`, valeur neutre `[]` dans `ModuleAbstrait`), appelé par `GestionComptes::anonymiser()` dans sa transaction. Famille y retire les rattachements et le lien de compte d'enfant ; tout module qui rattache des données à un compte peut s'en servir.
- **Âge** : `Enfant::age()` renvoie une clé de traduction du noyau (`core.dates.age.ans|mois|jours`) et un nombre, pas un texte.
- **Photo** : `Enfant::$photo` est l'adresse protégée de la miniature (`/famille/enfants/{id}/miniature`), servie aux seuls comptes qui voient l'enfant ; l'identifiant du fichier n'est jamais montré.

## Amendement du 12/12/2026 (VDE-03)

Sur décision d'Eric, le Vestiaire des enfants **déclare une dépendance envers Famille** (`dependances` de son `module.json`) : il ne s'active plus sans Famille. C'est la seule exception à « aucun module ne déclare de dépendance envers Famille ». Le Vestiaire n'utilise pour autant que les contrats du noyau : `EnfantsInterface` pour lire, `ImportEnfantsInterface` (ADR 0057) pour reprendre ses enfants. Les autres modules consommateurs (Coffre à jouets) restent sans dépendance.
