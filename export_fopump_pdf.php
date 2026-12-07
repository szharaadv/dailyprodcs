<?php
/**
 * FO Pump — Daily Production Report — print-to-PDF (daily or monthly).
 * One page per submitted daily report (production / assembly / export qty lines).
 * Mirrors includes/export_builders.php::export_build_fopump.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
        "SELECT h.id, h.tanggal, h.created_at, op.name AS operator
         FROM t_fopump_header h LEFT JOIN m_user op ON op.id=h.operator_id
         WHERE h.department_id=? AND h.status='submitted' AND h.tanggal=? ORDER BY h.id"
    );
    $hq->execute([$department_id, $date]);
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
    $hq = $pdo->prepare(
        "SELECT h.id, h.tanggal, h.created_at, op.name AS operator
         FROM t_fopump_header h LEFT JOIN m_user op ON op.id=h.operator_id
         WHERE h.department_id=? AND h.status='submitted' AND MONTH(h.tanggal)=? AND YEAR(h.tanggal)=? ORDER BY h.tanggal, h.id"
    );
    $hq->execute([$department_id, $month, $year]);
}
$headers = $hq->fetchAll();

$lq = $pdo->prepare("SELECT line_no, production_model, production_qty, assembly_model, assembly_qty, export_model, export_qty
                     FROM t_fopump_line WHERE header_id=? ORDER BY line_no");
$e = 'pdf_e';
$pages = [];
$total = count($headers);
foreach ($headers as $h) {
    $lq->execute([$h['id']]);
    $lines = $lq->fetchAll();
    $tp = $ta = $tx = 0; $rowsHtml = '';
    foreach ($lines as $l) {
        $tp += (int)$l['production_qty']; $ta += (int)$l['assembly_qty']; $tx += (int)$l['export_qty'];
        $rowsHtml .= '<tr><td class="c">' . (int)$l['line_no'] . '</td>'
            . '<td>' . $e($l['production_model']) . '</td><td class="c">' . $e($l['production_qty']) . '</td>'
            . '<td>' . $e($l['assembly_model']) . '</td><td class="c">' . $e($l['assembly_qty']) . '</td>'
            . '<td>' . $e($l['export_model']) . '</td><td class="c">' . $e($l['export_qty']) . '</td></tr>';
    }
    $body = '<div class="banner">Operator: ' . $e($h['operator'] ?? '-') . ' &nbsp;|&nbsp; Tanggal: ' . $e($h['tanggal'])
        . '</div>'
        . '<table class="data"><thead><tr>'
        . '<th style="width:34px;">No</th><th>Production Model</th><th style="width:55px;">Qty</th>'
        . '<th>Assembly Model</th><th style="width:55px;">Qty</th><th>Export Model</th><th style="width:55px;">Qty</th>'
        . '</tr></thead><tbody>'
        . ($lines ? $rowsHtml : '<tr><td colspan="7" class="c">Tidak ada baris.</td></tr>')
        . '</tbody></table>'
        . '<div class="summary">Total &mdash; Production: ' . $tp . ' &nbsp; Assembly: ' . $ta . ' &nbsp; Export: ' . $tx . '</div>'
        . signoff_footer_html($pdo, 'fopump', (int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => $total, 'body' => $body];
}

pdf_render([
    'title'        => 'FO Pump Daily Production Report — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, 'FO PUMP DAILY PRODUCTION REPORT'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_fopump_checksheets.php',
    'toolbarLabel' => $periodLabel . ' (' . $total . ($isDaily ? ' report' : ' hari') . ')',
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
