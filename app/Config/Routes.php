<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// =========================================================================
// RUTE WEB UI, MASTER DATA, E-PASIEN, APM, LOKET, DISPLAY TV & LAPORAN (DEV 2)
// =========================================================================
$routes->get('/', 'Home::index');
$routes->get('display-tv', 'LoketPageController::displayTv');
$routes->get('api/display/status', 'Api\DisplayController::status');
$routes->get('api/display/stream', 'Api\DisplayController::stream');

// Autentikasi Web UI
$routes->get('login', 'AuthController::login');
$routes->post('login', 'AuthController::attemptLogin');
$routes->match(['get', 'post'], 'logout', 'AuthController::logout');
$routes->get('api/session/status', 'AuthController::sessionStatus');

// Dashboard (semua peran terautentikasi)
$routes->get('dashboard', 'DashboardController::index', ['filter' => 'web_auth']);

// Portal E-Pasien (PASIEN, ADMIN, ADMISI) -> memanggil API Subsistem A
$routes->group('', ['filter' => 'web_auth:ADMIN,ADMISI,PASIEN'], static function (RouteCollection $routes) {
    $routes->get('e-pasien', 'PortalController::index');
    $routes->get('e-pasien/status', 'PortalController::status');
    // Tiket Aktif & Posisi Antrean Real-Time E-Pasien (Web Session / Fetch Polling)
    $routes->get('api/e-pasien/tiket-aktif', 'Api\EPasienTicketController::activeTicket');
});
$routes->group('api/portal', ['filter' => 'web_auth:ADMIN,ADMISI,PASIEN'], static function (RouteCollection $routes) {
    $routes->get('slots', 'Api\PortalApiController::slots');
    $routes->post('booking', 'Api\PortalApiController::booking');
    $routes->get('status', 'Api\PortalApiController::status');
    $routes->post('cancel', 'Api\PortalApiController::cancel');
});

// Kios APM 4-Langkah NFR-06 (APM_KIOSK, ADMIN, ADMISI) -> memanggil API Subsistem A
$routes->get('apm', 'ApmController::index', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK']);
$routes->group('api/apm', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK'], static function (RouteCollection $routes) {
    $routes->post('lookup', 'Api\ApmApiController::lookup');
    $routes->post('checkin', 'Api\ApmApiController::checkin');
});

// Riwayat & Laporan Terfilter (ADMIN & ADMISI)
$routes->get('laporan', 'LaporanController::index', ['filter' => 'web_auth:ADMIN,ADMISI']);
$routes->group('api/laporan', ['filter' => 'web_auth:ADMIN,ADMISI'], static function (RouteCollection $routes) {
    $routes->get('kunjungan', 'Api\LaporanApiController::kunjungan');
    $routes->get('task-compliance', 'Api\LaporanApiController::taskCompliance');
    $routes->get('rekap', 'Api\LaporanApiController::rekap');
    $routes->get('export', 'Api\LaporanApiController::export');
});

