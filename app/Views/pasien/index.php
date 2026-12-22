<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="patient-layout-shell">
<!-- Pencarian Instan (<500 ms) -->
<div class="card patient-card-pad" style="margin-bottom:18px;">
    <div class="patient-header-row" style="margin-bottom:10px;">
        <div>
            <h3 style="margin:0;">Pencarian Instan Pasien (&lt;500 ms)</h3>
            <span style="font-size:12px;color:#64748b;">Ketik No. RM, NIK, No. BPJS, atau Nama Lengkap</span>
        </div>
        <div class="patient-action-group">
            <span id="searchLatencyBadge" class="badge badge-muted">Siap mencari</span>
            <button type="button" class="btn btn-warning" id="btnMergeOpen">⇄ Merge No. RM (Dev 1)</button>
            <button type="button" class="btn btn-primary" id="btnAdd">+ Pasien Baru (Loket)</button>
        </div>
    </div>

    <input type="text" id="instantSearchBox" class="input" style="width:100%;" placeholder="Contoh: RM-202612-0001, 340201..., 000123..., atau Siti Aminah">
    <div id="instantSearchResults" style="margin-top:10px;"></div>
</div>

<!-- Tabel Daftar Pasien Server-Side Pagination -->
<div class="card card-panel">
    <div class="card-header-blue">
        <span>Tabel Pasien</span>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Filter tabel (No. RM / NIK / BPJS / Nama)...">
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="AKTIF">AKTIF</option>
                <option value="MERGED">MERGED</option>
                <option value="NONAKTIF">NONAKTIF</option>
            </select>
            <select id="filterDarurat" class="select">
                <option value="">Semua Kategori NIK</option>
                <option value="0">Pasien Reguler (Dengan NIK)</option>
                <option value="1">Darurat / Bayi (Tanpa NIK)</option>
            </select>
            <select id="perPageSelect" class="select">
                <option value="10">10 / hal</option>
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
            </select>
        </div>
    </div>

    <div class="table-wrap patient-scroll-x">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="no_rm">No. RM ⇅</th>
                    <th class="sortable" data-sort="nama_lengkap">Nama Pasien ⇅</th>
                    <th>NIK / No. BPJS</th>
                    <th class="sortable" data-sort="tgl_lahir">TTL &amp; Gender ⇅</th>
                    <th>Kontak</th>
                    <th class="sortable" data-sort="status_pasien">Status ⇅</th>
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

<!-- Modal Tambah/Ubah Pasien -->
<div class="modal-backdrop" id="formModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="modalTitle">Pendaftaran Pasien Baru</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeModal()">✕</button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid patient-form-grid">
                    <div class="form-field">
                        <label for="no_rm_preview">No. RM (Otomatis)</label>
                        <input type="text" id="no_rm_preview" class="input" readonly>
                    </div>
                    <div class="form-field">
                        <label>Kategori Khusus</label>
                        <div class="checkbox-row">
                            <input type="checkbox" id="is_darurat_bayi">
                            <label for="is_darurat_bayi" style="margin:0;">Darurat / IGD / Bayi (NIK = NULL)</label>
                        </div>
                    </div>
                    <div class="form-field">
                        <label for="nik">NIK (16 digit) <span id="nikReqMark">*</span></label>
                        <input type="text" id="nik" class="input" maxlength="16" pattern="\d{16}" placeholder="16 digit NIK">
                    </div>
                    <div class="form-field">
                        <label for="no_bpjs">No. Kartu BPJS</label>
                        <input type="text" id="no_bpjs" class="input" maxlength="20" placeholder="13 digit No. BPJS">
                    </div>
                    <div class="form-field full patient-form-full">
                        <label for="nama_lengkap">Nama Lengkap Pasien *</label>
                        <input type="text" id="nama_lengkap" class="input" maxlength="150" required>
                    </div>
                    <div class="form-field">
                        <label for="tempat_lahir">Tempat Lahir</label>
                        <input type="text" id="tempat_lahir" class="input" maxlength="100">
                    </div>
                    <div class="form-field">
                        <label for="tgl_lahir">Tanggal Lahir</label>
                        <input type="date" id="tgl_lahir" class="input">
                    </div>
                    <div class="form-field">
                        <label for="jenis_kelamin">Jenis Kelamin *</label>
                        <select id="jenis_kelamin" class="select" required>
                            <option value="L">Laki-laki (L)</option>
                            <option value="P">Perempuan (P)</option>
                            <option value="U">Tidak Diketahui / Bayi (U)</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="no_hp">No. HP / WhatsApp</label>
                        <input type="text" id="no_hp" class="input" maxlength="20">
                    </div>
                    <div class="form-field full patient-form-full">
                        <label for="alamat">Alamat Lengkap</label>
                        <textarea id="alamat" class="textarea"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer patient-action-group">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Pasien</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Pemicu Merge Pasien (Memanggil Endpoint Resmi Dev 1) -->
