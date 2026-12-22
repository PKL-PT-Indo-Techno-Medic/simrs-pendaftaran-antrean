<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class AntreanLoketModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'antrean_loket';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'tgl_antrean',
        'zona_layanan',
        'jenis_antrean',
        'nomor_urut',
        'kode_tiket',
        'loket_admisi_id',
        'petugas_id',
        'status_antrean',
        'jumlah_panggil',
        'waktu_ambil',
        'waktu_ambil_ms',
        'waktu_panggil',
        'waktu_panggil_ms',
        'waktu_selesai',
        'task1_status',
        'task2_status',
        'catatan_eskalasi',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('antrean_loket')
            ->select('antrean_loket.*, loket_admisi.kode_loket, loket_admisi.nama_loket, users.username AS petugas_username, users.nama_lengkap AS petugas_nama')
            ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_admisi_id', 'left')
            ->join('users', 'users.id = antrean_loket.petugas_id', 'left');

        return $this->paginateQuery(
            $builder,
            $params,
            ['antrean_loket.kode_tiket', 'antrean_loket.catatan_eskalasi', 'loket_admisi.nama_loket'],
            [
                'id'             => 'antrean_loket.id',
                'tgl_antrean'    => 'antrean_loket.tgl_antrean',
                'zona_layanan'   => 'antrean_loket.zona_layanan',
                'jenis_antrean'  => 'antrean_loket.jenis_antrean',
                'nomor_urut'     => 'antrean_loket.nomor_urut',
                'status_antrean' => 'antrean_loket.status_antrean',
                'waktu_ambil_ms' => 'antrean_loket.waktu_ambil_ms',
            ],
            [
                'zona_layanan'    => ['column' => 'antrean_loket.zona_layanan', 'type' => 'int'],
                'jenis_antrean'   => ['column' => 'antrean_loket.jenis_antrean', 'type' => 'string'],
                'status'          => ['column' => 'antrean_loket.status_antrean', 'type' => 'string'],
                'loket_admisi_id' => ['column' => 'antrean_loket.loket_admisi_id', 'type' => 'int'],
            ],
            'waktu_ambil_ms',
            'asc',
            'antrean_loket.tgl_antrean'
        );
    }

    /**
     * Snapshot publik Display TV Lobi (tanpa mengekspos data pribadi pasien / PII).
     *
     * @return array<string, mixed>
     */
    public function getDisplaySnapshot(?int $zonaLayanan = null): array
    {
        $today = date('Y-m-d');

        $activeBuilder = $this->db->table('antrean_loket')
            ->select('antrean_loket.id, antrean_loket.kode_tiket, antrean_loket.zona_layanan, antrean_loket.jenis_antrean, antrean_loket.status_antrean, antrean_loket.jumlah_panggil, antrean_loket.waktu_panggil, antrean_loket.waktu_panggil_ms, loket_admisi.kode_loket, loket_admisi.nama_loket')
            ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_admisi_id', 'left')
            ->where('antrean_loket.tgl_antrean', $today)
            ->where('antrean_loket.status_antrean', 'DIPANGGIL');

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $activeBuilder->where('antrean_loket.zona_layanan', $zonaLayanan);
        }

        $activeCalls = $activeBuilder
            ->orderBy('antrean_loket.waktu_panggil_ms', 'DESC')
            ->limit(12)
            ->get()
            ->getResultArray();

        $waitingBuilder = $this->db->table('antrean_loket')
            ->select('zona_layanan, jenis_antrean, COUNT(*) AS total_menunggu')
            ->where('tgl_antrean', $today)
            ->where('status_antrean', 'MENUNGGU');

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $waitingBuilder->where('zona_layanan', $zonaLayanan);
        }

        $waitingSummary = $waitingBuilder
            ->groupBy(['zona_layanan', 'jenis_antrean'])
            ->orderBy('zona_layanan', 'ASC')
            ->get()
            ->getResultArray();

        $loketsBuilder = $this->db->table('loket_admisi')
            ->select('id, kode_loket, nama_loket, zona_layanan, tipe_loket, lokasi_lantai')
            ->where('status_aktif', true);

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $loketsBuilder->where('zona_layanan', $zonaLayanan);
        }

        $lokets = $loketsBuilder->orderBy('zona_layanan', 'ASC')->orderBy('kode_loket', 'ASC')->get()->getResultArray();

        $eventToken = '';
        if ($activeCalls !== []) {
            $latest     = $activeCalls[0];
            $eventToken = $latest['id'] . ':' . $latest['jumlah_panggil'] . ':' . ($latest['waktu_panggil_ms'] ?? 0);
        }

        return [
            'tgl_antrean'     => $today,
            'server_time'     => date('H:i:s'),
            'event_token'     => $eventToken,
            'active_calls'    => $activeCalls,
            'waiting_summary' => $waitingSummary,
            'lokets'          => $lokets,
        ];
    }
}
