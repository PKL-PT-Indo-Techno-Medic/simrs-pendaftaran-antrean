<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Konfigurasi Sistem RS</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Konfigurasi</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari key, label, atau nilai konfigurasi...">
            <select id="filterGroup" class="select">
                <option value="">Semua Grup</option>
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
                    <th class="sortable" data-sort="config_group">Grup ⇅</th>
                    <th class="sortable" data-sort="config_key">Key ⇅</th>
                    <th class="sortable" data-sort="config_label">Label &amp; Deskripsi ⇅</th>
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
            <button type="button" class="btn btn-outline btn-sm" onclick="closeModal()">✕</button>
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
                        <label for="config_group">Grup *</label>
                        <select id="config_group" class="select" required>
                            <option value="KOP_RS">KOP_RS</option>
                            <option value="JAM_LOKET">JAM_LOKET</option>
                            <option value="OPERASIONAL">OPERASIONAL</option>
                            <option value="BRIDGING">BRIDGING</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="config_label">Label *</label>
                        <input type="text" id="config_label" class="input" maxlength="150" required>
                    </div>
                    <div class="form-field">
                        <label for="value_type">Tipe Nilai</label>
                        <select id="value_type" class="select">
                            <option value="string">string</option>
                            <option value="text">text</option>
                            <option value="integer">integer</option>
                            <option value="boolean">boolean</option>
                            <option value="time">time</option>
                            <option value="json">json</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="config_value">Nilai Konfigurasi *</label>
                        <textarea id="config_value" class="textarea" required></textarea>
                    </div>
                    <div class="form-field full">
                        <label for="deskripsi">Deskripsi</label>
                        <input type="text" id="deskripsi" class="input" maxlength="255">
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

const table = SimrsAdmin.createServerTable({
    endpoint: '<?= base_url('api/admin/configs') ?>',
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { config_group: '#filterGroup' },
    defaultSort: 'config_group',
    defaultDir: 'asc',
    colCount: 6,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        return `
            <tr>
                <td><span class="badge badge-info">${esc(row.config_group)}</span></td>
                <td><code>${esc(row.config_key)}</code></td>
                <td>
                    <div><strong>${esc(row.config_label)}</strong></div>
                    <div style="font-size:12px;color:#64748b;">${esc(row.deskripsi || '')}</div>
                </td>
                <td><strong>${esc(row.config_value || '-')}</strong></td>
                <td style="font-size:12px;color:#64748b;">
                    ${esc(row.updated_at || '-')}
                    ${row.updated_by_username ? `<div>oleh ${esc(row.updated_by_username)}</div>` : ''}
                </td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})" ${row.is_editable ? '' : 'disabled'}>Ubah</button>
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
    document.getElementById('config_group').disabled = false;
    document.getElementById('value_type').disabled = false;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Konfigurasi';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('config_key').value = r.config_key;
    document.getElementById('config_key').readOnly = true;
    document.getElementById('config_group').value = r.config_group;
    document.getElementById('config_group').disabled = true;
    document.getElementById('config_label').value = r.config_label;
    document.getElementById('value_type').value = r.value_type;
    document.getElementById('value_type').disabled = true;
    document.getElementById('config_value').value = r.config_value || '';
    document.getElementById('deskripsi').value = r.deskripsi || '';
    document.getElementById('formModal').classList.add('open');
};

document.getElementById('entityForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('fieldId').value;
    const body = id
        ? {
            config_label: document.getElementById('config_label').value,
            config_value: document.getElementById('config_value').value,
            deskripsi: document.getElementById('deskripsi').value,
        }
        : {
            config_key: document.getElementById('config_key').value,
            config_group: document.getElementById('config_group').value,
            config_label: document.getElementById('config_label').value,
            value_type: document.getElementById('value_type').value,
            config_value: document.getElementById('config_value').value,
            deskripsi: document.getElementById('deskripsi').value,
        };
    try {
        const url = id ? `<?= base_url('api/admin/configs') ?>/${id}` : '<?= base_url('api/admin/configs') ?>';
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
