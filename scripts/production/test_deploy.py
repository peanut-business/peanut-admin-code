import hashlib
import json
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest.mock import patch, Mock
import deploy as d
from deploy import plan


class Deployment(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        root = Path(folder.name).resolve()
        self.old = root/'releases/v1'
        self.new = root/'releases/v2'
        self.old.mkdir(parents=True)
        (self.old/'production.json').write_text('{"application":"app","edition":"standalone"}')
        context = patch.multiple(d, SITE=root, CURRENT=root/'current', WINDOW=root/'maintenance.json',
                                 SHARED=root/'shared', module=Mock(), php=Mock(), reload_fpm=Mock(),
                                 plan=Mock(return_value=(1, False)), health=Mock(), backup=Mock(return_value='snapshot'),
                                 restore=Mock())
        context.start()
        self.addCleanup(context.stop)
        d.switch(self.old)

    def test_checksum_and_traversal(self):
        archive = d.SITE/'test.zip'
        for name in ['../bad','/absolute','server/.env','server/private/data','link']:
            with zipfile.ZipFile(archive,'w') as z:
                entry = zipfile.ZipInfo(name)
                if name == 'link':
                    entry.external_attr = 0o120777 << 16
                z.writestr(entry,'bad')
            for digest in ['bad',hashlib.sha256(archive.read_bytes()).hexdigest()]:
                with self.assertRaises(ValueError):
                    d.unpack(archive,digest,'v2')
                self.assertFalse(self.new.exists())
                self.assertEqual(d.CURRENT.resolve(),self.old)

    def test_zero_downtime(self):
        self.new.mkdir()
        d.plan.return_value = (0,False)
        d.upgrade(self.new,self.old,0)
        self.assertEqual(d.CURRENT.resolve(),self.new)
        d.backup.assert_not_called()
        d.health.assert_called_once_with('v2')

    def test_lock_change_without_migrations(self):
        self.new.mkdir()
        d.plan.return_value = (0,True)
        d.health.side_effect = lambda version: self.assertFalse(d.WINDOW.exists())
        d.upgrade(self.new,self.old,0)
        d.backup.assert_not_called()
        d.module.assert_any_call(self.new,'reconcile',d.SCOPE)
        d.php.assert_called_once_with(self.new,'think','clear','--cache')

    def test_plan_uses_configured_history(self):
        migrations = self.new/'server/database/migrations'
        migrations.mkdir(parents=True)
        (migrations/'123_done.php').touch()
        for folder in [self.new, self.old]:
            (folder/'modules.lock').write_text('{}')
        for settings, prefix in [({},'pa_'),({'DB_PREFIX':'custom_'},'custom_'),({'DB_PREFIX':''},'')]:
            d.php.return_value = json.dumps(dict(DB_HOST='db', DB_PORT=3306, DB_USER='test',
                                                DB_PASS='', DB_NAME='test', **settings))
            with patch.object(d,'run',side_effect=[b'1',b'123']) as sql:
                self.assertEqual(plan(self.new,self.old),(0,False))
                self.assertEqual(sql.call_args.kwargs['input'],f'SELECT version FROM `{prefix}migrations`'.encode())
        d.php.return_value = json.dumps(dict(DB_HOST='db', DB_PORT=3306, DB_USER='test',
                                            DB_PASS='', DB_NAME='test', DB_PREFIX="bad'"))
        with self.assertRaises(ValueError):
            plan(self.new,self.old)

    def test_health_rollback(self):
        self.new.mkdir()
        d.health.side_effect = [RuntimeError(), None]
        def restore(old, path):
            self.assertTrue(d.WINDOW.exists())
            self.assertEqual(d.CURRENT.resolve(),old)
        d.restore.side_effect = restore
        with self.assertRaises(RuntimeError):
            d.upgrade(self.new,self.old,1)
        d.restore.assert_called_once()
        self.assertFalse(d.WINDOW.exists())

    def test_restore_failure_keeps_maintenance(self):
        self.new.mkdir()
        d.php.side_effect = RuntimeError()
        d.restore.side_effect = RuntimeError()
        with self.assertRaises(RuntimeError):
            d.upgrade(self.new,self.old,1)
        self.assertTrue(d.WINDOW.exists())
        self.assertEqual(d.CURRENT.resolve(),self.old)
