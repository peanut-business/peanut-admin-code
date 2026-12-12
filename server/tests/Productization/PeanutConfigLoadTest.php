<?php

declare(strict_types=1);

use app\common\PeanutConfig;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/app/common/PeanutConfig.php';

$cwd = getcwd();
$root = sys_get_temp_dir() . '/peanut config ' . bin2hex(random_bytes(6));
mkdir($root, 0700);
mkdir($root . '/config', 0700);
try {
    chdir($root);
    file_put_contents('config/peanut.php', '<?php return ["demo" => ["preset" => "workbench"]];');
    file_put_contents('config/peanut.local.php', '<?php return ["demo" => ["preset" => "none"]];');
    file_put_contents('peanut.php', '<?php return ["other" => true];');
    foreach (['', './config/', $root . '/config/'] as $prefix) {
        $config = new PeanutConfig($root . '/config/');
        $suffix = $prefix === '' ? '' : '.php';
        $config->load($prefix . 'peanut' . $suffix, 'Peanut');
        $config->load($prefix . 'peanut.local' . $suffix, 'peanut.local');
        if ($config->get('peanut.demo.preset') !== 'none' || array_key_exists('peanut.local', $config->get())) {
            throw new RuntimeException('Peanut config overlay failed: ' . $prefix);
        }
        $config->load('./peanut.php', 'external');
        if ($config->get('external.other') !== true) {
            throw new RuntimeException('Unrelated configuration was intercepted');
        }
    }
    echo "Peanut config paths passed\n";
} finally {
    chdir($cwd);
    foreach (['config/peanut.php', 'config/peanut.local.php', 'peanut.php'] as $file) {
        if (is_file($root . '/' . $file)) {
            unlink($root . '/' . $file);
        }
    }
    rmdir($root . '/config');
    rmdir($root);
}
