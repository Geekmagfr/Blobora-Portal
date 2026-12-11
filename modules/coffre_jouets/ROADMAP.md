# Roadmap — Module Coffre à jouets (`JOU`)

**Progression :** 0/5 · **Statut :** à spécifier · **Version :** non créé  
**Code :** `src/Modules/Coffre_jouets/` (à créer) · **Branches :** `jou-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Origine : idées **ID-47** (cahier des charges, [`docs/idees/ID-47-coffre-a-jouet.md`](../../docs/idees/ID-47-coffre-a-jouet.md)) et **ID-08** (Jouets), converties le 11/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

- ☐ **JOU-01** Spécification du module Coffre à jouets
  `modules/coffre_jouets/SPECIFICATION.md`, `MODULE.md` complété ; part de la fiche ID-47 et des arbitrages d'Eric du 11/12/2026. Critère : spécification validée par Eric avant tout code.

## À placer

- — **JOU-02** Inventaire mobile : coffres, création rapide (nom + coffre), fiche « à compléter », photos et notices, fiche, liste, intégration au portail (espace, tuile, recherche globale, corbeille, démonstration, aide) — *Dépend de : JOU-01, CORE-64*
- — **JOU-03** Recherche et filtres complets : filtres combinés ET / OU, vues Grille / Liste, vues enregistrées, export CSV — *Dépend de : JOU-02*
- — **JOU-04** Tableau de bord et comparateur des donateurs : critères à cocher, indicateurs, comparateur par enfant, graphiques accessibles — *Dépend de : JOU-03*
- — **JOU-05** Transferts entre coffres, prêts avec rappels, sorties et consultation publique minimale — *Dépend de : JOU-02*

Le découpage de JOU-02 à JOU-05 est indicatif : la spécification (JOU-01) peut le revoir.

## Abandonnées

(aucune)

## Livrées

(aucune)
