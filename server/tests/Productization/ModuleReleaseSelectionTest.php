<?php

declare(strict_types=1);

use app\command\ModuleReconcile;
use app\platform\exception\module\ModuleLifecycleException;
use app\platform\value\module\ModuleDescriptor;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Support/ThinkPhpTestConnection.php';

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE pa_module_installation (module_key TEXT PRIMARY KEY, status TEXT NOT NULL, last_error_code TEXT NULL, activated_at TEXT NULL)');
$app = new think\App(dirname(__DIR__, 2));
ThinkPhpTestConnection::fromPdo($pdo);
$selection = new ReflectionMethod(ModuleReconcile::class, 'releaseModuleSelection');
$command = new ModuleReconcile();
$assertions = 0;
$cases = 0;
$empty = ['reconcile' => [], 'preserved_disabled' => [], 'preserved_uninstalled' => []];
$run = static function (array $keys, array $rows, ?array $expected) use ($pdo, $selection, $command, &$cases, &$assertions): void {
    ++$cases;
    $pdo->exec('DELETE FROM pa_module_installation');
    $insert = $pdo->prepare('INSERT INTO pa_module_installation (module_key,status,last_error_code) VALUES (?,?,?)');
    foreach ($rows as $row) { $insert->execute($row); }
    $before = $pdo->query('SELECT * FROM pa_module_installation ORDER BY module_key')->fetchAll(PDO::FETCH_ASSOC);
    $locked = [];
    foreach ($keys as $key) {
        $locked[$key] = new ModuleDescriptor($key, '1.0.0', [], '', '', [], [], [], [$key => '/not-read']);
    }
    try {
        $actual = $selection->invoke($command, $locked);
        ++$assertions;
        if ($expected === null || $actual !== $expected) { throw new RuntimeException('Incorrect Module release selection'); }
    } catch (ModuleLifecycleException $exception) {
        ++$assertions;
        if ($expected !== null || $exception->errorCode !== 'PLUGIN_STATE_INVALID') { throw $exception; }
    }
    ++$assertions;
    if ($before !== $pdo->query('SELECT * FROM pa_module_installation ORDER BY module_key')->fetchAll(PDO::FETCH_ASSOC)) {
        throw new RuntimeException('Read-only selection changed installation history');
    }
};
$run([], [], $empty);
$run(['acme.new'], [], $empty);
$run(['acme.active', 'acme.new'], [['acme.active','active',null]], array_replace($empty, ['reconcile' => ['acme.active']]));
$run(['acme.disabled','acme.new'], [['acme.disabled','maintenance',null]], array_replace($empty, ['preserved_disabled' => ['acme.disabled']]));
$run(['acme.retired'], [['acme.retired','uninstalled',null]], array_replace($empty, ['preserved_uninstalled' => ['acme.retired']]));
$run([], [['acme.retired','uninstalled',null]], array_replace($empty, ['preserved_uninstalled' => ['acme.retired']]));
$run([], [['acme.live','active',null]], null);
foreach (['failed','installing','upgrading'] as $status) { $run(['acme.live'], [['acme.live',$status,'ORIGINAL_FAILURE']], null); }
$run(['acme.live'], [['acme.live','maintenance','MODULE_RETIRE_IN_PROGRESS']], null);
$run(['acme.live'], [['acme.live','active','ORIGINAL_FAILURE']], null);
$package = ['key'=>'acme.active', 'action'=>'planned_upgrade', 'may_apply'=>true, 'planning_complete'=>true,
    'missing_schema_tables'=>[], 'application_migrations'=>[], 'migration_scope'=>['blockers'=>[], 'host_migrations'=>[], 'migrations'=>[]]];
