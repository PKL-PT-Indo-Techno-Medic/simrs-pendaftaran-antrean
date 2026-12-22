<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class TestS4LoketSeeder extends Seeder
{
    public function run()
    {
        $loket = $this->db->table('loket_admisi')->where('kode_loket', 'LKT-01')->get()->getRowArray();
        if (! $loket) {
            $this->db->table('loket_admisi')->insert([
                'kode_loket'   => 'LKT-01',
                'nama_loket'   => 'Loket 1 - Pasien Baru Zona 2',
                'zona_layanan' => 'ZONA_2',
                'tipe_loket'   => 'PASIEN_BARU',
                'status_buka'  => true,
            ]);
            $loketId = (int) $this->db->insertID();
        } else {
            $loketId = (int) $loket['id'];
        }

        $this->db->table('antrean_loket')->insert([
            'loket_id'            => $loketId,
            'tgl_antrean'         => date('Y-m-d'),
            'nomor_antrean_loket' => 'L1-' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT),
            'jenis_antrean'       => 'BARU',
            'waktu_ambil'         => date('Y-m-d H:i:s'),
            'status_panggil'      => 'SELESAI',
        ]);
        $antreanLoketId = (int) $this->db->insertID();

        echo "Tiket Antrean Loket Pasien Baru siap! antrean_loket_id = {$antreanLoketId}\n";
    }
}
