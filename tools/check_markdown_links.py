#!/usr/bin/env python3
"""Vérifie les liens Markdown relatifs des fichiers modifiés (stdlib uniquement)."""
from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path
from urllib.parse import unquote, urlsplit

LINK = re.compile(r"!?(?:\[[^\]]*\])\((<[^>]+>|[^)]+)\)")
FENCE = re.compile(r"^\s{0,3}(`{3,}|~{3,})")

# ADR 0035, Compilateur::article() et ModuleAbstrait::dossierAide().
# Une aide appartient au noyau, à un module officiel ou à une extension ;
# les articles sont à la racine de la langue ou dans une seule rubrique.
HELP_ARTICLE = re.compile(
    r"(?P<root>(?:src/Core|src/Modules/[^/]+|extensions/[^/]+)/Aide/[^/]+)/"
    r"(?:[^/]+/)?[^/]+\.md$"
)
HELP_IMAGE = re.compile(r"images/[a-z0-9][a-z0-9._-]{0,80}\.(?:webp|png|jpe?g)$")
CHECKER_FILES = {"tools/check_markdown_links.py", "tests/test_check_markdown_links.py"}

def help_image_root(path: Path, target: str) -> Path | None:
    """Racine de langue d'une image canonique du moteur Aide, sinon None."""
    if not HELP_IMAGE.fullmatch(target):
        return None
    repo = Path.cwd().resolve()
    try:
        relative = path.absolute().relative_to(repo)
    except ValueError:
        return None
    article = HELP_ARTICLE.fullmatch(relative.as_posix())
    if article is None:
        return None
    return repo / article.group("root")

def changed_markdown(base: str, head: str) -> list[Path]:
    if not base or not head or set(base) == {"0"}:
        raw = subprocess.check_output(["git", "ls-files"], text=True)
    else:
        raw = subprocess.check_output(["git", "diff", "--name-only", base, head], text=True)
        if CHECKER_FILES.intersection(raw.splitlines()):
            # Une évolution du contrôle doit aussi vérifier les documents inchangés.
            raw = subprocess.check_output(["git", "ls-files"], text=True)
    return [Path(line) for line in raw.splitlines()
            if line.lower().endswith(".md") and Path(line).is_file()]

def check(path: Path) -> list[str]:
    errors: list[str] = []
    text = path.read_text(encoding="utf-8")
    lines: list[str] = []
    fence_char = None
    fence_size = 0
    for number, line in enumerate(text.splitlines(), 1):
        marker = FENCE.match(line)
        if marker:
            token = marker.group(1)
            if fence_char is None:
                fence_char, fence_size = token[0], len(token)
            elif token[0] == fence_char and len(token) >= fence_size:
                fence_char = None
            continue
        if fence_char is None:
            lines.append(line)
    if fence_char is not None:
        errors.append(f"{path}: bloc de code clôturé manquant")
    for number, line in enumerate(lines, 1):
        for match in LINK.finditer(line):
            target = match.group(1).strip()
            if target.startswith("<") and target.endswith(">"):
                target = target[1:-1]
            else:
                target = target.split(maxsplit=1)[0] if target else ""
            if not target or target.startswith("#"):
                continue
            parsed = urlsplit(target)
            if parsed.scheme or parsed.netloc:
                continue
            destination = unquote(parsed.path)
            if not destination:
                continue
            root = help_image_root(path, target) if match.group(0).startswith("!") else None
            if root is not None:
                # Pas de repli vers la rubrique, une autre langue ou un autre module.
                exists = (root / destination).is_file()
            else:
                exists = (path.parent / destination).resolve().exists()
            if not exists:
                errors.append(f"{path}:{number}: cible Markdown introuvable : {destination}")
    return errors

def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: check_markdown_links.py BASE_SHA HEAD_SHA", file=sys.stderr)
        return 2
    files = changed_markdown(sys.argv[1], sys.argv[2])
    errors = [error for path in files for error in check(path)]
    if errors:
        print("\n".join(errors), file=sys.stderr)
        return 1
    print(f"Documentation vérifiée : {len(files)} fichier(s) Markdown modifié(s).")
    return 0

if __name__ == "__main__":
    raise SystemExit(main())
