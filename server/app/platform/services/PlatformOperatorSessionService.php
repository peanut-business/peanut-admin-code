<?php

declare(strict_types=1);

namespace app\platform\services;

use app\platform\exception\PlatformRefreshCredentialException;
use app\common\exception\BusinessException;
use app\platform\context\PlatformOperatorContext;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthentication;
use PeanutAdmin\Kernel\Auth\AuthException;
use PeanutAdmin\Modules\Identity\Auth\PlatformAuthService;
use PeanutAdmin\Kernel\Module\ModuleAvailability;
use PeanutAdmin\Kernel\Platform\Authorization\PlatformAuthorizationRepository;
use PeanutAdmin\Modules\Identity\Authorization\ApiPermissionCatalog;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore;
use think\facade\Db;

final readonly class PlatformOperatorSessionService
{
    public function __construct(
        private PlatformAuthService $authentication,
        private PlatformApiAuthorization $authorization,
        private PlatformAuthorizationRepository $permissions,
        private ApiPermissionCatalog $apis,
        private \think\Request $request,
    ) {}

    public function login(
        string $email,
        string $password,
        string $ipAddress,
        ?string $userAgent,
        string $requestId,
    ): PlatformAuthentication {
        try {
            return $this->authentication->login($email, $password, $ipAddress, $userAgent, $requestId);
        } catch (\PeanutAdmin\Kernel\Auth\AuthException|\DomainException|\InvalidArgumentException) {
            throw new BusinessException(
                'PLATFORM_AUTHENTICATION_REJECTED',
                401,
                'Email or password is incorrect.',
            );
        }
    }

    public function refresh(
        string $refreshToken,
        string $ipAddress,
        ?string $userAgent,
        string $requestId,
    ): PlatformAuthentication {
        try {
            return $this->authentication->refresh($refreshToken, $ipAddress, $userAgent, $requestId);
        } catch (AuthException $exception) {
            throw new PlatformRefreshCredentialException($exception);
        }
    }

    public function context(string $accessToken, string $requestId): PlatformOperatorContext
    {
        return PlatformOperatorContext::fromValidatedPlatformSession(
            $this->authentication->context($accessToken, $requestId),
        );
    }

    public function logout(string $accessToken): void
    {
        try {
            $this->authentication->logout($accessToken);
        } catch (\PeanutAdmin\Kernel\Auth\AuthException) {
            // Logout is idempotent when the supplied credential is already invalid.
        }
    }

    public function assertAllowed(PlatformOperatorContext $context, string $permission): void
    {
        $this->authorization->assertAllowed($context->core, $permission);
    }

    public function authorizationSource(): string
    {
        return class_exists(PlatformRoleDirectGrantStore::class)
            ? app(PlatformRoleDirectGrantStore::class)->source()
            : 'legacy';
    }

    /** @return array{api_ids:array<string,true>,permission_keys:list<string>,prerequisite_keys:list<string>,owner_keys:list<string>} */
    private function grantFacts(PlatformOperatorContext $context): array
    {
        $cached = $this->request->middleware(self::class);
        if (is_array($cached) && $cached['context'] === $context) {
            return $cached['facts'];
        }
        $operator = $context->core;
        $facts = app(PlatformRoleDirectGrantStore::class)->operatorGrantFacts($operator->operatorId, $operator->accountId);
        $this->request->withMiddleware([self::class => ['context' => $context, 'facts' => $facts]]);
        return $facts;
    }

    public function canReadTenantRoleAuthorization(PlatformOperatorContext $context): bool
    {
        $endpoint = Db::name('system_api')->where('audience', 'platform')->where('status', 'active')
            ->where('access_mode', 'platform_permission')->where('method', 'GET')
            ->where('path', '/platformapi/v1/platform-role-authorization/tenant-nodes')->find();
        if ($endpoint === null) {
            return false;
        }
        $primary = json_decode($endpoint['default_permission_keys'], true, 32, JSON_THROW_ON_ERROR);
        $prerequisites = json_decode($endpoint['prerequisite_permission_keys'], true, 32, JSON_THROW_ON_ERROR);
        if (!in_array('platform.tenant.read', $primary, true) || !in_array('platform.role.read', $prerequisites, true)) {
            return false;
        }
        return array_diff($prerequisites, $this->prerequisiteKeys($context)) === []
            && $this->allowsEndpoint($context, $endpoint, $this->permissionKeys($context));
    }

    /** @param list<string> $permissionKeys */
    public function allowsEndpoint(PlatformOperatorContext $context, array $endpoint, array $permissionKeys): bool
    {
        if ($this->authorizationSource() !== 'direct') {
            return array_intersect($this->apis->permissionKeys($endpoint), $permissionKeys) !== [];
        }
        $facts = $this->grantFacts($context);
        $primary = json_decode($endpoint['default_permission_keys'], true, 32, JSON_THROW_ON_ERROR);
        return array_intersect($primary, $facts['owner_keys']) !== [] || isset($facts['api_ids'][$endpoint['id']]);
    }

    /** @return list<array{method:string,path:string}> */
    public function apiAccess(PlatformOperatorContext $context, array $permissions, ModuleAvailability $modules, bool $mutationLocked): array
    {
        if ($this->authorizationSource() !== 'direct') {
            return $this->apis->platformAccess($permissions, $modules, $mutationLocked);
        }
        $facts = $this->grantFacts($context);
        $ids = $facts['api_ids'];
        $ownerKeys = $facts['owner_keys'];
        if ($ids === [] && $ownerKeys === []) {
            return [];
        }
        $query = Db::name('system_api')->where('audience', 'platform')->where('status', 'active')
            ->where('access_mode', 'platform_permission')->order('path,method')
            ->field('id,method,path,module_key,default_permission_keys,prerequisite_permission_keys');
        if ($ownerKeys === []) {
            $query->whereIn('id', array_keys($ids));
        }
        $endpoints = array_values(array_filter($query->select()->toArray(), static fn(array $endpoint): bool =>
            isset($ids[$endpoint['id']]) || array_intersect(
                json_decode($endpoint['default_permission_keys'], true, 32, JSON_THROW_ON_ERROR),
                $ownerKeys,
            ) !== []
        ));
        return array_map(
            static fn(array $row): array => ['method' => $row['method'], 'path' => $row['path']],
            $this->apis->applyPlatformAccessConstraints($endpoints, $facts['prerequisite_keys'], $modules, $mutationLocked),
        );
    }

    /** @return list<string> */
    public function prerequisiteKeys(PlatformOperatorContext $context): array
    {
        return $this->authorizationSource() === 'direct'
            ? $this->grantFacts($context)['prerequisite_keys']
            : $this->permissionKeys($context);
    }

    /** @return list<string> */
    public function permissionKeys(PlatformOperatorContext $context): array
    {
        return $this->authorizationSource() === 'direct'
            ? $this->grantFacts($context)['permission_keys']
            : $this->permissions->permissions($context->core->operatorId)->keys();
    }
}
