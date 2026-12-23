<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class BridgingRetryService
{
    protected BaseConnection $db;
    protected VClaimService $vclaimService;
    protected AntrolTaskService $antrolService;
    protected SatuSehatService $satuSehatService;
    protected AuditTrailService $auditService;
    protected DateTimeZone $tz;

    private const DEFAULT_MAX_ATTEMPTS = 5;
    private const ALLOWED_SORT_COLS    = [
        'created_at'  => 'b.created_at',
        'http_status' => 'b.http_status',
        'durasi_ms'   => 'b.durasi_ms',
        'layanan'     => 'b.layanan',
    ];

    public function __construct()
    {
        $this->db               = Database::connect();
        $this->vclaimService    = new VClaimService();
        $this->antrolService    = new AntrolTaskService();
        $this->satuSehatService = new SatuSehatService();
        $this->auditService     = new AuditTrailService();
        $this->tz               = new DateTimeZone('Asia/Jakarta');
    }

    public function runRetryBatch(
        int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS,
        bool $ignoreBackoff = false,
        ?array $actorUser = null,
        string $ipAddress = '127.0.0.1'
    ): array {
        $systemActor = $actorUser ?? $this->resolveSystemAdminUser();
        $now         = new DateTimeImmutable('now', $this->tz);

        $summary = [
            'executed_at' => $now->format('Y-m-d H:i:s'),
            'antrol'      => ['processed' => 0, 'resolved' => 0, 'skipped_backoff' => 0, 'exhausted' => 0, 'failed' => 0],
            'bridging'    => ['processed' => 0, 'resolved' => 0, 'skipped_backoff' => 0, 'exhausted' => 0, 'failed' => 0],
        ];

        // =====================================================================
        // 1. RETRY ANTROL TASK LOGS (Urut per registrasi_id & task_id -> hormati Sequencer TC-06)
        // =====================================================================
        $pendingTasks = $this->db->query(
            "SELECT t.*, r.kode_booking
             FROM antrol_task_logs t
             JOIN registrasi_antrean r ON r.id = t.registrasi_id
             WHERE t.status_kirim = 'RETRY'
             ORDER BY t.registrasi_id ASC, t.task_id ASC
             LIMIT 100"
        )->getResultArray();

        foreach ($pendingTasks as $task) {
            $retryCount = (int) $task['retry_count'];

            if ($retryCount >= $maxAttempts) {
                $this->db->query(
                    "UPDATE antrol_task_logs
                     SET status_kirim = 'FAILED',
                         pesan_bpjs = LEFT(COALESCE(pesan_bpjs, '') || ' [EXHAUSTED max retry]', 255)
                     WHERE id = ?",
                    [$task['id']]
                );
                $summary['antrol']['exhausted']++;
                continue;
            }

            // Cek jadwal exponential backoff: 2^retry_count menit dari created_at (kecuali retry_count == 0 atau --force)
            if (! $ignoreBackoff && $retryCount > 0) {
                $backoffSeconds = (int) (pow(2, $retryCount - 1) * 60);
                $baseTime       = new DateTimeImmutable($task['created_at'], $this->tz);
                if ($now->getTimestamp() < ($baseTime->getTimestamp() + $backoffSeconds)) {
                    $summary['antrol']['skipped_backoff']++;
                    continue;
                }
            }

            $summary['antrol']['processed']++;
            $res = $this->antrolService->pushTask(
                $task['kode_booking'],
                (int) $task['task_id'],
                (int) $task['waktu_ms'],
                false
            );

            if ($res['success']) {
                $summary['antrol']['resolved']++;
            } else {
                $summary['antrol']['failed']++;
            }
        }

        // =====================================================================
        // 2. RETRY BRIDGING LOGS (VCLAIM PENDING_BRIDGING & SATUSEHAT PENDING)
        // =====================================================================
        $pendingLogs = $this->db->query(
            "SELECT * FROM bridging_logs
             WHERE status_retry = 'PENDING' AND layanan IN ('VCLAIM', 'SATUSEHAT')
             ORDER BY id ASC
             LIMIT 50"
        )->getResultArray();

        foreach ($pendingLogs as $log) {
            $resJson    = $this->decodeJson($log['response_masked']);
            $retryMeta  = $resJson['_retry_meta'] ?? ['attempts' => 0, 'next_retry_at' => null];
            $attempts   = (int) ($retryMeta['attempts'] ?? 0);
            $nextRetry  = $retryMeta['next_retry_at'] ?? null;

            if ($attempts >= $maxAttempts) {
                $this->updateBridgingRetryState((int) $log['id'], 'EXHAUSTED', $resJson, $attempts, null);
                $summary['bridging']['exhausted']++;
                continue;
            }

            if (! $ignoreBackoff && $nextRetry !== null) {
                $nextDT = new DateTimeImmutable($nextRetry, $this->tz);
                if ($now < $nextDT) {
                    $summary['bridging']['skipped_backoff']++;
                    continue;
                }
            }

            $summary['bridging']['processed']++;
            $outcome = $this->replaySingleBridgingLog($log, $systemActor, $ipAddress, $maxAttempts);

            if ($outcome['resolved']) {
                $summary['bridging']['resolved']++;
            } elseif ($outcome['exhausted']) {
                $summary['bridging']['exhausted']++;
            } else {
                $summary['bridging']['failed']++;
            }
        }

        return [
            'success'     => true,
            'http_status' => 200,
            'message'     => 'Eksekusi batch Auto-Retry selesai.',
            'data'        => $summary,
        ];
    }

    /**
     * PEMICU MANUAL RETRY OLEH ADMIN DARI DASHBOARD (FR-10)
     */
    public function manualRetryById(int $bridgingLogId, array $actorUser, string $ipAddress): array
    {
        $log = $this->db->table('bridging_logs')->where('id', $bridgingLogId)->get()->getRowArray();
        if (! $log) {
            return $this->fail(404, 'Baris bridging_logs tidak ditemukan.');
        }

        if (! in_array($log['status_retry'], ['PENDING', 'EXHAUSTED'], true)) {
            return $this->fail(422, "Log ID {$bridgingLogId} berstatus {$log['status_retry']} dan tidak memerlukan retry.");
        }

        $outcome = $this->replaySingleBridgingLog($log, $actorUser, $ipAddress, self::DEFAULT_MAX_ATTEMPTS + 3);

        $this->auditService->record(
            (int) $actorUser['id'],
            'RETRY',
            'bridging_logs',
            $bridgingLogId,
            ['status_retry' => $log['status_retry']],
            [
                'status_retry' => $outcome['new_status'],
                'detail'       => $outcome['message'],
            ],
            $ipAddress
        );

        return [
            'success'     => $outcome['resolved'],
            'http_status' => $outcome['resolved'] ? 200 : 422,
            'message'     => $outcome['message'],
            'data'        => [
                'bridging_log_id' => $bridgingLogId,
                'status_retry'    => $outcome['new_status'],
                'replay_result'   => $outcome['result'] ?? null,
            ],
        ];
    }

    /**
     * LIST BRIDGING LOGS DENGAN SERVER-SIDE PAGINATION & MULTI-FILTER (Untuk Dashboard Admin Dev 2)
     */
    public function listBridgingLogs(array $query): array
    {
        $page    = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 20)));
        $offset  = ($page - 1) * $perPage;

        $sortBy  = (string) ($query['sort_by'] ?? 'created_at');
        $sortCol = self::ALLOWED_SORT_COLS[$sortBy] ?? 'b.created_at';
        $sortDir = strtolower((string) ($query['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $where  = ['1 = 1'];
        $params = [];

        if (! empty($query['layanan'])) {
            $where[]  = 'b.layanan = ?';
            $params[] = strtoupper(trim((string) $query['layanan']));
        }
        if (! empty($query['status_retry'])) {
            $where[]  = 'b.status_retry = ?';
            $params[] = strtoupper(trim((string) $query['status_retry']));
        }
        if (isset($query['http_status']) && $query['http_status'] !== '') {
            $where[]  = 'b.http_status = ?';
            $params[] = (int) $query['http_status'];
        }
        if (! empty($query['tgl_mulai'])) {
            $where[]  = 'b.created_at::date >= ?';
            $params[] = $query['tgl_mulai'];
        }
        if (! empty($query['tgl_selesai'])) {
            $where[]  = 'b.created_at::date <= ?';
            $params[] = $query['tgl_selesai'];
        }
        if (! empty($query['search'])) {
            $like     = '%' . trim((string) $query['search']) . '%';
            $where[]  = '(b.endpoint ILIKE ? OR b.pesan_error ILIKE ? OR r.kode_booking ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $baseFrom = 'FROM bridging_logs b LEFT JOIN registrasi_antrean r ON r.id = b.registrasi_id';

        $totalData = (int) ($this->db->query("SELECT COUNT(*) AS total {$baseFrom} WHERE {$whereSql}", $params)->getRowArray()['total'] ?? 0);

        $rows = $this->db->query(
            "SELECT b.id, b.registrasi_id, r.kode_booking, b.layanan, b.endpoint,
                    b.http_status, b.durasi_ms, b.pesan_error, b.status_retry, b.created_at,
                    COALESCE(NULLIF(b.response_masked->'_retry_meta'->>'attempts', '')::int, CASE WHEN b.status_retry IN ('RESOLVED', 'EXHAUSTED') THEN 1 ELSE 0 END) AS retry_attempts
             {$baseFrom}
             WHERE {$whereSql}
             ORDER BY {$sortCol} {$sortDir}
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $totalPages = (int) ceil($totalData / $perPage);

        return [
            'status' => 'OK',
            'data'   => $rows,
            'meta'   => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => $totalPages,
                'has_next'     => $page < $totalPages,
                'has_prev'     => $page > 1,
            ],
        ];
    }

    /**
     * Eksekusi ulang 1 baris bridging_logs (VCLAIM atau SATUSEHAT) dengan perhitungan Exponential Backoff.
     */
    private function replaySingleBridgingLog(array $log, array $actorUser, string $ipAddress, int $maxAttempts): array
    {
        $logId      = (int) $log['id'];
        $reqJson    = $this->decodeJson($log['request_masked']);
        $resJson    = $this->decodeJson($log['response_masked']);
        $attempts   = (int) ($resJson['_retry_meta']['attempts'] ?? 0) + 1;

        try {
            if ($log['layanan'] === 'VCLAIM' && ! empty($log['registrasi_id'])) {
                $reg = $this->db->table('registrasi_antrean')->where('id', $log['registrasi_id'])->get()->getRowArray();

                // Jika registrasi sudah CHECKED_IN / SELESAI / BATAL, anggap selesai
                if (! $reg || $reg['status_antrean'] !== VisitStateMachine::STATUS_PENDING_BRIDGING) {
                    $this->updateBridgingRetryState($logId, 'RESOLVED', $resJson, $attempts, null);
                    return [
                        'resolved'   => true,
                        'exhausted'  => false,
                        'new_status' => 'RESOLVED',
                        'message'    => 'Registrasi sudah tidak berstatus PENDING_BRIDGING; log ditandai RESOLVED.',
                    ];
                }

                $kodeBooking     = (string) ($reqJson['kode_booking'] ?? $reg['kode_booking']);
                $noRujukan       = (string) ($reqJson['no_rujukan'] ?? '');
                $statusBiometrik = (string) ($reqJson['status_biometrik'] ?? 'VALID');

                if ($noRujukan === '') {
                    $lastRuj   = $this->db->table('rujukan_bpjs')->where('pasien_id', $reg['pasien_id'])->orderBy('id', 'DESC')->get()->getRowArray();
                    $noRujukan = (string) ($lastRuj['no_rujukan'] ?? '');
                }

                if ($noRujukan === '') {
                    $this->updateBridgingRetryState($logId, 'EXHAUSTED', $resJson, $attempts, null);
                    return [
                        'resolved'   => false,
                        'exhausted'  => true,
                        'new_status' => 'EXHAUSTED',
                        'message'    => 'Tidak ditemukan nomor rujukan untuk replay otomatis; perlu eskalasi loket.',
                    ];
                }

                $replay = $this->vclaimService->terbitkanSep($kodeBooking, $noRujukan, $statusBiometrik, $actorUser, $ipAddress, false);
                if ($replay['success']) {
                    $this->updateBridgingRetryState($logId, 'RESOLVED', $resJson, $attempts, null);
                    return [
                        'resolved'   => true,
                        'exhausted'  => false,
                        'new_status' => 'RESOLVED',
                        'message'    => "Replay VClaim berhasil! SEP {$replay['data']['no_sep']} terbit dan status menjadi CHECKED_IN.",
                        'result'     => $replay['data'],
                    ];
                }

                return $this->scheduleNextBackoff($logId, $resJson, $attempts, $maxAttempts, $replay['message'] ?? 'Replay VClaim gagal.');
            }

            if ($log['layanan'] === 'SATUSEHAT' && ! empty($reqJson['pasien_id'])) {
                $replay = $this->satuSehatService->syncPatientIhs((int) $reqJson['pasien_id'], $actorUser, $ipAddress);
                if ($replay['success']) {
                    $this->updateBridgingRetryState($logId, 'RESOLVED', $resJson, $attempts, null);
                    return [
                        'resolved'   => true,
                        'exhausted'  => false,
                        'new_status' => 'RESOLVED',
                        'message'    => 'Replay sinkronisasi IHS SATUSEHAT berhasil.',
                        'result'     => $replay['data'],
                    ];
                }

                return $this->scheduleNextBackoff($logId, $resJson, $attempts, $maxAttempts, $replay['message'] ?? 'Replay SATUSEHAT gagal.');
            }

            $this->updateBridgingRetryState($logId, 'EXHAUSTED', $resJson, $attempts, null);
            return [
                'resolved'   => false,
                'exhausted'  => true,
                'new_status' => 'EXHAUSTED',
                'message'    => 'Tipe log tidak memiliki konteks replay otomatis.',
            ];
        } catch (Throwable $e) {
            return $this->scheduleNextBackoff($logId, $resJson, $attempts, $maxAttempts, $e->getMessage());
        }
    }

    private function scheduleNextBackoff(int $logId, array $resJson, int $attempts, int $maxAttempts, string $reason): array
    {
        if ($attempts >= $maxAttempts) {
            $this->updateBridgingRetryState($logId, 'EXHAUSTED', $resJson, $attempts, null);
            return [
                'resolved'   => false,
                'exhausted'  => true,
                'new_status' => 'EXHAUSTED',
                'message'    => "Batas retry ({$maxAttempts}x) tercapai. Status diubah ke EXHAUSTED. Error terakhir: {$reason}",
            ];
        }

        // Exponential Backoff: 2^(attempts - 1) menit -> 1m, 2m, 4m, 8m, 16m
        $delayMinutes = (int) pow(2, $attempts - 1);
        $nextRetryAt  = (new DateTimeImmutable('now', $this->tz))
            ->modify("+{$delayMinutes} minutes")
            ->format('Y-m-d H:i:s');

        $this->updateBridgingRetryState($logId, 'PENDING', $resJson, $attempts, $nextRetryAt);

        return [
            'resolved'   => false,
            'exhausted'  => false,
            'new_status' => 'PENDING',
            'message'    => "Retry ke-{$attempts} gagal. Dijadwalkan ulang pada {$nextRetryAt} (+{$delayMinutes} menit). Error: {$reason}",
        ];
    }

    private function updateBridgingRetryState(int $logId, string $newStatus, array $resJson, int $attempts, ?string $nextRetryAt): void
    {
        $resJson['_retry_meta'] = [
            'attempts'      => $attempts,
            'next_retry_at' => $nextRetryAt,
            'updated_at'    => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
        ];

        $this->db->query(
            'UPDATE bridging_logs SET status_retry = ?, response_masked = ?::jsonb WHERE id = ?',
            [$newStatus, json_encode($resJson, JSON_UNESCAPED_UNICODE), $logId]
        );
    }

    private function decodeJson($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    private function resolveSystemAdminUser(): array
    {
        $admin = $this->db->query(
            "SELECT u.*, r.kode_role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE r.kode_role = 'ADMIN'
             ORDER BY u.id ASC LIMIT 1"
        )->getRowArray();

        return $admin ?: ['id' => 1, 'username' => 'system_worker', 'kode_role' => 'ADMIN'];
    }

    private function fail(int $httpStatus, string $message): array
    {
        return ['success' => false, 'http_status' => $httpStatus, 'message' => $message];
    }
}
