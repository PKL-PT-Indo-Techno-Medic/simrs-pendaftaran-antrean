<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;

class SimrsRealisticVolumeSeeder extends Seeder
{
    private DateTimeZone $tz;
    private array $schemaCache = [];

    public function run(): void
    {
        $this->tz = new DateTimeZone('Asia/Jakarta');

        // 1. Jalankan seeder dasar QA lebih dulu agar 4 akun login, config, & skenario TC-01..TC-08 tetap utuh
        if (class_exists(QaMasterScenarioSeeder::class)) {
            $this->call('QaMasterScenarioSeeder');
        }

        echo "\n[VOLUME SEEDER] Memulai injeksi data realistis SIMRS ke PostgreSQL...\n";

        $now   = new DateTimeImmutable('now', $this->tz);
        $today = $now->format('Y-m-d');

        $users    = $this->indexBy('users', 'username');
        $penjamin = $this->indexBy('penjamin', 'kode_penjamin');

        $adminId  = (int) ($users['admin_rs']['id'] ?? 1);
        $admisiId = (int) ($users['admisi_01']['id'] ?? $adminId);

        // 2. Master Tambahan: Poliklinik (9 Poli), Dokter (12), Loket (6)
        $poliMap   = $this->seedPoliklinik();
        $dokterMap = $this->seedDokter();
        $loketList = $this->seedLoketAdmisi();

        // 3. 150 Pasien Realistis (Aktif, BPJS Tunggakan, Darurat IGD/Bayi, & Merged)
        $pasienPool = $this->seedPasien(150, $now);

        // 4. Jadwal Dokter (7 hari penuh, Pagi & Sore) & Kuota Harian (H-14 s.d. H+21)
        $jadwalList = $this->seedJadwalDokter($poliMap, $dokterMap);
        $kuotaList  = $this->seedKuotaHarian($jadwalList, $now);

        // 5. Rujukan BPJS (75 rujukan realistis Puskesmas Bantul)
        $rujukanMap = $this->seedRujukanBpjs($pasienPool['bpjs_aktif'], $poliMap, $now);

        // 6. Antrean Loket Hari Ini (25 tiket tambahan untuk uji Priority Queue, Admisi & Display TV)
        $tiketHariIni = $this->seedAntreanLoketHariIni($loketList, $admisiId, $now);

        // 7. Riwayat Kunjungan, Registrasi Hari Ini & Booking Mendatang + SEP + Task ID + Bridging + Audit
        $stats = $this->seedRegistrasiDanRiwayat(
            $pasienPool,
            $kuotaList,
            $penjamin,
            $rujukanMap,
            $tiketHariIni,
            $adminId,
            $admisiId,
            $now
        );

        // 8. Rekonsiliasi Mutlak: Sinkronkan angka kuota_terpakai & status_kuota terhadap registrasi aktif riil
        $this->reconcileKuotaHarian();

        echo "========================================================================\n";
        echo "  SIMRS REALISTIC VOLUME SEEDER SELESAI ({$today} WIB)\n";
        echo "========================================================================\n";
        echo sprintf("  - Poliklinik         : %d unit (Zona 1 & Zona 2)\n", count($poliMap));
        echo sprintf("  - Dokter Spesialis   : %d dokter\n", count($dokterMap));
        echo sprintf("  - Loket Admisi       : %d loket buka\n", count($loketList));
        echo sprintf(
            "  - Total Pasien Baru  : %d pasien (Aktif=%d, Tunggakan=%d, Darurat/Bayi=%d, Merged=%d)\n",
            $pasienPool['total'],
            count($pasienPool['bpjs_aktif']) + count($pasienPool['umum']),
            count($pasienPool['tunggakan']),
            count($pasienPool['darurat']),
            count($pasienPool['merged'])
        );
        echo sprintf("  - Jadwal & Kuota     : %d jadwal | %d slot kuota harian (H-14 s.d. H+21)\n", count($jadwalList), count($kuotaList));
        echo sprintf("  - Rujukan BPJS       : %d rujukan\n", $rujukanMap['total']);
        echo sprintf("  - Tiket Loket Hari-H : %d tiket baru (+3 QA)\n", count($tiketHariIni));
        echo sprintf(
            "  - Kunjungan / Medis  : %d registrasi | %d SEP (ICD-10) | %d Task Logs | %d Bridging Logs | %d Audit Logs\n",
            $stats['registrasi'],
            $stats['sep'],
            $stats['tasks'],
            $stats['bridging'],
            $stats['audit']
        );
        echo "  - Rekonsiliasi Kuota : 100% SINKRON dengan registrasi aktif PostgreSQL\n";
        echo "========================================================================\n";
    }

    // =========================================================================
    // 1. MASTER POLIKLINIK, DOKTER, LOKET
    // =========================================================================
    private function seedPoliklinik(): array
    {
        $items = [
            ['kode' => 'INT', 'bpjs' => 'INT', 'nama' => 'Poli Penyakit Dalam',        'zona' => 'ZONA_2', 'ihs' => 'LOC-RSUD-INT-01'],
            ['kode' => 'MAT', 'bpjs' => 'MAT', 'nama' => 'Poli Mata',                  'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-MAT-01'],
            ['kode' => 'ANA', 'bpjs' => 'ANA', 'nama' => 'Poli Anak',                  'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-ANA-01'],
            ['kode' => 'THT', 'bpjs' => 'THT', 'nama' => 'Poli THT-KL',                'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-THT-01'],
            ['kode' => 'SAR', 'bpjs' => 'SAR', 'nama' => 'Poli Saraf (Neurologi)',     'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-SAR-01'],
            ['kode' => 'GIG', 'bpjs' => 'GIG', 'nama' => 'Poli Gigi & Mulut',          'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-GIG-01'],
            ['kode' => 'OBG', 'bpjs' => 'OBG', 'nama' => 'Poli Kebidanan & Kandungan', 'zona' => 'ZONA_1', 'ihs' => 'LOC-RSUD-OBG-01'],
            ['kode' => 'JAN', 'bpjs' => 'JAN', 'nama' => 'Poli Jantung & Pembuluh',    'zona' => 'ZONA_2', 'ihs' => 'LOC-RSUD-JAN-01'],
            ['kode' => 'PAR', 'bpjs' => 'PAR', 'nama' => 'Poli Paru & Pernapasan',     'zona' => 'ZONA_2', 'ihs' => 'LOC-RSUD-PAR-01'],
        ];

        $existing = $this->indexBy('poliklinik', 'kode_poli_rs');
        foreach ($items as $p) {
            if (! isset($existing[$p['kode']])) {
                $this->safeInsert('poliklinik', [
                    'kode_poli_rs'    => $p['kode'],
                    'kode_poli_bpjs'  => $p['bpjs'],
                    'ihs_location_id' => $p['ihs'],
                    'nama_poli'       => $p['nama'],
                    'zona_layanan'    => $p['zona'],
                    'status_aktif'    => true,
                ]);
            }
        }

        return $this->indexBy('poliklinik', 'kode_poli_rs');
    }

