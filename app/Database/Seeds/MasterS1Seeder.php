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
                'email'         => 'admin@simrs.local',
                'nama_lengkap'  => 'Administrator SIMRS',
                'password_hash' => password_hash('AdminSimrs#2026', PASSWORD_ARGON2ID),
                'no_hp'         => '081100000001',
                'is_active'     => true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        if ($admisiRole && ! $this->db->table('users')->where('username', 'admisi1')->get()->getRow()) {
            $this->db->table('users')->insert([
                'role_id'       => $admisiRole->id,
                'username'      => 'admisi1',
                'email'         => 'admisi1@simrs.local',
                'nama_lengkap'  => 'Petugas Admisi Zona 1',
                'password_hash' => password_hash('AdmisiSimrs#2026', PASSWORD_ARGON2ID),
                'no_hp'         => '081100000002',
                'is_active'     => true,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        // 3. Poliklinik (Zona 1 & Zona 2 sesuai SKPL)
        $polis = [
            ['kode_poli' => 'MAT', 'nama_poli' => 'Poliklinik Mata', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'MAT', 'ihs_location_id' => 'loc-mat-001', 'sesi_pagi' => true, 'sesi_sore' => true],
            ['kode_poli' => 'THT', 'nama_poli' => 'Poliklinik THT-KL', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'THT', 'ihs_location_id' => 'loc-tht-001', 'sesi_pagi' => true, 'sesi_sore' => false],
            ['kode_poli' => 'SAR', 'nama_poli' => 'Poliklinik Saraf', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'SAR', 'ihs_location_id' => 'loc-sar-001', 'sesi_pagi' => true, 'sesi_sore' => true],
            ['kode_poli' => 'GIG', 'nama_poli' => 'Poliklinik Gigi & Mulut', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'GIG', 'ihs_location_id' => 'loc-gig-001', 'sesi_pagi' => true, 'sesi_sore' => true],
            ['kode_poli' => 'OBG', 'nama_poli' => 'Poliklinik Kebidanan & Kandungan', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'OBG', 'ihs_location_id' => 'loc-obg-001', 'sesi_pagi' => true, 'sesi_sore' => true],
            ['kode_poli' => 'ONK', 'nama_poli' => 'Poliklinik Onkologi', 'zona_layanan' => 1, 'kode_bpjs_hfis' => 'ONK', 'ihs_location_id' => 'loc-onk-001', 'sesi_pagi' => true, 'sesi_sore' => false],
            ['kode_poli' => 'INT', 'nama_poli' => 'Poliklinik Penyakit Dalam', 'zona_layanan' => 2, 'kode_bpjs_hfis' => 'INT', 'ihs_location_id' => 'loc-int-001', 'sesi_pagi' => true, 'sesi_sore' => true],
            ['kode_poli' => 'PAR', 'nama_poli' => 'Poliklinik Paru', 'zona_layanan' => 2, 'kode_bpjs_hfis' => 'PAR', 'ihs_location_id' => 'loc-par-001', 'sesi_pagi' => true, 'sesi_sore' => false],
            ['kode_poli' => 'JAN', 'nama_poli' => 'Poliklinik Jantung & Pembuluh Darah', 'zona_layanan' => 2, 'kode_bpjs_hfis' => 'JAN', 'ihs_location_id' => 'loc-jan-001', 'sesi_pagi' => true, 'sesi_sore' => true],
        ];

        foreach ($polis as $poli) {
            if (! $this->db->table('poliklinik')->where('kode_poli', $poli['kode_poli'])->get()->getRow()) {
                $this->db->table('poliklinik')->insert(array_merge($poli, [
                    'status_aktif' => true,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]));
            }
        }

        $poliMata  = $this->db->table('poliklinik')->where('kode_poli', 'MAT')->get()->getRow();
        $poliDalam = $this->db->table('poliklinik')->where('kode_poli', 'INT')->get()->getRow();
        $poliJant  = $this->db->table('poliklinik')->where('kode_poli', 'JAN')->get()->getRow();

        // 4. Dokter
        $dokters = [
            [
                'kode_dokter'         => 'DR-MAT-01',
                'nama_dokter'         => 'dr. Ratna Kusuma, Sp.M',
                'spesialisasi'        => 'Spesialis Mata',
                'poliklinik_id'       => $poliMata->id ?? null,
                'kode_bpjs_hfis'      => '100231',
                'ihs_practitioner_id' => '100098801',
                'no_sip'              => '503/SIP-DR/2025/001',
            ],
            [
                'kode_dokter'         => 'DR-INT-01',
                'nama_dokter'         => 'dr. Hendro Wijaya, Sp.PD',
                'spesialisasi'        => 'Spesialis Penyakit Dalam',
                'poliklinik_id'       => $poliDalam->id ?? null,
                'kode_bpjs_hfis'      => '100452',
                'ihs_practitioner_id' => '100098802',
                'no_sip'              => '503/SIP-DR/2025/002',
            ],
            [
                'kode_dokter'         => 'DR-JAN-01',
                'nama_dokter'         => 'dr. Aditya Pratama, Sp.JP',
                'spesialisasi'        => 'Spesialis Jantung dan Pembuluh Darah',
                'poliklinik_id'       => $poliJant->id ?? null,
                'kode_bpjs_hfis'      => '100789',
                'ihs_practitioner_id' => '100098803',
                'no_sip'              => '503/SIP-DR/2025/003',
            ],
        ];

        foreach ($dokters as $dokter) {
            if (! $this->db->table('dokter')->where('kode_dokter', $dokter['kode_dokter'])->get()->getRow()) {
                $this->db->table('dokter')->insert(array_merge($dokter, [
                    'status_aktif' => true,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]));
            }
        }

        // 5. Penjamin (BPJS H-30, Umum & Asuransi H-5)
        $penjamins = [
            [
                'kode_penjamin'     => 'BPJS',
                'nama_penjamin'     => 'BPJS Kesehatan (JKN)',
                'jenis_penjamin'    => 'BPJS',
                'batas_hari_daftar' => 30,
                'is_vclaim'         => true,
                'is_antrol'         => true,
            ],
            [
                'kode_penjamin'     => 'UMUM',
                'nama_penjamin'     => 'Pasien Umum / Tunai',
                'jenis_penjamin'    => 'UMUM',
                'batas_hari_daftar' => 5,
                'is_vclaim'         => false,
                'is_antrol'         => false,
            ],
            [
                'kode_penjamin'     => 'ASURANSI',
                'nama_penjamin'     => 'Asuransi Swasta / Perusahaan',
                'jenis_penjamin'    => 'ASURANSI',
                'batas_hari_daftar' => 5,
                'is_vclaim'         => false,
                'is_antrol'         => false,
            ],
        ];

        foreach ($penjamins as $penjamin) {
            if (! $this->db->table('penjamin')->where('kode_penjamin', $penjamin['kode_penjamin'])->get()->getRow()) {
                $this->db->table('penjamin')->insert(array_merge($penjamin, [
                    'status_aktif' => true,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]));
            }
        }

        // 6. Loket Admisi
        $lokets = [
            ['kode_loket' => 'L1-Z1', 'nama_loket' => 'Loket 1 (Pasien Baru Zona 1)', 'zona_layanan' => 1, 'tipe_loket' => 'BARU', 'lokasi_lantai' => 'Lantai 1 - Sayap Timur'],
            ['kode_loket' => 'L2-Z1', 'nama_loket' => 'Loket 2 (Eskalasi BPJS Zona 1)', 'zona_layanan' => 1, 'tipe_loket' => 'ESKALASI', 'lokasi_lantai' => 'Lantai 1 - Sayap Timur'],
            ['kode_loket' => 'L3-Z2', 'nama_loket' => 'Loket 3 (Pasien Baru Zona 2)', 'zona_layanan' => 2, 'tipe_loket' => 'BARU', 'lokasi_lantai' => 'Lantai 1 - Sayap Barat'],
            ['kode_loket' => 'L4-Z2', 'nama_loket' => 'Loket 4 (Prioritas Lansia & Disabilitas)', 'zona_layanan' => 2, 'tipe_loket' => 'PRIORITAS', 'lokasi_lantai' => 'Lantai 1 - Sayap Barat'],
        ];

        foreach ($lokets as $loket) {
            if (! $this->db->table('loket_admisi')->where('kode_loket', $loket['kode_loket'])->get()->getRow()) {
                $this->db->table('loket_admisi')->insert(array_merge($loket, [
                    'status_aktif' => true,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]));
            }
        }

        // 7. System Configs (Kop Cetak RS & Jam Operasional Loket per Hari)
        $configs = [
            ['config_key' => 'rs_nama', 'config_group' => 'KOP_RS', 'config_label' => 'Nama Rumah Sakit', 'config_value' => 'RSUD Rujukan Daerah', 'value_type' => 'string', 'deskripsi' => 'Judul utama pada kop cetak SEP dan struk antrean thermal.'],
            ['config_key' => 'rs_alamat', 'config_group' => 'KOP_RS', 'config_label' => 'Alamat Rumah Sakit', 'config_value' => 'Jl. Kesehatan No. 1, Yogyakarta', 'value_type' => 'text', 'deskripsi' => 'Alamat lengkap pada kop cetak dokumen klinis.'],
            ['config_key' => 'rs_telepon', 'config_group' => 'KOP_RS', 'config_label' => 'Telepon / Call Center RS', 'config_value' => '(0274) 123-456', 'value_type' => 'string', 'deskripsi' => 'Nomor layanan informasi pendaftaran pasien.'],
            ['config_key' => 'rs_kode_faskes_bpjs', 'config_group' => 'KOP_RS', 'config_label' => 'Kode Faskes PPK BPJS', 'config_value' => '0123R001', 'value_type' => 'string', 'deskripsi' => 'Kode PPK rumah sakit untuk header SEP VClaim.'],
            ['config_key' => 'jam_loket_senin', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Senin (WIB)', 'config_value' => '07:00-11:30', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Senin.'],
            ['config_key' => 'jam_loket_selasa', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Selasa (WIB)', 'config_value' => '07:00-11:30', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Selasa.'],
            ['config_key' => 'jam_loket_rabu', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Rabu (WIB)', 'config_value' => '07:00-11:30', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Rabu.'],
            ['config_key' => 'jam_loket_kamis', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Kamis (WIB)', 'config_value' => '07:00-11:00', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Kamis.'],
            ['config_key' => 'jam_loket_jumat', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Jumat (WIB)', 'config_value' => '07:00-10:00', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Jumat.'],
            ['config_key' => 'jam_loket_sabtu', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Sabtu (WIB)', 'config_value' => '07:00-11:00', 'value_type' => 'string', 'deskripsi' => 'Jam operasional loket pendaftaran pasien baru hari Sabtu.'],
            ['config_key' => 'jam_loket_minggu', 'config_group' => 'JAM_LOKET', 'config_label' => 'Jam Loket Minggu / Libur', 'config_value' => 'TUTUP', 'value_type' => 'string', 'deskripsi' => 'Status operasional loket reguler hari Minggu.'],
            ['config_key' => 'default_cutoff_menit', 'config_group' => 'OPERASIONAL', 'config_label' => 'Batas Cut-off Hari-H (Menit)', 'config_value' => '60', 'value_type' => 'integer', 'deskripsi' => 'Pendaftaran H-0 ditutup maksimal N menit sebelum jam selesai praktik dokter.'],
        ];

        foreach ($configs as $cfg) {
            if (! $this->db->table('system_configs')->where('config_key', $cfg['config_key'])->get()->getRow()) {
                $this->db->table('system_configs')->insert(array_merge($cfg, [
                    'is_editable' => true,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]));
            }
        }
    }
}
