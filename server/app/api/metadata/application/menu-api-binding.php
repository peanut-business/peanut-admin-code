<?php

declare(strict_types=1);

$m = require __DIR__ . '/common.php';
$ref = $m['ref'];
$error = $m['error'];
$query = $m['query'];
$success = $m['success'];
$jsonBody = $m['jsonBody'];
$operation = $m['operation'];

$menuKey = ['type' => 'string', 'minLength' => 1, 'maxLength' => 160];
$digest = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
$revision = ['type' => 'string', 'pattern' => '^(unset:0|(?:default|platform|tenant):[1-9][0-9]*)$'];
$apiIds = ['type' => 'array', 'maxItems' => 2000, 'uniqueItems' => true, 'items' => $digest];
$schemas = [
    'MenuApiBinding' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['menu_key', 'api_ids', 'revision', 'origin'],
        'properties' => [
            'menu_key' => $menuKey, 'api_ids' => $apiIds, 'revision' => $revision,
            'origin' => ['type' => 'string', 'enum' => ['unset', 'default', 'platform']],
            'writable' => ['type' => 'boolean'],
            'staged' => ['type' => 'boolean'],
            'apis' => ['type' => 'array', 'items' => $ref('MenuApiChoice')],
        ],
    ],
    'MenuApiBindingWrite' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['menu_key', 'api_ids', 'expected_revision', 'change_reason'],
        'properties' => [
            'menu_key' => $menuKey, 'api_ids' => $apiIds, 'expected_revision' => $revision,
            'change_reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
        ],
    ],
    'PlatformNavigationMenuConfig' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['menu_key', 'parent_key', 'type', 'name', 'icon', 'source', 'module_key', 'navigation_mode', 'route_path', 'sort_order', 'is_show', 'is_disable', 'revision'],
        'properties' => [
            'menu_key' => $menuKey, 'parent_key' => $menuKey + ['nullable' => true],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
            'icon' => ['type' => 'string'],
            'source' => ['type' => 'string', 'enum' => ['system', 'module', 'custom']],
            'module_key' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => ['group', 'page', 'action', 'operation', 'link']],
            'navigation_mode' => ['type' => 'string', 'enum' => ['route', 'internal', 'external', 'external-new-window', 'iframe']],
            'route_path' => ['type' => 'string', 'maxLength' => 255],
            'sort_order' => ['type' => 'integer', 'minimum' => -2147483648, 'maximum' => 2147483647],
            'is_show' => ['type' => 'boolean'],
            'is_disable' => ['type' => 'boolean'],
            'revision' => $digest,
        ],
    ],
    'PlatformNavigationMenuWrite' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['menu_key', 'parent_key', 'type', 'name', 'navigation_mode', 'route_path', 'sort_order', 'is_show', 'is_disable', 'expected_revision', 'change_reason'],
        'properties' => [
            'menu_key' => $menuKey + ['nullable' => true], 'parent_key' => $menuKey + ['nullable' => true],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
            'type' => ['type' => 'string', 'enum' => ['group', 'page', 'action', 'operation', 'link']],
            'navigation_mode' => ['type' => 'string', 'enum' => ['route', 'internal', 'external', 'external-new-window', 'iframe']],
            'route_path' => ['type' => 'string', 'maxLength' => 255],
            'sort_order' => ['type' => 'integer', 'minimum' => -2147483648, 'maximum' => 2147483647],
            'is_show' => ['type' => 'boolean'],
            'is_disable' => ['type' => 'boolean'],
            'icon' => ['type' => 'string', 'maxLength' => 64, 'pattern' => '^[a-zA-Z0-9_-]*$'],
            'expected_revision' => $digest + ['nullable' => true],
            'change_reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
        ],
    ],
    'PlatformMenuApiNode' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['menu_key', 'parent_key', 'type', 'name'],
        'properties' => [
            'menu_key' => $menuKey, 'parent_key' => $menuKey + ['nullable' => true],
            'type' => ['type' => 'string', 'enum' => ['group', 'page', 'action', 'operation', 'link']],
            'name' => ['type' => 'string'],
            'children' => ['type' => 'array', 'items' => $ref('PlatformMenuApiNode')],
            'navigation_config' => $ref('PlatformNavigationMenuConfig'),
            'role_link_api_ids' => $apiIds + ['description' => 'Registered link API selections, present on eligible Platform links only when requested by an API catalog reader.'],
        ],
    ],
    'MenuApiChoice' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['id', 'method', 'path'],
        'properties' => [
            'id' => $digest, 'method' => ['type' => 'string'], 'path' => ['type' => 'string'],
            'module_key' => ['type' => 'string'],
            'controller' => ['type' => 'string', 'nullable' => true],
            'action' => ['type' => 'string', 'nullable' => true],
            'summary' => ['type' => 'string', 'nullable' => true],
            'description' => ['type' => 'string', 'nullable' => true],
        ],
    ],
    'MenuApiChoices' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['items', 'total'],
        'properties' => [
            'items' => ['type' => 'array', 'items' => $ref('MenuApiChoice')],
            'total' => ['type' => 'integer', 'minimum' => 0],
        ],
    ],
];
$menuParam = [$query('menu_key', $menuKey, true)];
$catalogParams = [
    ...$menuParam, $query('search', ['type' => 'string', 'maxLength' => 120]),
    $query('page_no', ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000]),
    $query('page_size', ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]),
];
$errors = ['401' => $error, '403' => $error, '404' => $error, '422' => $error, '503' => $error];
$binding = ['200' => $success($ref('MenuApiBinding'))] + $errors;
$catalog = ['200' => $success($ref('MenuApiChoices'))] + $errors;
$replace = $binding + ['409' => $error, '412' => $error, '428' => $error];

