"""Run from the site root on first install, then from the one-shot CLI."""
import argparse
import fcntl
import hashlib
import json
import os
import re
import secrets
import shutil
import signal
import stat
import subprocess
import sys
import time
import urllib.request
from urllib.parse import urljoin
import zipfile
from pathlib import Path

SITE = Path(os.environ.get('SITE', os.getcwd())).resolve()
SHARED = SITE/'shared'
CURRENT = SITE/'current'
DOCKER = SITE/'docker'
WINDOW = SHARED/'runtime/upgrade/maintenance.json'
INSIDE = os.getenv('PRODUCTION_DOCKER') == '1'
SCOPE = ['--release-locked', '--prepared-release']


def unpack(package, expected, version):
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_.+-]{0,79}', version):
        raise ValueError('version')
    dest = SITE/'releases'/version
    with package.open('rb') as stream:
        digest = hashlib.sha256()
        for chunk in iter(lambda: stream.read(1048576), b''):
            digest.update(chunk)
        if digest.hexdigest() != expected:
            raise ValueError('checksum')
        with zipfile.ZipFile(stream) as z:
            seen = set()
            for item in z.infolist():
                name = item.filename
                if ('\\' in name or set(name.split('/')) & {'','..','.'}
                        or stat.S_IFMT(item.external_attr >> 16) not in (0, stat.S_IFREG)
                        or name in seen or name.lower().endswith(('.sql.gz','.bak','.crt','.p12','.pfx','.pem','.key'))
                        or name.startswith('server/.env')
                        or any(name == x or name.startswith(x + '/') for x in (
                            'server/private','server/runtime','server/storage','server/config/peanut.local.php',
                            'server/public/storage','server/public/uploads','server/public/router.php','server/config/local'))
                        or (Path(name).parent == Path('server/database') and name.lower().endswith('.sql'))):
                    raise ValueError('unsafe archive')
                seen.add(name)
            meta = json.loads(z.read('production.json'))
            if meta['version'] != version:
                raise ValueError('version mismatch')
            if CURRENT.exists():
                old = json.loads((CURRENT/'production.json').read_text())
                if any(meta[k] != old[k] for k in ['application','edition']):
                    raise ValueError('application mismatch')
            dest.mkdir(parents=True)
            try:
                z.extractall(dest)
                (dest/'deploy.sh').chmod(0o755)
                (dest/'public').symlink_to('server/public')
                for name in ['.env','private','storage','runtime','config/peanut.local.php']:
                    link = dest/'server'/name
                    link.symlink_to(os.path.relpath(SHARED/name, link.parent))
                    if '/' not in name:
                        (dest/name).symlink_to('../../shared/'+name)
                (dest/'server/public/storage').symlink_to('../storage/public')
            except BaseException:
                shutil.rmtree(dest)
                raise
    return dest


def diagnostic(text):
    lines = []
    for line in re.sub(r'(?s)-----BEGIN [^-]*PRIVATE KEY-----.*', '[redacted]', text).splitlines():
        line = re.sub(r'(?i)(?:\b[a-z][\w+.-]*://|[\w.-]+\s*["\x27]?\s*=|password|passwd|secret|token|authorization|bearer|cookie|api[_-]?key|private[_-]?key|db_pass|mysql_pwd|access[_-]?key|credential|(?:DB|MYSQL|REDIS|AWS|APP)_[A-Z_]+["\x27]?\s*:|--?p\S+|\b[A-Za-z0-9_/-]{32,}).*', '[redacted]', line)
        lines.append(' '.join(line.split()))
    return ' '.join(lines)[-500:]


def run(cmd, **kwargs):
    result = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, **kwargs)
    if result.returncode:
        detail = ' '.join(diagnostic(stream.decode(errors='replace'))[-230:]
                          for stream in (result.stdout, result.stderr) if stream)
        raise RuntimeError(f'{Path(cmd[0]).name} failed: {detail}')
    return result.stdout


def compose(*args):
    command = ['docker-compose'] if shutil.which('docker-compose') else ['docker','compose']
    return command + ['--project-directory',str(DOCKER),'-f',str(DOCKER/'compose.yaml'),*args]


def php(dest, *args, data=None):
    cwd = dest/'server'
    prefix = compose('exec','-T','-w',str(cwd),'php') if not INSIDE and (DOCKER/'compose.yaml').exists() else []
    return run([*prefix,'php',*args], cwd=cwd, input=data)


def module(dest, operation, args=()):
    return json.loads(php(dest, 'module', data=json.dumps(dict(operation=operation, arguments=args)).encode()))


def switch(dest):
    link = SITE/('.current-'+secrets.token_hex(6))
    link.symlink_to(dest.relative_to(SITE))
    link.replace(CURRENT)


