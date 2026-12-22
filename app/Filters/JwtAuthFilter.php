<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class JwtAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $authHeader = $request->getHeaderLine('Authorization');

        if (! preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'UNAUTHORIZED',
                    'message' => 'Token autentikasi tidak ditemukan. Sertakan header Authorization: Bearer <token>.',
                ]);
        }

        $authService = new AuthService();
        $user        = $authService->verifyToken(trim($matches[1]));

        if (! $user) {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'UNAUTHORIZED',
                    'message' => 'Token tidak valid, sudah kedaluwarsa, atau akun dinonaktifkan.',
                ]);
        }

        AuthContext::setUser($user);
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        AuthContext::clear();
    }
}
