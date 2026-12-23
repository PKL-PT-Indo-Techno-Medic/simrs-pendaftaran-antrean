<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel" id="poliklinikPanel" data-api-url="<?= esc(base_url('api/admin/poliklinik'), 'attr') ?>">
    <div class="card-header-blue">
        <span>Tabel Master Poliklinik</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Poliklinik</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode, nama poli, HFIS, IHS...">
            <select id="filterZona" class="select">
                <option value="">Semua Zona</option>
                <option value="ZONA_1">Zona 1 (Mata, THT, Saraf, Gigi, Obgyn, Onkologi)</option>
                <option value="ZONA_2">Zona 2 (Penyakit Dalam, Paru, Jantung)</option>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="1">Aktif</option>
                <option value="0">Nonaktif</option>
            </select>
            <select id="perPageSelect" class="select">
                <option value="10">10 / hal</option>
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
                    <th class="sortable" data-sort="kode_poli">Kode ⇅</th>
                    <th class="sortable" data-sort="nama_poli">Nama Poliklinik ⇅</th>
                    <th class="sortable" data-sort="zona_layanan">Zona ⇅</th>
                    <th>Kode HFIS / IHS Location</th>
                    <th class="sortable" data-sort="status_aktif">Status ⇅</th>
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

<div class="modal-backdrop" id="formModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Tambah Poliklinik</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="kode_poli">Kode Poli *</label>
                        <input type="text" id="kode_poli" class="input" maxlength="20" required>
                    </div>
                    <div class="form-field">
                        <label for="zona_layanan">Zona Layanan *</label>
                        <select id="zona_layanan" class="select" required>
                            <option value="ZONA_1">Zona 1</option>
                            <option value="ZONA_2">Zona 2</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="nama_poli">Nama Poliklinik *</label>
                        <input type="text" id="nama_poli" class="input" maxlength="120" required>
                    </div>
                    <div class="form-field">
                        <label for="kode_bpjs_hfis">Kode BPJS HFIS</label>
                        <input type="text" id="kode_bpjs_hfis" class="input" maxlength="20">
                    </div>
                    <div class="form-field">
                        <label for="ihs_location_id">SATUSEHAT IHS Location ID</label>
                        <input type="text" id="ihs_location_id" class="input" maxlength="64">
                    </div>
                    <div class="form-field full">
                        <label>Status</label>
                        <div class="checkbox-row">
                            <input type="checkbox" id="status_aktif" checked> <label for="status_aktif" style="margin:0;">Aktif</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const rowStore = new Map();
const esc = SimrsAdmin.escapeHtml;
const API_URL = document.getElementById('poliklinikPanel').dataset.apiUrl;

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { zona_layanan: '#filterZona', status: '#filterStatus' },
    defaultSort: 'zona_layanan',
    defaultDir: 'asc',
    colCount: 6,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const zonaLabel = String(row.zona_layanan || '').replace('_', ' ');
        return `
            <tr>
                <td><strong>${esc(row.kode_poli)}</strong></td>
                <td>${esc(row.nama_poli)}</td>
                <td><span class="badge badge-info">${esc(zonaLabel)}</span></td>
                <td>
                    <div>HFIS: <code>${esc(row.kode_bpjs_hfis || '-')}</code></div>
                    <div style="font-size:12px;color:#64748b;">IHS: ${esc(row.ihs_location_id || '-')}</div>
                </td>
                <td><span class="badge ${row.status_aktif ? 'badge-success' : 'badge-danger'}">${row.status_aktif ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.id)})">${row.status_aktif ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Poliklinik';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Poliklinik';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('kode_poli').value = r.kode_poli;
    document.getElementById('nama_poli').value = r.nama_poli;
    document.getElementById('zona_layanan').value = r.zona_layanan;
    document.getElementById('kode_bpjs_hfis').value = r.kode_bpjs_hfis || '';
    document.getElementById('ihs_location_id').value = r.ihs_location_id || '';
    document.getElementById('status_aktif').checked = !!r.status_aktif;
    document.getElementById('formModal').classList.add('open');
};

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${API_URL}/${id}/status`, { method: 'PATCH', body: {} });
        SimrsAdmin.toast(res.message);
        table.reload();
    } catch (e) {
        SimrsAdmin.toast(e.message, 'error');
    }
};

document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = {
        kode_poli: document.getElementById('kode_poli').value,
        nama_poli: document.getElementById('nama_poli').value,
        zona_layanan: document.getElementById('zona_layanan').value,
        kode_bpjs_hfis: document.getElementById('kode_bpjs_hfis').value,
        ihs_location_id: document.getElementById('ihs_location_id').value,
        status_aktif: document.getElementById('status_aktif').checked,
    };
    try {
        const url = id ? `${API_URL}/${id}` : API_URL;
        const res = await SimrsAdmin.apiRequest(url, { method: id ? 'PUT' : 'POST', body });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});
</script>
<?= $this->endSection() ?>
