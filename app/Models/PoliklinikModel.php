<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class PoliklinikModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'poliklinik';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_poli_rs',
        'kode_poli_bpjs',
        'ihs_location_id',
        'nama_poli',
        'zona_layanan',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('poliklinik')
            ->select('poliklinik.id, poliklinik.kode_poli_rs, poliklinik.kode_poli_rs AS kode_poli, poliklinik.kode_poli_bpjs, poliklinik.kode_poli_bpjs AS kode_bpjs_hfis, poliklinik.ihs_location_id, poliklinik.nama_poli, poliklinik.zona_layanan, poliklinik.status_aktif');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['poliklinik.kode_poli_rs', 'poliklinik.nama_poli', 'poliklinik.kode_poli_bpjs', 'poliklinik.ihs_location_id'],
            [
                'id'           => 'poliklinik.id',
                'kode_poli'    => 'poliklinik.kode_poli_rs',
                'kode_poli_rs' => 'poliklinik.kode_poli_rs',
                'nama_poli'    => 'poliklinik.nama_poli',
                'zona_layanan' => 'poliklinik.zona_layanan',
                'status_aktif' => 'poliklinik.status_aktif',
            ],
            [
                'zona_layanan' => ['column' => 'poliklinik.zona_layanan', 'type' => 'string'],
                'status'       => ['column' => 'poliklinik.status_aktif', 'type' => 'bool'],
            ],
            'zona_layanan',
            'asc'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['status_aktif']);

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveOptions(): array
    {
        return $this->db->table('poliklinik')
            ->select('id, kode_poli_rs, kode_poli_rs AS kode_poli, nama_poli, zona_layanan')
            ->where('status_aktif', true)
            ->orderBy('zona_layanan', 'ASC')
            ->orderBy('nama_poli', 'ASC')
            ->get()
            ->getResultArray();
    }
}
