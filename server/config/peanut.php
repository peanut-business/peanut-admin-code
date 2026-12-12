<?php

declare(strict_types=1);

$developmentProxyProof = (string) env('PEANUT_DEV_HTTPS_PROXY_PROOF', '');
$suppliedDevelopmentProxyProof = $_SERVER['HTTP_X_PEANUT_DEV_HTTPS_PROOF'] ?? null;

$defaults = [
    // New credentials only; lengths count UTF-8 bytes. Existing login credentials are unaffected.
    'password' => [
        'minimum_length' => 6,
        'maximum_length' => 32,
        'require_uppercase' => false, // ASCII A-Z
        'require_lowercase' => false, // ASCII a-z
        'require_digit' => false, // ASCII 0-9
        'require_special' => false, // Printable ASCII punctuation, excluding space
    ],
    // Contract or base class => application implementation class.
    'bindings' => [],
    // ThinkPHP Service classes in registration order.
    'services' => [],
    // 稳定 override key => 实现 AdminPermissionPolicy 的应用类。
    'overrides' => [],
    // module_key => [setting_key => value]; DB deployment/tenant/target values take precedence.
    // Use env() for deployment secrets; keep real credentials out of Module packages.
    'settings' => [],
    'environment' => env('APP_ENV', 'production'),
    'development_admin_session' => env('APP_ENV', '') === 'development'
        && env('PEANUT_DEV_ADMIN_LONG_SESSION', '') === 'enabled'
        && (($_SERVER['HTTPS'] ?? '') === 'on'
            || (($_SERVER['PEANUT_VERIFIED_FORWARDED_HTTPS'] ?? '') === '1'
                && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
                && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
                && preg_match('/^[a-f0-9]{64}$/D', $developmentProxyProof) === 1
                && is_string($suppliedDevelopmentProxyProof)
                && hash_equals($developmentProxyProof, $suppliedDevelopmentProxyProof)))
        && preg_match('/^(?:[a-z0-9-]+\.)+peanut\.test(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '') === 1
            ? ['refresh_seconds' => 86400, 'renewal_grace_seconds' => 86400, 'idle_seconds' => 172800]
            : [],
    // Explicit source APP development opt-in; does not grant generator API permissions.
    'module_author_generator' => [
        'enabled' => false,
        'tenant_id' => null,
        'member_id' => null,
        'account_id' => null,
    ],
    'demo' => [
        'enabled' => env('PEANUT_DEMO_MODE', 'disabled') === 'enabled',
        'admin_email' => env('PEANUT_DEMO_ADMIN_EMAIL', ''),
        'platform_email' => env('PEANUT_DEMO_PLATFORM_EMAIL', ''),
        'tenant_a_email' => env('PEANUT_DEMO_TENANT_A_EMAIL', ''),
        'tenant_b_email' => env('PEANUT_DEMO_TENANT_B_EMAIL', ''),
        'tenant_a_host' => env('PEANUT_DEMO_TENANT_A_HOST', ''),
        'tenant_b_host' => env('PEANUT_DEMO_TENANT_B_HOST', ''),
        'shared_password' => env('PEANUT_DEMO_SHARED_PASSWORD', ''),
    ],
    'settings_secrets' => [
        'keys' => env('PEANUT_SETTINGS_SECRET_KEYS', ''),
        'active_key_id' => env('PEANUT_SETTINGS_ACTIVE_SECRET_KEY_ID', ''),
    ],
    'storage_credential_master_key' => env('PEANUT_STORAGE_CREDENTIAL_MASTER_KEY', ''),
    'installation' => [
        'mode' => env('PEANUT_INSTALLATION_MODE', 'automatic'),
        'setup_token' => env('PEANUT_INSTALLATION_SETUP_TOKEN', ''),
    ],
];

$applicationConfig = __DIR__ . '/local/peanut.php';

return is_file($applicationConfig)
    ? array_replace_recursive($defaults, require $applicationConfig)
    : $defaults;
