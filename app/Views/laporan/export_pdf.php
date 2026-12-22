<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= esc($title) ?> | <?= esc($rsNama) ?></title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 0; }
        .kop { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: flex-end; }
        .kop h1 { margin: 0; font-size: 16px; }
        .kop p { margin: 2px 0 0; color: #475569; }
        .no-print { margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background: #f1f5f9; font-weight: 700; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" style="padding:8px 14px;font-weight:700;cursor:pointer;">🖨 Cetak / Simpan PDF</button>
    </div>

    <div class="kop">
        <div>
            <h1><?= esc($rsNama) ?></h1>
            <p><?= esc($rsAlamat) ?> · Telp: <?= esc($rsTelepon) ?></p>
        </div>
        <div style="text-align:right;">
            <strong><?= esc($title) ?></strong>
            <p>Periode: <?= esc((string) ($filters['tgl_mulai'] ?? '-')) ?> s.d. <?= esc((string) ($filters['tgl_selesai'] ?? '-')) ?> · Dicetak: <?= esc($printedAt) ?></p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tgl Periksa</th>
                <th>Kode Booking</th>
                <th>No. Rawat</th>
                <th>No. RM</th>
                <th>Nama Pasien</th>
                <th>Poliklinik</th>
                <th>Dokter</th>
                <th>Penjamin</th>
                <th>Kanal</th>
                <th>No. SEP</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="12" style="text-align:center;">Tidak ada data kunjungan pada filter yang dipilih.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= esc($r['tgl_periksa'] ?? '') ?></td>
                        <td><?= esc($r['kode_booking'] ?? '') ?></td>
                        <td><?= esc($r['no_rawat'] ?? '') ?></td>
                        <td><?= esc($r['no_rm'] ?? '') ?></td>
                        <td><?= esc($r['nama_lengkap'] ?? '') ?></td>
                        <td><?= esc($r['nama_poli'] ?? '') ?></td>
                        <td><?= esc($r['nama_dokter'] ?? '') ?></td>
                        <td><?= esc($r['nama_penjamin'] ?? '') ?></td>
                        <td><?= esc($r['kanal_daftar'] ?? '') ?></td>
                        <td><?= esc($r['no_sep'] ?? '-') ?></td>
                        <td><?= esc($r['status_antrean'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
