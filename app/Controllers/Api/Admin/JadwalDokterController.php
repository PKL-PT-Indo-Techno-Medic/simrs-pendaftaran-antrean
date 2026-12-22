<?php

namespace App\Controllers\Api\Admin;

use App\Models\DokterModel;
use App\Models\JadwalDokterModel;
use App\Models\PoliklinikModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class JadwalDokterController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new JadwalDokterModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    public function create(): ResponseInterface
    {
        $data = $this->normalizeInput($this->getPayload());

        if ($error = $this->validateSchedule($data)) {
            return $error;
        }

        $model    = new JadwalDokterModel();
        $conflict = $model->findScheduleConflict(
            $data['dokter_id'],
            $data['hari_ke'],
            $data['jam_mulai'],
            $data['jam_selesai']
        );

        if ($conflict) {
            return $this->jsonError(
                sprintf(
                    'Bentrok jadwal! Dokter tersebut sudah memiliki praktik aktif di %s pada hari yang sama (%s - %s).',
                    $conflict['nama_poli'],
                    substr((string) $conflict['jam_mulai'], 0, 5),
                    substr((string) $conflict['jam_selesai'], 0, 5)
                ),
                409
            );
        }

        $id = $model->insert($data, true);

        return $this->jsonSuccess([
            'message' => 'Jadwal dokter berhasil ditambahkan.',
            'data'    => $model->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $model    = new JadwalDokterModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Jadwal dokter tidak ditemukan.', 404);
        }

        $data = $this->normalizeInput($this->getPayload(), $existing);

        if ($error = $this->validateSchedule($data)) {
            return $error;
        }

        if ($data['status_aktif']) {
            $conflict = $model->findScheduleConflict(
                $data['dokter_id'],
                $data['hari_ke'],
                $data['jam_mulai'],
                $data['jam_selesai'],
                $id
            );

            if ($conflict) {
                return $this->jsonError(
                    sprintf(
                        'Bentrok jadwal! Dokter tersebut sudah memiliki praktik aktif di %s (%s - %s).',
                        $conflict['nama_poli'],
                        substr((string) $conflict['jam_mulai'], 0, 5),
                        substr((string) $conflict['jam_selesai'], 0, 5)
                    ),
                    409
                );
            }
        }

        $model->update($id, $data);

        return $this->jsonSuccess([
            'message' => 'Jadwal dokter berhasil diperbarui.',
            'data'    => $model->find($id),
        ]);
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        $model    = new JadwalDokterModel();
        $existing = $model->find($id);
        if (! $existing) {
            return $this->jsonError('Jadwal dokter tidak ditemukan.', 404);
        }

        $newStatus = ! $this->toBool($existing['status_aktif']);
        if ($newStatus) {
            $conflict = $model->findScheduleConflict(
                (int) $existing['dokter_id'],
                (int) ($existing['hari_ke'] ?? $existing['hari_minggu'] ?? 1),
                (string) $existing['jam_mulai'],
                (string) $existing['jam_selesai'],
                $id
            );
            if ($conflict) {
                return $this->jsonError(
                    sprintf(
                        'Tidak dapat mengaktifkan jadwal karena bentrok dengan praktik aktif di %s (%s - %s).',
                        $conflict['nama_poli'],
                        substr((string) $conflict['jam_mulai'], 0, 5),
                        substr((string) $conflict['jam_selesai'], 0, 5)
                    ),
                    409
                );
            }
        }

        $model->update($id, ['status_aktif' => $newStatus]);

        return $this->jsonSuccess([
            'message' => 'Status jadwal dokter berhasil diubah.',
            'data'    => $model->find($id),
        ]);
    }

    private function normalizeInput(array $raw, ?array $existing = null): array
    {
        return [
            'dokter_id'             => (int) ($raw['dokter_id'] ?? $existing['dokter_id'] ?? 0),
            'poliklinik_id'         => (int) ($raw['poliklinik_id'] ?? $existing['poliklinik_id'] ?? 0),
            'hari_ke'               => (int) ($raw['hari_ke'] ?? $raw['hari_minggu'] ?? $existing['hari_ke'] ?? 1),
            'sesi'                  => strtoupper(trim((string) ($raw['sesi'] ?? $existing['sesi'] ?? 'PAGI'))),
            'jam_mulai'             => $this->normalizeTime((string) ($raw['jam_mulai'] ?? $existing['jam_mulai'] ?? '')),
            'jam_selesai'           => $this->normalizeTime((string) ($raw['jam_selesai'] ?? $existing['jam_selesai'] ?? '')),
            'kuota_default_jkn'     => (int) ($raw['kuota_default_jkn'] ?? $raw['kuota_jkn'] ?? $existing['kuota_default_jkn'] ?? 20),
            'kuota_default_non_jkn' => (int) ($raw['kuota_default_non_jkn'] ?? $raw['kuota_non_jkn'] ?? $existing['kuota_default_non_jkn'] ?? 10),
            'batas_tutup_menit'     => (int) ($raw['batas_tutup_menit'] ?? $existing['batas_tutup_menit'] ?? 60),
            'status_aktif'          => array_key_exists('status_aktif', $raw) ? $this->toBool($raw['status_aktif']) : ($existing ? $this->toBool($existing['status_aktif']) : true),
        ];
    }

    private function normalizeTime(string $time): string
    {
        $t = trim($time);
        if (preg_match('/^\d{2}:\d{2}$/', $t)) {
            return $t . ':00';
        }

        return $t;
    }

    private function validateSchedule(array $data): ?ResponseInterface
    {
        $validation = Services::validation();
        $validation->setRules([
            'dokter_id'             => 'required|integer|greater_than[0]',
            'poliklinik_id'         => 'required|integer|greater_than[0]',
            'hari_ke'               => 'required|integer|greater_than_equal_to[1]|less_than_equal_to[7]',
            'sesi'                  => 'required|in_list[PAGI,SIANG,SORE]',
            'jam_mulai'             => 'required|regex_match[/^\d{2}:\d{2}:\d{2}$/]',
            'jam_selesai'           => 'required|regex_match[/^\d{2}:\d{2}:\d{2}$/]',
            'kuota_default_jkn'     => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[500]',
            'kuota_default_non_jkn' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[500]',
            'batas_tutup_menit'     => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[240]',
        ]);

        if (! $validation->run($data)) {
            return $this->jsonError('Validasi jadwal dokter gagal.', 422, $validation->getErrors());
        }

        if ($data['jam_selesai'] <= $data['jam_mulai']) {
            return $this->jsonError('Jam selesai praktik harus lebih besar daripada jam mulai.', 422);
        }

        if (! (new DokterModel())->find($data['dokter_id'])) {
            return $this->jsonError('Dokter tidak ditemukan.', 422);
        }

        if (! (new PoliklinikModel())->find($data['poliklinik_id'])) {
            return $this->jsonError('Poliklinik tidak ditemukan.', 422);
        }

        return null;
    }
}
