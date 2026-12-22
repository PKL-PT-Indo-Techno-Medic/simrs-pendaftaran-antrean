<?php

namespace App\Services;

/**
 * Adapter Integrasi Subsistem B -> Subsistem A (Developer 1).
 *
 * Menjaga aturan Single Write Authority:
 * - Mengirim hook Task ID 1 & Task ID 2 ke AntrolTaskService (jika sudah tersedia di branch tergabung).
 * - Meneruskan pendaftaran loket (dengan antrean_loket_id) dan penerbitan SEP manual
 *   ke RegistrationService / VClaimService milik Subsistem A tanpa menulis kuota/registrasi langsung.
 */
class CoreBridgeClient
{
    /**
     * Trigger hook Antrol Task ID 1 (ambil tiket) atau Task ID 2 (panggil loket).
     *
     * @param array<string, mixed> $ticket
     *
     * @return array{task_id: int, status: string, forwarded: bool, waktu_ms: int, antrean_loket_id: int}
     */
    public function emitAntrolTaskHook(int $taskId, array $ticket): array
    {
        $waktuMs = $taskId === 1
            ? (int) ($ticket['waktu_ambil_ms'] ?? (strtotime((string) ($ticket['waktu_ambil'] ?? 'now')) * 1000))
            : (int) ($ticket['waktu_panggil_ms'] ?? (strtotime((string) ($ticket['waktu_panggil'] ?? 'now')) * 1000));

        $payload = [
            'task_id'          => $taskId,
            'antrean_loket_id' => (int) $ticket['id'],
            'kode_tiket'       => (string) ($ticket['nomor_antrean_loket'] ?? $ticket['kode_tiket'] ?? ''),
            'zona_layanan'     => (string) ($ticket['zona_layanan'] ?? ''),
            'jenis_antrean'    => (string) ($ticket['jenis_antrean'] ?? ''),
            'waktu_ms'         => $waktuMs,
        ];

        $serviceClass = 'App\\Services\\AntrolTaskService';
        if (class_exists($serviceClass)) {
            $service = new $serviceClass();
            if (method_exists($service, 'recordLoketTask')) {
                $service->recordLoketTask($payload);

                return [
                    'task_id'          => $taskId,
                    'status'           => 'SENT',
                    'forwarded'        => true,
                    'waktu_ms'         => $waktuMs,
                    'antrean_loket_id' => (int) $ticket['id'],
                ];
            }
        }

        return [
            'task_id'          => $taskId,
            'status'           => 'QUEUED_FOR_CORE',
            'forwarded'        => false,
            'waktu_ms'         => $waktuMs,
            'antrean_loket_id' => (int) $ticket['id'],
        ];
    }