    private function seedDokter(): array
    {
        $items = [
            ['rs' => 'DR-INT-01', 'bpjs' => '10045', 'nama' => 'dr. Hendra Wijaya, Sp.PD',       'spes' => 'Penyakit Dalam',      'poli' => 'INT'],
            ['rs' => 'DR-INT-02', 'bpjs' => '10046', 'nama' => 'dr. Retno Wulandari, Sp.PD',     'spes' => 'Penyakit Dalam',      'poli' => 'INT'],
            ['rs' => 'DR-MAT-01', 'bpjs' => '10021', 'nama' => 'dr. Ratna Dewi, Sp.M',           'spes' => 'Mata',                'poli' => 'MAT'],
            ['rs' => 'DR-MAT-02', 'bpjs' => '10022', 'nama' => 'dr. Bagus Prasetyo, Sp.M',       'spes' => 'Mata',                'poli' => 'MAT'],
            ['rs' => 'DR-ANA-01', 'bpjs' => '10088', 'nama' => 'dr. Dimas Pratama, Sp.A',        'spes' => 'Anak',                'poli' => 'ANA'],
            ['rs' => 'DR-THT-01', 'bpjs' => '10101', 'nama' => 'dr. Nugroho Santoso, Sp.THT-KL', 'spes' => 'THT-KL',              'poli' => 'THT'],
            ['rs' => 'DR-SAR-01', 'bpjs' => '10112', 'nama' => 'dr. Wahyu Hidayat, Sp.N',        'spes' => 'Saraf',               'poli' => 'SAR'],
            ['rs' => 'DR-GIG-01', 'bpjs' => '10125', 'nama' => 'drg. Sari Kusuma, Sp.KG',        'spes' => 'Konservasi Gigi',     'poli' => 'GIG'],
            ['rs' => 'DR-OBG-01', 'bpjs' => '10134', 'nama' => 'dr. Lestari Puspita, Sp.OG',     'spes' => 'Obstetri Ginekologi', 'poli' => 'OBG'],
            ['rs' => 'DR-JAN-01', 'bpjs' => '10148', 'nama' => 'dr. Arif Rahman, Sp.JP',         'spes' => 'Jantung',             'poli' => 'JAN'],
            ['rs' => 'DR-JAN-02', 'bpjs' => '10149', 'nama' => 'dr. Nadia Permata, Sp.JP',       'spes' => 'Jantung',             'poli' => 'JAN'],
            ['rs' => 'DR-PAR-01', 'bpjs' => '10155', 'nama' => 'dr. Eko Supriyanto, Sp.P',       'spes' => 'Paru',                'poli' => 'PAR'],
        ];

        $existing = $this->indexBy('dokter', 'kode_dokter_rs');
        foreach ($items as $idx => $d) {
            if (! isset($existing[$d['rs']])) {
                $this->safeInsert('dokter', [
                    'kode_dokter_rs'      => $d['rs'],
                    'kode_dokter_bpjs'    => $d['bpjs'],
                    'ihs_practitioner_id' => sprintf('N10000%05d', $idx + 1),
                    'nama_dokter'         => $d['nama'],
                    'spesialisasi'        => $d['spes'],
                    'no_sip'              => sprintf('SIP/446/%04d/DINKES-BTL/2025', $idx + 101),
                    'status_aktif'        => true,
                ]);
            }
        }

        $all = $this->indexBy('dokter', 'kode_dokter_rs');
        foreach ($items as $d) {
            if (isset($all[$d['rs']])) {
                $all[$d['rs']]['_poli_kode'] = $d['poli'];
            }
        }

        return $all;
    }

    private function seedLoketAdmisi(): array
    {
        $items = [
            ['kode' => 'LKT-01', 'nama' => 'Loket 1 Pasien Baru (Zona 1)',     'zona' => 'ZONA_1', 'tipe' => 'PASIEN_BARU'],
            ['kode' => 'LKT-02', 'nama' => 'Loket 2 Eskalasi BPJS (Zona 2)',   'zona' => 'ZONA_2', 'tipe' => 'ESKALASI_BPJS'],
            ['kode' => 'LKT-03', 'nama' => 'Loket 3 Prioritas Lansia/Difabel', 'zona' => 'ZONA_1', 'tipe' => 'PRIORITAS'],
            ['kode' => 'LKT-04', 'nama' => 'Loket 4 Umum & Asuransi (Zona 1)', 'zona' => 'ZONA_1', 'tipe' => 'UMUM'],
            ['kode' => 'LKT-05', 'nama' => 'Loket 5 Pasien Baru (Zona 2)',     'zona' => 'ZONA_2', 'tipe' => 'PASIEN_BARU'],
            ['kode' => 'LKT-06', 'nama' => 'Loket 6 Prioritas (Zona 2)',       'zona' => 'ZONA_2', 'tipe' => 'PRIORITAS'],
        ];

        $existing = $this->indexBy('loket_admisi', 'kode_loket');
        foreach ($items as $l) {
            if (! isset($existing[$l['kode']])) {
                $this->safeInsert('loket_admisi', [
                    'kode_loket'   => $l['kode'],
                    'nama_loket'   => $l['nama'],
                    'zona_layanan' => $l['zona'],
                    'tipe_loket'   => $l['tipe'],
                    'status_buka'  => true,
                ]);
            }
        }

        return $this->db->table('loket_admisi')->orderBy('id', 'ASC')->get()->getResultArray();
    }

