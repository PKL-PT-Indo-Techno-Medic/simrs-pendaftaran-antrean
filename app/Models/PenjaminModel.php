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
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_penjamin',
        'nama_penjamin',
        'tipe_penjamin',
        'batas_hari_daftar',
        'wajib_bridging_vclaim',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('penjamin')
            ->select('penjamin.id, penjamin.kode_penjamin, penjamin.nama_penjamin, penjamin.tipe_penjamin, penjamin.tipe_penjamin AS jenis_penjamin, penjamin.batas_hari_daftar, penjamin.wajib_bridging_vclaim, penjamin.wajib_bridging_vclaim AS is_vclaim');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['penjamin.kode_penjamin', 'penjamin.nama_penjamin', 'penjamin.tipe_penjamin'],
            [
                'id'                => 'penjamin.id',
                'kode_penjamin'     => 'penjamin.kode_penjamin',
                'nama_penjamin'     => 'penjamin.nama_penjamin',
                'tipe_penjamin'     => 'penjamin.tipe_penjamin',
                'jenis_penjamin'    => 'penjamin.tipe_penjamin',
                'batas_hari_daftar' => 'penjamin.batas_hari_daftar',
            ],
            [
                'tipe_penjamin'         => ['column' => 'penjamin.tipe_penjamin', 'type' => 'string'],
                'jenis_penjamin'        => ['column' => 'penjamin.tipe_penjamin', 'type' => 'string'],
                'wajib_bridging_vclaim' => ['column' => 'penjamin.wajib_bridging_vclaim', 'type' => 'bool'],
                'is_vclaim'             => ['column' => 'penjamin.wajib_bridging_vclaim', 'type' => 'bool'],
            ],
            'id',
            'asc'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['wajib_bridging_vclaim', 'is_vclaim']);

        return $result;
    }
}
