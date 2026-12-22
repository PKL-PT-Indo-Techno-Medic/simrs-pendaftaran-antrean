<?php

namespace App\Services;

use App\Helpers\BpjsCryptoHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class VClaimService
{
    protected BaseConnection $db;
    protected BpjsCryptoHelper $crypto;
    protected AuditTrailService $auditService;
    protected DateTimeZone $tz;

    private string $mode;
    private string $baseUrl;
    private string $userKey;
    private string $ppkPelayanan;
    private int $timeoutSeconds;

    public function __construct()
    {
        $this->db             = Database::connect();
        $this->crypto         = new BpjsCryptoHelper();
        $this->auditService   = new AuditTrailService();
        $this->tz             = new DateTimeZone('Asia/Jakarta');

        $this->mode           = strtolower((string) env('BPJS_MODE', 'mock'));
        $this->baseUrl        = rtrim((string) env('BPJS_VCLAIM_BASE_URL', ''), '/');
        $this->userKey        = (string) env('BPJS_VCLAIM_USER_KEY', '');
        $this->ppkPelayanan   = (string) env('BPJS_PPK_PELAYANAN', '0123R001');
        $this->timeoutSeconds = (int) (env('BPJS_TIMEOUT_SECONDS') ?: 10);
    }

    /**
     * 1. CEK STATUS KEPESERTAAN BPJS 
     */
    public function cekPeserta(string $noKartu, ?string $tglSep = null, ?int $registrasiId = null, bool $simulateTimeout = false): array
    {
        $tgl      = $tglSep ?? (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $endpoint = "/Peserta/nokartu/{$noKartu}/tglSEP/{$tgl}";

        return $this->sendVClaimRequest('GET', $endpoint, null, $registrasiId, [
            'mock_type'        => 'PESERTA',
            'no_kartu'         => $noKartu,
            'simulate_timeout' => $simulateTimeout,
        ]);
    }

    /**
     * 2. TARIK & SIMPAN RUJUKAN FKTP KE TABEL rujukan_bpjs 
     */
    public function syncRujukan(int $pasienId, string $noRujukan, ?int $registrasiId = null, bool $simulateTimeout = false): array
    {
        $endpoint = "/Rujukan/{$noRujukan}";
        $res      = $this->sendVClaimRequest('GET', $endpoint, null, $registrasiId, [
            'mock_type'        => 'RUJUKAN',
            'no_rujukan'       => $noRujukan,
            'simulate_timeout' => $simulateTimeout,
        ]);

        if (! $res['success']) {
            return $res;
        }

        $rData          = $res['data']['rujukan'] ?? [];
        $tglKunjungan   = $rData['tglKunjungan'] ?? date('Y-m-d');
        $tglHabis       = (new DateTimeImmutable($tglKunjungan, $this->tz))->modify('+90 days')->format('Y-m-d');
        $today          = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $statusRujukan  = ($tglHabis < $today) ? 'KADALUARSA' : 'AKTIF';

        $saved = $this->db->query(
            "INSERT INTO rujukan_bpjs (
                pasien_id, no_rujukan, jenis_rujukan, kode_faskes_perujuk, nama_faskes_perujuk,
                kode_poli_tujuan_bpjs, kode_diagnosa_icd10, tgl_rujukan, tgl_habis_berlaku, status_rujukan
             ) VALUES (?, ?, 'FKTP', ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (no_rujukan) DO UPDATE SET
                kode_poli_tujuan_bpjs = EXCLUDED.kode_poli_tujuan_bpjs,
                kode_diagnosa_icd10   = EXCLUDED.kode_diagnosa_icd10,
                status_rujukan        = EXCLUDED.status_rujukan
             RETURNING *",
            [
                $pasienId,
                $noRujukan,
                $rData['provPerujuk']['kode'] ?? '01230001',
                $rData['provPerujuk']['nama'] ?? 'Puskesmas Bantul I',
                $rData['poliRujukan']['kode'] ?? 'INT',
                $rData['diagnosa']['kode'] ?? 'I10',
                $tglKunjungan,
                $tglHabis,
                $statusRujukan,
            ]
        )->getRowArray();

        if ($statusRujukan === 'KADALUARSA') {
            return [
                'success'     => false,
                'http_status' => 422,
                'message'     => "Rujukan {$noRujukan} sudah kedaluwarsa sejak {$tglHabis}. Arahkan pasien perbarui rujukan FKTP.",
                'data'        => $saved,
            ];
        }

        return [
            'success'     => true,
            'http_status' => 200,
            'message'     => 'Rujukan FKTP valid dan tersimpan.',
            'data'        => $saved,
        ];
    }

    /**
     * 3. TERBITKAN SEP OTOMATIS & SIMPAN KE sep_bpjs 
     */
    public function terbitkanSep(
        string $kodeBooking,
        string $noRujukan,
        string $statusBiometrik,
        array $actorUser,
        string $ipAddress,
        bool $simulateTimeout = false
    ): array {
        $kodeBooking     = trim($kodeBooking);
        $noRujukan       = trim($noRujukan);
        $statusBiometrik = strtoupper(trim($statusBiometrik));

        if (! in_array($statusBiometrik, ['VALID', 'DIKECUALIKAN', 'PENDING'], true)) {
            return $this->fail(422, 'status_biometrik harus bernilai VALID, DIKECUALIKAN, atau PENDING.');
        }

        if ($statusBiometrik === 'PENDING') {
            return $this->fail(422, 'Validasi biometrik (Fingerprint/FRISTA BPJS) belum selesai. Arahkan pasien ke loket eskalasi.');
        }

        // Ambil data registrasi + pasien + poli + dokter + penjamin
        $reg = $this->db->query(
            'SELECT r.*, k.tgl_periksa,
                    ps.no_rm, ps.nik, ps.no_bpjs, ps.nama_lengkap AS nama_pasien,
                    pl.kode_poli_bpjs, pl.nama_poli,
                    d.kode_dokter_bpjs, d.nama_dokter,
                    pj.wajib_bridging_vclaim, pj.nama_penjamin
             FROM registrasi_antrean r
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN pasien ps ON ps.id = r.pasien_id
             JOIN poliklinik pl ON pl.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             JOIN penjamin pj ON pj.id = r.penjamin_id
             WHERE r.kode_booking = ?
             LIMIT 1',
            [$kodeBooking]
        )->getRowArray();

        if (! $reg) {
            return $this->fail(404, 'Kode booking tidak ditemukan.');
        }

        if (! $this->isPgBoolTrue($reg['wajib_bridging_vclaim'])) {
            return $this->fail(422, "Registrasi ini menggunakan penjamin {$reg['nama_penjamin']}, tidak memerlukan penerbitan SEP BPJS.");
        }

        if (empty($reg['no_bpjs'])) {
            return $this->fail(422, 'Nomor kartu BPJS pasien kosong. Lengkapi di loket admisi terlebih dahulu.');
        }

        // Cegah terbit SEP ganda untuk registrasi yang sama
        $existingSep = $this->db->table('sep_bpjs')->where('registrasi_id', $reg['id'])->get()->getRowArray();
        if ($existingSep && $existingSep['status_sep'] === 'AKTIF') {
            return $this->fail(409, "SEP sudah pernah diterbitkan untuk kunjungan ini ({$existingSep['no_sep']}).");
        }

        $registrasiId = (int) $reg['id'];

        // Langkah A: Cek Kepesertaan Aktif ke VClaim
        $cekPeserta = $this->cekPeserta($reg['no_bpjs'], $reg['tgl_periksa'], $registrasiId, $simulateTimeout);
        if (! $cekPeserta['success']) {
            if (($cekPeserta['is_transient'] ?? false) === true) {
                $this->markPendingBridging($registrasiId, $reg['status_antrean'], [
                    'kode_booking'     => $kodeBooking,
                    'no_rujukan'       => $noRujukan,
                    'status_biometrik' => $statusBiometrik,
                ], $actorUser, $ipAddress);

                return [
                    'success'     => false,
                    'http_status' => 202,
                    'message'     => 'Server BPJS sedang timeout/gangguan. Kunjungan disimpan lokal (PENDING_BRIDGING) dan masuk antrean Auto-Retry.',
                    'data'        => ['kode_booking' => $kodeBooking, 'status_antrean' => 'PENDING_BRIDGING'],
                ];
            }
            return $cekPeserta;
        }

        $pesertaInfo  = $cekPeserta['data']['peserta'] ?? [];
        $statusAktif  = strtoupper((string) ($pesertaInfo['statusPeserta']['keterangan'] ?? ''));
        $kelasHak     = (string) ($pesertaInfo['hakKelas']['kode'] ?? '3');

        if ($statusAktif !== 'AKTIF') {
            return $this->fail(422, "Status kepesertaan BPJS tidak aktif ({$statusAktif}). Arahkan pasien ke loket eskalasi.");
        }

        // Langkah B: Tarik & Simpan Rujukan ke rujukan_bpjs
        $rujukanRes = $this->syncRujukan((int) $reg['pasien_id'], $noRujukan, $registrasiId, false);
        if (! $rujukanRes['success']) {
            return $rujukanRes;
        }
        $rujukan = $rujukanRes['data'];

        // Langkah C: Kirim Permintaan Insert SEP 2.0 ke VClaim
        $sepPayload = [
            'request' => [
                't_sep' => [
                    'noKartu'      => $reg['no_bpjs'],
                    'tglSep'       => $reg['tgl_periksa'],
                    'ppkPelayanan' => $this->ppkPelayanan,
                    'jnsPelayanan' => '2', // Rawat Jalan
                    'klsRawat'     => ['klsRawatHak' => $kelasHak],
                    'noMR'         => $reg['no_rm'],
                    'rujukan'      => [
                        'asalRujukan' => '1',
                        'tglRujukan'  => $rujukan['tgl_rujukan'],
                        'noRujukan'   => $rujukan['no_rujukan'],
                        'ppkRujukan'  => $rujukan['kode_faskes_perujuk'],
                    ],
                    'diagAwal'     => $rujukan['kode_diagnosa_icd10'],
                    'poli'         => ['tujuan' => $reg['kode_poli_bpjs'] ?? 'INT', 'eksekutif' => '0'],
                    'dpjpLayan'    => $reg['kode_dokter_bpjs'] ?? '10045',
                    'user'         => $actorUser['username'] ?? 'simrs_apm',
                ],
            ],
        ];

        $insertRes = $this->sendVClaimRequest('POST', '/SEP/2.0/insert', $sepPayload, $registrasiId, [
            'mock_type' => 'INSERT_SEP',
            'no_kartu'  => $reg['no_bpjs'],
            'nama'      => $reg['nama_pasien'],
            'no_rm'     => $reg['no_rm'],
            'tgl_sep'   => $reg['tgl_periksa'],
            'poli'      => $reg['nama_poli'],
            'diag_awal' => $rujukan['kode_diagnosa_icd10'],
            'kelas_hak' => $kelasHak,
        ]);

        if (! $insertRes['success']) {
            if (($insertRes['is_transient'] ?? false) === true) {
                $this->markPendingBridging($registrasiId, $reg['status_antrean'], [
                    'kode_booking'     => $kodeBooking,
                    'no_rujukan'       => $noRujukan,
                    'status_biometrik' => $statusBiometrik,
                ], $actorUser, $ipAddress);
                return [
                    'success'     => false,
                    'http_status' => 202,
                    'message'     => 'Gagal menghubungi VClaim saat insert SEP. Status diset PENDING_BRIDGING untuk Auto-Retry.',
                    'data'        => ['kode_booking' => $kodeBooking, 'status_antrean' => 'PENDING_BRIDGING'],
                ];
            }
            return $insertRes;
        }

        $sepResult = $insertRes['data']['sep'] ?? [];
        $noSep     = (string) ($sepResult['noSep'] ?? '');
        $nowSql    = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s');

        // Langkah D: Simpan SEP + Update Registrasi ke CHECKED_IN dalam 1 Transaksi Atomik
        $this->db->transBegin();
        try {
            $sepRow = $this->db->query(
                "INSERT INTO sep_bpjs (
                    registrasi_id, rujukan_id, no_sep, kode_diagnosa_awal,
                    kelas_hak, status_biometrik, payload_response_raw, status_sep, tgl_terbit
                 ) VALUES (?, ?, ?, ?, ?, ?, ?::jsonb, 'AKTIF', ?)
                 RETURNING id, no_sep, tgl_terbit",
                [
                    $registrasiId,
                    $rujukan['id'],
                    $noSep,
                    $rujukan['kode_diagnosa_icd10'],
                    $kelasHak,
                    $statusBiometrik,
                    json_encode($insertRes['data'], JSON_UNESCAPED_UNICODE),
                    $nowSql,
                ]
            )->getRowArray();

            // Transisi otomatis ke CHECKED_IN jika masih BOOKED atau PENDING_BRIDGING
            if (in_array($reg['status_antrean'], [VisitStateMachine::STATUS_BOOKED, VisitStateMachine::STATUS_PENDING_BRIDGING], true)) {
                VisitStateMachine::assertTransition($reg['status_antrean'], VisitStateMachine::STATUS_CHECKED_IN);
                $this->db->query(
                    "UPDATE registrasi_antrean
                     SET status_antrean = 'CHECKED_IN',
                         waktu_checkin = COALESCE(waktu_checkin, ?)
                     WHERE id = ?",
                    [$nowSql, $registrasiId]
                );
            }

            $this->auditService->record(
                (int) $actorUser['id'],
                'CREATE',
                'sep_bpjs',
                (int) $sepRow['id'],
                null,
                [
                    'no_sep'           => $noSep,
                    'kode_booking'     => $kodeBooking,
                    'no_bpjs'          => $reg['no_bpjs'],
                    'status_biometrik' => $statusBiometrik,
                ],
                $ipAddress
            );

            $this->db->transCommit();

            return [
                'success'     => true,
                'http_status' => 201,
                'message'     => 'SEP BPJS berhasil diterbitkan dan status kunjungan diperbarui ke CHECKED_IN.',
                'data'        => [
                    'sep_id'          => (int) $sepRow['id'],
                    'no_sep'          => $noSep,
                    'kode_booking'    => $kodeBooking,
                    'no_rawat'        => $reg['no_rawat'],
                    'tgl_terbit'      => $sepRow['tgl_terbit'],
                    'kelas_hak'       => $kelasHak,
                    'diagnosa_awal'   => $rujukan['kode_diagnosa_icd10'],
                    'bridging_mode'   => $this->mode,
                    'payload_cetak'   => $insertRes['data'],
                ],
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            return $this->fail(500, 'Gagal menyimpan data SEP ke database: ' . $e->getMessage());
        }
    }

    /**
     * 4. PEMBATALAN SEP DI VCLAIM & LOKAL (Anti-Delete: status_sep = 'BATAL')
     */
    public function batalkanSep(string $noSep, array $actorUser, string $ipAddress): array
    {
        $sep = $this->db->table('sep_bpjs')->where('no_sep', trim($noSep))->get()->getRowArray();
        if (! $sep) {
            return $this->fail(404, 'Nomor SEP tidak ditemukan.');
        }
        if ($sep['status_sep'] === 'BATAL') {
            return $this->fail(422, 'SEP tersebut sudah berstatus BATAL.');
        }

        $payload = [
            'request' => [
                't_sep' => [
                    'noSep' => $sep['no_sep'],
                    'user'  => $actorUser['username'] ?? 'simrs_admisi',
                ],
            ],
        ];

        $res = $this->sendVClaimRequest('DELETE', '/SEP/2.0/delete', $payload, (int) $sep['registrasi_id'], [
            'mock_type' => 'DELETE_SEP',
            'no_sep'    => $sep['no_sep'],
        ]);

        if (! $res['success']) {
            return $res;
        }

        $this->db->query("UPDATE sep_bpjs SET status_sep = 'BATAL' WHERE id = ?", [$sep['id']]);
        $this->auditService->record(
            (int) $actorUser['id'],
            'BATAL',
            'sep_bpjs',
            (int) $sep['id'],
            ['status_sep' => $sep['status_sep']],
            ['status_sep' => 'BATAL', 'no_sep' => $sep['no_sep']],
            $ipAddress
        );

        return [
            'success'     => true,
            'http_status' => 200,
            'message'     => "SEP {$sep['no_sep']} berhasil dibatalkan.",
        ];
    }

    /**
     * DISPATCHER TUNGGAL VCLAIM (Mendukung Mock Enkripsi Nyata & HTTP Sandbox/Production)
     */
    private function sendVClaimRequest(
        string $method,
        string $endpoint,
        ?array $body,
        ?int $registrasiId,
        array $mockContext = []
    ): array {
        $startMs   = microtime(true);
        $authPack  = $this->crypto->buildHeaders($this->userKey);
        $tStamp    = $authPack['timestamp'];
        $headers   = $authPack['headers'];

        $httpStatus   = 0;
        $rawMeta      = [];
        $decrypted    = null;
        $errorMessage = null;
        $statusRetry  = 'NONE';
        $isTransient  = false;

        try {
            if ($this->mode === 'mock') {
                // Simulasi gangguan jaringan / timeout (>10 detik) untuk uji TC-04
                if (! empty($mockContext['simulate_timeout'])) {
                    throw new \RuntimeException('cURL error 28: Connection timed out after 10001 milliseconds');
                }

                // Mock internal memverifikasi HMAC-SHA256 & mengenkripsi balasan dengan AES-256-CBC + LZ-String ASLI
                $mockResp   = $this->simulateBpjsServer($headers, $tStamp, $mockContext);
                $httpStatus = $mockResp['http_status'];
                $rawMeta    = $mockResp['body']['metaData'] ?? [];

                if (($rawMeta['code'] ?? '') === '200' && ! empty($mockResp['body']['response'])) {
                    // WAJIB melewati pipeline dekripsi nyata BpjsCryptoHelper!
                    $decrypted = $this->crypto->decryptResponse($mockResp['body']['response'], $tStamp);
                } else {
                    $errorMessage = $rawMeta['message'] ?? 'Penolakan bisnis dari VClaim Mock.';
                }
            } else {
                // Mode Sandbox / Production nyata ke server BPJS Kesehatan
                $client   = Services::curlrequest(['timeout' => $this->timeoutSeconds, 'http_errors' => false]);
                $options  = ['headers' => $headers];
                if ($body !== null) {
                    $options['json'] = $body;
                }

                $response   = $client->request($method, $this->baseUrl . $endpoint, $options);
                $httpStatus = $response->getStatusCode();
                $jsonBody   = json_decode((string) $response->getBody(), true) ?? [];
                $rawMeta    = $jsonBody['metaData'] ?? [];

                if ($httpStatus >= 500) {
                    $isTransient  = true;
                    $statusRetry  = 'PENDING';
                    $errorMessage = "Server VClaim HTTP {$httpStatus}.";
                } elseif ((string) ($rawMeta['code'] ?? '') === '200' && is_string($jsonBody['response'] ?? null)) {
                    $decrypted = $this->crypto->decryptResponse($jsonBody['response'], $tStamp);
                } else {
                    $errorMessage = $rawMeta['message'] ?? "VClaim Error (HTTP {$httpStatus}).";
                }
            }
        } catch (Throwable $e) {
            $httpStatus   = 0;
            $isTransient  = true;
            $statusRetry  = 'PENDING';
            $errorMessage = $e->getMessage();
        }

        $durasiMs = (int) round((microtime(true) - $startMs) * 1000);

        $endpointForLog = $endpoint;
        if (($mockContext['mock_type'] ?? '') === 'PESERTA' && ! empty($mockContext['no_kartu'])) {
            $maskedCard     = $this->auditService->maskSensitiveData(['noKartu' => (string) $mockContext['no_kartu']])['noKartu'];
            $endpointForLog = str_replace((string) $mockContext['no_kartu'], $maskedCard, $endpoint);
        }

        // Catat ke bridging_logs dengan auto-masking data pribadi (UU PDP / FR-10)
        $this->logBridging(
            $registrasiId,
            'VCLAIM',
            "{$method} {$endpointForLog}",
            $httpStatus,
            $durasiMs,
            $body,
            $decrypted ?? ['metaData' => $rawMeta],
            $errorMessage,
            $statusRetry
        );

        if ($decrypted !== null) {
            return [
                'success'     => true,
                'http_status' => 200,
                'data'        => $decrypted,
            ];
        }

        return [
            'success'      => false,
            'http_status'  => $isTransient ? 503 : 422,
            'is_transient' => $isTransient,
            'message'      => $errorMessage ?? 'Gagal memproses permintaan ke VClaim BPJS.',
        ];
    }

    /**
     * Simulator Server VClaim V2: memverifikasi HMAC-SHA256 lalu mengenkripsi balasan memakai AES+LZ-String.
     */
    private function simulateBpjsServer(array $headers, string $tStamp, array $ctx): array
    {
        if (! $this->crypto->verifySignature($tStamp, $headers['X-signature'])) {
            return [
                'http_status' => 401,
                'body'        => ['metaData' => ['code' => '401', 'message' => 'Signature HMAC-SHA256 tidak valid.']],
            ];
        }

        $type = $ctx['mock_type'] ?? '';

        if ($type === 'PESERTA') {
            $noKartu = (string) ($ctx['no_kartu'] ?? '');
            // Kartu berakhiran "000" disimulasikan non-aktif agar bisa dites skenario penolakan
            $aktif   = ! str_ends_with($noKartu, '000');
            $plain   = [
                'peserta' => [
                    'noKartu'       => $noKartu,
                    'statusPeserta' => ['kode' => $aktif ? '0' : '9', 'keterangan' => $aktif ? 'AKTIF' : 'NON-AKTIF (TUNGGAKAN)'],
                    'hakKelas'      => ['kode' => '2', 'keterangan' => 'KELAS II'],
                ],
            ];
        } elseif ($type === 'RUJUKAN') {
            $noRujukan = (string) ($ctx['no_rujukan'] ?? '');
            if (str_contains(strtoupper($noRujukan), 'INVALID')) {
                return [
                    'http_status' => 200,
                    'body'        => ['metaData' => ['code' => '201', 'message' => 'Data rujukan tidak ditemukan di VClaim.']],
                ];
            }
            $isExpired = str_contains(strtoupper($noRujukan), 'EXPIRED');
            $tglRuj    = $isExpired ? '2025-01-01' : date('Y-m-d', strtotime('-5 days'));
            $plain     = [
                'rujukan' => [
                    'noKunjungan'  => $noRujukan,
                    'tglKunjungan' => $tglRuj,
                    'provPerujuk'  => ['kode' => '01230001', 'nama' => 'Puskesmas Kasihan I Bantul'],
                    'poliRujukan'  => ['kode' => 'INT', 'nama' => 'Penyakit Dalam'],
                    'diagnosa'     => ['kode' => 'I10', 'nama' => 'Essential (primary) hypertension'],
                ],
            ];
        } elseif ($type === 'INSERT_SEP') {
            $noSep = $this->ppkPelayanan . date('my') . 'V' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $plain = [
                'sep' => [
                    'noSep'      => $noSep,
                    'tglSep'     => $ctx['tgl_sep'] ?? date('Y-m-d'),
                    'jnsPelayanan' => 'Rawat Jalan',
                    'kelasRawat' => 'Kelas ' . ($ctx['kelas_hak'] ?? '2'),
                    'diagnosa'   => $ctx['diag_awal'] ?? 'I10',
                    'poli'       => $ctx['poli'] ?? 'Poli Penyakit Dalam',
                    'peserta'    => [
                        'noKartu' => $ctx['no_kartu'] ?? '',
                        'nama'    => $ctx['nama'] ?? '',
                        'noMr'    => $ctx['no_rm'] ?? '',
                    ],
                ],
            ];
        } elseif ($type === 'DELETE_SEP') {
            $plain = ['noSep' => $ctx['no_sep'] ?? '', 'status' => 'DELETED'];
        } else {
            return [
                'http_status' => 404,
                'body'        => ['metaData' => ['code' => '404', 'message' => 'Mock endpoint tidak dikenali.']],
            ];
        }

        // Enkripsi asli agar BpjsCryptoHelper::decryptResponse benar-benar teruji
        $encrypted = $this->crypto->encryptPayload($plain, $tStamp);

        return [
            'http_status' => 200,
            'body'        => [
                'metaData' => ['code' => '200', 'message' => 'OK'],
                'response' => $encrypted,
            ],
        ];
    }

    private function markPendingBridging(
        int $registrasiId,
        string $currentStatus,
        array $retryPayload,
        array $actorUser,
        string $ipAddress
    ): void {
        if (VisitStateMachine::canTransition($currentStatus, VisitStateMachine::STATUS_PENDING_BRIDGING)) {
            $this->db->query(
                "UPDATE registrasi_antrean SET status_antrean = 'PENDING_BRIDGING' WHERE id = ?",
                [$registrasiId]
            );
            $this->auditService->record(
                (int) $actorUser['id'],
                'UPDATE',
                'registrasi_antrean',
                $registrasiId,
                ['status_antrean' => $currentStatus],
                ['status_antrean' => 'PENDING_BRIDGING', 'reason' => 'VClaim timeout/5xx fallback'],
                $ipAddress
            );
        }

        // Simpan konteks replay pada log PENDING terbaru agar worker bisa menerbitkan SEP ulang otomatis
        $this->db->query(
            "UPDATE bridging_logs
             SET request_masked = ?::jsonb
             WHERE id = (
                 SELECT id FROM bridging_logs
                 WHERE registrasi_id = ? AND layanan = 'VCLAIM' AND status_retry = 'PENDING'
                 ORDER BY id DESC LIMIT 1
             )",
            [json_encode($retryPayload, JSON_UNESCAPED_UNICODE), $registrasiId]
        );
    }


    private function logBridging(
        ?int $registrasiId,
        string $layanan,
        string $endpoint,
        int $httpStatus,
        int $durasiMs,
        ?array $req,
        ?array $res,
        ?string $pesanError,
        string $statusRetry
    ): void {
        $reqMasked = $req !== null ? json_encode($this->auditService->maskSensitiveData($req), JSON_UNESCAPED_UNICODE) : null;
        $resMasked = $res !== null ? json_encode($this->auditService->maskSensitiveData($res), JSON_UNESCAPED_UNICODE) : null;

        $this->db->query(
            'INSERT INTO bridging_logs (
                registrasi_id, layanan, endpoint, http_status, durasi_ms,
                request_masked, response_masked, pesan_error, status_retry
             ) VALUES (?, ?, ?, ?, ?, ?::jsonb, ?::jsonb, ?, ?)',
            [$registrasiId, $layanan, $endpoint, $httpStatus, $durasiMs, $reqMasked, $resMasked, $pesanError, $statusRetry]
        );
    }

    private function isPgBoolTrue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['t', 'true', '1', 'yes', 'on'], true);
    }

    private function fail(int $httpStatus, string $message): array
    {
        return ['success' => false, 'http_status' => $httpStatus, 'message' => $message];
    }
}
