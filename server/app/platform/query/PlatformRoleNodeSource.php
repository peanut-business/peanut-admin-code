<?php

declare(strict_types=1);

namespace app\platform\query;

use app\common\services\authorization\GeneratedApiCatalog;
use PeanutAdmin\Kernel\Authorization\Application\AdminAccessException;
use PeanutAdmin\Modules\Identity\Platform\Authorization\PlatformRoleDirectGrantStore;
use think\facade\Db;

/**
 * Read-only Platform role source adapter. Official node definitions are emitted
 * from the existing Shell by the native API generator; role selections are not
 * allowed to supply their own node/API graph.
 *
 * This is NOT a direct-grant writer or a replacement authorization evaluator.
 */
final class PlatformRoleNodeSource
{
    private const SHELL_SOURCE = 'platform/src/core/platform-shell-definitions.ts';

    /** @param array<string,mixed> $candidate
     * @return array<string,mixed>
     */
    public function authoritativeCandidate(array $candidate): array
    {
        $keys = array_keys($candidate);
        sort($keys, SORT_STRING);
        if ($keys !== ['role_assignments', 'role_ids']) {
            throw $this->invalid('PLATFORM_ROLE_CANDIDATE_INVALID');
        }
        $nodes = $this->currentNodes();
        $known = array_column($nodes, null, 'key');
        if (!is_array($candidate['role_assignments']) || !array_is_list($candidate['role_assignments'])) {
            throw $this->invalid('PLATFORM_ROLE_CANDIDATE_INVALID');
        }
        foreach ($candidate['role_assignments'] as $row) {
            if (!is_array($row) || !is_array($row['node_keys'] ?? null) || !array_is_list($row['node_keys'])) {
                throw $this->invalid('PLATFORM_ROLE_CANDIDATE_INVALID');
            }
            foreach ($row['node_keys'] as $key) {
                if (!is_string($key) || !isset($known[$key]) ||
                    ($known[$key]['type'] === 'group' && $known[$key]['api_ids'] === [])) {
                    throw $this->invalid('PLATFORM_ROLE_NODE_NOT_REGISTERED');
                }
            }
        }
        return ['role_ids' => $candidate['role_ids'], 'nodes' => $nodes,
            'role_assignments' => $candidate['role_assignments']];
    }

