#!/usr/bin/env bash
# Blobora — déploiement sur un VPS (Apache + PHP natifs), voir INSTALLATION.md §4.
#
#   ./deploy.sh              met à jour la branche courante et applique les migrations
#   ./deploy.sh --sans-pull  n'interroge pas GitHub (code déjà à jour)
#
# Variables : UTILISATEUR_WEB et GROUPE_WEB (défaut www-data, voir ci-dessous), PHP (défaut php),
# COMPOSER (défaut composer).
#
# Lancé en root, le script rend à la fin toute l'arborescence du portail (code, .git, vendor/,
# var/) au compte du serveur web : les fichiers écrits par root (git pull, composer, migrations,
# journaux) resteraient sinon illisibles ou non modifiables par Apache.
# S'arrête au premier échec avec un code de retour non nul.
#
# Tout le script est dans la fonction principal(), appelée à la dernière ligne :
# bash lit ainsi le fichier en entier avant de l'exécuter, et un « git pull » qui
# modifie deploy.sh ne peut pas perturber l'exécution en cours. Si deploy.sh a
# changé, sa nouvelle version est relancée.

set -euo pipefail

# Compte et groupe du serveur web : propriétaires de toute l'arborescence après le déploiement.
UTILISATEUR_WEB="${UTILISATEUR_WEB:-www-data}"
GROUPE_WEB="${GROUPE_WEB:-www-data}"

etape() { printf '\n==> %s\n' "$1"; }
echec() { printf '\n✗ %s\n' "$1" >&2; exit 1; }

# Paquet Debian/Ubuntu contenant une extension PHP (fileinfo, openssl et json
# sont livrées avec php<version>-common).
paquet_extension() {
    local version="$1" extension="$2"
    case "$extension" in
        pdo_mysql) echo "php${version}-mysql" ;;
        fileinfo|openssl|json) echo "php${version}-common" ;;
        *) echo "php${version}-${extension}" ;;
    esac
}

