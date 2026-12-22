<?php

use App\Database\Seeds\MasterS1Seeder;
use App\Database\Seeds\MasterS2Seeder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class MasterS2Test extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = [MasterS1Seeder::class, MasterS2Seeder::class];

    public function testAdmisiCanQuickSearchAndCreateDaruratPatientWithNullNik(): void
    {
        $admisiSession = $this->sessionFor('admisi1');

        // 1. Instant search < 500 ms
        $searchRes = $this->withSession($admisiSession)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/pasien/search?q=Siti');
        $searchRes->assertStatus(200);
        $searchJson = json_decode($searchRes->getJSON(), true);
        $this->assertNotEmpty($searchJson['data']);
        $this->assertLessThan(500.0, (float) $searchJson['elapsed_ms']);

        // 2. Non-darurat tanpa NIK ditolak 422
        $failRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/pasien', [
                'nama_lengkap'    => 'Pasien Reguler Tanpa NIK',
                'jenis_kelamin'   => 'L',
                'is_darurat_bayi' => false,
            ]);
        $failRes->assertStatus(422);

        // 3. Darurat / Bayi dengan NIK = NULL sukses 201 & No. RM terformat rapi
        $okRes = $this->withSession($admisiSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/pasien', [
                'nama_lengkap'    => 'Mr. X (Korban Laka IGD)',
                'jenis_kelamin'   => 'L',
                'is_darurat_bayi' => true,
                'nik'             => '',
            ]);
        $okRes->assertStatus(201);
        $okJson = json_decode($okRes->getJSON(), true);
        $this->assertNull($okJson['data']['nik']);
        $this->assertMatchesRegularExpression('/^RM-\d{6}-\d{4}$/', $okJson['data']['no_rm']);
    }

    public function testJadwalDokterRejectsOverlappingScheduleWith409(): void
    {
        $adminSession = $this->sessionFor('admin');

        $dokter = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-MAT-01')->get()->getRowArray();
        $poli1  = $this->db->table('poliklinik')->where('kode_poli_rs', 'MAT')->get()->getRowArray();
        $poli2  = $this->db->table('poliklinik')->where('kode_poli_rs', 'THT')->get()->getRowArray();

        // DR-MAT-01 sudah praktik Senin (hari_ke=1) pukul 08:00-12:00.
        // Menambah jam 11:00-14:00 di hari Senin untuk dokter yang sama harus ditolak 409.
        $conflictRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/jadwal-dokter', [
                'dokter_id'         => (int) $dokter['id'],
                'poliklinik_id'     => (int) $poli2['id'],
                'hari_minggu'       => 1,
                'sesi'              => 'PAGI',
                'jam_mulai'         => '11:00',
                'jam_selesai'       => '14:00',
                'kuota_jkn'         => 15,
                'kuota_non_jkn'     => 5,
                'batas_tutup_menit' => 60,
            ]);
        $conflictRes->assertStatus(409);

        // Sesi SORE 15:00-17:00 di hari yang sama tidak bentrok -> harus 201.
        $okRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/jadwal-dokter', [
                'dokter_id'         => (int) $dokter['id'],
                'poliklinik_id'     => (int) $poli1['id'],
                'hari_minggu'       => 1,
                'sesi'              => 'SORE',
                'jam_mulai'         => '15:00',
                'jam_selesai'       => '17:00',
                'kuota_jkn'         => 15,
                'kuota_non_jkn'     => 5,
                'batas_tutup_menit' => 60,
            ]);
        $okRes->assertStatus(201);
    }

    public function testKuotaGeneratorIsIdempotentAndProtectsUsedQuota(): void
    {
        $adminSession = $this->sessionFor('admin');

        $slot = $this->db->table('kuota_harian')->limit(1)->get()->getRowArray();
        $this->assertNotEmpty($slot);

        // Simulasikan ada 3 pasien JKN yang sudah mendaftar pada slot ini
        $this->db->table('kuota_harian')
            ->where('id', (int) $slot['id'])
            ->update(['kuota_terpakai_jkn' => 3]);

        // Kontrol admin: ubah status ke CUTI dengan batas maks < terpakai (2 < 3) -> ditolak 422
        $badSlotRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->patch('/api/admin/kuota-harian/' . $slot['id'] . '/slot', [
                'status_slot'    => 'CUTI',
                'kuota_jkn_maks' => 2,
            ]);
        $badSlotRes->assertStatus(422);

        // Ubah status ke CUTI dengan kuota_jkn_maks = 3 (>= terpakai) -> sukses 200
        $okSlotRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->patch('/api/admin/kuota-harian/' . $slot['id'] . '/slot', [
                'status_slot'    => 'CUTI',
                'kuota_jkn_maks' => 3,
                'catatan'        => 'Dokter dinas luar',
            ]);
        $okSlotRes->assertStatus(200);

        // Jalankan generator ulang H..H+30 -> slot existing dilewati, status CUTI & terpakai=3 tetap utuh
        $genRes = $this->withSession($adminSession)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/kuota-harian/generate', [
                'tgl_mulai'   => date('Y-m-d'),
                'tgl_selesai' => date('Y-m-d', strtotime('+30 days')),
            ]);
        $genRes->assertStatus(200);
        $genJson = json_decode($genRes->getJSON(), true);
        $this->assertSame(0, $genJson['data']['created']);
        $this->assertGreaterThan(0, $genJson['data']['skipped']);

        $reloaded = $this->db->table('kuota_harian')->where('id', (int) $slot['id'])->get()->getRowArray();
        $this->assertSame('CUTI', $reloaded['status_kuota']);
        $this->assertSame(3, (int) $reloaded['kuota_terpakai_jkn']);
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
