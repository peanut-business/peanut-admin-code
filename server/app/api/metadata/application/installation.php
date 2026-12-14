<?php

declare(strict_types=1);

$h = require __DIR__ . '/common.php';
$ref = $h['ref'];
$error = $h['error'];
$jsonBody = $h['jsonBody'];
$success = $h['success'];
$operation = $h['operation'];

$dynamicMap = ['type' => 'object', 'additionalProperties' => $ref('ApplicationDynamicValue')];
$nullableDynamicMap = ['type' => 'object', 'additionalProperties' => $ref('ApplicationDynamicValue'), 'nullable' => true];
$moduleKey = ['type' => 'string', 'pattern' => '^peanut\.[a-z][a-z0-9-]*$'];
$officialModule = [
    'type' => 'object', 'additionalProperties' => false,
    'required' => ['key', 'label', 'description', 'required', 'default'],
    'properties' => [
        'key' => $moduleKey,
        'label' => ['type' => 'string'], 'description' => ['type' => 'string'],
        'required' => ['type' => 'boolean'], 'default' => ['type' => 'boolean'],
    ],
];
$schemas = [
    'InstallationApplicationIdentity' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['slug', 'edition', 'version', 'package_identity', 'name'],
        'properties' => [
            'slug' => ['type' => 'string'],
            'edition' => ['type' => 'string', 'enum' => ['standalone', 'multi-tenant']],
            'version' => ['type' => 'string'],
            'package_identity' => ['type' => 'string'],
            'name' => ['type' => 'string'],
        ],
    ],
    'InstallationConfigurationStatus' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['state', 'code', 'configured', 'application'],
        'properties' => [
            'state' => ['type' => 'string', 'enum' => ['unconfigured', 'pending', 'configured', 'blocked', 'installed']],
            'code' => ['type' => 'string'],
            'configured' => ['type' => 'boolean'],
            'application' => $ref('InstallationApplicationIdentity'),
            'app_environments' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['development', 'production']]],
            'database' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['host', 'port', 'database'],
                'properties' => array_fill_keys(['host', 'port', 'database'], ['type' => 'string']),
                'description' => '当前生效的本地数据库连接地址、端口及库名。',
            ],
        ],
    ],
    'InstallationConfigureRequest' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['app_env'],
        'properties' => [
            'app_env' => ['type' => 'string', 'enum' => ['development', 'production']],
            'database_source' => ['type' => 'string', 'enum' => ['bundled', 'existing'], 'default' => 'bundled'],
            'database_name' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_]{0,64}$'],
            'database_host' => ['type' => 'string', 'description' => '已有数据库主机。'],
            'database_port' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'default' => 3306],
            'database_user' => ['type' => 'string', 'description' => '已有普通数据库账号，不修改账号或权限。'],
            'database_password' => ['type' => 'string', 'writeOnly' => true, 'format' => 'password'],
            'platform_hosts' => ['type' => 'string'],
        ],
        'description' => 'bundled 生成内置数据库账号；existing 使用普通主机、端口、库名和已有账号。仅发布私有配置，不连接、建库或授权；实际权限由后续 PDO 检查。多租户必须提供 Platform Host。',
    ],
    'InstallationConfigureResult' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['state', 'code', 'restart_required', 'application', 'app_env', 'database_name'],
        'properties' => [
            'state' => ['type' => 'string', 'enum' => ['pending', 'configured']],
            'code' => ['type' => 'string', 'enum' => ['INSTALL_CONFIGURATION_PENDING', 'INSTALL_CONFIGURATION_COMPLETED']],
            'restart_required' => ['type' => 'boolean'],
            'application' => $ref('InstallationApplicationIdentity'),
            'app_env' => ['type' => 'string'],
            'database_name' => ['type' => 'string'],
        ],
    ],
    'InstallationStatus' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['mode', 'deployment_mode', 'tenant_bootstrap', 'preflight', 'official_modules', 'state', 'code', 'retryable', 'health'],
        'properties' => [
            'mode' => ['type' => 'string', 'enum' => ['guided', 'automatic']],
            'deployment_mode' => ['type' => 'string', 'enum' => ['standalone', 'multi-tenant']],
            'tenant_bootstrap' => [
                'type' => 'object', 'additionalProperties' => false,
                'required' => ['kind', 'code', 'tenant_identity', 'rbac', 'execution_context', 'module_lifecycle'],
                'properties' => array_fill_keys(['kind', 'code', 'tenant_identity', 'rbac', 'execution_context', 'module_lifecycle'], ['type' => 'string']),
            ],
            'preflight' => [
                'type' => 'object', 'additionalProperties' => $ref('ApplicationDynamicValue'),
                'required' => ['status', 'code', 'checks'],
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['ready', 'blocked']],
                    'code' => ['type' => 'string'],
                    'checks' => ['type' => 'array', 'items' => [
                        'type' => 'object', 'additionalProperties' => $ref('ApplicationDynamicValue'),
                        'required' => ['status', 'code'],
                        'properties' => ['status' => ['type' => 'string'], 'code' => ['type' => 'string'], 'message' => ['type' => 'string']],
                    ]],
                ],
            ],
            'official_modules' => ['type' => 'array', 'items' => $officialModule],
            'official_module_selection' => ['type' => 'array', 'uniqueItems' => true, 'items' => $moduleKey],
            'resume_stage' => ['type' => 'string', 'enum' => [
                'install_modules', 'tenant_application_bootstrap', 'platform_authorization_bootstrap', 'health', 'completion_marker',
            ]],
            'resume_blocker' => ['type' => 'string'],
            'state' => ['type' => 'string', 'enum' => ['blocked', 'uninstalled', 'installed']],
            'code' => ['type' => 'string'], 'retryable' => ['type' => 'boolean'],
            'health' => $nullableDynamicMap,
            'category' => ['type' => 'string', 'enum' => ['prerequisite', 'partial', 'installed_fault', 'unknown', 'installed']],
            'stage' => ['type' => 'string'], 'reason' => ['type' => 'string'], 'remedy' => ['type' => 'string'],
            'writes' => $dynamicMap, 'safe_retry' => ['type' => 'boolean'],
            'completion_lock' => ['type' => 'string'],
            'permissions_verified' => ['type' => 'boolean'],
            'permissions_missing_or_unconfirmed' => ['type' => 'array', 'items' => ['type' => 'string']],
            'database_check' => ['type' => 'string'], 'permission_remedy' => ['type' => 'string', 'nullable' => true],
        ],
    ],
    'InstallationEntryStatus' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['installed', 'deployment_mode'],
        'properties' => [
            'installed' => ['type' => 'boolean'],
            'deployment_mode' => ['type' => 'string', 'enum' => ['standalone', 'multi-tenant']],
        ],
    ],
    'InstallationExecuteRequest' => [
        'type' => 'object', 'additionalProperties' => false,
        'anyOf' => [['required' => ['admin_email', 'admin_password']], ['required' => ['official_modules']]],
        'properties' => [
            'admin_email' => ['type' => 'string', 'format' => 'email'],
            'admin_password' => ['type' => 'string', 'description' => 'New password: effective UTF-8 byte bounds from getPasswordPolicy.'],
            'platform_email' => ['type' => 'string', 'format' => 'email'],
            'platform_password' => ['type' => 'string', 'description' => 'New password: effective UTF-8 byte bounds from getPasswordPolicy.'],
            'official_modules' => ['type' => 'array', 'uniqueItems' => true, 'items' => $moduleKey],
        ],
        'description' => '首次安装要求 admin_email 和 admin_password。多租户另需平台凭据，单租户不传平台凭据。仅 INSTALL_RESUME_READY 时可只传原 official_module_selection 对应的 official_modules，续装不修改账号。',
    ],
    'InstallationResult' => [
        'type' => 'object', 'additionalProperties' => false,
        'required' => ['state', 'code', 'deployment_mode', 'installation_receipt', 'migration', 'modules', 'health'],
        'properties' => [
            'state' => ['type' => 'string', 'enum' => ['installed']],
            'code' => ['type' => 'string', 'enum' => ['INSTALL_COMPLETED']],
            'deployment_mode' => ['type' => 'string', 'enum' => ['standalone', 'multi-tenant']],
            'installation_receipt' => [
                'type' => 'object', 'required' => ['path', 'sha256', 'database'],
                'properties' => [
                    'path' => ['type' => 'string'], 'sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                    'database' => $dynamicMap,
                ],
            ],
            'migration' => $dynamicMap,
            'modules' => [
                'type' => 'object', 'additionalProperties' => $ref('ApplicationDynamicValue'),
                'required' => ['operations', 'license'],
                'properties' => [
                    'operations' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['key', 'operation'], 'properties' => ['key' => ['type' => 'string'], 'operation' => ['type' => 'string']]]],
                    'license' => $dynamicMap,
                ],
            ],
            'health' => $dynamicMap,
        ],
    ],
];

