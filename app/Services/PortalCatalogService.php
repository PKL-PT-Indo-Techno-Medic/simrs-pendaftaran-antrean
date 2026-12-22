<?php

namespace App\Services;

use App\Models\PenjaminModel;
use Config\Database;
use DateTimeImmutable;

/**
 * Service Read-Only Katalog Jadwal & Sisa Kuota Real-Time untuk Portal E-Pasien (FR-02).
 */
class PortalCatalogService
{
    /**
     * @return array<string, mixed>
     */
    public function getAvailableSlots(string $tglPeriksa, int $penjaminId, ?int $zonaLayanan = null, ?int $poliId = null): array
    {
        $penjamin = (new PenjaminModel())->find($penjaminId);
        if (! $penjamin) {
            return [
                'window_valid'   => false,
                'window_message' => 'Penjamin tidak ditemukan.',
                'slots'          => [],
            ];
        }

        $today   = new DateTimeImmutable(date('Y-m-d'));
        $target  = DateTimeImmutable::createFromFormat('Y-m-d', $tglPeriksa);
        $maxDays = (int) ($penjamin['batas_hari_daftar'] ?? 5);

        if (! $target || $target->format('Y-m-d') !== $tglPeriksa) {
            return [
                'window_valid'   => false,
                'window_message' => 'Format tanggal periksa tidak valid (gunakan YYYY-MM-DD).',
                'slots'          => [],
            ];
        }

        $diffDays = (int) $today->diff($target)->format('%r%a');
        if ($diffDays < 0) {
            return [
                'window_valid'   => false,
                'window_message' => 'Tanggal periksa tidak boleh di masa lalu.',
                'slots'          => [],
            ];
        }

        if ($diffDays > $maxDays) {
            return [
                'window_valid'   => false,
                'window_message' => sprintf(
                    'Penjamin %s hanya dapat mendaftar maksimal H-%d sebelum tanggal periksa.',
                    $penjamin['nama_penjamin'],
                    $maxDays
                ),
                'slots'          => [],
            ];
        }

        $db      = Database::connect();
        $builder = $db->table('kuota_harian')
            ->select('kuota_harian.*, jadwal_dokter.dokter_id, jadwal_dokter.poliklinik_id, jadwal_dokter.sesi, jadwal_dokter.jam_mulai, jadwal_dokter.jam_selesai, jadwal_dokter.batas_tutup_menit, dokter.nama_dokter, dokter.spesialisasi, poliklinik.kode_poli_rs AS kode_poli, poliklinik.nama_poli, poliklinik.zona_layanan')
            ->join('jadwal_dokter', 'jadwal_dokter.id = kuota_harian.jadwal_dokter_id', 'inner')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->where('kuota_harian.tgl_periksa', $tglPeriksa)
            ->where('jadwal_dokter.status_aktif', true)
            ->where('dokter.status_aktif', true)
            ->where('poliklinik.status_aktif', true);

        if ($zonaLayanan !== null && in_array($zonaLayanan, [1, 2], true)) {
            $builder->where('poliklinik.zona_layanan', 'ZONA_' . $zonaLayanan);
        }
        if ($poliId !== null && $poliId > 0) {
            $builder->where('poliklinik.id', $poliId);
        }

        $rows    = $builder->orderBy('poliklinik.zona_layanan', 'ASC')->orderBy('poliklinik.nama_poli', 'ASC')->orderBy('jadwal_dokter.jam_mulai', 'ASC')->get()->getResultArray();
        $tipePen = strtoupper((string) ($penjamin['tipe_penjamin'] ?? $penjamin['jenis_penjamin'] ?? 'UMUM'));
        $isJkn   = $tipePen === 'BPJS';
        $isToday = $diffDays === 0;
        $nowTs   = time();

        $slots = [];
        foreach ($rows as $row) {
            $maks       = $isJkn ? (int) ($row['kuota_maks_jkn'] ?? 0) : (int) ($row['kuota_maks_non_jkn'] ?? 0);
            $terpakai   = $isJkn ? (int) ($row['kuota_terpakai_jkn'] ?? 0) : (int) ($row['kuota_terpakai_non_jkn'] ?? 0);
            $statusSlot = (string) ($row['status_kuota'] ?? 'TUTUP');
            $sisa       = max(0, $maks - $terpakai);

            $cutoffMenit  = (int) $row['batas_tutup_menit'];
            $jamSelesaiTs = strtotime($tglPeriksa . ' ' . $row['jam_selesai']);
            $cutoffTs     = $jamSelesaiTs !== false ? ($jamSelesaiTs - ($cutoffMenit * 60)) : null;
            $isCutoff     = $isToday && $cutoffTs !== null && $nowTs >= $cutoffTs;

            $bisaDaftar  = ($statusSlot === 'BUKA') && $sisa > 0 && ! $isCutoff;
            $alasanTutup = null;
            if ($statusSlot !== 'BUKA') {
                $alasanTutup = 'Slot berstatus ' . $statusSlot;
            } elseif ($sisa <= 0) {
                $alasanTutup = 'Kuota penuh';
            } elseif ($isCutoff) {
                $alasanTutup = "Cut-off H-0 ({$cutoffMenit} menit sebelum praktik berakhir)";
            }

            // Estimasi jam dilayani (+10 menit per antrean berjalan)
            $jamMulaiTs  = strtotime($tglPeriksa . ' ' . $row['jam_mulai']);
            $estimasiTs  = $jamMulaiTs !== false ? min($jamSelesaiTs ?: $jamMulaiTs, $jamMulaiTs + ($terpakai * 600)) : null;
            $estimasiJam = $estimasiTs !== null ? date('H:i', $estimasiTs) : substr((string) $row['jam_mulai'], 0, 5);

            $slots[] = [
                'kuota_harian_id'  => (int) $row['id'],
                'jadwal_dokter_id' => (int) $row['jadwal_dokter_id'],
                'tgl_periksa'      => $row['tgl_periksa'],
                'poliklinik_id'    => (int) $row['poliklinik_id'],
                'kode_poli'        => $row['kode_poli'],
                'nama_poli'        => $row['nama_poli'],
                'zona_layanan'     => $row['zona_layanan'],
                'dokter_id'        => (int) $row['dokter_id'],
                'nama_dokter'      => $row['nama_dokter'],
                'spesialisasi'     => $row['spesialisasi'],
                'sesi'             => $row['sesi'],
                'jam_mulai'        => substr((string) $row['jam_mulai'], 0, 5),
                'jam_selesai'      => substr((string) $row['jam_selesai'], 0, 5),
                'kuota_maks'       => $maks,
                'kuota_terpakai'   => $terpakai,
                'sisa_kuota'       => $sisa,
                'status_slot'      => $statusSlot,
                'is_cutoff_h0'     => $isCutoff,
                'bisa_daftar'      => $bisaDaftar,
                'alasan_tutup'     => $alasanTutup,
                'estimasi_jam'     => $estimasiJam,
            ];
        }

        return [
            'window_valid'      => true,
            'window_message'    => null,
            'batas_hari_daftar' => $maxDays,
            'penjamin'          => [
                'id'             => (int) $penjamin['id'],
                'kode_penjamin'  => $penjamin['kode_penjamin'],
                'nama_penjamin'  => $penjamin['nama_penjamin'],
                'jenis_penjamin' => $tipePen,
            ],
            'slots'             => $slots,
        ];
    }
}
