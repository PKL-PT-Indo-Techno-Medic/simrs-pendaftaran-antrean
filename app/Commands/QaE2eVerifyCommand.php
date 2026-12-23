<?php

namespace App\Commands;

use App\Models\AuditLogModel;
use App\Models\RegistrasiAntreanModel;
use App\Services\BridgingRetryService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

class QaE2eVerifyCommand extends BaseCommand
{
    protected $group       = 'SIMRS QA';
    protected $name        = 'qa:e2e-verify';
    protected $description = 'Pengujian E2E otomatis tersinkronisasi seluruh fitur 4 role, alur bisnis SKPL, & deteksi error 500/501.';
    protected $usage       = 'qa:e2e-verify [--base-url http://127.0.0.1:8080] [--no-seed] [--restore]';
    protected $options     = [
        '--base-url' => 'URL server lokal (default: http://127.0.0.1:8080).',
        '--no-seed'  => 'Lewati re-seed QaMasterScenarioSeeder di awal.',
        '--restore'  => 'Jalankan ulang QaMasterScenarioSeeder di akhir agar data bersih kembali untuk uji browser.',
    ];

    private BaseConnection $db;
    private string $baseUrl;
    private int $passed   = 0;
    private int $failed   = 0;
    private int $warnings = 0;
    private array $failures = [];
    private array $cookieFiles = [];

    public function run(array $params)
    {
        $this->db      = Database::connect();
        $this->baseUrl = rtrim((string) (CLI::getOption('base-url') ?: 'http://127.0.0.1:8080'), '/');
        $skipSeed      = CLI::getOption('no-seed') !== null;
        $restoreAfter  = CLI::getOption('restore') !== null;

        CLI::write('========================================================================', 'cyan');
        CLI::write('  SIMRS TITIK 1 — AUTOMATED E2E FEATURE & BUSINESS FLOW VERIFIER', 'cyan');
        CLI::write("  Target: {$this->baseUrl} | PHP " . PHP_VERSION, 'cyan');
        CLI::write('========================================================================', 'cyan');

        try {
            // FASE 0: Sinkronisasi Data & Kesiapan Server
            if (! $this->fase0SyncAndHealth($skipSeed)) {
                $this->printReport();
                return;
            }

            // Muat referensi ID dinamis dari PostgreSQL hasil QaMasterScenarioSeeder
            $ctx = $this->loadSeededContext();

            // FASE 1: Auth JWT, Session Web & RBAC 4 Role
            $auth = $this->fase1AuthAndRbac();
            if (empty($auth['tokens']['ADMIN']) || empty($auth['tokens']['PASIEN'])) {
                $this->fail('ABORT_AUTH', 'Token ADMIN/PASIEN gagal diperoleh. Hentikan pengujian lanjutan.');
                $this->printReport();
                return;
            }

            // FASE 2: Role PASIEN (E-Pasien, Kuota, Cut-Off, Batas Hari, Anti-IDOR, Batal + Task 99)
            $p2Result = $this->fase2RolePasien($ctx, $auth);

            // FASE 3: Role APM_KIOSK (Lookup, Check-in BPJS + SEP, Tiket Loket, BPJS Non-Aktif)
            $this->fase3RoleApmKiosk($ctx, $auth);

            // FASE 4: Role ADMISI (Pencarian <500ms, State Machine, Merge Pasien Mr. X -> Budi)
            $this->fase4RoleAdmisi($ctx, $auth);

            // FASE 5: Role ADMIN (Sequencer TC-06, Timeout+Retry TC-04, SATUSEHAT, Masking, Anti-Delete)
            $this->fase5RoleAdmin($ctx, $auth, $p2Result['hari_h_bpjs_booking'] ?? null);

            // FASE 6: Crawler Halaman Web Utama (Deteksi HTTP 500 / Exception)
            $this->fase6WebPagesCheck($auth);

            if ($restoreAfter) {
                CLI::newLine();
                CLI::write('[RESTORE] Menjalankan ulang QaMasterScenarioSeeder agar database bersih siap pakai...', 'yellow');
                Database::seeder()->call('QaMasterScenarioSeeder');
                CLI::write('  [OK] Database dikembalikan ke kondisi awal QaMasterScenarioSeeder.', 'green');
            }
        } finally {
            foreach ($this->cookieFiles as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }

        $this->printReport();
    }

    // =========================================================================
    // FASE 0: SINKRONISASI SEEDER & HEALTH CHECK
    // =========================================================================
    private function fase0SyncAndHealth(bool $skipSeed): bool
    {
        CLI::newLine();
        CLI::write('[FASE 0] Sinkronisasi Seeder & Kesiapan Server/Database', 'yellow');

        if (! $skipSeed) {
            if (! class_exists(\App\Database\Seeds\QaMasterScenarioSeeder::class)) {
                $this->fail('F0_SEEDER_MISSING', 'File app/Database/Seeds/QaMasterScenarioSeeder.php belum ditemukan.');
                return false;
            }
            try {
                ob_start();
                Database::seeder()->call('QaMasterScenarioSeeder');
                ob_end_clean();
                $this->pass('F0_SYNC_SEEDER', 'QaMasterScenarioSeeder berhasil disinkronkan ulang ke PostgreSQL.');
            } catch (Throwable $e) {
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
                $this->fail('F0_SYNC_SEEDER', 'Gagal menjalankan QaMasterScenarioSeeder: ' . $e->getMessage());
                return false;
            }
        }

        $health = $this->http('GET', '/api/health-db');
        if ($health['code'] === 0) {
            $this->fail('F0_SERVER_DOWN', "Server {$this->baseUrl} tidak aktif. Jalankan 'php spark serve' di terminal lain.");
            return false;
        }
        if ($health['code'] !== 200) {
            $this->fail('F0_HEALTH_DB', "GET /api/health-db gagal (HTTP {$health['code']}): {$this->snippet($health['body'])}");
            return false;
        }

        $tblCount = (int) $this->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = 'public' AND table_name != 'migrations'"
        )->getRowArray()['cnt'];

        $tblCount >= 17
            ? $this->pass('F0_HEALTH_17_TABLES', "Server aktif & {$tblCount} tabel SIMRS PostgreSQL siap.")
            : $this->fail('F0_HEALTH_17_TABLES', "Jumlah tabel hanya {$tblCount}, seharusnya 17 tabel SKPL.");

        return true;
    }

