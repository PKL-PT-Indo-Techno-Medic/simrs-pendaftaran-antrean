<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

/**
 * Migrasi Langkah 3 (S3) Developer 2:
 * Tabel `antrean_loket` untuk alur tiket admisi (Task ID 1 -> Task ID 2 -> penautan ke registrasi/Task 3).
 */
class CreateS3AntreanLoketTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'tgl_antrean' => [
                'type' => 'DATE',
            ],
            'zona_layanan' => [
                'type'    => 'SMALLINT',
                'default' => 1, // 1 = Zona 1, 2 = Zona 2
            ],
            'jenis_antrean' => [
                'type'       => 'VARCHAR',
                'constraint' => 20, // BARU | ESKALASI | UMUM | PRIORITAS
            ],
            'nomor_urut' => [
                'type' => 'INTEGER',
            ],
            'kode_tiket' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'loket_admisi_id' => [
                'type' => 'BIGINT',
                'null' => true,
            ],
            'petugas_id' => [
                'type' => 'BIGINT',
                'null' => true,
            ],
            'status_antrean' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'MENUNGGU', // MENUNGGU | DIPANGGIL | LEWAT | SELESAI
            ],
            'jumlah_panggil' => [
                'type'    => 'SMALLINT',
                'default' => 0,
            ],
            'waktu_ambil' => [
                'type'    => 'TIMESTAMP',
                'default' => new RawSql('CURRENT_TIMESTAMP'),
            ],
            'waktu_ambil_ms' => [
                'type' => 'BIGINT',
            ],
            'waktu_panggil' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'waktu_panggil_ms' => [
                'type' => 'BIGINT',
                'null' => true,
            ],
            'waktu_selesai' => [
                'type' => 'TIMESTAMP',
                'null' => true,
            ],
            'task1_status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'QUEUED_FOR_CORE', // QUEUED_FOR_CORE | SENT | FAILED
            ],
            'task2_status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'PENDING', // PENDING | QUEUED_FOR_CORE | SENT | FAILED
            ],
            'catatan_eskalasi' => [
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
        $this->forge->addUniqueKey(['tgl_antrean', 'kode_tiket']);
        $this->forge->addKey(['tgl_antrean', 'zona_layanan', 'jenis_antrean', 'status_antrean']);
        $this->forge->addKey(['tgl_antrean', 'status_antrean', 'waktu_panggil']);
        $this->forge->addForeignKey('loket_admisi_id', 'loket_admisi', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('petugas_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('antrean_loket', true);
    }

    public function down()
    {
        $this->forge->dropTable('antrean_loket', true);
    }
}
