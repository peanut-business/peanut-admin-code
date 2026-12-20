<?php
declare(strict_types=1);

try {
    require dirname(__DIR__) . '/vendor/autoload.php';
    $app = new think\App();
    $app->initialize();
    $app->make(\PeanutAdmin\Kernel\Module\CompiledModuleRegistry::class);
    \think\facade\Db::query('SELECT 1');
    header('Content-Type: application/json');
    echo file_get_contents(dirname(__DIR__, 2) . '/production.json');
} catch (Throwable $error) {
    http_response_code(503);
}
