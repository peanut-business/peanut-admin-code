#!/usr/bin/env python3
from __future__ import annotations

import base64
import hashlib
import importlib.machinery
import importlib.util
import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
loader = importlib.machinery.SourceFileLoader(
    "prepare_product_release_candidate",
    str(ROOT / "scripts/prepare-product-release-candidate"),
)
spec = importlib.util.spec_from_loader(loader.name, loader)
candidate = importlib.util.module_from_spec(spec)
loader.exec_module(candidate)


def sri(seed: str) -> str:
    return "sha512-" + base64.b64encode(hashlib.sha512(seed.encode()).digest()).decode()


def provenance_fixture(name: str, version: str, reference: str, integrity: str, run: int = 36565142424) -> dict:
    official = "https://github.com/peanut-business/peanut-admin-core-web"
    statement = {
        "_type": "https://in-toto.io/Statement/v1", "predicateType": "https://slsa.dev/provenance/v1",
        "subject": [{"name": f"pkg:npm/{name.replace('@', '%40')}@{version}",
                     "digest": {"sha512": base64.b64decode(integrity[7:]).hex()}}],
        "predicate": {"buildDefinition": {
            "buildType": "https://slsa-framework.github.io/github-actions-buildtypes/workflow/v1",
            "externalParameters": {"workflow": {"ref": f"refs/tags/v{version}", "repository": official, "path": ".github/workflows/release.yml"}},
            "resolvedDependencies": [{"uri": f"git+{official}@refs/tags/v{version}", "digest": {"gitCommit": reference}}],
        }, "runDetails": {"metadata": {"invocationId": f"{official}/actions/runs/{run}/attempts/1"}}},
    }
    return provenance_statement(name, version, statement)


def provenance_statement(name: str, version: str, statement: dict) -> dict:
    bundle = {"dsseEnvelope": {"payloadType": "application/vnd.in-toto+json", "payload": base64.b64encode(json.dumps(statement).encode()).decode()}}
    raw = json.dumps(bundle, sort_keys=True, separators=(",", ":"), ensure_ascii=False).encode()
    return {"url": f"https://registry.npmjs.org/-/npm/v1/attestations/{name.replace('/', '%2f')}@{version}",
            "bundle_sha256": hashlib.sha256(raw).hexdigest(), "bundle": bundle}


