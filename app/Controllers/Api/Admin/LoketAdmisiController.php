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
            'kode_loket'   => 'required|max_length[20]|alpha_dash|is_unique[loket_admisi.kode_loket]',
            'nama_loket'   => 'required|max_length[80]',
            'zona_layanan' => 'required|in_list[ZONA_1,ZONA_2]',
            'tipe_loket'   => 'required|in_list[BARU,ESKALASI,UMUM,PRIORITAS]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi loket admisi gagal.', 422, $validation->getErrors());
        }

        $model = new LoketAdmisiModel();
        $id    = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Loket admisi berhasil ditambahkan.',
            'data'    => $this->normalizeRow($model->find($id)),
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
            'kode_loket'   => "required|max_length[20]|alpha_dash|is_unique[loket_admisi.kode_loket,id,{$id}]",
            'nama_loket'   => 'required|max_length[80]',
            'zona_layanan' => 'required|in_list[ZONA_1,ZONA_2]',
            'tipe_loket'   => 'required|in_list[BARU,ESKALASI,UMUM,PRIORITAS]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi loket admisi gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Loket admisi berhasil diperbarui.',
            'data'    => $this->normalizeRow($model->find($id)),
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
        $current   = $this->toBool($existing['status_buka']);
        $newStatus = array_key_exists('status_buka', $payload)
            ? $this->toBool($payload['status_buka'])
            : (array_key_exists('status_aktif', $payload)
                ? $this->toBool($payload['status_aktif'])
                : ! $current);

        $model->update($id, ['status_buka' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status buka loket admisi berhasil diubah.',
            'data'    => $this->normalizeRow($model->find($id)),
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

        $statusBuka = array_key_exists('status_buka', $raw)
            ? $this->toBool($raw['status_buka'])
            : (array_key_exists('status_aktif', $raw)
                ? $this->toBool($raw['status_aktif'])
                : ($existing ? $this->toBool($existing['status_buka']) : true));

        return [
            'kode_loket'   => strtoupper(trim((string) ($raw['kode_loket'] ?? $existing['kode_loket'] ?? ''))),
            'nama_loket'   => trim((string) ($raw['nama_loket'] ?? $existing['nama_loket'] ?? '')),
            'zona_layanan' => $zonaStr,
            'tipe_loket'   => strtoupper(trim((string) ($raw['tipe_loket'] ?? $existing['tipe_loket'] ?? 'UMUM'))),
            'status_buka'  => $statusBuka,
        ];
    }

    /**
     * @param array<string, mixed>|null $row
     *
     * @return array<string, mixed>|null
     */
    private function normalizeRow(?array $row): ?array
    {
        if (! $row) {
            return $row;
        }

        $row['status_buka'] = $this->toBool($row['status_buka'] ?? true);

        return $row;
    }
}
