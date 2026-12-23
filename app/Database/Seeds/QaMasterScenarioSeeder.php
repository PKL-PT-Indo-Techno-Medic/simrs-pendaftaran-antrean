<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Seeder Skenario QA Lengkap untuk 4 Role (ADMIN, ADMISI, APM_KIOSK, PASIEN).
 *
 * Mematuhi 100% skema resmi 17 tabel / 154 kolom pada:
 *   app/Database/Migrations/2026-12-22-022942_CreateSimrsTitik1Schema.php
 *
 * Idempotent: melakukan TRUNCATE ... RESTART IDENTITY CASCADE (kecuali `migrations`),
 * lalu mengisi ulang sesuai urutan Foreign Key R1..R19 dalam satu transaksi PostgreSQL.
 */
class QaMasterScenarioSeeder extends Seeder
{
    public function run(): void
    {
        $tz    = new DateTimeZone('Asia/Jakarta');
        $now   = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $nowTs = $now->format('Y-m-d H:i:s');
        $hPlus10   = $now->modify('+10 days');
        $tglH10    = $hPlus10->format('Y-m-d');
        $hariToday = (int) $now->format('N'); // 1=Senin .. 7=Minggu
        $hariH10   = (int) $hPlus10->format('N');
        $nowMs     = (int) round(microtime(true) * 1000);

        // Rentang jam dinamis untuk Jadwal #3 (uji penolakan Cut-Off 60 menit TC-02)
        $jamMulaiAna   = ($now->format('H:i:s') < '07:00:00') ? '00:00:00' : '07:00:00';
        $cutoffTarget  = $now->modify('+30 minutes');
        $jamSelesaiAna = ($cutoffTarget->format('Y-m-d') !== $today) ? '23:59:00' : $cutoffTarget->format('H:i:s');

        $passwordHash = password_hash(
            'Password123!',
            defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT
        );

        $this->db->transBegin();

        try {
            // 0. Bersihkan 17 tabel (KECUALI migrations) & reset sequence ke 1
            $this->db->query(
                'TRUNCATE TABLE
                    bridging_logs,
                    antrol_task_logs,
                    sep_bpjs,
                    rujukan_bpjs,
                    registrasi_antrean,
                    antrean_loket,
                    kuota_harian,
                    jadwal_dokter,
                    loket_admisi,
                    penjamin,
                    dokter,
                    poliklinik,
                    pasien,
                    system_configs,
                    audit_logs,
                    users,
                    roles
                 RESTART IDENTITY CASCADE'
            );

            // =================================================================
            // 1. ROLES (4 baris)
            // =================================================================
            $roleIds = [];
            $roles   = [
                ['ADMIN', 'Administrator SIMRS', 'Akses penuh master data, konfigurasi, audit, dan monitoring bridging'],
                ['ADMISI', 'Petugas Admisi Loket', 'Pemanggilan antrean loket, registrasi manual, eskalasi BPJS, dan merge pasien'],
                ['APM_KIOSK', 'Mesin Anjungan Pendaftaran Mandiri', 'Cetak tiket loket dan check-in mandiri hari-H di lobi'],
                ['PASIEN', 'Portal E-Pasien', 'Reservasi daring mandiri, cek status booking, dan pembatalan'],
            ];
            foreach ($roles as [$kode, $nama, $deskripsi]) {
                $roleIds[$kode] = $this->insertReturningId(
                    'INSERT INTO roles (kode_role, nama_role, deskripsi) VALUES (?, ?, ?) RETURNING id',
                    [$kode, $nama, $deskripsi]
                );
            }

            // =================================================================
            // 2. USERS (4 baris, password semua: Password123!)
            // =================================================================
            $userIds = [];
            $users   = [
                ['ADMIN', 'admin_rs', 'Admin SIMRS Utama'],
                ['ADMISI', 'admisi_01', 'Siti Admisi Loket'],
                ['APM_KIOSK', 'apm_lobi_01', 'Mesin APM Lobi Utama'],
                ['PASIEN', 'pasien_demo', 'Budi Santoso (Pasien)'],
            ];
            foreach ($users as [$roleKode, $username, $namaLengkap]) {
                $userIds[$username] = $this->insertReturningId(
                    'INSERT INTO users (role_id, username, password_hash, nama_lengkap, status_aktif, last_login_at)
                     VALUES (?, ?, ?, ?, TRUE, NULL) RETURNING id',
                    [$roleIds[$roleKode], $username, $passwordHash, $namaLengkap]
                );
            }

            // =================================================================
            // 3. SYSTEM_CONFIGS (3 baris)
            // =================================================================
            $configs = [
                ['rs_nama_kop', 'RSUD Rujukan Daerah Bantul', 'CETAK'],
                ['tutup_daftar_menit', '60', 'UMUM'],
                ['bpjs_mode_aktif', 'mock', 'BPJS'],
            ];
            foreach ($configs as [$key, $value, $kategori]) {
                $this->execOrFail(
                    'INSERT INTO system_configs (updated_by, config_key, config_value, kategori, updated_at)
                     VALUES (?, ?, ?, ?, ?)',
                    [$userIds['admin_rs'], $key, $value, $kategori, $nowTs]
                );
            }

            // =================================================================
            // 4. MASTER LAYANAN: poliklinik, dokter, penjamin, loket_admisi
            // =================================================================
            $poliIds = [];
            $polis   = [
                ['INT', 'INT', 'loc-int-001', 'Poli Penyakit Dalam', 'ZONA_2'],
                ['MAT', 'MAT', 'loc-mat-001', 'Poli Mata', 'ZONA_1'],
                ['ANA', 'ANA', 'loc-ana-001', 'Poli Anak', 'ZONA_1'],
            ];
            foreach ($polis as [$kodeRs, $kodeBpjs, $ihsLoc, $nama, $zona]) {
                $poliIds[$kodeRs] = $this->insertReturningId(
                    'INSERT INTO poliklinik (kode_poli_rs, kode_poli_bpjs, ihs_location_id, nama_poli, zona_layanan, status_aktif)
                     VALUES (?, ?, ?, ?, ?, TRUE) RETURNING id',
                    [$kodeRs, $kodeBpjs, $ihsLoc, $nama, $zona]
                );
            }

            $dokterIds = [];
            $dokters   = [
                ['DR-INT-01', '10045', 'prac-10045', 'dr. Hendra Wijaya, Sp.PD', 'Penyakit Dalam', 'SIP/INT/2026/001'],
                ['DR-MAT-01', '10021', 'prac-10021', 'dr. Ratna Dewi, Sp.M', 'Mata', 'SIP/MAT/2026/002'],
                ['DR-ANA-01', '10088', 'prac-10088', 'dr. Dimas Pratama, Sp.A', 'Anak', 'SIP/ANA/2026/003'],
            ];
            foreach ($dokters as [$kodeRs, $kodeBpjs, $ihsPrac, $nama, $spesialis, $sip]) {
                $dokterIds[$kodeRs] = $this->insertReturningId(
                    'INSERT INTO dokter (kode_dokter_rs, kode_dokter_bpjs, ihs_practitioner_id, nama_dokter, spesialisasi, no_sip, status_aktif)
                     VALUES (?, ?, ?, ?, ?, ?, TRUE) RETURNING id',
                    [$kodeRs, $kodeBpjs, $ihsPrac, $nama, $spesialis, $sip]
                );
            }

            $penjaminIds = [];
            $penjamins   = [
                ['BPJS', 'BPJS Kesehatan', 'BPJS', 30, true],
                ['UMUM', 'Pasien Umum', 'UMUM', 5, false],
                ['ASURANSI', 'Asuransi Swasta', 'ASURANSI', 5, false],
            ];
            foreach ($penjamins as [$kode, $nama, $tipe, $batasHari, $wajibVclaim]) {
                $penjaminIds[$kode] = $this->insertReturningId(
                    'INSERT INTO penjamin (kode_penjamin, nama_penjamin, tipe_penjamin, batas_hari_daftar, wajib_bridging_vclaim)
                     VALUES (?, ?, ?, ?, ?) RETURNING id',
                    [$kode, $nama, $tipe, $batasHari, $wajibVclaim]
                );
            }

            $loketIds = [];
            $lokets   = [
                ['LKT-01', 'Loket 1 Pasien Baru', 'ZONA_1', 'PASIEN_BARU'],
                ['LKT-02', 'Loket 2 Eskalasi BPJS', 'ZONA_2', 'ESKALASI_BPJS'],
            ];
            foreach ($lokets as [$kode, $nama, $zona, $tipe]) {
                $loketIds[$kode] = $this->insertReturningId(
                    'INSERT INTO loket_admisi (kode_loket, nama_loket, zona_layanan, tipe_loket, status_buka)
                     VALUES (?, ?, ?, ?, TRUE) RETURNING id',
                    [$kode, $nama, $zona, $tipe]
                );
            }

            // =================================================================
            // 5. PASIEN (6 baris — seluruh edge case)
            // =================================================================
            $pasienIds = [];
            $pasiens   = [
                ['RM-0001', '3402011001900001', '0001234567891', 'P10000000001', 'Budi Santoso', '1990-01-10', 'L', '081200000001', 'Jl. Bantul KM 5, Bantul'],
                ['RM-0002', '3402012005920002', '0001234567892', 'P10000000002', 'Ani Rahmawati', '1992-05-20', 'P', '081200000002', 'Jl. Parangtritis KM 4, Sewon'],
                ['RM-0003', '3402011508950003', null, null, 'Citra Umum', '1995-08-15', 'P', '081200000003', 'Jl. Imogiri Barat, Jetis'],
                ['RM-0004', '3402011111880004', '0001234567000', null, 'Dedi Tunggakan', '1988-11-11', 'L', '081200000004', 'Jl. Wates KM 8, Kasihan'],
                ['RM-0005', null, null, null, 'Mr. X (Darurat IGD)', null, 'U', null, 'Pasien Tanpa Identitas IGD'],
                ['RM-0006', '3402010505990006', '0001234567896', null, 'Eko Pasien Baru', '1999-05-05', 'L', '081200000006', 'Jl. Wonosari KM 6, Banguntapan'],
                ['RM-0007', '3402011204900007', '0001234567807', 'P10000000007', 'Dewi Lestari (Demo CheckedIn)', '1990-04-12', 'P', '081200000007', 'Jl. Imogiri Timur, Bantul'],
            ];
            foreach ($pasiens as [$noRm, $nik, $noBpjs, $ihsId, $nama, $tglLahir, $jk, $hp, $alamat]) {
                $pasienIds[$noRm] = $this->insertReturningId(
                    "INSERT INTO pasien (
                        no_rm, nik, no_bpjs, ihs_patient_id, nama_lengkap, tgl_lahir,
                        jenis_kelamin, no_hp, alamat, status_pasien, merged_to_id, created_at
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'AKTIF', NULL, ?) RETURNING id",
                    [$noRm, $nik, $noBpjs, $ihsId, $nama, $tglLahir, $jk, $hp, $alamat, $nowTs]
                );
            }

            // =================================================================
            // 6. JADWAL_DOKTER (4 baris) & KUOTA_HARIAN (4 baris) — Dinamis
            //    Catatan: angka terpakai di-sinkronkan tepat dengan 6 booking di bawah.
            // =================================================================
            $jadwalIds = [];
            $kuotaIds  = [];

            // Jadwal #1: Hari Ini, INT, PAGI (07:00-23:59), slot utama (2 JKN + 1 Non-JKN = urut 3)
            $jadwalIds[1] = $this->insertReturningId(
                'INSERT INTO jadwal_dokter (
                    poliklinik_id, dokter_id, sesi, hari_ke, jam_mulai, jam_selesai,
                    kuota_default_jkn, kuota_default_non_jkn, batas_tutup_menit, status_aktif
                 ) VALUES (?, ?, ?, ?, ?, ?, 10, 10, 60, TRUE) RETURNING id',
                [$poliIds['INT'], $dokterIds['DR-INT-01'], 'PAGI', $hariToday, '07:00:00', '23:59:00']
            );
            $kuotaIds[1] = $this->insertReturningId(
                "INSERT INTO kuota_harian (
                    jadwal_dokter_id, tgl_periksa, kuota_maks_jkn, kuota_terpakai_jkn,
                    kuota_maks_non_jkn, kuota_terpakai_non_jkn, nomor_urut_terakhir, status_kuota
                 ) VALUES (?, ?, 10, 2, 10, 1, 3, 'BUKA') RETURNING id",
                [$jadwalIds[1], $today]
            );

            // Jadwal #2: Hari Ini, MAT, SORE (07:00-23:59), sisa tepat 1 kursi JKN (uji 409)
            $jadwalIds[2] = $this->insertReturningId(
                'INSERT INTO jadwal_dokter (
                    poliklinik_id, dokter_id, sesi, hari_ke, jam_mulai, jam_selesai,
                    kuota_default_jkn, kuota_default_non_jkn, batas_tutup_menit, status_aktif
                 ) VALUES (?, ?, ?, ?, ?, ?, 1, 2, 60, TRUE) RETURNING id',
                [$poliIds['MAT'], $dokterIds['DR-MAT-01'], 'SORE', $hariToday, '07:00:00', '23:59:00']
            );
            $kuotaIds[2] = $this->insertReturningId(
                "INSERT INTO kuota_harian (
                    jadwal_dokter_id, tgl_periksa, kuota_maks_jkn, kuota_terpakai_jkn,
                    kuota_maks_non_jkn, kuota_terpakai_non_jkn, nomor_urut_terakhir, status_kuota
                 ) VALUES (?, ?, 1, 0, 2, 0, 0, 'BUKA') RETURNING id",
                [$jadwalIds[2], $today]
            );

            // Jadwal #3: Hari Ini, ANA, SIANG (jam_selesai = now + 30 menit -> uji cut-off 60 menit TC-02)
            $jadwalIds[3] = $this->insertReturningId(
                'INSERT INTO jadwal_dokter (
                    poliklinik_id, dokter_id, sesi, hari_ke, jam_mulai, jam_selesai,
                    kuota_default_jkn, kuota_default_non_jkn, batas_tutup_menit, status_aktif
                 ) VALUES (?, ?, ?, ?, ?, ?, 5, 5, 60, TRUE) RETURNING id',
                [$poliIds['ANA'], $dokterIds['DR-ANA-01'], 'SIANG', $hariToday, $jamMulaiAna, $jamSelesaiAna]
            );
            $kuotaIds[3] = $this->insertReturningId(
                "INSERT INTO kuota_harian (
                    jadwal_dokter_id, tgl_periksa, kuota_maks_jkn, kuota_terpakai_jkn,
                    kuota_maks_non_jkn, kuota_terpakai_non_jkn, nomor_urut_terakhir, status_kuota
                 ) VALUES (?, ?, 5, 0, 5, 0, 0, 'BUKA') RETURNING id",
                [$jadwalIds[3], $today]
            );

            // Jadwal #4: H+10, INT, SORE (14:00-18:00), uji BPJS H-30 vs Umum H-5 (2 JKN + 1 Non-JKN = urut 3)
            $jadwalIds[4] = $this->insertReturningId(
                'INSERT INTO jadwal_dokter (
                    poliklinik_id, dokter_id, sesi, hari_ke, jam_mulai, jam_selesai,
                    kuota_default_jkn, kuota_default_non_jkn, batas_tutup_menit, status_aktif
                 ) VALUES (?, ?, ?, ?, ?, ?, 10, 5, 60, TRUE) RETURNING id',
                [$poliIds['INT'], $dokterIds['DR-INT-01'], 'SORE', $hariH10, '14:00:00', '18:00:00']
            );
            $kuotaIds[4] = $this->insertReturningId(
                "INSERT INTO kuota_harian (
                    jadwal_dokter_id, tgl_periksa, kuota_maks_jkn, kuota_terpakai_jkn,
                    kuota_maks_non_jkn, kuota_terpakai_non_jkn, nomor_urut_terakhir, status_kuota
                 ) VALUES (?, ?, 10, 2, 5, 1, 3, 'BUKA') RETURNING id",
                [$jadwalIds[4], $tglH10]
            );

            // =================================================================
            // 7. RUJUKAN_BPJS (2 baris aktif)
            // =================================================================
            $rujukanIds = [];
            $rujukanIds['01230001-AKTIF-001'] = $this->insertReturningId(
                "INSERT INTO rujukan_bpjs (
                    pasien_id, no_rujukan, jenis_rujukan, kode_faskes_perujuk, nama_faskes_perujuk,
                    kode_poli_tujuan_bpjs, kode_diagnosa_icd10, tgl_rujukan, tgl_habis_berlaku, status_rujukan
                 ) VALUES (?, ?, 'FKTP', '01230001', 'Puskesmas Bantul I', 'INT', 'I10', ?, ?, 'AKTIF') RETURNING id",
                [$pasienIds['RM-0001'], '01230001-AKTIF-001', $now->modify('-5 days')->format('Y-m-d'), $now->modify('+85 days')->format('Y-m-d')]
            );
            $rujukanIds['01230001-AKTIF-002'] = $this->insertReturningId(
                "INSERT INTO rujukan_bpjs (
                    pasien_id, no_rujukan, jenis_rujukan, kode_faskes_perujuk, nama_faskes_perujuk,
                    kode_poli_tujuan_bpjs, kode_diagnosa_icd10, tgl_rujukan, tgl_habis_berlaku, status_rujukan
                 ) VALUES (?, ?, 'FKTP', '01230002', 'Puskesmas Sewon II', 'INT', 'E11.9', ?, ?, 'AKTIF') RETURNING id",
                [$pasienIds['RM-0002'], '01230001-AKTIF-002', $now->modify('-3 days')->format('Y-m-d'), $now->modify('+87 days')->format('Y-m-d')]
            );
            $rujukanIds['01230001-AKTIF-003'] = $this->insertReturningId(
                "INSERT INTO rujukan_bpjs (
                    pasien_id, no_rujukan, jenis_rujukan, kode_faskes_perujuk, nama_faskes_perujuk,
                    kode_poli_tujuan_bpjs, kode_diagnosa_icd10, tgl_rujukan, tgl_habis_berlaku, status_rujukan
                 ) VALUES (?, ?, 'FKTP', '01230003', 'Puskesmas Jetis', 'INT', 'I10', ?, ?, 'AKTIF') RETURNING id",
                [$pasienIds['RM-0007'], '01230001-AKTIF-003', $now->modify('-2 days')->format('Y-m-d'), $now->modify('+88 days')->format('Y-m-d')]
            );

            // =================================================================
            // 8. ANTREAN_LOKET (3 baris — Hari Ini)
            // =================================================================
            $tiketIds = [];
            $tiketIds['L1-001'] = $this->insertReturningId(
                "INSERT INTO antrean_loket (
                    loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket, jenis_antrean,
                    waktu_ambil, waktu_panggil, waktu_selesai, jumlah_panggil, status_panggil
                 ) VALUES (?, NULL, ?, 'L1-001', 'BARU', ?, NULL, NULL, 0, 'MENUNGGU') RETURNING id",
                [$loketIds['LKT-01'], $today, $now->modify('-15 minutes')->format('Y-m-d H:i:s')]
            );
            $tiketIds['L2-001'] = $this->insertReturningId(
                "INSERT INTO antrean_loket (
                    loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket, jenis_antrean,
                    waktu_ambil, waktu_panggil, waktu_selesai, jumlah_panggil, status_panggil
                 ) VALUES (?, ?, ?, 'L2-001', 'ESKALASI', ?, ?, NULL, 1, 'DIPANGGIL') RETURNING id",
                [
                    $loketIds['LKT-02'],
                    $userIds['admisi_01'],
                    $today,
                    $now->modify('-12 minutes')->format('Y-m-d H:i:s'),
                    $now->modify('-2 minutes')->format('Y-m-d H:i:s'),
                ]
            );
            $tiketIds['L1-002'] = $this->insertReturningId(
                "INSERT INTO antrean_loket (
                    loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket, jenis_antrean,
                    waktu_ambil, waktu_panggil, waktu_selesai, jumlah_panggil, status_panggil
                 ) VALUES (?, ?, ?, 'L1-002', 'BARU', ?, ?, ?, 1, 'SELESAI') RETURNING id",
                [
                    $loketIds['LKT-01'],
                    $userIds['admisi_01'],
                    $today,
                    $now->modify('-25 minutes')->format('Y-m-d H:i:s'),
                    $now->modify('-20 minutes')->format('Y-m-d H:i:s'),
                    $now->modify('-10 minutes')->format('Y-m-d H:i:s'),
                ]
            );

            // =================================================================
            // 9. REGISTRASI_ANTREAN (6 baris — sinkron 100% dengan kuota_harian)
            // =================================================================
            $rawatDate    = $now->format('Y/m/d');
            $rawatDateH10 = $hPlus10->format('Y/m/d');
            $regIds       = [];

            // Booking #1: Hari Ini Jadwal #1, Pasien #2 Ani (BPJS), BOOKED -> siap Check-in & SEP di APM
            $regIds['BK-DEMO-APM-BPJS'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-APM-BPJS', ?, ?, ?, NULL, NULL, 'EPASIEN', 1, 'INT-001', ?, NULL, 'BOOKED', NULL, NULL, ?) RETURNING id",
                [
                    "{$rawatDate}/000001",
                    $pasienIds['RM-0002'],
                    $kuotaIds[1],
                    $penjaminIds['BPJS'],
                    $now->modify('+30 minutes')->format('Y-m-d H:i:s'),
                    $nowTs,
                ]
            );

            // Booking #2: Hari Ini Jadwal #1, Pasien #3 Citra (UMUM), BOOKED -> siap Check-in Umum / Batal
            $regIds['BK-DEMO-APM-UMUM'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-APM-UMUM', ?, ?, ?, NULL, NULL, 'EPASIEN', 1, 'INT-002', ?, NULL, 'BOOKED', NULL, NULL, ?) RETURNING id",
                [
                    "{$rawatDate}/000002",
                    $pasienIds['RM-0003'],
                    $kuotaIds[1],
                    $penjaminIds['UMUM'],
                    $now->modify('+45 minutes')->format('Y-m-d H:i:s'),
                    $nowTs,
                ]
            );

            // Booking #3: Hari Ini Jadwal #1, Pasien #7 Dewi Lestari (BPJS), CHECKED_IN -> disertai SEP + Task 3
            // Dipisah dari RM-0001 (Budi Santoso / pasien_demo) agar akun E-Pasien bersih untuk uji daftar online!
            $regIds['BK-DEMO-CHECKEDIN'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-CHECKEDIN', ?, ?, ?, NULL, ?, 'APM', 1, 'INT-003', ?, ?, 'CHECKED_IN', NULL, 'enc-demo-0001', ?) RETURNING id",
                [
                    "{$rawatDate}/000003",
                    $pasienIds['RM-0007'],
                    $kuotaIds[1],
                    $penjaminIds['BPJS'],
                    $userIds['apm_lobi_01'],
                    $now->modify('+15 minutes')->format('Y-m-d H:i:s'),
                    $nowTs,
                    $nowTs,
                ]
            );

            // Booking #4: H+10 Jadwal #4, Pasien #2 Ani (BPJS Aktif), PENDING_BRIDGING -> siap Retry sukses terbit SEP
            $regIds['BK-DEMO-RETRY'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-RETRY', ?, ?, ?, NULL, ?, 'APM', 1, 'INT-001', ?, ?, 'PENDING_BRIDGING', NULL, NULL, ?) RETURNING id",
                [
                    "{$rawatDateH10}/000001",
                    $pasienIds['RM-0002'],
                    $kuotaIds[4],
                    $penjaminIds['BPJS'],
                    $userIds['apm_lobi_01'],
                    "{$tglH10} 14:15:00",
                    $nowTs,
                    $nowTs,
                ]
            );

            // Booking #5: H+10 Jadwal #4, Pasien #5 Mr. X (UMUM), BOOKED -> siap uji Merge ke RM-0001
            $regIds['BK-DEMO-MRX'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-MRX', ?, ?, ?, NULL, ?, 'LOKET', 1, 'INT-002', ?, NULL, 'BOOKED', NULL, NULL, ?) RETURNING id",
                [
                    "{$rawatDateH10}/000002",
                    $pasienIds['RM-0005'],
                    $kuotaIds[4],
                    $penjaminIds['UMUM'],
                    $userIds['admisi_01'],
                    "{$tglH10} 14:30:00",
                    $nowTs,
                ]
            );

            // Booking #6: H+10 Jadwal #4, Pasien #6 Eko (BPJS), BOOKED + tertaut Tiket #3 -> uji TC-06 Task 1->2->3
            $regIds['BK-DEMO-TC06'] = $this->insertReturningId(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id, antrean_loket_id,
                    user_petugas_id, kanal_daftar, jenis_kunjungan, nomor_antrean_poli,
                    estimasi_dilayani, waktu_checkin, status_antrean, alasan_batal, ihs_encounter_id, created_at
                 ) VALUES (?, 'BK-DEMO-TC06', ?, ?, ?, ?, ?, 'LOKET', 1, 'INT-003', ?, NULL, 'BOOKED', NULL, NULL, ?) RETURNING id",
                [
                    "{$rawatDateH10}/000003",
                    $pasienIds['RM-0006'],
                    $kuotaIds[4],
                    $penjaminIds['BPJS'],
                    $tiketIds['L1-002'],
                    $userIds['admisi_01'],
                    "{$tglH10} 14:45:00",
                    $nowTs,
                ]
            );

            // =================================================================
            // 10. SEP_BPJS (1 baris untuk BK-DEMO-CHECKEDIN)
            // =================================================================
            $sepPayload = json_encode([
                'metaData' => ['code' => '200', 'message' => 'Sukses'],
                'response' => [
                    'sep' => [
                        'noSep'    => 'SEP-DEMO-0001',
                        'tglSep'   => $today,
                        'poli'     => 'Penyakit Dalam',
                        'diagnosa' => 'I10 - Essential (primary) hypertension',
                        'peserta'  => [
                            'noKartu'  => '0001234567807',
                            'nama'     => 'Dewi Lestari (Demo CheckedIn)',
                            'hakKelas' => 'Kelas 1',
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE);

            $this->execOrFail(
                "INSERT INTO sep_bpjs (
                    registrasi_id, rujukan_id, no_sep, kode_diagnosa_awal, kelas_hak,
                    status_biometrik, payload_response_raw, status_sep, tgl_terbit
                 ) VALUES (?, ?, 'SEP-DEMO-0001', 'I10', '1', 'VALID', ?::jsonb, 'AKTIF', ?)",
                [$regIds['BK-DEMO-CHECKEDIN'], $rujukanIds['01230001-AKTIF-003'], $sepPayload, $nowTs]
            );

            // =================================================================
            // 11. ANTROL_TASK_LOGS (1 baris Task ID 3 SUCCESS untuk BK-DEMO-CHECKEDIN)
            // =================================================================
            $this->execOrFail(
                "INSERT INTO antrol_task_logs (
                    registrasi_id, task_id, waktu_ms, status_kirim, retry_count, pesan_bpjs, created_at
                 ) VALUES (?, 3, ?, 'SUCCESS', 0, 'Ok (Mock Antrol BPJS)', ?)",
                [$regIds['BK-DEMO-CHECKEDIN'], $nowMs - 60000, $nowTs]
            );

            // =================================================================
            // 12. BRIDGING_LOGS (1 baris VCLAIM PENDING untuk BK-DEMO-RETRY)
            // =================================================================
            $retryRequestMasked = json_encode([
                'kode_booking'     => 'BK-DEMO-RETRY',
                'no_rujukan'       => '01230001-AKTIF-002',
                'status_biometrik' => 'VALID',
            ], JSON_UNESCAPED_UNICODE);
            $retryResponseMasked = json_encode([
                '_retry_meta' => [
                    'attempts'      => 0,
                    'next_retry_at' => null,
                ],
            ], JSON_UNESCAPED_UNICODE);

            $this->execOrFail(
                "INSERT INTO bridging_logs (
                    registrasi_id, layanan, endpoint, http_status, durasi_ms,
                    request_masked, response_masked, pesan_error, status_retry, created_at
                 ) VALUES (?, 'VCLAIM', '/SEP/2.0/insert', 0, 10050, ?::jsonb, ?::jsonb, 'Simulated timeout >10s', 'PENDING', ?)",
                [$regIds['BK-DEMO-RETRY'], $retryRequestMasked, $retryResponseMasked, $nowTs]
            );

            // =================================================================
            // 13. AUDIT_LOGS (2 baris awal, data sensitif ter-masking)
            // =================================================================
            $this->execOrFail(
                "INSERT INTO audit_logs (
                    user_id, aksi, nama_tabel, record_id, data_lama, data_baru, ip_address, created_at
                 ) VALUES (?, 'LOGIN', 'users', ?, NULL, ?::jsonb, '127.0.0.1', ?)",
                [
                    $userIds['admin_rs'],
                    $userIds['admin_rs'],
                    json_encode(['username' => 'admin_rs', 'role' => 'ADMIN', 'status' => 'SUCCESS'], JSON_UNESCAPED_UNICODE),
                    $nowTs,
                ]
            );
            $this->execOrFail(
                "INSERT INTO audit_logs (
                    user_id, aksi, nama_tabel, record_id, data_lama, data_baru, ip_address, created_at
                 ) VALUES (?, 'CREATE', 'registrasi_antrean', ?, NULL, ?::jsonb, '127.0.0.1', ?)",
                [
                    $userIds['apm_lobi_01'],
                    $regIds['BK-DEMO-CHECKEDIN'],
                    json_encode([
                        'kode_booking'   => 'BK-DEMO-CHECKEDIN',
                        'no_rm'          => 'RM-0007',
                        'nik_masked'     => '3402********0007',
                        'no_bpjs_masked' => '0001*****7807',
                        'status_antrean' => 'CHECKED_IN',
                    ], JSON_UNESCAPED_UNICODE),
                    $nowTs,
                ]
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new RuntimeException('Transaksi QaMasterScenarioSeeder gagal: ' . ($this->db->error()['message'] ?? 'unknown error'));
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        // =====================================================================
        // RINGKASAN TERMINAL SIAP UJI
        // =====================================================================
        echo "\n====================================================================\n";
        echo "  QA MASTER SCENARIO SEEDER BERHASIL DIEKSEKUSI (Asia/Jakarta)\n";
        echo "  Tanggal Hari Ini : {$today} (hari_ke={$hariToday}) | H+10 : {$tglH10} (hari_ke={$hariH10})\n";
        echo "====================================================================\n\n";

        echo "[AKUN LOGIN (Password semua: Password123!)]\n";
        echo str_pad('ROLE', 12) . str_pad('USERNAME', 16) . "NAMA LENGKAP\n";
        echo str_repeat('-', 56) . "\n";
        foreach ($users as [$roleKode, $username, $namaLengkap]) {
            echo str_pad($roleKode, 12) . str_pad($username, 16) . "{$namaLengkap}\n";
        }

        echo "\n[PASIEN]\n";
        echo str_pad('ID', 4) . str_pad('NO_RM', 10) . str_pad('NO_BPJS', 16) . "NAMA\n";
        echo str_repeat('-', 56) . "\n";
        foreach ($pasiens as [$noRm, $nik, $noBpjs, $ihsId, $nama]) {
            echo str_pad((string) $pasienIds[$noRm], 4) . str_pad($noRm, 10) . str_pad($noBpjs ?? '(NULL)', 16) . "{$nama}\n";
        }

        echo "\n[JADWAL & KUOTA HARIAN]\n";
        echo "  #{$jadwalIds[1]} (kuota_id={$kuotaIds[1]}) | {$today} | INT PAGI  07:00-23:59 | JKN 2/10, Non-JKN 1/10 (Slot utama)\n";
        echo "  #{$jadwalIds[2]} (kuota_id={$kuotaIds[2]}) | {$today} | MAT SORE  07:00-23:59 | JKN 0/1,  Non-JKN 0/2  (Uji 409 kuota habis)\n";
        echo "  #{$jadwalIds[3]} (kuota_id={$kuotaIds[3]}) | {$today} | ANA SIANG {$jamMulaiAna}-{$jamSelesaiAna} | JKN 0/5,  Non-JKN 0/5  (Uji Cut-Off TC-02)\n";
        echo "  #{$jadwalIds[4]} (kuota_id={$kuotaIds[4]}) | {$tglH10} | INT SORE  14:00-18:00 | JKN 2/10, Non-JKN 1/5  (Uji H-30 vs H-5)\n";

        echo "\n[KODE BOOKING SIAP UJI]\n";
        echo "  #{$regIds['BK-DEMO-APM-BPJS']}  BK-DEMO-APM-BPJS   | Hari Ini | Ani (BPJS)   | BOOKED           -> Check-in & SEP APM\n";
        echo "  #{$regIds['BK-DEMO-APM-UMUM']}  BK-DEMO-APM-UMUM   | Hari Ini | Citra (UMUM) | BOOKED           -> Check-in / Batal\n";
        echo "  #{$regIds['BK-DEMO-CHECKEDIN']}  BK-DEMO-CHECKEDIN  | Hari Ini | Dewi (BPJS)  | CHECKED_IN + SEP -> Panggil Poli & Cetak Ulang\n";
        echo "  #{$regIds['BK-DEMO-RETRY']}  BK-DEMO-RETRY      | {$tglH10} | Ani (BPJS)   | PENDING_BRIDGING -> Monitor Bridging Retry\n";
        echo "  #{$regIds['BK-DEMO-MRX']}  BK-DEMO-MRX        | {$tglH10} | Mr. X (UMUM) | BOOKED           -> Uji Merge ke RM-0001\n";
        echo "  #{$regIds['BK-DEMO-TC06']}  BK-DEMO-TC06       | {$tglH10} | Eko (BPJS)   | BOOKED + L1-002  -> Uji TC-06 Task 1->2->3\n\n";
    }

    /**
     * @param list<mixed> $params
     */
    private function insertReturningId(string $sql, array $params): int
    {
        $query = $this->db->query($sql, $params);
        if ($query === false) {
            throw new RuntimeException('Query INSERT gagal: ' . ($this->db->error()['message'] ?? 'unknown DB error'));
        }
        $row = $query->getRowArray();
        if (! $row || ! isset($row['id'])) {
            throw new RuntimeException('Query INSERT tidak mengembalikan ID.');
        }

        return (int) $row['id'];
    }

    /**
     * @param list<mixed> $params
     */
    private function execOrFail(string $sql, array $params): void
    {
        $ok = $this->db->query($sql, $params);
        if ($ok === false) {
            throw new RuntimeException('Query SQL gagal: ' . ($this->db->error()['message'] ?? 'unknown DB error'));
        }
    }
}
