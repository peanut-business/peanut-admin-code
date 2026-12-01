<?php

declare(strict_types=1);

use think\migration\Seeder;

/** Seed only application-owned branding from the selected application's source defaults. */
final class InitialSeeder extends Seeder
{
    public function run(): void
    {
        require_once __DIR__ . '/../InitialInstallationSource.php';
        if ((int) $this->fetchRow('SELECT COUNT(*) AS count FROM pa_config')['count'] !== 0) {
            throw new RuntimeException('INITIAL_SEED_NONEMPTY: host configuration has already been initialized.');
        }

        $now = time();
        foreach (InitialInstallationSource::brandWebsiteDefaults(dirname(__DIR__, 2)) as $field => $value) {
            $this->execute(
                "INSERT INTO pa_config (type, name, value, create_time, update_time) VALUES ('website', ?, ?, ?, ?)",
                [$field, $value, $now, $now],
            );
        }
    }
}
