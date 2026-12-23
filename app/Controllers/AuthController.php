<?php

namespace App\Controllers;

use App\Models\PasienModel;
use App\Models\UserModel;
use App\Services\AuditTrailService;
use Config\Services;

class AuthController extends BaseController
{
    private const MAX_ATTEMPTS  = 5;
    private const DECAY_SECONDS = 60;

    public function loginForm()
    {
        return $this->login();
    }

    public function login()
    {
        if (session()->get('logged_in') === true && ! empty(session()->get('user_id'))) {
            return redirect()->to($this->defaultRedirectByRole((string) session()->get('kode_role')));
        }

        return view('auth/login', [
            'title' => 'Login SIMRS-REG',
        ]);
    }

    public function attemptLogin()
    {
        $rules = [
            'username' => 'required|min_length[3]|max_length[50]',
            'password' => 'required|min_length[6]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Username dan password wajib diisi dengan benar.');
        }

        $username  = trim((string) $this->request->getPost('username'));
        $password  = (string) $this->request->getPost('password');
        $ipAddress = $this->request->getIPAddress();

        // 1. Proteksi Brute-Force (maks 5 percobaan per 60 detik per IP + username)
        $throttler   = Services::throttler();
        $throttleKey = 'weblogin_' . md5($ipAddress . '_' . strtolower($username));
        if ($throttler->check($throttleKey, self::MAX_ATTEMPTS, self::DECAY_SECONDS) === false) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan login. Tunggu 1 menit.');
        }

        // 2. Verifikasi ke PostgreSQL (JOIN roles -> ambil kode_role & nama_role)
        $userModel = new UserModel();
        $user      = $userModel->findForAuth($username);

        if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Username atau password salah.');
        }

        // 3. Cek status_aktif (aman untuk boolean PostgreSQL 't'/'f' maupun true/false)
        $isActive = is_bool($user['status_aktif'] ?? null)
            ? $user['status_aktif']
            : in_array(strtolower(trim((string) ($user['status_aktif'] ?? ''))), ['t', 'true', '1', 'yes', 'on'], true);
        if (! $isActive) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Akun Anda dinonaktifkan. Hubungi Admin SIMRS.');
        }

        // 4. Update last_login_at
        $nowSql = date('Y-m-d H:i:s');
        $userModel->update((int) $user['id'], ['last_login_at' => $nowSql]);

        // 5. Regenerate Session ID (WAJIB untuk cegah Session Fixation)
        $session = session();
        $session->regenerate(true);

        $kodeRole = strtoupper((string) $user['kode_role']);
        $pasienId = ! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null;
        if ($pasienId === null && $kodeRole === 'PASIEN') {
            $cleanNama = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $user['nama_lengkap']));
            $pasienRow = (new PasienModel())
                ->where('status_pasien', 'AKTIF')
                ->groupStart()
                    ->where('no_rm', $user['username'])
                    ->orWhere('LOWER(nama_lengkap)', strtolower((string) $user['nama_lengkap']))
                    ->orWhere('LOWER(nama_lengkap)', strtolower($cleanNama))
                ->groupEnd()
                ->first();
            $pasienId = is_array($pasienRow) ? (int) $pasienRow['id'] : null;
        }

        $safeUser = [
            'id'           => (int) $user['id'],
            'role_id'      => (int) $user['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'kode_role'    => $kodeRole,
            'nama_role'    => $user['nama_role'] ?? $kodeRole,
            'status_aktif' => true,
        ];

        $nowTs = time();
        $session->set([
            'logged_in'     => true,
            'user'          => $safeUser,
            'user_id'       => $safeUser['id'],
            'username'      => $safeUser['username'],
            'nama_lengkap'  => $safeUser['nama_lengkap'],
            'kode_role'     => $safeUser['kode_role'],
            'role'          => $safeUser['kode_role'],
            'login_time'    => $nowTs,
            'last_activity' => $nowTs,
        ]);

        // 6. Catat ke Audit Trail PMK 24/2022
        (new AuditTrailService())->record(
            $safeUser['id'],
            'LOGIN',
            'users',
            $safeUser['id'],
            null,
            ['channel' => 'WEB_SESSION', 'username' => $safeUser['username'], 'kode_role' => $safeUser['kode_role']],
            $ipAddress
        );

        // Arahkan kembali ke URL tujuan semula jika sempat terpotong redirect (cegah open redirect '//')
        $intended = $session->getTempdata('intended_url');
        if (is_string($intended) && str_starts_with($intended, '/') && ! str_starts_with($intended, '//')) {
            return redirect()->to($intended);
        }

        return redirect()->to($this->defaultRedirectByRole($safeUser['kode_role']))
            ->with('success', 'Selamat datang, ' . $safeUser['nama_lengkap'] . '.');
    }

    public function logout()
    {
        $session = session();
        $userId  = (int) ($session->get('user_id') ?? 0);
        $uname   = (string) ($session->get('username') ?? '');

        if ($userId > 0) {
            (new AuditTrailService())->record(
                $userId,
                'LOGOUT',
                'users',
                $userId,
                null,
                ['channel' => 'WEB_SESSION', 'username' => $uname],
                $this->request->getIPAddress()
            );
        }

        $session->remove([
            'logged_in', 'user', 'user_id', 'username',
            'nama_lengkap', 'kode_role', 'role', 'login_time', 'last_activity',
        ]);
        $session->destroy();

        return redirect()->to('/login')->with('success', 'Anda telah keluar dengan aman.');
    }

    /**
     * Endpoint diagnostik status session (GET /api/session/status)
     */
    public function sessionStatus()
    {
        $session  = session();
        $loggedIn = $session->get('logged_in') === true && ! empty($session->get('user_id'));

        if (! $loggedIn) {
            return $this->response->setStatusCode(401)->setJSON([
                'authenticated' => false,
                'message'       => 'Sesi tidak aktif atau sudah berakhir.',
            ]);
        }

        $now          = time();
        $lastActivity = (int) ($session->get('last_activity') ?? $now);
        $loginTime    = (int) ($session->get('login_time') ?? $now);

        return $this->response->setJSON([
            'authenticated'           => true,
            'user'                    => $session->get('user'),
            'idle_remaining_seconds'  => max(0, 1800 - ($now - $lastActivity)),
            'shift_remaining_seconds' => max(0, 28800 - ($now - $loginTime)),
        ]);
    }

    private function defaultRedirectByRole(string $role): string
    {
        return match (strtoupper($role)) {
            'APM_KIOSK' => '/apm',
            'ADMISI'    => '/admisi',
            default     => '/dashboard',
        };
    }
}
