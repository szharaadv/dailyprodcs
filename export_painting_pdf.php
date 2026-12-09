<?php
/**
 * Painting Check Sheet — print-to-PDF report (daily or monthly).
 *
 * Mirrors the Excel report (includes/export_builders.php::export_build_painting)
 * as a branded, A4 print page the browser can "Print / Save as PDF" — same
 * house style as export_torque_pdf.php.
 *
 * Params:
 *   section_id  the painting check-sheet section (m_checksheet_section.id)
 *   mode        'daily' | 'monthly'  (inferred: 'daily' when `date` is given)
 *   date        Y-m-d           — daily mode: the day to print
 *   month,year  int             — monthly mode: the month to print
 *   print=1     auto-open the browser print dialog on load
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/export_builders.php'; // _x_e, _x_isng
require_once __DIR__ . '/includes/pdf_signoff.php';
require_login();
$pdo = get_db();

$section_id = (int)($_GET['section_id'] ?? 0);

// Painting section (fall back to the first active painting section if id missing).
if ($section_id) {
    $s = $pdo->prepare('SELECT * FROM m_checksheet_section WHERE id = ? AND is_active = 1');
    $s->execute([$section_id]);
    $section = $s->fetch();
}
if (empty($section)) {
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='painting_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
}
if (!$section) { http_response_code(404); exit('Section Painting tidak ditemukan.'); }
$department_id = (int)$section['department_id'];

// "Kembali" target: prefer the ?back= page the export was launched from (so a
// per-date "Export Harian" returns to that filtered view). Only accept a safe
// same-directory relative *.php link to avoid open redirects.
$backHref = 'view_checksheets.php';
$reqBack  = (string)($_GET['back'] ?? '');
if ($reqBack !== '' && preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_%=&.\-]*)?$/', $reqBack)) {
    $backHref = $reqBack;
}

// Mode + period.
$rawDate = $_GET['date'] ?? '';
$isDaily = ($_GET['mode'] ?? '') === 'daily' || $rawDate !== '';
$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

if ($isDaily) {
    $date = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) && strtotime($rawDate)) ? $rawDate : date('Y-m-d');
    $periodLabel = 'Date : ' . date('d', strtotime($date)) . ' ' . $monthNames[(int)date('n', strtotime($date))] . ' ' . date('Y', strtotime($date));
    $fileLabel = 'Harian ' . $date;
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
    $fileLabel = 'Bulanan ' . $monthNames[$month] . ' ' . $year;
}

// Doc-box metadata (fall back to the values on the paper form).
$doc_title = trim((string)($section['doc_title'] ?? '')) ?: (strtoupper(trim($section['name'])) . ' CHECK SHEET REPORT');
$doc_no    = trim((string)($section['doc_no'] ?? ''))   ?: '-';
$doc_rev   = ($section['doc_rev'] ?? '') !== '' ? $section['doc_rev'] : '0';
$doc_date  = trim((string)($section['doc_date'] ?? '')) ?: '-';

// Logo embedded as data URI (works in the browser's print-to-PDF).
$logoData = '';
foreach (['logo.png', 'yanmar-seeklogo.png'] as $f) {
    if (is_file(__DIR__ . '/assets/img/' . $f)) {
        $logoData = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/assets/img/' . $f));
        break;
    }
}

// Submitted painting records for the period (one block per record).
if ($isDaily) {
    $hq = $pdo->prepare(
        "SELECT h.id, h.tanggal, h.jam, h.created_at, c.name AS condition_name,
                ck.name AS checker, sh.name AS shift_name
         FROM t_checksheet_header h
         JOIN m_condition c ON c.id = h.condition_id
         LEFT JOIN m_user ck ON ck.id = h.checker_id
         LEFT JOIN m_shift sh ON sh.id = h.shift_id
         WHERE h.department_id = ? AND h.status = 'submitted' AND h.tanggal = ?
         ORDER BY h.jam, h.id"
    );
    $hq->execute([$department_id, $date]);
} else {
    $hq = $pdo->prepare(
        "SELECT h.id, h.tanggal, h.jam, h.created_at, c.name AS condition_name,
                ck.name AS checker, sh.name AS shift_name
         FROM t_checksheet_header h
         JOIN m_condition c ON c.id = h.condition_id
         LEFT JOIN m_user ck ON ck.id = h.checker_id
         LEFT JOIN m_shift sh ON sh.id = h.shift_id
         WHERE h.department_id = ? AND h.status = 'submitted' AND MONTH(h.tanggal) = ? AND YEAR(h.tanggal) = ?
         ORDER BY h.tanggal, h.jam, h.id"
    );
    $hq->execute([$department_id, $month, $year]);
}
$records = $hq->fetchAll();

// Detail rows for one record, joined to the checklist-item master (method,
// standard, tank/tube, unit).
$dq = $pdo->prepare(
    "SELECT i.checking_item, i.metode_pengecekan, i.standard_min, i.standard_max, i.tank_tube, i.satuan,
            d.actual_result, d.category
     FROM t_checksheet_detail d
     JOIN m_checklist_item i ON i.id = d.checklist_item_id
     WHERE d.header_id = ?
     ORDER BY i.sort_order, i.id"
);

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$total = count($records);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Painting Check Sheet Report — <?= $e($periodLabel) ?></title>
<style>
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: Calibri, "Segoe UI", Arial, sans-serif; margin: 0; background: #edeef0; color: #111; font-size: 11px; }
    .toolbar { position: sticky; top: 0; z-index: 5; display: flex; gap: 10px; justify-content: center;
        padding: 12px; background: #fff; border-bottom: 1px solid #e3e3e6; }
    .toolbar .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid transparent; font-size: 14px; cursor: pointer; text-decoration: none; }
    .btn-print { background: #9a342c; color: #fff; }
    .btn-back { background: #fff; color: #333; border-color: #d0d0d4; }

    .page { width: 210mm; min-height: 296mm; background: #fff; margin: 16px auto; padding: 12mm 10mm;
        box-shadow: 0 1px 4px rgba(0,0,0,.12); }
    table { border-collapse: collapse; width: 100%; }

    .head td { border: 1px solid #000; padding: 4px 6px; vertical-align: middle; }
    .head .logo { width: 96px; text-align: center; }
    .head .logo img { max-width: 88px; max-height: 44px; }
    .head .title { text-align: center; font-size: 16px; font-weight: 800; }
    .head .month { text-align: center; font-size: 11px; font-weight: 700; }
    .head .dl { font-weight: 700; white-space: nowrap; width: 70px; }
    .head .dv { width: 150px; }

    .banner { background: #2c3e50; color: #fff; font-weight: 700; padding: 6px 8px; margin-top: 12px; font-size: 11px; }

    .data { margin-top: 0; }
    .data th { background: #1a9e7a; color: #fff; border: 1px solid #148f6e; padding: 5px 6px; font-size: 10.5px; }
    .data td { border: 1px solid #bfbfbf; padding: 3px 6px; }
    .data td.c { text-align: center; }
    .data td.ok { background: #e8f7ee; color: #1f7a3d; font-weight: 700; text-align: center; }
    .data td.ng { background: #fdecea; color: #c0392b; font-weight: 700; text-align: center; }

    .summary { background: #f2f2f2; font-style: italic; padding: 5px 8px; border: 1px solid #bfbfbf; border-top: none; font-size: 10.5px; }
    .signs { display: flex; justify-content: space-around; margin-top: 30px; }
    .signs .box { text-align: center; font-weight: 700; }
    .signs .line { margin-top: 46px; border-top: 1px solid #333; padding-top: 4px; min-width: 170px; }
    .empty { padding: 40px; text-align: center; color: #888; }

    @media print {
        body { background: #fff; }
        .toolbar { display: none; }
        /* Page margin 0 hides the browser's own header/footer (URL, page no.);
           the paper margin lives on .page, cloned onto each printed page. */
        .page { width: auto; min-height: auto; margin: 0; padding: 12mm 10mm; box-shadow: none; page-break-after: always;
                -webkit-box-decoration-break: clone; box-decoration-break: clone; }
        .page:last-child { page-break-after: auto; }
        @page { size: A4 portrait; margin: 0; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <a class="btn btn-back" href="<?= $e($backHref) ?>">&larr; Kembali</a>
    <button class="btn btn-print" onclick="window.print()">&#128424; Cetak / Simpan PDF — <?= $e($periodLabel) ?> (<?= (int)$total ?> check)</button>
</div>

<?php if (!$records): ?>
    <div class="page"><div class="empty">Tidak ada data Painting untuk <?= $e($periodLabel) ?>.</div></div>
<?php endif; ?>

<?php $pageNo = 0; foreach ($records as $h): $pageNo++;
    $dq->execute([$h['id']]);
    $items = $dq->fetchAll();
    $ok = 0; $ng = 0; $n = 0; $body = '';
    foreach ($items as $it) {
        $n++;
        // Verdict from the checker's Category only (same rule as the Excel export).
        $isng = _x_isng($it['category']);
        $isng ? $ng++ : $ok++;
        $std = trim(($it['standard_min'] ?? '') . ' ~ ' . ($it['standard_max'] ?? ''), ' ~');
        if ($std !== '' && trim((string)$it['satuan'], " -") !== '') $std .= ' ' . $it['satuan'];
        $catLabel = ($it['category'] ?? '') !== '' ? $it['category'] : ($isng ? 'NG' : 'OK');
        $body .= '<tr>'
            . '<td class="c">' . $n . '</td>'
            . '<td>' . $e($it['checking_item']) . '</td>'
            . '<td class="c">' . $e($it['metode_pengecekan'] ?: '-') . '</td>'
            . '<td class="c">' . $e($std !== '' ? $std : '-') . '</td>'
            . '<td class="c">' . $e(($it['tank_tube'] ?? '') !== '' ? $it['tank_tube'] : '-') . '</td>'
            . '<td class="c">' . $e(($it['actual_result'] ?? '') !== '' ? $it['actual_result'] : '-') . '</td>'
            . '<td class="' . ($isng ? 'ng' : 'ok') . '">' . $e($catLabel) . '</td>'
            . '</tr>';
    }
?>
<div class="page">
    <table class="head">
        <tr>
            <td rowspan="4" class="logo"><?= $logoData ? '<img src="' . $logoData . '" alt="logo">' : '' ?></td>
            <td colspan="3" rowspan="2" class="title"><?= $e($doc_title) ?></td>
            <td class="dl">No. Doc</td><td class="dv"><?= $e($doc_no) ?></td>
        </tr>
        <tr><td class="dl">Revisi</td><td class="dv"><?= $e($doc_rev) ?></td></tr>
        <tr>
            <td colspan="3" rowspan="2" class="month"><?= strtoupper($e($periodLabel)) ?></td>
            <td class="dl">Tgl</td><td class="dv"><?= $e($doc_date) ?></td>
        </tr>
        <tr><td class="dl">Halaman</td><td class="dv"><?= $pageNo ?> / <?= (int)$total ?></td></tr>
    </table>

    <div class="banner">
        Checked by: <?= $e($h['checker'] ?? '-') ?> &nbsp;|&nbsp;
        Condition: <?= $e($h['condition_name']) ?> &nbsp;|&nbsp;
        Jam: <?= $e(substr((string)$h['jam'], 0, 5)) ?> &nbsp;|&nbsp;
        Shift: <?= $e($h['shift_name'] ?? '-') ?> &nbsp;|&nbsp;
        Tanggal: <?= $e($h['tanggal']) ?>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width:30px;">No</th><th>Checking Item</th><th style="width:140px;">Checking Method</th>
                <th style="width:120px;">Standard</th><th style="width:70px;">Tank/Tube</th>
                <th style="width:80px;">Actual</th><th style="width:60px;">Result</th>
            </tr>
        </thead>
        <tbody>
            <?= $items ? $body : '<tr><td colspan="7" class="c">Tidak ada item.</td></tr>' ?>
        </tbody>
    </table>
    <div class="summary">Summary: <?= $n ?> item &mdash; Checked: <?= $n ?> &nbsp; OK: <?= $ok ?> &nbsp; NG: <?= $ng ?></div>

    <?= signoff_footer_html($pdo, 'painting', (int)$h['id']) ?>
</div>
<?php endforeach; ?>

<?php if (($_GET['print'] ?? '') === '1' && $records): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
<?php
exit;
