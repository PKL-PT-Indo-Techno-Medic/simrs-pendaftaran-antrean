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
        $now      = date('Y-m-d H:i:s');
        $today    = date('Y-m-d');
        $baseMs   = (int) round(microtime(true) * 1000) - 60000;

        // 1. Akun default terminal APM_KIOSK
        $apmRole = $this->db->table('roles')->where('kode_role', 'APM_KIOSK')->get()->getRow();
        if ($apmRole && ! $this->db->table('users')->where('username', 'apm_kiosk1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => (int) $apmRole->id,
                'username'      => 'apm_kiosk1',
                'email'         => 'apm1@simrs.local',
                'nama_lengkap'  => 'Terminal APM Lobi Utama',
                'password_hash' => password_hash('ApmSimrs#2026', PASSWORD_ARGON2ID),
                'no_hp'         => null,
                'is_active'     => true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        // 2. Contoh tiket antrean hari ini jika masih kosong
        $hasToday = $this->db->table('antrean_loket')->where('tgl_antrean', $today)->countAllResults();
        if ($hasToday === 0) {
            $loket1 = $this->db->table('loket_admisi')->where('kode_loket', 'L1-Z1')->get()->getRow();
            $admisi = $this->db->table('users')->where('username', 'admisi1')->get()->getRow();

            $samples = [
                [
                    'tgl_antrean'     => $today,
                    'zona_layanan'    => 1,
                    'jenis_antrean'   => 'BARU',
                    'nomor_urut'      => 1,
                    'kode_tiket'      => 'Z1-B001',
                    'loket_admisi_id' => $loket1->id ?? null,
                    'petugas_id'      => $admisi->id ?? null,
                    'status_antrean'  => 'DIPANGGIL',
                    'jumlah_panggil'  => 1,
                    'waktu_ambil'     => $now,
                    'waktu_ambil_ms'  => $baseMs,
                    'waktu_panggil'   => $now,
                    'waktu_panggil_ms'=> $baseMs + 30000,
                    'task1_status'    => 'QUEUED_FOR_CORE',
                    'task2_status'    => 'QUEUED_FOR_CORE',
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ],
                [
                    'tgl_antrean'     => $today,
                    'zona_layanan'    => 1,
                    'jenis_antrean'   => 'ESKALASI',
                    'nomor_urut'      => 1,
                    'kode_tiket'      => 'Z1-E001',
                    'loket_admisi_id' => null,
                    'petugas_id'      => null,
                    'status_antrean'  => 'MENUNGGU',
                    'jumlah_panggil'  => 0,
                    'waktu_ambil'     => $now,
                    'waktu_ambil_ms'  => $baseMs + 5000,
                    'task1_status'    => 'QUEUED_FOR_CORE',
                    'task2_status'    => 'PENDING',
                    'catatan_eskalasi'=> 'Gagal biometrik APM — perlu cetak SEP manual',
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ],
                [
                    'tgl_antrean'     => $today,
                    'zona_layanan'    => 2,
                    'jenis_antrean'   => 'BARU',
                    'nomor_urut'      => 1,
                    'kode_tiket'      => 'Z2-B001',
                    'loket_admisi_id' => null,
                    'petugas_id'      => null,
                    'status_antrean'  => 'MENUNGGU',
                    'jumlah_panggil'  => 0,
                    'waktu_ambil'     => $now,
                    'waktu_ambil_ms'  => $baseMs + 8000,
                    'task1_status'    => 'QUEUED_FOR_CORE',
                    'task2_status'    => 'PENDING',
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ],
            ];

            foreach ($samples as $sample) {
                $this->db->table('antrean_loket')->insert($sample);
            }
        }
    }
}
