<?php

declare(strict_types=1);

namespace tests\Unit;

use app\common\value\installation\ApplicationReleaseVersions;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProductionRunningVersionTest extends TestCase
{
    public function testWorkbenchFollowsActivePackageAndPreservesDevelopmentOverride(): void
    {
        $root = sys_get_temp_dir() . '/peanut-version-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $manifest = $root . '/production.json';
        try {
            $server = $root . '/server';
            self::assertSame('1.0.0', ApplicationReleaseVersions::runningVersion($server, '1.0.0'));
            foreach (['3.1.1', '3.1.2'] as $version) {
                file_put_contents($manifest, json_encode(['version' => $version], JSON_THROW_ON_ERROR));
                self::assertSame($version, ApplicationReleaseVersions::runningVersion($server));
                self::assertSame($version, ApplicationReleaseVersions::runningVersion($server, '1.0.0'));
            }
            file_put_contents($manifest, '{}');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('APPLICATION_RELEASE_VERSION_INVALID');
            ApplicationReleaseVersions::runningVersion($server, '1.0.0');
        } finally {
            if (is_file($manifest)) {
                unlink($manifest);
            }
            rmdir($root);
        }
    }
}
