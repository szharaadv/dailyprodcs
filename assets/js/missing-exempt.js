/**
 * Super Admin "✕" on a missed date → mark it "tidak ada pengerjaan" so it is no
 * longer counted as missing (and "batalkan" to undo). Server side:
 * ajax/missing_exempt.php (re-checks the Super Admin role). Buttons are
 * rendered by includes/missing_exempt.php (banners) and assets/js/bakeoven.js
 * (grid day headers).
 *
 * After a change the page reloads, unless it handles the
 * 'missing-exempt:changed' event itself (the monthly grids just re-load the
 * month) by calling event.preventDefault().
 */
(function () {
    const script = document.currentScript;
    const base = (script && script.dataset.base) || '';

    async function send(payload) {
        const res = await fetch(base + 'ajax/missing_exempt.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* non-JSON error page */ }
        if (!res.ok || !data.ok) throw new Error(data.error || 'Gagal menyimpan.');
    }

    function changed() {
        const ev = new CustomEvent('missing-exempt:changed', { cancelable: true });
        if (document.dispatchEvent(ev)) window.location.reload();
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-exempt-add, .js-exempt-remove');
        if (!btn) return;
        e.preventDefault();
        const d = btn.dataset;
        const [y, m, dd] = d.date.split('-');
        const shown = `${dd}/${m}/${y}`;
        const base = {
            scope: d.scope,
            department_id: Number(d.departmentId),
            ref_id: Number(d.refId || 0),
            tanggal: d.date,
        };

        let payload;
        if (btn.classList.contains('js-exempt-add')) {
            const what = d.label ? `${d.label} — ${shown}` : shown;
            const reason = window.prompt(
                `Tandai ${what} sebagai TIDAK ADA PENGERJAAN?\n` +
                'Tanggal ini tidak akan dihitung missing lagi (bisa dibatalkan).\n\nKeterangan:',
                'Tidak ada pengerjaan'
            );
            if (reason === null) return; // cancelled
            payload = { ...base, action: 'add', reason: reason.trim() };
        } else {
            if (!window.confirm(`Batalkan tanda "tidak ada pengerjaan" untuk ${shown}?\nTanggal ini akan dihitung missing lagi.`)) return;
            payload = { ...base, action: 'remove' };
        }

        btn.disabled = true;
        try {
            await send(payload);
            changed();
        } catch (err) {
            alert(err.message);
            btn.disabled = false;
        }
    });
})();