    // =========================================================================
    // 2. 150 PASIEN REALISTIS (WILAYAH BANTUL / DIY)
    // =========================================================================
    private function seedPasien(int $count, DateTimeImmutable $now): array
    {
        $maleFirst = [
            'Agus', 'Bambang', 'Slamet', 'Hadi', 'Joko', 'Sugeng', 'Tri', 'Wahyu', 'Rizky', 'Fajar',
            'Bayu', 'Aditya', 'Dwi', 'Yusuf', 'Muhammad', 'Arif', 'Hendra', 'Sutrisno', 'Purnomo', 'Teguh',
            'Kurniawan', 'Prasetyo', 'Surya', 'Ilham', 'Reza',
        ];
        $femaleFirst = [
            'Siti', 'Sri', 'Endang', 'Rina', 'Dewi', 'Wulan', 'Ratna', 'Lestari', 'Nur', 'Ayu',
            'Fitri', 'Indah', 'Kartika', 'Putri', 'Nadia', 'Anisa', 'Rahmawati', 'Yuli', 'Tri', 'Murni',
            'Laila', 'Sekar', 'Puspita', 'Dian', 'Maya',
        ];
        $lastNames = [
            'Wijaya', 'Santoso', 'Pratama', 'Saputra', 'Setiawan', 'Hidayat', 'Nugroho', 'Kusuma',
            'Raharjo', 'Susanto', 'Wibowo', 'Utomo', 'Suryadi', 'Mahendra', 'Kurnia', 'Handayani',
            'Pramono', 'Suharto', 'Mulyani', 'Astuti', 'Pertiwi', 'Anggraini', 'Permadi', 'Gunawan',
            'Hartono', 'Subagyo', 'Hermawan', 'Sudarsono', 'Widodo', 'Cahyono',
        ];
        $alamatPool = [
            'Jl. Parangtritis Km 7, Sewon, Bantul, DIY',
            'Jl. Bantul Km 6, Pendowoharjo, Sewon, Bantul, DIY',
            'Jl. Imogiri Timur Km 9, Wonokromo, Pleret, Bantul, DIY',
            'Jl. Imogiri Barat Km 8, Sumberagung, Jetis, Bantul, DIY',
            'Jl. Wates Km 9, Argomulyo, Sedayu, Bantul, DIY',
            'Jl. Wonosari Km 7, Baturetno, Banguntapan, Bantul, DIY',
            'Jl. Ringroad Selatan, Tamantirto, Kasihan, Bantul, DIY',
            'Jl. Pemuda No. 14, Trirenggo, Bantul, DIY',
            'Jl. Jend. Sudirman No. 28, Palbapang, Bantul, DIY',
            'Jl. Samas Km 15, Sumbermulyo, Bambanglipuro, Bantul, DIY',
            'Jl. Srandakan Km 12, Wijirejo, Pandak, Bantul, DIY',
            'Jl. Piyungan-Prambanan, Srimulyo, Piyungan, Bantul, DIY',
        ];
        $kecCodes = ['01', '02', '03', '04', '05', '06', '07', '08', '11', '12', '15', '16'];

        $pool = [
            'total'      => 0,
            'bpjs_aktif' => [],
            'umum'       => [],
            'tunggakan'  => [],
            'darurat'    => [],
            'merged'     => [],
        ];

        for ($i = 1; $i <= $count; $i++) {
            $noRm = sprintf('RM-26%04d', $i);

            // Tentukan segmen pasien secara deterministik
            $isDarurat   = ($i >= 136 && $i <= 143); // 8 pasien darurat IGD / bayi tanpa NIK
            $isMerged    = ($i >= 144 && $i <= 150); // 7 pasien ganda sudah di-merge
            $isTunggakan = ($i >= 126 && $i <= 135); // 10 pasien BPJS non-aktif (akhiran 000)
            $isUmum      = ($i >= 96  && $i <= 125); // 30 pasien Umum/Asuransi

            $isFemale = ($i % 2 === 0);
            $jk       = $isDarurat && ($i % 3 === 0) ? 'U' : ($isFemale ? 'P' : 'L');

            $year     = 1952 + (($i * 7) % 68); // Usia 6 s.d. 74 tahun (termasuk lansia)
            $month    = (($i * 3) % 12) + 1;
            $day      = (($i * 5) % 28) + 1;
            $tglLahir = sprintf('%04d-%02d-%02d', $year, $month, $day);

            // Format NIK asli Dukcapil Bantul: 3402 + kodeKec + DD(+40 jika P)MMYY + 4 digit urut
            $nikDay = $isFemale ? ($day + 40) : $day;
            $nik    = sprintf('3402%s%02d%02d%02d%04d', $kecCodes[$i % count($kecCodes)], $nikDay, $month, $year % 100, $i);

            if ($isDarurat) {
                $nama     = ($i % 2 === 0) ? "Bayi Ny. {$femaleFirst[$i % count($femaleFirst)]} #{$i}" : "Tn. X Darurat IGD #{$i}";
                $nikVal   = null;
                $bpjsVal  = null;
                $tglVal   = ($i % 2 === 0) ? $now->modify('-' . ($i % 5) . ' days')->format('Y-m-d') : null;
                $ihsVal   = null;
                $statusP  = 'AKTIF';
                $mergedTo = null;
            } else {
                $first  = $isFemale ? $femaleFirst[$i % count($femaleFirst)] : $maleFirst[$i % count($maleFirst)];
                $last   = $lastNames[($i * 5) % count($lastNames)];
                $nama   = $isMerged ? "{$first} {$last} (Duplikat RM)" : "{$first} {$last}";
                $nikVal = $isMerged ? null : $nik;
                $tglVal = $tglLahir;

                if ($isTunggakan) {
                    // Akhiran '000' -> otomatis memicu status NON-AKTIF di VClaimService Mock
                    $bpjsVal = sprintf('0002456%03d000', $i);
                } elseif ($isUmum || $isMerged) {
                    $bpjsVal = null;
                } else {
                    $bpjsVal = sprintf('00024568%05d', $i);
                }

                $ihsVal   = (! $isMerged && $i <= 70) ? sprintf('P03402%06d', $i) : null;
                $statusP  = $isMerged ? 'MERGED' : 'AKTIF';
                $mergedTo = $isMerged ? ($pool['bpjs_aktif'][$i % count($pool['bpjs_aktif'])]['id'] ?? 1) : null;
            }

            $createdAt = $now->modify('-' . (30 + ($i % 180)) . ' days')->format('Y-m-d H:i:s');

            $id = $this->safeInsert('pasien', [
                'no_rm'          => $noRm,
                'nik'            => $nikVal,
                'no_bpjs'        => $bpjsVal,
                'ihs_patient_id' => $ihsVal,
                'nama_lengkap'   => $nama,
                'tgl_lahir'      => $tglVal,
                'jenis_kelamin'  => $jk,
                'no_hp'          => $isDarurat ? null : sprintf('0812%08d', 26000000 + $i),
                'alamat'         => $alamatPool[$i % count($alamatPool)],
                'status_pasien'  => $statusP,
                'merged_to_id'   => $mergedTo,
                'created_at'     => $createdAt,
            ]);

            $rec = [
                'id'            => $id,
                'no_rm'         => $noRm,
                'nama'          => $nama,
                'nik'           => $nikVal,
                'no_bpjs'       => $bpjsVal,
                'tgl_lahir'     => $tglVal,
                'jenis_kelamin' => $jk,
            ];
            $pool['total']++;

            if ($isDarurat) {
                $pool['darurat'][] = $rec;
            } elseif ($isMerged) {
                $pool['merged'][] = $rec;
            } elseif ($isTunggakan) {
                $pool['tunggakan'][] = $rec;
            } elseif ($isUmum) {
                $pool['umum'][] = $rec;
            } else {
                $pool['bpjs_aktif'][] = $rec;
            }
        }

        return $pool;
    }

    // =========================================================================
    // 3. JADWAL DOKTER (7 HARI PENUH) & KUOTA HARIAN (H-14 s.d. H+21)
    // =========================================================================
    private function seedJadwalDokter(array $poliMap, array $dokterMap): array
    {
        $doctorKeys = array_values($dokterMap);

        foreach ($doctorKeys as $idx => $doc) {
            $poliKode = $doc['_poli_kode'] ?? 'INT';
            if (! isset($poliMap[$poliKode])) {
                continue;
            }
            $poliId = (int) $poliMap[$poliKode]['id'];
            $docId  = (int) $doc['id'];

            // Sebagian dokter praktik Senin..Minggu penuh agar di hari apa pun selalu tersedia
            $days = ($idx % 2 === 0) ? [1, 2, 3, 4, 5, 6, 7] : [1, 3, 5, 6, 7];
            $sesi = ($idx % 3 === 0) ? 'SORE' : 'PAGI';

            // Jam praktik lebar (07:00-23:30) agar bisa diuji kapan saja tanpa terbentur cut-off
            $jamMulai   = ($sesi === 'PAGI') ? '07:00:00' : '13:00:00';
            $jamSelesai = ($sesi === 'PAGI') ? '22:00:00' : '23:30:00';

            foreach ($days as $hariKe) {
                $exists = $this->db->table('jadwal_dokter')
                    ->where('poliklinik_id', $poliId)
                    ->where('dokter_id', $docId)
                    ->where('hari_ke', $hariKe)
                    ->where('sesi', $sesi)
                    ->get()->getRowArray();

                if (! $exists) {
                    $this->safeInsert('jadwal_dokter', [
                        'poliklinik_id'         => $poliId,
                        'dokter_id'             => $docId,
                        'sesi'                  => $sesi,
                        'hari_ke'               => $hariKe,
                        'jam_mulai'             => $jamMulai,
                        'jam_selesai'           => $jamSelesai,
                        'kuota_default_jkn'     => 25,
                        'kuota_default_non_jkn' => 15,
                        'batas_tutup_menit'     => 60,
                        'status_aktif'          => true,
                    ]);
                }
            }
        }

        return $this->db->query(
            'SELECT j.*, p.kode_poli_rs, p.kode_poli_bpjs, p.nama_poli, d.nama_dokter
             FROM jadwal_dokter j
             JOIN poliklinik p ON p.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             WHERE j.status_aktif = TRUE
             ORDER BY j.id ASC'
        )->getResultArray();
    }

