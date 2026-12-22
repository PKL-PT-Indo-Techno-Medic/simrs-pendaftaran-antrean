<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\PasienModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class PasienController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new PasienModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    /**
     * Pencarian instan (<500 ms) via AJAX berdasarkan No. RM, NIK, No. BPJS, atau nama.
     */
    public function search(): ResponseInterface
    {
        $q             = (string) ($this->request->getGet('q') ?? '');
        $limit         = (int) ($this->request->getGet('limit') ?? 15);
        $includeMerged = $this->toBool($this->request->getGet('include_merged'), false);

        $result = (new PasienModel())->quickSearch($q, $limit, $includeMerged);

        return $this->jsonSuccess($result);
    }

    public function nextNoRm(): ResponseInterface
    {
        return $this->jsonSuccess([
            'no_rm' => (new PasienModel())->generateNextNoRm(),
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        $row = (new PasienModel())->find($id);
        if (! $row) {
            return $this->jsonError('Data pasien tidak ditemukan.', 404);
        }

        $row['is_darurat_bayi'] = ($row['nik'] ?? null) === null || trim((string) $row['nik']) === '';

        return $this->jsonSuccess(['data' => $row]);
    }

    public function create(): ResponseInterface
    {
        $raw           = $this->getPayload();
        $isDaruratBayi = $this->toBool($raw['is_darurat_bayi'] ?? false);
        $nik           = trim((string) ($raw['nik'] ?? '')) ?: null;

        if (! $isDaruratBayi && $nik === null) {
            return $this->jsonError('NIK wajib diisi (16 digit), kecuali untuk pasien darurat/IGD atau bayi.', 422, [
                'nik' => 'NIK wajib diisi untuk pasien non-darurat.',
            ]);
        }

        $data = [
            'nik'            => $nik,
            'no_bpjs'        => trim((string) ($raw['no_bpjs'] ?? '')) ?: null,
            'ihs_patient_id' => trim((string) ($raw['ihs_patient_id'] ?? '')) ?: null,
            'nama_lengkap'   => trim((string) ($raw['nama_lengkap'] ?? '')),
            'tgl_lahir'      => trim((string) ($raw['tgl_lahir'] ?? '')) ?: null,
            'jenis_kelamin'  => strtoupper(trim((string) ($raw['jenis_kelamin'] ?? 'U'))),
            'no_hp'          => trim((string) ($raw['no_hp'] ?? '')) ?: null,
            'alamat'         => trim((string) ($raw['alamat'] ?? '')) ?: null,
            'status_pasien'  => 'AKTIF',
        ];

        $rules = [
            'nama_lengkap'  => 'required|max_length[150]',
            'jenis_kelamin' => 'required|in_list[L,P,U]',
            'tgl_lahir'     => 'permit_empty|valid_date[Y-m-d]',
            'no_bpjs'       => 'permit_empty|max_length[20]',
            'no_hp'         => 'permit_empty|max_length[20]',
        ];
        if ($data['nik'] !== null) {
            $rules['nik'] = 'regex_match[/^\d{16}$/]|is_unique[pasien.nik]';
        }

        $validation = Services::validation();
        $validation->setRules($rules);
        if (! $validation->run($data)) {
            return $this->jsonError('Validasi data pasien gagal.', 422, $validation->getErrors());
        }

        $model = new PasienModel();
        $db    = $model->db;
        $db->transBegin();

        $data['no_rm'] = $model->generateNextNoRm();
        $id            = $model->insert($data, true);

        if ($db->transStatus() === false || ! $id) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan pasien baru.', 500);
        }

        $db->transCommit();

        $saved = $model->find($id);
        if ($saved) {
            $saved['is_darurat_bayi'] = ($saved['nik'] ?? null) === null || trim((string) $saved['nik']) === '';
        }

        return $this->jsonSuccess([
            'message' => 'Pasien baru berhasil didaftarkan dengan No. RM ' . $data['no_rm'] . '.',
            'data'    => $saved,
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new PasienModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data pasien tidak ditemukan.', 404);
        }

        if (($existing['status_pasien'] ?? '') === 'MERGED') {
            return $this->jsonError('Rekam medis ini sudah berstatus MERGED dan tidak dapat diubah.', 422);
        }

        $raw           = $this->getPayload();
        $isDaruratBayi = array_key_exists('is_darurat_bayi', $raw)
            ? $this->toBool($raw['is_darurat_bayi'])
            : (($existing['nik'] ?? null) === null || trim((string) $existing['nik']) === '');
        $nik = array_key_exists('nik', $raw)
            ? (trim((string) $raw['nik']) ?: null)
            : ($existing['nik'] ?? null);

        if (! $isDaruratBayi && $nik === null) {
            return $this->jsonError('NIK wajib diisi (16 digit), kecuali untuk pasien darurat/IGD atau bayi.', 422, [
                'nik' => 'NIK wajib diisi untuk pasien non-darurat.',
            ]);
        }

        $data = [
            'nik'            => $nik,
            'no_bpjs'        => array_key_exists('no_bpjs', $raw) ? (trim((string) $raw['no_bpjs']) ?: null) : $existing['no_bpjs'],
            'ihs_patient_id' => array_key_exists('ihs_patient_id', $raw) ? (trim((string) $raw['ihs_patient_id']) ?: null) : $existing['ihs_patient_id'],
            'nama_lengkap'   => trim((string) ($raw['nama_lengkap'] ?? $existing['nama_lengkap'])),
            'tgl_lahir'      => array_key_exists('tgl_lahir', $raw) ? (trim((string) $raw['tgl_lahir']) ?: null) : $existing['tgl_lahir'],
            'jenis_kelamin'  => strtoupper(trim((string) ($raw['jenis_kelamin'] ?? $existing['jenis_kelamin']))),
            'no_hp'          => array_key_exists('no_hp', $raw) ? (trim((string) $raw['no_hp']) ?: null) : $existing['no_hp'],
            'alamat'         => array_key_exists('alamat', $raw) ? (trim((string) $raw['alamat']) ?: null) : $existing['alamat'],
        ];

        $rules = [
            'nama_lengkap'  => 'required|max_length[150]',
            'jenis_kelamin' => 'required|in_list[L,P,U]',
            'tgl_lahir'     => 'permit_empty|valid_date[Y-m-d]',
            'no_bpjs'       => 'permit_empty|max_length[20]',
            'no_hp'         => 'permit_empty|max_length[20]',
        ];
        if ($data['nik'] !== null) {
            $rules['nik'] = "regex_match[/^\d{16}$/]|is_unique[pasien.nik,id,{$id}]";
        }

        $validation = Services::validation();
        $validation->setRules($rules);
        if (! $validation->run($data)) {
            return $this->jsonError('Validasi data pasien gagal.', 422, $validation->getErrors());
        }

        $model->update($id, $data);
        $saved = $model->find($id);
        if ($saved) {
            $saved['is_darurat_bayi'] = ($saved['nik'] ?? null) === null || trim((string) $saved['nik']) === '';
        }

        return $this->jsonSuccess([
            'message' => 'Data pasien berhasil diperbarui.',
            'data'    => $saved,
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new PasienModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Data pasien tidak ditemukan.', 404);
        }

        if (($existing['status_pasien'] ?? '') === 'MERGED') {
            return $this->jsonError('Status pasien MERGED dikelola oleh proses penggabungan No. RM.', 422);
        }

        $newStatus = ($existing['status_pasien'] ?? 'AKTIF') === 'AKTIF' ? 'NONAKTIF' : 'AKTIF';
        $model->update($id, ['status_pasien' => $newStatus]);
        $saved                    = $model->find($id);
        $saved['is_darurat_bayi'] = ($saved['nik'] ?? null) === null || trim((string) $saved['nik']) === '';

        return $this->jsonSuccess([
            'message' => 'Status pasien diubah menjadi ' . $newStatus . '.',
            'data'    => $saved,
        ]);
    }
}
