#!/usr/bin/env python3
"""Provider Apple Container pour la stack locale Blobora Portal.

Le provider consomme docker/stack.json, sans Docker Compose ni seconde définition
des services. Il utilise exclusivement le CLI natif `container`.
Python 3.11+, bibliothèque standard uniquement.
"""

from __future__ import annotations

import argparse
import copy
import json
import ipaddress
import http.client
import platform
import plistlib
import re
import shutil
import socket
import subprocess
import sys
import time
import tempfile
import uuid
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]
STACK_FILE = ROOT / "docker" / "stack.json"
CONTAINER_BIN = "container"
COMMAND_TIMEOUT = 180
HEALTH_TIMEOUT = 120
LABEL_INSTANCE = "io.blobora.instance"
LABEL_SERVICE = "io.blobora.service"


# La sonde ne reçoit qu'un répertoire temporaire dédié, jamais var ou vendor.
STORAGE_PROBE_PHP = r"""
$f = tempnam("/mnt/probe", "blobora-");
if ($f === false || dirname($f) !== "/mnt/probe") {
    if ($f !== false) @unlink($f);
    exit(10);
}
$g = $f . ".renamed";
try {
    $payload = "blobora-storage-probe";
    if (@file_put_contents($f, $payload, LOCK_EX) !== strlen($payload)) throw new RuntimeException("write");
    clearstatcache(true, $f);
    if (@file_get_contents($f) !== $payload) throw new RuntimeException("reopen");
    if (!@rename($f, $g)) throw new RuntimeException("rename");
    if (@file_get_contents($g) !== $payload) throw new RuntimeException("read");
    echo "BLOBORA_STORAGE_PROBE_OK";
} catch (RuntimeException $error) {
    fwrite(STDERR, "storage probe failed\n");
    $failed = true;
} finally {
    @unlink($f);
    @unlink($g);
}
if (!empty($failed)) exit(1);
"""

# Les deux processus PHP ne partagent que le volume de diagnostic.
NATIVE_PROBE_WRITE = r"""
$f = "/mnt/probe/check/payload";
$payload = "blobora-native-probe";
if (file_exists($f) || file_put_contents($f, $payload, LOCK_EX) !== strlen($payload)) exit(1);
if (file_get_contents($f) !== $payload || !rename($f, $f . ".ready")) exit(2);
echo "BLOBORA_NATIVE_WRITE_OK";
"""
NATIVE_PROBE_READ = r"""
$f = "/mnt/probe/check/payload.ready";
if (file_get_contents($f) !== "blobora-native-probe" || !unlink($f)) exit(1);
echo "BLOBORA_NATIVE_READ_OK";
"""
LABEL_PROBE = "io.blobora.storage-probe"


class ProviderError(RuntimeError):
    """Erreur exploitable du provider."""


class CommandRunner:
    """Exécute le CLI avec arguments séparés, sans shell et avec sortie bornée."""

    def __init__(self, executable: str = CONTAINER_BIN, timeout: int = COMMAND_TIMEOUT):
        self.executable = executable
        self.timeout = timeout

    def run(
        self, *args: str, check: bool = True, max_output: int | None = 16000
    ) -> str:
        command = [self.executable, *[str(arg) for arg in args]]
        try:
            result = subprocess.run(
                command,
                check=False,
                capture_output=True,
                text=True,
                timeout=self.timeout,
                stdin=subprocess.DEVNULL,
            )
        except FileNotFoundError as error:
            raise ProviderError("Apple Container CLI introuvable (binaire « container »).") from error
        except subprocess.TimeoutExpired as error:
            raise ProviderError("Délai dépassé pendant une commande Apple Container.") from error
        stdout = result.stdout or ""
        output = stdout if max_output is None else stdout[-max_output:]
        if result.returncode != 0 and check:
            # Ne jamais réinjecter les variables d'environnement ou commandes complètes.
            detail = (result.stderr or result.stdout or "").strip()[-1200:]
            raise ProviderError(
                f"Apple Container a refusé l'opération ({result.returncode}). "
                f"Détail : {detail or 'aucun détail fourni'}"
            )
        return output


def load_stack(path: Path = STACK_FILE) -> dict[str, Any]:
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as error:
        raise ProviderError(f"Définition de stack illisible : {error}") from error
    if data.get("schema_version") != 1 or not isinstance(data.get("services"), dict):
        raise ProviderError("Version ou structure de docker/stack.json non prise en charge.")
    return data


def safe_instance_id(value: str) -> str:
    slug = re.sub(r"[^a-z0-9-]+", "-", value.lower()).strip("-")
    if not slug or len(slug) > 36:
        raise ProviderError("Identifiant d'instance invalide (1 à 36 caractères utiles).")
    return slug


