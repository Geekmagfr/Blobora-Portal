#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
command -v python3 >/dev/null || { echo 'python3 requis' >&2; exit 2; }
python3 - "$ROOT" <<'PY'
import csv, pathlib, sys, datetime
root=pathlib.Path(sys.argv[1]); f=root/'project/actions.csv'
rows=list(csv.DictReader(f.open(encoding='utf-8-sig')))
counts={}
for r in rows: counts[r.get('statut','Non défini')]=counts.get(r.get('statut','Non défini'),0)+1
out=['# Tableau de bord — restauration Goupil G3','',f"Généré le {datetime.datetime.now().astimezone().isoformat(timespec='minutes')}",'',f"**Actions enregistrées : {len(rows)}**",'']
for k,v in sorted(counts.items()): out.append(f'- {k} : {v}')
out += ['', '## Actions', '', '| ID | Tâche | Responsable | Priorité | Statut | Échéance |', '|---|---|---|---|---|---|']
for r in rows: out.append('| '+' | '.join((r.get(k,'') or '').replace('|','\\|').replace('\n',' ') for k in ['id','tache','responsable','priorite','statut','echeance'])+' |')
out += ['', '## Points de vigilance', '', '- Ce tableau est un outil de suivi, pas une validation technique.', '- Toute action de sécurité doit être validée par une personne compétente.', '- Les affirmations techniques doivent renvoyer à une source vérifiable.', '', '## Sources et références', '- Registre projet : `project/actions.csv`.', '', '## Historique des modifications', '- Génération automatique par `scripts/build-dashboard.sh`.']
(root/'pages/00-pilotage/00-tableau-de-bord.md').write_text('\n'.join(out),encoding='utf-8')
print('Tableau de bord généré : pages/00-pilotage/00-tableau-de-bord.md')
PY
