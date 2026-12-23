<?php

namespace App\Services;

use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Adapter Integrasi Subsistem B -> Subsistem A (Developer 1).
 *
 * Menjaga aturan Single Write Authority:
 * - Mengirim hook Task ID 1 & Task ID 2 ke AntrolTaskService (jika sudah tersedia di branch tergabung).
 * - Meneruskan pendaftaran loket (dengan antrean_loket_id) dan penerbitan SEP manual
 *   ke RegistrationService / VClaimService milik Subsistem A tanpa menulis kuota/registrasi langsung.
 */
class CoreBridgeClient
{
    /**
     * Trigger hook Antrol Task ID 1 (ambil tiket) atau Task ID 2 (panggil loket).
     *
     * @param array<string, mixed> $ticket
     *
     * @return array{task_id: int, status: string, forwarded: bool, waktu_ms: int, antrean_loket_id: int}
     */
    public function emitAntrolTaskHook(int $taskId, array $ticket): array
    {
        $waktuMs = $taskId === 1
            ? (int) ($ticket['waktu_ambil_ms'] ?? (strtotime((string) ($ticket['waktu_ambil'] ?? 'now')) * 1000))
            : (int) ($ticket['waktu_panggil_ms'] ?? (strtotime((string) ($ticket['waktu_panggil'] ?? 'now')) * 1000));

        $rawZona = strtoupper(trim((string) ($ticket['zona_layanan'] ?? '1')));
        $zonaInt = str_contains($rawZona, '2') ? 2 : 1;

        $payload = [
            'task_id'          => $taskId,
            'antrean_loket_id' => (int) $ticket['id'],
            'kode_tiket'       => (string) ($ticket['kode_tiket'] ?? $ticket['nomor_antrean_loket'] ?? ''),
            'zona_layanan'     => $zonaInt,
            'jenis_antrean'    => (string) ($ticket['jenis_antrean'] ?? ''),
            'waktu_ms'         => $waktuMs,
        ];

        $serviceClass = 'App\\Services\\AntrolTaskService';
        if (class_exists($serviceClass)) {
            $service = new $serviceClass();
            if (method_exists($service, 'recordLoketTask')) {
                $service->recordLoketTask($payload);

                return [
                    'task_id'          => $taskId,
                    'status'           => 'SENT',
                    'forwarded'        => true,
                    'waktu_ms'         => $waktuMs,
                    'antrean_loket_id' => (int) $ticket['id'],
                ];
            }
        }

        return [
            'task_id'          => $taskId,
            'status'           => 'QUEUED_FOR_CORE',
            'forwarded'        => false,
            'waktu_ms'         => $waktuMs,
            'antrean_loket_id' => (int) $ticket['id'],
        ];
    }

