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
            'tipe_penjamin'     => 'required|in_list[BPJS,UMUM,ASURANSI]',
            'batas_hari_daftar' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[365]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi penjamin gagal.', 422, $validation->getErrors());
        }

        $model = new PenjaminModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Penjamin berhasil ditambahkan.',
            'data'    => $this->withAliases($model->find($id)),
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
            'tipe_penjamin'     => 'required|in_list[BPJS,UMUM,ASURANSI]',
            'batas_hari_daftar' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[365]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi penjamin gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Penjamin berhasil diperbarui.',
            'data'    => $this->withAliases($model->find($id)),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new PenjaminModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data penjamin tidak ditemukan.', 404);
        }

        return $this->jsonError('Tabel penjamin pada skema SKPL tidak memiliki kolom status_aktif terpisah; gunakan ubah wajib_bridging_vclaim atau batas_hari_daftar.', 422);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        $tipe        = strtoupper(trim((string) ($raw['tipe_penjamin'] ?? $raw['jenis_penjamin'] ?? $existing['tipe_penjamin'] ?? 'UMUM')));
        $defaultDays = $tipe === 'BPJS' ? 30 : 5;

        $wajibVclaim = array_key_exists('wajib_bridging_vclaim', $raw)
            ? $this->toBool($raw['wajib_bridging_vclaim'])
            : (array_key_exists('is_vclaim', $raw)
                ? $this->toBool($raw['is_vclaim'])
                : ($existing ? $this->toBool($existing['wajib_bridging_vclaim']) : ($tipe === 'BPJS')));

        return [
            'kode_penjamin'         => strtoupper(trim((string) ($raw['kode_penjamin'] ?? $existing['kode_penjamin'] ?? ''))),
            'nama_penjamin'         => trim((string) ($raw['nama_penjamin'] ?? $existing['nama_penjamin'] ?? '')),
            'tipe_penjamin'         => $tipe,
            'batas_hari_daftar'     => (int) ($raw['batas_hari_daftar'] ?? $existing['batas_hari_daftar'] ?? $defaultDays),
            'wajib_bridging_vclaim' => $wajibVclaim,
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     *
     * @return array<string, mixed>|null
     */
    private function withAliases(?array $row): ?array
    {
        if (! $row) {
            return $row;
        }

        $vclaim                       = $this->toBool($row['wajib_bridging_vclaim'] ?? false);
        $row['jenis_penjamin']        = $row['tipe_penjamin'] ?? null;
        $row['wajib_bridging_vclaim'] = $vclaim;
        $row['is_vclaim']             = $vclaim;

        return $row;
    }
}
