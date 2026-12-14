<?php

declare(strict_types=1);

function freshSchemaExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
require_once $serverRoot . '/vendor/autoload.php';
$schema = (string) file_get_contents($serverRoot . '/database/schema/baseline-schema.sql');
$installer = (string) file_get_contents($serverRoot . '/database/install.php');
$installationHost = (string) file_get_contents(
    $serverRoot . '/app/common/services/installation/InstallationExecutionHost.php',
);
$guard = (string) file_get_contents($serverRoot . '/database/environment-guard.php');
preg_match_all('/CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+`([^`]+)`/i', $schema, $matches);
$applicationTables = array_values(array_unique($matches[1] ?? []));

foreach ([
    'pa_legacy_admin_tenant_map',
    'pa_legacy_role_tenant_map',
    'pa_legacy_dept_tenant_map',
    'pa_default_tenant_bootstrap',
    'pa_admin',
    'pa_admin_role',
    'pa_admin_dept',
    'pa_admin_jobs',
    'pa_admin_session',
    'pa_system_role',
    'pa_system_role_menu',
    'pa_dept',
    'pa_plugin_installation',
    'pa_plugin_module',
    'pa_transaction_setting',
] as $retiredTable) {
    $identifier = '/(?<![A-Za-z0-9_])' . preg_quote($retiredTable, '/') . '(?![A-Za-z0-9_])/';
    freshSchemaExpect(!in_array($retiredTable, $applicationTables, true), "retired table remains in canonical schema: {$retiredTable}");
    freshSchemaExpect(preg_match($identifier, $installer) !== 1, "installer still depends on retired table: {$retiredTable}");
    freshSchemaExpect(preg_match($identifier, $guard) !== 1, "environment guard still depends on retired table: {$retiredTable}");
}

$nativeRunner = file_get_contents($serverRoot . '/app/common/module/ModuleMigrationRun.php');
freshSchemaExpect(str_contains($installer, 'ModuleMigrationRun::sources($selectedManifests')
    && str_contains($installer, '$migration->run(')
    && str_contains($nativeRunner, 'use think\migration\command\migrate\Run;')
    && str_contains($nativeRunner, 'ModuleMigrationRun extends Run'), 'installer does not use the native migration command');
freshSchemaExpect(str_contains($installer, 'BootstrapService'), 'installer does not use the native Core bootstrap service');
freshSchemaExpect(str_contains($installer, "'default'"), 'installer does not create the formal default Tenant');
freshSchemaExpect(str_contains($installer, "'core.tenant-owner'"), 'installer health contract does not verify the native owner role');
freshSchemaExpect(!str_contains($installer, "'--migrate'"), 'fresh installer still exposes the retired upgrade mode');
freshSchemaExpect(
    str_contains($installationHost, "'kind' => 'product-source'")
        && str_contains($installationHost, "'kind' => 'generated-application'")
        && str_contains($installationHost, 'peanut.installation-receipt.v2'),
    'fresh installation must bind its source and native schema version in the completion receipt',
);

foreach (['information_schema', 'ALTER TABLE', 'PREPARE ', 'EXECUTE ', 'DEALLOCATE PREPARE'] as $transitionSql) {
    freshSchemaExpect(!str_contains($schema, $transitionSql), "transition SQL remains in canonical schema: {$transitionSql}");
}

freshSchemaExpect(!in_array('pa_schema_migration', $applicationTables, true) && !in_array('pa_module_migration', $applicationTables, true), 'retired custom migration ledgers remain in the canonical schema');
require_once $serverRoot . '/database/InitialInstallationSource.php';
$hostTables = InitialInstallationSource::tables($serverRoot, []);
freshSchemaExpect($applicationTables === $hostTables, 'scaffold baseline must define exactly its Host tables');
$seed = (string) file_get_contents($serverRoot . '/database/seeds/InitialSeeder.php');
freshSchemaExpect(str_contains($seed, 'INSERT INTO pa_config')
    && !str_contains($seed, 'pa_tenant_setting') && !str_contains($seed, 'CorePermissionCatalog'),
    'Host seed must write branding only');

if (!is_file($serverRoot . '/app/modules/peanut/identity/module.json')) {
    echo "FRESH-SCHEMA-BASELINE-001 passed (Host only)\n";
    return;
}
$composition = InitialInstallationSource::composition($serverRoot);
$mandatory = InitialInstallationSource::modules($serverRoot, false);
freshSchemaExpect(!in_array('peanut.task', $composition['mandatory'], true)
    && !in_array('peanut.content-tools', $composition['mandatory'], true), 'transitive Modules must not become duplicate composition roots');
freshSchemaExpect(count($mandatory) === 5 && !array_intersect(['peanut.task', 'peanut.integration', 'peanut.ops'], $mandatory)
    && in_array('peanut.content-tools', $mandatory, true), 'mandatory composition must include its transitive dependencies');
freshSchemaExpect(!in_array('peanut.article', $mandatory, true), 'optional business Modules must not enter the bootstrap composition');
$selectedTables = InitialInstallationSource::tables($serverRoot, InitialInstallationSource::modules($serverRoot));
freshSchemaExpect(array_intersect(['pa_crontab', 'pa_task_job', 'pa_external_channel_binding', 'pa_ops_maintenance_window'],
    $selectedTables) === [], 'Optional module tables leaked into the minimum schema');
$owners = [
    'identity' => ['pa_job', 'pa_module_installation', 'pa_tenant_entry_binding', 'pa_tenant_owner_invitation'],
    'settings' => ['pa_tenant_setting'],
    'reference_codes' => ['pa_system_dict_type', 'pa_system_dict_data'],
];
$moduleSql = '';
foreach ($owners as $module => $tables) {
    $moduleRoot = $serverRoot . '/app/modules/peanut/' . $module;
    $sql = implode("\n", array_map('file_get_contents', glob($moduleRoot . '/database/migrations/*.php') ?: []));
    foreach ($tables as $table) {
        freshSchemaExpect(in_array($table, $selectedTables, true) && !in_array($table, $applicationTables, true)
            && str_contains($sql, 'CREATE TABLE `' . $table . '`'), "fresh module table missing or duplicated: {$module}/{$table}");
    }
    $moduleSql .= $sql;
}
freshSchemaExpect(in_array('pa_tenant_idempotency_record', $applicationTables, true)
    && str_contains($schema, '`uk_tenant_idempotency`'), 'host idempotency contract missing');
foreach (['uk_tenant_setting_namespace', 'uk_tenant_entry_binding', 'uk_owner_invitation_pending_tenant',
    'uk_system_dict_type_code', 'uk_system_dict_data_type_value'] as $index) {
    freshSchemaExpect(str_contains($moduleSql, '`' . $index . '`'), "module index missing: {$index}");
}
$settingsSeed = (string) file_get_contents($serverRoot . '/app/modules/peanut/settings/database/seeds/PeanutSettingsDefaults.php');
freshSchemaExpect(str_contains($settingsSeed, 'INSERT INTO pa_tenant_setting')
    && str_contains($settingsSeed, "BrandDefaults::defaultImages()['user_avatar']"),
    'Settings module must own default tenant data and use the consuming application brand');

echo "FRESH-SCHEMA-BASELINE-001 passed\n";
