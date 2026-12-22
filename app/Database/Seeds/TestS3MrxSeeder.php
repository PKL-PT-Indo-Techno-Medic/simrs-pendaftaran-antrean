<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class TestS3MrxSeeder extends Seeder
{
    public function run()
    {
        $existing = $this->db->table('pasien')->where('no_rm', '00-00-09-99')->get()->getRowArray();

        if (! $existing) {
            $this->db->table('pasien')->insert([
                'no_rm'         => '00-00-09-99',
                'nik'           => null, // Skenario pasien IGD tak sadar tanpa KTP
                'no_bpjs'       => null,
                'nama_lengkap'  => 'Mr. X (Pasien IGD Tanpa Identitas)',
                'tgl_lahir'     => null,
                'jenis_kelamin' => 'U',
                'status_pasien' => 'AKTIF',
            ]);
            $id = (int) $this->db->insertID();
        } else {
            $id = (int) $existing['id'];
        }

        echo "Pasien uji Mr. X siap! ID = {$id}, No. RM = 00-00-09-99 (NIK = NULL)\n";
    }
}
