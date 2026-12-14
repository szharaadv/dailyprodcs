<?php
/**
 * FO Pump — Check Sheet: history list. One card per day with every model
 * checked that day; "Lihat" opens that day's report (all models, all samples).
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/signoff.php';
require_once __DIR__ . '/includes/export_builders.php'; // _x_isng
require_login();
$pdo = get_db();

$section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_check_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
$department_id = (int)($section['department_id'] ?? 0);

$month    = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
$year     = (int)($_GET['year'] ?? date('Y'));
$model_id = (int)($_GET['model_id'] ?? 0);

$models = $pdo->query("SELECT id, name, fop_code FROM m_fopump_check_model ORDER BY sort_order, id")->fetchAll();

$sql = "SELECT h.*, m.name AS model_name,
            ck.name AS checker_name, sp.name AS supervisor_name,
            (SELECT COUNT(*) FROM t_fopump_check_sample s WHERE s.header_id = h.id) AS samples
        FROM t_fopump_check_header h
        JOIN m_fopump_check_model m ON m.id = h.model_id
        LEFT JOIN m_user ck ON ck.id = h.checker_id
        LEFT JOIN m_user sp ON sp.id = h.supervisor_id
        WHERE h.department_id = ? AND h.status = 'submitted'
          AND MONTH(h.tanggal) = ? AND YEAR(h.tanggal) = ?" . ($model_id ? ' AND h.model_id = ?' : '') . "
        ORDER BY h.tanggal DESC, m.sort_order, m.id";
$stmt = $pdo->prepare($sql);
$stmt->execute($model_id ? [$department_id, $month, $year, $model_id] : [$department_id, $month, $year]);
$rows = $stmt->fetchAll();

// NG cells per record (FALSE or an NG word), so a problem day stands out.
$ng = [];
if ($rows) {
    $ids = array_column($rows, 'id');
    $q = $pdo->prepare('SELECT header_id, actual_result FROM t_fopump_check_detail WHERE header_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute($ids);
    foreach ($q->fetchAll() as $d) {
        $v = trim((string)$d['actual_result']);
        if ($v === 'FALSE' || _x_isng($v)) $ng[$d['header_id']] = ($ng[$d['header_id']] ?? 0) + 1;
    }
}

$byDay = [];
foreach ($rows as $r) $byDay[$r['tanggal']][] = $r;

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

$base_url = '';
$active_nav = 'view-checksheets';
$section_route = 'fopump_check_list.php';
$page_title = 'View Checksheets';
$page_subtitle = 'Riwayat FO Pump Check Sheet per hari';
require __DIR__ . '/includes/app_top.php';
echo '<div class="filter-export-bar">';
// Same layout as Painting: Export Bulanan in this bar, Export Harian on each day card.
$export_route = 'fopump_check_list.php'; $export_dept = $department_id; $export_period_from_filter = 'both'; $export_hide_daily = true; require __DIR__ . '/includes/export_button.php';
$backQuery = $_SERVER['QUERY_STRING'] ?? '';
?>

<form method="get" class="admin-form filter-bar">
    <div class="form-grid">
        <div class="form-row">
            <label>Month</label>
            <select name="month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m == $month ? 'selected' : '' ?>><?= $monthNames[$m] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Year</label>
            <select name="year">
                <?php for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Model</label>
            <select name="model_id">
                <option value="0">Semua model</option>
                <?php foreach ($models as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= $m['id'] == $model_id ? 'selected' : '' ?>><?= htmlspecialchars($m['name'] . ($m['fop_code'] ? ' · ' . $m['fop_code'] : '')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</form>
</div>

<div class="cs-card-list">
    <?php foreach ($byDay as $day => $list):
        $ts = strtotime($day);
        $ngDay = 0; $allDone = true; $samples = 0;
        foreach ($list as $r) {
            $ngDay += $ng[$r['id']] ?? 0;
            $samples += (int)$r['samples'];
            if (signoff_overall($r, 'fopump_check')['cls'] !== 'done') $allDone = false;
        }
        $checkers = array_unique(array_filter(array_column($list, 'checker_name')));
    ?>
    <div class="cs-card">
        <div class="cs-card-date">
            <div class="cs-card-day"><?= date('d', $ts) ?></div>
            <div class="cs-card-month"><?= date('M', $ts) ?></div>
        </div>
        <div class="cs-card-body">
            <div class="cs-card-title">FO Pump Check &middot; <?= count($list) ?> model &middot; <?= $samples ?> sample</div>
            <div class="cs-card-meta">
                <?php foreach ($list as $i => $r): ?><?= $i ? ', ' : '' ?><a href="fopump_check_list.php?department_id=<?= $department_id ?>&model_id=<?= (int)$r['model_id'] ?>" title="Buka model ini" style="color:inherit;text-decoration:none;font-weight:600;"><?= htmlspecialchars($r['model_name']) ?></a><?php if (!empty($ng[$r['id']])): ?> <span style="color:#c0392b;font-weight:600;">(<?= $ng[$r['id']] ?> NG)</span><?php endif; ?><?php endforeach; ?>
                <?php if ($checkers): ?> &middot; Checker <?= htmlspecialchars(implode(', ', $checkers)) ?><?php endif; ?>
            </div>
        </div>
        <?php if ($ngDay): ?>
            <span class="cs-status cs-status-draft"><?= $ngDay ?> NG</span>
        <?php else: ?>
            <span class="cs-status cs-status-submitted">All OK</span>
        <?php endif; ?>
        <span class="signoff-badge <?= $allDone ? 'done' : 'waiting' ?>"><?= $allDone ? 'Selesai' : 'Menunggu Foreman' ?></span>
        <?php $dayUrl = cs_daily_export_url($pdo, 'fopump_check_list.php', (int)$department_id, $day, 'view_fopump_check_checksheets.php' . ($backQuery !== '' ? '?' . $backQuery : '')); ?>
        <?php if ($dayUrl): ?><a class="cs-day-export" href="<?= htmlspecialchars($dayUrl) ?>" target="_blank" title="Export PDF harian tanggal ini"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg><span>Export Harian</span></a><?php endif; ?>
        <a href="view_fopump_check_detail.php?date=<?= htmlspecialchars($day) ?>&back=<?= urlencode($backQuery) ?>" class="cs-view-btn">View &rarr;</a>
    </div>
    <?php endforeach; ?>
    <?php if (!$byDay): ?><div class="empty-state">Tidak ada FO Pump Check Sheet untuk <?= $monthNames[$month] . ' ' . $year ?>.</div><?php endif; ?>
</div>

<script src="assets/js/filter-autosubmit.js"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
