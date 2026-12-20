<?php
declare(strict_types=1);

use app\common\services\installation\InstallationConfigurationHost;
use app\common\services\installation\SharedPath;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$site = realpath(sys_get_temp_dir()) . '/shared-install-' . bin2hex(random_bytes(6));
$root = $site . '/releases/v1/server';
mkdir($root . '/config', 0700, true);
mkdir($site . '/shared/config', 0700, true);
try {
    foreach (['runtime', 'storage', 'private'] as $name) {
        mkdir($site . '/shared/' . $name);
        symlink('../../../shared/' . $name, $root . '/' . $name);
    }
    symlink('../../../shared/.env', $root . '/.env');
    symlink('../../../../shared/config/peanut.local.php', $root . '/config/peanut.local.php');
    $host = new InstallationConfigurationHost($root, static fn() => [
        'application' => ['slug' => 'fixture-app', 'edition' => 'standalone', 'version' => '1.0.0', 'name' => 'Fixture','package_identity'=>'fixture-app/application'],
        'versions' => ['release_sequence_version' => '1.0.0','scaffold_template'=>'5.1.48','source_product_version'=>'5.1.48'],
    ]);
    if ($host->status()['state'] !== 'unconfigured') throw new RuntimeException('fresh');
    $host->configureForOwner(str_repeat('a',64), ['app_env'=>'production','database_name'=>'fixture_app']);
    if (!is_link($root . '/.env') || !is_file($site . '/shared/.env') || !$host->status()['configured']) throw new RuntimeException('publish');
    unlink($root . '/.env');
    symlink('/tmp/outside', $root . '/.env');
    try {
        SharedPath::resolve($root, '.env');
        throw new RuntimeException('escape');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'INSTALL_SHARED_PATH_INVALID') throw $e;
    }
    echo "Shared installation passed\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isLink() || !$item->isDir() ? unlink($item->getPathname()) : rmdir($item->getPathname());
    }
    rmdir($site);
}