    private function seedKuotaHarian(array $jadwalList, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');

        // Ambil kuota yang sudah dibuat QaMasterScenarioSeeder agar tidak menimpa slot TC-01 (MAT) & TC-02 (ANA)
        $existingKeys = [];
        foreach ($this->db->table('kuota_harian')->get()->getResultArray() as $k) {
            $existingKeys[$k['jadwal_dokter_id'] . '_' . $k['tgl_periksa']] = true;
        }

        // Generate kuota dari H-14 sampai H+21
        for ($offset = -14; $offset <= 21; $offset++) {
            $dateObj = $now->modify(($offset >= 0 ? '+' : '') . "{$offset} days");
            $tgl     = $dateObj->format('Y-m-d');
            $hariKe  = (int) $dateObj->format('N');

            foreach ($jadwalList as $j) {
                if ((int) $j['hari_ke'] !== $hariKe) {
                    continue;
                }
                $key = $j['id'] . '_' . $tgl;
                if (isset($existingKeys[$key])) {
                    continue;
                }

                // Sisipkan contoh dokter CUTI di H+5 untuk uji status kuota
                $statusKuota = ($offset === 5 && $j['kode_poli_rs'] === 'PAR') ? 'CUTI' : 'BUKA';

                $this->safeInsert('kuota_harian', [
                    'jadwal_dokter_id'       => (int) $j['id'],
                    'tgl_periksa'            => $tgl,
                    'kuota_maks_jkn'         => 25,
                    'kuota_terpakai_jkn'     => 0,
                    'kuota_maks_non_jkn'     => 15,
                    'kuota_terpakai_non_jkn' => 0,
                    'nomor_urut_terakhir'    => 0,
                    'status_kuota'           => $statusKuota,
                ]);
                $existingKeys[$key] = true;
            }
        }

        // Kembalikan semua kuota BUKA + info poli/dokter (KECUALI slot QA kuota=1 MAT & slot cut-off ANA hari ini)
        return $this->db->query(
            "SELECT k.*, j.poliklinik_id, j.dokter_id, j.sesi, j.jam_mulai, j.jam_selesai,
                    p.kode_poli_rs, p.kode_poli_bpjs, p.nama_poli, d.nama_dokter
             FROM kuota_harian k
             JOIN jadwal_dokter j ON j.id = k.jadwal_dokter_id
             JOIN poliklinik p ON p.id = j.poliklinik_id
             JOIN dokter d ON d.id = j.dokter_id
             WHERE NOT (k.tgl_periksa = ? AND k.kuota_maks_jkn = 1)
               AND NOT (k.tgl_periksa = ? AND p.kode_poli_rs = 'ANA' AND k.kuota_maks_jkn = 5)
               AND k.status_kuota = 'BUKA'
             ORDER BY k.tgl_periksa ASC, k.id ASC",
            [$today, $today]
        )->getResultArray();
    }

    // =========================================================================
    // 4. RUJUKAN BPJS (75 RUJUKAN PUSKESMAS BANTUL)
    // =========================================================================
    private function seedRujukanBpjs(array $bpjsPasien, array $poliMap, DateTimeImmutable $now): array
    {
        $faskesList = [
            ['kode' => '12020101', 'nama' => 'Puskesmas Sewon I'],
            ['kode' => '12020201', 'nama' => 'Puskesmas Kasihan II'],
            ['kode' => '12020301', 'nama' => 'Puskesmas Bantul I'],
            ['kode' => '12020401', 'nama' => 'Puskesmas Jetis I'],
            ['kode' => '12020501', 'nama' => 'Puskesmas Banguntapan II'],
            ['kode' => '12020601', 'nama' => 'Puskesmas Pleret'],
            ['kode' => '12020701', 'nama' => 'Klinik Pratama Medika Bantul'],
        ];
        $icdList = [
            'INT' => ['I10', 'Essential (primary) hypertension'],
            'JAN' => ['I25.1', 'Atherosclerotic heart disease'],
            'PAR' => ['J45.9', 'Asthma, unspecified'],
            'MAT' => ['H25.9', 'Senile cataract, unspecified'],
            'THT' => ['J32.9', 'Chronic sinusitis, unspecified'],
            'SAR' => ['G43.9', 'Migraine, unspecified'],
            'GIG' => ['K04.0', 'Pulpitis'],
            'OBG' => ['Z34.9', 'Supervision of normal pregnancy'],
            'ANA' => ['J06.9', 'Acute upper respiratory infection'],
        ];
        $poliCodes = array_keys($icdList);

        $map   = ['total' => 0, 'by_pasien' => []];
        $limit = min(75, count($bpjsPasien));

        for ($i = 0; $i < $limit; $i++) {
            $p       = $bpjsPasien[$i];
            $faskes  = $faskesList[$i % count($faskesList)];
            $pKode   = $poliCodes[$i % count($poliCodes)];
            $icd     = $icdList[$pKode];
            $expired = ($i >= 68); // 7 rujukan kedaluwarsa untuk variasi data

            $tglRujuk = $expired
                ? $now->modify('-110 days')->format('Y-m-d')
                : $now->modify('-' . (($i % 25) + 1) . ' days')->format('Y-m-d');
            $tglHabis = $expired
                ? $now->modify('-20 days')->format('Y-m-d')
                : $now->modify('+' . (88 - ($i % 25)) . ' days')->format('Y-m-d');

            $noRujukan = sprintf('%s%sP%06d', $faskes['kode'], $now->format('my'), $i + 1001);

            $rujId = $this->safeInsert('rujukan_bpjs', [
                'pasien_id'             => (int) $p['id'],
                'no_rujukan'            => $noRujukan,
                'jenis_rujukan'         => 'FKTP',
                'kode_faskes_perujuk'   => $faskes['kode'],
                'nama_faskes_perujuk'   => $faskes['nama'],
                'kode_poli_tujuan_bpjs' => $pKode,
                'kode_diagnosa_icd10'   => $icd[0],
                'tgl_rujukan'           => $tglRujuk,
                'tgl_habis_berlaku'     => $tglHabis,
                'status_rujukan'        => $expired ? 'KEDALUWARSA' : 'AKTIF',
            ]);

            $map['total']++;
            if (! $expired) {
                $map['by_pasien'][(int) $p['id']] = [
                    'id'          => $rujId,
                    'no_rujukan'  => $noRujukan,
                    'nama_faskes' => $faskes['nama'],
                    'icd'         => $icd[0],
                    'icd_nama'    => $icd[1],
                    'poli'        => $pKode,
                ];
            }
        }

        return $map;
    }