    /**
     * Teruskan registrasi loket + SEP manual eskalasi ke Subsistem A (Dev 1).
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardLoketEscalationRegistration(array $payload): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'createBooking')) {
                $res = $service->createBooking($payload);

                return [
                    'ok'          => true,
                    'http_status' => 201,
                    'message'     => 'Registrasi loket berhasil diproses oleh Subsistem A.',
                    'data'        => is_array($res) ? $res : [],
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Engine Registrasi & VClaim SEP (Subsistem A / Dev 1) belum aktif pada siklus ini. Tiket antrean #' . ($payload['antrean_loket_id'] ?? '-') . ' tetap tertaut dan siap diteruskan.',
            'data'        => [
                'pending_payload' => $payload,
            ],
        ];
    }

    /**
     * Teruskan pemesanan Portal E-Pasien ke RegistrationService::createBooking() milik Dev 1.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardPortalBooking(array $payload): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'createBooking')) {
                $res = $service->createBooking($payload);

                return [
                    'ok'          => true,
                    'http_status' => (int) ($res['http_status'] ?? 201),
                    'message'     => (string) ($res['message'] ?? 'Reservasi berhasil dibuat.'),
                    'data'        => is_array($res) ? $res : [],
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Service Reservasi RegistrationService::createBooking() milik Subsistem A (Dev 1) belum tersedia pada branch ini.',
            'data'        => ['pending_payload' => $payload],
        ];
    }

    /**
     * Cek status reservasi berdasarkan Kode Booking (dengan penjagaan pemilik pasien_id anti-IDOR).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function lookupBookingStatus(string $kodeBooking, ?int $ownerPasienId = null): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'getBookingByCode')) {
                $res = $service->getBookingByCode($kodeBooking, $ownerPasienId);
                if (! $res) {
                    return [
                        'ok'          => false,
                        'http_status' => 404,
                        'message'     => 'Kode booking tidak ditemukan atau bukan milik akun Anda.',
                    ];
                }

                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => 'Data reservasi ditemukan.',
                    'data'        => $res,
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Service Cek Status Reservasi milik Subsistem A (Dev 1) belum tersedia pada branch ini.',
            'data'        => [
                'kode_booking'    => $kodeBooking,
                'owner_pasien_id' => $ownerPasienId,
            ],
        ];
    }

    /**
     * Teruskan pembatalan reservasi ke cancelBooking() atomik milik Dev 1 (Task ID 99).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardCancelBooking(string $kodeBooking, string $alasanBatal, ?int $ownerPasienId = null): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'cancelBooking')) {
                $res = $service->cancelBooking($kodeBooking, $alasanBatal, $ownerPasienId);

                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => (string) ($res['message'] ?? 'Reservasi berhasil dibatalkan dan kuota telah dikembalikan.'),
                    'data'        => is_array($res) ? $res : [],
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Service Pembatalan Atomik cancelBooking() milik Subsistem A (Dev 1) belum tersedia pada branch ini.',
            'data'        => [
                'kode_booking'    => $kodeBooking,
                'alasan_batal'    => $alasanBatal,
                'owner_pasien_id' => $ownerPasienId,
            ],
        ];
    }

    /**
     * Cari data booking pasien lama di Kios APM (Kode Booking atau No. Kartu BPJS).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function lookupApmReservation(string $scanInput): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'lookupForApm')) {
                $res = $service->lookupForApm($scanInput);
                if (! $res) {
                    return [
                        'ok'          => false,
                        'http_status' => 404,
                        'message'     => 'Reservasi hari ini tidak ditemukan. Silakan ke Loket Pendaftaran atau cek Kode Booking Anda.',
                    ];
                }

                return [
                    'ok'          => true,
                    'http_status' => 200,
                    'message'     => 'Data reservasi ditemukan.',
                    'data'        => $res,
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Endpoint Lookup APM Subsistem A (Dev 1) belum tersedia pada branch ini.',
            'data'        => ['scan_input' => $scanInput],
        ];
    }

    /**
     * Eksekusi Check-in Mandiri APM (Task ID 3 + terbit SEP VClaim) lewat API/Service Dev 1.
     * Menangani HTTP 201 (Sukses), 202 (PENDING_BRIDGING), 409 (Konflik), dan 422 (Eskalasi Loket).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardApmCheckIn(string $kodeBooking): array
    {
        $regServiceClass = 'App\\Services\\RegistrationService';
        if (class_exists($regServiceClass)) {
            $service = new $regServiceClass();
            if (method_exists($service, 'checkInApm')) {
                $res        = $service->checkInApm($kodeBooking);
                $httpStatus = (int) ($res['http_status'] ?? 201);

                return [
                    'ok'          => in_array($httpStatus, [200, 201, 202], true),
                    'http_status' => $httpStatus,
                    'message'     => (string) ($res['message'] ?? 'Check-in berhasil.'),
                    'data'        => is_array($res) ? $res : [],
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => 'Service Check-in APM & VClaim SEP milik Subsistem A (Dev 1) belum tersedia pada branch ini.',
            'data'        => ['kode_booking' => $kodeBooking],
        ];
    }

    /**
     * Memicu Retry Manual untuk entri BRIDGING_LOGS via Worker / Service Dev 1.
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function triggerBridgingRetry(int $bridgingLogId): array
    {
        $retryClass = 'App\\Services\\BridgingRetryService';
        if (class_exists($retryClass)) {
            $service = new $retryClass();
            if (method_exists($service, 'retryById')) {
                $res = $service->retryById($bridgingLogId);

                return [
                    'ok'          => (bool) ($res['ok'] ?? true),
                    'http_status' => (int) ($res['http_status'] ?? 200),
                    'message'     => (string) ($res['message'] ?? 'Permintaan kirim ulang bridging telah diproses.'),
                    'data'        => is_array($res) ? $res : [],
                ];
            }
        }

        return [
            'ok'          => false,
            'http_status' => 501,
            'message'     => "Worker BridgingRetryService (Dev 1 / php spark bridging:retry) belum digabung. Log #{$bridgingLogId} siap dipicu ulang.",
            'data'        => ['bridging_log_id' => $bridgingLogId],
        ];
    }
}
