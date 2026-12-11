# Roadmap — Module Coffre à jouets (`JOU`)

**Progression :** 0/5 · **Statut :** à spécifier · **Version :** non créé  
**Code :** `src/Modules/Coffre_jouets/` (à créer) · **Branches :** `jou-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : idées **ID-47** (cahier des charges, [`docs/idees/ID-47-coffre-a-jouet.md`](../../docs/idees/ID-47-coffre-a-jouet.md)) et **ID-08** (Jouets), converties le 11/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

- ◐ **JOU-01** Spécification du module Coffre à jouets
  `modules/coffre_jouets/SPECIFICATION.md`, `MODULE.md` complété ; part de la fiche ID-47 et des arbitrages d'Eric du 11/12/2026. Critère : spécification validée par Eric avant tout code. Branche `jou-01-specification-coffre-jouets`.

## Planifiées

(aucune)

## À placer

- — **JOU-02** Module 1.0.0 : coffres, listes, jouets (création rapide, fiche « à compléter », parts des proches), photos, visuels et notices, transfert, sortie, corbeille, historique, liste Grille / Liste, intégration au portail, démonstration, aide, `PRIVACY.md` — *Dépend de : JOU-01, CORE-64*
- — **JOU-03** Filtres complets ET / OU, fourchettes de prix, vues enregistrées, export CSV — *Dépend de : JOU-02*
- — **JOU-04** Tableau de bord : critères à cocher, indicateurs, comparateur des proches, graphiques accessibles — *Dépend de : JOU-03*
- — **JOU-05** Prêts avec rappels, consultation publique minimale, notices PDF si besoin — *Dépend de : JOU-02 ; CORE-65 pour les PDF*

Découpage détaillé : `SPECIFICATION.md §12`.

## Abandonnées

(aucune)

## Livrées

(aucune)