$plan = ['readonly'=>true, 'may_apply'=>true, 'packages'=>[$package, array_replace($package, ['key'=>'acme.same','action'=>'planned_unchanged']), array_replace($package, ['key'=>'acme.disabled','action'=>'preserve_disabled'])]];
if (ModuleReconcile::preparedDevelopmentChanges($plan) !== ['acme.active']) { throw new RuntimeException('Prepared development selection differs'); }
++ $assertions;
foreach ([['action'=>'planned_install'], ['action'=>'planned_recover'], ['missing_schema_tables'=>['missing']], ['application_migrations'=>[['disposition'=>'pending']]], ['migration_scope'=>['blockers'=>[], 'host_migrations'=>[['disposition'=>'pending']], 'migrations'=>[]]], ['migration_scope'=>['blockers'=>[], 'host_migrations'=>[], 'migrations'=>[['disposition'=>'pending']]]], ['may_apply'=>false], ['planning_complete'=>false]] as $override) {
    try {
        ModuleReconcile::preparedDevelopmentChanges(array_replace($plan, ['packages'=>[array_replace($package,$override)]]));
        throw new RuntimeException('Unsafe development adoption was accepted');
    } catch (ModuleLifecycleException $exception) {
        if ($exception->errorCode !== 'PLUGIN_DEVELOPMENT_MAINTENANCE_REQUIRED') { throw $exception; }
        ++$assertions;
    }
}
$pending = ['migration_key'=>'20261219000001', 'module_key'=>'acme.active', 'sha256'=>str_repeat('a',64), 'disposition'=>'pending'];
$upgrade = $package;
$upgrade['modules'] = [['module_key'=>'acme.active']];
$upgrade['migration_scope']['migrations'] = $upgrade['application_migrations'] = [$pending];
$maintenancePlan = array_replace($plan, ['packages'=>[$upgrade]]);
if (ModuleReconcile::preparedDevelopmentChanges($maintenancePlan, true, $pendingKeys) !== ['acme.active']
    || $pendingKeys !== ['acme.active@20261219000001']) {
    throw new RuntimeException('Reviewed release migration not selected');
}
$newTable = $upgrade;
$newTable['missing_schema_tables'] = ['pa_fixture'];
$newTable['migration_scope']['migrations'] = $newTable['application_migrations'] = [$pending + ['declared_tables' => ['pa_fixture']]];
if (ModuleReconcile::preparedDevelopmentChanges(['packages' => [$newTable]] + $plan, true) !== ['acme.active']) {
    throw new RuntimeException('Declared pending table rejected');
}
foreach ([[array_replace($newTable, ['missing_schema_tables' => ['pa_other']]), true], [$newTable, false], [$upgrade,false], [array_replace($upgrade,['modules'=>[]]),true],
    [array_replace($upgrade,['action'=>'preserve_disabled']),true], [array_replace($upgrade,['action'=>'planned_unchanged']),true]] as [$candidate,$maintenance]) {
    try {
        ModuleReconcile::preparedDevelopmentChanges(array_replace($plan,['packages'=>[$candidate]]), $maintenance);
        throw new RuntimeException('Unreviewed migration admitted');
    } catch (ModuleLifecycleException $exception) {
        if ($exception->errorCode !== 'PLUGIN_DEVELOPMENT_MAINTENANCE_REQUIRED') throw $exception;
        ++$assertions;
    }
}
$applied = array_replace($pending, ['disposition'=>'already_applied']);
$installed = array_replace($upgrade, ['action'=>'planned_unchanged']);
$installed['migration_scope']['migrations'] = $installed['application_migrations'] = [$applied];
ModuleReconcile::assertPreparedResult($maintenancePlan, ['packages'=>[$installed]] + $plan);
++ $assertions;
$missing = $changed = $installed;
$missing['migration_scope']['migrations'] = $missing['application_migrations'] = [];
$changed['migration_scope']['migrations'] = $changed['application_migrations'] = [array_replace($applied, ['sha256'=>str_repeat('b', 64)])];
foreach ([[], [$missing], [$changed], [array_replace($installed, ['action'=>'preserve_disabled'])],
    [array_replace($installed, ['lock_digest'=>str_repeat('c', 64)])],
    [array_replace($installed, ['modules'=>[['module_key'=>'acme.other']]])],
    [array_replace($installed, ['migration_scope'=>array_replace($installed['migration_scope'],
        ['host_migrations'=>[$applied]])])]] as $packages) {
    try {
        ModuleReconcile::assertPreparedResult($maintenancePlan, ['packages'=>$packages] + $plan);
        throw new RuntimeException('Unverified migration accepted');
    } catch (ModuleLifecycleException $exception) {
        if ($exception->errorCode !== 'PLUGIN_RECONCILE_RESULT_INVALID') throw $exception;
        ++$assertions;
    }
}
$database = ['resource_id'=>'fixture-db','server_uuid'=>'fixture-server'];
$inputs = ['modules.lock'=>str_repeat('a',64)];
$digest = ModuleReconcile::developmentPlanDigest($plan,$database,$inputs);
ModuleReconcile::assertDevelopmentConfirmation($digest,$digest,true);
ModuleReconcile::assertDevelopmentConfirmation($digest,null,false);
$assertions += 2;
foreach ([ModuleReconcile::developmentPlanDigest($plan,['resource_id'=>'other'],$inputs),
    ModuleReconcile::developmentPlanDigest($plan,$database,['modules.lock'=>str_repeat('b',64)]),
    ModuleReconcile::developmentPlanDigest(array_replace($plan,['packages'=>[]]),$database,$inputs),null] as $wrong) {
    try {
        ModuleReconcile::assertDevelopmentConfirmation($digest,$wrong,true);
        throw new RuntimeException('Unconfirmed plan accepted');
    } catch (ModuleLifecycleException $exception) {
        if ($exception->errorCode !== 'PLUGIN_DEVELOPMENT_PLAN_CHANGED') throw $exception;
        ++$assertions;
    }
}
echo "MODULE-RELEASE-SELECTION-001 passed cases={$cases} assertions={$assertions}; ThinkPHP/SQLite, installation-not-executed\n";
