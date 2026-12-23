<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card" style="margin-bottom:16px;" id="monitoringConfig"
     data-audit-url="<?= esc(base_url('api/admin/monitoring/audit-logs'), 'attr') ?>"
     data-bridging-url="<?= esc(base_url('api/admin/monitoring/bridging-logs'), 'attr') ?>">
    <div class="filter-group">
        <button type="button" class="btn btn-primary btn-sm" id="btnTabAudit" onclick="switchMonTab('audit')">Penelusuran AUDIT_LOGS (Diff JSON)</button>
        <button type="button" class="btn btn-outline btn-sm" id="btnTabBridging" onclick="switchMonTab('bridging')">Monitor BRIDGING_LOGS &amp; Retry</button>
    </div>
</div>

<!-- TAB AUDIT LOGS -->
<div class="card card-panel" id="panelAudit">
    <div class="card-header-blue"><span>Tabel AUDIT_LOGS</span></div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="auditSearch" class="input" placeholder="Cari aksi, tabel, username, IP...">
            <input type="date" id="auditTglMulai" class="input" value="<?= esc($today) ?>">
            <input type="date" id="auditTglSelesai" class="input" value="<?= esc($today) ?>">
            <select id="auditAksi" class="select">
                <option value="">Semua Aksi</option>
                <option value="INSERT">INSERT</option>
                <option value="UPDATE">UPDATE</option>
                <option value="CANCEL">CANCEL</option>
                <option value="MERGE">MERGE</option>
                <option value="LOGIN">LOGIN</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="created_at">Waktu ⇅</th>
                    <th>Pengguna &amp; IP</th>
                    <th class="sortable" data-sort="aksi">Aksi ⇅</th>
                    <th class="sortable" data-sort="nama_tabel">Tabel &amp; Record ID ⇅</th>
                    <th>Perubahan (Diff)</th>
                </tr>
            </thead>
            <tbody id="auditBody"></tbody>
        </table>
    </div>
    <div class="pagination-bar">
        <span id="auditMeta">Memuat...</span>
        <div class="pagination-controls">
            <button type="button" class="btn btn-outline btn-sm" id="auditPrev">← Sebelumnya</button>
            <button type="button" class="btn btn-outline btn-sm" id="auditNext">Berikutnya →</button>
        </div>
    </div>
    </div>
</div>

<!-- TAB BRIDGING LOGS -->
<div class="card card-panel" id="panelBridging" style="display:none;">
    <div class="card-header-blue">
        <span>Tabel BRIDGING_LOGS &amp; Retry</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" onclick="bridgeTable.reload()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg> Segarkan</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="bridgeSearch" class="input" placeholder="Cari kode booking, endpoint, error...">
            <select id="bridgeService" class="select">
                <option value="">Semua Service</option>
                <option value="VCLAIM">VCLAIM</option>
                <option value="ANTROL">ANTROL</option>
                <option value="SATUSEHAT">SATUSEHAT</option>
            </select>
            <select id="bridgeStatus" class="select">
                <option value="">Semua Status Retry</option>
                <option value="PENDING">PENDING</option>
                <option value="RESOLVED">RESOLVED</option>
                <option value="FAILED">FAILED</option>
                <option value="EXHAUSTED">EXHAUSTED</option>
                <option value="SUCCESS">SUCCESS</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="created_at">Waktu ⇅</th>
                    <th class="sortable" data-sort="service_name">Service &amp; Endpoint ⇅</th>
                    <th>Kode Booking</th>
                    <th class="sortable" data-sort="status_retry">Status Retry ⇅</th>
                    <th>Error Ter-masking</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="bridgeBody"></tbody>
        </table>
    </div>
    <div class="pagination-bar">
        <span id="bridgeMeta">Memuat...</span>
        <div class="pagination-controls">
            <button type="button" class="btn btn-outline btn-sm" id="bridgePrev">← Sebelumnya</button>
            <button type="button" class="btn btn-outline btn-sm" id="bridgeNext">Berikutnya →</button>
        </div>
    </div>
    </div>
</div>

<!-- Modal Diff Viewer -->
<div class="modal-backdrop" id="diffModal">
    <div class="modal" style="max-width:720px;">
        <div class="modal-header">
            <h3 id="diffTitle">Perbandingan Data Lama vs Data Baru</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeDiff()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div class="modal-body">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Field</th>
                            <th>Data Lama</th>
                            <th>Data Baru</th>
                        </tr>
                    </thead>
                    <tbody id="diffTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
const monCfg = document.getElementById('monitoringConfig').dataset;
const auditStore = new Map();

