<?php

namespace App\Commands;

use App\Services\BridgingRetryService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class BridgingRetryCommand extends BaseCommand
{
    protected $group       = 'SIMRS Bridging';
    protected $name        = 'bridging:retry';
    protected $description = 'Menjalankan Auto-Retry Worker dengan Exponential Backoff untuk antrean PENDING BPJS & SATUSEHAT.';
    protected $usage       = 'bridging:retry [--force] [--max-attempts 5]';
    protected $options     = [
        '--force'        => 'Abaikan timer exponential backoff dan proses semua antrean sekarang (cocok untuk uji coba).',
        '--max-attempts' => 'Batas maksimum percobaan sebelum status dikunci EXHAUSTED (default: 5).',
    ];

    public function run(array $params)
    {
        $ignoreBackoff = CLI::getOption('force') !== null;
        $maxAttempts   = (int) (CLI::getOption('max-attempts') ?? 5);

        CLI::write("=== SIMRS Auto-Retry Worker (Max Attempts: {$maxAttempts}, Force: " . ($ignoreBackoff ? 'YES' : 'NO') . ') ===', 'yellow');

        $service = new BridgingRetryService();
        $result  = $service->runRetryBatch($maxAttempts, $ignoreBackoff);
        $data    = $result['data'];

        CLI::write('Waktu Eksekusi : ' . $data['executed_at'], 'white');
        CLI::write('Antrol Tasks   : ' . json_encode($data['antrol']), 'green');
        CLI::write('Bridging Logs  : ' . json_encode($data['bridging']), 'green');
        CLI::write('=== Selesai ===', 'yellow');
    }
}
