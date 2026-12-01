<?php

declare(strict_types=1);

/**
 * Versioned exceptions to the default-deny Tenant Admin API policy.
 *
 * Permission-protected adminapi routes are deliberately not listed here:
 * their exact normalized path must exist as an enabled pa_system_menu.perms
 * node. Keep both exception sets small and method-specific.
 */
return [
    'version' => 1,
    'public' => [
        'POST adminapi/v1/auth/login/login',
        'POST adminapi/v1/auth/login/logout',
        'POST adminapi/v1/auth/tenant-session/login',
        'POST adminapi/v1/auth/tenant-session/select',
        'POST adminapi/v1/auth/tenant-session/switch-challenge',
        'POST adminapi/v1/auth/tenant-session/logout',
    ],
    'authenticated' => [
        'GET /adminapi/v1/auth/tenant-license/detail',
        // File resolves its operation and current Document/File policy inside the use case.
        'POST adminapi/v1/file/file/resolve',
        'POST adminapi/v1/auth/tenant-session/info',
        'POST adminapi/v1/auth/tenant-session/menu',
        'GET adminapi/v1/auth/login/info',
        'GET adminapi/v1/auth/menu/route',
        'GET adminapi/v1/auth/admin/self',
        'POST adminapi/v1/auth/admin/edit-self',
    ],
    // Platform credentials and permission keys stay in their own audience.
    'platform_public' => [
        'POST platformapi/v1/session/login',
        'POST platformapi/v1/session/refresh',
        'POST platformapi/v1/session/logout',
    ],
    'platform_authenticated' => [
        'GET platformapi/v1/session/info',
    ],
];
