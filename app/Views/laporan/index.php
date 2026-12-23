<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<div class="card" style="margin-bottom:16px;" id="laporanConfig"
     data-kunjungan-url="<?= esc(base_url('api/laporan/kunjungan'), 'attr') ?>"
     data-task-url="<?= esc(base_url('api/laporan/task-compliance'), 'attr') ?>"
     data-rekap-url="<?= esc(base_url('api/laporan/rekap'), 'attr') ?>"
     data-export-url="<?= esc(base_url('api/laporan/export'), 'attr') ?>"
     data-thermal-base-url="<?= esc(base_url('cetak/thermal'), 'attr') ?>"
     data-sep-base-url="<?= esc(base_url('cetak/sep'), 'attr') ?>">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari Kode Booking, No. Rawat, No. RM, Nama...">
            <input type="date" id="filterTglMulai" class="input" value="<?= esc($today) ?>">
            <input type="date" id="filterTglSelesai" class="input" value="<?= esc($today) ?>">
            <select id="filterZona" class="select">
                <option value="">Semua Zona</option>
                <option value="1">Zona 1</option>
                <option value="2">Zona 2</option>
            </select>
            <select id="filterPoli" class="select">
                <option value="">Semua Poliklinik</option>
                <?php foreach ($poliOptions as $p): ?>
                    <option value="<?= esc((string) $p['id']) ?>"><?= esc($p['nama_poli']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterDokter" class="select">
                <option value="">Semua Dokter</option>
                <?php foreach ($dokterOptions as $d): ?>
                    <option value="<?= esc((string) $d['id']) ?>"><?= esc($d['nama_dokter']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterPenjamin" class="select">
                <option value="">Semua Penjamin</option>
                <?php foreach ($penjaminOptions as $pen): ?>
                    <option value="<?= esc((string) $pen['id']) ?>"><?= esc($pen['nama_penjamin']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterKanal" class="select">
                <option value="">Semua Kanal</option>
                <option value="EPASIEN">EPASIEN</option>
                <option value="MJKN">MJKN</option>
                <option value="APM">APM</option>
                <option value="LOKET">LOKET</option>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="BOOKED">BOOKED</option>
                <option value="CHECKED_IN">CHECKED_IN</option>
                <option value="PENDING_BRIDGING">PENDING_BRIDGING</option>
                <option value="DIPANGGIL">DIPANGGIL</option>
                <option value="SELESAI">SELESAI</option>
                <option value="BATAL">BATAL</option>
            </select>
            <select id="perPageSelect" class="select">
                <option value="20" selected>20 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
            </select>
        </div>

        <div class="filter-group">
            <button type="button" class="btn btn-outline" id="btnExportCsv"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Export CSV</button>
            <button type="button" class="btn btn-primary" id="btnExportPdf"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Export PDF</button>
        </div>
    </div>

    <div class="filter-group" style="border-top:1px solid #e2e8f0;padding-top:12px;">
        <button type="button" class="btn btn-primary btn-sm" id="tabBtnKunjungan" onclick="switchTab('kunjungan')">Riwayat Kunjungan Harian</button>
        <button type="button" class="btn btn-outline btn-sm" id="tabBtnTask" onclick="switchTab('task')">Kepatuhan Waktu Tunggu Task ID</button>
        <button type="button" class="btn btn-outline btn-sm" id="tabBtnRekap" onclick="switchTab('rekap')">Rekap Agregasi</button>
        <a href="<?= base_url('cetak/thermal/PREVIEW-001?width=80') ?>" target="_blank" class="btn btn-outline btn-sm" style="margin-left:auto;">Preview Struk Thermal 80mm <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg></a>
        <a href="<?= base_url('cetak/sep/SEP-PREVIEW-001?paper=A5') ?>" target="_blank" class="btn btn-outline btn-sm">Preview SEP A5 <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg></a>
    </div>
</div>

<!-- TAB 1: KUNJUNGAN HARIAN -->
<div class="card card-panel" id="tabKunjungan">
    <div class="card-header-blue"><span>Tabel Kunjungan Harian</span></div>
    <div class="card-panel-body">
    <div id="kunjunganNotice" class="alert alert-success" style="display:none;"></div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="tgl_periksa">Tanggal ⇅</th>
                    <th class="sortable" data-sort="kode_booking">Booking &amp; No. Rawat ⇅</th>
                    <th>Pasien (Masked)</th>
                    <th>Poli &amp; Dokter</th>
                    <th>Kanal &amp; Penjamin</th>
                    <th class="sortable" data-sort="status_antrean">Status ⇅</th>
                    <th>Cetak</th>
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

<!-- TAB 2: KEPATUHAN TASK ID -->
<div class="card card-panel" id="tabTask" style="display:none;">
    <div class="card-header-blue"><span>Rekap Kepatuhan Waktu Tunggu Task ID</span></div>
    <div class="card-panel-body">
    <div id="taskNotice" class="alert alert-success" style="display:none;"></div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kode Booking</th>
                    <th>Pasien &amp; Poli</th>
                    <th>Kanal</th>
                    <th>T1→T2 (Menit)</th>
                    <th>T2→T3 (Menit)</th>
                    <th>T3→T4 (Menit)</th>
                    <th>Urutan Monotonik</th>
                </tr>
            </thead>
            <tbody id="taskBody"></tbody>
        </table>
    </div>
    <div class="pagination-bar">
        <span id="taskMetaInfo">Memuat...</span>
        <div class="pagination-controls">
            <button type="button" class="btn btn-outline btn-sm" id="taskPrev">← Sebelumnya</button>
            <button type="button" class="btn btn-outline btn-sm" id="taskNext">Berikutnya →</button>
        </div>
    </div>
    </div>
</div>

<!-- TAB 3: REKAP AGREGASI -->
<div class="card card-panel" id="tabRekap" style="display:none;">
    <div class="card-header-blue"><span>Rekap Agregasi Kunjungan</span></div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <label for="rekapDimension" style="font-weight:600;">Kelompokkan Berdasarkan:</label>
            <select id="rekapDimension" class="select">
                <option value="poli">Per Poliklinik</option>
                <option value="dokter">Per Dokter</option>
                <option value="zona">Per Zona Layanan</option>
                <option value="kanal">Per Kanal (EPASIEN/MJKN/APM/LOKET)</option>
                <option value="penjamin">Per Penjamin</option>
            </select>
            <button type="button" class="btn btn-outline btn-sm" onclick="loadRekap()">Muat Rekap</button>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama / Dimensi</th>
                    <th>Total Kunjungan</th>
                    <th>Booked</th>
                    <th>Hadir / Selesai</th>
                    <th>Pending Bridging</th>
                    <th>Batal</th>
                </tr>
            </thead>
            <tbody id="rekapBody"></tbody>
        </table>
    </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const esc = SimrsAdmin.escapeHtml;
const lapCfg = document.getElementById('laporanConfig').dataset;

const table = SimrsAdmin.createServerTable({
    endpoint: lapCfg.kunjunganUrl,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    perPageSelector: '#perPageSelect',
    filterSelectors: {
        tgl_mulai: '#filterTglMulai',
        tgl_selesai: '#filterTglSelesai',
        zona_layanan: '#filterZona',
        poli_id: '#filterPoli',
        dokter_id: '#filterDokter',
        penjamin_id: '#filterPenjamin',
        kanal: '#filterKanal',
        status: '#filterStatus'
    },
    defaultSort: 'tgl_periksa',
    defaultDir: 'desc',
    colCount: 7,
    renderRow: (row) => `
        <tr>
            <td>${esc(row.tgl_periksa)}</td>
            <td>
                <strong>${esc(row.kode_booking)}</strong>
                <div style="font-size:12px;color:#64748b;">${esc(row.no_rawat)} · No. ${esc(row.nomor_antrean)}</div>
            </td>
            <td>
                <div><strong>${esc(row.nama_lengkap)}</strong> (${esc(row.no_rm)})</div>
                <div style="font-size:12px;color:#64748b;">NIK: ${esc(row.nik_masked)} · BPJS: ${esc(row.no_bpjs_masked)}</div>
            </td>
            <td>
                <div>${esc(row.nama_poli)} <span class="badge badge-info">Z${esc(row.zona_layanan)}</span></div>
                <div style="font-size:12px;color:#64748b;">${esc(row.nama_dokter)} (${esc(row.sesi)})</div>
            </td>
            <td>
                <span class="badge badge-muted">${esc(row.kanal_daftar)}</span>
                <div style="font-size:12px;">${esc(row.nama_penjamin)}</div>
            </td>
            <td><span class="badge badge-info">${esc(row.status_antrean)}</span></td>
            <td>
                <a href="${lapCfg.thermalBaseUrl}/${encodeURIComponent(row.kode_booking)}?width=80" target="_blank" class="btn btn-outline btn-sm">Thermal</a>
                ${row.no_sep ? `<a href="${lapCfg.sepBaseUrl}/${encodeURIComponent(row.no_sep)}?paper=A5" target="_blank" class="btn btn-outline btn-sm">SEP A5</a>` : ''}
            </td>
        </tr>
    `
});

table.state.filters.tgl_mulai = document.getElementById('filterTglMulai').value;
table.state.filters.tgl_selesai = document.getElementById('filterTglSelesai').value;
table.reload();

let taskPage = 1;
async function loadTaskCompliance() {
    const qs = new URLSearchParams({
        page: taskPage,
        per_page: document.getElementById('perPageSelect').value,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        poli_id: document.getElementById('filterPoli').value,
        kanal: document.getElementById('filterKanal').value,
        search: document.getElementById('searchInput').value.trim(),
    });
    const res = await SimrsAdmin.apiRequest(`${lapCfg.taskUrl}?${qs.toString()}`);
    const body = document.getElementById('taskBody');
    const notice = document.getElementById('taskNotice');
    if (res.notice) {
        notice.textContent = res.notice;
        notice.style.display = 'block';
    } else {
        notice.style.display = 'none';
    }
    const rows = res.data || [];
    body.innerHTML = rows.length === 0
        ? '<tr><td colspan="8" style="text-align:center;color:#64748b;">Belum ada data Task ID pada filter ini.</td></tr>'
        : rows.map((r) => `
            <tr>
                <td>${esc(r.tgl_periksa)}</td>
                <td><strong>${esc(r.kode_booking)}</strong></td>
                <td>${esc(r.nama_lengkap)} <div style="font-size:12px;color:#64748b;">${esc(r.nama_poli)}</div></td>
                <td><span class="badge badge-muted">${esc(r.kanal_daftar)}</span></td>
                <td>${r.tunggu_t1_t2_mnt !== null ? `${esc(r.tunggu_t1_t2_mnt)} mnt` : '-'}</td>
                <td>${r.layan_t2_t3_mnt !== null ? `${esc(r.layan_t2_t3_mnt)} mnt` : '-'}</td>
                <td>${r.tunggu_t3_t4_mnt !== null ? `${esc(r.tunggu_t3_t4_mnt)} mnt` : '-'}</td>
                <td><span class="badge ${r.urutan_valid ? 'badge-success' : 'badge-danger'}">${r.urutan_valid ? 'VALID' : 'ANOMALI'}</span></td>
            </tr>
        `).join('');
    const m = res.meta || {};
    document.getElementById('taskMetaInfo').textContent = `Halaman ${m.current_page || 1} dari ${m.total_pages || 1} (Total ${m.total_data || 0} data)`;
    document.getElementById('taskPrev').disabled = !m.has_prev;
    document.getElementById('taskNext').disabled = !m.has_next;
}
document.getElementById('taskPrev').addEventListener('click', () => { if (taskPage > 1) { taskPage--; loadTaskCompliance(); } });
document.getElementById('taskNext').addEventListener('click', () => { taskPage++; loadTaskCompliance(); });

async function loadRekap() {
    const qs = new URLSearchParams({
        dimension: document.getElementById('rekapDimension').value,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        poli_id: document.getElementById('filterPoli').value,
        penjamin_id: document.getElementById('filterPenjamin').value,
    });
    const res = await SimrsAdmin.apiRequest(`${lapCfg.rekapUrl}?${qs.toString()}`);
    const rows = res.data || [];
    document.getElementById('rekapBody').innerHTML = rows.length === 0
        ? '<tr><td colspan="7" style="text-align:center;color:#64748b;">Belum ada data rekap pada filter ini.</td></tr>'
        : rows.map((r) => `
            <tr>
                <td><code>${esc(r.kode)}</code></td>
                <td><strong>${esc(r.label)}</strong></td>
                <td><strong>${esc(r.total_kunjungan)}</strong></td>
                <td>${esc(r.total_booked)}</td>
                <td>${esc(r.total_hadir)}</td>
                <td>${esc(r.total_pending_bridging)}</td>
                <td>${esc(r.total_batal)}</td>
            </tr>
        `).join('');
}

window.switchTab = (tab) => {
    document.getElementById('tabKunjungan').style.display = tab === 'kunjungan' ? 'block' : 'none';
    document.getElementById('tabTask').style.display = tab === 'task' ? 'block' : 'none';
    document.getElementById('tabRekap').style.display = tab === 'rekap' ? 'block' : 'none';

    document.getElementById('tabBtnKunjungan').className = tab === 'kunjungan' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    document.getElementById('tabBtnTask').className = tab === 'task' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';
    document.getElementById('tabBtnRekap').className = tab === 'rekap' ? 'btn btn-primary btn-sm' : 'btn btn-outline btn-sm';

    if (tab === 'task') loadTaskCompliance();
    if (tab === 'rekap') loadRekap();
};

function buildExportUrl(format) {
    const qs = new URLSearchParams({
        format,
        tgl_mulai: document.getElementById('filterTglMulai').value,
        tgl_selesai: document.getElementById('filterTglSelesai').value,
        zona_layanan: document.getElementById('filterZona').value,
        poli_id: document.getElementById('filterPoli').value,
        dokter_id: document.getElementById('filterDokter').value,
        penjamin_id: document.getElementById('filterPenjamin').value,
        kanal: document.getElementById('filterKanal').value,
        status: document.getElementById('filterStatus').value,
        search: document.getElementById('searchInput').value.trim(),
    });
    return `${lapCfg.exportUrl}?${qs.toString()}`;
}

document.getElementById('btnExportCsv').addEventListener('click', () => {
    window.location.href = buildExportUrl('csv');
});
document.getElementById('btnExportPdf').addEventListener('click', () => {
    window.open(buildExportUrl('pdf'), '_blank');
});
</script>
<?= $this->endSection() ?>
