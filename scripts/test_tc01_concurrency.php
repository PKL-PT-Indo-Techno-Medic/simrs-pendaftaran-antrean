<?php

/**
 * PENGUJIAN KONKURENSI TC-01 & NFR-01 (100 Request Paralel -> 1 Slot Kuota JKN)
 * Cara jalankan:
 * php scripts/test_tc01_concurrency.php <jadwal_id> <tgl_periksa> <first_pasien_id> [total=100] [parallel=50]
 */

if ($argc < 4) {
    echo "Usage: php scripts/test_tc01_concurrency.php <jadwal_id> <tgl_periksa> <first_pasien_id> [total=100] [parallel=50]\n";
    exit(1);
}

$jadwalId      = (int) $argv[1];
$tglPeriksa    = $argv[2];
$firstPasienId = (int) $argv[3];
$totalRequests = (int) ($argv[4] ?? 100);
$maxParallel   = (int) ($argv[5] ?? 50);

$phpBin  = PHP_BINARY;
$rootDir = dirname(__DIR__);
$start   = microtime(true);

echo "==============================================================\n";
echo "  TC-01 & NFR-01 CONCURRENCY LOAD TEST (PostgreSQL FOR UPDATE)\n";
echo "==============================================================\n";
echo "Target  : {$totalRequests} pasien berbeda berebut 1 slot kuota JKN\n";
echo "Batch   : {$maxParallel} koneksi PostgreSQL paralel serentak\n";
echo "Jadwal  : ID={$jadwalId} | Tanggal={$tglPeriksa}\n\n";

$results   = [];
$statusCnt = [];
$winners   = [];
$nextIndex = 0;
$running   = [];

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

while ($nextIndex < $totalRequests || count($running) > 0) {
    // Luncurkan proses paralel sampai batas $maxParallel
    while ($nextIndex < $totalRequests && count($running) < $maxParallel) {
        $pasienId = $firstPasienId + $nextIndex;
        $cmd      = sprintf(
            '"%s" "%s/spark" test:book-one %d %d %s',
            $phpBin,
            $rootDir,
            $pasienId,
            $jadwalId,
            escapeshellarg($tglPeriksa)
        );

        $proc = proc_open($cmd, $descriptors, $pipes, $rootDir);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $running[] = ['proc' => $proc, 'stdout' => $pipes[1], 'stderr' => $pipes[2], 'buf' => '', 'pasien_id' => $pasienId];
        }
        $nextIndex++;
    }

    // Baca output proses yang sudah selesai
    foreach ($running as $idx => &$item) {
        $item['buf'] .= stream_get_contents($item['stdout']);
        $status       = proc_get_status($item['proc']);

        if (! $status['running']) {
            $item['buf'] .= stream_get_contents($item['stdout']);
            fclose($item['stdout']);
            fclose($item['stderr']);
            proc_close($item['proc']);

            // Ambil baris JSON dari output spark
            $lines  = array_filter(array_map('trim', explode("\n", $item['buf'])));
            $parsed = null;
            foreach (array_reverse($lines) as $line) {
                $tmp = json_decode($line, true);
                if (is_array($tmp) && isset($tmp['http_status'])) {
                    $parsed = $tmp;
                    break;
                }
            }

            $code = (int) ($parsed['http_status'] ?? 500);
            $statusCnt[$code] = ($statusCnt[$code] ?? 0) + 1;

            if ($code === 201) {
                $winners[] = $parsed;
            }
            $results[] = $parsed;
            unset($running[$idx]);
        }
    }
    unset($item);
    usleep(10000); // 10ms polling
}

$elapsed = round(microtime(true) - $start, 2);

echo "Selesai dalam {$elapsed} detik.\n";
echo "Distribusi HTTP Status:\n";
ksort($statusCnt);
foreach ($statusCnt as $code => $cnt) {
    echo "  - HTTP {$code} : {$cnt} request\n";
}

$count201 = $statusCnt[201] ?? 0;
$count409 = $statusCnt[409] ?? 0;

echo "\nPemenang Slot Tunggal:\n";
foreach ($winners as $w) {
    echo "  -> Pasien ID {$w['pasien_id']} | Kode Booking: {$w['kode_booking']}\n";
}

echo "\n==============================================================\n";
if ($count201 === 1 && $count409 === ($totalRequests - 1)) {
    echo "  VERDICT TC-01 / NFR-01 : PASS (0% DOUBLE BOOKING!)\n";
} else {
    echo "  VERDICT TC-01 / NFR-01 : FAIL (Periksa lock / max_connections)\n";
}
echo "==============================================================\n";
