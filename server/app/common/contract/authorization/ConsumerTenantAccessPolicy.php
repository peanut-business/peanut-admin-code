<?php

declare(strict_types=1);

namespace app\common\contract\authorization;

interface ConsumerTenantAccessPolicy
{
    public function allows(int $tenantId, string $moduleKey, string $operation): bool;
}
