<?php

declare(strict_types=1);

namespace app\common\services\installation;

use RuntimeException;

/** Resolve even the dangling initial .env before atomic publication. */
final class SharedPath
{
    public static function resolve(string $root, string $name): string
    {
        $root = rtrim($root, '/');
        $path = $root . '/' . $name;
        if (!is_link($path)) {
            return $path;
        }
        $release = basename($root) === 'server' ? dirname($root) : $root;
        $shared = dirname($release, 2) . '/shared';
        $target = $shared . '/' . $name;
        $relative = str_repeat('../', ($release === $root ? 2 : 3) + substr_count($name, '/')) . 'shared/' . $name;
        if (!in_array($name, ['.env', 'config/peanut.local.php', 'private', 'runtime', 'storage'], true)
            || basename(dirname($release)) !== 'releases' || realpath($root) !== $root
            || realpath(dirname($path)) !== dirname($path) || realpath(dirname($target)) !== dirname($target)
            || readlink($path) !== $relative || is_link($target)
            || (in_array($name, ['private', 'runtime', 'storage'], true) ? !is_dir($target)
                : (file_exists($target) && (!is_file($target) || stat($target)['nlink'] !== 1)))) {
            throw new RuntimeException('INSTALL_SHARED_PATH_INVALID');
        }
        return $target;
    }
}
