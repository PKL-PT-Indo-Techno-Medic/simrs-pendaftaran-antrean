<?php

use App\Database\Seeds\MasterS1Seeder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class MasterS1Test extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = MasterS1Seeder::class;

    public function testGuestCannotAccessProtectedAdminRoutes(): void
    {
        $web = $this->get('/admin/master/poliklinik');
        $web->assertRedirectTo('/login');

        $api = $this->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/poliklinik');
        $api->assertStatus(401);
    }

    public function testNonAdminRoleReceivesForbidden403(): void
    {
        $admisi = $this->db->table('users')
            ->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('username', 'admisi1')
            ->get()
            ->getRowArray();

        $sessionData = [
            'user' => [
                'id'           => (int) $admisi['id'],
                'role_id'      => (int) $admisi['role_id'],
                'username'     => $admisi['username'],
                'nama_lengkap' => $admisi['nama_lengkap'],
                'kode_role'    => $admisi['kode_role'],
                'nama_role'    => $admisi['nama_role'],
            ],
            'last_activity' => time(),
        ];

        $res = $this->withSession($sessionData)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/users');

        $res->assertStatus(403);
    }

    public function testAdminLoginWithArgon2idAndCsrf(): void
    {
        $token = csrf_hash();

        $res = $this->post('/login', [
            csrf_token() => $token,
            'username'   => 'admin',
            'password'   => 'AdminSimrs#2026',
        ]);

        $res->assertRedirectTo('/dashboard');
        $this->assertSame('ADMIN', session()->get('user')['kode_role'] ?? null);
    }

    public function testPaginationCapsPerPageAndRejectsSqlInjectionSort(): void
    {
        $session = $this->adminSession();

        $res = $this->withSession($session)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/poliklinik?page=1&per_page=999999&sort_by=id;DROP+TABLE+users&sort_dir=asc&zona_layanan=ZONA_1&search=mata');

        $res->assertStatus(200);
        $json = json_decode($res->getJSON(), true);

        $this->assertSame(100, $json['meta']['per_page']);
        $this->assertSame(1, $json['meta']['current_page']);
        $this->assertArrayHasKey('total_data', $json['meta']);
        $this->assertArrayHasKey('total_pages', $json['meta']);
        $this->assertArrayHasKey('has_next', $json['meta']);
        $this->assertArrayHasKey('has_prev', $json['meta']);
        $this->assertNotEmpty($json['data']);
        $this->assertSame('MAT', $json['data'][0]['kode_poli']);
    }

    public function testPoliklinikDokterPenjaminLoketConfigAndUserCrud(): void
    {
        $session = $this->adminSession();

        // 1. Create Poliklinik
        $poliRes = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/poliklinik', [
                'kode_poli'       => 'KUL',
                'nama_poli'       => 'Poliklinik Kulit & Kelamin',
                'zona_layanan'    => 1,
                'kode_bpjs_hfis'  => 'KUL',
                'ihs_location_id' => 'loc-kul-001',
                'sesi_pagi'       => true,
                'sesi_sore'       => true,
            ]);
        $poliRes->assertStatus(201);
        $poliJson = json_decode($poliRes->getJSON(), true);
        $poliId   = (int) $poliJson['data']['id'];

        // 2. Create Dokter linked to Poliklinik
        $dokRes = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/dokter', [
                'kode_dokter'         => 'DR-KUL-01',
                'nama_dokter'         => 'dr. Sinta Dewi, Sp.DV',
                'spesialisasi'        => 'Dermatologi',
                'poliklinik_id'       => $poliId,
                'kode_bpjs_hfis'      => '100999',
                'ihs_practitioner_id' => '100098899',
                'no_sip'              => '503/SIP/2026/099',
            ]);
        $dokRes->assertStatus(201);

        // 3. Create Penjamin
        $penRes = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/penjamin', [
                'kode_penjamin'     => 'JASARAHARJA',
                'nama_penjamin'     => 'Jasa Raharja',
                'jenis_penjamin'    => 'ASURANSI',
                'batas_hari_daftar' => 5,
                'is_vclaim'         => false,
                'is_antrol'         => false,
            ]);
        $penRes->assertStatus(201);

        // 4. Create Loket
        $lokRes = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/loket', [
                'kode_loket'    => 'L5-Z1',
                'nama_loket'    => 'Loket 5 Umum Zona 1',
                'zona_layanan'  => 1,
                'tipe_loket'    => 'UMUM',
                'lokasi_lantai' => 'Lantai 1',
            ]);
        $lokRes->assertStatus(201);

        // 5. Batch Update System Configs
        $cfgRes = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->put('/api/admin/configs/batch', [
                'configs' => [
                    'rs_nama'         => 'RSUD Uji Terpadu',
                    'jam_loket_jumat' => '07:00-10:00',
                ],
            ]);
        $cfgRes->assertStatus(200);
        $cfgJson = json_decode($cfgRes->getJSON(), true);
        $this->assertSame(2, $cfgJson['updated_count']);

        // 6. Create User with Argon2id & verify password_hash never exposed
        $pasienRole = $this->db->table('roles')->where('kode_role', 'PASIEN')->get()->getRowArray();
        $usrRes     = $this->withSession($session)
            ->withHeaders($this->jsonHeaders())
            ->withBodyFormat('json')
            ->post('/api/admin/users', [
                'username'     => 'pasien_uji',
                'email'        => 'pasien@simrs.local',
                'nama_lengkap' => 'Budi Santoso',
                'role_id'      => (int) $pasienRole['id'],
                'password'     => 'RahasiaSimrs#123',
            ]);
        $usrRes->assertStatus(201);

        $listRes = $this->withSession($session)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/admin/users?search=pasien_uji');
        $listRes->assertStatus(200);
        $listJson = json_decode($listRes->getJSON(), true);
        $this->assertArrayNotHasKey('password_hash', $listJson['data'][0]);

        // Verify password hash in DB uses Argon2id
        $dbUser = $this->db->table('users')->where('username', 'pasien_uji')->get()->getRowArray();
        $this->assertStringStartsWith('$argon2id$', $dbUser['password_hash']);
    }

    private function adminSession(): array
    {
        $admin = $this->db->table('users')
            ->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('username', 'admin')
            ->get()
            ->getRowArray();

        return [
            'user' => [
                'id'           => (int) $admin['id'],
                'role_id'      => (int) $admin['role_id'],
                'username'     => $admin['username'],
                'nama_lengkap' => $admin['nama_lengkap'],
                'kode_role'    => $admin['kode_role'],
                'nama_role'    => $admin['nama_role'],
            ],
            'last_activity' => time(),
        ];
    }

    private function jsonHeaders(): array
    {
        return [
            'Accept'                             => 'application/json',
            'X-Requested-With'                   => 'XMLHttpRequest',
            config('Security')->headerName       => csrf_hash(),
        ];
    }
}
