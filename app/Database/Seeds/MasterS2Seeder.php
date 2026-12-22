<?php

namespace App\Database\Seeds;

use App\Services\KuotaGeneratorService;
use CodeIgniter\Database\Seeder;

/**
 * Seeder awal Langkah 2 (S2):
 * - Contoh data pasien (termasuk kasus pasien darurat/bayi tanpa NIK)
 * - Template jadwal dokter (Senin–Jumat sesi Pagi/Sore)
 * - Generate kuota harian H..H+30 secara idempoten
 */
class MasterS2Seeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        // 1. Pasien contoh (normal + darurat/bayi tanpa NIK)
        $pasiens = [
            [
                'no_rm'          => 'RM-202612-0001',
                'nik'            => '3402011504900001',
                'no_bpjs'        => '0001234567891',
                'ihs_patient_id' => 'P10000000001',
                'nama_lengkap'   => 'Siti Aminah',
                'tgl_lahir'      => '1990-04-15',
                'jenis_kelamin'  => 'P',
                'no_hp'          => '081234560001',
                'alamat'         => 'Jl. Bantul KM 7, Bantul',
                'status_pasien'  => 'AKTIF',
            ],
            [
                'no_rm'          => 'RM-202612-0002',
                'nik'            => '3404022008850002',
                'no_bpjs'        => '0001234567892',
                'ihs_patient_id' => 'P10000000002',
                'nama_lengkap'   => 'Ahmad Fauzi',
                'tgl_lahir'      => '1985-08-20',
                'jenis_kelamin'  => 'L',
                'no_hp'          => '081234560002',
                'alamat'         => 'Jl. Kaliurang KM 9, Sleman',
                'status_pasien'  => 'AKTIF',
            ],
            [
                'no_rm'          => 'RM-202612-0003',
                'nik'            => null,
                'no_bpjs'        => null,
                'ihs_patient_id' => null,
                'nama_lengkap'   => 'By. Ny. Siti Aminah',
                'tgl_lahir'      => date('Y-m-d'),
                'jenis_kelamin'  => 'U',
                'no_hp'          => '081234560001',
                'alamat'         => 'Pasien bayi baru lahir (NIK menyusul)',
                'status_pasien'  => 'AKTIF',
            ],
        ];

        foreach ($pasiens as $p) {
            if (! $this->db->table('pasien')->where('no_rm', $p['no_rm'])->get()->getRow()) {
                $this->db->table('pasien')->insert(array_merge($p, [
                    'created_at' => $now,
                ]));
            }
        }

        // 2. Jadwal Dokter template
        $drMata   = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-MAT-01')->get()->getRow();
        $drInt    = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-INT-01')->get()->getRow();
        $drJant   = $this->db->table('dokter')->where('kode_dokter_rs', 'DR-JAN-01')->get()->getRow();
        $poliMata = $this->db->table('poliklinik')->where('kode_poli_rs', 'MAT')->get()->getRow();
        $poliInt  = $this->db->table('poliklinik')->where('kode_poli_rs', 'INT')->get()->getRow();
        $poliJant = $this->db->table('poliklinik')->where('kode_poli_rs', 'JAN')->get()->getRow();

        $jadwals = [];
        if ($drMata && $poliMata) {
            foreach ([1, 3, 5] as $hari) {
                $jadwals[] = [
                    'dokter_id'             => (int) $drMata->id,
                    'poliklinik_id'         => (int) $poliMata->id,
                    'hari_ke'               => $hari,
                    'sesi'                  => 'PAGI',
                    'jam_mulai'             => '08:00:00',
                    'jam_selesai'           => '12:00:00',
                    'kuota_default_jkn'     => 25,
                    'kuota_default_non_jkn' => 10,
                    'batas_tutup_menit'     => 60,
                ];
            }
        }
        if ($drInt && $poliInt) {
            foreach ([1, 2, 4] as $hari) {
                $jadwals[] = [
                    'dokter_id'             => (int) $drInt->id,
                    'poliklinik_id'         => (int) $poliInt->id,
                    'hari_ke'               => $hari,
                    'sesi'                  => 'PAGI',
                    'jam_mulai'             => '08:00:00',
                    'jam_selesai'           => '13:00:00',
                    'kuota_default_jkn'     => 30,
                    'kuota_default_non_jkn' => 15,
                    'batas_tutup_menit'     => 60,
                ];
            }
        }
        if ($drJant && $poliJant) {
            foreach ([2, 4] as $hari) {
                $jadwals[] = [
                    'dokter_id'             => (int) $drJant->id,
                    'poliklinik_id'         => (int) $poliJant->id,
                    'hari_ke'               => $hari,
                    'sesi'                  => 'SORE',
                    'jam_mulai'             => '15:00:00',
                    'jam_selesai'           => '18:00:00',
                    'kuota_default_jkn'     => 20,
                    'kuota_default_non_jkn' => 10,
                    'batas_tutup_menit'     => 60,
                ];
            }
        }

        foreach ($jadwals as $j) {
            $exists = $this->db->table('jadwal_dokter')
                ->where('dokter_id', $j['dokter_id'])
                ->where('hari_ke', $j['hari_ke'])
                ->where('sesi', $j['sesi'])
                ->get()
                ->getRow();

            if (! $exists) {
                $this->db->table('jadwal_dokter')->insert(array_merge($j, [
                    'status_aktif' => true,
                ]));
            }
        }

        // 3. Auto-generate kuota_harian H..H+30
        (new KuotaGeneratorService())->generateRange(date('Y-m-d'), date('Y-m-d', strtotime('+30 days')));
    }
}
