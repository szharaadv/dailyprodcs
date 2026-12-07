<?php
/**
 * Washing Machine Liquid Monitoring — print-to-PDF.
 *   monthly : one row per day of the month (readings).
 *   daily   : that single day's readings.
 * Mirrors includes/export_builders.php::export_build_washing.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='washing_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
    $onlyDay = (int)date('j', strtotime($date));
    $periodLabel = 'Date : ' . date('d', strtotime($date)) . ' ' . $monthNames[$month] . ' ' . $year;
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $onlyDay = null;
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
}

$e = 'pdf_e';
$hq = $pdo->prepare("SELECT id FROM t_washing_header WHERE department_id=? AND month=? AND year=? LIMIT 1");
$hq->execute([$department_id, $month, $year]);
$hid = $hq->fetchColumn();

$rows = [];
if ($hid) {
    $dq = $pdo->prepare(
        "SELECT d.day, d.ganti_air, d.temperatur_air, d.penambahan_gildaon, d.total_acid,
                ck.name AS checker, co.name AS control
         FROM t_washing_detail d
         LEFT JOIN m_user ck ON ck.id=d.checker_id
         LEFT JOIN m_user co ON co.id=d.control_id
         WHERE d.header_id=?" . ($onlyDay ? " AND d.day=?" : "") . " ORDER BY d.day"
    );
    $dq->execute($onlyDay ? [$hid, $onlyDay] : [$hid]);
    $rows = $dq->fetchAll();
}

$rowsHtml = '';
foreach ($rows as $r) {
    $rowsHtml .= '<tr><td class="c">' . (int)$r['day'] . '</td>'
        . '<td class="c">' . $e($r['ganti_air']) . '</td>'
        . '<td class="c">' . $e($r['temperatur_air']) . '</td>'
        . '<td class="c">' . $e($r['penambahan_gildaon']) . '</td>'
        . '<td class="c">' . $e($r['total_acid']) . '</td>'
        . '<td>' . $e($r['checker'] ?? '-') . '</td>'
        . '<td>' . $e($r['control'] ?? '-') . '</td></tr>';
}
$body = '<div class="banner">Washing Machine &mdash; ' . $e($periodLabel) . '</div>'
    . '<table class="data"><thead><tr>'
    . '<th style="width:40px;">Tgl</th><th>Ganti Air (Kuras)</th><th>Temperatur Air (&deg;C)</th>'
    . '<th>Penambahan Gildaon YM08</th><th>Total Acid</th><th style="width:120px;">Checker (Foreman)</th><th style="width:120px;">Control (Supervisor)</th>'
    . '</tr></thead><tbody>'
    . ($rows ? $rowsHtml : '<tr><td colspan="7" class="c">Belum ada isian untuk ' . $e($periodLabel) . '.</td></tr>')
    . '</tbody></table>'
    . signoff_footer_html($pdo, 'washing', (int)$hid);

pdf_render([
    'title'        => 'Washing Machine — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, 'WASHING MACHINE LIQUID MONITORING'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_washing_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data Washing untuk ' . $periodLabel . '.',
    'pages'        => [['period' => $periodLabel, 'pageNo' => 1, 'total' => 1, 'body' => $body]],
]);
