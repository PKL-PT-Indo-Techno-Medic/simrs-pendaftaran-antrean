<?php

use App\Database\Seeds\MasterS1Seeder;
use App\Database\Seeds\MasterS2Seeder;
use App\Services\CoreBridgeClient;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class ReportAndPrintS5Test extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = [MasterS1Seeder::class, MasterS2Seeder::class];

    protected function tearDown(): void
    {
        Services::resetSingle('coreBridge');
        parent::tearDown();
    }

    public function testGracefulEmptyResponseBeforeDev1TablesExist(): void
    {
        $adminSession = $this->sessionFor('admin');

        $kunjRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/laporan/kunjungan');
        $kunjRes->assertStatus(200);
        $kunjJson = json_decode($kunjRes->getJSON(), true);
        $this->assertFalse($kunjJson['table_ready']);
        $this->assertSame([], $kunjJson['data']);

        $auditRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/monitoring/audit-logs');
        $auditRes->assertStatus(200);
        $this->assertFalse(json_decode($auditRes->getJSON(), true)['table_ready']);
    }

    public function testLaporanTaskComplianceRekapExportPrintAndMonitoringWithDev1Schema(): void
    {
        $this->createAndSeedDev1TablesInTestDb();

        $adminSession  = $this->sessionFor('admin');
        $admisiSession = $this->sessionFor('admisi1');

        // 1. RBAC: ADMISI boleh akses laporan, tapi ditolak 403 di Monitoring Admin
        $this->withSession($admisiSession)->get('/laporan')->assertStatus(200);
        $this->withSession($admisiSession)->get('/admin/monitoring')->assertStatus(403);

        // 2. Kunjungan Harian + Data Masking UU PDP
        $kunjRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/laporan/kunjungan?kanal=EPASIEN&per_page=10');
        $kunjRes->assertStatus(200);
        $kunjJson = json_decode($kunjRes->getJSON(), true);
        $this->assertTrue($kunjJson['table_ready']);
        $this->assertCount(1, $kunjJson['data']);
        $row = $kunjJson['data'][0];
        $this->assertArrayNotHasKey('nik', $row);
        $this->assertStringContainsString('*', $row['nik_masked']);
        $this->assertStringContainsString('*', $row['no_bpjs_masked']);

        // 3. Task ID Compliance (T1->T2=2 mnt, T2->T3=3 mnt, T3->T4=10 mnt)
        $taskRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/laporan/task-compliance');
        $taskRes->assertStatus(200);
        $taskJson = json_decode($taskRes->getJSON(), true);
        $this->assertEquals(2.0, $taskJson['data'][0]['tunggu_t1_t2_mnt']);
        $this->assertEquals(3.0, $taskJson['data'][0]['layan_t2_t3_mnt']);
        $this->assertEquals(10.0, $taskJson['data'][0]['tunggu_t3_t4_mnt']);
        $this->assertTrue($taskJson['data'][0]['urutan_valid']);

        // 4. Rekap per Kanal
        $rekapRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/laporan/rekap?dimension=kanal');
        $rekapRes->assertStatus(200);
        $rekapJson = json_decode($rekapRes->getJSON(), true);
        $this->assertSame('EPASIEN', $rekapJson['data'][0]['kode']);
        $this->assertSame(1, (int) $rekapJson['data'][0]['total_kunjungan']);

        // 5. Export CSV (UTF-8 BOM + Formula Injection Protection) & Export PDF HTML
        $csvRes = $this->withSession($adminSession)->get('/api/laporan/export?format=csv');
        $csvRes->assertStatus(200);
        $csvBody = $csvRes->response()->getBody();
        $this->assertStringContainsString('BK-20261222-0001', $csvBody);
        $this->assertStringContainsString("'=SitiFormulaTest", $csvBody);

        $pdfRes = $this->withSession($adminSession)->get('/api/laporan/export?format=pdf');
        $pdfRes->assertStatus(200);
        $this->assertStringContainsString('Laporan Kunjungan Rawat Jalan', $pdfRes->response()->getBody());

        // 6. Monitoring AUDIT_LOGS (Diff data_lama vs data_baru)
        $auditRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/monitoring/audit-logs');
        $auditRes->assertStatus(200);
        $auditJson = json_decode($auditRes->getJSON(), true);
        $this->assertCount(1, $auditJson['data']);
        $diffFields = array_column($auditJson['data'][0]['diff_items'], null, 'field');
        $this->assertTrue($diffFields['status_antrean']['changed']);
        $this->assertSame('BOOKED', $diffFields['status_antrean']['old']);
        $this->assertSame('CHECKED_IN', $diffFields['status_antrean']['new']);

        // 7. Monitoring BRIDGING_LOGS & Tombol Retry (memanggil CoreBridgeClient Dev 1)
        $bridgeRes = $this->withSession($adminSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/monitoring/bridging-logs?status=PENDING');
        $bridgeRes->assertStatus(200);
        $bridgeJson = json_decode($bridgeRes->getJSON(), true);
        $logId      = (int) $bridgeJson['data'][0]['id'];

        $mockBridge = new class () extends CoreBridgeClient {
            public function triggerBridgingRetry(int $bridgingLogId): array
            {
                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => "Retry log #{$bridgingLogId} sukses dikirim.",
                    'data'        => ['id' => $bridgingLogId, 'status_retry' => 'SUCCESS'],
                ];
            }
        };
        Services::injectMock('coreBridge', $mockBridge);

        $retryRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post("/api/admin/monitoring/bridging-logs/{$logId}/retry", []);
        $retryRes->assertStatus(200);
        $this->assertStringContainsString('sukses dikirim', json_decode($retryRes->getJSON(), true)['message']);

        // 8. Cetak Thermal 58mm, ESC/POS, & SEP A5 dari payload_response_raw
        $thermalRes = $this->withSession($adminSession)->get('/cetak/thermal/BK-20261222-0001?width=58');
        $thermalRes->assertStatus(200);
        $this->assertStringContainsString('54mm', $thermalRes->response()->getBody());
        $this->assertStringContainsString('BK-20261222-0001', $thermalRes->response()->getBody());

        $escPosRes = $this->withSession($adminSession)->get('/api/cetak/thermal/BK-20261222-0001/escpos');
        $escPosRes->assertStatus(200);
        $this->assertNotEmpty(json_decode($escPosRes->getJSON(), true)['escpos_b64']);

        $sepRes = $this->withSession($adminSession)->get('/cetak/sep/0123R0011226V000001?paper=A5');
        $sepRes->assertStatus(200);
        $sepBody = $sepRes->response()->getBody();
        $this->assertStringContainsString('0123R0011226V000001', $sepBody);
        $this->assertStringContainsString('H52.1 - Myopia', $sepBody);
    }

    private function createAndSeedDev1TablesInTestDb(): void
    {
        $p = $this->db->DBPrefix;

        $this->db->query("CREATE TABLE {$p}registrasi_antrean (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            pasien_id INTEGER NOT NULL,
            jadwal_dokter_id INTEGER NOT NULL,
            penjamin_id INTEGER NOT NULL,
            kode_booking VARCHAR(30) NOT NULL,
            no_rawat VARCHAR(30) NOT NULL,
            tgl_periksa DATE NOT NULL,
            nomor_antrean INTEGER NOT NULL,
            kanal_daftar VARCHAR(20) NOT NULL,
            status_antrean VARCHAR(30) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $this->db->query("CREATE TABLE {$p}sep_bpjs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            registrasi_id INTEGER NOT NULL,
            no_sep VARCHAR(40) NOT NULL,
            payload_response_raw TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $this->db->query("CREATE TABLE {$p}antrol_task_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            registrasi_id INTEGER NOT NULL,
            task_id INTEGER NOT NULL,
            waktu_ms BIGINT NOT NULL,
            status_kirim VARCHAR(20) NOT NULL
        )");

        $this->db->query("CREATE TABLE {$p}bridging_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            service_name VARCHAR(30) NOT NULL,
            endpoint VARCHAR(150) NOT NULL,
            kode_booking VARCHAR(30) NULL,
            status_retry VARCHAR(20) NOT NULL,
            retry_count INTEGER DEFAULT 0,
            error_message TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $this->db->query("CREATE TABLE {$p}audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            aksi VARCHAR(30) NOT NULL,
            nama_tabel VARCHAR(60) NOT NULL,
            record_id BIGINT NULL,
            data_lama TEXT NULL,
            data_baru TEXT NULL,
            ip_address VARCHAR(45) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $this->db->resetDataCache();

        $pasien   = $this->db->table('pasien')->where('no_rm', 'RM-202612-0001')->get()->getRowArray();
        $jadwal   = $this->db->table('jadwal_dokter')->limit(1)->get()->getRowArray();
        $penjamin = $this->db->table('penjamin')->where('kode_penjamin', 'BPJS')->get()->getRowArray();
        $admin    = $this->db->table('users')->where('username', 'admin')->get()->getRowArray();

        // Uji formula injection sanitization pada CSV
        $this->db->table('pasien')->where('id', (int) $pasien['id'])->update(['nama_lengkap' => '=SitiFormulaTest']);

        $this->db->table('registrasi_antrean')->insert([
            'pasien_id'        => (int) $pasien['id'],
            'jadwal_dokter_id' => (int) $jadwal['id'],
            'penjamin_id'      => (int) $penjamin['id'],
            'kode_booking'     => 'BK-20261222-0001',
            'no_rawat'         => '2026/12/22/000001',
            'tgl_periksa'      => date('Y-m-d'),
            'nomor_antrean'    => 1,
            'kanal_daftar'     => 'EPASIEN',
            'status_antrean'   => 'CHECKED_IN',
            'created_at'       => date('Y-m-d H:i:s'),
        ]);
        $regId = (int) $this->db->insertID();

        $this->db->table('sep_bpjs')->insert([
            'registrasi_id'        => $regId,
            'no_sep'               => '0123R0011226V000001',
            'payload_response_raw' => json_encode([
                'response' => [
                    'sep' => [
                        'noSep'           => '0123R0011226V000001',
                        'tglSep'          => date('Y-m-d'),
                        'jnsPelayanan'    => 'Rawat Jalan',
                        'diagnosa'        => 'H52.1 - Myopia',
                        'poli'            => 'MAT - MATA',
                        'nmFaskesPerujuk' => 'Puskesmas Bantul I',
                        'peserta'         => [
                            'noKartu'  => '0001234567891',
                            'nama'     => 'Siti Aminah',
                            'tglLahir' => '1990-04-15',
                            'kelamin'  => 'P',
                            'noMr'     => 'RM-202612-0001',
                        ],
                    ],
                ],
            ]),
        ]);

        $baseMs = 1797900000000;
        $this->db->table('antrol_task_logs')->insertBatch([
            ['registrasi_id' => $regId, 'task_id' => 1, 'waktu_ms' => $baseMs, 'status_kirim' => 'SENT'],
            ['registrasi_id' => $regId, 'task_id' => 2, 'waktu_ms' => $baseMs + (2 * 60000), 'status_kirim' => 'SENT'],
            ['registrasi_id' => $regId, 'task_id' => 3, 'waktu_ms' => $baseMs + (5 * 60000), 'status_kirim' => 'SENT'],
            ['registrasi_id' => $regId, 'task_id' => 4, 'waktu_ms' => $baseMs + (15 * 60000), 'status_kirim' => 'SENT'],
        ]);

        $this->db->table('bridging_logs')->insert([
            'service_name'  => 'VCLAIM',
            'endpoint'      => '/SEP/2.0/insert',
            'kode_booking'  => 'BK-20261222-0001',
            'status_retry'  => 'PENDING',
            'retry_count'   => 1,
            'error_message' => 'HTTP 504 Timeout ke server BPJS (NIK 340201******0001)',
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        $this->db->table('audit_logs')->insert([
            'user_id'    => (int) $admin['id'],
            'aksi'       => 'UPDATE',
            'nama_tabel' => 'registrasi_antrean',
            'record_id'  => $regId,
            'data_lama'  => json_encode(['status_antrean' => 'BOOKED']),
            'data_baru'  => json_encode(['status_antrean' => 'CHECKED_IN']),
            'ip_address' => '127.0.0.1',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function sessionFor(string $username): array
    {
        $user = $this->db->table('users')
            ->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('username', $username)
            ->get()
            ->getRowArray();

        return [
            'user' => [
                'id'           => (int) $user['id'],
                'role_id'      => (int) $user['role_id'],
                'pasien_id'    => ! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null,
                'username'     => $user['username'],
                'nama_lengkap' => $user['nama_lengkap'],
                'kode_role'    => $user['kode_role'],
                'nama_role'    => $user['nama_role'],
            ],
            'last_activity' => time(),
        ];
    }

    private function jsonHeaders(): array
    {
        return [
            'Accept'                       => 'application/json',
            'X-Requested-With'             => 'XMLHttpRequest',
            config('Security')->headerName => csrf_hash(),
        ];
    }
}
