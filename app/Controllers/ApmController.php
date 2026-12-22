<?php

namespace App\Controllers;

use App\Models\SystemConfigModel;

class ApmController extends BaseController
{
    public function index(): string
    {
        $cfg = new SystemConfigModel();

        return view('apm/index', [
            'title'       => 'Anjungan Pendaftaran Mandiri (APM)',
            'currentUser' => session()->get('user'),
            'rsNama'      => $cfg->getValue('rs_nama', 'RSUD Rujukan Daerah'),
        ]);
    }
}
