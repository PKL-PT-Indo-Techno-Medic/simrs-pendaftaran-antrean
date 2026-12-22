<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class KuotaHarianModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'kuota_harian';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'jadwal_dokter_id',
        'tgl_periksa',
        'kuota_maks_jkn',
        'kuota_terpakai_jkn',
        'kuota_maks_non_jkn',
        'kuota_terpakai_non_jkn',
        'nomor_urut_terakhir',
        'status_kuota',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('kuota_harian')
            ->select('kuota_harian.*, kuota_harian.kuota_maks_jkn AS kuota_jkn_maks, kuota_harian.kuota_terpakai_jkn AS kuota_jkn_terpakai, kuota_harian.kuota_maks_non_jkn AS kuota_non_jkn_maks, kuota_harian.kuota_terpakai_non_jkn AS kuota_non_jkn_terpakai, kuota_harian.status_kuota AS status_slot, jadwal_dokter.hari_ke AS hari_minggu, jadwal_dokter.sesi, jadwal_dokter.jam_mulai, jadwal_dokter.jam_selesai, jadwal_dokter.batas_tutup_menit, dokter.kode_dokter_rs AS kode_dokter, dokter.nama_dokter, poliklinik.kode_poli_rs AS kode_poli, poliklinik.nama_poli, poliklinik.zona_layanan')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['dokter.nama_dokter', 'poliklinik.nama_poli', 'poliklinik.kode_poli_rs'],
            [
                'id'           => 'kuota_harian.id',
                'tgl_periksa'  => 'kuota_harian.tgl_periksa',
                'sesi'         => 'jadwal_dokter.sesi',
                'nama_poli'    => 'poliklinik.nama_poli',
                'nama_dokter'  => 'dokter.nama_dokter',
                'status_kuota' => 'kuota_harian.status_kuota',
                'status_slot'  => 'kuota_harian.status_kuota',
            ],
            [
                'poli_id'          => ['column' => 'jadwal_dokter.poliklinik_id', 'type' => 'int'],
                'dokter_id'        => ['column' => 'jadwal_dokter.dokter_id', 'type' => 'int'],
                'jadwal_dokter_id' => ['column' => 'kuota_harian.jadwal_dokter_id', 'type' => 'int'],
                'sesi'             => ['column' => 'jadwal_dokter.sesi', 'type' => 'string'],
                'status'           => ['column' => 'kuota_harian.status_kuota', 'type' => 'string'],
            ],
            'tgl_periksa',
            'asc',
            'kuota_harian.tgl_periksa'
        );

        foreach ($result['data'] as &$row) {
            $row['sisa_jkn']     = max(0, (int) ($row['kuota_maks_jkn'] ?? 0) - (int) ($row['kuota_terpakai_jkn'] ?? 0));
            $row['sisa_non_jkn'] = max(0, (int) ($row['kuota_maks_non_jkn'] ?? 0) - (int) ($row['kuota_terpakai_non_jkn'] ?? 0));
        }
        unset($row);

        return $result;
    }
}