    /** @return list<array{key:string,parent_key:?string,type:string,api_ids:list<string>}> */
    public function currentNodes(): array
    {
        $serverRoot = dirname(__DIR__, 3);
        $sourcePath = dirname($serverRoot) . '/' . self::SHELL_SOURCE;
        $artifactPath = $serverRoot . '/generated/platform-role-source.json';
        if (!is_file($sourcePath) || is_link($sourcePath) || !is_file($artifactPath) || is_link($artifactPath)) {
            throw $this->invalid('PLATFORM_ROLE_SOURCE_UNAVAILABLE');
        }
        $artifact = json_decode((string) file_get_contents($artifactPath), true, 64, JSON_THROW_ON_ERROR);
        $sourceHash = hash_file('sha256', $sourcePath);
        if (($artifact['schema_version'] ?? null) !== 1 ||
            ($artifact['source_path'] ?? null) !== self::SHELL_SOURCE ||
            !is_string($sourceHash) || !hash_equals($sourceHash, (string) ($artifact['source_sha256'] ?? '')) ||
            !is_array($artifact['nodes'] ?? null) || !array_is_list($artifact['nodes']) ||
            count($artifact['nodes']) < 1 || count($artifact['nodes']) > 1000) {
            throw $this->invalid('PLATFORM_ROLE_SOURCE_STALE');
        }
        $catalog = GeneratedApiCatalog::load($serverRoot);
        // The native catalog must declare the generated Shell projection as
        // a checked input; a claimed TS source hash inside the JSON alone
        // would not protect against substituting forged node relationships.
        $sourceBound = false;
        foreach ($catalog['inputs'] as $input) {
            if ($input['path'] === 'server/generated/platform-role-source.json') {
                $sourceBound = true;
                break;
            }
        }
        if (!$sourceBound) {
            throw $this->invalid('PLATFORM_ROLE_SOURCE_UNBOUND');
        }
        $apiByRoute = [];
        $apiById = [];
        $hasFile = false;
        $filePaths = [];
        $nodeIds = [];
        foreach ($artifact['nodes'] as $row) {
            if (!is_array($row) || !is_string($row['key'] ?? null) ||
                isset($nodeIds[$row['key']]) || !is_array($row['api_endpoints'] ?? null)) {
                throw $this->invalid('PLATFORM_ROLE_SOURCE_INVALID');
            }
            $nodeIds[$row['key']] = true;
            if (str_starts_with($row['key'], 'platform.storage.')) {
                foreach ($row['api_endpoints'] as $endpoint) {
                    $filePaths[$endpoint[1]] = true;
                }
            }
        }
        foreach ($catalog['endpoints'] as $api) {
            if (($api['audience'] ?? '') !== 'platform') {
                continue;
            }
            $route = ($api['method'] ?? '') . ' ' . ($api['path'] ?? '');
            if (isset($apiByRoute[$route])) {
                throw $this->invalid('PLATFORM_ROLE_API_AMBIGUOUS');
            }
            $apiByRoute[$route] = $api;
            $apiById[$api['api_id']] = $api;
            if (($api['owner']['key'] ?? null) === 'peanut.file' ||
                isset($filePaths[$api['path'] ?? ''])) {
                $hasFile = true;
            }
        }

        $nodes = [];
        $expectedApis = [];
        $menus = [];
        foreach ($artifact['nodes'] as $definition) {
            $key = $definition['key'];
            // File is an optional Module contribution, never a synthetic fallback.
            if (!$hasFile && ($key === 'platform.storage' || str_starts_with($key, 'platform.storage.'))) {
                continue;
            }
            if (!in_array($definition['type'] ?? null, ['group', 'page', 'action', 'operation'], true) ||
                !array_key_exists('parent_key', $definition) ||
                !array_key_exists('route_path', $definition) ||
                !is_string($definition['api_owner'] ?? null)) {
                throw $this->invalid('PLATFORM_ROLE_SOURCE_INVALID');
            }
            $ids = [];
            foreach ($definition['api_endpoints'] as $endpoint) {
                if (!is_array($endpoint) || count($endpoint) !== 2 ||
                    !is_string($endpoint[0]) || !is_string($endpoint[1])) {
                    throw $this->invalid('PLATFORM_ROLE_SOURCE_INVALID');
                }
                $reference = $endpoint[0] . ' ' . $endpoint[1];
                $api = $apiByRoute[$reference] ?? null;
                $owner = ($api['owner']['type'] ?? null) === 'module'
                    ? ($api['owner']['key'] ?? null)
                    : (($api['application'] ?? null) === 'platform' ? 'platform' : null);
                if ($api === null || $owner !== $definition['api_owner'] ||
                    ($api['auth']['mode'] ?? null) !== 'platform_permission' ||
                    ($api['contract_quality'] ?? null) !== 'complete') {
                    throw $this->invalid('PLATFORM_ROLE_API_SOURCE_MISMATCH');
                }
                $id = $api['api_id'];
                if (!is_string($id) || preg_match('/^[a-f0-9]{64}$/D', $id) !== 1) {
                    throw $this->invalid('PLATFORM_ROLE_API_SOURCE_MISMATCH');
                }
                $ids[$id] = $id;
                $expectedApis[$id] = $api;
            }
            $ids = array_values($ids);
            sort($ids, SORT_STRING);
            $nodes[] = ['key' => $key, 'parent_key' => $definition['parent_key'],
                'type' => $definition['type'], 'api_ids' => $ids];
            if (in_array($definition['type'], ['group', 'page'], true)) {
                $menus[$key] = $definition;
            }
        }
        $direct = class_exists(PlatformRoleDirectGrantStore::class) ? app(PlatformRoleDirectGrantStore::class) : null;
        if ($direct === null || !$direct->menuBindingReady()) {
            $this->assertRegisteredMenus($menus);
            $this->assertCurrentApiRows($expectedApis);
            return $nodes;
        }

        $registered = Db::name('system_menu')->where('scope', 'platform')
            ->field('key,parent_key,type,status,is_disable,client_keys_json')
            ->order('sort_order,key')->select()->toArray();
        $overrides = $direct->menuApiOverrides(array_column($registered, 'key'));
        $nodes = array_column($nodes, null, 'key');
        foreach ($registered as $row) {
            $key = $row['key'];
            if ($row['status'] !== 'active' || (int) $row['is_disable'] !== 0) {
                unset($nodes[$key]);
                continue;
            }
            $clients = json_decode((string) $row['client_keys_json'], true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($clients) || !in_array('platform-web', $clients, true)
                || !preg_match('/^platform\.[a-z0-9][a-z0-9_-]*(?:\.[a-z0-9][a-z0-9_-]*)*$/D', $key)
                || !in_array($row['type'], ['group', 'page', 'action', 'operation', 'link'], true)) {
                unset($nodes[$key]);
                continue;
            }
            $nodes[$key] = [
                'key' => $key, 'parent_key' => $row['parent_key'],
                'type' => $row['type'] === 'link' ? 'page' : $row['type'],
                'api_ids' => $overrides[$key] ?? ($nodes[$key]['api_ids'] ?? []),
            ];
        }
        $owned = [];
        foreach ($nodes as &$node) {
            if ($node['parent_key'] !== null && !isset($nodes[$node['parent_key']])) {
                $node['parent_key'] = null;
            }
            $owned += array_fill_keys($node['api_ids'], true);
        }
        unset($node);

        $expectedApis = array_intersect_key($apiById, $owned);
        if (array_diff_key($owned, $expectedApis) !== []) {
            throw $this->invalid('PLATFORM_ROLE_API_SOURCE_MISMATCH');
        }
        $independent = [];
        $persisted = $direct->source() === 'direct' ? array_fill_keys(Db::name('platform_role_node')
            ->whereLike('node_key', 'platform.api.%')->distinct(true)->column('node_key'), true) : [];
        foreach ($apiById as $id => $api) {
            if ((!isset($owned[$id]) || isset($persisted['platform.api.' . $id]))
                && ($api['auth']['mode'] ?? null) === 'platform_permission'
                && ($api['contract_quality'] ?? null) === 'complete') {
                $independent[$id] = $api;
            }
        }
        if ($independent !== []) {
            $activeIds = Db::name('system_api')->where('audience', 'platform')->where('status', 'active')
                ->where('access_mode', 'platform_permission')->whereIn('id', array_keys($independent))->column('id');
            sort($activeIds, SORT_STRING);
            foreach ($activeIds as $id) {
                $key = 'platform.api.' . $id;
                $nodes[$key] = ['key' => $key, 'parent_key' => null, 'type' => 'operation', 'api_ids' => [$id]];
                $expectedApis[$id] = $independent[$id];
            }
        }
        $this->assertCurrentApiRows($expectedApis);
        $nodes = array_values($nodes);
        return $nodes;
    }