    // =========================================================================
    // FASE 1: AUTH JWT, WEB SESSION & RBAC 4 ROLE
    // =========================================================================
    private function fase1AuthAndRbac(): array
    {
        CLI::newLine();
        CLI::write('[FASE 1] Pilar Keamanan: Auth JWT, Web Session, RBAC & Brute-Force', 'yellow');

        $accounts = [
            'ADMIN'     => 'admin_rs',
            'ADMISI'    => 'admisi_01',
            'APM_KIOSK' => 'apm_lobi_01',
            'PASIEN'    => 'pasien_demo',
        ];

        $tokens  = [];
        $cookies = [];

        foreach ($accounts as $role => $username) {
            $res = $this->http('POST', '/api/v1/auth/login', [
                'username' => $username,
                'password' => 'Password123!',
            ]);
            $tok = $res['json']['data']['access_token'] ?? null;
            if ($res['code'] === 200 && $tok) {
                $tokens[$role] = $tok;
            } else {
                $this->fail("F1_JWT_{$role}", "Login JWT {$username} gagal (HTTP {$res['code']}): {$this->snippet($res['body'])}");
            }

            // Login Web Session juga agar rute Dev 2 berbasis session bisa diuji
            $cookies[$role] = $this->webLogin($username, 'Password123!');
        }

        if (count($tokens) === 4) {
            $this->pass('F1_JWT_4_ROLES', 'Login JWT sukses untuk semua 4 role (ADMIN, ADMISI, APM_KIOSK, PASIEN).');
        }

        // Cek tanpa token -> 401
        $unauth = $this->http('GET', '/api/v1/auth/me');
        $unauth['code'] === 401
            ? $this->pass('F1_UNAUTH_401', 'Akses tanpa token ditolak bersih HTTP 401.')
            : $this->fail('F1_UNAUTH_401', "Seharusnya HTTP 401, mendapat HTTP {$unauth['code']}.");

        // Cek RBAC PASIEN mencoba masuk endpoint ADMIN -> 403
        $rbacCheck = $this->http('GET', '/api/v1/admin/audit-logs', null, $this->bearer($tokens['PASIEN'] ?? ''));
        $rbacCheck['code'] === 403
            ? $this->pass('F1_RBAC_403', 'Role PASIEN diblokir HTTP 403 pada endpoint khusus ADMIN.')
            : $this->fail('F1_RBAC_403', "Kebocoran RBAC! PASIEN mendapat HTTP {$rbacCheck['code']} di /admin/audit-logs.");

        // Cek Brute-Force 6x login salah pada user dummy terpisah -> 429
        $bot  = 'qa_bruteforce_' . random_int(1000, 9999);
        $last = 0;
        for ($i = 0; $i < 6; $i++) {
            $last = $this->http('POST', '/api/v1/auth/login', ['username' => $bot, 'password' => 'Salah!'])['code'];
        }
        $last === 429
            ? $this->pass('F1_BRUTEFORCE_429', 'Rate Limiter aktif: percobaan login gagal ke-6 diblokir HTTP 429.')
            : $this->fail('F1_BRUTEFORCE_429', "Seharusnya HTTP 429 pada percobaan ke-6, mendapat HTTP {$last}.");

        return ['tokens' => $tokens, 'cookies' => $cookies];
    }

