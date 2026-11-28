# ADR 0036 — Manifeste déclaratif `module.json` pour chaque module

- **Statut :** accepté (phase 40, validé par Eric le 28/11/2026)
- **Date :** 28 novembre 2026

## Contexte

La page Modules (`docs/specifications/modules.md`) affiche pour chaque module un nom, une description, une icône, un auteur, une licence, une version et des liens. Le catalogue des versions et les mises à jour du jalon 9 doivent lire ces informations **sans exécuter le code du module** : c'est le cas d'un module inactif, d'un module tiers pas encore accepté ou d'une archive à vérifier. Aujourd'hui, tout est dans `Module.php`, et l'icône est un émoji recopié 3 à 4 fois par module.

## Options

| Option | Pour | Contre |
|---|---|---|
| A — Fichier `module.json` lu par le noyau (retenue) | Lisible sans charger le PHP ; une seule source pour la version et les dépendances ; format courant (Composer, WordPress `readme`, Paheko `plugin.ini`) ; validé par `modules:verifier` | Un fichier de plus par module ; risque d'écart avec le code, que la CI contrôle |
| B — Nouvelles méthodes dans `ModuleInterface` | Rien de nouveau à apprendre | Il faut exécuter du code pour lire une description ; impossible pour un module non accepté ou une archive |
| C — En-tête PHPDoc de `Module.php` | Pas de fichier en plus | Analyse fragile, format maison |

## Décision

- Chaque module porte un `module.json` (champs du §3.1 de la spécification) ; le noyau porte `src/Core/noyau.json`.
- `ModuleAbstrait` lit le manifeste pour `id()`, `version()`, `libelle()` et `dependances()`. Le manifeste est la seule source de la version.
- Une icône SVG par module, dessinée pour le projet, en couleurs, assainie avant affichage, appelée par `icone_module()`. Les clés `icone` des autres déclarations disparaissent.
- `contrat` versionne `ModuleInterface`. Tout module étend `ModuleAbstrait`, de sorte qu'une méthode ajoutée au contrat ne casse aucun module existant.
- Lecture avec `json_decode` strict, sans dépendance ajoutée (ADR 0014). Un manifeste invalide rend le module indisponible, jamais le portail.

## Conséquences

- Phase 41 : manifeste et icône pour les 5 modules, `bin/console modules:verifier` dans la CI.
- Les auteurs tiers disposent d'un format documenté (`docs/DEVELOPPER_UN_MODULE.md`).
- Le jalon 9 peut vérifier une archive avant de l'installer en ne lisant que son manifeste et sa signature.
