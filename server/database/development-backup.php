<?php
declare(strict_types=1);

// Local maintenance only. Reuse the application's ordinary registered
// connection; no administrator transport and no credential output.
try {
    if (PHP_SAPI !== 'cli' || count($argv) !== 2) throw new RuntimeException();
    $directory = $argv[1];
    $checkOnly = $directory === '--check';
    if (!$checkOnly) {
        $stat = lstat($directory);
        if (!$stat || realpath($directory) !== $directory || !is_dir($directory)
            || $stat['uid'] !== posix_geteuid() || ($stat['mode'] & 0777) !== 0700) throw new RuntimeException();
    }
    require_once __DIR__ . '/environment-guard.php';
    $config = guardedDatabaseConfig();
    $resource = registeredDatabase(projectResourceRegistry($registrySha), $config['resource_id']);
    if ($config['environment'] !== 'development' || $config['deployment_target'] !== 'local-development'
        || $config['consumer'] !== 'host' || !preg_match('/^[a-zA-Z0-9_]+$/D', $config['database'])) throw new RuntimeException();
    $connection = guardedConnection($config, 3);
    $identity = $connection->query('SELECT DATABASE() AS db, @@server_uuid AS uuid')->fetch();
    if ($identity['db'] !== $config['database'] || $identity['uuid'] !== ($resource['server_uuid'] ?? null)) throw new RuntimeException();
    $tables = (int) $connection->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
    if ($tables < 1) throw new RuntimeException();
    $client = null;
    foreach (['/opt/homebrew/opt/mysql-client@8.4/bin/mysqldump', '/usr/local/opt/mysql-client@8.4/bin/mysqldump', '/usr/bin/mysqldump'] as $candidate) {
        if (($real = realpath($candidate)) && is_file($real) && is_executable($real)
            && (fileperms($real) & 0022) === 0) { $client = $real; break; }
    }
    if ($client === null) throw new RuntimeException();
    if ($checkOnly) {
        if ($config['resource_id'] !== getenv('PEANUT_DATABASE_RESOURCE_ID')) throw new RuntimeException();
        try {
            $connection->query('SHOW EVENTS')->closeCursor();
        } catch (PDOException $error) {
            if (in_array($error->errorInfo[1] ?? null, [1044, 1142], true)) exit(42);
            throw $error;
        }
        echo json_encode(['status' => 'ready', 'resource_id' => $config['resource_id']], JSON_THROW_ON_ERROR);
        exit(0);
    }
    umask(0077);
    $file = $directory . '/database.sql';
    $output = fopen($file, 'xb');
    if (!$output) throw new RuntimeException();
    $args = [$client, '--no-defaults', '--no-login-paths', '--protocol=TCP',
        '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['user'],
        '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces',
        '--set-gtid-purged=OFF', '--hex-blob', '--routines', '--events', '--triggers',
        '--comments', '--dump-date', $config['database']];
    $process = proc_open($args, [0=>['file','/dev/null','r'], 1=>$output, 2=>['file','/dev/null','w']], $pipes, null,
        ['PATH'=>'/usr/bin:/bin', 'LANG'=>'C', 'MYSQL_PWD'=>$config['password']]);
    unset($config['password']);
    if (!is_resource($process)) throw new RuntimeException();
    $exit = proc_close($process);
    fflush($output); fclose($output);
    if ($exit !== 0 || !is_file($file) || filesize($file) < 1) throw new RuntimeException();
    $stream = fopen($file, 'rb'); $count=0; $last='';
    while (($line=fgets($stream)) !== false) {
        if (str_starts_with($line, 'CREATE TABLE ')) ++$count;
        if (trim($line) !== '') $last = trim($line);
    }
    fclose($stream);
    if ($count !== $tables || !str_starts_with($last, '-- Dump completed on ')) throw new RuntimeException();
    echo json_encode(['status'=>'verified','resource_id'=>$config['resource_id'],'database'=>$identity['db'],
        'server_uuid'=>$identity['uuid'],'registry_sha256'=>$registrySha,'tables'=>$tables,
        'bytes'=>filesize($file),'sha256'=>hash_file('sha256',$file)], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "DEVELOPMENT_BACKUP_FAILED\n"); exit(1);
}
