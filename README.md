# portail-asso

Portail web libre pour associations loi 1901 : une authentification unique, des modules activables.

- **Noyau** : utilisateurs et rôles, tiers (personnes et organisations), journal, photos, champs personnalisés, installation par assistant web, mise à jour intégrée.
- **Module Stock** (premier module) : vélos, accessoires et pièces ; prêts, interventions, atelier participatif (vélos confiés par les adhérents), ventes et sorties, consultation publique embarquable dans WordPress.
- **Modules à venir** : Adhérents (cotisations), Dons (reçus fiscaux).

Pensé pour des bénévoles sur smartphone, installable sur un hébergement mutualisé (Apache, PHP 8.4, MySQL/MariaDB).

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
| [`INSTALLATION.md`](INSTALLATION.md) | Installation, mise à jour, sauvegarde |
| [`ROADMAP.md`](ROADMAP.md) | Jalons et phases |
| [`CLAUDE.md`](CLAUDE.md) | Règles de travail pour le développement assisté par Claude Code |
| [`API.md`](API.md) | API publique en lecture (catalogue) |
| [`CHANGELOG.md`](CHANGELOG.md) | Historique des versions |
| [`docs/revue-securite-1.0.0.md`](docs/revue-securite-1.0.0.md) | Revue de sécurité de la version 1.0.0 |

## Installation rapide

Voir [`INSTALLATION.md`](INSTALLATION.md). En résumé : déposer l'archive, créer une base, ouvrir l'URL, suivre l'assistant.

Développement local :

```bash
git clone https://github.com/Geekmagfr/portail-asso.git && cd portail-asso
docker compose up -d
```

## Contribuer

Voir [`CONTRIBUTING.md`](CONTRIBUTING.md). Les vulnérabilités se signalent par les *Security Advisories* du dépôt, pas par une issue publique.

## Licence

Portail et modules : [GNU AGPL v3](LICENSE). Plugin WordPress (`wp-plugin/`) : GPL v2 ou ultérieure.
