<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Master Penjamin</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Penjamin</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode atau nama penjamin...">
            <select id="filterJenis" class="select">
                <option value="">Semua Jenis</option>
                <option value="BPJS">BPJS</option>
                <option value="UMUM">UMUM</option>
                <option value="ASURANSI">ASURANSI</option>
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
                    <th class="sortable" data-sort="kode_penjamin">Kode ⇅</th>
                    <th class="sortable" data-sort="nama_penjamin">Nama Penjamin ⇅</th>
                    <th class="sortable" data-sort="jenis_penjamin">Jenis ⇅</th>
                    <th class="sortable" data-sort="batas_hari_daftar">Batas Hari Daftar ⇅</th>
                    <th>Integrasi BPJS</th>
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
            <h3 id="modalTitle">Tambah Penjamin</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeModal()">✕</button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="kode_penjamin">Kode Penjamin *</label>
                        <input type="text" id="kode_penjamin" class="input" maxlength="20" required>
                    </div>
                    <div class="form-field">
                        <label for="jenis_penjamin">Jenis Penjamin *</label>
                        <select id="jenis_penjamin" class="select" required>
                            <option value="BPJS">BPJS (Default H-30)</option>
                            <option value="UMUM">UMUM (Default H-5)</option>
                            <option value="ASURANSI">ASURANSI (Default H-5)</option>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="nama_penjamin">Nama Penjamin *</label>
                        <input type="text" id="nama_penjamin" class="input" maxlength="100" required>
                    </div>
                    <div class="form-field">
                        <label for="batas_hari_daftar">Batas Hari Daftar (H-N) *</label>
                        <input type="number" id="batas_hari_daftar" class="input" min="0" max="365" value="5" required>
                    </div>
                    <div class="form-field">
                        <label>Integrasi &amp; Status</label>
                        <div class="checkbox-row">
                            <input type="checkbox" id="is_vclaim"> <label for="is_vclaim" style="margin:0;">Wajib VClaim</label>
                            <input type="checkbox" id="is_antrol" style="margin-left:10px;"> <label for="is_antrol" style="margin:0;">Kirim Antrol</label>
                        </div>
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

const table = SimrsAdmin.createServerTable({
    endpoint: '<?= base_url('api/admin/penjamin') ?>',
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { jenis_penjamin: '#filterJenis', status: '#filterStatus' },
    defaultSort: 'id',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const bridging = [
            row.is_vclaim ? '<span class="badge badge-info">VClaim</span>' : '',
            row.is_antrol ? '<span class="badge badge-warning">Antrol</span>' : ''
        ].filter(Boolean).join(' ') || '<span class="badge badge-muted">Non-Bridging</span>';

        return `
            <tr>
                <td><strong>${esc(row.kode_penjamin)}</strong></td>
                <td>${esc(row.nama_penjamin)}</td>
                <td><span class="badge badge-muted">${esc(row.jenis_penjamin)}</span></td>
                <td><strong>H-${esc(row.batas_hari_daftar)}</strong></td>
                <td>${bridging}</td>
                <td><span class="badge ${row.status_aktif ? 'badge-success' : 'badge-danger'}">${row.status_aktif ? 'Aktif' : 'Nonaktif'}</span></td>
                <td>
                    <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                    <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.id)})">${row.status_aktif ? 'Nonaktifkan' : 'Aktifkan'}</button>
                </td>
            </tr>
        `;
    }
});

document.getElementById('jenis_penjamin').addEventListener('change', (e) => {
    if (document.getElementById('fieldId').value === '') {
        const isBpjs = e.target.value === 'BPJS';
        document.getElementById('batas_hari_daftar').value = isBpjs ? 30 : 5;
        document.getElementById('is_vclaim').checked = isBpjs;
        document.getElementById('is_antrol').checked = isBpjs;
    }
});

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', () => {
    document.getElementById('modalTitle').textContent = 'Tambah Penjamin';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('batas_hari_daftar').value = 30;
    document.getElementById('is_vclaim').checked = true;
    document.getElementById('is_antrol').checked = true;
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Penjamin';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('kode_penjamin').value = r.kode_penjamin;
    document.getElementById('nama_penjamin').value = r.nama_penjamin;
    document.getElementById('jenis_penjamin').value = r.jenis_penjamin;
    document.getElementById('batas_hari_daftar').value = r.batas_hari_daftar;
    document.getElementById('is_vclaim').checked = !!r.is_vclaim;
    document.getElementById('is_antrol').checked = !!r.is_antrol;
    document.getElementById('status_aktif').checked = !!r.status_aktif;
    document.getElementById('formModal').classList.add('open');
};

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/admin/penjamin') ?>/${id}/status`, { method: 'PATCH', body: {} });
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
        kode_penjamin: document.getElementById('kode_penjamin').value,
        nama_penjamin: document.getElementById('nama_penjamin').value,
        jenis_penjamin: document.getElementById('jenis_penjamin').value,
        batas_hari_daftar: document.getElementById('batas_hari_daftar').value,
        is_vclaim: document.getElementById('is_vclaim').checked,
        is_antrol: document.getElementById('is_antrol').checked,
        status_aktif: document.getElementById('status_aktif').checked,
    };
    try {
        const url = id ? `<?= base_url('api/admin/penjamin') ?>/${id}` : '<?= base_url('api/admin/penjamin') ?>';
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