def host_compatibility(system: str | None = None, machine: str | None = None,
                       mac_version: str | None = None) -> tuple[bool, str]:
    system = system or platform.system()
    machine = machine or platform.machine()
    mac_version = mac_version or platform.mac_ver()[0]
    if system != "Darwin":
        return False, "Apple Container nécessite macOS."
    if machine not in {"arm64", "aarch64"}:
        return False, "Apple Container nécessite un Mac Apple Silicon (arm64)."
    try:
        parts = tuple(int(part) for part in mac_version.split(".")[:2])
    except ValueError:
        return False, "Impossible de déterminer la version de macOS."
    if not parts or parts[0] < 26:
        return False, "Apple Container requiert macOS 26 ou ultérieur."
    return True, f"macOS {mac_version}, Apple Silicon : plateforme compatible."


def json_output(runner: CommandRunner, *args: str) -> Any:
    # Les réponses JSON doivent rester intégrales : une troncature, même
    # limitée aux premiers/derniers octets, rend le document inexploitable.
    raw = runner.run(*args, max_output=None)
    # Certaines versions du CLI Apple renvoient une sortie vide lorsqu'une
    # liste (réseaux/volumes/containers) ne contient aucun élément.
    list_commands = {
        ("list", "--all", "--format", "json"),
        ("network", "list", "--format", "json"),
        ("volume", "list", "--format", "json"),
    }
    if not raw.strip() and args in list_commands:
        return []
    try:
        return json.loads(raw)
    except json.JSONDecodeError as error:
        command = "container " + " ".join(args)
        raise ProviderError(
            f"Sortie JSON invalide pour « {command} » "
            f"(ligne {error.lineno}, colonne {error.colno})."
        ) from error


def records(value: Any) -> list[dict[str, Any]]:
    if isinstance(value, list):
        return [item for item in value if isinstance(item, dict)]
    if isinstance(value, dict):
        for key in ("containers", "items", "results"):
            if isinstance(value.get(key), list):
                return [item for item in value[key] if isinstance(item, dict)]
        return [value]
    return []


def find_record(items: list[dict[str, Any]], name: str) -> dict[str, Any] | None:
    for item in items:
        if item.get("id") == name or item.get("name") == name:
            return item
        config = item.get("configuration")
        if isinstance(config, dict) and (
            config.get("name") == name or config.get("id") == name
        ):
            return item
    return None


def local_image_reference(images: list[dict[str, Any]], image: str) -> str | None:
    """Référence exacte, y compris configuration.name observé en CLI 1.7.1."""
    accepted = (image, f"docker.io/library/{image}")
    for item in images:
        config = item.get("configuration")
        names = [item.get("reference"), item.get("name")]
        if isinstance(config, dict):
            names.append(config.get("name"))
        for name in names:
            if isinstance(name, str) and name in accepted:
                return name
    return None


def container_ip(item: dict[str, Any], network_name: str | None = None) -> str | None:
    """Extrait l'IPv4 des formats JSON Apple Container (dont status.networks)."""

    def clean_address(value: Any) -> str | None:
        if not isinstance(value, str) or not value.strip():
            return None
        try:
            return str(ipaddress.IPv4Interface(value.strip()).ip)
        except ValueError:
            return None

    direct = clean_address(item.get("ip"))
    if direct and network_name is None:
        return direct

    # Apple Container expose les interfaces dans status.networks, sous forme
    # de liste, avec le champ ipv4Address (ex. "192.168.68.2/24").
    status = item.get("status")
    candidates = [item.get("networks")]
    if isinstance(status, dict):
        candidates.insert(0, status.get("networks"))

    for networks in candidates:
        if isinstance(networks, dict):
            entries = list(networks.values())
        elif isinstance(networks, list):
            entries = networks
        else:
            continue
        for network in entries:
            if not isinstance(network, dict):
                continue
            if network_name is not None and network.get("network") != network_name:
                continue
            for key in ("ipv4Address", "ip", "address"):
                address = clean_address(network.get(key))
                if address:
                    return address
    return None


def service_order(services: dict[str, Any]) -> list[str]:
    ordered: list[str] = []
    pending = set(services)
    while pending:
        ready = sorted(
            name for name in pending
            if set(services[name].get("depends_on", {})) <= set(ordered)
        )
        if not ready:
            raise ProviderError("Dépendances circulaires ou invalides dans la définition de stack.")
        ordered.extend(ready)
        pending.difference_update(ready)
    return ordered