    // =========================================================================
    // FASE 2: ROLE PASIEN (BOOKING, KUOTA 409, CUT-OFF TC-02, H-5/H-30, CANCEL TC-05)
    // =========================================================================
    private function fase2RolePasien(array $ctx, array $auth): array
    {
        CLI::newLine();
        CLI::write('[FASE 2] Role PASIEN: Reservasi, Kuota Atomik, Cut-Off, H-5/H-30, Anti-IDOR & Batal', 'yellow');

        $hdrPasien        = $this->bearer($auth['tokens']['PASIEN']);
        $createdHariHBpjs = null;

        // P2-1: Daftar Normal pada Jadwal #2 (MAT, kuota JKN=1) untuk Budi (RM-0001)
        $bookNormal = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $ctx['pasien']['RM-0001']['id'],
            'jadwal_dokter_id' => $ctx['jadwal']['J2_MAT_FULL']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['BPJS']['id'],
            'tgl_periksa'      => $ctx['today'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);

        if ($bookNormal['code'] === 201 && ! empty($bookNormal['json']['data']['kode_booking'])) {
            $createdHariHBpjs = $bookNormal['json']['data']['kode_booking'];
            $kuotaNow         = (int) $this->db->table('kuota_harian')
                ->where('id', $ctx['jadwal']['J2_MAT_FULL']['kuota_id'])
                ->get()->getRowArray()['kuota_terpakai_jkn'];

            $kuotaNow === 1
                ? $this->pass('P2_1_BOOKING_NORMAL', "Daftar normal sukses HTTP 201 ({$createdHariHBpjs}) & kuota_terpakai_jkn=1 sinkron.")
                : $this->fail('P2_1_BOOKING_NORMAL', "Booking 201 tapi kuota_terpakai_jkn di DB={$kuotaNow} (seharusnya 1).");
        } else {
            $this->fail('P2_1_BOOKING_NORMAL', "Daftar normal gagal (HTTP {$bookNormal['code']}): {$this->snippet($bookNormal['body'])}");
        }

        // P2-2: Uji Kuota Habis (HTTP 409) pada Jadwal #2 untuk pasien lain (RM-0006 Eko)
        $bookFull = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $ctx['pasien']['RM-0006']['id'],
            'jadwal_dokter_id' => $ctx['jadwal']['J2_MAT_FULL']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['BPJS']['id'],
            'tgl_periksa'      => $ctx['today'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);
        $bookFull['code'] === 409
            ? $this->pass('P2_2_KUOTA_HABIS_409', 'Kuota JKN habis ditolak bersih HTTP 409 (Zero Overselling).')
            : $this->fail('P2_2_KUOTA_HABIS_409', "Seharusnya HTTP 409, mendapat HTTP {$bookFull['code']}: {$this->snippet($bookFull['body'])}");

        // P2-3: Uji Anti-Duplikat 1 Pasien 1 Poli/Hari (Budi daftar lagi ke Jadwal #2) -> 409
        $bookDup = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $ctx['pasien']['RM-0001']['id'],
            'jadwal_dokter_id' => $ctx['jadwal']['J2_MAT_FULL']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['UMUM']['id'],
            'tgl_periksa'      => $ctx['today'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);
        $bookDup['code'] === 409
            ? $this->pass('P2_3_ANTI_DUPLIKAT_409', 'Pendaftaran ganda pasien sama pada jadwal & hari sama ditolak HTTP 409.')
            : $this->fail('P2_3_ANTI_DUPLIKAT_409', "Seharusnya HTTP 409, mendapat HTTP {$bookDup['code']}: {$this->snippet($bookDup['body'])}");

        // P2-4: Uji Cut-Off 60 Menit Hari-H (TC-02) pada Jadwal #3 (ANA, tutup 30 menit lagi) -> 422
        $bookCutOff = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $ctx['pasien']['RM-0001']['id'],
            'jadwal_dokter_id' => $ctx['jadwal']['J3_ANA_CUTOFF']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['BPJS']['id'],
            'tgl_periksa'      => $ctx['today'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);
        $bookCutOff['code'] === 422
            ? $this->pass('P2_4_CUTOFF_60M_TC02', 'Cut-off H-0 (60 menit sebelum praktik berakhir) menolak bersih HTTP 422.')
            : $this->fail('P2_4_CUTOFF_60M_TC02', "TC-02 seharusnya HTTP 422, mendapat HTTP {$bookCutOff['code']}: {$this->snippet($bookCutOff['body'])}");

        // P2-5 & P2-6: Uji Batas Hari H-5 (UMUM -> 422) vs H-30 (BPJS -> 201) pada Jadwal #4 (H+10)
        // Gunakan pasien yang bebas di Jadwal #4 (bukan RM-0001 agar Budi tetap bebas untuk tes Merge Mr. X -> Budi)
        $freePasienId = $this->findFreePatientForKuota($ctx['jadwal']['J4_INT_H10']['kuota_id'], ['RM-0001', 'RM-0005']);

        $bookH10Umum = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $freePasienId,
            'jadwal_dokter_id' => $ctx['jadwal']['J4_INT_H10']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['UMUM']['id'],
            'tgl_periksa'      => $ctx['h_plus_10'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);
        $bookH10Umum['code'] === 422
            ? $this->pass('P2_5_BATAS_H5_UMUM', 'Pasien UMUM mendaftar H+10 (melebihi H-5) ditolak bersih HTTP 422.')
            : $this->fail('P2_5_BATAS_H5_UMUM', "Seharusnya HTTP 422, mendapat HTTP {$bookH10Umum['code']}.");

        $bookH10Bpjs = $this->http('POST', '/api/v1/registrations', [
            'pasien_id'        => $freePasienId,
            'jadwal_dokter_id' => $ctx['jadwal']['J4_INT_H10']['jadwal_dokter_id'],
            'penjamin_id'      => $ctx['penjamin']['BPJS']['id'],
            'tgl_periksa'      => $ctx['h_plus_10'],
            'kanal_daftar'     => 'EPASIEN',
            'jenis_kunjungan'  => 1,
        ], $hdrPasien);
        $bookH10Bpjs['code'] === 201
            ? $this->pass('P2_6_BATAS_H30_BPJS', 'Pasien BPJS mendaftar H+10 (dalam batas H-30) sukses HTTP 201.')
            : $this->fail('P2_6_BATAS_H30_BPJS', "Seharusnya HTTP 201, mendapat HTTP {$bookH10Bpjs['code']}: {$this->snippet($bookH10Bpjs['body'])}");

        // P2-7: Anti-IDOR saat PASIEN membatalkan pakai no_rm salah -> 403
        $idorRes = $this->http('POST', '/api/v1/registrations/BK-DEMO-APM-UMUM/cancel', [
            'alasan_batal' => 'Tes Anti IDOR',
            'no_rm'        => 'RM-SALAH-999',
        ], $hdrPasien);
        $idorRes['code'] === 403
            ? $this->pass('P2_7_ANTI_IDOR_403', 'Pembatalan oleh PASIEN dengan no_rm salah ditolak HTTP 403.')
            : $this->fail('P2_7_ANTI_IDOR_403', "Seharusnya HTTP 403, mendapat HTTP {$idorRes['code']}.");

        // P2-8: Pembatalan Atomik Sah (TC-05) + Verifikasi Restorasi Kuota & Task ID 99
        $kuotaBefore = (int) $this->db->table('kuota_harian')
            ->where('id', $ctx['jadwal']['J1_INT_MAIN']['kuota_id'])
            ->get()->getRowArray()['kuota_terpakai_non_jkn'];

        $cancelRes = $this->http('POST', '/api/v1/registrations/BK-DEMO-APM-UMUM/cancel', [
            'alasan_batal' => 'Pasien berhalangan hadir uji E2E TC-05',
            'no_rm'        => 'RM-0003',
        ], $hdrPasien);

        $kuotaAfter = (int) $this->db->table('kuota_harian')
            ->where('id', $ctx['jadwal']['J1_INT_MAIN']['kuota_id'])
            ->get()->getRowArray()['kuota_terpakai_non_jkn'];
        $task99 = $this->db->query(
            "SELECT t.task_id FROM antrol_task_logs t
             JOIN registrasi_antrean r ON r.id = t.registrasi_id
             WHERE r.kode_booking = 'BK-DEMO-APM-UMUM' AND t.task_id = 99"
        )->getRowArray();

        if ($cancelRes['code'] === 200 && $kuotaAfter === max(0, $kuotaBefore - 1) && $task99) {
            $this->pass('P2_8_CANCEL_RESTORE_TC05', "Batal BK-DEMO-APM-UMUM sukses, kuota Non-JKN {$kuotaBefore}->{$kuotaAfter}, Task ID 99 tercatat.");
        } else {
            $this->fail('P2_8_CANCEL_RESTORE_TC05', "HTTP={$cancelRes['code']}, kuota {$kuotaBefore}->{$kuotaAfter}, task99=" . ($task99 ? 'ADA' : 'KOSONG'));
        }

        return ['hari_h_bpjs_booking' => $createdHariHBpjs];
    }

