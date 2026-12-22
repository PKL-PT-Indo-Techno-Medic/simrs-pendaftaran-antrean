<?php

namespace App\Controllers;

use App\Models\PenjaminModel;
use App\Models\PoliklinikModel;
use App\Models\SystemConfigModel;

class PortalController extends BaseController
{
    public function index(): string
    {
        $cfg = new SystemConfigModel();

        return view('portal/index', [
            'title'       => 'Portal E-Pasien — Pendaftaran Daring',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'portal',
            'rsNama'      => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'penjamins'   => (new PenjaminModel())->where('status_aktif', true)->orderBy('id', 'ASC')->findAll(),
            'polis'       => (new PoliklinikModel())->getActiveOptions(),
            'today'       => date('Y-m-d'),
        ]);
    }

    public function status(): string
    {
        $cfg = new SystemConfigModel();

        return view('portal/status', [
            'title'       => 'Cek Status & Pembatalan Reservasi',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'portal_status',
            'rsNama'      => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
        ]);
    }
}
