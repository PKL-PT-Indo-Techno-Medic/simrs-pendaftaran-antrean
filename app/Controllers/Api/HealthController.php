<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use Config\Database;
use Throwable;

class HealthController extends BaseController
{
    public function index()
    {
        try {
            $db = Database::connect();
            $version = $db->query('SELECT version() AS pg_version')->getRow();
            $tables  = $db->listTables();

            return $this->response->setJSON([
                'status'           => 'OK',
                'database_driver'  => $db->DBDriver,
                'database_name'    => $db->getDatabase(),
                'postgres_version' => $version->pg_version ?? 'unknown',
                'tables_ready'     => $tables,
            ]);
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'  => 'ERROR',
                'message' => $e->getMessage(),
            ]);
        }
    }
}
