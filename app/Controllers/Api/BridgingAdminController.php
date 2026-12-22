<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Services\BridgingRetryService;

class BridgingAdminController extends BaseController
{
    protected BridgingRetryService $retryService;

    public function __construct()
    {
        $this->retryService = new BridgingRetryService();
    }

    /**
     * GET /api/v1/admin/bridging-logs
     * Paginated & Multi-Filter untuk Dashboard Monitoring Dev 2.
     */
    public function index()
    {
        $res = $this->retryService->listBridgingLogs($this->request->getGet());
        return $this->response->setJSON($res);
    }

    /**
     * POST /api/v1/admin/bridging-logs/{id}/retry
     * Pemicu Manual Retry 1 log spesifik oleh ADMIN.
     */
    public function retrySingle(int $id)
    {
        $res = $this->retryService->manualRetryById(
            $id,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * POST /api/v1/admin/bridging/retry-batch
     * Pemicu Batch Retry seluruh antrean PENDING dari Dashboard Admin.
     */
    public function retryBatch()
    {
        $payload       = $this->request->getJSON(true) ?? [];
        $ignoreBackoff = filter_var($payload['force'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $res = $this->retryService->runRetryBatch(
            5,
            $ignoreBackoff,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }
}
