# Roadmap — Module Wiki (`WIK`)

**Progression :** 0/4 · **Statut :** spécification en cours · **Version :** non créé  
**Code :** `src/Modules/Wiki/` (à créer) · **Branches :** `wik-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : `IDEES.md`, jalon d'idées 7 (ID-20 à ID-23), basculé le 05/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

- ◐ **WIK-01** Spécification du connecteur BookStack — `wik-01-specification` · documentation
  `SPECIFICATION.md` de ce dossier : périmètre, réglages, connexion unique, interactions avec `remplissage-auto/`, questions tranchées par Eric. Critère : spécification relue et validée, tâches WIK-02 à WIK-04 précisées (fichiers prévus, critères « fini quand »).

## Planifiées

- ☐ **WIK-02** Module Wiki 1.0.0 : structure, réglages et outils d'administration — `wik-02-module-wiki` · module 1.0.0 · ex-ID-20, ID-22 · *Dépend de : WIK-01*
  `src/Modules/Wiki/` (`module.json`, `Module.php`, permissions, migrations), `wiki` ajouté aux identifiants réservés, écran Réglages (adresse, jeton d'API chiffré, essai de connexion), espace externe, tuile, « À faire », aide.
- ☐ **WIK-03** Connexion unique à BookStack par le fournisseur d'identité du portail — `wik-03-connexion-unique` · module 1.1.0 · ex-ID-21 · *Dépend de : WIK-02, CORE-53*
  Profil `wiki.bookstack` (ADR 0049) : application connectée **proposée par le module**, qui indique ce qu'il crée, validée par l'administrateur sur l'écran du noyau (CORE-53) ; bloc `.env` BookStack (`AUTH_METHOD=oidc`) affiché une fois ; groupes en liste de noms pour les rôles BookStack. Critère : un membre se connecte à BookStack avec son compte du portail sur le VPS.
## À placer

- — **WIK-04** Interactions avec `remplissage-auto/` · ex-ID-23 · *Dépend de : WIK-02*
  Reporté le 05/12/2026 (Eric) : le module ignore `modules/wiki/remplissage-auto/` pour l'instant, sans l'effacer ; il servira plus tard. Pistes notées dans la spécification §5. Jamais de modification de ses fichiers.

## Abandonnées

(aucune)

## Livrées

(aucune)
