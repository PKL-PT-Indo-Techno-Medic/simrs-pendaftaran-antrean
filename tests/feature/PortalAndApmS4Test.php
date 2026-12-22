<?php

use App\Database\Seeds\MasterS1Seeder;
use App\Database\Seeds\MasterS2Seeder;
use App\Database\Seeds\MasterS3Seeder;
use App\Database\Seeds\MasterS4Seeder;
use App\Services\CoreBridgeClient;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class PortalAndApmS4Test extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = [
        MasterS1Seeder::class,
        MasterS2Seeder::class,
        MasterS3Seeder::class,
        MasterS4Seeder::class,
    ];

    protected function tearDown(): void
    {
        Services::resetSingle('coreBridge');
        parent::tearDown();
    }

    public function testPortalCatalogEnforcesH30BpjsAndH5UmumLimits(): void
    {
        $pasienSession = $this->sessionFor('pasien1');
        $bpjs          = $this->db->table('penjamin')->where('kode_penjamin', 'BPJS')->get()->getRowArray();
        $umum          = $this->db->table('penjamin')->where('kode_penjamin', 'UMUM')->get()->getRowArray();
        $h10           = date('Y-m-d', strtotime('+10 days'));

        // UMUM pada H+10 harus ditolak window (maks H-5)
        $umumRes = $this->withSession($pasienSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get("/api/portal/slots?tgl_periksa={$h10}&penjamin_id=" . $umum['id']);
        $umumRes->assertStatus(200);
        $umumJson = json_decode($umumRes->getJSON(), true);
        $this->assertFalse($umumJson['window_valid']);
        $this->assertStringContainsString('H-5', $umumJson['window_message']);

        // BPJS pada H+10 harus valid (maks H-30)
        $bpjsRes = $this->withSession($pasienSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get("/api/portal/slots?tgl_periksa={$h10}&penjamin_id=" . $bpjs['id']);
        $bpjsRes->assertStatus(200);
        $bpjsJson = json_decode($bpjsRes->getJSON(), true);
        $this->assertTrue($bpjsJson['window_valid']);
        $this->assertSame(30, $bpjsJson['batas_hari_daftar']);
    }

    public function testPortalBookingEnforcesAntiIdorAndForwardsToDev1Service(): void
    {
        $pasienSession = $this->sessionFor('pasien1');
        $ownPasienId   = (int) $pasienSession['user']['pasien_id'];
        $otherPasien   = $this->db->table('pasien')->where('no_rm', 'RM-202612-0002')->get()->getRowArray();
        $slot          = $this->db->table('kuota_harian')
            ->where('tgl_periksa >', date('Y-m-d'))
            ->where('tgl_periksa <=', date('Y-m-d', strtotime('+5 days')))
            ->where('status_kuota', 'BUKA')
            ->limit(1)
            ->get()
            ->getRowArray();
        $bpjs = $this->db->table('penjamin')->where('kode_penjamin', 'BPJS')->get()->getRowArray();

        $capturedPayload = null;
        $mockBridge      = new class ($capturedPayload) extends CoreBridgeClient {
            public function __construct(private mixed &$captured)
            {
            }

            public function forwardPortalBooking(array $payload): array
            {
                $this->captured = $payload;

                return [
                    'ok'          => true,
                    'http_status' => 201,
                    'message'     => 'Reservasi berhasil dibuat.',
                    'data'        => [
                        'kode_booking'  => 'BK-20261222-0001',
                        'no_rawat'      => '2026/12/22/000001',
                        'nomor_antrean' => 1,
                    ],
                ];
            }
        };
        Services::injectMock('coreBridge', $mockBridge);

        // Pasien1 mencoba memalsukan pasien_id milik pasien lain -> wajib tertimpa oleh ID miliknya sendiri (Anti-IDOR)
        $res = $this->withSession($pasienSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/portal/booking', [
                'pasien_id'        => (int) $otherPasien['id'],
                'jadwal_dokter_id' => (int) $slot['jadwal_dokter_id'],
                'penjamin_id'      => (int) $bpjs['id'],
                'tgl_periksa'      => $slot['tgl_periksa'],
            ]);

        $res->assertStatus(201);
        $this->assertSame($ownPasienId, $capturedPayload['pasien_id']);
        $this->assertNotSame((int) $otherPasien['id'], $capturedPayload['pasien_id']);
        $this->assertSame('EPASIEN', $capturedPayload['kanal']);
    }

    public function testApmRbacAndHttpFallbackHandling201_202_409_422(): void
    {
        // Role PASIEN tidak boleh mengakses terminal APM -> 403
        $pasienSession = $this->sessionFor('pasien1');
        $forbid        = $this->withSession($pasienSession)->get('/apm');
        $forbid->assertStatus(403);

        $apmSession = $this->sessionFor('apm_kiosk1');
        $apmPage    = $this->withSession($apmSession)->get('/apm');
        $apmPage->assertStatus(200);

        $statusSequence = [201, 202, 409, 422];
        $expectedAction = [
            201 => 'CETAK_STRUK_SEP',
            202 => 'TUNGGU_POLI_PENDING_SEP',
            409 => 'PILIH_JADWAL_LAIN',
            422 => 'ESKALASI_LOKET',
        ];

        foreach ($statusSequence as $code) {
            $mockBridge = new class ($code) extends CoreBridgeClient {
                public function __construct(private int $code)
                {
                }

                public function forwardApmCheckIn(string $kodeBooking): array
                {
                    return [
                        'ok'          => in_array($this->code, [200, 201, 202], true),
                        'http_status' => $this->code,
                        'message'     => "Simulated HTTP {$this->code}",
                        'data'        => ['kode_booking' => $kodeBooking],
                    ];
                }
            };
            Services::injectMock('coreBridge', $mockBridge);

            $res = $this->withSession($apmSession)
                ->withHeaders($this->jsonHeaders())
                ->withBodyFormat('json')
                ->post('/api/apm/checkin', ['kode_booking' => 'BK-TEST-001']);

            $res->assertStatus($code);
            $json = json_decode($res->getJSON(), true);
            $this->assertSame($expectedAction[$code], $json['fallback_action']);
        }
    }

    private function sessionFor(string $username): array
    {
        $user = $this->db->table('users')
            ->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('username', $username)
            ->get()
            ->getRowArray();

        $pasienId = ! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null;
        if ($pasienId === null && strtoupper((string) ($user['kode_role'] ?? '')) === 'PASIEN') {
            $pRow = $this->db->table('pasien')
                ->where('LOWER(nama_lengkap)', strtolower((string) $user['nama_lengkap']))
                ->get()
                ->getRowArray();
            $pasienId = $pRow ? (int) $pRow['id'] : null;
        }

        return [
            'user' => [
                'id'           => (int) $user['id'],
                'role_id'      => (int) $user['role_id'],
                'pasien_id'    => $pasienId,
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
