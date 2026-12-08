#!/usr/bin/env bash
# Update an installed product in its existing Git checkout.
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
      --target=*) target="${argument#*=}" ;;
      --compose-project=*) compose_project="${argument#*=}" ;;
      --prepare-release) prepare_release=true ;;
      --prepare-first-install) prepare_first_install=true ;;
      --version=*) version="${argument#*=}" ;;
      --branch=*) branch="${argument#*=}" ;;
      *) fail 'usage: scripts/deploy-update.sh --prepare-first-install | --prepare-release [--version=<app-version>] | --target=<commit> [--branch=<branch>] [--compose-project=<project>]' ;;
    esac
  done
  [[ -z "$target" || "$target" =~ ^[a-f0-9]{40}$ ]] || fail 'target must be a full commit hash'
  [[ "$compose_project" == - || "$compose_project" =~ ^[a-z0-9][a-z0-9_-]{0,62}$ ]] || fail 'invalid Compose project'
  if $prepare_first_install; then
    [[ "$#" == 1 ]] || fail '--prepare-first-install takes no deployment or release options'
    for marker in server/{private,runtime}/installation/{installed,executing}.json; do
      [[ ! -e "$marker" && ! -L "$marker" ]] || fail 'first-install preparation requires an uninstalled application'
    done
  else
    git check-ref-format "refs/heads/$branch" >/dev/null || fail 'invalid product branch'
    [[ "$(git rev-parse --show-toplevel)" == "$ROOT" ]] || fail 'run from the product Git checkout'
  fi
  edition="$(python3 -c 'import json; print(json.load(open(".peanut/application-manifest.json"))["application"]["edition"])')"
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
    printf '[deploy-update] Prepared %s %s static files; review and commit' "$declared_version" "$edition"
    printf ' server/public/%s' "${static_dirs[@]}"
    printf ' with the product source before main/tag review.\n'
    return
  fi
  [[ -z "$version" ]] || fail '--version belongs to --prepare-release'
  # Keep the same instance-directory flock as ops-backup-worker through service restart and pending removal.
  exec 9< "$ROOT"
  python3 -c 'import fcntl; fcntl.flock(9, fcntl.LOCK_EX | fcntl.LOCK_NB)' 2>/dev/null || fail 'exclusive instance maintenance lock unavailable'
  [[ "$(git branch --show-current)" == "$branch" ]] || fail 'the product checkout must be on the selected branch'
  [[ -z "$(git status --porcelain --untracked-files=no)" ]] || fail 'tracked files have uncommitted changes'

  state="$ROOT/.peanut/deploy-update.pending"
  [[ ! -L "$ROOT/.peanut" && ! -L "$state" ]] || fail 'update state must not be a symlink'
  current_head="$(git rev-parse HEAD)"
  if [[ -e "$state" ]]; then
    [[ -f "$state" ]] || fail 'update state is not a regular file'
    read -r old_head new_head saved_edition saved_clients saved_project saved_branch extra < "$state"
    # Earlier pending records could only originate from the fixed main branch.
    saved_branch="${saved_branch:-main}"
    [[ "$old_head" =~ ^[a-f0-9]{40}$ && "$new_head" =~ ^[a-f0-9]{40}$ && -z "$extra" ]] || fail 'invalid pending update state'
    [[ "$saved_edition" == "$edition" && "$saved_clients" == "$clients" && "$saved_project" == "$compose_project" && "$saved_branch" == "$branch" ]] || fail 'resume with the recorded Edition, clients, Compose project and branch'
    [[ "$current_head" == "$old_head" || "$current_head" == "$new_head" ]] || fail 'checkout differs from the pending update'
    [[ -z "$target" || "$target" == "$new_head" ]] || fail 'finish the recorded pending update before selecting another target'
    printf '[deploy-update] Resuming %s -> %s\n' "$old_head" "$new_head"
  else
    old_head="$current_head"
    git fetch --quiet origin "refs/heads/$branch:refs/remotes/origin/$branch"
    new_head="$(git rev-parse "refs/remotes/origin/$branch^{commit}")"
    [[ -z "$target" || "$target" == "$new_head" ]] || fail 'selected origin branch changed from the reviewed target'
    if [[ "$old_head" == "$new_head" ]]; then
      if [[ "$compose_project" != - ]]; then
        git_receipt="$(python3 server/docker/scripts/product-git-receipt.py "$ROOT" "$compose_project")"
        if [[ -n "$git_receipt" ]]; then
          php_container="$(docker compose --env-file server/docker/.env -p "$compose_project" -f server/docker/compose.yaml ps --status running -q php)"
          if [[ -n "$php_container" ]]; then
            for receipt in /run/peanut-owner/DEPLOYMENT_RECEIPT.json /var/www/peanut-http/DEPLOYMENT_RECEIPT.json; do
              docker exec "$php_container" cat "$receipt" | cmp -s - <(printf '%s\n' "$git_receipt") \
                || fail 'Git target is current but the running PHP deployment differs; adopt it through server/docker/scripts/start.sh for the same Compose project'
            done
          fi
        fi
      fi
      printf '[deploy-update] Already at %s\n' "$new_head"
      exit 0
    fi
    git merge-base --is-ancestor "$old_head" "$new_head" || fail 'selected origin branch is not a fast-forward'
  fi
  changed="$(git diff --name-only "$old_head" "$new_head")"
  dependencies_changed=false
  if grep -Eq '^server/composer\.(json|lock)$' <<<"$changed"; then dependencies_changed=true; fi
  target_edition="$(git show "$new_head:.peanut/application-manifest.json" | python3 -c 'import json,sys; print(json.load(sys.stdin)["application"]["edition"])')"
  [[ "$target_edition" == "$edition" ]] || fail 'an update cannot change the installed Edition'
  static_clients=(admin)
  if [[ "$edition" == multi-tenant ]]; then static_clients+=(platform); fi
  for client in "${static_clients[@]}"; do
    git cat-file -e "$new_head:server/public/$client/index.html" || fail 'target has no committed backend static entry; prepare the product release first'
  done

  compose=()
  if [[ "$compose_project" != - ]]; then
    compose_lines="$(python3 - "$ROOT/server" <<'PY'
