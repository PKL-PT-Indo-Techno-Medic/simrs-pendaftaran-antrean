<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel" id="loketPanel" data-api-url="<?= esc(base_url('api/admin/loket'), 'attr') ?>">
    <div class="card-header-blue">
        <span>Tabel Master Loket Admisi</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Loket</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode atau nama loket...">
            <select id="filterZona" class="select">
                <option value="">Semua Zona</option>
                <option value="ZONA_1">Zona 1</option>
                <option value="ZONA_2">Zona 2</option>
            </select>
            <select id="filterTipe" class="select">
                <option value="">Semua Tipe Loket</option>
                <option value="BARU">BARU (Pasien Baru)</option>
                <option value="ESKALASI">ESKALASI (Kendala BPJS/SEP)</option>
                <option value="UMUM">UMUM</option>
                <option value="PRIORITAS">PRIORITAS</option>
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
                    <th class="sortable" data-sort="kode_loket">Kode Loket ⇅</th>
                    <th class="sortable" data-sort="nama_loket">Nama Loket ⇅</th>
                    <th class="sortable" data-sort="zona_layanan">Zona ⇅</th>
                    <th class="sortable" data-sort="tipe_loket">Tipe Loket ⇅</th>
                    <th class="sortable" data-sort="status_buka">Status Buka ⇅</th>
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
            <h3 id="modalTitle">Tambah Loket Admisi</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="kode_loket">Kode Loket *</label>
                        <input type="text" id="kode_loket" class="input" maxlength="20" required>
                    </div>
                    <div class="form-field">
                        <label for="zona_layanan">Zona Layanan *</label>
                        <select id="zona_layanan" class="select" required>
                            <option value="ZONA_1">Zona 1</option>
                            <option value="ZONA_2">Zona 2</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="nama_loket">Nama Loket *</label>
                        <input type="text" id="nama_loket" class="input" maxlength="80" required>
                    </div>
                    <div class="form-field">
                        <label for="tipe_loket">Tipe Loket *</label>
                        <select id="tipe_loket" class="select" required>
                            <option value="BARU">BARU (Pasien Baru)</option>
                            <option value="ESKALASI">ESKALASI (Kendala BPJS)</option>
                            <option value="UMUM">UMUM</option>
                            <option value="PRIORITAS">PRIORITAS</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Status Buka</label>
                        <div class="checkbox-row">
                            <input type="checkbox" id="status_buka" checked> <label for="status_buka" style="margin:0;">Loket Buka</label>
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
const API_URL = document.getElementById('loketPanel').dataset.apiUrl;

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { zona_layanan: '#filterZona', tipe_loket: '#filterTipe', status: '#filterStatus' },
    defaultSort: 'zona_layanan',
    defaultDir: 'asc',
    colCount: 6,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const zonaLabel = String(row.zona_layanan || '').replace('_', ' ');
        return `
            <tr>
                <td><strong>${esc(row.kode_loket)}</strong></td>
                <td>${esc(row.nama_loket)}</td>
                <td><span class="badge badge-info">${esc(zonaLabel)}</span></td>
                <td><span class="badge badge-warning">${esc(row.tipe_loket)}</span></td>
                <td><span class="badge ${row.status_buka ? 'badge-success' : 'badge-danger'}">${row.status_buka ? 'Buka' : 'Tutup'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.id)})">${row.status_buka ? 'Tutup' : 'Buka'}</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Loket Admisi';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('status_buka').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Loket Admisi';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('kode_loket').value = r.kode_loket;
    document.getElementById('nama_loket').value = r.nama_loket;
    document.getElementById('zona_layanan').value = r.zona_layanan;
    document.getElementById('tipe_loket').value = r.tipe_loket;
    document.getElementById('status_buka').checked = !!r.status_buka;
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
        kode_loket: document.getElementById('kode_loket').value,
        nama_loket: document.getElementById('nama_loket').value,
        zona_layanan: document.getElementById('zona_layanan').value,
        tipe_loket: document.getElementById('tipe_loket').value,
        status_buka: document.getElementById('status_buka').checked,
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