    /** @param array<string,array<string,mixed>> $expected */
    private function assertCurrentApiRows(array $expected): void
    {
        if ($expected === []) {
            throw $this->invalid('PLATFORM_ROLE_API_SOURCE_MISMATCH');
        }
        $rows = Db::name('system_api')->whereIn('id', array_keys($expected))
            ->field('id,method,path,audience,access_mode,status,module_key,default_permission_keys,prerequisite_permission_keys')
            ->select()->toArray();
        if (count($rows) !== count($expected)) {
            throw $this->invalid('PLATFORM_ROLE_API_CATALOG_DRIFT');
        }
        foreach ($rows as $row) {
            $source = $expected[$row['id']] ?? null;
            if ($source === null) {
                throw $this->invalid('PLATFORM_ROLE_API_CATALOG_DRIFT');
            }
            $owner = $source['owner']['type'] === 'module'
                ? $source['owner']['key'] : 'platform';
            if ($row['method'] !== $source['method'] ||
                $row['path'] !== strtolower($source['path']) ||
                $row['audience'] !== 'platform' || $row['access_mode'] !== 'platform_permission' ||
                $row['status'] !== 'active' || $row['module_key'] !== $owner ||
                json_decode((string) $row['default_permission_keys'], true, 32, JSON_THROW_ON_ERROR) !== $source['default_permission_keys'] ||
                json_decode((string) $row['prerequisite_permission_keys'], true, 32, JSON_THROW_ON_ERROR) !== $source['prerequisite_permission_keys']) {
                throw $this->invalid('PLATFORM_ROLE_API_CATALOG_DRIFT');
            }
        }
    }

    /** @param array<string,array<string,mixed>> $definitions */
    private function assertRegisteredMenus(array $definitions): void
    {
        $rows = Db::name('system_menu')->whereIn('key', array_keys($definitions))
            ->field('key,source,module_key,scope,type,parent_key,route_path,status,is_disable,client_keys_json')
            ->select()->toArray();
        if (count($rows) !== count($definitions)) {
            throw $this->invalid('PLATFORM_ROLE_MENU_CATALOG_DRIFT');
        }
        foreach ($rows as $menu) {
            $source = $definitions[$menu['key']] ?? null;
            if ($source === null || $menu['source'] !== 'module' ||
                $menu['module_key'] !== 'platform' || $menu['scope'] !== 'platform' ||
                $menu['type'] !== $source['type'] || $menu['parent_key'] !== $source['parent_key'] ||
                $menu['route_path'] !== $source['route_path'] || $menu['status'] !== 'active' ||
                (bool) $menu['is_disable'] ||
                !in_array('platform-web', json_decode((string) $menu['client_keys_json'], true, 32, JSON_THROW_ON_ERROR), true)) {
                throw $this->invalid('PLATFORM_ROLE_MENU_CATALOG_DRIFT');
            }
        }
    }

    private function invalid(string $code): AdminAccessException
    {
        return AdminAccessException::invalid($code, 'The registered Platform role node/API source is unavailable, invalid or stale.');
    }
}
