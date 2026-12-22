<?php

namespace App\Controllers\Api;

use App\Controllers\Api\Admin\BaseAdminApiController;
use App\Models\ReportReadModel;
use App\Models\SystemConfigModel;
use CodeIgniter\HTTP\ResponseInterface;

class LaporanApiController extends BaseAdminApiController
{
    public function kunjungan(): ResponseInterface
    {
        $res = (new ReportReadModel())->getKunjunganList($this->request->getGet());

        return $this->jsonSuccess($res);
    }

    public function taskCompliance(): ResponseInterface
    {
        $res = (new ReportReadModel())->getTaskComplianceList($this->request->getGet());

        return $this->jsonSuccess($res);
    }

    public function rekap(): ResponseInterface
    {
        $dimension = strtolower(trim((string) ($this->request->getGet('dimension') ?? 'poli')));
        $res       = (new ReportReadModel())->getRekapByDimension($dimension, $this->request->getGet());

        return $this->jsonSuccess($res);
    }

    /**
     * Export Laporan Terfilter ke CSV (RFC-4180 + Anti-Formula Injection) atau Print/PDF View.
     */
    public function export(): ResponseInterface
    {
        $format = strtolower(trim((string) ($this->request->getGet('format') ?? 'csv')));
        $params = $this->request->getGet();
        $params['page']     = 1;
        $params['per_page'] = 100;

        $model = new ReportReadModel();
        $list  = $model->getKunjunganList($params);

        // Kumpulkan hingga 2000 baris untuk export jika multi-halaman
        $allRows    = $list['data'];
        $totalPages = min(20, (int) ($list['meta']['total_pages'] ?? 1));
        for ($p = 2; $p <= $totalPages; $p++) {
            $params['page'] = $p;
            $next           = $model->getKunjunganList($params);
            $allRows        = array_merge($allRows, $next['data']);
        }

        if ($format === 'pdf') {
            $cfg  = new SystemConfigModel();
            $html = view('laporan/export_pdf', [
                'title'     => 'Laporan Kunjungan Rawat Jalan',
                'rsNama'    => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
                'rsAlamat'  => $cfg->getValue('rs_alamat', ''),
                'rsTelepon' => $cfg->getValue('rs_telepon', ''),
                'rows'      => $allRows,
                'filters'   => $this->request->getGet(),
                'rekapPoli' => $model->getRekapByDimension('poli', $this->request->getGet())['data'] ?? [],
                'printedAt' => date('Y-m-d H:i:s'),
            ]);

            return $this->response->setHeader('Content-Type', 'text/html; charset=UTF-8')->setBody($html);
        }

        // Format CSV
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, [
            'Tgl Periksa',
            'Kode Booking',
            'No. Rawat',
            'No. RM',
            'Nama Pasien',
            'NIK (Masked)',
            'No. BPJS (Masked)',
            'Zona',
            'Poliklinik',
            'Dokter',
            'Sesi',
            'Penjamin',
            'Kanal',
            'No. Antrean',
            'No. SEP',
            'Status',
        ]);

        foreach ($allRows as $row) {
            fputcsv($fh, [
                $this->csvSafe($row['tgl_periksa'] ?? ''),
                $this->csvSafe($row['kode_booking'] ?? ''),
                $this->csvSafe($row['no_rawat'] ?? ''),
                $this->csvSafe($row['no_rm'] ?? ''),
                $this->csvSafe($row['nama_lengkap'] ?? ''),
                $this->csvSafe($row['nik_masked'] ?? '-'),
                $this->csvSafe($row['no_bpjs_masked'] ?? '-'),
                $this->csvSafe('Zona ' . ($row['zona_layanan'] ?? '')),
                $this->csvSafe($row['nama_poli'] ?? ''),
                $this->csvSafe($row['nama_dokter'] ?? ''),
                $this->csvSafe($row['sesi'] ?? ''),
                $this->csvSafe($row['nama_penjamin'] ?? ''),
                $this->csvSafe($row['kanal_daftar'] ?? ''),
                $this->csvSafe((string) ($row['nomor_antrean'] ?? '')),
                $this->csvSafe($row['no_sep'] ?? '-'),
                $this->csvSafe($row['status_antrean'] ?? ''),
            ]);
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        $filename = 'laporan_kunjungan_' . date('Ymd_His') . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody((string) $csv);
    }

    private function csvSafe(mixed $value): string
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }
}
