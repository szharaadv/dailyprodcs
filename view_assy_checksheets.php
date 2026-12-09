<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/calendar_lib.php';
require_once __DIR__ . '/includes/edit_requests.php';
require_once __DIR__ . '/includes/missing_exempt.php';
require_login();
$pdo = get_db();

$departments = $pdo->query("SELECT * FROM m_department WHERE form_type = 'assembly' ORDER BY sort_order, id")->fetchAll();

$selected_department_id = (int)($_GET['department_id'] ?? ($_SESSION['department_id'] ?? 0));
if (!in_array($selected_department_id, array_column($departments, 'id'))) {
    $selected_department_id = $departments[0]['id'] ?? 0;
}

$stmt = $pdo->prepare('SELECT * FROM m_assy_model WHERE department_id = ? ORDER BY sort_order, id');
$stmt->execute([$selected_department_id]);
$models = $stmt->fetchAll();

$selected_model_id = (int)($_GET['model_id'] ?? 0);

$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
$month = max(1, min(12, $month));
$daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

$where = ["h.status = 'submitted'", 'h.tanggal BETWEEN ? AND ?', 'h.department_id = ?'];
$params = [$monthStart, $monthEnd, $selected_department_id];

if ($selected_model_id) {
    $where[] = 'h.model_id = ?';
    $params[] = $selected_model_id;
}

$sql = 'SELECT h.*, d.name AS department_name, m.name AS model_name, ck.name AS checker_name,
               (SELECT COUNT(*) FROM t_assy_detail ad WHERE ad.header_id = h.id) AS detail_rows,
               (SELECT COUNT(DISTINCT ad.checklist_item_id) FROM t_assy_detail ad WHERE ad.header_id = h.id) AS detail_items,
               (SELECT COUNT(*) FROM m_assy_checklist_item ci WHERE ci.model_id = h.model_id) AS expected_items
        FROM t_assy_header h
        JOIN m_department d ON d.id = h.department_id
        JOIN m_assy_model m ON m.id = h.model_id
        JOIN m_user ck ON ck.id = h.checker_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY h.tanggal DESC, h.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$results = $stmt->fetchAll();

// ---- Missing checks: working days this month with zero submitted
// checksheets at all (any one engine/model checked that day is enough —
// Torque only requires one engine input per day, not every model).
// Only days up to today are considered.
$today = date('Y-m-d');
$capEnd = min($monthEnd, $today);
$missingDates = [];
$exemptRows = [];

if ($selected_department_id && $capEnd >= $monthStart) {
    $workingDays = get_working_days($pdo, $monthStart, $capEnd);

    $presentStmt = $pdo->prepare(
        "SELECT DISTINCT DATE(tanggal) AS d FROM t_assy_header
         WHERE department_id = ? AND tanggal BETWEEN ? AND ? AND status = 'submitted'"
    );
    $presentStmt->execute([$selected_department_id, $monthStart, $capEnd]);
    $present = array_flip($presentStmt->fetchAll(PDO::FETCH_COLUMN));

    $missingDates = array_values(array_filter($workingDays, fn($d) => !isset($present[$d])));
    // Dates a Super Admin marked "tidak ada pengerjaan".
    $exemptMap = missing_exempt_map($pdo, 'assy', (int)$selected_department_id, $monthStart, $capEnd);
    $missingDates = missing_exempt_filter($missingDates, $exemptMap);
    $exemptRows = missing_exempt_rows_for($exemptMap, 0, $workingDays);
}

$backQuery = $_SERVER['QUERY_STRING'] ?? '';

$base_url = '';
$active_nav = 'view-checksheets';
$section_route = 'assembly_list.php';
$page_title = 'View Checksheets';
$page_subtitle = 'Search & view submitted Torque checksheet results';
require __DIR__ . '/includes/app_top.php';
?>