def nginx_config(dest, fpm):
    template = (dest/'docker/nginx.conf.template').read_text()
    return template.replace('@SITE@', str(SITE)).replace('@FPM@', fpm)


def refresh_nginx(dest, docker, fpm=None):
    config = DOCKER/'default.conf'
    original = config.read_bytes()
    if docker:
        fpm = 'php:9000'
    elif not fpm:
        # Native upgrades from the delivery worker have no --fpm argument.
        addresses = set(re.findall(r'(?m)^\s*fastcgi_pass\s+([^;\s]+)\s*;', original.decode()))
        if len(addresses) != 1:
            raise ValueError('specify --fpm for this native site')
        fpm = addresses.pop()
    updated = nginx_config(dest, fpm).encode()
    if original == updated:
        return
    command = compose('exec','-T','nginx','nginx') if docker else ['nginx']
    # Compose bind-mounts a single file. Renaming would leave the old inode mounted.
    shutil.copy2(config, DOCKER/'default.conf.bak')
    try:
        config.write_bytes(updated)
        run(command + ['-t'])
        run(command + ['-s','reload'])
    except BaseException:
        config.write_bytes(original)
        raise


def install(dest, args):
    for path in ['runtime/upgrade','runtime/cache','runtime/log','runtime/session','runtime/temp',
                 'runtime/storage','runtime/generator','runtime/file','private/installation',
                 'private/resources/pending','storage/public','storage/private','config']:
        (SHARED/path).mkdir(parents=True, exist_ok=True)
    shutil.copytree(dest/'docker', DOCKER)
    fpm = (args.fpm or '127.0.0.1:9000') if args.native else 'php:9000'
    (DOCKER/'default.conf').write_text(nginx_config(dest, fpm))
    if not args.native:
        password = secrets.token_hex(32)
        (DOCKER/'.env').write_text(f'SITE={SITE}\nPORT={args.port}\nCOMPOSE_PROJECT_NAME=peanut-{args.port}\n')
        secret = DOCKER/'mysql.env'
        secret.touch(mode=0o600)
        secret.write_text(f'MYSQL_ROOT_PASSWORD={secrets.token_hex(32)}\nMYSQL_DATABASE=peanut\nMYSQL_USER=peanut\nMYSQL_PASSWORD={password}\n')
        run(compose('up','-d','--build','php'))
        connection = dict(database_host='mysql', database_name='peanut', database_user='peanut', database_password=password)
    else:
        (DOCKER/'compose.yaml').unlink()
        connection = json.load(sys.stdin)
    connection['platform_hosts'] = args.host
    php(dest,'../configure.php',data=json.dumps(connection).encode())
    module(dest,'compile')
    if not args.native:
        run(compose('exec','-T','php','chown','-R','www-data:www-data',str(SHARED)))
    switch(dest)
    if not args.native:
        run(compose('up','-d','nginx'))


def database(old):
    config = json.loads(php(old,'-r',"""echo json_encode(parse_ini_file('.env',false,INI_SCANNER_RAW));"""))
    env = dict(os.environ, MYSQL_PWD=config['DB_PASS'])
    args = ['--host',config['DB_HOST'],'--port',str(config['DB_PORT']),'--user',config['DB_USER'],config['DB_NAME']]
    return args, env, config.get("DB_PREFIX", "pa_")


def plan(dest, old):
    # The stock migration status adapter creates a history table if absent.
    # Query existing history directly to keep this phase read-only.
    args, env, prefix = database(old)
    if not re.fullmatch(r'[A-Za-z0-9_]*', prefix):
        raise ValueError('invalid DB_PREFIX')
    table = prefix + 'migrations'
    def query(sql):
        return run(['mysql','-BN',*args], input=sql.encode(), env=env).splitlines()
    exists = query(f"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{table}'")
    done = set(query(f'SELECT version FROM `{table}`')) if exists else set()
    pending = [p for p in (dest/'server/database/migrations').glob('*.php') if p.name.split('_')[0].encode() not in done]
    changed = (dest/'modules.lock').read_bytes() != (old/'modules.lock').read_bytes()
    review = module(dest,'reconcile',SCOPE+['--plan-only'])
    if not review['readonly'] or not review['may_apply']:
        raise RuntimeError('module plan blocked')
    module_count = sum(m['disposition']=='pending' for p in review['packages'] for m in p['application_migrations'])
    return len(pending) + module_count, changed or module_count > 0


def backup(old):
    args, env, _ = database(old)
    folder = SITE/'backups'
    folder.mkdir(mode=0o700, exist_ok=True)
    path = folder/f'{time.time_ns()}.sql'
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'wb') as stream:
        dump = subprocess.run(['mysqldump','--single-transaction','--no-tablespaces','--skip-lock-tables',*args],
                       env=env, stdout=stream, stderr=subprocess.PIPE)
        if dump.returncode:
            raise RuntimeError('mysqldump failed: '+diagnostic(dump.stderr.decode(errors='replace')))
    if not path.stat().st_size:
        raise RuntimeError('empty backup')
    return path


