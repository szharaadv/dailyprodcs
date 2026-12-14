/**
 * Rework / HOLD Tag pages: create form (rework_list.php) and the tag detail
 * actions (rework_tag.php). Every text box with class "rw-bullets" writes
 * points: it starts with "- " and each Enter adds a new "- " line.
 */
(function () {
    async function post(body) {
        const res = await fetch('ajax/rework_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        let data = {};
        try { data = await res.json(); } catch (e) { data = { error: 'Server tidak merespons (HTTP ' + res.status + ').' }; }
        if (!res.ok && !data.error) data.error = 'HTTP ' + res.status;
        return data;
    }

    // ---- "- " bullet points in text boxes ----
    document.addEventListener('focusin', (e) => {
        const t = e.target;
        if (!t.matches || !t.matches('textarea.rw-bullets') || t.value !== '') return;
        t.value = '- ';
        t.setSelectionRange(2, 2);
    });
    document.addEventListener('focusout', (e) => {
        const t = e.target;
        if (t.matches && t.matches('textarea.rw-bullets') && /^[-\s]*$/.test(t.value)) t.value = '';
    });
    document.addEventListener('keydown', (e) => {
        const t = e.target;
        if (!t.matches || !t.matches('textarea.rw-bullets') || e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
        e.preventDefault();
        if (t.value !== '' && !/^\s*-/.test(t.value)) {
            const s0 = t.selectionStart, e0 = t.selectionEnd;
            t.value = '- ' + t.value;
            t.setSelectionRange(s0 + 2, e0 + 2);
        }
        const a = t.selectionStart, b = t.selectionEnd;
        const lineStart = t.value.lastIndexOf('\n', a - 1) + 1;
        if (t.value.slice(lineStart, a).trim() === '-' && a === b) return; // empty point: no extra dash
        t.value = t.value.slice(0, a) + '\n- ' + t.value.slice(b);
        t.setSelectionRange(a + 3, a + 3);
    });

    // ---- Create form ----
    const createBtn = document.getElementById('btn-create');
    if (createBtn) {
        const model = document.getElementById('f_model');
        if (typeof turnIntoCombo === 'function' && typeof MODEL_NAMES !== 'undefined') {
            turnIntoCombo(model, MODEL_NAMES.map((n) => ({ value: n, label: n })), { allowCustom: true });
        }
        const err = document.getElementById('rw-error');
        createBtn.addEventListener('click', async () => {
            err.textContent = '';
            const body = {
                action: 'create',
                department_id: DEPARTMENT_ID,
                model: model.value.trim(),
                part_name: document.getElementById('f_part').value.trim(),
                op: document.getElementById('f_op').value.trim(),
                qty: document.getElementById('f_qty').value,
                tanggal: document.getElementById('f_tanggal').value,
                remarks: document.getElementById('f_remarks').value,
            };
            createBtn.disabled = true;
            createBtn.textContent = 'Menyimpan…';
            const data = await post(body);
            if (data.ok) {
                location.href = 'rework_tag.php?id=' + data.id + '&new=1';
                return;
            }
            err.textContent = data.error || 'Gagal menyimpan.';
            createBtn.disabled = false;
            createBtn.textContent = 'Buat Tag HOLD';
        });
    }

    // ---- Tag detail: status change ----
    const dlg = document.getElementById('rw-status-dialog');
    if (dlg) {
        const title = dlg.querySelector('.rw-dlg-title');
        const label = dlg.querySelector('.rw-dlg-label');
        const note = dlg.querySelector('textarea');
        const err = dlg.querySelector('.rw-error');
        const ok = dlg.querySelector('.rw-dlg-ok');
        let to = null;

        document.querySelectorAll('[data-rw-to]').forEach((btn) => btn.addEventListener('click', () => {
            to = btn.dataset.rwTo;
            title.textContent = btn.dataset.rwLabel;
            label.textContent = btn.dataset.rwNote;
            note.value = '';
            err.textContent = '';
            ok.className = 'btn rw-dlg-ok ' + (to === 'scrap' ? 'btn-danger' : 'btn-submit');
            dlg.showModal();
            note.focus();
        }));
        dlg.querySelector('.rw-dlg-cancel').addEventListener('click', () => dlg.close());
        ok.addEventListener('click', async () => {
            err.textContent = '';
            ok.disabled = true;
            const data = await post({ action: 'status', id: TAG_ID, to, note: note.value });
            ok.disabled = false;
            if (data.ok) { location.href = 'rework_tag.php?id=' + TAG_ID; return; }
            err.textContent = data.error || 'Gagal menyimpan.';
        });
    }

    // ---- Tag detail: approve ----
    document.querySelectorAll('[data-rw-approve]').forEach((btn) => btn.addEventListener('click', async () => {
        const role = btn.dataset.rwApprove;
        if (!confirm('Approve tag ini sebagai ' + (role === 'foreman' ? 'Foreman' : 'Supervisor') + '?')) return;
        btn.disabled = true;
        const data = await post({ action: 'approve', id: TAG_ID, role });
        if (data.ok) { location.href = 'rework_tag.php?id=' + TAG_ID; return; }
        btn.disabled = false;
        alert(data.error || 'Gagal approve.');
    }));
})();
