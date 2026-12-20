import hashlib
import io
import json
import tempfile
import unittest
import zipfile
from pathlib import Path
from unittest.mock import patch, Mock
import deploy as d
from deploy import plan, health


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
        d.module.return_value = dict(readonly=True, may_apply=True, packages=[])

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
        result = d.upgrade(self.new,self.old,7)
        self.assertFalse(result['backup_created'])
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

    def test_pending_module_without_lock_change(self):
        self.new.mkdir()
        for folder in (self.new,self.old):
            (folder/'modules.lock').write_text('{}')
        d.module.return_value['packages'] = [{'application_migrations':[{'disposition':'pending'}]}]
        with patch.object(d,'database',return_value=([],{},'pa_')), patch.object(d,'run',return_value=b''):
            self.assertEqual(plan(self.new,self.old),(1,True))
        d.module.assert_called_once_with(self.new,'reconcile',d.SCOPE+['--plan-only'])

    def test_marker_and_actual_count(self):
        self.new.mkdir()
        def inspect(old):
            marker = json.loads(d.WINDOW.read_text())
            self.assertEqual(marker['protocol'],'peanut.server-update-maintenance.v1')
            self.assertEqual((marker['schema_version'],marker['status'],marker['reason_key']),(1,'active','upgrade'))
            self.assertRegex(marker['maintenance_key'],r'^maintenance_[0-9a-f]{32}$')
            return 'snapshot'
        d.backup.side_effect = inspect
        result = d.upgrade(self.new,self.old,0)
        self.assertEqual(result,dict(migrations_applied=1,backup_created=True,rollback_status='not_needed',
                                     maintenance_locked=False,failed_step=None))

    def test_safe_failure(self):
        output = Mock(returncode=1,stdout=b'password="hidden value"\nDB_PASS=hidden\n',
                      stderr=b'Bearer hidden\nfailed at step 3 token=hidden')
        with patch.object(d.subprocess,'run',return_value=output), self.assertRaises(RuntimeError) as caught:
            d.run(['php'])
        self.assertNotIn('hidden',str(caught.exception))
        self.assertIn('failed at step 3',str(caught.exception))
        self.assertNotIn('\n',str(caught.exception))

    def test_multi_tenant_probes(self):
        (self.old/'production.json').write_text('{"edition":"multi-tenant"}')
        seen = []
        def respond(request,timeout):
            url = request.full_url
            seen.append(url)
            body = b'{"version":"v1"}'
            if url.endswith('brand'):
                self.assertEqual(request.get_header('Host'),'tenant.example')
                body = b'{"code":20000,"data":{"website":{"name":"fixture"}}}'
            if url.endswith('/'):
                body = b'<html>'
            response = io.BytesIO(body)
            response.headers = {'Content-Type':'text/html'}
            response.status = 200
            response.geturl = lambda:url
            return response
        with patch.object(d,'INSIDE',True), patch.object(d,'database',return_value=([],{},'pa_')), \
             patch.object(d,'run',return_value=b'tenant.example'), patch.object(d.urllib.request,'urlopen',side_effect=respond):
            health('v1')
            self.assertEqual(seen,['http://nginx/'+path for path in ['production-health.php','production-health.php',
                'admin/','platform/','adminapi/v1/config/config/brand']])
            with self.assertRaisesRegex(RuntimeError,'version health'):
                health('v2')

    def test_health_rollback(self):
        self.new.mkdir()
        d.health.side_effect = [RuntimeError(), None]
        def restore(old, path):
            self.assertTrue(d.WINDOW.exists())
            self.assertEqual(d.CURRENT.resolve(),old)
        d.restore.side_effect = restore
        result = {}
        with self.assertRaises(RuntimeError):
            d.upgrade(self.new,self.old,result=result)
        self.assertEqual(result['rollback_status'],'rolled_back')
        self.assertEqual(result['failed_step'],'health')
        self.assertEqual([call.args[0] for call in d.health.call_args_list],['v2','v1'])
        d.restore.assert_called_once()
        self.assertFalse(d.WINDOW.exists())

    def test_restore_failure_keeps_maintenance(self):
        self.new.mkdir()
        d.php.side_effect = RuntimeError()
        d.restore.side_effect = RuntimeError()
        result = {}
        with self.assertRaises(RuntimeError):
            d.upgrade(self.new,self.old,result=result)
        self.assertEqual(result['failed_step'],'rollback')
        self.assertEqual(result['rollback_status'],'rollback_failed_maintenance_locked')
        self.assertTrue(result['maintenance_locked'])
        self.assertTrue(d.WINDOW.exists())
        self.assertEqual(d.CURRENT.resolve(),self.old)
