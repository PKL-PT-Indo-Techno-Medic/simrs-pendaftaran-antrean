window.SimrsAjax = (function () {
  const controllers = new Map();

  function getCsrfName() {
    return document.querySelector('meta[name="csrf-name"]')?.getAttribute('content') || 'csrf_test_name';
  }

  function getCsrfHeaderName() {
    return document.querySelector('meta[name="csrf-header"]')?.getAttribute('content') || 'X-CSRF-TOKEN';
  }

  function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  }

  function updateCsrfToken(newHash) {
    if (!newHash) return;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) meta.setAttribute('content', newHash);

    // Sinkronkan juga hidden input CSRF di semua <form> halaman jika ada
    const csrfName = getCsrfName();
    if (csrfName) {
      document.querySelectorAll(`input[name="${csrfName}"]`).forEach((el) => {
        el.value = newHash;
      });
    }
  }

  /**
   * Request AJAX terstandar (GET / POST / PUT / PATCH / DELETE)
   * @param {string} url
   * @param {object} opts { method, data, body, headers, cancelKey, timeoutMs }
   */
  async function request(url, opts = {}) {
    const method    = String(opts.method || 'GET').toUpperCase();
    const cancelKey = opts.cancelKey || null;
    const timeoutMs = opts.timeoutMs || 12000;

    // Batalkan request sebelumnya jika cancelKey sama (mencegah hasil pencarian balapan/out-of-order)
    if (cancelKey && controllers.has(cancelKey)) {
      controllers.get(cancelKey).abort();
    }

    const ctrl = new AbortController();
    if (cancelKey) controllers.set(cancelKey, ctrl);

    const timer = setTimeout(() => ctrl.abort(), timeoutMs);

    const headers = Object.assign(
      {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      opts.headers || {}
    );

    const fetchOpts = {
      method,
      headers,
      credentials: 'same-origin',
      signal: ctrl.signal,
    };

    const payload = opts.data !== undefined ? opts.data : opts.body;
    if (method !== 'GET' && method !== 'HEAD') {
      headers[getCsrfHeaderName()] = getCsrfToken();

      if (payload instanceof FormData) {
        fetchOpts.body = payload;
      } else if (typeof payload === 'string') {
        if (!headers['Content-Type'] && !headers['content-type']) {
          headers['Content-Type'] = 'application/json';
        }
        fetchOpts.body = payload;
      } else if (payload !== undefined && payload !== null) {
        headers['Content-Type'] = 'application/json';
        fetchOpts.body = JSON.stringify(payload);
      }
    }

    try {
      const res = await fetch(url, fetchOpts);

      // Otomatis rotasi token CSRF dari header respons backend
      const nextCsrf = res.headers.get('X-CSRF-HASH');
      if (nextCsrf) updateCsrfToken(nextCsrf);

      // Jika sesi WebAuthFilter habis (30 menit idle) -> arahkan bersih ke /login
      if (res.status === 401) {
        window.location.href = '/login';
        throw new Error('Sesi berakhir, mengalihkan ke halaman login...');
      }

      const rawText = await res.text();
      let json = null;
      try {
        json = rawText ? JSON.parse(rawText) : null;
      } catch {
        json = { success: false, message: 'Respons server bukan JSON valid.' };
      }

      const bodyCsrf = json?.csrf_hash || json?.csrf_token;
      if (bodyCsrf) updateCsrfToken(bodyCsrf);

      return { ok: res.ok, status: res.status, json };
    } catch (err) {
      if (err.name === 'AbortError') {
        return { ok: false, status: 0, aborted: true, json: null };
      }
      return { ok: false, status: 0, aborted: false, json: { success: false, message: err.message } };
    } finally {
      clearTimeout(timer);
      if (cancelKey && controllers.get(cancelKey) === ctrl) {
        controllers.delete(cancelKey);
      }
    }
  }

  /**
   * Debounce: tunda eksekusi sampai user berhenti mengetik selama `waitMs`
   */
  function debounce(fn, waitMs = 250) {
    let timer = null;
    return function (...args) {
      clearTimeout(timer);
      timer = setTimeout(() => fn.apply(this, args), waitMs);
    };
  }

  /**
   * Smart Poller: auto-update real-time tanpa reload, jeda saat tab tidak aktif,
   * anti-overlap, & hanya panggil `onChange` jika isi data benar-benar berubah.
   */
  function createSmartPoller({ fetcher, onChange, intervalMs = 4000 }) {
    let lastHash = '';
    let running  = false;
    let timerId  = null;

    async function tick(force = false) {
      if (running || (document.hidden && !force)) return;
      running = true;
      try {
        const data = await fetcher();
        if (data === null || data === undefined) return;
        const hash = JSON.stringify(data);
        if (force || hash !== lastHash) {
          lastHash = hash;
          onChange(data);
        }
      } finally {
        running = false;
      }
    }

    function start() {
      stop();
      tick(true);
      timerId = setInterval(() => tick(false), intervalMs);
    }

    function stop() {
      if (timerId) clearInterval(timerId);
      timerId = null;
    }

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && timerId) tick(false);
    });

    return { start, stop, refreshNow: () => tick(true) };
  }

  function esc(str) {
    return String(str ?? '-')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  return { request, debounce, createSmartPoller, esc, getCsrfToken, updateCsrfToken };
})();
