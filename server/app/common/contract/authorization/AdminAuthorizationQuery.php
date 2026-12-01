<?php

declare(strict_types=1);

namespace app\common\contract\authorization;

use app\common\dto\authorization\AdminAccessData;
use app\common\dto\authorization\AdminPrincipal;
use app\common\dto\authorization\PermissionDecision;
use PeanutAdmin\Kernel\Auth\TenantContext;

interface AdminAuthorizationQuery
{
    public function principal(TenantContext $tenantContext): AdminPrincipal;

    public function accessData(TenantContext $tenantContext, AdminPrincipal $admin): AdminAccessData;

    public function allowsEndpoint(TenantContext $context, AdminPrincipal $admin, string $method, string $path, string $legacyPermission): bool;

    public function decide(
        ?TenantContext $tenantContext,
        AdminPrincipal $admin,
        string $accessUri,
    ): PermissionDecision;

    /** @param list<string> $accessUris @return array<string,PermissionDecision> */
    public function decisions(TenantContext $tenantContext, array $accessUris): array;

    /** @return list<array<string,mixed>> */
    public function assignableMenuRecords(TenantContext $tenantContext): array;
}
