# Roadmap — Module Maison & Patrimoine (`MAI`)

**Progression :** 3/12 · **Statut :** version 1.1.0 (MAI-04), MAI-06 en cours · **Version :** 1.1.0  
**Code :** `src/Modules/Maison_patrimoine/` · **Branches :** `mai-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : idée **ID-48** ([`docs/idees/ID-48-maison-patrimoine.md`](../../docs/idees/ID-48-maison-patrimoine.md)), convertie le 17/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

- ◐ **MAI-06** Frais fixes, tarifs et taxes de l'énergie — *Dépend de : MAI-02 ☑* — branche `mai-06-frais-fixes-et-tarifs`

## Planifiées

(aucune)

## À placer

Découpage détaillé : `SPECIFICATION.md §17`. Ordre à fixer par Eric.

- — **MAI-03** Coffre-fort de la maison, devis et factures en fichier — *Dépend de : MAI-02, CORE-65, CORE-67*
- — **MAI-05** Sinistres et journal de la maison — *Dépend de : MAI-02*
- — **MAI-07** Crédit immobilier : échéancier CSV et indicateurs — *Dépend de : MAI-02*
- — **MAI-08** Lecture d'un échéancier PDF — *Dépend de : MAI-07, CORE-65*
- — **MAI-09** Compteurs, relevés et tableau de bord quotidien — *Dépend de : MAI-02*
- — **MAI-10** Statistiques et rentabilité énergétique — *Dépend de : MAI-05, MAI-06, MAI-07, MAI-09*
- — **MAI-11** Connecteur domotique (Home Assistant) — *Dépend de : MAI-09 ; CORE-50 selon le sens retenu*
- — **MAI-12** Maquette 3D et repères — *Dépend de : MAI-02*

## Abandonnées

(aucune)

## Livrées

Critères : `ACCEPTANCE_TESTS.md`.

- ☑ **MAI-01** Spécification du module Maison & Patrimoine — `SPECIFICATION.md`, validée par Eric le 17/12/2026 (PR #204) ; crée CORE-67 et l'ADR 0060
- ☑ **MAI-02** Version 1.0.0 : pièces, chantiers, jalons, coûts, photos et comparateur Avant / Après — *Dépend de : MAI-01 ☑* — 17/12/2026, module 1.0.0, noyau 1.41.0
- ☑ **MAI-04** Équipements, garanties, interventions et entretien préventif — *Dépend de : MAI-02 ☑* — 17/12/2026, module 1.1.0, noyau 1.42.0