    /**
     * Teruskan registrasi loket + SEP manual eskalasi ke Subsistem A (Dev 1).
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardLoketEscalationRegistration(array $payload): array
    {
        $service    = new RegistrationService();
        $actorUser  = $this->resolveActorUser('ADMISI', (int) ($payload['petugas_id'] ?? 0));
        $ipAddress  = $this->getRequestIp();

        $bookingInput = [
            'pasien_id'        => (int) ($payload['pasien_id'] ?? 0),
            'jadwal_dokter_id' => (int) ($payload['jadwal_dokter_id'] ?? 0),
            'penjamin_id'      => (int) ($payload['penjamin_id'] ?? 0),
            'tgl_periksa'      => (string) ($payload['tgl_periksa'] ?? ''),
            'kanal_daftar'     => (string) ($payload['kanal_daftar'] ?? $payload['kanal'] ?? 'LOKET'),
            'jenis_kunjungan'  => (int) ($payload['jenis_kunjungan'] ?? 1),
            'antrean_loket_id' => isset($payload['antrean_loket_id']) ? (int) $payload['antrean_loket_id'] : null,
        ];

        $res = $service->createBooking($bookingInput, $actorUser, $ipAddress);
        if (! ($res['success'] ?? false)) {
            return [
                'ok'          => false,
                'http_status' => (int) ($res['http_status'] ?? 422),
                'message'     => (string) ($res['message'] ?? 'Gagal memproses registrasi loket.'),
                'data'        => is_array($res['data'] ?? null) ? $res['data'] : [],
            ];
        }

        $data        = $res['data'] ?? [];
        $kodeBooking = (string) ($data['kode_booking'] ?? '');
        $db          = Database::connect();
        $penjamin    = $db->table('penjamin')->where('id', $bookingInput['penjamin_id'])->get()->getRowArray();
        $wajibVclaim = $this->toPgBool($penjamin['wajib_bridging_vclaim'] ?? false);
        $tz          = new DateTimeZone('Asia/Jakarta');
        $today       = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $isHariH     = ($bookingInput['tgl_periksa'] === $today);

        $sepData    = null;
        $httpStatus = (int) ($res['http_status'] ?? 201);
        $message    = (string) ($res['message'] ?? 'Registrasi loket berhasil diproses.');

        if ($wajibVclaim && $isHariH) {
            $noRujukan = trim((string) ($payload['no_rujukan'] ?? ''));
            if ($noRujukan === '') {
                $lastRuj   = $db->table('rujukan_bpjs')->where('pasien_id', $bookingInput['pasien_id'])->orderBy('id', 'DESC')->get()->getRowArray();
                $noRujukan = (string) ($lastRuj['no_rujukan'] ?? '01230001' . date('my') . 'L' . str_pad((string) ($data['id'] ?? 0), 6, '0', STR_PAD_LEFT));
            }
            $rawBio = strtoupper(trim((string) ($payload['status_biometrik'] ?? 'VALID')));
            $bio    = in_array($rawBio, ['VALID', 'DIKECUALIKAN', 'PENDING'], true) ? $rawBio : 'DIKECUALIKAN';
            $sepRes = (new VClaimService())->terbitkanSep(
                $kodeBooking,
                $noRujukan,
                $bio,
                $actorUser,
                $ipAddress,
                false
            );
            $sepStatus = (int) ($sepRes['http_status'] ?? 500);
            if ($sepRes['success'] ?? false) {
                $sepData                = $sepRes['data'] ?? null;
                $data['status_antrean'] = 'CHECKED_IN';
                $data['sep']            = $sepData;
                $data['no_sep']         = $sepData['no_sep'] ?? null;
                $message                = 'Pendaftaran loket & SEP (' . ($data['no_sep'] ?? '-') . ') berhasil diterbitkan. Pasien siap menuju poliklinik.';
            } elseif ($sepStatus === 202) {
                $httpStatus             = 202;
                $data['status_antrean'] = 'PENDING_BRIDGING';
                $message                = (string) ($sepRes['message'] ?? 'Terdaftar lokal (PENDING_BRIDGING). SEP akan diproses otomatis saat server BPJS pulih.');
            } else {
                $message = 'Pendaftaran lokal tercatat (BOOKED), namun SEP gagal diterbitkan: ' . ($sepRes['message'] ?? 'Periksa kepesertaan BPJS.');
            }
        } elseif (! $wajibVclaim && $isHariH) {
            $ciRes = $service->checkIn($kodeBooking, $actorUser, $ipAddress, false);
            if ($ciRes['success'] ?? false) {
                $data['status_antrean'] = $ciRes['data']['status_antrean'] ?? 'CHECKED_IN';
                $message                = 'Pendaftaran loket & check-in pasien Umum berhasil (CHECKED_IN).';
            }
        }

        // Kirim Task ID 1 -> 2 -> 3 secara berurutan jika antrean_loket tertaut & kunjungan sudah CHECKED_IN
        $antrolTasks = [];
        if (! empty($bookingInput['antrean_loket_id']) && ($data['status_antrean'] ?? '') === 'CHECKED_IN') {
            $tiket = $db->table('antrean_loket')->where('id', $bookingInput['antrean_loket_id'])->get()->getRowArray();
            $nowMs = (int) round(microtime(true) * 1000);
            $t1Ms  = ($tiket && ! empty($tiket['waktu_ambil']))
                ? (new DateTimeImmutable((string) $tiket['waktu_ambil'], $tz))->getTimestamp() * 1000
                : ($nowMs - 120000);
            $rawPanggil = ($tiket && ! empty($tiket['waktu_panggil']))
                ? (new DateTimeImmutable((string) $tiket['waktu_panggil'], $tz))->getTimestamp() * 1000
                : ($nowMs - 60000);
            $t2Ms = max($rawPanggil, $t1Ms + 1000);
            $t3Ms = max($nowMs, $t2Ms + 1000);

            $antrol = new AntrolTaskService();
            foreach ([1 => $t1Ms, 2 => $t2Ms, 3 => $t3Ms] as $taskId => $ms) {
                $tr = $antrol->pushTask($kodeBooking, $taskId, $ms, false);
                $antrolTasks['task_' . $taskId] = $tr['data']['status_kirim'] ?? (($tr['success'] ?? false) ? 'SUCCESS' : 'FAILED');
            }
            $data['antrol_tasks'] = $antrolTasks;

            // Tandai tiket loket SELESAI
            $db->query(
                "UPDATE antrean_loket
                 SET status_panggil = 'SELESAI',
                     waktu_selesai = COALESCE(waktu_selesai, ?),
                     user_admisi_id = COALESCE(user_admisi_id, ?)
                 WHERE id = ?",
                [(new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s'), (int) $actorUser['id'], (int) $bookingInput['antrean_loket_id']]
            );
        }

        return [
            'ok'          => true,
            'http_status' => $httpStatus,
            'message'     => $message,
            'data'        => $data,
        ];
    }

    /**
     * Teruskan pemesanan Portal E-Pasien ke RegistrationService::createBooking() milik Dev 1.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardPortalBooking(array $payload): array
    {
        $service   = new RegistrationService();
        $actorUser = $this->resolveActorUser('PASIEN');
        $ipAddress = $this->getRequestIp();

        $bookingInput = [
            'pasien_id'        => (int) ($payload['pasien_id'] ?? 0),
            'jadwal_dokter_id' => (int) ($payload['jadwal_dokter_id'] ?? 0),
            'penjamin_id'      => (int) ($payload['penjamin_id'] ?? 0),
            'tgl_periksa'      => (string) ($payload['tgl_periksa'] ?? ''),
            'kanal_daftar'     => (string) ($payload['kanal_daftar'] ?? $payload['kanal'] ?? 'EPASIEN'),
            'jenis_kunjungan'  => (int) ($payload['jenis_kunjungan'] ?? 1),
        ];

        $res = $service->createBooking($bookingInput, $actorUser, $ipAddress);
        if (! ($res['success'] ?? false)) {
            return [
                'ok'          => false,
                'http_status' => (int) ($res['http_status'] ?? 422),
                'message'     => (string) ($res['message'] ?? 'Gagal membuat reservasi.'),
                'data'        => is_array($res['data'] ?? null) ? $res['data'] : [],
            ];
        }

        $data = is_array($res['data'] ?? null) ? $res['data'] : [];
        $data['nomor_antrean'] = $data['nomor_antrean_poli'] ?? null;
        $data['estimasi_jam']  = isset($data['estimasi_dilayani'])
            ? substr((string) $data['estimasi_dilayani'], 11, 5)
            : ($payload['estimasi_jam'] ?? null);

        return [
            'ok'          => true,
            'http_status' => (int) ($res['http_status'] ?? 201),
            'message'     => (string) ($res['message'] ?? 'Reservasi berhasil dibuat.'),
            'data'        => $data,
        ];
    }

    /**
     * Cek status reservasi berdasarkan Kode Booking (dengan penjagaan pemilik pasien_id anti-IDOR).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function lookupBookingStatus(string $kodeBooking, ?int $ownerPasienId = null): array
    {
        $row = (new RegistrationService())->findByKodeBooking($kodeBooking);
        if (! $row || ($ownerPasienId !== null && (int) ($row['pasien_id'] ?? 0) !== $ownerPasienId)) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Kode booking tidak ditemukan atau bukan milik akun Anda.',
            ];
        }

        $row['nomor_antrean'] = $row['nomor_antrean_poli'] ?? null;

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => 'Data reservasi ditemukan.',
            'data'        => $row,
        ];
    }

    /**
     * Teruskan pembatalan reservasi ke cancelBooking() atomik milik Dev 1 (Task ID 99).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardCancelBooking(string $kodeBooking, string $alasanBatal, ?int $ownerPasienId = null): array
    {
        $actorUser      = $this->resolveActorUser('PASIEN');
        $ipAddress      = $this->getRequestIp();
        $verifikasiNoRm = null;

        if ($ownerPasienId !== null) {
            $reg = (new RegistrationService())->findByKodeBooking($kodeBooking);
            if (! $reg) {
                return [
                    'ok'          => false,
                    'http_status' => 404,
                    'message'     => 'Kode booking tidak ditemukan.',
                ];
            }
            if ((int) ($reg['pasien_id'] ?? 0) !== $ownerPasienId) {
                return [
                    'ok'          => false,
                    'http_status' => 403,
                    'message'     => 'Verifikasi kepemilikan gagal. Reservasi ini bukan milik akun Anda.',
                ];
            }
            $verifikasiNoRm = (string) ($reg['no_rm'] ?? '');
        }

        $res = (new RegistrationService())->cancelBooking(
            $kodeBooking,
            $alasanBatal,
            $actorUser,
            $ipAddress,
            $verifikasiNoRm
        );

        return [
            'ok'          => (bool) ($res['success'] ?? false),
            'http_status' => (int) ($res['http_status'] ?? 422),
            'message'     => (string) ($res['message'] ?? 'Gagal membatalkan reservasi.'),
            'data'        => is_array($res['data'] ?? null) ? $res['data'] : [],
        ];
    }

    /**
     * Cari data booking pasien lama di Kios APM (Kode Booking, No. Kartu BPJS, NIK, atau No. RM).
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function lookupApmReservation(string $scanInput): array
    {
        $keyword = trim($scanInput);
        if ($keyword === '') {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Masukkan Kode Booking, Nomor Kartu BPJS, NIK, atau No. RM.',
            ];
        }

        $db    = Database::connect();
        $tz    = new DateTimeZone('Asia/Jakarta');
        $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');

        // Prioritaskan kunjungan HARI INI yang aktif, lalu fallback ke booking aktif terdekat
        $row = $db->query(
            "SELECT r.id AS registrasi_id, r.no_rawat, r.kode_booking,
                    r.nomor_antrean_poli, r.nomor_antrean_poli AS nomor_antrean,
                    r.kanal_daftar, r.jenis_kunjungan, r.estimasi_dilayani, r.waktu_checkin,
                    r.status_antrean, r.antrean_loket_id,
                    k.tgl_periksa,
                    j.sesi, j.jam_mulai, j.jam_selesai,
                    ps.id AS pasien_id, ps.no_rm, ps.nik, ps.no_bpjs,
                    ps.nama_lengkap, ps.nama_lengkap AS nama_pasien,
                    pl.kode_poli_rs, pl.kode_poli_bpjs, pl.nama_poli, pl.zona_layanan,
                    d.nama_dokter,
                    pj.kode_penjamin, pj.nama_penjamin, pj.tipe_penjamin, pj.wajib_bridging_vclaim,
                    s.no_sep, s.status_sep,
                    (
                        SELECT rj.no_rujukan
                        FROM rujukan_bpjs rj
                        WHERE rj.pasien_id = ps.id AND rj.status_rujukan = 'AKTIF'
                        ORDER BY rj.id DESC LIMIT 1
                    ) AS no_rujukan_aktif
             FROM registrasi_antrean r
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN pasien ps ON ps.id = r.pasien_id
             JOIN poliklinik pl ON pl.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             JOIN penjamin pj ON pj.id = r.penjamin_id
             LEFT JOIN sep_bpjs s ON s.registrasi_id = r.id AND s.status_sep = 'AKTIF'
             WHERE r.status_antrean IN ('BOOKED', 'PENDING_BRIDGING', 'CHECKED_IN')
               AND (
                   UPPER(r.kode_booking) = UPPER(?)
                   OR COALESCE(ps.no_bpjs, '') = ?
                   OR COALESCE(ps.nik, '') = ?
                   OR UPPER(ps.no_rm) = UPPER(?)
               )
             ORDER BY
               CASE WHEN k.tgl_periksa = ? THEN 0 ELSE 1 END,
               k.tgl_periksa ASC,
               r.id DESC
             LIMIT 1",
            [$keyword, $keyword, $keyword, $keyword, $today]
        )->getRowArray();

        if (! $row) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Data reservasi aktif tidak ditemukan untuk nomor/kode tersebut.',
            ];
        }

        $wajibVclaim = $this->toPgBool($row['wajib_bridging_vclaim'] ?? false);
        $isHariH     = ($row['tgl_periksa'] === $today);

        $row['wajib_bridging_vclaim'] = $wajibVclaim;
        $row['is_bpjs']               = $wajibVclaim;
        $row['is_hari_h']             = $isHariH;
        $row['bisa_checkin']          = $isHariH && in_array($row['status_antrean'], ['BOOKED', 'PENDING_BRIDGING'], true);

        return [
            'ok'          => true,
            'http_status' => 200,
            'message'     => $isHariH
                ? 'Data reservasi ditemukan. Silakan periksa detail kunjungan Anda.'
                : "Reservasi ditemukan untuk tanggal {$row['tgl_periksa']} (check-in mandiri hanya dapat dilakukan pada hari-H).",
            'data'        => $row,
        ];
    }

    /**
     * Eksekusi Check-in Mandiri APM (Task ID 3 + terbit SEP VClaim) lewat Engine Dev 1.
     * Menangani HTTP 200/201 (Sukses), 202 (PENDING_BRIDGING), 409 (Konflik), dan 422 (Eskalasi Loket).
     *
     * @param array<string, mixed> $options
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function forwardApmCheckIn(string $kodeBooking, array $options = []): array
    {
        $kodeBooking     = strtoupper(trim($kodeBooking));
        $noRujukan       = trim((string) ($options['no_rujukan'] ?? ''));
        $statusBiometrik = strtoupper(trim((string) ($options['status_biometrik'] ?? 'VALID')));
        $simulateTimeout = filter_var($options['simulate_timeout'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($kodeBooking === '') {
            return [
                'ok'          => false,
                'http_status' => 422,
                'message'     => 'Kode booking wajib disertakan untuk proses check-in.',
            ];
        }

        $db  = Database::connect();
        $reg = $db->query(
            'SELECT r.id, r.pasien_id, r.kode_booking, r.no_rawat, r.nomor_antrean_poli,
                    r.status_antrean, r.antrean_loket_id,
                    pj.wajib_bridging_vclaim, pj.nama_penjamin,
                    ps.no_rm, ps.nama_lengkap, ps.nama_lengkap AS nama_pasien,
                    pl.nama_poli, d.nama_dokter, k.tgl_periksa
             FROM registrasi_antrean r
             JOIN penjamin pj ON pj.id = r.penjamin_id
             JOIN pasien ps ON ps.id = r.pasien_id
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN poliklinik pl ON pl.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             WHERE UPPER(r.kode_booking) = UPPER(?)
             LIMIT 1',
            [$kodeBooking]
        )->getRowArray();

        if (! $reg) {
            return [
                'ok'          => false,
                'http_status' => 404,
                'message'     => 'Kode booking tidak ditemukan.',
            ];
        }

        $actorUser   = $this->resolveApmActorUser();
        $ipAddress   = service('request')->getIPAddress();
        $wajibVclaim = $this->toPgBool($reg['wajib_bridging_vclaim'] ?? false);
        $sepData     = null;
        $httpStatus  = 200;
        $message     = '';

        if ($wajibVclaim) {
            if ($noRujukan === '') {
                $ruj       = $db->table('rujukan_bpjs')->where('pasien_id', $reg['pasien_id'])->orderBy('id', 'DESC')->get()->getRowArray();
                $noRujukan = (string) ($ruj['no_rujukan'] ?? '01230001' . date('my') . 'P' . str_pad((string) $reg['id'], 6, '0', STR_PAD_LEFT));
            }

            $vclaimService = new VClaimService();
            $sepRes        = $vclaimService->terbitkanSep(
                (string) $reg['kode_booking'],
                $noRujukan,
                $statusBiometrik,
                $actorUser,
                $ipAddress,
                $simulateTimeout
            );

            $sepStatus = (int) ($sepRes['http_status'] ?? 500);
            if ($sepStatus === 202) {
                return [
                    'ok'          => true,
                    'http_status' => 202,
                    'message'     => (string) ($sepRes['message'] ?? 'Check-in tersimpan lokal, SEP sedang diproses otomatis (PENDING_BRIDGING).'),
                    'data'        => [
                        'kode_booking'       => $reg['kode_booking'],
                        'no_rawat'           => $reg['no_rawat'],
                        'nomor_antrean'      => $reg['nomor_antrean_poli'],
                        'nomor_antrean_poli' => $reg['nomor_antrean_poli'],
                        'status_antrean'     => 'PENDING_BRIDGING',
                        'tgl_periksa'        => $reg['tgl_periksa'],
                        'no_rm'              => $reg['no_rm'],
                        'nama_lengkap'       => $reg['nama_lengkap'],
                        'nama_pasien'        => $reg['nama_pasien'],
                        'nama_poli'          => $reg['nama_poli'],
                        'nama_dokter'        => $reg['nama_dokter'],
                        'nama_penjamin'      => $reg['nama_penjamin'],
                        'no_sep'             => null,
                    ],
                ];
            }

            if (! $sepRes['success'] && $sepStatus !== 409) {
                return [
                    'ok'          => false,
                    'http_status' => $sepStatus,
                    'message'     => (string) ($sepRes['message'] ?? 'Gagal menerbitkan SEP BPJS.'),
                    'data'        => is_array($sepRes['data'] ?? null) ? $sepRes['data'] : [],
                ];
            }

            $sepData    = $sepRes['data'] ?? $db->table('sep_bpjs')->where('registrasi_id', $reg['id'])->where('status_sep', 'AKTIF')->get()->getRowArray();
            $httpStatus = $sepStatus === 409 ? 200 : 201;
            $message    = $sepStatus === 409
                ? 'Reservasi sudah check-in dan SEP BPJS aktif ditemukan. Silakan cetak struk.'
                : 'Check-in berhasil dan SEP BPJS telah terbit. Silakan ambil cetakan & menuju poliklinik.';
        } else {
            $regService = new RegistrationService();
            $ciRes      = $regService->checkIn((string) $reg['kode_booking'], $actorUser, $ipAddress, false);

            if (! $ciRes['success']) {
                return [
                    'ok'          => false,
                    'http_status' => (int) ($ciRes['http_status'] ?? 422),
                    'message'     => (string) ($ciRes['message'] ?? 'Gagal melakukan check-in.'),
                    'data'        => is_array($ciRes['data'] ?? null) ? $ciRes['data'] : [],
                ];
            }

            $httpStatus = (int) ($ciRes['http_status'] ?? 200);
            $message    = 'Check-in berhasil. Silakan ambil struk antrean & menuju poliklinik.';
        }

        // Push Task ID 3 ke Antrol BPJS (khusus pasien lama jalur mandiri tanpa antrean loket)
        $taskRes = null;
        if ($reg['antrean_loket_id'] === null) {
            $antrolService = new AntrolTaskService();
            $taskRes       = $antrolService->pushTask((string) $reg['kode_booking'], 3, null, false);
        }

        return [
            'ok'          => true,
            'http_status' => $httpStatus,
            'message'     => $message,
            'data'        => [
                'kode_booking'       => $reg['kode_booking'],
                'no_rawat'           => $reg['no_rawat'],
                'nomor_antrean'      => $reg['nomor_antrean_poli'],
                'nomor_antrean_poli' => $reg['nomor_antrean_poli'],
                'status_antrean'     => 'CHECKED_IN',
                'tgl_periksa'        => $reg['tgl_periksa'],
                'no_rm'              => $reg['no_rm'],
                'nama_lengkap'       => $reg['nama_lengkap'],
                'nama_pasien'        => $reg['nama_pasien'],
                'nama_poli'          => $reg['nama_poli'],
                'nama_dokter'        => $reg['nama_dokter'],
                'nama_penjamin'      => $reg['nama_penjamin'],
                'no_sep'             => $sepData['no_sep'] ?? null,
                'sep'                => $sepData,
                'antrol_task_3'      => $taskRes['data'] ?? null,
            ],
        ];
    }

    /**
     * Ambil user aktif dari session web atau fallback ke akun resmi APM_KIOSK (apm_lobi_01)
     * agar AuditTrailService tetap mencatat user_id valid sesuai PMK 24/2022.
     *
     * @return array<string, mixed>
     */
    private function resolveApmActorUser(): array
    {
        if (! is_cli()) {
            $sessionUser = session()->get('user');
            if (is_array($sessionUser) && ! empty($sessionUser['id'])) {
                return $sessionUser;
            }
        }

        $db  = Database::connect();
        $apm = $db->query(
            "SELECT u.*, r.kode_role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE r.kode_role = 'APM_KIOSK'
             ORDER BY u.id ASC LIMIT 1"
        )->getRowArray();

        return $apm ?: ['id' => 1, 'username' => 'apm_lobi_01', 'kode_role' => 'APM_KIOSK'];
    }