<style>
.cs-item-badge{display:inline-block;font-size:11px;font-weight:600;padding:1px 8px;border-radius:10px;line-height:1.6;}
.cs-item-ok{background:#e6f4ea;color:#1e7e34;}
.cs-item-warn{background:#fff3cd;color:#8a6d00;}
.cs-item-bad{background:#fdecea;color:#c0392b;}
.cs-item-muted{background:#eef0f2;color:#6b7280;cursor:help;}
</style>

<div class="filter-export-bar">
<form method="get" class="admin-form filter-bar">
    <div class="form-grid">
        <div class="form-row">
            <label>Department</label>
            <select name="department_id">
                <?php foreach ($departments as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= $d['id'] == $selected_department_id ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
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
            <label>Model</label>
            <select name="model_id">
                <option value="0">All Models</option>
                <?php foreach ($models as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= $m['id'] == $selected_model_id ? 'selected' : '' ?>><?= htmlspecialchars($m['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</form>

<?php $export_route = 'assembly_list.php'; $export_dept = $selected_department_id; $export_period_from_filter = 'both'; $export_hide_daily = true; require __DIR__ . '/includes/export_button.php'; ?>
</div>

<?php if ($missingDates || $exemptRows): ?>
<?php $fillUnlockSet = active_fill_unlock_set($pdo, 'assy', (int)$selected_department_id); ?>
<div class="missing-banner">
    <div class="missing-banner-title"><?= $missingDates ? '&#9888; Missing checks this month' : 'Tidak ada missing check bulan ini' ?></div>
    <?php if ($missingDates): ?>
    <div class="missing-banner-row">
        <span class="missing-banner-dates"><?= format_missing_dates($missingDates) ?></span>
        <?php $yest = date('Y-m-d', strtotime('-1 day')); ?>
        <?php if (in_array($yest, $missingDates, true)): ?>
            <span class="missing-exempt-chip"><a class="missing-banner-fill-btn" href="assembly_list.php?department_id=<?= $selected_department_id ?>&tanggal=<?= $yest ?>">Fill yesterday</a><?= missing_exempt_button('assy', (int)$selected_department_id, 0, $yest, 'Torque (Assembling)') ?></span>
        <?php elseif (in_array(date('Y-m-d'), $missingDates, true)): ?>
            <a class="missing-banner-fill-btn" href="assembly_list.php?department_id=<?= $selected_department_id ?>">Fill today</a>
        <?php endif; ?>
        <?php
        // Dates older than yesterday need Admin approval (no-backdating rule).
        $oldMissing = array_values(array_filter($missingDates, fn($d) => $d < date('Y-m-d', strtotime('-1 day'))));
        foreach ($oldMissing as $d): ?>
            <span class="missing-exempt-chip">
            <?php if (!empty($fillUnlockSet['|' . $d])): ?>
                <a class="missing-banner-fill-btn" href="assembly_list.php?department_id=<?= $selected_department_id ?>&fill_date=<?= htmlspecialchars($d) ?>">Fill <?= htmlspecialchars(date('d/m', strtotime($d))) ?> &check;</a>
            <?php else: ?>
                <button type="button" class="missing-banner-fill-btn missing-banner-req-btn cs-request-fill-btn"
                        data-fill-type="assy"
                        data-fill-date="<?= htmlspecialchars($d) ?>"
                        data-department-id="<?= $selected_department_id ?>"
                        data-fill-label="<?= htmlspecialchars('Torque (Assembling) — ' . date('d/m/Y', strtotime($d))) ?>">Request <?= htmlspecialchars(date('d/m', strtotime($d))) ?></button>
            <?php endif; ?>
            <?= missing_exempt_button('assy', (int)$selected_department_id, 0, $d, 'Torque (Assembling)') ?>
            </span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($exemptRows): ?>
    <div class="missing-banner-row"><?= missing_exempt_note_html($exemptRows, 'assy', (int)$selected_department_id) ?></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="cs-card-list">
    <?php foreach ($results as $row): ?>
    <div class="cs-card">
        <div class="cs-card-date">
            <div class="cs-card-day"><?= htmlspecialchars(date('d', strtotime($row['tanggal']))) ?></div>
            <div class="cs-card-month"><?= htmlspecialchars(date('M', strtotime($row['tanggal']))) ?></div>
        </div>
        <div class="cs-card-body">
            <div class="cs-card-title"><?= htmlspecialchars($row['model_name']) ?><?php if ($row['detail_model']): ?> &middot; <?= htmlspecialchars($row['detail_model']) ?><?php endif; ?></div>
            <div class="cs-card-meta">Checked by <?= htmlspecialchars($row['checker_name']) ?><?php if ($row['no_engine']): ?> &middot; Engine <?= htmlspecialchars($row['no_engine']) ?><?php endif; ?></div>
            <?php
                $vRows = (int)$row['detail_rows'];
                $vItems = (int)$row['detail_items'];
                $vExp = (int)$row['expected_items'];
                $vTitle = '';
                if ($vRows > $vItems) {
                    // Real problem: physical duplicate rows in the DB.
                    $vClass = 'cs-item-badge cs-item-bad';
                    $vText = "&#9888; {$vItems} item ({$vRows} baris — duplikat)";
                } elseif ($vExp && $vItems < $vExp) {
                    // Fewer items than the current model config — normal for older
                    // sheets submitted before an item was added. Not an error.
                    $vClass = 'cs-item-badge cs-item-muted';
                    $vText = "{$vItems} / {$vExp} item";
                    $vTitle = 'Checksheet lama: dibuat sebelum item ke-' . $vExp . ' ditambahkan ke model (bukan error).';
                } elseif ($vExp && $vItems > $vExp) {
                    $vClass = 'cs-item-badge cs-item-warn';
                    $vText = "&#9888; {$vItems} / {$vExp} item (lebih)";
                } else {
                    $vClass = 'cs-item-badge cs-item-ok';
                    $vText = "&#10003; {$vItems} item";
                }
            ?>
            <div class="cs-card-meta"><span class="<?= $vClass ?>"<?php if ($vTitle): ?> title="<?= htmlspecialchars($vTitle) ?>"<?php endif; ?>><?= $vText ?></span></div>
        </div>
        <span class="cs-status cs-status-submitted">Submitted</span>
        <?php $dayUrl = cs_daily_export_url($pdo, 'assembly_list.php', (int)$selected_department_id, $row['tanggal'], 'view_assy_checksheets.php' . ($backQuery !== '' ? '?' . $backQuery : '')); ?>
        <?php if ($dayUrl): ?><a class="cs-day-export" href="<?= htmlspecialchars($dayUrl) ?>" target="_blank" title="Export PDF harian tanggal ini"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg><span>Export Harian</span></a><?php endif; ?>
        <?php if (is_admin()): ?>
            <a class="cs-view-btn-sm" href="assembly_list.php?edit_id=<?= $row['id'] ?>">Edit</a>
        <?php else: ?>
        <button type="button" class="cs-request-edit-btn" data-edit-type="assy" data-edit-id="<?= $row['id'] ?>" data-edit-label="<?= htmlspecialchars($row['model_name'] . ' - ' . date('d M Y', strtotime($row['tanggal']))) ?>">Request Edit</button>
        <?php endif; ?>
        <a href="view_assy_checksheet_detail.php?id=<?= $row['id'] ?>&back=<?= urlencode($backQuery) ?>" class="cs-view-btn">View &rarr;</a>
    </div>
    <?php endforeach; ?>
    <?php if (!$results): ?><div class="empty-state">No checksheets found for this date range / filter.</div><?php endif; ?>
</div>

<script src="assets/js/filter-autosubmit.js"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>