# Roadmap — Module Aide (`AID`)

**Progression :** 1/3 · **Statut :** stable, lots 2 et 3 à placer · **Version :** module 1.5.0  
**Code :** `src/Modules/Aide/` · **Branches :** `aid-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier).

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

(aucune)

## À placer

- — **AID-02** Lot 2 : recherche, FAQ (et FAQ publique : page, API, shortcode WordPress), glossaire, « Quoi de neuf », aide d'état vide, aide de champ
  `modules/aide/SPECIFICATION.md` §9.
- — **AID-03** Lot 3 : contenus locaux, vote d'utilité, recherches sans résultat, cache hors ligne · *Dépend de : AID-02*
  `modules/aide/SPECIFICATION.md` §9.

## Abandonnées

(aucune)

## Livrées

Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

- ☑ **AID-01** Lot 1 : contrat `dossierAide()`, centre d'aide, bouton Aide, articles de chaque composant — phase 36 · 1.9.0 · jalon 8
