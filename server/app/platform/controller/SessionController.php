<?php

declare(strict_types=1);

namespace app\platform\controller;

use think\App;

use app\platform\http\PlatformRequest;
use app\platform\http\middleware\PlatformInstanceToolMiddleware;
use app\platform\services\developer\DeveloperCacheCatalog;
use app\platform\services\PlatformOperatorSessionService;
use app\platform\validate\PlatformLoginValidate;
use PeanutAdmin\Kernel\Auth\PlatformRefreshCookie;
use app\common\http\SessionRefreshCookie;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformMenuNavigation;

final class SessionController extends BasePlatformController
{
    public function __construct(App $app, protected readonly PlatformOperatorSessionService $sessions)
    {
        parent::__construct($app);
    }
    public function login()
    {
        $params = $this->request->post();
        $this->validate($params, PlatformLoginValidate::class);
        $oldCookieNames = SessionRefreshCookie::observedNames($this->request, PlatformRefreshCookie::NAME);
        $authentication = $this->sessions->login(
            trim((string) $params['email']),
            (string) $params['password'],
            $this->request->ip(),
            $this->request->header('User-Agent'),
            $this->requestId(),
        );

        return SessionRefreshCookie::apply($this->data($authentication->responseData()), [
            ...SessionRefreshCookie::clear($oldCookieNames),
            SessionRefreshCookie::name(PlatformRefreshCookie::NAME, $authentication->tokens->access->expose()) => $authentication->tokens->refresh->expose(),
        ], $authentication->tokens->refreshExpiresAt);
    }

    public function refresh()
    {
        $token = PlatformRequest::refreshToken($this->request);
        $accessToken = PlatformRequest::bearerToken($this->request);
        $authentication = $this->sessions->refresh(
            $token,
            $this->request->ip(),
            $this->request->header('User-Agent'),
            $this->requestId(),
        );

        return SessionRefreshCookie::apply($this->data($authentication->responseData()), [
            SessionRefreshCookie::name(PlatformRefreshCookie::NAME, $accessToken) => null,
            SessionRefreshCookie::name(PlatformRefreshCookie::NAME, $authentication->tokens->access->expose()) => $authentication->tokens->refresh->expose(),
        ], $authentication->tokens->refreshExpiresAt);
    }

    public function logout()
    {
        $token = PlatformRequest::bearerToken($this->request);
        if ($token !== '') {
            $this->sessions->logout($token);
        }

        return SessionRefreshCookie::apply($this->success('success'), $token === '' ? [] : [
            SessionRefreshCookie::name(PlatformRefreshCookie::NAME, $token) => null,
        ]);
    }

    public function info()
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        $menus = app(PlatformMenuNavigation::class);
        $permissions = $this->sessions->permissionKeys($this->platformContext);
        $apiAccess = $this->sessions->apiAccess(
            $this->platformContext,
            $permissions,
            app(\PeanutAdmin\Kernel\Module\ModuleAvailability::class),
            app(\PeanutAdmin\Modules\Identity\Policy\DemoAccountPolicy::class)->platformMutationLocked($this->platformContext->core->accountId),
        );
        if (!$this->app->bound(\PeanutAdmin\Modules\Ops\Contract\InstanceSafetyQueries::class)) {
            $apiAccess = array_values(array_filter($apiAccess, static fn(array $api): bool =>
                !str_starts_with($api['path'], '/platformapi/v1/platform-ops/')
                && !preg_match('#^/platformapi/v1/platform-module-lifecycle/(?:official-install|official-update|install|update|uninstall|task)(?:/|$)#D', $api['path'])
            ));
        }
        if (PlatformInstanceToolMiddleware::mutationsDisabled()) {
            $apiAccess = array_values(array_filter($apiAccess, static fn(array $api): bool =>
                $api['method'] === 'GET' || !str_starts_with($api['path'], '/platformapi/v1/platform-module-lifecycle/')
            ));
        }
        $readable = array_column(array_filter($apiAccess, static fn(array $api): bool => $api['method'] === 'GET'), 'path');
        $authorizationSource = $this->sessions->authorizationSource();
        $navigation = [
            '/platform/#/tenants' => ['/platformapi/v1/platform-tenant/lists'],
            '/platform/#/operators' => ['/platformapi/v1/platform-control-plane-query/operators'],
            '/platform/#/roles' => ['/platformapi/v1/platform-control-plane-query/roles'],
            '/platform/#/permission-bundles' => ['/platformapi/v1/permission-api/bundles'],
            '/platform/#/permission-apis' => ['/platformapi/v1/permission-api/apis'],
            '/platform/#/permission-menus' => ['/platformapi/v1/platform-menu-api-binding/tree'],
            '/platform/#/tenant-menus' => ['/platformapi/v1/platform-menu-api-binding/tenant-tree'],
            '/platform/#/storage-accounts' => ['/platformapi/v1/file/platform-storage/accounts', '/platformapi/v1/file/platform-storage/snapshot'],
            '/platform/#/storage-spaces' => ['/platformapi/v1/file/platform-storage/spaces', '/platformapi/v1/file/platform-storage/snapshot'],
            '/platform/#/storage-routes' => ['/platformapi/v1/file/platform-storage/routes', '/platformapi/v1/file/platform-storage/snapshot'],
            '/platform/#/ops' => ['/platformapi/v1/platform-ops/status'],
            '/platform/#/maintenance' => ['/platformapi/v1/platform-ops/maintenance'],
            '/platform/#/backups' => ['/platformapi/v1/platform-ops/backups'],
            '/platform/#/upgrades' => ['/platformapi/v1/platform-ops/upgrade-readiness', '/platformapi/v1/platform-ops/upgrades'],
            '/platform/#/diagnostics' => ['/platformapi/v1/platform-ops/logs', '/platformapi/v1/platform-ops/diagnostics'],
            '/platform/#/providers' => ['/platformapi/v1/platform-ops/providers'],
            '/platform/#/audit' => ['/platformapi/v1/platform-control-plane-query/audit'],
        ];
        if ($authorizationSource === 'direct') {
            unset($navigation['/platform/#/permission-bundles']);
        }
        $navigation['/platform/#/role-permissions'] = ['/platformapi/v1/platform-role-authorization/rows'];
        if (DeveloperCacheCatalog::available($this->app)) {
            $navigation['/platform/#/developer/cache'] = ['/platformapi/v1/platform-developer-center/catalog'];
        }

        $operator = app(\PeanutAdmin\Modules\Identity\Platform\Application\PlatformWorkspaceQueryService::class)
            ->operator($this->platformContext->core->operatorId);
        $accountEmail = (int) $operator['account_id'] === $this->platformContext->core->accountId
            ? $operator['email']
            : null;

        return $this->data([
            'audience' => 'platform',
            'account_id' => (string) $this->platformContext->core->accountId,
            'account_email' => $accountEmail,
            'platform_operator_id' => (string) $this->platformContext->core->operatorId,
            'authorization_source' => $authorizationSource,
            'permissions' => $permissions,
            'api_access' => $apiAccess,
            'navigation' => array_keys(array_filter($navigation, static fn(array $apis): bool => array_intersect($apis, $readable) !== [])),
            'navigation_links' => $menus->linksFor($this->platformContext->core),
            'menu_presentation' => $menus->presentation(),
        ]);
    }
}