const auditTable = SimrsAdmin.createServerTable({
    endpoint: monCfg.auditUrl,
    tbodySelector: '#auditBody',
    metaSelector: '#auditMeta',
    prevSelector: '#auditPrev',
    nextSelector: '#auditNext',
    searchSelector: '#auditSearch',
    filterSelectors: {
        aksi: '#auditAksi',
        tgl_mulai: '#auditTglMulai',
        tgl_selesai: '#auditTglSelesai',
    },
    defaultSort: 'created_at',
    defaultDir: 'desc',
    colCount: 5,
    renderRow: (row) => {
        auditStore.set(Number(row.id), row);
        const changedCount = (row.diff_items || []).filter((d) => d.changed).length;
        return `
            <tr>
                <td style="font-size:12px;">${esc(row.created_at)}</td>
                <td>
                    <strong>${esc(row.username || 'SYSTEM')}</strong>
                    <div style="font-size:12px;color:#64748b;">IP: ${esc(row.ip_address || '-')}</div>
                </td>
                <td><span class="badge badge-info">${esc(row.aksi)}</span></td>
                <td><code>${esc(row.nama_tabel)}</code> #${esc(row.record_id || '-')}</td>
                <td>
                    <button type="button" class="btn btn-outline btn-sm" onclick="showDiff(${Number(row.id)})">
                        Lihat Diff (${changedCount} berubah)
                    </button>
                </td>
            </tr>
        `;
    }
});

const bridgeTable = SimrsAdmin.createServerTable({
    endpoint: monCfg.bridgingUrl,
    tbodySelector: '#bridgeBody',
    metaSelector: '#bridgeMeta',
    prevSelector: '#bridgePrev',
    nextSelector: '#bridgeNext',
    searchSelector: '#bridgeSearch',
    filterSelectors: {
        service_name: '#bridgeService',
        status: '#bridgeStatus',
    },
    defaultSort: 'created_at',
    defaultDir: 'desc',
    colCount: 6,
    renderRow: (row) => {
        const cls = ['SUCCESS', 'RESOLVED'].includes(row.status_retry) ? 'badge-success'
            : (row.status_retry === 'PENDING' ? 'badge-warning' : 'badge-danger');
        const canRetry = ['PENDING', 'FAILED', 'EXHAUSTED'].includes(row.status_retry);
        const attempts = Number(row.retry_attempts ?? row.retry_count ?? 0);
        return `
            <tr>
                <td style="font-size:12px;">${esc(row.created_at)}</td>
                <td>
                    <span class="badge badge-info">${esc(row.service_name)}</span>
                    <div style="font-size:12px;color:#64748b;">${esc(row.endpoint || '-')}</div>
                </td>
                <td><code>${esc(row.kode_booking || '-')}</code></td>
                <td>
                    <span class="badge ${cls}">${esc(row.status_retry)}</span>
                    <div style="font-size:11px;color:#64748b;">Percobaan: ${attempts}x</div>
                </td>
                <td style="font-size:12px;max-width:260px;">${esc(row.error_message || '-')}</td>
                <td>
                    ${canRetry ? `<button type="button" class="btn btn-warning btn-sm" onclick="retryBridging(${Number(row.id)})"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg> Kirim Ulang (Retry)</button>` : '-'}
                </td>
            </tr>
        `;
    }
});

window.showDiff = (id) => {
    const r = auditStore.get(id);
    if (!r) return;
    document.getElementById('diffTitle').textContent = `Diff Audit #${id} (${r.aksi} · ${r.nama_tabel})`;
    const items = r.diff_items || [];
    document.getElementById('diffTableBody').innerHTML = items.length === 0
        ? '<tr><td colspan="3" style="text-align:center;color:#64748b;">Tidak ada payload JSONB.</td></tr>'
        : items.map((d) => `
            <tr style="${d.changed ? 'background:#fefce8;' : ''}">
                <td><code>${esc(d.field)}</code></td>
                <td style="color:#991b1b;">${esc(d.old === null ? 'NULL' : JSON.stringify(d.old))}</td>
                <td style="color:#115e59;font-weight:${d.changed ? '700' : '400'};">${esc(d.new === null ? 'NULL' : JSON.stringify(d.new))}</td>
            </tr>
        `).join('');
    document.getElementById('diffModal').classList.add('open');
};

function closeDiff() {
    document.getElementById('diffModal').classList.remove('open');
}

window.retryBridging = async (id) => {
    try {
        const res = await SimrsAdmin.apiRequest(`${monCfg.bridgingUrl}/${id}/retry`, {
            method: 'POST',
            body: {}
        });
        SimrsAdmin.toast(res.message);
        bridgeTable.reload();
    } catch (err) {
        SimrsAdmin.toast(err.message, 'error');
    }
};

window.switchMonTab = (tab) => {
    document.getElementById('panelAudit').style.display = tab === 'audit' ? 'block' : 'none';
    document.getElementById('panelBridging').style.display = tab === 'bridging' ? 'block' : 'none';
    document.getElementById('btnTabAudit').className = tab === 'audit' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    document.getElementById('btnTabBridging').className = tab === 'bridging' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    if (tab === 'bridging') bridgeTable.reload();
};
</script>
<?= $this->endSection() ?>
