# CHANGELOG.md

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/). Versions selon [SemVer](https://semver.org/lang/fr/). Le noyau et chaque module ont leur propre numéro de version ; ce fichier suit la version du portail (archive de distribution).

## [Non publié]

### Phase 2 — Installation et mise à jour
- Assistant d'installation web (`/install`) : vérification du serveur (PHP, extensions, droits sur `var/`, réécriture d'URL, HTTPS, protection des fichiers internes vérifiée par le navigateur), test de connexion à la base avec messages compréhensibles, association et fuseau horaire, compte administrateur (12 caractères minimum, confirmation), choix des modules.
- Exécution en dix étapes affichées, **reprenable** après un échec sans rejouer les étapes réussies ; écriture de `var/config.php` (0640) et de `var/installed.lock` ; assistant inaccessible ensuite.
- Refus d'installer sur une base contenant déjà un administrateur (pas de prise de contrôle si le verrou disparaît).
- Toute page mène à l'assistant tant que le portail n'est pas installé ; `/api/*` répond 503.
- Protection anti-CSRF des formulaires de l'assistant (double soumission par cookie).
- `bin/console install --admin <identifiant>` : même installation en ligne de commande.
- Page « Mise à jour en cours » (503) tant que des migrations attendent ; `/sante` reste disponible.
- Migration `core/0002_utilisateurs` (comptes ; clé étrangère `parametres.modifie_par`).
- « Installé » signifie désormais : `var/installed.lock` présent (ou `PORTAIL_INSTALLEE=1` pour les tests).
- `deploy.sh` : détection de l'installation par le verrou, tolérance aux fichiers de `var/` appartenant au serveur web. Logs créés en 0660.

### Phase 1 — Socle technique
- Noyau HTTP : point d'entrée unique `public/index.php`, requête/réponse, routeur (paramètres nommés, contraintes, groupes, 404/405), pipeline de middlewares, conteneur de services.
- En-têtes de sécurité sur toutes les réponses, y compris les pages d'erreur : CSP avec nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS en HTTPS.
- Pages d'erreur au gabarit du portail, sans trace en production, avec référence d'incident ; réponses JSON pour `/api/*` ; page « portail non installé ».
- Configuration `var/config.php` surchargée par les variables `PORTAIL_*`.
- Système de modules : découverte de `src/Modules/*/Module.php`, activation selon `parametres.modules.actifs`, résolution des dépendances et versions, agrégation des routes, permissions, matrice, menu et widgets.
- Persistance PDO (requêtes préparées, mode strict, UTC), migrations par composant (`migrations/core/`, `migrations/<module>/`) avec signalement des échecs partiels ; migration `core/0001_parametres`.
- Logs techniques quotidiens dans `var/logs/` avec masquage des secrets.
- Gabarits Twig (échappement automatique), traductions `translations/fr/core.php`, feuille de style mobile d'abord.
- `bin/console` (`migrate`, `migrations:etat`, `modules`, `version`), `deploy.sh` pour le VPS, `docker-compose.yml` (PHP 8.4 + Apache, MariaDB 10.11, Mailpit), exemple de VirtualHost Apache.
- Protection des dossiers hors `public/` par `.htaccess`, y compris quand la racine du projet est la racine web.
- Qualité : PHPUnit (71 tests), PHPStan niveau 6, PHP-CS-Fixer, GitHub Actions (PHP 8.2 et 8.4, MariaDB, `composer audit`).

### Phase 0 — Analyse et architecture (15 novembre 2026)
- Spécification fonctionnelle v2.1 : portail multi-modules à authentification unique, module Stock (objets unitaires, articles en quantité, vélos confiés, prêts, interventions, sorties).
- Architecture v1.1 : monolithe modulaire PHP 8.4 / MariaDB, rendu serveur + htmx, API publique, plugin WordPress d'affichage ; ADR 0001–0013.
- Modèle de données v1.1 : tables du noyau sans préfixe, tables du module Stock préfixées `stock_`.
- Documents de travail : `CLAUDE.md`, `SECURITY.md`, `INSTALLATION.md`, `ROADMAP.md`.