verifier_outils() {
    etape "Outils nécessaires"
    local manquants=0 outil
    for outil in git "$PHP" "$COMPOSER" unzip; do
        if ! command -v "$outil" >/dev/null 2>&1; then
            echo "✗ Commande introuvable : $outil" >&2
            manquants=1
        fi
    done
    if [ "$manquants" -eq 1 ]; then
        echec "Outils manquants : installez-les puis relancez (INSTALLATION.md §4.1 ; Composer : https://getcomposer.org/download/)."
    fi

    local version_php version_courte binaire
    version_php="$("$PHP" -r 'echo PHP_VERSION;')"
    version_courte="$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    binaire="$(command -v "$PHP")"
    if ! "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'; then
        echec "Le PHP de la ligne de commande ($binaire) est en version $version_php : 8.2 minimum (8.4 recommandé). Si PHP 8.4 est installé : sudo update-alternatives --set php /usr/bin/php8.4"
    fi

    # Toutes les extensions manquantes sont listées en une fois, avec une commande unique.
    # La liste est lue en entier AVANT d'être filtrée : avec « set -o pipefail »,
    # « php -m | grep -q x » échoue (code 141) si grep s'arrête avant que php ait fini
    # d'écrire, et déclarait absente une extension présente (constaté sur le VPS).
    local modules extension paquet manquantes=() paquets=() activer=() openssl_absent=0
    modules="$("$PHP" -m)"
    for extension in pdo_mysql mbstring intl fileinfo openssl; do
        if ! grep -qix "$extension" <<<"$modules"; then
            manquantes+=("$extension")
            if [ "$extension" = "openssl" ]; then
                # Intégrée au binaire PHP des paquets Debian/Ubuntu : ni paquet ni phpenmod.
                openssl_absent=1
                continue
            fi
            paquet="$(paquet_extension "$version_courte" "$extension")"
            [[ " ${paquets[*]} " == *" $paquet "* ]] || paquets+=("$paquet")
            [ "$extension" = "pdo_mysql" ] && activer+=(mysqlnd)
            activer+=("$extension")
        fi
    done
    if ! grep -qix -e gd -e imagick <<<"$modules"; then
        manquantes+=(gd)
        paquets+=("php${version_courte}-gd")
        activer+=(gd)
    fi
    if [ "${#manquantes[@]}" -gt 0 ]; then
        local message="Extension(s) PHP manquante(s) pour la ligne de commande ($binaire, PHP $version_php) : ${manquantes[*]}."
        if [ "${#paquets[@]}" -gt 0 ]; then
            message+="
  1. Installer : sudo apt install ${paquets[*]}
  2. Activer   : sudo phpenmod -v $version_courte -s cli ${activer[*]}
  3. Vérifier  : php -m   (chacune doit apparaître), puis relancer ./deploy.sh"
        fi
        if [ "$openssl_absent" -eq 1 ]; then
            message+="
  openssl est intégrée au PHP des paquets Debian/Ubuntu (aucun paquet ni phpenmod).
  Son absence indique que $binaire ne vient pas de ces paquets (compilé à la main,
  panneau d'hébergement…). Vérifier : dpkg -S \"\$(readlink -f $binaire)\"
  Utiliser un autre PHP pour le déploiement : PHP=/chemin/vers/php8.4 ./deploy.sh"
        fi
        echec "$message"
    fi
    echo "git, PHP $version_php ($binaire), Composer et extensions : OK"
}

principal() {
    local racine pull=1 argument
    racine="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    PHP="${PHP:-php}"
    COMPOSER="${COMPOSER:-composer}"

    for argument in "$@"; do
        case "$argument" in
            --sans-pull) pull=0 ;;
            -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
            *) echo "Option inconnue : $argument" >&2; exit 2 ;;
        esac
    done

    cd "$racine"

    if [ "$(id -u)" -eq 0 ]; then
        # L'arborescence appartient au serveur web (fin du script) : git refuserait alors de travailler
        # pour root (« dubious ownership »). On l'autorise pour ce seul dossier, le temps du script.
        export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0="$racine"
        export COMPOSER_ALLOW_SUPERUSER=1
    fi

    etape "Vérification de l'arbre de travail"
    command -v git >/dev/null 2>&1 || echec "Commande introuvable : git (sudo apt install git)."
    # Fichiers modifiés, indexés ou nouveaux (hors .gitignore, donc hors var/ et vendor/).
    if [ -n "$(git status --porcelain)" ]; then
        git status --short
        echec "Des modifications locales non commitées existent : déploiement refusé (elles seraient écrasées ou mélangées)."
    fi
    local branche
    branche="$(git rev-parse --abbrev-ref HEAD)"
    echo "Branche : $branche"

    if [ "$pull" -eq 1 ]; then
        etape "Récupération du code (git pull)"
        if [ "$branche" = "HEAD" ]; then
            echec "HEAD détachée : faites d'abord « git checkout <branche> »."
        fi
        local avant apres
        avant="$(git hash-object deploy.sh)"
        git pull --ff-only origin "$branche" || echec "git pull a échoué (historique divergent ?)."
        apres="$(git hash-object deploy.sh)"
        if [ "$avant" != "$apres" ]; then
            echo "deploy.sh a été mis à jour : relance de la nouvelle version."
            exec bash "$racine/deploy.sh" --sans-pull
        fi
    fi
    echo "Version : $(git log -1 --format='%h %s')"

    verifier_outils

    etape "Dépendances PHP (composer install --no-dev)"
    "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress \
        || echec "composer install a échoué."

    etape "Répertoires de données"
    mkdir -p var/logs var/cache var/uploads
    rm -rf var/cache/twig
    if getent group "$GROUPE_WEB" >/dev/null 2>&1; then
        chgrp -R "$GROUPE_WEB" var 2>/dev/null || echo "Avertissement : impossible d'attribuer var/ au groupe $GROUPE_WEB (droits insuffisants ?)."
    fi
    # Les fichiers écrits par le serveur web (config.php, photos…) peuvent appartenir à
    # un autre utilisateur : on ajuste ce qu'on peut, sans interrompre le déploiement.
    chmod -R u+rwX,g+rwX,o-rwx var 2>/dev/null || echo "Avertissement : certains droits de var/ n'ont pas pu être ajustés (fichiers appartenant au serveur web)."

    etape "Migrations"
    if [ -f var/installed.lock ] || [ "${PORTAIL_INSTALLEE:-0}" = "1" ]; then
        "$PHP" bin/console migrate || echec "Les migrations ont échoué : consultez le message ci-dessus avant toute nouvelle tentative."
        # Environnement du portail (ADR 0043) : à déclarer une fois sur un portail installé avant la 1.24.0.
        if [ -z "${PORTAIL_ENVIRONNEMENT:-}" ] && ! grep -q "'environnement'" var/config.php 2>/dev/null; then
            echo "À faire : l'environnement de ce portail n'est pas déclaré (il est considéré comme la production)."
            echo "          Copie d'essai ?  $PHP bin/console environnement:declarer recette --courriel-controle adresse@exemple.org"
            echo "          Portail réel ?   $PHP bin/console environnement:declarer production"
        fi
    else
        echo "Portail non installé : ouvrez l'adresse du site dans un navigateur pour lancer l'assistant d'installation."
    fi

    etape "Propriétaire des fichiers"
    if [ "$(id -u)" -eq 0 ]; then
        if id "$UTILISATEUR_WEB" >/dev/null 2>&1 && getent group "$GROUPE_WEB" >/dev/null 2>&1; then
            chown -R "$UTILISATEUR_WEB:$GROUPE_WEB" "$racine" || echec "chown -R $UTILISATEUR_WEB:$GROUPE_WEB a échoué sur $racine."
            echo "Toute l'arborescence appartient à $UTILISATEUR_WEB:$GROUPE_WEB."
        else
            echo "Avertissement : compte $UTILISATEUR_WEB ou groupe $GROUPE_WEB introuvable, propriétaires inchangés."
        fi
    else
        echo "Lancé sans root : propriétaires inchangés (seul le groupe de var/ est ajusté)."
    fi

    printf '\n✓ Déploiement terminé (%s, %s).\n' "$branche" "$(git rev-parse --short HEAD)"
}

principal "$@"
exit
