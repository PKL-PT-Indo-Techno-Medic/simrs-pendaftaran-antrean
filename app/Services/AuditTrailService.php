<?php

namespace App\Services;

use App\Models\AuditLogModel;
use Config\Services;

class AuditTrailService
{
    protected AuditLogModel $auditModel;

    // Field rahasia yang WAJIB disembunyikan penuh
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'secret_key',
        'user_key',
        'token',
        'authorization',
    ];

    // Field identitas pribadi (UU PDP) yang disamarkan sebagian (depan & belakang saja)
    private const PARTIAL_MASK_KEYS = [
        'nik',
        'no_bpjs',
        'no_hp',
        'nokartu',
        'no_kartu',
    ];

    public function __construct()
    {
        $this->auditModel = new AuditLogModel();
    }

    /**
     * Catat aktivitas secara permanen ke tabel audit_logs.
     */
    public function record(
        int $userId,
        string $aksi,
        string $namaTabel,
        int $recordId,
        ?array $dataLama = null,
        ?array $dataBaru = null,
        ?string $ipAddress = null
    ): void {
        $ip = $ipAddress ?? Services::request()->getIPAddress();

        $maskedLama = $dataLama !== null ? $this->maskSensitiveData($dataLama) : null;
        $maskedBaru = $dataBaru !== null ? $this->maskSensitiveData($dataBaru) : null;

        $this->auditModel->insert([
            'user_id'    => $userId,
            'aksi'       => strtoupper($aksi),
            'nama_tabel' => $namaTabel,
            'record_id'  => $recordId,
            'data_lama'  => $maskedLama !== null ? json_encode($maskedLama, JSON_UNESCAPED_UNICODE) : null,
            'data_baru'  => $maskedBaru !== null ? json_encode($maskedBaru, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => $ip,
        ]);
    }

    /**
     * Menyamarkan data sensitif secara rekursif (termasuk nested array).
     */
    public function maskSensitiveData(array $payload): array
    {
        $result = [];

        foreach ($payload as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (is_array($value)) {
                $result[$key] = $this->maskSensitiveData($value);
                continue;
            }

            if (in_array($lowerKey, self::REDACTED_KEYS, true)) {
                $result[$key] = '***REDACTED***';
                continue;
            }

            if (in_array($lowerKey, self::PARTIAL_MASK_KEYS, true) && is_string($value)) {
                $result[$key] = $this->maskPartialString($value);
                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    private function maskPartialString(string $value): string
    {
        $len = strlen($value);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($value, 0, 4) . str_repeat('*', $len - 8) . substr($value, -4);
    }
}
