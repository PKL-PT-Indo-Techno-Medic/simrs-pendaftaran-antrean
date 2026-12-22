<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;

class DevMasterSeeder extends Seeder
{
    public function run()
    {
        $tz       = new DateTimeZone('Asia/Jakarta');
        $now      = new DateTimeImmutable('now', $tz);
        $todayStr = $now->format('Y-m-d');
        $todayDow = (int) $now->format('N'); // 1 (Senin) s.d. 7 (Minggu)

        $plus10    = $now->modify('+10 days');
        $plus10Str = $plus10->format('Y-m-d');
        $plus10Dow = (int) $plus10->format('N');

        // 1. Seed Poliklinik (Zona 1 & Zona 2 sesuai RSPS)
        $poliList = [
            ['kode_poli_rs' => 'MAT', 'kode_poli_bpjs' => 'MAT', 'nama_poli' => 'Poli Mata',           'zona_layanan' => 'ZONA_1', 'status_aktif' => true],
            ['kode_poli_rs' => 'INT', 'kode_poli_bpjs' => 'INT', 'nama_poli' => 'Poli Penyakit Dalam', 'zona_layanan' => 'ZONA_2', 'status_aktif' => true],
        ];
        foreach ($poliList as $p) {
            if (! $this->db->table('poliklinik')->where('kode_poli_rs', $p['kode_poli_rs'])->get()->getRow()) {
                $this->db->table('poliklinik')->insert($p);
            }
        }
        $poliMat = $this->db->table('poliklinik')->where('kode_poli_rs', 'MAT')->get()->getRowArray();
        $poliInt = $this->db->table('poliklinik')->where('kode_poli_rs', 'INT')->get()->getRowArray();

        // 2. Seed Dokter
        $dokterList = [
            ['kode_dokter_rs' => 'DR-MAT-01', 'kode_dokter_bpjs' => '10021', 'nama_dokter' => 'dr. Ratna Dewi, Sp.M',      'spesialisasi' => 'Mata',           'no_sip' => 'SIP/MAT/2026/01', 'status_aktif' => true],
            ['kode_dokter_rs' => 'DR-INT-01', 'kode_dokter_bpjs' => '10045', 'nama_dokter' => 'dr. Hendra Wicokro, Sp.PD', 'spesialisasi' => 'Penyakit Dalam', 'no_sip' => 'SIP/INT/2026/02', 'status_aktif' => true],
        ];
        foreach ($dokterList as $d) {
            if (! $this->db->table('dokter')->where('kode_dokter_rs', $d['kode_dokter_rs'])->get()->getRow()) {
                $this->db->table('dokter')->insert($d);
            }
        }
        $dokMat = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-MAT-01')->get()->getRowArray();
        $dokInt = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-INT-01')->get()->getRowArray();

        // 3. Seed Penjamin (BPJS H-30 vs Umum H-5 sesuai SKPL)
        $penjaminList = [
            ['kode_penjamin' => 'BPJS', 'nama_penjamin' => 'BPJS Kesehatan', 'tipe_penjamin' => 'BPJS', 'batas_hari_daftar' => 30, 'wajib_bridging_vclaim' => true],
            ['kode_penjamin' => 'UMUM', 'nama_penjamin' => 'Pasien Umum',    'tipe_penjamin' => 'UMUM', 'batas_hari_daftar' => 5,  'wajib_bridging_vclaim' => false],
        ];
        foreach ($penjaminList as $pj) {
            if (! $this->db->table('penjamin')->where('kode_penjamin', $pj['kode_penjamin'])->get()->getRow()) {
                $this->db->table('penjamin')->insert($pj);
            }
        }

        // 4. Seed 2 Pasien Uji
        $pasienList = [
            ['no_rm' => '00-00-00-01', 'nik' => '3402011001900001', 'no_bpjs' => '0001234567891', 'nama_lengkap' => 'Budi ', 'tgl_lahir' => '1990-01-10', 'jenis_kelamin' => 'L', 'no_hp' => '081234567801', 'status_pasien' => 'AKTIF'],
            ['no_rm' => '00-00-00-02', 'nik' => '3402012005920002', 'no_bpjs' => '0001234567892', 'nama_lengkap' => 'Ani Retnoningtyas', 'tgl_lahir' => '1992-05-20', 'jenis_kelamin' => 'P', 'no_hp' => '081234567802', 'status_pasien' => 'AKTIF'],
        ];
        foreach ($pasienList as $ps) {
            if (! $this->db->table('pasien')->where('no_rm', $ps['no_rm'])->get()->getRow()) {
                $this->db->table('pasien')->insert($ps);
            }
        }

        // 5. Seed 3 Jadwal Dokter + 3 Kuota Harian untuk Pengujian Lengkap
        // Jadwal A: Hari ini sesi panjang (selesai 23:59) dengan KUOTA JKN = 1 (khusus tes Race Condition!)
        $jadwalAId = $this->upsertJadwal([
            'poliklinik_id'         => $poliInt['id'],
            'dokter_id'             => $dokInt['id'],
            'sesi'                  => 'PAGI',
            'hari_ke'               => $todayDow,
            'jam_mulai'             => '07:00:00',
            'jam_selesai'           => '23:59:00',
            'kuota_default_jkn'     => 1,
            'kuota_default_non_jkn' => 5,
            'batas_tutup_menit'     => 60,
            'status_aktif'          => true,
        ]);
        $this->upsertKuota($jadwalAId, $todayStr, 1, 5);

        // Jadwal B: Hari ini hampir tutup (selesai 30 menit lagi) -> pasti ditolak cut-off 60 menit (TC-02)
        $jamSelesaiCutOff = $now->modify('+30 minutes')->format('H:i:00');
        $jadwalBId = $this->upsertJadwal([
            'poliklinik_id'         => $poliMat['id'],
            'dokter_id'             => $dokMat['id'],
            'sesi'                  => 'SORE',
            'hari_ke'               => $todayDow,
            'jam_mulai'             => '07:00:00',
            'jam_selesai'           => $jamSelesaiCutOff,
            'kuota_default_jkn'     => 10,
            'kuota_default_non_jkn' => 10,
            'batas_tutup_menit'     => 60,
            'status_aktif'          => true,
        ]);
        $this->upsertKuota($jadwalBId, $todayStr, 10, 10);

        // Jadwal C: Untuk tanggal H+10 -> tes BPJS lolos (H-30) tapi Umum ditolak (H-5)
        $jadwalCId = $this->upsertJadwal([
            'poliklinik_id'         => $poliInt['id'],
            'dokter_id'             => $dokInt['id'],
            'sesi'                  => 'SORE',
            'hari_ke'               => $plus10Dow,
            'jam_mulai'             => '14:00:00',
            'jam_selesai'           => '18:00:00',
            'kuota_default_jkn'     => 20,
            'kuota_default_non_jkn' => 10,
            'batas_tutup_menit'     => 60,
            'status_aktif'          => true,
        ]);
        $this->upsertKuota($jadwalCId, $plus10Str, 20, 10);

        echo "Seed selesai! Tanggal Uji Hari Ini: {$todayStr} (Jadwal A ID={$jadwalAId}, Jadwal CutOff B ID={$jadwalBId}) | H+10: {$plus10Str} (Jadwal C ID={$jadwalCId})\n";
    }

