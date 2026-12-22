<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class JadwalDokterModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'jadwal_dokter';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'dokter_id',
        'poliklinik_id',
        'hari_ke',
        'sesi',
        'jam_mulai',
        'jam_selesai',
        'kuota_default_jkn',
        'kuota_default_non_jkn',
        'batas_tutup_menit',
        'status_aktif',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('jadwal_dokter')
            ->select('jadwal_dokter.*, jadwal_dokter.hari_ke AS hari_minggu, jadwal_dokter.kuota_default_jkn AS kuota_jkn, jadwal_dokter.kuota_default_non_jkn AS kuota_non_jkn, dokter.kode_dokter_rs AS kode_dokter, dokter.nama_dokter, poliklinik.kode_poli_rs AS kode_poli, poliklinik.nama_poli, poliklinik.zona_layanan')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['dokter.nama_dokter', 'dokter.kode_dokter_rs', 'poliklinik.nama_poli', 'poliklinik.kode_poli_rs'],
            [
                'id'           => 'jadwal_dokter.id',
                'hari_ke'      => 'jadwal_dokter.hari_ke',
                'hari_minggu'  => 'jadwal_dokter.hari_ke',
                'sesi'         => 'jadwal_dokter.sesi',
                'jam_mulai'    => 'jadwal_dokter.jam_mulai',
                'nama_dokter'  => 'dokter.nama_dokter',
                'nama_poli'    => 'poliklinik.nama_poli',
                'status_aktif' => 'jadwal_dokter.status_aktif',
            ],
            [
                'poli_id'     => ['column' => 'jadwal_dokter.poliklinik_id', 'type' => 'int'],
                'dokter_id'   => ['column' => 'jadwal_dokter.dokter_id', 'type' => 'int'],
                'hari_ke'     => ['column' => 'jadwal_dokter.hari_ke', 'type' => 'int'],
                'hari_minggu' => ['column' => 'jadwal_dokter.hari_ke', 'type' => 'int'],
                'sesi'        => ['column' => 'jadwal_dokter.sesi', 'type' => 'string'],
                'status'      => ['column' => 'jadwal_dokter.status_aktif', 'type' => 'bool'],
            ],
            'hari_ke',
            'asc'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['status_aktif']);

        return $result;
    }

    /**
     * Validasi anti-bentrok jam praktik dokter pada hari yang sama.
     * Menolak jadwal aktif yang rentang jam-nya tumpang tindih (baik di poli sama maupun berbeda).
     */
    public function findScheduleConflict(
        int $dokterId,
        int $hariKe,
        string $jamMulai,
        string $jamSelesai,
        ?int $excludeId = null
    ): ?array {
        $builder = $this->db->table('jadwal_dokter')
            ->select('jadwal_dokter.*, poliklinik.nama_poli')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->where('jadwal_dokter.dokter_id', $dokterId)
            ->where('jadwal_dokter.hari_ke', $hariKe)
            ->where('jadwal_dokter.status_aktif', true)
            ->where('jadwal_dokter.jam_mulai <', $jamSelesai)
            ->where('jadwal_dokter.jam_selesai >', $jamMulai);

        if ($excludeId !== null) {
            $builder->where('jadwal_dokter.id !=', $excludeId);
        }

        return $builder->get()->getRowArray() ?: null;
    }
}
