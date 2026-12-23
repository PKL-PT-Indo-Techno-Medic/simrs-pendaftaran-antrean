<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card" style="margin-bottom:18px;" id="tiketConfig"
     data-tiket-url="<?= esc(base_url('api/loket/tiket'), 'attr') ?>">
    <h3 style="margin-top:0;margin-bottom:6px;">Ambil Tiket Antrean Loket Admisi (Hook Task ID 1)</h3>
    <p style="margin-top:0;color:#475569;font-size:13px;">
        Pilih zona layanan poliklinik dan kategori antrean. Setiap pengambilan tiket otomatis mencatat timestamp milidetik <strong>Task ID 1</strong>.
    </p>

    <div class="form-grid" style="margin-top:14px;">
        <div class="card" style="border:2px solid #0284c7;background:#f0f9ff;">
            <h3 style="margin-top:0;color:#0369a1;">Zona 1 — Mata, THT, Saraf, Gigi, Obgyn, Onkologi</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <button type="button" class="btn btn-primary" style="min-height:60px;font-size:15px;" onclick="takeTicket(1, 'BARU')">
                    Pasien Baru (KTP)
                </button>
                <button type="button" class="btn btn-warning" style="min-height:60px;font-size:15px;" onclick="takeTicket(1, 'ESKALASI')">
                    Eskalasi BPJS / SEP
                </button>
                <button type="button" class="btn btn-outline" style="min-height:56px;font-size:14px;" onclick="takeTicket(1, 'UMUM')">
                    Loket Umum
                </button>
                <button type="button" class="btn btn-danger" style="min-height:56px;font-size:14px;" onclick="takeTicket(1, 'PRIORITAS')">
                    Prioritas Lansia/Difabel
                </button>
            </div>
        </div>

        <div class="card" style="border:2px solid #0f766e;background:#f0fdfa;">
            <h3 style="margin-top:0;color:#0f766e;">Zona 2 — Penyakit Dalam, Paru, Jantung</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                <button type="button" class="btn btn-primary" style="min-height:60px;font-size:15px;" onclick="takeTicket(2, 'BARU')">
                    Pasien Baru (KTP)
                </button>
                <button type="button" class="btn btn-warning" style="min-height:60px;font-size:15px;" onclick="takeTicket(2, 'ESKALASI')">
                    Eskalasi BPJS / SEP
                </button>
                <button type="button" class="btn btn-outline" style="min-height:56px;font-size:14px;" onclick="takeTicket(2, 'UMUM')">
                    Loket Umum
                </button>
                <button type="button" class="btn btn-danger" style="min-height:56px;font-size:14px;" onclick="takeTicket(2, 'PRIORITAS')">
                    Prioritas Lansia/Difabel
                </button>
            </div>
        </div>
    </div>
</div>

<div class="card" id="ticketResultCard" style="display:none;max-width:440px;">
    <div style="text-align:center;border:2px dashed #0f172a;padding:18px;border-radius:10px;">
        <div style="font-size:12px;text-transform:uppercase;color:#475569;font-weight:700;">Tiket Antrean Loket Admisi</div>
        <div id="resKode" style="font-size:42px;font-weight:800;color:#0f766e;margin:8px 0;">-</div>
        <div id="resMeta" style="font-size:14px;font-weight:600;">-</div>
        <div id="resTask" style="font-size:12px;color:#475569;margin-top:8px;">-</div>
        <button type="button" class="btn btn-outline btn-sm" style="margin-top:12px;" onclick="window.print()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Tiket</button>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const tiketUrl = document.getElementById('tiketConfig').dataset.tiketUrl;
async function takeTicket(zona, jenis) {
    try {
        const res = await SimrsAdmin.apiRequest(tiketUrl, {
            method: 'POST',
            body: { zona_layanan: zona, jenis_antrean: jenis }
        });
        const t = res.data;
        const hook = res.task_hook || {};
        const zonaText = String(t.zona_layanan || '').replace(/^ZONA_/i, '');
        const nomorTiket = t.nomor_antrean_loket || t.kode_tiket || '-';
        const taskMs = hook.waktu_ms ?? t.task_id_1_ms ?? '-';
        document.getElementById('ticketResultCard').style.display = 'block';
        document.getElementById('resKode').textContent = nomorTiket;
        document.getElementById('resMeta').textContent = `Zona ${zonaText} · Kategori ${t.jenis_antrean} · ${t.waktu_ambil}`;
        document.getElementById('resTask').textContent = `Task ID ${hook.task_id || 1} (${hook.status || 'QUEUED_FOR_CORE'}) · ${taskMs} ms`;
        SimrsAdmin.toast(res.message);
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
}
</script>
<?= $this->endSection() ?>
