const monthSelect = document.getElementById('f_month');
const yearSelect = document.getElementById('f_year');
const tbody = document.getElementById('washing-tbody');

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

function daysInMonth(month, year) {
    return new Date(year, month, 0).getDate();
}

/** Options for one role list; a saved person not in that list is kept (by name) so it never shows as empty. */
function peopleOptions(list, selected) {
    const sel = String(selected ?? '');
    let html = '<option value="">-</option>';
    if (sel && !list.some((p) => String(p.id) === sel)) {
        html += `<option value="${escapeHtml(sel)}" selected>${escapeHtml(USER_NAMES[sel] ?? ('#' + sel))}</option>`;
    }
    for (const p of list) {
        html += `<option value="${p.id}" ${String(p.id) === sel ? 'selected' : ''}>${escapeHtml(p.name)}</option>`;
    }
    return html;
}

function renderRows(days, rows, month, year, holidays, unlocked, exempt) {
    const opts = { scope: 'washing', departmentId: DEPARTMENT_ID, refId: 0, label: 'Washing Machine' };
    let html = '';
    for (let day = 1; day <= days; day++) {
        const r = rows[day] || {};
        const { cls, title, blocked: holidayBlocked } = getDayInfo(day, month, year, holidays, null);
        const w = (val) => !holidayBlocked && isCellWritable(!val, day, month, year, TODAY, unlocked);
        const dis = (val) => w(val) ? '' : 'disabled';
        const dayEmpty = !r.ganti_air && !r.temperatur_air && !r.penambahan_gildaon
            && !r.total_acid && !r.checker_id && !r.control_id;
        const stateCls = cellStateClass(day, month, year, holidays, TODAY, dayEmpty);
        const rowCls = (holidayBlocked ? 'washing-row-blocked ' : '') + stateCls;
        const x = exemptDayDecor(day, month, year, exempt, stateCls === 'cal-missed', opts);
        html += `<tr class="${rowCls}">
            <td class="washing-date-col ${x.cls ?? cls}" ${title ? `title="${escapeHtml(title)}"` : ''}>${day}${x.html}</td>
            <td><input type="text" class="washing-input" data-day="${day}" data-field="ganti_air" value="${escapeHtml(r.ganti_air)}" ${dis(r.ganti_air)}></td>
            <td><input type="text" class="washing-input" data-day="${day}" data-field="temperatur_air" value="${escapeHtml(r.temperatur_air)}" ${dis(r.temperatur_air)}></td>
            <td><input type="text" class="washing-input" data-day="${day}" data-field="penambahan_gildaon" value="${escapeHtml(r.penambahan_gildaon)}" ${dis(r.penambahan_gildaon)}></td>
            <td><input type="text" class="washing-input" data-day="${day}" data-field="total_acid" value="${escapeHtml(r.total_acid)}" ${dis(r.total_acid)}></td>
            <td><select class="washing-select" data-day="${day}" data-field="checker_id" ${dis(r.checker_id)}>${peopleOptions(CHECKERS, r.checker_id)}</select></td>
            <td><select class="washing-select" data-day="${day}" data-field="control_id" ${dis(r.control_id)}>${peopleOptions(CONTROLS, r.control_id)}</select></td>
        </tr>`;
    }
    tbody.innerHTML = html;
}

async function loadMonth() {
    tbody.innerHTML = '<tr><td colspan="7" class="empty">Loading data...</td></tr>';
    const month = monthSelect.value;
    const year = yearSelect.value;

    const [dataRes, holidays] = await Promise.all([
        fetch(`ajax/get_washing_month.php?department_id=${DEPARTMENT_ID}&month=${month}&year=${year}`),
        fetchHolidays(year),
    ]);
    const data = await dataRes.json();
    const unlocked = !!data.unlocked;

    const days = daysInMonth(Number(month), Number(year));
    // Exempted ("tidak ada pengerjaan") days act as off days on this grid.
    const exempt = data.exempt || {};
    renderRows(days, data.rows || {}, Number(month), Number(year), withExemptDays(holidays, exempt), unlocked, exempt);

    const banner = document.getElementById('unlock-banner');
    if (banner) banner.style.display = unlocked ? '' : 'none';
}

async function saveCell(day, field, value) {
    await fetch('ajax/save_washing.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            department_id: DEPARTMENT_ID,
            month: monthSelect.value,
            year: yearSelect.value,
            day,
            field,
            value,
        }),
    });
}

tbody.addEventListener('change', (e) => {
    if (!e.target.matches('.washing-input, .washing-select')) return;
    saveCell(e.target.dataset.day, e.target.dataset.field, e.target.value.trim());
});

monthSelect.addEventListener('change', loadMonth);
yearSelect.addEventListener('change', loadMonth);
wireMonthNav('btn-prev-month', 'btn-next-month', monthSelect, yearSelect);
onExemptChanged(loadMonth);

loadMonth();
