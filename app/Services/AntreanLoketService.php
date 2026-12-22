<?php

namespace App\Services;

use App\Models\AntreanLoketModel;
use App\Models\LoketAdmisiModel;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service Operasional Antrean Loket Admisi (FR-01, FR-07, FR-08).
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
    public function ambilTiket(int $zonaLayanan, string $jenisAntrean, ?string $catatanEskalasi = null): array
    {
        $jenis = strtoupper(trim($jenisAntrean));
        if (! in_array($zonaLayanan, [1, 2], true)) {
            throw new InvalidArgumentException('Zona layanan harus 1 atau 2.');
        }
        if (! array_key_exists($jenis, self::PREFIX_MAP)) {
            throw new InvalidArgumentException('Jenis antrean harus BARU, ESKALASI, UMUM, atau PRIORITAS.');
        }

        $db    = Database::connect();
        $today = date('Y-m-d');
        $now   = date('Y-m-d H:i:s');
        $nowMs = (int) round(microtime(true) * 1000);

        $db->transBegin();

        $lastRow = $db->table('antrean_loket')
            ->selectMax('nomor_urut')
            ->where('tgl_antrean', $today)
            ->where('zona_layanan', $zonaLayanan)
            ->where('jenis_antrean', $jenis)
            ->get()
            ->getRowArray();

        $nextNo     = ((int) ($lastRow['nomor_urut'] ?? 0)) + 1;
        $kodeTiket  = sprintf('Z%d-%s%03d', $zonaLayanan, self::PREFIX_MAP[$jenis], $nextNo);

        $model = new AntreanLoketModel();
        $id    = $model->insert([
            'tgl_antrean'      => $today,
            'zona_layanan'     => $zonaLayanan,
            'jenis_antrean'    => $jenis,
            'nomor_urut'       => $nextNo,
            'kode_tiket'       => $kodeTiket,
            'status_antrean'   => 'MENUNGGU',
            'jumlah_panggil'   => 0,
            'waktu_ambil'      => $now,
            'waktu_ambil_ms'   => $nowMs,
            'task1_status'     => 'QUEUED_FOR_CORE',
            'task2_status'     => 'PENDING',
            'catatan_eskalasi' => $catatanEskalasi ? trim($catatanEskalasi) : null,
        ], true);

        if ($db->transStatus() === false || ! $id) {
            $db->transRollback();
            throw new RuntimeException('Gagal menerbitkan tiket antrean loket.');
        }

        $db->transCommit();

        $ticket   = $model->find((int) $id);
        $taskHook = $this->bridge->emitAntrolTaskHook(1, $ticket);
        $model->update((int) $id, ['task1_status' => $taskHook['status']]);

        return [
            'ticket'    => $model->find((int) $id),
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
                ->whereIn('status_antrean', ['MENUNGGU', 'LEWAT'])
                ->get()
                ->getRowArray();
        } else {
            // Prioritaskan tipe loket yang sesuai di zona yang sama, lalu fallback ke antrean zona sama
            $ticket = $db->table('antrean_loket')
                ->where('tgl_antrean', $today)
                ->where('zona_layanan', (int) $loket['zona_layanan'])
                ->where('jenis_antrean', (string) $loket['tipe_loket'])
                ->where('status_antrean', 'MENUNGGU')
                ->orderBy('waktu_ambil_ms', 'ASC')
                ->limit(1)
                ->get()
                ->getRowArray();

            if (! $ticket) {
                $ticket = $db->table('antrean_loket')
                    ->where('tgl_antrean', $today)
                    ->where('zona_layanan', (int) $loket['zona_layanan'])
                    ->where('status_antrean', 'MENUNGGU')
                    ->orderBy('waktu_ambil_ms', 'ASC')
                    ->limit(1)
                    ->get()
                    ->getRowArray();
            }
        }

        if (! $ticket) {
            $db->transRollback();
            throw new RuntimeException('Tidak ada antrean MENUNGGU pada zona/loket ini.', 404);
        }

        $now       = date('Y-m-d H:i:s');
        $panggilMs = max((int) round(microtime(true) * 1000), ((int) $ticket['waktu_ambil_ms']) + 1);

        $model->update((int) $ticket['id'], [
            'loket_admisi_id'  => $loketAdmisiId,
            'petugas_id'       => $petugasId,
            'status_antrean'   => 'DIPANGGIL',
            'jumlah_panggil'   => ((int) $ticket['jumlah_panggil']) + 1,
            'waktu_panggil'    => $now,
            'waktu_panggil_ms' => $panggilMs,
        ]);

        if ($db->transStatus() === false) {
            $db->transRollback();
            throw new RuntimeException('Gagal memanggil tiket antrean.');
        }

        $db->transCommit();

        $updated  = $model->find((int) $ticket['id']);
        $taskHook = $this->bridge->emitAntrolTaskHook(2, $updated);
        $model->update((int) $ticket['id'], ['task2_status' => $taskHook['status']]);

        return [
            'ticket'    => $model->find((int) $ticket['id']),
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

        if (! in_array($ticket['status_antrean'], ['DIPANGGIL', 'LEWAT'], true)) {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL atau LEWAT yang dapat dipanggil ulang.');
        }

        $panggilMs = max((int) round(microtime(true) * 1000), ((int) ($ticket['waktu_panggil_ms'] ?? 0)) + 1);

        $model->update($ticketId, [
            'loket_admisi_id'  => $loketAdmisiId,
            'petugas_id'       => $petugasId,
            'status_antrean'   => 'DIPANGGIL',
            'jumlah_panggil'   => ((int) $ticket['jumlah_panggil']) + 1,
            'waktu_panggil'    => date('Y-m-d H:i:s'),
            'waktu_panggil_ms' => $panggilMs,
        ]);

        return $model->find($ticketId);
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

        if ($ticket['status_antrean'] !== 'DIPANGGIL') {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL yang dapat dilewati.');
        }

        $model->update($ticketId, [
            'petugas_id'     => $petugasId,
            'status_antrean' => 'LEWAT',
        ]);

        return $model->find($ticketId);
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

        if ($ticket['status_antrean'] !== 'DIPANGGIL') {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL yang dapat diselesaikan.');
        }

        $model->update($ticketId, [
            'petugas_id'     => $petugasId,
            'status_antrean' => 'SELESAI',
            'waktu_selesai'  => date('Y-m-d H:i:s'),
        ]);

        return $model->find($ticketId);
    }
}
