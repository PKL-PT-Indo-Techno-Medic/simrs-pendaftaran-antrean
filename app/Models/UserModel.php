<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'role_id',
        'username',
        'password_hash',
        'nama_lengkap',
        'status_aktif',
        'last_login_at',
    ];

    /**
     * Cari user beserta kode_role dan nama_role lewat JOIN ke tabel roles.
     */
    public function findWithRoleByUsername(string $username): ?array
    {
        $row = $this->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('users.username', $username)
            ->first();

        return $row ?: null;
    }

    public function findWithRoleById(int $id): ?array
    {
        $row = $this->select('users.id, users.role_id, users.username, users.nama_lengkap, users.status_aktif, users.last_login_at, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id')
            ->where('users.id', $id)
            ->first();

        return $row ?: null;
    }
}
