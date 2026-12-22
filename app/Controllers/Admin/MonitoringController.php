<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class MonitoringController extends BaseController
{
    public function index(): string
    {
        return view('admin/monitoring', [
            'title'       => 'Dashboard Admin Monitoring (Audit & Bridging)',
            'currentUser' => session()->get('user'),
            'activeMenu'  => 'monitoring',
            'today'       => date('Y-m-d'),
        ]);
    }
}
