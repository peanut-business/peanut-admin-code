#!/usr/bin/env python3
"""Real offline Composer path package and PHP autoload regression; no application DB."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
PHP = 'php'
COMPOSER = ['composer']


class ModuleDevContract(unittest.TestCase):
    def test_source_bridge_and_native_mirror_boundary(self):
        with tempfile.TemporaryDirectory(prefix='peanut-module-dev-contract-') as temp:
            root = Path(temp).resolve()
            server = root / 'server'
            source = server / 'app/modules/custom/stock_entry'
            src = source / 'src'
            src.mkdir(parents=True)
            (root / 'scripts').mkdir()
            shutil.copy2(ROOT / 'scripts/module-dev', root / 'scripts/module-dev')
            (root / '.peanut').mkdir()
            (root / '.peanut/application-manifest.json').write_text(json.dumps({'protocol': 'peanut.application-scaffold.v2'}))
            (root / 'modules.lock').write_text(json.dumps({'modules': [{'modules': [{'key': 'custom.stock-entry', 'root': 'server/app/modules/custom/stock_entry'}]}]}))
            (source / 'module.json').write_text(json.dumps({'key': 'custom.stock-entry'}))
            (source / 'composer.json').write_text(json.dumps({'name': 'custom/custom-stock-entry', 'version': '1.0.0', 'autoload': {'psr-4': {'Acme\\Demo\\': 'src/'}}}))
            service = src / 'Service.php'
            def code(value):
                return '<?php namespace Acme\\Demo; final class Service { public static function value(): string { return "' + value + '"; } }\n'
            service.write_text(code('original'))
            (server / 'composer.json').write_text(json.dumps({'name': 'acme/host', 'require': {'custom/custom-stock-entry': '1.0.0'}, 'repositories': [
                {'type': 'path', 'url': 'app/modules/custom/stock_entry', 'options': {'symlink': False}}, {'packagist.org': False}]}))
            env = dict(os.environ, COMPOSER_DISABLE_NETWORK='1', COMPOSER_HOME=str(root / 'composer-home'))
            env.pop('COMPOSER', None)
            def run(argv, expected=0, cwd=root):
                result = subprocess.run(argv, cwd=cwd, env=env, text=True, capture_output=True, timeout=35)
                self.assertEqual(result.returncode, expected, result.stdout + result.stderr)
                return result.stdout + result.stderr
            run(COMPOSER + ['update', '--no-scripts', '--no-plugins', '--no-interaction', '--no-progress'], cwd=server)
            env_php = server / 'vendor/topthink/framework/src/think/Env.php'
            env_php.parent.mkdir(parents=True)
            shutil.copy2(ROOT / 'server/vendor/topthink/framework/src/think/Env.php', env_php)
            backend_env = server / '.env'
            backend_env.write_text('APP_ENV=production\nAPP_DEBUG=true\n')
            target = server / 'vendor/custom/custom-stock-entry/src'
            backup = target.parent / '.peanut-module-dev/src'
            def dev(action, expected=0, key='custom.stock-entry'):
                return run([PHP, str(root / 'scripts/module-dev'), action, key], expected)
            def value(expected):
                self.assertEqual(run([PHP, '-r', 'require "vendor/autoload.php"; echo Acme\\Demo\\Service::value();',], cwd=server), expected)
            immutable = [root / 'modules.lock', server / 'composer.json', server / 'composer.lock', server / 'vendor/composer/installed.json']
            original = [p.read_bytes() for p in immutable]
            value('original')
            self.assertIn('"status":"mirror"', dev('status'))
            self.assertIn('MODULE_DEV_DEVELOPMENT_DEBUG_REQUIRED', dev('link', 1))
            self.assertFalse(backup.exists())
            backend_env.write_text('APP_ENV=development\nAPP_DEBUG=true\n')
            self.assertIn('MODULE_DEV_MODULE_NOT_LOCKED', dev('link', 1, 'custom.unknown'))
            self.assertIn('"status":"src_linked"', dev('link'))
            self.assertTrue(target.is_symlink())
            self.assertEqual(target.resolve(), src)
            self.assertEqual((backup / 'Service.php').read_text(), code('original'))
            self.assertIn('"status":"src_linked"', dev('link'))
            service.write_text(code('edited'))
            value('edited')
            self.assertIn('"status":"src_linked"', dev('status'))
            author_manifest = source / 'composer.json'
            original_author_manifest = author_manifest.read_text()
            changed_author_manifest = json.loads(original_author_manifest)
            changed_author_manifest['version'] = '1.0.1'
            author_manifest.write_text(json.dumps(changed_author_manifest))
            self.assertIn('"status":"src_linked"', dev('status'))
            self.assertIn('MODULE_DEV_PREPARE_OR_RESET_DEPENDENCIES_FIRST', dev('link', 1))
            # Exercise the real existing prepared-release mirror validator, not a mock.
            check = '''require $argv[1].'/server/app/platform/exception/module/ModulePackageException.php';
require $argv[1].'/server/app/common/module/Dependencies.php';
$method = new ReflectionMethod(app\\common\\module\\Dependencies::class, 'assertPreparedPathMirrors');
try { $method->invoke(new app\\common\\module\\Dependencies($argv[2]), ['custom.stock-entry'=>$argv[2].'/app/modules/custom/stock_entry'], json_decode(file_get_contents($argv[2].'/composer.json'), true), []); echo 'mirror-valid'; }
catch (app\\platform\\exception\\module\\ModulePackageException $e) { echo 'mirror-rejected'; }'''
            self.assertEqual(run([PHP, '-r', check, str(ROOT), str(server)]), 'mirror-rejected')
            self.assertIn('"status":"mirror"', dev('reset'))
            self.assertFalse(target.is_symlink())
            self.assertFalse(backup.exists())
            value('original')
            self.assertEqual(service.read_text(), code('edited'))
            self.assertEqual(json.loads(author_manifest.read_text())['version'], '1.0.1')
            author_manifest.write_text(original_author_manifest)
            self.assertEqual(run([PHP, '-r', check, str(ROOT), str(server)]), 'mirror-rejected')
            self.assertIn('"status":"mirror"', dev('reset'))
            service.write_text(code('original'))
            self.assertEqual(run([PHP, '-r', check, str(ROOT), str(server)]), 'mirror-valid')
            dev('link')
            target.unlink()  # interruption after detaching the owned link, before restore
            self.assertIn('"status":"detached"', dev('status'))
            self.assertIn('"status":"mirror"', dev('reset'))
            value('original')
            dev('link')
            src.rename(source / 'src-moved')
            self.assertIn('"status":"linked-source-unavailable"', dev('status'))
            self.assertIn('"status":"mirror"', dev('reset'))
            (source / 'src-moved').rename(src)
            value('original')
            self.assertEqual([p.read_bytes() for p in immutable], original)
            # Development overlay: package path is linked, while canonical lock still describes a mirror.
            vendor = target.parent
            saved = vendor.with_name('saved-mirror')
            vendor.rename(saved)
            vendor.symlink_to(source, target_is_directory=True)
            self.assertIn('"status":"package_linked"', dev('status'))
            self.assertIn('"status":"package_linked"', dev('link'))
            self.assertIn('MODULE_DEV_PACKAGE_LINK_MANAGED_BY_COMPOSER', dev('reset', 1))
            self.assertTrue(vendor.is_symlink())
            self.assertFalse((source / '.peanut-module-dev').exists())
            # The real developer overlay also changes only the Core dependency to dev-dev.
            locked_path = server / 'composer.lock'
            installed_path = server / 'vendor/composer/installed.json'
            locked_data = json.loads(locked_path.read_text())
            installed_data = json.loads(installed_path.read_text())
            locked_module = next(p for p in locked_data['packages'] if p['name'] == 'custom/custom-stock-entry')
            installed_module = next(p for p in installed_data['packages'] if p['name'] == 'custom/custom-stock-entry')
            locked_module['require'] = {'peanut-admin/core': '^5.1'}
            installed_module['require'] = {'peanut-admin/core': 'dev-dev'}
            installed_module['dist']['url'] = str(source)
            installed_module['transport-options'] = {'symlink': True, 'relative': False}
            core = root / 'core-source'
            core.mkdir()
            (core / 'composer.json').write_text(json.dumps({'name': 'peanut-admin/core'}))
            core_vendor = server / 'vendor/peanut-admin/core'
            core_vendor.parent.mkdir()
            core_vendor.symlink_to(core, target_is_directory=True)
            installed_data['packages'].append({'name': 'peanut-admin/core', 'version': 'dev-dev',
                'dist': {'type': 'path', 'url': str(core)}, 'install-path': '../peanut-admin/core'})
            locked_path.write_text(json.dumps(locked_data))
            installed_path.write_text(json.dumps(installed_data))
            self.assertIn('"status":"package_linked"', dev('status'))
            installed_module['require']['unrelated/package'] = '*'
            installed_path.write_text(json.dumps(installed_data))
            self.assertIn('MODULE_DEV_INSTALLED_METADATA_CHANGED', dev('status', 1))
            locked_path.write_bytes(original[2])
            installed_path.write_bytes(original[3])
            core_vendor.unlink()
            vendor.unlink()
            vendor.symlink_to(saved, target_is_directory=True)
            self.assertIn('MODULE_DEV_PACKAGE_LINK_TARGET_INVALID', dev('status', 1))
            vendor.unlink()
            saved.rename(vendor)
            self.assertEqual([p.read_bytes() for p in immutable], original)
            (server / '.peanut').mkdir()
            (server / '.peanut/release-identity.json').write_text('{}')
            self.assertIn('MODULE_DEV_SOURCE_APPLICATION_REQUIRED', dev('link', 1))
            self.assertFalse(target.is_symlink())


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--php', default='php')
    parser.add_argument('--composer-phar')
    args = parser.parse_args()
    PHP = args.php
    if args.composer_phar:
        COMPOSER = [PHP, args.composer_phar]
    unittest.main(argv=[__file__], verbosity=2)
