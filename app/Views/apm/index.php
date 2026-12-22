<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
    <meta name="csrf-header" content="<?= esc(config('Security')->headerName) ?>">
    <title><?= esc($title) ?> | <?= esc($rsNama) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #0f172a;
            color: #ffffff;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        header {
            background: #1e88e5;
            padding: 18px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        header h1 { margin: 0; font-size: 24px; }
        .step-badge {
            background: #0f172a;
            color: #93c5fd;
            padding: 8px 16px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 15px;
        }
        main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .kiosk-panel {
            background: #ffffff;
            color: #0f172a;
            width: 100%;
            max-width: 780px;
            border-radius: 18px;
            padding: 32px;
            box-shadow: 0 24px 60px rgba(0,0,0,0.45);
        }
        .kiosk-title { margin: 0 0 8px; font-size: 28px; color: #0f172a; }
        .kiosk-sub { margin: 0 0 24px; font-size: 17px; color: #334155; }
        /* NFR-06: Tombol minimal 48x48 px, kontras tinggi */
        .kiosk-btn {
            min-width: 48px;
            min-height: 64px;
            padding: 16px 24px;
            border-radius: 12px;
            border: 2px solid transparent;
            font-size: 20px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            width: 100%;
        }
        .kiosk-btn-primary { background: #1e88e5; color: #ffffff; }
        .kiosk-btn-primary:hover { background: #1565c0; }
        .kiosk-btn-secondary { background: #0f172a; color: #ffffff; }
        .kiosk-btn-warning { background: #b45309; color: #ffffff; }
        .kiosk-btn-outline { background: #f8fafc; color: #0f172a; border-color: #0f172a; }
        .kiosk-input {
            width: 100%;
            min-height: 64px;
            font-size: 24px;
            padding: 12px 16px;
            border: 3px solid #0f172a;
            border-radius: 12px;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .keypad {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin: 16px 0;
        }
        .key-btn {
            min-height: 56px;
            min-width: 56px;
            font-size: 22px;
            font-weight: 700;
            border: 2px solid #cbd5e1;
            border-radius: 10px;
            background: #f1f5f9;
            color: #0f172a;
            cursor: pointer;
        }
        .key-btn:active { background: #cbd5e1; }
        .step-section { display: none; }
        .step-section.active { display: block; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .summary-box {
            background: #f1f5f9;
            border: 2px solid #0f172a;
            border-radius: 12px;
            padding: 18px;
            font-size: 18px;
            line-height: 1.7;
            margin-bottom: 20px;
        }
        .status-banner {
            padding: 20px;
            border-radius: 12px;
            font-size: 18px;
            line-height: 1.6;
            margin-bottom: 18px;
            border: 2px solid;
        }
        .banner-201 { background: #ccfbf1; border-color: #0f766e; color: #115e59; }
        .banner-202 { background: #fef3c7; border-color: #b45309; color: #78350f; }
        .banner-409 { background: #ffedd5; border-color: #c2410c; color: #7c2d12; }
        .banner-422 { background: #fee2e2; border-color: #b91c1c; color: #7f1d1d; }
        @media (max-width: 680px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<header>
    <div>
        <h1><?= esc($rsNama) ?> — Anjungan Pendaftaran Mandiri (APM)</h1>
    </div>
    <div class="step-badge" id="stepIndicator">Langkah 1 dari 4</div>
</header>

<main>
    <div class="kiosk-panel">
        <!-- LANGKAH 1: PILIH CHECK-IN / PASIEN BARU -->
        <section id="step1" class="step-section active">
            <h2 class="kiosk-title">Selamat Datang</h2>
            <p class="kiosk-sub">Silakan sentuh pilihan layanan Anda di bawah ini:</p>
            <div style="display:flex;flex-direction:column;gap:16px;">
                <button type="button" class="kiosk-btn kiosk-btn-primary" style="min-height:92px;font-size:24px;" onclick="goStep(2)">
                    ✓ CHECK-IN PASIEN LAMA (SUDAH DAFTAR)
                </button>
                <a href="<?= base_url('antrean-tiket') ?>" class="kiosk-btn kiosk-btn-secondary" style="min-height:76px;font-size:20px;">
                    🎫 PASIEN BARU / ESKALASI LOKET ADMISI
                </a>
            </div>
        </section>

        <!-- LANGKAH 2: SCAN QR / KETIK NOMOR BPJS ATAU KODE BOOKING -->
        <section id="step2" class="step-section">
            <h2 class="kiosk-title">Pindai QR atau Ketik Nomor BPJS / Kode Booking</h2>
            <p class="kiosk-sub">Arahkan kartu QR ke pemindai atau ketik angka di layar:</p>

            <input type="text" id="apmScanInput" class="kiosk-input" placeholder="Kode Booking atau 13 digit No. BPJS" autocomplete="off">

            <div class="keypad">
                <button type="button" class="key-btn" onclick="appendKey('1')">1</button>
                <button type="button" class="key-btn" onclick="appendKey('2')">2</button>
                <button type="button" class="key-btn" onclick="appendKey('3')">3</button>
                <button type="button" class="key-btn" onclick="appendKey('4')">4</button>
                <button type="button" class="key-btn" onclick="appendKey('5')">5</button>
                <button type="button" class="key-btn" onclick="appendKey('6')">6</button>
                <button type="button" class="key-btn" onclick="appendKey('7')">7</button>
                <button type="button" class="key-btn" onclick="appendKey('8')">8</button>
                <button type="button" class="key-btn" onclick="appendKey('9')">9</button>
                <button type="button" class="key-btn" onclick="clearInput()">HAPUS</button>
                <button type="button" class="key-btn" onclick="appendKey('0')">0</button>
                <button type="button" class="key-btn" onclick="backspaceInput()">⌫</button>
            </div>

            <div id="lookupError" class="status-banner banner-422" style="display:none;"></div>

            <div class="grid-2">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="goStep(1)">← Kembali</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" onclick="lookupReservation()">Lanjut Cari Data →</button>
            </div>
        </section>

        <!-- LANGKAH 3: KONFIRMASI DATA KUNJUNGAN -->
        <section id="step3" class="step-section">
            <h2 class="kiosk-title">Konfirmasi Data Kunjungan Anda</h2>
            <p class="kiosk-sub">Periksa kesesuaian nama, poliklinik, dan dokter tujuan Anda:</p>

            <div id="confirmSummary" class="summary-box"></div>

            <div class="grid-2">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="goStep(2)">← Ganti Kode</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" id="btnConfirmCheckin" onclick="submitCheckin()">
                    KONFIRMASI &amp; CHECK-IN SEKARANG ✓
                </button>
            </div>
        </section>

        <!-- LANGKAH 4: HASIL CHECK-IN (CETAK ANTREAN/SEP ATAU FALLBACK ESKALASI) -->
        <section id="step4" class="step-section">
            <h2 class="kiosk-title" id="resultTitle">Hasil Check-In</h2>
            <div id="resultBanner" class="status-banner"></div>
            <div id="resultDetails" class="summary-box" style="display:none;"></div>

            <div class="grid-2" id="resultActions">
                <button type="button" class="kiosk-btn kiosk-btn-outline" onclick="resetKiosk()">Selesai / Kembali ke Awal</button>
                <button type="button" class="kiosk-btn kiosk-btn-primary" id="btnPrintSlip" onclick="window.print()" style="display:none;">🖨 Cetak Antrean &amp; SEP</button>
                <a href="<?= base_url('antrean-tiket') ?>" class="kiosk-btn kiosk-btn-warning" id="btnGoEscalation" style="display:none;">
                    🎫 Ambil Tiket Loket Eskalasi
                </a>
            </div>
        </section>
    </div>
</main>

<script src="<?= base_url('assets/js/admin-table.js') ?>"></script>
<script>
const esc = SimrsAdmin.escapeHtml;
let currentBooking = null;

function goStep(n) {
    document.querySelectorAll('.step-section').forEach((s) => s.classList.remove('active'));
    document.getElementById(`step${n}`).classList.add('active');
    document.getElementById('stepIndicator').textContent = `Langkah ${n} dari 4`;
    if (n === 2) {
        document.getElementById('lookupError').style.display = 'none';
        setTimeout(() => document.getElementById('apmScanInput').focus(), 50);
    }
}

function appendKey(ch) {
    const el = document.getElementById('apmScanInput');
    el.value += ch;
    el.focus();
}
function backspaceInput() {
    const el = document.getElementById('apmScanInput');
    el.value = el.value.slice(0, -1);
    el.focus();
}
function clearInput() {
    const el = document.getElementById('apmScanInput');
    el.value = '';
    el.focus();
}

// USB HID QR Scanner keyboard-wedge listener (capture cepat <80ms per karakter hingga Enter pada Langkah 2)
let hidBuffer = '';
let hidLastTs = 0;
document.addEventListener('keydown', (e) => {
    const step2Active = document.getElementById('step2').classList.contains('active');
    if (!step2Active) return;
    if (document.activeElement === document.getElementById('apmScanInput')) return;

    const now = performance.now();
    if (now - hidLastTs > 120) {
        hidBuffer = '';
    }
    hidLastTs = now;

    if (e.key === 'Enter' && hidBuffer.length >= 4) {
        e.preventDefault();
        document.getElementById('apmScanInput').value = hidBuffer;
        hidBuffer = '';
        lookupReservation();
    } else if (e.key.length === 1) {
        hidBuffer += e.key;
    }
});

document.getElementById('apmScanInput').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        lookupReservation();
    }
});

async function lookupReservation() {
    const code = document.getElementById('apmScanInput').value.trim();
    const errBox = document.getElementById('lookupError');
    errBox.style.display = 'none';

    if (!code) {
        errBox.textContent = 'Silakan pindai QR Kode Booking atau masukkan Nomor Kartu BPJS.';
        errBox.style.display = 'block';
        return;
    }

    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/apm/lookup') ?>', {
            method: 'POST',
            body: { scan_code: code }
        });
        currentBooking = res.data || {};
        document.getElementById('confirmSummary').innerHTML = `
            <div><strong>Kode Booking:</strong> ${esc(currentBooking.kode_booking || code)}</div>
            <div><strong>Nama Pasien:</strong> ${esc(currentBooking.nama_lengkap || '-')}</div>
            <div><strong>No. RM:</strong> ${esc(currentBooking.no_rm || '-')}</div>
            <div><strong>Poliklinik:</strong> ${esc(currentBooking.nama_poli || '-')}</div>
            <div><strong>Dokter:</strong> ${esc(currentBooking.nama_dokter || '-')}</div>
            <div><strong>Tanggal Periksa:</strong> ${esc(currentBooking.tgl_periksa || '-')}</div>
        `;
        goStep(3);
    } catch (err) {
        errBox.innerHTML = `${esc(err.message)} <br><small>Jika belum mendaftar daring, silakan ambil tiket di Loket Admisi.</small>`;
        errBox.style.display = 'block';
    }
}

async function submitCheckin() {
    if (!currentBooking || !currentBooking.kode_booking) return;
    const banner = document.getElementById('resultBanner');
    const details = document.getElementById('resultDetails');
    const btnPrint = document.getElementById('btnPrintSlip');
    const btnEsc = document.getElementById('btnGoEscalation');

    btnPrint.style.display = 'none';
    btnEsc.style.display = 'none';
    details.style.display = 'none';

    try {
        const res = await SimrsAdmin.apiRequest('<?= base_url('api/apm/checkin') ?>', {
            method: 'POST',
            body: { kode_booking: currentBooking.kode_booking }
        });
        const d = res.data || {};
        if (res.http_status === 202) {
            document.getElementById('resultTitle').textContent = 'Check-In Berhasil (SEP Diproses Otomatis)';
            banner.className = 'status-banner banner-202';
            banner.innerHTML = `<strong>Antrean Anda SUDAH TERCATAT!</strong><br>${esc(res.message)}<br>Silakan langsung menuju ruang tunggu poliklinik.`;
        } else {
            document.getElementById('resultTitle').textContent = 'Check-In Berhasil — Silakan Cetak';
            banner.className = 'status-banner banner-201';
            banner.innerHTML = `<strong>Check-In Selesai!</strong><br>${esc(res.message)}`;
        }
        details.style.display = 'block';
        details.innerHTML = `
            <div><strong>No. Antrean Poli:</strong> ${esc(d.nomor_antrean || '-')}</div>
            <div><strong>No. Rawat:</strong> ${esc(d.no_rawat || '-')}</div>
            <div><strong>Nomor SEP BPJS:</strong> ${esc(d.no_sep || 'Menunggu sinkronisasi otomatis')}</div>
        `;
        btnPrint.style.display = 'inline-flex';
        goStep(4);
    } catch (err) {
        if (err.status === 409) {
            document.getElementById('resultTitle').textContent = 'Jadwal Penuh atau Sudah Terdaftar';
            banner.className = 'status-banner banner-409';
            banner.innerHTML = `<strong>${esc(err.message)}</strong><br>Silakan hubungi petugas loket untuk penjadwalan ulang.`;
            btnEsc.style.display = 'inline-flex';
        } else {
            document.getElementById('resultTitle').textContent = 'Perlu Bantuan Loket Eskalasi';
            banner.className = 'status-banner banner-422';
            banner.innerHTML = `<strong>${esc(err.message)}</strong><br>Mohon sentuh tombol di bawah untuk mengambil tiket <strong>Loket Eskalasi BPJS</strong>.`;
            btnEsc.style.display = 'inline-flex';
        }
        goStep(4);
    }
}

function resetKiosk() {
    currentBooking = null;
    clearInput();
    goStep(1);
}
</script>
</body>
</html>
