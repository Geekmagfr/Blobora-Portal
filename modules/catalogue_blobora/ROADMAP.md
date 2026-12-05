# Roadmap — Module Gestion du catalogue (`CTL`)

**Progression :** 0/2 · **Statut :** planifié (jalon 14) · **Version :** non créé  
**Code :** `src/Modules/Catalogue_blobora/` (à créer) · **Branches :** `ctl-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `docs/specifications/catalogue-blobora.md`, ADR 0045–0047.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

- ☐ **CTL-01** Module Gestion du catalogue 1.0.0 — `ctl-01-module-catalogue` · module 1.0.0 · jalon 14 · ex-phase 65 · *Dépend de : CORE-46 ☑*
  Paramètres (clés, accès, mémorisation en option), tableau de bord, Publier une version (GitHub et SFTP, vérification, reprise), Renouveler et tâche quotidienne dès J-10, « À faire », Clés, journal, aide. Critère : publication réelle et renouvellement automatique depuis le poste ; les deux adresses identiques et vérifiées. Spéc. `docs/specifications/catalogue-blobora.md` §4.
- ☐ **CTL-02** Revue de modules d'autres auteurs — `ctl-02-revue-modules` · module 1.1.0 · jalon 14 · ex-phase 66 · *Dépend de : CTL-01*
  Rapport, différences, essai, contresignature, refus ; Auteurs revus ; Versions publiées et retrait ; Compatibilité et simulation. Critère : module d'un autre auteur contresigné puis installé « Vérifié par Blobora » sur le VPS ; version retirée signalée. Spéc. §4.6–§4.8.

## À placer

(aucune)

## Abandonnées

- ⊘ **CTL-03** Signer l'archive d'un autre auteur avec la clé du projet
  Abandonné le 04/12/2026 : séparation des clés, contresignature par une clé de revue distincte (ADR 0046).
- ⊘ **CTL-04** Rappels de renouvellement du catalogue par courriel
  Abandonné le 04/12/2026 : rappels dans « À faire » seulement.

## Livrées

Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

(aucune)
