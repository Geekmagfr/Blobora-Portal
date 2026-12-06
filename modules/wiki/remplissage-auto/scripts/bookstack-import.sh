#!/usr/bin/env bash
# ==============================================================================
# Nom du script : bookstack-import.sh
# Emplacement   : /var/www/html/import_wiki/scripts/
# Utilité       : Synchronise une arborescence de fichiers Markdown (.md)
#                 située dans ../pages vers un livre BookStack sélectionné
#                 interactivement au démarrage.
#
# Fonctionnement :
#   1. Charge la configuration (../config/bookstack.env) et vérifie les outils
#      requis (curl, jq, sha256sum) ainsi que l'accès à l'API BookStack.
#   2. Récupère la liste des livres existants sur BookStack et invite
#      l'utilisateur à en sélectionner un (plus besoin de BOOKSTACK_BOOK_ID).
#   3. Initialise un fichier d'état dédié au livre sélectionné
#      (.bookstack-state-book-<ID>.json) afin d'isoler l'historique par livre.
#   4. Compte les fichiers *.md dans ../pages (sous-dossiers inclus) et
#      demande confirmation avant d'importer/mettre à jour les chapitres et pages.
#   5. Génère automatiquement une description issue du contenu de chaque page,
#      synchronise chapitres et pages via l'API BookStack avec suivi SHA-256,
#      puis affiche un résumé chiffré en fin d'exécution.
#
# Usage         : ./bookstack-import.sh [--dry-run]
# ==============================================================================

set -Eeuo pipefail

# Résolution des chemins relatifs à la racine du projet (/var/www/html/import_wiki)
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONFIG_FILE="${BOOKSTACK_CONFIG:-$ROOT_DIR/config/bookstack.env}"
PAGES_DIR="$ROOT_DIR/pages"
CUSTOM_STATE_FILE="${BOOKSTACK_STATE_FILE:-}"
DRY_RUN=0

# Compteurs pour le résumé chiffré de fin d'exécution
chapters_created=0
pages_created=0
pages_updated=0
pages_unchanged=0
pages_simulated=0

# Activation du mode simulation si l'option --dry-run est passée en argument
if [[ "${1:-}" == "--dry-run" ]]; then
  DRY_RUN=1
fi

# Vérification de la présence des binaires nécessaires
for bin in curl jq sha256sum; do
  if ! command -v "$bin" >/dev/null 2>&1; then
    echo "❌ Dépendance manquante : $bin" >&2
    exit 2
  fi
done

# Chargement du fichier de configuration (BOOKSTACK_BOOK_ID n'est plus requis)
if [[ ! -f "$CONFIG_FILE" ]]; then
  echo "❌ Configuration absente : $CONFIG_FILE (copier config/bookstack.env.example)" >&2
  exit 2
fi
# shellcheck disable=SC1090
source "$CONFIG_FILE"

: "${BOOKSTACK_URL:?❌ BOOKSTACK_URL manquant}"
: "${BOOKSTACK_TOKEN_ID:?❌ BOOKSTACK_TOKEN_ID manquant}"
: "${BOOKSTACK_TOKEN_SECRET:?❌ BOOKSTACK_TOKEN_SECRET manquant}"

BASE_URL="${BOOKSTACK_URL%/}"
API="$BASE_URL/api"

# Exécute un appel HTTP authentifié vers l'API REST BookStack
api() {
  local method="$1" endpoint="$2"; shift 2
  curl --fail-with-body --silent --show-error \
    -X "$method" "$API/$endpoint" \
    -H "Authorization: Token $BOOKSTACK_TOKEN_ID:$BOOKSTACK_TOKEN_SECRET" \
    -H "Accept: application/json" \
    "$@"
}

# Initialise et sécurise le fichier d'état du livre sélectionné
init_state_file() {
  if [[ -n "$CUSTOM_STATE_FILE" ]]; then
    STATE_FILE="$CUSTOM_STATE_FILE"
  else
    STATE_FILE="$ROOT_DIR/.bookstack-state-book-${BOOKSTACK_BOOK_ID}.json"
  fi

  mkdir -p "$(dirname "$STATE_FILE")"
  if [[ ! -f "$STATE_FILE" ]]; then
    printf '{"chapters":{},"pages":{}}\n' > "$STATE_FILE"
  fi
  chmod 600 "$STATE_FILE"
}

