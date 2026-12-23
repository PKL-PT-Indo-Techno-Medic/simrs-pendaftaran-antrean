<?php

namespace App\Services;

use App\Models\AntreanLoketModel;
use App\Models\LoketAdmisiModel;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Service Operasional Antrean Loket Admisi (FR-01, FR-07, FR-08).
 * Disesuaikan dengan skema resmi SKPL (loket_admisi 6 kolom & antrean_loket 11 kolom).
 */
class AntreanLoketService
{
    /** @var array<string, array{jenis: string, tipe_loket: string, prefix: string}> */
    private const JENIS_MAP = [
        'BARU'          => ['jenis' => 'BARU',      'tipe_loket' => 'PASIEN_BARU',   'prefix' => 'B'],
        'PASIEN_BARU'   => ['jenis' => 'BARU',      'tipe_loket' => 'PASIEN_BARU',   'prefix' => 'B'],
        'ESKALASI'      => ['jenis' => 'ESKALASI',  'tipe_loket' => 'ESKALASI_BPJS', 'prefix' => 'E'],
        'ESKALASI_BPJS' => ['jenis' => 'ESKALASI',  'tipe_loket' => 'ESKALASI_BPJS', 'prefix' => 'E'],
        'UMUM'          => ['jenis' => 'UMUM',      'tipe_loket' => 'UMUM',          'prefix' => 'U'],
        'PRIORITAS'     => ['jenis' => 'PRIORITAS' , 'tipe_loket' => 'PRIORITAS',     'prefix' => 'P'],
    ];

    /** @var array<string, string> */
    private const TIPE_TO_JENIS = [
        'PASIEN_BARU'   => 'BARU',
        'ESKALASI_BPJS' => 'ESKALASI',
        'UMUM'          => 'UMUM',
        'PRIORITAS'     => 'PRIORITAS',
    ];

    public function __construct(private readonly CoreBridgeClient $bridge = new CoreBridgeClient())
    {
    }

    /**
     * Ambil tiket antrean loket sesuai zona & jenis (otomatis memicu Hook Task ID 1).
     * Mengunci baris tunggal loket_admisi (FOR UPDATE non-agregat, 100% aman di PostgreSQL).
     *
     * @return array{ticket: array<string, mixed>, task_hook: array<string, mixed>}
     */
    public function ambilTiket(int|string $zonaLayanan, string $jenisAntrean, ?string $catatanEskalasi = null): array
    {
        $zona     = $this->normalizeZona($zonaLayanan);
        $zonaNo   = ($zona === 'ZONA_2') ? 2 : 1;
        $rawJenis = strtoupper(trim($jenisAntrean));

        if (! isset(self::JENIS_MAP[$rawJenis])) {
            throw new InvalidArgumentException('Jenis antrean tidak valid. Gunakan: BARU, ESKALASI, UMUM, atau PRIORITAS.');
        }

        $jenis     = self::JENIS_MAP[$rawJenis]['jenis'];
        $tipeLoket = self::JENIS_MAP[$rawJenis]['tipe_loket'];
        $prefix    = self::JENIS_MAP[$rawJenis]['prefix'];

        $db      = Database::connect();
        $tz      = new DateTimeZone('Asia/Jakarta');
        $now     = new DateTimeImmutable('now', $tz);
        $today   = $now->format('Y-m-d');
        $nowSql  = $now->format('Y-m-d H:i:s');
        $task1Ms = (int) round(microtime(true) * 1000);

        $db->transBegin();
        $txActive = true;

        try {
            // 1. Cari & kunci 1 baris loket_admisi yang buka (non-agregat -> sah di PostgreSQL FOR UPDATE).
            //    Prioritas: (1) cocok zona + tipe_loket, (2) cocok zona saja, (3) loket buka pertama.
            $loketQuery = $db->query(
                "SELECT id, kode_loket, nama_loket, zona_layanan, tipe_loket
                 FROM loket_admisi
                 WHERE status_buka = TRUE
                 ORDER BY
                   CASE WHEN zona_layanan = ? AND tipe_loket = ? THEN 0
                        WHEN zona_layanan = ? THEN 1
                        ELSE 2 END,
                   id ASC
                 LIMIT 1
                 FOR UPDATE",
                [$zona, $tipeLoket, $zona]
            );

            if ($loketQuery === false) {
                throw new RuntimeException('Gagal membaca tabel loket_admisi: ' . ($db->error()['message'] ?? 'unknown DB error'));
            }

            $loket = $loketQuery->getRowArray();
            if (! $loket) {
                $db->transRollback();
                $txActive = false;
                throw new RuntimeException('Tidak ada loket admisi yang sedang buka. Hubungi Admin SIMRS.', 422);
            }

            // 2. Hitung nomor urut hari ini pada loket terkunci (tanpa FOR UPDATE).
            $countQuery = $db->query(
                'SELECT COUNT(*) AS total
                 FROM antrean_loket
                 WHERE loket_id = ? AND tgl_antrean = ?',
                [(int) $loket['id'], $today]
            );

            if ($countQuery === false) {
                throw new RuntimeException('Gagal menghitung antrean loket: ' . ($db->error()['message'] ?? 'unknown DB error'));
            }

            $nextUrut   = ((int) ($countQuery->getRowArray()['total'] ?? 0)) + 1;
            $nomorTiket = sprintf('Z%d%s-%03d', $zonaNo, $prefix, $nextUrut);

            // 3. Insert sesuai 11 kolom resmi antrean_loket SKPL (tanpa created_at/updated_at).
            $insertQuery = $db->query(
                "INSERT INTO antrean_loket (
                    loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket,
                    jenis_antrean, waktu_ambil, waktu_panggil, waktu_selesai,
                    jumlah_panggil, status_panggil
                 ) VALUES (?, NULL, ?, ?, ?, ?, NULL, NULL, 0, 'MENUNGGU')
                 RETURNING id, loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket,
                           jenis_antrean, waktu_ambil, waktu_panggil, waktu_selesai,
                           jumlah_panggil, status_panggil",
                [(int) $loket['id'], $today, $nomorTiket, $jenis, $nowSql]
            );

            if ($insertQuery === false) {
                throw new RuntimeException('Gagal menyimpan tiket antrean: ' . ($db->error()['message'] ?? 'unknown DB error'));
            }

            $row = $insertQuery->getRowArray();
            if (! $row || $db->transStatus() === false) {
                $db->transRollback();
                $txActive = false;
                throw new RuntimeException('Transaksi pengambilan tiket gagal disimpan.');
            }

            $db->transCommit();
            $txActive = false;
        } catch (Throwable $e) {
            if ($txActive) {
                $db->transRollback();
            }
            throw $e;
        }

