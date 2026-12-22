<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class PenjaminModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'penjamin';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_penjamin',
        'nama_penjamin',
        'jenis_penjamin',
        'batas_hari_daftar',
        'is_vclaim',
        'is_antrol',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('penjamin');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['penjamin.kode_penjamin', 'penjamin.nama_penjamin', 'penjamin.jenis_penjamin'],
            [
                'id'                => 'penjamin.id',
                'kode_penjamin'     => 'penjamin.kode_penjamin',
                'nama_penjamin'     => 'penjamin.nama_penjamin',
                'jenis_penjamin'    => 'penjamin.jenis_penjamin',
                'batas_hari_daftar' => 'penjamin.batas_hari_daftar',
                'status_aktif'      => 'penjamin.status_aktif',
                'created_at'        => 'penjamin.created_at',
            ],
            [
                'jenis_penjamin' => ['column' => 'penjamin.jenis_penjamin', 'type' => 'string'],
                'is_vclaim'      => ['column' => 'penjamin.is_vclaim', 'type' => 'bool'],
                'status'         => ['column' => 'penjamin.status_aktif', 'type' => 'bool'],
            ],
            'id',
            'asc',
            'penjamin.created_at'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['is_vclaim', 'is_antrol', 'status_aktif']);

        return $result;
    }
}
