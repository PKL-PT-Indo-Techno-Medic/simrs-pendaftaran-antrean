<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;

class TestS5LoadSeeder extends Seeder
{
    public function run()
    {
        $tz       = new DateTimeZone('Asia/Jakarta');
        $now      = new DateTimeImmutable('now', $tz);
        $todayStr = $now->format('Y-m-d');
        $todayDow = (int) $now->format('N');

        // 1. Pastikan 100 pasien uji tersedia
        $pasienIds = [];
        for ($i = 1; $i <= 100; $i++) {
            $noRm = sprintf('LT-00-%04d', $i);
            $row  = $this->db->table('pasien')->where('no_rm', $noRm)->get()->getRowArray();

            if (! $row) {
                $this->db->table('pasien')->insert([
                    'no_rm'         => $noRm,
                    'nik'           => sprintf('340299010190%04d', $i),
                    'no_bpjs'       => sprintf('000999000%04d', $i),
                    'nama_lengkap'  => "Pasien LoadTest #{$i}",
                    'tgl_lahir'     => '1990-01-01',
                    'jenis_kelamin' => ($i % 2 === 0) ? 'P' : 'L',
                    'status_pasien' => 'AKTIF',
                ]);
                $pasienIds[] = (int) $this->db->insertID();
            } else {
                $pasienIds[] = (int) $row['id'];
            }
        }

        // 2. Buat 1 jadwal khusus Load Test (sesi SIANG, jam selesai 23:59) + kuota JKN = 1
        $poli   = $this->db->table('poliklinik')->where('kode_poli_rs', 'INT')->get()->getRowArray();
        $dokter = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-INT-01')->get()->getRowArray();

        $jadwal = $this->db->table('jadwal_dokter')
            ->where('poliklinik_id', $poli['id'])
            ->where('dokter_id', $dokter['id'])
            ->where('sesi', 'SIANG')
            ->where('hari_ke', $todayDow)
            ->get()->getRowArray();

        if (! $jadwal) {
            $this->db->table('jadwal_dokter')->insert([
                'poliklinik_id'         => $poli['id'],
                'dokter_id'             => $dokter['id'],
                'sesi'                  => 'SIANG',
                'hari_ke'               => $todayDow,
                'jam_mulai'             => '07:00:00',
                'jam_selesai'           => '23:59:00',
                'kuota_default_jkn'     => 1,
                'kuota_default_non_jkn' => 1,
                'batas_tutup_menit'     => 60,
                'status_aktif'          => true,
            ]);
            $jadwalId = (int) $this->db->insertID();
        } else {
            $jadwalId = (int) $jadwal['id'];
        }

        // Reset bersih kuota hari ini untuk jadwal Load Test (kuota_maks_jkn = 1, terpakai = 0)
        $existingKuota = $this->db->table('kuota_harian')
            ->where('jadwal_dokter_id', $jadwalId)
            ->where('tgl_periksa', $todayStr)
            ->get()->getRowArray();

        if ($existingKuota) {
            // Batalkan sisa booking tes lama jika seeder dijalankan ulang
            $this->db->query(
                "UPDATE registrasi_antrean SET status_antrean = 'BATAL', alasan_batal = 'Reset LoadTest' WHERE kuota_harian_id = ? AND status_antrean != 'BATAL'",
                [$existingKuota['id']]
            );
            $this->db->table('kuota_harian')->where('id', $existingKuota['id'])->update([
                'kuota_maks_jkn'         => 1,
                'kuota_terpakai_jkn'     => 0,
                'kuota_maks_non_jkn'     => 1,
                'kuota_terpakai_non_jkn' => 0,
                'nomor_urut_terakhir'    => 0,
                'status_kuota'           => 'BUKA',
            ]);
            $kuotaId = (int) $existingKuota['id'];
        } else {
            $this->db->table('kuota_harian')->insert([
                'jadwal_dokter_id'       => $jadwalId,
                'tgl_periksa'            => $todayStr,
                'kuota_maks_jkn'         => 1,
                'kuota_terpakai_jkn'     => 0,
                'kuota_maks_non_jkn'     => 1,
                'kuota_terpakai_non_jkn' => 0,
                'nomor_urut_terakhir'    => 0,
                'status_kuota'           => 'BUKA',
            ]);
            $kuotaId = (int) $this->db->insertID();
        }

        $firstId = $pasienIds[0];
        $lastId  = $pasienIds[count($pasienIds) - 1];
        echo "LoadTest Siap! JadwalID={$jadwalId} | KuotaID={$kuotaId} | Tanggal={$todayStr} | PasienID={$firstId}..{$lastId} (100 pasien)\n";
    }
}
