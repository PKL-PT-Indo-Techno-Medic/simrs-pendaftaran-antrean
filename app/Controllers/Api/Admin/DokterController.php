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
            'kode_dokter'         => 'required|max_length[20]|alpha_dash|is_unique[dokter.kode_dokter]',
            'nama_dokter'         => 'required|max_length[150]',
            'spesialisasi'        => 'permit_empty|max_length[100]',
            'kode_bpjs_hfis'      => 'permit_empty|max_length[30]',
            'ihs_practitioner_id' => 'permit_empty|max_length[64]',
            'no_sip'              => 'permit_empty|max_length[80]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi dokter gagal.', 422, $validation->getErrors());
        }

        if ($data['poliklinik_id'] !== null && ! (new PoliklinikModel())->find($data['poliklinik_id'])) {
            return $this->jsonError('Poliklinik yang dipilih tidak ditemukan.', 422, ['poliklinik_id' => 'Poliklinik tidak valid.']);
        }

        $model = new DokterModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Dokter berhasil ditambahkan.',
            'data'    => $model->find($id),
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
            'kode_dokter'         => "required|max_length[20]|alpha_dash|is_unique[dokter.kode_dokter,id,{$id}]",
            'nama_dokter'         => 'required|max_length[150]',
            'spesialisasi'        => 'permit_empty|max_length[100]',
            'kode_bpjs_hfis'      => 'permit_empty|max_length[30]',
            'ihs_practitioner_id' => 'permit_empty|max_length[64]',
            'no_sip'              => 'permit_empty|max_length[80]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi dokter gagal.', 422, $validation->getErrors());
        }

        if ($data['poliklinik_id'] !== null && ! (new PoliklinikModel())->find($data['poliklinik_id'])) {
            return $this->jsonError('Poliklinik yang dipilih tidak ditemukan.', 422, ['poliklinik_id' => 'Poliklinik tidak valid.']);
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Dokter berhasil diperbarui.',
            'data'    => $model->find($id),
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
            'data'    => $model->find($id),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        $poliId = $raw['poliklinik_id'] ?? ($existing['poliklinik_id'] ?? null);
        $poliId = ($poliId !== null && $poliId !== '' && is_numeric($poliId)) ? (int) $poliId : null;

        return [
            'kode_dokter'         => strtoupper(trim((string) ($raw['kode_dokter'] ?? $existing['kode_dokter'] ?? ''))),
            'nama_dokter'         => trim((string) ($raw['nama_dokter'] ?? $existing['nama_dokter'] ?? '')),
            'spesialisasi'        => trim((string) ($raw['spesialisasi'] ?? $existing['spesialisasi'] ?? '')) ?: null,
            'poliklinik_id'       => $poliId,
            'kode_bpjs_hfis'      => trim((string) ($raw['kode_bpjs_hfis'] ?? $existing['kode_bpjs_hfis'] ?? '')) ?: null,
            'ihs_practitioner_id' => trim((string) ($raw['ihs_practitioner_id'] ?? $existing['ihs_practitioner_id'] ?? '')) ?: null,
            'no_sip'              => trim((string) ($raw['no_sip'] ?? $existing['no_sip'] ?? '')) ?: null,
            'status_aktif'        => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
        ];
    }
}
