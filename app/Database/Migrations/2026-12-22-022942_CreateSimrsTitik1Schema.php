<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSimrsTitik1Schema extends Migration
{
    public function up()
    {
        $sql = <<<'SQL'
-- =====================================================================
-- RBAC, AUDIT PMK 24/2022 & KONFIGURASI (4 TABEL, 26 KOLOM)
-- =====================================================================

-- 1. ROLES (4 Atribut)
CREATE TABLE roles (
    id BIGSERIAL PRIMARY KEY,
    kode_role VARCHAR(30) NOT NULL UNIQUE,
    nama_role VARCHAR(100) NOT NULL,
    deskripsi VARCHAR(255) NULL
);

-- 2. USERS (7 Atribut) | R1 -> roles
CREATE TABLE users (
    id BIGSERIAL PRIMARY KEY,
    role_id BIGINT NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(150) NOT NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
    last_login_at TIMESTAMP NULL,
    CONSTRAINT fk_r01_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
);

-- 3. AUDIT_LOGS (9 Atribut) | R2 -> users (Append-Only PMK 24/2022)
CREATE TABLE audit_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    aksi VARCHAR(20) NOT NULL,
    nama_tabel VARCHAR(50) NOT NULL,
    record_id BIGINT NOT NULL,
    data_lama JSONB NULL,
    data_baru JSONB NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r02_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- 4. SYSTEM_CONFIGS (6 Atribut) | R3 -> users
CREATE TABLE system_configs (
    id BIGSERIAL PRIMARY KEY,
    updated_by BIGINT NOT NULL,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r03_config_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
);

-- =====================================================================
-- DATA INDUK PASIEN, LAYANAN & PENJAMIN (5 TABEL, 40 KOLOM)
-- =====================================================================

-- 5. PASIEN (13 Atribut) | R4 -> self-merge pasien
CREATE TABLE pasien (
    id BIGSERIAL PRIMARY KEY,
    no_rm VARCHAR(20) NOT NULL UNIQUE,
    nik VARCHAR(16) NULL UNIQUE,
    no_bpjs VARCHAR(20) NULL,
    ihs_patient_id VARCHAR(64) NULL,
    nama_lengkap VARCHAR(150) NOT NULL,
    tgl_lahir DATE NULL,
    jenis_kelamin CHAR(1) NOT NULL DEFAULT 'U',
    no_hp VARCHAR(20) NULL,
    alamat TEXT NULL,
    status_pasien VARCHAR(20) NOT NULL DEFAULT 'AKTIF',
    merged_to_id BIGINT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r04_pasien_merge FOREIGN KEY (merged_to_id) REFERENCES pasien(id) ON DELETE RESTRICT
);

-- 6. POLIKLINIK (7 Atribut)
CREATE TABLE poliklinik (
    id BIGSERIAL PRIMARY KEY,
    kode_poli_rs VARCHAR(20) NOT NULL UNIQUE,
    kode_poli_bpjs VARCHAR(20) NULL,
    ihs_location_id VARCHAR(64) NULL,
    nama_poli VARCHAR(100) NOT NULL,
    zona_layanan VARCHAR(30) NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT TRUE
);

-- 7. DOKTER (8 Atribut)
CREATE TABLE dokter (
    id BIGSERIAL PRIMARY KEY,
    kode_dokter_rs VARCHAR(20) NOT NULL UNIQUE,
    kode_dokter_bpjs VARCHAR(20) NULL,
    ihs_practitioner_id VARCHAR(64) NULL,
    nama_dokter VARCHAR(150) NOT NULL,
    spesialisasi VARCHAR(100) NOT NULL,
    no_sip VARCHAR(50) NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT TRUE
);

-- 8. PENJAMIN (6 Atribut)
CREATE TABLE penjamin (
    id BIGSERIAL PRIMARY KEY,
    kode_penjamin VARCHAR(20) NOT NULL UNIQUE,
    nama_penjamin VARCHAR(100) NOT NULL,
    tipe_penjamin VARCHAR(20) NOT NULL,
    batas_hari_daftar INT NOT NULL DEFAULT 5,
    wajib_bridging_vclaim BOOLEAN NOT NULL DEFAULT FALSE
);

-- 9. LOKET_ADMISI (6 Atribut)
CREATE TABLE loket_admisi (
    id BIGSERIAL PRIMARY KEY,
    kode_loket VARCHAR(20) NOT NULL UNIQUE,
    nama_loket VARCHAR(100) NOT NULL,
    zona_layanan VARCHAR(30) NULL,
    tipe_loket VARCHAR(30) NOT NULL,
    status_buka BOOLEAN NOT NULL DEFAULT TRUE
);

-- =====================================================================
-- PENJADWALAN, KUOTA HARIAN & ANTREAN LOKET (3 TABEL, 31 KOLOM)
-- =====================================================================

-- 10. JADWAL_DOKTER (11 Atribut) | R5 -> poliklinik, R6 -> dokter
CREATE TABLE jadwal_dokter (
    id BIGSERIAL PRIMARY KEY,
    poliklinik_id BIGINT NOT NULL,
    dokter_id BIGINT NOT NULL,
    sesi VARCHAR(20) NOT NULL,
    hari_ke SMALLINT NOT NULL,
    jam_mulai TIME NOT NULL,
    jam_selesai TIME NOT NULL,
    kuota_default_jkn INT NOT NULL DEFAULT 0,
    kuota_default_non_jkn INT NOT NULL DEFAULT 0,
    batas_tutup_menit INT NOT NULL DEFAULT 60,
    status_aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT fk_r05_jadwal_poli FOREIGN KEY (poliklinik_id) REFERENCES poliklinik(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r06_jadwal_dokter FOREIGN KEY (dokter_id) REFERENCES dokter(id) ON DELETE RESTRICT
);

-- 11. KUOTA_HARIAN (9 Atribut) | R7 -> jadwal_dokter
CREATE TABLE kuota_harian (
    id BIGSERIAL PRIMARY KEY,
    jadwal_dokter_id BIGINT NOT NULL,
    tgl_periksa DATE NOT NULL,
    kuota_maks_jkn INT NOT NULL,
    kuota_terpakai_jkn INT NOT NULL DEFAULT 0,
    kuota_maks_non_jkn INT NOT NULL,
    kuota_terpakai_non_jkn INT NOT NULL DEFAULT 0,
    nomor_urut_terakhir INT NOT NULL DEFAULT 0,
    status_kuota VARCHAR(20) NOT NULL DEFAULT 'BUKA',
    CONSTRAINT fk_r07_kuota_jadwal FOREIGN KEY (jadwal_dokter_id) REFERENCES jadwal_dokter(id) ON DELETE RESTRICT,
    -- INDEKS KOMPOSIT #1: Kunci 1 slot per dokter per tanggal untuk Row Locking
    CONSTRAINT uq_kuota_jadwal_tanggal UNIQUE (jadwal_dokter_id, tgl_periksa)
);

-- 12. ANTREAN_LOKET (11 Atribut) | R8 -> loket_admisi, R9 -> users
CREATE TABLE antrean_loket (
    id BIGSERIAL PRIMARY KEY,
    loket_id BIGINT NOT NULL,
    user_admisi_id BIGINT NULL,
    tgl_antrean DATE NOT NULL,
    nomor_antrean_loket VARCHAR(15) NOT NULL,
    jenis_antrean VARCHAR(20) NOT NULL,
    waktu_ambil TIMESTAMP NOT NULL,
    waktu_panggil TIMESTAMP NULL,
    waktu_selesai TIMESTAMP NULL,
    jumlah_panggil INT NOT NULL DEFAULT 0,
    status_panggil VARCHAR(20) NOT NULL DEFAULT 'MENUNGGU',
    CONSTRAINT fk_r08_antlok_loket FOREIGN KEY (loket_id) REFERENCES loket_admisi(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r09_antlok_user FOREIGN KEY (user_admisi_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- =====================================================================
-- TRANSAKSI PENDAFTARAN, BRIDGING BPJS & LOG (5 TABEL, 57 KOLOM)
-- =====================================================================

-- 13. REGISTRASI_ANTREAN (17 Atribut) | R10..R14
CREATE TABLE registrasi_antrean (
    id BIGSERIAL PRIMARY KEY,
    no_rawat VARCHAR(30) NOT NULL UNIQUE,
    kode_booking VARCHAR(40) NOT NULL UNIQUE,
    pasien_id BIGINT NOT NULL,
    kuota_harian_id BIGINT NOT NULL,
    penjamin_id BIGINT NOT NULL,
    antrean_loket_id BIGINT NULL UNIQUE,
    user_petugas_id BIGINT NULL,
    kanal_daftar VARCHAR(20) NOT NULL,
    jenis_kunjungan SMALLINT NOT NULL,
    nomor_antrean_poli VARCHAR(15) NOT NULL,
    estimasi_dilayani TIMESTAMP NOT NULL,
    waktu_checkin TIMESTAMP NULL,
    status_antrean VARCHAR(25) NOT NULL DEFAULT 'BOOKED',
    alasan_batal VARCHAR(255) NULL,
    ihs_encounter_id VARCHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r10_reg_pasien FOREIGN KEY (pasien_id) REFERENCES pasien(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r11_reg_kuota FOREIGN KEY (kuota_harian_id) REFERENCES kuota_harian(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r12_reg_penjamin FOREIGN KEY (penjamin_id) REFERENCES penjamin(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r13_reg_antlok FOREIGN KEY (antrean_loket_id) REFERENCES antrean_loket(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r14_reg_petugas FOREIGN KEY (user_petugas_id) REFERENCES users(id) ON DELETE RESTRICT
);

-- INDEKS KOMPOSIT #2 (Partial Unique Index PostgreSQL):
-- 1 Pasien hanya boleh punya 1 antrean AKTIF per poli/dokter di hari yang sama
CREATE UNIQUE INDEX uq_reg_pasien_kuota_aktif
    ON registrasi_antrean (pasien_id, kuota_harian_id)
    WHERE status_antrean != 'BATAL';

-- 14. RUJUKAN_BPJS (11 Atribut) | R15 -> pasien
CREATE TABLE rujukan_bpjs (
    id BIGSERIAL PRIMARY KEY,
    pasien_id BIGINT NOT NULL,
    no_rujukan VARCHAR(40) NOT NULL UNIQUE,
    jenis_rujukan VARCHAR(20) NOT NULL,
    kode_faskes_perujuk VARCHAR(20) NOT NULL,
    nama_faskes_perujuk VARCHAR(150) NOT NULL,
    kode_poli_tujuan_bpjs VARCHAR(20) NOT NULL,
    kode_diagnosa_icd10 VARCHAR(15) NOT NULL,
    tgl_rujukan DATE NOT NULL,
    tgl_habis_berlaku DATE NOT NULL,
    status_rujukan VARCHAR(20) NOT NULL DEFAULT 'AKTIF',
    CONSTRAINT fk_r15_rujukan_pasien FOREIGN KEY (pasien_id) REFERENCES pasien(id) ON DELETE RESTRICT
);

-- 15. SEP_BPJS (10 Atribut) | R16 -> registrasi_antrean (1:0..1), R17 -> rujukan_bpjs
CREATE TABLE sep_bpjs (
    id BIGSERIAL PRIMARY KEY,
    registrasi_id BIGINT NOT NULL UNIQUE,
    rujukan_id BIGINT NULL,
    no_sep VARCHAR(40) NOT NULL UNIQUE,
    kode_diagnosa_awal VARCHAR(15) NOT NULL,
    kelas_hak VARCHAR(10) NOT NULL,
    status_biometrik VARCHAR(20) NOT NULL,
    payload_response_raw JSONB NOT NULL,
    status_sep VARCHAR(20) NOT NULL DEFAULT 'AKTIF',
    tgl_terbit TIMESTAMP NOT NULL,
    CONSTRAINT fk_r16_sep_reg FOREIGN KEY (registrasi_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
    CONSTRAINT fk_r17_sep_rujukan FOREIGN KEY (rujukan_id) REFERENCES rujukan_bpjs(id) ON DELETE RESTRICT
);

-- 16. ANTROL_TASK_LOGS (8 Atribut) | R18 -> registrasi_antrean
CREATE TABLE antrol_task_logs (
    id BIGSERIAL PRIMARY KEY,
    registrasi_id BIGINT NOT NULL,
    task_id SMALLINT NOT NULL,
    waktu_ms BIGINT NOT NULL,
    status_kirim VARCHAR(20) NOT NULL DEFAULT 'RETRY',
    retry_count INT NOT NULL DEFAULT 0,
    pesan_bpjs VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r18_task_reg FOREIGN KEY (registrasi_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT,
    -- INDEKS KOMPOSIT #3: Mencegah pengiriman Task ID ganda ke BPJS Antrol
    CONSTRAINT uq_antrol_reg_task UNIQUE (registrasi_id, task_id)
);

-- 17. BRIDGING_LOGS (11 Atribut) | R19 -> registrasi_antrean
CREATE TABLE bridging_logs (
    id BIGSERIAL PRIMARY KEY,
    registrasi_id BIGINT NULL,
    layanan VARCHAR(20) NOT NULL,
    endpoint VARCHAR(255) NOT NULL,
    http_status INT NULL,
    durasi_ms INT NOT NULL,
    request_masked JSONB NULL,
    response_masked JSONB NULL,
    pesan_error TEXT NULL,
    status_retry VARCHAR(20) NOT NULL DEFAULT 'NONE',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r19_bridging_reg FOREIGN KEY (registrasi_id) REFERENCES registrasi_antrean(id) ON DELETE RESTRICT
);

-- INDEKS PERFORMA KOMPOSIT: Mempercepat worker Auto-Retry & Dashboard Error
CREATE INDEX idx_bridging_retry_monitor
    ON bridging_logs (layanan, status_retry, created_at);

-- INDEKS PENCARIAN CEPAT PASIEN (Mendukung NFR-02 < 500ms)
CREATE INDEX idx_pasien_no_bpjs ON pasien (no_bpjs);
CREATE INDEX idx_pasien_nama ON pasien (nama_lengkap);
CREATE INDEX idx_audit_tabel_record ON audit_logs (nama_tabel, record_id, created_at);
SQL;

        if ($this->db->DBDriver === 'SQLite3') {
            $sqliteSql = str_replace(
                ['BIGSERIAL PRIMARY KEY', 'JSONB'],
                ['INTEGER PRIMARY KEY AUTOINCREMENT', 'TEXT'],
                $sql
            );
            $sqliteSql = preg_replace('/^\s*--.*$/m', '', $sqliteSql) ?? $sqliteSql;

            $prefix = $this->db->DBPrefix;
            if ($prefix !== '') {
                $tablesRegex = 'roles|users|audit_logs|system_configs|pasien|poliklinik|dokter|penjamin|loket_admisi|jadwal_dokter|kuota_harian|antrean_loket|registrasi_antrean|rujukan_bpjs|sep_bpjs|antrol_task_logs|bridging_logs';
                $sqliteSql   = preg_replace(
                    '/\b(CREATE TABLE|REFERENCES|ON)\s+(' . $tablesRegex . ')\b/',
                    '$1 ' . $prefix . '$2',
                    $sqliteSql
                ) ?? $sqliteSql;
            }

            foreach (explode(';', $sqliteSql) as $stmt) {
                $stmt = trim($stmt);
                if ($stmt !== '') {
                    $this->db->query($stmt);
                }
            }
            $this->db->resetDataCache();

            return;
        }

        $this->db->query($sql);
        $this->db->resetDataCache();
    }

    public function down()
    {
        $tables = [
            'bridging_logs',
            'antrol_task_logs',
            'sep_bpjs',
            'rujukan_bpjs',
            'registrasi_antrean',
            'antrean_loket',
            'kuota_harian',
            'jadwal_dokter',
            'loket_admisi',
            'penjamin',
            'dokter',
            'poliklinik',
            'pasien',
            'system_configs',
            'audit_logs',
            'users',
            'roles',
        ];

        $prefix = $this->db->DBDriver === 'SQLite3' ? $this->db->DBPrefix : '';
        $suffix = $this->db->DBDriver === 'SQLite3' ? '' : ' CASCADE';
        foreach ($tables as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$prefix}{$table}{$suffix}");
        }
    }
}
