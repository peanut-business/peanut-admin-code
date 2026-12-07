"""The production backup and Git update entrypoints own the same instance until exit."""
import fcntl
import json
import os
from pathlib import Path
import select
import shutil
import subprocess
import tempfile
import unittest


class BackupDeployExclusionTest(unittest.TestCase):
    def test_both_entrypoints_exclude_the_other(self):
        with tempfile.TemporaryDirectory() as temporary:
            workspace = Path(temporary).resolve()
            root, shims = workspace / 'product', workspace / 'bin'
            shims.mkdir()
            scripts = root / 'scripts'
            scripts.mkdir(parents=True)
            for name in ('deploy-update.sh', 'ops-backup-worker', 'ops-storage-archives.sh'):
                shutil.copy2(Path(__file__).resolve().parents[3] / 'scripts' / name, scripts / name)
            (root / 'server/docker').mkdir(parents=True)
            for relative in ('server/docker/compose.yaml', 'server/think', 'server/.env'):
                (root / relative).touch()
            (root / '.peanut').mkdir()
            (root / '.peanut/application-manifest.json').write_text(json.dumps({'application': {'edition': 'multi-tenant'}}))
            git = shutil.which('git')
            subprocess.run([git, 'init', '-q', '-b', 'main'], cwd=root, check=True)
            subprocess.run([git, 'add', '.'], cwd=root, check=True)
            subprocess.run([git, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid',
                            '-c', 'commit.gpgsign=false', 'commit', '-qm', 'fixture'], cwd=root, check=True)
            # Pause at normal commands reached after taking the lock, before any target mutation.
            pause = 'echo entered >&2; read -r release; exit 1'
            def shim(name, body):
                path = shims / name
                path.write_text('#!/bin/sh\n' + body + '\n')
                path.chmod(0o755)
            shim('git', 'if [ "$1" != fetch ]; then exec "$REAL_GIT" "$@"; fi\n' + pause)
            shim('stat', pause)
            for name in ('docker', 'sudo', 'jq', 'gzip', 'sha256sum'):
                shim(name, 'touch "$FORBIDDEN"; exit 1')
            forbidden = workspace / 'unexpected-resource-access'
            env = dict(os.environ, PATH=str(shims) + ':' + os.environ['PATH'], REAL_GIT=git, FORBIDDEN=str(forbidden))
            deploy, backup = ['bash', str(scripts / 'deploy-update.sh')], ['bash', str(scripts / 'ops-backup-worker'), '--once']
            for first, second in ((backup, deploy), (deploy, backup)):
                with self.subTest(first=first[1]), subprocess.Popen(
                    first, cwd=root, env=env, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True,
                ) as holder:
                    try:
                        self.assertTrue(select.select([holder.stderr], [], [], 10)[0], 'holder did not reach the operation')
                        self.assertEqual(holder.stderr.readline().strip(), 'entered')
                        directory = os.open(root, os.O_RDONLY)
                        try:
                            with self.assertRaises(BlockingIOError):
                                fcntl.flock(directory, fcntl.LOCK_EX | fcntl.LOCK_NB)
                        finally:
                            os.close(directory)
                        other = subprocess.run(second, cwd=root, env=env, stdin=subprocess.DEVNULL,
                                               capture_output=True, text=True, timeout=10)
                        self.assertNotEqual(other.returncode, 0)
                        self.assertIn('exclusive instance maintenance lock unavailable', other.stderr)
                        self.assertFalse((root / '.peanut/deploy-update.pending').exists())
                        self.assertFalse(forbidden.exists(), 'a competing worker touched a deployment or claim command')
                    finally:
                        holder.communicate('release\n', timeout=10)


if __name__ == '__main__':
    unittest.main()
