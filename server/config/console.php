<?php

// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'tenant:decoration-pages' => \app\command\TenantDecorationPages::class,
        'module:compile' => \app\command\ModuleCompile::class,
        'identity:credential-recover' => \app\command\IdentityCredentialRecovery::class,
        'identity:revocations' => \PeanutAdmin\Modules\Identity\Console\RevocationFactsCommand::class,
        ...(class_exists(\PeanutAdmin\Modules\Identity\Console\TenantDirectAccessSourceCommand::class) ? [
            'identity:tenant-access-source' => \PeanutAdmin\Modules\Identity\Console\TenantDirectAccessSourceCommand::class,
        ] : []),
        ...(method_exists(\PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore::class,
            'liveRoleGrantsBatch') ? [
            'identity:platform-access-source' => \app\command\PlatformDirectAccessSource::class,
        ] : []),
        // 平台系统维护仅允许顶层CLI执行，不登记为租户调度命令。
        'integration:purge-expired' => \PeanutAdmin\Modules\Integration\Console\PurgeExpiredDeliveriesCommand::class,
        'integration:webhook:dispatch' => \PeanutAdmin\Modules\Integration\Console\DispatchWebhooksCommand::class,
        'crontab'         => \app\command\Crontab::class,
        'module:generate-crud' => \app\command\ModuleGenerateCrud::class,
        'tenant:data-inventory' => \app\command\TenantDataInventory::class,
        'generator:cleanup' => \app\command\GeneratorCleanup::class,
        'tenant-task:work' => \app\command\TenantTaskWorker::class,
        'ops-backup:task' => \app\command\OpsBackupTask::class,
        'ops-restore:task' => \app\command\OpsRestoreTask::class,
        'ops-upgrade:task' => \app\command\OpsUpgradeTask::class,
        'ops-module:request' => \app\command\OpsModuleRequest::class,
        'ops-module:task' => \app\command\OpsModuleTask::class,
        'developer:center' => \app\command\DeveloperCenterCatalog::class,
    ],
    // Every command that may run from the Tenant scheduler must declare its owning Module.
    // Core commands use the built-in `core` capability; application Modules register their key.
    'module_commands' => [
    ],
];
