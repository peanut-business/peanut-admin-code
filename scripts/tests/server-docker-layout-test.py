#!/usr/bin/env python3
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[2]
DOCKER = ROOT / 'server/docker'

def read(path: str) -> str:
    return (DOCKER / path).read_text()

compose = read('compose.yaml')
service_block = compose
services = re.findall(r'^  ([a-z][a-z0-9-]*):\n', service_block, re.M)
assert services == ['php', 'nginx', 'mysql'], services
assert 'build:' not in compose
assert './mysql:/var/lib/mysql' in compose
assert '../:/run/peanut-owner/server' in compose
assert '../:/var/www/peanut-http/server:ro' in compose
assert 'target: /var/www/peanut-http/server/runtime/module-registry' in compose
assert 'test -f /var/www/peanut-http/run/peanut-http/context.json' in compose
assert 'test -f /run/peanut-owner/server/runtime/upgrade/.traffic-ready' in compose
assert '../public:/var/www/peanut-admin/server/public:ro' in compose
assert '\n  cron:' not in compose and '\n  redis:' not in compose
assert 'MYSQL_ROOT_PASSWORD: ${MYSQL_ROOT_PASSWORD:' in compose
assert 'MYSQL_ROOT_PASSWORD' + '_FILE' not in compose
assert '/run/secrets/mysql-root-password' not in compose

local = read('compose.local.yaml')
assert '127.0.0.1:${MYSQL_HOST_PORT:-21306}:3306' in local
start = read('scripts/start.sh')
startup_owner = read('scripts/configure-collaboration.py')
assert 'module.start(server,sys.argv[2:])' in start
assert "['up', '-d', '--wait', '--no-build']" in startup_owner
assert 'compose build' not in start
assert 'install-token' in start and 'server/.env is not configured' not in start
assert 'private/resources' in start
entrypoint = read('scripts/php-entrypoint.sh')
assert '.env.bootstrap' in entrypoint and '.env.installing' in entrypoint
assert 'provision-database.php' in entrypoint and 'PEANUT_INSTALLATION_SETUP_TOKEN' in entrypoint
assert 'php server/think crontab' not in entrypoint
assert entrypoint.index('chroot "$HTTP_CHROOT" /usr/local/bin/php /server/module') < entrypoint.index('php-fpm -F &')
assert entrypoint.index('verify-http-startup.php "$fpm_pid"') < entrypoint.index('mv "$context_tmp" "$CONTEXT"') < entrypoint.index('mv "$traffic_tmp" runtime/upgrade/.traffic-ready')
assert 'close_startup_traffic' in entrypoint and 'trap cleanup EXIT' in entrypoint
assert (DOCKER / 'scripts/verify-http-startup.php').is_file()
assert read('scripts/schedule.sh').rstrip().endswith('exit 0')
for line in read('conf/crontab').splitlines():
    assert not line.strip() or line.lstrip().startswith('#')

nginx = read('conf/nginx.conf')
assert 'geo $remote_addr $peanut_trusted_https_proxy' in nginx
assert 'include /etc/nginx/peanut-trusted-https-proxies.conf;' in nginx
assert 'default 0;' in nginx and '"1:https" https;' in nginx
assert nginx.count('fastcgi_param HTTP_X_FORWARDED_PROTO $peanut_external_scheme;') == 2
assert nginx.count('fastcgi_param PEANUT_VERIFIED_FORWARDED_HTTPS $peanut_verified_forwarded_https;') == 2
assert 'PEANUT_DEV_HTTPS_PROXY_CONF:-./conf/nginx.trusted-https-proxies.conf' in compose
assert all(not line.strip() or line.lstrip().startswith('#') for line in read('conf/nginx.trusted-https-proxies.conf').splitlines())
for protected in ('/private/', '/runtime/', '/docker/', '/vendor/'):
    assert protected in nginx
assert 'location ^~ /install/' in nginx
assert (ROOT / 'server/public/install/index.html').is_file()
print('SERVER-DOCKER-LAYOUT passed')
