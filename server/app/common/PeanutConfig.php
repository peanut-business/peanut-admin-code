<?php

declare(strict_types=1);

namespace app\common;

use RuntimeException;
use think\Config;

/** Load the application's overrides once, under the same group as the host defaults. */
final class PeanutConfig extends Config
{
    public function load(string $file, string $name = ''): array
    {
        if ($file === $this->path . 'peanut.local.php') {
            return $this->config;
        }
        if ($file === $this->path . 'peanut.php' && $name === 'peanut') {
            return $this->set($this->peanut(), 'peanut');
        }
        return parent::load($file, $name);
    }

    public function set(array $config, ?string $name = null): array
    {
        // ThinkPHP restores runtime/config.php in one call. Request trust cannot be cached.
        if ($name === null && isset($config['peanut'], $config['app']) && is_file($this->path . 'peanut.php')) {
            unset($config['peanut.local']);
            $config['peanut'] = $this->peanut();
        }
        return parent::set($config, $name);
    }

    private function peanut(): array
    {
        $defaults = require $this->path . 'peanut.php';
        $path = $this->path . 'peanut.local.php';
        if (!is_file($path)) {
            return $defaults;
        }
        $local = require $path;
        if (!is_array($local)) {
            throw new RuntimeException('peanut.local.php must return an array');
        }
        foreach ($local as $key => $value) {
            if (!in_array($key, ['password', 'bindings', 'services', 'overrides', 'settings', 'demo', 'module_author_generator'], true)
                || !is_array($value)) {
                throw new RuntimeException('Invalid peanut.local.php group: ' . $key);
            }
            if ($key === 'demo') {
                if (array_diff_key($value, ['preset' => true]) !== []
                    || (array_key_exists('preset', $value) && !in_array($value['preset'], ['none', 'workbench'], true))) {
                    throw new RuntimeException('Invalid peanut.local.php demo.preset');
                }
            }
            if ($key === 'services' && !array_is_list($value)) {
                throw new RuntimeException('Invalid peanut.local.php services');
            }
            if (in_array($key, ['password', 'module_author_generator'], true)) {
                foreach ($value as $field => $item) {
                    if (!array_key_exists($field, $defaults[$key])
                        || ($defaults[$key][$field] === null ? $item !== null && !is_int($item)
                            : gettype($defaults[$key][$field]) !== gettype($item))) {
                        throw new RuntimeException("Invalid peanut.local.php {$key}.{$field}");
                    }
                }
            }
            $defaults[$key] = $key === 'services' ? $value : self::mergeMap($defaults[$key], $value);
        }
        return $defaults;
    }

    private static function mergeMap(array $defaults, array $changes): array
    {
        foreach ($changes as $key => $value) {
            if (is_array($value) && is_array($defaults[$key] ?? null) && !array_is_list($defaults[$key])) {
                $value = self::mergeMap($defaults[$key], $value);
            }
            $defaults[$key] = $value;
        }
        return $defaults;
    }
}