    // =========================================================================
    // FASE 3: ROLE APM_KIOSK (LOOKUP, CHECK-IN BPJS+SEP TC-03, TIKET LOKET)
    // =========================================================================
    private function fase3RoleApmKiosk(array $ctx, array $auth): void
    {
        CLI::newLine();
        CLI::write('[FASE 3] Role APM_KIOSK: Lookup APM, Check-in + SEP (TC-03), Tiket Loket & BPJS Non-Aktif', 'yellow');

        $hdrApm    = $this->bearer($auth['tokens']['APM_KIOSK']);
        $cookieApm = $auth['cookies']['APM_KIOSK'];

        // K3-1: Lookup nomor tak terdaftar -> wajib 404 (TIDAK BOLEH 501 atau 500)
        // Muat halaman /apm lebih dulu seperti browser asli untuk memperoleh CSRF cookie/token segar.
        $apmPage = $this->http('GET', '/apm', null, [], $cookieApm, true);
        $csrfApm = $this->extractCsrfFromHtml($apmPage['body']) ?: $this->readCsrfFromCookie($cookieApm);
        $lookup404 = $this->http('POST', '/api/apm/lookup', ['keyword' => '123456789098'], array_merge($hdrApm, $this->csrfHeader($csrfApm)), $cookieApm);
        $csrfApm   = $lookup404['json']['csrf_token'] ?? $this->readCsrfFromCookie($cookieApm);
        if ($lookup404['code'] === 404) {
            $this->pass('K3_1_APM_LOOKUP_404', 'Lookup APM nomor tidak terdaftar mengembalikan HTTP 404 bersih (bukan 501/500).');
        } else {
            $this->fail('K3_1_APM_LOOKUP_404', "Seharusnya HTTP 404, mendapat HTTP {$lookup404['code']}: {$this->snippet($lookup404['body'])}");
        }

        // K3-2: Lookup BK-DEMO-APM-BPJS pakai No. BPJS Ani (0001234567892) -> 200
        $lookupOk = $this->http('POST', '/api/apm/lookup', ['keyword' => '0001234567892'], array_merge($hdrApm, $this->csrfHeader($csrfApm)), $cookieApm);
        $csrfApm  = $lookupOk['json']['csrf_token'] ?? $this->readCsrfFromCookie($cookieApm);
        if ($lookupOk['code'] === 200 && ($lookupOk['json']['data']['kode_booking'] ?? '') === 'BK-DEMO-APM-BPJS') {
            $this->pass('K3_2_APM_LOOKUP_FOUND', 'Lookup APM via No. BPJS menemukan BK-DEMO-APM-BPJS (HTTP 200).');
        } else {
            $this->fail('K3_2_APM_LOOKUP_FOUND', "Lookup APM gagal (HTTP {$lookupOk['code']}): {$this->snippet($lookupOk['body'])}");
        }

        // K3-3: Check-in APM + Terbit SEP + Task ID 3 (TC-03)
        $checkin = $this->http('POST', '/api/apm/checkin', [
            'kode_booking'     => 'BK-DEMO-APM-BPJS',
            'no_rujukan'       => '01230001-AKTIF-002',
            'status_biometrik' => 'VALID',
        ], array_merge($hdrApm, $this->csrfHeader($csrfApm)), $cookieApm);
        $csrfApm = $checkin['json']['csrf_token'] ?? $this->readCsrfFromCookie($cookieApm);

        $sepRow = $this->db->query(
            "SELECT s.no_sep, r.status_antrean FROM sep_bpjs s
             JOIN registrasi_antrean r ON r.id = s.registrasi_id
             WHERE r.kode_booking = 'BK-DEMO-APM-BPJS' AND s.status_sep = 'AKTIF'"
        )->getRowArray();
        $task3 = $this->db->query(
            "SELECT t.status_kirim FROM antrol_task_logs t
             JOIN registrasi_antrean r ON r.id = t.registrasi_id
             WHERE r.kode_booking = 'BK-DEMO-APM-BPJS' AND t.task_id = 3"
        )->getRowArray();

        if (in_array($checkin['code'], [200, 201], true) && $sepRow && ($task3['status_kirim'] ?? '') === 'SUCCESS') {
            $this->pass('K3_3_APM_CHECKIN_SEP_TC03', "Check-in APM sukses, SEP {$sepRow['no_sep']} terbit, status={$sepRow['status_antrean']}, Task 3=SUCCESS.");
        } else {
            $this->fail('K3_3_APM_CHECKIN_SEP_TC03', "HTTP={$checkin['code']}, SEP=" . ($sepRow['no_sep'] ?? 'KOSONG') . ', Task3=' . ($task3['status_kirim'] ?? 'KOSONG') . " | {$this->snippet($checkin['body'])}");
        }

        // K3-4: Ambil Tiket Antrean Loket (Zona 1 & Zona 2) -> wajib 201/200 (bebas getRowArray() on false!)
        $tiketZ1 = $this->http('POST', '/api/loket/tiket', ['zona_layanan' => 'ZONA_1', 'jenis_antrean' => 'BARU'], array_merge($hdrApm, $this->csrfHeader($csrfApm)), $cookieApm);
        $csrfApm = $tiketZ1['json']['csrf_token'] ?? $this->readCsrfFromCookie($cookieApm);
        $tiketZ2 = $this->http('POST', '/api/loket/tiket', ['zona_layanan' => 'ZONA_2', 'jenis_antrean' => 'ESKALASI'], array_merge($hdrApm, $this->csrfHeader($csrfApm)), $cookieApm);

        if (in_array($tiketZ1['code'], [200, 201], true) && in_array($tiketZ2['code'], [200, 201], true)) {
            $this->pass('K3_4_LOKET_TIKET', "Ambil tiket Zona 1 & Zona 2 sukses (HTTP {$tiketZ1['code']}/{$tiketZ2['code']}), bebas error PostgreSQL.");
        } else {
            $this->fail('K3_4_LOKET_TIKET', "Z1 HTTP={$tiketZ1['code']} ({$this->snippet($tiketZ1['body'])}) | Z2 HTTP={$tiketZ2['code']} ({$this->snippet($tiketZ2['body'])})");
        }

        // K3-5: Cek Kepesertaan BPJS Non-Aktif (Dedi akhiran 000) -> VClaim Mock mengembalikan status non-aktif
        $dedi = $this->http('GET', '/api/v1/bridging/vclaim/peserta/0001234567000', null, $hdrApm);
        $ket  = strtoupper((string) ($dedi['json']['data']['peserta']['statusPeserta']['keterangan'] ?? ''));
        if ($dedi['code'] === 200 && str_contains($ket, 'NON-AKTIF')) {
            $this->pass('K3_5_BPJS_NONAKTIF', "VClaim Crypto Pipeline mendeteksi kepesertaan Dedi: {$ket}.");
        } else {
            $this->fail('K3_5_BPJS_NONAKTIF', "Gagal deteksi kartu non-aktif (HTTP {$dedi['code']}): {$this->snippet($dedi['body'])}");
        }
    }

