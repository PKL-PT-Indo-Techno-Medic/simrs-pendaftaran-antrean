<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class DokterModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'dokter';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_dokter',
        'nama_dokter',
        'spesialisasi',
        'poliklinik_id',
        'kode_bpjs_hfis',
        'ihs_practitioner_id',
        'no_sip',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('dokter')
            ->select('dokter.*, poliklinik.kode_poli, poliklinik.nama_poli, poliklinik.zona_layanan')
            ->join('poliklinik', 'poliklinik.id = dokter.poliklinik_id', 'left');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['dokter.kode_dokter', 'dokter.nama_dokter', 'dokter.spesialisasi', 'dokter.kode_bpjs_hfis', 'dokter.ihs_practitioner_id', 'dokter.no_sip'],
            [
                'id'           => 'dokter.id',
                'kode_dokter'  => 'dokter.kode_dokter',
                'nama_dokter'  => 'dokter.nama_dokter',
                'spesialisasi' => 'dokter.spesialisasi',
                'status_aktif' => 'dokter.status_aktif',
                'created_at'   => 'dokter.created_at',
            ],
            [
                'poli_id' => ['column' => 'dokter.poliklinik_id', 'type' => 'int'],
                'status'  => ['column' => 'dokter.status_aktif', 'type' => 'bool'],
            ],
            'nama_dokter',
            'asc',
            'dokter.created_at'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['status_aktif']);

        return $result;
    }
}
