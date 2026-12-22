<?php

namespace App\Controllers\Api\Admin;

use App\Models\DokterModel;
use App\Models\PoliklinikModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class DokterController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new DokterModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new DokterModel())->find($id);
        if (! $row) {
            return $this->jsonError('Data dokter tidak ditemukan.', 404);
        }

        return $this->jsonSuccess(['data' => $row]);
    }

    public function create(): ResponseInterface
    {
        $data = $this->normalizeInput($this->getPayload());

        $validation = Services::validation();
        $validation->setRules([
            'kode_dokter_rs'      => 'required|max_length[20]|alpha_dash|is_unique[dokter.kode_dokter_rs]',
            'nama_dokter'         => 'required|max_length[150]',
            'spesialisasi'        => 'required|max_length[100]',
            'kode_dokter_bpjs'    => 'permit_empty|max_length[30]',
            'ihs_practitioner_id' => 'permit_empty|max_length[64]',
            'no_sip'              => 'permit_empty|max_length[80]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi dokter gagal.', 422, $validation->getErrors());
        }

        $model = new DokterModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Dokter berhasil ditambahkan.',
            'data'    => $this->withAliases($model->find($id)),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new DokterModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data dokter tidak ditemukan.', 404);
        }

        $data = $this->normalizeInput($this->getPayload(), $existing);

        $validation = Services::validation();
        $validation->setRules([
            'kode_dokter_rs'      => "required|max_length[20]|alpha_dash|is_unique[dokter.kode_dokter_rs,id,{$id}]",
            'nama_dokter'         => 'required|max_length[150]',
            'spesialisasi'        => 'required|max_length[100]',
            'kode_dokter_bpjs'    => 'permit_empty|max_length[30]',
            'ihs_practitioner_id' => 'permit_empty|max_length[64]',
            'no_sip'              => 'permit_empty|max_length[80]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi dokter gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Dokter berhasil diperbarui.',
            'data'    => $this->withAliases($model->find($id)),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new DokterModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data dokter tidak ditemukan.', 404);
        }

        $payload   = $this->getPayload();
        $current   = $this->toBool($existing['status_aktif']);
        $newStatus = array_key_exists('status_aktif', $payload)
            ? $this->toBool($payload['status_aktif'])
            : ! $current;

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status dokter berhasil diubah.',
            'data'    => $this->withAliases($model->find($id)),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        $kodeRs   = $raw['kode_dokter_rs'] ?? $raw['kode_dokter'] ?? $existing['kode_dokter_rs'] ?? '';
        $kodeBpjs = $raw['kode_dokter_bpjs'] ?? $raw['kode_bpjs_hfis'] ?? $existing['kode_dokter_bpjs'] ?? '';

        return [
            'kode_dokter_rs'      => strtoupper(trim((string) $kodeRs)),
            'kode_dokter_bpjs'    => trim((string) $kodeBpjs) ?: null,
            'ihs_practitioner_id' => trim((string) ($raw['ihs_practitioner_id'] ?? $existing['ihs_practitioner_id'] ?? '')) ?: null,
            'nama_dokter'         => trim((string) ($raw['nama_dokter'] ?? $existing['nama_dokter'] ?? '')),
            'spesialisasi'        => trim((string) ($raw['spesialisasi'] ?? $existing['spesialisasi'] ?? '')),
            'no_sip'              => trim((string) ($raw['no_sip'] ?? $existing['no_sip'] ?? '')) ?: null,
            'status_aktif'        => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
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

        $row['kode_dokter']    = $row['kode_dokter_rs'] ?? null;
        $row['kode_bpjs_hfis'] = $row['kode_dokter_bpjs'] ?? null;
        $row['status_aktif']   = $this->toBool($row['status_aktif'] ?? true);

        return $row;
    }
}
