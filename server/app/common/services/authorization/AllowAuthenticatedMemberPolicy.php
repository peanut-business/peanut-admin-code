<?php

declare(strict_types=1);

namespace app\common\services\authorization;

use app\common\contract\authorization\ConsumerMemberAccessPolicy;
use PeanutAdmin\Kernel\Context\AuthenticatedMemberContext;

final class AllowAuthenticatedMemberPolicy implements ConsumerMemberAccessPolicy
{
    public function allows(AuthenticatedMemberContext $member, string $operation): bool
    {
        return true;
    }
}
