<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Middleware RBAC berbasis Role untuk 4 peran (ADMIN, ADMISI, APM_KIOSK, PASIEN).
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user         = session()->get('user');
        $allowedRoles = is_array($arguments) ? array_map('strtoupper', $arguments) : [];
        $userRole     = strtoupper((string) ($user['kode_role'] ?? ''));

        if ($userRole === '' || ($allowedRoles !== [] && ! in_array($userRole, $allowedRoles, true))) {
            $path = trim($request->getUri()->getPath(), '/');
            if ($request->isAJAX() || str_starts_with($path, 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 'ERROR',
                        'message' => 'Akses ditolak. Peran Anda tidak memiliki izin untuk aksi ini.',
                    ]);
            }

            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403', [
                    'message' => 'Akses ditolak. Halaman ini khusus untuk peran: ' . implode(', ', $allowedRoles),
                ]));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
