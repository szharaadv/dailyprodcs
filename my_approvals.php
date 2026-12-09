<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/signoff.php';
require_login();
$pdo = get_db();

$role = user_signoff_role(); // checker | foreman | supervisor | admin | null
$isApprover = in_array($role, ['foreman', 'supervisor', 'admin'], true);

// Scoped to one checksheet section (not cross-section) via ?type.
$types = signoff_types();
$type = $_GET['type'] ?? null;
$validType = ($type && isset($types[$type])) ? $type : null;

// Period filter (keeps the list short / avoids a huge one-shot bulk sign).
// Default to the current month; month = 0 means "Semua bulan".
$fMonth = isset($_GET['month']) ? max(0, min(12, (int)$_GET['month'])) : (int)date('n');
$fYear  = isset($_GET['year'])  ? (int)$_GET['year']  : (int)date('Y');
$rows = $isApprover
    ? signoff_pending_rows_all($pdo, $role, $validType, $fMonth ?: null, $fMonth ? $fYear : null)
    : [];

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$roleLabel = ['foreman' => 'Foreman', 'supervisor' => 'Supervisor', 'admin' => 'Admin'][$role] ?? '';

$base_url = '';
$active_nav = 'my-approvals';
$section_route = $validType ? $types[$validType]['route'] : 'fopump_check_list.php';
$page_title = 'Persetujuan Saya';
$page_subtitle = ($validType ? $types[$validType]['label'] : 'Semua checksheet') . ' · menunggu tanda tangan Anda';
require __DIR__ . '/includes/app_top.php';
?>

<?php if (!$isApprover): ?>
    <div class="empty-state">Akun Anda bukan approver (Foreman/Supervisor), jadi tidak ada checksheet yang menunggu persetujuan Anda.</div>
<?php else: ?>

<p class="landing-hint" style="margin-bottom:12px;">
    Menunggu tanda tangan <b><?= htmlspecialchars($roleLabel) ?></b> Anda &mdash; centang baris lalu klik
    <b>Tanda Tangani Terpilih</b>, atau tanda tangani satu per satu.
</p>

<form method="get" class="admin-form filter-bar" style="margin-bottom:12px;">
    <?php if ($validType): ?><input type="hidden" name="type" value="<?= htmlspecialchars($validType) ?>"><?php endif; ?>
    <div class="form-grid">
        <div class="form-row">
            <label>Bulan</label>
            <select name="month" onchange="this.form.submit()">
                <option value="0"<?= $fMonth === 0 ? ' selected' : '' ?>>Semua bulan</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>"<?= $m === $fMonth ? ' selected' : '' ?>><?= $monthNames[$m] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Tahun</label>
            <select name="year" onchange="this.form.submit()">
                <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>"<?= $y === $fYear ? ' selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
    </div>
</form>

<?php if ($rows): ?>
<div style="display:flex;gap:12px;align-items:center;margin-bottom:12px;flex-wrap:wrap;">
    <button type="button" id="cs-bulk-sign" class="btn" disabled>
        Tanda Tangani Terpilih (<span id="cs-bulk-count">0</span>)
    </button>
    <span style="color:#9aa1ab;font-size:13px;"><?= count($rows) ?> baris menunggu</span>
</div>
<?php endif; ?>

