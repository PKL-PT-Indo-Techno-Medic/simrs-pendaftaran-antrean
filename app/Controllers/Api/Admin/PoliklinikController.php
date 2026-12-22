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
            'kode_poli_rs'    => 'required|max_length[20]|alpha_dash|is_unique[poliklinik.kode_poli_rs]',
            'nama_poli'       => 'required|max_length[120]',
            'zona_layanan'    => 'required|in_list[ZONA_1,ZONA_2]',
            'kode_poli_bpjs'  => 'permit_empty|max_length[20]',
            'ihs_location_id' => 'permit_empty|max_length[64]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi poliklinik gagal.', 422, $validation->getErrors());
        }

        $model = new PoliklinikModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Poliklinik berhasil ditambahkan.',
            'data'    => $this->withAliases($model->find($id)),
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
            'kode_poli_rs'    => "required|max_length[20]|alpha_dash|is_unique[poliklinik.kode_poli_rs,id,{$id}]",
            'nama_poli'       => 'required|max_length[120]',
            'zona_layanan'    => 'required|in_list[ZONA_1,ZONA_2]',
            'kode_poli_bpjs'  => 'permit_empty|max_length[20]',
            'ihs_location_id' => 'permit_empty|max_length[64]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi poliklinik gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Poliklinik berhasil diperbarui.',
            'data'    => $this->withAliases($model->find($id)),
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
            'data'    => $this->withAliases($model->find($id)),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        $rawZona = $raw['zona_layanan'] ?? $existing['zona_layanan'] ?? 'ZONA_1';
        $zonaStr = strtoupper(trim((string) $rawZona));
        if ($zonaStr === '1' || $zonaStr === 'ZONA 1') {
            $zonaStr = 'ZONA_1';
        } elseif ($zonaStr === '2' || $zonaStr === 'ZONA 2') {
            $zonaStr = 'ZONA_2';
        }

        $kodeRs   = $raw['kode_poli_rs'] ?? $raw['kode_poli'] ?? $existing['kode_poli_rs'] ?? '';
        $kodeBpjs = $raw['kode_poli_bpjs'] ?? $raw['kode_bpjs_hfis'] ?? $existing['kode_poli_bpjs'] ?? '';

        return [
            'kode_poli_rs'    => strtoupper(trim((string) $kodeRs)),
            'kode_poli_bpjs'  => trim((string) $kodeBpjs) ?: null,
            'ihs_location_id' => trim((string) ($raw['ihs_location_id'] ?? $existing['ihs_location_id'] ?? '')) ?: null,
            'nama_poli'       => trim((string) ($raw['nama_poli'] ?? $existing['nama_poli'] ?? '')),
            'zona_layanan'    => $zonaStr,
            'status_aktif'    => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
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

        $row['kode_poli']      = $row['kode_poli_rs'] ?? null;
        $row['kode_bpjs_hfis'] = $row['kode_poli_bpjs'] ?? null;
        $row['status_aktif']   = $this->toBool($row['status_aktif'] ?? true);

        return $row;
    }
}
