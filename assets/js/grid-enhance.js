/**
 * Monthly check sheet grids (Bake Oven, Paint Viscosity, Washing, Sub Assembly,
 * 3S-3T): small layout upgrades that need no per-page code.
 *   1. Month / Year / Prev / Next become one compact switcher: ‹ [Month] [Year] ›
 *      (the original selects and buttons are moved, so their listeners keep working).
 *   2. Today's column (or row) is highlighted and scrolled into view.
 *   3. The colour legend moves above the grid, where it's read before the cells.
 * Pages without these elements are left untouched.
 */
(function () {
    const $ = (id) => document.getElementById(id);
    const monthSel = $('f_month'), yearSel = $('f_year');
    const prevBtn = $('btn-prev-month'), nextBtn = $('btn-next-month');
    const wrap = document.querySelector('.checksheet-card .table-wrap');

    // ---- 1. Compact month switcher ----
    if (monthSel && yearSel && prevBtn && nextBtn) {
        const blockOf = (el) => el.closest('.field-block');
        const mBlock = blockOf(monthSel), yBlock = blockOf(yearSel), nBlock = blockOf(prevBtn);
        if (mBlock && yBlock && nBlock) {
            const block = document.createElement('div');
            block.className = 'field-block month-switch-block';
            block.innerHTML = '<label>Periode</label><div class="month-switch"></div>';
            const box = block.querySelector('.month-switch');
            prevBtn.innerHTML = '&lsaquo;'; prevBtn.title = 'Bulan sebelumnya'; prevBtn.setAttribute('aria-label', 'Bulan sebelumnya');
            nextBtn.innerHTML = '&rsaquo;'; nextBtn.title = 'Bulan berikutnya'; nextBtn.setAttribute('aria-label', 'Bulan berikutnya');
            monthSel.setAttribute('aria-label', 'Bulan'); yearSel.setAttribute('aria-label', 'Tahun');
            box.append(prevBtn, monthSel, yearSel, nextBtn);
            mBlock.replaceWith(block);
            yBlock.remove();
            nBlock.remove();
        }
    }

    // ---- 3. Legend above the grid ----
    const legend = document.querySelector('.checksheet-card .grid-legend');
    if (legend && wrap) {
        legend.classList.add('grid-legend-top');
        wrap.parentNode.insertBefore(legend, wrap);
    }

    // ---- 2. Highlight + scroll to today ----
    if (!wrap) return;
    const todayStr = (typeof TODAY !== 'undefined' && TODAY) ? TODAY : new Date().toISOString().slice(0, 10);
    const [ty, tm, td] = todayStr.split('-').map(Number);
    let lastScrolled = '';

    function markToday() {
        wrap.querySelectorAll('.is-today-col, .is-today-row').forEach((el) => el.classList.remove('is-today-col', 'is-today-row'));
        if (!monthSel || !yearSel) return;
        if (+monthSel.value !== tm || +yearSel.value !== ty) return;

        const cells = new Set();
        wrap.querySelectorAll(`tbody [data-day="${td}"]`).forEach((el) => {
            const cell = el.closest('td'); if (cell) cells.add(cell);
        });
        if (!cells.size) return;
        const rows = new Set([...cells].map((c) => c.parentElement));

        let target = null;
        if (rows.size === 1 && cells.size > 1) {
            // Days run down the rows (Washing): highlight the whole row.
            target = [...rows][0];
            target.classList.add('is-today-row');
        } else {
            // Days run across as columns: highlight the cells + the day header.
            cells.forEach((c) => c.classList.add('is-today-col'));
            const headRow = wrap.querySelector('thead tr:last-child') || wrap.querySelector('thead tr');
            if (headRow) {
                for (const th of headRow.cells) {
                    if ((th.textContent.trim().match(/^\d+/) || [])[0] === String(td)) { th.classList.add('is-today-col'); target = th; break; }
                }
            }
            target = target || [...cells][0];
        }

        // Scroll today into view once per month shown (not on every re-render).
        const key = `${monthSel.value}-${yearSel.value}`;
        if (target && lastScrolled !== key) {
            lastScrolled = key;
            const w = wrap.getBoundingClientRect(), r = target.getBoundingClientRect();
            if (rows.size === 1 && cells.size > 1) {
                wrap.scrollTop += (r.top - w.top) - wrap.clientHeight / 3;
            } else {
                wrap.scrollLeft += (r.left - w.left) - wrap.clientWidth / 2 + r.width / 2;
            }
        }
    }

    let t = null;
    new MutationObserver(() => { clearTimeout(t); t = setTimeout(markToday, 60); })
        .observe(wrap, { childList: true, subtree: true });
    markToday();
})();

