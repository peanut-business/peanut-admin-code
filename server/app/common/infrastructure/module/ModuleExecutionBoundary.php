<?php

declare(strict_types=1);

namespace app\common\infrastructure\module;

use app\common\execution\CurrentExecutionContext;
use app\common\execution\AdminExecutionContext;
use app\common\execution\ConsumerExecutionContext;
use app\common\execution\SystemExecutionContext;
use app\common\contract\authorization\ConsumerMemberAccessPolicy;
use app\common\contract\authorization\ConsumerTenantAccessPolicy;
use app\common\http\ApiProblem;
use PeanutAdmin\Kernel\Module\ModuleExecutionContext;
use PeanutAdmin\Kernel\Module\ModuleGuard;
use PeanutAdmin\Kernel\Module\ModuleException;
use PeanutAdmin\Kernel\Module\ModuleRuntimeRepository;
use PeanutAdmin\Modules\Identity\Contract\AdminDirectoryQuery;

/**
 * Single execution boundary for every Module-aware entry point.
 *
 * Trusted identity is established before this boundary. Callers provide only
 * the Module and entry type; Tenant identity always comes from the current
 * immutable ExecutionContext.
 */
final readonly class ModuleExecutionBoundary
{
    private ModuleGuard $guard;

    public function __construct(
        private CurrentExecutionContext $execution,
        ModuleRuntimeRepository $modules,
        private AdminDirectoryQuery $tenants,
        private ConsumerTenantAccessPolicy $tenantPolicy,
        private ConsumerMemberAccessPolicy $memberPolicy,
    ) {
        $this->guard = new ModuleGuard($modules);
    }

    public function assertHttp(string $moduleKey, ?string $operation = null): void
    {
        $execution = $this->execution->get();
        // Grouped member routes declare the generic operation; CheckToken supplies the actual action.
        if ($execution instanceof ConsumerExecutionContext && $operation === 'http.member') {
            $operation = $execution->operation();
        }
        // Public Host routes have no Module installation record.
        $hostRoute = $moduleKey === '' && $execution instanceof ConsumerExecutionContext && $execution->publicTenant !== null;
        $context = $this->moduleContext($hostRoute ? 'core' : $moduleKey, $operation);
        if (!$hostRoute) {
            $this->guard->assertDeployment($moduleKey);
        }
        $this->assertActiveTenant($context->tenantId);
        if ($execution instanceof ConsumerExecutionContext) {
            $action = $operation ?? $execution->operation();
            if (!$this->tenantPolicy->allows($context->tenantId, $moduleKey, $action)) {
                throw ApiProblem::fromEnvelope('租户未开放此操作', null, 40300);
            }
            if ($execution->member !== null && $action !== $execution->operation()
                && !$this->memberPolicy->allows($execution->member, $action)) {
                throw ApiProblem::fromEnvelope('暂无操作权限', null, 40300);
            }
        }
    }

    public function assertExternalCallback(string $moduleKey): void
    {
        $context = $this->moduleContext($moduleKey);
        $this->assertBackgroundTenant($context);
    }

    public function assertWorker(string $moduleKey): void
    {
        $context = $this->moduleContext($moduleKey);
        $this->assertBackgroundTenant($context);
    }

    /** Committed revocations remain deliverable after positive tenant access has ended. */
    public function assertNegativeFactWorker(string $moduleKey): void
    {
        $execution = $this->execution->get();
        if (!$execution instanceof SystemExecutionContext
            || $execution->operation() !== 'identity.revocation.propagate'
            || $execution->metadata->handlerKey !== 'identity.revocation.propagate'
            || !in_array($moduleKey, ['peanut.task', 'peanut.collaboration'], true)) {
            throw new \DomainException('MODULE_NEGATIVE_FACT_CONTEXT_REQUIRED');
        }
        $this->guard->assertDeployment($moduleKey);
    }

    public function assertScheduled(string $moduleKey): void
    {
        $context = $this->moduleContext($moduleKey);
        $this->assertBackgroundTenant($context);
    }

    private function moduleContext(string $moduleKey, ?string $operation = null): ModuleExecutionContext
    {
        $execution = $this->execution->get();
        $operation = trim((string) $operation) !== '' ? trim((string) $operation) : $execution->operation();

        return match (true) {
            $execution instanceof AdminExecutionContext => ModuleExecutionContext::admin(
                $moduleKey,
                $execution->tenant,
                $operation,
            ),
            $execution instanceof ConsumerExecutionContext
                && $execution->member !== null => ModuleExecutionContext::businessMember(
                    $moduleKey,
                    $execution->member,
                    $operation,
                ),
            $execution instanceof ConsumerExecutionContext
                && $execution->publicTenant !== null => ModuleExecutionContext::system(
                    $moduleKey,
                    $execution->publicTenant,
                ),
            $execution instanceof SystemExecutionContext => ModuleExecutionContext::system(
                $moduleKey,
                $execution->system,
            ),
            default => throw new \DomainException('MODULE_EXECUTION_CONTEXT_REQUIRED'),
        };
    }

    private function assertActiveTenant(int $tenantId): void
    {
        if ($this->tenants->tenantStatus($tenantId) !== 'active') {
            throw new ModuleException('CONTEXT_TENANT_REQUIRED', 'Tenant is not active.');
        }
    }

    private function assertBackgroundTenant(ModuleExecutionContext $context): void
    {
        if (!in_array($context->moduleKey, ['core', 'platform'], true)) {
            $this->guard->assertDeployment($context->moduleKey);
        }
        $this->assertActiveTenant($context->tenantId);
    }
}
