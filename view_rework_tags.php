<?php
/**
 * Assembling — all Rework / HOLD Tags, filterable by month, status and model,
 * plus a "waiting for my approval" view (the sidebar's Status Approval).
 * Open tags (HOLD / REWORK) always sort first.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/rework.php';
require_login();
$pdo = get_db();

$department = rework_department($pdo);
if (!$department) {
    header('Location: index.php');
    exit;
}
if (!can_access_department((int)$department['id'])) {
    header('Location: index.php?denied=1');
    exit;
}
$_SESSION['section_route'] = REWORK_ROUTE;

$statuses = rework_statuses();
$pending = !empty($_GET['pending']);
$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
$allMonths = ($_GET['month'] ?? '') === '0';
$status = (string)($_GET['status'] ?? '');
if ($status !== '' && $status !== 'open' && !isset($statuses[$status])) $status = '';
$q = trim((string)($_GET['q'] ?? ''));

$where = ['t.department_id = ?'];
$params = [(int)$department['id']];
if ($pending) {
    $pw = rework_pending_where();
    $where[] = $pw ?? '1=0';
} else {
    if (!$allMonths) { $where[] = 'YEAR(t.tanggal) = ? AND MONTH(t.tanggal) = ?'; $params[] = $year; $params[] = $month; }
    if ($status === 'open') $where[] = "t.status IN ('hold','rework')";
    elseif ($status !== '') { $where[] = 't.status = ?'; $params[] = $status; }
}
if ($q !== '') {
    $where[] = '(t.tag_no LIKE ? OR t.model LIKE ? OR t.part_name LIKE ? OR t.op LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$st = $pdo->prepare(
    'SELECT t.*, op.name AS operator_name, fo.name AS foreman_name, sv.name AS supervisor_name
     FROM t_rework_tag t
     LEFT JOIN m_user op ON op.id = t.operator_id
     LEFT JOIN m_user fo ON fo.id = t.foreman_id
     LEFT JOIN m_user sv ON sv.id = t.supervisor_id
     WHERE ' . implode(' AND ', $where) . "
     ORDER BY FIELD(t.status,'hold','rework','ok','scrap'), t.tanggal DESC, t.id DESC"
);
$st->execute($params);
$tags = $st->fetchAll();

// Counts per status for the summary chips (same month filter, no status filter).
$cnt = array_fill_keys(array_keys($statuses), 0);
$cq = $pdo->prepare('SELECT status, COUNT(*) n, SUM(qty) q FROM t_rework_tag WHERE department_id = ?'
    . ($allMonths ? '' : ' AND YEAR(tanggal) = ? AND MONTH(tanggal) = ?') . ' GROUP BY status');
$cq->execute($allMonths ? [(int)$department['id']] : [(int)$department['id'], $year, $month]);
$qtySum = array_fill_keys(array_keys($statuses), 0);
foreach ($cq as $r) { $cnt[$r['status']] = (int)$r['n']; $qtySum[$r['status']] = (int)$r['q']; }

$pendingCount = 0;
if (($pw = rework_pending_where()) !== null) {
    $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM t_rework_tag t WHERE t.department_id = " . (int)$department['id'] . " AND $pw")->fetchColumn();
}

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$base_url = '';
$active_nav = $pending ? 'my-approvals' : 'view-checksheets';
$section_route = REWORK_ROUTE;
$page_title = $pending ? 'Rework · Waiting for My Approval' : 'Rework List (HOLD Tag)';
$page_subtitle = $department['name'] . ' · Identification Quality Control';
$extra_css = ['rework.css'];
require __DIR__ . '/includes/app_top.php';
$keep = fn(array $over) => http_build_query(array_merge(['month' => $allMonths ? 0 : $month, 'year' => $year, 'status' => $status, 'q' => $q], $over));
?>

<div class="rwn-toolbar">
    <nav class="rwn-seg">
        <a href="view_rework_tags.php" class="<?= !$pending ? 'is-active' : '' ?>">All tags</a>
        <a href="view_rework_tags.php?pending=1" class="<?= $pending ? 'is-active' : '' ?>">Waiting for my approval<?php if ($pendingCount): ?> <span class="rwn-seg-badge"><?= $pendingCount ?></span><?php endif; ?></a>
    </nav>
    <a href="rework_list.php" class="rwn-submit">Create HOLD Tag</a>
</div>

<?php if (!$pending): ?>
<div class="rwn-stats rwn-stats-list">
    <?php foreach ($statuses as $k => $v): ?>
    <a class="rwn-stat rwn-stat-<?= $k ?> <?= $status === $k ? 'is-active' : '' ?>" href="?<?= $keep(['status' => $status === $k ? '' : $k]) ?>" title="<?= $status === $k ? 'Click again to clear the filter' : 'Show only ' . $v['label'] ?>">
        <small><?= $v['label'] ?></small>
        <b><?= $cnt[$k] ?></b>
        <span>qty <?= $qtySum[$k] ?> · <?= $allMonths ? 'all months' : $monthNames[$month] ?></span>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="rwn-panel">
    <?php if ($pending): ?>
    <div class="rwn-panel-head"><h2>Waiting for my approval</h2></div>
    <?php endif; ?>

    <?php if (!$pending): ?>
    <form class="rw-filters rwn-filters" method="get" id="rw-filter-form">
        <div class="field-block">
            <label>Month</label>
            <select name="month">
                <option value="0" <?= $allMonths ? 'selected' : '' ?>>All months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= !$allMonths && $m === $month ? 'selected' : '' ?>><?= $monthNames[$m] ?></option><?php endfor; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Year</label>
            <select name="year"><?php for ($y = (int)date('Y') - 1; $y <= (int)date('Y') + 1; $y++): ?><option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
        </div>
        <div class="field-block">
            <label>Status</label>
            <select name="status">
                <option value="">All statuses</option>
                <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Still open (HOLD + REWORK)</option>
                <?php foreach ($statuses as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v['label'] ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field-block rw-filter-q">
            <label>Search</label>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Tag no / model / part / OP">
        </div>
    </form>
    <?php endif; ?>

    <div class="table-wrap rw-table-wrap">
        <table class="rw-table rwn-table">
            <thead>
                <tr>
                    <th>Tag No</th><th>Production Date</th><th>Model</th><th>Part Name</th><th>OP</th><th>Qty</th>
                    <th>Status</th><th>Operator</th><th>Foreman</th><th>Supervisor</th><th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$tags): ?>
                    <tr><td colspan="11" class="empty"><?= $pending ? 'No tags are waiting for your approval.' : 'No tags match this filter.' ?></td></tr>
                <?php endif; ?>
                <?php foreach ($tags as $t): $s = $statuses[$t['status']]; ?>
                    <tr class="<?= in_array($t['status'], ['hold', 'rework'], true) ? 'rw-row-open' : '' ?>">
                        <td><a href="rework_tag.php?id=<?= (int)$t['id'] ?>" class="rw-tagno"><?= htmlspecialchars($t['tag_no']) ?></a></td>
                        <td><?= rework_date_id($t['tanggal']) ?></td>
                        <td><?= htmlspecialchars($t['model']) ?></td>
                        <td class="rw-td-left"><?= htmlspecialchars($t['part_name']) ?></td>
                        <td class="rw-td-left"><?= htmlspecialchars($t['op'] ?? '') !== '' ? htmlspecialchars($t['op']) : '<span class="rw-wait">-</span>' ?></td>
                        <td><?= (int)$t['qty'] ?></td>
                        <td><span class="rw-pill <?= $s['cls'] ?>"><?= $s['label'] ?></span></td>
                        <td><?= htmlspecialchars($t['operator_name'] ?? '-') ?></td>
                        <td><?= $t['foreman_at'] ? '<span class="rwn-sign is-done">✓ ' . htmlspecialchars($t['foreman_name'] ?? '') . '</span>' : '<span class="rwn-sign">pending</span>' ?></td>
                        <td><?= $t['supervisor_at'] ? '<span class="rwn-sign is-done">✓ ' . htmlspecialchars($t['supervisor_name'] ?? '') . '</span>' : '<span class="rwn-sign">pending</span>' ?></td>
                        <td><a href="rework_tag.php?id=<?= (int)$t['id'] ?>" class="rwn-open-btn" title="Open tag">→</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Filters apply at once: dropdowns on change, Search after typing stops.
(function () {
    const form = document.getElementById('rw-filter-form');
    if (!form) return;
    const q = form.elements.q;
    form.querySelectorAll('select').forEach((s) => s.addEventListener('change', () => form.submit()));
    let timer = null;
    q.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => { sessionStorage.setItem('rwSearchFocus', '1'); form.submit(); }, 600);
    });
    form.addEventListener('submit', () => sessionStorage.setItem('rwSearchFocus', document.activeElement === q ? '1' : ''));
    // After a reload from the Search box, put the cursor back in it.
    if (sessionStorage.getItem('rwSearchFocus') === '1') {
        sessionStorage.removeItem('rwSearchFocus');
        q.focus();
        q.setSelectionRange(q.value.length, q.value.length);
    }
})();
</script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
