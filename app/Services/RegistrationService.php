<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;

class RegistrationService
{
    protected BaseConnection $db;
    protected AuditTrailService $auditService;
    protected DateTimeZone $tz;

    private const ALLOWED_CHANNELS = ['EPASIEN', 'MJKN', 'APM', 'LOKET'];
    private const ALLOWED_SORT_COLS = [
        'created_at'         => 'r.created_at',
        'tgl_periksa'        => 'k.tgl_periksa',
        'nomor_antrean_poli' => 'r.nomor_antrean_poli',
        'status_antrean'     => 'r.status_antrean',
    ];

    public function __construct()
    {
        $this->db           = Database::connect();
        $this->auditService = new AuditTrailService();
        $this->tz           = new DateTimeZone('Asia/Jakarta');
    }

    
    public function createBooking(array $input, array $actorUser, string $ipAddress): array
    {
        // =====================================================================
        // VALIDASI INPUT DASAR (SEBELUM MENYENTUH TRANSAKSI DB)
        // =====================================================================
        $pasienId       = (int) ($input['pasien_id'] ?? 0);
        $jadwalDokterId = (int) ($input['jadwal_dokter_id'] ?? 0);
        $penjaminId     = (int) ($input['penjamin_id'] ?? 0);
        $tglPeriksa     = trim((string) ($input['tgl_periksa'] ?? ''));
        $kanalDaftar    = strtoupper(trim((string) ($input['kanal_daftar'] ?? '')));
        $jenisKunjungan = (int) ($input['jenis_kunjungan'] ?? 1);
        $antreanLoketId = isset($input['antrean_loket_id']) && $input['antrean_loket_id'] !== ''
            ? (int) $input['antrean_loket_id']
            : null;

        if ($pasienId <= 0 || $jadwalDokterId <= 0 || $penjaminId <= 0 || $tglPeriksa === '') {
            return $this->fail(422, 'Field pasien_id, jadwal_dokter_id, penjamin_id, dan tgl_periksa wajib diisi.');
        }

        if (! in_array($kanalDaftar, self::ALLOWED_CHANNELS, true)) {
            return $this->fail(422, 'kanal_daftar tidak valid. Gunakan: EPASIEN, MJKN, APM, atau LOKET.');
        }

        if ($jenisKunjungan < 1 || $jenisKunjungan > 4) {
            return $this->fail(422, 'jenis_kunjungan harus bernilai 1 (Rujukan FKTP), 2 (Internal), 3 (Kontrol), atau 4 (Antar RS).');
        }

        $targetDate = DateTimeImmutable::createFromFormat('!Y-m-d', $tglPeriksa, $this->tz);
        if (! $targetDate || $targetDate->format('Y-m-d') !== $tglPeriksa) {
            return $this->fail(422, 'Format tgl_periksa wajib YYYY-MM-DD.');
        }

        // =====================================================================
        // VALIDASI LOGIKA BISNIS MASTER & ATURAN SKPL
        // =====================================================================
        //Cek Pasien Aktif
        $pasien = $this->db->table('pasien')->where('id', $pasienId)->get()->getRowArray();
        if (! $pasien) {
            return $this->fail(404, 'Data pasien tidak ditemukan.');
        }
        if ($pasien['status_pasien'] !== 'AKTIF') {
            return $this->fail(422, "Pasien berstatus {$pasien['status_pasien']} dan tidak dapat mendaftar.");
        }

        //  Cek Penjamin & Aturan Batas Hari (H-30 BPJS vs H-5 Umum)
        $penjamin = $this->db->table('penjamin')->where('id', $penjaminId)->get()->getRowArray();
        if (! $penjamin) {
            return $this->fail(404, 'Data penjamin tidak ditemukan.');
        }

        $now        = new DateTimeImmutable('now', $this->tz);
        $todayStart = new DateTimeImmutable($now->format('Y-m-d') . ' 00:00:00', $this->tz);

        if ($targetDate < $todayStart) {
            return $this->fail(422, 'Tanggal periksa tidak boleh di masa lalu.');
        }

        $selisihHari = (int) $todayStart->diff($targetDate)->days;
        $batasHari   = (int) $penjamin['batas_hari_daftar'];
        if ($selisihHari > $batasHari) {
            return $this->fail(
                422,
                "Pendaftaran penjamin {$penjamin['nama_penjamin']} hanya dilayani maksimal H-{$batasHari} sebelum tanggal periksa."
            );
        }

        // Cek Jadwal Dokter, Poliklinik, & Dokter (Semua Wajib Aktif)
        $jadwal = $this->db->query(
            'SELECT j.*, p.kode_poli_rs, p.nama_poli, p.status_aktif AS poli_aktif,
                    d.nama_dokter, d.status_aktif AS dokter_aktif
             FROM jadwal_dokter j
             JOIN poliklinik p ON p.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             WHERE j.id = ?',
            [$jadwalDokterId]
        )->getRowArray();

        if (! $jadwal) {
            return $this->fail(404, 'Jadwal dokter tidak ditemukan.');
        }

        $jadwalAktif = $this->isPgBoolTrue($jadwal['status_aktif']);
        $poliAktif   = $this->isPgBoolTrue($jadwal['poli_aktif']);
        $dokterAktif = $this->isPgBoolTrue($jadwal['dokter_aktif']);

        if (! $jadwalAktif || ! $poliAktif || ! $dokterAktif) {
            return $this->fail(422, 'Poliklinik, dokter, atau jadwal praktik sedang tidak aktif.');
        }

        // Cek Kesesuaian Hari Praktik
        $hariTanggal = (int) $targetDate->format('N');
        if ($hariTanggal !== (int) $jadwal['hari_ke']) {
            return $this->fail(422, 'Tanggal periksa tidak sesuai dengan hari praktik jadwal dokter yang dipilih.');
        }

        //  Cek Cut-Off Hari-H (Standar RSUP Dr. Sardjito: maks 60 menit sebelum jam_selesai)
        if ($selisihHari === 0) {
            $batasTutupMenit = (int) $jadwal['batas_tutup_menit'];
            $jamSelesaiDT    = new DateTimeImmutable($tglPeriksa . ' ' . $jadwal['jam_selesai'], $this->tz);
            $jamCutOff       = $jamSelesaiDT->modify("-{$batasTutupMenit} minutes");

            if ($now > $jamCutOff) {
                return $this->fail(
                    422,
                    "Pendaftaran hari-H telah ditutup (batas maksimal {$batasTutupMenit} menit sebelum jam praktik berakhir pukul {$jadwal['jam_selesai']})."
                );
            }
        }

        // Cek Antrean Loket (Opsional, jika mendaftar melalui Loket Manual)
        if ($antreanLoketId !== null) {
            $tiketLoket = $this->db->table('antrean_loket')->where('id', $antreanLoketId)->get()->getRowArray();
            if (! $tiketLoket) {
                return $this->fail(404, 'Nomor antrean loket tidak ditemukan.');
            }
        }

        $isJkn         = strtoupper($penjamin['tipe_penjamin']) === 'BPJS';
        $userPetugasId = ($kanalDaftar === 'LOKET' || ($actorUser['kode_role'] ?? '') === 'ADMISI')
            ? (int) $actorUser['id']
            : null;

        // =====================================================================
        // TRANSAKSI ACID + ATOMIC ROW LOCKING (SELECT ... FOR UPDATE)
        // =====================================================================
        $this->db->transBegin();

        try {
            // 3.0. Kunci transaksi per pasangan (pasien_id, tgl_periksa) agar request paralel lintas poli antre
            $this->db->query(
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                ["simrs_reg_day_{$pasienId}_{$tglPeriksa}"]
            );

            // 3.0b. Cek ketat: 1 pasien maksimal 1 registrasi aktif per tanggal periksa LINTAS SELURUH POLIKLINIK
            $existingActive = $this->db->query(
                "SELECT r.id, r.kode_booking, r.nomor_antrean_poli, r.status_antrean,
                        p.id AS poliklinik_id, p.nama_poli, kh.tgl_periksa
                 FROM registrasi_antrean r
                 JOIN kuota_harian kh ON kh.id = r.kuota_harian_id
                 JOIN jadwal_dokter jd ON jd.id = kh.jadwal_dokter_id
                 JOIN poliklinik p ON p.id = jd.poliklinik_id
                 WHERE r.pasien_id = ? AND kh.tgl_periksa = ? AND r.status_antrean != 'BATAL'
                 LIMIT 1",
                [$pasienId, $tglPeriksa]
            )->getRowArray();

            if ($existingActive) {
                $this->db->transRollback();
                return $this->fail(
                    409,
                    sprintf(
                        'Anda sudah memiliki pendaftaran aktif pada %s di %s (Antrean %s / Kode %s). Silakan batalkan pendaftaran sebelumnya jika ingin pindah poliklinik.',
                        $existingActive['tgl_periksa'],
                        $existingActive['nama_poli'],
                        $existingActive['nomor_antrean_poli'],
                        $existingActive['kode_booking']
                    )
                );
            }

            // 3a. GEMBOK 1 BARIS KUOTA HARIAN SPESIFIK HINGGA COMMIT/ROLLBACK
            $kuota = $this->db->query(
                'SELECT id, jadwal_dokter_id, tgl_periksa,
                        kuota_maks_jkn, kuota_terpakai_jkn,
                        kuota_maks_non_jkn, kuota_terpakai_non_jkn,
                        nomor_urut_terakhir, status_kuota
                 FROM kuota_harian
                 WHERE jadwal_dokter_id = ? AND tgl_periksa = ?
                 FOR UPDATE',
                [$jadwalDokterId, $tglPeriksa]
            )->getRowArray();

            if (! $kuota) {
                $this->db->transRollback();
                return $this->fail(404, 'Slot kuota harian untuk dokter dan tanggal tersebut belum dibuka.');
            }

            if ($kuota['status_kuota'] !== 'BUKA') {
                $this->db->transRollback();
                return $this->fail(409, "Kuota dokter sedang berstatus {$kuota['status_kuota']} dan tidak menerima pendaftaran.");
            }

            // 3b. Cek Ketersediaan Kuota Sesuai Kanal Penjamin (JKN vs Non-JKN)
            $maksJkn      = (int) $kuota['kuota_maks_jkn'];
            $pakaiJkn     = (int) $kuota['kuota_terpakai_jkn'];
            $maksNonJkn   = (int) $kuota['kuota_maks_non_jkn'];
            $pakaiNonJkn  = (int) $kuota['kuota_terpakai_non_jkn'];

            if ($isJkn && $pakaiJkn >= $maksJkn) {
                $this->db->transRollback();
                return $this->fail(409, 'Kuota dokter untuk pasien BPJS/JKN telah habis.');
            }

            if (! $isJkn && $pakaiNonJkn >= $maksNonJkn) {
                $this->db->transRollback();
                return $this->fail(409, 'Kuota dokter untuk pasien Umum/Asuransi telah habis.');
            }

            // 3c. Cek Aturan: 1 Pasien Maksimal 1 Antrean Aktif per Poli/Dokter per Hari
            $duplikat = $this->db->query(
                "SELECT id, kode_booking FROM registrasi_antrean
                 WHERE pasien_id = ? AND kuota_harian_id = ? AND status_antrean != 'BATAL'
                 LIMIT 1",
                [$pasienId, $kuota['id']]
            )->getRowArray();

            if ($duplikat) {
                $this->db->transRollback();
                return $this->fail(
                    409,
                    "Pasien sudah memiliki antrean aktif pada jadwal ini (Kode Booking: {$duplikat['kode_booking']})."
                );
            }

            // 3d. Hitung Inkremen Kuota & Nomor Antrean Atomik
            $nextPakaiJkn    = $isJkn ? $pakaiJkn + 1 : $pakaiJkn;
            $nextPakaiNonJkn = ! $isJkn ? $pakaiNonJkn + 1 : $pakaiNonJkn;
            $nextUrut        = (int) $kuota['nomor_urut_terakhir'] + 1;
            $statusKuotaBaru = ($nextPakaiJkn >= $maksJkn && $nextPakaiNonJkn >= $maksNonJkn) ? 'PENUH' : 'BUKA';

            $this->db->query(
                'UPDATE kuota_harian
                 SET kuota_terpakai_jkn = ?,
                     kuota_terpakai_non_jkn = ?,
                     nomor_urut_terakhir = ?,
                     status_kuota = ?
                 WHERE id = ?',
                [$nextPakaiJkn, $nextPakaiNonJkn, $nextUrut, $statusKuotaBaru, $kuota['id']]
            );

            // 3e. Generate Identitas Unik Kunjungan (Anti-Collision Lintas Dokter)
            $kodePoli         = strtoupper($jadwal['kode_poli_rs']);
            $nomorAntreanPoli = sprintf('%s-%03d', $kodePoli, $nextUrut);
            $noRawat          = sprintf('%s/K%04d-%03d', $targetDate->format('Y/m/d'), $kuota['id'], $nextUrut);
            $kodeBooking      = sprintf('BK-%s-K%04d-%03d', $targetDate->format('Ymd'), $kuota['id'], $nextUrut);

            // Estimasi jam dilayani: jam_mulai + (urut - 1) * 10 menit (maks jam_selesai)
            $jamMulaiDT    = new DateTimeImmutable($tglPeriksa . ' ' . $jadwal['jam_mulai'], $this->tz);
            $jamSelesaiDT  = new DateTimeImmutable($tglPeriksa . ' ' . $jadwal['jam_selesai'], $this->tz);
            $offsetMenit   = ($nextUrut - 1) * 10;
            $estimasiDT    = $jamMulaiDT->modify("+{$offsetMenit} minutes");
            if ($estimasiDT > $jamSelesaiDT) {
                $estimasiDT = $jamSelesaiDT;
            }

            // 3f. Insert ke registrasi_antrean
            $inserted = $this->db->query(
                "INSERT INTO registrasi_antrean (
                    no_rawat, kode_booking, pasien_id, kuota_harian_id, penjamin_id,
                    antrean_loket_id, user_petugas_id, kanal_daftar, jenis_kunjungan,
                    nomor_antrean_poli, estimasi_dilayani, status_antrean
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'BOOKED')
                 RETURNING id, created_at",
                [
                    $noRawat,
                    $kodeBooking,
                    $pasienId,
                    $kuota['id'],
                    $penjaminId,
                    $antreanLoketId,
                    $userPetugasId,
                    $kanalDaftar,
                    $jenisKunjungan,
                    $nomorAntreanPoli,
                    $estimasiDT->format('Y-m-d H:i:s'),
                ]
            )->getRowArray();

            $registrasiId = (int) $inserted['id'];

            // 3g. Rekam Jejak Permanen ke Audit Trail (Otomatis Masking Data Sensitif)
            $this->auditService->record(
                (int) $actorUser['id'],
                'CREATE',
                'registrasi_antrean',
                $registrasiId,
                null,
                [
                    'no_rawat'           => $noRawat,
                    'kode_booking'       => $kodeBooking,
                    'pasien_id'          => $pasienId,
                    'nik'                => $pasien['nik'],
                    'no_bpjs'            => $pasien['no_bpjs'],
                    'kuota_harian_id'    => (int) $kuota['id'],
                    'kanal_daftar'       => $kanalDaftar,
                    'nomor_antrean_poli' => $nomorAntreanPoli,
                    'status_antrean'     => 'BOOKED',
                ],
                $ipAddress
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->fail(500, 'Gagal menyimpan transaksi pendaftaran.');
            }

            $this->db->transCommit();

            return [
                'success'     => true,
                'http_status' => 201,
                'message'     => 'Pendaftaran berhasil dibuat.',
                'data'        => [
                    'id'                 => $registrasiId,
                    'no_rawat'           => $noRawat,
                    'kode_booking'       => $kodeBooking,
                    'nomor_antrean_poli' => $nomorAntreanPoli,
                    'status_antrean'     => 'BOOKED',
                    'estimasi_dilayani'  => $estimasiDT->format('Y-m-d H:i:s'),
                    'pasien'             => [
                        'no_rm'        => $pasien['no_rm'],
                        'nama_lengkap' => $pasien['nama_lengkap'],
                    ],
                    'layanan'            => [
                        'tgl_periksa'  => $tglPeriksa,
                        'poliklinik'   => $jadwal['nama_poli'],
                        'dokter'       => $jadwal['nama_dokter'],
                        'sesi'         => $jadwal['sesi'],
                        'penjamin'     => $penjamin['nama_penjamin'],
                        'kanal_daftar' => $kanalDaftar,
                    ],
                    'sisa_kuota_setelah_daftar' => $isJkn
                        ? ($maksJkn - $nextPakaiJkn)
                        : ($maksNonJkn - $nextPakaiNonJkn),
                ],
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            // Tangkap pelanggaran Partial Unique Index atau Trigger Lintas Poli PostgreSQL (SQLSTATE 23505)
            $msg = $e->getMessage();
            if (
                str_contains($msg, '23505')
                || str_contains($msg, 'uq_reg_pasien_kuota_aktif')
                || str_contains($msg, 'sudah terdaftar aktif')
            ) {
                $cleanMsg = preg_replace('/^.*ERROR:\s*/s', '', $msg);
                $cleanMsg = trim(explode("\n", (string) $cleanMsg)[0]);
                return $this->fail(409, $cleanMsg !== '' ? $cleanMsg : 'Pasien sudah memiliki antrean aktif pada tanggal tersebut.');
            }

            return $this->fail(500, 'Terjadi kesalahan internal saat memproses pendaftaran: ' . $e->getMessage());
        }
    }

