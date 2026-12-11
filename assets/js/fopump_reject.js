const monthSelect = document.getElementById('f_month');
const yearSelect = document.getElementById('f_year');
const targetInput = document.getElementById('f_target');
const tbody = document.getElementById('fopump-reject-tbody');
const statusLabel = document.getElementById('fopump-reject-status-label');

let currentHeaderId = typeof DRAFT_ID !== 'undefined' ? DRAFT_ID : null;
let lines = []; // [{model, quantity, remarks}]
const modelOptions = (typeof MODEL_NAMES !== 'undefined' ? MODEL_NAMES : []).map(n => ({ value: n, label: n }));

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function render() {
    if (!lines.length) {
        tbody.innerHTML = '<tr><td colspan="5" class="empty">No rows yet — click "+ Add Row" to start.</td></tr>';
        return;
    }
    tbody.innerHTML = lines.map((l, idx) => `
        <tr>
            <td>${idx + 1}</td>
            <td><input type="text" class="fopump-check-input" data-idx="${idx}" data-field="model" value="${escapeHtml(l.model ?? '')}"></td>
            <td><input type="number" min="0" class="fopump-check-input" data-idx="${idx}" data-field="quantity" value="${escapeHtml(l.quantity ?? '')}"></td>
            <td><input type="text" class="fopump-check-input" data-idx="${idx}" data-field="remarks" value="${escapeHtml(l.remarks ?? '')}"></td>
            <td><button type="button" class="sample-remove-btn row-remove-btn" data-remove-idx="${idx}" title="Remove this row">&times;</button></td>
        </tr>
    `).join('');
    tbody.querySelectorAll('[data-field="model"]').forEach((el) => turnIntoCombo(el, modelOptions, { allowCustom: true }));
}

tbody.addEventListener('input', (e) => {
    if (!e.target.matches('.fopump-check-input')) return;
    const idx = parseInt(e.target.dataset.idx, 10);
    lines[idx][e.target.dataset.field] = e.target.value;
});

tbody.addEventListener('click', (e) => {
    const btn = e.target.closest('.row-remove-btn');
    if (!btn) return;
    const idx = parseInt(btn.dataset.removeIdx, 10);
    lines.splice(idx, 1);
    render();
});

document.getElementById('btn-add-row').addEventListener('click', () => {
    lines.push({ model: '', quantity: '', remarks: '' });
    render();
});

async function loadContext() {
    statusLabel.textContent = 'Loading...';
    const res = await fetch(`ajax/get_fopump_reject_context.php?department_id=${DEPARTMENT_ID}&month=${monthSelect.value}&year=${yearSelect.value}`);
    const data = await res.json();

    const header = data.header;
    currentHeaderId = header ? header.id : null;
    targetInput.value = header?.target ?? '';

    lines = (data.lines || []).map(l => ({ model: l.model ?? '', quantity: l.quantity ?? '', remarks: l.remarks ?? '' }));
    if (!lines.length) lines.push({ model: '', quantity: '', remarks: '' });

    render();

    statusLabel.textContent = header
        ? (header.status === 'draft' ? 'Editing a saved draft for this month.' : 'This month already has a submitted report — saving will update it.')
        : 'New entry for this month.';
}

function buildPayload(status) {
    return {
        header_id: currentHeaderId,
        status,
        department_id: DEPARTMENT_ID,
        month: monthSelect.value,
        year: yearSelect.value,
        target: targetInput.value,
        lines,
    };
}

async function saveChecksheet(status, silent = false) {
    const payload = buildPayload(status);
    // Never let a background autosave persist an untouched form as a draft —
    // require the target or a line (model/quantity/remarks) to be filled.
    if (silent && !(
        (payload.target != null && String(payload.target).trim() !== '') ||
        payload.lines.some(l => [l.model, l.quantity, l.remarks].some(v => v != null && String(v).trim() !== ''))
    )) return false;
    if (!silent) statusLabel.textContent = 'Menyimpan…';
    const res = await fetch('ajax/save_fopump_reject.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        keepalive: true,
    });
    const data = await res.json();

    if (!data.success) {
        if (silent) return false;
        statusLabel.textContent = '';
        alert('Failed to save: ' + (data.error || 'unknown error'));
        return;
    }

    currentHeaderId = data.header_id;
    if (silent) return true;
    if (status === 'draft') {
        alert('Tersimpan sebagai draft. Bisa dilanjutkan nanti dari menu My Drafts.');
        statusLabel.textContent = 'Editing a saved draft for this month.';
    } else {
        if (window.stopAutosaveDraft) stopAutosaveDraft();
        alert('Checksheet submitted successfully.');
        window.location.href = 'view_fopump_reject_checksheets.php';
    }
}

document.getElementById('btn-draft').addEventListener('click', () => saveChecksheet('draft'));
document.getElementById('btn-submit').addEventListener('click', () => {
    if (window.checksheetComplete && !checksheetComplete()) return;
    if (window.stopAutosaveDraft) stopAutosaveDraft(); // no draft save may race the submit
    saveChecksheet('submitted');
});
if (window.initAutosaveDraft) initAutosaveDraft({ save: () => saveChecksheet('draft', true) });

loadContext();
