(function () {
  if (!window.location.pathname.toLowerCase().includes('e-pasien')) {
    return;
  }

  const STORAGE_KEY = 'simrs_epasien_active_kode';
  const POLL_MS     = 10000; // Update real-time tiap 10 detik
  let currentKode   = localStorage.getItem(STORAGE_KEY) || '';
  let cachedList    = [];
  let pollTimer     = null;
  let requestSeq    = 0;

  function esc(val) {
    return String(val ?? '-')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  function formatJam(timeStr) {
    if (!timeStr) return '-';
    return String(timeStr).slice(0, 5);
  }

  // 1. Pastikan wadah kartu tiket berada di paling atas konten utama /e-pasien
  function ensureMountNode() {
    let box = document.getElementById('epasienLiveTicketCard');
    if (box) return box;

    const container =
      document.querySelector('main.content') ||
      document.querySelector('.content') ||
      document.querySelector('main') ||
      document.body;

    box = document.createElement('section');
    box.id = 'epasienLiveTicketCard';
    box.className = 'ep-live-ticket-wrap';
    box.style.display = 'none';

    // Sisipkan tepat setelah header judul halaman jika ada, atau di paling atas konten
    const firstChild = container.firstElementChild;
    if (firstChild && (firstChild.matches('.page-header, .breadcrumb, header') || firstChild.querySelector('h1'))) {
      firstChild.insertAdjacentElement('afterend', box);
    } else {
      container.insertBefore(box, container.firstChild);
    }

    return box;
  }

  // 2. Render Kartu Tiket & Urutan Antrean Real-Time (Zero override palet warna tema)
  function renderTicket(ticket, list = []) {
    const box = ensureMountNode();
    if (!ticket || !ticket.kode_booking) {
      box.style.display = 'none';
      return;
    }

    currentKode = ticket.kode_booking;
    localStorage.setItem(STORAGE_KEY, currentKode);

    const rt       = ticket.antrean_realtime || {};
    const sisa     = Number(rt.sisa_antrean_di_depan ?? 0);
    const urutan   = Number(rt.urutan_anda ?? 1);
    const total    = Number(rt.total_antrean_aktif ?? 1);
    const dilayani = rt.sedang_dilayani || 'Belum dimulai';
    const updated  = (rt.updated_at || '').slice(11, 19) || '-';
    const status   = String(ticket.status_antrean || 'BOOKED').toUpperCase();

    let infoGiliran = `${sisa} antrean lagi sebelum giliran Anda`;
    if (status === 'DIPANGGIL') {
      infoGiliran = 'Giliran Anda SEKARANG — silakan masuk ke ruang poli';
    } else if (status === 'SELESAI') {
      infoGiliran = 'Pemeriksaan telah selesai';
    } else if (status === 'BATAL') {
      infoGiliran = 'Pendaftaran telah dibatalkan';
    } else if (sisa === 0) {
      infoGiliran = 'Anda berada di urutan terdepan (siap dipanggil)';
    }

    // Jika pasien punya >1 booking aktif, tampilkan pemilih ringkas
    const switcherHtml = list.length > 1
      ? `<div class="ep-ticket-switcher">
           <span>Tiket Aktif Lain:</span>
           ${list.map(item => `
             <button type="button" class="ep-chip-btn ${item.kode_booking === ticket.kode_booking ? 'is-active' : ''}"
               data-switch-kode="${esc(item.kode_booking)}">
               ${esc(item.nomor_antrean_poli)} (${esc(item.tgl_periksa)})
             </button>
           `).join('')}
         </div>`
      : '';

    box.style.display = 'block';
    box.innerHTML = `
      <div class="card ep-ticket-card">
        <div class="ep-ticket-head">
          <div>
            <div class="ep-ticket-eyebrow">TIKET PENDAFTARAN &amp; ANTREAN REAL-TIME</div>
            <div class="ep-ticket-kode-row">
              <strong class="ep-ticket-kode" id="epKodeText">${esc(ticket.kode_booking)}</strong>
              <button type="button" class="btn btn-primary ep-copy-btn" id="epCopyKodeBtn">
                Salin Kode
              </button>
            </div>
          </div>
          <div class="ep-ticket-status-col">
            <span class="badge ep-status-pill">${esc(status)}</span>
            <small class="ep-live-dot">Live • ${esc(updated)} WIB</small>
          </div>
        </div>

        <!-- Ringkasan Nomor & Posisi Antrean Real-Time -->
        <div class="ep-realtime-grid">
          <div class="ep-rt-box">
            <span class="ep-rt-label">Nomor Antrean Anda</span>
            <strong class="ep-rt-big">${esc(ticket.nomor_antrean_poli)}</strong>
            <small>Urutan ke-${urutan} dari ${total} pasien</small>
          </div>
          <div class="ep-rt-box">
            <span class="ep-rt-label">Sedang Dilayani</span>
            <strong class="ep-rt-big">${esc(dilayani)}</strong>
            <small>${esc(infoGiliran)}</small>
          </div>
        </div>

        <!-- Rincian Lengkap Pendaftaran -->
        <div class="ep-detail-grid">
          <div class="ep-detail-item">
            <span>Pasien / No. RM</span>
            <strong>${esc(ticket.nama_pasien)} (${esc(ticket.no_rm)})</strong>
          </div>
          <div class="ep-detail-item">
            <span>No. Rawat</span>
            <strong>${esc(ticket.no_rawat)}</strong>
          </div>
          <div class="ep-detail-item">
            <span>Poliklinik &amp; Zona</span>
            <strong>${esc(ticket.nama_poli)} (${esc(ticket.zona_layanan || '-')})</strong>
          </div>
          <div class="ep-detail-item">
            <span>Dokter &amp; Sesi</span>
            <strong>${esc(ticket.nama_dokter)} • Sesi ${esc(ticket.sesi)}</strong>
          </div>
          <div class="ep-detail-item">
            <span>Tanggal &amp; Jam Praktik</span>
            <strong>${esc(ticket.tgl_periksa)} (${formatJam(ticket.jam_mulai)}–${formatJam(ticket.jam_selesai)} WIB)</strong>
          </div>
          <div class="ep-detail-item">
            <span>Estimasi Dilayani</span>
            <strong>${esc(ticket.estimasi_dilayani)}</strong>
          </div>
          <div class="ep-detail-item">
            <span>Penjamin &amp; Kanal</span>
            <strong>${esc(ticket.nama_penjamin)} • ${esc(ticket.kanal_daftar)}</strong>
          </div>
          <div class="ep-detail-item">
            <span>Waktu Pendaftaran</span>
            <strong>${esc(ticket.created_at)}</strong>
          </div>
          ${ticket.no_sep ? `
          <div class="ep-detail-item ep-detail-full">
            <span>Nomor SEP BPJS</span>
            <strong>${esc(ticket.no_sep)}</strong>
          </div>` : ''}
        </div>

        ${switcherHtml}

        <div class="ep-ticket-actions">
          <button type="button" class="btn btn-outline ep-refresh-btn" id="epManualRefreshBtn">
            Perbarui Urutan Sekarang
          </button>
          <span class="ep-ticket-hint">Simpan kode booking di atas untuk Check-in mandiri di Kios APM saat hari-H.</span>
        </div>
      </div>
    `;

    // Handler Salin Kode Booking (kompatibel Android/iOS + fallback HTTP localhost)
    const copyBtn = document.getElementById('epCopyKodeBtn');
    if (copyBtn) {
      copyBtn.addEventListener('click', async () => {
        const text = ticket.kode_booking;
        let copied = false;
        if (navigator.clipboard && window.isSecureContext) {
          try { await navigator.clipboard.writeText(text); copied = true; } catch {}
        }
        if (!copied) {
          const tmp = document.createElement('textarea');
          tmp.value = text;
          tmp.style.position = 'fixed';
          tmp.style.opacity = '0';
          document.body.appendChild(tmp);
          tmp.select();
          try { copied = document.execCommand('copy'); } catch {}
          tmp.remove();
        }
        copyBtn.textContent = copied ? 'Tersalin ✓' : 'Pilih & Salin';
        setTimeout(() => { copyBtn.textContent = 'Salin Kode'; }, 2200);
      });
    }

    const refreshBtn = document.getElementById('epManualRefreshBtn');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', () => {
        refreshBtn.disabled = true;
        refreshBtn.textContent = 'Memperbarui...';
        fetchLiveTicket(currentKode, false).finally(() => {
          refreshBtn.disabled = false;
          refreshBtn.textContent = 'Perbarui Urutan Sekarang';
        });
      });
    }

    box.querySelectorAll('[data-switch-kode]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const nextKode = btn.getAttribute('data-switch-kode');
        if (nextKode) {
          currentKode = nextKode;
          localStorage.setItem(STORAGE_KEY, nextKode);
          if (pollTimer) clearInterval(pollTimer);
          fetchLiveTicket(nextKode, false);
        }
      });
    });
  }

  // 3. Ambil status real-time dari server
  async function fetchLiveTicket(kode = '', scrollIntoView = false) {
    const seq = ++requestSeq;
    const qs = kode
      ? `?kode_booking=${encodeURIComponent(kode)}`
      : '';

    try {
      const res = await fetch(`/api/e-pasien/tiket-aktif${qs}`, {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin',
      });
      if (seq !== requestSeq) return;
      if (!res.ok) {
        if (res.status === 404 && kode) {
          localStorage.removeItem(STORAGE_KEY);
          currentKode = '';
        }
        return;
      }

      const json = await res.json();
      if (seq !== requestSeq) return;
      if (json && json.data) {
        if (Array.isArray(json.list) && json.list.length > 0) {
          cachedList = json.list;
        }
        renderTicket(json.data, cachedList);
        if (scrollIntoView) {
          document.getElementById('epasienLiveTicketCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        startPolling();
      }
    } catch {
      // Abaikan sementara jika koneksi HP sedang berpindah jaringan
    }
  }

  function startPolling() {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(() => {
      if (!document.hidden && currentKode) {
        fetchLiveTicket(currentKode, false);
      }
    }, POLL_MS);
  }

  // 4. Intercept Fetch pendaftaran agar begitu HTTP 201 terbit, kode booking LANGSUNG terkunci & tampil
  const originalFetch = window.fetch.bind(window);
  window.fetch = async function (...args) {
    const response = await originalFetch(...args);
    try {
      const url = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');
      const method = String(args[1]?.method || args[0]?.method || 'GET').toUpperCase();

      if (method === 'POST' && response.ok && /registrat|booking|daftar|e-pasien/i.test(url)) {
        const cloned = response.clone();
        cloned.json().then((payload) => {
          const kb =
            payload?.data?.kode_booking ||
            payload?.kode_booking ||
            payload?.data?.registrasi?.kode_booking;
          if (kb) {
            currentKode = kb;
            localStorage.setItem(STORAGE_KEY, kb);
            if (pollTimer) clearInterval(pollTimer);
            fetchLiveTicket(kb, true);
          }
        }).catch(() => {});
      }
    } catch {}
    return response;
  };

  // 5. Saat halaman /e-pasien pertama dibuka atau di-refresh: langsung tampilkan tiket aktif
  document.addEventListener('DOMContentLoaded', () => {
    fetchLiveTicket(currentKode, false);
  });
})();
