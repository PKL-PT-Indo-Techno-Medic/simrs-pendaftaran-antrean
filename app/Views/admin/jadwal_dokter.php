<?php
/** @var \CodeIgniter\View\View $this */
/** @var array<int, array<string, mixed>> $poliOptions */
/** @var array<int, array<string, mixed>> $dokterOptions */
?>
<?php $this->extend('layouts/admin'); ?>

<?php $this->section('content'); ?>
<div class="card card-panel" id="jadwalPanel" data-api-url="<?= esc(base_url('api/admin/jadwal-dokter'), 'attr') ?>">
    <div class="card-header-blue">
        <span>Tabel Jadwal Dokter</span>
        <button type="button" class="btn btn-sm" style="background:#ffffff;color:#1e88e5;" id="btnAdd">+ Tambah Jadwal Dokter</button>
    </div>
    <div class="card-panel-body">
    <div class="toolbar">
        <div class="filter-group">
            <input type="text" id="searchInput" class="input" placeholder="Cari dokter atau poliklinik...">
            <select id="filterPoli" class="select">
                <option value="">Semua Poliklinik</option>
                <?php foreach ($poliOptions as $p): ?>
                    <option value="<?= esc((string) $p['id'], 'attr') ?>"><?= esc((string) $p['nama_poli']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterHari" class="select">
                <option value="">Semua Hari</option>
                <option value="1">Senin</option>
                <option value="2">Selasa</option>
                <option value="3">Rabu</option>
                <option value="4">Kamis</option>
                <option value="5">Jumat</option>
                <option value="6">Sabtu</option>
                <option value="7">Minggu</option>
            </select>
            <select id="filterSesi" class="select">
                <option value="">Semua Sesi</option>
                <option value="PAGI">Klinik Pagi</option>
                <option value="SIANG">Klinik Siang</option>
                <option value="SORE">Klinik Sore</option>
            </select>
            <select id="filterStatus" class="select">
                <option value="">Semua Status</option>
                <option value="1">Aktif</option>
                <option value="0">Nonaktif</option>
            </select>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th class="sortable" data-sort="hari_minggu">Hari ⇅</th>
                    <th class="sortable" data-sort="sesi">Sesi &amp; Jam ⇅</th>
                    <th class="sortable" data-sort="nama_dokter">Dokter ⇅</th>
                    <th class="sortable" data-sort="nama_poli">Poliklinik ⇅</th>
                    <th>Kuota Template (JKN / Non-JKN)</th>
                    <th>Cut-off H-0</th>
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
            <h3 id="modalTitle">Tambah Jadwal Dokter</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="closeModal()"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <form id="entityForm">
            <div class="modal-body">
                <input type="hidden" id="fieldId">
                <div class="form-grid">
                    <div class="form-field full">
                        <label for="dokter_id">Dokter *</label>
                        <select id="dokter_id" class="select" required>
                            <option value="">-- Pilih Dokter --</option>
                            <?php foreach ($dokterOptions as $d): ?>
                                <option value="<?= esc((string) $d['id'], 'attr') ?>"><?= esc((string) $d['nama_dokter']) ?> (<?= esc((string) ($d['kode_dokter_rs'] ?? $d['kode_dokter'] ?? '-')) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field full">
                        <label for="poliklinik_id">Poliklinik *</label>
                        <select id="poliklinik_id" class="select" required>
                            <option value="">-- Pilih Poliklinik --</option>
                            <?php foreach ($poliOptions as $p): ?>
                                <?php
                                $zonaRaw   = (string) ($p['zona_layanan'] ?? '');
                                $zonaLabel = str_starts_with(strtoupper($zonaRaw), 'ZONA_')
                                    ? 'Zona ' . substr($zonaRaw, 5)
                                    : 'Zona ' . $zonaRaw;
                                ?>
                                <option value="<?= esc((string) $p['id'], 'attr') ?>"><?= esc((string) $p['nama_poli']) ?> (<?= esc($zonaLabel) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="hari_minggu">Hari Praktik *</label>
                        <select id="hari_minggu" class="select" required>
                            <option value="1">Senin</option>
                            <option value="2">Selasa</option>
                            <option value="3">Rabu</option>
                            <option value="4">Kamis</option>
                            <option value="5">Jumat</option>
                            <option value="6">Sabtu</option>
                            <option value="7">Minggu</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="sesi">Sesi Klinik *</label>
                        <select id="sesi" class="select" required>
                            <option value="PAGI">Klinik Pagi</option>
                            <option value="SIANG">Klinik Siang</option>
                            <option value="SORE">Klinik Sore</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="jam_mulai">Jam Mulai *</label>
                        <input type="time" id="jam_mulai" class="input" value="08:00" required>
                    </div>
                    <div class="form-field">
                        <label for="jam_selesai">Jam Selesai *</label>
                        <input type="time" id="jam_selesai" class="input" value="12:00" required>
                    </div>
                    <div class="form-field">
                        <label for="kuota_jkn">Kuota JKN / BPJS *</label>
                        <input type="number" id="kuota_jkn" class="input" min="0" max="500" value="25" required>
                    </div>
                    <div class="form-field">
                        <label for="kuota_non_jkn">Kuota Non-JKN / Umum *</label>
                        <input type="number" id="kuota_non_jkn" class="input" min="0" max="500" value="10" required>
                    </div>
                    <div class="form-field">
                        <label for="batas_tutup_menit">Cut-off H-0 (Menit sebelum selesai) *</label>
                        <input type="number" id="batas_tutup_menit" class="input" min="0" max="240" value="60" required>
                    </div>
                    <div class="form-field">
                        <label>Status Jadwal</label>
                        <div class="checkbox-row">
                            <input type="checkbox" id="status_aktif" checked> <label for="status_aktif" style="margin:0;">Aktif</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Jadwal</button>
            </div>
        </form>
    </div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
const rowStore = new Map();
const esc = SimrsAdmin.escapeHtml;
const API_URL = document.getElementById('jadwalPanel')?.dataset.apiUrl || '/api/admin/jadwal-dokter';
const hariNames = { 1: 'Senin', 2: 'Selasa', 3: 'Rabu', 4: 'Kamis', 5: 'Jumat', 6: 'Sabtu', 7: 'Minggu' };

function formatZona(val) {
    const s = String(val ?? '').trim();
    if (!s) return '-';
    return s.toUpperCase().startsWith('ZONA_') ? `Zona ${s.slice(5)}` : `Zona ${s}`;
}

const table = SimrsAdmin.createServerTable({
    endpoint: API_URL,
    tbodySelector: '#tableBody',
    metaSelector: '#metaInfo',
    prevSelector: '#btnPrev',
    nextSelector: '#btnNext',
    searchSelector: '#searchInput',
    filterSelectors: { poli_id: '#filterPoli', hari_minggu: '#filterHari', sesi: '#filterSesi', status: '#filterStatus' },
    defaultSort: 'hari_minggu',
    defaultDir: 'asc',
    colCount: 8,
    renderRow: (row) => {
        rowStore.set(Number(row.id), row);
        const hari = Number(row.hari_ke ?? row.hari_minggu);
        const kuotaJkn = row.kuota_default_jkn ?? row.kuota_jkn ?? 0;
        const kuotaNonJkn = row.kuota_default_non_jkn ?? row.kuota_non_jkn ?? 0;
        const sesiBadge = row.sesi === 'PAGI' ? 'badge-info' : (row.sesi === 'SIANG' ? 'badge-success' : 'badge-warning');
        return `
            <tr>
                <td><strong>${esc(hariNames[hari] || hari)}</strong></td>
                <td>
                    <span class="badge ${sesiBadge}">${esc(row.sesi)}</span>
                    <div style="font-size:12px;margin-top:2px;">${esc(String(row.jam_mulai).slice(0,5))} – ${esc(String(row.jam_selesai).slice(0,5))}</div>
                </td>
                <td>${esc(row.nama_dokter)}</td>
                <td>${esc(row.nama_poli)} <span class="badge badge-muted">${esc(formatZona(row.zona_layanan))}</span></td>
                <td>JKN: <strong>${esc(kuotaJkn)}</strong> · Non-JKN: <strong>${esc(kuotaNonJkn)}</strong></td>
                <td>${esc(row.batas_tutup_menit)} menit</td>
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
    document.getElementById('modalTitle').textContent = 'Tambah Jadwal Dokter';
    document.getElementById('entityForm').reset();
    document.getElementById('fieldId').value = '';
    document.getElementById('batas_tutup_menit').value = 60;
    document.getElementById('status_aktif').checked = true;
    document.getElementById('formModal').classList.add('open');
});

window.editRow = (id) => {
    const r = rowStore.get(id);
    if (!r) return;
    document.getElementById('modalTitle').textContent = 'Ubah Jadwal Dokter';
    document.getElementById('fieldId').value = r.id;
    document.getElementById('dokter_id').value = r.dokter_id;
    document.getElementById('poliklinik_id').value = r.poliklinik_id;
    document.getElementById('hari_minggu').value = r.hari_ke ?? r.hari_minggu;
    document.getElementById('sesi').value = r.sesi;
    document.getElementById('jam_mulai').value = String(r.jam_mulai).slice(0, 5);
    document.getElementById('jam_selesai').value = String(r.jam_selesai).slice(0, 5);
    document.getElementById('kuota_jkn').value = r.kuota_default_jkn ?? r.kuota_jkn ?? 0;
    document.getElementById('kuota_non_jkn').value = r.kuota_default_non_jkn ?? r.kuota_non_jkn ?? 0;
    document.getElementById('batas_tutup_menit').value = r.batas_tutup_menit;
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
        dokter_id: document.getElementById('dokter_id').value,
        poliklinik_id: document.getElementById('poliklinik_id').value,
        hari_minggu: document.getElementById('hari_minggu').value,
        sesi: document.getElementById('sesi').value,
        jam_mulai: document.getElementById('jam_mulai').value,
        jam_selesai: document.getElementById('jam_selesai').value,
        kuota_jkn: document.getElementById('kuota_jkn').value,
        kuota_non_jkn: document.getElementById('kuota_non_jkn').value,
        batas_tutup_menit: document.getElementById('batas_tutup_menit').value,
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
<?php $this->endSection(); ?>
