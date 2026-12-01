<?php

declare(strict_types=1);

namespace app\platform\services\module;

use PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries;
use app\platform\infrastructure\module\DeployedTenantModuleRegistry;
use app\common\contract\module\ModuleQualification;
use app\common\contract\module\ModuleQualificationQuery;
use app\common\contract\module\TenantModuleState;
use PeanutAdmin\Kernel\Module\ManifestDocument;

/** Read-only qualification projection over the verified deployment registry. */
final readonly class ModuleQualificationQueryService implements ModuleQualificationQuery
{
    public function __construct(
        private DeployedTenantModuleRegistry $registry,
        private TenantModuleStateQueries $tenantStates,
    ) {}

    public function installedModule(string $moduleKey): ModuleQualification
    {
        $manifest = $this->registry->requireInstalled($moduleKey, false);
        return $this->qualification($moduleKey, $manifest);
    }

    public function installedModules(): array
    {
        $keys = $this->tenantStates->activeInstallationKeys();
        if ($keys === []) {
            return [];
        }
        $manifests = $this->registry->requireInstalledMany($keys, false);
        $modules = [];
        foreach ($keys as $moduleKey) {
            $modules[] = $this->qualification($moduleKey, $manifests[$moduleKey]);
        }
        return $modules;
    }

    private function qualification(string $moduleKey, ManifestDocument $manifest): ModuleQualification
    {
        $dependencies = [];
        foreach (($manifest->data['dependencies'] ?? []) as $dependency) {
            if (is_array($dependency) && is_string($dependency['module_key'] ?? null)) {
                $dependencies[] = $dependency['module_key'];
            }
        }
        return new ModuleQualification(
            $moduleKey,
            (string) $manifest->data['version'],
            (int) $manifest->data['schema_version'],
            $manifest->digest,
            $dependencies,
        );
    }

    public function tenantModuleStates(int $tenantId): array
    {
        if (!$this->tenantStates->tenantIsActive($tenantId)) {
            return [];
        }

        $rows = $this->tenantStates->activeInstallationMetadata();
        $this->registry->requireInstalledMany(array_column($rows, 'module_key'), false);
        $states = [];
        foreach ($rows as $installation) {
            $moduleKey = (string) $installation['module_key'];
            $activatedAt = self::nullableDate($installation['activated_at'] ?? null);
            $states[] = new TenantModuleState(
                0,
                $tenantId,
                $moduleKey,
                'enabled',
                'deployment',
                (int) ($installation['revision'] ?? 0),
                null,
                null,
                $activatedAt,
                null,
                null,
                self::nullableDate($installation['created_at'] ?? null),
                self::nullableDate($installation['updated_at'] ?? null),
            );
        }

        return $states;
    }

    public function activeTenantModuleKeys(int $tenantId): array
    {
        if (!$this->tenantStates->tenantIsActive($tenantId)) {
            return [];
        }

        $keys = $this->tenantStates->activeInstallationKeys();
        $this->registry->requireInstalledMany($keys, false);
        return $keys;
    }

    private static function nullableDate(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
