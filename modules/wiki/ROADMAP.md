# Roadmap — Module Wiki (`WIK`)

**Progression :** 3/4 · **Statut :** 1.1.0 livré, WIK-04 à placer · **Version :** 1.1.0  
**Code :** `src/Modules/Wiki/` · **Branches :** `wik-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : `IDEES.md`, jalon d'idées 7 (ID-20 à ID-23), basculé le 05/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

Aucune tâche en cours.

## Planifiées

(aucune)

## À placer

- — **WIK-04** Interactions avec `remplissage-auto/` · ex-ID-23 · *Dépend de : WIK-02*
  Reporté le 05/12/2026 (Eric) : le module ignore `modules/wiki/remplissage-auto/` pour l'instant, sans l'effacer ; il servira plus tard. Pistes notées dans la spécification §5. Jamais de modification de ses fichiers.

## Abandonnées

(aucune)

## Livrées

Critères : `ACCEPTANCE_TESTS.md`.

- ☑ **WIK-03** Connexion unique à BookStack par le fournisseur d'identité du portail — `wik-03-connexion-unique` · module 1.1.0 · noyau 1.28.0 · ex-ID-21 · *Dépend de : WIK-02 ☑, CORE-53 ☑*
  Profil `wiki.bookstack`, **Créer la connexion unique**, bloc `.env` BookStack, groupes en liste de noms, aide. Validé sur le VPS le 10/12/2026.

- ☑ **WIK-02** Module Wiki 1.0.0 : structure, réglages, BookStack dans le portail — `wik-02-module-wiki` · module 1.0.0 · noyau 1.27.0 · ex-ID-20, ID-22
  Réglages (adresse, jeton d'API chiffré, affichage), essai de connexion, `/wiki` dans un cadre, tuile, aide.

- ☑ **WIK-01** Spécification du connecteur BookStack — `wik-01-specification` · documentation · PR #81
  `SPECIFICATION.md` de ce dossier, ADR 0049, CORE-53 ; décisions d'Eric du 05/12/2026.
