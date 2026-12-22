<?php

namespace App\Controllers\Api\Admin;

use App\Models\MonitoringReadModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class MonitoringApiController extends BaseAdminApiController
{
    public function auditLogs(): ResponseInterface
    {
        $res = (new MonitoringReadModel())->getAuditLogs($this->request->getGet());

        return $this->jsonSuccess($res);
    }

    public function bridgingLogs(): ResponseInterface
    {
        $res = (new MonitoringReadModel())->getBridgingLogs($this->request->getGet());

        return $this->jsonSuccess($res);
    }

    public function retryBridging(int $id): ResponseInterface
    {
        $res = Services::coreBridge()->triggerBridgingRetry($id);
        if (! $res['ok']) {
            return $this->jsonError($res['message'], $res['http_status'], $res['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $res['message'],
            'data'    => $res['data'] ?? [],
        ], $res['http_status']);
    }
}
