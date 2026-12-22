<?php

namespace App\Services;

use App\Models\AntreanLoketModel;
use App\Models\LoketAdmisiModel;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service Operasional Antrean Loket Admisi (FR-01, FR-07, FR-08) sesuai skema 17 tabel SKPL.
 */
class AntreanLoketService
{
    private const PREFIX_MAP = [
        'BARU'      => 'B',
        'ESKALASI'  => 'E',
        'UMUM'      => 'U',
        'PRIORITAS' => 'P',
    ];

    public function __construct(private readonly CoreBridgeClient $bridge = new CoreBridgeClient())
    {
    }

    /**
     * Ambil tiket antrean loket sesuai zona & jenis (otomatis memicu Hook Task ID 1).
     *
     * @return array{ticket: array<string, mixed>, task_hook: array<string, mixed>}
     */
    public function ambilTiket(int $zonaLayanan, string $jenisAntrean): array
    {
        $jenis = strtoupper(trim($jenisAntrean));
        if (! in_array($zonaLayanan, [1, 2], true)) {
            throw new InvalidArgumentException('Zona layanan harus 1 atau 2.');
        }
        if (! array_key_exists($jenis, self::PREFIX_MAP)) {
            throw new InvalidArgumentException('Jenis antrean harus BARU, ESKALASI, UMUM, atau PRIORITAS.');
        }

        $zonaCode = 'ZONA_' . $zonaLayanan;
        $db       = Database::connect();

        // loket_id bersifat NOT NULL di skema SKPL: pilih loket aktif sesuai zona & tipe (atau fallback zona)
        $loket = $db->table('loket_admisi')
            ->where('zona_layanan', $zonaCode)
            ->where('tipe_loket', $jenis)
            ->where('status_buka', true)
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if (! $loket) {
            $loket = $db->table('loket_admisi')
                ->where('zona_layanan', $zonaCode)
                ->where('status_buka', true)
                ->orderBy('id', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();
        }

        if (! $loket) {
            $loket = $db->table('loket_admisi')
                ->where('status_buka', true)
                ->orderBy('id', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();
        }

        if (! $loket) {
            throw new RuntimeException('Tidak ada loket admisi yang sedang buka.', 422);
        }

        $today = date('Y-m-d');
        $now   = date('Y-m-d H:i:s');
        $nowMs = (int) round(microtime(true) * 1000);

        $db->transBegin();

        $prefixCode = sprintf('Z%d-%s', $zonaLayanan, self::PREFIX_MAP[$jenis]);
        $existing   = $db->table('antrean_loket')
            ->select('nomor_antrean_loket')
            ->where('tgl_antrean', $today)
            ->where('jenis_antrean', $jenis)
            ->like('nomor_antrean_loket', $prefixCode, 'after')
            ->orderBy('nomor_antrean_loket', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $nextNo = 1;
        if ($existing && preg_match('/(\d+)$/', (string) $existing['nomor_antrean_loket'], $m)) {
            $nextNo = ((int) $m[1]) + 1;
        }
        $nomorTiket = sprintf('%s%03d', $prefixCode, $nextNo);

        $model = new AntreanLoketModel();
        $id    = $model->insert([
            'loket_id'            => (int) $loket['id'],
            'user_admisi_id'      => null,
            'tgl_antrean'         => $today,
            'nomor_antrean_loket' => $nomorTiket,
            'jenis_antrean'       => $jenis,
            'waktu_ambil'         => $now,
            'jumlah_panggil'      => 0,
            'status_panggil'      => 'MENUNGGU',
        ], true);

        if ($db->transStatus() === false || ! $id) {
            $db->transRollback();
            throw new RuntimeException('Gagal menerbitkan tiket antrean loket.');
        }

        $db->transCommit();

        $ticket                   = $this->enrichTicket($model->find((int) $id), $loket['zona_layanan']);
        $ticket['waktu_ambil_ms'] = $nowMs;
        $taskHook                 = $this->bridge->emitAntrolTaskHook(1, $ticket);

        return [
            'ticket'    => $ticket,
            'task_hook' => $taskHook,
        ];
    }

    /**
     * Petugas Admisi memanggil tiket berikutnya (atau tiket spesifik) & memicu Hook Task ID 2.
     *
     * @return array{ticket: array<string, mixed>, task_hook: array<string, mixed>}
     */
    public function panggilTiket(int $loketAdmisiId, int $petugasId, ?int $specificTicketId = null): array
    {
        $loket = (new LoketAdmisiModel())->find($loketAdmisiId);
        if (! $loket) {
            throw new RuntimeException('Loket admisi tidak ditemukan.', 404);
        }

        $db    = Database::connect();
        $today = date('Y-m-d');
        $model = new AntreanLoketModel();

        $db->transBegin();

        if ($specificTicketId !== null) {
            $ticket = $db->table('antrean_loket')
                ->where('id', $specificTicketId)
                ->whereIn('status_panggil', ['MENUNGGU', 'LEWAT'])
                ->get()
                ->getRowArray();
        } else {
            // Prioritaskan tipe loket yang sesuai di zona yang sama, lalu fallback ke antrean zona sama
            $ticket = $db->table('antrean_loket')
                ->select('antrean_loket.*')
                ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_id', 'inner')
                ->where('antrean_loket.tgl_antrean', $today)
                ->where('loket_admisi.zona_layanan', (string) $loket['zona_layanan'])
                ->where('antrean_loket.jenis_antrean', (string) $loket['tipe_loket'])
                ->where('antrean_loket.status_panggil', 'MENUNGGU')
                ->orderBy('antrean_loket.waktu_ambil', 'ASC')
                ->orderBy('antrean_loket.id', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();

            if (! $ticket) {
                $ticket = $db->table('antrean_loket')
                    ->select('antrean_loket.*')
                    ->join('loket_admisi', 'loket_admisi.id = antrean_loket.loket_id', 'inner')
                    ->where('antrean_loket.tgl_antrean', $today)
                    ->where('loket_admisi.zona_layanan', (string) $loket['zona_layanan'])
                    ->where('antrean_loket.status_panggil', 'MENUNGGU')
                    ->orderBy('antrean_loket.waktu_ambil', 'ASC')
                    ->orderBy('antrean_loket.id', 'ASC')
                    ->limit(1)
                    ->get()
                    ->getRowArray();
            }
        }

        if (! $ticket) {
            $db->transRollback();
            throw new RuntimeException('Tidak ada antrean MENUNGGU pada zona/loket ini.', 404);
        }

        $now        = date('Y-m-d H:i:s');
        $ambilMs    = strtotime((string) $ticket['waktu_ambil']) ? (strtotime((string) $ticket['waktu_ambil']) * 1000) : 0;
        $panggilMs  = max((int) round(microtime(true) * 1000), $ambilMs + 1);

        $model->update((int) $ticket['id'], [
            'loket_id'       => $loketAdmisiId,
            'user_admisi_id' => $petugasId,
            'status_panggil' => 'DIPANGGIL',
            'jumlah_panggil' => ((int) $ticket['jumlah_panggil']) + 1,
            'waktu_panggil'  => $now,
        ]);

        if ($db->transStatus() === false) {
            $db->transRollback();
            throw new RuntimeException('Gagal memanggil tiket antrean.');
        }

        $db->transCommit();

        $updated                     = $this->enrichTicket($model->find((int) $ticket['id']), $loket['zona_layanan']);
        $updated['waktu_ambil_ms']   = $ambilMs;
        $updated['waktu_panggil_ms'] = $panggilMs;
        $taskHook                    = $this->bridge->emitAntrolTaskHook(2, $updated);

        return [
            'ticket'    => $updated,
            'task_hook' => $taskHook,
        ];
    }

    /**
     * Panggil Ulang tiket yang sedang DIPANGGIL (inkremen jumlah_panggil).
     *
     * @return array<string, mixed>
     */
    public function panggilUlang(int $ticketId, int $loketAdmisiId, int $petugasId): array
    {
        $model  = new AntreanLoketModel();
        $ticket = $model->find($ticketId);
        if (! $ticket) {
            throw new RuntimeException('Tiket antrean tidak ditemukan.', 404);
        }

        if (! in_array($ticket['status_panggil'], ['DIPANGGIL', 'LEWAT'], true)) {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL atau LEWAT yang dapat dipanggil ulang.');
        }

        $loket = (new LoketAdmisiModel())->find($loketAdmisiId);

        $model->update($ticketId, [
            'loket_id'       => $loketAdmisiId,
            'user_admisi_id' => $petugasId,
            'status_panggil' => 'DIPANGGIL',
            'jumlah_panggil' => ((int) $ticket['jumlah_panggil']) + 1,
            'waktu_panggil'  => date('Y-m-d H:i:s'),
        ]);

        return $this->enrichTicket($model->find($ticketId), $loket['zona_layanan'] ?? 'ZONA_1');
    }

    /**
     * Lewati tiket (status DIPANGGIL -> LEWAT).
     *
     * @return array<string, mixed>
     */
    public function lewatiTiket(int $ticketId, int $petugasId): array
    {
        $model  = new AntreanLoketModel();
        $ticket = $model->find($ticketId);
        if (! $ticket) {
            throw new RuntimeException('Tiket antrean tidak ditemukan.', 404);
        }

        if ($ticket['status_panggil'] !== 'DIPANGGIL') {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL yang dapat dilewati.');
        }

        $model->update($ticketId, [
            'user_admisi_id' => $petugasId,
            'status_panggil' => 'LEWAT',
        ]);

        return $this->enrichTicket($model->find($ticketId));
    }

    /**
     * Selesaikan layanan tiket di loket admisi (status DIPANGGIL -> SELESAI).
     *
     * @return array<string, mixed>
     */
    public function selesaikanTiket(int $ticketId, int $petugasId): array
    {
        $model  = new AntreanLoketModel();
        $ticket = $model->find($ticketId);
        if (! $ticket) {
            throw new RuntimeException('Tiket antrean tidak ditemukan.', 404);
        }

        if ($ticket['status_panggil'] !== 'DIPANGGIL') {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL yang dapat diselesaikan.');
        }

        $model->update($ticketId, [
            'user_admisi_id' => $petugasId,
            'status_panggil' => 'SELESAI',
            'waktu_selesai'  => date('Y-m-d H:i:s'),
        ]);

        return $this->enrichTicket($model->find($ticketId));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function enrichTicket(array $row, ?string $zonaLayanan = null): array
    {
        if ($zonaLayanan === null && ! empty($row['loket_id'])) {
            $loket       = (new LoketAdmisiModel())->find((int) $row['loket_id']);
            $zonaLayanan = $loket['zona_layanan'] ?? null;
        }

        $row['kode_tiket']     = $row['nomor_antrean_loket'];
        $row['status_antrean'] = $row['status_panggil'];
        $row['zona_layanan']   = $zonaLayanan ?? 'ZONA_1';
        $row['task1_status']   = 'QUEUED_FOR_CORE';
        $row['task2_status']   = $row['status_panggil'] === 'MENUNGGU' ? 'PENDING' : 'QUEUED_FOR_CORE';

        return $row;
    }
}