    // =========================================================================
    // FASE 4: ROLE ADMISI (SEARCH <500ms, STATE MACHINE, MERGE MR. X -> BUDI)
    // =========================================================================
    private function fase4RoleAdmisi(array $ctx, array $auth): void
    {
        CLI::newLine();
        CLI::write('[FASE 4] Role ADMISI: Pencarian Pasien <500ms, State Machine & Merge No. RM', 'yellow');

        $hdrAdmisi    = $this->bearer($auth['tokens']['ADMISI']);
        $cookieAdmisi = $auth['cookies']['ADMISI'];

        // D4-1: Pencarian Instan Pasien (/api/pasien/search) -> wajib 200 & < 500ms
        $t0      = microtime(true);
        $search  = $this->http('GET', '/api/pasien/search?q=Budi&limit=8', null, $hdrAdmisi, $cookieAdmisi);
        $ms      = round((microtime(true) - $t0) * 1000, 1);
        $search2 = $this->http('GET', '/api/pasien/search?q=RM&limit=8', null, $hdrAdmisi, $cookieAdmisi);

        if ($search['code'] === 200 && $search2['code'] === 200 && $ms < 500) {
            $this->pass('D4_1_PASIEN_SEARCH_FAST', "Pencarian /api/pasien/search sukses HTTP 200 dalam {$ms} ms (<500ms, bebas error tempat_lahir).");
        } else {
            $this->fail('D4_1_PASIEN_SEARCH_FAST', "Budi HTTP={$search['code']} ({$ms}ms), RM HTTP={$search2['code']} | {$this->snippet($search['body'])}");
        }

        // D4-2: State Machine Anti-Loncat (BOOKED -> SELESAI wajib ditolak 422)
        $jump = $this->http('PATCH', '/api/v1/registrations/BK-DEMO-TC06/status', [
            'status_antrean' => 'SELESAI',
        ], $hdrAdmisi);
        $jump['code'] === 422
            ? $this->pass('D4_2_STATEMACHINE_BLOCK', 'State Machine menolak transisi loncat BOOKED -> SELESAI (HTTP 422).')
            : $this->fail('D4_2_STATEMACHINE_BLOCK', "Seharusnya HTTP 422, mendapat HTTP {$jump['code']}.");

        // D4-3: State Machine Valid (BK-DEMO-CHECKEDIN: CHECKED_IN -> DIPANGGIL -> SELESAI, lalu cancel ditolak)
        $toCall   = $this->http('PATCH', '/api/v1/registrations/BK-DEMO-CHECKEDIN/status', ['status_antrean' => 'DIPANGGIL'], $hdrAdmisi);
        $toDone   = $this->http('PATCH', '/api/v1/registrations/BK-DEMO-CHECKEDIN/status', ['status_antrean' => 'SELESAI'], $hdrAdmisi);
        $cantCanc = $this->http('POST', '/api/v1/registrations/BK-DEMO-CHECKEDIN/cancel', ['alasan_batal' => 'Coba batal selesai'], $hdrAdmisi);

        if ($toCall['code'] === 200 && $toDone['code'] === 200 && $cantCanc['code'] === 422) {
            $this->pass('D4_3_STATEMACHINE_FLOW', 'Alur CHECKED_IN -> DIPANGGIL -> SELESAI lulus & status terminal SELESAI terkunci dari pembatalan.');
        } else {
            $this->fail('D4_3_STATEMACHINE_FLOW', "DIPANGGIL={$toCall['code']}, SELESAI={$toDone['code']}, CancelSetelahSelesai={$cantCanc['code']}.");
        }

        // D4-4: Merge Pasien Ganda (Mr. X RM-0005 -> Budi RM-0001)
        $mrxId  = (int) $ctx['pasien']['RM-0005']['id'];
        $budiId = (int) $ctx['pasien']['RM-0001']['id'];
        $merge  = $this->http('POST', '/api/v1/patients/merge', [
            'source_pasien_id' => $mrxId,
            'target_pasien_id' => $budiId,
            'alasan_merge'     => 'Verifikasi KTP asli keluarga pada uji E2E',
        ], $hdrAdmisi);

        $mrxRow  = $this->db->table('pasien')->where('id', $mrxId)->get()->getRowArray();
        $movedBg = $this->db->table('registrasi_antrean')->where('kode_booking', 'BK-DEMO-MRX')->get()->getRowArray();

        if ($merge['code'] === 200
            && ($mrxRow['status_pasien'] ?? '') === 'MERGED'
            && (int) ($mrxRow['merged_to_id'] ?? 0) === $budiId
            && (int) ($movedBg['pasien_id'] ?? 0) === $budiId
        ) {
            $this->pass('D4_4_MERGE_PATIENT', 'Merge RM-0005 -> RM-0001 sukses: status=MERGED, BK-DEMO-MRX berpindah ke Budi tanpa DELETE.');
        } else {
            $this->fail('D4_4_MERGE_PATIENT', "Merge gagal (HTTP {$merge['code']}): {$this->snippet($merge['body'])}");
        }
    }

