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
        $raw  = $this->getPayload();
        $user = session()->get('user');

        $data = [
            'config_key'   => strtolower(trim((string) ($raw['config_key'] ?? ''))),
            'config_group' => strtoupper(trim((string) ($raw['config_group'] ?? 'OPERASIONAL'))),
            'config_label' => trim((string) ($raw['config_label'] ?? '')),
            'config_value' => trim((string) ($raw['config_value'] ?? '')),
            'value_type'   => strtolower(trim((string) ($raw['value_type'] ?? 'string'))),
            'deskripsi'    => trim((string) ($raw['deskripsi'] ?? '')) ?: null,
            'is_editable'  => true,
            'updated_by'   => $user['id'] ?? null,
        ];

        $validation = Services::validation();
        $validation->setRules([
            'config_key'   => 'required|max_length[100]|alpha_dash|is_unique[system_configs.config_key]',
            'config_group' => 'required|in_list[KOP_RS,JAM_LOKET,OPERASIONAL,BRIDGING]',
            'config_label' => 'required|max_length[150]',
            'value_type'   => 'required|in_list[string,text,integer,boolean,json,time]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi konfigurasi gagal.', 422, $validation->getErrors());
        }

        $model = new SystemConfigModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Konfigurasi sistem berhasil ditambahkan.',
            'data'    => $model->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new SystemConfigModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Konfigurasi tidak ditemukan.', 404);
        }

        if (! $this->toBool($existing['is_editable'], true)) {
            return $this->jsonError('Konfigurasi ini bersifat read-only.', 403);
        }

        $raw  = $this->getPayload();
        $user = session()->get('user');

        $data = [
            'config_label' => trim((string) ($raw['config_label'] ?? $existing['config_label'])),
            'config_value' => array_key_exists('config_value', $raw) ? trim((string) $raw['config_value']) : $existing['config_value'],
            'deskripsi'    => array_key_exists('deskripsi', $raw) ? (trim((string) $raw['deskripsi']) ?: null) : $existing['deskripsi'],
            'updated_by'   => $user['id'] ?? null,
        ];

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Konfigurasi berhasil diperbarui.',
            'data'    => $model->find($id),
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
        $userId = $user['id'] ?? null;

        if (! is_array($items) || $items === []) {
            return $this->jsonError('Payload configs wajib berupa daftar key-value yang tidak kosong.', 422);
        }

        $model = new SystemConfigModel();
        $db    = $model->db;
        $db->transBegin();

        $updatedCount = 0;
        foreach ($items as $key => $val) {
            $existing = $model->where('config_key', (string) $key)->first();
            if ($existing && $this->toBool($existing['is_editable'], true)) {
                $model->update((int) $existing['id'], [
                    'config_value' => trim((string) $val),
                    'updated_by'   => $userId,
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
