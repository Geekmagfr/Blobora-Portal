# Roadmap — Module Vestiaire des enfants (`VDE`)

**Progression :** 4/4 · **Statut :** stable · **Version :** module 1.3.0  
**Code :** `src/Modules/Vestiaire_enfants/` · **Branches :** `vde-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier).

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

(aucune)

## À placer

(aucune)

## Abandonnées

(aucune)

## Livrées

Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

- ☑ **VDE-01** Module 1.0.0 : reprise de Garde-Robe aux standards Blobora — phase 55 · module 1.0.0 · jalon 11
- ☑ **VDE-02** Gestion des enfants depuis le vestiaire — phase 56 · module 1.1.0 · jalon 11
- ☑ **VDE-03** Enfants du vestiaire repris dans le module Famille (référentiel commun, ADR 0056 et 0057) : migration `0003` de schéma seul, reprise automatique (tâche, écran, commande) avec rapprochement et fusion des comptes, vêtements masqués pour les enfants non visibles, écrans et permission des enfants retirés, anciennes tables vidées après contrôle — spécification validée par Eric le 12/12/2026 (`docs/specifications/reprise-enfants-vestiaire.md`) · *Dépend de : FAM-01 ☑, CORE-66 ☑* · module 1.2.0 · suite : migration de rétention `0004` à la version suivante
- ☑ **VDE-04** Migration de rétention `0004` (PHP) : contrôle que les anciennes tables des enfants sont vides (sinon échec clair : installer d'abord la 1.2.x), suppression de `vestiaire_enfants_enfants`, `vestiaire_enfants_enfants_foyers` et `vetements.enfant_id` ; retrait du code de reprise (service, tâche, écran, commande, double lecture) — décisions d'Eric du 12/12/2026 · *Dépend de : VDE-03 ☑* · module 1.3.0
