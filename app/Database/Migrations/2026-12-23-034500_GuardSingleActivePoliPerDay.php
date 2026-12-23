<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class GuardSingleActivePoliPerDay extends Migration
{
    public function up()
    {
        // Trigger PostgreSQL ini mengunci 1 pasien = maksimal 1 registrasi aktif per tanggal periksa
        // lintas seluruh poliklinik, tanpa perlu mengubah skema kolom registrasi_antrean.
        $this->db->query("
            CREATE OR REPLACE FUNCTION fn_guard_single_active_poli_per_day()
            RETURNS TRIGGER AS $$
            DECLARE
                v_tgl_periksa    DATE;
                v_existing_code  VARCHAR(50);
                v_existing_poli  VARCHAR(100);
            BEGIN
                -- Status BATAL selalu diizinkan agar pembatalan tidak pernah terblokir
                IF NEW.status_antrean = 'BATAL' THEN
                    RETURN NEW;
                END IF;

                -- Ambil tanggal periksa dari kuota_harian yang dituju
                SELECT kh.tgl_periksa
                INTO v_tgl_periksa
                FROM kuota_harian kh
                WHERE kh.id = NEW.kuota_harian_id;

                IF v_tgl_periksa IS NULL THEN
                    RAISE EXCEPTION 'Kuota harian tidak ditemukan (id=%).', NEW.kuota_harian_id
                        USING ERRCODE = '23503';
                END IF;

                -- Advisory lock per transaksi untuk pasangan (pasien_id, tgl_periksa)
                -- Mencegah race condition bila 2 request lintas poli masuk bersamaan
                PERFORM pg_advisory_xact_lock(
                    hashtext('simrs_reg_day_' || NEW.pasien_id::text || '_' || v_tgl_periksa::text)
                );

                -- Cek apakah pasien sudah punya registrasi aktif di tanggal yang sama (poli apa pun)
                SELECT r.kode_booking, p.nama_poli
                INTO v_existing_code, v_existing_poli
                FROM registrasi_antrean r
                JOIN kuota_harian kh ON kh.id = r.kuota_harian_id
                JOIN jadwal_dokter jd ON jd.id = kh.jadwal_dokter_id
                JOIN poliklinik p ON p.id = jd.poliklinik_id
                WHERE r.pasien_id = NEW.pasien_id
                  AND kh.tgl_periksa = v_tgl_periksa
                  AND r.status_antrean <> 'BATAL'
                  AND r.id IS DISTINCT FROM NEW.id
                LIMIT 1;

                IF v_existing_code IS NOT NULL THEN
                    RAISE EXCEPTION 'Pasien sudah terdaftar aktif pada % di % (Kode Booking: %). Batalkan antrean sebelumnya jika ingin pindah poli.',
                        v_tgl_periksa, v_existing_poli, v_existing_code
                        USING ERRCODE = '23505';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        ");

        $this->db->query("
            DROP TRIGGER IF EXISTS trg_guard_single_active_poli_per_day ON registrasi_antrean;
            CREATE TRIGGER trg_guard_single_active_poli_per_day
            BEFORE INSERT OR UPDATE OF pasien_id, kuota_harian_id, status_antrean
            ON registrasi_antrean
            FOR EACH ROW
            EXECUTE FUNCTION fn_guard_single_active_poli_per_day();
        ");
    }

    public function down()
    {
        $this->db->query('DROP TRIGGER IF EXISTS trg_guard_single_active_poli_per_day ON registrasi_antrean;');
        $this->db->query('DROP FUNCTION IF EXISTS fn_guard_single_active_poli_per_day();');
    }
}
