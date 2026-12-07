<?php
/**
 * Sub Assembly (Jig) — print-to-PDF.
 *   monthly : one page per jig, grid = checking-items (down) x days (across).
 *   daily   : one page per jig, that date's OK/NG per checking-item.
 * Mirrors includes/export_builders.php::export_build_jig.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/export_builders.php'; // _x_isng
require_once __DIR__ . '/includes/pdf_report.php';
require_login();
$pdo = get_db();

$section_id = (int)($_GET['section_id'] ?? 0);
if ($section_id) {
    $s = $pdo->prepare('SELECT * FROM m_checksheet_section WHERE id = ? AND is_active = 1');
    $s->execute([$section_id]);
    $section = $s->fetch();
}
if (empty($section)) {
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='sub_assembly_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
}
if (!$section) { http_response_code(404); exit('Section tidak ditemukan.'); }
$department_id = (int)$section['department_id'];

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$rawDate = $_GET['date'] ?? '';
$isDaily = ($_GET['mode'] ?? '') === 'daily' || $rawDate !== '';
if ($isDaily) {
    $date  = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) && strtotime($rawDate)) ? $rawDate : date('Y-m-d');
    $month = (int)date('n', strtotime($date));
    $year  = (int)date('Y', strtotime($date));
    $day   = (int)date('j', strtotime($date));
    $periodLabel = 'Date : ' . date('d', strtotime($date)) . ' ' . $monthNames[$month] . ' ' . $year;
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
}
$daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));

$e = 'pdf_e';
$jigs = $pdo->prepare("SELECT id, name FROM m_jig WHERE department_id=? AND is_active=1 ORDER BY sort_order, id");
$jigs->execute([$department_id]);
$jigs = $jigs->fetchAll();

$itemStmt = $pdo->prepare("SELECT id, checking_item FROM m_jigitem WHERE jig_id=? AND is_active=1 ORDER BY sort_order, id");
$hdrStmt  = $pdo->prepare("SELECT h.id, su.name AS supervisor, fo.name AS foreman, ck.name AS checker
                           FROM t_jigheader h
                           LEFT JOIN m_user su ON su.id=h.supervisor_id
                           LEFT JOIN m_user fo ON fo.id=h.foreman_id
                           LEFT JOIN m_user ck ON ck.id=h.checker_id
                           WHERE h.jig_id=? AND h.month=? AND h.year=? LIMIT 1");
$detStmt  = $pdo->prepare("SELECT jig_item_id, day, result FROM t_jig_detail WHERE header_id=?");

$pages = [];
foreach ($jigs as $jig) {
    $itemStmt->execute([$jig['id']]);
    $items = $itemStmt->fetchAll();
    $hdrStmt->execute([$jig['id'], $month, $year]);
    $hdr = $hdrStmt->fetch();
    $vals = [];
    if ($hdr) {
        $detStmt->execute([$hdr['id']]);
        foreach ($detStmt->fetchAll() as $d) $vals[$d['jig_item_id'] . '-' . (int)$d['day']] = $d['result'];
    }
    $signs = '<div class="signs">'
        . '<div class="box">Checker,<div class="line">(&nbsp;&nbsp; ' . $e($hdr['checker'] ?? '') . ' &nbsp;&nbsp;)</div></div>'
        . '<div class="box">Foreman,<div class="line">(&nbsp;&nbsp; ' . $e($hdr['foreman'] ?? '') . ' &nbsp;&nbsp;)</div></div>'
        . '<div class="box">Supervisor,<div class="line">(&nbsp;&nbsp; ' . $e($hdr['supervisor'] ?? '') . ' &nbsp;&nbsp;)</div></div></div>';

    if ($isDaily) {
        $rowsHtml = ''; $n = 0;
        foreach ($items as $it) {
            $n++;
            $v = $vals[$it['id'] . '-' . $day] ?? '';
            $cls = _x_isng($v) ? 'ng' : ($v !== '' ? 'ok' : 'c');
            $rowsHtml .= '<tr><td class="c">' . $n . '</td><td>' . $e($it['checking_item']) . '</td>'
                . '<td class="' . $cls . '">' . $e($v !== '' ? $v : '-') . '</td></tr>';
        }
        $body = '<div class="banner">Sub Assembly (Jig): ' . $e($jig['name']) . ' &nbsp;|&nbsp; Tanggal: ' . $e($date) . '</div>'
            . '<table class="data"><thead><tr><th style="width:40px;">No</th><th>Checking Item</th><th style="width:120px;">Hasil</th></tr></thead><tbody>'
            . ($items ? $rowsHtml : '<tr><td colspan="3" class="c">Belum ada checking item.</td></tr>')
            . '</tbody></table>' . $signs;
    } else {
        $head = '<tr><th style="width:26px;">No</th><th style="width:150px;">Checking Item</th>';
        for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) $head .= '<th>' . $dcol . '</th>';
        $head .= '</tr>';
        $rowsHtml = ''; $n = 0;
        foreach ($items as $it) {
            $n++;
            $rowsHtml .= '<tr><td class="c">' . $n . '</td><td class="lbl">' . $e($it['checking_item']) . '</td>';
            for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) {
                $v = $vals[$it['id'] . '-' . $dcol] ?? '';
                $cls = _x_isng($v) ? 'ng' : ($v !== '' ? 'ok' : 'c');
                $rowsHtml .= '<td class="' . $cls . '">' . $e($v) . '</td>';
            }
            $rowsHtml .= '</tr>';
        }
        $body = '<div class="banner">Sub Assembly (Jig): ' . $e($jig['name']) . '</div>'
            . '<table class="grid"><thead>' . $head . '</thead><tbody>'
            . ($items ? $rowsHtml : '<tr><td colspan="' . ($daysInMonth + 2) . '" class="c">Belum ada checking item.</td></tr>')
            . '</tbody></table>' . $signs;
    }
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => count($jigs), 'body' => $body];
}

pdf_render([
    'title'        => 'Sub Assembly (Jig) — ' . $periodLabel,
    'orientation'  => $isDaily ? 'portrait' : 'landscape',
    'meta'         => pdf_doc_meta($section, 'SUB ASSEMBLY CHECK SHEET'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_jig_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data Sub Assembly untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
