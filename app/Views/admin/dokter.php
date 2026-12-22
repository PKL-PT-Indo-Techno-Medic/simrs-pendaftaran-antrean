<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Master Dokter</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Dokter</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari kode, nama dokter, HFIS, IHS, SIP...">
            <select id="filterPoli" class="select">
                <option value="">Semua Poliklinik</option>
                <?php foreach ($poliOptions as $p): ?>
                    <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?> (Zona <?= esc((string) $p['zona_layanan']) ?>)</option>
                <?php endforeach; ?>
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
                    <th class="sortable" data-sort="kode_dokter">Kode ⇅</th>
                    <th class="sortable" data-sort="nama_dokter">Nama Dokter ⇅</th>
                    <th>Poliklinik Utama</th>
                    <th>HFIS / IHS Practitioner</th>
                    <th>No. SIP</th>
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
            <h3 id="modalTitle">Tambah Dokter</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeModal()">✕</button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field">
                        <label for="kode_dokter">Kode Dokter *</label>
                        <input type="text" id="kode_dokter" class="input" maxlength="20" required>
                    </div>
                    <div class="form-field">
                        <label for="poliklinik_id">Poliklinik Utama</label>
                        <select id="poliklinik_id" class="select">
                            <option value="">-- Pilih Poliklinik --</option>
                            <?php foreach ($poliOptions as $p): ?>
                                <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="nama_dokter">Nama Dokter (beserta gelar) *</label>
                        <input type="text" id="nama_dokter" class="input" maxlength="150" required>
                    </div>
                    <div class="form-field">
                        <label for="spesialisasi">Spesialisasi</label>
                        <input type="text" id="spesialisasi" class="input" maxlength="100">
                    </div>
                    <div class="form-field">
                        <label for="no_sip">Nomor SIP</label>
                        <input type="text" id="no_sip" class="input" maxlength="80">
                    </div>
                    <div class="form-field">
                        <label for="kode_bpjs_hfis">Kode Dokter BPJS HFIS</label>
                        <input type="text" id="kode_bpjs_hfis" class="input" maxlength="30">
                    </div>
                    <div class="form-field">
                        <label for="ihs_practitioner_id">SATUSEHAT IHS Practitioner ID</label>
                        <input type="text" id="ihs_practitioner_id" class="input" maxlength="64">
                    </div>
                    <div class="form-field full">
                        <div class="checkbox-row">
                            <input type="checkbox" id="status_aktif" checked> <label for="status_aktif" style="margin:0;">Dokter Aktif</label>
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
    endpoint: '<?= base_url('api/admin/dokter') ?>',
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { poli_id: '#filterPoli', status: '#filterStatus' },
    defaultSort: 'nama_dokter',
    defaultDir: 'asc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        return `
            <tr>
                <td><strong>${esc(row.kode_dokter)}</strong></td>
                <td>
                    <div><strong>${esc(row.nama_dokter)}</strong></div>
                    <div style="font-size:12px;color:#64748b;">${esc(row.spesialisasi || '-')}</div>
                </td>
                <td>${row.nama_poli ? `${esc(row.nama_poli)} <span class="badge badge-info">Z${esc(row.zona_layanan)}</span>` : '-'}</td>
                <td>
                    <div>HFIS: <code>${esc(row.kode_bpjs_hfis || '-')}</code></div>
                    <div style="font-size:12px;color:#64748b;">IHS: ${esc(row.ihs_practitioner_id || '-')}</div>
                </td>
                <td>${esc(row.no_sip || '-')}</td>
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
    document.getElementById('modalTitle').textContent = 'Tambah Dokter';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Dokter';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('kode_dokter').value = r.kode_dokter;
    document.getElementById('nama_dokter').value = r.nama_dokter;
    document.getElementById('spesialisasi').value = r.spesialisasi || '';
    document.getElementById('poliklinik_id').value = r.poliklinik_id || '';
    document.getElementById('kode_bpjs_hfis').value = r.kode_bpjs_hfis || '';
    document.getElementById('ihs_practitioner_id').value = r.ihs_practitioner_id || '';
    document.getElementById('no_sip').value = r.no_sip || '';
    document.getElementById('status_aktif').checked = !!r.status_aktif;
    document.getElementById('formModal').classList.add('open');
};

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/admin/dokter') ?>/${id}/status`, { method: 'PATCH', body: {} });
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
        kode_dokter: document.getElementById('kode_dokter').value,
        nama_dokter: document.getElementById('nama_dokter').value,
        spesialisasi: document.getElementById('spesialisasi').value,
        poliklinik_id: document.getElementById('poliklinik_id').value || null,
        kode_bpjs_hfis: document.getElementById('kode_bpjs_hfis').value,
        ihs_practitioner_id: document.getElementById('ihs_practitioner_id').value,
        no_sip: document.getElementById('no_sip').value,
        status_aktif: document.getElementById('status_aktif').checked,
    };
    try {
        const url = id ? `<?= base_url('api/admin/dokter') ?>/${id}` : '<?= base_url('api/admin/dokter') ?>';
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
