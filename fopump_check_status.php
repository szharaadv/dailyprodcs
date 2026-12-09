<?php
/**
 * FO Pump Check — Status Approval. FO Pump is signed by two people only:
 * the Operator who makes the sheet, then the Foreman who approves it. Not every
 * model is checked every day, so this lists only the submitted sheets that are
 * still waiting for the Foreman (any date), newest first. Approved sheets live
 * in View Checksheets.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/signoff.php';
require_login();
$pdo = get_db();

$rows = $pdo->query(
    "SELECT h.id AS header_id, h.tanggal, h.prod_date_code, h.created_at, h.department_id, h.model_id,
            m.name AS model_name, m.fop_code,
            h.checker_at, c.name AS checker_name,
            h.foreman_at, f.name AS foreman_name,
            (SELECT COUNT(*) FROM t_fopump_check_sample s WHERE s.header_id = h.id) AS samples
     FROM t_fopump_check_header h
     JOIN m_fopump_check_model m ON m.id = h.model_id
     LEFT JOIN m_user c ON c.id = h.checker_id
     LEFT JOIN m_user f ON f.id = h.foreman_id
     WHERE h.status = 'submitted' AND h.foreman_at IS NULL
     ORDER BY h.tanggal DESC, m.sort_order, m.id"
)->fetchAll();
$approved = (int)$pdo->query("SELECT COUNT(*) FROM t_fopump_check_header WHERE status='submitted' AND foreman_at IS NOT NULL")->fetchColumn();

$role = user_signoff_role();
$canApprove = in_array($role, ['foreman', 'admin'], true);
$days = count(array_unique(array_column($rows, 'tanggal')));

$base_url = '';
$active_nav = 'fopump-check-status';
$section_route = 'fopump_check_list.php';
$page_title = 'Status Approval';
$page_subtitle = 'FO Pump Check · menunggu approval Foreman';
require __DIR__ . '/includes/app_top.php';
$export_route = 'fopump_check_list.php';
$export_dept = (int)$pdo->query("SELECT department_id FROM m_checksheet_section WHERE route='fopump_check_list.php' AND is_active=1 LIMIT 1")->fetchColumn();
require __DIR__ . '/includes/export_button.php';
?>

<div class="filter-bar" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:14px;">
    <span class="signoff-badge waiting">Menunggu Foreman: <?= count($rows) ?> sheet<?= $rows ? ' · ' . $days . ' hari' : '' ?></span>
    <span class="signoff-badge done">Sudah di-approve: <?= $approved ?></span>
    <a class="dept-switch-link" href="view_fopump_check_checksheets.php">Lihat semua di View Checksheets &rarr;</a>
    <?php if ($canApprove && $rows): ?>
        <button type="button" id="fc-bulk" class="btn" style="margin-left:auto;" disabled>Approve terpilih (<span id="fc-count">0</span>)</button>
    <?php endif; ?>
</div>

<div class="table-scroll">
<table class="admin-table">
    <thead>
        <tr>
            <?php if ($canApprove): ?><th style="width:34px;text-align:center;"><input type="checkbox" id="fc-all" title="Pilih semua"></th><?php endif; ?>
            <th style="width:110px;">Tanggal</th>
            <th style="width:140px;">Model</th>
            <th>Alur tanda tangan</th>
            <th style="width:210px;"></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <?php if ($canApprove): ?><td style="text-align:center;"><input type="checkbox" class="fc-row" value="<?= (int)$r['header_id'] ?>"></td><?php endif; ?>
            <td><b><?= htmlspecialchars(date('d/m/Y', strtotime($r['tanggal']))) ?></b></td>
            <td><b><?= htmlspecialchars($r['model_name']) ?></b>
                <div style="color:#9aa1ab;font-size:12px;"><?= (int)$r['samples'] ?> sample<?= $r['fop_code'] ? ' · ' . htmlspecialchars($r['fop_code']) : '' ?></div></td>
            <td><?= signoff_render_stepper($r, 'foreman', $role === 'foreman' ? 'foreman' : null, 'fopump_check') ?></td>
            <td class="row-actions">
                <a class="cs-view-btn-sm" href="export_fopump_check_pdf.php?date=<?= htmlspecialchars($r['tanggal']) ?>">Lihat</a>
                <?php if ($canApprove): ?>
                    <button type="button" class="btn fc-approve" style="padding:6px 12px;font-size:12px;" data-id="<?= (int)$r['header_id'] ?>">Approve</button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= $canApprove ? 5 : 4 ?>" class="empty">Semua FO Pump Check Sheet sudah di-approve Foreman. 🎉</td></tr><?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($canApprove): ?>
<script>
(function () {
    const stamp = (ids) => fetch('ajax/signoff_stamp_bulk.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ type: 'fopump_check', header_ids: ids }),
    }).then(r => r.json());

    document.addEventListener('click', async (e) => {
        const b = e.target.closest('.fc-approve');
        if (!b) return;
        b.disabled = true;
        const d = await stamp([+b.dataset.id]).catch(() => null);
        if (!d || !d.signed) { alert((d && d.error) || 'Gagal approve.'); b.disabled = false; return; }
        location.reload();
    });

    const all = document.getElementById('fc-all'), bulk = document.getElementById('fc-bulk'), count = document.getElementById('fc-count');
    if (!bulk) return;
    const rows = () => [...document.querySelectorAll('.fc-row')];
    const refresh = () => {
        const n = rows().filter(c => c.checked).length;
        count.textContent = n; bulk.disabled = !n;
        all.checked = n && n === rows().length; all.indeterminate = n && n < rows().length;
    };
    all.addEventListener('change', () => { rows().forEach(c => c.checked = all.checked); refresh(); });
    document.addEventListener('change', (e) => { if (e.target.classList.contains('fc-row')) refresh(); });
    bulk.addEventListener('click', async () => {
        const ids = rows().filter(c => c.checked).map(c => +c.value);
        if (!ids.length || !confirm('Approve ' + ids.length + ' FO Pump Check Sheet sebagai Foreman?')) return;
        bulk.disabled = true;
        const d = await stamp(ids).catch(() => null);
        alert(d && d.success ? d.signed + ' sheet di-approve.' : ((d && d.error) || 'Gagal approve.'));
        location.reload();
    });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/app_bottom.php'; ?>
