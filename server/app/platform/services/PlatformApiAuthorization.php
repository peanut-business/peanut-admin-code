<?php

declare(strict_types=1);

namespace app\platform\services;

use app\common\services\authorization\EndpointPermissionGrant;
use PeanutAdmin\Kernel\Authorization\AuthorizationException;
use PeanutAdmin\Kernel\Context\PlatformContext;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationEvaluator;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore;

/** Preserves direct/worker RBAC while reusing the current HTTP endpoint decision. */
final readonly class PlatformApiAuthorization
{
    public function __construct(private PlatformAuthorizationEvaluator $roles, private EndpointPermissionGrant $endpoint) {}

    public function allows(PlatformContext $context, string $permissionKey): bool
    {
        if ($this->endpoint->allows($context, $permissionKey)) {
            return true;
        }
        if (class_exists(PlatformRoleDirectGrantStore::class)) {
            $direct = app(PlatformRoleDirectGrantStore::class);
            if ($direct->source() === 'direct') {
                return in_array($permissionKey, $direct->operatorGrantFacts($context->operatorId, $context->accountId)['permission_keys'], true);
            }
        }
        return $this->roles->allows($context, $permissionKey);
    }

    public function assertAllowed(PlatformContext $context, string $permissionKey): void
    {
        if (!$this->allows($context, $permissionKey)) {
            throw new AuthorizationException();
        }
    }
}
