#!/usr/bin/env python3
"""The explicit global catalog classification must not exempt tenant storage."""
import json
import subprocess
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
GLOBAL = (
    'tenant_default_member_api', 'tenant_public_role_node_config',
    'platform_role_authorization_source', 'platform_role_direct_state',
    'platform_role_node', 'platform_role_node_api',
)
TENANT = (
    'tenant_role_node', 'tenant_role_node_state', 'tenant_role_api',
    'tenant_role_operation', 'role_permission', 'tenant_license',
    'menu_api_binding', 'menu_api_binding_state', 'tenant_menu_presentation',
)

with tempfile.TemporaryDirectory(prefix='peanut-tenant-guard-') as temporary:
    fixture = Path(temporary) / 'app/modules/fixture/query.php'
    fixture.parent.mkdir(parents=True)
    lines = ['<?php', 'use think\\facade\\Db;', 'function fixture(string $table): void {']
    for table in GLOBAL:
        lines.extend([f"    Db::name('{table}')->select();", f"    Db::table('pa_{table} AS t')->select();"])
    expected = []
    for table in TENANT:
        lines.append(f"    Db::name('{table}')->select();")
        expected.append(len(lines))
    for expression in ("Db::name($table)", "Db::query('SELECT * FROM pa_tenant_role_node')",
                       "Db::execute('DELETE FROM pa_tenant_role_node')"):
        lines.append(f"    {expression};")
        expected.append(len(lines))
    lines.append('}')
    fixture.write_text('\n'.join(lines) + '\n')
    result = subprocess.run(
        ['bash', str(ROOT / 'scripts/phpstan-tenant-guard'), '--error-format=json', str(fixture)],
        cwd=ROOT, text=True, capture_output=True, timeout=90,
    )
    report = json.loads(result.stdout)
    messages = report['files'].get(str(fixture.resolve()), {}).get('messages', [])
    assert result.returncode == 1 and not report['errors'], report
    assert all(x['identifier'] == 'peanut.rawDbQuery' for x in messages), messages
    assert [x['line'] for x in messages] == expected, messages
    print(f'Tenant raw-query rule: {len(GLOBAL) * 2} global calls allowed, {len(expected)} unsafe calls rejected.')
