<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title) ?> | <?= esc($rsNama) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #0f172a;
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        header {
            background: #1e88e5;
            padding: 16px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }
        header h1 { margin: 0; font-size: 24px; }
        header .sub { font-size: 13px; color: #dbeafe; }
        .controls { display: flex; align-items: center; gap: 10px; }
        .btn {
            border: 1px solid rgba(255,255,255,0.3);
            background: rgba(255,255,255,0.12);
            color: #fff;
            padding: 10px 14px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .btn.active { background: #0f172a; border-color: #fff; }
        .clock { font-size: 24px; font-weight: 700; font-variant-numeric: tabular-nums; }
        main {
            flex: 1;
            padding: 24px 28px;
            display: grid;
            grid-template-columns: 1.3fr 1fr;
            gap: 24px;
        }
        .hero-call {
            background: linear-gradient(145deg, #2196f3, #1565c0);
            border-radius: 16px;
            padding: 28px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            box-shadow: 0 20px 45px rgba(0,0,0,0.35);
        }
        .hero-label { font-size: 18px; text-transform: uppercase; letter-spacing: 0.1em; color: #99f6e4; }
        .hero-number { font-size: 96px; font-weight: 900; line-height: 1.1; margin: 14px 0; color: #fff; }
        .hero-loket { font-size: 28px; font-weight: 700; color: #fef08a; }
        .side-col { display: flex; flex-direction: column; gap: 18px; }
        .panel {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 14px;
            padding: 18px;
        }
        .panel h2 { margin: 0 0 12px; font-size: 16px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.06em; }
        .call-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 14px;
            border-radius: 10px;
            background: #0f172a;
            margin-bottom: 8px;
            border-left: 5px solid #14b8a6;
        }
        .call-item strong { font-size: 24px; color: #5eead4; }
        .wait-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .wait-box {
            background: #0f172a;
            padding: 12px;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .wait-box span { font-size: 13px; color: #cbd5e1; }
        .wait-box strong { font-size: 22px; color: #38bdf8; }
        footer {
            background: #020617;
            padding: 10px 28px;
            font-size: 13px;
            color: #94a3b8;
            display: flex;
            justify-content: space-between;
        }
        @media (max-width: 960px) { main { grid-template-columns: 1fr; } .hero-number { font-size: 64px; } }
    </style>
</head>
<body>
<header>
    <div>
        <h1><?= esc($rsNama) ?></h1>
        <div class="sub">Display Informasi Antrean Loket Admisi <?= $zona ? "· Zona {$zona}" : '· Semua Zona' ?></div>
    </div>
    <div class="controls">
        <a href="<?= base_url('display-tv') ?>" class="btn <?= $zona === null ? 'active' : '' ?>">Semua Zona</a>
        <a href="<?= base_url('display-tv?zona=1') ?>" class="btn <?= $zona === 1 ? 'active' : '' ?>">Zona 1</a>
        <a href="<?= base_url('display-tv?zona=2') ?>" class="btn <?= $zona === 2 ? 'active' : '' ?>">Zona 2</a>
        <button type="button" id="btnAudio" class="btn">🔊 Aktifkan Suara TTS</button>
        <div class="clock" id="clockEl">--:--:--</div>
    </div>
</header>

<main>
    <section class="hero-call">
        <div class="hero-label">Panggilan Nomor Antrean</div>
        <div class="hero-number" id="heroTicket">---</div>
        <div class="hero-loket" id="heroLoket">Menunggu panggilan loket...</div>
        <div id="heroMeta" style="margin-top:10px;color:#ccfbf1;font-size:15px;"></div>
    </section>

    <section class="side-col">
        <div class="panel">
            <h2>Sedang Dilayani di Loket</h2>
            <div id="activeList">Memuat...</div>
        </div>
        <div class="panel">
            <h2>Sisa Antrean Menunggu</h2>
            <div class="wait-grid" id="waitingGrid">Memuat...</div>
        </div>
    </section>
</main>

<footer>
    <span id="connStatus">Menghubungkan ke stream real-time...</span>
    <span>Pasien Baru harap siapkan KTP · Pasien Lama BPJS silakan gunakan Anjungan Pendaftaran Mandiri (APM)</span>
</footer>

<script>
const zonaFilter = <?= $zona !== null ? (int) $zona : 'null' ?>;
let audioEnabled = false;
let lastEventToken = null;

function esc(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function updateClock() {
    document.getElementById('clockEl').textContent = new Date().toLocaleTimeString('id-ID', { hour12: false });
}
setInterval(updateClock, 1000);
updateClock();

document.getElementById('btnAudio').addEventListener('click', () => {
    audioEnabled = !audioEnabled;
    document.getElementById('btnAudio').textContent = audioEnabled ? '🔊 Suara TTS Aktif' : '🔇 Suara TTS Nonaktif';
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

function renderSnapshot(snap) {
    const calls = snap.active_calls || [];
    const waiting = snap.waiting_summary || [];

    if (calls.length > 0) {
        const top = calls[0];
        document.getElementById('heroTicket').textContent = top.kode_tiket;
        document.getElementById('heroLoket').textContent = top.nama_loket || top.kode_loket || 'Loket Admisi';
        document.getElementById('heroMeta').textContent = `Zona ${top.zona_layanan} · Kategori ${top.jenis_antrean} · Panggilan ke-${top.jumlah_panggil}`;

        if (lastEventToken !== null && snap.event_token && snap.event_token !== lastEventToken) {
            playDingAndSpeak(top.kode_tiket, top.nama_loket || 'Loket Admisi');
        }
        lastEventToken = snap.event_token || '';
    } else {
        document.getElementById('heroTicket').textContent = '---';
        document.getElementById('heroLoket').textContent = 'Belum ada panggilan aktif';
        document.getElementById('heroMeta').textContent = '';
    }

    document.getElementById('activeList').innerHTML = calls.length === 0
        ? '<div style="color:#94a3b8;">Belum ada antrean berstatus DIPANGGIL.</div>'
        : calls.slice(0, 6).map((c) => `
            <div class="call-item">
                <div>
                    <strong>${esc(c.kode_tiket)}</strong>
                    <div style="font-size:12px;color:#94a3b8;">Zona ${esc(c.zona_layanan)} · ${esc(c.jenis_antrean)}</div>
                </div>
                <div style="text-align:right;">
                    <div style="font-weight:700;color:#fef08a;">${esc(c.nama_loket || c.kode_loket || '-')}</div>
                    <div style="font-size:12px;color:#94a3b8;">${esc(c.waktu_panggil || '')}</div>
                </div>
            </div>
        `).join('');

    document.getElementById('waitingGrid').innerHTML = waiting.length === 0
        ? '<div style="color:#94a3b8;grid-column:1/-1;">Tidak ada antrean menunggu.</div>'
        : waiting.map((w) => `
            <div class="wait-box">
                <span>Zona ${esc(w.zona_layanan)} · ${esc(w.jenis_antrean)}</span>
                <strong>${esc(w.total_menunggu)}</strong>
            </div>
        `).join('');
}

const query = zonaFilter ? `?zona=${zonaFilter}` : '';

// SSE real-time stream dengan fallback polling
if ('EventSource' in window) {
    const es = new EventSource(`<?= base_url('api/display/stream') ?>${query}`);
    es.addEventListener('display_update', (ev) => {
        document.getElementById('connStatus').textContent = `SSE Terhubung · Sinkron ${new Date().toLocaleTimeString('id-ID')}`;
        renderSnapshot(JSON.parse(ev.data));
    });
    es.onerror = () => {
        document.getElementById('connStatus').textContent = 'Mode fallback polling aktif (2.5s)';
    };
}

async function pollStatus() {
    try {
        const res = await fetch(`<?= base_url('api/display/status') ?>${query}`);
        const json = await res.json();
        if (json.data) renderSnapshot(json.data);
    } catch {
        // ignore transient network error
    }
}
pollStatus();
setInterval(pollStatus, 4000);
</script>
</body>
</html>
