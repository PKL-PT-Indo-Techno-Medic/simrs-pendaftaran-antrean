(function () {
  const path = window.location.pathname.toLowerCase().replace(/\/+$/, '');
  const isDashboardPage = path === '/dashboard' || path.endsWith('/dashboard');
  if (!isDashboardPage) return;

  const STORAGE_KEY = 'simrs_epasien_active_kode';
  const POLL_MS     = 10000;
  let currentKode   = localStorage.getItem(STORAGE_KEY) || '';
  let pollTimer     = null;
  let requestSeq    = 0;

  function esc(val) {
    return String(val ?? '-')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  function formatJam(timeStr) {
    return timeStr ? String(timeStr).slice(0, 5) : '-';
  }

  // Deteksi ketat khusus peran PASIEN (tidak boleh aktif di akun ADMIN/ADMISI/APM)
  function isPatientAccount() {
    if (document.body.classList.contains('role-pasien')) return true;

    const sidebarText = (document.querySelector('aside.sidebar')?.textContent || '').toUpperCase();
    const topbarText  = (document.querySelector('header.topbar')?.textContent || '').toUpperCase();

    const isStaff =
      sidebarText.includes('SISTEM & AKSES') ||
      sidebarText.includes('ANTREAN & LOKET') ||
      /\b(ADMIN|ADMISI|APM_KIOSK)\b/.test(topbarText);

    if (isStaff) return false;

    return topbarText.includes('PASIEN') || sidebarText.includes('PORTAL E-PASIEN');
  }

  // Temukan posisi tepat di bawah Card CTA "Selamat Datang ..." pada /dashboard
  function findAnchorCard(container) {
    const candidates = container.querySelectorAll('.card, section, .welcome-card, .hero-card, [class*="welcome"], [class*="hero"]');
    for (const el of candidates) {
      if (el.id === 'epasienLiveTicketCard' || el.closest('#epasienLiveTicketCard')) continue;
      if (/selamat\s+datang/i.test(el.textContent || '')) {
        return el.closest('main.content > *') || el;
      }
    }

    const first = container.firstElementChild;
    if (first && (first.matches('.page-header, .breadcrumb, header') || first.querySelector('h1'))) {
      return first;
    }
    return null;
  }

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

    const anchor = findAnchorCard(container);
    if (anchor) {
      anchor.insertAdjacentElement('afterend', box);
    } else {
      container.insertBefore(box, container.firstChild);
    }

    return box;
  }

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
    let langkahBerikut = 'Tunjukkan/salin Kode Booking ini di mesin Kios APM saat hari-H untuk Check-in & cetak SEP.';

    if (status === 'CHECKED_IN') {
      langkahBerikut = 'Anda sudah Check-in. Silakan menunggu panggilan di ruang tunggu poliklinik.';
    } else if (status === 'PENDING_BRIDGING') {
      langkahBerikut = 'Pendaftaran lokal aman. Penerbitan SEP BPJS sedang diproses otomatis oleh sistem.';
    } else if (status === 'DIPANGGIL') {
      infoGiliran    = 'Giliran Anda SEKARANG — silakan masuk ke ruang poli';
      langkahBerikut = 'Harap segera menuju ruang pemeriksaan poliklinik.';
    } else if (status === 'SELESAI') {
      infoGiliran    = 'Pemeriksaan telah selesai';
      langkahBerikut = 'Kunjungan ini telah selesai. Anda dapat mendaftar kembali untuk jadwal berikutnya.';
    } else if (sisa === 0) {
      infoGiliran    = 'Anda di urutan terdepan (siap dipanggil)';
    }

    const activeList = (Array.isArray(list) ? list : [])
      .filter(item => String(item.status_antrean || '').toUpperCase() !== 'BATAL');

    const switcherHtml = activeList.length > 1
      ? `<div class="ep-ticket-switcher">
           <span>Booking Aktif Anda (${activeList.length}):</span>
           ${activeList.map(item => `
             <button type="button" class="ep-chip-btn ${item.kode_booking === ticket.kode_booking ? 'is-active' : ''}"
               data-switch-kode="${esc(item.kode_booking)}">
               ${esc(item.nomor_antrean_poli)} · ${esc(item.tgl_periksa)} (${esc(item.status_antrean)})
             </button>
           `).join('')}
         </div>`
      : '';

    box.style.display = 'block';
    box.innerHTML = `
      <div class="card ep-ticket-card">
        <div class="ep-ticket-head">
          <div class="ep-ticket-title-group">
            <div class="ep-ticket-eyebrow">BOOKING AKTIF &amp; ANTREAN REAL-TIME PASIEN MANDIRI</div>
            <div class="ep-ticket-kode-row">
              <strong class="ep-ticket-kode" id="epKodeText">${esc(ticket.kode_booking)}</strong>
              <button type="button" class="btn btn-primary ep-copy-btn" id="epCopyKodeBtn">Salin Kode</button>
            </div>
          </div>
          <div class="ep-ticket-status-col">
            <span class="badge ep-status-pill">${esc(status)}</span>
            <small class="ep-live-dot">Live · ${esc(updated)} WIB</small>
          </div>
        </div>

        <div class="ep-realtime-grid">
          <div class="ep-rt-box">
            <span class="ep-rt-label">Nomor Antrean Anda</span>
            <strong class="ep-rt-big">${esc(ticket.nomor_antrean_poli)}</strong>
            <small>Urutan ke-${urutan} dari ${total} antrean aktif</small>
          </div>
          <div class="ep-rt-box">
            <span class="ep-rt-label">Sedang Dilayani Poli</span>
            <strong class="ep-rt-big">${esc(dilayani)}</strong>
            <small>${esc(infoGiliran)}</small>
          </div>
        </div>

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
            <strong>${esc(ticket.nama_dokter)} · Sesi ${esc(ticket.sesi)}</strong>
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
            <strong>${esc(ticket.nama_penjamin)} · ${esc(ticket.kanal_daftar)}</strong>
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
          <div class="ep-ticket-btn-group">
            <button type="button" class="btn btn-outline ep-refresh-btn" id="epManualRefreshBtn">Perbarui Antrean</button>
          </div>
          <span class="ep-ticket-hint">${esc(langkahBerikut)}</span>
        </div>
      </div>
    `;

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
        if (copied) {
          copyBtn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>Tersalin';
        } else {
          copyBtn.textContent = 'Pilih & Salin';
        }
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
          refreshBtn.textContent = 'Perbarui Antrean';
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

  async function fetchLiveTicket(kode = '', scrollIntoView = false) {
    const seq = ++requestSeq;
    try {
      const listRes = await fetch('/api/e-pasien/tiket-aktif', {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin',
      });
      if (seq !== requestSeq || !listRes.ok) return;

      const listJson = await listRes.json();
      if (seq !== requestSeq) return;
      const rawList  = Array.isArray(listJson.list) ? listJson.list : (listJson.data ? [listJson.data] : []);
      const allList  = rawList.filter(item => item && String(item.status_antrean || '').toUpperCase() !== 'BATAL');

      let selected = null;
      if (kode) {
        selected = allList.find(item => item.kode_booking === kode) || null;
      }

      if (!selected && allList.length > 0) {
        selected = allList[0];
      }

      if (selected) {
        renderTicket(selected, allList);
        if (scrollIntoView) {
          document.getElementById('epasienLiveTicketCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        startPolling();
      } else {
        localStorage.removeItem(STORAGE_KEY);
        currentKode = '';
        renderTicket(null, []);
      }
    } catch {}
  }

  function startPolling() {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(() => {
      if (!document.hidden && currentKode) {
        fetchLiveTicket(currentKode, false);
      }
    }, POLL_MS);
  }

  // Tangkap otomatis setiap booking baru dari /e-pasien (/api/portal/booking atau /api/v1/registrations)
  const originalFetch = window.fetch.bind(window);
  window.fetch = async function (...args) {
    const response = await originalFetch(...args);
    try {
      const url    = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');
      const method = String(args[1]?.method || args[0]?.method || 'GET').toUpperCase();

      if (method === 'POST' && response.ok && /portal\/booking|registrations/i.test(url)) {
        response.clone().json().then((payload) => {
          const kb = payload?.data?.kode_booking || payload?.kode_booking;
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

  document.addEventListener('DOMContentLoaded', () => {
    if (!isPatientAccount()) return;
    fetchLiveTicket(currentKode, false);
  });
})();
