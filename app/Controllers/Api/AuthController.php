<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Models\AuditLogModel;
use App\Services\AuditTrailService;
use App\Services\AuthService;

class AuthController extends BaseController
{
    public function login()
    {
        $payload  = $this->request->getJSON(true) ?? $this->request->getPost();
        $username = (string) ($payload['username'] ?? '');
        $password = (string) ($payload['password'] ?? '');

        if ($username === '' || $password === '') {
            return $this->response->setStatusCode(422)->setJSON([
                'status'  => 'VALIDATION_ERROR',
                'message' => 'Username dan password wajib diisi!',
            ]);
        }

        $authService = new AuthService();
        $result      = $authService->attemptLogin($username, $password, $this->request->getIPAddress());

        return $this->response->setStatusCode($result['http_status'])->setJSON($result);
    }

    public function me()
    {
        return $this->response->setJSON([
            'status' => 'OK',
            'user'   => AuthContext::user(),
        ]);
    }

    public function logout()
    {
        $auditService = new AuditTrailService();
        $user         = AuthContext::user();

        $auditService->record(
            (int) $user['id'],
            'LOGOUT',
            'users',
            (int) $user['id'],
            null,
            ['username' => $user['username']],
            $this->request->getIPAddress()
        );

        return $this->response->setJSON([
            'status'  => 'OK',
            'message' => 'Logout tercatat di audit log. Hapus token di sisi klien.',
        ]);
    }

    /**
     * Endpoint uji khusus ADMIN: cek catatan audit_logs terbaru (ter-pagination).
     */
    public function recentAuditLogs()
    {
        $auditModel = new AuditLogModel();
        $logs       = $auditModel->orderBy('id', 'DESC')->findAll(20);

        return $this->response->setJSON([
            'status' => 'OK',
            'total'  => count($logs),
            'data'   => $logs,
        ]);
    }
}
