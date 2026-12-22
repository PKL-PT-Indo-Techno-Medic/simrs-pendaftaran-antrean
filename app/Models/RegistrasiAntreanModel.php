<?php

namespace App\Models;

use CodeIgniter\Model;
use RuntimeException;

class RegistrasiAntreanModel extends Model
{
    protected $table         = 'registrasi_antrean';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'no_rawat',
        'kode_booking',
        'pasien_id',
        'kuota_harian_id',
        'penjamin_id',
        'antrean_loket_id',
        'user_petugas_id',
        'kanal_daftar',
        'jenis_kunjungan',
        'nomor_antrean_poli',
        'estimasi_dilayani',
        'waktu_checkin',
        'status_antrean',
        'alasan_batal',
        'ihs_encounter_id',
        'created_at',
    ];

    public function delete($id = null, bool $purge = false)
    {
        throw new RuntimeException('Pelanggaran Kepatuhan SIMRS: Data registrasi_antrean dilarang dihapus permanen. Gunakan status BATAL.');
    }
}
