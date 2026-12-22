# Roadmap — Module Coparentalité (`COP`)

**Progression :** 4/4 · **Statut :** module 0.5.0 (COP-04) · **Code :** `src/Modules/Coparentalite/`
Cadre : `CLAUDE.md` + `MODULE.md`. Origine : demande d'Eric du 21/12/2026.

Légende : ☑ terminé et fusionné · ◐ en cours ou en revue · ☐ planifiée · — à placer · `[!]` bloquée.

- ☑ **COP-01** Spécification et ADR sur PDF/PMD du noyau — `SPECIFICATION.md`, `MODULE.md` et ADR 0062. Les choix fonctionnels ont été confirmés par Eric le 21/12/2026.
- ☑ **COP-02** Assistant et moteur de calendrier — assistant de rythme, calendrier initial France, partage des vacances (moitié, périodes alternées ou dates personnalisées), compteurs annuels jours/nuits et contrat `HebergementEnfantsInterface`.
- ☑ **COP-03** Propositions d'échange et historique append-only — accord, refus et contre-proposition; exceptions actives seulement après acceptation; accès au compte enfant fermé par défaut.
- ☑ **COP-04** Export ICS annuel avec plages de garde, passations, jours fériés, vacances scolaires et exceptions acceptées; rapport annuel PDF fourni par CORE-47, avec accès hérité des droits de consultation et prénom de l’enfant absent par défaut. Le lien PMD produit un fichier source sans nom d’enfant par défaut; la pagination relève du lecteur PMD.
