<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/calendar_lib.php';
require_once __DIR__ . '/includes/edit_requests.php';
require_once __DIR__ . '/includes/missing_exempt.php';
require_login();
$pdo = get_db();

$department = $pdo->query("SELECT * FROM m_department WHERE LOWER(name) = 'painting' LIMIT 1")->fetch();
$selected_department_id = $department ? (int) $department['id'] : 0;

$stmt = $pdo->prepare('SELECT * FROM m_condition WHERE department_id = ? ORDER BY sort_order, id');
$stmt->execute([$selected_department_id]);
$conditions = $stmt->fetchAll();

$selected_condition_id = (int)($_GET['condition_id'] ?? 0);

$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
$month = max(1, min(12, $month));
$daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

$where = ["h.status = 'submitted'", 'h.tanggal BETWEEN ? AND ?'];
$params = [$monthStart, $monthEnd];

if ($selected_department_id) {
    $where[] = 'h.department_id = ?';
    $params[] = $selected_department_id;
}
if ($selected_condition_id) {
    $where[] = 'h.condition_id = ?';
    $params[] = $selected_condition_id;
}

$sql = 'SELECT h.*, d.name AS department_name, c.name AS condition_name, ck.name AS checker_name, s.name AS shift_name,
               (SELECT COUNT(*) FROM t_checksheet_detail x WHERE x.header_id = h.id) AS item_count,
               (SELECT COUNT(*) FROM t_checksheet_detail x WHERE x.header_id = h.id
                    AND LOWER(x.category) IN (\'ng\',\'nok\',\'abnormal\',\'reject\',\'fail\')) AS abnormal_count
        FROM t_checksheet_header h
        JOIN m_department d ON d.id = h.department_id
        JOIN m_condition c ON c.id = h.condition_id
        JOIN m_user ck ON ck.id = h.checker_id
        JOIN m_shift s ON s.id = h.shift_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY h.tanggal DESC, h.jam ASC, h.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$results = $stmt->fetchAll();

// One card per Department + Date; inside a card, sub-group by Time (jam) so a
// day with several time slots stays a single card instead of one card per time.
// (SQL already orders by tanggal DESC, jam ASC, so dates and times come sorted.)
$groups = [];
foreach ($results as $row) {
    $key = $row['department_id'] . '|' . $row['tanggal'];
    if (!isset($groups[$key])) {
        $groups[$key] = [
            'tanggal' => $row['tanggal'],
            'department_name' => $row['department_name'],
            'times' => [],
            'abnormal_total' => 0,
            'condition_total' => 0,
        ];
    }
    $jam = $row['jam'];
    if (!isset($groups[$key]['times'][$jam])) {
        $groups[$key]['times'][$jam] = ['jam' => $jam, 'items' => [], 'abnormal' => 0];
    }
    $groups[$key]['times'][$jam]['items'][] = $row;
    $groups[$key]['times'][$jam]['abnormal'] += (int) $row['abnormal_count'];
    $groups[$key]['abnormal_total'] += (int) $row['abnormal_count'];
    $groups[$key]['condition_total']++;
}

// Per time slot: a single shared checker/shift is shown on the slot header;
// otherwise it's shown per condition row instead.
foreach ($groups as &$g) {
    foreach ($g['times'] as &$t) {
        $checkers = array_values(array_unique(array_column($t['items'], 'checker_name')));
        $shifts = array_values(array_unique(array_column($t['items'], 'shift_name')));
        $t['uniform_checker'] = count($checkers) === 1 ? $checkers[0] : null;
        $t['uniform_shift'] = count($shifts) === 1 ? $shifts[0] : null;
    }
    unset($t);
}
unset($g);

// ---- Missing checks: working days in this month with zero submitted
// checksheets for a condition. Only days up to today are considered — a
// future date hasn't been missed yet.
$today = date('Y-m-d');
$capEnd = min($monthEnd, $today);
$missingByCondition = [];

if ($selected_department_id && $capEnd >= $monthStart) {
    $workingDays = get_working_days($pdo, $monthStart, $capEnd);

    $presentStmt = $pdo->prepare(
        "SELECT condition_id, DATE(tanggal) AS d FROM t_checksheet_header
         WHERE department_id = ? AND tanggal BETWEEN ? AND ? AND status = 'submitted'
         GROUP BY condition_id, DATE(tanggal)"
    );
    $presentStmt->execute([$selected_department_id, $monthStart, $capEnd]);
    $present = [];
    foreach ($presentStmt->fetchAll() as $p) { $present[$p['condition_id']][$p['d']] = true; }

    // Dates a Super Admin marked "tidak ada pengerjaan" for that condition.
    $exemptMap = missing_exempt_map($pdo, 'painting', $selected_department_id, $monthStart, $capEnd);

    foreach ($conditions as $c) {
        if ($selected_condition_id && $selected_condition_id != $c['id']) continue;
        $missing = array_values(array_filter($workingDays, fn($d) => empty($present[$c['id']][$d])));
        $missing = missing_exempt_filter($missing, $exemptMap, (int)$c['id']);
        $exempt = missing_exempt_rows_for($exemptMap, (int)$c['id'], $workingDays);
        if ($missing || $exempt) $missingByCondition[] = ['id' => $c['id'], 'name' => $c['name'], 'dates' => $missing, 'exempt' => $exempt];
    }
}

$backQuery = $_SERVER['QUERY_STRING'] ?? '';

$base_url = '';
$active_nav = 'view-checksheets';
$section_route = 'painting_list.php';
$page_title = 'View Checksheets';
$page_subtitle = 'Painting · Search & view submitted checksheet results';
require __DIR__ . '/includes/app_top.php';
?>

<div class="filter-export-bar">
<form method="get" class="admin-form filter-bar">
    <input type="hidden" name="department_id" value="<?= $selected_department_id ?>">
    <div class="form-grid">
        <div class="form-row">
            <label>Month</label>
            <select name="month">
                <?php
                $monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                foreach ($monthNames as $i => $mName): ?>
                    <option value="<?= $i + 1 ?>" <?= ($i + 1) == $month ? 'selected' : '' ?>><?= $mName ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Year</label>
            <select name="year">
                <?php for ($y = date('Y') - 2; $y <= date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Condition</label>
            <select name="condition_id">
                <option value="0">All Conditions</option>
                <?php foreach ($conditions as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $c['id'] == $selected_condition_id ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</form>

<?php $export_route = 'painting_list.php'; $export_dept = $selected_department_id; $export_period_from_filter = 'both'; $export_hide_daily = true; require __DIR__ . '/includes/export_button.php'; ?>
</div>

<?php $hasMissing = (bool) array_filter($missingByCondition, fn($mc) => $mc['dates']); ?>
<?php if ($missingByCondition): ?>
<?php $fillUnlockSet = active_fill_unlock_set($pdo, 'painting', $selected_department_id); ?>
<div class="missing-banner">
    <div class="missing-banner-title"><?= $hasMissing ? '&#9888; Missing checks this month' : 'Tidak ada missing check bulan ini' ?></div>
    <?php foreach ($missingByCondition as $mc): ?>
        <?php if ($mc['dates']): ?>
        <div class="missing-banner-row">
            <span class="missing-banner-cond"><?= htmlspecialchars($mc['name']) ?></span>
            <span class="missing-banner-dates"><?= format_missing_dates($mc['dates']) ?></span>
            <?php $yest = date('Y-m-d', strtotime('-1 day')); ?>
            <?php if (in_array($yest, $mc['dates'], true)): ?>
                <span class="missing-exempt-chip"><a class="missing-banner-fill-btn" href="painting_list.php?department_id=<?= $selected_department_id ?>&condition_id=<?= $mc['id'] ?>&tanggal=<?= $yest ?>">Fill yesterday</a><?= missing_exempt_button('painting', $selected_department_id, (int)$mc['id'], $yest, $mc['name']) ?></span>
            <?php elseif (in_array(date('Y-m-d'), $mc['dates'], true)): ?>
                <a class="missing-banner-fill-btn" href="painting_list.php?department_id=<?= $selected_department_id ?>&condition_id=<?= $mc['id'] ?>">Fill today</a>
            <?php endif; ?>
            <?php
            // Dates older than yesterday can't be filled directly (no-backdating
            // rule). Each gets a "Request" button → Admin-approval flow.
            $oldMissing = array_values(array_filter($mc['dates'], fn($d) => $d < date('Y-m-d', strtotime('-1 day'))));
            foreach ($oldMissing as $d): ?>
                <span class="missing-exempt-chip">
                <?php if (!empty($fillUnlockSet[$mc['id'] . '|' . $d])): ?>
                    <a class="missing-banner-fill-btn" href="painting_list.php?department_id=<?= $selected_department_id ?>&condition_id=<?= $mc['id'] ?>&fill_date=<?= htmlspecialchars($d) ?>">Fill <?= htmlspecialchars(date('d/m', strtotime($d))) ?> &check;</a>
                <?php else: ?>
                    <button type="button" class="missing-banner-fill-btn missing-banner-req-btn cs-request-fill-btn"
                            data-fill-type="painting"
                            data-fill-date="<?= htmlspecialchars($d) ?>"
                            data-department-id="<?= $selected_department_id ?>"
                            data-condition-id="<?= $mc['id'] ?>"
                            data-fill-label="<?= htmlspecialchars($mc['name'] . ' — ' . date('d/m/Y', strtotime($d))) ?>">Request <?= htmlspecialchars(date('d/m', strtotime($d))) ?></button>
                <?php endif; ?>
                <?= missing_exempt_button('painting', $selected_department_id, (int)$mc['id'], $d, $mc['name']) ?>
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($mc['exempt']): ?>
        <div class="missing-banner-row">
            <span class="missing-banner-cond"><?= $mc['dates'] ? '' : htmlspecialchars($mc['name']) ?></span>
            <?= missing_exempt_note_html($mc['exempt'], 'painting', $selected_department_id) ?>
        </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="cs-card-list">
    <?php foreach ($groups as $g): ?>
    <div class="cs-card cs-card-group">
        <div class="cs-card-date">
            <div class="cs-card-day"><?= htmlspecialchars(date('d', strtotime($g['tanggal']))) ?></div>
            <div class="cs-card-month"><?= htmlspecialchars(date('M', strtotime($g['tanggal']))) ?></div>
        </div>
        <div class="cs-card-body">
            <div class="cs-card-head-row">
                <div>
                    <div class="cs-card-title"><?= htmlspecialchars(date('l, d M Y', strtotime($g['tanggal']))) ?></div>
                    <div class="cs-card-meta">
                        <?= count($g['times']) ?> time slot<?= count($g['times']) > 1 ? 's' : '' ?>
                        &middot; <?= $g['condition_total'] ?> condition<?= $g['condition_total'] > 1 ? 's' : '' ?> checked
                    </div>
                </div>
                <div class="cs-card-head-actions">
                    <?php if ($g['abnormal_total'] > 0): ?>
                        <span class="cs-summary-badge cs-summary-badge-abnormal"><?= $g['abnormal_total'] ?> abnormal</span>
                    <?php else: ?>
                        <span class="cs-summary-badge cs-summary-badge-ok">All normal</span>
                    <?php endif; ?>
                    <?php $dayBack = 'view_checksheets.php' . ($backQuery !== '' ? '?' . $backQuery : ''); ?>
                    <?php $dayExportUrl = cs_daily_export_url($pdo, 'painting_list.php', (int)$selected_department_id, $g['tanggal'], $dayBack); ?>
                    <?php if ($dayExportUrl): ?>
                        <a class="cs-day-export" href="<?= htmlspecialchars($dayExportUrl) ?>" target="_blank" title="Export PDF harian untuk tanggal ini">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            <span>Export Harian</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php foreach ($g['times'] as $t): ?>
            <div class="cs-time-block">
                <div class="cs-time-head">
                    <span class="cs-time-label"><?= htmlspecialchars(substr($t['jam'], 0, 5)) ?></span>
                    <?php if ($t['uniform_checker']): ?>
                        <span class="cs-time-meta">Checked by <?= htmlspecialchars($t['uniform_checker']) ?><?php if ($t['uniform_shift']): ?> - <?= htmlspecialchars($t['uniform_shift']) ?><?php endif; ?></span>
                    <?php endif; ?>
                    <?php if ($t['abnormal'] > 0): ?>
                        <span class="cs-row-badge cs-row-badge-abnormal"><?= $t['abnormal'] ?> abnormal</span>
                    <?php else: ?>
                        <span class="cs-row-badge cs-row-badge-ok">All normal</span>
                    <?php endif; ?>
                </div>
                <div class="cs-condition-list">
                    <?php foreach ($t['items'] as $row): ?>
                        <div class="cs-condition-row">
                            <span class="cs-condition-name"><?= htmlspecialchars($row['condition_name']) ?></span>
                            <span class="cs-condition-meta">
                                <?= (int) $row['item_count'] ?> item<?= (int) $row['item_count'] !== 1 ? 's' : '' ?>
                                <?php if (!$t['uniform_checker'] || !$t['uniform_shift']): ?>
                                    - <?= htmlspecialchars($row['checker_name']) ?> - <?= htmlspecialchars($row['shift_name']) ?>
                                <?php endif; ?>
                            </span>
                            <?php if ((int) $row['abnormal_count'] > 0): ?>
                                <span class="cs-row-badge cs-row-badge-abnormal"><?= (int) $row['abnormal_count'] ?> abnormal</span>
                            <?php else: ?>
                                <span class="cs-row-badge cs-row-badge-ok">Normal</span>
                            <?php endif; ?>
                            <?php if (is_admin()): ?>
                                <a class="cs-view-btn-sm" href="painting_list.php?edit_id=<?= $row['id'] ?>">Edit</a>
                            <?php else: ?>
                            <button type="button" class="cs-request-edit-btn" data-edit-type="painting" data-edit-id="<?= $row['id'] ?>" data-edit-label="<?= htmlspecialchars($row['condition_name'] . ' - ' . date('d M Y', strtotime($g['tanggal']))) ?>">Request Edit</button>
                            <?php endif; ?>
                            <a href="view_checksheet_detail.php?id=<?= $row['id'] ?>&back=<?= urlencode($backQuery) ?>" class="cs-view-btn-sm">View &rarr;</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$groups): ?><div class="empty-state">No checksheets found for this date range / filter.</div><?php endif; ?>
</div>

<script src="assets/js/filter-autosubmit.js"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
