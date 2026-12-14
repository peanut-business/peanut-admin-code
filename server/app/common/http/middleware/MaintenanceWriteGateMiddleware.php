<?php

declare(strict_types=1);

namespace app\common\http\middleware;

use app\common\execution\CurrentExecutionContext;
use app\common\http\RequestTrace;
use app\common\services\audit\AuditContractHost;
use PeanutAdmin\Kernel\Audit\AuditOutcome;
use PeanutAdmin\Modules\Identity\Contract\TenantModuleStateQueries;
use PeanutAdmin\Modules\Ops\Contract\InstanceSafetyQueries;

/** Fails closed for every HTTP mutation while an active maintenance window is in effect. */
final class MaintenanceWriteGateMiddleware
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly CurrentExecutionContext $executionContext,
    ) {}

    public function handle($request, \Closure $next)
    {
        if (!in_array(strtoupper((string) $request->method()), self::WRITE_METHODS, true)
            || $this->isMaintenanceControlRequest($request)
        ) {
            return $next($request);
        }

        $requestId = RequestTrace::id($this->executionContext, $request, 'maintenance');
        try {
            $installed = app(TenantModuleStateQueries::class)->installedPackageModuleCount(['peanut.ops']) !== 0;
            if ($installed && !app()->bound(InstanceSafetyQueries::class)) {
                throw new \RuntimeException('Installed Ops source is unavailable.');
            }
            $window = $installed
                ? app(InstanceSafetyQueries::class)->blockingMaintenanceWindow()
                : $this->withoutOps();
            if ($window !== null) {
                app(AuditContractHost::class)->recordPlatform(
                    'platform.maintenance.write-blocked',
                    'maintenance.write',
                    $requestId,
                    null,
                    null,
                    [
                        'maintenance_key' => (string) $window['maintenance_key'],
                        'reason_key' => (string) $window['reason_key'],
                        'request_method' => strtoupper((string) $request->method()),
                        'request_path' => trim((string) $request->pathinfo(), '/'),
                    ],
                    AuditOutcome::Denied,
                    'MAINTENANCE_WRITE_BLOCKED',
                );
            }
        } catch (\Throwable) {
            throw \app\common\http\ApiProblem::fromEnvelope(
                '系统维护状态不可用，写入操作已拒绝。',
                ['error_code' => 'MAINTENANCE_GATE_UNAVAILABLE'],
                50300,
            )->withHeaders(['Cache-Control' => 'no-store', 'X-Request-Id' => $requestId]);
        }

        if ($window === null) {
            return $next($request);
        }

        throw \app\common\http\ApiProblem::fromEnvelope(
            '系统维护中，暂不支持写入操作。',
            ['error_code' => 'MAINTENANCE_WRITE_BLOCKED'],
            50300,
        )->withHeaders(['Cache-Control' => 'no-store', 'X-Request-Id' => $requestId]);
    }

    /** @return array{maintenance_key:string,reason_key:string}|null */
    private function withoutOps(): ?array
    {
        // The native server updater can freeze HTTP writes even on a minimal Host.
        $path = app()->getRootPath() . 'runtime/upgrade/maintenance.json';
        if (!file_exists($path) && !is_link($path)) {
            return null;
        }
        if (!is_file($path) || is_link($path)) {
            throw new \RuntimeException('Server maintenance marker is unsafe.');
        }
        $marker = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (($marker['schema_version'] ?? null) !== 1
            || ($marker['protocol'] ?? null) !== 'peanut.server-update-maintenance.v1'
            || ($marker['status'] ?? null) !== 'active'
            || !is_string($marker['maintenance_key'] ?? null)
            || preg_match('/^maintenance_[a-f0-9]{32}$/D', $marker['maintenance_key']) !== 1
            || !is_string($marker['reason_key'] ?? null) || $marker['reason_key'] === '') {
            throw new \RuntimeException('Server maintenance marker is invalid.');
        }
        return ['maintenance_key' => $marker['maintenance_key'], 'reason_key' => $marker['reason_key']];
    }

    private function isMaintenanceControlRequest($request): bool
    {
        $method = strtoupper((string) $request->method());
        $path = trim((string) $request->pathinfo(), '/');
        return ($method === 'PUT' && $path === 'v1/platform-ops/schedule-maintenance')
            || ($method === 'POST'
                && preg_match('#^v1/platform-ops/close-maintenance/maintenance_[a-f0-9]{32}$#D', $path) === 1);
    }
}
