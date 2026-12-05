#!/usr/bin/env bash
set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONFIG_FILE="${BOOKSTACK_CONFIG:-$ROOT_DIR/config/bookstack.env}"
PAGES_DIR="$ROOT_DIR/pages"
STATE_FILE="${BOOKSTACK_STATE_FILE:-$ROOT_DIR/.bookstack-state.json}"
DRY_RUN=0
[[ "${1:-}" == "--dry-run" ]] && DRY_RUN=1

for bin in curl jq sha256sum; do
  command -v "$bin" >/dev/null 2>&1 || { echo "Dépendance manquante : $bin" >&2; exit 2; }
done
[[ -f "$CONFIG_FILE" ]] || { echo "Configuration absente : $CONFIG_FILE (copier config/bookstack.env.example)" >&2; exit 2; }
# shellcheck disable=SC1090
source "$CONFIG_FILE"

: "${BOOKSTACK_URL:?BOOKSTACK_URL manquant}"
: "${BOOKSTACK_TOKEN_ID:?BOOKSTACK_TOKEN_ID manquant}"
: "${BOOKSTACK_TOKEN_SECRET:?BOOKSTACK_TOKEN_SECRET manquant}"
: "${BOOKSTACK_BOOK_ID:?BOOKSTACK_BOOK_ID manquant}"

BASE_URL="${BOOKSTACK_URL%/}"
API="$BASE_URL/api"
mkdir -p "$(dirname "$STATE_FILE")"
[[ -f "$STATE_FILE" ]] || printf '{"chapters":{},"pages":{}}\n' > "$STATE_FILE"
chmod 600 "$STATE_FILE"

api() {
  local method="$1" endpoint="$2"; shift 2
  curl --fail-with-body --silent --show-error \
    -X "$method" "$API/$endpoint" \
    -H "Authorization: Token $BOOKSTACK_TOKEN_ID:$BOOKSTACK_TOKEN_SECRET" \
    -H "Accept: application/json" \
    "$@"
}
save_state() {
  local tmp="${STATE_FILE}.tmp"
  jq '.' "$STATE_FILE" > "$tmp"
  mv "$tmp" "$STATE_FILE"
  chmod 600 "$STATE_FILE"
}
slug_to_title() {
  local s="${1#*-}"
  s="${s//-/ }"
  printf '%s' "$s" | sed -E 's/(^| )([a-z])/\1\u\2/g'
}
urlencode() { jq -rn --arg v "$1" '$v|@uri'; }

echo "Vérification de l'accès à BookStack..."
system_json="$(api GET system)"
echo "$system_json" | jq -r '"API accessible. Instance : " + (.version // "version non exposée")' 2>/dev/null || echo "API accessible."

# Les sous-dossiers immédiats de pages/ deviennent les chapitres BookStack.
while IFS= read -r -d '' chapter_dir; do
  folder="$(basename "$chapter_dir")"
  chapter_name="$(slug_to_title "$folder")"
  chapter_id="$(jq -r --arg k "$folder" '.chapters[$k] // empty' "$STATE_FILE")"

  if [[ -z "$chapter_id" ]]; then
    echo "Chapitre à créer : $chapter_name"
    if (( DRY_RUN )); then
      chapter_id="DRY_RUN"
    else
      payload="$(jq -n --arg name "$chapter_name" --argjson book_id "$BOOKSTACK_BOOK_ID" \
        '{name:$name, book_id:$book_id, description:"Chapitre synchronisé depuis le dépôt Git Goupil G3."}')"
      response="$(api POST chapters -H "Content-Type: application/json" --data "$payload")"
      chapter_id="$(jq -r '.id // empty' <<<"$response")"
      [[ -n "$chapter_id" ]] || { echo "Réponse de création de chapitre sans id : $response" >&2; exit 1; }
      jq --arg k "$folder" --arg v "$chapter_id" '.chapters[$k]=$v' "$STATE_FILE" > "${STATE_FILE}.tmp"
      mv "${STATE_FILE}.tmp" "$STATE_FILE"
      save_state
    fi
  fi

  while IFS= read -r -d '' page_file; do
    [[ "$page_file" == *"/README.md" ]] && continue
    page_name="$(basename "$page_file" .md)"
    page_name="$(slug_to_title "$page_name")"
    page_key="${folder}/${page_file##*/}"
    checksum="$(sha256sum "$page_file" | awk '{print $1}')"
    old_checksum="$(jq -r --arg k "$page_key" '.pages[$k].sha256 // empty' "$STATE_FILE")"
    page_id="$(jq -r --arg k "$page_key" '.pages[$k].id // empty' "$STATE_FILE")"

    if [[ "$checksum" == "$old_checksum" && -n "$page_id" ]]; then
      echo "INCHANGÉ : $page_key"
      continue
    fi

    markdown="$(cat "$page_file")"

    if (( DRY_RUN )); then
      if [[ -n "$page_id" ]]; then
        echo "SIMULATION — mise à jour : $page_key (page id $page_id)"
      else
        echo "SIMULATION — création : $page_key dans $chapter_name"
      fi
      continue
    fi

    payload="$(jq -n --arg name "$page_name" --arg markdown "$markdown" \
      --argjson book_id "$BOOKSTACK_BOOK_ID" --arg chapter_id "$chapter_id" \
      '{name:$name, markdown:$markdown, book_id:$book_id, chapter_id:($chapter_id|tonumber)}')"

    if [[ -n "$page_id" ]]; then
      response="$(api PUT "pages/$page_id" -H "Content-Type: application/json" --data "$payload")"
      action="mise à jour"
    else
      response="$(api POST pages -H "Content-Type: application/json" --data "$payload")"
      action="création"
      page_id="$(jq -r '.id // empty' <<<"$response")"
      [[ -n "$page_id" ]] || { echo "Réponse de création de page sans id : $response" >&2; exit 1; }
    fi

    jq --arg k "$page_key" --arg id "$page_id" --arg sum "$checksum" \
      '.pages[$k]={id:$id,sha256:$sum}' "$STATE_FILE" > "${STATE_FILE}.tmp"
    mv "${STATE_FILE}.tmp" "$STATE_FILE"
    save_state
    echo "OK — $action : $page_key (id $page_id)"
  done < <(find "$chapter_dir" -maxdepth 1 -type f -name '*.md' -print0 | sort -z)
done < <(find "$PAGES_DIR" -mindepth 1 -maxdepth 1 -type d -print0 | sort -z)

if (( DRY_RUN )); then
  echo "Simulation terminée : aucune modification distante effectuée."
else
  echo "Import terminé. Vérifier les pages dans BookStack."
fi
