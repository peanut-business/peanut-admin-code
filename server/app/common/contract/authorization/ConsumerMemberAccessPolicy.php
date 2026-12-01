<?php

declare(strict_types=1);

namespace app\common\contract\authorization;

use PeanutAdmin\Kernel\Context\AuthenticatedMemberContext;

interface ConsumerMemberAccessPolicy
{
    public function allows(AuthenticatedMemberContext $member, string $operation): bool;
}
