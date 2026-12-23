<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>SEP BPJS <?= esc($sep['noSep'] ?? '') ?> (<?= esc($paper) ?>)</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <style>
        @page paperA4 { size: A4 portrait; margin: 10mm; }
        @page paperA5 { size: A5 landscape; margin: 10mm; }
        body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #000; margin: 16px auto; }
        body.paper-a4 { page: paperA4; max-width: 190mm; }
        body.paper-a5 { page: paperA5; max-width: 195mm; }
        .sheet { border: 1px solid #000; padding: 14px 18px; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 10px; }
        .header h2 { margin: 0; font-size: 15px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 18px; }
        .row { display: flex; gap: 8px; margin-bottom: 4px; }
        .lbl { width: 130px; flex-shrink: 0; color: #334155; }
        .val { font-weight: 600; }
        .footer { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 16px; }
        .no-print { margin-bottom: 10px; display: flex; gap: 8px; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body class="<?= $paper === 'A4' ? 'paper-a4' : 'paper-a5' ?>">
    <div class="no-print">
        <button onclick="window.print()" style="display:inline-flex;align-items:center;gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak SEP (<?= esc($paper) ?>)</button>
        <a href="?paper=A5">Format A5 Landscape</a>
        <a href="?paper=A4">Format A4</a>
    </div>

    <div class="sheet">
        <?php if ($isPreview): ?>
            <div style="background:#fef3c7;padding:4px 8px;font-size:11px;margin-bottom:8px;text-align:center;">
                [SAMPLE PREVIEW — Diambil dari template payload_response_raw BPJS VClaim]
            </div>
        <?php endif; ?>

        <div class="header">
            <div>
                <h2>SURAT ELEGIBILITAS PESERTA (SEP) — BPJS KESEHATAN</h2>
                <div><?= esc($rsNama) ?> (Kode Faskes: <?= esc($rsFaskes) ?>)</div>
            </div>
            <div id="sepQr" data-no-sep="<?= esc((string) ($sep['noSep'] ?? 'SEP'), 'attr') ?>"></div>
        </div>

        <?php $peserta = is_array($sep['peserta'] ?? null) ? $sep['peserta'] : []; ?>
        <div class="grid">
            <div>
                <div class="row"><span class="lbl">No. SEP</span><span class="val">: <?= esc($sep['noSep'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Tgl. SEP</span><span class="val">: <?= esc($sep['tglSep'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">No. Kartu</span><span class="val">: <?= esc($peserta['noKartu'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Nama Peserta</span><span class="val">: <?= esc($peserta['nama'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Tgl. Lahir</span><span class="val">: <?= esc($peserta['tglLahir'] ?? '-') ?> (<?= esc($peserta['kelamin'] ?? '-') ?>)</span></div>
                <div class="row"><span class="lbl">No. Rekam Medis</span><span class="val">: <?= esc($peserta['noMr'] ?? '-') ?></span></div>
            </div>
            <div>
                <div class="row"><span class="lbl">Poli Tujuan</span><span class="val">: <?= esc($sep['poli'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Faskes Perujuk</span><span class="val">: <?= esc($sep['nmFaskesPerujuk'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Diagnosa Awal</span><span class="val">: <?= esc($sep['diagnosa'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Peserta</span><span class="val">: <?= esc($peserta['jnsPeserta'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Jns / Kls Rawat</span><span class="val">: <?= esc($sep['jnsPelayanan'] ?? '-') ?> / <?= esc($peserta['hakKelas'] ?? $sep['kelasRawat'] ?? '-') ?></span></div>
                <div class="row"><span class="lbl">Catatan</span><span class="val">: <?= esc($sep['catatan'] ?? '-') ?></span></div>
            </div>
        </div>

        <div class="footer">
            <div style="font-size:10px;color:#475569;max-width:65%;">
                * Saya menyetujui BPJS Kesehatan menggunakan informasi medis pasien jika diperlukan.<br>
                * SEP bukan sebagai bukti garantis peserta.
            </div>
            <div style="text-align:center;">
                <div>Pasien / Keluarga Pasien</div>
                <div style="height:36px;"></div>
                <div>( ____________________ )</div>
            </div>
        </div>
    </div>

    <script src="<?= base_url('assets/js/qrcode.js') ?>"></script>
    <script>
        const sepQrEl = document.getElementById('sepQr');
        sepQrEl.innerHTML = SimrsQr.toSvg(sepQrEl.dataset.noSep || 'SEP', 72);
    </script>
</body>
</html>
