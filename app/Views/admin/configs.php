<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel" id="configsPanel" data-api-url="<?= esc(base_url('api/admin/configs'), 'attr') ?>">
    <div class="card-header-blue">
        <span>Tabel Konfigurasi Sistem RS</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Konfigurasi</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari key, kategori, atau nilai konfigurasi...">
            <select id="filterGroup" class="select">
                <option value="">Semua Kategori</option>
                <option value="KOP_RS">KOP_RS (Kop Cetak Rumah Sakit)</option>
                <option value="JAM_LOKET">JAM_LOKET (Jam Loket per Hari)</option>
                <option value="OPERASIONAL">OPERASIONAL</option>
                <option value="BRIDGING">BRIDGING</option>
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
                    <th class="sortable" data-sort="kategori">Kategori ⇅</th>
                    <th class="sortable" data-sort="config_key">Key ⇅</th>
                    <th>Nilai (Value)</th>
                    <th class="sortable" data-sort="updated_at">Terakhir Diubah ⇅</th>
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
            <h3 id="modalTitle">Ubah Konfigurasi</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="config_key">Config Key *</label>
                        <input type="text" id="config_key" class="input" maxlength="100" required>
                    </div>
                    <div class="form-field">
                        <label for="kategori">Kategori *</label>
                        <select id="kategori" class="select" required>
                            <option value="KOP_RS">KOP_RS</option>
                            <option value="JAM_LOKET">JAM_LOKET</option>
                            <option value="OPERASIONAL">OPERASIONAL</option>
                            <option value="BRIDGING">BRIDGING</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="config_value">Nilai Konfigurasi *</label>
                        <textarea id="config_value" class="textarea" required></textarea>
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
const API_URL = document.getElementById('configsPanel').dataset.apiUrl;

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { kategori: '#filterGroup' },
    defaultSort: 'kategori',
    defaultDir: 'asc',
    colCount: 5,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const kat = row.kategori || row.config_group || 'OPERASIONAL';
        return `
            <tr>
                <td><span class="badge badge-info">${esc(kat)}</span></td>
                <td><code>${esc(row.config_key)}</code></td>
                <td><strong>${esc(row.config_value || '-')}</strong></td>
                <td style="font-size:12px;color:#64748b;">
                    ${esc(row.updated_at || '-')}
                    ${row.updated_by_username ? `<div>oleh ${esc(row.updated_by_username)}</div>` : ''}
                </td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                </td>
            </tr>
        `;
    }
});

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Konfigurasi';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('config_key').readOnly = false;
    document.getElementById('kategori').disabled = false;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Konfigurasi';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('config_key').value = r.config_key;
    document.getElementById('config_key').readOnly = true;
    document.getElementById('kategori').value = r.kategori || r.config_group || 'OPERASIONAL';
    document.getElementById('kategori').disabled = false;
    document.getElementById('config_value').value = r.config_value || '';
    document.getElementById('formModal').classList.add('open');
};

document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = id
        ? {
            kategori: document.getElementById('kategori').value,
            config_value: document.getElementById('config_value').value,
        }
        : {
            config_key: document.getElementById('config_key').value,
            kategori: document.getElementById('kategori').value,
            config_value: document.getElementById('config_value').value,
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
