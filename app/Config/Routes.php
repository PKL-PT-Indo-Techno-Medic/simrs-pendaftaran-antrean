<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->get('api/health-db', 'Api\HealthController::index');
$routes->group('api/v1', static function ($routes) {
    $routes->post('auth/login', 'Api\AuthController::login');

    $routes->get('auth/me', 'Api\AuthController::me', ['filter' => 'jwt']);
    $routes->post('auth/logout', 'Api\AuthController::logout', ['filter' => 'jwt']);

    $routes->get('admin/audit-logs', 'Api\AuthController::recentAuditLogs', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);

    $routes->post('registrations', 'Api\RegistrationController::create', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
    $routes->get('registrations', 'Api\RegistrationController::index', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->get('registrations/(:segment)', 'Api\RegistrationController::show', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
});



