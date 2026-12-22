<?php

use App\Database\Seeds\MasterS1Seeder;
use App\Database\Seeds\MasterS2Seeder;
use App\Database\Seeds\MasterS3Seeder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class LoketS3Test extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = [MasterS1Seeder::class, MasterS2Seeder::class, MasterS3Seeder::class];

    public function testApmKioskCanTakeTicketWithTask1HookButCannotCallAdmisi(): void
    {
        $apmSession = $this->sessionFor('apm_kiosk1');

        // APM_KIOSK boleh ambil tiket (Task ID 1)
        $tiketRes = $this->withSession($apmSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/loket/tiket', [
                'zona_layanan'  => 1,
                'jenis_antrean' => 'BARU',
            ]);
        $tiketRes->assertStatus(201);
        $json = json_decode($tiketRes->getJSON(), true);

        $this->assertSame('MENUNGGU', $json['data']['status_antrean']);
        $this->assertSame(1, $json['task_hook']['task_id']);
        $this->assertGreaterThan(0, (int) $json['data']['waktu_ambil_ms']);

        // APM_KIOSK tidak boleh memanggil di meja admisi -> 403
        $loket  = $this->db->table('loket_admisi')->where('kode_loket', 'L1-Z1')->get()->getRowArray();
        $forbid = $this->withSession($apmSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/loket/panggil', ['loket_admisi_id' => (int) $loket['id']]);
        $forbid->assertStatus(403);
    }

    public function testAdmisiCallRecallSkipFinishAndTask2TimestampOrdering(): void
    {
        $admisiSession = $this->sessionFor('admisi1');
        $loket         = $this->db->table('loket_admisi')->where('kode_loket', 'L2-Z1')->get()->getRowArray();

        // Panggil tiket ESKALASI Z1-E001 dari seeder -> Hook Task ID 2
        $callRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/loket/panggil', ['loket_admisi_id' => (int) $loket['id']]);
        $callRes->assertStatus(200);
        $callJson = json_decode($callRes->getJSON(), true);

        $ticketId = (int) $callJson['data']['id'];
        $this->assertSame('DIPANGGIL', $callJson['data']['status_antrean']);
        $this->assertSame(1, (int) $callJson['data']['jumlah_panggil']);
        $this->assertSame(2, $callJson['task_hook']['task_id']);
        $this->assertGreaterThan((int) $callJson['data']['waktu_ambil_ms'], (int) $callJson['data']['waktu_panggil_ms']);

        // Panggil ulang -> jumlah_panggil menjadi 2
        $recallRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->patch("/api/loket/{$ticketId}/panggil-ulang", ['loket_admisi_id' => (int) $loket['id']]);
        $recallRes->assertStatus(200);
        $recallJson = json_decode($recallRes->getJSON(), true);
        $this->assertSame(2, (int) $recallJson['data']['jumlah_panggil']);

        // Lewati -> status LEWAT
        $skipRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->patch("/api/loket/{$ticketId}/lewat", []);
        $skipRes->assertStatus(200);
        $this->assertSame('LEWAT', json_decode($skipRes->getJSON(), true)['data']['status_antrean']);

        // Panggil lagi tiket yang LEWAT, lalu Selesai
        $reCallSkipped = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/loket/panggil', [
                'loket_admisi_id' => (int) $loket['id'],
                'ticket_id'       => $ticketId,
            ]);
        $reCallSkipped->assertStatus(200);

        $finishRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->patch("/api/loket/{$ticketId}/selesai", []);
        $finishRes->assertStatus(200);
        $this->assertSame('SELESAI', json_decode($finishRes->getJSON(), true)['data']['status_antrean']);
    }

    public function testDisplayTvAndSseStreamArePublicAndContainNoPatientPii(): void
    {
        $pageRes = $this->get('/display-tv');
        $pageRes->assertStatus(200);

        $apiRes = $this->get('/api/display/status?zona=1');
        $apiRes->assertStatus(200);
        $json = json_decode($apiRes->getJSON(), true);

        $this->assertNotEmpty($json['data']['active_calls']);
        $firstCall = $json['data']['active_calls'][0];
        $this->assertArrayNotHasKey('nik', $firstCall);
        $this->assertArrayNotHasKey('no_rm', $firstCall);
        $this->assertArrayNotHasKey('nama_lengkap', $firstCall);

        $sseRes = $this->get('/api/display/stream');
        $sseRes->assertStatus(200);
        $this->assertStringContainsString('event: display_update', $sseRes->response()->getBody());
    }

    public function testEscalationFormLinksAntreanLoketIdToSubsistemAHook(): void
    {
        $admisiSession = $this->sessionFor('admisi1');
        $activeTicket  = $this->db->table('antrean_loket')->where('status_panggil', 'DIPANGGIL')->get()->getRowArray();
        $pasien        = $this->db->table('pasien')->where('no_rm', 'RM-202612-0001')->get()->getRowArray();
        $jadwal        = $this->db->table('jadwal_dokter')->limit(1)->get()->getRowArray();
        $penjamin      = $this->db->table('penjamin')->where('kode_penjamin', 'BPJS')->get()->getRowArray();

        $capturedPayload = null;
        $mockBridge      = new class ($capturedPayload) extends \App\Services\CoreBridgeClient {
            public function __construct(private mixed &$captured)
            {
            }

            public function forwardLoketEscalationRegistration(array $payload): array
            {
                $this->captured = $payload;

                return [
                    'ok'          => true,
                    'http_status' => 201,
                    'message'     => 'Registrasi loket berhasil diproses oleh Subsistem A.',
                    'data'        => ['kode_booking' => 'BK-ESK-0001'],
                ];
            }
        };
        \Config\Services::injectMock('coreBridge', $mockBridge);

        $res = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/loket/eskalasi-registrasi', [
                'antrean_loket_id' => (int) $activeTicket['id'],
                'pasien_id'        => (int) $pasien['id'],
                'jadwal_dokter_id' => (int) $jadwal['id'],
                'penjamin_id'      => (int) $penjamin['id'],
                'tgl_periksa'      => date('Y-m-d'),
                'status_biometrik' => 'BYPASS_FRISTA',
                'no_rujukan'       => '0123R0011226B000001',
                'catatan_eskalasi' => 'Gagal scan sidik jari di APM',
            ]);

        $res->assertStatus(201);
        $this->assertSame((int) $activeTicket['id'], $capturedPayload['antrean_loket_id']);
        $this->assertSame('LOKET', $capturedPayload['kanal']);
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
