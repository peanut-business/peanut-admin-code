<?php

declare(strict_types=1);

namespace app\platform\services\module;

use app\common\execution\CurrentExecutionContext;
use app\common\value\http\OutboundHttpAttemptObservation;
use Composer\Semver\Comparator;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils as StreamUtils;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use app\platform\exception\module\ModulePackageException;

/** Official transport/catalog adapter. Native Module admission remains the sole installer. */
final class OfficialModuleReleaseService
{
    private const MODULE_REPO = 'peanut-opensource/peanut-module-code';
    private const SCAFFOLD_REPO = 'peanut-business/peanut-admin-code';
    private const INDEX = 'module-release-index.json';
    private const CATALOG_BUDGET_NS = 12_000_000_000;
    private const HISTORY_DOWNLOAD_BATCH_SIZE = 8;
    private const TAG = '/^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-rc\.(0|[1-9][0-9]*))?$/D';
    private const KEY = '/^peanut\.[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';
    private const SHA = '/^[a-f0-9]{64}$/D';
    private const SEMVER = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-((?:0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9][0-9]*|[0-9]*[A-Za-z-][0-9A-Za-z-]*))*))?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';
    private array $catalogs = [];
    private array $releases = [];
    private ?int $catalogDeadline = null;
    /** @var array<string, PromiseInterface> */
    private array $catalogDownloads = [];

    public function __construct(
        private readonly string $projectRoot,
        private readonly ClientInterface $http,
        private readonly ?CurrentExecutionContext $executionContext = null,
    ) {}

    /** Source lock versions are not misrepresented as successful runtime installation. */
    public function updates(string $channel = 'stable'): array
    {
        $this->catalogDeadline = hrtime(true) + self::CATALOG_BUDGET_NS;
        try {
            return $this->discoverUpdates($channel);
        } catch (GuzzleException $exception) {
            $this->catalogTimeRemaining();
            throw new ModulePackageException('MODULE_RELEASE_CATALOG_UNAVAILABLE', 'Official catalog transport is unavailable.');
        } finally {
            foreach ($this->catalogDownloads as $download) {
                $download->cancel();
            }
            $this->catalogDownloads = [];
            $this->catalogDeadline = null;
        }
    }

    private function discoverUpdates(string $channel): array
    {
        $this->channel($channel);
        $application = $this->local('.peanut/application-manifest.json');
        $edition = $application['edition']['name'] ?? null;
        $this->ensure(in_array($edition, ['standalone', 'multi-tenant'], true), 'APPLICATION_IDENTITY_INVALID');
        $lock = $this->local('modules.lock');
        $this->ensure(($lock['schema_version'] ?? null) === 1 && is_array($lock['modules'] ?? null), 'SOURCE_LOCK_INVALID');
        $current = [];
        foreach ($lock['modules'] as $row) {
            $this->ensure(is_array($row) && is_string($row['key'] ?? null), 'SOURCE_LOCK_INVALID');
            $key = $row['key'];
            if (preg_match(self::KEY, $key) !== 1) {
                continue;
            }
            $this->ensure(!isset($current[$key]) && $this->version($row['version'] ?? null), 'SOURCE_LOCK_INVALID');
            $current[$key] = $row['version'];
        }
        $scaffoldUrl = $this->releaseListUrl(self::SCAFFOLD_REPO, 1);
        $this->catalogDownloads[$scaffoldUrl] = $this->downloadCatalog($scaffoldUrl, 8388608);
        $releases = $this->moduleReleases();
        $currentIndex = $releases === [] ? null : $this->catalog($releases[0]);
        $withdrawn = $currentIndex['withdrawn_by_identity'] ?? [];
        $hasPolicy = ($currentIndex['schema_version'] ?? null) === 3;
        if (!$hasPolicy) {
            $releases = array_values(array_filter($releases, static fn(array $release): bool =>
                in_array(self::INDEX, array_column($release['assets'] ?? [], 'name'), true)));
        }
        $latest = [];
        $discovery = [];
        $identities = [];
        foreach ($releases as $position => $release) {
            if ($hasPolicy && $channel === 'stable' && $release['prerelease']) {
                continue;
            }
            if (!$hasPolicy && $position > 0 && ($position - 1) % self::HISTORY_DOWNLOAD_BATCH_SIZE === 0) {
                $this->prefetchCatalogHistory(array_slice($releases, $position, self::HISTORY_DOWNLOAD_BATCH_SIZE));
            }
            $index = $this->catalog($release);
            $this->ensure($hasPolicy || $index['schema_version'] !== 3, 'POLICY_REGRESSION');
            $this->assertPolicyHistory($index, $withdrawn);
            foreach ($index['modules'] as $row) {
                $identity = $row['key'] . '@' . $row['version'];
                $this->ensure(!isset($identities[$identity]) || $this->identity($row) === $identities[$identity], 'VERSION_IDENTITY_CONFLICT');
                $identities[$identity] = $this->identity($row);
                if ($channel === 'stable' && ($release['prerelease'] || str_contains(explode('+', $row['version'])[0], '-'))) {
                    continue;
                }
                $key = $row['key'];
                $target = $row + ['catalog_tag' => $index['tag']];
                if (!isset($discovery[$key]) || Comparator::greaterThan($row['version'], $discovery[$key]['version'])) {
                    $discovery[$key] = $target;
                }
                if (isset($withdrawn[$identity]) || !in_array($edition, $row['editions'], true)) {
                    continue;
                }
                if (!isset($latest[$key]) || Comparator::greaterThan($row['version'], $latest[$key]['version'])) {
                    $latest[$key] = $target;
                }
            }
            if ($hasPolicy) {
                break;
            }
        }
        ksort($discovery, SORT_STRING);
        $catalog = [];
        foreach ($discovery as $key => $row) {
            $revoked = isset($withdrawn[$key . '@' . $row['version']]);
            $compatible = in_array($edition, $row['editions'], true);
            $catalog[] = array_intersect_key($row, array_flip([
                'key', 'version', 'sha256', 'catalog_tag', 'editions', 'dependencies', 'kernel_constraint',
            ])) + [
                'channel' => $channel, 'source_version' => $current[$key] ?? null,
                'availability' => $revoked ? 'withdrawn' : ($compatible ? 'available' : 'incompatible'),
                'reason' => $revoked ? 'MODULE_RELEASE_WITHDRAWN' : ($compatible ? null : 'EDITION_UNSUPPORTED'),
            ];
        }
        ksort($current, SORT_STRING);
        $modules = [];
        foreach ($current as $key => $version) {
            $target = $latest[$key] ?? null;
            $status = $target === null ? 'no_published_candidate'
                : (Comparator::greaterThan($target['version'], $version) ? 'update_available'
                    : (Comparator::equalTo($target['version'], $version) ? 'current' : 'source_newer'));
            $modules[] = ['key' => $key, 'source_version' => $version,
                'available_version' => $target['version'] ?? null, 'sha256' => $target['sha256'] ?? null,
                'catalog_tag' => $target['catalog_tag'] ?? null, 'status' => $status,
                'compatibility' => 'native_preflight_required'];
        }
        $scaffold = ['current_version' => $application['template']['version'] ?? null,
            'available_version' => null, 'status' => 'no_published_candidate', 'upgrade_method' => 'native_cli_plan'];
        $this->ensure($this->version($scaffold['current_version']), 'APPLICATION_IDENTITY_INVALID');
        foreach ($this->listReleases(self::SCAFFOLD_REPO) as $release) {
            $tag = $release['tag_name'] ?? '';
            if (($release['draft'] ?? null) !== false || empty($release['published_at'])
                || !is_string($tag) || preg_match(self::TAG, $tag) !== 1
                || ($channel === 'stable' && (($release['prerelease'] ?? true) || str_contains($tag, '-')))
                || explode('.', substr($tag, 1))[0] !== explode('.', $scaffold['current_version'])[0]) {
                continue;
            }
            $this->releaseIdentity($release, self::SCAFFOLD_REPO);
            $candidate = substr($tag, 1);
            if ($scaffold['available_version'] === null || Comparator::greaterThan($candidate, $scaffold['available_version'])) {
                $scaffold['available_version'] = $candidate;
            }
        }
        if ($scaffold['available_version'] !== null) {
            $scaffold['status'] = Comparator::greaterThan($scaffold['available_version'], $scaffold['current_version']) ? 'update_available' : 'current';
        }
        return ['schema_version' => 1, 'channel' => $channel, 'edition' => $edition,
            'modules' => $modules, 'catalog' => $catalog, 'scaffold' => $scaffold, 'changed' => false,
            'withdrawal_policy' => $hasPolicy ? 'verified-current' : 'legacy-index',
            'scope' => 'published version discovery and source lock; runtime admission and tests not run'];
    }

    /** Exact reviewed identity, never a caller-selected URL, filesystem path or shell command. */
    public function package(array $selection): array
    {
        $this->ensure(array_diff(array_keys($selection), ['module_key', 'version', 'sha256', 'catalog_tag', 'channel']) === [], 'SELECTION_INVALID');
        $key = $selection['module_key'] ?? null;
        $version = $selection['version'] ?? null;
        $sha = $selection['sha256'] ?? null;
        $tag = $selection['catalog_tag'] ?? null;
        $channel = $selection['channel'] ?? 'stable';
        $this->channel($channel);
        $this->ensure(is_string($key) && preg_match(self::KEY, $key) === 1 && $this->version($version)
            && is_string($sha) && preg_match(self::SHA, $sha) === 1
            && is_string($tag) && preg_match(self::TAG, $tag) === 1, 'SELECTION_INVALID');
        $releases = $this->moduleReleases();
        $this->ensure($releases !== [], 'POLICY_UNAVAILABLE');
        $currentIndex = $this->catalog($releases[0]);
        $withdrawn = $currentIndex['withdrawn_by_identity'];
        if ($currentIndex['schema_version'] !== 3) {
            foreach ($releases as $historical) {
                if (in_array(self::INDEX, array_column($historical['assets'] ?? [], 'name'), true)) {
                    $this->ensure($this->catalog($historical)['schema_version'] !== 3, 'POLICY_REGRESSION');
                }
            }
        }
        $this->ensure(!isset($withdrawn[$key . '@' . $version]), 'WITHDRAWN');
        $release = $this->release($tag);
        $index = $this->catalog($release);
        $this->ensure($currentIndex['schema_version'] === 3 || $index['schema_version'] !== 3, 'POLICY_REGRESSION');
        $this->assertPolicyHistory($index, $withdrawn);
        $this->ensure($channel === 'prerelease' || (!$release['prerelease'] && !str_contains(explode('+', $version)[0], '-')), 'PRERELEASE_OPT_IN_REQUIRED');
        $matches = array_values(array_filter($index['modules'], static fn(array $row): bool => $row['key'] === $key));
        $this->ensure(count($matches) === 1 && $matches[0]['version'] === $version && $matches[0]['sha256'] === $sha, 'SELECTION_CHANGED');
        $row = $matches[0];
        $originTag = $row['artifact_tag'] ?? $tag;
        if ($originTag !== $tag) {
            $this->ensure(($release['immutable'] ?? null) === true, 'IMMUTABLE_RELEASE_REQUIRED');
            $origin = $this->release($originTag);
            $this->ensure(($origin['immutable'] ?? null) === true, 'IMMUTABLE_RELEASE_REQUIRED');
            $originals = array_values(array_filter($this->catalog($origin)['modules'], static fn(array $item): bool => $item['key'] === $key));
            $this->ensure(count($originals) === 1 && ($originals[0]['artifact_tag'] ?? $originTag) === $originTag
                && $this->identity($originals[0]) === $this->identity($row), 'REFERENCE_IDENTITY_INVALID');
            $release = $origin;
        }
        $bytes = $this->asset($release, self::MODULE_REPO, $row['asset'], 67108864);
        $this->ensure(strlen($bytes) === $row['bytes'] && hash_equals($row['sha256'], hash('sha256', $bytes)), 'PACKAGE_DIGEST_MISMATCH');
        return ['bytes' => $bytes, 'sha256' => $sha, 'key' => $key, 'version' => $version];
    }

    private function identity(array $row): array
    {
        $identity = [];
        foreach (['key', 'version', 'asset', 'sha256', 'bytes', 'license', 'editions', 'kernel_constraint', 'dependencies'] as $field) {
            $identity[$field] = $row[$field];
        }
        return $identity;
    }

    private function release(string $tag): array
    {
        $this->ensure(preg_match(self::TAG, $tag) === 1, 'REFERENCE_TAG_INVALID');
        return $this->releases[$tag] ??= $this->json($this->request('https://api.github.com/repos/' . self::MODULE_REPO . '/releases/tags/' . rawurlencode($tag), 4194304));
    }

    private function catalog(array $release): array
    {
        $this->releaseIdentity($release, self::MODULE_REPO);
        $tag = $release['tag_name'];
        if (isset($this->catalogs[$tag])) {
            return $this->catalogs[$tag];
        }
        $bytes = $this->asset($release, self::MODULE_REPO, self::INDEX, 4194304);
        $index = $this->json($bytes);
        $schema = $index['schema_version'] ?? null;
        $this->ensure(in_array($schema, [1, 2, 3], true) && ($index['protocol'] ?? null) === 'peanut.module-release-index.v' . $schema
            && ($index['repository'] ?? null) === self::MODULE_REPO && ($index['tag'] ?? null) === $tag
            && is_string($index['commit'] ?? null) && preg_match('/^[a-f0-9]{40}$/D', $index['commit']) === 1
            && is_array($index['modules'] ?? null) && array_is_list($index['modules'])
            && count($index['modules']) > 0 && count($index['modules']) <= 100, 'INDEX_INVALID');
        $this->ensure($schema === 1 || ($release['immutable'] ?? null) === true, 'IMMUTABLE_RELEASE_REQUIRED');
        $index['withdrawn_by_identity'] = self::withdrawalPolicy($index, $bytes);
        $seen = [];
        foreach ($index['modules'] as $row) {
            $this->ensure(is_array($row), 'INDEX_ROW_INVALID');
            $key = $row['key'] ?? null;
            $version = $row['version'] ?? null;
            $editions = $row['editions'] ?? null;
            $this->ensure(is_string($key) && preg_match(self::KEY, $key) === 1
                && !isset($seen[$key]) && $this->version($version)
                && ($row['asset'] ?? null) === $key . '-' . $version . '.tar'
                && is_string($row['sha256'] ?? null) && preg_match(self::SHA, $row['sha256']) === 1
                && is_int($row['bytes'] ?? null) && $row['bytes'] > 0 && $row['bytes'] <= 67108864
                && ($row['license'] ?? null) === 'Apache-2.0' && is_array($editions) && array_is_list($editions)
                && count($editions) > 0 && count($editions) <= 2
                && count(array_filter($editions, 'is_string')) === count($editions)
                && count(array_unique($editions)) === count($editions)
                && array_diff($editions, ['standalone', 'multi-tenant']) === []
                && is_string($row['kernel_constraint'] ?? null) && $row['kernel_constraint'] !== ''
                && is_array($row['dependencies'] ?? null) && array_is_list($row['dependencies']), 'INDEX_ROW_INVALID');
            foreach ($row['dependencies'] as $dependency) {
                $this->ensure(is_array($dependency) && is_string($dependency['module_key'] ?? null)
                    && preg_match(self::KEY, $dependency['module_key']) === 1
                    && is_string($dependency['version'] ?? null) && $dependency['version'] !== '', 'INDEX_DEPENDENCY_INVALID');
            }
            $this->ensure($schema >= 2
                ? (is_string($row['artifact_tag'] ?? null) && preg_match(self::TAG, $row['artifact_tag']) === 1
                    && is_string($row['source_sha256'] ?? null) && preg_match(self::SHA, $row['source_sha256']) === 1)
                : !array_key_exists('artifact_tag', $row), 'INDEX_REFERENCE_INVALID');
            if (isset($row['payload_sha256'])) {
                $this->ensure(is_string($row['payload_sha256']) && preg_match(self::SHA, $row['payload_sha256']) === 1, 'INDEX_PAYLOAD_INVALID');
            }
            $seen[$key] = true;
        }
        return $this->catalogs[$tag] = $index;
    }

    public static function withdrawalPolicy(array $index, string $bytes): array
    {
        if (($index['schema_version'] ?? null) !== 3) {
            self::ensure(!array_key_exists('withdrawn', $index), 'POLICY_INVALID');
            return [];
        }
        // JSON arrays and objects must remain distinct even for an empty policy.
        $document = json_decode($bytes, false, 512, JSON_THROW_ON_ERROR);
        self::ensure(is_array($document->withdrawn ?? null), 'POLICY_INVALID');
        return self::withdrawals($index['withdrawn']);
    }

    public static function withdrawals(mixed $rows): array
    {
        self::ensure(is_array($rows) && array_is_list($rows) && count($rows) <= 10000, 'POLICY_INVALID');
        $withdrawn = [];
        foreach ($rows as $row) {
            self::ensure(is_array($row) && count($row) === 3
                && is_string($row['key'] ?? null) && preg_match(self::KEY, $row['key']) === 1
                && self::version($row['version'] ?? null) && is_string($row['reason'] ?? null)
                && strlen($row['reason']) <= 240 && preg_match('/\S/u', $row['reason']) === 1
                && preg_match('/[\x00-\x1f\x7f]/', $row['reason']) === 0, 'POLICY_INVALID');
            $identity = $row['key'] . '@' . $row['version'];
            self::ensure(!isset($withdrawn[$identity]), 'POLICY_INVALID');
            $withdrawn[$identity] = $row['reason'];
        }
        return $withdrawn;
    }

    private function assertPolicyHistory(array $index, array $withdrawn): void
    {
        foreach ($index['withdrawn_by_identity'] as $identity => $reason) {
            $this->ensure(($withdrawn[$identity] ?? null) === $reason, 'POLICY_REGRESSION');
        }
    }

    private function moduleReleases(): array
    {
        $releases = array_values(array_filter($this->listReleases(self::MODULE_REPO), static fn(array $release): bool =>
            ($release['draft'] ?? null) === false && !empty($release['published_at'])));
        foreach ($releases as $release) {
            $this->releaseIdentity($release, self::MODULE_REPO);
        }
        usort($releases, static fn(array $a, array $b): int =>
            strcmp($b['published_at'], $a['published_at']) ?: $b['id'] <=> $a['id']);
        return $releases;
    }

    private function listReleases(string $repository): array
    {
        $all = [];
        for ($page = 1; $page <= 20; $page++) {
            $rows = json_decode($this->request($this->releaseListUrl($repository, $page), 8388608), true, 512, JSON_THROW_ON_ERROR);
            $this->ensure(is_array($rows) && array_is_list($rows) && count($rows) <= 100
                && count(array_filter($rows, 'is_array')) === count($rows), 'RELEASE_LIST_INVALID');
            array_push($all, ...$rows);
            if (count($rows) < 100) {
                return $all;
            }
        }
        throw new ModulePackageException('MODULE_RELEASE_DISCOVERY_LIMIT', 'Official release discovery was incomplete.');
    }

    private function releaseIdentity(array $release, string $repository): void
    {
        $tag = $release['tag_name'] ?? null;
        $this->ensure(is_string($tag) && preg_match(self::TAG, $tag) === 1
            && ($release['draft'] ?? null) === false && is_string($release['published_at'] ?? null) && $release['published_at'] !== ''
            && is_bool($release['prerelease'] ?? null) && is_int($release['id'] ?? null) && $release['id'] > 0
            && ($release['url'] ?? null) === 'https://api.github.com/repos/' . $repository . '/releases/' . $release['id']
            && ($release['html_url'] ?? null) === 'https://github.com/' . $repository . '/releases/tag/' . rawurlencode($tag)
            && is_array($release['assets'] ?? null), 'RELEASE_IDENTITY_INVALID');
    }

    private function releaseListUrl(string $repository, int $page): string
    {
        return 'https://api.github.com/repos/' . $repository . '/releases?per_page=100&page=' . $page;
    }

    private function asset(array $release, string $repository, string $name, int $limit): string
    {
        [$url, $digest] = $this->assetIdentity($release, $repository, $name);
        $data = $this->request($url, $limit);
        $this->ensure(hash_equals($digest, 'sha256:' . hash('sha256', $data)), 'ASSET_DIGEST_MISMATCH');
        return $data;
    }

    private function assetIdentity(array $release, string $repository, string $name): array
    {
        $this->releaseIdentity($release, $repository);
        $matches = array_values(array_filter($release['assets'], static fn($asset): bool => is_array($asset) && ($asset['name'] ?? null) === $name));
        $url = 'https://github.com/' . $repository . '/releases/download/' . rawurlencode($release['tag_name']) . '/' . rawurlencode($name);
        $this->ensure(count($matches) === 1 && ($matches[0]['browser_download_url'] ?? null) === $url
            && is_string($matches[0]['digest'] ?? null) && preg_match('/^sha256:[a-f0-9]{64}$/D', $matches[0]['digest']) === 1, 'ASSET_IDENTITY_INVALID');
        return [$url, $matches[0]['digest']];
    }

    private function prefetchCatalogHistory(array $releases): void
    {
        foreach ($releases as $release) {
            // Speculative reads must not change which releases are admitted by the policy below.
            try {
                [$url] = $this->assetIdentity($release, self::MODULE_REPO, self::INDEX);
            } catch (ModulePackageException) {
                continue;
            }
            $this->catalogDownloads[$url] ??= $this->downloadCatalog($url, 4194304);
        }
    }

    private function downloadCatalog(string $url, int $limit): PromiseInterface
    {
        $startedAt = hrtime(true);
        $sink = StreamUtils::streamFor();
        $written = 0;
        $boundedSink = FnStream::decorate($sink, [
            'write' => function (string $bytes) use ($sink, $limit, &$written): int {
                if ($written + strlen($bytes) > $limit) {
                    return 0;
                }
                $count = $sink->write($bytes);
                $written += $count;
                return $count;
            },
        ]);
        $options = $this->downloadOptions($url) + ['sink' => $boundedSink];
        $deadline = $this->catalogDeadline;
        if ($deadline !== null && defined('CURLOPT_XFERINFOFUNCTION')) {
            $options['curl'] = [
                CURLOPT_NOPROGRESS => false,
                CURLOPT_XFERINFOFUNCTION => static fn(): int => hrtime(true) >= $deadline ? 1 : 0,
            ];
        }
        return $this->http->requestAsync('GET', $url, $options)
            ->then(
                function (ResponseInterface $response) use ($url, $startedAt): string {
                    if ($this->executionContext !== null) {
                        OutboundHttpAttemptObservation::response(
                            $this->executionContext, 'GET', $url, 1, $startedAt, $response->getStatusCode(), 'body',
                        );
                    }
                    $this->catalogTimeRemaining();
                    $this->ensure($response->getStatusCode() === 200, 'DOWNLOAD_FAILED');
                    return (string) $response->getBody();
                },
                function (\Throwable $error) use ($url, $startedAt): never {
                    if ($this->executionContext !== null) {
                        OutboundHttpAttemptObservation::failure($this->executionContext, 'GET', $url, 1, $startedAt, $error, 'body');
                    }
                    throw $error;
                },
            );
    }

    private function catalogTimeRemaining(): float
    {
        if ($this->catalogDeadline === null) {
            return 35.0;
        }
        $remaining = ($this->catalogDeadline - hrtime(true)) / 1_000_000_000;
        $this->ensure($remaining >= 0.01, 'CATALOG_TIMEOUT');
        return $remaining;
    }

    private function downloadOptions(string $url): array
    {
        $remaining = $this->catalogTimeRemaining();
        return [
            'connect_timeout' => min(10.0, $remaining),
            'timeout' => $remaining,
            'headers' => [
                'Accept' => str_starts_with($url, 'https://api.github.com/') ? 'application/vnd.github+json' : 'application/octet-stream',
                'User-Agent' => 'Peanut-Developer-Updates',
            ],
            'allow_redirects' => [
                'max' => 5, 'protocols' => ['https'], 'strict' => true,
                'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $uri): void {
                    $this->catalogTimeRemaining();
                    if (!in_array($uri->getHost(), ['github.com', 'api.github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com'], true)) {
                        throw new ModulePackageException('MODULE_RELEASE_REDIRECT_DENIED', 'Release redirect left the official distribution hosts.');
                    }
                },
            ],
        ];
    }

    private function request(string $url, int $limit): string
    {
        if ($this->catalogDeadline !== null) {
            return ($this->catalogDownloads[$url] ?? $this->downloadCatalog($url, $limit))->wait();
        }

        $startedAt = hrtime(true);
        try {
            $response = $this->http->request('GET', $url, $this->downloadOptions($url) + ['read_timeout' => 35, 'stream' => true]);
        } catch (\Throwable $exception) {
            if ($this->executionContext !== null) {
                if ($exception instanceof RequestException && $exception->hasResponse()) {
                    OutboundHttpAttemptObservation::response(
                        $this->executionContext, 'GET', $url, 1, $startedAt,
                        $exception->getResponse()->getStatusCode(), 'headers',
                    );
                } else {
                    OutboundHttpAttemptObservation::failure(
                        $this->executionContext, 'GET', $url, 1, $startedAt, $exception, 'headers',
                    );
                }
            }
            throw $exception;
        }
        if ($this->executionContext !== null) {
            OutboundHttpAttemptObservation::response($this->executionContext, 'GET', $url, 1, $startedAt, $response->getStatusCode(), 'headers');
        }
        $this->ensure($response->getStatusCode() === 200, 'DOWNLOAD_FAILED');
        $stream = $response->getBody();
        $data = '';
        $readStartedAt = hrtime(true);
        try {
            try {
                while (!$stream->eof()) {
                    $chunk = $stream->read(min(65536, $limit + 1 - strlen($data)));
                    $this->ensure($chunk !== '' || $stream->eof(), 'DOWNLOAD_STALLED');
                    $data .= $chunk;
                    $this->ensure(strlen($data) <= $limit, 'DOWNLOAD_TOO_LARGE');
                }
            } finally {
                $stream->close();
            }
        } catch (\Throwable $exception) {
            if ($this->executionContext !== null) {
                OutboundHttpAttemptObservation::failure($this->executionContext, 'GET', $url, 1, $readStartedAt, $exception, 'body');
            }
            throw $exception;
        }
        if ($this->executionContext !== null) {
            OutboundHttpAttemptObservation::response($this->executionContext, 'GET', $url, 1, $readStartedAt, 200, 'body');
        }
        return $data;
    }

    private function local(string $relative): array
    {
        $file = $this->projectRoot . '/' . $relative;
        $this->ensure(is_file($file) && !is_link($file) && realpath($file) === $file, 'LOCAL_IDENTITY_MISSING');
        return $this->json((string) file_get_contents($file));
    }

    private function json(string $bytes): array
    {
        $value = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->ensure(is_array($value) && !array_is_list($value), 'RESPONSE_INVALID');
        return $value;
    }

    private function channel(mixed $channel): void
    {
        $this->ensure(in_array($channel, ['stable', 'prerelease'], true), 'CHANNEL_INVALID');
    }

    private static function version(mixed $value): bool
    {
        return is_string($value) && preg_match(self::SEMVER, $value) === 1;
    }

    private static function ensure(bool $valid, string $code): void
    {
        if (!$valid) {
            throw new ModulePackageException('MODULE_RELEASE_' . $code, 'Official release verification failed: ' . $code);
        }
    }
}
