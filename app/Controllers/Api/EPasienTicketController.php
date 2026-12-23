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
        $sessionUser = session()->get('user');
        $role        = is_array($sessionUser) ? strtoupper((string) ($sessionUser['kode_role'] ?? '')) : '';

        if ($role === 'PASIEN') {
            $pasienId = is_array($sessionUser) ? (int) ($sessionUser['pasien_id'] ?? 0) : 0;
            if ($pasienId <= 0) {
                return $this->response->setStatusCode(401)->setJSON([
                    'success' => false,
                    'status'  => 'error',
                    'message' => 'Identitas pasien pada sesi tidak ditemukan. Silakan login ulang.',
                ]);
            }
            $noRm = '';
        } else {
            $pasienId = (int) ($this->request->getGet('pasien_id') ?? (is_array($sessionUser) ? ($sessionUser['pasien_id'] ?? 0) : 0));
            $noRm     = trim((string) ($this->request->getGet('no_rm') ?? ''));
        }

        // 1. Jika kode_booking spesifik diminta -> kembalikan detail + posisi real-time-nya
        if ($kodeBooking !== '') {
            $ticket = $this->registrationService->getLiveTicketByKodeBooking($kodeBooking);
            if (! $ticket || ($role === 'PASIEN' && (int) ($ticket['pasien_id'] ?? 0) !== $pasienId)) {
                return $this->response->setStatusCode(404)->setJSON([
                    'success' => false,
                    'message' => 'Kode booking tidak ditemukan.',
                ]);
            }

            $list = $this->registrationService->getLatestActiveBookingsForPatient(
                $pasienId > 0 ? $pasienId : null,
                $noRm !== '' ? $noRm : null
            );

            return $this->response->setJSON([
                'success' => true,
                'data'    => $ticket,
                'list'    => $list,
            ]);
        }

        // 2. Jika belum ada kode_booking di parameter -> cari otomatis tiket aktif terbaru pasien ini (ketat pasien_id / no_rm)
        $list = $this->registrationService->getLatestActiveBookingsForPatient(
            $pasienId > 0 ? $pasienId : null,
            $noRm !== '' ? $noRm : null
        );

        return $this->response->setJSON([
            'success' => true,
            'data'    => $list[0] ?? null,
            'list'    => $list,
        ]);
    }
}
