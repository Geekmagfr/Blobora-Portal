# INSTALLATION.md — Installation, mise à jour, exploitation

**Projet :** Blobora · **Version :** 1.1 — 15 novembre 2026

Trois façons de faire tourner Blobora :

| Situation | Méthode | Section |
|---|---|---|
| Association sur hébergement mutualisé, sans accès shell | Archive ZIP + assistant web | §2, §3 |
| VPS de test ou de production avec accès SSH | Dépôt Git + `deploy.sh` | §4 |
| Développement local | Docker Compose (référence) ; Apple Container prévu comme provider macOS | §5 |

Les sections §6 à §9 (assistant, mise à jour, tâches planifiées, sauvegarde) s'appliquent à toutes.

## 1. Prérequis

| Composant | Minimum | Recommandé |
|---|---|---|
| Serveur web | Apache 2.4 avec `mod_rewrite` et `.htaccess` autorisé (`AllowOverride All`) | Apache 2.4 ; Nginx possible, configuration en annexe A |
| PHP | 8.2 | **8.4** |
| Extensions PHP | `pdo_mysql`, `mbstring`, `fileinfo`, `json`, `intl`, `iconv` (QR codes), `gd` **ou** `imagick`, `openssl` | idem + `opcache` |
| Base de données | MySQL 8.0 ou MariaDB 10.6 | MariaDB 10.11+ |
| Réglages PHP | `upload_max_filesize` et `post_max_size` ≥ 16 Mo (réglés par `public/.htaccess` avec mod_php et `public/.user.ini` avec PHP-FPM ; sinon dans `php.ini`, puis redémarrer Apache ou PHP-FPM), `memory_limit` ≥ 128 Mo | 256 Mo |
| HTTPS | Fortement recommandé (cookies `Secure`, caméra sur mobile exige HTTPS) | Certificat Let's Encrypt |
| Droits d'écriture | sur `var/` uniquement | |

L'assistant d'installation vérifie chacun de ces points et refuse de continuer si un prérequis bloquant manque.

## 2. Installation sur hébergement mutualisé (archive)

1. Télécharger depuis la page *Releases* du dépôt :
   - l'archive du portail, `blobora-X.Y.Z.zip`. Elle contient déjà `vendor/` ; `var/` n'y contient que sa protection, l'assistant crée le reste. Depuis la version 1.18, elle **ne contient aucun module** (ADR 0041) ;
   - l'archive de chaque module voulu, `blobora-<module>-X.Y.Z.zip` (par exemple `blobora-stock-1.10.0.zip`).

   (Elles sont construites par `bin/construire-archive X.Y.Z`, lancé automatiquement par GitHub à chaque étiquette `vX.Y.Z` ou `<module>-vX.Y.Z`, puis signées par le mainteneur.)
2. Décompresser localement l'archive du portail. Les modules : au choix,
   - laissez l'**assistant** les télécharger (section **Modules**, bouton **Voir les modules disponibles** : il faut que le serveur puisse joindre le catalogue en HTTPS) ;
   - ou décompressez **chaque archive de module dans le dossier `src/Modules/`** du portail (on obtient par exemple `src/Modules/Stock/module.json`) : l'assistant les proposera.
3. Déposer les fichiers par FTP/SFTP :
   - **Cas A (recommandé)** : la racine web de l'hébergement peut pointer vers un sous-dossier → déposer tout, faire pointer la racine vers `public/`.
   - **Cas B** : la racine web est imposée → déposer le contenu de `public/` à la racine et le reste dans un dossier frère ; le fichier `.htaccess` fourni pour ce cas interdit l'accès à `src/`, `var/`, `templates/`, `migrations/`, `vendor/`. Voir annexe B.
4. Créer une base de données et un utilisateur SQL depuis le panneau de l'hébergeur.
5. Ouvrir l'URL du site : l'assistant (§6) démarre.

## 3. Variante « tout dans la racine » : vérification

Après installation en cas B, vérifier que `https://votre-site/var/config.php` et `https://votre-site/src/` renvoient une erreur 403 ou 404. Si ce n'est pas le cas, l'hébergeur n'applique pas `.htaccess` : contacter son support ou passer au cas A. L'assistant effectue ce test et l'affiche dans ses résultats.

## 4. Déploiement par Git sur un VPS (Apache + PHP natifs)

Utilisé pour le VPS de test d'Eric ; convient aussi à une production administrée.

### 4.1. Préparation (une fois)

```bash
# Paquets (Debian/Ubuntu ; adapter sinon)
sudo apt install apache2 mariadb-server php8.4 php8.4-mysql php8.4-mbstring php8.4-intl php8.4-gd php8.4-xml php8.4-curl php8.4-zip git unzip
# Composer : installateur officiel, empreinte vérifiée (le paquet apt peut tirer une autre version de PHP)
cd /tmp && php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
[ "$(curl -fsSL https://composer.github.io/installer.sig)" = "$(php -r "echo hash_file('sha384', 'composer-setup.php');")" ] \
    && sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php && composer --version
sudo a2enmod rewrite headers
# Base
sudo mariadb -e "CREATE DATABASE blobora CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER 'portail'@'localhost' IDENTIFIED BY 'mot-de-passe-fort'; GRANT ALL ON blobora.* TO 'portail'@'localhost';"
# Votre compte dans le groupe du serveur web : deploy.sh et bin/console doivent pouvoir
# lire var/config.php et écrire dans var/, que l'assistant (exécuté par Apache) a créés.
sudo usermod -aG www-data $USER    # puis se déconnecter / reconnecter
```

