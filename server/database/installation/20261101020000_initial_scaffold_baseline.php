<?php

declare(strict_types=1);

use Phinx\Db\Adapter\PdoAdapter;
use Phinx\Db\Adapter\WrapperInterface;
use Phinx\Migration\IrreversibleMigrationException;
use think\migration\Migrator;

final class InitialScaffoldBaseline extends Migrator
{
    public function up(): void
    {
        $adapter = $this->getAdapter();
        while ($adapter instanceof WrapperInterface) {
            $adapter = $adapter->getAdapter();
        }
        if (!$adapter instanceof PdoAdapter) {
            throw new RuntimeException('InitialScaffoldBaseline requires the native PDO adapter.');
        }
        $sql = file_get_contents(__DIR__ . '/../schema/baseline-schema.sql');
        if (!is_string($sql) || $sql === '') {
            throw new RuntimeException('The initial schema source is missing.');
        }
        preg_match_all('/^CREATE TABLE `([^`]+)` \(\n.*?^\) ENGINE=[^\r\n]+;$/ms', $sql, $definitions, PREG_SET_ORDER);
        if ($definitions === []) {
            throw new RuntimeException('The initial schema definitions are missing.');
        }
        foreach ($definitions as $definition) {
            if (!$adapter->hasTable($definition[1])) {
                // A standalone Host baseline has no Identity tables. In a composed
                // install their earlier migrations make every foreign key available.
                $ddl = preg_replace_callback(
                    '/^  CONSTRAINT `[^`]+` FOREIGN KEY .*? REFERENCES `([^`]+)`[^\r\n]+\n/m',
                    static fn(array $matches): string => $adapter->hasTable($matches[1]) ? $matches[0] : '',
                    $definition[0],
                );
                $ddl = preg_replace('/,\n(\) ENGINE=)/', "\n$1", $ddl);
                $this->execute($ddl);
            }
        }
    }

    public function down(): void
    {
        throw new IrreversibleMigrationException('The initial application schema cannot be rolled back. Reinstallation requires an explicitly selected empty database.');
    }
}
