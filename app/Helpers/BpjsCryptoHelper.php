<?php

namespace App\Helpers;

use LZCompressor\LZString;
use RuntimeException;

class BpjsCryptoHelper
{
    private string $consId;
    private string $secretKey;

    public function __construct(?string $consId = null, ?string $secretKey = null)
    {
        $this->consId    = trim((string) ($consId ?? env('BPJS_CONS_ID', '')));
        $this->secretKey = trim((string) ($secretKey ?? env('BPJS_SECRET_KEY', '')));

        if ($this->consId === '' || $this->secretKey === '') {
            throw new RuntimeException('Konfigurasi BPJS_CONS_ID dan BPJS_SECRET_KEY pada .env belum diisi.');
        }
    }

    
    public function generateUtcTimestamp(): string
    {
        $utcTimestamp = time();

        // Guard sederhana: pastikan jam sistem tidak meleset ke tahun lama (misal baterai CMOS/NTP mati)
        if ($utcTimestamp < 1704067200) { // 1 Jan 2024 00:00:00 UTC
            throw new RuntimeException('Jam sistem server tidak sinkron (NTP error). Sinkronkan waktu UTC terlebih dahulu.');
        }

        return (string) $utcTimestamp;
    }

    
    public function generateSignature(string $timestamp): string
    {
        $data      = $this->consId . '&' . $timestamp;
        $signature = hash_hmac('sha256', $data, $this->secretKey, true);

        return base64_encode($signature);
    }

    
    public function buildHeaders(string $userKey, ?string $timestamp = null): array
    {
        $tStamp    = $timestamp ?? $this->generateUtcTimestamp();
        $signature = $this->generateSignature($tStamp);

        return [
            'timestamp' => $tStamp,
            'headers'   => [
                'X-cons-id'    => $this->consId,
                'X-timestamp'  => $tStamp,
                'X-signature'  => $signature,
                'user_key'     => $userKey,
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ],
        ];
    }

    
    public function verifySignature(string $timestamp, string $incomingSignature, int $maxDriftSeconds = 300): bool
    {
        $drift = abs(time() - (int) $timestamp);
        if ($drift > $maxDriftSeconds) {
            return false;
        }

        $expected = $this->generateSignature($timestamp);
        return hash_equals($expected, $incomingSignature);
    }

    
    public function decryptResponse(string $encryptedString, string $timestamp): array
    {
        $keyMaterial = $this->consId . $this->secretKey . $timestamp;
        $keyHash     = hash('sha256', $keyMaterial, true);
        $iv          = substr($keyHash, 0, 16);

        $rawCipher = base64_decode($encryptedString, true);
        if ($rawCipher === false) {
            throw new RuntimeException('Gagal decode Base64 pada response terenkripsi BPJS.');
        }

        $decrypted = openssl_decrypt($rawCipher, 'AES-256-CBC', $keyHash, OPENSSL_RAW_DATA, $iv);
        if ($decrypted === false) {
            throw new RuntimeException('Gagal dekripsi AES-256-CBC. Periksa cons_id, secret_key, atau tStamp.');
        }

        $decompressed = LZString::decompressFromEncodedURIComponent($decrypted);
        if ($decompressed === null || $decompressed === '') {
            throw new RuntimeException('Gagal dekompresi LZ-String pada payload BPJS.');
        }

        $decoded = json_decode($decompressed, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Hasil dekripsi BPJS bukan format JSON yang valid.');
        }

        return $decoded;
    }

    
    public function encryptPayload(array $payload, string $timestamp): string
    {
        $json       = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $compressed = LZString::compressToEncodedURIComponent($json);

        $keyMaterial = $this->consId . $this->secretKey . $timestamp;
        $keyHash     = hash('sha256', $keyMaterial, true);
        $iv          = substr($keyHash, 0, 16);

        $cipher = openssl_encrypt($compressed, 'AES-256-CBC', $keyHash, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('Gagal mengenkripsi payload simulasi BPJS.');
        }

        return base64_encode($cipher);
    }
}
