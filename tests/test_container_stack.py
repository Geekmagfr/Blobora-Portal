"""Tests unitaires de la définition unique de la stack locale."""

import copy
import importlib.util
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location(
    "container_stack", ROOT / "tools" / "container_stack.py"
)
MODULE = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(MODULE)


class ContainerStackTest(unittest.TestCase):
    def setUp(self):
        self.definition = MODULE.load_definition()

    def test_definition_is_valid(self):
        MODULE.validate_definition(self.definition)

    def test_expected_services_are_defined_once(self):
        self.assertEqual(
            set(self.definition["services"]),
            {"app", "db", "mail", "planificateur"},
        )

    def test_scheduler_is_optional(self):
        self.assertEqual(
            self.definition["services"]["planificateur"]["profiles"],
            ["planificateur"],
        )

    def test_database_data_uses_named_persistent_volume(self):
        mounts = self.definition["services"]["db"]["volumes"]
        database_mount = next(m for m in mounts if m["target"] == "/var/lib/mysql")
        self.assertEqual(database_mount["type"], "volume")
        self.assertIn(database_mount["source"], self.definition["volumes"])

    def test_application_waits_for_healthy_database(self):
        self.assertEqual(
            self.definition["services"]["app"]["depends_on"]["db"]["condition"],
            "service_healthy",
        )

    def test_unknown_volume_is_rejected(self):
        invalid = copy.deepcopy(self.definition)
        invalid["services"]["db"]["volumes"][0]["source"] = "missing-volume"
        with self.assertRaises(MODULE.StackDefinitionError):
            MODULE.validate_definition(invalid)

    def test_unknown_service_dependency_is_rejected(self):
        invalid = copy.deepcopy(self.definition)
        invalid["services"]["app"]["depends_on"]["missing"] = {
            "condition": "service_started"
        }
        with self.assertRaises(MODULE.StackDefinitionError):
            MODULE.validate_definition(invalid)

    def test_compose_model_contains_all_services_and_named_volume(self):
        compose = MODULE.compose_model(self.definition)
        self.assertEqual(
            set(compose["services"]),
            {"app", "db", "mail", "planificateur"},
        )
        self.assertIn("db-donnees", compose["volumes"])
        self.assertEqual(
            compose["services"]["db"]["healthcheck"]["retries"],
            20,
        )

    def test_generated_compose_matches_committed_file(self):
        self.assertEqual(
            MODULE.render(self.definition),
            (ROOT / "docker-compose.yml").read_text(encoding="utf-8"),
        )


if __name__ == "__main__":
    unittest.main()
