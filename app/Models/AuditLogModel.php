<?php

namespace App\Models;

use CodeIgniter\Model;
use Override;
use RuntimeException;

class AuditLogModel extends Model
{
    protected $table    = 'audit_logs';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps =  false;

    protected $allowedFields = [
        'user_id',
        'aksi',
        'nama_tabel',
        'record_id',
        'data_lama',
        'data_baru',
        'ip_address',
        'created_at',
    ];

    #[Override]
    public function delete($id = null, bool $purge = false)
    {
        throw new RuntimeException('Pelanggaran Kepatuhan PMK 24/2022: Data audit_logs dilarang dihapus.');
    }
}

?>