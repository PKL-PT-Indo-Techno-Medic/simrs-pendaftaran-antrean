<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

class PatientMergeService
{
    protected BaseConnection $db;
    protected AuditTrailService $auditService;

    public function __construct()
    {
        $this->db           = Database::connect();
        $this->auditService = new AuditTrailService();
    }

    /**
     * MERGE PASIEN GANDA (Misal: Mr. X IGD -> No. RM Utama Sah)
     * Anti-Deadlock via ORDER BY id ASC FOR UPDATE + Cek Tabrakan Indeks Aktif + Audit Permanen.
     */
    public function mergePatient(
        int $sourcePasienId,
        int $targetPasienId,
        string $alasanMerge,
        array $actorUser,
        string $ipAddress
    ): array {
        $alasanMerge = trim($alasanMerge);

        if ($sourcePasienId <= 0 || $targetPasienId <= 0) {
            return $this->fail(422, 'source_pasien_id dan target_pasien_id wajib diisi.');
        }

        if ($sourcePasienId === $targetPasienId) {
            return $this->fail(422, 'Pasien sumber dan pasien tujuan tidak boleh sama.');
        }

        if (strlen($alasanMerge) < 5) {
            return $this->fail(422, 'alasan_merge wajib diisi minimal 5 karakter untuk jejak audit.');
        }

        $firstId  = min($sourcePasienId, $targetPasienId);
        $secondId = max($sourcePasienId, $targetPasienId);

        $this->db->transBegin();

        try {
            // 1. ANTI-DEADLOCK: Selalu kunci kedua baris pasien dari ID terkecil -> terbesar
            $rows = $this->db->query(
                'SELECT * FROM pasien WHERE id IN (?, ?) ORDER BY id ASC FOR UPDATE',
                [$firstId, $secondId]
            )->getResultArray();

            $map = [];
            foreach ($rows as $row) {
                $map[(int) $row['id']] = $row;
            }

            if (! isset($map[$sourcePasienId])) {
                $this->db->transRollback();
                return $this->fail(404, "Pasien sumber (ID {$sourcePasienId}) tidak ditemukan.");
            }
            if (! isset($map[$targetPasienId])) {
                $this->db->transRollback();
                return $this->fail(404, "Pasien tujuan (ID {$targetPasienId}) tidak ditemukan.");
            }

            $source = $map[$sourcePasienId];
            $target = $map[$targetPasienId];

            // 2. Validasi Status (Cegah rantai merge A -> B -> C atau pasien sudah MERGED)
            if ($source['status_pasien'] !== 'AKTIF') {
                $this->db->transRollback();
                return $this->fail(422, "Pasien sumber ({$source['no_rm']}) berstatus {$source['status_pasien']} dan tidak dapat digabungkan lagi.");
            }
            if ($target['status_pasien'] !== 'AKTIF') {
                $this->db->transRollback();
                return $this->fail(422, "Pasien tujuan ({$target['no_rm']}) harus berstatus AKTIF (saat ini: {$target['status_pasien']}).");
            }

            // 3. Cek Tabrakan Partial Unique Index (uq_reg_pasien_kuota_aktif)
            // Jika keduanya punya antrean aktif di jadwal & tanggal yang persis sama, wajib batalkan salah satu dulu
            $collision = $this->db->query(
                "SELECT r_src.kode_booking AS source_booking, r_tgt.kode_booking AS target_booking, r_src.kuota_harian_id
                 FROM registrasi_antrean r_src
                 JOIN registrasi_antrean r_tgt ON r_tgt.kuota_harian_id = r_src.kuota_harian_id
                 WHERE r_src.pasien_id = ? AND r_src.status_antrean != 'BATAL'
                   AND r_tgt.pasien_id = ? AND r_tgt.status_antrean != 'BATAL'
                 LIMIT 1",
                [$sourcePasienId, $targetPasienId]
            )->getRowArray();

            if ($collision) {
                $this->db->transRollback();
                return $this->fail(
                    409,
                    "Bentrok antrean aktif pada jadwal yang sama (Sumber: {$collision['source_booking']}, Tujuan: {$collision['target_booking']}). Batalkan salah satu antrean terlebih dahulu sebelum merge."
                );
            }

            // 4. Pindahkan seluruh riwayat kunjungan (registrasi_antrean) ke pasien tujuan
            $migratedRegRows = $this->db->query(
                'UPDATE registrasi_antrean SET pasien_id = ? WHERE pasien_id = ? RETURNING id, kode_booking',
                [$targetPasienId, $sourcePasienId]
            )->getResultArray();

            // 5. Pindahkan seluruh riwayat rujukan BPJS (rujukan_bpjs) ke pasien tujuan
            $migratedRujukanRows = $this->db->query(
                'UPDATE rujukan_bpjs SET pasien_id = ? WHERE pasien_id = ? RETURNING id, no_rujukan',
                [$targetPasienId, $sourcePasienId]
            )->getResultArray();

            // 6. Tandai pasien sumber sebagai MERGED (Dilarang DELETE) dan arahkan ke merged_to_id
            $this->db->query(
                "UPDATE pasien
                 SET status_pasien = 'MERGED',
                     merged_to_id = ?
                 WHERE id = ?",
                [$targetPasienId, $sourcePasienId]
            );

            // 7. Rekam Jejak Lengkap ke Audit Trail (NIK/No BPJS otomatis ter-masking)
            $this->auditService->record(
                (int) $actorUser['id'],
                'MERGE',
                'pasien',
                $sourcePasienId,
                [
                    'no_rm'         => $source['no_rm'],
                    'nama_lengkap'  => $source['nama_lengkap'],
                    'nik'           => $source['nik'],
                    'status_pasien' => $source['status_pasien'],
                    'merged_to_id'  => $source['merged_to_id'],
                ],
                [
                    'status_pasien'           => 'MERGED',
                    'merged_to_id'            => $targetPasienId,
                    'target_no_rm'            => $target['no_rm'],
                    'alasan_merge'            => $alasanMerge,
                    'migrated_registrasi_ids' => array_column($migratedRegRows, 'id'),
                    'migrated_rujukan_ids'    => array_column($migratedRujukanRows, 'id'),
                ],
                $ipAddress
            );

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                return $this->fail(500, 'Gagal menyimpan proses penggabungan pasien.');
            }

            $this->db->transCommit();

            return [
                'success'     => true,
                'http_status' => 200,
                'message'     => "Pasien {$source['no_rm']} berhasil digabungkan ke {$target['no_rm']} tanpa menghapus riwayat.",
                'data'        => [
                    'source_pasien' => [
                        'id'            => $sourcePasienId,
                        'no_rm'         => $source['no_rm'],
                        'status_pasien' => 'MERGED',
                        'merged_to_id'  => $targetPasienId,
                    ],
                    'target_pasien' => [
                        'id'           => $targetPasienId,
                        'no_rm'        => $target['no_rm'],
                        'nama_lengkap' => $target['nama_lengkap'],
                    ],
                    'total_registrasi_dipindahkan' => count($migratedRegRows),
                    'total_rujukan_dipindahkan'    => count($migratedRujukanRows),
                ],
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            return $this->fail(500, 'Kesalahan internal saat merge pasien: ' . $e->getMessage());
        }
    }

    /**
     * Inspeksi profil pasien beserta daftar riwayat kunjungannya (untuk verifikasi merge).
     */
    public function getPatientDetail(int $pasienId): ?array
    {
        $pasien = $this->db->table('pasien')->where('id', $pasienId)->get()->getRowArray();
        if (! $pasien) {
            return null;
        }

        $riwayat = $this->db->query(
            'SELECT r.id, r.no_rawat, r.kode_booking, r.status_antrean, k.tgl_periksa
             FROM registrasi_antrean r
             JOIN kuota_harian k ON k.id = r.kuota_harian_id
             WHERE r.pasien_id = ?
             ORDER BY r.id DESC',
            [$pasienId]
        )->getResultArray();

        $pasien['riwayat_kunjungan'] = $riwayat;
        return $pasien;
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
