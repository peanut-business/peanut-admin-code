<?php

declare(strict_types=1);

// Native owner-side startup probe. Never publish a traffic grant from an HTTP worker.
function startupFailure(string $reason): never
{
    fwrite(STDERR, "HTTP_STARTUP_NOT_READY: {$reason}\n");
    exit(1);
}

function startupStatus(int $pid): array
{
    $raw = @file_get_contents("/proc/{$pid}/status");
    if (!is_string($raw)) {
        return [];
    }
    $status = [];
    foreach (explode("\n", $raw) as $line) {
        if (str_contains($line, ':')) {
            [$key, $value] = explode(':', $line, 2);
            $status[$key] = trim($value);
        }
    }
    return $status;
}

function startupWorkers(int $master, int $uid, int $gid): array
{
    $masterStatus = startupStatus($master);
    if (($masterStatus['Name'] ?? '') !== 'php-fpm'
        || preg_split('/\s+/', $masterStatus['Uid'] ?? '') !== ['0', '0', '0', '0']) {
        startupFailure('FPM master identity differs');
    }
    $children = trim((string) @file_get_contents("/proc/{$master}/task/{$master}/children"));
    if ($children === '') {
        return [];
    }
    $workers = [];
    foreach (preg_split('/\s+/', $children) as $child) {
        if (!ctype_digit($child) || ($pid = (int) $child) < 2) {
            startupFailure('invalid FPM worker identity');
        }
        $status = startupStatus($pid);
        if ($status === []) {
            return [];
        }
        $groups = preg_split('/\s+/', $status['Groups'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        if (($status['Name'] ?? '') !== 'php-fpm'
            || ($status['PPid'] ?? '') !== (string) $master
            || preg_split('/\s+/', $status['Uid'] ?? '') !== array_fill(0, 4, (string) $uid)
            || preg_split('/\s+/', $status['Gid'] ?? '') !== array_fill(0, 4, (string) $gid)
            || in_array('0', $groups, true)
            || ($status['NoNewPrivs'] ?? '') !== '1'
            || @readlink("/proc/{$pid}/root") !== '/var/www/peanut-http') {
            startupFailure('FPM worker boundary differs');
        }
        foreach (['CapInh', 'CapPrm', 'CapEff', 'CapAmb'] as $capability) {
            if (preg_match('/^0+$/D', $status[$capability] ?? '') !== 1) {
                startupFailure('FPM worker has capabilities');
            }
        }
        $workers[] = $pid;
    }
    return $workers;
}

function startupRead($socket, int $length): string
{
    $bytes = '';
    while (strlen($bytes) < $length) {
        $part = fread($socket, $length - strlen($bytes));
        if (!is_string($part) || $part === '') {
            throw new RuntimeException('incomplete FastCGI response');
        }
        $bytes .= $part;
    }
    return $bytes;
}

function startupRecord(int $type, string $body): string
{
    return pack('CCnnCC', 1, $type, 1, strlen($body), 0, 0) . $body;
}

function startupPing(): bool
{
    $socket = @stream_socket_client('tcp://127.0.0.1:9000', $errno, $error, 1);
    if (!is_resource($socket)) {
        return false;
    }
    stream_set_timeout($socket, 2);
    try {
        $params = '';
        foreach ([
            'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/fpm-ping', 'SCRIPT_NAME' => '/fpm-ping',
            'SCRIPT_FILENAME' => '/fpm-ping', 'SERVER_PROTOCOL' => 'HTTP/1.1',
            'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',
        ] as $name => $value) {
            $params .= chr(strlen($name)) . chr(strlen($value)) . $name . $value;
        }
        $request = startupRecord(1, pack('nCxxxxx', 1, 0))
            . startupRecord(4, $params) . startupRecord(4, '') . startupRecord(5, '');
        while ($request !== '') {
            $written = fwrite($socket, $request);
            if (!is_int($written) || $written < 1) {
                return false;
            }
            $request = substr($request, $written);
        }
        $stdout = '';
        for ($i = 0; $i < 32; ++$i) {
            $header = unpack('Cversion/Ctype/nid/nlength/Cpadding/Creserved', startupRead($socket, 8));
            if ($header['version'] !== 1 || $header['id'] !== 1) {
                return false;
            }
            $body = startupRead($socket, $header['length']);
            startupRead($socket, $header['padding']);
            if ($header['type'] === 6) {
                $stdout .= $body;
                if (strlen($stdout) > 8192) {
                    return false;
                }
            } elseif ($header['type'] === 3) {
                $end = unpack('Nstatus/Cprotocol', $body);
                [$headers, $content] = array_pad(preg_split("/\r?\n\r?\n/", $stdout, 2), 2, '');
                return $end['status'] === 0 && $end['protocol'] === 0
                    && (!preg_match('/^Status:\s*(?!200\b)\d+/mi', $headers))
                    && trim($content) === 'pong';
            } elseif ($header['type'] === 7 && $body !== '') {
                return false;
            }
        }
        return false;
    } catch (RuntimeException) {
        return false;
    } finally {
        fclose($socket);
    }
}

if (PHP_SAPI !== 'cli' || posix_geteuid() !== 0 || $argc !== 2
    || !ctype_digit($argv[1]) || ($master = (int) $argv[1]) < 2) {
    startupFailure('owner invocation required');
}
$account = posix_getpwnam('www-data');
if (!is_array($account) || $account['uid'] === 0 || $account['gid'] === 0) {
    startupFailure('worker account unavailable');
}
$mounts = file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES) ?: [];
$programReadonly = false;
$registryMount = false;
foreach ($mounts as $line) {
    $parts = explode(' ', $line);
    if (($parts[4] ?? '') === '/var/www/peanut-http/server') {
        $programReadonly = in_array('ro', explode(',', $parts[5]), true);
    }
    if (($parts[4] ?? '') === '/var/www/peanut-http/server/runtime/module-registry') {
        $registryMount = str_contains($line, ' - tmpfs ');
    }
}
$registry = '/var/www/peanut-http/server/runtime/module-registry';
$stat = @lstat($registry);
if (!$programReadonly || !$registryMount || !is_array($stat) || is_link($registry)
    || $stat['uid'] !== 0 || ($stat['mode'] & 0022) !== 0) {
    startupFailure('read-only program or owner registry mount differs');
}
$deadline = microtime(true) + 15;
do {
    $workers = startupWorkers($master, $account['uid'], $account['gid']);
    if ($workers !== [] && startupPing()) {
        echo json_encode(['protocol' => 'peanut.http-startup.v1', 'master_pid' => $master,
            'worker_pids' => $workers, 'program_readonly' => true, 'owner_registry' => true,
            'fpm_ping' => 'pong'], JSON_THROW_ON_ERROR), "\n";
        exit(0);
    }
    usleep(200000);
} while (microtime(true) < $deadline);
startupFailure('FPM ping or worker readiness timed out');
