<?php

declare(strict_types=1);

use app\adminapi\controller\auth\TenantSessionController;
use app\platform\controller\TenantOwnerInvitationPublicController;
use app\platform\http\middleware\PlatformHostMiddleware;
use think\facade\Route;

if (($peanutRouteApplication ?? null) !== 'adminapi') {
    return;
}

// Multi-tenant Admin session boundary. Core owns selection challenges and atomic old-session revocation.
Route::post('v1/auth/tenant-session/login', [TenantSessionController::class, 'login']);
Route::post('v1/auth/tenant-session/select', [TenantSessionController::class, 'select']);
Route::post('v1/auth/tenant-session/switch-challenge', [TenantSessionController::class, 'switchChallenge']);
Route::post('v1/auth/tenant-session/refresh', [TenantSessionController::class, 'refresh']);
Route::post('v1/auth/tenant-session/logout', [TenantSessionController::class, 'logout']);
Route::get('v1/tenant-owner-invitation-public/inspect', [TenantOwnerInvitationPublicController::class, 'inspect'])
    ->middleware(PlatformHostMiddleware::class);
Route::post('v1/tenant-owner-invitation-public/accept', [TenantOwnerInvitationPublicController::class, 'accept'])
    ->middleware(PlatformHostMiddleware::class);
