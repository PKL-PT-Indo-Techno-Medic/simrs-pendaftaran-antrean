<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Filter Autentikasi & Session Timeout (NFR-03 / NFR-04).
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $user    = $session->get('user');

        if (! is_array($user) || empty($user['id'])) {
            return $this->unauthenticatedResponse($request, 'Silakan login terlebih dahulu.');
        }

        $timeout     = config('Session')->expiration ?: 7200;
        $lastActive  = (int) ($session->get('last_activity') ?? 0);
        if ($lastActive > 0 && (time() - $lastActive) > $timeout) {
            $session->destroy();

            return $this->unauthenticatedResponse($request, 'Sesi Anda telah berakhir. Silakan login kembali.');
        }

        // Verifikasi akun masih aktif di database
        $dbUser = (new UserModel())->findSafeById((int) $user['id']);
        $isActive = $dbUser ? (bool) ($dbUser['status_aktif'] ?? false) : false;
        if (! $dbUser || ! $isActive) {
            $session->destroy();

            return $this->unauthenticatedResponse($request, 'Akun tidak aktif atau telah dinonaktifkan.');
        }

        $pasienId = ! empty($dbUser['pasien_id'])
            ? (int) $dbUser['pasien_id']
            : (! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null);
        if ($pasienId === null && strtoupper((string) ($dbUser['kode_role'] ?? '')) === 'PASIEN') {
            $pasienRow = model('PasienModel')
                ->where('status_pasien', 'AKTIF')
                ->groupStart()
                    ->where('no_rm', $dbUser['username'])
                    ->orWhere('LOWER(nama_lengkap)', strtolower((string) $dbUser['nama_lengkap']))
                ->groupEnd()
                ->first();
            $pasienId = $pasienRow ? (int) $pasienRow['id'] : null;
        }

        // Segarkan data role/nama dan last_activity
        $session->set('user', [
            'id'           => (int) $dbUser['id'],
            'role_id'      => (int) $dbUser['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $dbUser['username'],
            'nama_lengkap' => $dbUser['nama_lengkap'],
            'kode_role'    => $dbUser['kode_role'],
            'nama_role'    => $dbUser['nama_role'],
        ]);
        $session->set('last_activity', time());

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function unauthenticatedResponse(RequestInterface $request, string $message): ResponseInterface
    {
        $path = trim($request->getUri()->getPath(), '/');
        if ($request->isAJAX() || str_starts_with($path, 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'ERROR',
                    'message' => $message,
                ]);
        }

        return redirect()->to('/login')->with('error', $message);
    }
}
