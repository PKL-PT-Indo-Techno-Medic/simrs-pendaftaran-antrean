<?php

namespace App\Services;

use App\Helpers\BpjsCryptoHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

class AntrolTaskService
{
    protected BaseConnection $db;
    protected BpjsCryptoHelper $crypto;
    protected AuditTrailService $auditService;

    private string $mode;
    private string $baseUrl;
    private string $userKey;
    private int $timeoutSeconds;

    private const VALID_TASK_IDS = [1, 2, 3, 4, 5, 6, 7, 99];

    public function __construct()
    {
        $this->db             = Database::connect();
        $this->crypto         = new BpjsCryptoHelper();
        $this->auditService   = new AuditTrailService();

        $this->mode           = strtolower((string) env('BPJS_MODE', 'mock'));
        $this->baseUrl        = rtrim((string) env('BPJS_ANTROL_BASE_URL', ''), '/');
        $this->userKey        = (string) env('BPJS_ANTROL_USER_KEY', '');
        $this->timeoutSeconds = (int) (env('BPJS_TIMEOUT_SECONDS') ?: 10);
    }

    /**
     * SEQUENCER & DISPATCHER TASK ID ANTROL (FR-08 & TC-06)
     */
    public function pushTask(
        string $kodeBooking,
        int $taskId,
        ?int $waktuMs = null,
        bool $simulateTimeout = false
    ): array {
        $kodeBooking = trim($kodeBooking);
        if ($kodeBooking === '' || ! in_array($taskId, self::VALID_TASK_IDS, true)) {
            return $this->fail(422, 'kode_booking wajib diisi dan task_id harus bernilai 1..7 atau 99.');
        }

        $reg = $this->db->table('registrasi_antrean')->where('kode_booking', $kodeBooking)->get()->getRowArray();
        if (! $reg) {
            return $this->fail(404, 'Kode booking tidak ditemukan.');
        }

        $registrasiId  = (int) $reg['id'];
        $isPasienBaru  = $reg['antrean_loket_id'] !== null;
        $targetWaktuMs = $waktuMs ?? (int) round(microtime(true) * 1000);

        // Ambil seluruh riwayat task_id kunjungan ini
        $logs    = $this->db->query(
            'SELECT * FROM antrol_task_logs WHERE registrasi_id = ? ORDER BY task_id ASC',
            [$registrasiId]
        )->getResultArray();

        $logByTask = [];
        foreach ($logs as $row) {
            $logByTask[(int) $row['task_id']] = $row;
        }

        // 1. Cek duplikasi (sudah pernah sukses terkirim)
        if (isset($logByTask[$taskId]) && $logByTask[$taskId]['status_kirim'] === 'SUCCESS') {
            return $this->fail(409, "Task ID {$taskId} untuk {$kodeBooking} sudah terkirim SUCCESS sebelumnya.");
        }

        // 2. Cek jika kunjungan sudah berstatus Task 99 (Batal)
        if ($taskId !== 99 && isset($logByTask[99]) && $logByTask[99]['status_kirim'] === 'SUCCESS') {
            return $this->fail(422, "Kunjungan {$kodeBooking} sudah dibatalkan (Task ID 99), tidak dapat mengirim Task ID {$taskId}.");
        }

        // 3. PENEGAKAN URUTAN SEQUENCER (TC-06)
        if ($taskId !== 99) {
            if (! $isPasienBaru && in_array($taskId, [1, 2], true)) {
                return $this->fail(422, 'Pasien lama jalur mandiri (tanpa antrean loket) langsung memulai dari Task ID 3.');
            }

            $requiredPrevTask = $this->getRequiredPreviousTask($taskId, $isPasienBaru);

            if ($requiredPrevTask !== null) {
                $prevLog = $logByTask[$requiredPrevTask] ?? null;
                if (! $prevLog || $prevLog['status_kirim'] !== 'SUCCESS') {
                    return $this->fail(
                        422,
                        "Urutan Task ID dilanggar (TC-06): Task ID {$taskId} ditolak karena Task ID {$requiredPrevTask} belum tercatat SUCCESS."
                    );
                }

                // 4. Validasi selisih timestamp WAJIB positif (waktu_ms sekarang > waktu_ms sebelumnya)
                $prevWaktuMs = (int) $prevLog['waktu_ms'];
                if ($targetWaktuMs <= $prevWaktuMs) {
                    return $this->fail(
                        422,
                        "Timestamp tidak valid: waktu_ms Task {$taskId} ({$targetWaktuMs}) harus lebih besar dari Task {$requiredPrevTask} ({$prevWaktuMs})."
                    );
                }
            }
        }

        // 5. Kirim ke BPJS Antrol (POST /antrean/updatewaktu)
        $payload = [
            'kodebooking' => $kodeBooking,
            'taskid'      => $taskId,
            'waktu'       => $targetWaktuMs,
        ];

        $dispatch = $this->sendAntrolRequest('/antrean/updatewaktu', $payload, $registrasiId, $simulateTimeout);

        $statusKirim = $dispatch['success'] ? 'SUCCESS' : ($dispatch['is_transient'] ? 'RETRY' : 'FAILED');
        $pesanBpjs   = $dispatch['message'];

        // 6. Upsert ke antrol_task_logs (menghormati UNIQUE(registrasi_id, task_id))
        if (isset($logByTask[$taskId])) {
            $nextRetry = $dispatch['success']
                ? (int) $logByTask[$taskId]['retry_count']
                : (int) $logByTask[$taskId]['retry_count'] + 1;

            $this->db->query(
                'UPDATE antrol_task_logs
                 SET waktu_ms = ?, status_kirim = ?, retry_count = ?, pesan_bpjs = ?
                 WHERE id = ?',
                [$targetWaktuMs, $statusKirim, $nextRetry, $pesanBpjs, $logByTask[$taskId]['id']]
            );
        } else {
            $this->db->query(
                'INSERT INTO antrol_task_logs (registrasi_id, task_id, waktu_ms, status_kirim, retry_count, pesan_bpjs)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$registrasiId, $taskId, $targetWaktuMs, $statusKirim, $dispatch['success'] ? 0 : 1, $pesanBpjs]
            );
        }

        return [
            'success'     => $dispatch['success'],
            'http_status' => $dispatch['success'] ? 200 : ($dispatch['is_transient'] ? 202 : 422),
            'message'     => $dispatch['success']
                ? "Task ID {$taskId} berhasil dikirim ke Antrol BPJS."
                : "Task ID {$taskId} gagal terkirim ({$statusKirim}): {$pesanBpjs}",
            'data'        => [
                'kode_booking' => $kodeBooking,
                'alur_pasien'  => $isPasienBaru ? 'PASIEN_BARU (1->7)' : 'PASIEN_LAMA_MANDIRI (3->7)',
                'task_id'      => $taskId,
                'waktu_ms'     => $targetWaktuMs,
                'status_kirim' => $statusKirim,
            ],
        ];
    }

