<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table            = 'roles';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = ['kode_role', 'nama_role', 'deskripsi'];

    public function findByCode(string $kodeRole): ?array
    {
        return $this->where('kode_role', strtoupper(trim($kodeRole)))->first();
    }
}
