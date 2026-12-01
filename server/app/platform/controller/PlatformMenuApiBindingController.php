<?php

declare(strict_types=1);

namespace app\platform\controller;

use app\common\http\input\MenuApiBindingInput;
use app\common\services\authorization\GeneratedApiCatalog;
use app\platform\services\PlatformApiAuthorization;
use app\platform\services\PlatformOperatorSessionService;
use PeanutAdmin\Kernel\Module\ModuleAvailability;
use app\platform\query\PlatformRoleNodeSource;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Modules\Identity\Audit\AuditService;
use PeanutAdmin\Modules\Identity\Menu\MenuAdministrationService;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformMenuNavigation;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore;
use PeanutAdmin\Modules\Identity\Menu\MenuApiBindingService;
use think\App;
use think\facade\Db;
use think\response\Json;

final class PlatformMenuApiBindingController extends BasePlatformController
{
    public function __construct(
        App $app,
        private readonly MenuAdministrationService $menus,
    ) {
        parent::__construct($app);
    }

    public function tree(): Json
    {
        $query = $this->request->get();
        if ($query !== [] && $query !== ['include_role_links' => '1']) {
            throw AdminAccessException::invalid('MENU_API_BINDING_INVALID', 'Unexpected menu tree parameters.');
        }
        $nodes = array_values(array_filter(
            $this->menus->platformRecords(),
            static fn(array $row): bool => $query === [] || (int) $row['is_disable'] === 0,
        ));
        $roleLinks = [];
        if ($query !== []) {
            if ($this->platformContext === null) {
                throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
            }
            app(PlatformApiAuthorization::class)->assertAllowed($this->platformContext->core, 'platform.permission.api.read');
            $roleLinks = app(PlatformMenuNavigation::class)->roleLinkApis($nodes);
        }
        $nodes = array_map(fn(array $row): array => [
            'menu_key' => (string) $row['key'],
            'parent_key' => $row['parent_key'] === null ? null : (string) $row['parent_key'],
            'type' => (string) $row['type'],
            'name' => (string) $row['name'],
        ] + (isset($roleLinks[$row['key']]) ? ['role_link_api_ids' => $roleLinks[$row['key']]] : [])
          + ($query === [] ? ['navigation_config' => $this->menus->navigationConfiguration($row)] : []), $nodes);

        return $this->data(linear_to_tree($nodes, 'children', 'menu_key', 'parent_key'));
    }

    public function saveNavigation(): Json
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        return $this->data($this->menus->saveNavigation(
            $this->platformContext->core, $this->request->put(), app(AuditService::class), 'platform',
        ));
    }

    public function tenantTree(): Json
    {
        $query = $this->request->get();
        $tenantId = $query['tenant_id'] ?? null;
        if ($query !== []) {
            if (array_keys($query) !== ['tenant_id'] || !is_string($tenantId)
                || !ctype_digit($tenantId) || (int) $tenantId < 1 || (string) (int) $tenantId !== $tenantId) {
                throw AdminAccessException::invalid('TENANT_MENU_PREVIEW_INVALID', '请选择有效的租户。');
            }
            $context = $this->platformContext
                ?? throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
            $sessions = app(PlatformOperatorSessionService::class);
            $tenantRead = ['method' => 'GET', 'path' => '/platformapi/v1/platform-tenant/lists'];
            $apiAccess = $sessions->apiAccess(
                $context,
                $sessions->permissionKeys($context),
                app(ModuleAvailability::class),
                mutationLocked: false,
            );
            if (!in_array($tenantRead, $apiAccess, true)) {
                throw new AdminAccessException('TENANT_MENU_PREVIEW_FORBIDDEN', 403, '查看租户预览需要租户列表权限。');
            }
            if (Db::name('tenant')->where('id', (int) $tenantId)->where('status', 'active')->value('id') === null) {
                throw AdminAccessException::notFound();
            }
        }

        $rows = $this->menus->tenantRecords($tenantId === null ? null : (int) $tenantId);
        $nodes = array_map(fn(array $row): array => [
            'menu_key' => $row['key'], 'parent_key' => $row['parent_key'],
            'type' => $row['type'], 'name' => $row['name'],
            'navigation_config' => $this->menus->navigationConfiguration($row),
        ], $rows);
        return $this->data(linear_to_tree($nodes, 'children', 'menu_key', 'parent_key'));
    }

    public function saveTenantNavigation(): Json
    {
        $context = $this->platformContext
            ?? throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        return $this->data($this->menus->saveNavigation(
            $context->core, $this->request->put(), app(AuditService::class), 'tenant',
        ));
    }

    public function tenantDetail(): Json
    {
        $bindings = $this->bindings();
        $snapshot = $bindings->tenantDefaults(MenuApiBindingInput::detail($this->request->get()));
        return $this->data($snapshot + [
            'apis' => GeneratedApiCatalog::withDisplayMetadata($bindings->describe('tenant', $snapshot['api_ids']), 'tenant'),
        ]);
    }

    public function replaceTenantDefaults(): Json
    {
        $context = $this->platformContext
            ?? throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        return $this->data($this->bindings()->replaceTenantDefaults(
            $context->core,
            ...MenuApiBindingInput::replace($this->request->put()),
        ) + ['writable' => true]);
    }

    public function tenantCatalog(): Json
    {
        $page = $this->bindings()->tenantDefaultsCatalog(...MenuApiBindingInput::catalog($this->request->get()));
        $page['items'] = GeneratedApiCatalog::withDisplayMetadata($page['items'], 'tenant');
        return $this->data($page);
    }

    public function detail(): Json
    {
        $bindings = $this->bindings();
        $snapshot = $bindings->platform(MenuApiBindingInput::detail($this->request->get()));
        $staged = app(PlatformRoleDirectGrantStore::class)->source() !== 'direct';
        if ($snapshot['origin'] === 'unset') {
            $nodes = array_column(app(PlatformRoleNodeSource::class)->currentNodes(), null, 'key');
            $snapshot['api_ids'] = $nodes[$snapshot['menu_key']]['api_ids'] ?? [];
        }
        return $this->data($snapshot + [
            'writable' => true,
            'staged' => $staged,
            'apis' => GeneratedApiCatalog::withDisplayMetadata($bindings->describe('platform', $snapshot['api_ids']), 'platform'),
        ]);
    }

    public function catalog(): Json
    {
        $page = $this->bindings()->platformCatalog(
            ...MenuApiBindingInput::catalog($this->request->get()),
        );
        $page['items'] = GeneratedApiCatalog::withDisplayMetadata($page['items'], 'platform');
        return $this->data($page);
    }

    public function replace(): Json
    {
        if ($this->platformContext === null) {
            throw \app\common\http\ApiProblem::fromEnvelope('Platform authentication is required.', null, 40100);
        }
        return $this->data($this->bindings()->replacePlatform(
            $this->platformContext->core,
            ...MenuApiBindingInput::replace($this->request->put()),
        ) + ['writable' => true]);
    }

    private function bindings(): MenuApiBindingService
    {
        if (!class_exists(MenuApiBindingService::class)
            || !class_exists(PlatformRoleDirectGrantStore::class)
            || !app(PlatformRoleDirectGrantStore::class)->menuBindingReady()) {
            throw new AdminAccessException('MENU_API_BINDINGS_NOT_READY', 503, '完成菜单 API 迁移后才可查看直接绑定。');
        }
        return app(MenuApiBindingService::class);
    }
}
