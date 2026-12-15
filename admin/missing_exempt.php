<?php
/**
 * Super Admin report of "tidak ada pengerjaan" dates (t_missing_exempt).
 *
 * Those dates are hidden from the Missing-checks banners / grids. Here a Super
 * Admin can:
 *   - list them per department / checksheet / month (a report to ask the
 *     department why nothing was filled that day), export CSV or print it;
 *   - record the department's answer in "Alasan" (a reason still equal to
 *     MISSING_EXEMPT_UNCONFIRMED counts as "belum dikonfirmasi");
 *   - "Kembalikan" a date = count it as missing again so it can be filled.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/missing_exempt.php';
require_superadmin();
$pdo = get_db();


$labels = missing_exempt_scope_labels();
$tableOk = true;
try { $pdo->query('SELECT 1 FROM t_missing_exempt LIMIT 1'); } catch (PDOException $e) { $tableOk = false; }

$depts  = $pdo->query('SELECT id, name FROM m_department ORDER BY sort_order, id')->fetchAll();
$year   = (int)($_GET['year'] ?? date('Y'));
$month  = (int)($_GET['month'] ?? 0);                 // 0 = whole year
$scope  = isset($labels[$_GET['scope'] ?? '']) ? $_GET['scope'] : '';
$deptId = (int)($_GET['department_id'] ?? 0);
$status = in_array($_GET['status'] ?? '', ['open', 'done'], true) ? $_GET['status'] : '';
$qs = http_build_query(['year' => $year, 'month' => $month, 'scope' => $scope, 'department_id' => $deptId, 'status' => $status]);

if ($tableOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'restore') {
        $pdo->prepare('DELETE FROM t_missing_exempt WHERE id = ?')->execute([$id]);
        header('Location: missing_exempt.php?' . $qs . '&restored=1');
        exit;
    }
    if ($action === 'reason') {
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($reason === '') $reason = MISSING_EXEMPT_UNCONFIRMED;
        $pdo->prepare('UPDATE t_missing_exempt SET reason = ? WHERE id = ?')->execute([mb_substr($reason, 0, 255), $id]);
        header('Location: missing_exempt.php?' . $qs . '&saved=1#row-' . $id);
        exit;
    }
    if ($action === 'pull') {
        // Every missed working day from the chosen date up to yesterday
        // (today can still be filled, so it is never pulled in).
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['from'] ?? '') ? $_POST['from'] : date('Y-01-01');
        $to = date('Y-m-d', strtotime('-1 day'));
        $missed = missing_exempt_collect_missed($pdo, $from, $to);
        $ins = $pdo->prepare('INSERT IGNORE INTO t_missing_exempt (scope, department_id, ref_id, tanggal, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $uid = (int)(current_user()['id'] ?? 0) ?: null;
        $pdo->beginTransaction();
        foreach ($missed as $m) $ins->execute([$m[0], $m[1], $m[2], $m[3], MISSING_EXEMPT_UNCONFIRMED, $uid]);
        $pdo->commit();
        header('Location: missing_exempt.php?' . $qs . '&pulled=' . count($missed) . '&from=' . urlencode($from));
        exit;
    }
}

$rows = [];
if ($tableOk) {
    $sql = "SELECT e.*, d.name AS dept_name, u.name AS created_by_name,
                   CASE e.scope
                     WHEN 'painting' THEN (SELECT name FROM m_condition WHERE id = e.ref_id)
                     WHEN 'bakeoven' THEN (SELECT name FROM m_bakeoven  WHERE id = e.ref_id)
                     WHEN 'jig'      THEN (SELECT name FROM m_jig       WHERE id = e.ref_id)
                   END AS ref_name
            FROM t_missing_exempt e
            LEFT JOIN m_department d ON d.id = e.department_id
            LEFT JOIN m_user u ON u.id = e.created_by
            WHERE YEAR(e.tanggal) = ?";
    $params = [$year];
    if ($month >= 1 && $month <= 12) { $sql .= ' AND MONTH(e.tanggal) = ?'; $params[] = $month; }
    if ($scope !== '') { $sql .= ' AND e.scope = ?'; $params[] = $scope; }
    if ($deptId > 0)   { $sql .= ' AND e.department_id = ?'; $params[] = $deptId; }
    if ($status === 'open') { $sql .= ' AND e.reason = ?';  $params[] = MISSING_EXEMPT_UNCONFIRMED; }
    if ($status === 'done') { $sql .= ' AND e.reason <> ?'; $params[] = MISSING_EXEMPT_UNCONFIRMED; }
    $sql .= ' ORDER BY d.sort_order, e.department_id, e.tanggal, e.scope, e.ref_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}

$monthNames = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$sheetName = fn($r) => ($labels[$r['scope']] ?? $r['scope']) . ($r['ref_name'] ? ' — ' . $r['ref_name'] : '');

// ---- CSV export (opens in Excel) ----
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="tidak_ada_pengerjaan_' . $year . ($month ? sprintf('_%02d', $month) : '') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows the dash correctly
    fputcsv($out, ['Department', 'Date', 'Day', 'Checksheet', 'Reason / dept answer', 'Status'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['dept_name'], date('d/m/Y', strtotime($r['tanggal'])), $dayNames[(int)date('w', strtotime($r['tanggal']))],
            $sheetName($r), missing_exempt_reason_label($r['reason']), $r['reason'] === MISSING_EXEMPT_UNCONFIRMED ? 'Not confirmed' : 'Confirmed',
        ], ';');
    }
    exit;
}

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$byDept = [];
foreach ($rows as $r) {
    $k = $r['dept_name'] ?? '-';
    $byDept[$k]['total'] = ($byDept[$k]['total'] ?? 0) + 1;
    $byDept[$k]['open'] = ($byDept[$k]['open'] ?? 0) + ($r['reason'] === MISSING_EXEMPT_UNCONFIRMED ? 1 : 0);
}
$periodLabel = ($month ? $monthNames[$month] . ' ' : '') . $year;

$filterBits = [];
foreach ($depts as $d) if ((int)$d['id'] === $deptId) $filterBits[] = 'Department: ' . $d['name'];
if ($scope !== '') $filterBits[] = 'Checksheet: ' . $labels[$scope];
if ($status !== '') $filterBits[] = 'Status: ' . ($status === 'open' ? 'Not confirmed' : 'Confirmed');
$fmtDate = fn($d) => date('d/m/Y', strtotime($d));
$dayOf = fn($d) => $dayNames[(int)date('w', strtotime($d))];

// ---- Print view: a bare A4 document (no sidebar / app shell), opens the print dialog ----
if (($_GET['print'] ?? '') === '1'):
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8">
<title>No Production Days Report — <?= $h($periodLabel) ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font-family: Inter, "Segoe UI", Arial, sans-serif; font-size: 11px; color: #222; background: #f2f2f2; }
.page { width: 210mm; min-height: 297mm; margin: 0 auto; padding: 14mm 12mm; background: #fff; }
.doc-head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #7f2a22; padding-bottom: 8px; margin-bottom: 10px; }
.doc-head h1 { margin: 0; font-size: 16px; color: #7f2a22; letter-spacing: .02em; }
.doc-head .sub { color: #555; margin-top: 3px; }
.doc-head .meta { text-align: right; color: #555; line-height: 1.5; }
.summary { display: flex; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; }
.summary div { border: 1px solid #ccc; border-radius: 4px; padding: 5px 10px; }
.summary b { font-size: 13px; }
h2 { font-size: 12px; margin: 14px 0 5px; padding: 4px 8px; background: #f4ece8; border-left: 3px solid #7f2a22; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #999; padding: 5px 6px; text-align: left; vertical-align: top; }
th { background: #eee; font-size: 10.5px; text-transform: uppercase; letter-spacing: .03em; }
tr { page-break-inside: avoid; }
td.no { width: 26px; text-align: center; }
td.date { width: 82px; white-space: nowrap; }
td.sheet { width: 170px; }
td.status { width: 118px; text-align: center; white-space: nowrap; }
td.answer { height: 30px; }
.open { color: #a8670a; font-weight: 600; }
.done { color: #1f7a3d; font-weight: 600; }
.muted { color: #777; font-size: 10px; }
.sign { display: flex; justify-content: space-between; gap: 30px; margin-top: 26px; page-break-inside: avoid; }
.sign div { flex: 1; text-align: center; }
.sign .line { margin-top: 48px; border-top: 1px solid #333; padding-top: 3px; }
.toolbar { text-align: center; padding: 10px; }
.toolbar button { padding: 8px 18px; font: inherit; font-size: 13px; cursor: pointer; }
@media print { body { background: #fff; } .page { margin: 0; width: auto; min-height: 0; } .toolbar { display: none; } }
</style></head>
<body>
<div class="toolbar"><button onclick="window.print()">Print</button> <button onclick="window.close()">Close</button></div>
<div class="page">
    <div class="doc-head">
        <div>
            <h1>NO PRODUCTION DAYS REPORT</h1>
            <div class="sub">Periode <?= $h($periodLabel) ?><?= $filterBits ? ' · ' . $h(implode(' · ', $filterBits)) : '' ?></div>
        </div>
        <div class="meta">Printed <?= date('d/m/Y H:i') ?><br>by <?= $h(current_user()['name'] ?? '-') ?></div>
    </div>

    <?php if ($byDept): ?>
    <div class="summary">
        <?php foreach ($byDept as $name => $s): ?>
        <div><?= $h($name) ?>: <b><?= (int)$s['total'] ?></b> dates · <span class="open"><?= (int)$s['open'] ?> not confirmed</span></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!$rows): ?><p>No dates for this filter.</p><?php endif; ?>
    <?php
    $grouped = [];
    foreach ($rows as $r) $grouped[$r['dept_name'] ?? '-'][] = $r;
    foreach ($grouped as $dname => $list): ?>
    <h2>Department <?= $h($dname) ?> (<?= count($list) ?> dates)</h2>
    <table>
        <thead><tr><th>No</th><th>Date</th><th>Checksheet</th><th>Reason / dept answer</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($list as $i => $r): $open = $r['reason'] === MISSING_EXEMPT_UNCONFIRMED; ?>
        <tr>
            <td class="no"><?= $i + 1 ?></td>
            <td class="date"><b><?= $fmtDate($r['tanggal']) ?></b><br><span class="muted"><?= $dayOf($r['tanggal']) ?></span></td>
            <td class="sheet"><?= $h($labels[$r['scope']] ?? $r['scope']) ?><?php if ($r['ref_name']): ?><br><span class="muted"><?= $h($r['ref_name']) ?></span><?php endif; ?></td>
            <td class="answer"><?= $open ? '' : $h(missing_exempt_reason_label($r['reason'])) ?></td>
            <td class="status <?= $open ? 'open' : 'done' ?>"><?= $open ? 'Not confirmed' : 'Confirmed' ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endforeach; ?>

    <div class="sign">
        <div>Made by,<div class="line"><?= $h(current_user()['name'] ?? '') ?><br><span class="muted">Super Admin</span></div></div>
        <div>Confirmed by,<div class="line">&nbsp;<br><span class="muted">Related dept.</span></div></div>
    </div>
</div>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body></html>
<?php
exit;
endif;

$base_url = '../';
$active_nav = 'mgmt-missing-exempt';
$page_title = 'No Production Days';
$page_subtitle = 'Management · Dates not filled / no production (not counted as missing)';
require __DIR__ . '/../includes/app_top.php';
?>
<style>
.mx-hint { margin: 0 0 14px; color: var(--fg-3); font-size: 12.5px; line-height: 1.5; }
.mx-bar .form-row label { font-size: 12.5px; }
.mx-actions { display: flex; gap: 8px; align-items: flex-end; }
.mx-actions .btn { padding: 9px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.mx-pull { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;
    background: var(--surface); border: 1px dashed var(--line-strong); border-radius: var(--radius);
    padding: 12px 16px; margin-bottom: 16px; font-size: 13px; }
.mx-pull-text b { display: block; font-size: 13.5px; color: var(--fg); }
.mx-pull-text span { color: var(--fg-3); font-size: 12.5px; }
.mx-pull-form { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; color: var(--fg-3); font-size: 12.5px; }
.mx-pull-form input[type=date] { padding: 7px 9px; border: 1px solid var(--line-strong); border-radius: var(--radius-sm); font: inherit; font-size: 13px; color: var(--fg); }
.mx-pull-form .btn { padding: 8px 14px; font-size: 13px; }
.mx-summary { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
.mx-card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 10px 14px; min-width: 190px; font-size: 12.5px; color: var(--fg-3); }
.mx-card .mx-card-name { font-weight: 600; color: var(--fg-2); }
.mx-card .mx-card-num { font-size: 18px; font-weight: 700; color: var(--fg); margin: 2px 0; }
.mx-open { color: #a8670a; } .mx-done { color: #1f7a3d; }
.mx-reason { display: flex; gap: 6px; align-items: center; margin: 0; }
.mx-reason input { flex: 1; min-width: 180px; padding: 6px 9px; border: 1px solid var(--line-strong); border-radius: var(--radius-sm); font: inherit; font-size: 13px; }
.mx-reason input.is-open { background: #fff8ea; border-color: #efcf8f; }
.mx-table .btn { padding: 6px 12px; font-size: 12.5px; box-shadow: none; }
.mx-table td { vertical-align: middle; }
.mx-table small { color: var(--fg-3); }
.mx-status { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600; white-space: nowrap; }
.mx-status.open { background: #fdf1d8; color: #8a5a00; }
.mx-status.done { background: #e3f3e8; color: #1f7a3d; }
</style>

<?php if (!$tableOk): ?>
<div class="alert alert-error">Table <b>t_missing_exempt</b> does not exist yet. Run <code>db/migrations/2026_12_missing_exempt.sql</code> on this database.</div>
<?php endif; ?>
<?php if (isset($_GET['restored'])): ?><div class="alert alert-ok">Date restored — it shows as missing again and can be filled.</div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-ok">Reason saved.</div><?php endif; ?>
<?php if (isset($_GET['pulled'])): ?><div class="alert alert-ok">
    <?= (int)$_GET['pulled'] > 0
        ? (int)$_GET['pulled'] . ' unfilled dates added to the list (from ' . $h($fmtDate($_GET['from'] ?? 'now')) . ' to yesterday).'
        : 'No new unfilled dates — everything is filled or already in the list.' ?>
</div><?php endif; ?>

<p class="mx-hint">
    Dates here are not counted as missing. Ask the related department, then write their answer in the <b>Reason</b> column.
    If there was production after all and it needs filling, click <b>Restore</b>: the date shows as missing again and can be requested / filled.
</p>

<div class="filter-export-bar mx-bar">
    <form method="get" class="admin-form filter-bar">
        <div class="form-grid">
            <div class="form-row">
                <label>Department</label>
                <select name="department_id" onchange="this.form.submit()">
                    <option value="0">All</option>
                    <?php foreach ($depts as $d): ?>
                    <option value="<?= (int)$d['id'] ?>" <?= $deptId === (int)$d['id'] ? 'selected' : '' ?>><?= $h($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label>Checksheet</label>
                <select name="scope" onchange="this.form.submit()">
                    <option value="">All</option>
                    <?php foreach ($labels as $k => $l): ?>
                    <option value="<?= $h($k) ?>" <?= $scope === $k ? 'selected' : '' ?>><?= $h($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label>Status</label>
                <select name="status" onchange="this.form.submit()">
                    <option value="">All</option>
                    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Not confirmed</option>
                    <option value="done" <?= $status === 'done' ? 'selected' : '' ?>>Confirmed</option>
                </select>
            </div>
            <div class="form-row">
                <label>Month</label>
                <select name="month" onchange="this.form.submit()">
                    <option value="0">All months</option>
                    <?php foreach ($monthNames as $i => $n): ?>
                    <option value="<?= $i ?>" <?= $month === $i ? 'selected' : '' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label>Year</label>
                <select name="year" onchange="this.form.submit()">
                    <?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 2; $y--): ?>
                    <option <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
        </div>
    </form>
    <div class="export-bar mx-actions">
        <a class="btn btn-secondary" href="missing_exempt.php?<?= $h($qs) ?>&export=csv">&#8681; Export Excel</a>
        <a class="btn" href="missing_exempt.php?<?= $h($qs) ?>&print=1" target="_blank" rel="noopener">&#128438; Print</a>
    </div>
</div>

<div class="mx-pull">
    <div class="mx-pull-text">
        <b>Pull in unfilled dates</b>
        <span>Every unfilled working day in every checksheet is added to this list as "not confirmed". Today is not included.</span>
    </div>
    <form method="post" action="missing_exempt.php?<?= $h($qs) ?>" class="mx-pull-form"
          onsubmit="return confirm('Add every unfilled date (from this date to yesterday) to this list? Those dates will not show as missing until restored.');">
        <input type="hidden" name="action" value="pull">
        <span>From</span>
        <input type="date" name="from" value="<?= $h(date('Y') . '-01-01') ?>" max="<?= date('Y-m-d', strtotime('-1 day')) ?>" required>
        <span>s/d kemarin</span>
        <button type="submit" class="btn">Pull in dates</button>
    </form>
</div>

<?php if ($byDept): ?>
<div class="mx-summary">
    <?php foreach ($byDept as $name => $s): ?>
    <div class="mx-card">
        <div class="mx-card-name"><?= $h($name) ?></div>
        <div class="mx-card-num"><?= (int)$s['total'] ?> dates</div>
        <span class="mx-open"><?= (int)$s['open'] ?> not confirmed</span> ·
        <span class="mx-done"><?= (int)$s['total'] - (int)$s['open'] ?> confirmed</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="table-scroll">
<table class="admin-table mx-table">
    <thead>
        <tr>
            <th>Department</th>
            <th>Date</th>
            <th>Checksheet</th>
            <th>Status</th>
            <th>Reason / dept answer</th>
            <th>Marked by</th>
            <th style="width:1%;"></th>
        </tr>
    </thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--fg-3);padding:24px;">No dates for this filter.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $r): $open = $r['reason'] === MISSING_EXEMPT_UNCONFIRMED; ?>
        <tr id="row-<?= (int)$r['id'] ?>">
            <td><?= $h($r['dept_name'] ?? '-') ?></td>
            <td style="white-space:nowrap;"><b><?= $fmtDate($r['tanggal']) ?></b><br><small><?= $dayOf($r['tanggal']) ?></small></td>
            <td><?= $h($labels[$r['scope']] ?? $r['scope']) ?><?php if ($r['ref_name']): ?><br><small><?= $h($r['ref_name']) ?></small><?php endif; ?></td>
            <td><span class="mx-status <?= $open ? 'open' : 'done' ?>"><?= $open ? 'Not confirmed' : 'Confirmed' ?></span></td>
            <td>
                <form method="post" action="missing_exempt.php?<?= $h($qs) ?>" class="mx-reason">
                    <input type="hidden" name="action" value="reason">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="text" name="reason" maxlength="255" class="<?= $open ? 'is-open' : '' ?>"
                           value="<?= $open ? '' : $h(missing_exempt_reason_label($r['reason'])) ?>"
                           placeholder="<?= $open ? 'Write the dept answer…' : '' ?>">
                    <button type="submit" class="btn btn-secondary">Save</button>
                </form>
            </td>
            <td style="white-space:nowrap;"><?= $h($r['created_by_name'] ?? '-') ?><br><small><?= $h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></small></td>
            <td>
                <form method="post" action="missing_exempt.php?<?= $h($qs) ?>" style="margin:0;"
                      onsubmit="return confirm('Restore <?= $h($fmtDate($r['tanggal'])) ?> as missing so it can be filled?');">
                    <input type="hidden" name="action" value="restore">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="btn btn-secondary" style="white-space:nowrap;">&#8634; Kembalikan</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<?php require __DIR__ . '/../includes/app_bottom.php'; ?>
