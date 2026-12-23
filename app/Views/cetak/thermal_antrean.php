<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk Antrean <?= esc($slip['kode_booking']) ?> (<?= esc((string) $widthMm) ?>mm)</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <style>
        @page thermal58 { size: 58mm auto; margin: 3mm; }
        @page thermal80 { size: 80mm auto; margin: 3mm; }
        body {
            font-family: 'Consolas', 'Courier New', monospace;
            margin: 10px auto;
            color: #000;
        }
        body.thermal-58 { page: thermal58; width: 54mm; font-size: 11px; }
        body.thermal-80 { page: thermal80; width: 74mm; font-size: 12px; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        .big-num { font-weight: 900; margin: 4px 0; }
        body.thermal-58 .big-num { font-size: 28px; }
        body.thermal-80 .big-num { font-size: 34px; }
        .row { display: flex; justify-content: space-between; gap: 6px; margin: 2px 0; }
        .no-print { margin-bottom: 12px; display: flex; gap: 6px; justify-content: center; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body class="<?= $widthMm === 58 ? 'thermal-58' : 'thermal-80' ?>">
    <div class="no-print">
        <button onclick="window.print()" style="display:inline-flex;align-items:center;gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak</button>
        <a href="?width=58">58mm</a>
        <a href="?width=80">80mm</a>
    </div>

    <?php if ($isPreview): ?>
        <div class="center" style="font-size:10px;background:#fef3c7;padding:3px;">[SAMPLE PREVIEW]</div>
    <?php endif; ?>

    <div class="center">
        <strong><?= esc($rsNama) ?></strong><br>
        <span style="font-size:10px;"><?= esc($rsAlamat) ?></span><br>
        <span style="font-size:10px;">Telp: <?= esc($rsTelepon) ?></span>
    </div>

    <div class="line"></div>

    <div class="center">
        <div>NOMOR ANTREAN POLI</div>
        <div class="big-num"><?= esc((string) $slip['nomor_antrean']) ?></div>
        <strong><?= esc($slip['kode_booking']) ?></strong>
    </div>

    <div id="qrTarget" class="center" style="margin:8px 0;"
         data-kode="<?= esc((string) $slip['kode_booking'], 'attr') ?>"
         data-size="<?= $widthMm === 58 ? '105' : '130' ?>"></div>

    <div class="line"></div>

    <div class="row"><span>No. Rawat</span><strong><?= esc($slip['no_rawat']) ?></strong></div>
    <div class="row"><span>No. RM</span><span><?= esc($slip['no_rm']) ?></span></div>
    <div class="row"><span>Pasien</span><span><?= esc($slip['nama_lengkap']) ?></span></div>
    <div class="row"><span>Poliklinik</span><span><?= esc($slip['nama_poli']) ?> (Z<?= esc((string) $slip['zona_layanan']) ?>)</span></div>
    <div class="row"><span>Dokter</span><span><?= esc($slip['nama_dokter']) ?></span></div>
    <div class="row"><span>Penjamin</span><span><?= esc($slip['nama_penjamin']) ?></span></div>
    <div class="row"><span>Tanggal</span><span><?= esc($slip['tgl_periksa']) ?> (<?= esc($slip['sesi']) ?>)</span></div>

    <div class="line"></div>
    <div class="center" style="font-size:10px;">
        Harap hadir 15 menit sebelum jadwal.<br>
        Dicetak: <?= esc(date('d/m/Y H:i:s')) ?>
    </div>

    <script src="<?= base_url('assets/js/qrcode.js') ?>"></script>
    <script>
        const qrEl = document.getElementById('qrTarget');
        qrEl.innerHTML = SimrsQr.toSvg(qrEl.dataset.kode || '', Number(qrEl.dataset.size || 130));
    </script>
</body>
</html>
