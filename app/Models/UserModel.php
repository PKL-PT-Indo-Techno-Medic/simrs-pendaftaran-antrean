<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class UserModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'role_id',
        'pasien_id',
        'username',
        'email',
        'nama_lengkap',
        'password_hash',
        'no_hp',
        'is_active',
        'last_login_at',
    ];

    /**
     * Daftar user ber-pagination (tanpa pernah mengekspos password_hash).
     *
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('users')
            ->select('users.id, users.role_id, users.username, users.email, users.nama_lengkap, users.no_hp, users.is_active, users.last_login_at, users.created_at, users.updated_at, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id', 'inner');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['users.username', 'users.nama_lengkap', 'users.email', 'roles.kode_role'],
            [
                'id'           => 'users.id',
                'username'     => 'users.username',
                'nama_lengkap' => 'users.nama_lengkap',
                'kode_role'    => 'roles.kode_role',
                'is_active'    => 'users.is_active',
                'created_at'   => 'users.created_at',
            ],
            [
                'role_id' => ['column' => 'users.role_id', 'type' => 'int'],
                'status'  => ['column' => 'users.is_active', 'type' => 'bool'],
            ],
            'created_at',
            'desc',
            'users.created_at'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['is_active']);

        return $result;
    }

    /**
     * Ambil satu user beserta role untuk keperluan login (termasuk password_hash).
     */
    public function findForAuth(string $username): ?array
    {
        $row = $this->db->table('users')
            ->select('users.*, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id', 'inner')
            ->where('users.username', trim($username))
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $row['is_active'] = $this->parseFilterBool($row['is_active']) ?? false;

        return $row;
    }

    /**
     * Ambil profil aman user tanpa password_hash.
     */
    public function findSafeById(int $id): ?array
    {
        $row = $this->db->table('users')
            ->select('users.id, users.role_id, users.pasien_id, users.username, users.email, users.nama_lengkap, users.no_hp, users.is_active, users.last_login_at, users.created_at, users.updated_at, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id', 'inner')
            ->where('users.id', $id)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $row['is_active'] = $this->parseFilterBool($row['is_active']) ?? false;

        return $row;
    }
}
