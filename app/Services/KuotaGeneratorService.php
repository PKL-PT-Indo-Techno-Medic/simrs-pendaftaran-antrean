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
 * Service Auto-Generator Kuota Harian (H..H+30) & Kontrol Slot Admin (skema 17 tabel SKPL).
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
            $byHari[(int) $j['hari_ke']][] = $j;
        }

        $created = 0;
        $skipped = 0;

        $period = new DatePeriod($start, new DateInterval('P1D'), $end->modify('+1 day'));

        $db->transBegin();

        foreach ($period as $dateObj) {
            $hariKe = (int) $dateObj->format('N'); // 1=Senin .. 7=Minggu
            $tglStr = $dateObj->format('Y-m-d');

            if (empty($byHari[$hariKe])) {
                continue;
            }

            foreach ($byHari[$hariKe] as $jadwal) {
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
                    'kuota_maks_jkn'         => (int) $jadwal['kuota_default_jkn'],
                    'kuota_terpakai_jkn'     => 0,
                    'kuota_maks_non_jkn'     => (int) $jadwal['kuota_default_non_jkn'],
                    'kuota_terpakai_non_jkn' => 0,
                    'nomor_urut_terakhir'    => 0,
                    'status_kuota'           => 'BUKA',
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
     * Kontrol admin untuk mengubah status kuota (BUKA/TUTUP/CUTI) dan kapasitas maksimum
     * tanpa merusak kuota yang sudah terpakai.
     *
     * @return array<string, mixed>
     */
    public function updateSlotControl(
        int $kuotaId,
        string $statusKuota,
        ?int $kuotaMaksJkn = null,
        ?int $kuotaMaksNonJkn = null
    ): array {
        $statusKuota = strtoupper(trim($statusKuota));
        if (! in_array($statusKuota, ['BUKA', 'TUTUP', 'CUTI'], true)) {
            throw new InvalidArgumentException('Status slot harus BUKA, TUTUP, atau CUTI.');
        }

        $model    = new KuotaHarianModel();
        $existing = $model->find($kuotaId);
        if (! $existing) {
            throw new RuntimeException('Slot kuota harian tidak ditemukan.', 404);
        }

        $jknTerpakai    = (int) $existing['kuota_terpakai_jkn'];
        $nonJknTerpakai = (int) $existing['kuota_terpakai_non_jkn'];

        $newJknMaks    = $kuotaMaksJkn !== null ? $kuotaMaksJkn : (int) $existing['kuota_maks_jkn'];
        $newNonJknMaks = $kuotaMaksNonJkn !== null ? $kuotaMaksNonJkn : (int) $existing['kuota_maks_non_jkn'];

        if ($newJknMaks < $jknTerpakai) {
            throw new InvalidArgumentException("Kuota JKN maksimal ({$newJknMaks}) tidak boleh kurang dari kuota yang sudah terpakai ({$jknTerpakai}).");
        }
        if ($newNonJknMaks < $nonJknTerpakai) {
            throw new InvalidArgumentException("Kuota Non-JKN maksimal ({$newNonJknMaks}) tidak boleh kurang dari kuota yang sudah terpakai ({$nonJknTerpakai}).");
        }

        $model->update($kuotaId, [
            'status_kuota'       => $statusKuota,
            'kuota_maks_jkn'     => $newJknMaks,
            'kuota_maks_non_jkn' => $newNonJknMaks,
        ]);

        $updated = $model->find($kuotaId);
        $updated['status_slot']        = $updated['status_kuota'];
        $updated['kuota_jkn_maks']     = $updated['kuota_maks_jkn'];
        $updated['kuota_jkn_terpakai'] = $updated['kuota_terpakai_jkn'];
        $updated['kuota_non_jkn_maks'] = $updated['kuota_maks_non_jkn'];
        $updated['kuota_non_jkn_terpakai'] = $updated['kuota_terpakai_non_jkn'];

        return $updated;
    }
}
