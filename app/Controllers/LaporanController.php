<?php

namespace App\Controllers;

use App\Models\DokterModel;
use App\Models\PenjaminModel;
use App\Models\PoliklinikModel;

class LaporanController extends BaseController
{
    public function index(): string
    {
        return view('laporan/index', [
            'title'           => 'Riwayat Kunjungan & Laporan Terfilter',
            'currentUser'     => session()->get('user'),
            'activeMenu'      => 'laporan',
            'poliOptions'     => (new PoliklinikModel())->getActiveOptions(),
            'dokterOptions'   => (new DokterModel())->where('status_aktif', true)->orderBy('nama_dokter', 'ASC')->findAll(),
            'penjaminOptions' => (new PenjaminModel())->where('status_aktif', true)->orderBy('id', 'ASC')->findAll(),
            'today'           => date('Y-m-d'),
        ]);
    }
}