    /**
     * Normalisasi boolean PostgreSQL ('t'/'f'/true/false/1/0) menjadi PHP bool.
     */
    private function toPgBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $str = strtolower(trim((string) $value));

        return in_array($str, ['t', 'true', '1', 'yes', 'on'], true);
    }

    /**
     * Memicu Retry Manual untuk entri BRIDGING_LOGS via Worker / Service Dev 1.
     *
     * @return array{ok: bool, http_status: int, message: string, data?: array<string, mixed>}
     */
    public function triggerBridgingRetry(int $bridgingLogId): array
    {
        $actorUser = $this->resolveActorUser('ADMIN');
        $ipAddress = $this->getRequestIp();
        $res       = (new BridgingRetryService())->manualRetryById($bridgingLogId, $actorUser, $ipAddress);

        return [
            'ok'          => (bool) ($res['success'] ?? false),
            'http_status' => (int) ($res['http_status'] ?? 422),
            'message'     => (string) ($res['message'] ?? 'Permintaan kirim ulang bridging telah diproses.'),
            'data'        => is_array($res['data'] ?? null) ? $res['data'] : [],
        ];
    }

    /**
     * Ambil user aktif dari session web, ID petugas eksplisit, atau fallback akun sesuai role.
     *
     * @return array<string, mixed>
     */
    private function resolveActorUser(string $fallbackRole, int $preferredUserId = 0): array
    {
        if (! is_cli()) {
            $sessionUser = session()->get('user');
            if (is_array($sessionUser) && ! empty($sessionUser['id'])) {
                return $sessionUser;
            }
        }

        $db = Database::connect();
        if ($preferredUserId > 0) {
            $user = $db->query(
                'SELECT u.*, r.kode_role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1',
                [$preferredUserId]
            )->getRowArray();
            if ($user) {
                return $user;
            }
        }

        $fallback = $db->query(
            'SELECT u.*, r.kode_role FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode_role = ? ORDER BY u.id ASC LIMIT 1',
            [strtoupper($fallbackRole)]
        )->getRowArray();

        return $fallback ?: ['id' => 1, 'username' => strtolower($fallbackRole), 'kode_role' => strtoupper($fallbackRole)];
    }

    private function getRequestIp(): string
    {
        return is_cli() ? '127.0.0.1' : service('request')->getIPAddress();
    }
}
