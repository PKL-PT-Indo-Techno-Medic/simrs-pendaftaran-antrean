<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="patient-layout-shell" id="portalStatusConfig"
     data-status-url="<?= esc(base_url('api/portal/status'), 'attr') ?>"
     data-cancel-url="<?= esc(base_url('api/portal/cancel'), 'attr') ?>">
    <div class="card patient-card-pad" style="max-width:680px;margin-inline:auto;">
        <div class="patient-header-row">
            <h3 style="margin:0;">Cek Status &amp; Pembatalan Reservasi</h3>
            <div class="patient-action-group">
                <a href="<?= base_url('e-pasien') ?>" class="btn btn-outline btn-sm patient-btn-mobile-full">← Daftar Poli Baru</a>
            </div>
        </div>

        <form id="cekStatusForm" class="filter-group patient-action-group" style="margin-bottom:16px;">
            <input type="text" id="kodeBookingInput" class="input" style="flex:1;" placeholder="Masukkan Kode Booking (mis. BK-20261222-0001)" required>
            <button type="submit" class="btn btn-primary patient-btn-mobile-full">Cek Status</button>
        </form>

        <div id="statusResultBox" style="display:none;border:1px solid #cbd5e1;border-radius:10px;padding:18px;background:#f8fafc;">
            <div class="patient-header-row" style="margin-bottom:12px;">
                <div>
                    <div style="font-size:12px;color:#64748b;">Kode Booking</div>
                    <strong id="stKode" style="font-size:20px;">-</strong>
                </div>
                <span id="stBadge" class="badge badge-info">-</span>
            </div>
            <div id="stQr" style="margin:14px 0;"></div>
            <div id="stDetail" style="font-size:13px;line-height:1.7;"></div>

            <hr style="border:none;border-top:1px solid #cbd5e1;margin:14px 0;">
            <form id="cancelForm">
                <div class="form-field">
                    <label for="alasanBatal">Alasan Pembatalan (Wajib jika ingin membatalkan)</label>
                    <input type="text" id="alasanBatal" class="input" placeholder="Misal: Berhalangan hadir / ganti jadwal" required>
                </div>
                <button type="submit" class="btn btn-danger patient-btn-mobile-full">Batalkan Reservasi (Kembalikan Kuota + Task 99)</button>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/qrcode.js') ?>"></script>
<script>
const esc = SimrsAdmin.escapeHtml;
const statusCfg = document.getElementById('portalStatusConfig').dataset;
let loadedKode = '';

document.getElementById('cekStatusForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const kode = document.getElementById('kodeBookingInput').value.trim();
    try {
        const res = await SimrsAdmin.apiRequest(`${statusCfg.statusUrl}?kode_booking=${encodeURIComponent(kode)}`);
        const d = res.data || {};
        loadedKode = d.kode_booking || kode;
        document.getElementById('statusResultBox').style.display = 'block';
        document.getElementById('stKode').textContent = loadedKode;
        document.getElementById('stBadge').textContent = d.status_antrean || '-';
        document.getElementById('stQr').innerHTML = SimrsQr.toSvg(loadedKode, 140);
        document.getElementById('stDetail').innerHTML = `
            <div><strong>No. Rawat:</strong> ${esc(d.no_rawat || '-')}</div>
            <div><strong>Tanggal Periksa:</strong> ${esc(d.tgl_periksa || '-')}</div>
            <div><strong>Poli / Dokter:</strong> ${esc(d.nama_poli || '-')} — ${esc(d.nama_dokter || '-')}</div>
            <div><strong>Nomor Antrean:</strong> ${esc(d.nomor_antrean || '-')}</div>
        `;
    } catch (err) {
        document.getElementById('statusResultBox').style.display = 'none';
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('cancelForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const kode = loadedKode || document.getElementById('kodeBookingInput').value.trim();
    const alasan = document.getElementById('alasanBatal').value.trim();
    if (!kode || !alasan) return;

    try {
        const res = await SimrsAdmin.apiRequest(statusCfg.cancelUrl, {
            method: 'POST',
            body: { kode_booking: kode, alasan_batal: alasan }
        });
        SimrsAdmin.toast(res.message);
        document.getElementById('stBadge').textContent = 'BATAL';
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});
</script>
<?= $this->endSection() ?>
