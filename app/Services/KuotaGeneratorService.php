<?php

namespace App\Services;

use App\Models\KuotaHarianModel;
use Config\Database;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service Auto-Generator Kuota Harian (H..H+30) & Kontrol Slot Admin.
 *
 * Catatan Arsitektur:
 * - Generator bersifat idempoten: slot yang sudah ada TIDAK pernah menimpa
 *   kuota_*_terpakai, nomor_urut_terakhir, ataupun status CUTI/TUTUP yang sudah diatur admin.
 * - Kontrol admin hanya boleh mengubah status_slot (BUKA/TUTUP/CUTI), catatan, serta
 *   kuota_maks (>= kuota_terpakai) tanpa pernah merusak kuota yang sudah terpakai.
 */
class KuotaGeneratorService
{
    /**
     * @return array{created: int, skipped: int, start_date: string, end_date: string}
     */
    public function generateRange(string $startDate, string $endDate, ?int $jadwalDokterId = null): array
    {
        $start = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $end   = DateTimeImmutable::createFromFormat('Y-m-d', $endDate);

        if (! $start || ! $end || $start->format('Y-m-d') !== $startDate || $end->format('Y-m-d') !== $endDate) {
            throw new InvalidArgumentException('Format tanggal harus YYYY-MM-DD.');
        }

        if ($end < $start) {
            throw new InvalidArgumentException('Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        }

        $diffDays = (int) $start->diff($end)->days;
        if ($diffDays > 60) {
            throw new InvalidArgumentException('Rentang generate kuota dibatasi maksimal 60 hari per proses.');
        }

        $db      = Database::connect();
        $builder = $db->table('jadwal_dokter')
            ->select('jadwal_dokter.*')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->where('jadwal_dokter.status_aktif', true)
            ->where('dokter.status_aktif', true)
            ->where('poliklinik.status_aktif', true);

        if ($jadwalDokterId !== null) {
            $builder->where('jadwal_dokter.id', $jadwalDokterId);
        }

        $jadwals = $builder->get()->getResultArray();

        $byHari = [];
        foreach ($jadwals as $j) {
            $byHari[(int) $j['hari_minggu']][] = $j;
        }

        $created = 0;
        $skipped = 0;
        $now     = date('Y-m-d H:i:s');

        $period = new DatePeriod($start, new DateInterval('P1D'), $end->modify('+1 day'));

        $db->transBegin();

        foreach ($period as $dateObj) {
            $hariMinggu = (int) $dateObj->format('N'); // 1=Senin .. 7=Minggu
            $tglStr     = $dateObj->format('Y-m-d');

            if (empty($byHari[$hariMinggu])) {
                continue;
            }

            foreach ($byHari[$hariMinggu] as $jadwal) {
                $exists = $db->table('kuota_harian')
                    ->select('id')
                    ->where('jadwal_dokter_id', (int) $jadwal['id'])
                    ->where('tgl_periksa', $tglStr)
                    ->get()
                    ->getRow();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                $db->table('kuota_harian')->insert([
                    'jadwal_dokter_id'       => (int) $jadwal['id'],
                    'tgl_periksa'            => $tglStr,
                    'kuota_jkn_maks'         => (int) $jadwal['kuota_jkn'],
                    'kuota_jkn_terpakai'     => 0,
                    'kuota_non_jkn_maks'     => (int) $jadwal['kuota_non_jkn'],
                    'kuota_non_jkn_terpakai' => 0,
                    'nomor_urut_terakhir'    => 0,
                    'status_slot'            => 'BUKA',
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);
                $created++;
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();
            throw new RuntimeException('Gagal menghasilkan kuota harian.');
        }

        $db->transCommit();

        return [
            'created'    => $created,
            'skipped'    => $skipped,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ];
    }

    /**
     * Kontrol admin untuk mengubah status slot (BUKA/TUTUP/CUTI) dan kapasitas maksimum
     * tanpa merusak kuota yang sudah terpakai.
     *
     * @return array<string, mixed>
     */
    public function updateSlotControl(
        int $kuotaId,
        string $statusSlot,
        ?int $kuotaJknMaks = null,
        ?int $kuotaNonJknMaks = null,
        ?string $catatan = null
    ): array {
        $statusSlot = strtoupper(trim($statusSlot));
        if (! in_array($statusSlot, ['BUKA', 'TUTUP', 'CUTI'], true)) {
            throw new InvalidArgumentException('Status slot harus BUKA, TUTUP, atau CUTI.');
        }

        $model    = new KuotaHarianModel();
        $existing = $model->find($kuotaId);
        if (! $existing) {
            throw new RuntimeException('Slot kuota harian tidak ditemukan.', 404);
        }

        $jknTerpakai    = (int) $existing['kuota_jkn_terpakai'];
        $nonJknTerpakai = (int) $existing['kuota_non_jkn_terpakai'];

        $newJknMaks    = $kuotaJknMaks !== null ? $kuotaJknMaks : (int) $existing['kuota_jkn_maks'];
        $newNonJknMaks = $kuotaNonJknMaks !== null ? $kuotaNonJknMaks : (int) $existing['kuota_non_jkn_maks'];

        if ($newJknMaks < $jknTerpakai) {
            throw new InvalidArgumentException("Kuota JKN maksimal ({$newJknMaks}) tidak boleh kurang dari kuota yang sudah terpakai ({$jknTerpakai}).");
        }
        if ($newNonJknMaks < $nonJknTerpakai) {
            throw new InvalidArgumentException("Kuota Non-JKN maksimal ({$newNonJknMaks}) tidak boleh kurang dari kuota yang sudah terpakai ({$nonJknTerpakai}).");
        }

        $model->update($kuotaId, [
            'status_slot'        => $statusSlot,
            'kuota_jkn_maks'     => $newJknMaks,
            'kuota_non_jkn_maks' => $newNonJknMaks,
            'catatan'            => $catatan !== null ? (trim($catatan) ?: null) : $existing['catatan'],
        ]);

        return $model->find($kuotaId);
    }
}
