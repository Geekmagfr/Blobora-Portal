#!/usr/bin/env bash
# Synchronisation contrôlée Git <-> BookStack.
# BookStack -> Git : exporte dans sync-inbox/ (jamais d'écrasement automatique de pages/).
# Git -> BookStack : refuse toute mise à jour si la version distante a changé depuis la dernière synchro.
set -Eeuo pipefail
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONFIG_FILE="${BOOKSTACK_CONFIG:-$ROOT_DIR/config/bookstack.env}"
STATE_FILE="${BOOKSTACK_STATE_FILE:-$ROOT_DIR/.bookstack-state.json}"
INBOX_DIR="${BOOKSTACK_INBOX_DIR:-$ROOT_DIR/sync-inbox}"
MODE="${1:-help}"
DRY_RUN=0
[[ "${2:-}" == "--dry-run" || "${3:-}" == "--dry-run" ]] && DRY_RUN=1

usage(){ cat <<'USAGE'
Usage: scripts/bookstack-sync.sh {status|pull|push} [--dry-run]
  status     Compare les fichiers suivis et BookStack (lecture seule)
  pull       Exporte les changements BookStack dans sync-inbox/ pour revue humaine
  push       Publie les changements Git après contrôle anti-écrasement

Règle : aucun contenu récupéré de BookStack n'écrase automatiquement pages/.
USAGE
}
[[ "$MODE" =~ ^(status|pull|push)$ ]] || { usage; exit 2; }
for bin in curl jq sha256sum python3; do command -v "$bin" >/dev/null || { echo "Dépendance manquante: $bin" >&2; exit 2; }; done
[[ -f "$CONFIG_FILE" ]] || { echo "Configuration absente: $CONFIG_FILE" >&2; exit 2; }
# shellcheck disable=SC1090
source "$CONFIG_FILE"
: "${BOOKSTACK_URL:?BOOKSTACK_URL manquant}"; : "${BOOKSTACK_TOKEN_ID:?BOOKSTACK_TOKEN_ID manquant}"; : "${BOOKSTACK_TOKEN_SECRET:?BOOKSTACK_TOKEN_SECRET manquant}"; : "${BOOKSTACK_BOOK_ID:?BOOKSTACK_BOOK_ID manquant}"
API="${BOOKSTACK_URL%/}/api"
mkdir -p "$(dirname "$STATE_FILE")" "$INBOX_DIR"
[[ -f "$STATE_FILE" ]] || printf '{"chapters":{},"pages":{}}\n' > "$STATE_FILE"
chmod 600 "$STATE_FILE"
api(){ local method="$1" endpoint="$2"; shift 2; curl --fail-with-body --silent --show-error -X "$method" "$API/$endpoint" -H "Authorization: Token $BOOKSTACK_TOKEN_ID:$BOOKSTACK_TOKEN_SECRET" -H 'Accept: application/json' "$@"; }
hash_text(){ printf '%s' "$1" | sha256sum | awk '{print $1}'; }
write_state(){ local tmp="${STATE_FILE}.tmp"; jq '.' "$STATE_FILE" > "$tmp"; mv "$tmp" "$STATE_FILE"; chmod 600 "$STATE_FILE"; }
get_remote(){ api GET "pages/$1"; }

# Le format d'export attendu est le champ `markdown` de l'API BookStack.
# Si absent, on s'arrête : pas de conversion HTML approximative.
remote_markdown(){ jq -er '.markdown | strings' <<<"$1"; }

case "$MODE" in
status)
  echo 'État local / distant (aucune écriture).'
  while IFS=$'\t' read -r key id path; do
    [[ -n "$id" && -f "$ROOT_DIR/$path" ]] || continue
    local_hash="$(sha256sum "$ROOT_DIR/$path" | awk '{print $1}')"
    remote_json="$(get_remote "$id")" || { echo "ERREUR lecture page $id"; continue; }
    remote_content="$(remote_markdown "$remote_json")" || { echo "INDETERMINE: API sans markdown pour $key"; continue; }
    remote_hash="$(hash_text "$remote_content")"
    base="$(jq -r --arg k "$key" '.pages[$k].bookstack_sha256 // empty' "$STATE_FILE")"
    if [[ "$remote_hash" == "$base" && "$local_hash" == "$(jq -r --arg k "$key" '.pages[$k].git_sha256 // .pages[$k].sha256 // empty' "$STATE_FILE")" ]]; then echo "OK       $key";
    elif [[ "$remote_hash" != "$base" && -n "$base" && "$local_hash" != "$(jq -r --arg k "$key" '.pages[$k].git_sha256 // .pages[$k].sha256 // empty' "$STATE_FILE")" ]]; then echo "CONFLIT  $key (Git et BookStack modifiés)";
    elif [[ "$remote_hash" != "$base" ]]; then echo "DISTANT  $key (à examiner via pull)";
    else echo "LOCAL    $key (à publier via push)"; fi
  done < <(jq -r '.pages | to_entries[] | [.key, (.value.id|tostring), (.value.path // ("pages/" + (.key|split("/")[0]) + "/" + (.key|split("/")[-1])))] | @tsv' "$STATE_FILE")
  ;;
