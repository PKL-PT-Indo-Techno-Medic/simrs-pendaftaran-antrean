<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div id="admisiConfig" hidden
     data-base-url="<?= esc(base_url('api/loket'), 'attr') ?>"
     data-antrean-url="<?= esc(base_url('api/loket/antrean'), 'attr') ?>"
     data-panggil-url="<?= esc(base_url('api/loket/panggil'), 'attr') ?>"
     data-eskalasi-url="<?= esc(base_url('api/loket/eskalasi-registrasi'), 'attr') ?>"
     data-pasien-search-url="<?= esc(base_url('api/pasien/search'), 'attr') ?>"></div>
<div class="form-grid" style="margin-bottom:18px;align-items:start;">
    <!-- Panel Kiri: Kontrol Pemanggilan Loket -->
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;">
            <h3 style="margin:0;">Meja Panggil Petugas Admisi</h3>
            <a href="<?= base_url('display-tv') ?>" target="_blank" class="btn btn-outline btn-sm">Buka Display TV <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg></a>
        </div>

        <div class="form-field">
            <label for="activeLoketId">Loket Tugas Anda *</label>
            <select id="activeLoketId" class="select">
                <?php foreach ($lokets as $l): ?>
                    <option value="<?= esc((string) $l['id']) ?>">
                        <?= esc($l['kode_loket']) ?> — <?= esc($l['nama_loket']) ?> (Zona <?= esc((string) $l['zona_layanan']) ?> · <?= esc($l['tipe_loket']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="padding:16px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;text-align:center;margin:12px 0;">
            <div style="font-size:12px;color:#64748b;text-transform:uppercase;font-weight:700;">Nomor Sedang Dilayani</div>
            <div id="currentTicketCode" style="font-size:38px;font-weight:800;color:#0f766e;margin:4px 0;">--</div>
            <div id="currentTicketMeta" style="font-size:13px;color:#475569;">Belum ada tiket dipanggil</div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
            <button type="button" class="btn btn-primary" style="min-height:48px;" id="btnCallNext"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg> Panggil Berikutnya (Task 2)</button>
            <button type="button" class="btn btn-warning" style="min-height:48px;" id="btnCallPriority"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> Panggil Prioritas (Lansia/Difabel)</button>
            <button type="button" class="btn btn-info" style="min-height:48px;background:#0284c7;color:#fff;" id="btnRecall" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg> Panggil Ulang</button>
            <button type="button" class="btn btn-outline" style="min-height:48px;border-color:#d97706;color:#b45309;" id="btnSkip" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="5 4 15 12 5 20 5 4"/><line x1="19" y1="5" x2="19" y2="19"/></svg> Lewati (LEWAT)</button>
            <button type="button" class="btn btn-outline" style="min-height:48px;border-color:#0f766e;color:#0f766e;grid-column:1 / -1;" id="btnFinish" disabled><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> Selesai Layani</button>
        </div>
    </div>

    <!-- Panel Kanan: Form Loket Eskalasi BPJS / Registrasi Loket -->
    <div class="card">
        <h3 style="margin-top:0;margin-bottom:4px;">Form Loket Eskalasi BPJS &amp; Registrasi Loket</h3>
        <p style="margin-top:0;color:#475569;font-size:12px;">
            Menautkan <code>antrean_loket_id</code> aktif dan meneruskan registrasi/SEP manual ke API Subsistem A (Dev 1) sesuai aturan <em>Single Write Authority</em>.
        </p>

        <form id="eskalasiForm">
            <div class="form-grid">
                <div class="form-field">
                    <label for="eskAntreanDisplay">ID Tiket Loket Tertaut *</label>
                    <input type="text" id="eskAntreanDisplay" class="input" readonly placeholder="Panggil tiket dahulu">
                    <input type="hidden" id="eskAntreanId">
                </div>
                <div class="form-field">
                    <label for="eskTglPeriksa">Tanggal Periksa *</label>
                    <input type="date" id="eskTglPeriksa" class="input" value="<?= esc($today) ?>" required>
                </div>
                <div class="form-field full">
                    <label for="eskPasienSearch">Cari Pasien (No. RM / NIK / BPJS / Nama) *</label>
                    <input type="text" id="eskPasienSearch" class="input" placeholder="Ketik minimal 2 karakter...">
                    <select id="eskPasienId" class="select" required style="margin-top:6px;">
                        <option value="">-- Pilih Hasil Pencarian Pasien --</option>
                    </select>
                </div>
                <div class="form-field full">
                    <label for="eskJadwalId">Jadwal Dokter &amp; Poliklinik *</label>
                    <select id="eskJadwalId" class="select" required>
                        <option value="">-- Pilih Jadwal Praktik --</option>
                        <?php
                        $hariMap = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
                        foreach ($jadwals as $j):
                        ?>
                            <option value="<?= esc((string) $j['id']) ?>">
                                [Zona <?= esc((string) $j['zona_layanan']) ?>] <?= esc($j['nama_poli']) ?> — <?= esc($j['nama_dokter']) ?> (<?= esc($hariMap[(int) $j['hari_minggu']] ?? '') ?> <?= esc($j['sesi']) ?> <?= esc(substr((string) $j['jam_mulai'], 0, 5)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="eskPenjaminId">Penjamin *</label>
                    <select id="eskPenjaminId" class="select" required>
                        <?php foreach ($penjamins as $pen): ?>
                            <option value="<?= esc((string) $pen['id']) ?>"><?= esc($pen['nama_penjamin']) ?> (<?= esc($pen['kode_penjamin']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="eskBiometrik">Validasi Biometrik / Eskalasi</label>
                    <select id="eskBiometrik" class="select">
                        <option value="MANUAL_LOKET">Verifikasi KTP Manual Loket</option>
                        <option value="BYPASS_FRISTA">Eskalasi Gagal FRISTA / Fingerprint</option>
                        <option value="RUJUKAN_MANUAL">Eskalasi Koreksi Rujukan VClaim</option>
                    </select>
                </div>
                <div class="form-field">
                    <label for="eskNoRujukan">No. Rujukan / Kontrol BPJS</label>
                    <input type="text" id="eskNoRujukan" class="input" maxlength="40" placeholder="Opsional untuk Umum">
                </div>
                <div class="form-field">
                    <label for="eskCatatan">Catatan Eskalasi</label>
                    <input type="text" id="eskCatatan" class="input" maxlength="255" placeholder="Misal: gagal scan APM">
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;margin-top:6px;">
                Teruskan Registrasi Loket &amp; Terbit SEP Manual (Dev 1)
            </button>
        </form>
    </div>
</div>

<!-- Tabel Daftar Antrean Loket Hari Ini -->
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Antrean Loket Hari Ini</span>
        <button type="button" id="btnRefreshLoket" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg> Segarkan</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode tiket atau catatan...">
            <select id="filterZona" class="select">
                <option value="">Semua Zona</option>
                <option value="ZONA_1">Zona 1</option>
                <option value="ZONA_2">Zona 2</option>
            </select>
            <select id="filterJenis" class="select">
                <option value="">Semua Jenis</option>
                <option value="BARU">BARU</option>
                <option value="ESKALASI">ESKALASI</option>
                <option value="UMUM">UMUM</option>
                <option value="PRIORITAS">PRIORITAS</option>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="MENUNGGU">MENUNGGU</option>
                <option value="DIPANGGIL">DIPANGGIL</option>
                <option value="LEWAT">LEWAT</option>
                <option value="SELESAI">SELESAI</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="kode_tiket">Kode Tiket ⇅</th>
                    <th class="sortable" data-sort="zona_layanan">Zona &amp; Jenis ⇅</th>
                    <th>Loket &amp; Petugas</th>
                    <th>Panggil</th>
                    <th>Hook Task 1 / Task 2</th>
                    <th class="sortable" data-sort="status_antrean">Status ⇅</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="tableBody"></tbody>
        </table>
    </div>

    <div class="pagination-bar">
        <span id="metaInfo">Memuat...</span>
        <div class="pagination-controls">
            <button type="button" class="btn btn-outline btn-sm" id="btnPrev">← Sebelumnya</button>
            <button type="button" class="btn btn-outline btn-sm" id="btnNext">Berikutnya →</button>
        </div>
    </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
const admisiCfg = document.getElementById('admisiConfig').dataset;
const ticketStore = new Map();
let activeTicket = null;

function setActiveTicket(t) {
    activeTicket = t || null;
    const btnRecall = document.getElementById('btnRecall');
    const btnSkip = document.getElementById('btnSkip');
    const btnFinish = document.getElementById('btnFinish');

    if (!activeTicket) {
        document.getElementById('currentTicketCode').textContent = '--';
        document.getElementById('currentTicketMeta').textContent = 'Belum ada tiket dipanggil';
        document.getElementById('eskAntreanId').value = '';
        document.getElementById('eskAntreanDisplay').value = '';
        btnRecall.disabled = true;
        btnSkip.disabled = true;
        btnFinish.disabled = true;
        return;
    }

    document.getElementById('currentTicketCode').textContent = activeTicket.kode_tiket;
    const t2Display = activeTicket.t2_jam || (activeTicket.waktu_panggil ? String(activeTicket.waktu_panggil).slice(11, 19) : '-');
    document.getElementById('currentTicketMeta').textContent =
        `Zona ${activeTicket.zona_layanan} · ${activeTicket.jenis_antrean} · Panggil ke-${activeTicket.jumlah_panggil} · Task 2: ${t2Display}`;
    document.getElementById('eskAntreanId').value = activeTicket.id;
    document.getElementById('eskAntreanDisplay').value = `#${activeTicket.id} (${activeTicket.kode_tiket})`;
    btnRecall.disabled = false;
    btnSkip.disabled = false;
    btnFinish.disabled = false;
}

const table = SimrsAdmin.createServerTable({
    endpoint: admisiCfg.antreanUrl,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { zona_layanan: '#filterZona', jenis_antrean: '#filterJenis', status: '#filterStatus' },
    defaultSort: 'waktu_ambil_ms',
    defaultDir: 'asc',
    colCount: 7,
    skipInitialLoad: true,
    renderRow: (row) => {
        const id = Number(row.id);
        ticketStore.set(id, row);
        const cls = row.status_antrean === 'DIPANGGIL' ? 'badge-success'
            : (row.status_antrean === 'MENUNGGU' ? 'badge-info'
            : (row.status_antrean === 'LEWAT' ? 'badge-warning' : 'badge-muted'));
        const canDirectCall = row.status_antrean === 'MENUNGGU' || row.status_antrean === 'LEWAT';
        return `
            <tr>
                <td><strong>${esc(row.kode_tiket)}</strong></td>
                <td>
                    <span class="badge badge-info">Zona ${esc(row.zona_layanan)}</span>
                    <span class="badge badge-muted">${esc(row.jenis_antrean)}</span>
                </td>
                <td>${esc(row.nama_loket || '-')} ${row.petugas_nama ? `<div style="font-size:12px;color:#64748b;">${esc(row.petugas_nama)}</div>` : ''}</td>
                <td>${esc(row.jumlah_panggil)}x</td>
                <td style="font-size:12px;">
                    <div>T1: <code>${esc(row.t1_jam || (row.waktu_ambil ? String(row.waktu_ambil).slice(11, 19) : '-'))}</code></div>
                    <div>T2: <code>${esc(row.t2_jam || (row.waktu_panggil ? String(row.waktu_panggil).slice(11, 19) : '-'))}</code></div>
                </td>
                <td><span class="badge ${cls}">${esc(row.status_antrean)}</span></td>
                <td>
                    ${canDirectCall ? `<button class="btn btn-primary btn-sm" onclick="callSpecific(${id})">Panggil</button>` : ''}
                    ${row.status_antrean === 'DIPANGGIL' ? `<button class="btn btn-outline btn-sm" onclick="selectActiveById(${id})">Fokus</button>` : ''}
                </td>
            </tr>
        `;
    }
});

// Smart Polling real-time tiap 4 detik tanpa reload & tanpa flicker (abaikan csrf_token saat diffing)
const admisiPoller = SimrsAjax.createSmartPoller({
    intervalMs: 4000,
    fetcher: async () => {
        const res = await SimrsAjax.request(table.getRequestUrl(), { cancelKey: 'loket_list' });
        if (res.aborted || !res.ok) return null;
        return { data: res.json?.data || [], meta: res.json?.meta || {} };
    },
    onChange: (payload) => {
        table.applyData(payload);
    },
});
admisiPoller.start();
document.getElementById('btnRefreshLoket').addEventListener('click', () => admisiPoller.refreshNow());

window.selectActiveById = (id) => {
    const row = ticketStore.get(Number(id));
    if (row) setActiveTicket(row);
};

window.callSpecific = async (ticketId) => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value, ticket_id: ticketId }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
};

document.getElementById('btnCallNext').addEventListener('click', async () => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnCallPriority').addEventListener('click', async () => {
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.panggilUrl, {
            method: 'POST',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value, hanya_prioritas: true }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnRecall').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/panggil-ulang`, {
            method: 'PATCH',
            body: { loket_admisi_id: document.getElementById('activeLoketId').value }
        });
        setActiveTicket(res.data);
        SimrsAdmin.toast(res.message);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnSkip').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/lewat`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        setActiveTicket(null);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

document.getElementById('btnFinish').addEventListener('click', async () => {
    if (!activeTicket) return;
    try {
        const res = await SimrsAdmin.apiRequest(`${admisiCfg.baseUrl}/${activeTicket.id}/selesai`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        setActiveTicket(null);
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

// Pencarian pasien cepat untuk form eskalasi (debounce + cancelKey)
document.getElementById('eskPasienSearch').addEventListener('input', SimrsAjax.debounce(async (e) => {
    const q = e.target.value.trim();
    if (q.length < 2) return;
    const res = await SimrsAjax.request(
        `${admisiCfg.pasienSearchUrl}?q=${encodeURIComponent(q)}&limit=10`,
        { method: 'GET', cancelKey: 'admisi_pasien_search' }
    );
    if (res.aborted || !res.ok) return;
    const rows = res.json?.data || [];
    const sel = document.getElementById('eskPasienId');
    sel.innerHTML = '<option value="">-- Pilih Pasien --</option>' + rows.map((p) =>
        `<option value="${Number(p.id)}">${SimrsAjax.esc(p.no_rm)} — ${SimrsAjax.esc(p.nama_lengkap)} (BPJS: ${SimrsAjax.esc(p.no_bpjs || '-')})</option>`
    ).join('');
}, 250));

document.getElementById('eskalasiForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formEl = e.currentTarget;
    const submitBtn = formEl.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;
    try {
        const res = await SimrsAdmin.apiRequest(admisiCfg.eskalasiUrl, {
            method: 'POST',
            body: {
                antrean_loket_id: document.getElementById('eskAntreanId').value,
                pasien_id: document.getElementById('eskPasienId').value,
                jadwal_dokter_id: document.getElementById('eskJadwalId').value,
                penjamin_id: document.getElementById('eskPenjaminId').value,
                tgl_periksa: document.getElementById('eskTglPeriksa').value,
                status_biometrik: document.getElementById('eskBiometrik').value,
                no_rujukan: document.getElementById('eskNoRujukan').value,
                catatan_eskalasi: document.getElementById('eskCatatan').value,
            }
        });
        const d = res.data || {};
        const sepInfo = d.no_sep ? ` | SEP: <strong>${esc(d.no_sep)}</strong>` : '';
        let banner = document.getElementById('admisiResultBanner');
        if (!banner) {
            banner = document.createElement('div');
            banner.id = 'admisiResultBanner';
            banner.className = 'card';
            banner.style.cssText = 'margin:12px 0;padding:12px 16px;border-left:4px solid #16a34a;';
            formEl.insertAdjacentElement('beforebegin', banner);
        }
        banner.innerHTML =
            `<strong style="display:inline-flex;align-items:center;gap:5px;"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> ${esc(res.message)}</strong><br>` +
            `Kode Booking: <strong>${esc(d.kode_booking || '-')}</strong> | No. Rawat: <strong>${esc(d.no_rawat || '-')}</strong> | No. Antrean: <strong>${esc(d.nomor_antrean_poli || '-')}</strong> | Status: <strong>${esc(d.status_antrean || '-')}</strong>${sepInfo}`;
        SimrsAdmin.toast(res.message);
        if (d.status_antrean === 'CHECKED_IN') {
            setActiveTicket(null);
        }
        admisiPoller.refreshNow();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    } finally {
        if (submitBtn) submitBtn.disabled = false;
    }
});
</script>
<?= $this->endSection() ?>
