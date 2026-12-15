<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/edit_requests.php';
require_login();
$pdo = get_db();

$edit_id = (int)($_GET['edit_id'] ?? 0);
$editing_unlocked = false;
$editing_month = null;
$editing_year = null;
if ($edit_id && has_active_unlock($pdo, 'washing', $edit_id)) {
    $stmt = $pdo->prepare('SELECT department_id, month, year FROM t_washing_header WHERE id = ?');
    $stmt->execute([$edit_id]);
    $editRow = $stmt->fetch();
    if ($editRow) {
        $_SESSION['department_id'] = (int)$editRow['department_id'];
        $editing_unlocked = true;
        $editing_month = (int)$editRow['month'];
        $editing_year = (int)$editRow['year'];
    }
}

if (isset($_GET['department_id'])) {
    $_SESSION['department_id'] = (int)$_GET['department_id'];
}

$department_id = $_SESSION['department_id'] ?? null;
require_once __DIR__ . '/includes/access.php';
if ($department_id) require_department_access((int) $department_id);

$department = null;
if ($department_id) {
    $stmt = $pdo->prepare("SELECT * FROM m_department WHERE id = ? AND is_active = 1 AND form_type = 'assembly'");
    $stmt->execute([$department_id]);
    $department = $stmt->fetch();
}

if (!$department) {
    header('Location: index.php');
    exit;
}

$_SESSION['section_route'] = 'washing_list.php';

$stmt = $pdo->prepare(
    "SELECT u.* FROM m_user u
     JOIN m_user_section us ON us.user_id = u.id
     JOIN m_checksheet_section s ON s.id = us.section_id
     WHERE u.is_active = 1 AND s.department_id = ? AND s.route = 'washing_list.php'
     ORDER BY u.name"
);
$stmt->execute([$department['id']]);
$people = $stmt->fetchAll();
// Per-day sign-off: Checker = Foreman, Control = Supervisor (as the column
// headers say). Each dropdown lists only that job title from this section.
$foremen     = users_by_title($people, 'Foreman')    ?: $people;
$supervisors = users_by_title($people, 'Supervisor') ?: $people;
// Names of everyone, so a value saved earlier by someone outside those lists
// (e.g. an operator) still shows by name instead of looking empty.
$userNames = $pdo->query('SELECT id, name FROM m_user')->fetchAll(PDO::FETCH_KEY_PAIR);

// Always open on today's month/year — editing is locked to today anyway,
// so a stale month/year from a bookmark or browser-back would just be dead
// weight. Prev/Next still lets you browse other months once the page is open.
$selected_month = $editing_unlocked ? $editing_month : (int) date('n');
$selected_year = $editing_unlocked ? $editing_year : (int) date('Y');

$base_url = '';
$active_nav = 'checksheet';
$section_route = 'washing_list.php';
$page_title = 'Production Check Sheet - Washing Machine Liquid Monitoring';
$page_subtitle = $department['name'] . ' · Washing Machine Liquid Monitoring';
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumb = build_checksheet_breadcrumb($pdo, $department, 'washing_list.php');
require __DIR__ . '/includes/app_top.php';

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$years = range((int)date('Y') - 1, (int)date('Y') + 1);
?>

<div class="checksheet-card">
    <div class="alert alert-ok" id="unlock-banner" style="display:none;">Editing old data: every day this month can be changed while the edit permission is active.</div>
    <div class="form-grid-top">
        <div class="field-block">
            <label>Month</label>
            <select id="f_month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m == $selected_month ? 'selected' : '' ?>><?= $monthNames[$m] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Year</label>
            <select id="f_year">
                <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= $y == $selected_year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field-block">
            <label>&nbsp;</label>
            <div class="month-nav">
                <button type="button" class="month-nav-btn" id="btn-prev-month">&larr; Prev</button>
                <button type="button" class="month-nav-btn" id="btn-next-month">Next &rarr;</button>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table id="washing-table" class="washing-table">
            <thead>
                <tr>
                    <th class="washing-date-col">Date</th>
                    <th>Water Change (Drain)<br><span class="washing-subhead">YM08 = min 30 ltr</span></th>
                    <th>Water Temperature (&deg;C)<br><span class="washing-subhead">std. 50 - 60 &deg;C</span></th>
                    <th>Penambahan Gildaon YM08<br><span class="washing-subhead">0.5 poin = 4 ltr</span></th>
                    <th>Total Acid<br><span class="washing-subhead">(3 - 4 point)</span></th>
                    <th>Checker<br><span class="washing-subhead">Foreman</span></th>
                    <th>Control<br><span class="washing-subhead">Supervisor</span></th>
                </tr>
            </thead>
            <tbody id="washing-tbody">
                <tr><td colspan="7" class="empty">Loading data…</td></tr>
            </tbody>
        </table>
    </div>
    <p class="import-hint">Type a value, then click outside the box — it saves automatically, no submit button.</p>
    <div class="grid-legend">
        <span><i class="grid-legend-sw grid-legend-missed"></i> Missed &mdash; working day not filled</span>
        <span><i class="grid-legend-sw grid-legend-off"></i> Holiday / weekend &mdash; no need to fill</span>
    </div>
</div>

<script>
    const DEPARTMENT_ID = <?= json_encode($department['id']) ?>;
    const CHECKERS = <?= json_encode(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], $foremen)) ?>;
    const CONTROLS = <?= json_encode(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], $supervisors)) ?>;
    const USER_NAMES = <?= json_encode((object)$userNames) ?>;
    const TODAY = <?= json_encode(date('Y-m-d')) ?>;
    // Super Admin gets a ✕ on missed days to mark them "tidak ada pengerjaan".
    const IS_SUPERADMIN = <?= json_encode(is_superadmin()) ?>;
</script>
<script src="assets/js/calendar-day.js?v=<?= @filemtime(__DIR__ . '/assets/js/calendar-day.js') ?: 1 ?>"></script>
<script src="assets/js/washing.js?v=<?= @filemtime(__DIR__ . '/assets/js/washing.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