Le dépôt étant **privé**, le serveur y accède par une **clé de déploiement** (clé SSH en lecture seule, limitée à ce dépôt) ; `deploy.sh` peut ensuite faire `git pull` sans demander de mot de passe :

```bash
# Clé dédiée (avec votre compte, pas root)
ssh-keygen -t ed25519 -f ~/.ssh/blobora -N "" -C "VPS blobora"
cat ~/.ssh/blobora.pub
# → GitHub : Settings du dépôt → Deploy keys → Add deploy key ; coller la clé,
#   NE PAS cocher « Allow write access ».
cat >> ~/.ssh/config <<'CONF'
Host github-portail
    HostName github.com
    User git
    IdentityFile ~/.ssh/blobora
    IdentitiesOnly yes
CONF
chmod 600 ~/.ssh/config
ssh -T github-portail      # répondre « yes » la première fois ; attendu : « Hi Geekmagfr/Blobora-Portal! »

# Code (le dossier cible doit être vide ou inexistant)
sudo mkdir -p /var/www/blobora && sudo chown $USER:www-data /var/www/blobora
git clone git@github-portail:Geekmagfr/Blobora-Portal.git /var/www/blobora
cd /var/www/blobora && ./deploy.sh
```

Si le dépôt devient public, `git clone https://github.com/Geekmagfr/Blobora-Portal.git` suffit. Message « ni ceci ni aucun de ses répertoires parents n'est un dépôt git » : le dossier n'a pas été obtenu par `git clone` (fichiers copiés à la main) ; le renommer puis cloner comme ci-dessus.

VirtualHost Apache : `DocumentRoot /var/www/blobora/public`, `AllowOverride All` sur ce dossier, HTTPS via certbot. Un exemple complet est dans `docs/apache-vhost.example.conf` (remplacer `portail.example.org` par le sous-domaine retenu).

Ouvrir ensuite l'adresse du site : l'assistant d'installation (§6) démarre. **Faites-le aussitôt après le déploiement** : tant que l'installation n'est pas terminée, toute personne qui atteint l'adresse peut la réaliser à votre place (voir `SECURITY.md §8`).

### Dépannage : « Extension PHP manquante pour la ligne de commande »

`deploy.sh` utilise le PHP de la **ligne de commande**, qui peut différer de celui d'Apache (l'assistant d'installation, lui, contrôle celui d'Apache) :

```bash
php -v                         # doit afficher 8.4 ; sinon :
sudo update-alternatives --set php /usr/bin/php8.4
php -m | grep -i fileinfo      # extension absente ? fileinfo, openssl et json sont dans php8.4-common :
sudo apt install --reinstall php8.4-common
sudo phpenmod -v 8.4 -s cli fileinfo
```

Le message de `deploy.sh` indique le paquet et la commande adaptés à la version détectée.

### 4.2. Tester une branche de phase

```bash
cd /var/www/blobora
git fetch && git checkout phase-06-objets
./deploy.sh
```

