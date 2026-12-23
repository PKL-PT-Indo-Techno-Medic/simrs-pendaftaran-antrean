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
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'loket_id',
        'user_admisi_id',
        'tgl_antrean',
        'nomor_antrean_loket',
        'jenis_antrean',
        'waktu_ambil',
        'waktu_panggil',
        'waktu_selesai',
        'jumlah_panggil',
        'status_panggil',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('antrean_loket')
            ->select("antrean_loket.*, antrean_loket.nomor_antrean_loket AS kode_tiket, antrean_loket.status_panggil AS status_antrean, TO_CHAR(antrean_loket.waktu_ambil, 'HH24:MI:SS') AS t1_jam, COALESCE(TO_CHAR(antrean_loket.waktu_panggil, 'HH24:MI:SS'), '-') AS t2_jam, loket_admisi.zona_layanan, loket_admisi.kode_loket, loket_admisi.nama_loket, users.username AS petugas_username, users.nama_lengkap AS petugas_nama", false)
            ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_id', 'left')
            ->join('users', 'users.id = antrean_loket.user_admisi_id', 'left');

        return $this->paginateQuery(
            $builder,
            $params,
            ['antrean_loket.nomor_antrean_loket', 'loket_admisi.nama_loket'],
            [
                'id'                  => 'antrean_loket.id',
                'tgl_antrean'         => 'antrean_loket.tgl_antrean',
                'zona_layanan'        => 'loket_admisi.zona_layanan',
                'jenis_antrean'       => 'antrean_loket.jenis_antrean',
                'nomor_antrean_loket' => 'antrean_loket.nomor_antrean_loket',
                'status_panggil'      => 'antrean_loket.status_panggil',
                'status_antrean'      => 'antrean_loket.status_panggil',
                'waktu_ambil'         => 'antrean_loket.waktu_ambil',
                'waktu_ambil_ms'      => 'antrean_loket.waktu_ambil',
            ],
            [
                'zona_layanan'    => ['column' => 'loket_admisi.zona_layanan', 'type' => 'string'],
                'jenis_antrean'   => ['column' => 'antrean_loket.jenis_antrean', 'type' => 'string'],
                'status'          => ['column' => 'antrean_loket.status_panggil', 'type' => 'string'],
                'loket_id'        => ['column' => 'antrean_loket.loket_id', 'type' => 'int'],
                'loket_admisi_id' => ['column' => 'antrean_loket.loket_id', 'type' => 'int'],
            ],
            'waktu_ambil',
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
            ->select('antrean_loket.id, antrean_loket.nomor_antrean_loket AS kode_tiket, loket_admisi.zona_layanan, antrean_loket.jenis_antrean, antrean_loket.status_panggil AS status_antrean, antrean_loket.jumlah_panggil, antrean_loket.waktu_panggil, loket_admisi.kode_loket, loket_admisi.nama_loket')
            ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_id', 'left')
            ->where('antrean_loket.tgl_antrean', $today)
            ->where('antrean_loket.status_panggil', 'DIPANGGIL');

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $activeBuilder->where('loket_admisi.zona_layanan', 'ZONA_' . $zonaLayanan);
        }

        $activeCalls = $activeBuilder
            ->orderBy('antrean_loket.waktu_panggil', 'DESC')
            ->limit(12)
            ->get()
            ->getResultArray();

        $waitingBuilder = $this->db->table('antrean_loket')
            ->select('loket_admisi.zona_layanan, antrean_loket.jenis_antrean, COUNT(*) AS total_menunggu')
            ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_id', 'left')
            ->where('antrean_loket.tgl_antrean', $today)
            ->where('antrean_loket.status_panggil', 'MENUNGGU');

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $waitingBuilder->where('loket_admisi.zona_layanan', 'ZONA_' . $zonaLayanan);
        }

        $waitingSummary = $waitingBuilder
            ->groupBy(['loket_admisi.zona_layanan', 'antrean_loket.jenis_antrean'])
            ->orderBy('loket_admisi.zona_layanan', 'ASC')
            ->get()
            ->getResultArray();

        $loketsBuilder = $this->db->table('loket_admisi')
            ->select('id, kode_loket, nama_loket, zona_layanan, tipe_loket, status_buka')
            ->where('status_buka', true);

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $loketsBuilder->where('zona_layanan', 'ZONA_' . $zonaLayanan);
        }

        $lokets = $loketsBuilder->orderBy('zona_layanan', 'ASC')->orderBy('kode_loket', 'ASC')->get()->getResultArray();

        $eventToken = '';
        if ($activeCalls !== []) {
            $latest     = $activeCalls[0];
            $eventToken = $latest['id'] . ':' . $latest['jumlah_panggil'] . ':' . ($latest['waktu_panggil'] ?? '');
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
