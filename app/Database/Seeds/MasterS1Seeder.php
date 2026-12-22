<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeder awal Langkah 1 (S1):
 * - 4 Role RBAC standar (ADMIN, ADMISI, APM_KIOSK, PASIEN)
 * - Akun default ADMIN & ADMISI (Argon2id)
 * - Master Poliklinik (Zona 1 & Zona 2)
 * - Master Dokter
 * - Master Penjamin (BPJS H-30, Umum & Asuransi H-5)
 * - Master Loket Admisi
 * - Multi-Config RS (Kop Cetak RS & Jam Operasional Loket per Hari)
 */
class MasterS1Seeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        // 1. Roles
        $roles = [
            ['kode_role' => 'ADMIN', 'nama_role' => 'Administrator Sistem', 'deskripsi' => 'Akses penuh manajemen master data, konfigurasi RS, pengguna, dan monitoring log.'],
            ['kode_role' => 'ADMISI', 'nama_role' => 'Petugas Loket Admisi', 'deskripsi' => 'Mengelola antrean loket, verifikasi pasien baru, eskalasi SEP, dan pemanggilan TV.'],
            ['kode_role' => 'APM_KIOSK', 'nama_role' => 'Anjungan Pendaftaran Mandiri', 'deskripsi' => 'Akun terminal kios APM untuk check-in mandiri dan tiket antrean loket.'],
            ['kode_role' => 'PASIEN', 'nama_role' => 'Pasien / Portal E-Pasien', 'deskripsi' => 'Akses portal pendaftaran daring, cek status reservasi, dan pembatalan mandiri.'],
        ];

        foreach ($roles as $role) {
            $exists = $this->db->table('roles')->where('kode_role', $role['kode_role'])->get()->getRow();
            if (! $exists) {
                $this->db->table('roles')->insert($role);
            }
        }

        $adminRole  = $this->db->table('roles')->where('kode_role', 'ADMIN')->get()->getRow();
        $admisiRole = $this->db->table('roles')->where('kode_role', 'ADMISI')->get()->getRow();

        // 2. Users (Argon2id)
        if ($adminRole && ! $this->db->table('users')->where('username', 'admin')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => $adminRole->id,
                'username'      => 'admin',
                'password_hash' => password_hash('AdminSimrs#2026', PASSWORD_ARGON2ID),
                'nama_lengkap'  => 'Administrator SIMRS',
                'status_aktif'  => true,
            ]);
        }

        if ($admisiRole && ! $this->db->table('users')->where('username', 'admisi1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => $admisiRole->id,
                'username'      => 'admisi1',
                'password_hash' => password_hash('AdmisiSimrs#2026', PASSWORD_ARGON2ID),
                'nama_lengkap'  => 'Petugas Admisi Zona 1',
                'status_aktif'  => true,
            ]);
        }

        $adminUser = $this->db->table('users')->where('username', 'admin')->get()->getRow()
            ?? $this->db->table('users')->orderBy('id', 'ASC')->get()->getRow();
        $adminUserId = $adminUser ? (int) $adminUser->id : 1;

        // 3. Poliklinik (Zona 1 & Zona 2 sesuai SKPL)
        $polis = [
            ['kode_poli_rs' => 'MAT', 'nama_poli' => 'Poliklinik Mata', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'MAT', 'ihs_location_id' => 'loc-mat-001'],
            ['kode_poli_rs' => 'THT', 'nama_poli' => 'Poliklinik THT-KL', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'THT', 'ihs_location_id' => 'loc-tht-001'],
            ['kode_poli_rs' => 'SAR', 'nama_poli' => 'Poliklinik Saraf', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'SAR', 'ihs_location_id' => 'loc-sar-001'],
            ['kode_poli_rs' => 'GIG', 'nama_poli' => 'Poliklinik Gigi & Mulut', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'GIG', 'ihs_location_id' => 'loc-gig-001'],
            ['kode_poli_rs' => 'OBG', 'nama_poli' => 'Poliklinik Kebidanan & Kandungan', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'OBG', 'ihs_location_id' => 'loc-obg-001'],
            ['kode_poli_rs' => 'ONK', 'nama_poli' => 'Poliklinik Onkologi', 'zona_layanan' => 'ZONA_1', 'kode_poli_bpjs' => 'ONK', 'ihs_location_id' => 'loc-onk-001'],
            ['kode_poli_rs' => 'INT', 'nama_poli' => 'Poliklinik Penyakit Dalam', 'zona_layanan' => 'ZONA_2', 'kode_poli_bpjs' => 'INT', 'ihs_location_id' => 'loc-int-001'],
            ['kode_poli_rs' => 'PAR', 'nama_poli' => 'Poliklinik Paru', 'zona_layanan' => 'ZONA_2', 'kode_poli_bpjs' => 'PAR', 'ihs_location_id' => 'loc-par-001'],
            ['kode_poli_rs' => 'JAN', 'nama_poli' => 'Poliklinik Jantung & Pembuluh Darah', 'zona_layanan' => 'ZONA_2', 'kode_poli_bpjs' => 'JAN', 'ihs_location_id' => 'loc-jan-001'],
        ];

        foreach ($polis as $poli) {
            if (! $this->db->table('poliklinik')->where('kode_poli_rs', $poli['kode_poli_rs'])->get()->getRow()) {
                $this->db->table('poliklinik')->insert(array_merge($poli, [
                    'status_aktif' => true,
                ]));
            }
        }

        // 4. Dokter
        $dokters = [
            [
                'kode_dokter_rs'      => 'DR-MAT-01',
                'nama_dokter'         => 'dr. Ratna Kusuma, Sp.M',
                'spesialisasi'        => 'Spesialis Mata',
                'kode_dokter_bpjs'    => '100231',
                'ihs_practitioner_id' => '100098801',
                'no_sip'              => '503/SIP-DR/2025/001',
            ],
            [
                'kode_dokter_rs'      => 'DR-INT-01',
                'nama_dokter'         => 'dr. Hendro Wijaya, Sp.PD',
                'spesialisasi'        => 'Spesialis Penyakit Dalam',
                'kode_dokter_bpjs'    => '100452',
                'ihs_practitioner_id' => '100098802',
                'no_sip'              => '503/SIP-DR/2025/002',
            ],
            [
                'kode_dokter_rs'      => 'DR-JAN-01',
                'nama_dokter'         => 'dr. Aditya Pratama, Sp.JP',
                'spesialisasi'        => 'Spesialis Jantung dan Pembuluh Darah',
                'kode_dokter_bpjs'    => '100789',
                'ihs_practitioner_id' => '100098803',
                'no_sip'              => '503/SIP-DR/2025/003',
            ],
        ];

        foreach ($dokters as $dokter) {
            if (! $this->db->table('dokter')->where('kode_dokter_rs', $dokter['kode_dokter_rs'])->get()->getRow()) {
                $this->db->table('dokter')->insert(array_merge($dokter, [
                    'status_aktif' => true,
                ]));
            }
        }

        // 5. Penjamin (BPJS H-30, Umum & Asuransi H-5)
        $penjamins = [
            [
                'kode_penjamin'         => 'BPJS',
                'nama_penjamin'         => 'BPJS Kesehatan (JKN)',
                'tipe_penjamin'         => 'BPJS',
                'batas_hari_daftar'     => 30,
                'wajib_bridging_vclaim' => true,
            ],
            [
                'kode_penjamin'         => 'UMUM',
                'nama_penjamin'         => 'Pasien Umum / Tunai',
                'tipe_penjamin'         => 'UMUM',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
            [
                'kode_penjamin'         => 'ASURANSI',
                'nama_penjamin'         => 'Asuransi Swasta / Perusahaan',
                'tipe_penjamin'         => 'ASURANSI',
                'batas_hari_daftar'     => 5,
                'wajib_bridging_vclaim' => false,
            ],
        ];

        foreach ($penjamins as $penjamin) {
            if (! $this->db->table('penjamin')->where('kode_penjamin', $penjamin['kode_penjamin'])->get()->getRow()) {
                $this->db->table('penjamin')->insert($penjamin);
            }
        }

        // 6. Loket Admisi
        $lokets = [
            ['kode_loket' => 'L1-Z1', 'nama_loket' => 'Loket 1 (Pasien Baru Zona 1)', 'zona_layanan' => 'ZONA_1', 'tipe_loket' => 'BARU'],
            ['kode_loket' => 'L2-Z1', 'nama_loket' => 'Loket 2 (Eskalasi BPJS Zona 1)', 'zona_layanan' => 'ZONA_1', 'tipe_loket' => 'ESKALASI'],
            ['kode_loket' => 'L3-Z2', 'nama_loket' => 'Loket 3 (Pasien Baru Zona 2)', 'zona_layanan' => 'ZONA_2', 'tipe_loket' => 'BARU'],
            ['kode_loket' => 'L4-Z2', 'nama_loket' => 'Loket 4 (Prioritas Lansia & Disabilitas)', 'zona_layanan' => 'ZONA_2', 'tipe_loket' => 'PRIORITAS'],
        ];

        foreach ($lokets as $loket) {
            if (! $this->db->table('loket_admisi')->where('kode_loket', $loket['kode_loket'])->get()->getRow()) {
                $this->db->table('loket_admisi')->insert(array_merge($loket, [
                    'status_buka' => true,
                ]));
            }
        }

        // 7. System Configs (Kop Cetak RS & Jam Operasional Loket per Hari)
        $configs = [
            ['config_key' => 'rs_nama', 'kategori' => 'KOP_RS', 'config_value' => 'RSUD Rujukan Daerah'],
            ['config_key' => 'rs_alamat', 'kategori' => 'KOP_RS', 'config_value' => 'Jl. Kesehatan No. 1, Yogyakarta'],
            ['config_key' => 'rs_telepon', 'kategori' => 'KOP_RS', 'config_value' => '(0274) 123-456'],
            ['config_key' => 'rs_kode_faskes_bpjs', 'kategori' => 'KOP_RS', 'config_value' => '0123R001'],
            ['config_key' => 'jam_loket_senin', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-11:30'],
            ['config_key' => 'jam_loket_selasa', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-11:30'],
            ['config_key' => 'jam_loket_rabu', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-11:30'],
            ['config_key' => 'jam_loket_kamis', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-11:00'],
            ['config_key' => 'jam_loket_jumat', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-10:00'],
            ['config_key' => 'jam_loket_sabtu', 'kategori' => 'JAM_LOKET', 'config_value' => '07:00-11:00'],
            ['config_key' => 'jam_loket_minggu', 'kategori' => 'JAM_LOKET', 'config_value' => 'TUTUP'],
            ['config_key' => 'default_cutoff_menit', 'kategori' => 'OPERASIONAL', 'config_value' => '60'],
        ];

        foreach ($configs as $cfg) {
            if (! $this->db->table('system_configs')->where('config_key', $cfg['config_key'])->get()->getRow()) {
                $this->db->table('system_configs')->insert(array_merge($cfg, [
                    'updated_by' => $adminUserId,
                    'updated_at' => $now,
                ]));
            }
        }
    }
}
