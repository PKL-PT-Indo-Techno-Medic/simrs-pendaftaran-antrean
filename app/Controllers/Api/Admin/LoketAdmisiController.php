<?php

namespace App\Controllers\Api\Admin;

use App\Models\LoketAdmisiModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class LoketAdmisiController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new LoketAdmisiModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new LoketAdmisiModel())->find($id);
        if (! $row) {
            return $this->jsonError('Data loket admisi tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function create(): ResponseInterface
    {
        $data = $this->normalizeInput($this->getPayload());

        $validation = Services::validation();
        $validation->setRules([
            'kode_loket'    => 'required|max_length[20]|alpha_dash|is_unique[loket_admisi.kode_loket]',
            'nama_loket'    => 'required|max_length[80]',
            'zona_layanan'  => 'required|in_list[1,2]',
            'tipe_loket'    => 'required|in_list[BARU,ESKALASI,UMUM,PRIORITAS]',
            'lokasi_lantai' => 'permit_empty|max_length[50]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi loket admisi gagal.', 422, $validation->getErrors());
        }

        $model = new LoketAdmisiModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Loket admisi berhasil ditambahkan.',
            'data'    => $model->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new LoketAdmisiModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data loket admisi tidak ditemukan.', 404);
        }

        $data = $this->normalizeInput($this->getPayload(), $existing);

        $validation = Services::validation();
        $validation->setRules([
            'kode_loket'    => "required|max_length[20]|alpha_dash|is_unique[loket_admisi.kode_loket,id,{$id}]",
            'nama_loket'    => 'required|max_length[80]',
            'zona_layanan'  => 'required|in_list[1,2]',
            'tipe_loket'    => 'required|in_list[BARU,ESKALASI,UMUM,PRIORITAS]',
            'lokasi_lantai' => 'permit_empty|max_length[50]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi loket admisi gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Loket admisi berhasil diperbarui.',
            'data'    => $model->find($id),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new LoketAdmisiModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data loket admisi tidak ditemukan.', 404);
        }

        $payload   = $this->getPayload();
        $current   = $this->toBool($existing['status_aktif']);
        $newStatus = array_key_exists('status_aktif', $payload)
            ? $this->toBool($payload['status_aktif'])
            : ! $current;

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status loket admisi berhasil diubah.',
            'data'    => $model->find($id),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        return [
            'kode_loket'    => strtoupper(trim((string) ($raw['kode_loket'] ?? $existing['kode_loket'] ?? ''))),
            'nama_loket'    => trim((string) ($raw['nama_loket'] ?? $existing['nama_loket'] ?? '')),
            'zona_layanan'  => (int) ($raw['zona_layanan'] ?? $existing['zona_layanan'] ?? 1),
            'tipe_loket'    => strtoupper(trim((string) ($raw['tipe_loket'] ?? $existing['tipe_loket'] ?? 'UMUM'))),
            'lokasi_lantai' => trim((string) ($raw['lokasi_lantai'] ?? $existing['lokasi_lantai'] ?? '')) ?: null,
            'status_aktif'  => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
        ];
    }
}
