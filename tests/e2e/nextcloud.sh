#!/usr/bin/env bash
# Recette du fournisseur d'identité contre un vrai Nextcloud (phase 24, ADR 0023).
#
# Usage : tests/e2e/nextcloud.sh <dossier de travail>
# Base du portail : PORTAIL_DB_DSN, PORTAIL_DB_UTILISATEUR, PORTAIL_DB_MOT_DE_PASSE (base vide, effacée).
# Nextcloud (server + 3rdparty) et user_oidc sont clonés depuis GitHub ; Nextcloud tourne sur SQLite.
set -euo pipefail

racine="$(cd "$(dirname "$0")/../.." && pwd)"
travail="$(mkdir -p "$1" && cd "$1" && pwd)"
version_nextcloud="${NEXTCLOUD_VERSION:-v35.0.3}"
version_user_oidc="${USER_OIDC_VERSION:-v8.13.0}"
version_talk="${TALK_VERSION:-v25.0.8}"
port_portail="${PORT_PORTAIL:-8097}"
port_nextcloud="${PORT_NEXTCLOUD:-8120}"
mot_de_passe='une phrase de passe solide'
export COMPOSER_ALLOW_SUPERUSER=1

nc="$travail/nextcloud"
if [[ ! -f "$nc/occ" ]]; then
    git clone --quiet --depth 1 --branch "$version_nextcloud" https://github.com/nextcloud/server.git "$nc"
    git -C "$nc" submodule update --quiet --init --depth 1 3rdparty
fi
oidc="$nc/apps/user_oidc"
if [[ ! -d "$oidc/lib/Vendor" ]]; then
    rm -rf "$oidc"
    git clone --quiet --depth 1 --branch "$version_user_oidc" https://github.com/nextcloud/user_oidc.git "$oidc"
    # Construction de l'application (dépendances préfixées par mozart), comme son paquet officiel.
    (cd "$oidc" && composer install --quiet --no-dev --no-scripts --prefer-dist \
        && composer bin mozart install --quiet && vendor/bin/mozart compose \
        && php scripts/fix-vendor-namespaces.php && composer dump-autoload --quiet)
fi

talk="$nc/apps/spreed"
if [[ ! -d "$talk/vendor" ]]; then
    rm -rf "$talk"
    git clone --quiet --depth 1 --branch "$version_talk" https://github.com/nextcloud/spreed.git "$talk"
    (cd "$talk" && composer install --quiet --no-dev --no-scripts --prefer-dist)
fi

echo "— Nextcloud $version_nextcloud (SQLite), user_oidc $version_user_oidc, Talk $version_talk"
rm -rf "$travail/nextcloud-data" "$nc/config/config.php"
occ() { php "$nc/occ" "$@"; }
occ maintenance:install --database sqlite --admin-user admin --admin-pass 'admin-nextcloud-essai' --data-dir "$travail/nextcloud-data" >/dev/null
occ app:enable user_oidc >/dev/null
occ app:enable spreed >/dev/null
occ config:system:set trusted_domains 1 --value=127.0.0.1 >/dev/null
occ config:system:set allow_local_remote_servers --value=true --type=boolean >/dev/null
# Essai local en HTTP (jamais en production : le portail exige HTTPS hors environnement dev).
occ config:app:set user_oidc allow_insecure_http --value=1 --type=boolean --lazy >/dev/null

echo "— Portail (copie de travail, base effacée)"
portail="$travail/portail"
rm -rf "$portail" && mkdir -p "$portail"
(cd "$racine" && tar --exclude=./var --exclude=./.git --exclude=./wp-plugin -cf - .) | (cd "$portail" && tar -xf -)
mkdir -p "$portail/var"
php -r '
    $pdo = new PDO(getenv("PORTAIL_DB_DSN"), getenv("PORTAIL_DB_UTILISATEUR"), getenv("PORTAIL_DB_MOT_DE_PASSE"));
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
'
PORTAIL_ADMIN_MOT_DE_PASSE="$mot_de_passe" php "$portail/bin/console" install --admin eric --environnement production --association 'Essai OIDC' --modules stock,messagerie >/dev/null
php -r '
    $pdo = new PDO(getenv("PORTAIL_DB_DSN"), getenv("PORTAIL_DB_UTILISATEUR"), getenv("PORTAIL_DB_MOT_DE_PASSE"));
    $h = password_hash($argv[1], PASSWORD_DEFAULT);
    foreach ([["benevole-oidc", "Bénévole OIDC", "contributeur"], ["lectrice-oidc", "Lectrice OIDC", "lecteur"]] as [$i, $n, $r]) {
        $pdo->prepare("INSERT INTO utilisateurs (identifiant, email, nom_affiche, mot_de_passe_hash, role, actif, doit_changer_mdp, version, cree_le, modifie_le) VALUES (?, ?, ?, ?, ?, 1, 0, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
            ->execute([$i, $i."@example.org", $n, $h, $r]);
    }
' "$mot_de_passe"

routeur="$travail/routeur.php"
cat > "$routeur" <<PHP
<?php
\$f = '$portail/public'.parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file(\$f)) { return false; }
require '$portail/public/index.php';
PHP

PORTAIL_APP_ENV=dev PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:$port_portail" -t "$portail/public" "$routeur" >"$travail/portail.log" 2>&1 &
pid_portail=$!
PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:$port_nextcloud" -t "$nc" >"$travail/nextcloud.log" 2>&1 &
pid_nextcloud=$!
trap 'kill $pid_portail $pid_nextcloud 2>/dev/null || true' EXIT
sleep 2

python3 "$racine/tests/e2e/nextcloud_oidc.py" "http://127.0.0.1:$port_portail" "http://127.0.0.1:$port_nextcloud" eric "$mot_de_passe" "php $nc/occ"
