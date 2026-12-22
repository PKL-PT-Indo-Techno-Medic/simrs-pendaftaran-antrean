<?php

namespace App\Controllers;

class PasienPageController extends BaseController
{
    public function index(): string
    {
        return view('pasien/index', [
            'title'       => 'Manajemen Pasien & Merge No. RM',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'pasien',
        ]);
    }
}
