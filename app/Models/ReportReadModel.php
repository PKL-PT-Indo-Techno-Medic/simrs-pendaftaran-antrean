<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use Config\Database;

/**
 * Read-Only Query Model untuk Pilar Riwayat & Laporan (FR-06, FR-10, FR-12).
 * Hanya membaca dari REGISTRASI_ANTREAN, SEP_BPJS, ANTROL_TASK_LOGS + tabel master.
 */
class ReportReadModel
{
    use ServerSideTableTrait;

    private \CodeIgniter\Database\BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public function isRegistrasiReady(): bool
    {
        return $this->db->tableExists('registrasi_antrean');
    }

    /**
     * Daftar kunjungan harian dengan Server-Side Pagination, Sorting, & Multi-Filter.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getKunjunganList(array $params): array
    {
        if (! $this->db->tableExists('registrasi_antrean')) {
            return $this->emptyEnvelope($params, 'Tabel registrasi_antrean (Subsistem A / Dev 1) belum tersedia.');
        }

        $hasSep = $this->db->tableExists('sep_bpjs');

        $builder = $this->db->table('registrasi_antrean')
            ->select(
                'registrasi_antrean.id, registrasi_antrean.kode_booking, registrasi_antrean.no_rawat, '
                . 'kuota_harian.tgl_periksa, registrasi_antrean.nomor_antrean_poli AS nomor_antrean, registrasi_antrean.kanal_daftar, '
                . 'registrasi_antrean.status_antrean, registrasi_antrean.created_at, '
                . 'pasien.no_rm, pasien.nama_lengkap, pasien.nik, pasien.no_bpjs, '
                . 'poliklinik.id AS poliklinik_id, poliklinik.kode_poli_rs AS kode_poli, poliklinik.nama_poli, poliklinik.zona_layanan, '
                . 'dokter.id AS dokter_id, dokter.nama_dokter, '
                . 'penjamin.id AS penjamin_id, penjamin.kode_penjamin, penjamin.nama_penjamin, '
                . 'jadwal_dokter.sesi'
                . ($hasSep ? ', sep_bpjs.no_sep' : '')
            )
            ->join('pasien', 'pasien.id = registrasi_antrean.pasien_id', 'inner')
            ->join('kuota_harian', 'kuota_harian.id = registrasi_antrean.kuota_harian_id', 'inner')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('penjamin', 'penjamin.id = registrasi_antrean.penjamin_id', 'inner');

        if ($hasSep) {
            $builder->join('sep_bpjs', 'sep_bpjs.registrasi_id = registrasi_antrean.id', 'left');
        }

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['registrasi_antrean.kode_booking', 'registrasi_antrean.no_rawat', 'pasien.no_rm', 'pasien.nama_lengkap', 'poliklinik.nama_poli', 'dokter.nama_dokter'],
            [
                'id'             => 'registrasi_antrean.id',
                'tgl_periksa'    => 'kuota_harian.tgl_periksa',
                'kode_booking'   => 'registrasi_antrean.kode_booking',
                'nomor_antrean'  => 'registrasi_antrean.nomor_antrean_poli',
                'status_antrean' => 'registrasi_antrean.status_antrean',
                'created_at'     => 'registrasi_antrean.created_at',
            ],
            [
                'poli_id'      => ['column' => 'poliklinik.id', 'type' => 'int'],
                'dokter_id'    => ['column' => 'dokter.id', 'type' => 'int'],
                'penjamin_id'  => ['column' => 'penjamin.id', 'type' => 'int'],
                'zona_layanan' => ['column' => 'poliklinik.zona_layanan', 'type' => 'string'],
                'kanal'        => ['column' => 'registrasi_antrean.kanal_daftar', 'type' => 'string'],
                'status'       => ['column' => 'registrasi_antrean.status_antrean', 'type' => 'string'],
            ],
            'tgl_periksa',
            'desc',
            'kuota_harian.tgl_periksa'
        );

        // UU PDP Data Masking pada kolom sensitif untuk tampilan laporan
        foreach ($res['data'] as &$row) {
            $row['nik_masked']     = $this->maskIdentifier($row['nik'] ?? null);
            $row['no_bpjs_masked'] = $this->maskIdentifier($row['no_bpjs'] ?? null);
            unset($row['nik'], $row['no_bpjs']);
        }
        unset($row);

        $res['table_ready'] = true;

        return $res;
    }

    /**
     * Rekap kepatuhan waktu tunggu Task ID Antrol (selisih menit antar Task 1 -> 2 -> 3 -> 4).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getTaskComplianceList(array $params): array
    {
        if (! $this->db->tableExists('registrasi_antrean') || ! $this->db->tableExists('antrol_task_logs')) {
            return $this->emptyEnvelope($params, 'Tabel registrasi_antrean / antrol_task_logs (Subsistem A / Dev 1) belum tersedia.');
        }

        // Ambil halaman registrasi dahulu via ServerSideTableTrait, lalu hitung selisih task per halaman
        $builder = $this->db->table('registrasi_antrean')
            ->select('registrasi_antrean.id, registrasi_antrean.kode_booking, registrasi_antrean.no_rawat, kuota_harian.tgl_periksa, registrasi_antrean.kanal_daftar, registrasi_antrean.status_antrean, pasien.no_rm, pasien.nama_lengkap, poliklinik.nama_poli')
            ->join('pasien', 'pasien.id = registrasi_antrean.pasien_id', 'inner')
            ->join('kuota_harian', 'kuota_harian.id = registrasi_antrean.kuota_harian_id', 'inner')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['registrasi_antrean.kode_booking', 'registrasi_antrean.no_rawat', 'pasien.no_rm', 'pasien.nama_lengkap'],
            [
                'tgl_periksa'  => 'kuota_harian.tgl_periksa',
                'kode_booking' => 'registrasi_antrean.kode_booking',
                'created_at'   => 'registrasi_antrean.created_at',
            ],
            [
                'poli_id' => ['column' => 'poliklinik.id', 'type' => 'int'],
                'kanal'   => ['column' => 'registrasi_antrean.kanal_daftar', 'type' => 'string'],
                'status'  => ['column' => 'registrasi_antrean.status_antrean', 'type' => 'string'],
            ],
            'tgl_periksa',
            'desc',
            'kuota_harian.tgl_periksa'
        );

        $regIds = array_map(static fn ($r) => (int) $r['id'], $res['data']);
        $tasksByReg = [];
        if ($regIds !== []) {
            $logs = $this->db->table('antrol_task_logs')
                ->whereIn('registrasi_id', $regIds)
                ->orderBy('task_id', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($logs as $log) {
                $tasksByReg[(int) $log['registrasi_id']][(int) $log['task_id']] = (int) $log['waktu_ms'];
            }
        }

        foreach ($res['data'] as &$row) {
            $t = $tasksByReg[(int) $row['id']] ?? [];
            $row['task_1_ms']       = $t[1] ?? null;
            $row['task_2_ms']       = $t[2] ?? null;
            $row['task_3_ms']       = $t[3] ?? null;
            $row['task_4_ms']       = $t[4] ?? null;
            $row['tunggu_t1_t2_mnt'] = (isset($t[1], $t[2]) && $t[2] >= $t[1]) ? round(($t[2] - $t[1]) / 60000, 2) : null;
            $row['layan_t2_t3_mnt']  = (isset($t[2], $t[3]) && $t[3] >= $t[2]) ? round(($t[3] - $t[2]) / 60000, 2) : null;
            $row['tunggu_t3_t4_mnt'] = (isset($t[3], $t[4]) && $t[4] >= $t[3]) ? round(($t[4] - $t[3]) / 60000, 2) : null;
            $row['urutan_valid']     = $this->isMonotonicTaskSequence($t);
        }
        unset($row);

        $res['table_ready'] = true;

        return $res;
    }

    /**
     * Rekap agregasi per dimensi: poli | dokter | zona | kanal | penjamin.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getRekapByDimension(string $dimension, array $params): array
    {
        if (! $this->db->tableExists('registrasi_antrean')) {
            return ['table_ready' => false, 'dimension' => $dimension, 'data' => []];
        }

        $dimMap = [
            'poli'     => ['select' => 'poliklinik.kode_poli_rs AS kode, poliklinik.nama_poli AS label', 'group' => ['poliklinik.id', 'poliklinik.kode_poli_rs', 'poliklinik.nama_poli']],
            'dokter'   => ['select' => 'dokter.kode_dokter_rs AS kode, dokter.nama_dokter AS label', 'group' => ['dokter.id', 'dokter.kode_dokter_rs', 'dokter.nama_dokter']],
            'zona'     => ['select' => 'poliklinik.zona_layanan AS kode, poliklinik.zona_layanan AS label', 'group' => ['poliklinik.zona_layanan']],
            'kanal'    => ['select' => 'registrasi_antrean.kanal_daftar AS kode, registrasi_antrean.kanal_daftar AS label', 'group' => ['registrasi_antrean.kanal_daftar']],
            'penjamin' => ['select' => 'penjamin.kode_penjamin AS kode, penjamin.nama_penjamin AS label', 'group' => ['penjamin.id', 'penjamin.kode_penjamin', 'penjamin.nama_penjamin']],
        ];

        $cfg    = $dimMap[$dimension] ?? $dimMap['poli'];
        $regTbl = $this->db->prefixTable('registrasi_antrean');

        $builder = $this->db->table('registrasi_antrean')
            ->select(
                $cfg['select'] . ', '
                . 'COUNT(*) AS total_kunjungan, '
                . "SUM(CASE WHEN {$regTbl}.status_antrean = 'BOOKED' THEN 1 ELSE 0 END) AS total_booked, "
                . "SUM(CASE WHEN {$regTbl}.status_antrean IN ('CHECKED_IN','DIPANGGIL','SELESAI') THEN 1 ELSE 0 END) AS total_hadir, "
                . "SUM(CASE WHEN {$regTbl}.status_antrean = 'PENDING_BRIDGING' THEN 1 ELSE 0 END) AS total_pending_bridging, "
                . "SUM(CASE WHEN {$regTbl}.status_antrean = 'BATAL' THEN 1 ELSE 0 END) AS total_batal"
            )
            ->join('kuota_harian', 'kuota_harian.id = registrasi_antrean.kuota_harian_id', 'inner')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('penjamin', 'penjamin.id = registrasi_antrean.penjamin_id', 'inner');

        if (! empty($params['tgl_mulai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $params['tgl_mulai'])) {
            $builder->where('kuota_harian.tgl_periksa >=', $params['tgl_mulai']);
        }
        if (! empty($params['tgl_selesai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $params['tgl_selesai'])) {
            $builder->where('kuota_harian.tgl_periksa <=', $params['tgl_selesai']);
        }
        if (! empty($params['poli_id']) && is_numeric($params['poli_id'])) {
            $builder->where('poliklinik.id', (int) $params['poli_id']);
        }
        if (! empty($params['penjamin_id']) && is_numeric($params['penjamin_id'])) {
            $builder->where('penjamin.id', (int) $params['penjamin_id']);
        }

        $rows = $builder
            ->groupBy($cfg['group'])
            ->orderBy('total_kunjungan', 'DESC')
            ->get()
            ->getResultArray();

        if ($dimension === 'zona') {
            foreach ($rows as &$r) {
                $r['label'] = 'Zona ' . $r['label'];
            }
            unset($r);
        }

        return [
            'table_ready' => true,
            'dimension'   => $dimension,
            'data'        => $rows,
        ];
    }

    /**
     * Ambil data cetak Thermal 58/80mm berdasarkan kode_booking (read-only).
     *
     * @return array<string, mixed>|null
     */
    public function getThermalSlipData(string $kodeBooking): ?array
    {
        if (! $this->db->tableExists('registrasi_antrean')) {
            return null;
        }

        $row = $this->db->table('registrasi_antrean')
            ->select('registrasi_antrean.*, kuota_harian.tgl_periksa, registrasi_antrean.nomor_antrean_poli AS nomor_antrean, pasien.no_rm, pasien.nama_lengkap, poliklinik.nama_poli, poliklinik.zona_layanan, dokter.nama_dokter, penjamin.nama_penjamin, jadwal_dokter.sesi, jadwal_dokter.jam_mulai')
            ->join('pasien', 'pasien.id = registrasi_antrean.pasien_id', 'inner')
            ->join('kuota_harian', 'kuota_harian.id = registrasi_antrean.kuota_harian_id', 'inner')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('penjamin', 'penjamin.id = registrasi_antrean.penjamin_id', 'inner')
            ->where('registrasi_antrean.kode_booking', strtoupper(trim($kodeBooking)))
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Ambil & parse payload_response_raw JSON SEP BPJS (read-only) untuk cetak A5/A4.
     *
     * @return array<string, mixed>|null
     */
    public function getSepPrintData(string $noSep): ?array
    {
        if (! $this->db->tableExists('sep_bpjs')) {
            return null;
        }

        $row = $this->db->table('sep_bpjs')
            ->where('no_sep', strtoupper(trim($noSep)))
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $raw     = json_decode((string) ($row['payload_response_raw'] ?? '{}'), true);
        $sepNode = $raw['response']['sep'] ?? $raw['sep'] ?? $raw ?? [];

        return [
            'record'  => $row,
            'sep'     => is_array($sepNode) ? $sepNode : [],
        ];
    }

    public function maskIdentifier(?string $val): string
    {
        $s = trim((string) $val);
        if ($s === '') {
            return '-';
        }
        $len = strlen($s);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($s, 0, 6) . str_repeat('*', $len - 10) . substr($s, -4);
    }

    /**
     * @param array<int, int> $tasks
     */
    private function isMonotonicTaskSequence(array $tasks): bool
    {
        $prev = 0;
        ksort($tasks);
        foreach ($tasks as $ms) {
            if ($ms <= $prev) {
                return false;
            }
            $prev = $ms;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function emptyEnvelope(array $params, string $message): array
    {
        $perPage = max(1, min(100, (int) ($params['per_page'] ?? 20)));

        return [
            'table_ready' => false,
            'notice'      => $message,
            'data'        => [],
            'meta'        => [
                'current_page' => 1,
                'per_page'     => $perPage,
                'total_data'   => 0,
                'total_pages'  => 1,
                'has_next'     => false,
                'has_prev'     => false,
            ],
        ];
    }
}