return ['paths' => [
    '/platformapi/v1/platform-menu-api-binding/tenant-tree' => [
        'get' => $operation(
            'getPlatformTenantMenuTree', 'PlatformMenus',
            ['200' => $success(['type' => 'array', 'items' => $ref('PlatformMenuApiNode')])] + $errors,
            [$query('tenant_id', ['type' => 'string', 'pattern' => '^[1-9][0-9]*$'])],
            description: '查看租户后台的默认菜单，或预览指定租户的菜单配置。',
        ),
    ],
    '/platformapi/v1/platform-menu-api-binding/save-tenant-navigation' => [
        'put' => $operation(
            'savePlatformTenantNavigationMenu', 'PlatformMenus',
            ['200' => $success($ref('PlatformNavigationMenuConfig')), '412' => $error] + $errors,
            requestBody: $jsonBody($ref('PlatformNavigationMenuWrite')),
            description: '保存租户后台的实例默认菜单展示配置。',
        ),
    ],
    '/platformapi/v1/platform-menu-api-binding/tenant-detail' => [
        'get' => $operation('getPlatformTenantMenuApiBinding', 'PlatformMenus', $binding, $menuParam,
            description: '查看租户后台指定菜单的实例默认 API 绑定。'),
    ],
    '/platformapi/v1/platform-menu-api-binding/replace-tenant-defaults' => [
        'put' => $operation('replacePlatformTenantMenuApiBinding', 'PlatformMenus', $replace, requestBody: $jsonBody($ref('MenuApiBindingWrite')),
            description: '替换租户后台指定菜单的实例默认 API 绑定。'),
    ],
    '/platformapi/v1/platform-menu-api-binding/tenant-catalog' => [
        'get' => $operation('getPlatformTenantMenuApiChoices', 'PlatformMenus', $catalog, $catalogParams,
            description: '查询可绑定到租户后台默认菜单的租户 API。'),
    ],
    '/platformapi/v1/platform-menu-api-binding/tree' => [
        'get' => $operation(
            'getPlatformMenuApiTree', 'PlatformMenus',
            ['200' => $success(['type' => 'array', 'items' => $ref('PlatformMenuApiNode')])] + $errors,
            [$query('include_role_links', ['type' => 'string', 'enum' => ['1']])],
            description: '读取平台后台的菜单、按钮和操作目录。',
        ),
    ],
    '/platformapi/v1/platform-menu-api-binding/save-navigation' => [
        'put' => $operation(
            'savePlatformNavigationMenu', 'PlatformMenus',
            ['200' => $success($ref('PlatformNavigationMenuConfig')), '412' => $error] + $errors,
            requestBody: $jsonBody($ref('PlatformNavigationMenuWrite')),
            description: '保存平台后台菜单的展示配置，或创建平台链接。',
        ),
    ],
    '/platformapi/v1/platform-menu-api-binding/detail' => [
        'get' => $operation('getPlatformMenuApiBinding', 'PlatformMenus', $binding, $menuParam,
            description: '查看平台后台指定菜单的 API 绑定。'),
    ],
    '/platformapi/v1/platform-menu-api-binding/replace' => [
        'put' => $operation('replacePlatformMenuApiBinding', 'PlatformMenus', $replace, requestBody: $jsonBody($ref('MenuApiBindingWrite')),
            description: '替换平台后台指定菜单的 API 绑定。'),
    ],
    '/platformapi/v1/platform-menu-api-binding/catalog' => [
        'get' => $operation('getPlatformMenuApiChoices', 'PlatformMenus', $catalog, $catalogParams,
            description: '查询可为指定平台菜单绑定的平台 API。'),
    ],
], 'components' => ['schemas' => $schemas]];