import importlib.util, pathlib, sys
sys.dont_write_bytecode = True
server = pathlib.Path(sys.argv[1])
spec = importlib.util.spec_from_file_location('native_compose', server / 'docker/scripts/configure-collaboration.py')
module = importlib.util.module_from_spec(spec); spec.loader.exec_module(module)
print('\n'.join(module.compose_arguments(server)))
PY
  )"
    while IFS= read -r argument; do compose+=("$argument"); done <<< "$compose_lines"
    compose+=(-p "$compose_project")
    compose_run config --quiet
    # On a resumed update at the new HEAD, maintenance below verifies or repairs
    # the new lock. Before adoption, the old installed vendor must still verify.
    if [[ "$current_head" == "$old_head" ]] || ! $dependencies_changed; then
      python3 server/docker/scripts/vendor-state.py check --server "$ROOT/server"
    fi
  fi
  if [[ ! -e "$state" ]]; then
    (umask 077; set -o noclobber; printf '%s %s %s %s %s %s\n' "$old_head" "$new_head" "$edition" "$clients" "$compose_project" "$branch" > "$state")
  fi
  if [[ "$compose_project" != - ]]; then
    compose_run stop nginx php
    [[ -z "$(compose_run ps --status running -q nginx php)" ]] || fail 'instance writers are still running'
  fi
  git merge --ff-only --no-overwrite-ignore "$new_head"
  python3 server/docker/scripts/migrate-storage-layout.py "$ROOT/server"
  if $dependencies_changed; then
    if [[ "$compose_project" == - ]]; then
      composer install --working-dir=server --no-dev --no-scripts --no-plugins --no-interaction --prefer-dist
      php server/docker/scripts/prepare-vendor.php
    else
      php_image="$(sed -n 's/^PHP_IMAGE=//p' server/docker/.env | tail -n 1)"
      sh server/docker/scripts/prepare-vendor.sh maintenance "$ROOT/server" "$php_image"
    fi
  fi
  # The new lifecycle may require host-ledger columns introduced by pending migrations.
  # Native discovery includes only database/migrations, never fresh-install seeds.
  backend migrate:run
  if [[ "$compose_project" == - ]]; then
    printf '%s\n' '{"operation":"compile","arguments":[]}' | php server/module
  else
    printf '%s\n' '{"operation":"compile","arguments":[]}' | compose_run run -T --rm --no-deps --entrypoint php php module
  fi
  if [[ "$compose_project" == - ]]; then
    printf '%s\n' '{"operation":"reconcile","arguments":["--release-locked","--prepared-release"]}' | php server/module
  else
    printf '%s\n' '{"operation":"reconcile","arguments":["--release-locked","--prepared-release"]}' | compose_run run -T --rm --no-deps --entrypoint php php module
  fi
  backend clear --cache
  if [[ "$compose_project" != - ]]; then
    PEANUT_FINISHING_GIT_UPDATE="$new_head" sh server/docker/scripts/start.sh -p "$compose_project"
  fi
  rm -- "$state"
  printf '[deploy-update] Updated %s -> %s\n' "$old_head" "$new_head"
}

compose_run() { (cd "$ROOT/server/docker"; "${compose[@]}" "$@"); }
backend() {
  if [[ "$compose_project" == - ]]; then php server/think "$@"
  else compose_run run -T --rm --no-deps --entrypoint php php think "$@"; fi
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
  if $prepare_release && git check-ignore --quiet --no-index -- "$destination/index.html"; then
    fail 'remove the backend static directory ignore rule before preparing a Git release'
  fi
}

# Parse the whole operation before Git updates this script's own tracked file.
main "$@"
