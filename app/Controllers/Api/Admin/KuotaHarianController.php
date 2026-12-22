<?php

namespace App\Controllers\Api\Admin;

use App\Models\KuotaHarianModel;
use App\Services\KuotaGeneratorService;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class KuotaHarianController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $result = (new KuotaHarianModel())->getPaginatedList($this->request->getGet());

        return $this->jsonSuccess($result);
    }

    /**
     * Auto-Generator Kuota Harian (H sampai H+30 default) dari template jadwal dokter.
     */
    public function generate(): ResponseInterface
    {
        $raw            = $this->getPayload();
        $startDate      = trim((string) ($raw['tgl_mulai'] ?? date('Y-m-d')));
        $endDate        = trim((string) ($raw['tgl_selesai'] ?? date('Y-m-d', strtotime('+30 days'))));
        $jadwalDokterId = isset($raw['jadwal_dokter_id']) && is_numeric($raw['jadwal_dokter_id'])
            ? (int) $raw['jadwal_dokter_id']
            : null;

        try {
            $summary = (new KuotaGeneratorService())->generateRange($startDate, $endDate, $jadwalDokterId);

            return $this->jsonSuccess([
                'message' => sprintf(
                    'Generate kuota selesai (%s s.d. %s): %d slot baru dibuat, %d slot sudah ada dilewati.',
                    $summary['start_date'],
                    $summary['end_date'],
                    $summary['created'],
                    $summary['skipped']
                ),
                'data' => $summary,
            ]);
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    /**
     * Kontrol admin untuk mengubah status slot (BUKA/TUTUP/CUTI) dan kapasitas maksimum
     * tanpa merusak kuota yang sudah terpakai.
     */
    public function updateSlot(int $id): ResponseInterface
    {
        $raw            = $this->getPayload();
        $statusKuota    = (string) ($raw['status_kuota'] ?? $raw['status_slot'] ?? '');
        $rawJknMaks     = $raw['kuota_maks_jkn'] ?? $raw['kuota_jkn_maks'] ?? null;
        $rawNonJknMaks  = $raw['kuota_maks_non_jkn'] ?? $raw['kuota_non_jkn_maks'] ?? null;
        $kuotaJknMaks   = is_numeric($rawJknMaks) ? (int) $rawJknMaks : null;
        $kuotaNonJknMax = is_numeric($rawNonJknMaks) ? (int) $rawNonJknMaks : null;

        try {
            $updated = (new KuotaGeneratorService())->updateSlotControl(
                $id,
                $statusKuota,
                $kuotaJknMaks,
                $kuotaNonJknMax
            );

            return $this->jsonSuccess([
                'message' => 'Status slot kuota harian berhasil diperbarui.',
                'data'    => $updated,
            ]);
        } catch (Throwable $e) {
            $code = $e->getCode() === 404 ? 404 : 422;

            return $this->jsonError($e->getMessage(), $code);
        }
    }
}