$paths = [
    '/installapi/v1/installation/page' => ['get' => $operation(
        'getInstallPage', 'Installation', [
            '200' => ['description' => 'Uninstalled instance installer document.', 'content' => ['text/html' => ['schema' => ['type' => 'string']]]],
            '404' => ['description' => 'Physical completion lock exists; the HTML response body is empty.',
                'content' => ['text/html' => ['schema' => ['type' => 'string', 'maxLength' => 0]]]],
        ], description: 'PHP owner checks the original completion lock before serving HTML; no private state is mounted into Nginx.',
    )],
    '/installapi/v1/installation/environment' => ['get' => $operation(
        'getInstallEnvironment', 'Installation', ['200' => $success($dynamicMap), '503' => $error],
        description: '配置前只读环境检查；不连接数据库、不写配置或安装身份。',
    )],
    '/installapi/v1/installation/database-check' => ['get' => $operation(
        'checkInstallDatabase', 'Installation', ['200' => $success($ref('InstallationStatus')), '503' => $error],
        description: '只读连接、空库、身份和精确有效权限检查；未知权限不视为通过。执行安装前服务器重复检查。',
    )],
    '/installapi/v1/installation/password-policy' => ['get' => $operation(
        'getPasswordPolicy',
        'Installation',
        ['200' => $success([
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['minimum_length', 'maximum_length', 'length_unit', 'require_uppercase', 'require_lowercase', 'require_digit', 'require_special'],
            'properties' => [
                'minimum_length' => ['type' => 'integer', 'minimum' => 1],
                'maximum_length' => ['type' => 'integer', 'minimum' => 1],
                'length_unit' => ['type' => 'string', 'enum' => ['utf8_bytes']],
                'require_uppercase' => ['type' => 'boolean'],
                'require_lowercase' => ['type' => 'boolean'],
                'require_digit' => ['type' => 'boolean'],
                'require_special' => ['type' => 'boolean'],
            ],
        ])],
        description: 'Public effective password requirements from the native container binding; lengths count UTF-8 bytes, character requirements use ASCII letters, digits and printable punctuation excluding space. Available before and after installation; no credentials are returned.',
    )],
    '/installapi/v1/installation/configuration' => ['get' => $operation(
        'getInstallationConfiguration',
        'Installation',
        ['200' => $success($ref('InstallationConfigurationStatus')), '503' => $error],
        description: '只读首次实例配置状态。优先使用当前生效的本地连接；响应不包含数据库账号或密码。',
    )],
    '/installapi/v1/installation/configure' => ['post' => $operation(
        'configureInstallation',
        'Installation',
        ['200' => $success($ref('InstallationConfigureResult')), '403' => $error, '409' => $error, '422' => $error, '503' => $error],
        requestBody: $jsonBody($ref('InstallationConfigureRequest')),
        errors: [
            'INSTALL_REQUEST_ORIGIN_INVALID', 'INSTALL_SETUP_TOKEN_INVALID',
            'INSTALL_CONFIGURATION_INPUT_INVALID', 'INSTALL_CONFIGURATION_TARGET_INVALID',
            'INSTALL_CONFIGURATION_DATABASE_INVALID', 'INSTALL_CONFIGURATION_HOSTS_REQUIRED',
            'INSTALL_CONFIGURATION_HOSTS_INVALID', 'INSTALL_CONFIGURATION_STATE_UNAVAILABLE',
            'INSTALL_CONFIGURATION_IN_PROGRESS', 'INSTALL_CONFIGURATION_ALREADY_PRESENT',
            'INSTALL_CONFIGURATION_ENV_INVALID',
        ],
        description: '仅同源首次配置；Authorization Bearer 使用一次性 setup token。创建私有配置，或补齐普通本地配置中缺失的数据库连接，不修改发行 identity。',
    )],
    '/installapi/v1/installation/status' => ['get' => $operation(
        'getInstallationStatus',
        'Installation',
        ['200' => $success($ref('InstallationStatus')), '503' => $error],
        description: '只读安装状态与 preflight；不会执行数据库安装。',
    )],
    '/installapi/v1/installation/entry-status' => ['get' => $operation(
        'getInstallationEntryStatus',
        'Installation',
        ['200' => $success($ref('InstallationEntryStatus'))],
        description: '只读取物理安装完成锁和部署模式，供正常前端入口判断；不运行安装预检。',
    )],
    '/installapi/v1/installation/execute' => ['post' => $operation(
        'executeGuidedInstallation',
        'Installation',
        ['200' => $success($ref('InstallationResult')), '403' => $error, '409' => $error, '422' => $error, '503' => $error],
        requestBody: $jsonBody($ref('InstallationExecuteRequest')),
        errors: [
            'INSTALL_REQUEST_ORIGIN_INVALID', 'INSTALL_GUIDED_MODE_DISABLED', 'INSTALL_SETUP_TOKEN_INVALID',
            'INSTALL_ALREADY_COMPLETED', 'INSTALL_PREFLIGHT_BLOCKED', 'INSTALL_DATABASE_UNAVAILABLE',
            'INSTALL_COMPLETION_LOCK_INVALID', 'INSTALL_COMPLETION_LOCK_MISSING',
            'INSTALL_LOCKED_DATABASE_UNAVAILABLE', 'INSTALL_LOCKED_DATABASE_MISMATCH',
            'INSTALL_STATE_MIGRATION_PENDING', 'INSTALL_STATE_MIGRATION_REQUIRED',
            'INSTALL_PARTIAL_STATE_REQUIRES_REBUILD', 'INSTALL_EXECUTION_FAILED', 'INSTALL_STATE_UNAVAILABLE',
            'INSTALL_EXECUTION_IN_PROGRESS', 'INSTALL_INPUT_INVALID', 'INSTALL_MODULE_SELECTION_INVALID',
            'INSTALL_IDENTITY_INVALID', 'INSTALL_RESUME_SELECTION_MISMATCH',
        ],
        description: '仅同源 guided 安装；Authorization Bearer 是一次性部署 setup token，不是 Platform/Tenant 会话。',
    )],
];

return ['paths' => $paths, 'components' => ['schemas' => $schemas]];
