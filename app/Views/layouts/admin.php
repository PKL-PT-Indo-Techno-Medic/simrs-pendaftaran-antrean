<?php
$roleCode      = strtoupper((string) ($currentUser['kode_role'] ?? 'USER'));
$roleLabel     = ucfirst(strtolower($roleCode));
$activeMenuKey = $activeMenu ?? 'dashboard';
$isMasterOpen  = in_array($activeMenuKey, ['poliklinik', 'dokter', 'penjamin', 'loket', 'jadwal', 'kuota'], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc($title ?? 'SIMRS-REG') ?> | SIMRS Titik 1</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= base_url('assets/img/favicon-32x32.png?v=2') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= base_url('assets/img/favicon-16x16.png?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= base_url('assets/img/apple-touch-icon.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/patient-responsive.css?v=3') ?>">
</head>
<body class="<?= $roleCode === 'PASIEN' ? 'role-pasien' : '' ?>">
<div class="app-shell">
    <!-- Clean White Sidebar Matching Mockup -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="brand-logo" style="background:transparent;">
                <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo Anu Medicine Internasional" width="34" height="34" style="display:block;width:34px;height:34px;border-radius:8px;">
            </div>
            <div>
                <h1>SIMRS-REG</h1>
                <span>Modul Pendaftaran</span>
            </div>
        </div>

        <div class="sidebar-role-wrap">
            <span class="sidebar-role-badge"><?= esc($roleLabel) ?></span>
        </div>

        <nav class="sidebar-nav">
            <a href="<?= base_url('dashboard') ?>" class="nav-link <?= $activeMenuKey === 'dashboard' ? 'active' : '' ?>">
                <span class="nav-link-inner">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    Dashboard
                </span>
            </a>

            <?php if (in_array($roleCode, ['ADMIN', 'ADMISI', 'PASIEN'], true)): ?>
                <div class="nav-section">Portal E-Pasien</div>
                <a href="<?= base_url('e-pasien') ?>" class="nav-link <?= $activeMenuKey === 'portal' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        Daftar Poli Daring
                    </span>
                </a>
                <a href="<?= base_url('e-pasien/status') ?>" class="nav-link <?= $activeMenuKey === 'portal_status' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        Cek Status &amp; Batal
                    </span>
                </a>
            <?php endif; ?>

            <?php if (in_array($roleCode, ['ADMIN', 'ADMISI', 'APM_KIOSK'], true)): ?>
                <div class="nav-section">Antrean &amp; Loket</div>
                <a href="<?= base_url('apm') ?>" class="nav-link" target="_blank">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M12 18h.01"/></svg>
                        Kios APM 4-Langkah
                        <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                    </span>
                </a>
                <a href="<?= base_url('antrean-tiket') ?>" class="nav-link <?= $activeMenuKey === 'tiket' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/></svg>
                        Ambil Tiket Loket
                    </span>
                </a>
            <?php endif; ?>

            <?php if (in_array($roleCode, ['ADMIN', 'ADMISI'], true)): ?>
                <a href="<?= base_url('admisi') ?>" class="nav-link <?= $activeMenuKey === 'admisi' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        Meja Admisi &amp; Eskalasi
                    </span>
                </a>
                <a href="<?= base_url('display-tv') ?>" class="nav-link" target="_blank">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
                        Display TV Lobi
                        <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                    </span>
                </a>
                <a href="<?= base_url('pasien') ?>" class="nav-link <?= $activeMenuKey === 'pasien' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
                        Manajemen Pasien
                    </span>
                </a>
                <a href="<?= base_url('laporan') ?>" class="nav-link <?= $activeMenuKey === 'laporan' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        Riwayat &amp; Laporan
                    </span>
                </a>
            <?php endif; ?>

            <?php if ($roleCode === 'ADMIN'): ?>
                <!-- Collapsible Data Master Menu Matching Screenshot -->
                <button type="button" class="nav-group-btn" id="btnMasterGroup" onclick="toggleMasterMenu()">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                        Data Master
                    </span>
                    <span id="masterChevron" style="display:inline-flex;align-items:center;" aria-hidden="true">
                        <svg class="ui-icon ui-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="transition:transform 0.15s;<?= $isMasterOpen ? 'transform:rotate(90deg);' : '' ?>"><path d="m9 18 6-6-6-6"/></svg>
                    </span>
                </button>
                <div class="nav-submenu <?= $isMasterOpen ? 'open' : '' ?>" id="masterSubmenu">
                    <a href="<?= base_url('admin/master/poliklinik') ?>" class="nav-sublink <?= $activeMenuKey === 'poliklinik' ? 'active' : '' ?>">Master Poliklinik</a>
                    <a href="<?= base_url('admin/master/dokter') ?>" class="nav-sublink <?= $activeMenuKey === 'dokter' ? 'active' : '' ?>">Master Dokter</a>
                    <a href="<?= base_url('admin/master/penjamin') ?>" class="nav-sublink <?= $activeMenuKey === 'penjamin' ? 'active' : '' ?>">Master Penjamin</a>
                    <a href="<?= base_url('admin/master/loket') ?>" class="nav-sublink <?= $activeMenuKey === 'loket' ? 'active' : '' ?>">Master Loket</a>
                    <a href="<?= base_url('admin/jadwal-dokter') ?>" class="nav-sublink <?= $activeMenuKey === 'jadwal' ? 'active' : '' ?>">Jadwal Dokter</a>
                    <a href="<?= base_url('admin/kuota-harian') ?>" class="nav-sublink <?= $activeMenuKey === 'kuota' ? 'active' : '' ?>">Kuota Harian</a>
                </div>

                <div class="nav-section">Sistem &amp; Akses</div>
                <a href="<?= base_url('admin/monitoring') ?>" class="nav-link <?= $activeMenuKey === 'monitoring' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        Monitoring Log
                    </span>
                </a>
                <a href="<?= base_url('admin/configs') ?>" class="nav-link <?= $activeMenuKey === 'configs' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        Konfigurasi Multi-RS
                    </span>
                </a>
                <a href="<?= base_url('admin/users') ?>" class="nav-link <?= $activeMenuKey === 'users' ? 'active' : '' ?>">
                    <span class="nav-link-inner">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        Users &amp; Roles
                    </span>
                </a>
            <?php endif; ?>

            <form method="post" action="<?= base_url('logout') ?>" style="margin:6px 0 0;">
                <?= csrf_field() ?>
                <button type="submit" class="sidebar-logout-btn">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Logout
                </button>
            </form>
        </nav>

        <!-- Bottom Medical Illustration & Info Button (Matches Mockup) -->
        <div class="sidebar-footer-card">
            <svg viewBox="0 0 120 90" width="92" height="68" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <circle cx="60" cy="45" r="36" fill="#e0f2fe"/>
                <rect x="40" y="14" width="40" height="62" rx="6" fill="#0f172a"/>
                <rect x="43" y="18" width="34" height="54" rx="4" fill="#eff6ff"/>
                <circle cx="60" cy="34" r="8" fill="#fed7aa"/>
                <rect x="54" y="34" width="12" height="5" rx="2" fill="#93c5fd"/>
                <path d="M46 66 C46 50 51 44 60 44 C69 44 74 50 74 66 Z" fill="#ffffff" stroke="#cbd5e1"/>
                <rect x="20" y="54" width="24" height="18" rx="3" fill="#1e88e5"/>
                <rect x="30" y="58" width="4" height="10" fill="#ffffff"/>
                <rect x="27" y="61" width="10" height="4" fill="#ffffff"/>
            </svg>
            <p>Sistem Informasi Pendaftaran &amp; Antrean</p>
            <button type="button" class="btn btn-primary btn-sm" style="width:100%;" onclick="document.getElementById('infoModal').classList.add('open')">Info</button>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="topbar-user">
                <div style="text-align:right;">
                    <span class="user-name-label"><?= esc($currentUser['nama_lengkap'] ?? 'Pengguna') ?></span>
                    <span class="user-role-sub"><?= esc($currentUser['kode_role'] ?? '-') ?> · <?= esc($currentUser['username'] ?? '-') ?></span>
                </div>
                <div class="avatar-circle" aria-hidden="true">
                    <?= esc(strtoupper(substr((string) ($currentUser['nama_lengkap'] ?? 'U'), 0, 1))) ?>
                </div>
            </div>
        </header>

        <main class="content">
            <div class="page-header-bar">
                <div class="page-header-left">
                    <div class="page-header-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            <polyline points="9 22 9 12 15 12 15 22"/>
                        </svg>
                    </div>
                    <h2 class="page-header-title"><?= esc($title ?? 'SIMRS-REG') ?></h2>
                </div>
                <div class="page-breadcrumb">SIMRS-REG / <?= esc($title ?? 'Dashboard') ?></div>
            </div>

            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success"><?= esc(session()->getFlashdata('success')) ?></div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>

            <?= $this->renderSection('content') ?>
        </main>

        <footer class="app-footer">
            SIMRS-REG — Modul Pendaftaran Pasien Multi-Channel &amp; Manajemen Antrean (Titik 1)
        </footer>
    </div>
</div>

<!-- Info Modal -->
<div class="modal-backdrop" id="infoModal">
    <div class="modal" style="max-width:460px;">
        <div class="modal-header">
            <h3>Informasi Sistem SIMRS-REG</h3>
            <button type="button" class="btn btn-outline btn-sm" aria-label="Tutup" onclick="document.getElementById('infoModal').classList.remove('open')"><svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div class="modal-body" style="font-size:13.5px;line-height:1.6;">
            <p style="margin-top:0;"><strong>SIMRS-REG (Titik 1)</strong> mengelola pendaftaran rawat jalan multi-kanal (E-Pasien, Mobile JKN, Kios APM, dan Loket Admisi) di atas PostgreSQL.</p>
            <ul style="padding-left:18px;margin-bottom:0;">
                <li><strong>Batas Daftar:</strong> BPJS maks H-30 · Umum/Asuransi maks H-5</li>
                <li><strong>Zona 1:</strong> Mata, THT, Saraf, Gigi, Kebidanan, Onkologi</li>
                <li><strong>Zona 2:</strong> Penyakit Dalam, Paru, Jantung</li>
                <li><strong>Cut-off Hari-H:</strong> 60 menit sebelum praktik selesai</li>
            </ul>
        </div>
    </div>
</div>

<script src="<?= base_url('assets/js/simrs-ajax.js?v=1') ?>"></script>
<script src="<?= base_url('assets/js/admin-table.js') ?>"></script>
<script>
function toggleMasterMenu() {
    const sub = document.getElementById('masterSubmenu');
    const chev = document.getElementById('masterChevron');
    if (!sub) return;
    const isOpen = sub.classList.toggle('open');
    const chevSvg = chev ? chev.querySelector('svg') : null;
    if (chevSvg) chevSvg.style.transform = isOpen ? 'rotate(90deg)' : '';
}
</script>
<script src="<?= base_url('assets/js/patient-responsive.js?v=3') ?>"></script>
<script src="<?= base_url('assets/js/epasien-ticket-live.js?v=5') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
