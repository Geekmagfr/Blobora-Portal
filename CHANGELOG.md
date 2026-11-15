# CHANGELOG.md

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/). Versions selon [SemVer](https://semver.org/lang/fr/). Le noyau et chaque module ont leur propre numéro de version ; ce fichier suit la version du portail (archive de distribution).

## [Non publié]

### Phase 0 — Analyse et architecture (15 novembre 2026)
- Spécification fonctionnelle v2.1 : portail multi-modules à authentification unique, module Stock (objets unitaires, articles en quantité, vélos confiés, prêts, interventions, sorties).
- Architecture v1.1 : monolithe modulaire PHP 8.4 / MariaDB, rendu serveur + htmx, API publique, plugin WordPress d'affichage ; ADR 0001–0013.
- Modèle de données v1.1 : tables du noyau sans préfixe, tables du module Stock préfixées `stock_`.
- Documents de travail : `CLAUDE.md`, `SECURITY.md`, `INSTALLATION.md`, `ROADMAP.md`.
