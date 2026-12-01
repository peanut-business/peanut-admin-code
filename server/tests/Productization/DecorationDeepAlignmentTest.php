<?php

declare(strict_types=1);

function expectDecorationAlignment(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 3);
$sources = [
    'mobile-home' => (string) file_get_contents($root . '/uniapp/src/pages/index/index.vue'),
    'mobile-runtime' => (string) file_get_contents($root . '/uniapp/src/utils/decoration.ts'),
    'pc-runtime' => (string) file_get_contents($root . '/pc/pages/index.vue'),
    'mobile-editor' => (string) file_get_contents($root . '/web/src/views/decoration/mobile/index.vue'),
    'tabbar-editor' => (string) file_get_contents($root . '/web/src/views/decoration/tabbar/index.vue'),
    'pc-editor' => (string) file_get_contents($root . '/web/src/views/decoration/pc/index.vue'),
    'article-options' => (string) file_get_contents($root . '/web/src/views/decoration/article-options.ts'),
    'schema' => (string) file_get_contents($root . '/server/app/common/services/decoration/DecorationSchemaService.php'),
];

$matrix = [
    ['mobile-home', "hasModuleSlot('home')", '移动首页必须使用已选模块贡献'],
    ['mobile-home', 'resolveBrandName', '无模块贡献时移动首页必须显示品牌'],
    ['pc-runtime', '<ModuleSlot name="home"', 'PC 首页必须使用已选模块贡献'],
    ['mobile-runtime', 'isDecorationComponentEnabled', '组件 enabled 未形成共享消费规则'],
    ['mobile-runtime', 'setNavigationBarTitle', 'page-meta title 未消费'],
    ['article-options', 'await getDecorationArticleOptions()', '共用文章选项未调用文章选项 API'],
    ['tabbar-editor', 'v-for="article in articleOptions"', 'Tabbar 编辑器未渲染文章选项'],
    ['pc-editor', 'v-for="article in articleOptions"', 'PC 编辑器未渲染文章选项'],
    ['pc-editor', 'query.web_url', 'PC 编辑器未提供小程序浏览器回退 URL'],
    ['schema', 'PC 小程序链接必须提供 http/https 回退网址', 'PC Schema 未约束小程序浏览器回退'],
    ['schema', 'validatePcStyles', 'PC Schema 未启用样式白名单'],
];

foreach ($matrix as [$source, $needle, $message]) {
    expectDecorationAlignment(str_contains($sources[$source], $needle), $message);
}

foreach (['mobile-editor', 'tabbar-editor', 'pc-editor'] as $editor) {
    expectDecorationAlignment(
        str_contains($sources[$editor], "from '../article-options'")
        && str_contains($sources[$editor], 'useDecorationArticleOptions()')
        && str_contains($sources[$editor], 'loadArticleOptions()'),
        "{$editor} 未通过共用逻辑加载文章选项",
    );
}

expectDecorationAlignment(
    substr_count($sources['mobile-editor'], ':article-options="articleOptions"') === 2,
    '移动编辑器的两个条目编辑面未同时接入文章选项',
);
expectDecorationAlignment(
    str_contains($sources['schema'], "['position', 'left', 'top', 'width', 'height']"),
    'PC 样式白名单字段不精确',
);

echo "DEEP-DECORATION-ALIGNMENT-001 passed\n";
