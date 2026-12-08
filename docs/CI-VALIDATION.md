# CI — Contrôles automatisés de Blobora Portal

## Objectif

La CI du portail exécute les validations déterministes et reproductibles sur chaque pull request. Elle couvre le noyau PHP, les modules, la stack locale et une recette d'intégration avec Nextcloud. Elle complète les essais locaux et la revue humaine.

## Workflows

### Pull requests et branches de développement

Le workflow `.github/workflows/ci.yml` commence par qualifier les fichiers modifiés en trois familles : application, documentation/outillage documentaire et workflows GitHub Actions. Le job documentaire vérifie les liens locaux et les clôtures de blocs Markdown ; il compile aussi le vérificateur documentaire. Les modifications de workflow déclenchent une analyse syntaxique YAML dédiée. Les quatre jobs applicatifs ci-dessous ne s'exécutent que si au moins un fichier applicatif a changé. Une PR mixte exécute toutes les familles pertinentes.

Les workflows ne filtrent pas les événements `pull_request` au niveau supérieur : la qualification interne évite de laisser un contrôle requis en attente parce que le workflow n'aurait pas démarré. Une modification de `.github/workflows/*.yml` ou `.yaml` est validée par le parseur YAML de Ruby, sans déclencher à elle seule les tests PHP, la stack locale ou la recette Nextcloud.

Les quatre jobs applicatifs sont :

| Job | Environnement | Contrôles |
|---|---|---|
| Définition unique de la stack locale | Ubuntu, Python 3.11 | Cohérence de la stack déclarée, tests du modèle et du provider Apple Container avec CLI simulé, syntaxe Python, validation Docker Compose |
| Tests et analyse | PHP 8.2 et 8.4, MariaDB 10.11 | Validation Composer, installation des dépendances, audit Composer, style, PHPStan, manifestes de modules, PHPUnit avec base obligatoire et fixture WordPress |
| Recette Nextcloud | PHP 8.4, MariaDB 10.11, véritable Nextcloud 35 et user_oidc | Parcours d'intégration OpenID Connect entre le portail et Nextcloud |
| Plugin WordPress | PHP 7.4 | Vérification de syntaxe PHP correspondant au minimum annoncé par le plugin |

La CI conserve une permission globale limitée à `contents: read`. Chaque job possède un délai maximal explicite ; les exécutions concurrentes obsolètes d'une même branche sont annulées.

### Publication

Le workflow `.github/workflows/release.yml` est distinct de la CI de pull request. Il est déclenché par une étiquette de version ou manuellement. Il construit et vérifie les archives puis publie les artefacts sur GitHub. La signature finale du catalogue reste une opération du mainteneur sur son poste.

## Commandes de référence

Les commandes exécutées en CI sont définies dans les workflows versionnés. Les principales validations locales sont :

```bash
python3 tools/container_stack.py --check
python3 -m unittest discover -s tests -p 'test_container_stack.py' -v
python3 -m unittest discover -s tests -p 'test_apple_container_provider.py' -v
composer validate --strict
composer audit
composer cs
composer analyse
php bin/console modules:verifier
composer test
find wp-plugin -name '*.php' -print0 | xargs -0 -n1 php -l
```

La recette Nextcloud est lancée par `tests/e2e/nextcloud.sh` dans le workflow, avec les services et variables d'environnement éphémères définis par celui-ci.

## Sécurité et coût

- Les jobs de validation de PR ne disposent pas de permission d'écriture sur le dépôt.
- Les identifiants SQL de test sont éphémères et réservés aux services CI ; aucun secret de production n'est utilisé.
- La base MariaDB est isolée par job et initialisée avec des données de test.
- Les délais maximaux bornent les jobs, notamment la recette Nextcloud qui démarre plusieurs services.
- La CI n'utilise pas `pull_request_target` et ne publie pas d'artefact de release depuis une pull request.
- Les versions d'actions et de services sont déclarées dans les workflows et doivent être mises à jour de façon contrôlée.

## Limites et validations manuelles

Le provider Apple Container est testé avec un CLI simulé pour les tests unitaires ; cela ne valide pas le fonctionnement réel d'Apple Container sur macOS/Apple Silicon. Les tests de compatibilité physique, l'interface d'Orchard, les ports, les montages et les performances réels restent des validations locales.

La recette Nextcloud en CI apporte une preuve d'intégration sur la version et la configuration déclarées, pas une garantie sur toutes les installations Nextcloud. Les essais sur l'instance cible et la revue humaine avant publication restent nécessaires.
