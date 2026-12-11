<?php
/**
 * Paint Viscosity Check — print-to-PDF.
 *   monthly : grid = process/product items (down) x days (across).
 *   daily   : that date's actual viscosity per item, with its standard.
 * Data mirrors includes/export_builders.php::export_build_paint_viscosity.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pdf_report.php';
require_once __DIR__ . '/includes/pdf_signoff.php';
require_login();
$pdo = get_db();

$section_id = (int)($_GET['section_id'] ?? 0);
if ($section_id) {
    $s = $pdo->prepare('SELECT * FROM m_checksheet_section WHERE id = ? AND is_active = 1');
    $s->execute([$section_id]);
    $section = $s->fetch();
}
if (empty($section)) {
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='paint_viscosity_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
$items = $pdo->prepare("SELECT id, process_name, product_name, standard_min, standard_max, standard_unit
                        FROM m_paint_viscosity_item WHERE department_id=? AND is_active=1 ORDER BY sort_order, id");
$items->execute([$department_id]);
$items = $items->fetchAll();

$hdrStmt = $pdo->prepare("SELECT h.id, ck.name AS checker, fo.name AS foreman, sv.name AS supervisor
                          FROM t_paint_viscosity_header h
                          LEFT JOIN m_user ck ON ck.id=h.checker_id
                          LEFT JOIN m_user fo ON fo.id=h.foreman_id
                          LEFT JOIN m_user sv ON sv.id=h.supervisor_id
                          WHERE h.department_id=? AND h.month=? AND h.year=? LIMIT 1");
$hdrStmt->execute([$department_id, $month, $year]);
$hdr = $hdrStmt->fetch();
$vals = [];
if ($hdr) {
    $dq = $pdo->prepare("SELECT item_id, day, actual_result FROM t_paint_viscosity_detail WHERE header_id=?");
    $dq->execute([$hdr['id']]);
    foreach ($dq->fetchAll() as $d) $vals[$d['item_id'] . '-' . (int)$d['day']] = $d['actual_result'];
}
$stdOf = function ($it) {
    $std = trim(($it['standard_min'] ?? '') . ' ~ ' . ($it['standard_max'] ?? ''), ' ~');
    if ($std !== '' && trim((string)$it['standard_unit']) !== '') $std .= ' ' . $it['standard_unit'];
    return $std !== '' ? $std : '-';
};
$labelOf = fn($it) => trim(($it['process_name'] ?? '') . ' / ' . $it['product_name'], ' /');

// Foreman & Supervisor are picked on the sheet itself (dropdowns under the grid),
// so the footer shows those recorded signers — same as Bake Oven.
$signs = signoff_footer_recorded_html($pdo, 't_paint_viscosity_header', [
    ['col' => 'foreman_id',    'title' => 'Diperiksa oleh', 'role' => 'Foreman'],
    ['col' => 'supervisor_id', 'title' => 'Disetujui oleh', 'role' => 'Supervisor'],
], (int)($hdr['id'] ?? 0), 'paint_viscosity');

if ($isDaily) {
    $rowsHtml = ''; $n = 0;
    foreach ($items as $it) {
        $n++;
        $v = $vals[$it['id'] . '-' . $day] ?? '';
        $rowsHtml .= '<tr><td class="c">' . $n . '</td><td>' . $e($labelOf($it)) . '</td>'
            . '<td class="c">' . $e($stdOf($it)) . '</td><td class="c">' . $e($v !== '' ? $v : '-') . '</td></tr>';
    }
    $body = '<div class="banner">Paint Viscosity &nbsp;|&nbsp; Tanggal: ' . $e($date) . ' &nbsp;|&nbsp; Checker: ' . $e($hdr['checker'] ?? '-') . '</div>'
        . '<table class="data"><thead><tr><th style="width:40px;">No</th><th>Process / Product</th><th style="width:140px;">Standard</th><th style="width:120px;">Actual</th></tr></thead><tbody>'
        . ($items ? $rowsHtml : '<tr><td colspan="4" class="c">Belum ada item.</td></tr>')
        . '</tbody></table>' . $signs;
    $orientation = 'portrait';
} else {
    $head = '<tr><th style="width:26px;">No</th><th style="width:150px;">Process / Product</th><th style="width:80px;">Standard</th>';
    for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) $head .= '<th>' . $dcol . '</th>';
    $head .= '</tr>';
    $rowsHtml = ''; $n = 0;
    foreach ($items as $it) {
        $n++;
        $rowsHtml .= '<tr><td class="c">' . $n . '</td><td class="lbl">' . $e($labelOf($it)) . '</td><td class="c">' . $e($stdOf($it)) . '</td>';
        for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) {
            $v = $vals[$it['id'] . '-' . $dcol] ?? '';
            $rowsHtml .= '<td class="c">' . $e($v) . '</td>';
        }
        $rowsHtml .= '</tr>';
    }
    $body = '<div class="banner">Paint Viscosity Check</div>'
        . '<table class="grid"><thead>' . $head . '</thead><tbody>'
        . ($items ? $rowsHtml : '<tr><td colspan="' . ($daysInMonth + 3) . '" class="c">Belum ada item.</td></tr>')
        . '</tbody></table>' . $signs;
    $orientation = 'landscape';
}

pdf_render([
    'title'        => 'Paint Viscosity Check — ' . $periodLabel,
    'orientation'  => $orientation,
    'meta'         => pdf_doc_meta($section, 'PAINT VISCOSITY CHECK SHEET'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data Paint Viscosity untuk ' . $periodLabel . '.',
    'pages'        => [['period' => $periodLabel, 'pageNo' => 1, 'total' => 1, 'body' => $body]],
]);
