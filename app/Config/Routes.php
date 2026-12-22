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
    $routes->get('registrations/(:segment)', 'Api\RegistrationController::show/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);

    $routes->post('registrations/(:segment)/checkin', 'Api\RegistrationController::checkIn/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('registrations/(:segment)/cancel', 'Api\RegistrationController::cancel/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,PASIEN'],
    ]);
    $routes->patch('registrations/(:segment)/status', 'Api\RegistrationController::updateStatus/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);

    $routes->post('patients/merge', 'Api\PatientController::merge', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->get('patients/(:num)', 'Api\PatientController::show/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);

    $routes->get('bridging/vclaim/peserta/(:segment)', 'Api\BridgingController::cekPeserta/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('bridging/vclaim/sep', 'Api\BridgingController::insertSep', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->post('bridging/vclaim/sep/(:segment)/cancel', 'Api\BridgingController::cancelSep/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->post('bridging/antrol/task', 'Api\BridgingController::pushTask', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK'],
    ]);
    $routes->get('bridging/antrol/task/(:segment)', 'Api\BridgingController::taskTimeline/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->post('bridging/satusehat/patients/(:num)/sync', 'Api\BridgingController::syncSatuSehatPatient/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);

    $routes->get('admin/bridging-logs', 'Api\BridgingAdminController::index', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
    $routes->post('admin/bridging-logs/(:num)/retry', 'Api\BridgingAdminController::retrySingle/$1', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
    $routes->post('admin/bridging/retry-batch', 'Api\BridgingAdminController::retryBatch', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);
});



