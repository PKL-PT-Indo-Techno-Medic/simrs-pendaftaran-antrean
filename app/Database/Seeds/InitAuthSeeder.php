<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class InitAuthSeeder extends Seeder
{
    public function run()
    {
        // Seed 4 Role 
        $roles = [
            ['kode_role' => 'ADMIN',     'nama_role' => 'Admin SIMRS',         'deskripsi' => 'Kelola master data, jadwal, konfigurasi, dan monitor log'],
            ['kode_role' => 'ADMISI',    'nama_role' => 'Petugas Admisi',      'deskripsi' => 'Verifikasi pasien baru, panggil antrean loket, eskalasi SEP'],
            ['kode_role' => 'APM_KIOSK', 'nama_role' => 'Mesin Kios APM',      'deskripsi' => 'Akses perangkat anjungan pendaftaran mandiri di lobi'],
            ['kode_role' => 'PASIEN',    'nama_role' => 'Pasien E-Pasien',     'deskripsi' => 'Akses pasien lama untuk daftar daring, cek status, dan batal'],
        ];

        foreach ($roles as $role) {
            $exists = $this->db->table('roles')->where('kode_role', $role['kode_role'])->get()->getRow();
            if (! $exists) {
                $this->db->table('roles')->insert($role);
            }
        }

        // Ambil peta kode_role => id
        $roleMap = [];
        foreach ($this->db->table('roles')->get()->getResultArray() as $row) {
            $roleMap[$row['kode_role']] = (int) $row['id'];
        }

        // Gunakan Argon2id jika tersedia di PHP Windows, fallback aman ke Bcrypt
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $defaultHash = password_hash('Password123!', $algo);

        // Seed 4 Akun Pengujian (1 per role)
        $users = [
            ['role_id' => $roleMap['ADMIN'],     'username' => 'admin_rs',    'password_hash' => $defaultHash, 'nama_lengkap' => 'Admin SIMRS Utama',    'status_aktif' => true],
            ['role_id' => $roleMap['ADMISI'],    'username' => 'admisi_01',   'password_hash' => $defaultHash, 'nama_lengkap' => 'Siti Loket Zona 1',    'status_aktif' => true],
            ['role_id' => $roleMap['APM_KIOSK'], 'username' => 'apm_lobi_01', 'password_hash' => $defaultHash, 'nama_lengkap' => 'Kios APM Lobi Utama',  'status_aktif' => true],
            ['role_id' => $roleMap['PASIEN'],    'username' => 'pasien_demo', 'password_hash' => $defaultHash, 'nama_lengkap' => 'Budi Santoso (Pasien)','status_aktif' => true],
        ];

        foreach ($users as $user) {
            $exists = $this->db->table('users')->where('username', $user['username'])->get()->getRow();
            if (! $exists) {
                $this->db->table('users')->insert($user);
            }
        }
    }
}