/**
 * Save indicator for every page: watches the auto-save calls (ajax/save_*.php)
 * and shows "✓ Tersimpan" or "✕ Gagal disimpan: <reason>" in a small toast,
 * so an operator knows a value really reached the server.
 */
(function () {
    if (window.__saveIndicator) return;
    window.__saveIndicator = true;
    const origFetch = window.fetch.bind(window);
    let toast = null, hideT = null;

    function show(ok, msg) {
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'save-toast';
            toast.setAttribute('role', 'status');
            toast.setAttribute('aria-live', 'polite');
            document.body.appendChild(toast);
        }
        toast.className = 'save-toast is-show ' + (ok ? 'is-ok' : 'is-err');
        toast.textContent = ok ? '✓ Tersimpan' : '✕ Gagal disimpan' + (msg ? ': ' + msg : '');
        clearTimeout(hideT);
        hideT = setTimeout(() => toast.classList.remove('is-show'), ok ? 1600 : 6000);
    }

    function flash(el, ok) {
        if (!el || !el.classList || !el.matches('input, select, textarea, button')) return;
        el.classList.remove('save-flash-ok', 'save-flash-err');
        void el.offsetWidth;
        el.classList.add(ok ? 'save-flash-ok' : 'save-flash-err');
        setTimeout(() => el.classList.remove('save-flash-ok', 'save-flash-err'), 1400);
    }

    window.fetch = async function (input, init) {
        const url = typeof input === 'string' ? input : (input && input.url) || '';
        if (!/ajax\/save_[a-z0-9_]+\.php/i.test(url)) return origFetch(input, init);
        const el = document.activeElement;
        let body = null;
        try { body = init && typeof init.body === 'string' ? JSON.parse(init.body) : null; } catch (e) { /* form data */ }
        try {
            const res = await origFetch(input, init);
            let msg = '';
            if (!res.ok) {
                try { msg = (await res.clone().json()).error || ''; } catch (e) { msg = 'HTTP ' + res.status; }
                // A rejected Supervisor sign-off: put the dropdown back to empty.
                if (body && body.field === 'supervisor_id') {
                    const sel = document.getElementById('f_supervisor');
                    if (sel) sel.value = '';
                }
            }
            // Background autosaves (nobody editing a field) only report failures.
            const userEdit = el && el.matches && el.matches('input, select, textarea, button');
            if (!res.ok || userEdit) show(res.ok, msg);
            flash(el, res.ok);
            if (res.ok) document.dispatchEvent(new CustomEvent('checksheet:saved'));
            return res;
        } catch (err) {
            show(false, 'koneksi terputus');
            flash(el, false);
            throw err;
        }
    };
})();

/**
 * Status bar above the monthly grids (Washing, Paint Viscosity, Bake Oven,
 * 3S-3T): "Desember 2026 · 6 dari 22 hari kerja lengkap · terlewat: tgl 9",
 * an "Isi hari ini" jump button, and whether the Supervisor may approve yet.
 * The Supervisor dropdown (where the page has one) only offers names once the
 * month is complete — the server enforces the same rule.
 */