    // =========================================================================
    // 5. ANTREAN LOKET HARI INI (25 TIKET: PRIORITAS, ESKALASI, BARU, UMUM)
    // =========================================================================
    private function seedAntreanLoketHariIni(array $loketList, int $admisiId, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        $specs = [
            // 10 tiket SELESAI (ditautkan ke registrasi pasien baru hari ini)
            ['jenis' => 'BARU',      'status' => 'SELESAI',   'prefix' => 'Z1B'],
            ['jenis' => 'BARU',      'status' => 'SELESAI',   'prefix' => 'Z1B'],
            ['jenis' => 'BARU',      'status' => 'SELESAI',   'prefix' => 'Z2B'],
            ['jenis' => 'ESKALASI',  'status' => 'SELESAI',   'prefix' => 'Z2E'],
            ['jenis' => 'ESKALASI',  'status' => 'SELESAI',   'prefix' => 'Z2E'],
            ['jenis' => 'PRIORITAS', 'status' => 'SELESAI',   'prefix' => 'Z1P'],
            ['jenis' => 'PRIORITAS', 'status' => 'SELESAI',   'prefix' => 'Z2P'],
            ['jenis' => 'UMUM',      'status' => 'SELESAI',   'prefix' => 'Z1U'],
            ['jenis' => 'UMUM',      'status' => 'SELESAI',   'prefix' => 'Z1U'],
            ['jenis' => 'BARU',      'status' => 'SELESAI',   'prefix' => 'Z2B'],
            // 2 tiket DIPANGGIL (langsung terlihat hidup di Display TV)
            ['jenis' => 'PRIORITAS', 'status' => 'DIPANGGIL', 'prefix' => 'Z1P'],
            ['jenis' => 'ESKALASI',  'status' => 'DIPANGGIL', 'prefix' => 'Z2E'],
            // 3 tiket LEWAT
            ['jenis' => 'BARU',      'status' => 'LEWAT',     'prefix' => 'Z1B'],
            ['jenis' => 'UMUM',      'status' => 'LEWAT',     'prefix' => 'Z1U'],
            ['jenis' => 'ESKALASI',  'status' => 'LEWAT',     'prefix' => 'Z2E'],
            // 10 tiket MENUNGGU (termasuk 3 PRIORITAS untuk uji Priority Queue di /admisi)
            ['jenis' => 'PRIORITAS', 'status' => 'MENUNGGU',  'prefix' => 'Z1P'],
            ['jenis' => 'PRIORITAS', 'status' => 'MENUNGGU',  'prefix' => 'Z2P'],
            ['jenis' => 'PRIORITAS', 'status' => 'MENUNGGU',  'prefix' => 'Z1P'],
            ['jenis' => 'ESKALASI',  'status' => 'MENUNGGU',  'prefix' => 'Z2E'],
            ['jenis' => 'ESKALASI',  'status' => 'MENUNGGU',  'prefix' => 'Z2E'],
            ['jenis' => 'BARU',      'status' => 'MENUNGGU',  'prefix' => 'Z1B'],
            ['jenis' => 'BARU',      'status' => 'MENUNGGU',  'prefix' => 'Z1B'],
            ['jenis' => 'BARU',      'status' => 'MENUNGGU',  'prefix' => 'Z2B'],
            ['jenis' => 'UMUM',      'status' => 'MENUNGGU',  'prefix' => 'Z1U'],
            ['jenis' => 'UMUM',      'status' => 'MENUNGGU',  'prefix' => 'Z1U'],
        ];

        $inserted = [];
        $seq      = 10;

        foreach ($specs as $idx => $s) {
            $seq++;
            $loket = $loketList[$idx % count($loketList)];
            $ambil = $now->modify('-' . (180 - ($idx * 5)) . ' minutes');
            $pgl   = in_array($s['status'], ['DIPANGGIL', 'SELESAI', 'LEWAT'], true) ? $ambil->modify('+4 minutes') : null;
            $sls   = ($s['status'] === 'SELESAI') ? $ambil->modify('+11 minutes') : null;

            $id = $this->safeInsert('antrean_loket', [
                'loket_id'            => (int) $loket['id'],
                'user_admisi_id'      => $pgl ? $admisiId : null,
                'tgl_antrean'         => $today,
                'nomor_antrean_loket' => sprintf('%s-%03d', $s['prefix'], $seq),
                'jenis_antrean'       => $s['jenis'],
                'waktu_ambil'         => $ambil->format('Y-m-d H:i:s'),
                'waktu_panggil'       => $pgl?->format('Y-m-d H:i:s'),
                'waktu_selesai'       => $sls?->format('Y-m-d H:i:s'),
                'jumlah_panggil'      => $pgl ? (($s['status'] === 'LEWAT') ? 3 : 1) : 0,
                'status_panggil'      => $s['status'],
            ]);

            $inserted[] = [
                'id'            => $id,
                'status'        => $s['status'],
                'waktu_ambil'   => $ambil,
                'waktu_panggil' => $pgl,
            ];
        }

        return $inserted;
    }

