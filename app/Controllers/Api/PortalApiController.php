<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Services\PortalCatalogService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class PortalApiController extends BaseAdminApiController
{
    /**
     * Katalog slot kuota real-time (validasi H-30 / H-5 & cut-off H-0).
     */
    public function slots(): ResponseInterface
    {
        $tgl        = trim((string) ($this->request->getGet('tgl_periksa') ?? date('Y-m-d')));
        $penjaminId = (int) ($this->request->getGet('penjamin_id') ?? 0);
        $zonaRaw    = $this->request->getGet('zona');
        $poliRaw    = $this->request->getGet('poli_id');

        $zona   = is_numeric($zonaRaw) ? (int) $zonaRaw : null;
        $poliId = is_numeric($poliRaw) ? (int) $poliRaw : null;

        $result = (new PortalCatalogService())->getAvailableSlots($tgl, $penjaminId, $zona, $poliId);

        return $this->jsonSuccess($result);
    }

    /**
     * Ajukan reservasi daring E-Pasien -> diteruskan ke RegistrationService::createBooking() (Dev 1).
     */
    public function booking(): ResponseInterface
    {
        $raw  = $this->getPayload();
        $user = session()->get('user') ?? [];
        $role = strtoupper((string) ($user['kode_role'] ?? ''));

        // Strict Anti-IDOR: akun PASIEN hanya boleh mendaftarkan dirinya sendiri
        if ($role === 'PASIEN') {
            $pasienId = (int) ($user['pasien_id'] ?? 0);
            if ($pasienId <= 0) {
                return $this->jsonError('Akun Anda belum tertaut ke No. RM pasien. Hubungi Loket Admisi.', 422);
            }
        } else {
            $pasienId = (int) ($raw['pasien_id'] ?? ($user['pasien_id'] ?? 0));
        }

        $jadwalId   = (int) ($raw['jadwal_dokter_id'] ?? 0);
        $penjaminId = (int) ($raw['penjamin_id'] ?? 0);
        $tglPeriksa = trim((string) ($raw['tgl_periksa'] ?? ''));

        if ($pasienId <= 0 || $jadwalId <= 0 || $penjaminId <= 0 || $tglPeriksa === '') {
            return $this->jsonError('Data pendaftaran (pasien, jadwal, penjamin, tanggal) wajib lengkap.', 422);
        }

        $catalog = (new PortalCatalogService())->getAvailableSlots($tglPeriksa, $penjaminId);
        if (! $catalog['window_valid']) {
            return $this->jsonError((string) $catalog['window_message'], 422);
        }

        $selectedSlot = null;
        foreach ($catalog['slots'] as $slot) {
            if ((int) $slot['jadwal_dokter_id'] === $jadwalId) {
                $selectedSlot = $slot;
                break;
            }
        }

        if (! $selectedSlot) {
            return $this->jsonError('Slot kuota untuk jadwal & tanggal tersebut belum tersedia.', 404);
        }

        if (! $selectedSlot['bisa_daftar']) {
            return $this->jsonError('Pendaftaran tidak dapat dilanjutkan: ' . ($selectedSlot['alasan_tutup'] ?? 'Slot tertutup.'), 409);
        }

        $payload = [
            'pasien_id'        => $pasienId,
            'jadwal_dokter_id' => $jadwalId,
            'penjamin_id'      => $penjaminId,
            'tgl_periksa'      => $tglPeriksa,
            'kanal'            => 'EPASIEN',
            'no_rujukan'       => trim((string) ($raw['no_rujukan'] ?? '')) ?: null,
            'estimasi_jam'     => $selectedSlot['estimasi_jam'],
        ];

        try {
            $res = Services::coreBridge()->forwardPortalBooking($payload);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (
                str_contains($msg, '23505')
                || str_contains($msg, 'sudah terdaftar aktif')
                || str_contains($msg, 'uq_reg_pasien_kuota_aktif')
            ) {
                $cleanMsg = preg_replace('/^.*ERROR:\s*/s', '', $msg);
                $cleanMsg = trim(explode("\n", (string) $cleanMsg)[0]);

                return $this->jsonError($cleanMsg !== '' ? $cleanMsg : 'Anda sudah memiliki pendaftaran aktif pada tanggal tersebut.', 409);
            }

            return $this->jsonError('Terjadi kesalahan saat memproses pendaftaran: ' . $msg, 500);
        }

        if (! $res['ok']) {
            return $this->jsonError($res['message'], $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $res['message'],
            'data'    => $res['data'] ?? [],
        ], $res['http_status']);
    }

    /**
     * Cek status reservasi berdasarkan Kode Booking (dengan proteksi pemilik untuk role PASIEN).
     */
    public function status(): ResponseInterface
    {
        $kodeBooking = strtoupper(trim((string) ($this->request->getGet('kode_booking') ?? '')));
        if ($kodeBooking === '') {
            return $this->jsonError('Kode booking wajib diisi.', 422);
        }

        $user          = session()->get('user') ?? [];
        $ownerPasienId = strtoupper((string) ($user['kode_role'] ?? '')) === 'PASIEN'
            ? (int) ($user['pasien_id'] ?? 0)
            : null;

        if ($ownerPasienId === 0) {
            return $this->jsonError('Akun pasien belum tertaut ke No. RM.', 422);
        }

        $res = Services::coreBridge()->lookupBookingStatus($kodeBooking, $ownerPasienId);
        if (! $res['ok']) {
            return $this->jsonError($res['message'], $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $res['message'],
            'data'    => $res['data'] ?? [],
        ], $res['http_status']);
    }

    /**
     * Pembatalan reservasi mandiri (wajib alasan_batal, meneruskan ke cancelBooking() Dev 1).
     */
    public function cancel(): ResponseInterface
    {
        $raw         = $this->getPayload();
        $kodeBooking = strtoupper(trim((string) ($raw['kode_booking'] ?? '')));
        $alasanBatal = trim((string) ($raw['alasan_batal'] ?? ''));

        if ($kodeBooking === '' || $alasanBatal === '') {
            return $this->jsonError('Kode booking dan alasan pembatalan wajib diisi.', 422);
        }

        $user          = session()->get('user') ?? [];
        $ownerPasienId = strtoupper((string) ($user['kode_role'] ?? '')) === 'PASIEN'
            ? (int) ($user['pasien_id'] ?? 0)
            : null;

        if ($ownerPasienId === 0) {
            return $this->jsonError('Akun pasien belum tertaut ke No. RM.', 422);
        }

        $res = Services::coreBridge()->forwardCancelBooking($kodeBooking, $alasanBatal, $ownerPasienId);
        if (! $res['ok']) {
            return $this->jsonError($res['message'], $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $res['message'],
            'data'    => $res['data'] ?? [],
        ], $res['http_status']);
    }
}
