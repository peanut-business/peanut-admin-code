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
            for item in z.infolist():
                name = item.filename
                if ('\\' in name or set(name.split('/')) & {'','..','.'}
                        or stat.S_IFMT(item.external_attr >> 16) not in (0, stat.S_IFREG)
                        or name.startswith(('server/.env','server/private/','server/runtime/','server/storage/','server/config/peanut.local.php'))):
                    raise ValueError('unsafe archive')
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


def run(cmd, **kwargs):
    result = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, **kwargs)
    if result.returncode:
        code = re.search(rb'"error":"([A-Z_]+)"', result.stdout)
        raise RuntimeError(code[1].decode() if code else Path(cmd[0]).name+' failed')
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


def install(dest, args):
    for path in ['runtime/upgrade','runtime/cache','runtime/log','runtime/session','runtime/temp',
                 'runtime/storage','runtime/generator','runtime/file','private/installation',
                 'private/resources/pending','storage/public','storage/private','config']:
        (SHARED/path).mkdir(parents=True, exist_ok=True)
    shutil.copytree(dest/'docker', DOCKER)
    template = (DOCKER/'nginx.conf.template').read_text()
    (DOCKER/'default.conf').write_text(template.replace('@SITE@',str(SITE)).replace('@FPM@',args.fpm if args.native else 'php:9000'))
    if not args.native:
        password = secrets.token_hex(32)
        (DOCKER/'.env').write_text(f'SITE={SITE}\nPORT={args.port}\nCOMPOSE_PROJECT_NAME=peanut-{args.port}\n')
        secret = DOCKER/'mysql.env'
        secret.touch(mode=0o600)
        secret.write_text(f'MYSQL_ROOT_PASSWORD={secrets.token_hex(32)}\nMYSQL_DATABASE=peanut\nMYSQL_USER=peanut\nMYSQL_PASSWORD={password}\n')
        subprocess.run(compose('up','-d','--build','php'), check=True)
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
        subprocess.run(compose('up','-d','nginx'), check=True)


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
    if changed:
        review = module(dest,'reconcile',SCOPE+['--plan-only'])
        if not review['readonly'] or not review['may_apply']:
            raise RuntimeError('module plan blocked')
        pending.extend(m for p in review['packages'] for m in p['application_migrations'] if m['disposition']=='pending')
    return len(pending), changed


def backup(old):
    args, env, _ = database(old)
    folder = SITE/'backups'
    folder.mkdir(mode=0o700, exist_ok=True)
    path = folder/f'{time.time_ns()}.sql'
    with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), 'wb') as stream:
        subprocess.run(['mysqldump','--single-transaction','--no-tablespaces','--skip-lock-tables',*args],
                       env=env, stdout=stream, stderr=subprocess.PIPE, check=True)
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
    for _ in range(10):
        try:
            with urllib.request.urlopen(url, timeout=3) as response:
                if json.load(response)['version'] == version:
                    return
        except (OSError, ValueError, KeyError):
            pass
        time.sleep(.3)
    raise RuntimeError('version health check failed')


def upgrade(dest, old, expected_count):
    if WINDOW.exists() or WINDOW.is_symlink():
        raise RuntimeError('maintenance already active')
    module(dest,'compile')
    count, changed = plan(dest, old)
    if expected_count is not None and count != expected_count:
        raise RuntimeError('migration count changed')
    snapshot = None
    switched = False
    if count:
        with WINDOW.open('x') as stream:
            json.dump({'reason':'upgrade'},stream)
    try:
        if count:
            snapshot = backup(old)
            php(dest,'think','migrate:run')
        if changed:
            module(dest,'reconcile',SCOPE)
        php(dest,'think','clear','--cache')
        switch(dest)
        switched = True
        reload_fpm()
        health(dest.name)
    except BaseException:
        if switched:
            switch(old)
        if snapshot:
            restore(old,snapshot)
        if switched or snapshot:
            php(old,'think','clear','--cache')
            reload_fpm()
            health(old.name)
        if count:
            WINDOW.unlink()
        raise
    if count:
        WINDOW.unlink()
    previous = sorted((p for p in dest.parent.iterdir() if not p.is_symlink() and p not in (dest,old)
                       and (p/'production.json').is_file()), key=lambda p:p.stat().st_mtime, reverse=True)
    for stale in previous[1:]:
        shutil.rmtree(stale)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('package',type=Path)
    parser.add_argument('version')
    parser.add_argument('--sha256')
    parser.add_argument('--migrations',type=int)
    parser.add_argument('--host',default='')
    parser.add_argument('--port',type=int,default=18092)
    parser.add_argument('--native',action='store_true')
    parser.add_argument('--fpm',default='127.0.0.1:9000')
    args = parser.parse_args()
    if not INSIDE and (DOCKER/'compose.yaml').exists() and CURRENT.exists():
        args.package.resolve().relative_to(SITE)
        subprocess.run(compose('exec','-T','-w',str(SITE),'php','sh',str(CURRENT/'deploy.sh'),
                               str(args.package.resolve()),*sys.argv[2:]),check=True)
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
            upgrade(dest,old,args.migrations)
        except BaseException:
            if CURRENT.resolve() == old and not WINDOW.exists():
                shutil.rmtree(dest)
            raise


if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        print('Deployment failed:', str(exc) if isinstance(exc,RuntimeError) else type(exc).__name__,file=sys.stderr)
        sys.exit(1)