<div class="modal-backdrop" id="mergeModal">
    <div class="modal">
        <div class="modal-header">
            <h3>Merge No. RM Ganda (Endpoint Subsistem A / Dev 1)</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeMergeModal()">✕</button>
        </div>
        <form id="mergeForm">
            <div class="modal-body">
                <div class="alert alert-success" style="margin-bottom:12px;">
                    Penggabungan rekam medis diproses secara atomik oleh <strong>Service Merge Pasien (Dev 1)</strong> tanpa penghapusan fisik (status sumber diubah menjadi <code>MERGED</code> dengan <code>merged_to_id</code>).
                </div>
                <div class="form-field">
                    <label for="mergeSourceQuery">1. Cari Pasien Sumber / Duplikat (mis. pasien darurat tanpa NIK) *</label>
                    <input type="text" id="mergeSourceQuery" class="input" placeholder="Ketik No. RM atau Nama...">
                    <select id="mergeSourceId" class="select" required style="margin-top:6px;">
                        <option value="">-- Pilih No. RM Sumber --</option>
                    </select>
                </div>
                <div class="form-field">
                    <label for="mergeTargetQuery">2. Cari Pasien Target / Utama (No. RM Permanen) *</label>
                    <input type="text" id="mergeTargetQuery" class="input" placeholder="Ketik No. RM, NIK, atau Nama...">
                    <select id="mergeTargetId" class="select" required style="margin-top:6px;">
                        <option value="">-- Pilih No. RM Target --</option>
                    </select>
                </div>
                <div class="form-field">
                    <label for="mergeReason">Alasan Penggabungan *</label>
                    <input type="text" id="mergeReason" class="input" required placeholder="Misal: Pasien IGD tanpa KTP digabung ke No. RM utama">
                </div>
            </div>
            <div class="modal-footer patient-action-group">
                <button type="button" class="btn btn-outline" onclick="closeMergeModal()">Batal</button>
                <button type="submit" class="btn btn-warning">Kirim Permintaan Merge</button>
            </div>
        </form>
    </div>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const rowStore = new Map();
const esc = SimrsAdmin.escapeHtml;

const table = SimrsAdmin.createServerTable({
    endpoint: '<?= base_url('api/pasien') ?>',
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: { status: '#filterStatus', is_darurat_bayi: '#filterDarurat' },
    defaultSort: 'created_at',
    defaultDir: 'desc',
    colCount: 7,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const badgeCls = row.status_pasien === 'AKTIF' ? 'badge-success' : (row.status_pasien === 'MERGED' ? 'badge-warning' : 'badge-danger');
        return `
            <tr>
                <td>
                    <strong>${esc(row.no_rm)}</strong>
                    ${row.is_darurat_bayi ? '<div><span class="badge badge-warning">Darurat/Bayi</span></div>' : ''}
                </td>
                <td>${esc(row.nama_lengkap)}</td>
                <td>
                    <div>NIK: <code>${esc(row.nik || 'NULL')}</code></div>
                    <div style="font-size:12px;color:#64748b;">BPJS: ${esc(row.no_bpjs || '-')}</div>
                </td>
                <td>
                    <div>${esc(row.tempat_lahir || '-')}, ${esc(row.tgl_lahir || '-')}</div>
                    <div style="font-size:12px;color:#64748b;">Gender: ${esc(row.jenis_kelamin)}</div>
                </td>
                <td>${esc(row.no_hp || '-')}</td>
                <td><span class="badge ${badgeCls}">${esc(row.status_pasien)}</span></td>
                <td>
                    ${row.status_pasien === 'MERGED' ? '<span style="font-size:12px;color:#64748b;">Terkunci</span>' : `
                        <button class="btn btn-outline btn-sm" onclick="editRow(${Number(row.id)})">Ubah</button>
                        <button class="btn btn-outline btn-sm" onclick="toggleRow(${Number(row.id)})">${row.status_pasien === 'AKTIF' ? 'Nonaktifkan' : 'Aktifkan'}</button>
                    `}
                </td>
            </tr>
        `;
    }
});

