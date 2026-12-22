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
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_dokter_rs',
        'kode_dokter_bpjs',
        'ihs_practitioner_id',
        'nama_dokter',
        'spesialisasi',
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
            ->select('dokter.id, dokter.kode_dokter_rs, dokter.kode_dokter_rs AS kode_dokter, dokter.kode_dokter_bpjs, dokter.kode_dokter_bpjs AS kode_bpjs_hfis, dokter.ihs_practitioner_id, dokter.nama_dokter, dokter.spesialisasi, dokter.no_sip, dokter.status_aktif');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['dokter.kode_dokter_rs', 'dokter.nama_dokter', 'dokter.spesialisasi', 'dokter.kode_dokter_bpjs', 'dokter.ihs_practitioner_id', 'dokter.no_sip'],
            [
                'id'             => 'dokter.id',
                'kode_dokter'    => 'dokter.kode_dokter_rs',
                'kode_dokter_rs' => 'dokter.kode_dokter_rs',
                'nama_dokter'    => 'dokter.nama_dokter',
                'spesialisasi'   => 'dokter.spesialisasi',
                'status_aktif'   => 'dokter.status_aktif',
            ],
            [
                'status' => ['column' => 'dokter.status_aktif', 'type' => 'bool'],
            ],
            'nama_dokter',
            'asc'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['status_aktif']);

        return $result;
    }
}
