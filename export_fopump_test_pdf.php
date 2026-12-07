<?php
/**
 * FO Pump — Test Record — print-to-PDF (daily or monthly).
 * One page per submitted test record (per model); rows = RPM / CC-sec / Shim.
 * The header has no date of its own, so daily/monthly filter on created_at.
 * Mirrors includes/export_builders.php::export_build_fopump_test.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_test_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
}
if (!$section) { http_response_code(404); exit('Section tidak ditemukan.'); }
$department_id = (int)$section['department_id'];

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$rawDate = $_GET['date'] ?? '';
$isDaily = ($_GET['mode'] ?? '') === 'daily' || $rawDate !== '';

if ($isDaily) {
    $date = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) && strtotime($rawDate)) ? $rawDate : date('Y-m-d');
    $periodLabel = 'Date : ' . date('d', strtotime($date)) . ' ' . $monthNames[(int)date('n', strtotime($date))] . ' ' . date('Y', strtotime($date));
    $hq = $pdo->prepare(
        "SELECT h.id, h.created_at, h.destination, m.name AS model_name, ck.name AS checker
         FROM t_fopump_test_header h JOIN m_fopump_test_model m ON m.id=h.model_id
         LEFT JOIN m_user ck ON ck.id=h.checker_id
         WHERE h.department_id=? AND h.status='submitted' AND DATE(h.created_at)=? ORDER BY m.id"
    );
    $hq->execute([$department_id, $date]);
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
    $hq = $pdo->prepare(
        "SELECT h.id, h.created_at, h.destination, m.name AS model_name, ck.name AS checker
         FROM t_fopump_test_header h JOIN m_fopump_test_model m ON m.id=h.model_id
         LEFT JOIN m_user ck ON ck.id=h.checker_id
         WHERE h.department_id=? AND h.status='submitted' AND MONTH(h.created_at)=? AND YEAR(h.created_at)=? ORDER BY m.id"
    );
    $hq->execute([$department_id, $month, $year]);
}
$headers = $hq->fetchAll();

$rq = $pdo->prepare("SELECT row_no, rpm, cc_sec, shim FROM t_fopump_test_row WHERE header_id=? ORDER BY sort_order, row_no");
$e = 'pdf_e';
$pages = [];
$total = count($headers);
foreach ($headers as $h) {
    $rq->execute([$h['id']]);
    $rows = $rq->fetchAll();
    $rowsHtml = '';
    foreach ($rows as $r) {
        $rowsHtml .= '<tr><td class="c">' . (int)$r['row_no'] . '</td><td class="c">' . $e($r['rpm'])
            . '</td><td class="c">' . $e($r['cc_sec']) . '</td><td class="c">' . $e($r['shim']) . '</td></tr>';
    }
    $body = '<div class="banner">Checker: ' . $e($h['checker'] ?? '-') . ' &nbsp;|&nbsp; Model: ' . $e($h['model_name'])
        . ' &nbsp;|&nbsp; Destination: ' . $e($h['destination']) . '</div>'
        . '<table class="data"><thead><tr><th style="width:40px;">No</th><th>RPM</th><th>CC/sec</th><th>Shim</th></tr></thead><tbody>'
        . ($rows ? $rowsHtml : '<tr><td colspan="4" class="c">Tidak ada baris.</td></tr>')
        . '</tbody></table>'
        . signoff_footer_html($pdo, 'fopump_test', (int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => $total, 'body' => $body];
}

pdf_render([
    'title'        => 'FO Pump Test Record — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, 'FO PUMP TEST RECORD'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'fopump_test_list.php',
    'toolbarLabel' => $periodLabel . ' (' . $total . ' record)',
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data test untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
