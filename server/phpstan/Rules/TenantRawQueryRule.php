<?php

declare(strict_types=1);

namespace PeanutAdmin\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags raw think\facade\Db::table()/name()/query()/execute() calls in tenant/module layers
 * unless targeting explicitly allowlisted platform-global tables.
 *
 * @implements Rule<StaticCall>
 */
final class TenantRawQueryRule implements Rule
{
    private const EXACT_GLOBAL_TABLES = [
        'information_schema.columns',
        'information_schema.tables',
        'migrations',
        'module_installation',
        // Instance-wide tables defined by the Ops installation migration.
        'ops_backup_evidence',
        'ops_maintenance_window',
        'ops_module_execution',
        'ops_module_request',
        'ops_restore_evidence',
        'ops_task',
        'ops_upgrade_execution',
        'ops_upgrade_step',
        'permission',
        // Global catalog and identity tables without a tenant_id column.
        'account',
        'credential',
        'permission_api',
        'plan',
        'plan_menu',
        'plan_api_entitlement',
        'plan_node_capability',
        // Instance catalogs shared by tenant role assignments.
        'tenant_core_api',
        'tenant_default_member_api',
        'tenant_direct_operation',
        'tenant_node_capability',
        'tenant_public_role_node_config',
        'tenant_standalone_api',
        'plan_permission',
        'setting_definition',
        'system_api',
        'system_dict_data',
        'system_dict_type',
        'system_menu',
        'storage_account',
        'file_delivery_nonce',
        'tenant',
        'platform_audit_event',
        'platform_operator',
        'platform_operator_role',
        'platform_role',
        // Instance-wide Platform authorization source and direct grants. Their
        // Identity schema has no tenant_id and references Platform roles only.
        'platform_role_authorization_source',
        'platform_role_direct_state',
        'platform_role_node',
        'platform_role_node_api',
        'platform_role_permission',
    ];

    private const GUARDED_METHODS = [
        'table',
        'name',
        'query',
        'execute',
    ];

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->class instanceof Name || !$node->name instanceof Identifier) {
            return [];
        }

        $class = ltrim($node->class->toString(), '\\');
        if ($class !== 'think\facade\Db' && $class !== 'think\Db') {
            return [];
        }

        $method = $node->name->toString();
        if (!in_array($method, self::GUARDED_METHODS, true)) {
            return [];
        }

        $file = str_replace('\\', '/', $scope->getFile());
        if (!str_contains($file, '/app/modules/')
            && !str_contains($file, '/app/adminapi/')
            && !str_contains($file, '/app/api/')) {
            return [];
        }

        if ($method === 'table' || $method === 'name') {
            $firstArg = $node->args[0]->value ?? null;
            if ($firstArg instanceof String_
                && preg_match('/^([a-z0-9_.]+)(?:\s+(?:as\s+)?[a-z_][a-z0-9_]*)?$/Di', trim($firstArg->value), $match)) {
                $table = strtolower($match[1]);
                if (str_starts_with($table, 'pa_')) {
                    $table = substr($table, 3);
                }
                if (in_array($table, self::EXACT_GLOBAL_TABLES, true)) {
                    return [];
                }
            }
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Raw %s::%s() call in tenant/module scope. Use TenantModel, DeclarativeQueryBuilder, or a tenant-scoped repository.',
                $class,
                $method,
            ))
                ->identifier('peanut.rawDbQuery')
                ->build(),
        ];
    }
}
