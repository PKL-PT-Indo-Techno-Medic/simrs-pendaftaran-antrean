<?php

namespace App\Services;

use App\Models\UserModel;
use Config\Services;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

class AuthService
{
    protected UserModel $userModel;
    protected AuditTrailService $auditService;

    // Maksimal 5 kali percobaan gagal per 60 detik (Anti Brute-Force)
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const DECAY_SECONDS      = 60;

    public function __construct()
    {
        $this->userModel    = new UserModel();
        $this->auditService = new AuditTrailService();
    }

    public static function hashPassword(string $plainPassword): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($plainPassword, $algo);
    }

    /**
     * Proses autentikasi lengkap dengan rate limit, verifikasi hash, dan penerbitan JWT.
     */
    public function attemptLogin(string $username, string $password, string $ipAddress): array
    {
        // Cek Brute-Force Rate Limiter (kombinasi IP + username)
        $throttler   = Services::throttler();
        $throttleKey = 'login_' . md5($ipAddress . '_' . strtolower(trim($username)));

        if ($throttler->check($throttleKey, self::MAX_LOGIN_ATTEMPTS, self::DECAY_SECONDS) === false) {
            return [
                'success'     => false,
                'http_status' => 429,
                'message'     => 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.',
            ];
        }

        // Cari akun beserta perannya
        $user = $this->userModel->findWithRoleByUsername(trim($username));

        if (! $user || ! password_verify($password, $user['password_hash'])) {
            return [
                'success'     => false,
                'http_status' => 401,
                'message'     => 'Username atau password salah.',
            ];
        }

        // Pastikan akun aktif (aman untuk boolean PostgreSQL 't'/'f' maupun true/false)
        if (! $this->isUserActive($user['status_aktif'])) {
            return [
                'success'     => false,
                'http_status' => 403,
                'message'     => 'Akun Anda sedang dinonaktifkan. Hubungi Admin SIMRS.',
            ];
        }

        // Perbarui waktu login terakhir
        $now = date('Y-m-d H:i:s');
        $this->userModel->update($user['id'], ['last_login_at' => $now]);

        // Terbitkan JWT Token dengan masa berlaku ketat (Timeout)
        $ttl     = (int) (env('JWT_TTL_SECONDS') ?: 3600);
        $issuedAt = time();
        $expiresAt = $issuedAt + $ttl;

        $payload = [
            'iss'       => env('app.baseURL', 'simrs-reg-titik1'),
            'iat'       => $issuedAt,
            'exp'       => $expiresAt,
            'sub'       => (int) $user['id'],
            'username'  => $user['username'],
            'kode_role' => $user['kode_role'],
        ];

        $token = JWT::encode($payload, $this->getJwtSecret(), 'HS256');

        // Catat ke Audit Trail (password otomatis ter-masking jika ikut lewat)
        $this->auditService->record(
            (int) $user['id'],
            'LOGIN',
            'users',
            (int) $user['id'],
            null,
            [
                'username'  => $user['username'],
                'kode_role' => $user['kode_role'],
                'login_at'  => $now,
            ],
            $ipAddress
        );

        return [
            'success'     => true,
            'http_status' => 200,
            'data'        => [
                'access_token' => $token,
                'token_type'   => 'Bearer',
                'expires_in'   => $ttl,
                'user'         => [
                    'id'           => (int) $user['id'],
                    'username'     => $user['username'],
                    'nama_lengkap' => $user['nama_lengkap'],
                    'kode_role'    => $user['kode_role'],
                    'nama_role'    => $user['nama_role'],
                ],
            ],
        ];
    }

    /**
     * Validasi Bearer Token JWT dan kembalikan data user aktif dari database.
     */
    public function verifyToken(string $jwt): ?array
    {
        try {
            $decoded = JWT::decode($jwt, new Key($this->getJwtSecret(), 'HS256'));
            $user    = $this->userModel->findWithRoleById((int) $decoded->sub);

            if (! $user || ! $this->isUserActive($user['status_aktif'])) {
                return null;
            }

            return $user;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function isUserActive(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['t', 'true', '1', 'yes', 'on'], true);
    }

    private function getJwtSecret(): string
    {
        $secret = (string) env('JWT_SECRET', '');
        if (strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET pada file .env wajib diisi minimal 32 karakter.');
        }

        return $secret;
    }
}
