/**
 * Client-side helper seragam untuk mengonsumsi endpoint Server-Side Pagination,
 * Sorting, Multi-Filter, serta rotasi token CSRF otomatis.
 */
window.SimrsAdmin = (() => {
    function getCsrfToken() {
        if (window.SimrsAjax) return window.SimrsAjax.getCsrfToken();
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function getCsrfHeaderName() {
        const meta = document.querySelector('meta[name="csrf-header"]');
        return meta ? meta.getAttribute('content') : 'X-CSRF-TOKEN';
    }

    function updateCsrfToken(token) {
        if (window.SimrsAjax) {
            window.SimrsAjax.updateCsrfToken(token);
            return;
        }
        if (!token) return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', token);
        const csrfName = document.querySelector('meta[name="csrf-name"]')?.getAttribute('content') || 'csrf_test_name';
        document.querySelectorAll(`input[name="${csrfName}"]`).forEach((el) => {
            el.value = token;
        });
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function toast(message, type = 'success') {
        let box = document.getElementById('toastBox');
        if (!box) {
            box = document.createElement('div');
            box.id = 'toastBox';
            box.className = 'toast-box';
            document.body.appendChild(box);
        }
        const item = document.createElement('div');
        item.className = `toast ${type}`;
        item.textContent = message;
        box.appendChild(item);
        setTimeout(() => item.remove(), 3500);
    }

    async function apiRequest(url, options = {}) {
        if (window.SimrsAjax) {
            const res = await window.SimrsAjax.request(url, {
                method: options.method || 'GET',
                data: options.body !== undefined ? options.body : options.data,
                headers: options.headers,
                cancelKey: options.cancelKey,
                timeoutMs: options.timeoutMs,
            });
            if (res.aborted) {
                const abortErr = new Error('Permintaan dibatalkan.');
                abortErr.aborted = true;
                throw abortErr;
            }
            const json = res.json || {};
            if (!res.ok) {
                const errMsg = json.message || `Permintaan gagal (HTTP ${res.status})`;
                const err = new Error(errMsg);
                err.status = res.status;
                err.errors = json.errors || {};
                throw err;
            }
            return json;
        }

        const method = (options.method || 'GET').toUpperCase();
        const headers = Object.assign(
            {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            options.headers || {}
        );

        if (method !== 'GET' && method !== 'HEAD') {
            headers[getCsrfHeaderName()] = getCsrfToken();
            if (options.body && typeof options.body !== 'string') {
                headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(options.body);
            }
        }

        const res = await fetch(url, Object.assign({}, options, { method, headers }));
        const nextCsrf = res.headers.get('X-CSRF-HASH');
        if (nextCsrf) {
            updateCsrfToken(nextCsrf);
        }
        if (res.status === 401) {
            window.location.href = '/login';
            throw new Error('Sesi berakhir, mengalihkan ke halaman login...');
        }
        const json = await res.json().catch(() => ({}));
        if (json.csrf_hash || json.csrf_token) {
            updateCsrfToken(json.csrf_hash || json.csrf_token);
        }

        if (!res.ok) {
            const errMsg = json.message || `Permintaan gagal (HTTP ${res.status})`;
            const err = new Error(errMsg);
            err.status = res.status;
            err.errors = json.errors || {};
            throw err;
        }
        return json;
    }

    function createServerTable(config) {
        const state = {
            page: 1,
            per_page: config.perPage || 20,
            sort_by: config.defaultSort || 'id',
            sort_dir: config.defaultDir || 'asc',
            search: '',
            filters: {},
        };

        const tbody = document.querySelector(config.tbodySelector);
        const metaInfo = document.querySelector(config.metaSelector);
        const prevBtn = document.querySelector(config.prevSelector);
        const nextBtn = document.querySelector(config.nextSelector);
        const searchInput = config.searchSelector ? document.querySelector(config.searchSelector) : null;
        const perPageSelect = config.perPageSelector ? document.querySelector(config.perPageSelector) : null;

        function buildQueryUrl() {
            const qs = new URLSearchParams({
                page: state.page,
                per_page: state.per_page,
                sort_by: state.sort_by,
                sort_dir: state.sort_dir,
            });
            if (state.search) qs.set('search', state.search);
            Object.entries(state.filters).forEach(([k, v]) => {
                if (v !== '' && v !== null && v !== undefined) {
                    qs.set(k, v);
                }
            });
            return `${config.endpoint}?${qs.toString()}`;
        }

        function applyData(res) {
            const rows = (res && res.data) || [];
            const meta = (res && res.meta) || {};

            if (rows.length === 0) {
                tbody.innerHTML = `<tr><td colspan="${config.colCount || 6}" style="text-align:center;color:#64748b;">Tidak ada data yang sesuai.</td></tr>`;
            } else {
                tbody.innerHTML = rows.map(config.renderRow).join('');
            }

            if (metaInfo) {
                metaInfo.textContent = `Halaman ${meta.current_page || 1} dari ${meta.total_pages || 1} (Total ${meta.total_data || 0} data)`;
            }
            if (prevBtn) prevBtn.disabled = !meta.has_prev;
            if (nextBtn) nextBtn.disabled = !meta.has_next;
        }

        async function load() {
            tbody.innerHTML = `<tr><td colspan="${config.colCount || 6}" style="text-align:center;color:#64748b;">Memuat data...</td></tr>`;
            try {
                const res = await apiRequest(buildQueryUrl());
                applyData(res);
            } catch (e) {
                if (e.aborted) return;
                tbody.innerHTML = `<tr><td colspan="${config.colCount || 6}" style="text-align:center;color:#dc2626;">${escapeHtml(e.message)}</td></tr>`;
            }
        }

        let debounceTimer = null;
        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    state.search = e.target.value.trim();
                    state.page = 1;
                    load();
                }, 250);
            });
        }

        if (perPageSelect) {
            perPageSelect.addEventListener('change', (e) => {
                state.per_page = parseInt(e.target.value, 10) || 20;
                state.page = 1;
                load();
            });
        }

        if (config.filterSelectors) {
            Object.entries(config.filterSelectors).forEach(([filterKey, selector]) => {
                const el = document.querySelector(selector);
                if (!el) return;
                el.addEventListener('change', (e) => {
                    state.filters[filterKey] = e.target.value;
                    state.page = 1;
                    load();
                });
            });
        }

        document.querySelectorAll(config.sortHeaderSelector || 'th.sortable').forEach((th) => {
            th.addEventListener('click', () => {
                const key = th.dataset.sort;
                if (!key) return;
                if (state.sort_by === key) {
                    state.sort_dir = state.sort_dir === 'asc' ? 'desc' : 'asc';
                } else {
                    state.sort_by = key;
                    state.sort_dir = 'asc';
                }
                state.page = 1;
                load();
            });
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                if (state.page > 1) {
                    state.page -= 1;
                    load();
                }
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                state.page += 1;
                load();
            });
        }

        if (!config.skipInitialLoad) {
            load();
        }
        return { reload: load, getRequestUrl: buildQueryUrl, applyData, state };
    }

    return {
        escapeHtml,
        toast,
        apiRequest,
        createServerTable,
    };
})();
