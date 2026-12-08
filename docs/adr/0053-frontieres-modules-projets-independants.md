# ADR 0053 — Frontières entre modules Portal et projets indépendants

- **Statut :** proposé, soumis à validation du mainteneur dans CORE-62
- **Date :** 8 décembre 2026
- **Spécification :** `docs/specifications/integration-projets-externes.md`
- **Dépendances :** ADR 0036–0038, 0045–0049 et ADR 0052 proposée (ID-34-01)

## Contexte

L'écosystème Blobora comporte des modules natifs, des projets autonomes et des logiciels tiers qui peuvent être accessibles depuis Portal. Il faut éviter à la fois le monolithe qui absorbe tous les projets et la multiplication de dépôts sans contrat.

Portal possède déjà un manifeste `module.json`, un chargeur de modules PHP, des extensions tierces, un catalogue signé, des niveaux de confiance et un fournisseur d'identité OpenID Connect. Le chantier ID-34 définit parallèlement la classification fonctionnelle des applications. Ces mécanismes doivent être articulés, non dupliqués.

## Options

1. **Tout développer dans Portal** — écarté : perte d'autonomie, couplage des cycles de vie et dépendances techniques imposées.
2. **Créer un dépôt pour chaque capacité** — écarté : fragmentation et coûts de maintenance sans bénéfice systématique.
3. **Séparer selon l'autonomie et relier par des contrats existants ou dédiés** — proposé : modules natifs pour les capacités intrinsèques au portail ; dépôts indépendants pour les applications autonomes ; adaptateurs et intégrations explicites pour les relier.

## Décision proposée

- Choisir le dépôt selon l'autonomie fonctionnelle, la réutilisation, le cycle de vie, les responsabilités, les technologies, les données, la sécurité et le coût de maintenance.
- Garder le noyau et les modules PHP natifs dans le dépôt Portal lorsque leur intégration au monolithe modulaire est intrinsèque.
- Conserver les applications autonomes et logiciels tiers dans leurs dépôts ; Portal peut les relier par un module adaptateur, une application connectée OIDC ou un lien selon le besoin.
- Réutiliser `module.json` pour les modules PHP ; ne pas créer un manifeste concurrent ni détourner le catalogue signé en installateur universel.
- Distinguer compatibilité, statut tiers, provenance signée, revue « Vérifié par Blobora », statut officiel et référencement au catalogue.
- Ne pas présenter une application externe comme installée, exécutée ou supervisée par Portal sans mécanisme réel et validé.
- Garder les permissions et décisions d'exécution sous l'autorité du noyau ; les signatures n'attestent pas l'innocuité.

## Conséquences

- Les agents IA doivent qualifier le dépôt et la voie d'intégration avant de coder.
- Le guide des auteurs de modules et les instructions Portal référencent cette architecture.
- Les projets externes peuvent rester autonomes et devenir compatibles sans être absorbés dans le dépôt Portal.
- Toute capacité générique de déploiement ou d'orchestration d'applications autonomes est hors périmètre et nécessitera une décision future.
- L'ADR reste proposée jusqu'à validation explicite du mainteneur.