    /**
     * Daftar Registrasi dengan Server-Side Pagination, Multi-Filter & Whitelist Sorting.
     */
    public function listBookings(array $query): array
    {
        $page    = max(1, (int) ($query['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($query['per_page'] ?? 20)));
        $offset  = ($page - 1) * $perPage;

        $sortBy  = (string) ($query['sort_by'] ?? 'created_at');
        $sortCol = self::ALLOWED_SORT_COLS[$sortBy] ?? 'r.created_at';
        $sortDir = strtolower((string) ($query['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $where  = ['1 = 1'];
        $params = [];

        if (! empty($query['tgl_mulai'])) {
            $where[]  = 'k.tgl_periksa >= ?';
            $params[] = $query['tgl_mulai'];
        }
        if (! empty($query['tgl_selesai'])) {
            $where[]  = 'k.tgl_periksa <= ?';
            $params[] = $query['tgl_selesai'];
        }
        if (! empty($query['poli_id'])) {
            $where[]  = 'j.poliklinik_id = ?';
            $params[] = (int) $query['poli_id'];
        }
        if (! empty($query['penjamin_id'])) {
            $where[]  = 'r.penjamin_id = ?';
            $params[] = (int) $query['penjamin_id'];
        }
        if (! empty($query['status'])) {
            $where[]  = 'r.status_antrean = ?';
            $params[] = strtoupper(trim((string) $query['status']));
        }
        if (! empty($query['search'])) {
            $like     = '%' . trim((string) $query['search']) . '%';
            $where[]  = '(r.kode_booking ILIKE ? OR r.no_rawat ILIKE ? OR ps.no_rm ILIKE ? OR ps.nama_lengkap ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $baseFrom = 'FROM registrasi_antrean r
                     JOIN pasien ps ON ps.id = r.pasien_id
                     JOIN kuota_harian k ON k.id = r.kuota_harian_id
                     JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
                     JOIN poliklinik pl ON pl.id = j.poliklinik_id
                     JOIN dokter d ON d.id = j.dokter_id
                     JOIN penjamin pj ON pj.id = r.penjamin_id';

        $countRow  = $this->db->query("SELECT COUNT(*) AS total {$baseFrom} WHERE {$whereSql}", $params)->getRowArray();
        $totalData = (int) ($countRow['total'] ?? 0);

        $dataParams   = array_merge($params, [$perPage, $offset]);
        $rows         = $this->db->query(
            "SELECT r.id, r.no_rawat, r.kode_booking, r.nomor_antrean_poli,
                    r.kanal_daftar, r.status_antrean, r.estimasi_dilayani, r.created_at,
                    k.tgl_periksa, ps.no_rm, ps.nama_lengkap AS nama_pasien,
                    pl.nama_poli, pl.zona_layanan, d.nama_dokter, pj.nama_penjamin
             {$baseFrom}
             WHERE {$whereSql}
             ORDER BY {$sortCol} {$sortDir}
             LIMIT ? OFFSET ?",
            $dataParams
        )->getResultArray();

        $totalPages = (int) ceil($totalData / $perPage);

        return [
            'status' => 'OK',
            'data'   => $rows,
            'meta'   => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => $totalPages,
                'has_next'     => $page < $totalPages,
                'has_prev'     => $page > 1,
            ],
        ];
    }

    /**
     * Cek Status Reservasi berdasarkan kode_booking (Mendukung E-Pasien & APM).
     */
    public function findByKodeBooking(string $kodeBooking): ?array
    {
        $row = $this->db->query(
            'SELECT r.*, k.tgl_periksa, ps.no_rm, ps.nama_lengkap AS nama_pasien,
                    pl.kode_poli_rs, pl.nama_poli, pl.zona_layanan,
                    d.nama_dokter, pj.kode_penjamin, pj.nama_penjamin
             FROM registrasi_antrean r
             JOIN pasien ps ON ps.id = r.pasien_id
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN poliklinik pl ON pl.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             JOIN penjamin pj ON pj.id = r.penjamin_id
             WHERE r.kode_booking = ?
             LIMIT 1',
            [trim($kodeBooking)]
        )->getRowArray();

        return $row ?: null;
    }

    private function isPgBoolTrue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['t', 'true', '1', 'yes', 'on'], true);
    }
    
    /**
     * CHECK-IN MANDIRI APM / LOKET (FR-04)
     * Memvalidasi hari-H, menjalankan VisitStateMachine, mencatat waktu_checkin,
     * dan menyiapkan event Task ID 3 untuk pasien lama (tanpa antrean loket).
     */
    public function checkIn(string $kodeBooking, array $actorUser, string $ipAddress, bool $simulateBpjsPending = false): array
    {
        $kodeBooking = trim($kodeBooking);
        if ($kodeBooking === '') {
            return $this->fail(422, 'Kode booking wajib diisi.');
        }

        $now        = new DateTimeImmutable('now', $this->tz);
        $todayStr   = $now->format('Y-m-d');
        $nowSql     = $now->format('Y-m-d H:i:s');
        $nowEpochMs = (int) round(microtime(true) * 1000);

        $this->db->transBegin();

        try {
            // Kunci baris registrasi agar tidak bisa di-checkin 2x secara bersamaan
            $reg = $this->db->query(
                'SELECT r.*, k.tgl_periksa, pj.tipe_penjamin, pj.wajib_bridging_vclaim
                 FROM registrasi_antrean r
                 JOIN kuota_harian k ON k.id = r.kuota_harian_id
                 JOIN penjamin pj ON pj.id = r.penjamin_id
                 WHERE r.kode_booking = ?
                 FOR UPDATE OF r',
                [$kodeBooking]
            )->getRowArray();

            if (! $reg) {
                $this->db->transRollback();
                return $this->fail(404, 'Kode booking tidak ditemukan.');
            }

            // Check-in hanya sah pada tanggal pemeriksaan (Hari-H)
            if ($reg['tgl_periksa'] !== $todayStr) {
                $this->db->transRollback();
                return $this->fail(
                    422,
                    "Check-in hanya dapat dilakukan pada tanggal pemeriksaan ({$reg['tgl_periksa']}). Hari ini: {$todayStr}."
                );
            }

            $wajibVclaim  = $this->isPgBoolTrue($reg['wajib_bridging_vclaim']);
            $targetStatus = ($wajibVclaim && $simulateBpjsPending)
                ? VisitStateMachine::STATUS_PENDING_BRIDGING
                : VisitStateMachine::STATUS_CHECKED_IN;

            // Validasi transisi lewat State Machine
            VisitStateMachine::assertTransition($reg['status_antrean'], $targetStatus);

            $this->db->query(
                'UPDATE registrasi_antrean
                 SET status_antrean = ?,
                     waktu_checkin = COALESCE(waktu_checkin, ?)
                 WHERE id = ?',
                [$targetStatus, $nowSql, $reg['id']]
            );

            // Jika pasien lama mandiri (antrean_loket_id NULL) & sudah CHECKED_IN,
            // siapkan antrean Task ID 3 (idempotent via ON CONFLICT DO NOTHING)
            if ($targetStatus === VisitStateMachine::STATUS_CHECKED_IN && $reg['antrean_loket_id'] === null) {
                $this->db->query(
                    "INSERT INTO antrol_task_logs (registrasi_id, task_id, waktu_ms, status_kirim, retry_count, pesan_bpjs)
                     VALUES (?, 3, ?, 'RETRY', 0, 'Check-in mandiri berhasil; menunggu dispatcher Antrol')
                     ON CONFLICT (registrasi_id, task_id) DO NOTHING",
                    [$reg['id'], $nowEpochMs]
                );
            }

            $this->auditService->record(
                (int) $actorUser['id'],
                'UPDATE',
                'registrasi_antrean',
                (int) $reg['id'],
                [
                    'status_antrean' => $reg['status_antrean'],
                    'waktu_checkin'  => $reg['waktu_checkin'],
                ],
                [
                    'status_antrean' => $targetStatus,
                    'waktu_checkin'  => $reg['waktu_checkin'] ?? $nowSql,
                ],
                $ipAddress
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->fail(500, 'Gagal menyimpan proses check-in.');
            }

            $this->db->transCommit();

            $httpStatus = $targetStatus === VisitStateMachine::STATUS_PENDING_BRIDGING ? 202 : 200;
            $message    = $targetStatus === VisitStateMachine::STATUS_PENDING_BRIDGING
                ? 'Terdaftar lokal (PENDING_BRIDGING), penerbitan SEP masuk antrean ulang.'
                : 'Check-in berhasil. Pasien silakan menuju ruang tunggu poliklinik.';

            return [
                'success'     => true,
                'http_status' => $httpStatus,
                'message'     => $message,
                'data'        => [
                    'id'                 => (int) $reg['id'],
                    'kode_booking'       => $reg['kode_booking'],
                    'no_rawat'           => $reg['no_rawat'],
                    'nomor_antrean_poli' => $reg['nomor_antrean_poli'],
                    'status_sebelumnya'  => $reg['status_antrean'],
                    'status_antrean'     => $targetStatus,
                    'waktu_checkin'      => $reg['waktu_checkin'] ?? $nowSql,
                    'next_allowed'       => VisitStateMachine::allowedNext($targetStatus),
                ],
            ];
        } catch (DomainException $e) {
            $this->db->transRollback();
            return $this->fail(422, $e->getMessage());
        } catch (Throwable $e) {
            $this->db->transRollback();
            return $this->fail(500, 'Kesalahan internal saat check-in: ' . $e->getMessage());
        }
    }

    /**
     * PEMBATALAN ATOMIK & RESTORASI KUOTA ANTI-DEADLOCK (FR-09 & TC-05)
     * Urutan kunci konsisten dengan createBooking(): kuota_harian -> registrasi_antrean.
     */
    public function cancelBooking(
        string $kodeBooking,
        string $alasanBatal,
        array $actorUser,
        string $ipAddress,
        ?string $verifikasiNoRm = null
    ): array {
        $kodeBooking = trim($kodeBooking);
        $alasanBatal = trim($alasanBatal);

        if ($kodeBooking === '' || strlen($alasanBatal) < 5) {
            return $this->fail(422, 'Kode booking dan alasan_batal (minimal 5 karakter) wajib diisi.');
        }

        // Tahap 1 (Non-Locking Pre-Read): Cari ID kuota untuk menjaga urutan lock anti-deadlock
        $meta = $this->db->query(
            'SELECT r.id, r.kuota_harian_id, ps.no_rm
             FROM registrasi_antrean r
             JOIN pasien ps ON ps.id = r.pasien_id
             WHERE r.kode_booking = ?
             LIMIT 1',
            [$kodeBooking]
        )->getRowArray();

        if (! $meta) {
            return $this->fail(404, 'Kode booking tidak ditemukan.');
        }

        // Proteksi Anti-IDOR untuk role PASIEN: wajib menyertakan no_rm yang cocok
        if (($actorUser['kode_role'] ?? '') === 'PASIEN') {
            if ($verifikasiNoRm === null || trim($verifikasiNoRm) !== $meta['no_rm']) {
                return $this->fail(403, 'Verifikasi kepemilikan gagal. Sertakan no_rm pasien yang sesuai untuk membatalkan.');
            }
        }

        $nowEpochMs = (int) round(microtime(true) * 1000);
        $this->db->transBegin();

        try {
            // LOCK #1: Kunci baris kuota_harian TERLEBIH DAHULU (sama persis dengan createBooking)
            $kuota = $this->db->query(
                'SELECT id, kuota_maks_jkn, kuota_terpakai_jkn,
                        kuota_maks_non_jkn, kuota_terpakai_non_jkn, status_kuota
                 FROM kuota_harian
                 WHERE id = ?
                 FOR UPDATE',
                [$meta['kuota_harian_id']]
            )->getRowArray();

            // LOCK #2: Baru kunci baris registrasi_antrean
            $reg = $this->db->query(
                'SELECT r.*, pj.tipe_penjamin
                 FROM registrasi_antrean r
                 JOIN penjamin pj ON pj.id = r.penjamin_id
                 WHERE r.id = ?
                 FOR UPDATE OF r',
                [$meta['id']]
            )->getRowArray();

            if (! $kuota || ! $reg) {
                $this->db->transRollback();
                return $this->fail(404, 'Data registrasi atau kuota tidak ditemukan.');
            }

            // Validasi transisi status ke BATAL lewat VisitStateMachine
            VisitStateMachine::assertTransition($reg['status_antrean'], VisitStateMachine::STATUS_BATAL);

            // 1. Ubah status ke BATAL (Haram DELETE permanen)
            $this->db->query(
                "UPDATE registrasi_antrean
                 SET status_antrean = 'BATAL',
                     alasan_batal = ?
                 WHERE id = ?",
                [$alasanBatal, $reg['id']]
            );

            // 2. Kembalikan kuota secara atomik (tidak boleh negatif; PENUH -> BUKA)
            $isJkn           = strtoupper($reg['tipe_penjamin']) === 'BPJS';
            $newPakaiJkn     = $isJkn ? max(0, (int) $kuota['kuota_terpakai_jkn'] - 1) : (int) $kuota['kuota_terpakai_jkn'];
            $newPakaiNonJkn  = ! $isJkn ? max(0, (int) $kuota['kuota_terpakai_non_jkn'] - 1) : (int) $kuota['kuota_terpakai_non_jkn'];
            $newStatusKuota  = ($kuota['status_kuota'] === 'PENUH') ? 'BUKA' : $kuota['status_kuota'];

            $this->db->query(
                'UPDATE kuota_harian
                 SET kuota_terpakai_jkn = ?,
                     kuota_terpakai_non_jkn = ?,
                     status_kuota = ?
                 WHERE id = ?',
                [$newPakaiJkn, $newPakaiNonJkn, $newStatusKuota, $kuota['id']]
            );

            // 3. Catat pemicu Task ID 99 (Batal) untuk dikirim ke Antrol BPJS
            $this->db->query(
                "INSERT INTO antrol_task_logs (registrasi_id, task_id, waktu_ms, status_kirim, retry_count, pesan_bpjs)
                 VALUES (?, 99, ?, 'RETRY', 0, ?)
                 ON CONFLICT (registrasi_id, task_id) DO NOTHING",
                [$reg['id'], $nowEpochMs, 'Dibatalkan: ' . substr($alasanBatal, 0, 200)]
            );

            // 4. Catat ke Audit Trail (data_lama vs data_baru)
            $this->auditService->record(
                (int) $actorUser['id'],
                'BATAL',
                'registrasi_antrean',
                (int) $reg['id'],
                [
                    'status_antrean'     => $reg['status_antrean'],
                    'kuota_terpakai_jkn' => (int) $kuota['kuota_terpakai_jkn'],
                    'kuota_terpakai_non' => (int) $kuota['kuota_terpakai_non_jkn'],
                    'status_kuota'       => $kuota['status_kuota'],
                ],
                [
                    'status_antrean'     => VisitStateMachine::STATUS_BATAL,
                    'alasan_batal'       => $alasanBatal,
                    'kuota_terpakai_jkn' => $newPakaiJkn,
                    'kuota_terpakai_non' => $newPakaiNonJkn,
                    'status_kuota'       => $newStatusKuota,
                    'task_id_triggered'  => 99,
                ],
                $ipAddress
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->fail(500, 'Gagal membatalkan reservasi.');
            }

            $this->db->transCommit();

            return [
                'success'     => true,
                'http_status' => 200,
                'message'     => 'Reservasi berhasil dibatalkan, kuota dokter telah dikembalikan, dan Task ID 99 tercatat.',
                'data'        => [
                    'id'                 => (int) $reg['id'],
                    'kode_booking'       => $reg['kode_booking'],
                    'status_sebelumnya'  => $reg['status_antrean'],
                    'status_antrean'     => VisitStateMachine::STATUS_BATAL,
                    'alasan_batal'       => $alasanBatal,
                    'task_id_queued'     => 99,
                    'kuota_terbaru'      => [
                        'status_kuota'           => $newStatusKuota,
                        'kuota_terpakai_jkn'     => $newPakaiJkn,
                        'kuota_terpakai_non_jkn' => $newPakaiNonJkn,
                    ],
                ],
            ];
        } catch (DomainException $e) {
            $this->db->transRollback();
            return $this->fail(422, $e->getMessage());
        } catch (Throwable $e) {
            $this->db->transRollback();
            return $this->fail(500, 'Kesalahan internal saat membatalkan reservasi: ' . $e->getMessage());
        }
    }

    /**
     * TRANSISI STATUS LAYANAN (PENDING_BRIDGING -> CHECKED_IN -> DIPANGGIL -> SELESAI)
     * Sengaja menolak target 'BATAL' agar restorasi kuota tidak pernah terlewati.
     */
    public function transitionStatus(string $kodeBooking, string $targetStatus, array $actorUser, string $ipAddress): array
    {
        $kodeBooking  = trim($kodeBooking);
        $targetStatus = strtoupper(trim($targetStatus));

        if ($targetStatus === VisitStateMachine::STATUS_BATAL) {
            return $this->fail(422, 'Pembatalan wajib menggunakan endpoint /cancel agar kuota dikembalikan dan Task ID 99 tercatat.');
        }

        $this->db->transBegin();

        try {
            $reg = $this->db->query(
                'SELECT * FROM registrasi_antrean WHERE kode_booking = ? FOR UPDATE',
                [$kodeBooking]
            )->getRowArray();

            if (! $reg) {
                $this->db->transRollback();
                return $this->fail(404, 'Kode booking tidak ditemukan.');
            }

            VisitStateMachine::assertTransition($reg['status_antrean'], $targetStatus);

            $this->db->query(
                'UPDATE registrasi_antrean SET status_antrean = ? WHERE id = ?',
                [$targetStatus, $reg['id']]
            );

            $this->auditService->record(
                (int) $actorUser['id'],
                'UPDATE',
                'registrasi_antrean',
                (int) $reg['id'],
                ['status_antrean' => $reg['status_antrean']],
                ['status_antrean' => $targetStatus],
                $ipAddress
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->fail(500, 'Gagal memperbarui status kunjungan.');
            }

            $this->db->transCommit();

            // Kirim Task ID Antrol otomatis untuk transisi pelayanan poliklinik (FR-08)
            // DIPANGGIL -> Task ID 4, SELESAI -> Task ID 5
            $antrolTask = null;
            $taskMap    = [
                VisitStateMachine::STATUS_DIPANGGIL => 4,
                VisitStateMachine::STATUS_SELESAI   => 5,
            ];
            if (isset($taskMap[$targetStatus])) {
                $taskId   = $taskMap[$targetStatus];
                $lastLog  = $this->db->query(
                    'SELECT COALESCE(MAX(waktu_ms), 0) AS max_ms FROM antrol_task_logs WHERE registrasi_id = ?',
                    [(int) $reg['id']]
                )->getRowArray();
                $nowMs    = (int) round(microtime(true) * 1000);
                $taskMs   = max($nowMs, ((int) ($lastLog['max_ms'] ?? 0)) + 1);
                $taskRes  = (new AntrolTaskService())->pushTask((string) $reg['kode_booking'], $taskId, $taskMs, false);
                $antrolTask = $taskRes['data'] ?? ['task_id' => $taskId, 'status_kirim' => $taskRes['success'] ? 'SUCCESS' : 'FAILED', 'message' => $taskRes['message'] ?? ''];
            }

            return [
                'success'     => true,
                'http_status' => 200,
                'message'     => "Status kunjungan berhasil diperbarui: {$reg['status_antrean']} -> {$targetStatus}.",
                'data'        => [
                    'kode_booking'      => $reg['kode_booking'],
                    'status_sebelumnya' => $reg['status_antrean'],
                    'status_antrean'    => $targetStatus,
                    'next_allowed'      => VisitStateMachine::allowedNext($targetStatus),
                    'antrol_task'       => $antrolTask,
                ],
            ];
        } catch (DomainException $e) {
            $this->db->transRollback();
            return $this->fail(422, $e->getMessage());
        } catch (Throwable $e) {
            $this->db->transRollback();
            return $this->fail(500, 'Kesalahan internal saat transisi status: ' . $e->getMessage());
        }
    }


    /**
     * DETAIL RESERVASI + POSISI ANTREAN REAL-TIME (Untuk Kartu HP E-Pasien)
     * Menghitung nomor sedang dilayani, urutan pasien, dan sisa antrean di depan secara langsung dari PostgreSQL.
     */
    public function getLiveTicketByKodeBooking(string $kodeBooking): ?array
    {
        $row = $this->db->query(
            'SELECT r.id, r.no_rawat, r.kode_booking, r.pasien_id, r.kuota_harian_id,
                    r.kanal_daftar, r.jenis_kunjungan, r.nomor_antrean_poli,
                    r.estimasi_dilayani, r.waktu_checkin, r.status_antrean, r.created_at,
                    k.tgl_periksa, k.nomor_urut_terakhir, k.status_kuota,
                    j.sesi, j.jam_mulai, j.jam_selesai,
                    ps.no_rm, ps.nama_lengkap AS nama_pasien,
                    pl.kode_poli_rs, pl.nama_poli, pl.zona_layanan,
                    d.nama_dokter, d.spesialisasi,
                    pj.kode_penjamin, pj.nama_penjamin, pj.tipe_penjamin,
                    s.no_sep
             FROM registrasi_antrean r
             JOIN pasien ps ON ps.id = r.pasien_id
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN poliklinik pl ON pl.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             JOIN penjamin pj ON pj.id = r.penjamin_id
             LEFT JOIN sep_bpjs s ON s.registrasi_id = r.id AND s.status_sep = \'AKTIF\'
             WHERE UPPER(r.kode_booking) = UPPER(?)
             LIMIT 1',
            [trim($kodeBooking)]
        )->getRowArray();

        if (! $row) {
            return null;
        }

        $kuotaId = (int) $row['kuota_harian_id'];
        $regId   = (int) $row['id'];
        $status  = strtoupper((string) $row['status_antrean']);

        // 1. Cari nomor antrean yang SEDANG DIPANGGIL saat ini pada jadwal & tanggal yang sama
        $currentCall = $this->db->query(
            "SELECT nomor_antrean_poli, status_antrean
             FROM registrasi_antrean
             WHERE kuota_harian_id = ? AND status_antrean = 'DIPANGGIL'
             ORDER BY id DESC
             LIMIT 1",
            [$kuotaId]
        )->getRowArray();

        // Fallback jika belum ada yang DIPANGGIL: cek terakhir yang SELESAI
        $lastServed = null;
        if (! $currentCall) {
            $lastServed = $this->db->query(
                "SELECT nomor_antrean_poli
                 FROM registrasi_antrean
                 WHERE kuota_harian_id = ? AND status_antrean = 'SELESAI'
                 ORDER BY id DESC
                 LIMIT 1",
                [$kuotaId]
            )->getRowArray();
        }

        // 2. Hitung metrik posisi antrean real-time (1 query agregat PostgreSQL)
        $stats = $this->db->query(
            "SELECT
                COUNT(*) FILTER (WHERE status_antrean != 'BATAL') AS total_aktif,
                COUNT(*) FILTER (WHERE status_antrean = 'SELESAI') AS total_selesai,
                COUNT(*) FILTER (WHERE status_antrean != 'BATAL' AND id <= ?) AS urutan_anda,
                COUNT(*) FILTER (
                    WHERE status_antrean IN ('BOOKED', 'CHECKED_IN', 'PENDING_BRIDGING', 'DIPANGGIL')
                      AND id < ?
                ) AS di_depan_anda
             FROM registrasi_antrean
             WHERE kuota_harian_id = ?",
            [$regId, $regId, $kuotaId]
        )->getRowArray();

        $sisaDiDepan = in_array($status, ['DIPANGGIL', 'SELESAI', 'BATAL'], true)
            ? 0
            : (int) ($stats['di_depan_anda'] ?? 0);

        $sedangDilayani = $currentCall['nomor_antrean_poli']
            ?? ($lastServed ? $lastServed['nomor_antrean_poli'] . ' (Selesai)' : 'Belum dimulai');

        $row['antrean_realtime'] = [
            'sedang_dilayani'       => $sedangDilayani,
            'urutan_anda'           => (int) ($stats['urutan_anda'] ?? 1),
            'sisa_antrean_di_depan' => $sisaDiDepan,
            'total_antrean_aktif'   => (int) ($stats['total_aktif'] ?? 1),
            'total_selesai'         => (int) ($stats['total_selesai'] ?? 0),
            'updated_at'            => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
        ];

        return $row;
    }

    /**
     * Ambil daftar booking aktif terbaru milik pasien (hari ini & mendatang)
     * agar tiket tidak hilang meski halaman di-refresh di HP.
     */
    public function getLatestActiveBookingsForPatient(?int $pasienId = null, ?string $noRm = null, ?string $namaHint = null): array
    {
        $today  = (new DateTimeImmutable('now', $this->tz))->format('Y-m-d');
        $where  = ["r.status_antrean != 'BATAL'", 'k.tgl_periksa >= ?'];
        $params = [$today];

        // Pencocokan ketat berdasarkan pasien_id atau no_rm eksak (tanpa fallback ILIKE nama)
        if ($pasienId !== null && $pasienId > 0) {
            $where[]  = 'r.pasien_id = ?';
            $params[] = $pasienId;
        } elseif ($noRm !== null && trim($noRm) !== '') {
            $where[]  = 'UPPER(ps.no_rm) = UPPER(?)';
            $params[] = trim($noRm);
        } else {
            return [];
        }

        // Prioritaskan kunjungan aktif hari ini (DIPANGGIL -> CHECKED_IN -> BOOKED -> PENDING_BRIDGING -> SELESAI)
        $sql = "SELECT r.kode_booking
                FROM registrasi_antrean r
                JOIN pasien ps ON ps.id = r.pasien_id
                JOIN kuota_harian k ON k.id = r.kuota_harian_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY
                  CASE r.status_antrean
                    WHEN 'DIPANGGIL' THEN 0
                    WHEN 'CHECKED_IN' THEN 1
                    WHEN 'BOOKED' THEN 2
                    WHEN 'PENDING_BRIDGING' THEN 3
                    ELSE 4
                  END,
                  k.tgl_periksa ASC,
                  r.id DESC
                LIMIT 5";

        $codes = $this->db->query($sql, $params)->getResultArray();
        $list  = [];
        foreach ($codes as $c) {
            $detail = $this->getLiveTicketByKodeBooking($c['kode_booking']);
            if ($detail) {
                $list[] = $detail;
            }
        }

        return $list;
    }

    private function fail(int $httpStatus, string $message): array
    {
        return [
            'success'     => false,
            'http_status' => $httpStatus,
            'message'     => $message,
        ];
    }
}
