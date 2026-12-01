"""Exercise installation source adoption through the native command in an isolated application."""
import fcntl
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile
import unittest


ENGINE = Path(__file__).resolve().parents[3] / "scripts/scaffold-upgrade"


def digest(text):
    return hashlib.sha256(text.encode()).hexdigest()


def write(path, text):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)
    path.chmod(0o644)
    return text


def document(path, data):
    return write(path, json.dumps(data))


class InstallationAdoption(unittest.TestCase):
    def test_installed_app_owned_sources(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary).resolve()
            archive = "c" * 64
            package = root / ".peanut/upgrades/template-packages" / archive
            schema = "server/database/schema/baseline-schema.sql"
            seed = "server/database/seeds/InitialSeeder.php"
            initial = "server/database/installation/initial.php"
            deleted = "server/database/migrations/obsolete.php"
            missing = "server/database/migrations/already-removed.php"
            business = "server/database/migrations/customer.php"
            manifest = root / ".peanut/application-manifest.json"
            marker = root / "server/private/installation/installed.json"
            executing = marker.with_name("executing.json")
            metadata = package / "template-package.json"
            target = package / "scaffold-manifest.json"
            edition = dict(name="multi-tenant", deployment_mode="multi-tenant", module_profile="full",
                           source_sha256="e" * 64, tenant_bootstrap={})
            old = {schema: "old SQL", seed: "retained seed", initial: "initial", deleted: "retired", missing: "retired too"}
            incoming = {schema: "new SQL", seed: "new seed", initial: "initial"}
            snapshot = {path: digest(content) for path, content in incoming.items()}
            old_files = []
            new_files = []
            new_create_files = []
            for path, content in {"host.txt": "host", **incoming}.items():
                write(package / "files" / path, content)
                new_files.append(dict(path=path, source="files/" + path, owner="host", policy="managed",
                                      classification="managed", mode=0o644, transform="tokens", template_sha256=digest(content)))
                new_create_files.append(dict(path=path, classification="managed", baseline_sha256=digest(content)))
            for path, content in {**old, business: "customer"}.items():
                write(root / path, content)
                old_files.append(dict(path=path, source=path, owner="application", classification="app-owned",
                                      mode=0o644, sha256=digest(content)))
            baseline = ".peanut/scaffold-baseline/1.0.0/files/host.txt"
            write(root / baseline, "host")
            write(root / "host.txt", "host")
            old_files.append(dict(path="host.txt", source="host.txt", owner="scaffold", classification="managed",
                                  mode=0o644, baseline_mode=0o644, baseline_path=baseline, baseline_sha256=digest("host")))
            old_manifest = document(manifest, dict(schema_version=2, protocol="peanut.application-scaffold.v2",
                application=dict(name="Fixture", slug="fixture", package_identity="fixture/app", version="0.1.0", edition=edition["name"]),
                edition=edition, template=dict(version="1.0.0", source_commit="a"*40, source_tree="a"*40, inventory_sha256="a"*64),
                installation_migrations={path: digest(content) for path, content in old.items()}, files=old_files))
            document(root / "release-versions.json", dict(schema_version=1, protocol="peanut.release-versions.v1",
                product_release="0.1.0", scaffold_template="1.0.0", generated_application_default="0.1.0", core_php="1.0.0", core_web="1.0.0"))
            scaffold = document(target, dict(schema_version=2, protocol="peanut.scaffold-release.v2", edition=edition,
                release=dict(version="1.1.0", source_commit="b"*40, source_tree="b"*40, inventory_sha256="b"*64,
                             inventory_template_version="1.1.0", tokens=dict(product_name="PRODUCT_TOKEN", slug="SLUG_TOKEN",
                             package_identity="PACKAGE_TOKEN")), files=new_files, renames=[]))
            create_path = package / "template-create.json"
            create = document(create_path, dict(protocol="peanut.template-create.v1",
                application_manifest=dict(installation_migrations=snapshot, files=new_create_files)))
            repository = "peanut-business/peanut-admin-code"
            meta = document(metadata, dict(protocol="peanut.template-package.v1", version="1.1.0", archive=dict(sha256=archive),
                edition=edition["name"], scaffold_manifest_sha256=digest(scaffold), create_manifest_sha256=digest(create),
                source=dict(repository=repository, commit="b"*40, tree="b"*40, inventory_sha256="b"*64)))
            write(marker, "installation identity")
            def run(command, *options, status=0):
                result = subprocess.run(["php", str(ENGINE), command, f"--project-root={root}", *options], capture_output=True, text=True)
                self.assertEqual(result.returncode, status, result.stderr or result.stdout)
                return json.loads(result.stderr if status == 1 else result.stdout)
            flags = [f"--template-manifest={target}", f"--template-package-manifest={metadata}", "--template-package-sha256=sha256:"+digest(meta),
                     f"--source-repository={repository}", "--source-ref=v1.1.0", "--source-channel=stable", "--source-commit="+"b"*40, "--source-tree="+"b"*40]
            adopt = "--adopt-installation-baseline=fixture/app"
            normal = run("template-plan", *flags)
            self.assertEqual(normal["identity"]["target_installation_migrations"], json.loads(old_manifest)["installation_migrations"])
            write(root / schema, incoming[schema])
            write(root / seed, "custom seed")
            (root / missing).unlink()
            self.assertIn("SCAFFOLD_INSTALLATION_SOURCE_CHANGED", run("template-plan", *flags, status=1)["error"])
            self.assertIn("IDENTITY_INVALID", run("template-plan", *flags, "--adopt-installation-baseline=other/app", status=1)["error"])
            write(create_path, create+" ")
            self.assertIn("TEMPLATE_CREATE_CHANGED", run("template-plan", *flags, adopt, status=1)["error"])
            write(create_path, create)
            write(executing, "in progress")
            self.assertIn("INSTALLATION_IN_PROGRESS", run("template-plan", *flags, adopt, status=1)["error"])
            executing.unlink()
            plan = run("template-plan", *flags, adopt, status=2)
            self.assertEqual({a["path"] for a in plan["actions"] if a["conflict"]}, {seed, deleted})
            resolved = run("resolve", f"--plan={root / plan['plan_path']}", "--confirm-plan-sha256="+plan["plan_sha256"],
                           "--preserve-paths="+seed, "--replace-paths="+deleted)
            path = f"--plan={root / resolved['plan_path']}"
            write(executing, "in progress")
            self.assertIn("INSTALLATION_IN_PROGRESS", run("apply", path, status=1)["error"])
            executing.unlink()
            with marker.with_name("execution.lock").open("a") as held:
                fcntl.flock(held, fcntl.LOCK_EX)
                self.assertIn("INSTALLATION_IN_PROGRESS", run("apply", path, status=1)["error"])
            run("apply", path)
            run("verify", path)
            after = json.loads(manifest.read_text())
            files = {file["path"]: file for file in after["files"]}
            self.assertEqual(len(files), len(after["files"]))
            self.assertEqual(after["installation_migrations"], {**snapshot, seed: digest("custom seed")})
            self.assertEqual(files[schema]["classification"], "managed")
            self.assertEqual(files[seed]["classification"], "app-owned")
            for retired in (deleted, missing):
                self.assertNotIn(retired, files)
                self.assertFalse((root / retired).exists())
            self.assertEqual((root / business).read_text(), "customer")
            self.assertEqual(marker.read_text(), "installation identity")
            run("recover", path)
            self.assertEqual(manifest.read_text(), old_manifest)
            self.assertEqual((root / deleted).read_text(), old[deleted])
            self.assertFalse((root / missing).exists())
            self.assertEqual((root / schema).read_text(), incoming[schema])
            self.assertEqual((root / seed).read_text(), "custom seed")


if __name__ == "__main__":
    unittest.main()
