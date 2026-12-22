<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Services\RegistrationService;

class RegistrationController extends BaseController
{
    protected RegistrationService $registrationService;

    public function __construct()
    {
        $this->registrationService = new RegistrationService();
    }

    
    public function create()
    {
        $payload = $this->request->getJSON(true) ?? $this->request->getPost();
        $user    = AuthContext::user();

        $result = $this->registrationService->createBooking(
            $payload,
            $user,
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

    
    public function index()
    {
        $query  = $this->request->getGet();
        $result = $this->registrationService->listBookings($query);

        return $this->response->setJSON($result);
    }

    
    public function show(string $kodeBooking)
    {
        $data = $this->registrationService->findByKodeBooking($kodeBooking);

        if (! $data) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => 'Kode booking tidak ditemukan.',
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'data'    => $data,
        ]);
    }

    
    public function checkIn(string $kodeBooking)
    {
        $payload             = $this->request->getJSON(true) ?? [];
        $simulateBpjsPending = filter_var($payload['simulate_bpjs_pending'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $result = $this->registrationService->checkIn(
            $kodeBooking,
            AuthContext::user(),
            $this->request->getIPAddress(),
            $simulateBpjsPending
        );

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

    
    public function cancel(string $kodeBooking)
    {
        $payload        = $this->request->getJSON(true) ?? $this->request->getPost();
        $alasanBatal    = (string) ($payload['alasan_batal'] ?? '');
        $verifikasiNoRm = isset($payload['no_rm']) ? (string) $payload['no_rm'] : null;

        $result = $this->registrationService->cancelBooking(
            $kodeBooking,
            $alasanBatal,
            AuthContext::user(),
            $this->request->getIPAddress(),
            $verifikasiNoRm
        );

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

    
    public function updateStatus(string $kodeBooking)
    {
        $payload      = $this->request->getJSON(true) ?? [];
        $targetStatus = (string) ($payload['status_antrean'] ?? '');

        $result = $this->registrationService->transitionStatus(
            $kodeBooking,
            $targetStatus,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

}