class PrepareProductReleaseCandidateTest(unittest.TestCase):
    def test_product_and_core_versions_are_independent_before_source_writes(self) -> None:
        args = ['prepare-product-release-candidate', '--version', '5.0.0',
                '--core-php-version', '5.0.0', '--core-php-reference', '1' * 40,
                '--core-web-version', '4.0.1', '--core-web-reference', '2' * 40]
        with patch('sys.argv', args), patch.object(candidate, 'check_inputs',
                                                    side_effect=RuntimeError('preflight reached')) as inputs:
            with self.assertRaisesRegex(RuntimeError, 'preflight reached'):
                candidate.main()
            inputs.assert_called_once_with('5.0.0')

    def setUp(self) -> None:
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.old_root = candidate.ROOT
        self.old_registry = candidate.npm_registry_package
        candidate.ROOT = self.root
        self.addCleanup(lambda: setattr(candidate, "ROOT", self.old_root))
        self.addCleanup(lambda: setattr(candidate, "npm_registry_package", self.old_registry))
        self.evidence_counter = 0
        for directory in ["server", "web", "platform", "pc", "uniapp"]:
            (self.root / directory).mkdir(parents=True)

    def write_json(self, path: str, value: object) -> None:
        target = self.root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(json.dumps(value) + "\n", encoding="utf-8")

    def test_public_core_snapshot_drops_only_development_inline_core_repository(self) -> None:
        self.write_json("server/composer.json", {
            "require": {"peanut-admin/core": "5.0.3-alpha.6"},
            "repositories": [
                {"type": "path", "url": "app/modules/peanut/task"},
                {"type": "package", "package": {"name": "peanut-admin/core", "version": "5.0.3-alpha.6"}},
                {"type": "vcs", "url": "https://example.test/vendor/other.git"},
            ],
        })
        candidate.set_composer_spec("5.0.3")
        output = candidate.read_json(self.root / "server/composer.json")
        self.assertEqual(output["require"]["peanut-admin/core"], "5.0.3")
        self.assertEqual(output["repositories"], [
            {"type": "path", "url": "app/modules/peanut/task"},
            {"type": "vcs", "url": "https://example.test/vendor/other.git"},
        ])

    def write_native_locks(self) -> None:
        self.write_json(
            "server/composer.lock",
            {
                "packages": [
                    {
                        "name": "peanut-admin/core",
                        "version": "v4.0.0-rc.3",
                        "source": {
                            "type": "git",
                            "url": "https://github.com/peanut-business/peanut-admin-core-php.git",
                            "reference": "752476a811a5d16ea816d5206e3c03814a81fe6a",
                        },
                    }
                ]
            },
        )
        versions = {
            "@peanut-admin/client": "client",
            "@peanut-admin/vue": "vue",
            "@peanut-admin/ui-vue": "ui-vue",
            "@peanut-admin/nuxt": "nuxt",
            "@peanut-admin/uniapp": "uniapp",
            "@peanut-admin/testing": "testing",
        }
        self.registry = {
            name: {
                "version": "4.0.0-rc.4",
                "resolved": f"https://registry.npmjs.org/{name.replace('/', '%2f') if name not in ('@peanut-admin/vue', '@peanut-admin/ui-vue') else name}/-/{short}-4.0.0-rc.4.tgz",
                "integrity": sri(name),
                "repository": "git+https://github.com/peanut-business/peanut-admin-core-web.git",
                "gitHead": "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
            }
            for name, short in versions.items()
        }
        candidate.npm_registry_package = lambda name, version: self.registry[name]
        for client, names in candidate.CLIENT_CORE_PACKAGES.items():
            path = self.root / client / "pnpm-lock.yaml"
            path.parent.mkdir(parents=True, exist_ok=True)
            importer = "".join(
                f"      '{name}':\n        specifier: 4.0.0-rc.4\n        version: 4.0.0-rc.4\n"
                for name in names
            )
            packages = "".join(
                f"  '{name}@4.0.0-rc.4':\n"
                f"    resolution: {{integrity: '{sri(name)}', tarball: '{self.registry[name]['resolved']}'}}\n"
                for name in names
            )
            path.write_text("importers:\n  .:\n    dependencies:\n" + importer + "packages:\n" + packages,
                            encoding="utf-8")

    def write_web_evidence(self, mutate=None) -> tuple[Path, str]:
        self.evidence_counter += 1
        reference = "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
        packages = {
            name: {
                "version": row["version"],
                "repository": row["repository"],
                "source_reference": reference,
                "gitHead": row["gitHead"],
                "provenance": row.get("provenance"),
                "tarball": row["resolved"],
                "integrity": row["integrity"],
            }
            for name, row in self.registry.items()
        }
        value = {
            "schema_version": 2,
            "protocol": "peanut.web-core-package-evidence.v2",
            "repository": "peanut-business/peanut-admin-core-web",
            "tag": "v4.0.0-rc.4",
            "version": "4.0.0-rc.4",
            "source_reference": reference,
            "release_id": 399110962,
            "action_run": 36565142424,
            "packages": packages,
        }
        if mutate is not None:
            mutate(value)
        path = self.root / f"web-package-evidence-{self.evidence_counter}.json"
        path.write_text(json.dumps(value, indent=2) + "\n", encoding="utf-8")
        path.chmod(0o444)
        return path, hashlib.sha256(path.read_bytes()).hexdigest()

    def test_bound_web_evidence_supplies_registry_metadata_without_npm_view(self) -> None:
        self.write_native_locks()
        path, evidence_sha = self.write_web_evidence()
        registry = candidate.read_web_package_evidence(
            path, evidence_sha, "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
        )
        with patch.object(candidate, "npm_registry_package", side_effect=AssertionError("npm view must not run")):
            result = candidate.read_core_web(
                "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c", registry
            )
        self.assertEqual(set(result["packages"]), set(candidate.CORE_WEB_PACKAGES))
        self.assertEqual(
            result["packages"]["@peanut-admin/client"]["resolved"],
            self.registry["@peanut-admin/client"]["resolved"],
        )

    def test_bound_web_evidence_rejects_relative_and_linked_paths(self) -> None:
        self.write_native_locks()
        path, evidence_sha = self.write_web_evidence()
        with self.assertRaisesRegex(SystemExit, "absolute real regular file"):
            candidate.read_web_package_evidence(
                Path(path.name), evidence_sha, "4.0.0-rc.4",
                "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
            )
        linked = self.root / "web-package-evidence-link.json"
        linked.symlink_to(path)
        with self.assertRaisesRegex(SystemExit, "absolute real regular file"):
            candidate.read_web_package_evidence(
                linked, evidence_sha, "4.0.0-rc.4",
                "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
            )

    def test_bound_web_evidence_rejects_writable_hash_package_source_and_integrity_changes(self) -> None:
        self.write_native_locks()
        path, evidence_sha = self.write_web_evidence()
        path.chmod(0o644)
        with self.assertRaisesRegex(SystemExit, "read-only"):
            candidate.read_web_package_evidence(
                path, evidence_sha, "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
            )

        path, evidence_sha = self.write_web_evidence()
        with self.assertRaisesRegex(SystemExit, "bytes changed"):
            candidate.read_web_package_evidence(
                path, "0" * 64, "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
            )

        mutations = [
            ("package set differs", lambda value: value["packages"].pop("@peanut-admin/testing")),
            ("package set differs", lambda value: value["packages"].__setitem__(
                "@peanut-admin/extra", dict(value["packages"]["@peanut-admin/testing"]))),
            ("metadata differs", lambda value: value["packages"]["@peanut-admin/vue"].__setitem__(
                "source_reference", "0" * 40)),
            ("metadata differs", lambda value: value["packages"]["@peanut-admin/vue"].__setitem__(
                "repository", "git+https://github.com/other/core-web.git")),
            ("integrity", lambda value: value["packages"]["@peanut-admin/vue"].__setitem__(
                "integrity", "sha512-invalid")),
        ]
        for expected, mutation in mutations:
            with self.subTest(expected=expected):
                path, evidence_sha = self.write_web_evidence(mutation)
                with self.assertRaisesRegex(SystemExit, expected):
                    candidate.read_web_package_evidence(
                        path, evidence_sha, "4.0.0-rc.4",
                        "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
                    )

    def test_bound_web_evidence_still_rejects_native_lock_disagreement(self) -> None:
        self.write_native_locks()
        path, evidence_sha = self.write_web_evidence()
        registry = candidate.read_web_package_evidence(
            path, evidence_sha, "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
        )
        lock = self.root / "platform/pnpm-lock.yaml"
        lock.write_text(lock.read_text().replace(sri("@peanut-admin/vue"), sri("different")))
        with self.assertRaisesRegex(SystemExit, "native locks disagree"):
            candidate.read_core_web(
                "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c", registry
            )

    def test_reads_registry_identity_from_native_locks(self) -> None:
        self.write_native_locks()
        core_php = candidate.read_core_php("4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a")
        core_web = candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.assertEqual(core_php["resolved_version"], "v4.0.0-rc.3")
        self.assertEqual(core_php["source_reference"], "752476a811a5d16ea816d5206e3c03814a81fe6a")
        self.assertEqual(core_web["source_reference"], "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.assertEqual(core_web["packages"]["@peanut-admin/client"]["version"], "4.0.0-rc.4")
        self.assertTrue(core_web["packages"]["@peanut-admin/ui-vue"]["resolved"].startswith("https://registry.npmjs.org/"))

    def test_prepare_uses_bound_evidence_after_native_lock_generation(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        path, evidence_sha = self.write_web_evidence()
        with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                patch.object(candidate, "run_derived_release_generators", return_value=None), \
                patch.object(candidate, "npm_registry_package", side_effect=AssertionError("npm view must not run")):
            candidate.prepare(
                "4.0.0-rc.5",
                "4.0.0-rc.3",
                "752476a811a5d16ea816d5206e3c03814a81fe6a",
                "4.0.0-rc.4",
                "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
                (path, evidence_sha),
            )
        versions = candidate.read_json(self.root / "release-versions.json")
        self.assertEqual(versions["source_product_version"], "4.0.0-rc.5")
        self.assertEqual(
            versions["core_web"]["packages"]["@peanut-admin/client"]["resolved"],
            self.registry["@peanut-admin/client"]["resolved"],
        )
        metadata = candidate.read_json(self.root / "RELEASE_METADATA.json")
        self.assertEqual(metadata["technical_qualification"]["release_delta"], candidate.RELEASE_DELTA)
        self.assertNotIn("3.1.0", metadata["technical_qualification"]["release_delta"])
        self.assertNotIn("lease_released", metadata["technical_qualification"])
        self.assertNotIn("migrations", metadata["technical_qualification"])

    def test_rejects_native_lock_disagreement(self) -> None:
        self.write_native_locks()
        lock = self.root / "platform/pnpm-lock.yaml"
        lock.write_text(lock.read_text().replace(sri("@peanut-admin/vue"), sri("different")))
        with self.assertRaisesRegex(SystemExit, "native locks disagree with npm registry"):
            candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")

    def write_manifests(self) -> None:
        self.write_json("server/composer.json", {"require": {"peanut-admin/core": "dev-dev"}})
        for client, names in candidate.CLIENT_CORE_PACKAGES.items():
            self.write_json(f"{client}/package.json", {
                "name": f"app-{client}", "version": "0.1.0",
                "dependencies": {name: "file:../local.tgz" for name in names},
            })
        self.write_json("release-versions.json", {
            "schema_version": 3, "protocol": "peanut.release-versions.v3",
            "source_product_version": "4.0.0-dev.14", "instance_version": None,
            "scaffold_template": "4.0.0-dev.14", "generated_instance_default": "0.1.0",
        })
        for relative in candidate.LEGAL_FILES:
            (self.root / relative).write_text(f"current {relative}\n", encoding="utf-8")
        self.write_json("RELEASE_METADATA.json", {
            "legal_files": {relative: "0" * 64 for relative in candidate.LEGAL_FILES},
            "technical_qualification": {
                "result": "pending",
                "release_delta": "stale Core 3.1.0 description",
                "lease_released": False,
                "migrations": 10,
            },
        })
        for script in candidate.REQUIRED_DERIVED_GENERATORS:
            target = self.root / script
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text("// fixture\n", encoding="utf-8")

    def test_prepare_refreshes_required_legal_file_hashes(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                patch.object(candidate, "run_derived_release_generators", return_value=None):
            candidate.prepare("4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                              "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        metadata = candidate.read_json(self.root / "RELEASE_METADATA.json")
        self.assertEqual(set(metadata["legal_files"]), set(candidate.LEGAL_FILES))
        for relative in candidate.LEGAL_FILES:
            self.assertEqual(
                metadata["legal_files"][relative],
                hashlib.sha256((self.root / relative).read_bytes()).hexdigest(),
            )

    def test_prepare_runs_derived_generators_in_topological_order_before_and_after_metadata(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        for script in (
            "scripts/generate-api-contracts.php",
            "scripts/generate-release-legal.mjs",
            "scripts/build-application-template-inventory",
        ):
            target = self.root / script
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_text("// fixture\n", encoding="utf-8")
        self.write_json("server/generated/openapi.json", {"info": {"version": "4.0.0-dev.14"}})
        self.write_json("server/generated/api-catalog.json", {"version": "4.0.0-dev.14"})
        self.write_json("scaffold/application-template-inventory.json", {"template_version": "4.0.0-dev.14"})
        originals = {
            path: (self.root / path).read_bytes()
            for path in (*candidate.PREPARED_FILES, *candidate.DERIVED_RELEASE_FILES)
            if (self.root / path).exists()
        }
        events: list[str] = []
        fail_inventory = [False]

        def fake_run(command: list[str], *, cwd: Path | None = None, dry_run: bool = False) -> None:
            if command[0] == "pnpm":
                self.assertEqual(command[1], "--dir")
                self.assertEqual(command[3:], ["install", "--frozen-lockfile", "--ignore-scripts"])
                self.assertEqual(cwd, self.root)
                directory = Path(command[2]).relative_to(self.root).as_posix()
                events.append(f"pnpm-install:{directory}")
                return
            script = Path(command[1]).name
            events.append(script)
            if script == "generate-api-contracts.php":
                self.assertEqual(candidate.read_json(self.root / "release-versions.json")["source_product_version"], "4.0.0-rc.5")
                self.write_json("server/generated/openapi.json", {"info": {"version": "4.0.0-rc.5"}})
                self.write_json("server/generated/api-catalog.json", {"version": "4.0.0-rc.5"})
            elif script == "generate-release-legal.mjs":
                meta = candidate.read_json(self.root / "RELEASE_METADATA.json")
                self.assertEqual(meta["source_product_version"], "4.0.0-rc.5")
                self.assertEqual(meta["expected_tag"], "v4.0.0-rc.5")
                (self.root / "RELEASE_SBOM.spdx.json").write_text('{"spdxVersion":"SPDX-2.3","name":"4.0.0-rc.5"}\n', encoding="utf-8")
                (self.root / "THIRD_PARTY_NOTICES.md").write_text("Notices 4.0.0-rc.5\n", encoding="utf-8")
            elif script == "build-application-template-inventory":
                meta = candidate.read_json(self.root / "RELEASE_METADATA.json")
                self.assertEqual(
                    meta["legal_files"]["RELEASE_SBOM.spdx.json"],
                    hashlib.sha256((self.root / "RELEASE_SBOM.spdx.json").read_bytes()).hexdigest(),
                )
                self.assertEqual(
                    meta["legal_files"]["THIRD_PARTY_NOTICES.md"],
                    hashlib.sha256((self.root / "THIRD_PARTY_NOTICES.md").read_bytes()).hexdigest(),
                )
                if fail_inventory[0]:
                    raise RuntimeError("inventory failed")
                self.write_json("scaffold/application-template-inventory.json", {"template_version": "4.0.0-rc.5"})
            else:
                self.fail(f"unexpected command: {command!r}")

        with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                patch.object(candidate, "run", side_effect=fake_run), \
                patch.object(candidate, "corepack_command", return_value="pnpm"), \
                patch.object(candidate, "php_command", return_value="php"), \
                patch.object(candidate, "node_command", return_value="node"):
            candidate.prepare("4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                              "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
            self.assertCountEqual(events[:-3], [
                "pnpm-install:web",
                "pnpm-install:platform",
                "pnpm-install:pc",
                "pnpm-install:uniapp",
                "pnpm-install:tools/quality",
            ])
            self.assertEqual(events[-3:], [
                "generate-api-contracts.php",
                "generate-release-legal.mjs",
                "build-application-template-inventory",
            ])
            self.assertEqual(candidate.read_json(self.root / "scaffold/application-template-inventory.json")["template_version"], "4.0.0-rc.5")

            # Now verify rollback restores derived files as well when a derived generator fails.
            for path, content in originals.items():
                (self.root / path).write_bytes(content)
            events.clear()
            fail_inventory[0] = True
            with self.assertRaisesRegex(RuntimeError, "inventory failed"):
                candidate.prepare("4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                                  "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
            for path, content in originals.items():
                self.assertEqual((self.root / path).read_bytes(), content, path)

    def test_prepare_fails_before_mutating_when_required_generator_missing(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        (self.root / "scripts/generate-release-legal.mjs").unlink()
        originals = {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES}
        with patch.object(candidate, "run_native_lock_updates", side_effect=AssertionError("must fail before lock updates")):
            with self.assertRaisesRegex(SystemExit, "required derived release generator is missing: scripts/generate-release-legal.mjs"):
                candidate.prepare(
                    "4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                    "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
                )
        self.assertEqual(originals, {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES})

    def test_prepare_rollback_restores_and_cleans_dynamic_module_api_clients(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        alpha = self.root / "web/src/modules/alpha/generated/openapi.ts"
        legacy = self.root / "web/src/modules/legacy/generated/openapi.ts"
        beta = self.root / "web/src/modules/beta/generated/openapi.ts"
        alpha.parent.mkdir(parents=True, exist_ok=True)
        legacy.parent.mkdir(parents=True, exist_ok=True)
        alpha.write_text("// alpha old\n", encoding="utf-8")
        legacy.write_text("// legacy old\n", encoding="utf-8")

        def fake_run(command: list[str], *, cwd: Path | None = None, dry_run: bool = False) -> None:
            if command[0] == "pnpm":
                return
            script = Path(command[1]).name
            if script == "generate-api-contracts.php":
                alpha.write_text("// alpha mutated\n", encoding="utf-8")
                legacy.unlink()
                legacy.parent.rmdir()
                beta.parent.mkdir(parents=True, exist_ok=True)
                beta.write_text("// beta created\n", encoding="utf-8")
            elif script == "generate-release-legal.mjs":
                raise RuntimeError("legal failed")

        with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                patch.object(candidate, "run", side_effect=fake_run), \
                patch.object(candidate, "corepack_command", return_value="pnpm"), \
                patch.object(candidate, "php_command", return_value="php"), \
                patch.object(candidate, "node_command", return_value="node"):
            with self.assertRaisesRegex(RuntimeError, "legal failed"):
                candidate.prepare(
                    "4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                    "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
                )
        self.assertEqual(alpha.read_text(encoding="utf-8"), "// alpha old\n")
        self.assertEqual(legacy.read_text(encoding="utf-8"), "// legacy old\n")
        self.assertFalse(beta.exists())
        self.assertFalse(beta.parent.exists())

    def test_missing_or_linked_required_legal_file_fails_and_restores_prepared_files(self) -> None:
        for linked in (False, True):
            with self.subTest(linked=linked):
                self.write_manifests()
                self.write_native_locks()
                originals = {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES}
                notice = self.root / "NOTICE"
                notice.unlink()
                if linked:
                    notice.symlink_to(self.root / "LICENSE")
                with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                        patch.object(candidate, "run_derived_release_generators", return_value=None):
                    with self.assertRaisesRegex(SystemExit, "required release file must be a real regular file: NOTICE"):
                        candidate.prepare(
                            "4.0.0-rc.5", "4.0.0-rc.3",
                            "752476a811a5d16ea816d5206e3c03814a81fe6a",
                            "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c",
                        )
                self.assertEqual(
                    originals,
                    {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES},
                )
                if notice.is_symlink():
                    notice.unlink()

    def test_product_and_app_versions_remain_distinct(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        with patch.object(candidate, "run_native_lock_updates", return_value=None), \
                patch.object(candidate, "run_derived_release_generators", return_value=None):
            candidate.prepare("4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                              "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.assertEqual(candidate.read_json(self.root / "web/package.json")["version"], "4.0.0-rc.5")
        self.assertEqual(candidate.read_json(self.root / "platform/package.json")["version"], "4.0.0-rc.5")
        versions = candidate.read_json(self.root / "release-versions.json")
        self.assertEqual(versions["generated_instance_default"], "0.1.0")
        self.assertEqual(candidate.read_json(self.root / "RELEASE_METADATA.json")["technical_qualification"]["application_initial_version"], "0.1.0")

    def test_failure_restores_all_version_and_lock_bytes(self) -> None:
        self.write_manifests()
        self.write_native_locks()
        originals = {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES}
        def failed_update(_dry_run: bool) -> None:
            (self.root / "server/composer.lock").write_text("partial", encoding="utf-8")
            raise RuntimeError("native command failed")
        with patch.object(candidate, "run_native_lock_updates", side_effect=failed_update):
            with self.assertRaisesRegex(RuntimeError, "native command failed"):
                candidate.prepare("4.0.0-rc.5", "4.0.0-rc.3", "752476a811a5d16ea816d5206e3c03814a81fe6a",
                                  "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.assertEqual(originals, {path: (self.root / path).read_bytes() for path in candidate.PREPARED_FILES})

    def test_rejects_fake_registry_host_and_stale_importer(self) -> None:
        self.write_native_locks()
        lock = self.root / "pc/pnpm-lock.yaml"
        lock.write_text(lock.read_text().replace(self.registry["@peanut-admin/client"]["resolved"],
                                                 "https://registry.npmjs.org.evil.test/client.tgz"))
        with self.assertRaisesRegex(SystemExit, "tarball is not a registry URL"):
            candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.write_native_locks()
        target = self.root / "web/pnpm-lock.yaml"
        target.write_text(target.read_text().replace("specifier: 4.0.0-rc.4", "specifier: file:../local.tgz", 1))
        with self.assertRaisesRegex(SystemExit, "importer does not pin"):
            candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")

    def test_pnpm_without_tarball_uses_registry_url(self) -> None:
        self.write_native_locks()
        target = self.root / "web/pnpm-lock.yaml"
        original = ", tarball: '" + self.registry["@peanut-admin/vue"]["resolved"] + "'"
        target.write_text(target.read_text().replace(original, "", 1))
        observed = candidate.pnpm_lock_package("web", "@peanut-admin/vue", "4.0.0-rc.4")
        self.assertNotIn("resolved", observed)
        result = candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")
        self.assertEqual(result["packages"]["@peanut-admin/vue"]["resolved"],
                         "https://registry.npmjs.org/@peanut-admin/vue/-/vue-4.0.0-rc.4.tgz")

    def test_pnpm_explicit_tarball_and_integrity_must_match_registry(self) -> None:
        for replacement, message in (
            ("tarball: 'https://registry.npmjs.org/@peanut-admin/vue/-/wrong-4.0.0-rc.4.tgz'", "tarball disagrees"),
            (f"integrity: '{sri('wrong')}'", "disagree with npm registry"),
        ):
            with self.subTest(replacement=replacement):
                self.write_native_locks()
                target = self.root / "web/pnpm-lock.yaml"
                original = f"integrity: '{sri('@peanut-admin/vue')}'"
                text = target.read_text()
                if replacement.startswith("tarball"):
                    tarball = "tarball: '" + self.registry["@peanut-admin/vue"]["resolved"] + "'"
                    text = text.replace(tarball, replacement, 1)
                else:
                    text = text.replace(original, replacement, 1)
                target.write_text(text)
                with self.assertRaisesRegex(SystemExit, message):
                    candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")

    def test_all_six_registry_packages_require_exact_source(self) -> None:
        for name in candidate.CORE_WEB_PACKAGES:
            for field, replacement, message in (
                ("gitHead", "0" * 40, "gitHead"),
                ("repository", "git+https://github.com/other/core-web.git", "repository"),
                ("gitHead", None, "gitHead"),
                ("repository", None, "repository"),
            ):
                with self.subTest(name=name, field=field, replacement=replacement):
                    self.write_native_locks()
                    self.registry[name][field] = replacement
                    with self.assertRaisesRegex(SystemExit, message):
                        candidate.read_core_web("4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c")

    def test_registry_command_forces_public_registry_and_reads_source(self) -> None:
        data = {"version": "4.0.0-rc.4", "dist.tarball": "https://registry.npmjs.org/@peanut-admin/vue/-/vue-4.0.0-rc.4.tgz",
                "dist.integrity": sri("@peanut-admin/vue"),
                "repository.url": "git+https://github.com/peanut-business/peanut-admin-core-web.git",
                "gitHead": "e7e00110b999d5f91ecf7b5861415810a5fcb14c"}
        with patch.object(candidate, "npm_command", return_value="npm"), patch.object(candidate.subprocess, "check_output", return_value=json.dumps(data)) as command:
            result = candidate.npm_registry_package("@peanut-admin/vue", "4.0.0-rc.4")
        self.assertEqual(result["gitHead"], data["gitHead"])
        self.assertEqual(result["repository"], data["repository.url"])
        self.assertIn("--registry=https://registry.npmjs.org", command.call_args.args[0])
        self.assertIn("repository.url", command.call_args.args[0])

    def test_null_git_head_uses_verified_provenance_for_all_six_packages_and_bound_evidence(self) -> None:
        self.write_native_locks()
        reference = "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
        for name, row in self.registry.items():
            row["gitHead"] = None
            row["provenance"] = provenance_fixture(name, row["version"], reference, row["integrity"])
        live = {"id": 36565142424, "path": ".github/workflows/release.yml", "head_sha": reference,
                "head_branch": "v4.0.0-rc.4", "conclusion": "success"}
        path, evidence_sha = self.write_web_evidence()
        with patch.object(candidate, "verify_npm_provenance_signature") as verifier, \
                patch.object(candidate, "public_json", return_value=live):
            registry = candidate.read_web_package_evidence(path, evidence_sha, "4.0.0-rc.4", reference)
            result = candidate.read_core_web("4.0.0-rc.4", reference, registry)
        self.assertEqual(len(result["packages"]), 6)
        self.assertEqual(set(registry), set(candidate.CORE_WEB_PACKAGES))
        self.assertTrue(all(row["gitHead"] is None for row in registry.values()))
        self.assertTrue(all(row["source_binding"]["signature_verified"] for row in registry.values()))
        self.assertEqual(verifier.call_count, 12)

    def test_provenance_rejects_source_subject_workflow_action_hash_and_signature_changes(self) -> None:
        name, version, reference = "@peanut-admin/client", "4.0.0-rc.4", "e7e00110b999d5f91ecf7b5861415810a5fcb14c"
        row = {"gitHead": None, "integrity": sri(name), "provenance": provenance_fixture(name, version, reference, sri(name))}
        mutations = [
            lambda value: value["subject"][0]["digest"].__setitem__("sha512", "0" * 128),
            lambda value: value["subject"][0].__setitem__("name", "pkg:npm/%40other/client@4.0.0-rc.4"),
            lambda value: value["predicate"]["buildDefinition"]["resolvedDependencies"][0]["digest"].__setitem__("gitCommit", "0" * 40),
            lambda value: value["predicate"]["buildDefinition"]["externalParameters"]["workflow"].__setitem__("repository", "https://github.com/other/core"),
            lambda value: value["predicate"]["buildDefinition"]["externalParameters"]["workflow"].__setitem__("ref", "refs/tags/v4.0.0-rc.3"),
            lambda value: value["predicate"]["buildDefinition"]["externalParameters"]["workflow"].__setitem__("path", ".github/workflows/other.yml"),
            lambda value: value["predicate"]["runDetails"]["metadata"].__setitem__("invocationId", "https://github.com/peanut-business/peanut-admin-core-web/actions/runs/99/attempts/1"),
        ]
        for mutate in mutations:
            statement = json.loads(base64.b64decode(row["provenance"]["bundle"]["dsseEnvelope"]["payload"]))
            mutate(statement)
            invalid = {**row, "provenance": provenance_statement(name, version, statement)}
            with self.subTest(mutation=mutate), patch.object(candidate, "verify_npm_provenance_signature") as verifier:
                with self.assertRaises(SystemExit):
                    candidate.validate_web_source(name, version, reference, invalid, 36565142424)
                verifier.assert_not_called()
        with self.assertRaisesRegex(SystemExit, "gitHead"):
            candidate.validate_web_source(name, version, reference, {**row, "gitHead": "0" * 40}, 36565142424)
        with self.assertRaisesRegex(SystemExit, "SHA-256"):
            candidate.validate_web_source(name, version, reference, {**row, "provenance": {**row["provenance"], "bundle_sha256": "0" * 64}}, 36565142424)
        with patch.object(candidate, "verify_npm_provenance_signature", side_effect=SystemExit("signature verification failed")):
            with self.assertRaisesRegex(SystemExit, "signature verification failed"):
                candidate.validate_web_source(name, version, reference, row, 36565142424)
        with patch.object(candidate, "verify_npm_provenance_signature"), patch.object(candidate, "public_json", return_value={"conclusion": "failure"}):
            with self.assertRaisesRegex(SystemExit, "live successful Action"):
                candidate.validate_web_source(name, version, reference, row)

    def test_registry_preserves_missing_git_head_and_fetches_official_provenance(self) -> None:
        name, version = "@peanut-admin/client", "4.0.0-rc.4"
        url = f"https://registry.npmjs.org/-/npm/v1/attestations/@peanut-admin%2fclient@{version}"
        data = {"version": version, "dist.tarball": f"https://registry.npmjs.org/@peanut-admin/client/-/client-{version}.tgz",
                "dist.integrity": sri(name), "repository.url": "git+https://github.com/peanut-business/peanut-admin-core-web.git",
                "dist.attestations": {"url": url}}
        with patch.object(candidate, "npm_command", return_value="npm"), patch.object(candidate.subprocess, "check_output", return_value=json.dumps(data)), \
                patch.object(candidate, "npm_provenance", return_value={"bundle": "fixture"}) as fetch:
            result = candidate.npm_registry_package(name, version)
        self.assertIsNone(result["gitHead"])
        fetch.assert_called_once_with(name, version, url)

    def test_provenance_verifier_uses_npm_sigstore_with_exact_signer_policy_and_stdin(self) -> None:
        result = type("Result", (), {"returncode": 0})()
        candidate.verify_npm_provenance_signature.cache_clear()
        with patch.object(candidate, "npm_command", return_value="npm"), patch.object(candidate.shutil, "which", return_value="node"), \
                patch.object(candidate.subprocess, "check_output", return_value="/registered/lib/node_modules\n"), \
                patch.object(candidate.subprocess, "run", return_value=result) as run:
            candidate.verify_npm_provenance_signature('{"fixture":true}', "4.0.0-rc.4")
        argv = run.call_args.args[0]
        self.assertIn("npm/node_modules/sigstore", argv[2])
        self.assertIn("certificateIdentityURI", argv[2])
        self.assertIn("certificateIssuer: 'https://token.actions.githubusercontent.com'", argv[2])
        self.assertEqual(argv[-2:], ["/registered/lib/node_modules", "4.0.0-rc.4"])
        self.assertEqual(run.call_args.kwargs["input"], '{"fixture":true}')
        candidate.verify_npm_provenance_signature.cache_clear()

    def test_pending_unsealed_candidate_can_be_prepared_at_its_declared_version(self) -> None:
        self.write_manifests()
        before = {p: (self.root / p).read_bytes() for p in ("release-versions.json", "RELEASE_METADATA.json")}
        candidate.check_inputs("4.0.0-dev.14")
        self.assertEqual(before, {p: (self.root / p).read_bytes() for p in before})

    def test_same_version_rejects_any_sealed_or_qualified_candidate_before_writes(self) -> None:
        self.write_manifests()
        original = (self.root / "RELEASE_METADATA.json").read_bytes()
        for field, value in (("result", "passed"), ("result", None),
                             ("final_candidate_commit", "a" * 40), ("final_candidate_tree", "b" * 40),
                             ("run_id", "qualified-run"), ("summary_sha256", "c" * 64),
                             ("cleanup_residual_count", 0), ("groups_passed", 1), ("lease_released", True)):
            with self.subTest(field=field, value=value):
                metadata = json.loads(original)
                metadata["technical_qualification"][field] = value
                self.write_json("RELEASE_METADATA.json", metadata)
                before = (self.root / "RELEASE_METADATA.json").read_bytes()
                with self.assertRaisesRegex(SystemExit, "qualified release metadata|pending, unsealed"):
                    candidate.check_inputs("4.0.0-dev.14")
                self.assertEqual((self.root / "RELEASE_METADATA.json").read_bytes(), before)

    def test_resume_workspace_reuses_completed_native_stages_and_rejects_drift(self) -> None:
        self.check_release_workspace('public')

    def test_locked_core_keeps_original_archives_and_locks_on_resume(self) -> None:
        self.check_release_workspace('archives')

    def test_locked_php_core_rejects_missing_archive_before_native_install(self) -> None:
        self.check_release_workspace('missing', 'missing locked PHP Core archive')

    def test_locked_php_core_rejects_corrupt_archive_before_native_install(self) -> None:
        self.check_release_workspace('corrupt', 'locked PHP Core archive checksum mismatch')

    def test_explicit_public_core_selection_can_replace_locked_archives(self) -> None:
        self.check_release_workspace('explicit-public')

    def test_explicit_local_core_selection_can_replace_locked_archives(self) -> None:
        self.check_release_workspace('explicit-local')

    def check_release_workspace(self, mode: str, rejection: str | None = None) -> None:
        versions = {'scaffold_template': '1.0.0'}
        retained = {}
        if mode != 'public':
            version = '5.1.3-rc.23'
            php_archive = f'packages/core-php/peanut-admin-core-{version}.zip'
            retained[php_archive] = b'original PHP Core'
            versions['core_php'] = {'resolved_version': version}
            versions['core_web'] = {'packages': {}}
            for name in candidate.CORE_WEB_PACKAGES:
                suffix = name.split('/')[-1]
                archive = f'packages/core-web/peanut-admin-{suffix}-{version}.tgz'
                retained[archive] = suffix.encode()
                versions['core_web']['packages'][name] = {
                    'version': version, 'archive': archive, 'sha256': hashlib.sha256(retained[archive]).hexdigest(),
                }
            self.write_json('server/composer.lock', {'packages': [{
                'name': 'peanut-admin/core', 'version': version, 'dist': {
                    'url': '../' + php_archive, 'type': 'zip', 'shasum': hashlib.sha1(retained[php_archive]).hexdigest(),
                },
            }]})
            retained['server/composer.lock'] = (self.root / 'server/composer.lock').read_bytes()
            for client in candidate.CLIENT_CORE_PACKAGES:
                retained[f'{client}/pnpm-lock.yaml'] = f'# original {client} lock\n'.encode()
            for relative, contents in retained.items():
                path = self.root / relative
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(contents)
            if mode == 'missing':
                (self.root / php_archive).unlink()
            elif mode == 'corrupt':
                (self.root / php_archive).write_bytes(b'corrupted PHP Core')
        self.write_json('release-versions.json', versions)
        self.write_json('server/composer.json', {'name': 'fixture/native'})
        self.write_json('web/package.json', {'name': 'fixture-web'})
        self.write_json('uniapp/package.json', {'name': 'fixture-uniapp'})
        workspace = self.root / '.local/release/build-test'
        workspace.mkdir(parents=True)
        output = self.root.parent / (self.root.name + '-unused-release-output')
        snapshot = workspace / 'source'
        calls = []
        fail_web = [mode != 'explicit-local']
        php_version = '5.1.2' if mode == 'explicit-public' else None
        local_core = None
        if mode == 'explicit-local':
            local_core = [workspace.parent / 'php-source', workspace.parent / 'web-source']
            for directory in local_core:
                directory.mkdir()
                (directory / 'source.txt').write_text(directory.name)

        def files(root):
            return [p for p in sorted(root.rglob('*')) if p.is_file()
                    and not any(x in p.relative_to(root).parts for x in ('.local', 'vendor', 'node_modules'))]

        def source_identity(args, **kwargs):
            root = Path(args[4])
            if '::files(' in args[2]:
                return json.dumps([p.relative_to(root).as_posix() for p in files(root)])
            value = '\n'.join(p.relative_to(root).as_posix() + ':' + hashlib.sha256(p.read_bytes()).hexdigest() for p in files(root))
            return json.dumps({'snapshot_sha256': hashlib.sha256(value.encode()).hexdigest()})

        def write(relative, value):
            path = snapshot / relative
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(value)

        def native(args, **kwargs):
            if any(str(value).startswith('--prepare-core-snapshot=') for value in args):
                calls.append('core-projection')
            elif any(str(value).startswith('--prepare-local-core-snapshot=') for value in args):
                calls.append('local-projection')
            elif any(str(value).endswith('/freeze-core-release') for value in args):
                calls.append('freeze-local-core')
                frozen = Path(next(value.split('=', 1)[1] for value in args if value.startswith('--output=')))
                frozen.mkdir()
                (frozen / 'release-core-inputs.json').write_text('{}')
            elif args[0] == 'node':
                self.assertEqual(args[1:], [str(snapshot / 'scripts/release-dependency-locks.mjs'),
                                            str(snapshot), '--native-locks'])
                calls.append('lock-verification')
            elif args[0] == 'composer':
                calls.append('composer')
                write('server/vendor/autoload.php', '<?php // fixture')
                write('server/vendor/composer/installed.json', '{}')
            elif args[0] == 'pnpm' and Path(args[2]).name == 'web':
                calls.append('web-install')
                if fail_web[0]:
                    fail_web[0] = False
                    raise SystemExit('fixture web dependency installation failed')
                write('web/node_modules/.modules.yaml', 'fixture: true')
            elif args[0] == 'pnpm' and Path(args[2]).name == 'uniapp':
                calls.append('uniapp-install')
                write('uniapp/node_modules/.modules.yaml', 'fixture: true')
            elif str(args[1]).endswith('/generate-api-contracts.php'):
                calls.append('api')
                write('server/generated/api-catalog.json', '{}')
            elif str(args[1]).endswith('/build-application-template-inventory'):
                calls.append('inventory')
                write('scaffold/application-template-inventory.json', '{}')
            else:
                self.fail('Unexpected native command: ' + repr(args))

        with patch.dict(os.environ), patch.object(candidate.subprocess, 'check_output', side_effect=source_identity), \
                patch.object(candidate, 'run', side_effect=native), patch.object(candidate, 'npm_command', return_value='npm'), \
                patch.object(candidate, 'resolve_core_release', return_value={'fixture': True}) as resolve:
            def prepare(resume=False):
                candidate.prepare_release_workspace(workspace, output, local_core, php_version, None, resume)

            if rejection:
                with self.assertRaisesRegex(SystemExit, rejection):
                    prepare()
                with self.assertRaisesRegex(SystemExit, rejection):
                    prepare(True)
                self.assertEqual(calls, [])
                resolve.assert_not_called()
                return
            if local_core:
                prepare()
                self.assertEqual(calls, ['web-install', 'freeze-local-core', 'local-projection', 'composer',
                                         'web-install', 'uniapp-install', 'api', 'inventory'])
                resolve.assert_not_called()
                return
            with self.assertRaisesRegex(SystemExit, 'fixture web'):
                prepare()
            state = json.loads((workspace / 'preparation.json').read_text())
            self.assertEqual(state['stages']['composer-lock-install']['status'], 'done')
            self.assertEqual(state['stages']['web-lock-install']['status'], 'failed')
            prepare(True)
            if mode == 'archives':
                self.assertEqual(calls, ['composer', 'web-install', 'web-install', 'lock-verification', 'uniapp-install',
                                         'api', 'inventory'])
                resolve.assert_not_called()
                for relative, contents in retained.items():
                    self.assertEqual((snapshot / relative).read_bytes(), contents, relative)
            else:
                self.assertEqual(calls, ['core-projection', 'composer', 'web-install', 'web-install', 'uniapp-install',
                                         'api', 'inventory'])
                resolve.assert_called_once_with(php_version, None)
            before = list(calls)
            prepare(True)
            self.assertEqual(calls, before)
            write('server/vendor/autoload.php', 'tampered')
            with self.assertRaisesRegex(SystemExit, 'completed preparation output changed: composer-lock-install'):
                prepare(True)
            self.assertEqual(calls, before)
            write('server/vendor/autoload.php', '<?php // fixture')
            (self.root / 'changed.php').write_text('<?php return 1;')
            with self.assertRaisesRegex(SystemExit, 'inputs changed'):
                prepare(True)
            self.assertEqual(calls, before)

    def test_rejects_fixed_candidate_artifacts_and_local_repository_before_writes(self) -> None:
        self.write_manifests()
        fixed = self.root / "scaffold/releases/v4.0.0-dev.14"
        fixed.mkdir(parents=True)
        with self.assertRaisesRegex(SystemExit, "fixed scaffold release"):
            candidate.check_inputs("4.0.0-dev.14")
        fixed.rmdir()
        composer = candidate.read_json(self.root / "server/composer.json")
        composer["repositories"] = [{"type": "path", "url": "../core"}]
        self.write_json("server/composer.json", composer)
        original = (self.root / "server/composer.json").read_bytes()
        with self.assertRaisesRegex(SystemExit, "local or synthetic"):
            candidate.check_inputs("4.0.0-rc.5")
        self.assertEqual((self.root / "server/composer.json").read_bytes(), original)


if __name__ == "__main__":
    unittest.main(verbosity=2)
