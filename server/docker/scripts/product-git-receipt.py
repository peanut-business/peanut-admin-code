"""Read the identity of an installed application's registered production Git checkout."""
import json
import os
from pathlib import Path
import re
import subprocess
import sys


def receipt(root, project):
    server = root / 'server'
    if not (root / '.git').exists() or any(
        path.exists() or path.is_symlink() for path in (
            server / '.peanut/release-identity.json', server / '.peanut/development-runtime.json',
            root / 'DEPLOYMENT_RECEIPT.json',
        )
    ):
        return None

    def git(*args):
        return subprocess.check_output(
            ['git', '--no-optional-locks', '-C', str(root), *args], text=True, stderr=subprocess.DEVNULL,
        ).strip()

    if git('rev-parse', '--show-toplevel') != str(root) or git('branch', '--show-current') != 'main':
        return None
    registry_path = server / 'private/resources/project-resources.json'
    if not registry_path.exists() and not registry_path.is_symlink():
        registry_path = root / 'resources/project-resources.json'
    if not registry_path.is_file() or registry_path.is_symlink():
        return None
    registry = json.loads(registry_path.read_text())
    deployments = [
        row for rows in registry['resources'].values() if isinstance(rows, list)
        for row in rows if isinstance(row, dict) and row.get('deployment_root') == str(root)
        and row.get('compose_file') == 'server/docker/compose.yaml' and row.get('compose_project') == project
        and 'production' in row.get('environments', []) and row.get('fallback') == 'none'
    ]
    if registry.get('authority', {}).get('role') != 'application' or len(deployments) != 1:
        return None
    manifest = root / '.peanut/application-manifest.json'
    metadata = root / 'RELEASE_METADATA.json'
    if not all(path.is_file() and not path.is_symlink() for path in (manifest, metadata)):
        return None
    application = json.loads(manifest.read_text())['application']
    product = json.loads(metadata.read_text())
    edition, version = application['edition'], application['version']
    if (registry.get('project_id') != application['slug'] or edition not in ('multi-tenant', 'standalone')
            or product.get('application_identity') != application['package_identity'] or product.get('instance_version') != version
            or not re.fullmatch(r'(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*)){2}', version)
            or git('status', '--porcelain', '--untracked-files=all')):
        return None
    commit = git('rev-parse', 'HEAD^{commit}')
    pending = root / '.peanut/deploy-update.pending'
    if pending.exists() or pending.is_symlink():
        if pending.is_symlink() or not pending.is_file() or os.environ.get('PEANUT_FINISHING_GIT_UPDATE') != commit:
            return None
        fields = pending.read_text().split()
        if len(fields) not in (5, 6) or fields[1:3] != [commit, edition] or fields[4:] not in ([project], [project, 'main']):
            return None
    tag = 'v' + version
    try:
        if git('rev-parse', 'refs/remotes/origin/main^{commit}') != commit:
            return None
    except subprocess.CalledProcessError:
        return None
    try:
        if git('cat-file', '-t', 'refs/tags/' + tag) != 'tag' or git('rev-parse', 'refs/tags/' + tag + '^{commit}') != commit:
            tag = None
    except subprocess.CalledProcessError:
        tag = None
    return {
        'protocol': 'peanut.product-git-deployment.v1', 'target': 'production',
        'application': application['package_identity'], 'edition': edition, 'compose_project': project,
        'release': {'tag': tag, 'commit': commit, 'tree': git('rev-parse', commit + '^{tree}')},
    }


if __name__ == '__main__':
    result = receipt(Path(sys.argv[1]).resolve(strict=True), sys.argv[2])
    if result is not None:
        print(json.dumps(result, separators=(',', ':')))
