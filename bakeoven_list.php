<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/edit_requests.php';
require_login();
$pdo = get_db();

$edit_id = (int)($_GET['edit_id'] ?? 0);
$editing_unlocked = false;
$editing_oven_id = null;
$editing_month = null;
$editing_year = null;
if ($edit_id && has_active_unlock($pdo, 'bakeoven', $edit_id)) {
    $stmt = $pdo->prepare('SELECT h.*, o.department_id FROM t_bakeoven_header h JOIN m_bakeoven o ON o.id = h.bakeoven_id WHERE h.id = ?');
    $stmt->execute([$edit_id]);
    $editRow = $stmt->fetch();
    if ($editRow) {
        $_SESSION['department_id'] = (int)$editRow['department_id'];
        $editing_unlocked = true;
        $editing_oven_id = (int)$editRow['bakeoven_id'];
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
    $stmt = $pdo->prepare("SELECT * FROM m_department WHERE id = ? AND is_active = 1 AND form_type = 'checklist'");
    $stmt->execute([$department_id]);
    $department = $stmt->fetch();
}

if (!$department) {
    header('Location: index.php');
    exit;
}

$_SESSION['section_route'] = 'bakeoven_list.php';

$stmt = $pdo->prepare(
    "SELECT u.* FROM m_user u
     JOIN m_user_section us ON us.user_id = u.id
     JOIN m_checksheet_section s ON s.id = us.section_id
     WHERE u.is_active = 1 AND s.department_id = ? AND s.route = 'bakeoven_list.php'
     ORDER BY u.name"
);
$stmt->execute([$department['id']]);
$people = $stmt->fetchAll();
// Foreman / Supervisor dropdowns list only people whose job title matches.
// (The per-day Paraf grid is stamped automatically with the logged-in user —
// see CURRENT_USER below — so it needs no people list.)
$foremen     = users_by_title($people, 'Foreman')    ?: $people;
$supervisors = users_by_title($people, 'Supervisor') ?: $people;

$stmt = $pdo->prepare('SELECT * FROM m_bakeoven WHERE department_id = ? AND is_active = 1 ORDER BY sort_order');
$stmt->execute([$department['id']]);
$ovens = $stmt->fetchAll();

$selected_oven_id = $editing_unlocked ? $editing_oven_id : (int)($_GET['bakeoven_id'] ?? ($ovens[0]['id'] ?? 0));
// Always open on today's month/year — editing is locked to today anyway,
// so a stale month/year from a bookmark or browser-back would just be dead
// weight. Prev/Next still lets you browse other months once the page is open.
// (Unless we're reopening a specific approved edit-request record — then we
// jump straight to that record's own month/year instead.)
$selected_month = $editing_unlocked ? $editing_month : (int) date('n');
$selected_year = $editing_unlocked ? $editing_year : (int) date('Y');

$selectedOven = null;
foreach ($ovens as $o) {
    if ($o['id'] == $selected_oven_id) { $selectedOven = $o; break; }
}

$base_url = '';
$active_nav = 'checksheet';
$section_route = 'bakeoven_list.php';
$page_title = 'Check Sheet - Bake Oven Temperature';
$page_subtitle = $department['name'] . ' · Monthly oven temperature record';
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumb = build_checksheet_breadcrumb($pdo, $department, 'bakeoven_list.php');
require __DIR__ . '/includes/app_top.php';

$monthNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$years = range((int)date('Y') - 1, (int)date('Y') + 1);
?>

<div class="checksheet-card">
    <div class="alert alert-ok" id="unlock-banner" style="display:none;">Mode edit data lama: semua hari di bulan ini bisa diubah selama izin edit masih aktif.</div>
    <div class="form-grid-top">
        <div class="field-block">
            <label>Oven</label>
            <select id="f_oven">
                <?php foreach ($ovens as $o): ?>
                    <option value="<?= $o['id'] ?>" <?= $o['id'] == $selected_oven_id ? 'selected' : '' ?>><?= htmlspecialchars($o['name']) ?></option>
                <?php endforeach; ?>
                <?php if (!$ovens): ?><option value="">No ovens set up yet</option><?php endif; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Bulan</label>
            <select id="f_month">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m == $selected_month ? 'selected' : '' ?>><?= $monthNames[$m] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Tahun</label>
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
        <div class="field-block">
            <label>Standar</label>
            <div class="static-value" id="f_standard"><?= $selectedOven ? htmlspecialchars($selectedOven['standard_min'] . '°C ~ ' . $selectedOven['standard_max'] . '°C') : '-' ?></div>
        </div>
    </div>

    <div class="table-wrap">
        <table id="bakeoven-table" class="bakeoven-table">
            <thead>
                <tr id="bakeoven-table-head">
                    <th class="bo-corner-cell"><span class="bo-corner-text">Check<br>Time</span></th>
                </tr>
            </thead>
            <tbody id="bakeoven-tbody">
                <tr><td class="empty">Memuat data…</td></tr>
            </tbody>
        </table>
    </div>

    <div class="bakeoven-footer">
        <div class="field-block">
            <label>Foreman</label>
            <select id="f_foreman">
                <option value="">—</option>
                <?php foreach ($foremen as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field-block">
            <label>Supervisor</label>
            <select id="f_supervisor">
                <option value="">—</option>
                <?php foreach ($supervisors as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field-block" style="flex:1 1 260px;">
            <label>Catatan</label>
            <textarea id="f_notes" rows="2"></textarea>
        </div>
    </div>
    <p class="import-hint">Ketik suhu, lalu klik di luar kotak — otomatis tersimpan, tanpa tombol submit. Klik kotak Paraf untuk tanda tangan dengan akun Anda.</p>
    <div class="grid-legend">
        <span><i class="grid-legend-sw grid-legend-missed"></i> Terlewat &mdash; hari kerja yang belum diisi</span>
        <span><i class="grid-legend-sw grid-legend-off"></i> Libur / akhir pekan &mdash; tidak perlu diisi</span>
    </div>
</div>

<script>
    const DEPARTMENT_ID = <?= json_encode($department['id']) ?>;
    const STANDARDS = <?= json_encode(array_column($ovens, null, 'id')) ?>;
    <?php $me = current_user(); ?>
    const CURRENT_USER = <?= json_encode(['id' => (int)($me['id'] ?? 0), 'name' => $me['name'] ?? '']) ?>;
    // Full section roster — used only for the Admin fallback picker, since Admin
    // has no personal account to stamp the Paraf with.
    const PEOPLE = <?= json_encode(array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name']], $people)) ?>;
    const TODAY = <?= json_encode(date('Y-m-d')) ?>;
    // Super Admin gets a ✕ on missed days to mark them "tidak ada pengerjaan".
    const IS_SUPERADMIN = <?= json_encode(is_superadmin()) ?>;
</script>
<script src="assets/js/calendar-day.js?v=<?= @filemtime(__DIR__ . '/assets/js/calendar-day.js') ?: 1 ?>"></script>
<script src="assets/js/bakeoven.js?v=<?= @filemtime(__DIR__ . '/assets/js/bakeoven.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
