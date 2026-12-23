<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<!-- Panel Auto-Generator Kuota H..H+30 -->
<div class="card" style="margin-bottom:18px;">
    <h3 style="margin-top:0;margin-bottom:6px;">Auto-Generator Kuota Harian (H s.d. H+30)</h3>
    <p style="margin-top:0;color:#475569;font-size:13px;">
        Membuat slot kuota dari template <code>JADWAL_DOKTER</code> aktif secara idempoten. Slot yang sudah ada dilewati agar kuota terpakai &amp; status <code>CUTI</code>/<code>TUTUP</code> tidak rusak.
    </p>
    <form id="generateForm" class="filter-group">
        <label style="font-size:12px;font-weight:600;">Dari:</label>
        <input type="date" id="genStart" class="input" value="<?= esc($defaultStart) ?>" required>
        <label style="font-size:12px;font-weight:600;">Sampai:</label>
        <input type="date" id="genEnd" class="input" value="<?= esc($defaultEnd) ?>" required>
        <button type="submit" class="btn btn-primary"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg> Generate Kuota Harian</button>
    </form>
</div>

<!-- Daftar & Kontrol Status Slot -->
<div class="card card-panel" id="kuotaPanel"
     data-api-url="<?= esc(base_url('api/admin/kuota-harian'), 'attr') ?>"
     data-generate-url="<?= esc(base_url('api/admin/kuota-harian/generate'), 'attr') ?>">
    <div class="card-header-blue">
        <span>Tabel Kuota Harian</span>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari dokter, poliklinik, catatan...">
            <input type="date" id="filterTglMulai" class="input" value="<?= esc($defaultStart) ?>">
            <input type="date" id="filterTglSelesai" class="input" value="<?= esc($defaultEnd) ?>">
            <select id="filterPoli" class="select">
                <option value="">Semua Poli</option>
                <?php foreach ($poliOptions as $p): ?>
                    <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="BUKA">BUKA</option>
                <option value="TUTUP">TUTUP</option>
                <option value="CUTI">CUTI</option>
            </select>
            <select id="perPageSelect" class="select">
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="tgl_periksa">Tanggal ⇅</th>
                    <th class="sortable" data-sort="sesi">Sesi &amp; Jam ⇅</th>
                    <th class="sortable" data-sort="nama_poli">Poliklinik ⇅</th>
                    <th class="sortable" data-sort="nama_dokter">Dokter ⇅</th>
                    <th>Kuota JKN (Terpakai/Maks)</th>
                    <th>Kuota Non-JKN (Terpakai/Maks)</th>
                    <th class="sortable" data-sort="status_slot">Status Slot ⇅</th>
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

<!-- Modal Kontrol Slot -->
<div class="modal-backdrop" id="slotModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Kontrol Slot Kuota</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="slotForm">
            <div class="modal-body">
                <input type="hidden" id="slotId">
                <div id="slotInfoBanner" style="margin-bottom:12px;font-size:13px;color:#475569;"></div>
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="status_slot">Status Slot *</label>
                        <select id="status_slot" class="select" required>
                            <option value="BUKA">BUKA</option>
                            <option value="TUTUP">TUTUP</option>
                            <option value="CUTI">CUTI (Dokter Berhalangan)</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="kuota_jkn_maks">Kuota JKN Maks * (Terpakai: <span id="jknUsedLabel">0</span>)</label>
                        <input type="number" id="kuota_jkn_maks" class="input" min="0" required>
                    </div>
                    <div class="form-field">
                        <label for="kuota_non_jkn_maks">Kuota Non-JKN Maks * (Terpakai: <span id="nonJknUsedLabel">0</span>)</label>
                        <input type="number" id="kuota_non_jkn_maks" class="input" min="0" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Kontrol Slot</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const rowStore = new Map();
const esc = SimrsAdmin.escapeHtml;
const kuotaCfg = document.getElementById('kuotaPanel').dataset;

