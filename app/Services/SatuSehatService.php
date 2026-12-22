<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

class SatuSehatService
{
    protected BaseConnection $db;
    protected AuditTrailService $auditService;

    private string $mode;
    private string $authUrl;
    private string $baseUrl;
    private string $clientId;
    private string $clientSecret;

    public function __construct()
    {
        $this->db           = Database::connect();
        $this->auditService = new AuditTrailService();

        $this->mode         = strtolower((string) env('SATUSEHAT_MODE', 'mock'));
        $this->authUrl      = rtrim((string) env('SATUSEHAT_AUTH_URL', ''), '/');
        $this->baseUrl      = rtrim((string) env('SATUSEHAT_BASE_URL', ''), '/');
        $this->clientId     = (string) env('SATUSEHAT_CLIENT_ID', '');
        $this->clientSecret = (string) env('SATUSEHAT_CLIENT_SECRET', '');
    }

    /**
     * Sinkronisasi NIK Pasien -> ihs_patient_id 
     */
    public function syncPatientIhs(int $pasienId, array $actorUser, string $ipAddress): array
    {
        $pasien = $this->db->table('pasien')->where('id', $pasienId)->get()->getRowArray();
        if (! $pasien) {
            return ['success' => false, 'http_status' => 404, 'message' => 'Pasien tidak ditemukan.'];
        }

        if (empty($pasien['nik']) || strlen($pasien['nik']) !== 16) {
            return ['success' => false, 'http_status' => 422, 'message' => 'NIK 16 digit belum tersedia pada data pasien.'];
        }

        $startMs    = microtime(true);
        $endpoint   = '/Patient?identifier=https://fhir.kemkes.go.id/id/nik|***MASKED***';
        $httpStatus = 0;
        $ihsId      = null;
        $errorMsg   = null;
        $statusRetry = 'NONE';

        try {
            if ($this->mode === 'mock') {
                $httpStatus = 200;
                $ihsId      = 'P' . substr(hash('sha256', $pasien['nik']), 0, 10);
            } else {
                $token      = $this->fetchOAuth2Token();
                $client     = Services::curlrequest(['timeout' => 10, 'http_errors' => false]);
                $url        = $this->baseUrl . '/Patient?identifier=' . urlencode('https://fhir.kemkes.go.id/id/nik|' . $pasien['nik']);
                $response   = $client->get($url, ['headers' => ['Authorization' => "Bearer {$token}"]]);
                $httpStatus = $response->getStatusCode();
                $json       = json_decode((string) $response->getBody(), true) ?? [];
                $ihsId      = $json['entry'][0]['resource']['id'] ?? null;

                if ($httpStatus >= 500) {
                    $statusRetry = 'PENDING';
                    $errorMsg    = "SATUSEHAT HTTP {$httpStatus}";
                } elseif (! $ihsId) {
                    $errorMsg = 'Data pasien tidak ditemukan di Master Patient Index SATUSEHAT.';
                }
            }
        } catch (Throwable $e) {
            $statusRetry = 'PENDING';
            $errorMsg    = $e->getMessage();
        }

        $durasiMs = (int) round((microtime(true) - $startMs) * 1000);

        $this->db->query(
            'INSERT INTO bridging_logs (
                registrasi_id, layanan, endpoint, http_status, durasi_ms,
                request_masked, response_masked, pesan_error, status_retry
             ) VALUES (NULL, ?, ?, ?, ?, ?::jsonb, ?::jsonb, ?, ?)',
            [
                'SATUSEHAT',
                "GET {$endpoint}",
                $httpStatus,
                $durasiMs,
                json_encode($this->auditService->maskSensitiveData(['pasien_id' => $pasienId, 'nik' => $pasien['nik']])),
                json_encode(['ihs_patient_id' => $ihsId]),
                $errorMsg,
                $statusRetry,
            ]
        );

        if (! $ihsId) {
            return [
                'success'     => false,
                'http_status' => $statusRetry === 'PENDING' ? 503 : 422,
                'message'     => $errorMsg ?? 'Gagal sinkronisasi IHS Patient ID.',
            ];
        }

        $this->db->query('UPDATE pasien SET ihs_patient_id = ? WHERE id = ?', [$ihsId, $pasienId]);
        $this->auditService->record(
            (int) $actorUser['id'],
            'UPDATE',
            'pasien',
            $pasienId,
            ['ihs_patient_id' => $pasien['ihs_patient_id']],
            ['ihs_patient_id' => $ihsId],
            $ipAddress
        );

        return [
            'success'     => true,
            'http_status' => 200,
            'message'     => 'Sinkronisasi IHS Patient ID SATUSEHAT berhasil.',
            'data'        => [
                'pasien_id'      => $pasienId,
                'no_rm'          => $pasien['no_rm'],
                'ihs_patient_id' => $ihsId,
                'mode'           => $this->mode,
            ],
        ];
    }

    private function fetchOAuth2Token(): string
    {
        $client   = Services::curlrequest(['timeout' => 10, 'http_errors' => false]);
        $response = $client->post($this->authUrl . '/accesstoken?grant_type=client_credentials', [
            'form_params' => [
                'client_id'     => $this->clientId,
                'client_secret' => $this->clientSecret,
            ],
        ]);

        $json = json_decode((string) $response->getBody(), true) ?? [];
        if (empty($json['access_token'])) {
            throw new \RuntimeException('Gagal memperoleh OAuth2 access_token dari SATUSEHAT.');
        }

        return (string) $json['access_token'];
    }
}
