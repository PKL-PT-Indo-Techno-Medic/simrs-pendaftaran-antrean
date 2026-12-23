<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\RegistrationService;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class MjknWebhookController extends BaseController
{
    private DateTimeZone $tz;

    public function __construct()
    {
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * GET /api/ws-bpjs/token
     * Header: x-username, x-password (standar autentikasi WS RS BPJS Antrol V2)
     */
    public function token()
    {
        $username = trim((string) $this->request->getHeaderLine('x-username'));
        $password = (string) $this->request->getHeaderLine('x-password');

        $expectedUser = (string) (env('MJKN_WS_USERNAME') ?: 'bpjs_mjkn_ws');
        $expectedPass = (string) (env('MJKN_WS_PASSWORD') ?: 'MjknSecret2026!');

        if ($username === '' || ! hash_equals($expectedUser, $username) || ! hash_equals($expectedPass, $password)) {
            return $this->bpjsResponse(null, 201, 'Username atau Password WS BPJS tidak valid.', 401);
        }

        $exp     = time() + 3600;
        $payload = base64_encode((string) json_encode(['sub' => $username, 'exp' => $exp]));
        $secret  = (string) (env('encryption.key') ?: 'simrs-mjkn-hmac-key');
        $sig     = hash_hmac('sha256', $payload, $secret);

        return $this->bpjsResponse(['token' => "{$payload}.{$sig}"], 200, 'Ok', 200);
    }

    /**
     * POST /api/ws-bpjs/antrean (Ambil Antrean Resmi Mobile JKN)
     * Payload BPJS: nomorkartu, nik, nohp, kodepoli, norm, tanggalperiksa, kodedokter, jampraktek, jeniskunjungan, nomorreferensi
     */
    public function ambilAntrean()
    {
        if (! $this->verifyWsToken()) {
            return $this->bpjsResponse(null, 201, 'Token WS BPJS tidak valid atau kedaluwarsa.', 401);
        }

        $in             = $this->request->getJSON(true) ?? [];
        $nomorKartu     = trim((string) ($in['nomorkartu'] ?? ''));
        $nik            = trim((string) ($in['nik'] ?? ''));
        $kodePoliBpjs   = trim((string) ($in['kodepoli'] ?? ''));
        $noRm           = trim((string) ($in['norm'] ?? ''));
        $tanggalPeriksa = trim((string) ($in['tanggalperiksa'] ?? ''));
        $kodeDokterBpjs = trim((string) ($in['kodedokter'] ?? ''));
        $jamPraktek     = trim((string) ($in['jampraktek'] ?? ''));
        $jenisKunjungan = (int) ($in['jeniskunjungan'] ?? 1);

        if ($kodePoliBpjs === '' || $tanggalPeriksa === '' || $kodeDokterBpjs === '') {
            return $this->bpjsResponse(null, 201, 'Field kodepoli, kodedokter, dan tanggalperiksa wajib diisi.', 422);
        }

        $db = Database::connect();

        // 1. Cari Pasien berdasarkan No. BPJS / NIK / No. RM
        // Sesuai spesifikasi BPJS Antrol V2: jika tidak ditemukan -> return metadata.code = 202 (Pasien Baru)
        $pasien = $db->query(
            "SELECT id, no_rm, nama_lengkap, status_pasien
             FROM pasien
             WHERE status_pasien = 'AKTIF'
               AND (
                   (? != '' AND COALESCE(no_bpjs, '') = ?)
                   OR (? != '' AND COALESCE(nik, '') = ?)
                   OR (? != '' AND UPPER(no_rm) = UPPER(?))
               )
             LIMIT 1",
            [$nomorKartu, $nomorKartu, $nik, $nik, $noRm, $noRm]
        )->getRowArray();

        if (! $pasien) {
            return $this->bpjsResponse(
                ['pasienbaru' => 1],
                202,
                'Data pasien belum terdaftar di RS (Pasien Baru). Silakan mendaftar langsung di Loket Admisi membawa KTP.',
                200
            );
        }

        // 2. Terjemahkan kode_poli_bpjs & kode_dokter_bpjs (HFIS) -> jadwal_dokter_id pada tanggalperiksa
        $hariKe  = (int) (new DateTimeImmutable($tanggalPeriksa, $this->tz))->format('N');
        $jamAwal = '';
        if (str_contains($jamPraktek, '-')) {
            $jamAwal = trim(explode('-', $jamPraktek)[0]);
        }

        $jadwal = $db->query(
            "SELECT j.id AS jadwal_dokter_id, j.jam_mulai, j.jam_selesai,
                    p.nama_poli, d.nama_dokter
             FROM jadwal_dokter j
             JOIN poliklinik p ON p.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             WHERE UPPER(p.kode_poli_bpjs) = UPPER(?)
               AND UPPER(d.kode_dokter_bpjs) = UPPER(?)
               AND j.hari_ke = ?
               AND j.status_aktif = TRUE
               AND p.status_aktif = TRUE
               AND d.status_aktif = TRUE
             ORDER BY
               CASE WHEN ? != '' AND LEFT(j.jam_mulai::text, 5) = ? THEN 0 ELSE 1 END,
               j.id ASC
             LIMIT 1",
            [$kodePoliBpjs, $kodeDokterBpjs, $hariKe, $jamAwal, $jamAwal]
        )->getRowArray();

        if (! $jadwal) {
            return $this->bpjsResponse(null, 201, 'Jadwal dokter HFIS tidak ditemukan pada tanggal periksa tersebut.', 404);
        }

        $penjaminBpjs = $db->query(
            "SELECT id FROM penjamin WHERE UPPER(tipe_penjamin) = 'BPJS' ORDER BY id ASC LIMIT 1"
        )->getRowArray();

        if (! $penjaminBpjs) {
            return $this->bpjsResponse(null, 201, 'Master penjamin BPJS belum dikonfigurasi.', 500);
        }

        // 3. Delegasikan ke Single Write Authority: RegistrationService::createBooking()
        $regService = new RegistrationService();
        $actorWs    = $this->resolveSystemActor();
        $res        = $regService->createBooking([
            'pasien_id'        => (int) $pasien['id'],
            'jadwal_dokter_id' => (int) $jadwal['jadwal_dokter_id'],
            'penjamin_id'      => (int) $penjaminBpjs['id'],
            'tgl_periksa'      => $tanggalPeriksa,
            'kanal_daftar'     => 'MJKN',
            'jenis_kunjungan'  => $jenisKunjungan,
        ], $actorWs, $this->request->getIPAddress());

        if (! ($res['success'] ?? false)) {
            return $this->bpjsResponse(null, 201, (string) ($res['message'] ?? 'Pendaftaran MJKN gagal.'), $res['http_status'] ?? 422);
        }

        $d     = $res['data'];
        $kuota = $db->query(
            'SELECT kuota_maks_jkn, kuota_terpakai_jkn, kuota_maks_non_jkn, kuota_terpakai_non_jkn, nomor_urut_terakhir
             FROM kuota_harian
             WHERE jadwal_dokter_id = ? AND tgl_periksa = ?
             LIMIT 1',
            [(int) $jadwal['jadwal_dokter_id'], $tanggalPeriksa]
        )->getRowArray();

        $estimasiMs = ! empty($d['estimasi_dilayani'])
            ? (new DateTimeImmutable((string) $d['estimasi_dilayani'], $this->tz))->getTimestamp() * 1000
            : (int) round(microtime(true) * 1000);

        return $this->bpjsResponse([
            'nomorantrean'     => $d['nomor_antrean_poli'],
            'angkaantrean'     => (int) ($kuota['nomor_urut_terakhir'] ?? 1),
            'kodebooking'      => $d['kode_booking'],
            'norm'             => $pasien['no_rm'],
            'namapoli'         => $jadwal['nama_poli'],
            'namadokter'       => $jadwal['nama_dokter'],
            'estimasidilayani' => $estimasiMs,
            'sisakuotajkn'     => max(0, (int) $kuota['kuota_maks_jkn'] - (int) $kuota['kuota_terpakai_jkn']),
            'kuotajkn'         => (int) $kuota['kuota_maks_jkn'],
            'sisakuotanonjkn'  => max(0, (int) $kuota['kuota_maks_non_jkn'] - (int) $kuota['kuota_terpakai_non_jkn']),
            'kuotanonjkn'      => (int) $kuota['kuota_maks_non_jkn'],
            'keterangan'       => 'Peserta harap datang 30 menit lebih awal untuk Check-in di Kios APM.',
        ], 200, 'Ok', 200);
    }

    /**
     * POST /api/ws-bpjs/antrean/status (Sisa Antrean Real-Time Format BPJS)
     */
    public function sisaAntrean()
    {
        if (! $this->verifyWsToken()) {
            return $this->bpjsResponse(null, 201, 'Token WS BPJS tidak valid atau kedaluwarsa.', 401);
        }

        $in          = $this->request->getJSON(true) ?? [];
        $kodeBooking = trim((string) ($in['kodebooking'] ?? ''));

        if ($kodeBooking === '') {
            return $this->bpjsResponse(null, 201, 'kodebooking wajib diisi.', 422);
        }

        $ticket = (new RegistrationService())->getLiveTicketByKodeBooking($kodeBooking);
        if (! $ticket) {
            return $this->bpjsResponse(null, 201, 'Antrean tidak ditemukan.', 404);
        }

        $rt = $ticket['antrean_realtime'];

        return $this->bpjsResponse([
            'nomorantrean'   => $ticket['nomor_antrean_poli'],
            'namapoli'       => $ticket['nama_poli'],
            'namadokter'     => $ticket['nama_dokter'],
            'sisaantrean'    => (int) $rt['sisa_antrean_di_depan'],
            'antreanpanggil' => $rt['sedang_dilayani'],
            'waktutunggu'    => (int) $rt['sisa_antrean_di_depan'] * 600,
            'keterangan'     => "Status saat ini: {$ticket['status_antrean']}",
        ], 200, 'Ok', 200);
    }

    /**
     * POST /api/ws-bpjs/antrean/batal (Pembatalan Resmi dari Mobile JKN -> Task ID 99)
     */
    public function batalAntrean()
    {
        if (! $this->verifyWsToken()) {
            return $this->bpjsResponse(null, 201, 'Token WS BPJS tidak valid atau kedaluwarsa.', 401);
        }

        $in          = $this->request->getJSON(true) ?? [];
        $kodeBooking = trim((string) ($in['kodebooking'] ?? ''));
        $keterangan  = trim((string) ($in['keterangan'] ?? 'Dibatalkan oleh peserta melalui Mobile JKN'));

        if ($kodeBooking === '') {
            return $this->bpjsResponse(null, 201, 'kodebooking wajib diisi.', 422);
        }

        $res = (new RegistrationService())->cancelBooking(
            $kodeBooking,
            $keterangan,
            $this->resolveSystemActor(),
            $this->request->getIPAddress()
        );

        if (! ($res['success'] ?? false)) {
            return $this->bpjsResponse(null, 201, (string) ($res['message'] ?? 'Pembatalan gagal.'), $res['http_status'] ?? 422);
        }

        return $this->bpjsResponse(null, 200, 'Ok', 200);
    }

    /**
     * POST /api/ws-bpjs/antrean/checkin (Check-in dari Mobile JKN)
     */
    public function checkIn()
    {
        if (! $this->verifyWsToken()) {
            return $this->bpjsResponse(null, 201, 'Token WS BPJS tidak valid atau kedaluwarsa.', 401);
        }

        $in          = $this->request->getJSON(true) ?? [];
        $kodeBooking = trim((string) ($in['kodebooking'] ?? ''));

        if ($kodeBooking === '') {
            return $this->bpjsResponse(null, 201, 'kodebooking wajib diisi.', 422);
        }

        $res = (new RegistrationService())->checkIn(
            $kodeBooking,
            $this->resolveSystemActor(),
            $this->request->getIPAddress(),
            false
        );

        if (! ($res['success'] ?? false)) {
            return $this->bpjsResponse(null, 201, (string) ($res['message'] ?? 'Check-in gagal.'), $res['http_status'] ?? 422);
        }

        return $this->bpjsResponse(null, 200, 'Ok', 200);
    }

    private function verifyWsToken(): bool
    {
        $token    = trim((string) $this->request->getHeaderLine('x-token'));
        $username = trim((string) $this->request->getHeaderLine('x-username'));
        $expected = (string) (env('MJKN_WS_USERNAME') ?: 'bpjs_mjkn_ws');

        if ($token === '' || ! str_contains($token, '.') || ! hash_equals($expected, $username)) {
            return false;
        }

        [$payloadB64, $sig] = explode('.', $token, 2);
        $secret             = (string) (env('encryption.key') ?: 'simrs-mjkn-hmac-key');
        $calcSig            = hash_hmac('sha256', $payloadB64, $secret);

        if (! hash_equals($calcSig, $sig)) {
            return false;
        }

        $decoded = json_decode((string) base64_decode($payloadB64, true), true);

        return is_array($decoded) && (($decoded['exp'] ?? 0) >= time());
    }

    private function resolveSystemActor(): array
    {
        $db  = Database::connect();
        $row = $db->query(
            "SELECT u.id, u.username, r.kode_role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE r.kode_role = 'APM_KIOSK'
             ORDER BY u.id ASC LIMIT 1"
        )->getRowArray();

        return $row ?: ['id' => 1, 'username' => 'bpjs_mjkn_ws', 'kode_role' => 'APM_KIOSK'];
    }

    private function bpjsResponse(?array $data, int $metaCode, string $message, int $httpStatus)
    {
        $body = [
            'metadata' => [
                'message' => $message,
                'code'    => $metaCode,
            ],
        ];
        if ($data !== null) {
            $body = ['response' => $data] + $body;
        }

        return $this->response->setStatusCode($httpStatus)->setJSON($body);
    }
}
