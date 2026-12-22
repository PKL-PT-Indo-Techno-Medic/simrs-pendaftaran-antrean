<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\AuthContext;
use App\Services\AntrolTaskService;
use App\Services\SatuSehatService;
use App\Services\VClaimService;

class BridgingController extends BaseController
{
    protected VClaimService $vclaimService;
    protected AntrolTaskService $antrolService;
    protected SatuSehatService $satuSehatService;

    public function __construct()
    {
        $this->vclaimService    = new VClaimService();
        $this->antrolService    = new AntrolTaskService();
        $this->satuSehatService = new SatuSehatService();
    }

    /**
     * GET /api/v1/bridging/vclaim/peserta/{no_kartu}
     */
    public function cekPeserta(string $noKartu)
    {
        $tglSep          = $this->request->getGet('tgl_sep') ?: null;
        $simulateTimeout = filter_var($this->request->getGet('simulate_timeout') ?? false, FILTER_VALIDATE_BOOLEAN);

        $res = $this->vclaimService->cekPeserta($noKartu, $tglSep, null, $simulateTimeout);
        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * POST /api/v1/bridging/vclaim/sep
     * Check-in BPJS lengkap: Cek Peserta -> Sync Rujukan -> Terbit SEP -> Update CHECKED_IN
     */
    public function insertSep()
    {
        $payload         = $this->request->getJSON(true) ?? $this->request->getPost();
        $kodeBooking     = (string) ($payload['kode_booking'] ?? '');
        $noRujukan       = (string) ($payload['no_rujukan'] ?? '');
        $statusBiometrik = (string) ($payload['status_biometrik'] ?? 'VALID');
        $simulateTimeout = filter_var($payload['simulate_timeout'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $res = $this->vclaimService->terbitkanSep(
            $kodeBooking,
            $noRujukan,
            $statusBiometrik,
            AuthContext::user(),
            $this->request->getIPAddress(),
            $simulateTimeout
        );

        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * POST /api/v1/bridging/vclaim/sep/{no_sep}/cancel
     */
    public function cancelSep(string $noSep)
    {
        $res = $this->vclaimService->batalkanSep(
            $noSep,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * POST /api/v1/bridging/antrol/task
     * Sequencer ketat Task ID 1..7 & 99 (TC-06)
     */
    public function pushTask()
    {
        $payload         = $this->request->getJSON(true) ?? $this->request->getPost();
        $kodeBooking     = (string) ($payload['kode_booking'] ?? '');
        $taskId          = (int) ($payload['task_id'] ?? 0);
        $waktuMs         = isset($payload['waktu_ms']) && $payload['waktu_ms'] !== '' ? (int) $payload['waktu_ms'] : null;
        $simulateTimeout = filter_var($payload['simulate_timeout'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $res = $this->antrolService->pushTask($kodeBooking, $taskId, $waktuMs, $simulateTimeout);
        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * GET /api/v1/bridging/antrol/task/{kode_booking}
     */
    public function taskTimeline(string $kodeBooking)
    {
        $res = $this->antrolService->getTaskTimeline($kodeBooking);
        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }

    /**
     * POST /api/v1/bridging/satusehat/patients/{id}/sync
     */
    public function syncSatuSehatPatient(int $id)
    {
        $res = $this->satuSehatService->syncPatientIhs(
            $id,
            AuthContext::user(),
            $this->request->getIPAddress()
        );

        return $this->response->setStatusCode($res['http_status'])->setJSON($res);
    }
}
