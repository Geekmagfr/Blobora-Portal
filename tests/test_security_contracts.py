#!/usr/bin/env python3
"""Contract and fixture checks for SEC-02.1 (no network access)."""
from __future__ import annotations

import json
import unittest
from pathlib import Path

from jsonschema import Draft7Validator, Draft202012Validator, FormatChecker

ROOT = Path(__file__).resolve().parents[1]
CONTRACTS = ROOT / "modules/securite/contracts"
FIXTURES = ROOT / "tests/Fixtures/Securite/SEC-02"
ENVELOPE = json.loads((CONTRACTS / "blobora-security-report-1.0.schema.json").read_text())
CYCLONEDX = json.loads((CONTRACTS / "upstream/cyclonedx-bom-1.6.schema.json").read_text())
SPDX = json.loads((CONTRACTS / "upstream/spdx-2.3.schema.json").read_text())


def load_fixture(name: str) -> dict:
    return json.loads((FIXTURES / name).read_text())


def assert_no_remote_refs(test: unittest.TestCase, schema: object) -> None:
    if isinstance(schema, dict):
        ref = schema.get("$ref")
        if isinstance(ref, str):
            test.assertTrue(ref.startswith("#"), f"Remote JSON Schema reference forbidden: {ref}")
        for value in schema.values():
            assert_no_remote_refs(test, value)
    elif isinstance(schema, list):
        for value in schema:
            assert_no_remote_refs(test, value)


class SecurityContractTest(unittest.TestCase):
    def test_schemas_are_well_formed_and_have_no_remote_references(self) -> None:
        Draft202012Validator.check_schema(ENVELOPE)
        Draft7Validator.check_schema(CYCLONEDX)
        Draft7Validator.check_schema(SPDX)
        for schema in (ENVELOPE, CYCLONEDX, SPDX):
            assert_no_remote_refs(self, schema)

    def test_cyclonedx_fixture_is_valid_at_both_levels(self) -> None:
        report = load_fixture("valid-cyclonedx-1.6.json")
        Draft202012Validator(ENVELOPE, format_checker=FormatChecker()).validate(report)
        Draft7Validator(CYCLONEDX).validate(report["payload"])

    def test_spdx_fixture_is_valid_at_both_levels(self) -> None:
        report = load_fixture("valid-spdx-2.3.json")
        Draft202012Validator(ENVELOPE, format_checker=FormatChecker()).validate(report)
        Draft7Validator(SPDX).validate(report["payload"])

    def test_invalid_format_version_fixture_is_rejected(self) -> None:
        report = load_fixture("invalid-mismatched-format-version.json")
        errors = list(Draft202012Validator(ENVELOPE, format_checker=FormatChecker()).iter_errors(report))
        self.assertTrue(errors, "A CycloneDX 2.3 report must be rejected")

    def test_envelope_rejects_unknown_top_level_properties(self) -> None:
        report = load_fixture("valid-cyclonedx-1.6.json")
        report["unexpected"] = True
        errors = list(Draft202012Validator(ENVELOPE, format_checker=FormatChecker()).iter_errors(report))
        self.assertTrue(errors)


if __name__ == "__main__":
    unittest.main(verbosity=2)