    // =========================================================================
    // FASE 5: ROLE ADMIN (TC-06 SEQUENCER, TC-04 TIMEOUT+RETRY, SATUSEHAT, AUDIT)
    // =========================================================================
    private function fase5RoleAdmin(array $ctx, array $auth, ?string $hariHBpjsBooking): void
    {
        CLI::newLine();
        CLI::write('[FASE 5] Role ADMIN: Sequencer TC-06, Fault Tolerance TC-04, SATUSEHAT & Audit UU PDP', 'yellow');

        $hdrAdmin = $this->bearer($auth['tokens']['ADMIN']);
        $baseMs   = (int) round(microtime(true) * 1000);

        // A5-1: Sequencer Ketat Pasien Baru (TC-06) pada BK-DEMO-TC06
        $jumpT3 = $this->http('POST', '/api/v1/bridging/antrol/task', ['kode_booking' => 'BK-DEMO-TC06', 'task_id' => 3, 'waktu_ms' => $baseMs], $hdrAdmin);
        $okT1   = $this->http('POST', '/api/v1/bridging/antrol/task', ['kode_booking' => 'BK-DEMO-TC06', 'task_id' => 1, 'waktu_ms' => $baseMs], $hdrAdmin);
        $badT2  = $this->http('POST', '/api/v1/bridging/antrol/task', ['kode_booking' => 'BK-DEMO-TC06', 'task_id' => 2, 'waktu_ms' => $baseMs], $hdrAdmin);
        $okT2   = $this->http('POST', '/api/v1/bridging/antrol/task', ['kode_booking' => 'BK-DEMO-TC06', 'task_id' => 2, 'waktu_ms' => $baseMs + 60000], $hdrAdmin);
        $okT3   = $this->http('POST', '/api/v1/bridging/antrol/task', ['kode_booking' => 'BK-DEMO-TC06', 'task_id' => 3, 'waktu_ms' => $baseMs + 120000], $hdrAdmin);

        if ($jumpT3['code'] === 422 && $okT1['code'] === 200 && $badT2['code'] === 422 && $okT2['code'] === 200 && $okT3['code'] === 200) {
            $this->pass('A5_1_SEQUENCER_TC06', 'Sequencer TC-06 lulus 100%: loncat Task 3 ditolak (422), waktu mundur ditolak (422), urutan 1->2->3 sukses (200).');
        } else {
            $this->fail('A5_1_SEQUENCER_TC06', "jumpT3={$jumpT3['code']}, T1={$okT1['code']}, badT2={$badT2['code']}, T2={$okT2['code']}, T3={$okT3['code']}");
        }

        // A5-2: Fault Tolerance Timeout (HTTP 202) -> Pemulihan Auto-Retry Worker (TC-04)
        if ($hariHBpjsBooking) {
            $simTimeout = $this->http('POST', '/api/v1/bridging/vclaim/sep', [
                'kode_booking'     => $hariHBpjsBooking,
                'no_rujukan'       => '01230001-AKTIF-001',
                'status_biometrik' => 'VALID',
                'simulate_timeout' => true,
            ], $hdrAdmin);

            $regPending = $this->db->table('registrasi_antrean')->where('kode_booking', $hariHBpjsBooking)->get()->getRowArray();

            // Jalankan Auto-Retry Worker (sama dengan php spark bridging:retry --force)
            $retryService = new BridgingRetryService();
            $retryService->runRetryBatch(5, true);

            $regAfter = $this->db->table('registrasi_antrean')->where('kode_booking', $hariHBpjsBooking)->get()->getRowArray();
            $sepAfter = $this->db->table('sep_bpjs')->where('registrasi_id', $regAfter['id'] ?? 0)->where('status_sep', 'AKTIF')->get()->getRowArray();

            if ($simTimeout['code'] === 202
                && ($regPending['status_antrean'] ?? '') === 'PENDING_BRIDGING'
                && ($regAfter['status_antrean'] ?? '') === 'CHECKED_IN'
                && $sepAfter
            ) {
                $this->pass('A5_2_TIMEOUT_RETRY_TC04', "TC-04 lulus: Timeout -> HTTP 202 PENDING_BRIDGING -> Auto-Retry pulih CHECKED_IN + SEP {$sepAfter['no_sep']}.");
            } else {
                $this->fail('A5_2_TIMEOUT_RETRY_TC04', "TimeoutHTTP={$simTimeout['code']}, Before=" . ($regPending['status_antrean'] ?? '-') . ', After=' . ($regAfter['status_antrean'] ?? '-') . ', SEP=' . ($sepAfter['no_sep'] ?? 'KOSONG'));
            }
        } else {
            $this->warn('A5_2_TIMEOUT_RETRY_TC04', 'Dilewati karena booking Hari-H P2_1 belum terbentuk.');
        }

        // A5-3: Sinkronisasi SATUSEHAT IHS (FR-11)
        $ihsRes = $this->http('POST', '/api/v1/bridging/satusehat/patients/' . $ctx['pasien']['RM-0001']['id'] . '/sync', [], $hdrAdmin);
        $ihsId  = $ihsRes['json']['data']['ihs_patient_id'] ?? null;
        if ($ihsRes['code'] === 200 && $ihsId) {
            $this->pass('A5_3_SATUSEHAT_IHS', "Sinkronisasi SATUSEHAT sukses: ihs_patient_id={$ihsId}.");
        } else {
            $this->fail('A5_3_SATUSEHAT_IHS', "SATUSEHAT gagal (HTTP {$ihsRes['code']}): {$this->snippet($ihsRes['body'])}");
        }

        // A5-4: Audit Masking UU PDP & Anti-Delete PMK 24/2022
        $leaks = $this->db->query(
            "SELECT id FROM audit_logs
             WHERE data_baru::text ~ '\"(nik|no_bpjs)\"\\s*:\\s*\"[0-9]{12,16}\"'
                OR data_baru::text ~ '\"password_hash\"\\s*:\\s*\"\\\$'"
        )->getResultArray();
        empty($leaks)
            ? $this->pass('A5_4_UUPDP_MASKING', 'Audit logs 100% aman: tidak ada NIK/No.BPJS mentah maupun password_hash bocor.')
            : $this->fail('A5_4_UUPDP_MASKING', 'Ditemukan kebocoran data sensitif pada audit_logs ID: ' . implode(',', array_column($leaks, 'id')));

        $antiDelOk = true;
        foreach ([new AuditLogModel(), new RegistrasiAntreanModel()] as $mdl) {
            try {
                $mdl->delete(999999);
                $antiDelOk = false;
            } catch (RuntimeException) {
                // Diharapkan melempar exception
            }
        }
        $antiDelOk
            ? $this->pass('A5_5_PMK24_ANTIDELETE', 'Proteksi Anti-DELETE aktif pada AuditLogModel & RegistrasiAntreanModel.')
            : $this->fail('A5_5_PMK24_ANTIDELETE', 'Salah satu model masih mengizinkan DELETE permanen!');

        // A5-6: Pagination & Multi-Filter API Admin (Registrations & Bridging Logs)
        $regList = $this->http('GET', '/api/v1/registrations?page=1&per_page=10&sort_by=created_at&sort_dir=desc', null, $hdrAdmin);
        $brgList = $this->http('GET', '/api/v1/admin/bridging-logs?page=1&per_page=10', null, $hdrAdmin);
        if ($regList['code'] === 200 && $brgList['code'] === 200 && isset($regList['json']['meta']['total_data'], $brgList['json']['meta']['total_data'])) {
            $this->pass('A5_6_ADMIN_PAGINATION', "Pagination API normal (Registrations={$regList['json']['meta']['total_data']}, BridgingLogs={$brgList['json']['meta']['total_data']}).");
        } else {
            $this->fail('A5_6_ADMIN_PAGINATION', "Registrations HTTP={$regList['code']}, BridgingLogs HTTP={$brgList['code']}.");
        }
    }