def restore(old, path):
    args, env, _ = database(old)
    # Remove tables introduced by failed DDL before replaying the single database.
    tables = run(['mysql','-BN',*args], input=b"SHOW FULL TABLES WHERE Table_type='BASE TABLE'", env=env)
    with path.open('rb') as stream:
        original = {match[1] for line in stream if (match := re.match(rb'CREATE TABLE [\x60]([^\x60]+)[\x60]',line))}
    if not original:
        raise RuntimeError('missing backup table definitions')
    drops = [b'DROP TABLE IF EXISTS '+b'\x60'+line.split(b'\t')[0].replace(b'\x60',b'\x60\x60')+b'\x60;'
             for line in tables.splitlines() if line.split(b'\t')[0] not in original]
    if drops:
        run(['mysql',*args], input=b'SET FOREIGN_KEY_CHECKS=0;\n'+b'\n'.join(drops), env=env)
    with path.open('rb') as stream:
        run(['mysql',*args], stdin=stream, env=env)


def reload_fpm():
    if INSIDE:
        os.kill(1, signal.SIGUSR2)
    else:
        run(['systemctl','reload',os.getenv('FPM_SERVICE','php8.3-fpm')])


def health(version):
    url = 'http://nginx/production-health.php' if INSIDE else os.environ['HEALTH_URL']
    headers = {'X-Forwarded-Proto':'https'}

    def check(path, kind):
        try:
            probe(path, kind)
        except (OSError, ValueError, AttributeError) as error:
            raise RuntimeError(f'{path or "/production-health.php"}: {error}') from error

    def probe(path, kind):
        target = urljoin(url, path)
        request = urllib.request.Request(target, headers=headers)
        with urllib.request.urlopen(request, timeout=5) as response:
            if response.status != 200 or response.geturl() != target:
                raise RuntimeError(f'{path} unexpected response')
            if kind == 'html':
                if 'text/html' not in response.headers.get('Content-Type','') or not response.read(256):
                    raise RuntimeError(f'{path} invalid HTML')
            else:
                data = json.load(response)
                if kind == 'version' and data.get('version') != version:
                    raise RuntimeError('version health check failed')
                if kind == 'brand' and (data.get('code') != 20000 or not data.get('data',{}).get('website')):
                    raise RuntimeError('brand API invalid response')

    for _ in range(2):
        check('', 'version')
    check('/admin/', 'html')
    if json.loads((CURRENT/'production.json').read_text())['edition'] == 'multi-tenant':
        check('/platform/', 'html')
        args, env, prefix = database(CURRENT)
        if not re.fullmatch(r'[A-Za-z0-9_]*', prefix):
            raise ValueError('invalid DB_PREFIX')
        sql = (f"SELECT b.host FROM {prefix}tenant_entry_binding b JOIN {prefix}tenant t ON t.id=b.tenant_id "
               "WHERE b.client_key='admin-web' AND b.status='active' AND t.status='active' ORDER BY b.id LIMIT 1")
        host = run(['mysql','-BN',*args], input=sql.encode(), env=env).decode().strip()
        if not host:
            raise RuntimeError('no active tenant admin host')
        headers['Host'] = host
    check('/adminapi/v1/config/config/brand', 'brand')


def maintenance():
    with WINDOW.open('x') as stream:
        json.dump(dict(schema_version=1, protocol='peanut.server-update-maintenance.v1',
                       status='active', maintenance_key='maintenance_'+secrets.token_hex(16),
                       reason_key='upgrade'), stream)


