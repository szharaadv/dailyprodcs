<?php
/**
 * FO Pump — Daily Reject — print-to-PDF (monthly only; stored as a monthly tally).
 * Mirrors includes/export_builders.php::export_build_fopump_reject.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_reject_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
}
if (!$section) { http_response_code(404); exit('Section tidak ditemukan.'); }
$department_id = (int)$section['department_id'];

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
$year  = (int)($_GET['year'] ?? date('Y'));
$periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;

$e = 'pdf_e';
$hq = $pdo->prepare("SELECT id, target FROM t_fopump_reject_header WHERE department_id=? AND month=? AND year=? LIMIT 1");
$hq->execute([$department_id, $month, $year]);
$h = $hq->fetch();

$pages = [];
if ($h) {
    $lq = $pdo->prepare("SELECT line_no, model, quantity, remarks FROM t_fopump_reject_line WHERE header_id=? ORDER BY line_no");
    $lq->execute([$h['id']]);
    $lines = $lq->fetchAll();
    $tot = 0; $rowsHtml = '';
    foreach ($lines as $l) {
        $tot += (int)$l['quantity'];
        $rowsHtml .= '<tr><td class="c">' . (int)$l['line_no'] . '</td><td>' . $e($l['model'])
            . '</td><td class="c">' . $e($l['quantity']) . '</td><td>' . $e($l['remarks']) . '</td></tr>';
    }
    $body = '<div class="banner">Daily Reject &mdash; ' . $e($periodLabel) . ($h['target'] !== null ? ' &nbsp;|&nbsp; Target: ' . $e($h['target']) : '') . '</div>'
        . '<table class="data"><thead><tr><th style="width:40px;">No</th><th>Model</th><th style="width:90px;">Quantity</th><th>Remarks</th></tr></thead><tbody>'
        . ($lines ? $rowsHtml : '<tr><td colspan="4" class="c">Tidak ada data reject.</td></tr>')
        . '</tbody></table>'
        . '<div class="summary">Total Reject: ' . $tot . '</div>'
        . signoff_footer_html($pdo, 'fopump_reject', (int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => 1, 'total' => 1, 'body' => $body];
}

pdf_render([
    'title'        => 'FO Pump Daily Reject — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, 'FO PUMP DAILY REJECT'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_fopump_reject_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data reject untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
