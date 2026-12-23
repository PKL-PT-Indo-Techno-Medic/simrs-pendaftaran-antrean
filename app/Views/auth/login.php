<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login SIMRS-REG | Modul Pendaftaran &amp; Antrean</title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= base_url('assets/img/favicon-32x32.png?v=2') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= base_url('assets/img/favicon-16x16.png?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= base_url('assets/img/apple-touch-icon.png?v=2') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body class="login-page">
    <div class="login-split-card">
        <!-- Panel Ilustrasi Medis (Kiri) -->
        <div class="login-illustration">
            <svg viewBox="0 0 260 220" width="230" height="195" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <!-- Background blobs & medical particles -->
                <circle cx="52" cy="52" r="22" fill="#e0f2fe"/>
                <circle cx="205" cy="175" r="26" fill="#dcfce7"/>
                <circle cx="48" cy="112" r="8" fill="#86efac"/>
                <circle cx="212" cy="55" r="10" fill="#bae6fd"/>
                <!-- Smartphone frame -->
                <rect x="78" y="24" width="104" height="168" rx="14" fill="#0f172a"/>
                <rect x="84" y="34" width="92" height="146" rx="8" fill="#e0f2fe"/>
                <rect x="115" y="28" width="30" height="3" rx="1.5" fill="#475569"/>
                <!-- Medical Cross Banner inside phone -->
                <rect x="92" y="42" width="76" height="14" rx="4" fill="#1e88e5"/>
                <text x="130" y="52" text-anchor="middle" font-size="8" font-weight="bold" fill="#ffffff" font-family="Segoe UI, sans-serif">SIMRS-REG</text>
                <!-- Doctor figure -->
                <circle cx="130" cy="84" r="17" fill="#fed7aa"/>
                <path d="M114 78 Q130 62 146 78" fill="#1e293b"/>
                <!-- Mask -->
                <rect x="119" y="84" width="22" height="11" rx="4" fill="#bae6fd"/>
                <!-- White coat & shirt -->
                <path d="M98 164 C98 122 108 106 130 106 C152 106 162 122 162 164 Z" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>
                <path d="M122 106 L130 130 L138 106 Z" fill="#38bdf8"/>
                <!-- Stethoscope -->
                <path d="M116 112 C112 130 148 130 144 112" fill="none" stroke="#334155" stroke-width="2.5"/>
                <!-- Clipboard -->
                <rect x="136" y="122" width="22" height="30" rx="3" fill="#ef4444"/>
                <rect x="141" y="119" width="12" height="5" rx="2" fill="#cbd5e1"/>
                <!-- Medical Bag bottom-left -->
                <rect x="34" y="142" width="54" height="40" rx="6" fill="#1e88e5"/>
                <path d="M51 142 V135 C51 132 71 132 71 135 V142" fill="none" stroke="#0f172a" stroke-width="3"/>
                <rect x="57" y="153" width="8" height="20" rx="1.5" fill="#ffffff"/>
                <rect x="51" y="159" width="20" height="8" rx="1.5" fill="#ffffff"/>
                <!-- Floating chat bubble -->
                <rect x="166" y="72" width="56" height="32" rx="10" fill="#1e88e5"/>
                <polygon points="172,102 166,112 182,102" fill="#1e88e5"/>
                <circle cx="182" cy="88" r="3" fill="#ffffff"/>
                <circle cx="194" cy="88" r="3" fill="#ffffff"/>
                <circle cx="206" cy="88" r="3" fill="#ffffff"/>
            </svg>
            <div style="margin-top:12px;display:flex;align-items:center;justify-content:center;gap:10px;text-align:left;">
                <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo Anu Medicine Internasional" width="36" height="36" style="display:block;border-radius:8px;flex-shrink:0;">
                <div>
                    <strong style="color:#0f62fe;font-size:15px;display:block;line-height:1.2;">SIMRS-REG (Titik 1)</strong>
                    <div style="font-size:12px;color:#64748b;margin-top:2px;">Sistem Informasi Pendaftaran &amp; Antrean</div>
                </div>
            </div>
        </div>

        <!-- Panel Form Login (Kanan) -->
        <div class="login-form-pane">
            <h1>Login</h1>

            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success"><?= esc(session()->getFlashdata('success')) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= base_url('login') ?>">
                <?= csrf_field() ?>

                <div class="form-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" class="input"
                           value="<?= esc(old('username')) ?>" placeholder="Masukkan username" required autofocus>
                </div>

                <div class="form-field">
                    <label for="password">Password</label>
                    <div style="position:relative;display:flex;align-items:center;">
                        <input type="password" id="password" name="password" class="input"
                               style="width:100%;padding-right:42px;"
                               placeholder="Masukkan kata sandi" autocomplete="current-password" required>
                        <button type="button" id="togglePasswordBtn"
                                aria-label="Tampilkan password" aria-pressed="false"
                                style="position:absolute;right:8px;background:transparent;border:none;cursor:pointer;padding:4px;display:flex;align-items:center;color:#64748b;">
                            <!-- Ikon Mata Terbuka (tampil saat password disembunyikan) -->
                            <svg id="iconEyeOpen" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <!-- Ikon Mata Dicoret (tampil saat password terlihat) -->
                            <svg id="iconEyeClosed" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none;" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;margin-top:10px;min-height:42px;font-size:14.5px;">
                    Masuk
                </button>
            </form>

            <div class="login-helper-links">
                <div>Akses Portal Pasien, Loket Admisi, Kios APM, &amp; Admin</div>
                <div>Display Lobby: <a href="<?= base_url('display-tv') ?>">Buka Display TV Antrean</a></div>
            </div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const passwordInput = document.getElementById('password');
        const toggleBtn     = document.getElementById('togglePasswordBtn');
        const iconOpen      = document.getElementById('iconEyeOpen');
        const iconClosed    = document.getElementById('iconEyeClosed');

        if (passwordInput && toggleBtn && iconOpen && iconClosed) {
            toggleBtn.addEventListener('click', function () {
                const isHidden = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isHidden ? 'text' : 'password');
                toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                toggleBtn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
                iconOpen.style.display   = isHidden ? 'none' : 'block';
                iconClosed.style.display = isHidden ? 'block' : 'none';
            });
        }
    });
    </script>
</body>
</html>