(function () {
    const page = location.pathname.split('/').pop();
    const TYPES = {
        'washing_list.php': 'washing',
        'paint_viscosity_list.php': 'paint_viscosity',
        'bakeoven_list.php': 'bakeoven',
        '3s3t_list.php': '3s3t',
    };
    const type = TYPES[page];
    const monthSel = document.getElementById('f_month'), yearSel = document.getElementById('f_year');
    const wrap = document.querySelector('.checksheet-card .table-wrap');
    if (!type || !monthSel || !yearSel || !wrap) return;

    const MONTHS = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const bar = document.createElement('div');
    bar.className = 'month-status';
    bar.innerHTML = '<div class="month-status-main"><div class="month-status-bar"><i></i></div><div class="month-status-text">Memuat status…</div></div>'
        + '<div class="month-status-approval"></div>'
        + '<button type="button" class="month-status-today">Isi hari ini</button>';
    const legend = document.querySelector('.checksheet-card .grid-legend');
    (legend || wrap).parentNode.insertBefore(bar, legend || wrap);

    const todayStr = (typeof TODAY !== 'undefined' && TODAY) ? TODAY : new Date().toISOString().slice(0, 10);
    const [ty, tm] = todayStr.split('-').map(Number);
    const todayBtn = bar.querySelector('.month-status-today');

    todayBtn.addEventListener('click', () => {
        const goToday = () => {
            const target = wrap.querySelector('.is-today-row, td.is-today-col');
            if (!target) return;
            target.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
            const scope = target.matches('tr') ? target : wrap;
            const sel = target.matches('tr') ? 'input:not(:disabled), select:not(:disabled)'
                : 'td.is-today-col input:not(:disabled), td.is-today-col select:not(:disabled), td.is-today-col button:not(:disabled)';
            const fields = [...scope.querySelectorAll(sel)];
            const first = fields.find((f) => f.tagName !== 'BUTTON' && f.value === '')
                || fields.find((f) => f.tagName === 'BUTTON' && !f.closest('thead')) || fields[0];
            if (first) setTimeout(() => first.focus({ preventScroll: true }), 300);
        };
        if (+monthSel.value !== tm || +yearSel.value !== ty) {
            monthSel.value = String(tm);
            yearSel.value = String(ty);
            monthSel.dispatchEvent(new Event('change', { bubbles: true }));
            setTimeout(goToday, 900);
        } else {
            goToday();
        }
    });

    function lockSupervisor(blocker) {
        const sel = document.getElementById('f_supervisor');
        if (!sel) return;
        [...sel.options].forEach((o) => { if (o.value !== '') o.disabled = !!blocker; });
        sel.title = blocker || '';
        let hint = sel.parentNode.querySelector('.supervisor-gate-hint');
        if (blocker) {
            if (!hint) {
                hint = document.createElement('small');
                hint.className = 'supervisor-gate-hint';
                sel.parentNode.appendChild(hint);
            }
            hint.textContent = 'Bisa diisi setelah semua hari kerja bulan ini terisi.';
        } else if (hint) {
            hint.remove();
        }
    }

    const fmtList = (arr) => arr.length > 6 ? arr.slice(0, 6).join(', ') + ', …' : arr.join(', ');
    let reqNo = 0;
    async function refresh() {
        const no = ++reqNo;
        const q = new URLSearchParams({ type, month: monthSel.value, year: yearSel.value });
        if (type === 'bakeoven') {
            const oven = document.getElementById('f_oven');
            q.set('bakeoven_id', oven ? oven.value : '');
        } else {
            q.set('department_id', typeof DEPARTMENT_ID !== 'undefined' ? DEPARTMENT_ID : '');
        }
        let p;
        try {
            const res = await fetch('ajax/month_progress.php?' + q.toString());
            p = await res.json();
        } catch (e) { return; }
        if (no !== reqNo || !p || p.error) return;

        const isCurrent = +monthSel.value === tm && +yearSel.value === ty;
        const unit = p.unit === 'minggu' ? 'minggu' : 'hari kerja';
        const prefix = p.unit === 'minggu' ? 'minggu ' : 'tgl ';
        const pct = p.total ? Math.round(p.done / p.total * 100) : 0;
        const parts = [`<b>${MONTHS[+monthSel.value]} ${yearSel.value}</b>`,
            `${p.done} dari ${p.total} ${unit} lengkap`];
        if (p.missed.length) parts.push(`<span class="ms-missed">Terlewat: ${prefix}${fmtList(p.missed)}</span>`);
        if (p.upcoming.length) parts.push(`<span class="ms-upcoming">Sisa ${p.upcoming.length} ${unit} lagi</span>`);
        if (!p.missed.length && !p.upcoming.length && p.total) parts.push('<span class="ms-done">✓ Semua lengkap</span>');

        bar.querySelector('.month-status-bar i').style.width = pct + '%';
        bar.querySelector('.month-status-bar').classList.toggle('is-done', !p.missed.length && !p.upcoming.length);
        bar.querySelector('.month-status-text').innerHTML = parts.join(' <span class="ms-dot">·</span> ');

        const appr = bar.querySelector('.month-status-approval');
        if (p.blocker) {
            appr.className = 'month-status-approval is-wait';
            appr.textContent = '🔒 Approval Supervisor terbuka setelah semua ' + unit + ' terisi';
            appr.title = p.blocker;
        } else {
            appr.className = 'month-status-approval is-open';
            appr.textContent = p.supervisor_signed ? '✓ Sudah di-approve Supervisor' : '✓ Siap di-approve Supervisor';
            appr.title = '';
        }
        todayBtn.textContent = isCurrent ? (p.unit === 'minggu' ? 'Isi minggu ini' : 'Isi hari ini') : 'Ke bulan ini';
        lockSupervisor(p.blocker);
    }

    let t = null;
    const later = (ms) => { clearTimeout(t); t = setTimeout(refresh, ms); };
    monthSel.addEventListener('change', () => later(300));
    yearSel.addEventListener('change', () => later(300));
    const oven = document.getElementById('f_oven');
    if (oven) oven.addEventListener('change', () => later(300));
    document.getElementById('btn-prev-month')?.addEventListener('click', () => later(400));
    document.getElementById('btn-next-month')?.addEventListener('click', () => later(400));
    document.addEventListener('checksheet:saved', () => later(700));
    // The grid re-renders when its month data arrives; re-apply the dropdown lock after.
    new MutationObserver(() => later(250)).observe(wrap.querySelector('tbody') || wrap, { childList: true });
    refresh();
})();