// Pencarian Instan (<500 ms) via AJAX
let instantTimer = null;
document.getElementById('instantSearchBox').addEventListener('input', (e) => {
    const q = e.target.value.trim();
    const box = document.getElementById('instantSearchResults');
    const badge = document.getElementById('searchLatencyBadge');
    clearTimeout(instantTimer);

    if (q.length < 2) {
        box.innerHTML = '';
        badge.textContent = 'Siap mencari';
        badge.className = 'badge badge-muted';
        return;
    }

    instantTimer = setTimeout(async () => {
        const t0 = performance.now();
        try {
            const res = await SimrsAdmin.apiRequest(`<?= base_url('api/pasien/search') ?>?q=${encodeURIComponent(q)}&limit=8`);
            const ms = Math.round((performance.now() - t0) * 10) / 10;
            badge.textContent = `${res.data.length} hasil (${ms} ms)`;
            badge.className = ms < 500 ? 'badge badge-success' : 'badge badge-warning';

            if (res.data.length === 0) {
                box.innerHTML = '<div style="font-size:13px;color:#64748b;">Pasien tidak ditemukan. Gunakan tombol "+ Pasien Baru (Loket)" jika pasien belum memiliki No. RM.</div>';
                return;
            }

            box.innerHTML = res.data.map((p) => `
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:6px;background:#f8fafc;">
                    <div>
                        <strong>${esc(p.no_rm)}</strong> — ${esc(p.nama_lengkap)}
                        <span style="font-size:12px;color:#475569;margin-left:8px;">NIK: ${esc(p.nik || 'NULL')} · BPJS: ${esc(p.no_bpjs || '-')}</span>
                    </div>
                    <span class="badge badge-info">${esc(p.status_pasien)}</span>
                </div>
            `).join('');
        } catch (err) {
            badge.textContent = 'Error';
            badge.className = 'badge badge-danger';
        }
    }, 180);
});

function syncDaruratNikState() {
    const isDarurat = document.getElementById('is_darurat_bayi').checked;
    const nikInput = document.getElementById('nik');
    const mark = document.getElementById('nikReqMark');
    nikInput.required = !isDarurat;
    mark.textContent = isDarurat ? '(Opsional)' : '*';
    if (isDarurat && nikInput.value.trim() === '') {
        nikInput.placeholder = 'Boleh dikosongkan (NULL)';
    } else {
        nikInput.placeholder = '16 digit NIK';
    }
}
document.getElementById('is_darurat_bayi').addEventListener('change', syncDaruratNikState);

function closeModal() {
    document.getElementById('formModal').classList.remove('open');
}

document.getElementById('btnAdd').addEventListener('click', async () => {
    document.getElementById('modalTitle').textContent = 'Pendaftaran Pasien Baru (Loket)';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('is_darurat_bayi').checked = false;
    syncDaruratNikState();
    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/pasien/next-no-rm') ?>');
        document.getElementById('no_rm_preview').value = res.no_rm || 'Otomatis';
    } catch {
        document.getElementById('no_rm_preview').value = 'Otomatis saat disimpan';
    }
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Data Pasien';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('no_rm_preview').value = r.no_rm;
    document.getElementById('is_darurat_bayi').checked = !!r.is_darurat_bayi;
    document.getElementById('nik').value = r.nik || '';
    document.getElementById('no_bpjs').value = r.no_bpjs || '';
    document.getElementById('nama_lengkap').value = r.nama_lengkap;
    document.getElementById('tempat_lahir').value = r.tempat_lahir || '';
    document.getElementById('tgl_lahir').value = r.tgl_lahir || '';
    document.getElementById('jenis_kelamin').value = r.jenis_kelamin || 'U';
    document.getElementById('no_hp').value = r.no_hp || '';
    document.getElementById('alamat').value = r.alamat || '';
    syncDaruratNikState();
    document.getElementById('formModal').classList.add('open');
};

