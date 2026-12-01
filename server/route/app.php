<?php

declare(strict_types=1);

use app\adminapi\controller\auth\LoginController;
use app\installation\controller\InstallationController;
use think\facade\Route;

if (($peanutRouteApplication ?? null) === 'installation') {
    Route::get('v1/installation/page', [InstallationController::class, 'page']);
    Route::get('v1/installation/environment', [InstallationController::class, 'environment']);
    Route::get('v1/installation/database-check', [InstallationController::class, 'databaseCheck']);
    Route::get('v1/installation/password-policy', [InstallationController::class, 'passwordPolicy']);
    Route::get('v1/installation/configuration', [InstallationController::class, 'configuration']);
    Route::post('v1/installation/configure', [InstallationController::class, 'configure']);
    Route::get('v1/installation/status', [InstallationController::class, 'status']);
    Route::get('v1/installation/entry-status', [InstallationController::class, 'entryStatus']);
    Route::post('v1/installation/execute', [InstallationController::class, 'execute']);
}

if (($peanutRouteApplication ?? null) === 'adminapi') {
    Route::post('v1/auth/login/login', [LoginController::class, 'login']);
    Route::post('v1/auth/login/logout', [LoginController::class, 'logout']);
}
