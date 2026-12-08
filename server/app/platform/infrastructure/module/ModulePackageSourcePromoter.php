<?php

declare(strict_types=1);

namespace app\platform\infrastructure\module;

use app\platform\exception\module\ModulePackageException;
use app\platform\value\module\ModuleDescriptor;

/** Serializes development source adoption and durably rolls an interrupted source/lock pair forward. */
final class ModulePackageSourcePromoter
{
    private string $root;
    private string $state;

    public function __construct(string $serverRoot)
    {
        // Resolve the application's location, not the caller's spelling
        // of it: macOS can expose the same tree as /var and /private/var.
        $root = realpath(dirname($serverRoot));
        $canonicalServer = realpath($serverRoot);
        if ($root === false || $canonicalServer === false || !is_dir($canonicalServer)
            || basename(rtrim($serverRoot, '/')) !== 'server'
            || $canonicalServer !== rtrim($root, '/') . '/server' || is_link($serverRoot)
            || is_link(dirname($serverRoot))) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Use an existing application server directory.');
        }
        $this->root = rtrim($root, '/');
        $this->assertPath($this->root);
        $this->assertPath($canonicalServer);
        $this->state = $this->root . '/.local/module-source-adoption';
        $this->assertPath($this->state);
        $this->assertPath($this->root . '/.local/module-staging');
        $this->assertPath($this->root . '/modules.lock');
        foreach (['modules', 'server/app/modules', 'web/src/modules', 'platform/src/modules', 'pc/modules', 'uniapp/src/modules'] as $relative) {
            $path = $this->root . '/' . $relative;
            $this->assertPath($path);
            if (!is_dir($path)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                    static fn(\SplFileInfo $entry): bool => $entry->isLink() || !$entry->isDir()
                        || strtolower($entry->getFilename()) !== 'node_modules',
                ),
                \RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($iterator as $entry) {
                if ($entry->isLink()) {
                    throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Application package roots cannot contain symlinks.');
                }
            }
        }
    }

    /** One source writer owns verification, recovery and commit; no Runtime database is opened. */
    public function run(callable $operation): mixed
    {
        $this->directory($this->state);
        $this->assertPath($this->state . '/writer.lock');
        $handle = fopen($this->state . '/writer.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new ModulePackageException('MODULE_PACKAGE_SOURCE_BUSY', 'Application source writer is busy.');
        }
        try {
            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** The existing durable promotion receipts pin an adopted official archive without changing modules.lock. */
    public function pinnedArchiveSha(string $packageKey, string $version, string $sourceSha256): ?string
    {
        $pinned = null;
        foreach (glob($this->state . '/*/transaction.json') ?: [] as $receiptPath) {
            if (preg_match('#/[a-f0-9]{32}/transaction\.json$#D', $receiptPath) !== 1) {
                continue;
            }
            $this->assertPath($receiptPath);
            $receipt = json_decode((string) file_get_contents($receiptPath), true);
            if (!is_array($receipt) || (($receipt['package_key'] ?? null) !== $packageKey
                && !isset($receipt['archives'][$packageKey]))) {
                continue;
            }
            $lockPath = dirname($receiptPath) . '/next.lock';
            $this->assertPath($lockPath);
            $lock = is_file($lockPath) ? file_get_contents($lockPath) : false;
            if (!is_string($lock) || !hash_equals((string) ($receipt['lock_after'] ?? ''), hash('sha256', $lock))) {
                throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Adoption receipt lock evidence is incomplete.');
            }
            $document = json_decode($lock, true);
            foreach (($document['modules'] ?? []) as $module) {
                if (($module['key'] ?? null) !== $packageKey || ($module['version'] ?? null) !== $version) {
                    continue;
                }
                if (($module['source']['sha256'] ?? null) !== $sourceSha256) {
                    throw new ModulePackageException('PACKAGE_VERSION_IDENTITY_CONFLICT', 'Previous same-version source identity differs.');
                }
                $sha = $receipt['archives'][$packageKey] ?? $receipt['archive_sha256'] ?? null;
                if (!is_string($sha) || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1
                    || ($pinned !== null && !hash_equals($pinned, $sha))) {
                    throw new ModulePackageException('PACKAGE_VERSION_IDENTITY_CONFLICT', 'Previous same-version archive identity is inconsistent.');
                }
                $pinned = $sha;
            }
        }

        return $pinned;
    }

    /** Merge the verified package into the existing lock without discovering unrelated source. */
    public static function lockWithPackage(VerifiedModulePackage $package, ?string $currentLock, ?string $replacesKey = null): string
    {
        $lock = $currentLock === null
            ? ['schema_version' => 1, 'modules' => []]
            : json_decode($currentLock, true, 512, JSON_THROW_ON_ERROR);
        $entries = array_column($lock['modules'], null, 'key');
        if ($replacesKey !== null) {
            unset($entries[$replacesKey]);
        }
        $descriptor = $package->descriptor;
        $entries[$package->packageKey] = [
            'key' => $descriptor->key,
            'version' => $descriptor->version,
            'source' => $descriptor->source,
            'trust' => $descriptor->trust,
            'composer' => $descriptor->composer,
            'npm' => $descriptor->npm,
            'frontend' => $descriptor->frontend,
            'modules' => [['key' => $descriptor->key, 'root' => dirname($package->manifestRelative)]],
            'manifest' => $package->manifestRelative,
            'manifest_sha256' => $descriptor->manifestDigest,
        ];
        ksort($entries, SORT_STRING);
        $lock['modules'] = array_values($entries);

        return json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /** Prepare all recovery inputs before exposing a journal; after that point recovery always rolls forward. */
    public function promote(VerifiedModulePackage $package, string $nextLock, ?ModuleDescriptor $previous): void
    {
        $this->promoteMany([['package' => $package, 'previous' => $previous]], $nextLock);
    }

    /** One durable journal covers the complete admitted graph and its final lock. */
    public function promoteMany(array $packages, string $nextLock, ?string $planSha256 = null): array
    {
        if (file_exists($this->state . '/journal.json')) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Recover the pending source adoption first.');
        }
        $planned = $this->planSources($packages);
        if ($planned === []) {
            throw new ModulePackageException('MODULE_PACKAGE_PROMOTION_FAILED', 'Source transaction is empty.');
        }
        $transaction = bin2hex(random_bytes(16));
        $base = $this->state . '/' . $transaction;
        $this->directory($base);
        $entries = [];
        $archives = [];
        foreach ($packages as $item) {
            $package = $item['package'];
            $archives[$package->packageKey] = $package->archiveSha256;
            foreach ($planned[$package->packageKey] as $entry) {
                $scope = $entry['scope'];
                $payload = $base . '/payload/' . $scope;
                $this->directory($payload);
                foreach ($entry['after'] as $relative => $digest) {
                    $this->directory(dirname($payload . '/' . $relative));
                    $bytes = file_get_contents($package->stageRoot . '/' . $scope . '/' . $relative);
                    if (!is_string($bytes) || !hash_equals($digest, hash('sha256', $bytes))) {
                        throw new ModulePackageException('MODULE_PACKAGE_FILE_DIGEST_MISMATCH', 'Verified source changed before adoption.');
                    }
                    $this->write($payload . '/' . $relative, $bytes);
                }
                $entries[] = $entry;
            }
        }
        $packageKey = array_key_last($archives);
        if ($packageKey === null) {
            throw new ModulePackageException('MODULE_PACKAGE_PROMOTION_FAILED', 'Source transaction has no archive.');
        }
        $this->write($base . '/next.lock', $nextLock);
        $lock = is_file($this->root . '/modules.lock') ? file_get_contents($this->root . '/modules.lock') : null;
        $journal = ['schema_version' => 1, 'transaction' => $transaction, 'package_key' => $packageKey,
            'archive_sha256' => $archives[$packageKey], 'lock_before' => is_string($lock) ? hash('sha256', $lock) : null,
            'lock_after' => hash('sha256', $nextLock), 'entries' => $entries];
        $journal['archives'] = $archives;
        $journal['plan_sha256'] = $planSha256;
        $bytes = json_encode($journal, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $this->write($base . '/transaction.json', $bytes);
        $this->write($this->state . '/journal.json', $bytes);
        return $this->recover();
    }

    /** Source ownership and before/after bytes are part of the reviewed plan, without application writes. */
    public function planSources(array $packages): array
    {
        $planned = [];
        $seen = [];
        foreach ($packages as $item) {
            $package = $item['package'];
            $owned = [];
            foreach ($item['previous']->moduleRoots ?? [] as $directory) {
                $owned[] = substr($directory, strlen($this->root) + 1);
            }
            foreach ($item['previous']->frontend ?? [] as $contribution) {
                $owned[] = dirname($contribution['entry']);
            }
            $scopes = [dirname($package->manifestRelative)];
            foreach ($package->modules as $module) {
                $scopes[] = $module['backend_relative'];
                foreach ($module['frontend_contributions'] as $contribution) { $scopes[] = $contribution['root']; }
            }
            $scopes = array_values(array_unique($scopes));
            sort($scopes, SORT_STRING);
            foreach ($scopes as $scope) {
                if (isset($seen[$scope])) {
                    throw new ModulePackageException('PLUGIN_MODULE_CONFLICT', 'Package source scopes overlap.');
                }
                $seen[$scope] = true;
                $before = $this->tree($this->target($scope));
                if ($before !== null && !in_array($scope, $owned, true)) {
                    throw new ModulePackageException('MODULE_PACKAGE_TARGET_CONFLICT', 'Unowned package target already exists.');
                }
                $expected = [];
                foreach ($package->inventory as $path => $digest) {
                    if (str_starts_with($path, $scope . '/')) { $expected[substr($path, strlen($scope) + 1)] = $digest; }
                }
                ksort($expected, SORT_STRING);
                if ($expected === []) {
                    throw new ModulePackageException('MODULE_PACKAGE_FILE_DIGEST_MISMATCH', 'Verified source identity changed.');
                }
                // Only verified inventory bytes are copied from disposable archive scratch.
                // Destination inspection remains restricted to the canonical application root.
                $planned[$package->packageKey][] = ['scope' => $scope, 'before' => $before, 'after' => $expected];
            }
        }
        return $planned;
    }

    /** Read-only handle inspection is safe after an unknown or failed composition response. */
    public function recoveryState(): array
    {
        $path = $this->state . '/journal.json';
        $this->assertPath($path);
        if (!is_file($path)) {
            return ['status' => 'clean', 'completed_writes' => []];
        }
        $journal = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        // A malformed journal is evidence of a blocked recovery, not a usable
        // transaction handle. Never inspect arbitrary scopes or claim --recover
        // can resume it.
        $invalid = ['status' => 'invalid', 'transaction' => null,
            'journal' => '.local/module-source-adoption/journal.json', 'completed_writes' => []];
        if (!is_array($journal) || ($journal['schema_version'] ?? null) !== 1
            || preg_match('/^[a-f0-9]{32}$/D', (string) ($journal['transaction'] ?? '')) !== 1
            || !is_array($journal['entries'] ?? null) || !array_is_list($journal['entries'])
            || $journal['entries'] === []
            || preg_match('/^[a-f0-9]{64}$/D', (string) ($journal['lock_after'] ?? '')) !== 1) {
            return $invalid;
        }
        foreach ($journal['entries'] as $entry) {
            if (!is_array($entry) || !is_string($entry['scope'] ?? null)
                || !is_array($entry['after'] ?? null)) {
                return $invalid;
            }
        }
        $completed = [];
        foreach ($journal['entries'] as $entry) {
            if ($this->tree($this->target($entry['scope'])) === $entry['after']) {
                $completed[] = $entry['scope'];
            }
        }
        if (is_file($this->root . '/modules.lock') && hash_file('sha256', $this->root . '/modules.lock') === ($journal['lock_after'] ?? null)) {
            $completed[] = 'modules.lock';
        }
        return ['status' => 'pending', 'transaction' => $journal['transaction'],
            'journal' => '.local/module-source-adoption/journal.json',
            'completed_writes' => $completed, 'resume' => ['operation' => 'adopt', 'arguments' => ['--recover']]];
    }

    /** Idempotently resume root renames then the lock rename; unexpected edits stop without overwriting them. */
    public function recover(): array
    {
        $journalPath = $this->state . '/journal.json';
        $this->assertPath($journalPath);
        if (!is_file($journalPath)) {
            return ['status' => 'clean'];
        }
        $journal = json_decode((string) file_get_contents($journalPath), true, 512, JSON_THROW_ON_ERROR);
        if (($journal['schema_version'] ?? null) !== 1
            || preg_match('/^[a-f0-9]{32}$/D', (string) ($journal['transaction'] ?? '')) !== 1
            || !is_array($journal['entries'] ?? null) || $journal['entries'] === []) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Source adoption journal is invalid.');
        }
        $base = $this->state . '/' . $journal['transaction'];
        $this->assertPath($base . '/next.lock');
        $next = file_get_contents($base . '/next.lock');
        if (!is_string($next) || !hash_equals($journal['lock_after'], hash('sha256', $next))) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Source adoption lock payload changed.');
        }
        $this->assertPath($this->root . '/modules.lock');
        $currentLock = is_file($this->root . '/modules.lock') ? hash_file('sha256', $this->root . '/modules.lock') : null;
        if ($currentLock !== $journal['lock_before'] && $currentLock !== $journal['lock_after']) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Application lock changed outside the pending adoption.');
        }
        // Validate every destination and payload before resuming any mutation.
        foreach ($journal['entries'] as $entry) {
            $target = $this->target($entry['scope']);
            $actual = $this->tree($target);
            $backup = $base . '/before/' . $entry['scope'];
            $saved = $this->tree($backup);
            if ($actual === $entry['after']) {
                continue;
            }
            if ($actual !== $entry['before'] && !($actual === null && $saved === $entry['before'])) {
                throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Source changed outside the pending adoption.');
            }
            if ($this->tree($base . '/payload/' . $entry['scope']) !== $entry['after']) {
                throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Source adoption payload changed.');
            }
        }
        foreach ($journal['entries'] as $entry) {
            $target = $this->target($entry['scope']);
            if ($this->tree($target) === $entry['after']) {
                continue;
            }
            $backup = $base . '/before/' . $entry['scope'];
            if (is_dir($target)) {
                $this->directory(dirname($backup));
                if (file_exists($backup) || !rename($target, $backup)) {
                    throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot preserve previous source.');
                }
            }
            $this->directory(dirname($target));
            if (!rename($base . '/payload/' . $entry['scope'], $target)) {
                throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot promote source payload.');
            }
        }
        $this->write($this->root . '/modules.lock', $next);
        if (!unlink($journalPath)) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot finish source adoption.');
        }
        // Preserve before/next.lock as owner-readable recovery evidence; no automatic destructive cleanup.
        return ['status' => 'recovered', 'package_key' => $journal['package_key'], 'transaction' => $journal['transaction'],
            'receipt' => '.local/module-source-adoption/' . $journal['transaction'] . '/transaction.json',
            'plan_sha256' => $journal['plan_sha256'] ?? null, 'archives' => $journal['archives'] ?? [],
            'completed_writes' => [...array_column($journal['entries'], 'scope'), 'modules.lock']];
    }

    /** Prove the canonical root, then inspect only owned paths within that root. */
    private function assertPath(string $path): void
    {
        if (($path !== $this->root && !str_starts_with($path, $this->root . '/'))
            || preg_match('#/(?:\.|\.\.)(?:/|$)#D', $path) === 1) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Package paths must remain inside the application root.');
        }
        // Canonical resolution detects root/ancestor aliases without probing
        // directories outside a consumer's open_basedir. Refresh it so a prior
        // cached root cannot hide a subsequent alias replacement.
        clearstatcache(true);
        if (realpath($this->root) !== $this->root) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Use the canonical application root.');
        }
        $cursor = $path;
        while (true) {
            if (is_link($cursor)) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Package paths cannot contain symlinks.');
            }
            if ($cursor === $this->root) {
                return;
            }
            $cursor = dirname($cursor);
        }
    }

    /** Only canonical Module-owned directories can be changed, including when replaying a journal. */
    private function target(string $scope): string
    {
        if (preg_match('#^(?:server/app/modules/[a-z][a-z0-9-]*/[a-z][a-z0-9_]*|(?:web/src|platform/src|pc|uniapp/src)/modules/[a-z][a-z0-9-]*)$#D', $scope) !== 1) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Package scope is invalid.');
        }
        $path = $this->root . '/' . $scope;
        $this->assertPath($path);
        return $path;
    }

    /** Return exact regular-file identity, rejecting directory and leaf links rather than following them. */
    private function tree(string $root): ?array
    {
        $this->assertPath($root);
        if (!file_exists($root)) {
            return null;
        }
        if (!is_dir($root)) {
            throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Package root must be a directory.');
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                static fn(\SplFileInfo $entry): bool => $entry->isLink() || !$entry->isDir()
                    || strtolower($entry->getFilename()) !== 'node_modules',
            ),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink() || (!$entry->isDir() && !$entry->isFile())) {
                throw new ModulePackageException('MODULE_PACKAGE_PATH_INVALID', 'Package source must contain regular files only.');
            }
            if ($entry->isFile()) {
                $files[substr($entry->getPathname(), strlen($root) + 1)] = hash_file('sha256', $entry->getPathname());
            }
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** Create only checked local directories; the development owner must keep external writers stopped. */
    private function directory(string $path): void
    {
        $this->assertPath($path);
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new ModulePackageException('MODULE_PACKAGE_PROMOTION_FAILED', 'Cannot create source transaction directory.');
        }
    }

    /** Flush each payload/journal before atomic rename; journal survives process termination. */
    private function write(string $path, string $bytes): void
    {
        $this->assertPath($path);
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(8));
        $handle = fopen($temporary, 'xb');
        if ($handle === false) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot write source transaction.');
        }
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle) || !fsync($handle)) {
                throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot persist source transaction.');
            }
        } finally {
            fclose($handle);
        }
        if (!rename($temporary, $path)) {
            throw new ModulePackageException('MODULE_PACKAGE_RECOVERY_REQUIRED', 'Cannot publish source transaction.');
        }
    }
}
