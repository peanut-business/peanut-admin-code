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


def local_server_file(rel):
    return (rel.parent == Path('database') and rel.name.lower().endswith('.sql')
            or rel.parts[:2] in {('config','local'), ('public','storage'), ('public','uploads')}
            or str(rel) in ('config/peanut.local.php','public/router.php'))


def check_client(app, client, public):
    root = app/'server/public'/public
    html = (root/'index.html').read_text()

    def asset(name):
        if not name or '..' in Path(name).parts or Path(name).is_absolute() or not (root/name).is_file():
            raise ValueError(f'missing or unsafe {public} asset: {name}')

    refs = re.findall(r"""(?:src|href)=["']([^"'?#]+\.(?:m?js|css))(?:[?#][^"']*)?["']""", html)
    local = [r for r in refs if not r.startswith(('https://', 'http://', '//'))]
    prefix = f'/{public}/'
    if client in ('web', 'platform'):
        manifest = json.loads((root/'.vite/manifest.json').read_text())
        if not any(v.get('isEntry') and prefix+v['file'] in local for v in manifest.values()):
            raise ValueError(f'{public} entry does not match production manifest')
        for item in manifest.values():
            for name in [item['file'], *item.get('css', []), *item.get('assets', [])]:
                asset(name)
            for key in item.get('imports', []) + item.get('dynamicImports', []):
                if key not in manifest:
                    raise ValueError(f'missing {public} chunk {key}')
        if any(r.startswith('/assets/') for r in local) or '@vite/client' in html:
            raise ValueError(f'invalid {public} production base')
    elif not any(r.endswith(('.js','.mjs')) and (client != 'pc' or '_nuxt/' in r) for r in local):
        raise ValueError(f'missing {public} build entry')
    for ref in local:
        asset(ref.removeprefix(prefix).lstrip('/'))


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
    disabled = set() if identity['edition'] == 'multi-tenant' else {'platform'}
    for client, public in [('pc','pc'), ('uniapp','mobile')]:
        if (app/client/'package.json').is_file():
            check_client(app, client, public)
        else:
            disabled.add(public)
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
                if (str(rel) == 'public/production-health.php'
                        or (len(rel.parts) > 1 and rel.parts[0] == 'public' and rel.parts[1] in disabled)
                        or rel.name.lower().endswith(('.sql.gz','.crt','.p12','.pfx','.bak','.pem','.key'))
                        or set(rel.parts) & {'.git','tests','node_modules','__pycache__','.DS_Store'}
                        or path.name.startswith('.env') or path.name.endswith(('~','.tmp','.log'))
                        or local_server_file(rel)):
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
