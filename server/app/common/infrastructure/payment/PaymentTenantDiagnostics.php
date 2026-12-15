<?php

declare(strict_types=1);

namespace app\common\infrastructure\payment;

use PeanutAdmin\Kernel\Tenancy\TenantScope;

/** Payment-owned adapter for reconciliation diagnostics. */
final class PaymentTenantDiagnostics
{
    /** @return array<string,mixed> */
    public static function fromScope(TenantScope $scope): array
    {
        return [
            'scope' => 'tenant',
            'tenant_id' => $scope->tenantId(),
            'correlation_id' => $scope->contextIdentity(),
        ];
    }
}
