<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

/**
 * Migrasi Langkah 1 (S1) Developer 2:
 * Tabel USERS, POLIKLINIK, DOKTER, PENJAMIN, LOKET_ADMISI, dan SYSTEM_CONFIGS.
 */
class CreateMasterAndUsersTables extends Migration
{
    public function up()
    {
        // 1. users (mengacu ke tabel starter roles)
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'role_id' => [
                'type' => 'BIGINT',
            ],
            'username' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
                'unique'     => true,
            ],
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'unique'     => true,
                'null'       => true,
            ],
            'nama_lengkap' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'password_hash' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'no_hp' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'status_aktif' => [
                'type'    => 'BOOLEAN',
                'default' => true,
            ],
            'last_login_at' => [
                'type' => 'TIMESTAMP',
                'null' => true,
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
        $this->forge->addKey('role_id');
        $this->forge->addKey('status_aktif');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('users', true);

        // 2. poliklinik
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'kode_poli' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'unique'     => true,
            ],
            'nama_poli' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'zona_layanan' => [
                'type'    => 'SMALLINT',
                'default' => 1, // 1 = Zona 1, 2 = Zona 2
            ],
            'kode_bpjs_hfis' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'ihs_location_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'sesi_pagi' => [
                'type'    => 'BOOLEAN',
                'default' => true,
            ],
            'sesi_sore' => [
                'type'    => 'BOOLEAN',
                'default' => false,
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
        $this->forge->addKey('zona_layanan');
        $this->forge->addKey('status_aktif');
        $this->forge->createTable('poliklinik', true);

        // 3. dokter
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'kode_dokter' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'unique'     => true,
            ],
            'nama_dokter' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'spesialisasi' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'poliklinik_id' => [
                'type' => 'BIGINT',
                'null' => true,
            ],
            'kode_bpjs_hfis' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'ihs_practitioner_id' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'no_sip' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
                'null'       => true,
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
        $this->forge->addKey('poliklinik_id');
        $this->forge->addKey('status_aktif');
        $this->forge->addForeignKey('poliklinik_id', 'poliklinik', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('dokter', true);

        // 4. penjamin
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'kode_penjamin' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'unique'     => true,
            ],
            'nama_penjamin' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'jenis_penjamin' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'UMUM', // BPJS | UMUM | ASURANSI
            ],
            'batas_hari_daftar' => [
                'type'    => 'SMALLINT',
                'default' => 5, // H-30 untuk BPJS, H-5 untuk Umum/Asuransi
            ],
            'is_vclaim' => [
                'type'    => 'BOOLEAN',
                'default' => false,
            ],
            'is_antrol' => [
                'type'    => 'BOOLEAN',
                'default' => false,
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
        $this->forge->addKey('jenis_penjamin');
        $this->forge->addKey('status_aktif');
        $this->forge->createTable('penjamin', true);

        // 5. loket_admisi
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'kode_loket' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'unique'     => true,
            ],
            'nama_loket' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
            ],
            'zona_layanan' => [
                'type'    => 'SMALLINT',
                'default' => 1, // 1 = Zona 1, 2 = Zona 2
            ],
            'tipe_loket' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'UMUM', // BARU | ESKALASI | UMUM | PRIORITAS
            ],
            'lokasi_lantai' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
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
        $this->forge->addKey('zona_layanan');
        $this->forge->addKey('tipe_loket');
        $this->forge->createTable('loket_admisi', true);

        // 6. system_configs
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'auto_increment' => true,
            ],
            'config_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'unique'     => true,
            ],
            'config_group' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'UMUM', // KOP_RS | JAM_LOKET | OPERASIONAL
            ],
            'config_label' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'config_value' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'value_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'string', // string | text | integer | boolean | json | time
            ],
            'deskripsi' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'is_editable' => [
                'type'    => 'BOOLEAN',
                'default' => true,
            ],
            'updated_by' => [
                'type' => 'BIGINT',
                'null' => true,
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
        $this->forge->addKey('config_group');
        $this->forge->addForeignKey('updated_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('system_configs', true);
    }

    public function down()
    {
        $this->forge->dropTable('system_configs', true);
        $this->forge->dropTable('loket_admisi', true);
        $this->forge->dropTable('penjamin', true);
        $this->forge->dropTable('dokter', true);
        $this->forge->dropTable('poliklinik', true);
        $this->forge->dropTable('users', true);
    }
}