# Formate et sauvegarde proprement le fichier d'état JSON sur disque
save_state() {
  local tmp="${STATE_FILE}.tmp"
  jq '.' "$STATE_FILE" > "$tmp"
  mv "$tmp" "$STATE_FILE"
  chmod 600 "$STATE_FILE"
}

# Transforme un nom de dossier/fichier (ex: "01-mon-titre") en titre lisible
slug_to_title() {
  local s="${1#*-}"
  s="${s//-/ }"
  printf '%s' "$s" | sed -E 's/(^| )([a-z])/\1\u\2/g'
}

# Encode une chaîne de caractères pour une URL
urlencode() { jq -rn --arg v "$1" '$v|@uri'; }

# Extrait une description concise et propre à partir du contenu Markdown d'une page
generate_page_description() {
  local md_content="$1"
  local max_len="${2:-220}"
  local cleaned

  # Supprime le frontmatter YAML, les blocs de code (\140 = accent grave),
  # les images, les titres et la mise en forme Markdown, puis compacte les espaces.
  cleaned="$(printf '%s\n' "$md_content" \
    | awk '
        BEGIN { in_code=0; in_front=0; line_num=0 }
        {
          line_num++
          if (line_num == 1 && $0 == "---") { in_front=1; next }
          if (in_front && $0 == "---") { in_front=0; next }
          if (in_front) next
          if ($0 ~ /^[[:space:]]*\140\140\140/) { in_code = !in_code; next }
          if (in_code) next
          print $0
        }
      ' \
    | sed -E 's/!\[[^]]*\]\([^)]*\)//g' \
    | sed -E 's/\[([^]]+)\]\([^)]*\)/\1/g' \
    | sed -E 's/^#{1,6}[[:space:]]*//g' \
    | sed -E 's/^[[:space:]]*[-*+][[:space:]]+//g' \
    | sed -E 's/[*_~>]+//g' \
    | tr -d '\140' \
    | tr '\n' ' ' \
    | sed -E 's/[[:space:]]+/ /g; s/^[[:space:]]+//; s/[[:space:]]+$//'
  )"

  if [[ -z "$cleaned" ]]; then
    printf 'Documentation relative à la page.'
    return
  fi

  if (( ${#cleaned} > max_len )); then
    cleaned="${cleaned:0:max_len}"
    if [[ "$cleaned" == *" "* ]]; then
      cleaned="${cleaned% *}"
    fi
    cleaned="${cleaned}…"
  fi

  printf '%s' "$cleaned"
}

# Prépare le contenu Markdown final avec une description issue du contenu de la page
build_page_markdown_with_description() {
  local raw_markdown="$1"
  local description="$2"
  local header_block

  header_block="> **Description :** ${description}

---

"

  # Évite d'ajouter deux fois le bloc si le fichier source contient déjà ce préfixe
  if [[ "$raw_markdown" == "> **Description :**"* ]]; then
    printf '%s' "$raw_markdown"
  else
    printf '%s%s' "$header_block" "$raw_markdown"
  fi
}

# Récupère tous les livres BookStack (avec gestion de la pagination)
fetch_all_books() {
  local count=100 offset=0 all_books="[]" page_json total fetched

  while true; do
    page_json="$(api GET "books?count=${count}&offset=${offset}&sort=+name")"
    all_books="$(jq -s '.[1] + (.[0].data // [])' <(printf '%s' "$page_json") <(printf '%s' "$all_books"))"
    total="$(jq -r '.total // 0' <<<"$page_json")"
    fetched="$(jq 'length' <<<"$all_books")"

    if (( total == 0 )); then
      break
    fi
    if (( fetched >= total )); then
      break
    fi
    offset=$((offset + count))
  done

  printf '%s' "$all_books"
}

# Compte les fichiers Markdown à importer dans $PAGES_DIR (sous-dossiers inclus)
count_markdown_pages() {
  if [[ ! -d "$PAGES_DIR" ]]; then
    echo 0
    return
  fi
  find "$PAGES_DIR" -type f -name '*.md' ! -name 'README.md' | wc -l | tr -d '[:space:]'
}

echo "🔌 Vérification de l'accès à BookStack..."
system_json="$(api GET system)"
if ! echo "$system_json" | jq -r '"✅ API accessible. Instance : " + (.version // "version non exposée")' 2>/dev/null; then
  echo "✅ API accessible."
fi

# Récupération et affichage de la liste des livres existants
echo "📚 Récupération de la liste des livres BookStack..."
books_json="$(fetch_all_books)"
book_count="$(jq 'length' <<<"$books_json")"

if (( book_count == 0 )); then
  echo "❌ Aucun livre trouvé dans BookStack." >&2
  exit 1
fi

# Extraction des IDs et noms dans des tableaux Bash
mapfile -t BOOK_IDS < <(jq -r '.[].id' <<<"$books_json")
mapfile -t BOOK_NAMES < <(jq -r '.[].name' <<<"$books_json")

echo ""
echo "📖 Livres disponibles :"
for i in "${!BOOK_IDS[@]}"; do
  num=$((i + 1))
  printf '  %d) %s (ID: %s)\n' "$num" "${BOOK_NAMES[$i]}" "${BOOK_IDS[$i]}"
done
echo ""

# Sélection interactive d'un livre dans la liste
while true; do
  read -r -p "👉 Sélectionnez un livre (1-${book_count}) : " selection
  if [[ "$selection" =~ ^[0-9]+$ ]] && (( selection >= 1 && selection <= book_count )); then
    idx=$((selection - 1))
    BOOKSTACK_BOOK_ID="${BOOK_IDS[$idx]}"
    NOM_Livre="${BOOK_NAMES[$idx]}"
    break
  fi
  echo "⚠️ Sélection invalide. Veuillez saisir un numéro entre 1 et ${book_count}."
done

# Préparation du fichier d'état spécifique au livre choisi
init_state_file
echo "💾 Fichier d'état utilisé : ${STATE_FILE}"

# Comptage des pages Markdown dans l'arborescence de $PAGES_DIR
xx_pages="$(count_markdown_pages)"

# Demande de confirmation explicite avant lancement de l'import
echo ""
read -r -p "❓ Êtes vous sur de vouloir importer les ${xx_pages} pages dans le livre ${NOM_Livre} ? [o/N] " confirm
case "${confirm,,}" in
  o|oui|y|yes)
    echo "🚀 Confirmation reçue. Démarrage du traitement sur le livre : ${NOM_Livre} (ID: ${BOOKSTACK_BOOK_ID})..."
    ;;
  *)
    echo "🛑 Import annulé par l'utilisateur."
    exit 0
    ;;
