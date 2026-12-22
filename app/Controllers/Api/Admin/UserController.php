<?php

namespace App\Controllers\Api\Admin;

use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class UserController extends BaseAdminApiController
{
    public function roles(): ResponseInterface
    {
        $roles = (new RoleModel())->orderBy('id', 'ASC')->findAll();

        return $this->jsonSuccess(['data' => $roles]);
    }

    public function index(): ResponseInterface
    {
        $result = (new UserModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function create(): ResponseInterface
    {
        $raw = $this->getPayload();

        $input = [
            'username'     => strtolower(trim((string) ($raw['username'] ?? ''))),
            'nama_lengkap' => trim((string) ($raw['nama_lengkap'] ?? '')),
            'role_id'      => (int) ($raw['role_id'] ?? 0),
            'password'     => (string) ($raw['password'] ?? ''),
            'status_aktif' => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : true,
        ];

        $rules = [
            'username'     => 'required|min_length[3]|max_length[60]|alpha_dash|is_unique[users.username]',
            'nama_lengkap' => 'required|max_length[150]',
            'role_id'      => 'required|integer|is_not_unique[roles.id]',
            'password'     => 'required|min_length[8]|max_length[128]',
        ];

        $validation = Services::validation();
        $validation->setRules($rules);

        if (! $validation->run($input)) {
            return $this->jsonError('Validasi pengguna gagal.', 422, $validation->getErrors());
        }

        $model = new UserModel();
        $id    = $model->insert([
            'role_id'       => $input['role_id'],
            'username'      => $input['username'],
            'nama_lengkap'  => $input['nama_lengkap'],
            'password_hash' => password_hash($input['password'], PASSWORD_ARGON2ID),
            'status_aktif'  => $input['status_aktif'],
        ], true);

        return $this->jsonSuccess([
            'message' => 'Pengguna berhasil ditambahkan.',
            'data'    => $model->findSafeById((int) $id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new UserModel();
        $existing = $model->findSafeById($id);
        if (! $existing) {
            return $this->jsonError('Pengguna tidak ditemukan.', 404);
        }

        $raw         = $this->getPayload();
        $currentUser = session()->get('user');

        $input = [
            'username'     => strtolower(trim((string) ($raw['username'] ?? $existing['username']))),
            'nama_lengkap' => trim((string) ($raw['nama_lengkap'] ?? $existing['nama_lengkap'])),
            'role_id'      => (int) ($raw['role_id'] ?? $existing['role_id']),
            'status_aktif' => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : (bool) $existing['status_aktif'],
        ];

        // Cegah admin menonaktifkan atau menurunkan role akunnya sendiri
        if ((int) ($currentUser['id'] ?? 0) === $id) {
            if (! $input['status_aktif']) {
                return $this->jsonError('Anda tidak dapat menonaktifkan akun Anda sendiri.', 422);
            }
            if ((int) $existing['role_id'] !== $input['role_id']) {
                return $this->jsonError('Anda tidak dapat mengubah peran akun Anda sendiri.', 422);
            }
        }

        $rules = [
            'username'     => "required|min_length[3]|max_length[60]|alpha_dash|is_unique[users.username,id,{$id}]",
            'nama_lengkap' => 'required|max_length[150]',
            'role_id'      => 'required|integer|is_not_unique[roles.id]',
        ];

        $validation = Services::validation();
        $validation->setRules($rules);

        if (! $validation->run($input)) {
            return $this->jsonError('Validasi pengguna gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $input);

        return $this->jsonSuccess([
            'message' => 'Data pengguna berhasil diperbarui.',
            'data'    => $model->findSafeById($id),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new UserModel();
        $existing = $model->findSafeById($id);
        if (! $existing) {
            return $this->jsonError('Pengguna tidak ditemukan.', 404);
        }

        $currentUser = session()->get('user');
        if ((int) ($currentUser['id'] ?? 0) === $id) {
            return $this->jsonError('Anda tidak dapat menonaktifkan akun Anda sendiri.', 422);
        }

        $payload   = $this->getPayload();
        $newStatus = array_key_exists('status_aktif', $payload)
            ? $this->toBool($payload['status_aktif'])
            : ! (bool) $existing['status_aktif'];

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status pengguna berhasil diubah.',
            'data'    => $model->findSafeById($id),
        ]);
    }

    public function resetPassword(int $id): ResponseInterface
    {
        $model    = new UserModel();
        $existing = $model->findSafeById($id);
        if (! $existing) {
            return $this->jsonError('Pengguna tidak ditemukan.', 404);
        }

        $raw        = $this->getPayload();
        $validation = Services::validation();
        $validation->setRules([
            'password' => 'required|min_length[8]|max_length[128]',
        ]);

        if (! $validation->run($raw)) {
            return $this->jsonError('Kata sandi minimal 8 karakter.', 422, $validation->getErrors());
        }

        $model->update($id, [
            'password_hash' => password_hash((string) $raw['password'], PASSWORD_ARGON2ID),
        ]);

        return $this->jsonSuccess([
            'message' => 'Kata sandi pengguna berhasil direset.',
        ]);
    }
}
