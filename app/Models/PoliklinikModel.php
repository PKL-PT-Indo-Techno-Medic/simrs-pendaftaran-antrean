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
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'kode_poli',
        'nama_poli',
        'zona_layanan',
        'kode_bpjs_hfis',
        'ihs_location_id',
        'sesi_pagi',
        'sesi_sore',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('poliklinik');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['poliklinik.kode_poli', 'poliklinik.nama_poli', 'poliklinik.kode_bpjs_hfis', 'poliklinik.ihs_location_id'],
            [
                'id'           => 'poliklinik.id',
                'kode_poli'    => 'poliklinik.kode_poli',
                'nama_poli'    => 'poliklinik.nama_poli',
                'zona_layanan' => 'poliklinik.zona_layanan',
                'status_aktif' => 'poliklinik.status_aktif',
                'created_at'   => 'poliklinik.created_at',
            ],
            [
                'zona_layanan' => ['column' => 'poliklinik.zona_layanan', 'type' => 'int'],
                'status'       => ['column' => 'poliklinik.status_aktif', 'type' => 'bool'],
                'sesi_pagi'    => ['column' => 'poliklinik.sesi_pagi', 'type' => 'bool'],
                'sesi_sore'    => ['column' => 'poliklinik.sesi_sore', 'type' => 'bool'],
            ],
            'zona_layanan',
            'asc',
            'poliklinik.created_at'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['sesi_pagi', 'sesi_sore', 'status_aktif']);

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveOptions(): array
    {
        return $this->db->table('poliklinik')
            ->select('id, kode_poli, nama_poli, zona_layanan')
            ->where('status_aktif', true)
            ->orderBy('zona_layanan', 'ASC')
            ->orderBy('nama_poli', 'ASC')
            ->get()
            ->getResultArray();
    }
}
