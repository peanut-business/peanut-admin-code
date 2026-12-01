<?php

declare(strict_types=1);

namespace app\adminapi\services\auth;

use app\common\contract\authorization\AdminAuthorizationQuery;
use app\common\dto\authorization\AdminPrincipal;
use app\common\exception\BusinessException;
use app\common\execution\CurrentExecutionContext;
use PeanutAdmin\Modules\Identity\Policy\DemoAccountPolicy;
use PeanutAdmin\Modules\Settings\Service\WebsiteConfigService;

final readonly class TenantSessionInfoQuery
{
    public function __construct(
        private CurrentExecutionContext $executionContext,
        private AdminAuthorizationQuery $authorization,
        private DemoAccountPolicy $demoAccounts,
        private WebsiteConfigService $website,
    ) {}

    public function get(array $admin): array
    {
        if ($admin === []) {
            throw BusinessException::notFound('ADMIN_PRINCIPAL_NOT_FOUND', '管理员不存在');
        }
        $roleNames = array_column($admin['roles'] ?? [], 'name');
        $tenant = $this->executionContext->tenantAdmin();
        $accessData = $this->authorization->accessData(
            $tenant,
            AdminPrincipal::fromArray($admin),
        );

        return [
            'id'          => $admin['id'],
            'username'    => $admin['username'],
            'nickname'    => $admin['nickname'],
            // 管理端展示与鉴权所需字段
            'name'        => $admin['name'],
            'avatar'      => $admin['avatar'],
            // 前端路由守卫用标量 role（'admin' 可访问全部 demo 路由）
            'role'        => $admin['root'] ? 'admin' : 'user',
            'root'        => $admin['root'],
            'roles'       => $roleNames,
            'menu'        => $accessData->menu,
            'permissions' => $accessData->permissions,
            'action_bindings' => $accessData->actionBindings,
            'authorization_source' => $accessData->authorizationSource,
            'api_access' => $accessData->apiAccess,
            'tenantId' => (string) $tenant->tenantId,
            'accountId' => (string) $tenant->accountId,
            'tenantName' => $admin['tenant_name'],
            'website' => $this->website->get($tenant),
            'canSwitchTenant' => !$this->executionContext->tenantEntryBound()
                && ($admin['switchable_tenant_count'] ?? 0) > 1,
            'demoMode' => $this->demoAccounts->isDemoEmail((string) $admin['username']),
        ];
    }
}