<div class="table-scroll">
<table class="admin-table">
    <thead>
        <tr>
            <th style="width:34px;text-align:center;"><input type="checkbox" id="cs-check-all" title="Pilih semua"></th>
            <th style="width:120px;">Jenis</th><th>Item</th><th>Sign-off trail</th><th style="width:220px;">Aksi</th></tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
            <td style="text-align:center;"><input type="checkbox" class="cs-check-row" data-type="<?= htmlspecialchars($row['type']) ?>" data-header-id="<?= (int)$row['header_id'] ?>"></td>
            <td><span class="signoff-badge empty" style="background:#eef2ff;color:#3949ab;"><?= htmlspecialchars($row['type_label']) ?></span></td>
            <td><b><?= htmlspecialchars($row['title']) ?></b></td>
            <td><?= signoff_render_stepper($row, signoff_next_role($row, $row['type']), $role === 'admin' ? null : $role, $row['type']) ?></td>
            <td class="row-actions">
                <?php
                // Painting/Assembling groups have no separate Foreman step (filler = Foreman).
                $fillerIsForeman = signoff_filler_is_foreman($row['type']);
                $btns = [];
                if (!$fillerIsForeman && ($role === 'foreman' || $role === 'admin') && empty($row['foreman_at'])) $btns[] = ['foreman', 'Tanda Tangan Foreman'];
                if ($fillerIsForeman && ($role === 'supervisor' || $role === 'admin') && empty($row['supervisor_at'])) $btns[] = ['supervisor', 'Tanda Tangan Supervisor'];
                foreach ($btns as [$r, $label]): ?>
                    <button type="button" class="btn signoff-sign-btn" style="padding:6px 12px;font-size:12px;"
                            data-type="<?= htmlspecialchars($row['type']) ?>"
                            data-header-id="<?= (int)$row['header_id'] ?>"
                            data-role="<?= $r ?>"><?= htmlspecialchars($label) ?></button>
                <?php endforeach; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">Tidak ada checksheet yang menunggu sign-off Anda. 🎉</td></tr><?php endif; ?>
    </tbody>
</table>
</div>

<script>
// Single-row sign.
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.signoff-sign-btn');
    if (!btn) return;
    btn.disabled = true;
    try {
        const res = await fetch('ajax/signoff_stamp.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ type: btn.dataset.type, header_id: btn.dataset.headerId, role: btn.dataset.role }),
        });
        const data = await res.json();
        if (!data.success) { alert(data.error || 'Gagal menandatangani.'); btn.disabled = false; return; }
        location.reload();
    } catch (err) {
        alert('Gagal menandatangani.');
        btn.disabled = false;
    }
});

// Select-all + bulk sign.
(function () {
    const all   = document.getElementById('cs-check-all');
    const bulk  = document.getElementById('cs-bulk-sign');
    const count = document.getElementById('cs-bulk-count');
    if (!bulk) return;
    const rows = () => Array.from(document.querySelectorAll('.cs-check-row'));
    const checked = () => rows().filter(c => c.checked);

    function refresh() {
        const n = checked().length;
        count.textContent = n;
        bulk.disabled = n === 0;
        if (all) {
            all.checked = n > 0 && n === rows().length;
            all.indeterminate = n > 0 && n < rows().length;
        }
    }
    if (all) all.addEventListener('change', () => { rows().forEach(c => c.checked = all.checked); refresh(); });
    document.addEventListener('change', (e) => { if (e.target.classList.contains('cs-check-row')) refresh(); });

    bulk.addEventListener('click', async () => {
        const sel = checked();
        if (!sel.length) return;
        if (!confirm('Tandatangani ' + sel.length + ' checksheet terpilih?')) return;
        bulk.disabled = true;
        const orig = bulk.textContent;
        bulk.textContent = 'Memproses…';

        // Group selected header ids by their checksheet type.
        const byType = {};
        sel.forEach(c => { (byType[c.dataset.type] = byType[c.dataset.type] || []).push(parseInt(c.dataset.headerId, 10)); });

        let signed = 0;
        try {
            for (const [type, ids] of Object.entries(byType)) {
                const res = await fetch('ajax/signoff_stamp_bulk.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ type, header_ids: ids }),
                });
                const data = await res.json();
                if (data && data.success) signed += (data.signed || 0);
            }
            alert(signed + ' tanda tangan berhasil disimpan.');
            location.reload();
        } catch (err) {
            alert('Gagal menandatangani sebagian/semua.');
            bulk.disabled = false;
            bulk.textContent = orig;
        }
    });
})();
</script>

<?php endif; ?>

<?php require __DIR__ . '/includes/app_bottom.php'; ?>