// Cetak Perangkat Eksternal (Thermal 58/80mm & SEP A5/A4)
$routes->group('cetak', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK,PASIEN'], static function (RouteCollection $routes) {
    $routes->get('thermal/(:segment)', 'PrintController::thermal/$1');
    $routes->get('sep/(:segment)', 'PrintController::sep/$1');
});
$routes->get('api/cetak/thermal/(:segment)/escpos', 'PrintController::thermalEscPos/$1', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK']);

// Kios Ambil Tiket Antrean Loket (ADMIN, ADMISI, APM_KIOSK) -> Hook Task ID 1
$routes->get('antrean-tiket', 'LoketPageController::tiket', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK']);
$routes->post('api/loket/tiket', 'Api\AntreanLoketController::ambilTiket', ['filter' => 'web_auth:ADMIN,ADMISI,APM_KIOSK']);

// Meja Kerja Admisi & Loket Eskalasi BPJS (ADMIN & ADMISI) -> Hook Task ID 2
$routes->get('admisi', 'LoketPageController::admisi', ['filter' => 'web_auth:ADMIN,ADMISI']);
$routes->group('api/loket', ['filter' => 'web_auth:ADMIN,ADMISI'], static function (RouteCollection $routes) {
    $routes->get('antrean', 'Api\AntreanLoketController::index');
    $routes->post('panggil', 'Api\AntreanLoketController::panggil');
    $routes->patch('(:num)/panggil-ulang', 'Api\AntreanLoketController::panggilUlang/$1');
    $routes->patch('(:num)/lewat', 'Api\AntreanLoketController::lewat/$1');
    $routes->patch('(:num)/selesai', 'Api\AntreanLoketController::selesai/$1');
    $routes->post('eskalasi-registrasi', 'Api\AntreanLoketController::eskalasiRegistrasi');
});

// Manajemen Pasien (ADMIN & ADMISI)
$routes->get('pasien', 'PasienPageController::index', ['filter' => 'web_auth:ADMIN,ADMISI']);
$routes->group('api/pasien', ['filter' => 'web_auth:ADMIN,ADMISI'], static function (RouteCollection $routes) {
    $routes->get('/', 'Api\PasienController::index');
    $routes->get('search', 'Api\PasienController::search');
    $routes->get('next-no-rm', 'Api\PasienController::nextNoRm');
    $routes->get('(:num)', 'Api\PasienController::show/$1');
    $routes->post('/', 'Api\PasienController::create');
    $routes->put('(:num)', 'Api\PasienController::update/$1');
    $routes->patch('(:num)/status', 'Api\PasienController::toggleStatus/$1');
});

// Pembacaan Jadwal & Kuota untuk ADMIN & ADMISI
$routes->group('api/admin', ['filter' => 'web_auth:ADMIN,ADMISI'], static function (RouteCollection $routes) {
    $routes->get('jadwal-dokter', 'Api\Admin\JadwalDokterController::index');
    $routes->get('kuota-harian', 'Api\Admin\KuotaHarianController::index');
});

// Panel Web Admin (khusus role ADMIN)
$routes->group('admin', ['filter' => 'web_auth:ADMIN'], static function (RouteCollection $routes) {
    $routes->get('master/poliklinik', 'Admin\MasterPageController::poliklinik');
    $routes->get('master/dokter', 'Admin\MasterPageController::dokter');
    $routes->get('master/penjamin', 'Admin\MasterPageController::penjamin');
    $routes->get('master/loket', 'Admin\MasterPageController::loket');
    $routes->get('jadwal-dokter', 'Admin\MasterPageController::jadwalDokter');
    $routes->get('kuota-harian', 'Admin\MasterPageController::kuotaHarian');
    $routes->get('configs', 'Admin\MasterPageController::configs');
    $routes->get('users', 'Admin\MasterPageController::users');
    $routes->get('monitoring', 'Admin\MonitoringController::index');
});

// REST API Admin Web (khusus role ADMIN)
$routes->group('api/admin', ['filter' => 'web_auth:ADMIN'], static function (RouteCollection $routes) {
    // Poliklinik
    $routes->get('poliklinik', 'Api\Admin\PoliklinikController::index');
    $routes->get('poliklinik/(:num)', 'Api\Admin\PoliklinikController::show/$1');
    $routes->post('poliklinik', 'Api\Admin\PoliklinikController::create');
    $routes->put('poliklinik/(:num)', 'Api\Admin\PoliklinikController::update/$1');
    $routes->patch('poliklinik/(:num)/status', 'Api\Admin\PoliklinikController::toggleStatus/$1');

    // Dokter
    $routes->get('dokter', 'Api\Admin\DokterController::index');
    $routes->get('dokter/(:num)', 'Api\Admin\DokterController::show/$1');
    $routes->post('dokter', 'Api\Admin\DokterController::create');
    $routes->put('dokter/(:num)', 'Api\Admin\DokterController::update/$1');
    $routes->patch('dokter/(:num)/status', 'Api\Admin\DokterController::toggleStatus/$1');

    // Penjamin
    $routes->get('penjamin', 'Api\Admin\PenjaminController::index');
    $routes->get('penjamin/(:num)', 'Api\Admin\PenjaminController::show/$1');
    $routes->post('penjamin', 'Api\Admin\PenjaminController::create');
    $routes->put('penjamin/(:num)', 'Api\Admin\PenjaminController::update/$1');
    $routes->patch('penjamin/(:num)/status', 'Api\Admin\PenjaminController::toggleStatus/$1');

    // Loket Admisi
    $routes->get('loket', 'Api\Admin\LoketAdmisiController::index');
    $routes->get('loket/(:num)', 'Api\Admin\LoketAdmisiController::show/$1');
    $routes->post('loket', 'Api\Admin\LoketAdmisiController::create');
    $routes->put('loket/(:num)', 'Api\Admin\LoketAdmisiController::update/$1');
    $routes->patch('loket/(:num)/status', 'Api\Admin\LoketAdmisiController::toggleStatus/$1');

    // System Configs
    $routes->get('configs', 'Api\Admin\SystemConfigController::index');
    $routes->post('configs', 'Api\Admin\SystemConfigController::create');
    $routes->put('configs/batch', 'Api\Admin\SystemConfigController::batchUpdate');
    $routes->put('configs/(:num)', 'Api\Admin\SystemConfigController::update/$1');

    // Roles & Users
    $routes->get('roles', 'Api\Admin\UserController::roles');
    $routes->get('users', 'Api\Admin\UserController::index');
    $routes->post('users', 'Api\Admin\UserController::create');
    $routes->put('users/(:num)', 'Api\Admin\UserController::update/$1');
    $routes->patch('users/(:num)/status', 'Api\Admin\UserController::toggleStatus/$1');
    $routes->patch('users/(:num)/password', 'Api\Admin\UserController::resetPassword/$1');

    // Jadwal Dokter (mutasi khusus ADMIN)
    $routes->post('jadwal-dokter', 'Api\Admin\JadwalDokterController::create');
    $routes->put('jadwal-dokter/(:num)', 'Api\Admin\JadwalDokterController::update/$1');
    $routes->patch('jadwal-dokter/(:num)/status', 'Api\Admin\JadwalDokterController::toggleStatus/$1');

    // Kuota Harian Generator & Kontrol Slot (khusus ADMIN)
    $routes->post('kuota-harian/generate', 'Api\Admin\KuotaHarianController::generate');
    $routes->patch('kuota-harian/(:num)/slot', 'Api\Admin\KuotaHarianController::updateSlot/$1');

    // Monitoring Admin: AUDIT_LOGS & BRIDGING_LOGS + Retry
    $routes->get('monitoring/audit-logs', 'Api\Admin\MonitoringApiController::auditLogs');
    $routes->get('monitoring/bridging-logs', 'Api\Admin\MonitoringApiController::bridgingLogs');
    $routes->post('monitoring/bridging-logs/(:num)/retry', 'Api\Admin\MonitoringApiController::retryBridging/$1');
});

// =========================================================================
// WEB SERVICE RESMI BPJS MOBILE JKN (WS RS ANTROL V2)
// =========================================================================
$routes->group('api/ws-bpjs', static function (RouteCollection $routes) {
    $routes->get('token', 'Api\MjknWebhookController::token');
    $routes->post('antrean', 'Api\MjknWebhookController::ambilAntrean');
    $routes->post('antrean/status', 'Api\MjknWebhookController::sisaAntrean');
    $routes->post('antrean/batal', 'Api\MjknWebhookController::batalAntrean');
    $routes->post('antrean/checkin', 'Api\MjknWebhookController::checkIn');
});

// =========================================================================
// 2. RUTE CORE API ENGINE, AUTH JWT, TRANSAKSI & BRIDGING BPJS (DEV 1)
// =========================================================================
$routes->get('api/health-db', 'Api\HealthController::index');

$routes->group('api/v1', static function ($routes) {
    // --- Langkah 1: Auth JWT, RBAC & Audit Logs ---
    $routes->post('auth/login', 'Api\AuthController::login');
    $routes->get('auth/me', 'Api\AuthController::me', ['filter' => 'jwt']);
    $routes->post('auth/logout', 'Api\AuthController::logout', ['filter' => 'jwt']);
    $routes->get('admin/audit-logs', 'Api\AuthController::recentAuditLogs', [
        'filter' => ['jwt', 'rbac:ADMIN'],
    ]);

    // --- Langkah 2: Engine Reservasi Multi-Channel & Concurrency Kuota ---
    $routes->post('registrations', 'Api\RegistrationController::create', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
    $routes->get('registrations', 'Api\RegistrationController::index', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI'],
    ]);
    $routes->get('registrations/(:segment)', 'Api\RegistrationController::show/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);
    $routes->get('registrations/(:segment)/live-status', 'Api\EPasienTicketController::activeTicket/$1', [
        'filter' => ['jwt', 'rbac:ADMIN,ADMISI,APM_KIOSK,PASIEN'],
    ]);

    // --- Langkah 3: State Machine Check-in, Pembatalan Atomik & Merge Pasien ---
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

    // --- Langkah 4: Bridging BPJS VClaim V2, Antrol Task Sequencer & SATUSEHAT ---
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

    // --- Langkah 5: Monitoring Bridging Error Logs & Manual/Batch Auto-Retry ---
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