window.toggleRow = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/pasien') ?>/${id}/status`, { method: 'PATCH', body: {} });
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
        is_darurat_bayi: document.getElementById('is_darurat_bayi').checked,
        nik: document.getElementById('nik').value,
        no_bpjs: document.getElementById('no_bpjs').value,
        nama_lengkap: document.getElementById('nama_lengkap').value,
        tempat_lahir: document.getElementById('tempat_lahir').value,
        tgl_lahir: document.getElementById('tgl_lahir').value,
        jenis_kelamin: document.getElementById('jenis_kelamin').value,
        no_hp: document.getElementById('no_hp').value,
        alamat: document.getElementById('alamat').value,
    };
    try {
        const url = id ? `<?= base_url('api/pasien') ?>/${id}` : '<?= base_url('api/pasien') ?>';
        const res = await SimrsAdmin.apiRequest(url, { method: id ? 'PUT' : 'POST', body });
        SimrsAdmin.toast(res.message);
        closeModal();
        table.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
});

// Merge Pasien Modal -> memanggil endpoint resmi Subsistem A (Dev 1)
function closeMergeModal() {
    document.getElementById('mergeModal').classList.remove('open');
}

async function populateMergeSelect(queryInputId, selectId) {
    const q = document.getElementById(queryInputId).value.trim();
    if (q.length < 2) return;
    try {
        const res = await SimrsAdmin.apiRequest(`<?= base_url('api/pasien/search') ?>?q=${encodeURIComponent(q)}&limit=10`);
        const sel = document.getElementById(selectId);
        sel.innerHTML = '<option value="">-- Pilih Pasien --</option>' + res.data.map((p) =>
            `<option value="${Number(p.id)}">${esc(p.no_rm)} — ${esc(p.nama_lengkap)} (NIK: ${esc(p.nik || 'NULL')})</option>`
        ).join('');
    } catch {
        // ignore transient search error
    }
}

document.getElementById('mergeSourceQuery').addEventListener('input', () => populateMergeSelect('mergeSourceQuery', 'mergeSourceId'));
document.getElementById('mergeTargetQuery').addEventListener('input', () => populateMergeSelect('mergeTargetQuery', 'mergeTargetId'));

document.getElementById('btnMergeOpen').addEventListener('click', () => {
    document.getElementById('mergeForm').reset();
    document.getElementById('mergeModal').classList.add('open');
});

document.getElementById('mergeForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const sourceId = document.getElementById('mergeSourceId').value;
    const targetId = document.getElementById('mergeTargetId').value;
    const reason = document.getElementById('mergeReason').value.trim();

    if (!sourceId || !targetId || sourceId === targetId) {
        SimrsAdmin.toast('Pilih dua No. RM yang berbeda untuk digabungkan.', 'error');
        return;
    }

    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/core/pasien/merge') ?>', {
            method: 'POST',
            body: {
                source_pasien_id: Number(sourceId),
                target_pasien_id: Number(targetId),
                alasan: reason,
            }
        });
        SimrsAdmin.toast(res.message || 'Merge pasien berhasil diproses.');
        closeMergeModal();
        table.reload();
    } catch (err) {
        const msg = err.status === 404
            ? 'Endpoint Merge Pasien (/api/core/pasien/merge) milik Subsistem A (Dev 1) belum aktif pada siklus ini.'
            : err.message;
        SimrsAdmin.toast(msg, 'error');
    }
});
</script>
<?= $this->endSection() ?>
