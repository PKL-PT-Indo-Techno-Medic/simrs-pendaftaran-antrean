<?php

namespace App\Controllers;

use App\Models\JadwalDokterModel;
use App\Models\LoketAdmisiModel;
use App\Models\PenjaminModel;
use App\Models\SystemConfigModel;

class LoketPageController extends BaseController
{
    public function tiket(): string
    {
        return view('loket/tiket', [
            'title'       => 'Ambil Tiket Antrean Loket',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'tiket',
        ]);
    }

    public function admisi(): string
    {
        $lokets = (new LoketAdmisiModel())
            ->where('status_aktif', true)
            ->orderBy('zona_layanan', 'ASC')
            ->orderBy('kode_loket', 'ASC')
            ->findAll();

        $jadwals = (new JadwalDokterModel())
            ->select('jadwal_dokter.id, jadwal_dokter.hari_minggu, jadwal_dokter.sesi, jadwal_dokter.jam_mulai, jadwal_dokter.jam_selesai, dokter.nama_dokter, poliklinik.nama_poli, poliklinik.zona_layanan')
            ->join('dokter', 'dokter.id = jadwal_dokter.dokter_id', 'inner')
            ->join('poliklinik', 'poliklinik.id = jadwal_dokter.poliklinik_id', 'inner')
            ->where('jadwal_dokter.status_aktif', true)
            ->orderBy('poliklinik.zona_layanan', 'ASC')
            ->orderBy('poliklinik.nama_poli', 'ASC')
            ->findAll();

        $penjamins = (new PenjaminModel())
            ->where('status_aktif', true)
            ->orderBy('id', 'ASC')
            ->findAll();

        return view('loket/admisi', [
            'title'       => 'Meja Kerja Admisi & Loket Eskalasi',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'admisi',
            'lokets'      => $lokets,
            'jadwals'     => $jadwals,
            'penjamins'   => $penjamins,
            'today'       => date('Y-m-d'),
        ]);
    }

    public function displayTv(): string
    {
        $zonaRaw = $this->request->getGet('zona');
        $zona    = is_numeric($zonaRaw) && in_array((int) $zonaRaw, [1, 2], true) ? (int) $zonaRaw : null;
        $cfg     = new SystemConfigModel();

        return view('loket/display_tv', [
            'title'  => 'Display TV Antrean Admisi',
            'rsNama' => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
            'zona'   => $zona,
        ]);
    }
}