const table = SimrsAdmin.createServerTable({
    endpoint: kuotaCfg.apiUrl,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: {
        tgl_mulai: '#filterTglMulai',
        tgl_selesai: '#filterTglSelesai',
        poli_id: '#filterPoli',
        status: '#filterStatus'
    },
    defaultSort: 'tgl_periksa',
    defaultDir: 'asc',
    colCount: 8,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const statusCls = row.status_slot === 'BUKA' ? 'badge-success' : (row.status_slot === 'CUTI' ? 'badge-warning' : 'badge-danger');
        return `
            <tr>
                <td><strong>${esc(row.tgl_periksa)}</strong></td>
                <td>
                    <span class="badge ${row.sesi === 'PAGI' ? 'badge-info' : 'badge-warning'}">${esc(row.sesi)}</span>
                    <div style="font-size:12px;">${esc(String(row.jam_mulai).slice(0,5))}–${esc(String(row.jam_selesai).slice(0,5))}</div>
                </td>
                <td>${esc(row.nama_poli)}</td>
                <td>${esc(row.nama_dokter)}</td>
                <td><strong>${esc(row.kuota_jkn_terpakai)} / ${esc(row.kuota_jkn_maks)}</strong> <span style="font-size:12px;color:#64748b;">(sisa ${esc(row.sisa_jkn)})</span></td>
                <td><strong>${esc(row.kuota_non_jkn_terpakai)} / ${esc(row.kuota_non_jkn_maks)}</strong> <span style="font-size:12px;color:#64748b;">(sisa ${esc(row.sisa_non_jkn)})</span></td>
                <td>
                    <span class="badge ${statusCls}">${esc(row.status_slot)}</span>
                </td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="openSlotModal(${Number(row.id)})">Atur Slot</button>
                </td>
            </tr>
        `;
    }
});

// Sinkronkan filter tanggal awal agar load pertama sudah memakai range default
table.state.filters.tgl_mulai = document.getElementById('filterTglMulai').value;
table.state.filters.tgl_selesai = document.getElementById('filterTglSelesai').value;
table.reload();

document.getElementById('generateForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await SimrsAdmin.apiRequest(kuotaCfg.generateUrl, {
            method: 'POST',
            body: {
                tgl_mulai: document.getElementById('genStart').value,
                tgl_selesai: document.getElementById('genEnd').value,
            }
        });
        SimrsAdmin.toast(res.message);
        table.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

function closeModal() {
    document.getElementById('slotModal').classList.remove('open');
}

window.openSlotModal = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('slotId').value = r.id;
    document.getElementById('slotInfoBanner').textContent = `${r.tgl_periksa} · ${r.nama_poli} · ${r.nama_dokter} (${r.sesi})`;
    document.getElementById('status_slot').value = r.status_slot;
    document.getElementById('kuota_jkn_maks').value = r.kuota_jkn_maks;
    document.getElementById('kuota_jkn_maks').min = r.kuota_jkn_terpakai;
    document.getElementById('jknUsedLabel').textContent = r.kuota_jkn_terpakai;
    document.getElementById('kuota_non_jkn_maks').value = r.kuota_non_jkn_maks;
    document.getElementById('kuota_non_jkn_maks').min = r.kuota_non_jkn_terpakai;
    document.getElementById('nonJknUsedLabel').textContent = r.kuota_non_jkn_terpakai;
    document.getElementById('slotModal').classList.add('open');
};

document.getElementById('slotForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('slotId').value;
    try {
        const res = await SimrsAdmin.apiRequest(`${kuotaCfg.apiUrl}/${id}/slot`, {
            method: 'PATCH',
            body: {
                status_slot: document.getElementById('status_slot').value,
                kuota_jkn_maks: document.getElementById('kuota_jkn_maks').value,
                kuota_non_jkn_maks: document.getElementById('kuota_non_jkn_maks').value,
            }
        });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});
</script>
<?= $this->endSection() ?>
