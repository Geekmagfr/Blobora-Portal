# Roadmap — Module Adhérents (`ADH`)

**Progression :** 3/5 · **Statut :** stable, mise en conformité à faire (ADH-05) · **Version :** module 1.6.0  
**Code :** `src/Modules/Adherents/` · **Branches :** `adh-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier, commune avec la Caisse).

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

(aucune)

## Planifiées

(aucune)

## À placer

- — **ADH-04** Rappels de cotisation par courriel · *Dépend de : CORE-37 ☑*
- — **ADH-05** N'utiliser de la Caisse que son API publique
  Adhérents importe `Caisse\Infrastructure\ReferentielsCaisseDepot` (dépôt PDO de la Caisse), contraire à `CLAUDE.md §3` (règle entre modules). Passer par un service de la Caisse ; aucun changement visible. Critère : plus aucun `use Blobora\Modules\Caisse\Infrastructure\` dans Adhérents ; tests verts. Décision du 05/12/2026.

## Abandonnées

(aucune)

## Livrées

Détail de chaque phase : `docs/historique/ROADMAP-jusqu-a-1.26.md` ; critères : `ACCEPTANCE_TESTS.md`.

- ☑ **ADH-01** Spécification des modules Caisse et Adhérents, passerelle Paheko, ADR 0029–0030 — phase 31 · jalon 7
- ☑ **ADH-02** Tarifs, adhésion et renouvellement, alerte dans le prêt — phase 33 · 1.6.0 · jalon 7
- ☑ **ADH-03** Annuaire des membres consenti — phase 34 · 1.7.0 · jalon 7
