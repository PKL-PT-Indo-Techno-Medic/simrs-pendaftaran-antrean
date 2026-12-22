<?php

namespace App\Commands;

use App\Services\RegistrationService;
use CodeIgniter\CLI\BaseCommand;

class BookSingleWorkerCommand extends BaseCommand
{
    protected $group       = 'SIMRS Testing';
    protected $name        = 'test:book-one';
    protected $description = 'Worker tunggal untuk simulasi konkurensi paralel TC-01.';
    protected $usage       = 'test:book-one <pasien_id> <jadwal_id> <tgl_periksa>';

    public function run(array $params)
    {
        $pasienId = (int) ($params[0] ?? 0);
        $jadwalId = (int) ($params[1] ?? 0);
        $tgl      = (string) ($params[2] ?? date('Y-m-d'));

        $service = new RegistrationService();
        $result  = $service->createBooking(
            [
                'pasien_id'        => $pasienId,
                'jadwal_dokter_id' => $jadwalId,
                'penjamin_id'      => 1, // BPJS
                'tgl_periksa'      => $tgl,
                'kanal_daftar'     => 'EPASIEN',
                'jenis_kunjungan'  => 1,
            ],
            ['id' => 1, 'username' => 'load_tester', 'kode_role' => 'ADMIN'],
            '127.0.0.1'
        );

        echo json_encode([
            'pasien_id'    => $pasienId,
            'http_status'  => $result['http_status'],
            'kode_booking' => $result['data']['kode_booking'] ?? null,
            'message'      => $result['message'] ?? '',
        ]) . "\n";
    }
}
