<?php

declare(strict_types=1);

namespace app\common\services\authorization;

use app\common\contract\authorization\ConsumerTenantAccessPolicy;

final class AllowActiveTenantConsumerPolicy implements ConsumerTenantAccessPolicy
{
    public function allows(int $tenantId, string $moduleKey, string $operation): bool
    {
        return true;
    }
}