    // =========================================================================
    // FASE 6: CRAWLER HALAMAN WEB UTAMA (BEBAS 500 / EXCEPTION)
    // =========================================================================
    private function fase6WebPagesCheck(array $auth): void
    {
        CLI::newLine();
        CLI::write('[FASE 6] Inspeksi Halaman Web UI (Deteksi HTTP 500 / DatabaseException)', 'yellow');

        $pages = [
            ['/login',         null],
            ['/dashboard',     $auth['cookies']['ADMIN']],
            ['/e-pasien',      $auth['cookies']['PASIEN']],
            ['/apm',           $auth['cookies']['APM_KIOSK']],
            ['/pasien',        $auth['cookies']['ADMIN']],
            ['/antrean-tiket', $auth['cookies']['APM_KIOSK']],
        ];

        $broken = [];
        foreach ($pages as [$path, $cookie]) {
            $r      = $this->http('GET', $path, null, [], $cookie, true);
            $hasErr = $r['code'] >= 500
                || str_contains($r['body'], 'ErrorException')
                || str_contains($r['body'], 'DatabaseException')
                || str_contains($r['body'], 'Whoops!');

            if ($hasErr) {
                $broken[] = "{$path} -> HTTP {$r['code']} ({$this->snippet($r['body'])})";
            } else {
                CLI::write(sprintf('  [OK] GET %-18s -> HTTP %d', $path, $r['code']), 'light_gray');
            }
        }

        empty($broken)
            ? $this->pass('F6_WEB_PAGES_CLEAN', 'Seluruh halaman Web UI utama bebas HTTP 500 & PHP/DB Exception.')
            : $this->fail('F6_WEB_PAGES_CLEAN', implode(' | ', $broken));
    }

    // =========================================================================
    // HELPER KONTEKS DATABASE & HTTP
    // =========================================================================
    private function loadSeededContext(): array
    {
        $tz    = new DateTimeZone('Asia/Jakarta');
        $now   = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $h10   = $now->modify('+10 days')->format('Y-m-d');

        $pasienMap = [];
        foreach ($this->db->table('pasien')->get()->getResultArray() as $p) {
            $pasienMap[$p['no_rm']] = $p;
        }

        $penjaminMap = [];
        foreach ($this->db->table('penjamin')->get()->getResultArray() as $pj) {
            $penjaminMap[strtoupper($pj['kode_penjamin'])] = $pj;
        }

        $kuotaRows = $this->db->query(
            'SELECT k.id AS kuota_id, k.jadwal_dokter_id, k.tgl_periksa, p.kode_poli_rs
             FROM kuota_harian k
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN poliklinik p ON p.id = j.poliklinik_id'
        )->getResultArray();

        $jadwalMap = [];
        foreach ($kuotaRows as $kr) {
            if ($kr['tgl_periksa'] === $today && $kr['kode_poli_rs'] === 'INT') {
                $jadwalMap['J1_INT_MAIN'] = $kr;
            } elseif ($kr['tgl_periksa'] === $today && $kr['kode_poli_rs'] === 'MAT') {
                $jadwalMap['J2_MAT_FULL'] = $kr;
            } elseif ($kr['tgl_periksa'] === $today && $kr['kode_poli_rs'] === 'ANA') {
                $jadwalMap['J3_ANA_CUTOFF'] = $kr;
            } elseif ($kr['tgl_periksa'] === $h10 && $kr['kode_poli_rs'] === 'INT') {
                $jadwalMap['J4_INT_H10'] = $kr;
            }
        }

        return [
            'today'     => $today,
            'h_plus_10' => $h10,
            'pasien'    => $pasienMap,
            'penjamin'  => $penjaminMap,
            'jadwal'    => $jadwalMap,
        ];
    }

