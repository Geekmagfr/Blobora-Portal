# Roadmap — Module Vestiaire des enfants (`VDE`)

**Progression :** 2/3 · **Statut :** stable · **Version :** module 1.1.0  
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

- ◐ **VDE-03** Enfants et foyers du vestiaire repris dans le module Famille (référentiel commun, ADR 0056), sans perte de données (migration de rétention documentée) — *Dépend de : FAM-01 ☑* · décision d'Eric du 11/12/2026 · **spécification validée par Eric le 12/12/2026** (`docs/specifications/reprise-enfants-vestiaire.md`, ADR 0057 acceptée, ADR 0056 amendée) : contrat d'import du noyau, Famille obligatoire, reprise automatique sans migration bloquante, rapprochement avec fusion des comptes, anciennes tables vidées par la reprise ; contrat d'import livré par CORE-66 ; le code de VDE-03 peut commencer · *Dépend de : CORE-66 ☑*

## Abandonnées

(aucune)

## Livrées

Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

- ☑ **VDE-01** Module 1.0.0 : reprise de Garde-Robe aux standards Blobora — phase 55 · module 1.0.0 · jalon 11
- ☑ **VDE-02** Gestion des enfants depuis le vestiaire — phase 56 · module 1.1.0 · jalon 11