esac

# Les sous-dossiers immédiats de pages/ deviennent les chapitres BookStack.
while IFS= read -r -d '' chapter_dir; do
  folder="$(basename "$chapter_dir")"
  chapter_name="$(slug_to_title "$folder")"
  chapter_id="$(jq -r --arg k "$folder" '.chapters[$k] // empty' "$STATE_FILE")"

  # Construit une description de chapitre basée sur la première page du dossier
  chapter_desc="Chapitre regroupant les pages de la section « ${chapter_name} »."
  mapfile -t chapter_mds < <(find "$chapter_dir" -maxdepth 1 -type f -name '*.md' ! -name 'README.md' | sort)
  first_md="${chapter_mds[0]:-}"
  if [[ -n "$first_md" ]]; then
    first_desc="$(generate_page_description "$(cat "$first_md")" 160)"
    chapter_desc="Section ${chapter_name} : ${first_desc}"
  fi

  if [[ -z "$chapter_id" ]]; then
    echo "📁 Chapitre à créer : $chapter_name"
    if (( DRY_RUN )); then
      chapter_id="DRY_RUN"
      chapters_created=$((chapters_created + 1))
    else
      payload="$(jq -n --arg name "$chapter_name" --argjson book_id "$BOOKSTACK_BOOK_ID" --arg desc "$chapter_desc" \
        '{name:$name, book_id:$book_id, description:$desc}')"
      response="$(api POST chapters -H "Content-Type: application/json" --data "$payload")"
      chapter_id="$(jq -r '.id // empty' <<<"$response")"
      if [[ -z "$chapter_id" ]]; then
        echo "❌ Réponse de création de chapitre sans id : $response" >&2
        exit 1
      fi
      jq --arg k "$folder" --arg v "$chapter_id" '.chapters[$k]=$v' "$STATE_FILE" > "${STATE_FILE}.tmp"
      mv "${STATE_FILE}.tmp" "$STATE_FILE"
      save_state
      chapters_created=$((chapters_created + 1))
      echo "✨ Chapitre créé : $chapter_name (id $chapter_id)"
    fi
  else
    echo "📂 Chapitre existant : $chapter_name (id $chapter_id)"
  fi

  # Parcours des fichiers Markdown du chapitre courant
  while IFS= read -r -d '' page_file; do
    if [[ "$page_file" == *"/README.md" ]]; then
      continue
    fi
    page_name="$(basename "$page_file" .md)"
    page_name="$(slug_to_title "$page_name")"
    page_key="${folder}/${page_file##*/}"
    checksum="$(sha256sum "$page_file" | awk '{print $1}')"
    old_checksum="$(jq -r --arg k "$page_key" '.pages[$k].sha256 // empty' "$STATE_FILE")"
    page_id="$(jq -r --arg k "$page_key" '.pages[$k].id // empty' "$STATE_FILE")"

    # Ignore la page si son empreinte SHA-256 n'a pas changé et qu'elle existe déjà
    if [[ "$checksum" == "$old_checksum" && -n "$page_id" ]]; then
      echo "⏭️  INCHANGÉ : $page_key"
      pages_unchanged=$((pages_unchanged + 1))
      continue
    fi

    raw_markdown="$(cat "$page_file")"
    page_description="$(generate_page_description "$raw_markdown" 220)"
    markdown="$(build_page_markdown_with_description "$raw_markdown" "$page_description")"

    if (( DRY_RUN )); then
      pages_simulated=$((pages_simulated + 1))
      if [[ -n "$page_id" ]]; then
        echo "🧪 SIMULATION — mise à jour : $page_key (page id $page_id) | Desc: $page_description"
      else
        echo "🧪 SIMULATION — création : $page_key dans $chapter_name | Desc: $page_description"
      fi
      continue
    fi

    payload="$(jq -n --arg name "$page_name" --arg markdown "$markdown" \
      --argjson book_id "$BOOKSTACK_BOOK_ID" --arg chapter_id "$chapter_id" \
      '{name:$name, markdown:$markdown, book_id:$book_id, chapter_id:($chapter_id|tonumber)}')"

    if [[ -n "$page_id" ]]; then
      response="$(api PUT "pages/$page_id" -H "Content-Type: application/json" --data "$payload")"
      action="mise à jour"
      icon="🔄"
      pages_updated=$((pages_updated + 1))
    else
      response="$(api POST pages -H "Content-Type: application/json" --data "$payload")"
      action="création"
      icon="🆕"
      page_id="$(jq -r '.id // empty' <<<"$response")"
      if [[ -z "$page_id" ]]; then
        echo "❌ Réponse de création de page sans id : $response" >&2
        exit 1
      fi
      pages_created=$((pages_created + 1))
    fi

    jq --arg k "$page_key" --arg id "$page_id" --arg sum "$checksum" \
      '.pages[$k]={id:$id,sha256:$sum}' "$STATE_FILE" > "${STATE_FILE}.tmp"
    mv "${STATE_FILE}.tmp" "$STATE_FILE"
    save_state
    echo "${icon} OK — $action : $page_key (id $page_id)"
  done < <(find "$chapter_dir" -maxdepth 1 -type f -name '*.md' -print0 | sort -z)
done < <(find "$PAGES_DIR" -mindepth 1 -maxdepth 1 -type d -print0 | sort -z)

total_pages_seen=$((pages_created + pages_updated + pages_unchanged + pages_simulated))

echo ""
if (( DRY_RUN )); then
  echo "🧪 Simulation terminée : aucune modification distante effectuée."
else
  echo "🎉 Import terminé. Vérifier les pages dans BookStack."
fi

echo ""
echo "📊 Résumé chiffré — Livre : ${NOM_Livre} (ID: ${BOOKSTACK_BOOK_ID})"
echo "  📁 Chapitres créés (ou simulés) : ${chapters_created}"
echo "  🆕 Pages créées                  : ${pages_created}"
echo "  🔄 Pages mises à jour            : ${pages_updated}"
echo "  ⏭️  Pages inchangées              : ${pages_unchanged}"
if (( DRY_RUN )); then
  echo "  🧪 Pages simulées (création/maj) : ${pages_simulated}"
fi
echo "  📄 Total pages analysées         : ${total_pages_seen}"
