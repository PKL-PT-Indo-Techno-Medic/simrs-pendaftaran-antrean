<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk Antrean <?= esc($slip['kode_booking']) ?> (<?= esc((string) $widthMm) ?>mm)</title>
    <style>
        @page { size: <?= (int) $widthMm ?>mm auto; margin: 3mm; }
        body {
            font-family: 'Consolas', 'Courier New', monospace;
            width: <?= $widthMm === 58 ? '54mm' : '74mm' ?>;
            margin: 10px auto;
            font-size: <?= $widthMm === 58 ? '11px' : '12px' ?>;
            color: #000;
        }
        .center { text-align: center; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        .big-num { font-size: <?= $widthMm === 58 ? '28px' : '34px' ?>; font-weight: 900; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 6px; margin: 2px 0; }
        .no-print { margin-bottom: 12px; display: flex; gap: 6px; justify-content: center; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()">🖨 Cetak</button>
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

    <div id="qrTarget" class="center" style="margin:8px 0;"></div>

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
        document.getElementById('qrTarget').innerHTML = SimrsQr.toSvg(<?= json_encode((string) $slip['kode_booking']) ?>, <?= $widthMm === 58 ? 105 : 130 ?>);
    </script>
</body>
</html>
