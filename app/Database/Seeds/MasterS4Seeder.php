<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeder awal Langkah 4 (S4):
 * - Akun contoh role PASIEN (`pasien1`) tertaut ke pasien `RM-202612-0001` (Siti Aminah)
 *   untuk pengujian Portal E-Pasien dan validasi anti-IDOR.
 */
class MasterS4Seeder extends Seeder
{
    public function run()
    {
        $pasienRole = $this->db->table('roles')->where('kode_role', 'PASIEN')->get()->getRow();
        $pasien     = $this->db->table('pasien')->where('no_rm', 'RM-202612-0001')->get()->getRow();

        if ($pasienRole && ! $this->db->table('users')->where('username', 'pasien1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => (int) $pasienRole->id,
                'username'      => 'pasien1',
                'nama_lengkap'  => $pasien ? $pasien->nama_lengkap : 'Siti Aminah',
                'password_hash' => password_hash('PasienSimrs#2026', PASSWORD_ARGON2ID),
                'status_aktif'  => true,
            ]);
        }
    }
}
