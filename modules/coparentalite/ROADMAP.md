# Roadmap — Module Coparentalité (`COP`)

**Progression :** 1/4 · **Statut :** COP-01 en revue, COP-02 en cours · **Code :** `src/Modules/Coparentalite/`
Cadre : `CLAUDE.md` + `MODULE.md`. Origine : demande d'Eric du 21/12/2026.

Légende : ☑ terminé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · `[!]` bloquée.

## En revue

- ◐ **COP-01** Spécification et ADR sur PDF/PMD du noyau — `SPECIFICATION.md`, `MODULE.md` et ADR 0062. Les choix fonctionnels ont été confirmés par Eric le 21/12/2026.

## En cours

- ◐ **COP-02** Assistant et moteur de calendrier — assistant de rythme, calendrier initial France, partage des vacances (moitié, périodes alternées ou dates personnalisées), compteurs annuels jours/nuits et contrat `HebergementEnfantsInterface`. Les échanges et les règles de passage différentes selon les segments restent à compléter.

## Planifiées

- ☐ **COP-03** Propositions d'échange — acceptation, refus, contre-proposition et historique immuable, sans effet au calendrier avant accord.
- ☐ **COP-04** Exports du planning — ICS par le module ; PDF et PMD via CORE-47.
