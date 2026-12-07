<?php

declare(strict_types=1);

require_once ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server') . '/route/registry_source.php';

function expectLegacyDecorationConvergence(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$serverRoot = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3)) . '/server');
$repositoryRoot = dirname($serverRoot);

$decorationEnum = (string) file_get_contents(
    $serverRoot . '/app/common/enum/decoration/DecorationEnum.php',
);
$decorationSchema = (string) file_get_contents(
    $serverRoot . '/app/common/services/decoration/DecorationSchemaService.php',
);
expectLegacyDecorationConvergence(
    str_contains($decorationEnum, 'public const MOBILE_CUSTOMER_SERVICE = 3')
        && str_contains($decorationEnum, 'self::MOBILE_CUSTOMER_SERVICE'),
    'customer-service type=3 is not part of the authoritative mobile Runtime',
);
expectLegacyDecorationConvergence(
    str_contains($decorationSchema, "DecorationEnum::MOBILE_CUSTOMER_SERVICE => ['customer-service']"),
    'customer-service type=3 does not own the customer-service component',
);
foreach (['title', 'time', 'mobile', 'qrcode', 'remark'] as $field) {
    expectLegacyDecorationConvergence(
        str_contains($decorationSchema, "'{$field}'"),
        'customer-service schema is missing contracted field: ' . $field,
    );
}
expectLegacyDecorationConvergence(
    str_contains($decorationSchema, 'resourcesForStorage')
        && str_contains($decorationSchema, "'qrcode'"),
    'customer-service QR is not normalized by the Decoration resource boundary',
);

$retiredRoutes = [
    'setting/customer-service/config', 'setting/customer-service/save',
    'setting/decorate/config', 'setting/decorate/save',
    'decoration/mobile/page/lists', 'decoration/mobile/page/detail', 'decoration/mobile/page/save',
];
$routes = [];
foreach (peanut_route_endpoint_inventory($serverRoot)['endpoints'] as $endpoint) {
    foreach ($retiredRoutes as $retiredRoute) {
        expectLegacyDecorationConvergence(
            !str_ends_with($endpoint['path'], '/' . $retiredRoute),
            'retired API remains routable: ' . $endpoint['path'],
        );
    }
    $routes[$endpoint['method'] . ' ' . $endpoint['path']] = $endpoint['permission'];
}
foreach ([
    'GET /adminapi/v1/decoration/decoration-page/mobile-lists' => 'peanut.settings.read',
    'GET /adminapi/v1/decoration/decoration-page/mobile-detail' => 'peanut.settings.read',
    'POST /adminapi/v1/decoration/decoration-page/mobile-save' => 'peanut.settings.manage',
] as $route => $permission) {
    expectLegacyDecorationConvergence(
        ($routes[$route] ?? null) === $permission,
        'authoritative decoration route is missing or has an incorrect permission: ' . $route,
    );
}

foreach ([
    'app/adminapi/controller/setting/CustomerServiceController.php',
    'app/adminapi/application/setting/CustomerServiceLogic.php',
    'app/adminapi/controller/setting/DecorateController.php',
    'app/adminapi/application/setting/DecorateLogic.php',
] as $retiredPath) {
    expectLegacyDecorationConvergence(!is_file($serverRoot . '/' . $retiredPath), 'retired setting Runtime remains: ' . $retiredPath);
}

$webRoutes = (string) file_get_contents($repositoryRoot . '/web/src/router/routes/modules/app-setting.ts');
foreach (['customer-service', 'decorate'] as $legacyPath) {
    expectLegacyDecorationConvergence(
        preg_match(
            "/path: '{$legacyPath}'[\\s\\S]*?redirect: '\/decoration\/mobile'[\\s\\S]*?hideInMenu: true/",
            $webRoutes,
        ) === 1,
        'legacy Web URL does not explicitly redirect and stay hidden: ' . $legacyPath,
    );
}
expectLegacyDecorationConvergence(
    !str_contains($webRoutes, "@/views/app-setting/customer-service")
        && !str_contains($webRoutes, "@/views/app-setting/decorate"),
    'legacy setting page remains mounted',
);

$menuSource = json_decode(file_get_contents($serverRoot . '/app/modules/peanut/settings/resources/menus.json'), true, 512, JSON_THROW_ON_ERROR);
$menus = array_values(array_filter($menuSource, static fn(array $row): bool => ($row['route_path'] ?? null) === '/decoration/mobile'));
expectLegacyDecorationConvergence(count($menus) === 1 && $menus[0]['required_permission'] === 'peanut.settings.read'
    && $menus[0]['name'] === '移动端装修', 'the mobile editor must have a single permission-bound menu entry');
foreach (['/app-setting/decorate', '/app-setting/customer-service'] as $retiredPath) {
    expectLegacyDecorationConvergence(!in_array($retiredPath, array_column($menuSource, 'route_path'), true), 'legacy settings menu is still offered');
}

$editor = (string) file_get_contents($repositoryRoot . '/web/src/views/decoration/mobile/index.vue');
foreach (['title', 'time', 'mobile', 'qrcode', 'remark'] as $field) {
    expectLegacyDecorationConvergence(
        str_contains($editor, "content(component).{$field}"),
        'authoritative editor does not edit customer-service field: ' . $field,
    );
}
expectLegacyDecorationConvergence(
    str_contains($editor, 'saveMobileDecoration') && str_contains($editor, 'type: activeType.value'),
    'authoritative editor does not save through the typed Decoration Runtime',
);

$h5CustomerPage = (string) file_get_contents(
    $repositoryRoot . '/uniapp/pages/customer_service/customer_service.uvue',
);
$siteApi = (string) file_get_contents($repositoryRoot . '/uniapp/api/site.ts');
expectLegacyDecorationConvergence(
    str_contains($h5CustomerPage, 'await getCustomerService()')
        && str_contains($h5CustomerPage, 'onShow(')
        && str_contains($siteApi, 'data: { type: 3 }')
        && str_contains($siteApi, "item.name === 'customer-service'"),
    'H5 customer page does not refresh from Decoration type=3',
);
foreach (['title' => 'name', 'time' => 'hours', 'mobile' => 'phone', 'qrcode' => 'qrcode', 'remark' => 'remark'] as $field => $property) {
    expectLegacyDecorationConvergence(
        str_contains($h5CustomerPage, "service.{$property}")
            && str_contains($siteApi, "{$property}: text('{$field}')"),
        'H5 refresh does not project customer-service field: ' . $field,
    );
}

echo "LEGACY-DECORATION-RUNTIME-CONVERGENCE-001 passed\n";
