<?php
declare(strict_types=1);

use app\common\services\installation\InstallationConfigurationHost;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/server/vendor/autoload.php';
$host = new InstallationConfigurationHost(__DIR__ . '/server');
$input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$host->configureForOwner(bin2hex(random_bytes(32)), ['app_env' => 'production', 'database_source' => 'existing'] + $input);
