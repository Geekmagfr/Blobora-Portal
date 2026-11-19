#!/usr/bin/env bash
# portail-asso — déploiement sur un VPS (Apache + PHP natifs), voir INSTALLATION.md §4.
#
#   ./deploy.sh              met à jour la branche courante et applique les migrations
#   ./deploy.sh --sans-pull  n'interroge pas GitHub (code déjà à jour)
#
# Variables : GROUPE_WEB (défaut www-data), PHP (défaut php), COMPOSER (défaut composer).
# S'arrête au premier échec avec un code de retour non nul.

set -euo pipefail

RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
GROUPE_WEB="${GROUPE_WEB:-www-data}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
PULL=1

for argument in "$@"; do
    case "$argument" in
        --sans-pull) PULL=0 ;;
        -h|--help) sed -n '2,10p' "$0"; exit 0 ;;
        *) echo "Option inconnue : $argument" >&2; exit 2 ;;
    esac
done

etape() { printf '\n==> %s\n' "$1"; }
echec() { printf '\n✗ %s\n' "$1" >&2; exit 1; }

cd "$RACINE"

etape "Outils nécessaires"
manquants=0
for outil in git "$PHP" "$COMPOSER" unzip; do
    if ! command -v "$outil" >/dev/null 2>&1; then
        echo "✗ Commande introuvable : $outil" >&2
        manquants=1
    fi
done
if [ "$manquants" -eq 1 ]; then
    echec "Outils manquants : installez-les puis relancez (INSTALLATION.md §4.1 ; Composer : https://getcomposer.org/download/)."
fi
if ! "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);'; then
    echec "PHP $("$PHP" -r 'echo PHP_VERSION;') est trop ancien : 8.2 minimum (8.4 recommandé)."
fi
for extension in pdo_mysql mbstring intl fileinfo openssl; do
    if ! "$PHP" -m | grep -qix "$extension"; then
        paquet="php8.4-$extension"
        [ "$extension" = "pdo_mysql" ] && paquet="php8.4-mysql"
        echec "Extension PHP manquante : $extension (paquet $paquet ou équivalent)."
    fi
done
if ! "$PHP" -m | grep -qix -e gd -e imagick; then
    echec "Extension PHP manquante : gd (paquet php8.4-gd)."
fi
echo "git, PHP $("$PHP" -r 'echo PHP_VERSION;'), Composer et extensions : OK"

etape "Vérification de l'arbre de travail"
# Fichiers modifiés, indexés ou nouveaux (hors .gitignore, donc hors var/ et vendor/).
if [ -n "$(git status --porcelain)" ]; then
    git status --short
    echec "Des modifications locales non commitées existent : déploiement refusé (elles seraient écrasées ou mélangées)."
fi
BRANCHE="$(git rev-parse --abbrev-ref HEAD)"
echo "Branche : $BRANCHE"

if [ "$PULL" -eq 1 ]; then
    etape "Récupération du code (git pull)"
    if [ "$BRANCHE" = "HEAD" ]; then
        echec "HEAD détachée : faites d'abord « git checkout <branche> »."
    fi
    git pull --ff-only origin "$BRANCHE" || echec "git pull a échoué (historique divergent ?)."
fi
echo "Version : $(git log -1 --format='%h %s')"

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
else
    echo "Portail non installé : ouvrez l'adresse du site dans un navigateur pour lancer l'assistant d'installation."
fi

printf '\n✓ Déploiement terminé (%s, %s).\n' "$BRANCHE" "$(git rev-parse --short HEAD)"