    private function upsertJadwal(array $data): int
    {
        $existing = $this->db->table('jadwal_dokter')
            ->where('poliklinik_id', $data['poliklinik_id'])
            ->where('dokter_id', $data['dokter_id'])
            ->where('sesi', $data['sesi'])
            ->where('hari_ke', $data['hari_ke'])
            ->get()
            ->getRowArray();

        if ($existing) {
            $this->db->table('jadwal_dokter')->where('id', $existing['id'])->update($data);
            return (int) $existing['id'];
        }

        $this->db->table('jadwal_dokter')->insert($data);
        return (int) $this->db->insertID();
    }

    private function upsertKuota(int $jadwalId, string $tglPeriksa, int $maksJkn, int $maksNonJkn): void
    {
        $existing = $this->db->table('kuota_harian')
            ->where('jadwal_dokter_id', $jadwalId)
            ->where('tgl_periksa', $tglPeriksa)
            ->get()
            ->getRowArray();

        if (! $existing) {
            $this->db->table('kuota_harian')->insert([
                'jadwal_dokter_id'       => $jadwalId,
                'tgl_periksa'            => $tglPeriksa,
                'kuota_maks_jkn'         => $maksJkn,
                'kuota_terpakai_jkn'     => 0,
                'kuota_maks_non_jkn'     => $maksNonJkn,
                'kuota_terpakai_non_jkn' => 0,
                'nomor_urut_terakhir'    => 0,
                'status_kuota'           => 'BUKA',
            ]);
        }
    }
}