class AppleContainerProvider:
    def __init__(self, root: Path = ROOT, runner: CommandRunner | None = None):
        self.root = root.resolve()
        self.runner = runner or CommandRunner()
        self.stack = load_stack(self.root / "docker" / "stack.json")

    def preflight(self, require_running: bool = True) -> list[str]:
        compatible, message = host_compatibility()
        if not compatible:
            raise ProviderError(message)
        if shutil.which(self.runner.executable) is None:
            raise ProviderError("Apple Container CLI absent : installer le paquet officiel Apple.")
        version = self.runner.run("system", "version", "--format", "json")
        if not version.strip():
            raise ProviderError("Version Apple Container indisponible.")
        if require_running:
            self.runner.run("system", "status", "--format", "json")
        return [message, "CLI Apple Container détecté.", "Service Apple Container opérationnel."]

    def storage_diagnostic(self, instance: str) -> dict[str, Any]:
        """Diagnostic passif : aucune création de répertoire, volume ou conteneur."""
        slug = safe_instance_id(instance)
        filesystem = None
        try:
            mount = self.root
            device = mount.stat().st_dev
            while mount.parent != mount and mount.parent.stat().st_dev == device:
                mount = mount.parent
            result = subprocess.run(
                ["/usr/sbin/diskutil", "info", "-plist", str(mount)],
                capture_output=True, check=False, timeout=10,
            )
            if result.returncode == 0:
                info = plistlib.loads(result.stdout)
                value = info.get("FilesystemType") if isinstance(info, dict) else None
                if isinstance(value, str) and value:
                    filesystem = value.lower()
        except (OSError, ValueError, plistlib.InvalidFileException, subprocess.TimeoutExpired):
            pass
        try:
            free_bytes = shutil.disk_usage(self.root).free
        except OSError:
            free_bytes = None
        checks = []
        for name in ("var", "vendor"):
            path = self.root / name
            try:
                if path.is_symlink():
                    state = "symlink"
                elif path.is_dir():
                    state = "directory"
                elif path.exists():
                    state = "not_directory"
                else:
                    state = "missing"
            except OSError:
                state = "unknown"
            checks.append({"name": name, "state": state})
        try:
            var = self.root / "var"
            host_data = (any(p.name not in {".htaccess", ".gitignore", ".gitkeep"} for p in var.iterdir())
                         if not var.is_symlink() and var.is_dir() else None)
        except OSError:
            host_data = None
        volume_names = [f"{slug}-{suffix}" for suffix in ("app-var", "app-vendor", "db-donnees")]
        try:
            volumes = records(json_output(self.runner, "volume", "list", "--format", "json"))
            volume_states = {name: "present" if find_record(volumes, name) else "absent"
                             for name in volume_names}
        except ProviderError:
            volume_states = dict.fromkeys(volume_names, "unknown")
        return {
            "schema_version": 1,
            "instance": slug,
            "filesystem": filesystem,
            "host_free_bytes": free_bytes,
            "mount_points": checks,
            "host_var_contains_data": host_data,
            "volumes": volume_states,
            "exfat_virtiofs_risk": True if filesystem == "exfat" else None,
            "write_probe": "not_run",
            "recommendation": (
                "native_storage_candidate" if filesystem == "exfat" and host_data is False
                and all(check["state"] in {"directory", "missing"} for check in checks)
                and all(state == "absent" for state in volume_states.values())
                else "manual_review"
            ),
        }

    def storage_probe(self, instance: str) -> dict[str, Any]:
        """Sonde explicite sur un dossier temporaire sous le projet, avec l'image locale."""
        slug = safe_instance_id(instance)
        self.preflight(require_running=True)
        report = self.storage_diagnostic(slug)
        image = f"blobora-local:{slug}-app"
        # Pas de build, ni de téléchargement implicite d'une image absente.
        try:
            images = records(json_output(self.runner, "image", "list", "--format", "json"))
        except ProviderError:
            report["write_probe"] = "unavailable"
            return report
        image = local_image_reference(images, image)
        if image is None:
            report["write_probe"] = "unavailable"
            return report
        try:
            with tempfile.TemporaryDirectory(prefix=".blobora-storage-probe-", dir=self.root) as directory:
                # UID 33 doit pouvoir créer dans ce dossier jetable uniquement.
                Path(directory).chmod(0o777)
                if "," in directory:
                    report["write_probe"] = "unavailable"
                    return report
                output = self.runner.run(
                    "run", "--rm", "--user", "33:33",
                    "--mount", f"type=bind,source={directory},target=/mnt/probe",
                    "--entrypoint", "php", image, "-r", STORAGE_PROBE_PHP,
                )
                report["write_probe"] = ("passed" if output.strip() == "BLOBORA_STORAGE_PROBE_OK"
                                         else "failed")
        except (OSError, ProviderError):
            report["write_probe"] = "failed"
        return report

    def native_volume_probe(self, instance: str) -> dict[str, Any]:
        """Vérifie la persistance entre deux conteneurs distincts, sans données métier."""
        slug = safe_instance_id(instance)
        self.preflight(require_running=True)
        report = self.storage_diagnostic(slug)
        report.update(native_volume_probe="unavailable", native_volume_cleanup="not_needed")
        image = f"blobora-local:{slug}-app"
        token = uuid.uuid4().hex
        volume = f"blb-storage-probe-{token}"
        created = False

        def owned() -> bool:
            record = find_record(records(json_output(self.runner, "volume", "inspect", volume)), volume)
            if not record:
                return False
            config = record.get("configuration", record)
            return bool(isinstance(config, dict) and isinstance(config.get("labels"), dict)
                        and config["labels"].get(LABEL_PROBE) == token)

        try:
            images = records(json_output(self.runner, "image", "list", "--format", "json"))
            image = local_image_reference(images, image)
            if image is None:
                return report
            if find_record(records(json_output(self.runner, "volume", "list", "--format", "json")), volume):
                return report
            self.runner.run("volume", "create", "--label", f"{LABEL_PROBE}={token}", volume)
            created = True
            if not owned():
                raise ProviderError("Identité du volume de sonde non vérifiée.")
            mount = f"{volume}:/mnt/probe"
            self.runner.run("run", "--rm", "--user", "0:0", "--volume", mount,
                            "--entrypoint", "sh", image, "-c",
                            "mkdir /mnt/probe/check && chown 33:33 /mnt/probe/check && chmod 700 /mnt/probe/check")
            for script, expected in ((NATIVE_PROBE_WRITE, "BLOBORA_NATIVE_WRITE_OK"),
                                     (NATIVE_PROBE_READ, "BLOBORA_NATIVE_READ_OK")):
                output = self.runner.run("run", "--rm", "--user", "33:33", "--volume", mount,
                                         "--entrypoint", "php", image, "-r", script)
                if output.strip() != expected:
                    raise ProviderError("Résultat inattendu de la sonde native.")
            report["native_volume_probe"] = "passed"
        except (OSError, ProviderError):
            report["native_volume_probe"] = "failed"
        finally:
            if created:
                try:
                    if not owned():
                        raise ProviderError("Identité du volume de sonde non vérifiée.")
                    self.runner.run("volume", "delete", volume)
                    report["native_volume_cleanup"] = "passed"
                except (OSError, ProviderError):
                    report["native_volume_cleanup"] = "failed"
                    report["native_volume_probe"] = "failed"
                    report["native_volume_residual"] = volume
        return report

    def instance_names(self, instance: str) -> tuple[str, str]:
        slug = safe_instance_id(instance)
        return f"blb-{slug}", f"blb-{slug}-"

    def _containers(self) -> list[dict[str, Any]]:
        return records(json_output(self.runner, "list", "--all", "--format", "json"))

    def _networks(self) -> list[dict[str, Any]]:
        return records(json_output(self.runner, "network", "list", "--format", "json"))

    def _ensure_network(self, network: str) -> None:
        if find_record(self._networks(), network) is None:
            self.runner.run("network", "create", network)

    def _ensure_volume(self, volume: str, instance: str) -> None:
        raw = json_output(self.runner, "volume", "list", "--format", "json")
        if find_record(records(raw), volume) is None:
            self.runner.run(
                "volume", "create",
                "--label", f"{LABEL_INSTANCE}={instance}",
                volume,
            )

    def _container_record(self, name: str) -> dict[str, Any] | None:
        return find_record(self._containers(), name)

    def _container_state(self, record: dict[str, Any]) -> str:
        state = record.get("state", "")
        if not state and isinstance(record.get("status"), dict):
            state = record["status"].get("state", "")
        if isinstance(state, dict):
            state = state.get("status", "")
        return str(state).lower()

    def _ensure_started(self, name: str) -> dict[str, Any]:
        record = self._container_record(name)
        if record is None:
            raise ProviderError(f"Conteneur attendu introuvable : {name}.")
        if self._container_state(record) not in {"running", "started"}:
            self.runner.run("start", name)
        refreshed = self._container_record(name)
        if refreshed is None:
            raise ProviderError(f"Conteneur introuvable après démarrage : {name}.")
        return refreshed

    def _create_or_start(self, name: str, image: str, network: str, instance: str,
                         service: str, options: list[str], command: list[str] | None = None,
                         repair_network: bool = False) -> None:
        existing = self._container_record(name)
        if existing is not None:
            try:
                self._check_existing_dsn(existing, options, name)
            except ProviderError:
                if not repair_network:
                    raise
                self._repair_sql_container(existing, name, instance, service, network, options)
            else:
                self._ensure_started(name)
                return
        args = [
            "run", "--detach", "--name", name,
            "--label", f"{LABEL_INSTANCE}={instance}",
            "--label", f"{LABEL_SERVICE}={service}",
            "--network", network,
            *options,
            image,
        ]
        if command:
            args.extend(command)
        self.runner.run(*args)

    def _check_existing_dsn(self, record: dict[str, Any], options: list[str], name: str) -> None:
        """Refuse une configuration obsolète sans supprimer un conteneur ni ses données."""
        keys = {"PORTAIL_DB_DSN", "PORTAIL_TEST_DB_DSN"}
        expected = {}
        for index, option in enumerate(options[:-1]):
            if option == "--env":
                key, _, value = options[index + 1].partition("=")
                if key in keys:
                    expected[key] = value
        if not expected:
            return
        config = record.get("configuration", {})
        process = config.get("initProcess", {}) if isinstance(config, dict) else {}
        env = process.get("environment", []) if isinstance(process, dict) else []
        actual = {}
        if isinstance(env, list):
            for entry in env:
                if isinstance(entry, str):
                    key, _, value = entry.partition("=")
                    if key in keys:
                        actual[key] = value
        if any(actual.get(key) != value for key, value in expected.items()):
            raise ProviderError(
                f"Configuration SQL obsolète ou non vérifiable pour {name}. "
                "La base a pu changer d'adresse. Recréation contrôlée du service "
                "nécessaire après vérification des montages et sauvegarde ; "
                "aucun conteneur ni volume supprimé."
            )

    def _repair_sql_container(self, record: dict[str, Any], name: str, instance: str,
                              service: str, network: str, options: list[str]) -> None:
        """Remplace seulement un dépendant natif identifié, après contrôle des données."""
        if service not in {"app", "planificateur"} or name != f"blb-{instance}-{service}":
            raise ProviderError("Seuls les dépendants SQL peuvent être recréés.")
        config = record.get("configuration", {})
        if not isinstance(config, dict):
            raise ProviderError("Configuration non vérifiable ; réparation refusée.")
        labels = config.get("labels", {})
        if not isinstance(labels, dict) or labels.get(LABEL_INSTANCE) != instance or labels.get(LABEL_SERVICE) != service:
            raise ProviderError("Identité du conteneur non vérifiable ; réparation refusée.")
        expected = {
            "/var/www/blobora/var": f"{instance}-app-var",
            "/var/www/blobora/vendor": f"{instance}-app-vendor",
        }
        mounts = config.get("mounts", [])
        if not isinstance(mounts, list) or len(mounts) != 3:
            raise ProviderError("Montages non standard ; réparation refusée.")
        seen = set()
        for mount in mounts:
            if not isinstance(mount, dict):
                raise ProviderError("Montages non vérifiables ; réparation refusée.")
            target = mount.get("destination")
            kind = mount.get("type", {})
            flags = mount.get("options") or []
            if not isinstance(kind, dict) or not isinstance(flags, list):
                raise ProviderError("Montages non vérifiables ; réparation refusée.")
            if target == "/var/www/blobora":
                valid = ("virtiofs" in kind and mount.get("source") == str(self.root)
                         and "ro" in flags)
            elif target in expected:
                volume = kind.get("volume", {})
                valid = isinstance(volume, dict) and volume.get("name") == expected[target] and "ro" not in flags
            else:
                valid = False
            if not valid or target in seen:
                raise ProviderError("Montages non conformes ; réparation refusée.")
            seen.add(target)
        if seen != set(expected) | {"/var/www/blobora"}:
            raise ProviderError("Montages incomplets ; réparation refusée.")
        volumes = records(json_output(self.runner, "volume", "list", "--format", "json"))
        if any(find_record(volumes, volume) is None for volume in expected.values()):
            raise ProviderError("Volume persistant absent ; réparation refusée.")
        # Une réparation réseau ne doit pas introduire d'autres changements de configuration.
        process = config.get("initProcess", {})
        current = process.get("environment", []) if isinstance(process, dict) else []
        if not isinstance(current, list):
            raise ProviderError("Environnement non vérifiable ; réparation refusée.")
        env = dict(item.split("=", 1) for item in current if isinstance(item, str) and "=" in item)
        changed = False
        for index, option in enumerate(options[:-1]):
            if option != "--env":
                continue
            key, _, value = options[index + 1].partition("=")
            old = env.get(key)
            if old == value:
                continue
            if key not in {"PORTAIL_DB_DSN", "PORTAIL_TEST_DB_DSN"} or not isinstance(old, str):
                raise ProviderError("Configuration hors réseau modifiée ; réparation refusée.")
            pattern = r"(?<=host=)[^;]+(?=;)"
            if re.sub(pattern, "DB_HOST", old) != re.sub(pattern, "DB_HOST", value):
                raise ProviderError("DSN modifié au-delà de l'adresse ; réparation refusée.")
            changed = True
        if not changed:
            raise ProviderError("Changement réseau non établi ; réparation refusée.")
        networks = config.get("networks", [])
        if (not isinstance(networks, list) or len(networks) != 1
                or not isinstance(networks[0], dict) or networks[0].get("network") != network):
            raise ProviderError("Réseau existant non conforme ; réparation refusée.")
        wanted_ports = [options[index + 1] for index, option in enumerate(options[:-1]) if option == "--publish"]
        published = config.get("publishedPorts", [])
        if not isinstance(published, list) or any(not isinstance(port, dict) for port in published):
            raise ProviderError("Ports non vérifiables ; réparation refusée.")
        actual_ports = [
            f"{port.get('hostAddress')}:{port.get('hostPort')}:{port.get('containerPort')}"
            for port in published
            if port.get("proto") == "tcp" and port.get("count") == 1
        ]
        if len(actual_ports) != len(published) or sorted(wanted_ports) != sorted(actual_ports):
            raise ProviderError("Ports non conformes ; réparation refusée.")
        state = self._container_state(record)
        if state in {"running", "started"}:
            self.runner.run("stop", "--time", "10", name)
        elif state not in {"stopped", "exited"}:
            raise ProviderError("État du conteneur non vérifiable ; réparation refusée.")
        # Pas de --force, pas de suppression de volume, jamais de DB.
        self.runner.run("delete", name)

    def _wait_host_port(self, port: int, service: str) -> None:
        deadline = time.monotonic() + 45
        while time.monotonic() < deadline:
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=1):
                    return
            except OSError:
                time.sleep(1)
        raise ProviderError(
            f"Le port hôte 127.0.0.1:{port} du service {service} n'est pas accessible."
        )

    def _wait_http(self, port: int) -> None:
        deadline = time.monotonic() + 45
        while time.monotonic() < deadline:
            connection = http.client.HTTPConnection("127.0.0.1", port, timeout=2)
            try:
                connection.request("GET", "/")
                response = connection.getresponse()
                if response.status in {200, 302, 303}:
                    return
            except (OSError, http.client.HTTPException):
                pass
            finally:
                connection.close()
            time.sleep(1)
        raise ProviderError("Le portail ne renvoie pas de réponse HTTP attendue.")

    def _wait_database(self, name: str, network: str) -> str:
        deadline = time.monotonic() + HEALTH_TIMEOUT
        last_error = ""
        while time.monotonic() < deadline:
            try:
                self.runner.run("exec", name, "healthcheck.sh", "--connect", "--innodb_initialized")
                record = self._container_record(name)
                if record:
                    address = container_ip(record, network)
                    if address:
                        return address
                last_error = "adresse IP du conteneur non publiée par le CLI"
            except ProviderError as error:
                last_error = str(error)
            time.sleep(2)
        raise ProviderError(
            "MariaDB n'est pas devenue disponible dans le délai prévu. "
            f"Dernier diagnostic : {last_error}"
        )

    def _mount_options(self, service: dict[str, Any], instance: str) -> list[str]:
        options: list[str] = []
        for mount in service.get("volumes", []):
            source = mount["source"]
            if mount["type"] == "volume":
                source = f"{instance}-{source}"
                self._ensure_volume(source, instance)
            else:
                host_path = (self.root / source).resolve()
                if host_path != self.root and self.root not in host_path.parents:
                    raise ProviderError("Un montage bind sort de la racine du projet.")
                if not host_path.exists():
                    raise ProviderError(f"Source de montage absente : {source}.")
                source = str(host_path)
            value = f"{source}:{mount['target']}"
            if mount.get("read_only"):
                value += ":ro"
            options.extend(["--volume", value])
        return options

    def _native_definition(self, definition: dict[str, Any]) -> dict[str, Any]:
        """Profil Apple explicite : seul le code reste sur le bind hôte."""
        result = copy.deepcopy(definition)
        for mount in result.get("volumes", []):
            if mount["target"] == "/var/www/blobora":
                mount["read_only"] = True
        result["volumes"].extend([
            {"type": "volume", "source": "app-var", "target": "/var/www/blobora/var"},
            {"type": "volume", "source": "app-vendor", "target": "/var/www/blobora/vendor"},
        ])
        return result

    def _check_storage_profile(self, slug: str, native_storage: bool) -> None:
        """Ne jamais masquer les données d'une instance ni réutiliser un profil différent."""
        existing_app = False
        for service in ("app", "planificateur"):
            record = self._container_record(f"blb-{slug}-{service}")
            if record is None:
                continue
            existing_app = True
            config = record.get("configuration", {})
            mounts = config.get("mounts", []) if isinstance(config, dict) else []
            expected = {
                "/var/www/blobora/var": f"{slug}-app-var",
                "/var/www/blobora/vendor": f"{slug}-app-vendor",
            }
            actual = {}
            root_read_only = False
            root_found = False
            for mount in mounts if isinstance(mounts, list) else []:
                if not isinstance(mount, dict):
                    continue
                target = mount.get("destination")
                if target == "/var/www/blobora":
                    root_found = True
                    root_read_only = "ro" in (mount.get("options") or [])
                if target in expected:
                    kind = mount.get("type", {})
                    volume = kind.get("volume", {}) if isinstance(kind, dict) else {}
                    actual[target] = volume.get("name") if isinstance(volume, dict) else None
            if native_storage:
                matches = actual == expected and root_read_only
            else:
                matches = not actual and not root_read_only
            if not root_found or not matches:
                raise ProviderError(
                    "Profil de stockage existant différent ou invérifiable ; "
                    "migration explicite nécessaire. Aucun montage modifié."
                )
        if not native_storage:
            return
        volumes = records(json_output(self.runner, "volume", "list", "--format", "json"))
        var_exists = find_record(volumes, f"{slug}-app-var") is not None
        vendor_exists = find_record(volumes, f"{slug}-app-vendor") is not None
        if existing_app and not (var_exists and vendor_exists):
            raise ProviderError("Volumes natifs existants manquants ; restauration requise.")
        if not existing_app and self._container_record(f"blb-{slug}-db") is not None and not var_exists:
            raise ProviderError("Base existante sans volume var natif ; migration explicite requise.")
        var = self.root / "var"
        vendor = self.root / "vendor"
        for path in (var, vendor):
            if path.is_symlink() or (path.exists() and not path.is_dir()):
                raise ProviderError(f"Point de montage {path.name} : répertoire réel requis.")
        if var.exists() and any(p.name not in {".htaccess", ".gitignore", ".gitkeep"} for p in var.iterdir()):
            raise ProviderError("var contient des données hôte : migration explicite requise.")
        if not (self.root / "composer.lock").is_file():
            raise ProviderError("composer.lock requis pour le profil natif.")
        for path in (var, vendor):
            path.mkdir(exist_ok=True)

    def _prepare_native_storage(self, image: str, options: list[str], network: str) -> None:
        """Initialise les volumes avant Apache, sans modifier le bind en lecture seule."""
        mounts = []
        for index, option in enumerate(options[:-1]):
            if option == "--volume":
                mounts.extend([option, options[index + 1]])
        self.runner.run(
            "run", "--rm", "--network", network, *mounts,
            "--entrypoint", "sh", image, "-ec",
            'cd /var/www/blobora; '
            'mkdir -p var/cache var/logs var/uploads; '
            'chown 33:33 var var/cache var/logs var/uploads; '
            'chmod 0750 var var/cache var/logs var/uploads; '
            'printf "Require all denied\\n" > var/.htaccess; '
            'COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache '
            'composer install --no-interaction --no-plugins --no-scripts --prefer-dist; '
            'test -f vendor/autoload.php',
        )

    def _environment_options(self, environment: dict[str, str], db_ip: str | None) -> list[str]:
        options: list[str] = []
        for key, original in environment.items():
            value = original
            if db_ip and key in {"PORTAIL_DB_DSN", "PORTAIL_TEST_DB_DSN"}:
                value = value.replace("host=db;", f"host={db_ip};")
            options.extend(["--env", f"{key}={value}"])
        return options

    def start(self, instance: str, app_port: int = 8080, mail_port: int = 8025,
              with_scheduler: bool = False, native_storage: bool = False,
              repair_network: bool = False) -> list[str]:
        slug = safe_instance_id(instance)
        if repair_network and not native_storage:
            raise ProviderError("La réparation réseau exige le profil natif et une sauvegarde vérifiée.")
        if not (1 <= app_port <= 65535 and 1 <= mail_port <= 65535):
            raise ProviderError("Les ports doivent être compris entre 1 et 65535.")
        if app_port == mail_port:
            raise ProviderError("Les ports HTTP du portail et de Mailpit doivent être distincts.")
        # Le démarrage initial du service Apple peut nécessiter une installation
        # du noyau et une interaction administrateur : il reste une étape explicite.
        self.preflight(require_running=True)
        self._check_storage_profile(slug, native_storage)
        network = f"blb-{slug}"
        self._ensure_network(network)
        services = self.stack["services"]
        names = {name: f"blb-{slug}-{name}" for name in services}
        started: list[str] = []

        # La définition commune reste la seule source des dépendances et paramètres.
        for service_name in service_order(services):
            if service_name == "planificateur" and not with_scheduler:
                continue
            definition = services[service_name]
            if native_storage and service_name in {"app", "planificateur"}:
                definition = self._native_definition(definition)
            name = names[service_name]
            # _create_or_start ajoute les labels communs ; options contient
            # uniquement les paramètres propres au service.
            options = []
            if service_name == "db":
                options.extend(self._environment_options(definition.get("environment", {}), None))
                options.extend(self._mount_options(definition, slug))
                self._create_or_start(name, definition["image"], network, slug,
                                      service_name, options)
                db_ip = self._wait_database(name, network)
                started.append(f"MariaDB prête ({db_ip}).")
                continue

            db_ip = None
            if "db" in definition.get("depends_on", {}):
                db_record = self._container_record(names["db"])
                db_ip = container_ip(db_record or {}, network)
                if not db_ip:
                    raise ProviderError("Impossible de déterminer l'adresse IP de MariaDB.")
            if "build" in definition:
                image = f"blobora-local:{slug}-app"
                build = definition["build"]
                context = (self.root / build["context"]).resolve()
                dockerfile = (self.root / build["dockerfile"]).resolve()
                if self.root not in context.parents and context != self.root:
                    raise ProviderError("Contexte de build hors de la racine du projet.")
                if self.root not in dockerfile.parents:
                    raise ProviderError("Dockerfile hors de la racine du projet.")
                self.runner.run("build", "--tag", image, "--file", str(dockerfile), str(context))
            else:
                image = definition["image"]
            options.extend(self._environment_options(definition.get("environment", {}), db_ip))
            options.extend(self._mount_options(definition, slug))
            for mapping in definition.get("ports", []):
                host, guest = mapping.split(":", 1)
                if service_name == "app":
                    host = str(app_port)
                elif service_name == "mail":
                    host = str(mail_port)
                options.extend(["--publish", f"127.0.0.1:{host}:{guest}"])
            if definition.get("working_dir"):
                options.extend(["--workdir", definition["working_dir"]])
            command = None
            if service_name == "planificateur":
                entrypoint = definition.get("entrypoint", [])
                if entrypoint:
                    options.extend(["--entrypoint", entrypoint[0]])
                    command = entrypoint[1:]
            if native_storage and service_name == "app" and self._container_record(name) is None:
                self._prepare_native_storage(image, options, network)
            self._create_or_start(name, image, network, slug, service_name, options, command,
                                  repair_network=repair_network)
            if service_name == "app":
                # Vérifie la liaison réelle vers MariaDB avec les identifiants
                # déjà injectés dans le conteneur, sans les journaliser.
                self.runner.run(
                    "exec", name, "php", "-r",
                    'new PDO(getenv("PORTAIL_DB_DSN"), getenv("PORTAIL_DB_UTILISATEUR"), getenv("PORTAIL_DB_MOT_DE_PASSE"));',
                )
                self._wait_host_port(app_port, service_name)
                self._wait_http(app_port)
            elif service_name == "mail":
                self._wait_host_port(mail_port, service_name)
            started.append(f"{service_name} démarré.")
        return started

    def stop(self, instance: str) -> list[str]:
        slug = safe_instance_id(instance)
        names = {name: f"blb-{slug}-{name}" for name in self.stack["services"]}
        existing = self._containers()
        stopped: list[str] = []
        for service in reversed(service_order(self.stack["services"])):
            name = names[service]
            if find_record(existing, name) is not None:
                self.runner.run("stop", "--time", "10", name, check=False)
                stopped.append(name)
        return stopped

    def status(self, instance: str) -> list[dict[str, str]]:
        slug = safe_instance_id(instance)
        current = self._containers()
        result = []
        for service in self.stack["services"]:
            name = f"blb-{slug}-{service}"
            record = find_record(current, name)
            result.append({
                "service": service,
                "container": name,
                "state": self._container_state(record) if record else "absent",
            })
        return result

    def plan(self, instance: str, with_scheduler: bool = False, native_storage: bool = False) -> list[str]:
        slug = safe_instance_id(instance)
        lines = [
            f"Instance : {slug}",
            f"Réseau isolé : blb-{slug}",
            f"Volume SQL : {slug}-db-donnees (conservé à l'arrêt)",
            "Moteur : Apple Container (macOS 26+, Apple Silicon)",
            "DNS : aucun nom de service court supposé ; l'application reçoit l'IP de MariaDB.",
        ]
        for service in service_order(self.stack["services"]):
            if service == "planificateur" and not with_scheduler:
                continue
            lines.append(f"Service : {service} → blb-{slug}-{service}")
        if native_storage:
            lines.append(f"Stockage natif : {slug}-app-var et {slug}-app-vendor ; code en lecture seule.")
        lines.append("Les commandes stop ne suppriment ni volumes, ni réseau, ni conteneurs.")
        return lines


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("doctor", "plan", "start", "stop", "status", "storage", "storage-probe", "native-volume-probe"))
    parser.add_argument("--instance", default="portal-test")
    parser.add_argument("--root", type=Path, default=ROOT)
    parser.add_argument("--app-port", type=int, default=8080)
    parser.add_argument("--mail-port", type=int, default=8025)
    parser.add_argument("--with-scheduler", action="store_true")
    parser.add_argument("--native-storage", action="store_true", help="Profil Apple isolé, sans migration automatique.")
    parser.add_argument("--repair-network", action="store_true",
                        help="Autorise la recréation ciblée après sauvegarde vérifiée par l’opérateur.")
    args = parser.parse_args()
    if args.repair_network and args.action != "start":
        parser.error("--repair-network est réservé à start.")
    try:
        provider = AppleContainerProvider(args.root)
        if args.action == "doctor":
            for line in provider.preflight():
                print(f"OK — {line}")
        elif args.action == "storage":
            print(json.dumps(provider.storage_diagnostic(args.instance), ensure_ascii=False))
        elif args.action == "storage-probe":
            report = provider.storage_probe(args.instance)
            print(json.dumps(report, ensure_ascii=False))
            return 0 if report["write_probe"] == "passed" else 2
        elif args.action == "native-volume-probe":
            report = provider.native_volume_probe(args.instance)
            print(json.dumps(report, ensure_ascii=False))
            return 0 if report["native_volume_probe"] == "passed" else 2
        elif args.action == "plan":
            for line in provider.plan(args.instance, args.with_scheduler, args.native_storage):
                print(line)
        elif args.action == "start":
            for line in provider.start(args.instance, args.app_port, args.mail_port,
                                       args.with_scheduler, args.native_storage, args.repair_network):
                print(f"OK — {line}")
        elif args.action == "stop":
            stopped = provider.stop(args.instance)
            print("Conteneurs arrêtés : " + (", ".join(stopped) if stopped else "aucun"))
            print("Les données persistantes sont conservées.")
        elif args.action == "status":
            for item in provider.status(args.instance):
                print(f"{item['service']}: {item['state']} ({item['container']})")
        return 0
    except ProviderError as error:
        print(f"ERREUR — {error}", file=sys.stderr)
        print("Aucune bascule vers Docker Compose n'a été effectuée.", file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
