# ADR 0014 — Dépendances minimales : routeur, conteneur et console dans le noyau

- **Statut :** proposé (phase 1), à valider avec la PR `phase-01-socle`
- **Date :** 19 novembre 2026

## Contexte

`ARCHITECTURE.md` envisageait un routeur tiers léger et `symfony/console`. Le portail doit rester installable sur un hébergement mutualisé par simple dépôt de fichiers, maintenu par des bénévoles, avec une surface d'attaque réduite. Les besoins du routeur (méthodes, paramètres nommés, groupes, middlewares, génération d'URL), du conteneur (fabriques + autowiring simple) et de la console (quatre commandes) sont modestes et stables.

## Options

1. Bibliothèques tierces (routeur, conteneur PSR-11, `symfony/console`).
2. Implémentations minimales dans `src/Core/Kernel`, couvertes par des tests.

## Décision

Option 2. Les dépendances d'exécution se limitent à `twig/twig` et `psr/log`. Une bibliothèque n'est ajoutée qu'au moment où une phase en a réellement besoin, avec justification dans la PR (`CLAUDE.md §3`).

## Conséquences

- Archive de distribution plus légère, moins de mises à jour de sécurité à suivre.
- Environ 600 lignes de code du noyau à maintenir, couvertes par les tests `tests/Unit/Kernel/`.
- Si les besoins de la console grandissent (options, aide générée, saisie interactive), le passage à `symfony/console` reste simple : les commandes sont isolées dans `Console`.
