<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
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

            // Tangkap pelanggaran Partial Unique Index PostgreSQL (SQLSTATE 23505)
            if (str_contains($e->getMessage(), 'uq_reg_pasien_kuota_aktif')) {
                return $this->fail(409, 'Pasien sudah memiliki antrean aktif pada jadwal dan tanggal tersebut.');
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

    private function fail(int $httpStatus, string $message): array
    {
        return [
            'success'     => false,
            'http_status' => $httpStatus,
            'message'     => $message,
        ];
    }
}