def upgrade(dest, old, expected_count=None, result=None):
    if result is None:
        result = {}
    result.update(failed_step='plan', migrations_applied=0, backup_created=False,
                  rollback_status='not_needed', maintenance_locked=False)
    if WINDOW.exists() or WINDOW.is_symlink():
        raise RuntimeError('maintenance already active')
    module(dest,'compile')
    count, changed = plan(dest, old)
    snapshot = None
    switched = False
    try:
        if count:
            result['failed_step'] = 'backup'
            maintenance()
            result['maintenance_locked'] = True
            snapshot = backup(old)
            result['backup_created'] = True
            result['failed_step'] = 'migrate'
            php(dest,'think','migrate:run')
        if changed:
            result['failed_step'] = 'reconcile'
            module(dest,'reconcile',SCOPE)
        result['migrations_applied'] = count
        result['failed_step'] = 'switch'
        php(dest,'think','clear','--cache')
        switch(dest)
        switched = True
        reload_fpm()
        result['failed_step'] = 'health'
        health(dest.name)
        if count:
            WINDOW.unlink()
            result['maintenance_locked'] = False
    except BaseException as cause:
        try:
            if switched:
                switch(old)
            if snapshot:
                restore(old,snapshot)
                result['migrations_applied'] = 0
            if switched or snapshot:
                php(old,'think','clear','--cache')
                reload_fpm()
                health(old.name)
                result['rollback_status'] = 'rolled_back'
            if result['maintenance_locked']:
                WINDOW.unlink()
                result['maintenance_locked'] = False
        except BaseException as rollback:
            original = result['failed_step']
            result['failed_step'] = 'rollback'
            result['rollback_status'] = 'rollback_failed'
            if not WINDOW.exists():
                maintenance()
            result.update(maintenance_locked=True, rollback_status='rollback_failed_maintenance_locked')
            raise RuntimeError(f'{original}: {cause}; rollback: {rollback}') from rollback
        raise
    result['failed_step'] = None
    previous = sorted((p for p in dest.parent.iterdir() if not p.is_symlink() and p not in (dest,old)
                       and (p/'production.json').is_file()), key=lambda p:p.stat().st_mtime, reverse=True)
    for stale in previous[1:]:
        shutil.rmtree(stale, ignore_errors=True)
    return result


def refresh_docker_nginx(result):
    result.update(failed_step='nginx', nginx_refresh='failed', retry='--sync-nginx')
    with (SITE/'.deploy.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        refresh_nginx(CURRENT, True)
    result.pop("retry", None)
    result["nginx_refresh"] = "succeeded"


def main(result):
    if sys.argv[1:] in (['--poll'], ['--sync-nginx']):
        if INSIDE or not (DOCKER/'compose.yaml').exists():
            raise ValueError('run from the Docker site root on the host')
        if sys.argv[1] == '--poll':
            # This worker invokes deploy.sh inside PHP without a host deploy parent.
            result['failed_step'] = 'poll'
            status = run(compose('exec','-T','php','php',str(CURRENT/'server/app/modules/peanut/ops/upgrade.php')))
            if status.strip() == b'idle':
                print('idle')
                sys.exit(0)
        refresh_docker_nginx(result)
        print(json.dumps(dict(result, failed_step=None, status='succeeded')))
        sys.exit(0)
    parser = argparse.ArgumentParser()
    parser.add_argument('package',type=Path)
    parser.add_argument('version')
    parser.add_argument('--sha256')
    parser.add_argument('--migrations',type=int)
    parser.add_argument('--host',default='')
    parser.add_argument('--port',type=int,default=18092)
    parser.add_argument('--native',action='store_true')
    parser.add_argument('--fpm')
    args = parser.parse_args()
    if not INSIDE and not args.native and (DOCKER/'compose.yaml').exists() and CURRENT.exists():
        args.package.resolve().relative_to(SITE)
        child = subprocess.run(compose('exec','-T','-w',str(SITE),'php','sh',str(CURRENT/'deploy.sh'),
                               str(args.package.resolve()),*sys.argv[2:]), stdout=subprocess.PIPE)
        if child.returncode:
            sys.stdout.buffer.write(child.stdout)
            sys.exit(child.returncode)
        if child.stdout.strip():
            result.update(json.loads(child.stdout.splitlines()[-1]))
        refresh_docker_nginx(result)
        return
    with (SITE/'.deploy.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX|fcntl.LOCK_NB)
        old = CURRENT.resolve(strict=True) if CURRENT.is_symlink() else None
        expected = args.sha256 or Path(str(args.package)+'.sha256').read_text().split()[0]
        dest = unpack(args.package, expected, args.version)
        if not old:
            install(dest,args)
            return
        try:
            upgrade(dest,old,result=result)
            if not INSIDE:
                result['failed_step'] = 'deploy'
                try:
                    refresh_nginx(dest, False, args.fpm)
                except Exception as exc:
                    raise RuntimeError(f'nginx: {exc}') from exc
        except BaseException:
            if CURRENT.resolve() == old and not WINDOW.exists():
                shutil.rmtree(dest)
            raise


def cli():
    result = dict(failed_step='unpack', migrations_applied=0, backup_created=False,
                  rollback_status='not_needed', maintenance_locked=False)
    try:
        main(result)
        result['failed_step'] = None
    except Exception as exc:
        result['maintenance_locked'] = WINDOW.exists() or WINDOW.is_symlink()
        result['error_detail'] = diagnostic(f'{type(exc).__name__}: {exc}')
        print(json.dumps(result, ensure_ascii=False), file=sys.stderr)
    print(json.dumps(result, ensure_ascii=False))
    return int('error_detail' in result)


if __name__ == '__main__':
    sys.exit(cli())