        // Hook Task ID 1 memakai waktu_ambil sebagai sumber resmi (tanpa insert ke antrol_task_logs sebelum registrasi_id ada).
        $ticket                 = $this->enrichTicket($row, $loket, $zona, $task1Ms, null, 'QUEUED_FOR_CORE', 'PENDING');
        $taskHook               = $this->bridge->emitAntrolTaskHook(1, $ticket);
        $ticket['task1_status'] = $taskHook['status'];

        return [
            'ticket'    => $ticket,
            'task_hook' => $taskHook,
        ];
    }

    /**
     * Petugas Admisi memanggil tiket berikutnya (atau tiket spesifik) & memicu Hook Task ID 2.
     * Mendukung Priority Queue (PRIORITAS -> ESKALASI -> BARU/UMUM) + PostgreSQL FOR UPDATE SKIP LOCKED.
     *
     * @return array{ticket: array<string, mixed>, task_hook: array<string, mixed>}
     */
    public function panggilTiket(int $loketAdmisiId, int $petugasId, ?int $specificTicketId = null, bool $hanyaPrioritas = false): array
    {
        $loket = (new LoketAdmisiModel())->find($loketAdmisiId);
        if (! $loket) {
            throw new RuntimeException('Loket admisi tidak ditemukan.', 404);
        }

        $db           = Database::connect();
        $tz           = new DateTimeZone('Asia/Jakarta');
        $now          = new DateTimeImmutable('now', $tz);
        $today        = $now->format('Y-m-d');
        $nowSql       = $now->format('Y-m-d H:i:s');
        $targetJenis  = self::TIPE_TO_JENIS[(string) ($loket['tipe_loket'] ?? '')] ?? null;
        $zonaLoket    = (string) ($loket['zona_layanan'] ?? '');
        $petugasParam = $petugasId > 0 ? $petugasId : null;

        $db->transBegin();
        $txActive = true;

        try {
            if ($specificTicketId !== null) {
                $ticketQuery = $db->query(
                    "SELECT a.*
                     FROM antrean_loket a
                     WHERE a.id = ? AND a.status_panggil IN ('MENUNGGU', 'LEWAT')
                     LIMIT 1
                     FOR UPDATE OF a SKIP LOCKED",
                    [$specificTicketId]
                );
            } else {
                $prioritasCond = $hanyaPrioritas ? "AND a.jenis_antrean = 'PRIORITAS'" : '';
                // Priority Queue (PRIORITAS=0 -> ESKALASI=1 -> BARU/UMUM=2) lalu zona/loket + SKIP LOCKED anti-bentrok.
                $ticketQuery = $db->query(
                    "SELECT a.*
                     FROM antrean_loket a
                     LEFT JOIN loket_admisi l ON l.id = a.loket_id
                     WHERE a.tgl_antrean = ? AND a.status_panggil = 'MENUNGGU' {$prioritasCond}
                     ORDER BY
                       CASE a.jenis_antrean
                            WHEN 'PRIORITAS' THEN 0
                            WHEN 'ESKALASI'  THEN 1
                            ELSE 2 END ASC,
                       CASE WHEN l.zona_layanan = ? AND a.jenis_antrean = ? THEN 0
                            WHEN l.zona_layanan = ? THEN 1
                            WHEN a.loket_id = ? THEN 2
                            ELSE 3 END ASC,
                       a.waktu_ambil ASC,
                       a.id ASC
                     LIMIT 1
                     FOR UPDATE OF a SKIP LOCKED",
                    [$today, $zonaLoket, $targetJenis ?? '', $zonaLoket, $loketAdmisiId]
                );
            }

            if ($ticketQuery === false) {
                throw new RuntimeException('Gagal mencari tiket antrean: ' . ($db->error()['message'] ?? 'unknown DB error'));
            }

            $ticketRow = $ticketQuery->getRowArray();
            if (! $ticketRow) {
                $db->transRollback();
                $txActive = false;
                throw new RuntimeException(
                    $hanyaPrioritas
                        ? 'Tidak ada antrean PRIORITAS yang sedang menunggu.'
                        : 'Tidak ada antrean MENUNGGU pada zona/loket ini (atau sedang dipanggil loket lain).',
                    404
                );
            }

            $updateQuery = $db->query(
                "UPDATE antrean_loket
                 SET loket_id = ?,
                     user_admisi_id = ?,
                     status_panggil = 'DIPANGGIL',
                     jumlah_panggil = jumlah_panggil + 1,
                     waktu_panggil = COALESCE(waktu_panggil, ?)
                 WHERE id = ?
                 RETURNING id, loket_id, user_admisi_id, tgl_antrean, nomor_antrean_loket,
                           jenis_antrean, waktu_ambil, waktu_panggil, waktu_selesai,
                           jumlah_panggil, status_panggil",
                [$loketAdmisiId, $petugasParam, $nowSql, (int) $ticketRow['id']]
            );

            if ($updateQuery === false) {
                throw new RuntimeException('Gagal memperbarui status panggilan tiket: ' . ($db->error()['message'] ?? 'unknown DB error'));
            }

            $updatedRow = $updateQuery->getRowArray();
            if (! $updatedRow || $db->transStatus() === false) {
                $db->transRollback();
                $txActive = false;
                throw new RuntimeException('Gagal memanggil tiket antrean.');
            }

            $db->transCommit();
            $txActive = false;
        } catch (Throwable $e) {
            if ($txActive) {
                $db->transRollback();
            }
            throw $e;
        }

        $ambilMs                = $this->toEpochMs((string) $updatedRow['waktu_ambil'], $tz);
        $panggilMs              = max((int) round(microtime(true) * 1000), $ambilMs + 1);
        $ticket                 = $this->enrichTicket($updatedRow, $loket, (string) ($loket['zona_layanan'] ?? 'ZONA_1'), $ambilMs, $panggilMs, 'QUEUED_FOR_CORE', 'QUEUED_FOR_CORE');
        $taskHook               = $this->bridge->emitAntrolTaskHook(2, $ticket);
        $ticket['task2_status'] = $taskHook['status'];

        return [
            'ticket'    => $ticket,
            'task_hook' => $taskHook,
        ];
    }

    /**
     * Panggil Ulang tiket yang sedang DIPANGGIL atau LEWAT (inkremen jumlah_panggil).
     *
     * @return array<string, mixed>
     */
    public function panggilUlang(int $ticketId, int $loketAdmisiId, int $petugasId): array
    {
        $model = new AntreanLoketModel();
        $loket = (new LoketAdmisiModel())->find($loketAdmisiId);
        if (! $loket) {
            throw new RuntimeException('Loket admisi tidak ditemukan.', 404);
        }

        $ticket = $model->find($ticketId);
        if (! $ticket) {
            throw new RuntimeException('Tiket antrean tidak ditemukan.', 404);
        }

        if (! in_array($ticket['status_panggil'], ['DIPANGGIL', 'LEWAT'], true)) {
            throw new InvalidArgumentException('Hanya tiket berstatus DIPANGGIL atau LEWAT yang dapat dipanggil ulang.');
        }

        $tz     = new DateTimeZone('Asia/Jakarta');
        $nowSql = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');

        $model->update($ticketId, [
            'loket_id'       => $loketAdmisiId,
            'user_admisi_id' => $petugasId > 0 ? $petugasId : null,
            'status_panggil' => 'DIPANGGIL',
            'jumlah_panggil' => ((int) $ticket['jumlah_panggil']) + 1,
            'waktu_panggil'  => $nowSql,
        ]);

        $updated   = $model->find($ticketId);
        $ambilMs   = $this->toEpochMs((string) $updated['waktu_ambil'], $tz);
        $panggilMs = max((int) round(microtime(true) * 1000), $ambilMs + 1);

        return $this->enrichTicket($updated, $loket, (string) ($loket['zona_layanan'] ?? 'ZONA_1'), $ambilMs, $panggilMs, 'QUEUED_FOR_CORE', 'QUEUED_FOR_CORE');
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
            'user_admisi_id' => $petugasId > 0 ? $petugasId : null,
            'status_panggil' => 'LEWAT',
        ]);

        $updated = $model->find($ticketId);
        $loket   = (new LoketAdmisiModel())->find((int) $updated['loket_id']) ?? [];
        $tz      = new DateTimeZone('Asia/Jakarta');

        return $this->enrichTicket($updated, $loket, (string) ($loket['zona_layanan'] ?? 'ZONA_1'), $this->toEpochMs((string) $updated['waktu_ambil'], $tz), null, 'QUEUED_FOR_CORE', 'QUEUED_FOR_CORE');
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

        $tz     = new DateTimeZone('Asia/Jakarta');
        $nowSql = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');

        $model->update($ticketId, [
            'user_admisi_id' => $petugasId > 0 ? $petugasId : null,
            'status_panggil' => 'SELESAI',
            'waktu_selesai'  => $nowSql,
        ]);

        $updated = $model->find($ticketId);
        $loket   = (new LoketAdmisiModel())->find((int) $updated['loket_id']) ?? [];

        return $this->enrichTicket($updated, $loket, (string) ($loket['zona_layanan'] ?? 'ZONA_1'), $this->toEpochMs((string) $updated['waktu_ambil'], $tz), null, 'QUEUED_FOR_CORE', 'QUEUED_FOR_CORE');
    }

    private function normalizeZona(int|string $rawZona): string
    {
        $normalized = strtoupper(trim((string) $rawZona));
        if (in_array($normalized, ['1', 'ZONA 1', 'ZONA_1'], true)) {
            return 'ZONA_1';
        }
        if (in_array($normalized, ['2', 'ZONA 2', 'ZONA_2'], true)) {
            return 'ZONA_2';
        }

        throw new InvalidArgumentException('Zona layanan tidak valid. Gunakan ZONA_1 (1) atau ZONA_2 (2).');
    }

    private function toEpochMs(string $datetime, DateTimeZone $tz): int
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $datetime, $tz) ?: new DateTimeImmutable($datetime, $tz);

        return $dt->getTimestamp() * 1000;
    }

    /**
     * Lengkapi baris antrean_loket dengan metadata loket & alias kontrak frontend.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $loket
     *
     * @return array<string, mixed>
     */
    private function enrichTicket(
        array $row,
        array $loket,
        string $zonaLayanan,
        int $waktuAmbilMs,
        ?int $waktuPanggilMs,
        string $task1Status,
        string $task2Status
    ): array {
        $nomor = (string) ($row['nomor_antrean_loket'] ?? '');
        $stat  = (string) ($row['status_panggil'] ?? 'MENUNGGU');

        return [
            'id'                  => (int) $row['id'],
            'loket_id'            => (int) ($row['loket_id'] ?? $loket['id'] ?? 0),
            'user_admisi_id'      => $row['user_admisi_id'] !== null ? (int) $row['user_admisi_id'] : null,
            'kode_loket'          => (string) ($loket['kode_loket'] ?? ''),
            'nama_loket'          => (string) ($loket['nama_loket'] ?? ''),
            'zona_layanan'        => $zonaLayanan,
            'tgl_antrean'         => (string) ($row['tgl_antrean'] ?? ''),
            'nomor_antrean_loket' => $nomor,
            'kode_tiket'          => $nomor,
            'jenis_antrean'       => (string) ($row['jenis_antrean'] ?? ''),
            'waktu_ambil'         => (string) ($row['waktu_ambil'] ?? ''),
            't1_jam'              => ! empty($row['waktu_ambil']) ? substr((string) $row['waktu_ambil'], 11, 8) : '-',
            'waktu_ambil_ms'      => $waktuAmbilMs,
            'task_id_1_ms'        => $waktuAmbilMs,
            'waktu_panggil'       => $row['waktu_panggil'] ?? null,
            't2_jam'              => ! empty($row['waktu_panggil']) ? substr((string) $row['waktu_panggil'], 11, 8) : '-',
            'waktu_panggil_ms'    => $waktuPanggilMs,
            'waktu_selesai'       => $row['waktu_selesai'] ?? null,
            'jumlah_panggil'      => (int) ($row['jumlah_panggil'] ?? 0),
            'status_panggil'      => $stat,
            'status_antrean'      => $stat,
            'task1_status'        => $task1Status,
            'task2_status'        => $task2Status,
        ];
    }
}
