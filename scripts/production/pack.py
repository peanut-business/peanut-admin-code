#!/usr/bin/env python3
"""Pack a local application with built clients and locked production vendor."""
import hashlib
import json
import os
import re
import subprocess
import sys
import zipfile
from datetime import datetime, timezone
from pathlib import Path

HERE = Path(__file__).resolve().parent
META = ['.peanut/application-manifest.json', 'release-versions.json', 'RELEASE_METADATA.json', 'modules.lock']


def check_client(app, client, public):
    dist = app/client/'dist'
    published = app/'server/public'/public
    index = published/'index.html'
    # A fresh HTML timestamp alone cannot prove vendor and lazy chunks were copied.
    if (dist/'index.html').is_file():
        if (dist/'index.html').stat().st_mtime > index.stat().st_mtime:
            raise ValueError(f'publish the new {client}/dist into server/public/{public} before packaging')
        for asset in (dist/'assets').glob('*'):
            if asset.suffix in ('.js', '.css') and not (published/'assets'/asset.name).is_file():
                raise ValueError(f'missing published chunk {public}/assets/{asset.name}')
    for name in re.findall(rf"""(?:src|href)=["']/{public}/assets/([^/"'?#]+\.(?:js|css))""", index.read_text()):
        if not (published/'assets'/name).is_file():
            raise ValueError(f'missing published chunk {public}/assets/{name}')


def pack(app, version, output):
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.+-]{0,79}', version):
        raise ValueError('invalid version')
    identity = json.loads((app / META[0]).read_text())['application']
    server = app / 'server'
    required = ['public/index.php', 'public/admin/index.html', 'vendor/autoload.php', 'vendor/services.php', 'composer.lock']
    if identity['edition'] == 'multi-tenant':
        required.append('public/platform/index.html')
    for name in required:
        if not (server / name).is_file():
            raise ValueError(f'missing prepared input {name}')
    check_client(app, 'web', 'admin')
    if identity['edition'] == 'multi-tenant':
        check_client(app, 'platform', 'platform')
    installed = json.loads((server / 'vendor/composer/installed.json').read_text())
    locked = json.loads((server / 'composer.lock').read_text())
    def versions(packages):
        return {p['name']: p['version'] for p in packages}
    if installed['dev'] or versions(installed['packages']) != versions(locked['packages']):
        raise ValueError('prepare locked production vendor')
    subprocess.run(['php', str(HERE/'health.php')], cwd=server, check=True,
                   env=dict(os.environ, PHP_DEPLOYMENT_MODE=identity['edition'],
                            PHP_ENV_NAME='production', PHP_APP_ENV='production', PHP_APP_DEBUG='false'))
    output.mkdir(parents=True, exist_ok=True)
    target = output / f'server-{version}.zip'
    with zipfile.ZipFile(target, 'x', zipfile.ZIP_DEFLATED, compresslevel=5) as archive:
        def add(path, name):
            if path.is_symlink():
                raise ValueError(f'linked input {name}')
            if path.is_file():
                archive.write(path, name)
        # PlatformRoleNodeSource validates its compiled permission graph against
        # this single declaration during first install and role editing.
        if identity['edition'] == 'multi-tenant':
            shell = 'platform/src/core/platform-shell-definitions.ts'
            if not (app / shell).is_file():
                raise ValueError('missing platform permission declaration')
            add(app / shell, shell)
        for name in META:
            json.loads((app / name).read_text())
            add(app / name, name)
        for name in ['app','database','config','extend','generated','public','resources','route',
                     'vendor','view','think','module','composer.json','composer.lock']:
            base = server / name
            for path in [base] if not base.is_dir() else [base, *base.rglob('*')]:
                rel = path.relative_to(server)
                if (set(rel.parts) & {'.git','tests','node_modules','__pycache__','.DS_Store'}
                        or path.name.startswith('.env') or path.name.endswith(('~','.tmp','.log','.bak','.pem','.key'))
                        or str(rel).startswith(('config/local/', 'public/storage/', 'public/uploads/'))
                        or str(rel) in ('config/peanut.local.php','public/storage','public/router.php')):
                    continue
                add(path, 'server/' + str(rel))
        for path in [HERE / 'deploy.sh', HERE / 'deploy.py', HERE / 'configure.php', *sorted((HERE/'docker').glob('*'))]:
            add(path, str(path.relative_to(HERE)))
        add(HERE / 'health.php', 'server/public/production-health.php')
        archive.writestr('production.json', json.dumps(dict(version=version, application=identity['slug'],
            edition=identity['edition'], built_at=datetime.now(timezone.utc).isoformat())))
    with target.open('rb') as stream:
        digest = hashlib.file_digest(stream, 'sha256').hexdigest()
    target.with_suffix('.zip.sha256').write_text(f'{digest}  {target.name}\n')
    print(target)


if __name__ == '__main__':
    pack(Path(sys.argv[1]), sys.argv[2], Path(sys.argv[3]))