`deploy.sh` : `git pull` de la branche courante, `composer install --no-dev --optimize-autoloader`, `bin/console migrate` (si l'installation est faite), vidage du cache Twig, droits sur `var/`. Il refuse de s'exécuter si des modifications locales non commitées existent. **Lancé en root**, il termine en rendant toute l'arborescence du portail (code, `.git`, `vendor/`, `var/`) au compte du serveur web : variables `UTILISATEUR_WEB` et `GROUPE_WEB` en tête du script (défaut `www-data`). Pour les commandes lancées à la main en root, préférez `sudo -u www-data php bin/console …` : sinon les fichiers qu'elles créent appartiennent à root jusqu'au prochain `deploy.sh`.

### 4.3. Revenir à la version stable

```bash
git checkout main && ./deploy.sh
```

Une migration déjà appliquée par une branche de phase n'est pas annulée par un retour sur `main` : avant de tester une phase qui ajoute des migrations, faire une sauvegarde (§9) pour pouvoir revenir en arrière.

## 5. Développement local

Docker Compose est le moteur de référence et le seul parcours actuellement documenté comme opérationnel. Le support Apple Container est cadré dans [docs/ENVIRONNEMENTS_CONTENEURS.md](docs/ENVIRONNEMENTS_CONTENEURS.md) et sera livré après validation de son provider ; ne pas tenter de lancer directement ce fichier Compose avec le CLI Apple Container, qui ne fournit pas d'équivalent à `docker compose`.

```bash
git clone https://github.com/Geekmagfr/Blobora-Portal.git && cd blobora
docker compose up -d        # PHP-Apache 8.4 sur http://localhost:8080, MariaDB, Mailpit sur :8025
docker compose exec app composer install
docker compose exec app bin/console migrate
docker compose exec app composer verifier   # style + analyse statique + tests
```

Tant que l'assistant d'installation (phase 2) n'existe pas, l'instance Docker est déclarée installée par la variable `PORTAIL_INSTALLEE=1` et configurée par les variables `PORTAIL_DB_*` de `docker-compose.yml`. À partir de la phase 2 : ouvrir http://localhost:8080 pour l'assistant, ou `bin/console install --admin <nom> [--demo]`.

**Courriels en développement** : ajoutez à `environment` du service `app` les variables suivantes pour que les courriels arrivent dans Mailpit (http://localhost:8025) au lieu de partir :

```yaml
      PORTAIL_COURRIEL_HOTE: mail
      PORTAIL_COURRIEL_PORT: "1025"
      PORTAIL_COURRIEL_SECURITE: aucune
      PORTAIL_COURRIEL_EXPEDITEUR: portail@exemple.test
```

Commandes utiles :

```bash
bin/console migrate            # applique les migrations en attente
bin/console migrations:etat    # état des migrations
bin/console modules            # modules disponibles et actifs
composer test                  # PHPUnit (tests d'intégration ignorés si la base de test est absente)
composer analyse               # PHPStan niveau 6
composer cs / composer cs-fix  # style PSR-12 / Symfony
```

## 6. Assistant d'installation

Déclenché automatiquement tant que `var/installed.lock` n'existe pas.

| Étape | Contenu |
|---|---|
| 1. Prérequis | Version PHP, extensions, droits d'écriture sur `var/`, `mod_rewrite`, HTTPS, test d'accès à `var/` depuis le web (doit échouer). Bloquant ou avertissement selon le point. |
| 2. Base de données | Hôte, port, base, utilisateur, mot de passe. Bouton **Tester la connexion** → « Connexion réussie » ou message d'erreur compréhensible, sans détail technique (détail dans les logs). |
| 3. Association et administrateur | Nom de l'association, fuseau horaire, identifiant et mot de passe de l'administrateur (12 caractères minimum, confirmation). |
| 4. Modules et démo | Modules à activer (tous ceux disponibles sont cochés par défaut ; aucun avant la phase 5) ; case « Charger les données de démonstration » (désactivée tant qu'aucun module ne fournit de jeu de démonstration, phase 20). |
| 5. Exécution | Liste d'étapes, chacune marquée *Fait*, *Déjà fait*, *Sans objet*, *Échec* ou *Non réalisé* : connexion à la base (et refus si elle contient déjà un administrateur) → écriture de `var/config.php` (droits `0640`) → migrations du noyau → migrations des modules choisis → administrateur → valeurs initiales → dossiers de données → démo → contrôle final → écriture de `installed.lock`. |
| 6. Fin | « Installation terminée » et bouton **Accéder au portail**. À partir de la phase 3, il mène à la page de connexion. |

Toute page du portail mène à l'assistant tant qu'il n'est pas installé (`/api/*` répond 503 en JSON). Une fois `var/installed.lock` écrit, l'adresse `/install` n'existe plus.

En cas d'échec à une étape : l'étape fautive et un message clair sont affichés, les détails vont dans `var/logs/install-AAAA-MM-JJ.log`, et l'assistant propose de **réessayer** : les étapes réussies (notées dans `var/install-progression.json`) ne sont pas rejouées, à condition d'utiliser la même base et le même identifiant administrateur.

Les mots de passe de l'administrateur ne sont jamais réaffichés dans le formulaire ; celui de la base l'est, pour éviter de le ressaisir après « Tester la connexion ».

### En ligne de commande

```bash
PORTAIL_DB_DSN="mysql:host=localhost;port=3306;dbname=blobora;charset=utf8mb4" \
PORTAIL_DB_UTILISATEUR=portail PORTAIL_DB_MOT_DE_PASSE='…' \
php bin/console install --admin eric --environnement production --association "Léognan en transition" [--modules stock] [--fuseau Europe/Paris]
```

`--environnement` vaut `production`, `preproduction`, `recette`, `qualification` ou `developpement` (§ 7 ter). Sans cette option, la commande prend `PORTAIL_ENVIRONNEMENT`, ou `developpement` si `PORTAIL_APP_ENV=dev` ; sinon elle refuse d'installer.

Le mot de passe de l'administrateur est lu dans la variable `PORTAIL_ADMIN_MOT_DE_PASSE` ou demandé sur l'entrée standard (jamais en argument, il serait visible dans la liste des processus). Mêmes étapes, même reprise que l'assistant.

## 7. Mise à jour

### Depuis l'interface (portail installé par archive, depuis la 1.19)

**Paramètres généraux → Modules → Mettre à jour le portail** (administrateur) : contrôles, sauvegarde automatique de la base et du code, remplacement, migrations, retour arrière automatique en cas d'échec. Détail : aide en ligne **Mettre à jour le portail**, `docs/specifications/mises-a-jour.md`.

- Le serveur web doit pouvoir **écrire dans tout le dossier du portail** (pas seulement `var/`), puisque c'est lui qui remplace le code. Sur un mutualisé, PHP tourne en général avec votre compte FTP : rien à faire. Sinon : `chown -R <compte>:www-data` et `chmod -R g+w` sur le dossier du portail.
- Une installation **par Git** n'a pas ce bouton : elle se met à jour avec `git pull && ./deploy.sh`.
- Pour l'interdire sur un serveur : `'mises_a_jour' => ['installer' => false]` dans `var/config.php` (ou `PORTAIL_MISES_A_JOUR_INSTALLER=false`).
- Les **modules officiels** se mettent à jour de la même façon (bouton **Mettre à jour** sur leur carte, **Tout mettre à jour**), et s'installent depuis l'onglet **Disponibles**. Les modules d'autres auteurs (`extensions/`) se mettent encore à jour à la main.

**Essai sur un VPS déployé par Git** (`bin/essai-mise-a-jour`) : le script installe, à partir de l'archive, une copie d'essai du portail dans un dossier séparé, construit une fausse version suivante signée avec une **clé de test**, et la publie avec un catalogue de test dans un dossier servi en HTTPS. Il affiche ensuite les dernières étapes (site Apache, base vide, réglage `mises_a_jour` de `var/config.php`). Le portail de production et le catalogue officiel ne sont pas touchés.

```bash
cd /var/www/portailasso                      # copie Git, sur la branche à tester
bin/essai-mise-a-jour /var/www/blobora-essai /var/www/blobora-catalogue/essai https://blobora.geekmag.fr/essai
```

### À la main

1. Sauvegarder (§9).
2. Remplacer les fichiers par ceux de la nouvelle version, ou `git pull` + `./deploy.sh` (Git). Ne jamais écraser `var/`. Par archive (depuis la 1.18, ADR 0041) :
   - **portail** : remplacer tout, **sauf** `var/`, `extensions/` et `src/Modules/` (qui contient vos modules) ;
   - **module** : supprimer le dossier `src/Modules/<Nom>/`, puis y décompresser `blobora-<module>-X.Y.Z.zip`. Un module se remplace toujours en entier, jamais fichier par fichier ;
   - **passage de la 1.17 à la 1.18** : remplacer le portail **et chaque module installé** (les modules d'avant la 1.18 rangeaient leurs fichiers ailleurs). Les anciens dossiers `migrations/<module>/`, `templates/modules/` et `translations/fr/<module>.php` ne servent plus : vous pouvez les supprimer.
3. Tant que des migrations attendent (noyau ou module actif), le portail affiche une page « Mise à jour en cours » (HTTP 503, `/sante` reste disponible). Appliquer les migrations :
   - **par Git** : `./deploy.sh` les applique automatiquement ;
   - **sinon** : `php bin/console migrate` si vous avez un accès SSH ;
   - **sans accès shell** (hébergement mutualisé) : l'écran web **Mettre à jour**, réservé à l'administrateur connecté, arrive avec la phase 3. Il listera les migrations en attente par composant, rappellera la sauvegarde, puis les appliquera.

   Chaque migration appliquée est tracée dans `var/logs/`.
4. Lire `CHANGELOG.md` pour les changements de comportement.

Les migrations ne sont jamais destructrices sans mention explicite dans `CHANGELOG.md`.

### Savoir qu'une version est disponible (depuis la version 1.17)

Une fois par jour, la tâche `core.modules.versions` lit le catalogue signé des versions (`https://blobora.geekmag.fr/catalogue.json`, puis GitHub en secours) et l'annonce dans *Paramètres → Modules* (badge, onglet **Mises à jour**) et dans l'« À faire » de l'administrateur. Rien n'est installé automatiquement.

- Elle passe par le cron ou l'adresse secrète des tâches, jamais pendant la connexion d'une personne.
- Elle révèle l'adresse IP du serveur aux hébergeurs du catalogue. Pour la couper : `'mises_a_jour' => ['verifier' => false]` dans `var/config.php`, ou `PORTAIL_MISES_A_JOUR_VERIFIER=false`.
- Un miroir peut remplacer les adresses (`'mises_a_jour' => ['catalogue' => ['https://…/catalogue.json']]`) ; la signature reste vérifiée avec la clé publique du projet.

### Activer un module sur un portail déjà installé

Exemple : le module **Stock**, arrivé avec la phase 5, sur un portail installé avant lui.

- **Par l'écran** : *Paramètres → Modules*, cocher le module, *Enregistrer les modules*. Le portail passe en maintenance et l'écran **Mettre à jour** s'ouvre : se réauthentifier, appliquer.
- **En ligne de commande** : `php bin/console modules:activer stock` puis `php bin/console migrate`.

Désactiver un module masque ses menus et ses pages ; ses tables et ses données restent en place.

### Caisse (phase 32)

Le module **Caisse** s'active comme les autres : *Paramètres → Modules*, ou `php bin/console modules:activer caisse` puis `php bin/console migrate`. Ensuite, dans **Administration → Caisse** :
- vérifier avec la personne qui tient les comptes les **comptes** proposés : caisse 530, chèques à encaisser 5112, banque 512, et pour les natures don 754, participation 706, vente 707, cotisation 756 ;
- ajouter une caisse par endroit où l'argent attend (atelier, fête…) ;
- régler le seuil de remise en banque (300 € par défaut).

La comptabilité elle-même se tiendra dans Paheko. En attendant la passerelle (phase 35), **Caisse → Export comptable (CSV)** donne les écritures de la période.

### Comptabilité dans Paheko (phase 35)

1. **Installer Paheko** sur le VPS, sur son sous-domaine en HTTPS. Page de téléchargement : <https://fossil.kd2.org/paheko/>. Guide pour Debian et Ubuntu : <https://fossil.kd2.org/paheko/wiki?name=Installation+sous+Debian-Ubuntu>. Ajouter `/var/lib/paheko` aux sauvegardes.
2. Dans Paheko :
   - créer l'association et le compte du trésorier ;
   - choisir le **plan comptable associatif (révision 2025)** et ouvrir l'**exercice** en cours ;
   - créer un **identifiant d'API** (Configuration → Fonctions avancées → API) avec le droit « Peut lire et modifier les données ». Recopier le mot de passe, affiché une seule fois.
3. Dans le portail, **Administration → Caisse → Comptabilité (Paheko)** :
   - adresse, identifiant, mot de passe d'API, date de début des envois ;
   - **Vérifier la connexion** : exercices ouverts, comptes présents ;
   - faire vérifier les comptes par la personne qui tient les comptes, puis **Valider et commencer les envois**.
4. Les écritures partent juste après chaque opération. Si Paheko ne répond pas, la boîte d'envoi réessaie, puis la tâche « réémettre vers Paheko » prend le relais (toutes les heures). Les écritures en erreur apparaissent dans « À faire » et dans la liste des envois, avec **Renvoyer**.
5. *(Facultatif, non testé)* Paheko sait se connecter à un fournisseur OpenID Connect (constantes `OIDC_CLIENT_*` de son `config.local.php`). Le portail pourrait donc servir de connexion unique, comme pour Nextcloud.

### Adhérents (phase 33)

Le module **Adhérents** demande le module **Caisse** : activez la Caisse d'abord, puis `php bin/console modules:activer adherents` et `php bin/console migrate`, ou passez par *Paramètres → Modules*. Dans **Administration → Adhérents**, saisissez ensuite le **montant** du tarif « Adhésion individuelle ». Il est créé sans montant.

## 7 ter. Environnement du portail : production ou copie d'essai (depuis la 1.24)

Chaque portail déclare dans `var/config.php` s'il est le **portail réel** ou une **copie d'essai** (spécification `docs/specifications/environnements.md`, ADR 0043). Hors production, il ne joint jamais une vraie personne : courriels redirigés vers une adresse de contrôle, envois vers Paheko et Talk retenus, documents « SPÉCIMEN », pages non indexées, bandeau de couleur sur chaque page.

```php
'environnement' => [
    'nom' => 'recette',                              // production | preproduction | recette | qualification | developpement
    'courriel_controle' => 'essais@exemple.org',     // facultatif : reçoit tous les courriels hors production
    // 'effets' => ['courriel' => 'reel'],           // facultatif : surcharge d'un effet (reel | simule | bloque)
],
```

Variables équivalentes : `PORTAIL_ENVIRONNEMENT`, `PORTAIL_ENVIRONNEMENT_COURRIEL_CONTROLE`. Un nom inconnu (ou accentué) empêche le portail de démarrer, avec la raison dans `var/logs/`.

- **Nouvelle installation** : l'assistant (ou `bin/console install --environnement …`) écrit la clé.
- **Portail installé avant la 1.24** : l'écran **Mettre à jour le portail** pose la question une seule fois, puis réécrit `var/config.php` en gardant tout le reste (copie de l'original dans `var/config.php.avant-environnement`). Si le fichier n'est pas modifiable, le portail est considéré comme la production et la page Maintenance indique la ligne à ajouter.
- **VPS mis à jour par `deploy.sh`** : `php bin/console environnement:declarer recette --courriel-controle essais@exemple.org` (ou `production`). `deploy.sh` le rappelle tant que la clé manque.
- **Changer d'environnement** : modifier `var/config.php` (jamais depuis l'interface), ou `environnement:declarer <nom> --forcer`.

Une recette montée en restaurant une sauvegarde de la production (§ 9.4) garde sa propre configuration : déclarez-la en `recette` **avant** de restaurer la base, pour qu'aucun courriel ni envoi ne parte.

## 7 bis. Modules d'autres auteurs (`extensions/`)

Depuis la 1.13, un module qui n'est pas livré avec le portail se dépose dans **`extensions/<id>/`**, à la racine du portail, par FTP ou avec Git. Ce dossier est hors de la racine web, n'est jamais remplacé par une mise à jour et n'est pas suivi par Git.

Depuis la 1.23, une installation par archive peut aussi **téléverser** l'archive `.zip` d'un module : **Paramètres généraux → Modules → Ajouter un module**. L'archive doit être signée par un auteur approuvé dans **Auteurs de confiance** (ou par le projet, pour un module officiel : c'est la façon d'installer un module officiel quand le serveur ne joint pas le catalogue). Un module dont l'auteur publie un catalogue signé se met ensuite à jour d'un clic, depuis sa carte.

1. Déposez le dossier du module, par exemple `extensions/parrainage/`.
2. Dans **Administration → Paramètres généraux → Modules**, le module apparaît inactif. **Aucun de ses fichiers PHP n'est lu** tant qu'il n'est pas **accepté**.
3. **Accepter…** demande votre mot de passe, puis l'activation suit comme pour tout module.
4. **Sauvegarde** : copiez `extensions/` avec `var/` (§9).

Pour interdire ces modules sur un hébergement, ajoutez `'tiers' => false` dans le tableau `'modules'` de `var/config.php` : ils sont alors affichés, jamais chargés. Détails dans l'aide en ligne : *Modules d'autres auteurs*.

## 8. Tâches planifiées

Le portail fait régulièrement du ménage (sessions fermées et tentatives de connexion de plus de 30 jours ; plus tard : corbeille, fichiers orphelins, retards de prêt…). Trois façons de les déclencher, dans l'ordre de préférence :

1. **Cron du serveur (VPS, recommandé)** — aucune adresse secrète n'est exposée. Ouvrir la crontab de l'utilisateur du serveur web :

   ```bash
   sudo crontab -u www-data -e
   ```

   et ajouter la ligne affichée dans *Paramètres → Tâches automatiques* (chemin adapté à l'installation) :

   ```
   7 * * * * php /var/www/blobora/bin/console taches >/dev/null 2>&1
   ```

   Les tâches dues s'exécutent toutes les heures. Pour tout lancer à la main : `php bin/console taches --toutes --verbeux`.

2. **Adresse secrète (hébergement mutualisé sans cron)** — *Paramètres → Générer une adresse secrète* affiche **une seule fois** une adresse `https://votre-site/cron/<jeton>` à appeler toutes les heures par un service de cron externe (exemple : `0 * * * * curl -fsS https://votre-site/cron/<jeton> >/dev/null`). Seule une empreinte du jeton est conservée ; en générer une nouvelle invalide l'ancienne. Attention : l'adresse complète apparaît dans le journal d'accès du serveur web.

3. **Mode paresseux (filet de sécurité)** — si rien n'a tourné depuis 24 heures, les tâches s'exécutent à la connexion d'un gestionnaire ou d'un administrateur.

Chaque exécution est tracée (date, tâche, déclencheur, résultat) dans *Paramètres → Tâches automatiques* ; le bouton *Exécuter toutes les tâches maintenant* les lance immédiatement.

**Poste de développement (`docker compose`)** : le service facultatif `planificateur` lance `bin/console taches` toutes les heures, comme le cron d'un serveur. Il est nécessaire pour les tâches qui contactent un serveur extérieur, jamais lancées à la connexion (par exemple le renouvellement du catalogue par le module Gestion du catalogue) :

```bash
docker compose --profile planificateur up -d
```

## 8 bis. Plugin WordPress (catalogue sur le site de l'association)

1. Sur le portail : **Paramètres → Consultation publique** → cocher « Activer », choisir les destinations publiées, Enregistrer.
2. Récupérer l'archive `portail-asso-wp-X.Y.Z.zip` jointe à la release GitHub (ou, depuis le dépôt : `cd wp-plugin && zip -r portail-asso-wp.zip portail-asso-wp`).
3. WordPress : **Extensions → Ajouter → Téléverser une extension**, choisir l'archive, Activer.
4. **Réglages → Blobora** : adresse du portail (`https://portail.mon-asso.fr`), durée du cache (5 minutes), puis « Tester la connexion ».
5. Sur une page : bloc « Catalogue Blobora », ou shortcode `[pa_stock liste="vente" filtres="oui"]` (attributs : `liste`, `famille`, `categorie`, `taille`, `colonnes`, `par_page`, `filtres`).

Le plugin interroge l'API depuis le serveur WordPress : aucun réglage CORS n'est nécessaire. Il fonctionne avec WordPress 6.0 ou plus et PHP 7.4 ou plus.

## 8 ter. Connexion à Nextcloud par le portail (fournisseur d'identité)

Le portail doit être servi en **HTTPS**. Côté **portail** :

1. **Paramètres → Applications connectées → Nouvelle application** : nom (« Nextcloud — messagerie »), adresse de retour `https://<votre-nextcloud>/apps/user_oidc/code` (ou `…/index.php/apps/user_oidc/code` si Nextcloud n'a pas d'adresses « propres »), rôle minimal (Bénévole par défaut).
2. Recopier l'**adresse de découverte**, l'**identifiant** et le **secret** affichés : le secret ne sera plus jamais montré.

Côté **Nextcloud** (administrateur, une fois) :

```bash
sudo -u www-data php occ app:install user_oidc        # « OpenID Connect user backend »
sudo -u www-data php occ user_oidc:provider portail \
    --clientid='<identifiant>' --clientsecret='<secret>' \
    --discoveryuri='https://<portail>/.well-known/openid-configuration' \
    --mapping-display-name=name --mapping-email=email \
    --scope='openid email profile groups' --group-provisioning=1 --mapping-groups=groups
```

**Groupes** (phase 25) : à chaque connexion, Nextcloud reçoit les groupes du membre (un par rôle, et les groupes libres de Paramètres → Groupes), affichés avec le préfixe (« LET — Bénévoles »). Créez dans Talk des conversations **réservées à ces groupes**. Ne réglez **pas** de « liste blanche de groupes » (`--group-whitelist-regex`) : avec les identifiants uniques de `user_oidc`, elle empêche Nextcloud de retirer un membre d'un groupe qu'il a quitté dans le portail. Seuls les comptes créés par le portail reçoivent ces groupes ; les autres communautés ne sont pas touchées.

**Déconnexion à distance** : dans le portail, fiche de l'application, « Adresse de déconnexion » = `https://<votre-nextcloud>/apps/user_oidc/backchannel-logout/portail` (le dernier mot est l'identifiant choisi dans `occ user_oidc:provider` ; ajoutez `/index.php` si votre Nextcloud l'utilise dans ses adresses). Désactiver, anonymiser ou rétrograder un compte, lui donner un mot de passe provisoire ou fermer ses sessions ferme alors aussitôt ses sessions Nextcloud. Le portail doit pouvoir joindre Nextcloud (extension PHP `curl`, ou `allow_url_fopen`).

Le bouton « Se connecter avec portail » apparaît sur la page de connexion de Nextcloud ; la connexion locale et les autres comptes restent inchangés (instance partagée : ne pas imposer la redirection automatique). 
Si Nextcloud et le portail sont sur le **même serveur** et que Nextcloud refuse d'appeler le portail (adresse locale), ajouter `'allow_local_remote_servers' => true` dans `config/config.php` de Nextcloud. La recette automatisée (`tests/e2e/nextcloud.sh`) rejoue tout ce parcours contre un vrai Nextcloud.

## 8 bis bis. Courriels (phase 54)

Depuis la version 1.19, le portail peut envoyer des courriels pour le compte des modules (ADR 0042). Réglage dans **Administration → Paramètres généraux → Courriels** : adresse de l'expéditeur, serveur SMTP (adresse, chiffrement STARTTLS ou TLS, port, identifiant, mot de passe) ou fonction d'envoi de l'hébergement, puis **Envoyer un courriel de test**. Les courriels partent juste après l'action qui les déclenche ; ceux qui échouent sont réessayés par la tâche planifiée « Courriels » (section 8) pendant 24 h.

Sur un VPS, vous pouvez fixer ces réglages dans `var/config.php` plutôt que dans l'interface (l'écran passe alors en lecture seule) :

```php
'courriel' => [
    'hote' => 'smtp.exemple.fr',
    'port' => 587,
    'securite' => 'tls',          // tls (STARTTLS), ssl (TLS implicite) ou aucune
    'identifiant' => 'portail@exemple.fr',
    'mot_de_passe' => '…',
    'expediteur' => 'portail@exemple.fr',
    'expediteur_nom' => 'Portail',
    // 'mode' => 'php',           // fonction mail() de l'hébergement au lieu de SMTP
],
```

Les mêmes valeurs peuvent venir des variables d'environnement `PORTAIL_COURRIEL_HOTE`, `_PORT`, `_SECURITE`, `_IDENTIFIANT`, `_MOT_DE_PASSE`, `_EXPEDITEUR`, `_EXPEDITEUR_NOM` et `_MODE`.

## 8 quater. Messagerie (Nextcloud Talk)

1. **Paramètres → Modules** : activer **Messagerie**, appliquer la mise à jour de la base si le portail la demande.
2. **Paramètres → Messagerie** (lien sous la liste des modules) :
   - adresse de Nextcloud (`https://cloud.exemple.fr`, sans `/index.php`) et nom du robot ;
   - **Générer le secret du robot** : recopier aussitôt les trois commandes affichées (le secret n'est plus jamais montré) et les lancer sur le serveur Nextcloud — `talk:bot:install`, `talk:bot:list` pour le numéro du robot, `talk:bot:setup <numéro> <jeton>` pour chaque conversation destinataire (le jeton est la fin de l'adresse de la conversation, après `/call/`) ;
   - **Notifications** : cocher « Objet confié à l'atelier » et coller l'adresse de la conversation ;
   - **Message d'essai** pour vérifier.
3. **Talk affiché dans le portail** (phase 30, ADR 0028). Quand on touche « Messagerie », Talk s'ouvre **dans** le portail : l'en-tête et la barre du bas restent visibles. Il faut :
   - **un domaine commun.** Nextcloud et le portail doivent être des sous-domaines du même domaine (`fichiers.lestransitionneurs.fr` et `leognanentransition.lestransitionneurs.fr`). Sinon, les navigateurs (Safari d'abord) bloquent les cookies de Nextcloud dans le cadre, et la connexion échoue ;
   - **l'autorisation côté Nextcloud.** Par défaut, Nextcloud refuse d'être affiché dans un autre site (`frame-ancestors 'self'`), et aucun réglage de son interface ne le change. Dans la configuration Apache **du site Nextcloud** (bloc `<VirtualHost *:443>` de `fichiers…`), ajoutez ces lignes, en mettant l'adresse de **votre** portail ; Paramètres → Messagerie les affiche déjà remplies :
     ```apache
     <IfModule mod_headers.c>
         Header edit Content-Security-Policy "frame-ancestors 'self'" "frame-ancestors 'self' https://leognanentransition.lestransitionneurs.fr"
         Header always edit Content-Security-Policy "frame-ancestors 'self'" "frame-ancestors 'self' https://leognanentransition.lestransitionneurs.fr"
     </IfModule>
     ```
     puis `sudo a2enmod headers && sudo apachectl configtest && sudo systemctl reload apache2`. Seul le portail est autorisé : les autres sites et les autres communautés ne voient aucun changement. L'en-tête `X-Frame-Options: SAMEORIGIN` de Nextcloud peut rester : les navigateurs l'ignorent dès que `frame-ancestors` est présent. La vue d'ensemble de sécurité de Nextcloud peut signaler l'en-tête modifié : c'est attendu.
     Avec **nginx**, il faut remplacer l'en-tête au lieu de le modifier : `fastcgi_hide_header Content-Security-Policy;` puis `add_header Content-Security-Policy "<politique de Nextcloud avec frame-ancestors 'self' https://votre-portail>" always;`. La politique exacte se lit avec `curl -sI https://votre-nextcloud/index.php/login`.
   - **la vérification.** Dans **Paramètres → Messagerie → Affichage dans le portail**, le bouton **Vérifier l'affichage dans le portail** lit les en-têtes de Nextcloud et dit si c'est bon.
   - **(facultatif) le numéro du fournisseur**, à noter au même endroit : la colonne `ID` de `occ user_oidc:provider`. Avec lui, la connexion par le portail se fait toute seule dans le cadre, sans la page de connexion de Nextcloud.
   - **l'autre choix**, au même endroit : « Le portail ouvre Nextcloud à la place de la page », comme avant la 1.4. Les notifications sur téléphone restent celles de l'application Nextcloud Talk.
4. Les notifications partent juste après chaque enregistrement ; en cas d'échec (Nextcloud injoignable, robot non activé), la tâche « Envoi des notifications » réessaie toutes les 5 minutes pendant 24 h. Sur un mutualisé, le déclenchement par le serveur (cron) est conseillé, sinon les réessais n'ont lieu qu'aux passages d'un administrateur.

## 9. Sauvegarde et restauration

### 9.1. Que sauvegarder

À sauvegarder **ensemble et au même moment** (une base sans ses photos, ou l'inverse, donne des photos introuvables ou des fichiers orphelins) :

| Quoi | Où | Contient |
|---|---|---|
| Base de données | serveur SQL | fiches, prêts, journal, comptes, paramètres |
| Données et photos | `var/uploads/` | photos ré-encodées et miniatures, logo |
| Configuration | `var/config.php` | accès à la base, clé de l'application : **secrets, à protéger** |
| Modules d'autres auteurs | `extensions/` | modules installés à la main (§7 bis), s'il y en a |

`var/installed.lock`, `var/cache/` et `var/logs/` ne sont pas nécessaires : le verrou se recrée à la main (`touch var/installed.lock`), le cache se reconstruit seul.

Fréquence conseillée : quotidienne pour la base (quelques Mo), hebdomadaire pour les photos, à chaque modification pour la configuration. Gardez plusieurs générations (7 jours, 4 semaines) et au moins une copie **hors du serveur**.

### 9.2. Sauvegarde sur un VPS

```bash
cd /var/www/portailasso
JOUR=$(date +%F)
mkdir -p ~/sauvegardes
# Base : cohérente sans bloquer le portail (InnoDB)
sudo mysqldump --single-transaction --routines --default-character-set=utf8mb4 NOM_BASE > ~/sauvegardes/portail-$JOUR.sql
# Photos et configuration
tar czf ~/sauvegardes/fichiers-$JOUR.tar.gz -C var uploads config.php
chmod 600 ~/sauvegardes/*-$JOUR.*
```

Pour l'automatiser, ces lignes vont dans un script lancé chaque nuit par la crontab de votre compte (`crontab -e`, par exemple `30 3 * * * ~/sauvegarde-portail.sh`), suivi d'une copie hors du serveur (`rsync`, `rclone`…). Le nom de la base est dans `var/config.php` (ligne `dsn`).

### 9.3. Sauvegarde sur un hébergement mutualisé

1. **Base** : outil de sauvegarde de l'hébergeur, ou phpMyAdmin → Exporter (format SQL, méthode rapide).
2. **Photos et configuration** : télécharger par FTP le dossier `var/uploads/` et le fichier `var/config.php`.

### 9.4. Restauration

1. Déployer la **même version** du code que celle sauvegardée (`git checkout vX.Y.Z` ou archive de cette version). Ne jamais restaurer une base plus récente que le code ; pour passer à une version plus récente, restaurer d'abord, puis mettre à jour (§ 7).
2. Recréer une base vide et importer la sauvegarde :
   ```bash
   sudo mysql -e "CREATE DATABASE NOM_BASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   sudo mysql NOM_BASE < ~/sauvegardes/portail-AAAA-MM-JJ.sql
   ```
   (mutualisé : phpMyAdmin → Importer). Redonner ses droits à l'utilisateur SQL du portail s'il a fallu le recréer.
3. Restaurer les fichiers et le verrou :
   ```bash
   tar xzf ~/sauvegardes/fichiers-AAAA-MM-JJ.tar.gz -C var
   touch var/installed.lock
   sudo chown -R www-data:www-data var && sudo chmod -R g+w var
   ```
4. `php bin/console migrate` (rien à faire si la version est la même), puis se connecter en administrateur.
5. **Paramètres → Maintenance** : tous les contrôles doivent être « Cohérent ». Sinon :
   - *Photos et fichiers introuvables* : la sauvegarde de `var/uploads/` est incomplète ou plus ancienne que la base ; la restaurer à nouveau, ou « Réparer » pour retirer ces photos de leurs fiches ;
   - *Fichiers orphelins* : fichiers plus récents que la base ; ils seront supprimables après le délai de grâce de 7 jours ;
   - *Disponibilité*, *quantités*, *compteurs* : « Réparer » (ou attendre la maintenance quotidienne).

### 9.5. S'entraîner

Restaurer une sauvegarde sur une base et un dossier de test (procédure ci-dessus, nom de base différent) au moins une fois par an, et après chaque changement d'hébergement : une sauvegarde jamais relue n'est pas une sauvegarde.

## 9 bis. Maintenance

**Paramètres → Maintenance** (administrateur) :

- **Informations** : versions du portail, des modules, de PHP et de la base ; nombre et taille des fichiers ; espace libre.
- **Contrôles de cohérence**, refaits à chaque ouverture : photos introuvables sur le disque, compteurs d'utilisation des fichiers, disponibilité des objets, quantités de pièces, photos de fiches disparues. Les trois caches (compteurs, disponibilités, quantités) sont corrigés chaque jour par la tâche « Maintenance quotidienne » ; les autres se réparent d'un clic, avec journalisation.
- **Fichiers orphelins** : fichiers que plus rien n'utilise, recherchés chaque jour ; supprimables par l'administrateur, avec confirmation, **7 jours** après leur détection, et journalisés. Les fichiers cachés (`.htaccess`…) sont ignorés.
- **Tâches automatiques** : dernières exécutions (réglages dans Paramètres → Tâches automatiques).

En ligne de commande, `php bin/console stock:verifier-disponibilites [--corriger]` et `php bin/console stock:recalculer-quantites [--corriger]` font les mêmes contrôles pour le Stock.

## 10. Désinstallation

Supprimer les fichiers, la base et `var/`. Pour désactiver un seul module sans perdre ses données : *Paramètres → Modules*. La suppression des tables d'un module est une action explicite de l'administrateur, précédée d'une sauvegarde.

---

## Annexe A — Nginx

Exemple dans `docs/nginx.example.conf` : `root …/public`, `try_files $uri /index.php$is_args$args`, blocage de tout chemin hors `public/`.

## Annexe B — `.htaccess` pour la variante « tout dans la racine »

Fourni dans `docs/htaccess-racine.example` : réécriture vers `index.php`, `Require all denied` sur `src/`, `var/`, `templates/`, `migrations/`, `vendor/`, `tests/`, et sur tout fichier commençant par un point.
