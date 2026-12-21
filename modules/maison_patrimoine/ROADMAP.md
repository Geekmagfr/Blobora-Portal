# Roadmap — Module Maison & Patrimoine (`MAI`)

**Progression :** 9/15 · **Statut :** version 1.8.0 (MAI-14) · **Version :** 1.8.0  
**Code :** `src/Modules/Maison_patrimoine/` · **Branches :** `mai-<nn>-<nom-court>`  
Cadre : `CLAUDE.md` + `MODULE.md` (ce dossier). Spécification : `SPECIFICATION.md` (ce dossier). Origine : idée **ID-48** ([`docs/idees/ID-48-maison-patrimoine.md`](../../docs/idees/ID-48-maison-patrimoine.md)), convertie le 17/12/2026.

Légende : ☑ validé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · ⊘ abandonnée (non comptée) · `[!]` bloquée

Règles : identifiants jamais renumérotés ni réutilisés ; une tâche abandonnée reste ici avec sa date et sa raison ; l'état change dans la même PR que le code, avec la progression de ce fichier et celle de `ROADMAP.md`.

---

## En cours

- ◐ **MAI-15** Abri sur cuve enterrée : pieux et poutres acier, regard sous trappe, situation par rapport à la maison ; option abri renforcé contre le vol — *Dépend de : MAI-13 ☑, MAI-14 ☑* — demandée par Eric le 22/12/2026, branche `mai-15-abri-sur-cuve`

## Planifiées

Ordre fixé par Eric le 18/12/2026.

- ☐ **MAI-10** Statistiques et rentabilité énergétique — *Dépend de : MAI-05 ☑, MAI-06 ☑, MAI-07 ☑, MAI-09 ☑*
- ☐ **MAI-12** Maquette 3D et repères — *Dépend de : MAI-02 ☑*
- ☐ **MAI-11** Connecteur domotique (Home Assistant, interrogé par le portail) — *Dépend de : MAI-09 ☑*

## À placer

Découpage détaillé : `SPECIFICATION.md §17`. MAI-03 n'est pas traitée pour le moment (Eric, 18/12/2026).

- — **MAI-03** Coffre-fort de la maison, devis et factures en fichier — *Dépend de : MAI-02, CORE-65, CORE-67*
- — **MAI-08** Lecture d'un échéancier PDF — *Dépend de : MAI-07 ☑, CORE-65* — reportée par Eric le 18/12/2026 (attend CORE-65 et des échéanciers anonymisés)

## Abandonnées

(aucune)

## Livrées

Critères : `ACCEPTANCE_TESTS.md`.

- ☑ **MAI-14** Maquette 3D du plan d'abri à vélos : visionneuse dans le cahier des charges et export SketchUp (COLLADA) — *Dépend de : MAI-13 ☑* — demandée par Eric le 21/12/2026, module 1.8.0, three.js 0.180.0 embarqué (réutilisable par MAI-12)
- ☑ **MAI-13** Cahier des charges d'un chantier et plan d'abri à vélos paramétrable, imprimés en PDF — *Dépend de : MAI-02 ☑* — demandée par Eric le 21/12/2026, module 1.6.0, migration `maison_patrimoine/0007`
- ☑ **MAI-01** Spécification du module Maison & Patrimoine — `SPECIFICATION.md`, validée par Eric le 17/12/2026 (PR #204) ; crée CORE-67 et l'ADR 0060
- ☑ **MAI-02** Version 1.0.0 : pièces, chantiers, jalons, coûts, photos et comparateur Avant / Après — *Dépend de : MAI-01 ☑* — 17/12/2026, module 1.0.0, noyau 1.41.0
- ☑ **MAI-04** Équipements, garanties, interventions et entretien préventif — *Dépend de : MAI-02 ☑* — 17/12/2026, module 1.1.0, noyau 1.42.0
- ☑ **MAI-06** Frais fixes, tarifs et taxes de l'énergie — *Dépend de : MAI-02 ☑* — 17/12/2026, module 1.2.0, noyau 1.43.0
- ☑ **MAI-07** Crédit immobilier : échéancier CSV et indicateurs — *Dépend de : MAI-02 ☑* — 18/12/2026, module 1.3.0, noyau 1.44.0
- ☑ **MAI-09** Compteurs, relevés et tableau de bord quotidien — *Dépend de : MAI-02 ☑* — 18/12/2026, module 1.4.0, noyau 1.45.0
- ☑ **MAI-05** Sinistres et journal de la maison — *Dépend de : MAI-02 ☑* — fusionnée le 21/12/2026, module 1.7.0, migration `maison_patrimoine/0006`
