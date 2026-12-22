<?php

namespace App\Controllers\Api\Admin;

use App\Models\PenjaminModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class PenjaminController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new PenjaminModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new PenjaminModel())->find($id);
        if (! $row) {
            return $this->jsonError('Data penjamin tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function create(): ResponseInterface
    {
        $data = $this->normalizeInput($this->getPayload());

        $validation = Services::validation();
        $validation->setRules([
            'kode_penjamin'     => 'required|max_length[20]|alpha_dash|is_unique[penjamin.kode_penjamin]',
            'nama_penjamin'     => 'required|max_length[100]',
            'jenis_penjamin'    => 'required|in_list[BPJS,UMUM,ASURANSI]',
            'batas_hari_daftar' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[365]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi penjamin gagal.', 422, $validation->getErrors());
        }

        $model = new PenjaminModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Penjamin berhasil ditambahkan.',
            'data'    => $model->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new PenjaminModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data penjamin tidak ditemukan.', 404);
        }

        $data = $this->normalizeInput($this->getPayload(), $existing);

        $validation = Services::validation();
        $validation->setRules([
            'kode_penjamin'     => "required|max_length[20]|alpha_dash|is_unique[penjamin.kode_penjamin,id,{$id}]",
            'nama_penjamin'     => 'required|max_length[100]',
            'jenis_penjamin'    => 'required|in_list[BPJS,UMUM,ASURANSI]',
            'batas_hari_daftar' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[365]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi penjamin gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Penjamin berhasil diperbarui.',
            'data'    => $model->find($id),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new PenjaminModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data penjamin tidak ditemukan.', 404);
        }

        $payload   = $this->getPayload();
        $current   = $this->toBool($existing['status_aktif']);
        $newStatus = array_key_exists('status_aktif', $payload)
            ? $this->toBool($payload['status_aktif'])
            : ! $current;

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status penjamin berhasil diubah.',
            'data'    => $model->find($id),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        $jenis       = strtoupper(trim((string) ($raw['jenis_penjamin'] ?? $existing['jenis_penjamin'] ?? 'UMUM')));
        $defaultDays = $jenis === 'BPJS' ? 30 : 5;

        return [
            'kode_penjamin'     => strtoupper(trim((string) ($raw['kode_penjamin'] ?? $existing['kode_penjamin'] ?? ''))),
            'nama_penjamin'     => trim((string) ($raw['nama_penjamin'] ?? $existing['nama_penjamin'] ?? '')),
            'jenis_penjamin'    => $jenis,
            'batas_hari_daftar' => (int) ($raw['batas_hari_daftar'] ?? $existing['batas_hari_daftar'] ?? $defaultDays),
            'is_vclaim'         => array_key_exists('is_vclaim', $raw) ? $this->toBool($raw['is_vclaim']) : ($existing ? $this->toBool($existing['is_vclaim']) : ($jenis === 'BPJS')),
            'is_antrol'         => array_key_exists('is_antrol', $raw) ? $this->toBool($raw['is_antrol']) : ($existing ? $this->toBool($existing['is_antrol']) : ($jenis === 'BPJS')),
            'status_aktif'      => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
        ];
    }
}
