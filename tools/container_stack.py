#!/usr/bin/env python3
"""Génère le fichier Docker Compose depuis la définition neutre de stack.

Dépendances : Python 3.11+ (bibliothèque standard uniquement).
Le fichier Compose produit est du YAML valide, rendu de façon déterministe.
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]
DEFINITION = ROOT / "docker" / "stack.json"
OUTPUT = ROOT / "docker-compose.yml"
SERVICE_KEYS = {
    "image", "build", "ports", "volumes", "environment", "depends_on",
    "profiles", "working_dir", "entrypoint", "healthcheck",
}
VOLUME_KEYS = {"type", "source", "target", "read_only"}


class StackDefinitionError(ValueError):
    """La définition de stack est invalide."""


def _require(condition: bool, message: str) -> None:
    if not condition:
        raise StackDefinitionError(message)


def validate_definition(data: Any) -> None:
    _require(isinstance(data, dict), "La racine doit être un objet JSON.")
    _require(data.get("schema_version") == 1, "schema_version doit valoir 1.")
    _require(isinstance(data.get("project"), str) and data["project"], "project est obligatoire.")
    services = data.get("services")
    _require(isinstance(services, dict) and services, "services doit être un objet non vide.")
    declared_volumes = data.get("volumes", {})
    _require(isinstance(declared_volumes, dict), "volumes doit être un objet.")

    for name, service in services.items():
        _require(isinstance(name, str) and name, "Chaque service doit avoir un nom.")
        _require(isinstance(service, dict), f"{name}: la définition doit être un objet.")
        unknown = set(service) - SERVICE_KEYS
        _require(not unknown, f"{name}: propriétés inconnues : {', '.join(sorted(unknown))}.")
        _require(bool(service.get("image")) ^ bool(service.get("build")),
                 f"{name}: déclarer exactement un champ image ou build.")
        if "build" in service:
            build = service["build"]
            _require(isinstance(build, dict), f"{name}.build doit être un objet.")
            _require(isinstance(build.get("context"), str) and isinstance(build.get("dockerfile"), str),
                     f"{name}.build doit préciser context et dockerfile.")
        for field in ("ports", "profiles", "entrypoint"):
            if field in service:
                _require(isinstance(service[field], list), f"{name}.{field} doit être une liste.")
        if "environment" in service:
            env = service["environment"]
            _require(isinstance(env, dict), f"{name}.environment doit être un objet.")
            _require(all(isinstance(k, str) and isinstance(v, str) for k, v in env.items()),
                     f"{name}.environment doit contenir uniquement des chaînes.")
        if "depends_on" in service:
            dependencies = service["depends_on"]
            _require(isinstance(dependencies, dict), f"{name}.depends_on doit être un objet.")
            for dependency, options in dependencies.items():
                _require(dependency in services, f"{name}: dépendance inconnue {dependency}.")
                _require(isinstance(options, dict) and options.get("condition") in
                         {"service_started", "service_healthy", "service_completed_successfully"},
                         f"{name}: condition de dépendance invalide pour {dependency}.")
        for mount in service.get("volumes", []):
            _require(isinstance(mount, dict), f"{name}: chaque montage doit être un objet.")
            _require(set(mount) <= VOLUME_KEYS, f"{name}: propriété de montage inconnue.")
            _require(mount.get("type") in {"bind", "volume"}, f"{name}: type de montage invalide.")
            _require(isinstance(mount.get("source"), str) and mount["source"],
                     f"{name}: source de montage manquante.")
            _require(isinstance(mount.get("target"), str) and mount["target"].startswith("/"),
                     f"{name}: target de montage doit être un chemin absolu.")
            if mount["type"] == "volume":
                _require(mount["source"] in declared_volumes,
                         f"{name}: volume non déclaré {mount['source']}.")
        if "healthcheck" in service:
            health = service["healthcheck"]
            _require(isinstance(health, dict) and isinstance(health.get("test"), list),
                     f"{name}.healthcheck.test doit être une liste.")

    for name, config in declared_volumes.items():
        _require(isinstance(name, str) and isinstance(config, dict),
                 f"Déclaration de volume invalide : {name}.")


def compose_model(data: dict[str, Any]) -> dict[str, Any]:
    services: dict[str, Any] = {}
    for name, definition in data["services"].items():
        service: dict[str, Any] = {}
        for key in ("image", "build", "ports", "environment", "profiles",
                    "working_dir", "entrypoint", "healthcheck"):
            if key in definition:
                service[key] = definition[key]
        if "volumes" in definition:
            service["volumes"] = [
                {
                    "type": mount["type"],
                    "source": mount["source"],
                    "target": mount["target"],
                    **({"read_only": True} if mount.get("read_only") else {}),
                }
                for mount in definition["volumes"]
            ]
        if "depends_on" in definition:
            service["depends_on"] = definition["depends_on"]
        services[name] = service
    return {"name": data["project"], "services": services, "volumes": data.get("volumes", {})}


def _scalar(value: Any) -> str:
    if isinstance(value, str):
        return json.dumps(value, ensure_ascii=False)
    if value is None:
        return "null"
    if isinstance(value, bool):
        return "true" if value else "false"
    if isinstance(value, (int, float)):
        return str(value)
    raise TypeError(f"Valeur YAML non prise en charge : {type(value).__name__}")


def _yaml(value: Any, indent: int = 0) -> str:
    prefix = " " * indent
    if isinstance(value, dict):
        if not value:
            return prefix + "{}"
        lines = []
        for key, child in value.items():
            label = json.dumps(str(key), ensure_ascii=False)
            if isinstance(child, (dict, list)):
                if child:
                    lines.append(prefix + label + ":")
                    lines.append(_yaml(child, indent + 2))
                else:
                    lines.append(prefix + label + ": " + ("{}" if isinstance(child, dict) else "[]"))
            else:
                lines.append(prefix + label + ": " + _scalar(child))
        return "\n".join(lines)
    if isinstance(value, list):
        if not value:
            return prefix + "[]"
        lines = []
        for child in value:
            if isinstance(child, (dict, list)) and child:
                lines.append(prefix + "-")
                lines.append(_yaml(child, indent + 2))
            else:
                lines.append(prefix + "- " + _scalar(child))
        return "\n".join(lines)
    return prefix + _scalar(value)


def render(data: dict[str, Any]) -> str:
    validate_definition(data)
    return "# FICHIER GÉNÉRÉ — modifier docker/stack.json puis lancer : python3 tools/container_stack.py --write\n" + _yaml(compose_model(data)) + "\n"


def load_definition(path: Path = DEFINITION) -> dict[str, Any]:
    try:
        return json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as error:
        raise StackDefinitionError(f"Impossible de lire {path}: {error}") from error


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument("--check", action="store_true", help="vérifie que docker-compose.yml est à jour")
    action.add_argument("--write", action="store_true", help="régénère docker-compose.yml")
    args = parser.parse_args()
    try:
        expected = render(load_definition())
        if args.write:
            OUTPUT.write_text(expected, encoding="utf-8")
            print(f"Stack Compose générée : {OUTPUT.relative_to(ROOT)}")
            return 0
        actual = OUTPUT.read_text(encoding="utf-8")
        if actual != expected:
            print("ERREUR : docker-compose.yml n'est pas synchronisé avec docker/stack.json.", file=sys.stderr)
            print("Exécuter : python3 tools/container_stack.py --write", file=sys.stderr)
            return 1
        print("Stack Compose synchronisée avec docker/stack.json.")
        return 0
    except (OSError, StackDefinitionError) as error:
        print(f"ERREUR : {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
