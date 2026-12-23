<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\AntreanLoketModel;
use App\Models\JadwalDokterModel;
use App\Models\PasienModel;
use App\Models\PenjaminModel;
use App\Services\AntreanLoketService;
use App\Services\CoreBridgeClient;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use InvalidArgumentException;
use Throwable;

class AntreanLoketController extends BaseAdminApiController
{
    public function index(): ResponseInterface
    {
        $params = $this->request->getGet();
        if (! isset($params['tgl_mulai']) && ! isset($params['tgl_selesai'])) {
            $today                 = date('Y-m-d');
            $params['tgl_mulai']   = $today;
            $params['tgl_selesai'] = $today;
        }

        $result = (new AntreanLoketModel())->getPaginatedList($params);

        return $this->jsonSuccess($result);
    }

    /**
     * Ambil tiket antrean loket (Zona 1/2, jenis BARU/ESKALASI/UMUM/PRIORITAS) + Hook Task ID 1.
     */
    public function ambilTiket(): ResponseInterface
    {
        $raw             = $this->getPayload();
        $zonaLayanan     = (string) ($raw['zona_layanan'] ?? $raw['zona'] ?? 'ZONA_1');
        $jenisAntrean    = (string) ($raw['jenis_antrean'] ?? $raw['jenis'] ?? $raw['tipe_loket'] ?? 'BARU');
        $catatanEskalasi = isset($raw['catatan_eskalasi']) ? (string) $raw['catatan_eskalasi'] : null;

        try {
            $res = (new AntreanLoketService())->ambilTiket($zonaLayanan, $jenisAntrean, $catatanEskalasi);

            return $this->jsonSuccess([
                'success'   => true,
                'status'    => 'OK',
                'message'   => 'Tiket ' . $res['ticket']['nomor_antrean_loket'] . ' berhasil dicetak (Task ID 1 tercatat).',
                'data'      => $res['ticket'],
                'task_hook' => $res['task_hook'],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            $code = $e->getCode() === 422 ? 422 : 500;

            return $this->jsonError('Gagal menerbitkan tiket loket: ' . $e->getMessage(), $code);
        }
    }

    /**
     * Panggil antrean berikutnya (atau tiket spesifik) + Hook Task ID 2.
     */
    public function panggil(): ResponseInterface
    {
        $raw              = $this->getPayload();
        $loketAdmisiId    = (int) ($raw['loket_admisi_id'] ?? $raw['loket_id'] ?? 0);
        $rawTicketId      = $raw['ticket_id'] ?? $raw['tiket_id'] ?? null;
        $specificTicketId = is_numeric($rawTicketId) ? (int) $rawTicketId : null;
        $hanyaPrioritas   = filter_var($raw['hanya_prioritas'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $user             = session()->get('user');
        $petugasId        = (int) ($user['id'] ?? 0);

        if ($loketAdmisiId <= 0) {
            return $this->jsonError('Pilih loket admisi terlebih dahulu.', 422);
        }

        try {
            $res = (new AntreanLoketService())->panggilTiket($loketAdmisiId, $petugasId, $specificTicketId, $hanyaPrioritas);

            return $this->jsonSuccess([
                'message'   => 'Memanggil nomor antrean ' . $res['ticket']['kode_tiket'] . ' (' . $res['ticket']['jenis_antrean'] . ' · Task ID 2 tercatat).',
                'data'      => $res['ticket'],
                'task_hook' => $res['task_hook'],
            ]);
        } catch (Throwable $e) {
            $code = $e->getCode() === 404 ? 404 : 422;

            return $this->jsonError($e->getMessage(), $code);
        }
    }

    /**
     * Panggil ulang tiket yang sedang DIPANGGIL (inkremen jumlah_panggil).
     */
    public function panggilUlang(int $id): ResponseInterface
    {
        $raw           = $this->getPayload();
        $loketAdmisiId = (int) ($raw['loket_admisi_id'] ?? 0);
        $user          = session()->get('user');
        $petugasId     = (int) ($user['id'] ?? 0);

        if ($loketAdmisiId <= 0) {
            return $this->jsonError('Pilih loket admisi terlebih dahulu.', 422);
        }

        try {
            $ticket = (new AntreanLoketService())->panggilUlang($id, $loketAdmisiId, $petugasId);

            return $this->jsonSuccess([
                'message' => 'Panggil ulang ' . $ticket['kode_tiket'] . ' (ke-' . $ticket['jumlah_panggil'] . ').',
                'data'    => $ticket,
            ]);
        } catch (Throwable $e) {
            $code = $e->getCode() === 404 ? 404 : 422;

            return $this->jsonError($e->getMessage(), $code);
        }
    }

    /**
     * Tandai tiket LEWAT.
     */
    public function lewat(int $id): ResponseInterface
    {
        $user      = session()->get('user');
        $petugasId = (int) ($user['id'] ?? 0);

        try {
            $ticket = (new AntreanLoketService())->lewatiTiket($id, $petugasId);

            return $this->jsonSuccess([
                'message' => 'Tiket ' . $ticket['kode_tiket'] . ' ditandai LEWAT.',
                'data'    => $ticket,
            ]);
        } catch (Throwable $e) {
            $code = $e->getCode() === 404 ? 404 : 422;

            return $this->jsonError($e->getMessage(), $code);
        }
    }

    /**
     * Tandai tiket SELESAI.
     */
    public function selesai(int $id): ResponseInterface
    {
        $user      = session()->get('user');
        $petugasId = (int) ($user['id'] ?? 0);

        try {
            $ticket = (new AntreanLoketService())->selesaikanTiket($id, $petugasId);

            return $this->jsonSuccess([
                'message' => 'Layanan loket untuk tiket ' . $ticket['kode_tiket'] . ' selesai.',
                'data'    => $ticket,
            ]);
        } catch (Throwable $e) {
            $code = $e->getCode() === 404 ? 404 : 422;

            return $this->jsonError($e->getMessage(), $code);
        }
    }

    /**
     * Form Loket Eskalasi / Registrasi Loket:
     * Menautkan antrean_loket_id dan meneruskan permintaan registrasi + SEP manual ke API Subsistem A (Dev 1).
     */
    public function eskalasiRegistrasi(): ResponseInterface
    {
        $raw = $this->getPayload();

        $validation = Services::validation();
        $validation->setRules([
            'antrean_loket_id' => 'required|integer|greater_than[0]',
            'pasien_id'        => 'required|integer|greater_than[0]',
            'jadwal_dokter_id' => 'required|integer|greater_than[0]',
            'penjamin_id'      => 'required|integer|greater_than[0]',
            'tgl_periksa'      => 'required|valid_date[Y-m-d]',
            'no_rujukan'       => 'permit_empty|max_length[40]',
            'status_biometrik' => 'permit_empty|max_length[40]',
            'catatan_eskalasi' => 'permit_empty|max_length[255]',
        ]);

        if (! $validation->run($raw)) {
            return $this->jsonError('Validasi form eskalasi loket gagal.', 422, $validation->getErrors());
        }

        $ticket       = (new AntreanLoketModel())->find((int) $raw['antrean_loket_id']);
        $ticketStatus = (string) ($ticket['status_panggil'] ?? $ticket['status_antrean'] ?? '');
        if (! $ticket || $ticketStatus !== 'DIPANGGIL') {
            return $this->jsonError('Tiket antrean loket harus berstatus DIPANGGIL sebelum ditautkan ke registrasi.', 422);
        }

        $pasien = (new PasienModel())->find((int) $raw['pasien_id']);
        if (! $pasien || ($pasien['status_pasien'] ?? '') !== 'AKTIF') {
            return $this->jsonError('Pasien tidak ditemukan atau tidak aktif.', 422);
        }

        $jadwal = (new JadwalDokterModel())->find((int) $raw['jadwal_dokter_id']);
        if (! $jadwal) {
            return $this->jsonError('Jadwal dokter tidak ditemukan.', 422);
        }

        $penjamin = (new PenjaminModel())->find((int) $raw['penjamin_id']);
        if (! $penjamin) {
            return $this->jsonError('Penjamin tidak ditemukan.', 422);
        }

        $user    = session()->get('user');
        $payload = [
            'antrean_loket_id' => (int) $ticket['id'],
            'pasien_id'        => (int) $pasien['id'],
            'jadwal_dokter_id' => (int) $jadwal['id'],
            'penjamin_id'      => (int) $penjamin['id'],
            'tgl_periksa'      => (string) $raw['tgl_periksa'],
            'kanal'            => 'LOKET',
            'is_eskalasi'      => true,
            'no_rujukan'       => trim((string) ($raw['no_rujukan'] ?? '')) ?: null,
            'status_biometrik' => trim((string) ($raw['status_biometrik'] ?? 'MANUAL_LOKET')),
            'catatan_eskalasi' => trim((string) ($raw['catatan_eskalasi'] ?? '')) ?: null,
            'petugas_id'       => (int) ($user['id'] ?? 0),
        ];

        $result = Services::coreBridge()->forwardLoketEscalationRegistration($payload);
        if (! $result['ok']) {
            return $this->jsonError($result['message'], $result['http_status'], $result['data'] ?? []);
        }

        return $this->jsonSuccess([
            'message' => $result['message'],
            'data'    => $result['data'] ?? [],
        ], $result['http_status']);
    }
}
