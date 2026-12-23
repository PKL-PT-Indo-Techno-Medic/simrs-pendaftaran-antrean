<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | <?= esc($rsNama) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= base_url('assets/img/favicon-32x32.png?v=2') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= base_url('assets/img/favicon-16x16.png?v=2') ?>">
    <link rel="shortcut icon" href="<?= base_url('favicon.ico?v=2') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= base_url('assets/img/apple-touch-icon.png?v=2') ?>">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at top center, #0c1f3d 0%, #06101f 65%, #040a14 100%);
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Top Dark Navy Header Bar */
        header {
            background: rgba(11, 24, 46, 0.92);
            border-bottom: 1px solid rgba(148, 163, 184, 0.14);
            padding: 14px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .brand-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: rgba(37, 99, 235, 0.2);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: #38bdf8;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        header h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.2px;
            color: #ffffff;
        }
        header .sub {
            font-size: 12.5px;
            color: #94a3b8;
            margin-top: 2px;
        }

        .controls {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .pill-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 999px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.65);
            color: #cbd5e1;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
            transition: all 0.15s ease;
        }
        .pill-btn:hover {
            border-color: #38bdf8;
            color: #ffffff;
        }
        .pill-btn.active {
            background: rgba(29, 78, 216, 0.35);
            border-color: #38bdf8;
            color: #ffffff;
            box-shadow: 0 0 14px rgba(56, 189, 248, 0.35);
        }
        .dot-live {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: #22d3ee;
            box-shadow: 0 0 8px #22d3ee;
        }

        .clock-box {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            margin-left: 8px;
        }
        .clock-top {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 22px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: #ffffff;
            line-height: 1.1;
        }
        .clock-date {
            font-size: 12px;
            color: #94a3b8;
            font-variant-numeric: tabular-nums;
        }

        /* Main TV Viewport */
        main {
            flex: 1;
            padding: 26px 32px 20px;
            display: flex;
            flex-direction: column;
            gap: 22px;
        }

        /* Hero Call Banner (Wide Blue Gradient Card) */
        .hero-call {
            position: relative;
            overflow: hidden;
            flex: 1;
            min-height: 320px;
            border-radius: 18px;
            background: linear-gradient(125deg, #1d4ed8 0%, #0284c7 58%, #0ea5e9 100%);
            box-shadow: 0 24px 55px rgba(2, 132, 199, 0.28);
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            align-items: center;
            padding: 36px 48px;
        }
        /* Decorative translucent arcs matching screenshot */
        .hero-call::before {
            content: '';
            position: absolute;
            width: 340px;
            height: 340px;
            border-radius: 50%;
            border: 24px solid rgba(255, 255, 255, 0.08);
            bottom: -175px;
            left: -105px;
            pointer-events: none;
        }
        .hero-call::after {
            content: '';
            position: absolute;
            width: 380px;
            height: 380px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.06);
            top: -170px;
            right: -110px;
            pointer-events: none;
        }

        .hero-left {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 22px;
            padding-right: 32px;
            border-right: 1px solid rgba(255, 255, 255, 0.24);
            height: 100%;
        }
        .hero-number {
            font-family: Georgia, 'Times New Roman', serif;
            font-size: clamp(64px, 7.6vw, 114px);
            font-weight: 800;
            letter-spacing: 2px;
            color: #ffffff;
            line-height: 1;
            text-shadow: 0 8px 24px rgba(15, 23, 42, 0.25);
        }
        .wave-badge {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            background: #22d3ee;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 24px rgba(34, 211, 238, 0.55);
            flex-shrink: 0;
        }

        .hero-right {
            position: relative;
            z-index: 1;
            padding-left: 44px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 12px;
        }
        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13.5px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #e0f2fe;
            font-weight: 600;
        }
        .hero-loket {
            font-family: Georgia, 'Times New Roman', serif;
            font-size: clamp(28px, 3vw, 44px);
            font-weight: 700;
            color: #ffffff;
            line-height: 1.18;
        }
        .hero-pill {
            display: inline-block;
            padding: 7px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
        }
        .hero-cta {
            margin-top: 4px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: #ffffff;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        /* Bottom 3-Column Row */
        .bottom-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
        }
        .tv-card {
            background: rgba(13, 27, 49, 0.92);
            border: 1px solid rgba(56, 189, 248, 0.18);
            border-radius: 14px;
            padding: 16px 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .tv-card-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #e2e8f0;
        }
        .tv-card-title svg {
            color: #38bdf8;
        }

        .active-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .active-ticket-pill {
            background: #2563eb;
            border-radius: 10px;
            padding: 8px 12px;
            text-align: center;
            min-width: 98px;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
        }
        .active-ticket-pill strong {
            display: block;
            font-size: 18px;
            color: #ffffff;
            line-height: 1.15;
        }
        .active-ticket-pill span {
            display: block;
            font-size: 11px;
            color: #dbeafe;
            margin-top: 2px;
        }
        .active-loket-name {
            flex: 1;
            font-size: 15px;
            font-weight: 600;
            color: #f8fafc;
        }
        .active-time {
            text-align: right;
            font-size: 11.5px;
            color: #94a3b8;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .wait-card-body {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .wait-label-top {
            font-size: 11px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .wait-label-main {
            font-size: 15px;
            font-weight: 700;
            color: #ffffff;
            margin-top: 2px;
        }
        .wait-count-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .wait-count-box {
            min-width: 44px;
            height: 44px;
            padding: 0 10px;
            border-radius: 10px;
            background: #2563eb;
            color: #ffffff;
            font-size: 20px;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
        }
        .wait-sub {
            font-size: 11.5px;
            color: #94a3b8;
            line-height: 1.25;
        }

        footer {
            padding: 8px 32px 12px;
            font-size: 12px;
            color: #64748b;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        @media (max-width: 1024px) {
            .hero-call { grid-template-columns: 1fr; padding: 28px; text-align: center; }
            .hero-left { border-right: none; border-bottom: 1px solid rgba(255,255,255,0.2); padding-right: 0; padding-bottom: 20px; }
            .hero-right { padding-left: 0; padding-top: 20px; align-items: center; }
            .bottom-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<header>
    <div class="brand-wrap">
        <div class="brand-icon" style="background:transparent;border:none;">
            <img src="<?= base_url('assets/img/logo-anu-medicine.svg?v=2') ?>" alt="Logo Anu Medicine Internasional" width="42" height="42" style="display:block;width:42px;height:42px;border-radius:10px;">
        </div>
        <div>
            <h1>Display Informasi Antrean Loket Admisi - <?= $zona ? "Zona {$zona}" : 'Semua Zona' ?></h1>
            <div class="sub">SIMRS Pendaftaran &amp; Antrean Pasien · <?= esc($rsNama) ?></div>
        </div>
    </div>

    <div class="controls">
        <a href="<?= base_url('display-tv') ?>" class="pill-btn <?= $zona === null ? 'active' : '' ?>">
            <?php if ($zona === null): ?><span class="dot-live"></span><?php endif; ?>
            Semua Zona
        </a>
        <a href="<?= base_url('display-tv?zona=1') ?>" class="pill-btn <?= $zona === 1 ? 'active' : '' ?>">
            <?php if ($zona === 1): ?><span class="dot-live"></span><?php endif; ?>
            Zona 1
        </a>
        <a href="<?= base_url('display-tv?zona=2') ?>" class="pill-btn <?= $zona === 2 ? 'active' : '' ?>">
            <?php if ($zona === 2): ?><span class="dot-live"></span><?php endif; ?>
            Zona 2
        </a>
        <button type="button" id="btnAudio" class="pill-btn"><svg id="btnAudioIcon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="22" y1="9" x2="16" y2="15"/><line x1="16" y1="9" x2="22" y2="15"/></svg><span id="btnAudioLabel">Aktifkan Suara TTS</span></button>

        <div class="clock-box">
            <div class="clock-top">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#94a3b8" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
                <span id="clockEl">--.--.--</span>
            </div>
            <div class="clock-date" id="dateEl"><?= esc(date('Y-m-d')) ?></div>
        </div>
    </div>
</header>

<main>
    <!-- Hero Call Banner -->
    <section class="hero-call">
        <div class="hero-left">
            <div class="hero-number" id="heroTicket">---</div>
            <div class="wave-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                    <path d="M4 12v0M8 8v8M12 5v14M16 9v6M20 12v0"/>
                </svg>
            </div>
        </div>

        <div class="hero-right">
            <div class="hero-label">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
                    <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>
                </svg>
                PANGGILAN NOMOR ANTREAN
            </div>
            <div class="hero-loket" id="heroLoket">Menunggu panggilan loket...</div>
            <div class="hero-pill" id="heroMeta">Siap melayani antrean</div>
            <div class="hero-cta">→ SILAKAN MENUJU LOKET</div>
        </div>
    </section>

    <!-- Bottom 3-Column Section (Active Loket + Waiting Cards) -->
    <section class="bottom-grid" id="bottomGrid">
        <div class="tv-card">
            <div class="tv-card-title">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                </svg>
                SEDANG DILAYANI DI LOKET
            </div>
            <div id="activeList">Memuat...</div>
        </div>

        <div id="waitingCardsSlot" style="display:contents;"></div>
    </section>
</main>

<footer>
    <span id="connStatus">Menghubungkan ke stream real-time...</span>
    <span>Pasien Baru harap siapkan KTP · Pasien Lama BPJS silakan gunakan Anjungan Pendaftaran Mandiri (APM)</span>
</footer>

<div id="displayConfig" hidden
     data-zona="<?= $zona !== null ? esc((string) $zona, 'attr') : '' ?>"
     data-stream-url="<?= esc(base_url('api/display/stream'), 'attr') ?>"
     data-status-url="<?= esc(base_url('api/display/status'), 'attr') ?>"></div>
<script src="<?= base_url('assets/js/simrs-ajax.js?v=1') ?>"></script>
<script>
const displayCfg = document.getElementById('displayConfig').dataset;
const zonaFilter = displayCfg.zona ? Number(displayCfg.zona) : null;
let audioEnabled = false;
let lastEventToken = null;

function esc(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function updateClock() {
    const now = new Date();
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    const ss = String(now.getSeconds()).padStart(2, '0');
    const yyyy = now.getFullYear();
    const mo = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');
    document.getElementById('clockEl').textContent = `${hh}.${mm}.${ss}`;
    document.getElementById('dateEl').textContent = `${yyyy}-${mo}-${dd}`;
}
setInterval(updateClock, 1000);
updateClock();

document.getElementById('btnAudio').addEventListener('click', () => {
    audioEnabled = !audioEnabled;
    const audioBtn = document.getElementById('btnAudio');
    const audioIcon = document.getElementById('btnAudioIcon');
    const audioLabel = document.getElementById('btnAudioLabel');
    if (audioIcon) {
        audioIcon.innerHTML = audioEnabled
            ? '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>'
            : '<polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="22" y1="9" x2="16" y2="15"/><line x1="16" y1="9" x2="22" y2="15"/>';
    }
    if (audioLabel) audioLabel.textContent = audioEnabled ? 'Suara TTS Aktif' : 'Aktifkan Suara TTS';
    audioBtn.classList.toggle('active', audioEnabled);
    if (audioEnabled && 'speechSynthesis' in window) {
        const testUtter = new SpeechSynthesisUtterance('Audio panggilan antrean aktif.');
        testUtter.lang = 'id-ID';
        window.speechSynthesis.speak(testUtter);
    }
});

function playDingAndSpeak(ticketCode, loketName) {
    if (!audioEnabled) return;
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(880, ctx.currentTime);
        gain.gain.setValueAtTime(0.15, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.4);
    } catch {
        // ignore audio context block
    }

    if ('speechSynthesis' in window) {
        window.speechSynthesis.cancel();
        const spaced = String(ticketCode).split('').join(' ');
        const utter = new SpeechSynthesisUtterance(`Nomor antrean ${spaced}, silakan menuju ${loketName}.`);
        utter.lang = 'id-ID';
        utter.rate = 0.92;
        window.speechSynthesis.speak(utter);
    }
}

function formatDateTimeSplit(ts) {
    if (!ts) return { d: '', t: '' };
    const parts = String(ts).split(' ');
    return { d: parts[0] || '', t: parts[1] || '' };
}

function renderSnapshot(snap) {
    const calls = snap.active_calls || [];
    const waiting = snap.waiting_summary || [];

    if (calls.length > 0) {
        const top = calls[0];
        document.getElementById('heroTicket').textContent = top.kode_tiket;
        document.getElementById('heroLoket').textContent = top.nama_loket || top.kode_loket || 'Loket Admisi';
        document.getElementById('heroMeta').textContent = `Zona ${top.zona_layanan} - Kategori ${top.jenis_antrean} - Panggilan ke-${top.jumlah_panggil}`;

        if (lastEventToken !== null && snap.event_token && snap.event_token !== lastEventToken) {
            playDingAndSpeak(top.kode_tiket, top.nama_loket || 'Loket Admisi');
        }
        lastEventToken = snap.event_token || '';
    } else {
        document.getElementById('heroTicket').textContent = '---';
        document.getElementById('heroLoket').textContent = 'Belum ada panggilan aktif';
        document.getElementById('heroMeta').textContent = 'Menunggu panggilan petugas admisi';
    }

    document.getElementById('activeList').innerHTML = calls.length === 0
        ? '<div style="color:#94a3b8;font-size:13px;">Belum ada antrean berstatus DIPANGGIL.</div>'
        : calls.slice(0, 3).map((c) => {
            const dt = formatDateTimeSplit(c.waktu_panggil);
            return `
                <div class="active-row" style="margin-bottom:8px;">
                    <div class="active-ticket-pill">
                        <strong>${esc(c.kode_tiket)}</strong>
                        <span>Zona ${esc(c.zona_layanan)} - ${esc(c.jenis_antrean)}</span>
                    </div>
                    <div class="active-loket-name">${esc(c.nama_loket || c.kode_loket || '-')}</div>
                    <div class="active-time">
                        <div>${esc(dt.d)}</div>
                        <div>${esc(dt.t)}</div>
                    </div>
                </div>
            `;
        }).join('');

    const waitingCardsHtml = waiting.length === 0
        ? `
            <div class="tv-card" style="grid-column: span 2;">
                <div class="tv-card-title">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    SISA ANTREAN MENUNGGU
                </div>
                <div style="color:#94a3b8;font-size:14px;">Tidak ada antrean menunggu saat ini.</div>
            </div>
        `
        : waiting.slice(0, 4).map((w) => `
            <div class="tv-card">
                <div class="tv-card-title">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/></svg>
                    SISA ANTREAN MENUNGGU
                </div>
                <div class="wait-card-body">
                    <div>
                        <div class="wait-label-top">SISA ANTREAN MENUNGGU:</div>
                        <div class="wait-label-main">Zona ${esc(w.zona_layanan)} - ${esc(w.jenis_antrean)}</div>
                    </div>
                    <div class="wait-count-wrap">
                        <div class="wait-count-box">${esc(w.total_menunggu)}</div>
                        <div class="wait-sub">Menunggu<br>Giliran</div>
                    </div>
                </div>
            </div>
        `).join('');

    document.getElementById('waitingCardsSlot').innerHTML = waitingCardsHtml;
}

const query = zonaFilter ? `?zona=${zonaFilter}` : '';

if ('EventSource' in window) {
    const es = new EventSource(`${displayCfg.streamUrl}${query}`);
    es.addEventListener('display_update', (ev) => {
        try {
            const snap = JSON.parse(ev.data);
            document.getElementById('connStatus').textContent = `SSE Terhubung · Sinkron ${new Date().toLocaleTimeString('id-ID')}`;
            renderSnapshot(snap);
        } catch {
            // ignore malformed SSE event payload
        }
    });
    es.onerror = () => {
        document.getElementById('connStatus').textContent = 'Mode fallback polling aktif (4s)';
    };
}

const displayPoller = SimrsAjax.createSmartPoller({
    intervalMs: 4000,
    fetcher: async () => {
        const res = await SimrsAjax.request(`${displayCfg.statusUrl}${query}`, {
            method: 'GET',
            cancelKey: 'display_status',
        });
        if (res.aborted || !res.ok || !res.json?.data) return null;
        return res.json.data;
    },
    onChange: (snap) => {
        renderSnapshot(snap);
    },
});
displayPoller.start();
</script>
</body>
</html>
