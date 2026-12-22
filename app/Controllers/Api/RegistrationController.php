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
}
