<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class ApmApiController extends BaseAdminApiController
{
    /**
     * Langkah 2 Kios APM: Lookup Kode Booking atau No. Kartu BPJS untuk Check-in.
     */
    public function lookup(): ResponseInterface
    {
        $raw      = $this->getPayload();
        $scanCode = trim((string) (
            $raw['scan_code']
            ?? $raw['keyword']
            ?? $raw['kode_booking']
            ?? $raw['identifier']
            ?? $raw['no_bpjs']
            ?? $raw['q']
            ?? $this->request->getGet('scan_code')
            ?? $this->request->getGet('keyword')
            ?? $this->request->getGet('q')
            ?? ''
        ));

        if ($scanCode === '') {
            return $this->jsonError('Silakan pindai QR Kode Booking atau ketik Nomor BPJS/NIK/No. RM Anda.', 422);
        }

        $res = Services::coreBridge()->lookupApmReservation($scanCode);
        if (! $res['ok']) {
            return $this->jsonError($res['message'], $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $res['message'],
            'data'    => $res['data'] ?? [],
        ], $res['http_status']);
    }

    /**
     * Langkah 3->4 Kios APM: Check-in Mandiri (Task ID 3 + terbit SEP) dengan fallback jelas
     * untuk HTTP 201, 202 (PENDING_BRIDGING), 409 (Konflik), dan 422 (Loket Eskalasi).
     */
    public function checkin(): ResponseInterface
    {
        $raw         = $this->getPayload();
        $kodeBooking = strtoupper(trim((string) ($raw['kode_booking'] ?? '')));

        if ($kodeBooking === '') {
            return $this->jsonError('Kode booking wajib disertakan untuk proses check-in.', 422);
        }

        $res        = Services::coreBridge()->forwardApmCheckIn($kodeBooking, $raw);
        $httpStatus = (int) $res['http_status'];

        $fallbackAction = match ($httpStatus) {
            200, 201 => 'CETAK_STRUK_SEP',
            202      => 'TUNGGU_POLI_PENDING_SEP',
            409      => 'PILIH_JADWAL_LAIN',
            422      => 'ESKALASI_LOKET',
            default  => 'HUBUNGI_PETUGAS',
        };

        $payload = [
            'status'          => $res['ok'] ? 'OK' : 'ERROR',
            'http_status'     => $httpStatus,
            'fallback_action' => $fallbackAction,
            'message'         => $res['message'],
            'data'            => $res['data'] ?? [],
            'csrf_token'      => csrf_hash(),
        ];

        return $this->response->setStatusCode($httpStatus)->setJSON($payload);
    }
}
