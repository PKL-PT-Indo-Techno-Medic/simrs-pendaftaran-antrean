<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class RbacFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $currentRole  = AuthContext::role();
        $allowedRoles = is_array($arguments) ? array_map('strtoupper', $arguments) : [];

        if (! $currentRole || ! in_array(strtoupper($currentRole), $allowedRoles, true)) {
            return Services::response()
                ->setStatusCode(403)
                ->setJSON([
                    'status'        => 'FORBIDDEN',
                    'message'       => 'Akses ditolak. Anda tidak memiliki izin untuk fitur ini.',
                    'your_role'     => $currentRole,
                    'allowed_roles' => $allowedRoles,
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak ada aksi tambahan
    }
}
