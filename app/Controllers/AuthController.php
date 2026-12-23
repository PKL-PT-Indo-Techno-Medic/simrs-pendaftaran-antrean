<?php

namespace App\Controllers;

use App\Models\UserModel;
use Config\Services;

class AuthController extends BaseController
{
    public function loginForm()
    {
        if (session()->get('user')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login', [
            'title' => 'Login SIMRS-REG',
        ]);
    }

    public function attemptLogin()
    {
        $username = trim((string) $this->request->getPost('username'));
        $password = (string) $this->request->getPost('password');

        // Rate limiting brute-force login (5 percobaan per menit per IP + username)
        $throttler   = Services::throttler();
        $throttleKey = 'login_' . md5($this->request->getIPAddress() . '|' . strtolower($username));
        if (! $throttler->check($throttleKey, 5, MINUTE)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan login. Silakan tunggu 1 menit sebelum mencoba lagi.');
        }

        if ($username === '' || $password === '') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Username dan kata sandi wajib diisi.');
        }

        $userModel = new UserModel();
        $user      = $userModel->findForAuth($username);

        if (! $user || ! password_verify($password, (string) $user['password_hash'])) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Username atau kata sandi tidak valid.');
        }

        $isActive = (bool) ($user['status_aktif'] ?? false);
        if (! $isActive) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Akun Anda sedang dinonaktifkan. Hubungi Administrator.');
        }

        // Regenerate session ID untuk mencegah session fixation
        $session = session();
        $session->regenerate(true);

        $userModel->update((int) $user['id'], [
            'last_login_at' => date('Y-m-d H:i:s'),
        ]);

        $pasienId = ! empty($user['pasien_id']) ? (int) $user['pasien_id'] : null;
        if ($pasienId === null && strtoupper((string) ($user['kode_role'] ?? '')) === 'PASIEN') {
            $cleanNama = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $user['nama_lengkap']));
            $pasienRow = model('PasienModel')
                ->where('status_pasien', 'AKTIF')
                ->groupStart()
                    ->where('no_rm', $user['username'])
                    ->orWhere('LOWER(nama_lengkap)', strtolower((string) $user['nama_lengkap']))
                    ->orWhere('LOWER(nama_lengkap)', strtolower($cleanNama))
                ->groupEnd()
                ->first();
            $pasienId = $pasienRow ? (int) $pasienRow['id'] : null;
        }

        $session->set('user', [
            'id'           => (int) $user['id'],
            'role_id'      => (int) $user['role_id'],
            'pasien_id'    => $pasienId,
            'username'     => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'kode_role'    => $user['kode_role'],
            'nama_role'    => $user['nama_role'],
        ]);
        $session->set('last_activity', time());

        return redirect()->to('/dashboard')->with('success', 'Selamat datang, ' . $user['nama_lengkap'] . '.');
    }

    public function logout()
    {
        $session = session();
        $session->destroy();

        return redirect()->to('/login')->with('success', 'Anda telah keluar dari sistem.');
    }
}
