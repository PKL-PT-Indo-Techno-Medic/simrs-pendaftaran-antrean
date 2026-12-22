<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class LoketAdmisiModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'loket_admisi';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_loket',
        'nama_loket',
        'zona_layanan',
        'tipe_loket',
        'status_buka',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('loket_admisi');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['loket_admisi.kode_loket', 'loket_admisi.nama_loket'],
            [
                'id'           => 'loket_admisi.id',
                'kode_loket'   => 'loket_admisi.kode_loket',
                'nama_loket'   => 'loket_admisi.nama_loket',
                'zona_layanan' => 'loket_admisi.zona_layanan',
                'tipe_loket'   => 'loket_admisi.tipe_loket',
                'status_buka'  => 'loket_admisi.status_buka',
            ],
            [
                'zona_layanan' => ['column' => 'loket_admisi.zona_layanan', 'type' => 'string'],
                'tipe_loket'   => ['column' => 'loket_admisi.tipe_loket', 'type' => 'string'],
                'status'       => ['column' => 'loket_admisi.status_buka', 'type' => 'bool'],
            ],
            'zona_layanan',
            'asc'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['status_buka']);

        return $result;
    }
}
