# Contribuer à Blobora

Merci de votre intérêt. Le projet est maintenu par Eric Fourchon (`Geekmagfr`) et développé avec l'aide de Claude Code selon les règles de `CLAUDE.md`.

## Avant de proposer un changement

1. Lire `SPECIFICATION.md` (le fonctionnel), `ARCHITECTURE.md` (le technique) et `SECURITY.md`.
2. Ouvrir une *issue* pour toute évolution fonctionnelle ou changement de schéma, afin d'en discuter avant de coder. Les corrections de bogue peuvent partir directement en *pull request*.

## Règles

- Une branche par sujet, depuis `main` ; jamais de commit direct sur `main`.
- Messages de commit en français, à l'impératif, courts et précis.
- Tout changement de schéma SQL est accompagné de sa migration (`migrations/core/` ou `src/Modules/<Nom>/migrations/`) et de la mise à jour de `DATABASE.md`.
- Tests (`composer test`) et analyse statique (`composer analyse`) verts.
- Liste de contrôle sécurité (`SECURITY.md §14`) cochée dans la description de la PR.
- Pas de nouvelle dépendance sans justification dans la PR.
- Code : PSR-12, `declare(strict_types=1)`, pas de logique métier dans les contrôleurs ni les templates.
- Documentation mise à jour dans le même commit que le code (`CHANGELOG.md`, et le document concerné).

## Développement local

```bash
docker compose up -d
docker compose exec app composer install
docker compose exec app bin/console install --admin dev --demo
docker compose exec app composer test
```

## Signaler une vulnérabilité

Utiliser les *Security Advisories* du dépôt GitHub, pas une issue publique.

## Licence

En contribuant, vous acceptez que votre contribution soit publiée sous AGPLv3 (portail et modules) ou GPLv2+ (plugin WordPress).