    /**
     * Daftar riwayat Task ID untuk 1 kode booking.
     */
    public function getTaskTimeline(string $kodeBooking): array
    {
        $reg = $this->db->table('registrasi_antrean')->where('kode_booking', trim($kodeBooking))->get()->getRowArray();
        if (! $reg) {
            return $this->fail(404, 'Kode booking tidak ditemukan.');
        }

        $logs = $this->db->query(
            'SELECT task_id, waktu_ms, status_kirim, retry_count, pesan_bpjs, created_at
             FROM antrol_task_logs
             WHERE registrasi_id = ?
             ORDER BY task_id ASC',
            [$reg['id']]
        )->getResultArray();

        return [
            'success'     => true,
            'http_status' => 200,
            'data'        => [
                'kode_booking' => $reg['kode_booking'],
                'alur_pasien'  => $reg['antrean_loket_id'] !== null ? 'PASIEN_BARU' : 'PASIEN_LAMA_MANDIRI',
                'timeline'     => $logs,
            ],
        ];
    }

    private function getRequiredPreviousTask(int $taskId, bool $isPasienBaru): ?int
    {
        if ($isPasienBaru) {
            return $taskId === 1 ? null : $taskId - 1;
        }

        // Pasien lama mandiri mulai di Task ID 3
        return $taskId === 3 ? null : $taskId - 1;
    }

    private function sendAntrolRequest(string $endpoint, array $payload, int $registrasiId, bool $simulateTimeout): array
    {
        $startMs  = microtime(true);
        $authPack = $this->crypto->buildHeaders($this->userKey);
        $headers  = $authPack['headers'];
        $tStamp   = $authPack['timestamp'];

        $httpStatus  = 0;
        $success     = false;
        $isTransient = false;
        $message     = '';
        $resBody     = null;
        $statusRetry = 'NONE';

        try {
            if ($this->mode === 'mock') {
                if ($simulateTimeout) {
                    throw new \RuntimeException('cURL error 28: Antrol server timeout after 10000ms');
                }
                if (! $this->crypto->verifySignature($tStamp, $headers['X-signature'])) {
                    $httpStatus = 401;
                    $message    = 'Signature HMAC-SHA256 Antrol tidak valid.';
                } else {
                    $httpStatus = 200;
                    $success    = true;
                    $message    = 'OK (Mock Antrol V2)';
                    $resBody    = ['metadata' => ['code' => 200, 'message' => 'Ok.']];
                }
            } else {
                $client     = Services::curlrequest(['timeout' => $this->timeoutSeconds, 'http_errors' => false]);
                $response   = $client->request('POST', $this->baseUrl . $endpoint, ['headers' => $headers, 'json' => $payload]);
                $httpStatus = $response->getStatusCode();
                $resBody    = json_decode((string) $response->getBody(), true) ?? [];
                $metaCode   = (int) ($resBody['metadata']['code'] ?? $resBody['metaData']['code'] ?? 0);
                $message    = (string) ($resBody['metadata']['message'] ?? $resBody['metaData']['message'] ?? "HTTP {$httpStatus}");

                if ($httpStatus >= 500) {
                    $isTransient = true;
                    $statusRetry = 'PENDING';
                } elseif ($metaCode === 200) {
                    $success = true;
                }
            }
        } catch (Throwable $e) {
            $httpStatus  = 0;
            $isTransient = true;
            $statusRetry = 'PENDING';
            $message     = $e->getMessage();
        }

        $durasiMs = (int) round((microtime(true) - $startMs) * 1000);

        $this->db->query(
            'INSERT INTO bridging_logs (
                registrasi_id, layanan, endpoint, http_status, durasi_ms,
                request_masked, response_masked, pesan_error, status_retry
             ) VALUES (?, ?, ?, ?, ?, ?::jsonb, ?::jsonb, ?, ?)',
            [
                $registrasiId,
                'ANTROL',
                "POST {$endpoint}",
                $httpStatus,
                $durasiMs,
                json_encode($this->auditService->maskSensitiveData($payload), JSON_UNESCAPED_UNICODE),
                $resBody !== null ? json_encode($resBody, JSON_UNESCAPED_UNICODE) : null,
                $success ? null : $message,
                $statusRetry,
            ]
        );

        return [
            'success'      => $success,
            'is_transient' => $isTransient,
            'message'      => $message,
        ];
    }

    private function fail(int $httpStatus, string $message): array
    {
        return ['success' => false, 'http_status' => $httpStatus, 'message' => $message];
    }
}