    // =========================================================================
    // 6. 160+ RIWAYAT KUNJUNGAN, SEP ICD-10, TASK ID 1-7/99, BRIDGING & AUDIT
    // =========================================================================
    private function seedRegistrasiDanRiwayat(
        array $pasienPool,
        array $kuotaList,
        array $penjamin,
        array $rujukanMap,
        array $tiketHariIni,
        int $adminId,
        int $admisiId,
        DateTimeImmutable $now
    ): array {
        $today  = $now->format('Y-m-d');
        $bpjsId = (int) ($penjamin['BPJS']['id'] ?? 1);
        $umumId = (int) ($penjamin['UMUM']['id'] ?? 2);
        $asurId = (int) ($penjamin['ASURANSI']['id'] ?? $umumId);

        // Kelompokkan slot kuota berdasarkan waktu (Lampau, Hari Ini, Mendatang)
        $pastSlots   = [];
        $todaySlots  = [];
        $futureSlots = [];
        foreach ($kuotaList as $k) {
            if ($k['tgl_periksa'] < $today) {
                $pastSlots[] = $k;
            } elseif ($k['tgl_periksa'] === $today) {
                $todaySlots[] = $k;
            } else {
                $futureSlots[] = $k;
            }
        }

        // Catat kombinasi (pasien_id, kuota_harian_id) yang sudah ada agar tidak melanggar Partial Unique Index
        $usedPair = [];
        foreach ($this->db->query("SELECT pasien_id, kuota_harian_id FROM registrasi_antrean WHERE status_antrean != 'BATAL'")->getResultArray() as $ex) {
            $usedPair[$ex['pasien_id'] . '_' . $ex['kuota_harian_id']] = true;
        }

        // Ambil tiket loket SELESAI yang belum tertaut registrasi
        $freeTikets = array_values(array_filter($tiketHariIni, static fn ($t) => $t['status'] === 'SELESAI'));
        $tiketIdx   = 0;

        $allActivePatients = array_merge($pasienPool['bpjs_aktif'], $pasienPool['umum']);
        $kanals            = ['EPASIEN', 'MJKN', 'APM', 'LOKET'];
        $icdFallback       = [
            'INT' => ['I10', 'Essential (primary) hypertension'],
            'MAT' => ['H25.9', 'Senile cataract, unspecified'],
            'ANA' => ['J06.9', 'Acute upper respiratory infection'],
            'THT' => ['J32.9', 'Chronic sinusitis, unspecified'],
            'SAR' => ['G43.9', 'Migraine, unspecified'],
            'GIG' => ['K04.0', 'Pulpitis'],
            'OBG' => ['Z34.9', 'Supervision of normal pregnancy'],
            'JAN' => ['I25.1', 'Atherosclerotic heart disease'],
            'PAR' => ['J45.9', 'Asthma, unspecified'],
        ];

        $stats          = ['registrasi' => 0, 'sep' => 0, 'tasks' => 0, 'bridging' => 0, 'audit' => 0];
        $seqReg         = 1;
        $seqSep         = 500001;
        $slotCounter    = [];
        $createdRegs    = [];

        $createEpisode = function (array $pasien, array $slot, string $status, string $kanal, ?array $tiket = null) use (
            &$stats, &$seqReg, &$seqSep, &$usedPair, &$slotCounter, &$createdRegs,
            $bpjsId, $umumId, $asurId, $rujukanMap, $icdFallback, $admisiId, $now
        ) {
            $pairKey = $pasien['id'] . '_' . $slot['id'];
            if ($status !== 'BATAL' && isset($usedPair[$pairKey])) {
                return;
            }

            $isBpjs     = ! empty($pasien['no_bpjs']);
            $penjaminId = $isBpjs ? $bpjsId : (($seqReg % 4 === 0) ? $asurId : $umumId);
            $tgl        = $slot['tgl_periksa'];
            $tglCompact = str_replace('-', '', $tgl);
            $tglSlash   = str_replace('-', '/', $tgl);

            $slotCounter[$slot['id']] = ($slotCounter[$slot['id']] ?? 10) + 1;
            $urut   = $slotCounter[$slot['id']];
            $noPoli = sprintf('%s-%03d', $slot['kode_poli_rs'], $urut);

            $noRawat      = sprintf('%s/R%04d', $tglSlash, $seqReg);
            $kodeBooking  = sprintf('BK-%s-V%04d', $tglCompact, $seqReg);
            $estDt        = (new DateTimeImmutable("{$tgl} 08:00:00", $this->tz))->modify('+' . ($urut * 8) . ' minutes');
            $createdAt    = ($tgl < $now->format('Y-m-d'))
                ? $estDt->modify('-2 days')->format('Y-m-d H:i:s')
                : $now->modify('-' . (5 + ($seqReg % 120)) . ' minutes')->format('Y-m-d H:i:s');
            $waktuCheckin = in_array($status, ['CHECKED_IN', 'DIPANGGIL', 'SELESAI'], true)
                ? $estDt->modify('-15 minutes')->format('Y-m-d H:i:s')
                : null;

            $regId = $this->safeInsert('registrasi_antrean', [
                'no_rawat'           => $noRawat,
                'kode_booking'       => $kodeBooking,
                'pasien_id'          => (int) $pasien['id'],
                'kuota_harian_id'    => (int) $slot['id'],
                'penjamin_id'        => $penjaminId,
                'antrean_loket_id'   => $tiket ? (int) $tiket['id'] : null,
                'user_petugas_id'    => ($kanal === 'LOKET') ? $admisiId : null,
                'kanal_daftar'       => $kanal,
                'jenis_kunjungan'    => ($seqReg % 3 === 0) ? 3 : 1,
                'nomor_antrean_poli' => $noPoli,
                'estimasi_dilayani'  => $estDt->format('Y-m-d H:i:s'),
                'waktu_checkin'      => $waktuCheckin,
                'status_antrean'     => $status,
                'alasan_batal'       => ($status === 'BATAL') ? 'Pasien menjadwalkan ulang kunjungan via E-Pasien' : null,
                'ihs_encounter_id'   => ($status === 'SELESAI' || $status === 'DIPANGGIL') ? sprintf('ENC-RSUD-%06d', $seqReg) : null,
                'created_at'         => $createdAt,
            ]);

            if ($status !== 'BATAL') {
                $usedPair[$pairKey] = true;
            }
            $createdRegs[] = ['id' => $regId, 'kode_booking' => $kodeBooking];
            $stats['registrasi']++;
            $seqReg++;

            // A. Terbitkan SEP BPJS (dengan Diagnosa ICD-10 realistis & format envelope VClaim resmi)
            $ruj = $rujukanMap['by_pasien'][(int) $pasien['id']] ?? null;
            $icd = $ruj ? [$ruj['icd'], $ruj['icd_nama']] : ($icdFallback[$slot['kode_poli_rs']] ?? ['Z00.0', 'General medical examination']);

            if ($isBpjs && in_array($status, ['CHECKED_IN', 'DIPANGGIL', 'SELESAI'], true)) {
                $noSep      = sprintf('0123R001%sV%06d', $now->format('my'), $seqSep++);
                $kelasHak   = (string) ((($regId % 3) + 1));
                $tglTerbit  = $waktuCheckin ?? $createdAt;
                $payloadSep = [
                    'metaData' => ['code' => '200', 'message' => 'Sukses'],
                    'response' => [
                        'sep' => [
                            'noSep'           => $noSep,
                            'tglSep'          => $tgl,
                            'jnsPelayanan'    => 'Rawat Jalan',
                            'kelasRawat'      => "Kelas {$kelasHak}",
                            'diagnosa'        => "{$icd[0]} - {$icd[1]}",
                            'poli'            => $slot['nama_poli'],
                            'poliEksekutif'   => '0',
                            'nmFaskesPerujuk' => $ruj['nama_faskes'] ?? 'Puskesmas Bantul I',
                            'peserta'         => [
                                'noKartu'    => $pasien['no_bpjs'],
                                'nama'       => $pasien['nama'],
                                'noMr'       => $pasien['no_rm'],
                                'tglLahir'   => $pasien['tgl_lahir'] ?? '-',
                                'kelamin'    => $pasien['jenis_kelamin'] ?? '-',
                                'jnsPeserta' => 'PBI (APBN)',
                                'hakKelas'   => "Kelas {$kelasHak}",
                            ],
                            'dpjp'    => $slot['nama_dokter'],
                            'catatan' => 'Terbit otomatis via SIMRS Titik 1',
                        ],
                    ],
                ];

                $this->safeInsert('sep_bpjs', [
                    'registrasi_id'        => $regId,
                    'rujukan_id'           => $ruj['id'] ?? null,
                    'no_sep'               => $noSep,
                    'kode_diagnosa_awal'   => $icd[0],
                    'kelas_hak'            => $kelasHak,
                    'status_biometrik'     => 'VALID',
                    'payload_response_raw' => json_encode($payloadSep, JSON_UNESCAPED_UNICODE),
                    'status_sep'           => 'AKTIF',
                    'tgl_terbit'           => $tglTerbit,
                ]);
                $stats['sep']++;
            }

            // B. Catat Timeline Antrol Task ID (1-2-3-4-5-6-7 atau 3-4-5-6-7 atau 99)
            $baseMs = $estDt->getTimestamp() * 1000;
            $tasks  = [];
            if ($status === 'BATAL') {
                $tasks = [99 => $baseMs];
            } elseif ($status === 'CHECKED_IN') {
                $tasks = $tiket
                    ? [1 => $baseMs - 900000, 2 => $baseMs - 600000, 3 => $baseMs - 300000]
                    : [3 => $baseMs - 300000];
            } elseif ($status === 'DIPANGGIL') {
                $tasks = $tiket
                    ? [1 => $baseMs - 1200000, 2 => $baseMs - 900000, 3 => $baseMs - 600000, 4 => $baseMs]
                    : [3 => $baseMs - 600000, 4 => $baseMs];
            } elseif ($status === 'SELESAI') {
                $tasks = $tiket
                    ? [1 => $baseMs - 1500000, 2 => $baseMs - 1200000, 3 => $baseMs - 900000, 4 => $baseMs - 300000, 5 => $baseMs + 600000, 6 => $baseMs + 900000, 7 => $baseMs + 1500000]
                    : [3 => $baseMs - 900000, 4 => $baseMs - 300000, 5 => $baseMs + 600000, 6 => $baseMs + 900000, 7 => $baseMs + 1500000];
            }

            foreach ($tasks as $tid => $ms) {
                $this->safeInsert('antrol_task_logs', [
                    'registrasi_id' => $regId,
                    'task_id'       => $tid,
                    'waktu_ms'      => $ms,
                    'status_kirim'  => 'SUCCESS',
                    'retry_count'   => 0,
                    'pesan_bpjs'    => 'Ok (Mock Antrol BPJS)',
                    'created_at'    => $createdAt,
                ]);
                $stats['tasks']++;
            }

            // C. Jika PENDING_BRIDGING -> buat baris di bridging_logs untuk Dashboard Monitoring & Retry
            if ($status === 'PENDING_BRIDGING') {
                $this->safeInsert('bridging_logs', [
                    'registrasi_id'   => $regId,
                    'layanan'         => 'VCLAIM',
                    'endpoint'        => '/SEP/2.0/insert',
                    'http_status'     => 0,
                    'durasi_ms'       => 10240,
                    'request_masked'  => json_encode([
                        'kode_booking'     => $kodeBooking,
                        'no_rujukan'       => $ruj['no_rujukan'] ?? '01230001-AKTIF-001',
                        'status_biometrik' => 'VALID',
                        'no_bpjs'          => $this->maskId((string) ($pasien['no_bpjs'] ?? '')),
                    ], JSON_UNESCAPED_UNICODE),
                    'response_masked' => json_encode([
                        '_retry_meta' => [
                            'attempts'      => 1,
                            'next_retry_at' => $now->modify('+2 minutes')->format('Y-m-d H:i:s'),
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                    'pesan_error'     => 'Connection timed out after 10000 ms (BPJS VClaim Gateway)',
                    'status_retry'    => 'PENDING',
                    'created_at'      => $createdAt,
                ]);
                $stats['bridging']++;
            }
        };

        // --- 1) 85 RIWAYAT KUNJUNGAN MASA LALU (H-14 s.d. H-1: SELESAI & BATAL untuk Laporan & Grafik) ---
        if (! empty($pastSlots)) {
            for ($i = 0; $i < 85; $i++) {
                $pasien = $allActivePatients[$i % count($allActivePatients)];
                $slot   = $pastSlots[($i * 3) % count($pastSlots)];
                $status = ($i % 9 === 0) ? 'BATAL' : 'SELESAI';
                $kanal  = $kanals[$i % count($kanals)];
                $createEpisode($pasien, $slot, $status, $kanal, null);
            }
        }

        // --- 2) 45 KUNJUNGAN HARI INI (H-0: SELESAI, DIPANGGIL, CHECKED_IN, BOOKED, PENDING_BRIDGING, BATAL) ---
        if (! empty($todaySlots)) {
            $todayStatuses = [
                'SELESAI', 'SELESAI', 'SELESAI', 'DIPANGGIL', 'CHECKED_IN',
                'CHECKED_IN', 'BOOKED', 'BOOKED', 'PENDING_BRIDGING', 'BATAL',
            ];
            for ($i = 0; $i < 45; $i++) {
                $pasien = $allActivePatients[($i + 15) % count($allActivePatients)];
                $slot   = $todaySlots[$i % count($todaySlots)];
                $status = $todayStatuses[$i % count($todayStatuses)];
                $kanal  = $kanals[$i % count($kanals)];
                $tiket  = ($kanal === 'LOKET' && $tiketIdx < count($freeTikets) && $status !== 'BATAL')
                    ? $freeTikets[$tiketIdx++]
                    : null;
                $createEpisode($pasien, $slot, $status, $kanal, $tiket);
            }
        }

        // --- 3) 30 BOOKING MENDATANG (H+1 s.d. H+20: EPASIEN & MJKN) ---
        if (! empty($futureSlots)) {
            for ($i = 0; $i < 30; $i++) {
                $pasien = $pasienPool['bpjs_aktif'][$i % count($pasienPool['bpjs_aktif'])];
                $slot   = $futureSlots[($i * 2) % count($futureSlots)];
                $kanal  = ($i % 2 === 0) ? 'MJKN' : 'EPASIEN';
                $createEpisode($pasien, $slot, 'BOOKED', $kanal, null);
            }

            // Tambahkan 1 booking aktif mendatang milik Budi Santoso (RM-0001) agar switcher multi-tiket di /dashboard langsung tampil
            $budi = $this->db->table('pasien')->where('no_rm', 'RM-0001')->get()->getRowArray();
            if ($budi) {
                $slotH3 = $futureSlots[min(3, count($futureSlots) - 1)];
                $createEpisode(
                    [
                        'id'            => (int) $budi['id'],
                        'no_rm'         => $budi['no_rm'],
                        'nama'          => $budi['nama_lengkap'],
                        'no_bpjs'       => $budi['no_bpjs'],
                        'tgl_lahir'     => $budi['tgl_lahir'],
                        'jenis_kelamin' => $budi['jenis_kelamin'],
                    ],
                    $slotH3,
                    'BOOKED',
                    'EPASIEN',
                    null
                );
            }
        }

        // --- 4) Tambahan Bridging Logs (RESOLVED & EXHAUSTED) + Audit Logs (Ter-Masking UU PDP) ---
        $regCount = count($createdRegs);
        for ($b = 1; $b <= 15; $b++) {
            $st         = ($b <= 12) ? 'RESOLVED' : 'EXHAUSTED';
            $linkedReg  = $regCount > 0 ? $createdRegs[($b - 1) % $regCount] : null;
            $kodeBook   = $linkedReg['kode_booking'] ?? sprintf('BK-%s-V%04d', $now->format('Ymd'), $b);
            $layanan    = ($b % 3 === 0) ? 'ANTROL' : (($b % 4 === 0) ? 'SATUSEHAT' : 'VCLAIM');
            $endpoint   = ($layanan === 'ANTROL') ? '/antrean/updatewaktu' : (($layanan === 'SATUSEHAT') ? '/fhir-r4/v1/Encounter' : '/SEP/2.0/insert');

            $this->safeInsert('bridging_logs', [
                'registrasi_id'   => $linkedReg['id'] ?? null,
                'layanan'         => $layanan,
                'endpoint'        => $endpoint,
                'http_status'     => ($st === 'RESOLVED') ? 200 : 504,
                'durasi_ms'       => 320 + ($b * 45),
                'request_masked'  => json_encode([
                    'kode_booking' => $kodeBook,
                    'nik'          => '3402********' . sprintf('%04d', $b),
                ], JSON_UNESCAPED_UNICODE),
                'response_masked' => json_encode([
                    '_retry_meta' => ['attempts' => ($st === 'RESOLVED' ? 2 : 5)],
                ], JSON_UNESCAPED_UNICODE),
                'pesan_error'     => ($st === 'RESOLVED')
                    ? 'Pulih otomatis oleh Auto-Retry Worker'
                    : 'Gateway timeout melampaui batas maksimal 5x percobaan',
                'status_retry'    => $st,
                'created_at'      => $now->modify("-{$b} hours")->format('Y-m-d H:i:s'),
            ]);
            $stats['bridging']++;
        }

        // 30+40 audit logs: gunakan 40 baris sesuai tabel ringkasan
        $auditAksi = ['LOGIN', 'INSERT', 'UPDATE', 'CANCEL', 'MERGE', 'CREATE'];
        for ($a = 1; $a <= 40; $a++) {
            $aksi = $auditAksi[$a % count($auditAksi)];
            $this->safeInsert('audit_logs', [
                'user_id'    => ($a % 2 === 0) ? $adminId : $admisiId,
                'aksi'       => $aksi,
                'nama_tabel' => ($aksi === 'MERGE') ? 'pasien' : (($aksi === 'LOGIN') ? 'users' : 'registrasi_antrean'),
                'record_id'  => $a,
                'data_lama'  => $aksi === 'LOGIN' || $aksi === 'INSERT' || $aksi === 'CREATE'
                    ? null
                    : json_encode(['status' => 'BOOKED', 'nik' => '3402********' . sprintf('%04d', $a)], JSON_UNESCAPED_UNICODE),
                'data_baru'  => json_encode([
                    'status'  => match ($aksi) {
                        'LOGIN'  => 'SUCCESS',
                        'CANCEL' => 'BATAL',
                        'MERGE'  => 'MERGED',
                        default  => 'CHECKED_IN',
                    },
                    'no_bpjs' => '0002*****' . sprintf('%04d', $a),
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => '192.168.10.' . (10 + $a),
                'created_at' => $now->modify('-' . ($a * 15) . ' minutes')->format('Y-m-d H:i:s'),
            ]);
            $stats['audit']++;
        }

        return $stats;
    }

    // =========================================================================
    // 7. REKONSILIASI KUOTA HARIAN & HELPER AMAN SKEMA POSTGRESQL
    // =========================================================================
    private function reconcileKuotaHarian(): void
    {
        $this->db->query(
            "UPDATE kuota_harian k
             SET kuota_terpakai_jkn     = COALESCE(agg.jkn_cnt, 0),
                 kuota_terpakai_non_jkn = COALESCE(agg.non_jkn_cnt, 0),
                 nomor_urut_terakhir    = GREATEST(k.nomor_urut_terakhir, COALESCE(agg.total_cnt, 0)),
                 status_kuota           = CASE
                     WHEN k.status_kuota IN ('TUTUP', 'CUTI') THEN k.status_kuota
                     WHEN COALESCE(agg.jkn_cnt, 0) >= k.kuota_maks_jkn
                      AND COALESCE(agg.non_jkn_cnt, 0) >= k.kuota_maks_non_jkn THEN 'PENUH'
                     ELSE 'BUKA'
                 END
             FROM (
                 SELECT k2.id AS kuota_harian_id,
                        COUNT(r.id) FILTER (WHERE r.status_antrean != 'BATAL' AND pj.tipe_penjamin = 'BPJS') AS jkn_cnt,
                        COUNT(r.id) FILTER (WHERE r.status_antrean != 'BATAL' AND pj.tipe_penjamin != 'BPJS') AS non_jkn_cnt,
                        COUNT(r.id) FILTER (WHERE r.status_antrean != 'BATAL') AS total_cnt
                 FROM kuota_harian k2
                 LEFT JOIN registrasi_antrean r ON r.kuota_harian_id = k2.id
                 LEFT JOIN penjamin pj ON pj.id = r.penjamin_id
                 GROUP BY k2.id
             ) agg
             WHERE k.id = agg.kuota_harian_id"
        );
    }

    /**
     * Insert aman: menyaring key agar 100% sesuai kolom PostgreSQL yang benar-benar ada
     * & mengisi default aman jika ada kolom NOT NULL tanpa default di tabel target.
     */
    private function safeInsert(string $table, array $data): int
    {
        $meta     = $this->getTableMeta($table);
        $filtered = [];

        foreach ($meta as $col => $info) {
            if ($col === 'id') {
                continue;
            }
            if (array_key_exists($col, $data)) {
                $filtered[$col] = $data[$col];
            } elseif ($info['is_nullable'] === 'NO' && $info['column_default'] === null) {
                $filtered[$col] = $this->defaultValueForType($info['data_type']);
            }
        }

        $this->db->table($table)->insert($filtered);

        return (int) $this->db->insertID();
    }

    private function getTableMeta(string $table): array
    {
        if (isset($this->schemaCache[$table])) {
            return $this->schemaCache[$table];
        }

        $rows = $this->db->query(
            "SELECT column_name, data_type, is_nullable, column_default
             FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = ?",
            [$table]
        )->getResultArray();

        $meta = [];
        foreach ($rows as $r) {
            $meta[$r['column_name']] = $r;
        }

        return $this->schemaCache[$table] = $meta;
    }

    private function defaultValueForType(string $pgType)
    {
        return match (true) {
            str_contains($pgType, 'int'), str_contains($pgType, 'numeric') => 0,
            str_contains($pgType, 'bool')        => false,
            str_contains($pgType, 'json')        => '{}',
            str_contains($pgType, 'timestamp')   => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d H:i:s'),
            $pgType === 'date'                   => (new DateTimeImmutable('now', $this->tz))->format('Y-m-d'),
            $pgType === 'time without time zone' => '08:00:00',
            default                              => '-',
        };
    }

    private function indexBy(string $table, string $column): array
    {
        $out = [];
        foreach ($this->db->table($table)->get()->getResultArray() as $row) {
            if (isset($row[$column])) {
                $out[$row[$column]] = $row;
            }
        }

        return $out;
    }

    private function maskId(string $val): string
    {
        $len = strlen($val);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($val, 0, 4) . str_repeat('*', $len - 8) . substr($val, -4);
    }
}
