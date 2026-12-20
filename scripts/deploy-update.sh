#!/usr/bin/env bash
set -Eeuo pipefail

ROOT="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd -P)"
cd "$ROOT"
fail() { printf 'deploy-update: %s\n' "$*" >&2; exit 1; }

main() {
  target=''
  clients=''
  compose_project='-'
  prepare_release=false
  prepare_first_install=false
  version=''
  branch=main
  for argument in "$@"; do
    case "$argument" in
      --target=*) fail 'Git deployment retired. Use production pack.py or Docker.' ;;
      --compose-project=*) compose_project="${argument#*=}" ;;
      --prepare-release) prepare_release=true ;;
      --prepare-first-install) prepare_first_install=true ;;
      --version=*) version="${argument#*=}" ;;
      --branch=*) branch="${argument#*=}" ;;
      *) fail 'Git deployment retired. Use production pack.py or Docker.' ;;
    esac
  done
  $prepare_release || $prepare_first_install || fail 'select --prepare-release or --prepare-first-install'
  [[ -z "$target" || "$target" =~ ^[a-f0-9]{40}$ ]] || fail 'target must be a full commit hash'
  [[ "$compose_project" == - || "$compose_project" =~ ^[a-z0-9][a-z0-9_-]{0,62}$ ]] || fail 'invalid Compose project'
  if $prepare_first_install; then
    [[ "$#" == 1 ]] || fail '--prepare-first-install takes no deployment or release options'
    for marker in server/{private,runtime}/installation/{installed,executing}.json; do
      [[ ! -e "$marker" && ! -L "$marker" ]] || fail 'first-install preparation requires an uninstalled application'
    done
  else
    export PHP_ENV_NAME=production PHP_APP_ENV=production PHP_APP_DEBUG=false
    git check-ref-format "refs/heads/$branch" >/dev/null || fail 'invalid product branch'
    [[ "$(git rev-parse --show-toplevel)" == "$ROOT" ]] || fail 'run from the product Git checkout'
  fi
  edition="$(python3 -c 'import json; print(json.load(open(".peanut/application-manifest.json"))["application"]["edition"])')"
  if $prepare_release; then export PHP_DEPLOYMENT_MODE="$edition"; fi
  case "$edition" in standalone) clients=admin ;; multi-tenant) clients=admin,platform ;; *) fail 'invalid application Edition' ;; esac
  if $prepare_first_install && [[ ! -e server/.env && ! -L server/.env ]]; then
    # The first configuration request owns server/.env. Use the manifest's
    # Edition for source preparation until that file has been published.
    export PHP_DEPLOYMENT_MODE="$edition"
  fi
  if $prepare_release || $prepare_first_install; then
    [[ -z "$target" && "$compose_project" == - && "$branch" == main ]] || fail 'release preparation runs on the development/release machine'
    declared_version="$(python3 -c 'import json; print(json.load(open(".peanut/application-manifest.json"))["application"]["version"])')"
    [[ -z "$version" || "$version" == "$declared_version" ]] || fail 'version differs from the product declaration'
    # Raw archives are build inputs. PHP runtime identity readers do not consume them.
    php -d zend.exception_ignore_args=1 <<'PHP'
<?php
try {
    require 'server/vendor/autoload.php';
    app\common\value\installation\ApplicationSourceIdentity::loadGeneratedApp(getcwd() . '/server');
    $versions = app\common\value\installation\ApplicationReleaseVersions::load('release-versions.json')->toArray();
    app\common\infrastructure\scaffold\ReleaseDependencyIdentity::verifyArchives(
        getcwd(), $versions['core_web'], 'APPLICATION_RELEASE_CORE_WEB_ARCHIVE_INVALID',
    );
    (new app\platform\infrastructure\module\ModuleLockResolver(getcwd() . '/server', '../modules.lock'))->all();
} catch (\Throwable $error) {
    fwrite(STDERR, '[deploy-update] ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
PHP
    check_php_lock before-prepare
    static_dirs=(admin)
    extra_clients=()
    if [[ "$clients" == admin,platform ]]; then
      static_dirs+=(platform)
    fi
    if $prepare_release; then
      if [[ -f pc/package.json ]]; then
        extra_clients+=(pc)
        static_dirs+=(pc)
      fi
      if [[ -f uniapp/package.json ]]; then
        extra_clients+=(uniapp)
        static_dirs+=(mobile)
      fi
    fi
    for destination in "${static_dirs[@]}"; do
      static_target "$destination"
    done
    if $prepare_first_install; then
      # Reject source, lock and destination failures before moving existing storage.
      python3 server/docker/scripts/migrate-storage-layout.py "$ROOT/server"
    fi
    NODE_ENV=production VITE_API_BASE_URL='' VITE_APP_BASE_URL='' NUXT_PUBLIC_API_BASE='' \
      PEANUT_RELEASE_EXTRA_CLIENTS="$(IFS=,; printf '%s' "${extra_clients[*]:-}")" php -d zend.exception_ignore_args=1 <<'PHP'
<?php
try {
    require 'server/vendor/autoload.php';
    // Dependency preparation must precede AppService and Module providers:
    // a newly adopted composition is not in Composer's autoloader yet.
    $application = new \think\App(getcwd() . '/server');
    $application->loadEnv($application->env->get('env_name', ''));
    require_once 'server/vendor/topthink/framework/src/helper.php';
    $application->config->set(require 'server/config/deployment.php', 'deployment');
    $clients = $application->config->get('deployment.mode') === 'multi-tenant' ? ['web', 'platform'] : ['web'];
    $extraClients = array_filter(explode(',', (string) getenv('PEANUT_RELEASE_EXTRA_CLIENTS')));
    $result = (new app\common\module\Dependencies(getcwd() . '/server'))->prepareRelease(
        new app\platform\infrastructure\module\ModuleLockResolver(getcwd() . '/server', '../modules.lock'),
        [...$clients, ...$extraClients],
        publicRelease: $extraClients !== [],
    );
    foreach ($result['operations'] as $operation) {
        echo $operation['output'];
    }
    foreach ($result['frontend_adoption'] as $operation) {
        echo $operation['output'];
    }
} catch (\Throwable $error) {
    fwrite(STDERR, '[deploy-update] ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
PHP
    check_php_lock after-prepare
    if $prepare_first_install; then
      # The module Composer update deliberately uses --no-scripts.
      (cd server && composer run-script post-autoload-dump)
    fi
    printf '%s\n' '{"operation":"compile","arguments":[]}' | php -d zend.exception_ignore_args=1 server/module
    if $prepare_first_install; then
      php -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 scripts/check-installation-contract.php
      printf '[deploy-update] Prepared %s %s for first installation.\n' "$declared_version" "$edition"
      return
    fi
    printf '[deploy-update] Prepared %s %s static files for production packaging.\n' "$declared_version" "$edition"
  fi
}

check_php_lock() {
  python3 - "$ROOT/server" "$1" <<'PY'
import importlib.util, pathlib, sys
sys.dont_write_bytecode = True
server = pathlib.Path(sys.argv[1])
spec = importlib.util.spec_from_file_location('native_vendor', server / 'docker/scripts/vendor-state.py')
module = importlib.util.module_from_spec(spec); spec.loader.exec_module(module)
module.check_lock(server, preparing_release=sys.argv[2] == 'before-prepare')
PY
}

static_target() {
  local destination="server/public/$1"
  [[ ! -L server && ! -L server/public && ! -L "$destination" ]] || fail 'static destination must not be linked'
  [[ ! -e "$destination" || -d "$destination" ]] || fail 'static destination is not a directory'
}
main "$@"