    private function findFreePatientForKuota(int $kuotaId, array $excludeNoRms): int
    {
        $used = array_column(
            $this->db->query("SELECT pasien_id FROM registrasi_antrean WHERE kuota_harian_id = ? AND status_antrean != 'BATAL'", [$kuotaId])->getResultArray(),
            'pasien_id'
        );
        $used = array_map('intval', $used);

        $candidates = $this->db->table('pasien')->where('status_pasien', 'AKTIF')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($candidates as $c) {
            if (in_array($c['no_rm'], $excludeNoRms, true)) {
                continue;
            }
            if (! in_array((int) $c['id'], $used, true)) {
                return (int) $c['id'];
            }
        }

        return (int) $candidates[0]['id'];
    }

    private function webLogin(string $username, string $password): ?string
    {
        $cookieFile          = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'simrs_qa_' . md5($username . microtime()) . '.txt';
        $this->cookieFiles[] = $cookieFile;

        // 1. GET /login untuk ambil cookie sesi & CSRF token jika ada
        $get      = $this->http('GET', '/login', null, [], $cookieFile, true);
        $formData = ['username' => $username, 'password' => $password];

        if (preg_match('/name="(csrf_[^"]+)"\s+value="([^"]+)"/i', $get['body'], $m)) {
            $formData[$m[1]] = $m[2];
        }

        // 2. POST /login dengan form-urlencoded
        $ch = curl_init($this->baseUrl . '/login');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($formData),
            CURLOPT_COOKIEJAR      => $cookieFile,
            CURLOPT_COOKIEFILE     => $cookieFile,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 8,
        ]);
        curl_exec($ch);
        curl_close($ch);

        return $cookieFile;
    }

    private function http(
        string $method,
        string $path,
        ?array $jsonBody = null,
        array $headers = [],
        ?string $cookieFile = null,
        bool $followRedirect = false
    ): array {
        $ch   = curl_init($this->baseUrl . $path);
        $hdrs = array_merge(['Accept: application/json'], $headers);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_FOLLOWLOCATION => $followRedirect,
        ]);

        if ($jsonBody !== null) {
            $hdrs[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonBody));
        }
        if ($cookieFile !== null) {
            curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdrs);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $str = is_string($body) ? $body : '';
        $dec = json_decode($str, true);

        return ['code' => $code, 'body' => $str, 'json' => is_array($dec) ? $dec : null];
    }

    private function bearer(string $token): array
    {
        return $token !== '' ? ["Authorization: Bearer {$token}"] : [];
    }

    private function csrfHeader(string $token): array
    {
        $headerName = config('Security')->headerName ?: 'X-CSRF-TOKEN';

        return $token !== '' ? ["{$headerName}: {$token}"] : [];
    }

    private function extractCsrfFromHtml(string $html): string
    {
        if (preg_match('/name="csrf-token"\s+content="([^"]+)"/i', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/name="(csrf_[^"]+)"\s+value="([^"]+)"/i', $html, $m)) {
            return trim($m[2]);
        }

        return '';
    }

    private function readCsrfFromCookie(?string $cookieFile): string
    {
        if (! $cookieFile || ! is_file($cookieFile)) {
            return '';
        }
        $cookieName = config('Security')->cookieName ?: 'csrf_cookie_name';
        $lines      = file($cookieFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '#') && ! str_starts_with($line, '#HttpOnly_')) {
                continue;
            }
            $parts = explode("\t", $line);
            if (count($parts) >= 7 && $parts[5] === $cookieName) {
                return urldecode(trim($parts[6]));
            }
        }

        return '';
    }

    private function snippet(string $body): string
    {
        $dec = json_decode($body, true);
        if (is_array($dec) && isset($dec['message'])) {
            return substr((string) $dec['message'], 0, 140);
        }
        if (preg_match('/(ERROR:[^<\n]{5,120}|Undefined array key[^<\n]{1,80}|Call to a member function[^<\n]{1,80})/i', html_entity_decode($body), $m)) {
            return trim($m[1]);
        }
        return trim(substr(strip_tags($body), 0, 120));
    }

    private function pass(string $code, string $msg): void
    {
        $this->passed++;
        CLI::write("  [PASS] {$code}: {$msg}", 'green');
    }

    private function fail(string $code, string $msg): void
    {
        $this->failed++;
        $this->failures[] = "{$code} -> {$msg}";
        CLI::write("  [FAIL] {$code}: {$msg}", 'red');
    }

    private function warn(string $code, string $msg): void
    {
        $this->warnings++;
        CLI::write("  [WARN] {$code}: {$msg}", 'yellow');
    }

    private function printReport(): void
    {
        CLI::newLine();
        CLI::write('========================================================================', 'cyan');
        CLI::write("  HASIL VERIFIKASI E2E: PASS = {$this->passed} | FAIL = {$this->failed} | WARN = {$this->warnings}", $this->failed === 0 ? 'green' : 'red');
        CLI::write('========================================================================', 'cyan');

        if ($this->failed > 0) {
            CLI::write('Temuan [FAIL] yang wajib dibenahi:', 'red');
            foreach ($this->failures as $idx => $item) {
                CLI::write('  ' . ($idx + 1) . ". {$item}", 'red');
            }
        } else {
            CLI::write('VERDICT: 100% PASSED! SELURUH FITUR 4 ROLE & LOGIKA BISNIS SKPL VALID.', 'green');
        }
    }
}
