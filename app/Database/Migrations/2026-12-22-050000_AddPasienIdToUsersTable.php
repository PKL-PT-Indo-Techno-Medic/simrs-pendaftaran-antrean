<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi Langkah 4 (S4) Developer 2:
 * Menambahkan kolom nullable `pasien_id` pada `users` agar akun role PASIEN
 * terikat langsung ke identitas No. RM miliknya (pencegahan IDOR OWASP A01).
 */
class AddPasienIdToUsersTable extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'pasien_id' => [
                'type'  => 'BIGINT',
                'null'  => true,
                'after' => 'role_id',
            ],
        ]);

        $usersTable  = $this->db->prefixTable('users');
        $pasienTable = $this->db->prefixTable('pasien');
        $this->db->query("CREATE INDEX IF NOT EXISTS idx_users_pasien_id ON {$usersTable} (pasien_id)");

        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("ALTER TABLE {$usersTable} ADD CONSTRAINT fk_users_pasien_id FOREIGN KEY (pasien_id) REFERENCES {$pasienTable}(id) ON UPDATE CASCADE ON DELETE SET NULL");
        }
    }

    public function down()
    {
        $usersTable = $this->db->prefixTable('users');
        if ($this->db->DBDriver === 'Postgre') {
            $this->db->query("ALTER TABLE {$usersTable} DROP CONSTRAINT IF EXISTS fk_users_pasien_id");
        }
        $this->db->query('DROP INDEX IF EXISTS idx_users_pasien_id');

        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query("ALTER TABLE {$usersTable} DROP COLUMN pasien_id");
        } else {
            $this->forge->dropColumn('users', 'pasien_id');
        }
    }
}
