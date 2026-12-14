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

$monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$base_url = '';
$active_nav = $pending ? 'my-approvals' : 'view-checksheets';
$section_route = REWORK_ROUTE;
$page_title = $pending ? 'Rework · Menunggu Approval Saya' : 'Daftar Rework (HOLD Tag)';
$page_subtitle = $department['name'] . ' · Identification Quality Control';
$extra_css = ['rework.css'];
require __DIR__ . '/includes/app_top.php';
$keep = fn(array $over) => http_build_query(array_merge(['month' => $allMonths ? 0 : $month, 'year' => $year, 'status' => $status, 'q' => $q], $over));
?>

<div class="checksheet-card">
    <div class="rw-tabs">
        <a href="view_rework_tags.php" class="<?= !$pending ? 'is-active' : '' ?>">Semua tag</a>
        <a href="view_rework_tags.php?pending=1" class="<?= $pending ? 'is-active' : '' ?>">Menunggu approval saya<?php if ($pendingCount): ?> <span class="nav-badge"><?= $pendingCount ?></span><?php endif; ?></a>
        <a href="rework_list.php" class="rw-tabs-new">+ Buat Tag HOLD</a>
    </div>

    <?php if (!$pending): ?>
    <form class="rw-filters" method="get" id="rw-filter-form">
        <div class="field-block">
            <label>Bulan</label>
            <select name="month">
                <option value="0" <?= $allMonths ? 'selected' : '' ?>>Semua bulan</option>
                <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= !$allMonths && $m === $month ? 'selected' : '' ?>><?= $monthNames[$m] ?></option><?php endfor; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Tahun</label>
            <select name="year"><?php for ($y = (int)date('Y') - 1; $y <= (int)date('Y') + 1; $y++): ?><option <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
        </div>
        <div class="field-block">
            <label>Status</label>
            <select name="status">
                <option value="">Semua status</option>
                <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Masih terbuka (HOLD + REWORK)</option>
                <?php foreach ($statuses as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v['label'] ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field-block rw-filter-q">
            <label>Cari</label>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="No tag / model / part / OP">
        </div>
    </form>

    <div class="rw-chips">
        <?php foreach ($statuses as $k => $v): ?>
            <a class="rw-chip <?= $v['cls'] ?> <?= $status === $k ? 'is-active' : '' ?>" href="?<?= $keep(['status' => $status === $k ? '' : $k]) ?>">
                <b><?= $cnt[$k] ?></b> <?= $v['label'] ?> <small>(qty <?= $qtySum[$k] ?>)</small>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="table-wrap rw-table-wrap">
        <table class="rw-table">
            <thead>
                <tr>
                    <th>No Tag</th><th>Tgl. Produksi</th><th>Model</th><th>Part Name</th><th>OP</th><th>Qty</th>
                    <th>Status</th><th>Operator</th><th>Foreman</th><th>Supervisor</th><th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$tags): ?>
                    <tr><td colspan="11" class="empty"><?= $pending ? 'Tidak ada tag yang menunggu approval Anda.' : 'Belum ada tag untuk filter ini.' ?></td></tr>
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
                        <td><?= $t['foreman_at'] ? '✓ ' . htmlspecialchars($t['foreman_name'] ?? '') : '<span class="rw-wait">belum</span>' ?></td>
                        <td><?= $t['supervisor_at'] ? '✓ ' . htmlspecialchars($t['supervisor_name'] ?? '') : '<span class="rw-wait">belum</span>' ?></td>
                        <td><a href="rework_tag.php?id=<?= (int)$t['id'] ?>" class="rw-link">Buka →</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Filter langsung jalan: dropdown begitu diganti, kotak Cari setelah berhenti mengetik.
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
    // Setelah halaman dimuat ulang dari kotak Cari, kursor kembali ke kotak itu.
    if (sessionStorage.getItem('rwSearchFocus') === '1') {
        sessionStorage.removeItem('rwSearchFocus');
        q.focus();
        q.setSelectionRange(q.value.length, q.value.length);
    }
})();
</script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
