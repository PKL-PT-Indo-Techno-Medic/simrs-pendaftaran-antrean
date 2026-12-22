<?php

namespace App\Controllers\Api\Admin;

use App\Models\SystemConfigModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class SystemConfigController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new SystemConfigModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function create(): ResponseInterface
    {
        $raw      = $this->getPayload();
        $user     = session()->get('user');
        $kategori = strtoupper(trim((string) ($raw['kategori'] ?? $raw['config_group'] ?? 'OPERASIONAL')));

        $data = [
            'updated_by'   => (int) ($user['id'] ?? 1),
            'config_key'   => strtolower(trim((string) ($raw['config_key'] ?? ''))),
            'config_value' => trim((string) ($raw['config_value'] ?? '')),
            'kategori'     => $kategori,
            'updated_at'   => date('Y-m-d H:i:s'),
        ];

        $validation = Services::validation();
        $validation->setRules([
            'config_key'   => 'required|max_length[100]|alpha_dash|is_unique[system_configs.config_key]',
            'config_value' => 'required',
            'kategori'     => 'required|in_list[KOP_RS,JAM_LOKET,OPERASIONAL,BRIDGING]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi konfigurasi gagal.', 422, $validation->getErrors());
        }

        $model = new SystemConfigModel();
        $id    = $model->insert($data, true);
        $row   = $model->find($id);
        if ($row) {
            $row['config_group'] = $row['kategori'];
        }

        return $this->jsonSuccess([
            'message' => 'Konfigurasi sistem berhasil ditambahkan.',
            'data'    => $row,
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new SystemConfigModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Konfigurasi tidak ditemukan.', 404);
        }

        $raw  = $this->getPayload();
        $user = session()->get('user');

        $data = [
            'config_value' => array_key_exists('config_value', $raw) ? trim((string) $raw['config_value']) : $existing['config_value'],
            'kategori'     => strtoupper(trim((string) ($raw['kategori'] ?? $raw['config_group'] ?? $existing['kategori']))),
            'updated_by'   => (int) ($user['id'] ?? $existing['updated_by'] ?? 1),
            'updated_at'   => date('Y-m-d H:i:s'),
        ];

        $model->update($id, $data);
        $row = $model->find($id);
        if ($row) {
            $row['config_group'] = $row['kategori'];
        }

        return $this->jsonSuccess([
            'message' => 'Konfigurasi berhasil diperbarui.',
            'data'    => $row,
        ]);
    }

    /**
     * Pembaruan massal konfigurasi berdasarkan pasangan key => value (mis. form Kop RS / Jam Loket).
     */
    public function batchUpdate(): ResponseInterface
    {
        $raw    = $this->getPayload();
        $items  = $raw['configs'] ?? null;
        $user   = session()->get('user');
        $userId = (int) ($user['id'] ?? 1);

        if (! is_array($items) || $items === []) {
            return $this->jsonError('Payload configs wajib berupa daftar key-value yang tidak kosong.', 422);
        }

        $model = new SystemConfigModel();
        $db    = $model->db;
        $db->transBegin();

        $now          = date('Y-m-d H:i:s');
        $updatedCount = 0;
        foreach ($items as $key => $val) {
            $configKey = strtolower(trim((string) $key));
            if ($configKey === '') {
                continue;
            }
            $existing = $model->where('config_key', $configKey)->first();
            if ($existing) {
                $model->update((int) $existing['id'], [
                    'config_value' => trim((string) $val),
                    'updated_by'   => $userId,
                    'updated_at'   => $now,
                ]);
                $updatedCount++;
            } else {
                $kategori = str_starts_with($configKey, 'rs_') || str_starts_with($configKey, 'kop_')
                    ? 'KOP_RS'
                    : (str_starts_with($configKey, 'jam_loket_') ? 'JAM_LOKET' : 'OPERASIONAL');
                $model->insert([
                    'updated_by'   => $userId,
                    'config_key'   => $configKey,
                    'config_value' => trim((string) $val),
                    'kategori'     => $kategori,
                    'updated_at'   => $now,
                ]);
                $updatedCount++;
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan perubahan konfigurasi.', 500);
        }

        $db->transCommit();

        return $this->jsonSuccess([
            'message'       => "{$updatedCount} konfigurasi sistem berhasil disimpan.",
            'updated_count' => $updatedCount,
        ]);
    }
}
