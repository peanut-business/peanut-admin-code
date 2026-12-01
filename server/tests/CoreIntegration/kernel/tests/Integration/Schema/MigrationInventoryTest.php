<?php

declare(strict_types=1);

namespace PeanutAdmin\Kernel\Tests\Integration\Schema;

use PHPUnit\Framework\TestCase;
use think\migration\Migrator;

final class MigrationInventoryTest extends TestCase
{
    public function testIdentityOwnerMigrationsUseTheNativeMigrationContract(): void
    {
        $root = ((getenv('PEANUT_TEST_APPLICATION_ROOT') ?: dirname(__DIR__, 7)) . '/server') . '/app/modules/peanut/identity/database/migrations';
        $files = glob($root . '/*.php');

        self::assertIsArray($files);
        $initial = $root . '/20261101010001_initial_identity_schema.php';
        self::assertContains($initial, $files);
        $source = file_get_contents($initial);
        self::assertIsString($source);
        foreach (['pa_plan', 'pa_plan_menu', 'pa_tenant_license', 'pa_tenant_license_renewal'] as $table) {
            self::assertStringContainsString("CREATE TABLE `{$table}`", $source);
        }
        $versions = [];
        foreach ($files as $file) {
            self::assertSame(1, preg_match('/^(\d{14})_([a-z_]+)\.php$/D', basename($file), $matches));
            self::assertNotContains($matches[1], $versions, 'Migration versions must be unique.');
            $versions[] = $matches[1];
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $matches[2])));
            require_once $file;
            self::assertTrue(is_subclass_of($class, Migrator::class), "Invalid native migration {$class}");
        }
    }
}
