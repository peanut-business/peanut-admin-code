<?php

declare(strict_types=1);

use app\common\contract\AdminPermissionPolicy;
use app\adminapi\infrastructure\AdminApiAccessRegistry;
use app\common\composition\CoreServiceOverrides;
use app\common\policy\permission\RegisteredAdminPermissionPolicy;

$serverRoot = (getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server';
require_once $serverRoot . '/vendor/autoload.php';

function expectPermission(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$policy = new RegisteredAdminPermissionPolicy();
$registered = ['official.article.list', 'admin/edit'];

expectPermission($policy->canAccess(true, 'official.article.list', $registered, []) === true, 'root must pass registered permission');
expectPermission($policy->canAccess(true, 'health/read', $registered, []) === false, 'root must not bypass registration');
expectPermission($policy->canAccess(false, 'health/read', $registered, []) === false, 'unregistered URI must fail');
expectPermission($policy->canAccess(false, 'official.article.list', $registered, []) === false, 'registered unowned URI must fail');
expectPermission(
    $policy->canAccess(false, '/OFFICIAL.ARTICLE.LIST/', $registered, ['OFFICIAL.ARTICLE.LIST']) === true,
    'registered owned URI must normalize and pass',
);
expectPermission($policy->canAccess(false, 'admin/status', ['admin/edit'], ['admin/edit']) === false, 'URI aliases must not enlarge authorization');

$configuredAccess = require $serverRoot . '/config/admin_api_access.php';
$access = new AdminApiAccessRegistry((int) $configuredAccess['version'], $configuredAccess);
expectPermission($access->version() === 1, 'admin exception metadata version must be fixed');
$adminSelf = 'adminapi/v1/auth/admin/self';
$adminList = 'adminapi/v1/auth/admin/lists';
$adminLogin = 'adminapi/v1/auth/login/login';
$platformLogin = 'platformapi/v1/session/login';
expectPermission($access->isAuthenticatedOnly('GET', $adminSelf) && !$access->isPublic('GET', $adminSelf), 'self endpoint must be authenticated-only');
expectPermission(!$access->isAuthenticatedOnly('POST', $adminSelf), 'authenticated metadata must be method-specific');
expectPermission(!$access->isAuthenticatedOnly('GET', $adminList) && !$access->isPublic('GET', $adminList), 'administrator list must not bypass RBAC');
expectPermission($access->isPublic('POST', $adminLogin), 'public login endpoint must be explicit');
expectPermission(!$access->isPublic('GET', $adminLogin), 'public metadata must be method-specific');
expectPermission($access->isPublic('POST', 'adminapi/v1/auth/tenant-session/select'), 'Tenant selection endpoint must be explicit');
expectPermission($access->isPlatformPublic('POST', $platformLogin), 'Platform login must use its own metadata');
expectPermission($access->isPlatformAuthenticatedOnly('GET', 'platformapi/v1/session/info'), 'Platform session info must be authenticated-only');
expectPermission(!$access->isPublic('POST', $platformLogin), 'Platform route must not enter Tenant Admin metadata');

expectPermission(CoreServiceOverrides::ADMIN_PERMISSION_POLICY === 'authorization.permission.service.policy', 'PHP override key must be stable');
expectPermission(CoreServiceOverrides::CONTRACT_VERSION === '2.0.0', 'PHP override version must be stable');
expectPermission(
    CoreServiceOverrides::registry()->bindings() === [AdminPermissionPolicy::class => RegisteredAdminPermissionPolicy::class],
    'empty application override list must bind the registered default policy contract',
);

echo "PB04-AUTH-HOST-001 PHP passed\n";
