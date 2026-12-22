<?php

namespace App\Controllers\Api\Admin;

use App\Models\PoliklinikModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class PoliklinikController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $model  = new PoliklinikModel();
        $result = $model->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new PoliklinikModel())->find($id);
        if (! $row) {
            return $this->jsonError('Data poliklinik tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function create(): ResponseInterface
    {
        $data = $this->normalizeInput($this->getPayload());

        $validation = Services::validation();
        $validation->setRules([
            'kode_poli'       => 'required|max_length[20]|alpha_dash|is_unique[poliklinik.kode_poli]',
            'nama_poli'       => 'required|max_length[120]',
            'zona_layanan'    => 'required|in_list[1,2]',
            'kode_bpjs_hfis'  => 'permit_empty|max_length[20]',
            'ihs_location_id' => 'permit_empty|max_length[64]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi poliklinik gagal.', 422, $validation->getErrors());
        }

        $model = new PoliklinikModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Poliklinik berhasil ditambahkan.',
            'data'    => $model->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new PoliklinikModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data poliklinik tidak ditemukan.', 404);
        }

        $data = $this->normalizeInput($this->getPayload(), $existing);

        $validation = Services::validation();
        $validation->setRules([
            'kode_poli'       => "required|max_length[20]|alpha_dash|is_unique[poliklinik.kode_poli,id,{$id}]",
            'nama_poli'       => 'required|max_length[120]',
            'zona_layanan'    => 'required|in_list[1,2]',
            'kode_bpjs_hfis'  => 'permit_empty|max_length[20]',
            'ihs_location_id' => 'permit_empty|max_length[64]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi poliklinik gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Poliklinik berhasil diperbarui.',
            'data'    => $model->find($id),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new PoliklinikModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data poliklinik tidak ditemukan.', 404);
        }

        $payload   = $this->getPayload();
        $current   = $this->toBool($existing['status_aktif']);
        $newStatus = array_key_exists('status_aktif', $payload)
            ? $this->toBool($payload['status_aktif'])
            : ! $current;

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status poliklinik berhasil diubah.',
            'data'    => $model->find($id),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        return [
            'kode_poli'       => strtoupper(trim((string) ($raw['kode_poli'] ?? $existing['kode_poli'] ?? ''))),
            'nama_poli'       => trim((string) ($raw['nama_poli'] ?? $existing['nama_poli'] ?? '')),
            'zona_layanan'    => (int) ($raw['zona_layanan'] ?? $existing['zona_layanan'] ?? 1),
            'kode_bpjs_hfis'  => trim((string) ($raw['kode_bpjs_hfis'] ?? $existing['kode_bpjs_hfis'] ?? '')) ?: null,
            'ihs_location_id' => trim((string) ($raw['ihs_location_id'] ?? $existing['ihs_location_id'] ?? '')) ?: null,
            'sesi_pagi'       => array_key_exists('sesi_pagi', $raw) ? $this->toBool($raw['sesi_pagi']) : ($existing ? $this->toBool($existing['sesi_pagi']) : true),
            'sesi_sore'       => array_key_exists('sesi_sore', $raw) ? $this->toBool($raw['sesi_sore']) : ($existing ? $this->toBool($existing['sesi_sore']) : false),
            'status_aktif'    => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
        ];
    }
}