/**
 * Keep the descriptive columns on the left in place while the other columns
 * scroll sideways. Tables opt in by id with how many leading columns to pin;
 * offsets are measured (widths vary) and merged cells (rowspan/colspan, e.g.
 * 3S-3T's Kategori) are mapped to their real column.
 */
(function () {
    const PIN = {
        'viscosity-table': 4,   // Process · Product · Maker · Standard
        'threes3t-table': 3,    // No · Kategori · Item Pemeriksaan
        'checklist-table': 2,   // Condition · Checking Item (Painting)
        'assy-table': 1,        // Checking Item (Torque)
        'washing-table': 1,     // Date
    };

    // Logical start column of every cell, honouring rowspan/colspan.
    function columnMap(rows) {
        const taken = [];
        const map = new Map();
        rows.forEach((row, r) => {
            taken[r] = taken[r] || [];
            let col = 0;
            for (const cell of row.cells) {
                while (taken[r][col]) col++;
                map.set(cell, col);
                for (let dr = 0; dr < (cell.rowSpan || 1); dr++) {
                    taken[r + dr] = taken[r + dr] || [];
                    for (let dc = 0; dc < (cell.colSpan || 1); dc++) taken[r + dr][col + dc] = true;
                }
                col += cell.colSpan || 1;
            }
        });
        return map;
    }

    const isClear = (c) => !c || c === 'transparent' || c === 'rgba(0, 0, 0, 0)';

    Object.entries(PIN).forEach(([id, n]) => {
        const table = document.getElementById(id);
        if (!table) return;

        function pin() {
            const headRows = table.tHead ? [...table.tHead.rows] : [];
            const bodyRows = [...table.tBodies].flatMap((b) => [...b.rows]);
            const headMap = columnMap(headRows), bodyMap = columnMap(bodyRows);

            // Column widths from the header cells that span exactly one column.
            const widths = [];
            headMap.forEach((col, cell) => {
                if ((cell.colSpan || 1) === 1 && col < n) widths[col] = cell.getBoundingClientRect().width;
            });
            if (widths.filter(Boolean).length < n) return; // table not rendered yet
            const lefts = [];
            for (let i = 0, x = 0; i < n; i++) { lefts[i] = x; x += widths[i]; }

            const apply = (map) => map.forEach((col, cell) => {
                const span = cell.colSpan || 1;
                const pinned = col < n && col + span <= n;
                cell.classList.toggle('is-pinned', pinned);
                cell.classList.toggle('is-pinned-last', pinned && col + span === n);
                if (!pinned) return;
                cell.style.left = lefts[col] + 'px';
                if (cell.tagName === 'TD') {
                    // Opaque background so scrolled cells don't show through:
                    // the cell's own colour, else its row's, else white.
                    // Read the colour with the pin rule switched off (it paints white).
                    cell.classList.remove('is-pinned');
                    cell.style.removeProperty('--pin-bg');
                    let bg = getComputedStyle(cell).backgroundColor;
                    cell.classList.add('is-pinned');
                    if (isClear(bg)) bg = getComputedStyle(cell.parentElement).backgroundColor;
                    cell.style.setProperty('--pin-bg', isClear(bg) ? '#fff' : bg);
                }
            });
            apply(headMap);
            // Placeholder rows ("Memuat data…") span the whole table — leave them alone.
            if (!bodyRows.some((r) => r.cells.length === 1 && (r.cells[0].colSpan || 1) > n)) apply(bodyMap);
        }

        let t = null;
        new MutationObserver(() => { clearTimeout(t); t = setTimeout(pin, 30); })
            .observe(table, { childList: true, subtree: true });
        window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(pin, 100); });
        pin();
    });
})();
