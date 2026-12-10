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
