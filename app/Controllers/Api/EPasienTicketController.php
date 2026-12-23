<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\RegistrationService;

class EPasienTicketController extends BaseController
{
    protected RegistrationService $registrationService;

    public function __construct()
    {
        $this->registrationService = new RegistrationService();
    }

    /**
     * GET /api/e-pasien/tiket-aktif?kode_booking=...&pasien_id=...&no_rm=...
     * GET /api/v1/registrations/(:segment)/live-status
     * Mengembalikan detail tiket + urutan antrean real-time (untuk polling 10 detik).
     */
    public function activeTicket(string $routeKodeBooking = '')
    {
        $kodeBooking = trim($routeKodeBooking !== '' ? $routeKodeBooking : (string) ($this->request->getGet('kode_booking') ?? ''));
        $pasienId    = (int) ($this->request->getGet('pasien_id') ?? 0);
        $noRm        = trim((string) ($this->request->getGet('no_rm') ?? ''));

        // Ambil identitas dari session web jika pasien login lewat /login
        $sessionUser = session()->get('user');
        if ($pasienId <= 0 && $noRm === '' && is_array($sessionUser) && ! empty($sessionUser['pasien_id'])) {
            $pasienId = (int) $sessionUser['pasien_id'];
        }
        $namaHint = is_array($sessionUser)
            ? (string) ($sessionUser['nama_lengkap'] ?? $sessionUser['name'] ?? '')
            : (string) (session()->get('nama_lengkap') ?? '');

        // 1. Jika kode_booking spesifik diminta -> kembalikan detail + posisi real-time-nya
        if ($kodeBooking !== '') {
            $ticket = $this->registrationService->getLiveTicketByKodeBooking($kodeBooking);
            if (! $ticket) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Kode booking tidak ditemukan.',
                ]);
            }

            $list = $this->registrationService->getLatestActiveBookingsForPatient(
                $pasienId > 0 ? $pasienId : null,
                $noRm !== '' ? $noRm : null,
                $namaHint !== '' ? $namaHint : null
            );

            return $this->response->setJSON([
                'success' => true,
                'data'    => $ticket,
                'list'    => $list,
            ]);
        }

        // 2. Jika belum ada kode_booking di parameter -> cari otomatis tiket aktif terbaru pasien ini
        $list = $this->registrationService->getLatestActiveBookingsForPatient(
            $pasienId > 0 ? $pasienId : null,
            $noRm !== '' ? $noRm : null,
            $namaHint !== '' ? $namaHint : null
        );

        return $this->response->setJSON([
            'success' => true,
            'data'    => $list[0] ?? null,
            'list'    => $list,
        ]);
    }
}
