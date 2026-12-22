<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

/**
 * Migrasi Langkah 2 (S2) Developer 2:
 * - Memperluas tabel starter `pasien` (identitas demografis, flag darurat/bayi, `merged_to_id`, indeks pencarian <500 ms)
 * - Membuat tabel `jadwal_dokter`
 * - Membuat tabel `kuota_harian` (dengan Unique Composite Index jadwal_dokter_id + tgl_periksa)
 */
class CreateS2PasienJadwalKuotaTables extends Migration
{
    public function up()
    {
        // 1. Perluas tabel starter `pasien`
        $this->forge->addColumn('pasien', [
            'tempat_lahir' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'after'      => 'nama_lengkap',
            ],
            'tgl_lahir' => [
                'type'  => 'DATE',
                'null'  => true,
                'after' => 'tempat_lahir',
            ],
            'no_hp' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
                'after'      => 'jenis_kelamin',
            ],
            'alamat' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'no_hp',
            ],
            'is_darurat_bayi' => [
                'type'    => 'BOOLEAN',
                'default' => false,
                'after'   => 'alamat',
            ],
            'merged_to_id' => [
                'type'  => 'BIGINT',
                'null'  => true,
                'after' => 'status_pasien',
            ],
            'updated_at' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
                'after'   => 'created_at',
            ],
        ]);

        // Indeks & FK untuk pencarian cepat (<500 ms) dan merge pasien
        $pasienTable = $this->db->prefixTable('pasien');
        $this->db->query("CREATE INDEX IF NOT EXISTS idx_pasien_no_bpjs ON {$pasienTable} (no_bpjs)");
        $this->db->query("CREATE INDEX IF NOT EXISTS idx_pasien_status ON {$pasienTable} (status_pasien)");
        $this->db->query("CREATE INDEX IF NOT EXISTS idx_pasien_merged_to ON {$pasienTable} (merged_to_id)");

        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("CREATE INDEX IF NOT EXISTS idx_pasien_nama_lower ON {$pasienTable} (LOWER(nama_lengkap))");
            $this->db->query("ALTER TABLE {$pasienTable} ADD CONSTRAINT fk_pasien_merged_to FOREIGN KEY (merged_to_id) REFERENCES {$pasienTable}(id) ON UPDATE CASCADE ON DELETE SET NULL");
        } else {
            $this->db->query("CREATE INDEX IF NOT EXISTS idx_pasien_nama_lower ON {$pasienTable} (nama_lengkap)");
        }

        // 2. Tabel jadwal_dokter
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'dokter_id' => [
                'type' => 'BIGINT',
            ],
            'poliklinik_id' => [
                'type' => 'BIGINT',
            ],
            'hari_minggu' => [
                'type' => 'SMALLINT', // 1 = Senin .. 7 = Minggu
            ],
            'sesi' => [
                'type'       => 'VARCHAR',
                'constraint' => 10, // PAGI | SORE
                'default'    => 'PAGI',
            ],
            'jam_mulai' => [
                'type' => 'TIME',
            ],
            'jam_selesai' => [
                'type' => 'TIME',
            ],
            'kuota_jkn' => [
                'type'    => 'INTEGER',
                'default' => 20,
            ],
            'kuota_non_jkn' => [
                'type'    => 'INTEGER',
                'default' => 10,
            ],
            'batas_tutup_menit' => [
                'type'    => 'SMALLINT',
                'default' => 60, // Cut-off H-0 maksimal 60 menit sebelum jam_selesai
            ],
            'status_aktif' => [
                'type'    => 'BOOLEAN',
                'default' => true,
            ],
            'created_at' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
            ],
            'updated_at' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['dokter_id', 'hari_minggu', 'sesi']);
        $this->forge->addKey('poliklinik_id');
        $this->forge->addForeignKey('dokter_id', 'dokter', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('poliklinik_id', 'poliklinik', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('jadwal_dokter', true);

        // 3. Tabel kuota_harian
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'jadwal_dokter_id' => [
                'type' => 'BIGINT',
            ],
            'tgl_periksa' => [
                'type' => 'DATE',
            ],
            'kuota_jkn_maks' => [
                'type'    => 'INTEGER',
                'default' => 20,
            ],
            'kuota_jkn_terpakai' => [
                'type'    => 'INTEGER',
                'default' => 0,
            ],
            'kuota_non_jkn_maks' => [
                'type'    => 'INTEGER',
                'default' => 10,
            ],
            'kuota_non_jkn_terpakai' => [
                'type'    => 'INTEGER',
                'default' => 0,
            ],
            'nomor_urut_terakhir' => [
                'type'    => 'INTEGER',
                'default' => 0,
            ],
            'status_slot' => [
                'type'       => 'VARCHAR',
                'constraint' => 20, // BUKA | TUTUP | CUTI
                'default'    => 'BUKA',
            ],
            'catatan' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'created_at' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
            ],
            'updated_at' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['jadwal_dokter_id', 'tgl_periksa']);
        $this->forge->addKey(['tgl_periksa', 'status_slot']);
        $this->forge->addForeignKey('jadwal_dokter_id', 'jadwal_dokter', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('kuota_harian', true);
    }

    public function down()
    {
        $this->forge->dropTable('kuota_harian', true);
        $this->forge->dropTable('jadwal_dokter', true);

        $pasienTable = $this->db->prefixTable('pasien');
        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("ALTER TABLE {$pasienTable} DROP CONSTRAINT IF EXISTS fk_pasien_merged_to");
        }
        $this->db->query('DROP INDEX IF EXISTS idx_pasien_no_bpjs');
        $this->db->query('DROP INDEX IF EXISTS idx_pasien_nama_lower');
        $this->db->query('DROP INDEX IF EXISTS idx_pasien_status');
        $this->db->query('DROP INDEX IF EXISTS idx_pasien_merged_to');

        $cols = [
            'tempat_lahir',
            'tgl_lahir',
            'no_hp',
            'alamat',
            'is_darurat_bayi',
            'merged_to_id',
            'updated_at',
        ];

        if ($this->db->DBDriver === 'SQLite3') {
            foreach ($cols as $col) {
                $this->db->query("ALTER TABLE {$pasienTable} DROP COLUMN {$col}");
            }
        } else {
            $this->forge->dropColumn('pasien', $cols);
        }
    }
}
