<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Services\PatientMergeService;

class PatientController extends BaseController
{
    protected PatientMergeService $mergeService;

    public function __construct()
    {
        $this->mergeService = new PatientMergeService();
    }

    
    public function merge()
    {
        $payload     = $this->request->getJSON(true) ?? $this->request->getPost();
        $sourceId    = (int) ($payload['source_pasien_id'] ?? 0);
        $targetId    = (int) ($payload['target_pasien_id'] ?? 0);
        $alasanMerge = (string) ($payload['alasan_merge'] ?? '');

        $result = $this->mergeService->mergePatient(
            $sourceId,
            $targetId,
            $alasanMerge,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

    
    public function show(int $id)
    {
        $data = $this->mergeService->getPatientDetail($id);
        if (! $data) {
            return $this->response->setStatusCode(404)->setJSON([
                'success' => false,
                'message' => 'Pasien tidak ditemukan.',
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'data'    => $data,
        ]);
    }
}
