/**
 * Shared client-side mirror of includes/calendar_lib.php's get_working_days()
 * rule, for checksheets that render a full day-by-day monthly grid (Bake
 * Oven, Sub Assembly, Washing Machine) instead of a single date picker.
 * Those single-date-picker checksheets (Painting, Torque, FO Pump) already
 * block holiday dates via assets/js/holiday-calendar.js disabling the cell
 * in its popup — this covers the grid-style ones where every day is always
 * visible and needs its own inputs disabled instead.
 */
/**
 * `todayStr` (optional, "YYYY-MM-DD") enforces the no-backdate/no-future
 * rule on top of the holiday/weekend check: any day that isn't today is
 * blocked from input, whether it's already passed (locked, read-only) or
 * hasn't arrived yet (can't fill ahead). Pass the server's TODAY constant,
 * not a client Date, so this can't be fooled by the browser's clock.
 */
function getDayInfo(day, month, year, holidays, todayStr) {
    const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    let info;
    const h = holidays[dateStr];
    if (h) {
        info = h.is_workday
            ? { cls: 'cal-day-workday', title: h.label, blocked: false }
            : { cls: 'cal-day-holiday', title: h.label, blocked: true };
    } else {
        const dow = new Date(year, month - 1, day).getDay(); // 0=Sun..6=Sat
        // Plain Saturday/Sunday: may be filled (after the department records a
        // reason — the server asks for it), but never counts as a missed day.
        info = (dow === 0 || dow === 6)
            ? { cls: 'cal-day-weekend', title: 'Sabtu/Minggu — boleh diisi dengan keterangan (lembur, dll.)', blocked: false, offday: true }
            : { cls: '', title: '', blocked: false };
    }
    if (todayStr && dateStr !== todayStr && !info.blocked) {
        info = { ...info, blocked: true, title: info.title || (dateStr < todayStr ? 'Terkunci — tanggal sudah lewat' : 'Belum bisa diisi sebelum harinya') };
    }
    return info;
}

/**
 * Per-cell "catch up on a miss" writability, mirroring
 * includes/calendar_lib.php's is_catchup_writable(): a cell is writable if
 * the whole record is unlocked (approved edit request), it's today, or it's
 * yesterday AND still empty — a genuine miss, never an overwrite of
 * something already filled in. Compares against the server-provided
 * `todayStr` (the page's TODAY constant), never a client clock.
 */
function isCellWritable(isEmpty, day, month, year, todayStr, unlocked) {
    if (unlocked) return true;
    const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    if (dateStr === todayStr) return true;
    const yest = new Date(`${todayStr}T00:00:00`);
    yest.setDate(yest.getDate() - 1);
    return isEmpty && dateStr === yest.toISOString().slice(0, 10);
}

/**
 * State class for a monthly-grid cell (or whole day-row) so empty cells read
 * clearly: 'cal-off' for a holiday/weekend (no check expected), 'cal-missed'
 * for a past working day left blank, '' otherwise (future day, or filled).
 * `isEmpty` = the cell/day currently has no value.
 */
function cellStateClass(day, month, year, holidays, todayStr, isEmpty) {
    const di = getDayInfo(day, month, year, holidays, null);
    if (di.blocked || (di.offday && isEmpty)) return 'cal-off';
    if (!isEmpty || !todayStr) return '';
    const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    return dateStr < todayStr ? 'cal-missed' : '';
}

async function fetchHolidays(year) {
    try {
        const res = await fetch(`ajax/get_holidays.php?year=${year}`);
        return await res.json();
    } catch (e) {
        return {};
    }
}

/* ---- "Tidak ada pengerjaan" (Super Admin) on the monthly day grids ----------
 * Days in `exempt` (Y-m-d => reason, from the grid's get_*_month.php) behave
 * like an off day on that one grid only: no input, never flagged missed. A
 * Super Admin gets a ✕ on a missed day to add one and a ↺ to undo it; the
 * click itself is handled by assets/js/missing-exempt.js, which then fires
 * 'missing-exempt:changed' (the grid reloads its month on that). */

/** The holidays map with this grid's exempted days merged in as off days. */
function withExemptDays(holidays, exempt) {
    const out = { ...(holidays || {}) };
    for (const [ds, reason] of Object.entries(exempt || {})) {
        out[ds] = { is_workday: 0, label: `Tidak ada pengerjaan — ${reason}`, exempt: true };
    }
    return out;
}

/** A past working day (before todayStr) on this grid — candidate for "missed". */
function isPastWorkday(day, month, year, holidays, todayStr) {
    const ds = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    const di = getDayInfo(day, month, year, holidays, null);
    return !!todayStr && ds < todayStr && !di.blocked && !di.offday;
}

/**
 * Day label decoration: { cls, html } for a day header/cell. `cls` replaces the
 * calendar class when the day is exempted; `html` is the ✕ / ↺ button (Super
 * Admin only). `opts` = { scope, departmentId, refId, label }.
 */
function exemptDayDecor(day, month, year, exempt, isMissed, opts) {
    const ds = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    const isExempt = exempt && exempt[ds] !== undefined;
    const sa = typeof IS_SUPERADMIN !== 'undefined' && IS_SUPERADMIN;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const btn = (cls, title, label) => `<button type="button" class="grid-day-x ${cls}" data-scope="${esc(opts.scope)}"`
        + ` data-department-id="${esc(opts.departmentId)}" data-ref-id="${esc(opts.refId ?? 0)}"`
        + ` data-date="${ds}" data-label="${esc(opts.label || '')}" title="${esc(title)}">${label}</button>`;
    if (isExempt) {
        return { cls: 'cal-day-exempt', html: sa ? btn('undo js-exempt-remove', 'Batalkan — hitung lagi sebagai missing', '&#8635;') : '' };
    }
    if (sa && isMissed) {
        return { cls: null, html: btn('js-exempt-add', 'Tandai tidak ada pengerjaan (tidak dihitung missed)', '&times;') };
    }
    return { cls: null, html: '' };
}

/** Re-run `reload` after a ✕ / ↺ instead of reloading the whole page. */
function onExemptChanged(reload) {
    document.addEventListener('missing-exempt:changed', (e) => { e.preventDefault(); reload(); });
}

/**
 * Steps a Month/Year select pair by `delta` months (wrapping the year as
 * needed) and fires 'change' on the month select so the page's existing
 * change listener reloads — used by the Prev/Next month nav buttons.
 */
function stepMonth(monthSelect, yearSelect, delta) {
    let m = parseInt(monthSelect.value, 10) + delta;
    let y = parseInt(yearSelect.value, 10);
    if (m < 1) { m = 12; y -= 1; }
    if (m > 12) { m = 1; y += 1; }

    if (![...yearSelect.options].some((o) => Number(o.value) === y)) {
        const opt = document.createElement('option');
        opt.value = y;
        opt.textContent = y;
        yearSelect.appendChild(opt);
    }
    yearSelect.value = y;
    monthSelect.value = m;
    monthSelect.dispatchEvent(new Event('change', { bubbles: true }));
}

function wireMonthNav(prevBtnId, nextBtnId, monthSelect, yearSelect) {
    document.getElementById(prevBtnId)?.addEventListener('click', () => stepMonth(monthSelect, yearSelect, -1));
    document.getElementById(nextBtnId)?.addEventListener('click', () => stepMonth(monthSelect, yearSelect, 1));
}
