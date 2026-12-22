<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class PasienModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'pasien';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'no_rm',
        'nik',
        'no_bpjs',
        'ihs_patient_id',
        'nama_lengkap',
        'tgl_lahir',
        'jenis_kelamin',
        'no_hp',
        'alamat',
        'status_pasien',
        'merged_to_id',
    ];

    /**
     * Daftar pasien dengan Server-Side Pagination, Sorting, & Multi-Filter.
     *
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('pasien');

        // Filter kategori NIK null (darurat/bayi) diturunkan langsung dari kolom `nik`
        // sesuai skema SKPL 13 kolom pada tabel `pasien`.
        if (array_key_exists('is_darurat_bayi', $params) && $params['is_darurat_bayi'] !== null && $params['is_darurat_bayi'] !== '') {
            $isDaruratFilter = $this->parseFilterBool($params['is_darurat_bayi']);
            if ($isDaruratFilter === true) {
                $builder->where('pasien.nik IS NULL', null, false);
            } elseif ($isDaruratFilter === false) {
                $builder->where('pasien.nik IS NOT NULL', null, false);
            }
        }

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['pasien.no_rm', 'pasien.nik', 'pasien.no_bpjs', 'pasien.nama_lengkap', 'pasien.no_hp'],
            [
                'id'            => 'pasien.id',
                'no_rm'         => 'pasien.no_rm',
                'nama_lengkap'  => 'pasien.nama_lengkap',
                'tgl_lahir'     => 'pasien.tgl_lahir',
                'status_pasien' => 'pasien.status_pasien',
                'created_at'    => 'pasien.created_at',
            ],
            [
                'status'        => ['column' => 'pasien.status_pasien', 'type' => 'string'],
                'jenis_kelamin' => ['column' => 'pasien.jenis_kelamin', 'type' => 'string'],
            ],
            'created_at',
            'desc',
            'pasien.created_at'
        );

        $result['data'] = array_map([$this, 'appendDerivedFields'], $result['data']);

        return $result;
    }

    /**
     * Pencarian instan (<500 ms) via AJAX berdasarkan No. RM, NIK, No. BPJS, atau nama.
     *
     * @return array{data: list<array<string, mixed>>, elapsed_ms: float}
     */
    public function quickSearch(string $query, int $limit = 15, bool $includeMerged = false): array
    {
        $start = microtime(true);
        $q     = trim($query);
        $limit = max(1, min(50, $limit));

        if ($q === '') {
            return ['data' => [], 'elapsed_ms' => 0.0];
        }

        $builder = $this->db->table('pasien')
            ->select('id, no_rm, nik, no_bpjs, ihs_patient_id, nama_lengkap, tgl_lahir, jenis_kelamin, no_hp, status_pasien, merged_to_id');

        if (! $includeMerged) {
            $builder->where('status_pasien !=', 'MERGED');
        }

        $builder->groupStart()
            ->like($this->resolvePrefixedColumn($builder, 'pasien.no_rm'), $q, 'both', null, true)
            ->orLike($this->resolvePrefixedColumn($builder, 'pasien.nik'), $q, 'both', null, true)
            ->orLike($this->resolvePrefixedColumn($builder, 'pasien.no_bpjs'), $q, 'both', null, true)
            ->orLike($this->resolvePrefixedColumn($builder, 'pasien.nama_lengkap'), $q, 'both', null, true)
            ->groupEnd();

        $rows = $builder
            ->orderBy('nama_lengkap', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        $rows      = array_map([$this, 'appendDerivedFields'], $rows);
        $elapsedMs = round((microtime(true) - $start) * 1000, 2);

        return [
            'data'       => $rows,
            'elapsed_ms' => $elapsedMs,
        ];
    }

    /**
     * Tambahkan field virtual kompatibilitas UI tanpa mengubah skema 13 kolom SKPL.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function appendDerivedFields(array $row): array
    {
        $row['is_darurat_bayi'] = ($row['nik'] ?? null) === null || trim((string) $row['nik']) === '';

        return $row;
    }

    /**
     * Generator No. RM berformat rapi: RM-YYYYMM-XXXX.
     */
    public function generateNextNoRm(): string
    {
        $prefix = 'RM-' . date('Ym') . '-';
        $latest = $this->db->table('pasien')
            ->select('no_rm')
            ->like($this->resolvePrefixedColumn($this->db->table('pasien'), 'pasien.no_rm'), $prefix, 'after')
            ->orderBy('no_rm', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $nextSeq = 1;
        if ($latest && isset($latest['no_rm'])) {
            $parts = explode('-', (string) $latest['no_rm']);
            $last  = (int) end($parts);
            if ($last > 0) {
                $nextSeq = $last + 1;
            }
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
