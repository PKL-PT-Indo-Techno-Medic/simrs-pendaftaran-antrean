<?php

namespace App\Controllers;

use App\Models\ReportReadModel;
use App\Models\SystemConfigModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Pilar Opsional (Bagian 3.3A): Template Cetak Thermal 58/80mm & SEP A5/A4.
 */
class PrintController extends BaseController
{
    public function thermal(string $kodeBooking): string
    {
        $width = (int) ($this->request->getGet('width') ?? 80);
        if (! in_array($width, [58, 80], true)) {
            $width = 80;
        }

        $cfg  = new SystemConfigModel();
        $data = (new ReportReadModel())->getThermalSlipData($kodeBooking);

        $isPreview = $data === null;
        if ($isPreview) {
            $data = [
                'kode_booking'   => strtoupper($kodeBooking),
                'no_rawat'       => date('Y/m/d') . '/000001',
                'nomor_antrean'  => 1,
                'tgl_periksa'    => date('Y-m-d'),
                'no_rm'          => 'RM-202612-0001',
                'nama_lengkap'   => 'Contoh Pasien (Preview)',
                'nama_poli'      => 'Poliklinik Mata',
                'zona_layanan'   => 1,
                'nama_dokter'    => 'dr. Ratna Kusuma, Sp.M',
                'nama_penjamin'  => 'BPJS Kesehatan (JKN)',
                'sesi'           => 'PAGI',
                'jam_mulai'      => '08:00:00',
                'status_antrean' => 'BOOKED',
            ];
        }

        return view('cetak/thermal_antrean', [
            'widthMm'   => $width,
            'isPreview' => $isPreview,
            'rsNama'    => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'rsAlamat'  => $cfg->getValue('rs_alamat', ''),
            'rsTelepon' => $cfg->getValue('rs_telepon', ''),
            'slip'      => $data,
        ]);
    }

    /**
     * Payload ESC/POS siap kirim ke bridge thermal printer (58/80mm).
     */
    public function thermalEscPos(string $kodeBooking): ResponseInterface
    {
        $cfg  = new SystemConfigModel();
        $data = (new ReportReadModel())->getThermalSlipData($kodeBooking);
        if (! $data) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'ERROR',
                'message' => 'Data reservasi tidak ditemukan untuk dicetak ESC/POS.',
            ]);
        }

        $escInit   = "\x1B\x40";
        $alignCtr  = "\x1B\x61\x01";
        $alignLeft = "\x1B\x61\x00";
        $boldOn    = "\x1B\x45\x01";
        $boldOff   = "\x1B\x45\x00";
        $cut       = "\x1D\x56\x41\x10";

        $text = $escInit
            . $alignCtr . $boldOn . $cfg->getValue('rs_nama', 'SIMRS-REG') . "\n" . $boldOff
            . $cfg->getValue('rs_alamat', '') . "\n"
            . "--------------------------------\n"
            . $boldOn . "NO. ANTREAN: " . $data['nomor_antrean'] . "\n" . $boldOff
            . "Kode Booking: " . $data['kode_booking'] . "\n"
            . $alignLeft
            . "No. Rawat : " . $data['no_rawat'] . "\n"
            . "No. RM    : " . $data['no_rm'] . "\n"
            . "Poli      : " . $data['nama_poli'] . " (Z" . $data['zona_layanan'] . ")\n"
            . "Dokter    : " . $data['nama_dokter'] . "\n"
            . "Penjamin  : " . $data['nama_penjamin'] . "\n"
            . "Tanggal   : " . $data['tgl_periksa'] . " (" . $data['sesi'] . ")\n"
            . "--------------------------------\n"
            . $alignCtr . "Simpan struk ini untuk check-in.\n\n\n"
            . $cut;

        return $this->response->setJSON([
            'status'      => 'OK',
            'kode_booking'=> $data['kode_booking'],
            'escpos_b64'  => base64_encode($text),
            'plain_text'  => preg_replace('/[\x00-\x1F\x7F]/', '', str_replace("\n", "\n", $text)),
        ]);
    }

    /**
     * Template Cetak Resmi SEP BPJS A5 / A4 dari JSON payload_response_raw.
     */
    public function sep(string $noSep): string
    {
        $paper = strtoupper(trim((string) ($this->request->getGet('paper') ?? 'A5')));
        if (! in_array($paper, ['A5', 'A4'], true)) {
            $paper = 'A5';
        }

        $cfg     = new SystemConfigModel();
        $sepData = (new ReportReadModel())->getSepPrintData($noSep);

        $isPreview = $sepData === null;
        if ($isPreview) {
            $sep = [
                'noSep'     => strtoupper($noSep),
                'tglSep'    => date('Y-m-d'),
                'jnsPelayanan' => 'Rawat Jalan',
                'kelasRawat'   => 'Kelas 1',
                'diagnosa'  => 'H52.1 - Myopia (Contoh Preview)',
                'poli'      => 'MAT - MATA',
                'catatan'   => 'Contoh Preview SEP (menunggu payload_response_raw Dev 1)',
                'peserta'   => [
                    'noKartu'  => '0001234567891',
                    'nama'     => 'Siti Aminah',
                    'tglLahir' => '1990-04-15',
                    'kelamin'  => 'P',
                    'noMr'     => 'RM-202612-0001',
                    'jnsPeserta' => 'PBI (APBN)',
                    'hakKelas' => 'Kelas 3',
                ],
                'nmFaskesPerujuk' => 'Puskesmas Bantul I',
            ];
        } else {
            $sep = $sepData['sep'];
        }

        return view('cetak/sep_a5', [
            'paper'     => $paper,
            'isPreview' => $isPreview,
            'rsNama'    => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'rsFaskes'  => $cfg->getValue('rs_kode_faskes_bpjs', '0123R001'),
            'sep'       => $sep,
        ]);
    }
}
