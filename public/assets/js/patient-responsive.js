document.addEventListener('DOMContentLoaded', function () {
  const sidebar = document.querySelector('.app-shell > aside.sidebar');
  const topbar  = document.querySelector('.app-shell > .main-area > header.topbar');

  if (!sidebar || !topbar) return;

  // Aktifkan drawer mobile HANYA untuk peran PASIEN (Admin/Admisi tetap utuh)
  // Diutamakan dari class body.role-pasien yang diset oleh server (layouts/admin.php)
  const sidebarText = (sidebar.textContent || '').toUpperCase();
  const topbarText = (topbar.textContent || '').toUpperCase();
  const isStaffView =
    sidebarText.includes('SISTEM & AKSES') ||
    sidebarText.includes('ANTREAN & LOKET') ||
    /\b(ADMIN|ADMISI|APM_KIOSK)\b/.test(topbarText);

  const isPatientView = !isStaffView && (
    document.body.classList.contains('role-pasien') ||
    sidebarText.includes('PORTAL E-PASIEN') ||
    topbarText.includes('PASIEN')
  );

  if (!isPatientView) return;

  document.body.classList.add('role-pasien');

  // 1. Pasang tombol Menu (Hamburger SVG) di sisi kiri Topbar
  const menuBtn = document.createElement('button');
  menuBtn.type = 'button';
  menuBtn.className = 'patient-menu-btn';
  menuBtn.setAttribute('aria-label', 'Buka menu navigasi pasien');
  menuBtn.setAttribute('aria-expanded', 'false');
  menuBtn.innerHTML =
    '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">' +
    '<line x1="3" y1="6" x2="21" y2="6"></line>' +
    '<line x1="3" y1="12" x2="21" y2="12"></line>' +
    '<line x1="3" y1="18" x2="21" y2="18"></line>' +
    '</svg><span>Menu</span>';
  topbar.insertBefore(menuBtn, topbar.firstChild);

  // 2. Pasang tombol tutup (x) di pojok sidebar saat mode drawer mobile
  // Catatan: jangan set sidebar.style.position inline agar tidak menimpa position: fixed di CSS mobile
  const closeBtn = document.createElement('button');
  closeBtn.type = 'button';
  closeBtn.className = 'patient-drawer-close';
  closeBtn.setAttribute('aria-label', 'Tutup menu');
  closeBtn.innerHTML = '&times;';
  sidebar.appendChild(closeBtn);

  // 3. Pasang backdrop klik-luar
  const backdrop = document.createElement('div');
  backdrop.className = 'patient-drawer-backdrop';
  document.body.appendChild(backdrop);

  function setDrawer(open) {
    document.body.classList.toggle('patient-drawer-open', open);
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  menuBtn.addEventListener('click', () => setDrawer(!document.body.classList.contains('patient-drawer-open')));
  closeBtn.addEventListener('click', () => setDrawer(false));
  backdrop.addEventListener('click', () => setDrawer(false));

  // Tutup drawer otomatis saat link menu diklik, tekan ESC, atau kembali ke layar desktop
  sidebar.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => setDrawer(false));
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') setDrawer(false);
  });
  window.addEventListener('resize', () => {
    if (window.innerWidth > 900) setDrawer(false);
  });
});
