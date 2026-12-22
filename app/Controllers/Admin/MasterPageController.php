<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\DokterModel;
use App\Models\PoliklinikModel;
use App\Models\RoleModel;

class MasterPageController extends BaseController
{
    public function poliklinik(): string
    {
        return view('admin/poliklinik', [
            'title'       => 'Master Poliklinik',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'poliklinik',
        ]);
    }

    public function dokter(): string
    {
        return view('admin/dokter', [
            'title'       => 'Master Dokter',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'dokter',
            'poliOptions' => (new PoliklinikModel())->getActiveOptions(),
        ]);
    }

    public function penjamin(): string
    {
        return view('admin/penjamin', [
            'title'       => 'Master Penjamin',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'penjamin',
        ]);
    }

    public function loket(): string
    {
        return view('admin/loket', [
            'title'       => 'Master Loket Admisi',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'loket',
        ]);
    }

    public function configs(): string
    {
        return view('admin/configs', [
            'title'       => 'Konfigurasi Sistem RS',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'configs',
        ]);
    }

    public function users(): string
    {
        return view('admin/users', [
            'title'       => 'Manajemen Users & Roles',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'users',
            'roleOptions' => (new RoleModel())->orderBy('id', 'ASC')->findAll(),
        ]);
    }

    public function jadwalDokter(): string
    {
        return view('admin/jadwal_dokter', [
            'title'         => 'Manajemen Jadwal Dokter',
            'currentUser'   => session()->get('user'),
            'activeMenu'    => 'jadwal',
            'poliOptions'   => (new PoliklinikModel())->getActiveOptions(),
            'dokterOptions' => (new DokterModel())->where('status_aktif', true)->orderBy('nama_dokter', 'ASC')->findAll(),
        ]);
    }

    public function kuotaHarian(): string
    {
        return view('admin/kuota_harian', [
            'title'         => 'Generator & Kontrol Kuota Harian',
            'currentUser'   => session()->get('user'),
            'activeMenu'    => 'kuota',
            'poliOptions'   => (new PoliklinikModel())->getActiveOptions(),
            'dokterOptions' => (new DokterModel())->where('status_aktif', true)->orderBy('nama_dokter', 'ASC')->findAll(),
            'defaultStart'  => date('Y-m-d'),
            'defaultEnd'    => date('Y-m-d', strtotime('+30 days')),
        ]);
    }
}
