<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeder awal Langkah 3 (S3):
 * - Memastikan akun APM_KIOSK tersedia untuk terminal pengambilan tiket
 * - Contoh tiket antrean loket hari ini agar Display TV & Meja Admisi langsung siap diuji
 */
class MasterS3Seeder extends Seeder
{
    public function run()
    {
        $now   = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        // 1. Akun default terminal APM_KIOSK
        $apmRole = $this->db->table('roles')->where('kode_role', 'APM_KIOSK')->get()->getRow();
        if ($apmRole && ! $this->db->table('users')->where('username', 'apm_kiosk1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => (int) $apmRole->id,
                'username'      => 'apm_kiosk1',
                'password_hash' => password_hash('ApmSimrs#2026', PASSWORD_ARGON2ID),
                'nama_lengkap'  => 'Terminal APM Lobi Utama',
                'status_aktif'  => true,
            ]);
        }

        // 2. Contoh tiket antrean hari ini jika masih kosong
        $hasToday = $this->db->table('antrean_loket')->where('tgl_antrean', $today)->countAllResults();
        if ($hasToday === 0) {
            $loket1 = $this->db->table('loket_admisi')->where('kode_loket', 'L1-Z1')->get()->getRow();
            $loket2 = $this->db->table('loket_admisi')->where('kode_loket', 'L2-Z1')->get()->getRow() ?? $loket1;
            $loket3 = $this->db->table('loket_admisi')->where('kode_loket', 'L3-Z2')->get()->getRow() ?? $loket1;
            $admisi = $this->db->table('users')->where('username', 'admisi1')->get()->getRow();

            if (! $loket1) {
                return;
            }

            $samples = [
                [
                    'loket_id'            => (int) $loket1->id,
                    'user_admisi_id'      => $admisi ? (int) $admisi->id : null,
                    'tgl_antrean'         => $today,
                    'nomor_antrean_loket' => 'Z1-B001',
                    'jenis_antrean'       => 'BARU',
                    'waktu_ambil'         => $now,
                    'waktu_panggil'       => $now,
                    'jumlah_panggil'      => 1,
                    'status_panggil'      => 'DIPANGGIL',
                ],
                [
                    'loket_id'            => (int) ($loket2->id ?? $loket1->id),
                    'user_admisi_id'      => null,
                    'tgl_antrean'         => $today,
                    'nomor_antrean_loket' => 'Z1-E001',
                    'jenis_antrean'       => 'ESKALASI',
                    'waktu_ambil'         => $now,
                    'jumlah_panggil'      => 0,
                    'status_panggil'      => 'MENUNGGU',
                ],
                [
                    'loket_id'            => (int) ($loket3->id ?? $loket1->id),
                    'user_admisi_id'      => null,
                    'tgl_antrean'         => $today,
                    'nomor_antrean_loket' => 'Z2-B001',
                    'jenis_antrean'       => 'BARU',
                    'waktu_ambil'         => $now,
                    'jumlah_panggil'      => 0,
                    'status_panggil'      => 'MENUNGGU',
                ],
            ];

            foreach ($samples as $sample) {
                $this->db->table('antrean_loket')->insert($sample);
            }
        }
    }
}
