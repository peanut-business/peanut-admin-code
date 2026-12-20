<?php
declare(strict_types=1);

use PeanutAdmin\Kernel\Module\CompiledModuleRegistry;
use PeanutAdmin\Modules\Settings\Infrastructure\BrandDefaults;

try {
    $preflight = PHP_SAPI === 'cli';
    $root = $preflight ? getcwd() : dirname(__DIR__);
    require $root . '/vendor/autoload.php';
    $app = new think\App($root);
    $app->initialize();
    if ($preflight && ($app->config->get('peanut.environment') !== 'production' || $app->isDebug())) {
        throw new RuntimeException('Production preflight requires APP_ENV=production and APP_DEBUG=false');
    }
    $app->make(CompiledModuleRegistry::class);
    $brand = json_decode(file_get_contents($root . '/config/brand.json'), true, 64, JSON_THROW_ON_ERROR);
    if (empty($brand['website']) || BrandDefaults::website() !== $brand['website']) {
        throw new RuntimeException('Invalid brand defaults');
    }
    if (!$preflight) {
        \think\facade\Db::query('SELECT 1');
        header('Content-Type: application/json');
        echo file_get_contents(dirname($root) . '/production.json');
    }
} catch (Throwable $error) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Production runtime check failed: ' . $error::class . ' in ' . basename($error->getFile()) . PHP_EOL);
        exit(1);
    }
    http_response_code(503);
}
