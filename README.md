# Blobora

<p align="center"><img src="docs/marque/blobora-logo.svg" alt="Blobora" width="320"></p>

*Un noyau. Des modules. Une infinité de formes.*

Blobora est un portail web libre et modulaire : une authentification unique, un socle commun, et des modules activables qui lui donnent sa forme. Un même Blobora peut devenir un portail familial, un espace associatif, un intranet d'organisation, un lieu communautaire… Le nom vient du blob, cet organisme sans forme fixe qui s'adapte à son environnement, et du latin *ōra*, le rivage (voir [docs/PRESENTATION_BLOBORA.md](docs/PRESENTATION_BLOBORA.md)).

Le noyau emploie un vocabulaire neutre ; les modules d'un milieu apportent le leur (avec Adhérents, Stock ou Caisse, un « contributeur » devient un « bénévole »), et l'administrateur peut choisir ses propres mots.

- **Noyau** : utilisateurs et rôles, tiers (personnes et organisations), journal, photos, champs personnalisés, installation par assistant web, mise à jour intégrée.
- **Module Stock** (premier module) : vélos, accessoires et pièces ; prêts, interventions, atelier participatif (vélos confiés par les adhérents), ventes et sorties, consultation publique embarquable dans WordPress.
- **Modules à venir** : Adhérents (cotisations), Dons (reçus fiscaux).
- **Module Blobora: Vestiaire des enfants** (application officielle, 1.0.0) : la garde-robe des enfants partagée entre leurs foyers en garde alternée — où est chaque vêtement, prêts avec retour validé, demandes entre parents, ensembles et lots, QR codes, rappels par courriel.

Pensé d'abord pour le smartphone, installable sur un hébergement mutualisé (Apache, PHP 8.4, MySQL/MariaDB).

Première association utilisatrice : Léognan en transition. Créé par Eric Fourchon.

## État

**Version 1.1.0** (novembre 2026) : noyau et module Stock complets — prêts, atelier, interventions, pièces, ventes, kits et QR codes, inventaire, RGPD, consultation publique et plugin WordPress, mode démonstration, maintenance, statistiques, installable sur téléphone (PWA) — ; connexion à Nextcloud avec le compte du portail (OpenID Connect), groupes, et module **Messagerie** relié à Nextcloud Talk. Prochains modules : Adhérents, Dons — voir `ROADMAP.md`.

## Documentation

| Fichier | Contenu |
|---|---|
| [`SPECIFICATION.md`](SPECIFICATION.md) | Cahier des charges fonctionnel (noyau + module Stock) |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Architecture technique et décisions |
| [`DATABASE.md`](DATABASE.md) | Modèle de données |
| [`SECURITY.md`](SECURITY.md) | Exigences et liste de contrôle sécurité |
| [`docs/CI-VALIDATION.md`](docs/CI-VALIDATION.md) | Périmètre des validations continues et limites de la CI |
| [`INSTALLATION.md`](INSTALLATION.md) | Installation, mise à jour, sauvegarde |
| [`docs/ENVIRONNEMENTS_CONTENEURS.md`](docs/ENVIRONNEMENTS_CONTENEURS.md) | Stack locale unique, Docker Compose et provider Apple Container |
| [`ROADMAP.md`](ROADMAP.md) | Roadmap maître : composants, progression, jalons |
| [`docker/stack.json`](docker/stack.json) et [`schemas/container-stack.schema.json`](schemas/container-stack.schema.json) | Source de vérité de la stack locale et schéma |
| [`CURRENT_SPRINT.md`](CURRENT_SPRINT.md) | Tâches en cours et critères d'acceptation |
| [`noyau/`](noyau/ROADMAP.md), `modules/<id>/` | Roadmap du noyau et de chaque module (`ROADMAP.md`), contrat de chaque module avec le noyau (`MODULE.md`) |
| [`IDEES.md`](IDEES.md) | Boîte à idées |
| [`CLAUDE.md`](CLAUDE.md) | Règles de travail pour le développement assisté par Claude Code |
| [`API.md`](API.md) | API publique en lecture (catalogue) |
| [`CHANGELOG.md`](CHANGELOG.md) | Historique des versions |
| [`docs/revue-securite-1.0.0.md`](docs/revue-securite-1.0.0.md) | Revue de sécurité de la version 1.0.0 |

## Installation rapide

Voir [`INSTALLATION.md`](INSTALLATION.md). En résumé : déposer l'archive, créer une base, ouvrir l'URL, suivre l'assistant.

Développement local :

```bash
git clone https://github.com/Geekmagfr/Blobora-Portal.git && cd blobora
docker compose up -d
```

## Contribuer

Voir [`CONTRIBUTING.md`](CONTRIBUTING.md). Les vulnérabilités se signalent par les *Security Advisories* du dépôt, pas par une issue publique.

## Licence

Portail et modules : [GNU AGPL v3](LICENSE). Plugin WordPress (`wp-plugin/`) : GPL v2 ou ultérieure.

## Nom et logo

Le code est libre (AGPLv3). Le nom « Blobora » et son logo désignent le projet d'origine et ne sont pas couverts par cette licence : un fork choisit son propre nom (il peut se dire « basé sur Blobora »). Voir [TRADEMARKS.md](TRADEMARKS.md) ; les fichiers du logo sont dans [docs/marque/](docs/marque/).
