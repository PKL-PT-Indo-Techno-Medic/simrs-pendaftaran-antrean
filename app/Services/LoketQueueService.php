<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class LoketQueueService
{
    private BaseConnection $db;
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->db = Database::connect();
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * Daftar tiket loket hari ini dengan format T1 (waktu_ambil) & T2 (waktu_panggil)
     * yang konsisten meski halaman /admisi di-reload.
     */
    public function listTodayTickets(?string $zona = null, ?string $status = null): array
    {
        $today  = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $where  = ['a.tgl_antrean = ?'];
        $params = [$today];

        if ($zona !== null && trim($zona) !== '') {
            $where[]  = 'l.zona_layanan = ?';
            $params[] = strtoupper(trim($zona));
        }

        if ($status !== null && trim($status) !== '') {
            $where[]  = 'a.status_panggil = ?';
            $params[] = strtoupper(trim($status));
        }

        $sql = "SELECT a.id, a.loket_id, a.user_admisi_id, a.tgl_antrean,
                       a.nomor_antrean_loket, a.nomor_antrean_loket AS kode_tiket,
                       a.jenis_antrean,
                       a.waktu_ambil, a.waktu_panggil, a.waktu_selesai,
                       a.jumlah_panggil, a.status_panggil, a.status_panggil AS status_antrean,
                       TO_CHAR(a.waktu_ambil, 'HH24:MI:SS') AS t1_jam,
                       COALESCE(TO_CHAR(a.waktu_panggil, 'HH24:MI:SS'), '-') AS t2_jam,
                       COALESCE(TO_CHAR(a.waktu_selesai, 'HH24:MI:SS'), '-') AS t_selesai_jam,
                       l.kode_loket, l.nama_loket, l.zona_layanan, l.tipe_loket,
                       CASE a.jenis_antrean
                           WHEN 'PRIORITAS' THEN 0
                           WHEN 'ESKALASI'  THEN 1
                           ELSE 2
                       END AS priority_rank
                FROM antrean_loket a
                JOIN loket_admisi l ON l.id = a.loket_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY
                  CASE a.status_panggil
                      WHEN 'DIPANGGIL' THEN 0
                      WHEN 'MENUNGGU'  THEN 1
                      WHEN 'LEWAT'     THEN 2
                      ELSE 3
                  END,
                  priority_rank ASC,
                  a.id ASC";

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * Panggil tiket berikutnya dengan PRIORITY QUEUE (PRIORITAS -> ESKALASI -> BARU/UMUM)
     * + PostgreSQL FOR UPDATE SKIP LOCKED (anti 2 loket memanggil 1 tiket bersamaan).
     */
    public function panggilTiket(
        array $actorUser,
        ?int $tiketId = null,
        ?int $loketId = null,
        ?string $zona = null,
        bool $hanyaPrioritas = false
    ): array {
        $now    = new DateTimeImmutable('now', $this->tz);
        $today  = $now->format('Y-m-d');
        $nowSql = $now->format('Y-m-d H:i:s');
        $userId = (int) ($actorUser['id'] ?? 1);

        $this->db->transBegin();

        try {
            if ($tiketId !== null && $tiketId > 0) {
                $q = $this->db->query(
                    "SELECT id, loket_id, nomor_antrean_loket, jenis_antrean,
                            waktu_ambil, waktu_panggil, jumlah_panggil, status_panggil
                     FROM antrean_loket
                     WHERE id = ? AND tgl_antrean = ?
                     FOR UPDATE SKIP LOCKED",
                    [$tiketId, $today]
                );
            } else {
                $where  = ["a.tgl_antrean = ?", "a.status_panggil = 'MENUNGGU'"];
                $params = [$today];

                if ($loketId !== null && $loketId > 0) {
                    $where[]  = 'a.loket_id = ?';
                    $params[] = $loketId;
                }
                if ($zona !== null && trim($zona) !== '') {
                    $where[]  = 'a.loket_id IN (SELECT id FROM loket_admisi WHERE zona_layanan = ?)';
                    $params[] = strtoupper(trim($zona));
                }
                if ($hanyaPrioritas) {
                    $where[] = "a.jenis_antrean = 'PRIORITAS'";
                }

                $q = $this->db->query(
                    "SELECT a.id, a.loket_id, a.nomor_antrean_loket, a.jenis_antrean,
                            a.waktu_ambil, a.waktu_panggil, a.jumlah_panggil, a.status_panggil
                     FROM antrean_loket a
                     WHERE " . implode(' AND ', $where) . "
                     ORDER BY
                       CASE a.jenis_antrean
                           WHEN 'PRIORITAS' THEN 0
                           WHEN 'ESKALASI'  THEN 1
                           ELSE 2
                       END ASC,
                       a.id ASC
                     LIMIT 1
                     FOR UPDATE SKIP LOCKED",
                    $params
                );
            }

            $tiket = ($q !== false) ? $q->getRowArray() : null;
            if (! $tiket) {
                $this->db->transRollback();
                return [
                    'success'     => false,
                    'http_status' => 404,
                    'message'     => $hanyaPrioritas
                        ? 'Tidak ada antrean PRIORITAS yang sedang menunggu.'
                        : 'Tidak ada tiket antrean yang menunggu atau sedang diproses loket lain.',
                ];
            }

            if ($tiket['status_panggil'] === 'SELESAI') {
                $this->db->transRollback();
                return [
                    'success'     => false,
                    'http_status' => 422,
                    'message'     => "Tiket {$tiket['nomor_antrean_loket']} sudah berstatus SELESAI.",
                ];
            }

            // Pertahankan waktu_panggil pertama sebagai Task ID 2 resmi jika ini adalah panggil ulang
            $waktuPanggil = ! empty($tiket['waktu_panggil']) ? $tiket['waktu_panggil'] : $nowSql;
            $nextCallCnt  = ((int) ($tiket['jumlah_panggil'] ?? 0)) + 1;

            $upd = $this->db->query(
                "UPDATE antrean_loket
                 SET status_panggil = 'DIPANGGIL',
                     waktu_panggil = ?,
                     jumlah_panggil = ?,
                     user_admisi_id = ?
                 WHERE id = ?
                 RETURNING id, loket_id, nomor_antrean_loket, jenis_antrean,
                           waktu_ambil, waktu_panggil, jumlah_panggil, status_panggil,
                           TO_CHAR(waktu_ambil, 'HH24:MI:SS') AS t1_jam,
                           TO_CHAR(waktu_panggil, 'HH24:MI:SS') AS t2_jam",
                [$waktuPanggil, $nextCallCnt, $userId, (int) $tiket['id']]
            );

            $updated = ($upd !== false) ? $upd->getRowArray() : null;
            if (! $updated || $this->db->transStatus() === false) {
                $this->db->transRollback();
                return [
                    'success'     => false,
                    'http_status' => 500,
                    'message'     => 'Gagal memperbarui status panggilan tiket.',
                ];
            }

            $this->db->transCommit();

            return [
                'success'     => true,
                'http_status' => 200,
                'message'     => "Memanggil nomor {$updated['nomor_antrean_loket']} ({$updated['jenis_antrean']}).",
                'data'        => $updated,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            return [
                'success'     => false,
                'http_status' => 500,
                'message'     => 'Error sistem saat memanggil antrean: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * ALUR A.4 ATOMIC ORCHESTRATOR (1 Klik Loket Hari-H):
     * 1) RegistrationService::createBooking() (Atomic Row Lock FOR UPDATE)
     * 2) Hari-H langsung Check-in / VClaim SEP (CHECKED_IN atau PENDING_BRIDGING 202)
     * 3) Push Task ID 1 -> 2 -> 3 monotonik naik jika tertaut antrean_loket_id
     * 4) Tutup antrean_loket -> SELESAI
     */
    public function eskalasiRegistrasiHariH(array $payload, array $actorUser, string $ipAddress): array
    {
        $noRujukan       = trim((string) ($payload['no_rujukan'] ?? ''));
        $statusBiometrik = strtoupper(trim((string) ($payload['status_biometrik'] ?? 'VALID')));
        $simulateTimeout = filter_var($payload['simulate_timeout'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $payload['kanal_daftar'] = 'LOKET';

        $regService = new RegistrationService();
        $bookRes    = $regService->createBooking($payload, $actorUser, $ipAddress);

        if (! ($bookRes['success'] ?? false)) {
            return $bookRes;
        }

        $bookingData  = $bookRes['data'];
        $kodeBooking  = (string) $bookingData['kode_booking'];
        $registrasiId = (int) $bookingData['id'];
        $now          = new DateTimeImmutable('now', $this->tz);
        $today        = $now->format('Y-m-d');

        $regRow = $this->db->query(
            'SELECT r.*, k.tgl_periksa, pj.wajib_bridging_vclaim
             FROM registrasi_antrean r
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN penjamin pj ON pj.id = r.penjamin_id
             WHERE r.id = ?
             LIMIT 1',
            [$registrasiId]
        )->getRowArray();

        $tglPeriksa   = (string) ($regRow['tgl_periksa'] ?? $today);
        $rawWajib     = $regRow['wajib_bridging_vclaim'] ?? false;
        $wajibVclaim  = is_bool($rawWajib)
            ? $rawWajib
            : in_array(strtolower(trim((string) $rawWajib)), ['t', 'true', '1', 'yes', 'on'], true);
        $finalStatus  = 'BOOKED';
        $httpStatus   = 201;
        $sepData      = null;
        $antrolResult = [];
        $statusMsg    = 'Pendaftaran loket berhasil dibuat.';

        if ($tglPeriksa === $today) {
            if ($wajibVclaim) {
                if ($noRujukan === '') {
                    $lastRuj   = $this->db->table('rujukan_bpjs')
                        ->where('pasien_id', (int) $regRow['pasien_id'])
                        ->orderBy('id', 'DESC')
                        ->get()->getRowArray();
                    $noRujukan = (string) ($lastRuj['no_rujukan'] ?? ('01230001' . date('my') . 'L' . str_pad((string) $registrasiId, 6, '0', STR_PAD_LEFT)));
                }

                $bio    = in_array($statusBiometrik, ['VALID', 'DIKECUALIKAN', 'PENDING'], true) ? $statusBiometrik : 'DIKECUALIKAN';
                $vclaim = new VClaimService();
                $sepRes = $vclaim->terbitkanSep(
                    $kodeBooking,
                    $noRujukan,
                    $bio,
                    $actorUser,
                    $ipAddress,
                    $simulateTimeout
                );

                if ($sepRes['success']) {
                    $sepData     = $sepRes['data'];
                    $finalStatus = 'CHECKED_IN';
                    $statusMsg   = "Pendaftaran loket & SEP ({$sepData['no_sep']}) berhasil. Pasien siap menuju poliklinik.";
                } elseif (($sepRes['http_status'] ?? 0) === 202) {
                    $finalStatus = 'PENDING_BRIDGING';
                    $httpStatus  = 202;
                    $statusMsg   = 'Terdaftar lokal (PENDING_BRIDGING). SEP akan diproses otomatis oleh Auto-Retry Worker.';
                } else {
                    $statusMsg = 'Terdaftar lokal (BOOKED), namun SEP gagal diterbitkan: ' . ($sepRes['message'] ?? 'Cek kepesertaan BPJS.');
                }
            } else {
                $ciRes = $regService->checkIn($kodeBooking, $actorUser, $ipAddress, false);
                if ($ciRes['success']) {
                    $finalStatus = 'CHECKED_IN';
                    $statusMsg   = 'Pendaftaran loket & Check-in pasien Umum/Asuransi berhasil.';
                }
            }

            // Sinkronkan Sequencer Task ID 1 -> 2 -> 3 & tutup tiket loket
            $antreanLoketId = $regRow['antrean_loket_id'] ?? null;
            $antrol         = new AntrolTaskService();
            $nowMs          = (int) round(microtime(true) * 1000);

            if ($antreanLoketId !== null) {
                $tiket = $this->db->table('antrean_loket')->where('id', (int) $antreanLoketId)->get()->getRowArray();

                $t1Ms = ($tiket && ! empty($tiket['waktu_ambil']))
                    ? (new DateTimeImmutable($tiket['waktu_ambil'], $this->tz))->getTimestamp() * 1000
                    : ($nowMs - 120000);

                $t2Raw = ($tiket && ! empty($tiket['waktu_panggil']))
                    ? (new DateTimeImmutable($tiket['waktu_panggil'], $this->tz))->getTimestamp() * 1000
                    : ($nowMs - 60000);

                // Jaminan matematis monotonic increasing: t1 < t2 < t3
                $t2Ms = max($t2Raw, $t1Ms + 1000);
                $t3Ms = max($nowMs, $t2Ms + 1000);

                if ($finalStatus === 'CHECKED_IN') {
                    $antrolResult['task_1'] = $antrol->pushTask($kodeBooking, 1, $t1Ms)['data']['status_kirim'] ?? 'FAILED';
                    $antrolResult['task_2'] = $antrol->pushTask($kodeBooking, 2, $t2Ms)['data']['status_kirim'] ?? 'FAILED';
                    $antrolResult['task_3'] = $antrol->pushTask($kodeBooking, 3, $t3Ms)['data']['status_kirim'] ?? 'FAILED';
                }

                $this->db->query(
                    "UPDATE antrean_loket
                     SET status_panggil = 'SELESAI',
                         waktu_selesai = COALESCE(waktu_selesai, ?),
                         user_admisi_id = COALESCE(user_admisi_id, ?)
                     WHERE id = ?",
                    [$now->format('Y-m-d H:i:s'), (int) ($actorUser['id'] ?? 1), (int) $antreanLoketId]
                );
            } elseif ($finalStatus === 'CHECKED_IN') {
                $antrolResult['task_3'] = $antrol->pushTask($kodeBooking, 3, $nowMs)['data']['status_kirim'] ?? 'FAILED';
            }
        }

        $bookingData['status_antrean'] = $finalStatus;
        $bookingData['no_sep']         = $sepData['no_sep'] ?? null;
        $bookingData['sep']            = $sepData;
        $bookingData['antrol_tasks']   = $antrolResult;

        return [
            'success'     => true,
            'http_status' => $httpStatus,
            'status'      => 'OK',
            'message'     => $statusMsg,
            'data'        => $bookingData,
        ];
    }
}
