<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('api/health-db', 'Api\HealthController::index');
$routes->group('api/v1', static function ($routes) {
    // Publik (hanya login)
    $routes->post('auth/login', 'Api\AuthController::login');

    // Wajib login (semua 4 role)
    $routes->get('auth/me', 'Api\AuthController::me', ['filter' => 'jwt']);
    $routes->post('auth/logout', 'Api\AuthController::logout', ['filter' => 'jwt']);

    // Contoh proteksi RBAC ketat: HANYA ADMIN yang boleh membaca audit_logs
    $routes->get('admin/audit-logs', 'Api\AuthController::recentAuditLogs', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
});


