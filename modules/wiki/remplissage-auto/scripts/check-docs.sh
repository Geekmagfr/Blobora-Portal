#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
errors=0

while IFS= read -r -d '' f; do
  if ! grep -q '^## .*Sources et références' "$f"; then
    echo "ERREUR : section Sources et références absente : ${f#$ROOT/}"
    errors=$((errors+1))
  fi
  if ! grep -q '^## Historique des modifications' "$f"; then
    echo "ERREUR : section Historique des modifications absente : ${f#$ROOT/}"
    errors=$((errors+1))
  fi
  if grep -Ein 'TODO|TBD|à compléter|à confirmer' "$f" >/dev/null; then
    echo "INFO : éléments ouverts à traiter dans ${f#$ROOT/}"
  fi
done < <(find "$ROOT/pages" -type f -name '*.md' -print0)

if [[ -f "$ROOT/config/bookstack.env" ]] && grep -Eq '^BOOKSTACK_TOKEN_(SECRET|ID)="[^"[:space:]]+"' "$ROOT/config/bookstack.env"; then
  echo "INFO : configuration locale détectée ; vérifier qu'elle reste ignorée par Git."
fi

if (( errors > 0 )); then
  echo "$errors erreur(s) documentaire(s)."
  exit 1
fi
echo "Contrôles structurels terminés. Les contrôles automatiques ne valident pas la véracité technique."
