<?php

namespace App\Filters;

use App\Models\PasienModel;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class WebAuthFilter implements FilterInterface
{
    private const IDLE_TIMEOUT_SECONDS     = 1800;  // 30 menit tidak ada aktivitas -> logout otomatis
    private const ABSOLUTE_TIMEOUT_SECONDS = 28800; // 8 jam maksimal 1 sesi

    public function before(RequestInterface $request, $arguments = null)
    {
        $session  = session();
        $loggedIn = $session->get('logged_in') === true && ! empty($session->get('user_id'));

        // 1. Belum login
        if (! $loggedIn) {
            return $this->denyUnauthorized($request, 'Silakan login terlebih dahulu.');
        }

        $now          = time();
        $lastActivity = (int) ($session->get('last_activity') ?? 0);
        $loginTime    = (int) ($session->get('login_time') ?? 0);

        // 2. Cek Idle Timeout (tidak aktif > 30 menit)
        if ($lastActivity > 0 && ($now - $lastActivity) > self::IDLE_TIMEOUT_SECONDS) {
            $session->destroy();
            return $this->denyUnauthorized($request, 'Sesi berakhir otomatis karena tidak ada aktivitas selama 30 menit.');
        }

        // 3. Cek Absolute Timeout (melewati 8 jam)
        if ($loginTime > 0 && ($now - $loginTime) > self::ABSOLUTE_TIMEOUT_SECONDS) {
            $session->destroy();
            return $this->denyUnauthorized($request, 'Batas waktu sesi 8 jam telah habis. Silakan login kembali.');
        }

        // 4. Cek real-time ke PostgreSQL (jika admin menonaktifkan akun, langsung ditendang)
        $userId   = (int) $session->get('user_id');
        $dbUser   = (new UserModel())->findSafeById($userId);
        $isActive = $dbUser && (is_bool($dbUser['status_aktif'] ?? null)
            ? $dbUser['status_aktif']
            : in_array(strtolower(trim((string) ($dbUser['status_aktif'] ?? ''))), ['t', 'true', '1', 'yes', 'on'], true));

        if (! $dbUser || ! $isActive) {
            $session->destroy();
            return $this->denyUnauthorized($request, 'Akun Anda sudah tidak aktif.');
        }

        // Sinkronkan profil & role terbaru dari DB (pertahankan pasien_id untuk PASIEN)
        $currentRole = strtoupper((string) $dbUser['kode_role']);
        $sessionUser = $session->get('user');
        $pasienId    = is_array($sessionUser) && ! empty($sessionUser['pasien_id'])
            ? (int) $sessionUser['pasien_id']
            : null;
        if ($pasienId === null && $currentRole === 'PASIEN') {
            $cleanNama = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $dbUser['nama_lengkap']));
            $pasienRow = (new PasienModel())
                ->where('status_pasien', 'AKTIF')
                ->groupStart()
                    ->where('no_rm', $dbUser['username'])
                    ->orWhere('LOWER(nama_lengkap)', strtolower((string) $dbUser['nama_lengkap']))
                    ->orWhere('LOWER(nama_lengkap)', strtolower($cleanNama))
                ->groupEnd()
                ->first();
            $pasienId = is_array($pasienRow) ? (int) $pasienRow['id'] : null;
        }

        $safeUser = [
            'id'           => (int) $dbUser['id'],
            'role_id'      => (int) $dbUser['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $dbUser['username'],
            'nama_lengkap' => $dbUser['nama_lengkap'],
            'kode_role'    => $currentRole,
            'nama_role'    => $dbUser['nama_role'] ?? $currentRole,
            'status_aktif' => true,
        ];

        $session->set([
            'user'          => $safeUser,
            'username'      => $safeUser['username'],
            'nama_lengkap'  => $safeUser['nama_lengkap'],
            'kode_role'     => $currentRole,
            'role'          => $currentRole,
            'last_activity' => $now,
        ]);

        // 5. Cek RBAC jika rute menyertakan argumen role (misal: web_auth:ADMIN,ADMISI)
        if (is_array($arguments) && ! empty($arguments)) {
            $allowedRoles = array_map(static fn ($r) => strtoupper(trim((string) $r)), $arguments);

            if (! in_array($currentRole, $allowedRoles, true)) {
                return $this->denyForbidden($request, $currentRole, $allowedRoles);
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Cegah browser menyimpan cache halaman terproteksi (tombol Back setelah Logout aman)
        $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->setHeader('Pragma', 'no-cache');
        $response->setHeader('Expires', '0');
    }

    private function isApiOrAjax(RequestInterface $request): bool
    {
        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return true;
        }
        $accept = strtolower($request->getHeaderLine('Accept'));
        $path   = ltrim($request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, strlen('index.php/'));
        }

        return str_contains($accept, 'application/json') || str_starts_with($path, 'api/');
    }

    private function denyUnauthorized(RequestInterface $request, string $message): ResponseInterface
    {
        if ($this->isApiOrAjax($request)) {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON(['success' => false, 'status' => 'UNAUTHORIZED', 'message' => $message]);
        }

        // Simpan URL tujuan GET agar setelah login otomatis kembali ke halaman itu
        if (strtoupper($request->getMethod()) === 'GET') {
            $path = ltrim($request->getUri()->getPath(), '/');
            if (str_starts_with($path, 'index.php/')) {
                $path = substr($path, strlen('index.php/'));
            }
            $target = '/' . $path;
            if ($target !== '/login' && $target !== '/logout' && $target !== '/') {
                session()->setTempdata('intended_url', $target, 300);
            }
        }

        return redirect()->to('/login')->with('error', $message);
    }

    private function denyForbidden(RequestInterface $request, string $yourRole, array $allowedRoles): ResponseInterface
    {
        if ($this->isApiOrAjax($request)) {
            return Services::response()
                ->setStatusCode(403)
                ->setJSON([
                    'success'       => false,
                    'status'        => 'FORBIDDEN',
                    'message'       => 'Peran Anda tidak memiliki izin untuk mengakses fitur ini.',
                    'your_role'     => $yourRole,
                    'allowed_roles' => $allowedRoles,
                ]);
        }

        return redirect()->to('/dashboard')->with('error', 'Akses ditolak: halaman tersebut khusus role ' . implode('/', $allowedRoles) . '.');
    }
}
