# ADR 0019 — Corbeille du noyau, fiches gérées par leur module

- **Statut :** proposé (phase 16), à valider avec la PR `phase-16-corbeille-vues`
- **Date :** 21 novembre 2026

## Contexte

La corbeille (SPECIFICATION.md §19) concerne des fiches de plusieurs modules (objets, articles, kits et lots ; plus tard d'autres). Elle doit offrir une seule page, une seule durée de rétention et une purge planifiée. Mais restaurer ou supprimer définitivement une fiche touche à des tables que seul son module connaît (prêts, interventions, mouvements, photos), et le noyau ne lit jamais les tables d'un module.

## Options

1. Une corbeille par module (pages, paramètres et tâches multipliés).
2. Suppressions en cascade déclarées par clés étrangères `ON DELETE CASCADE`.
3. Corbeille au noyau ; chaque module déclare des `CorbeilleInterface` (liste, fiches expirées, restaurer, supprimer définitivement).

## Décision

Option 3. `ModuleInterface::corbeilles()` ; `GestionCorbeille` (noyau) réunit les fiches, exige la confirmation explicite côté serveur, lit la rétention (`corbeille.retention_jours`) et purge via la tâche `core.purge_corbeille`. Chaque implémentation travaille dans sa propre transaction avec son journal et efface les fichiers devenus orphelins après validation (`PhotoService::detacherTout` / `effacerOrphelins`). La mise à la corbeille reste une action du module, avec ses propres règles (objet prêté refusé…).

Pas de cascade en base : l'ordre des suppressions et le sort des données partagées (mouvements d'articles conservés, prêt multi-lignes amputé d'une ligne) sont des règles métier explicites et testées.

## Conséquences

- Un module futur obtient la corbeille en déclarant ses implémentations.
- Les tiers n'y passent pas : leur « suppression » est l'anonymisation (CLAUDE.md, §21).
- Le journal n'est jamais touché : il garde la trace de toute fiche supprimée.
