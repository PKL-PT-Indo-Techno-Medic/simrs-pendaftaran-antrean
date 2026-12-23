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
    protected $useTimestamps = false; // WAJIB false sesuai skema 7 kolom tabel users (Dev 1)

    protected $allowedFields = [
        'role_id',
        'username',
        'password_hash',
        'nama_lengkap',
        'status_aktif',
        'last_login_at',
    ];

    // =========================================================================
    // METHOD INTI AUTH & RBAC (DEV 1)
    // =========================================================================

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

    // =========================================================================
    // METHOD TAMBAHAN CRUD / PAGINATION / WEB AUTH (DEV 2)
    // =========================================================================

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
            ->select('users.id, users.role_id, users.username, users.nama_lengkap, users.status_aktif, users.last_login_at, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id', 'inner');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['users.username', 'users.nama_lengkap', 'roles.kode_role'],
            [
                'id'           => 'users.id',
                'username'     => 'users.username',
                'nama_lengkap' => 'users.nama_lengkap',
                'kode_role'    => 'roles.kode_role',
                'status_aktif' => 'users.status_aktif',
                'is_active'    => 'users.status_aktif',
            ],
            [
                'role_id' => ['column' => 'users.role_id', 'type' => 'int'],
                'status'  => ['column' => 'users.status_aktif', 'type' => 'bool'],
            ],
            'id',
            'desc'
        );

        foreach ($result['data'] as &$row) {
            $rawActive           = $row['status_aktif'] ?? $row['is_active'] ?? false;
            $isActiveBool        = $this->parseFilterBool($rawActive) ?? false;
            $row['status_aktif'] = $isActiveBool;
            $row['is_active']    = $isActiveBool;
        }
        unset($row);

        return $result;
    }

    /**
     * Ambil satu user beserta role untuk keperluan login Web UI (termasuk password_hash).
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

        $rawActive           = $row['status_aktif'] ?? $row['is_active'] ?? false;
        $isActiveBool        = $this->parseFilterBool($rawActive) ?? false;
        $row['status_aktif'] = $isActiveBool;
        $row['is_active']    = $isActiveBool; // Alias kompatibilitas untuk Web UI Dev 2

        return $row;
    }

    /**
     * Ambil profil aman user tanpa password_hash.
     */
    public function findSafeById(int $id): ?array
    {
        $row = $this->db->table('users')
            ->select('users.id, users.role_id, users.username, users.nama_lengkap, users.status_aktif, users.last_login_at, roles.kode_role, roles.nama_role')
            ->join('roles', 'roles.id = users.role_id', 'inner')
            ->where('users.id', $id)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $rawActive           = $row['status_aktif'] ?? $row['is_active'] ?? false;
        $isActiveBool        = $this->parseFilterBool($rawActive) ?? false;
        $row['status_aktif'] = $isActiveBool;
        $row['is_active']    = $isActiveBool; // Alias kompatibilitas untuk Web UI Dev 2

        return $row;
    }

    /**
     * Pemetaan deterministik akun users -> pasien.id (tanpa LIKE '%nama%').
     * Hanya mengembalikan pasien berstatus AKTIF dan belum di-merge (merged_to_id IS NULL).
     */
    public function resolvePasienIdForUser(array $user): ?int
    {
        if (! empty($user['pasien_id'])) {
            $direct = $this->db->table('pasien')
                ->select('id')
                ->where('id', (int) $user['pasien_id'])
                ->where('merged_to_id IS NULL', null, false)
                ->where('status_pasien', 'AKTIF')
                ->get()
                ->getRowArray();

            if ($direct) {
                return (int) $direct['id'];
            }
        }

        $username  = trim((string) ($user['username'] ?? ''));
        $rawName   = trim((string) ($user['nama_lengkap'] ?? ''));
        $cleanName = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $rawName));

        // Prioritas 1: Username sama persis dengan no_rm
        if ($username !== '') {
            $byRm = $this->db->table('pasien')
                ->select('id')
                ->where('UPPER(no_rm)', strtoupper($username))
                ->where('merged_to_id IS NULL', null, false)
                ->where('status_pasien', 'AKTIF')
                ->get()
                ->getRowArray();

            if ($byRm) {
                return (int) $byRm['id'];
            }
        }

        // Prioritas 2: Kecocokan eksak nama_lengkap (tanpa LIKE agar tidak tertukar pasien lain)
        $candidates = array_values(array_unique(array_filter([$rawName, $cleanName])));
        foreach ($candidates as $name) {
            $byExactName = $this->db->table('pasien')
                ->select('id')
                ->where('LOWER(TRIM(nama_lengkap))', mb_strtolower($name))
                ->where('merged_to_id IS NULL', null, false)
                ->where('status_pasien', 'AKTIF')
                ->orderBy('id', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();

            if ($byExactName) {
                return (int) $byExactName['id'];
            }
        }

        return null;
    }
}
