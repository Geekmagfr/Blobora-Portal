"""Tests du provider Apple Container sans moteur macOS réel."""

import importlib.util
import unittest
import tempfile
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location(
    "apple_container_provider", ROOT / "tools" / "apple_container_provider.py"
)
MODULE = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(MODULE)


class FakeRunner:
    executable = "container"

    def __init__(self):
        self.calls = []

    def run(self, *args, check=True, max_output=16000):
        self.calls.append(args)
        if args == ("list", "--all", "--format", "json"):
            return '[{"id":"blb-demo-db","state":"running","ip":"192.168.65.2"}]'
        if args == ("network", "list", "--format", "json"):
            return '[{"id":"blb-demo"}]'
        if args == ("volume", "list", "--format", "json"):
            return '[{"id":"demo-db-donnees"}]'
        return "{}"


class AppleContainerProviderTest(unittest.TestCase):
    def test_requires_macos_apple_silicon_and_macos_26(self):
        self.assertFalse(MODULE.host_compatibility("Linux", "arm64", "26.0")[0])
        self.assertFalse(MODULE.host_compatibility("Darwin", "x86_64", "26.0")[0])
        self.assertFalse(MODULE.host_compatibility("Darwin", "arm64", "15.0")[0])
        self.assertTrue(MODULE.host_compatibility("Darwin", "arm64", "26.0")[0])

    def test_empty_apple_cli_list_output_is_treated_as_empty_list(self):
        class EmptyListRunner:
            def run(self, *args, max_output=16000):
                self.max_output = max_output
                return ""

        self.assertEqual(
            MODULE.json_output(EmptyListRunner(), "network", "list", "--format", "json"),
            [],
        )
        self.assertEqual(
            MODULE.json_output(EmptyListRunner(), "volume", "list", "--format", "json"),
            [],
        )

    def test_invalid_json_error_identifies_the_failing_cli_command(self):
        class InvalidJsonRunner:
            def run(self, *args, max_output=16000):
                self.max_output = max_output
                return "not-json"

        with self.assertRaisesRegex(
            MODULE.ProviderError, r"container network list --format json"
        ):
            MODULE.json_output(
                InvalidJsonRunner(), "network", "list", "--format", "json"
            )

    def test_find_record_supports_apple_configuration_id(self):
        record = {"configuration": {"id": "blb-portail-test-db"}}
        self.assertIs(MODULE.find_record([record], "blb-portail-test-db"), record)

    def test_container_state_reads_apple_status_state(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        self.assertEqual(
            provider._container_state({"status": {"state": "running"}}),
            "running",
        )

    def test_container_ip_reads_apple_container_status_networks_fixture(self):
        # Structure observée avec container list --all --format json sur macOS.
        record = {
            "configuration": {"id": "blb-portail-test-db"},
            "status": {
                "networks": [{
                    "hostname": "blb-portail-test-db",
                    "ipv4Address": "192.168.68.2/24",
                    "ipv4Gateway": "192.168.68.1",
                    "network": "blb-portail-test",
                }],
                "state": "running",
            },
        }
        self.assertEqual(MODULE.container_ip(record), "192.168.68.2")

    def test_container_ip_keeps_legacy_top_level_format(self):
        self.assertEqual(
            MODULE.container_ip({"id": "db", "ip": "192.168.65.2/24"}),
            "192.168.65.2",
        )

    def test_network_specific_ip_rejects_wrong_network_and_invalid_ipv4(self):
        record = {"ip": "192.168.65.1", "status": {"networks": [
            {"network": "other", "ipv4Address": "192.168.65.2/24"},
            {"network": "blb-demo", "ipv4Address": "999.1.1.1/24"},
            {"network": "blb-demo", "ipv4Address": "192.168.68.5/24"},
        ]}}
        self.assertEqual(MODULE.container_ip(record, "blb-demo"), "192.168.68.5")
        self.assertIsNone(MODULE.container_ip(record, "missing"))
        self.assertIsNone(MODULE.container_ip({"ip": "1.2.3.4/99"}))

    def test_stale_dsn_refuses_restart_without_mutation(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        record = {"configuration": {"initProcess": {"environment": [
            "PORTAIL_DB_DSN=mysql:host=192.168.68.2;port=3306",
            "PORTAIL_TEST_DB_DSN=mysql:host=192.168.68.2;port=3306",
        ]}}}
        options = ["--env", "PORTAIL_DB_DSN=mysql:host=192.168.68.5;port=3306"]
        with patch.object(provider, "_container_record", return_value=record):
            with self.assertRaisesRegex(MODULE.ProviderError, "Configuration SQL obsolète"):
                provider._create_or_start("app", "image", "blb-demo", "demo", "app", options)
        self.assertEqual(runner.calls, [])
        provider._check_existing_dsn(record, [
            "--env", "PORTAIL_DB_DSN=mysql:host=192.168.68.2;port=3306",
            "--env", "PORTAIL_TEST_DB_DSN=mysql:host=192.168.68.2;port=3306",
        ], "app")
        with self.assertRaises(MODULE.ProviderError):
            provider._check_existing_dsn({}, options, "app")

    def test_native_definition_is_shared_without_mutating_stack(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        for service in ("app", "planificateur"):
            definition = provider.stack["services"][service]
            native = provider._native_definition(definition)
            self.assertTrue(native["volumes"][0]["read_only"])
            self.assertEqual(native["volumes"][1]["source"], "app-var")
            self.assertEqual(native["volumes"][2]["source"], "app-vendor")
            self.assertEqual(len(definition["volumes"]), 1)

    def test_native_storage_rejects_host_data_and_symlink(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with tempfile.TemporaryDirectory() as directory, patch.object(provider, "_container_record", return_value=None):
            provider.root = Path(directory)
            (provider.root / "composer.lock").touch()
            (provider.root / "var").mkdir()
            (provider.root / "var" / "installed.lock").touch()
            with self.assertRaisesRegex(MODULE.ProviderError, "données hôte"):
                provider._check_storage_profile("demo", True)
            (provider.root / "var" / "installed.lock").unlink()
            (provider.root / "vendor").symlink_to(provider.root / "var")
            with self.assertRaisesRegex(MODULE.ProviderError, "répertoire réel"):
                provider._check_storage_profile("demo", True)
            (provider.root / "vendor").unlink()
            provider._check_storage_profile("demo", True)
            self.assertTrue((provider.root / "vendor").is_dir())

    def test_storage_profile_mismatch_refuses_existing_container(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        record = {"configuration": {"mounts": [{"destination": "/var/www/blobora",
                    "options": [], "type": {"virtiofs": {}}}]}}
        with patch.object(provider, "_container_record", return_value=record):
            with self.assertRaisesRegex(MODULE.ProviderError, "migration explicite"):
                provider._check_storage_profile("demo", True)
            provider._check_storage_profile("demo", False)

    def test_native_storage_rejects_existing_db_without_var_volume(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with self.assertRaisesRegex(MODULE.ProviderError, "Base existante"):
            provider._check_storage_profile("demo", True)

    def test_native_preparation_uses_only_mount_options(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        provider._prepare_native_storage("image", [
            "--env", "SECRET=not-forwarded", "--volume", "demo-app-var:/var/www/blobora/var"
        ], "blb-demo")
        call = runner.calls[-1]
        self.assertIn("demo-app-var:/var/www/blobora/var", call)
        self.assertNotIn("SECRET=not-forwarded", call)
        self.assertIn("composer install", call[-1])

    def test_repair_only_recreates_verified_native_dependent(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        record = {"status": {"state": "running"}, "configuration": {
            "labels": {MODULE.LABEL_INSTANCE: "demo", MODULE.LABEL_SERVICE: "app"},
            "networks": [{"network": "blb-demo"}],
            "publishedPorts": [],
            "mounts": [
                {"destination": "/var/www/blobora", "source": str(ROOT),
                 "type": {"virtiofs": {}}, "options": ["ro"]},
                {"destination": "/var/www/blobora/var", "type": {"volume": {"name": "demo-app-var"}}},
                {"destination": "/var/www/blobora/vendor", "type": {"volume": {"name": "demo-app-vendor"}}},
            ],
            "initProcess": {"environment": ["PORTAIL_DB_DSN=mysql:host=192.168.64.2;port=3306"]},
        }}
        options = ["--env", "PORTAIL_DB_DSN=mysql:host=192.168.64.5;port=3306"]
        volumes = [{"id": "demo-app-var"}, {"id": "demo-app-vendor"}]
        with patch.object(provider, "_container_record", return_value=record), patch.object(MODULE, "json_output", return_value=volumes):
            provider._create_or_start("blb-demo-app", "image", "blb-demo", "demo", "app", options, repair_network=True)
        self.assertEqual(runner.calls[0], ("stop", "--time", "10", "blb-demo-app"))
        self.assertEqual(runner.calls[1], ("delete", "blb-demo-app"))
        self.assertEqual(runner.calls[2][:3], ("run", "--detach", "--name"))
        runner.calls.clear()
        with patch.object(MODULE, "json_output", return_value=[]):
            with self.assertRaisesRegex(MODULE.ProviderError, "Volume persistant absent"):
                provider._repair_sql_container(record, "blb-demo-app", "demo", "app", "blb-demo", options)
        self.assertEqual(runner.calls, [])
        with patch.object(MODULE, "json_output", return_value=volumes):
            with self.assertRaisesRegex(MODULE.ProviderError, "au-delà"):
                provider._repair_sql_container(record, "blb-demo-app", "demo", "app", "blb-demo",
                    ["--env", "PORTAIL_DB_DSN=mysql:host=192.168.64.5;port=3307"])
        self.assertEqual(runner.calls, [])

    def test_repair_requires_native_storage(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with self.assertRaisesRegex(MODULE.ProviderError, "profil natif"):
            provider.start("demo", repair_network=True)

    def test_http_probe_checks_response_not_just_tcp(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with patch.object(MODULE.http.client, "HTTPConnection") as factory:
            connection = factory.return_value
            connection.getresponse.return_value.status = 302
            provider._wait_http(8080)
            factory.assert_called_once_with("127.0.0.1", 8080, timeout=2)
            connection.request.assert_called_once_with("GET", "/")
            connection.close.assert_called_once()

    def test_storage_diagnostic_is_passive_and_reports_exfat(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        with tempfile.TemporaryDirectory() as directory:
            provider.root = Path(directory)
            (provider.root / "var").mkdir()
            with patch.object(MODULE.subprocess, "run") as run:
                run.return_value.returncode = 0
                run.return_value.stdout = MODULE.plistlib.dumps({"FilesystemType": "exfat"})
                result = provider.storage_diagnostic("demo")
            self.assertEqual(result["filesystem"], "exfat")
            self.assertEqual(result["recommendation"], "manual_review")
            with patch.object(MODULE.subprocess, "run") as run, patch.object(MODULE, "json_output", return_value=[]):
                run.return_value.returncode = 0
                run.return_value.stdout = MODULE.plistlib.dumps({"FilesystemType": "exfat"})
                self.assertEqual(provider.storage_diagnostic("demo")["recommendation"], "native_storage_candidate")
            self.assertEqual(result["write_probe"], "not_run")
            self.assertEqual(result["volumes"]["demo-db-donnees"], "present")
            self.assertFalse((provider.root / "vendor").exists())
            self.assertEqual(runner.calls, [("volume", "list", "--format", "json")])

    def test_storage_diagnostic_does_not_assume_unknown_filesystem_safe(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with tempfile.TemporaryDirectory() as directory:
            provider.root = Path(directory)
            (provider.root / "var").mkdir()
            (provider.root / "var" / "installed.lock").touch()
            (provider.root / "vendor").symlink_to(provider.root / "var")
            with patch.object(MODULE.subprocess, "run", side_effect=OSError):
                result = provider.storage_diagnostic("demo")
            self.assertIsNone(result["filesystem"])
            self.assertIsNone(result["exfat_virtiofs_risk"])
            self.assertTrue(result["host_var_contains_data"])
            self.assertEqual(result["mount_points"][1]["state"], "symlink")
            self.assertEqual(result["recommendation"], "manual_review")

    def test_local_image_reference_matches_only_exact_names(self):
        image = "blobora-local:demo-app"
        canonical = "docker.io/library/" + image
        for record in ({"reference": image}, {"name": canonical}, {"configuration": {"name": canonical}}):
            self.assertIn(MODULE.local_image_reference([record], image), (image, canonical))
        self.assertIsNone(MODULE.local_image_reference([
            {"configuration": {"name": canonical + "-other"}},
            {"configuration": {"name": ["invalid"]}},
            {"configuration": None},
            {"name": "registry.example/" + image},
        ], image))

    def test_storage_probe_uses_disposable_directory_and_web_uid(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        with tempfile.TemporaryDirectory() as directory:
            provider.root = Path(directory)
            def run_probe(*args, **kwargs):
                self.assertIn("33:33", args)
                self.assertIn("--rm", args)
                self.assertIn("BLOBORA_STORAGE_PROBE_OK", args[-1])
                self.assertIn("docker.io/library/blobora-local:demo-app", args)
                return "BLOBORA_STORAGE_PROBE_OK"
            with patch.object(provider, "preflight"), patch.object(provider, "storage_diagnostic", return_value={"write_probe": "not_run"}), patch.object(MODULE, "json_output", return_value=[{"configuration": {"name": "docker.io/library/blobora-local:demo-app"}}]), patch.object(runner, "run", side_effect=run_probe):
                self.assertEqual(provider.storage_probe("demo")["write_probe"], "passed")
            self.assertEqual(list(provider.root.iterdir()), [])

    def test_storage_probe_missing_image_does_not_run(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        with patch.object(provider, "preflight"), patch.object(provider, "storage_diagnostic", return_value={"write_probe": "not_run"}), patch.object(MODULE, "json_output", return_value=[]):
            self.assertEqual(provider.storage_probe("demo")["write_probe"], "unavailable")
        self.assertEqual(runner.calls, [])

    def test_storage_probe_failure_cleans_up_temporary_directory(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        with tempfile.TemporaryDirectory() as directory:
            provider.root = Path(directory)
            with patch.object(provider, "preflight"), patch.object(provider, "storage_diagnostic", return_value={"write_probe": "not_run"}), patch.object(MODULE, "json_output", return_value=[{"reference": "blobora-local:demo-app"}]), patch.object(runner, "run", side_effect=MODULE.ProviderError("failure")):
                self.assertEqual(provider.storage_probe("demo")["write_probe"], "failed")
            self.assertEqual(list(provider.root.iterdir()), [])

    def test_native_volume_probe_uses_two_distinct_runs_and_deletes_only_owned_volume(self):
        for failure in ("none", "nested", "read", "ownership", "cleanup", "collision", "image"):
            with self.subTest(failure=failure):
                runner = FakeRunner()
                provider = MODULE.AppleContainerProvider(ROOT, runner)
                token = "a" * 32
                volume = "blb-storage-probe-" + token
                calls = []
                def run(*args, **kwargs):
                    calls.append(args)
                    if args[:2] == ("image", "list"):
                        return "[]" if failure == "image" else '[{"configuration":{"name":"docker.io/library/blobora-local:demo-app"}}]'
                    if args[:2] == ("volume", "list"):
                        return MODULE.json.dumps([{"name": volume}] if failure == "collision" else [])
                    if args[:2] == ("volume", "inspect"):
                        record = {"name": volume, "labels": {
                            MODULE.LABEL_PROBE: "wrong" if failure == "ownership" else token}}
                        return MODULE.json.dumps([{"id": volume, "configuration": record} if failure == "nested" else record])
                    if args[:2] == ("volume", "delete") and failure == "cleanup":
                        raise MODULE.ProviderError("cleanup failed")
                    if args[-1] == MODULE.NATIVE_PROBE_WRITE:
                        return "BLOBORA_NATIVE_WRITE_OK"
                    if args[-1] == MODULE.NATIVE_PROBE_READ:
                        return "wrong" if failure == "read" else "BLOBORA_NATIVE_READ_OK"
                    return ""
                with patch.object(provider, "preflight"), patch.object(provider, "storage_diagnostic", return_value={}), patch.object(MODULE.uuid, "uuid4") as uuid4, patch.object(runner, "run", side_effect=run):
                    uuid4.return_value.hex = token
                    report = provider.native_volume_probe("demo")
                expected = "passed" if failure in ("none", "nested") else ("unavailable" if failure in ("collision", "image") else "failed")
                self.assertEqual(report["native_volume_probe"], expected)
                deletes = [c for c in calls if c[:2] == ("volume", "delete")]
                self.assertEqual(deletes, [("volume", "delete", volume)] if failure in ("none", "nested", "read", "cleanup") else [])
                runs = [c for c in calls if c[0] == "run"]
                if failure in ("none", "nested", "read", "cleanup"):
                    self.assertEqual(len(runs), 3)
                    for c in runs:
                        self.assertIn(volume + ":/mnt/probe", c)
                        self.assertIn("--rm", c)
                        self.assertIn("docker.io/library/blobora-local:demo-app", c)
                    self.assertIn("33:33", runs[1])
                    self.assertIn("33:33", runs[2])
                else:
                    self.assertEqual(runs, [])
                if failure in ("cleanup", "ownership"):
                    self.assertEqual(report["native_volume_residual"], volume)

    def test_instance_id_is_normalized_and_bounded(self):
        self.assertEqual(MODULE.safe_instance_id("Portail Test_01"), "portail-test-01")
        with self.assertRaises(MODULE.ProviderError):
            MODULE.safe_instance_id("!!!")

    def test_service_order_respects_database_dependency(self):
        stack = MODULE.load_stack()
        order = MODULE.service_order(stack["services"])
        self.assertLess(order.index("db"), order.index("app"))
        self.assertLess(order.index("db"), order.index("planificateur"))

    def test_plan_uses_one_stack_and_namespaces_resources(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        plan = provider.plan("Demo")
        self.assertIn("Réseau isolé : blb-demo", plan)
        self.assertIn("Volume SQL : demo-db-donnees (conservé à l'arrêt)", plan)
        self.assertFalse(any("planificateur →" in line for line in plan))
        self.assertTrue(any("aucun nom de service court supposé" in line for line in plan))

    def test_scheduler_is_only_included_when_requested(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        plan = provider.plan("demo", with_scheduler=True)
        self.assertTrue(any("planificateur →" in line for line in plan))

    def test_database_dsn_uses_discovered_ip_instead_of_compose_dns(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        options = provider._environment_options(
            {
                "PORTAIL_DB_DSN": "mysql:host=db;port=3306;dbname=portail;charset=utf8mb4",
                "PORTAIL_DB_UTILISATEUR": "portail",
            },
            "192.168.65.9",
        )
        self.assertIn(
            "PORTAIL_DB_DSN=mysql:host=192.168.65.9;port=3306;dbname=portail;charset=utf8mb4",
            options,
        )
        self.assertNotIn("mysql:host=db;", options)

    def test_bind_mount_cannot_escape_project_root(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with self.assertRaises(MODULE.ProviderError):
            provider._mount_options(
                {"volumes": [{
                    "type": "bind", "source": "../outside", "target": "/mnt/outside"
                }]},
                "demo",
            )

    def test_published_port_check_uses_loopback(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        with patch.object(MODULE.socket, "create_connection") as connect:
            provider._wait_host_port(8080, "app")
            connect.assert_called_once_with(("127.0.0.1", 8080), timeout=1)

    def test_status_reports_instance_scoped_container(self):
        provider = MODULE.AppleContainerProvider(ROOT, FakeRunner())
        status = provider.status("demo")
        db = next(item for item in status if item["service"] == "db")
        self.assertEqual(db["state"], "running")
        self.assertEqual(db["container"], "blb-demo-db")

    def test_custom_network_and_volume_are_reused(self):
        runner = FakeRunner()
        provider = MODULE.AppleContainerProvider(ROOT, runner)
        provider._ensure_network("blb-demo")
        provider._ensure_volume("demo-db-donnees", "demo")
        self.assertFalse(any(call[:2] == ("network", "create") for call in runner.calls))
        self.assertFalse(any(call[:2] == ("volume", "create") for call in runner.calls))


    def test_json_output_requests_untruncated_command_output(self):
        class LargeJsonRunner:
            def __init__(self):
                self.max_output = 16000

            def run(self, *args, max_output=16000):
                self.max_output = max_output
                payload = '[{"id":"container"}]'
                return payload + (" " * 17000)

        runner = LargeJsonRunner()
        result = MODULE.json_output(runner, "list", "--all", "--format", "json")
        self.assertEqual(result, [{"id": "container"}])
        self.assertIsNone(runner.max_output)

    def test_command_runner_can_return_unbounded_stdout_when_requested(self):
        stdout = "x" * 17000
        with patch.object(MODULE.subprocess, "run") as run:
            run.return_value.returncode = 0
            run.return_value.stdout = stdout
            run.return_value.stderr = ""
            runner = MODULE.CommandRunner(executable="/usr/bin/container")
            self.assertEqual(runner.run("list", max_output=None), stdout)
            self.assertEqual(len(runner.run("list", max_output=16000)), 16000)

    def test_command_runner_uses_argument_array_without_shell(self):
        with patch.object(MODULE.subprocess, "run") as run:
            run.return_value.returncode = 0
            run.return_value.stdout = "ok"
            run.return_value.stderr = ""
            runner = MODULE.CommandRunner(executable="/usr/bin/container")
            self.assertEqual(runner.run("system", "status"), "ok")
            args, kwargs = run.call_args
            self.assertEqual(args[0], ["/usr/bin/container", "system", "status"])
            self.assertFalse(kwargs.get("shell", False))
            self.assertIs(MODULE.subprocess.DEVNULL, kwargs["stdin"])


if __name__ == "__main__":
    unittest.main()