pull)
  echo "Export BookStack -> sync-inbox (aucune page Git n\x27est écrasée)."
  while IFS=$'\t' read -r key id path; do
    [[ -n "$id" ]] || continue
    remote_json="$(get_remote "$id")"
    remote_content="$(remote_markdown "$remote_json")" || { echo "ERREUR: champ markdown absent pour page $id" >&2; exit 1; }
    remote_hash="$(hash_text "$remote_content")"
    local_hash=''; [[ -f "$ROOT_DIR/$path" ]] && local_hash="$(sha256sum "$ROOT_DIR/$path" | awk '{print $1}')"
    base="$(jq -r --arg k "$key" '.pages[$k].bookstack_sha256 // empty' "$STATE_FILE")"
    if [[ "$remote_hash" == "$base" ]]; then echo "INCHANGÉ $key"; continue; fi
    out="$INBOX_DIR/${key%.md}.bookstack.md"; mkdir -p "$(dirname "$out")"
    if (( DRY_RUN )); then echo "SIMULATION export: $out"; continue; fi
    printf '%s\n' "$remote_content" > "$out"
    jq -n --arg key "$key" --arg path "$path" --arg id "$id" --arg remote_hash "$remote_hash" --arg local_hash "$local_hash" --arg exported "$(date -u +%FT%TZ)" \
      '{page_key:$key,git_path:$path,bookstack_page_id:$id,bookstack_sha256:$remote_hash,git_sha256_at_export:$local_hash,exported_at:$exported,review_required:true}' > "${out%.md}.json"
    echo "À RELIRE  $out (aucun changement appliqué dans pages/)"
  done < <(jq -r '.pages | to_entries[] | [.key, (.value.id|tostring), (.value.path // ("pages/" + (.key|split("/")[0]) + "/" + (.key|split("/")[-1])))] | @tsv' "$STATE_FILE")
  ;;
push)
  echo 'Publication Git -> BookStack avec contrôle de version distante.'
  while IFS= read -r -d '' file; do
    rel="${file#"$ROOT_DIR/"}"; folder="$(basename "$(dirname "$file")")"; key="$folder/$(basename "$file")"
    id="$(jq -r --arg k "$key" '.pages[$k].id // empty' "$STATE_FILE")"
    git_hash="$(sha256sum "$file" | awk '{print $1}')"
    if [[ -z "$id" ]]; then echo "NOUVELLE PAGE détectée: $key — création non activée dans ce mode; utiliser le script initial après validation."; continue; fi
    remote_json="$(get_remote "$id")"; remote_content="$(remote_markdown "$remote_json")" || { echo "ERREUR: champ markdown absent pour $key" >&2; exit 1; }
    remote_hash="$(hash_text "$remote_content")"
    base_remote="$(jq -r --arg k "$key" '.pages[$k].bookstack_sha256 // empty' "$STATE_FILE")"
    if [[ -z "$base_remote" ]]; then echo "BLOQUÉ $key: aucune empreinte distante de référence. Faire pull puis revue/adoption explicite."; continue; fi
    if [[ "$remote_hash" != "$base_remote" ]]; then echo "BLOQUÉ $key: BookStack a changé depuis la dernière synchro (conflit potentiel). Faire pull et arbitrer."; continue; fi
    base_git="$(jq -r --arg k "$key" '.pages[$k].git_sha256 // .pages[$k].sha256 // empty' "$STATE_FILE")"
    [[ "$git_hash" == "$base_git" ]] && { echo "INCHANGÉ $key"; continue; }
    markdown="$(cat "$file")"
    if (( DRY_RUN )); then echo "SIMULATION mise à jour BookStack: $key (id $id)"; continue; fi
    chapter_id="$(jq -r --arg folder "$folder" '.chapters[$folder] // empty' "$STATE_FILE")"
    [[ -n "$chapter_id" ]] || { echo "BLOQUÉ $key: chapitre absent du fichier d'état."; continue; }
    payload="$(jq -n --arg name "$(basename "$file" .md | sed 's/^[0-9.]*//;s/-/ /g')" --arg markdown "$markdown" --argjson book_id "$BOOKSTACK_BOOK_ID" --argjson chapter_id "$chapter_id" '{name:$name,markdown:$markdown,book_id:$book_id,chapter_id:$chapter_id}')"
    api PUT "pages/$id" -H 'Content-Type: application/json' --data "$payload" >/dev/null
    # Relire la page après écriture avant de mettre à jour l'état.
    verify="$(get_remote "$id")"; verify_md="$(remote_markdown "$verify")"; verify_hash="$(hash_text "$verify_md")"
    [[ "$verify_hash" == "$git_hash" ]] || { echo "ERREUR validation après écriture pour $key" >&2; exit 1; }
    jq --arg k "$key" --arg gh "$git_hash" --arg rh "$verify_hash" '.pages[$k].git_sha256=$gh | .pages[$k].bookstack_sha256=$rh' "$STATE_FILE" > "${STATE_FILE}.tmp"
    mv "${STATE_FILE}.tmp" "$STATE_FILE"; write_state
    echo "PUBLIÉ $key"
  done < <(find "$ROOT_DIR/pages" -type f -name '*.md' -print0 | sort -z)
  ;;
esac
