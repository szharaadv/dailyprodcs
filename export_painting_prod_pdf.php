<?php
/**
 * Painting Daily Report — print-to-PDF (daily or monthly).
 * One page per submitted daily report (model production buckets + remarks).
 * Mirrors includes/export_builders.php::export_build_painting_prod.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pdf_report.php';
require_once __DIR__ . '/includes/pdf_signoff.php';
require_once __DIR__ . '/includes/painting_prod_remarks.php';
require_login();
$pdo = get_db();

$section_id = (int)($_GET['section_id'] ?? 0);
if ($section_id) {
    $s = $pdo->prepare('SELECT * FROM m_checksheet_section WHERE id = ? AND is_active = 1');
    $s->execute([$section_id]);
    $section = $s->fetch();
}
if (empty($section)) {
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='painting_prod_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
        "SELECT h.id, h.tanggal, h.created_at, h.remarks, u.name AS pekerja, sh.name AS shift_label
         FROM t_painting_prod_header h
         LEFT JOIN m_user u ON u.id = h.checker_id
         LEFT JOIN m_shift sh ON sh.id = h.shift_id
         WHERE h.department_id=? AND h.status='submitted' AND h.tanggal=?
         ORDER BY h.id"
    );
    $hq->execute([$department_id, $date]);
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
    $hq = $pdo->prepare(
        "SELECT h.id, h.tanggal, h.created_at, h.remarks, u.name AS pekerja, sh.name AS shift_label
         FROM t_painting_prod_header h
         LEFT JOIN m_user u ON u.id = h.checker_id
         LEFT JOIN m_shift sh ON sh.id = h.shift_id
         WHERE h.department_id=? AND h.status='submitted' AND MONTH(h.tanggal)=? AND YEAR(h.tanggal)=?
         ORDER BY h.tanggal, h.id"
    );
    $hq->execute([$department_id, $month, $year]);
}
$headers = $hq->fetchAll();

$lq = $pdo->prepare("SELECT line_no, model, cb, fot, fw, part, others, keterangan FROM t_painting_prod_line WHERE header_id=? ORDER BY line_no");
$e = 'pdf_e';

$pages = [];
$total = count($headers);
$pageNo = 0;
foreach ($headers as $h) {
    $pageNo++;
    $lq->execute([$h['id']]);
    $lines = $lq->fetchAll();
    $tcb = $tfot = $tfw = $tpart = $tothers = 0; $rowsHtml = '';
    $remarksHtml = pprod_remarks_html($h, $lines);
    foreach ($lines as $i => $l) {
        $tcb += (int)$l['cb']; $tfot += (int)$l['fot']; $tfw += (int)$l['fw'];
        $tpart += (int)$l['part']; $tothers += (int)$l['others'];
        $rowsHtml .= '<tr>'
            . '<td class="c">' . (int)$l['line_no'] . '</td>'
            . '<td>' . $e($l['model']) . '</td>'
            . '<td class="c">' . $e($l['cb']) . '</td>'
            . '<td class="c">' . $e($l['fot']) . '</td>'
            . '<td class="c">' . $e($l['fw']) . '</td>'
            . '<td class="c">' . $e($l['part']) . '</td>'
            . '<td class="c">' . $e($l['others']) . '</td>'
            . ($i === 0 ? '<td rowspan="' . count($lines) . '" style="vertical-align:top;">' . $remarksHtml . '</td>' : '')
            . '</tr>';
    }
    $body = '<div class="banner">Worker: ' . $e($h['pekerja'] ?? '-') . ' &nbsp;|&nbsp; Shift: ' . $e($h['shift_label'] ?? '-')
        . ' &nbsp;|&nbsp; Tanggal: ' . $e($h['tanggal']) . '</div>'
        . '<table class="data"><thead><tr>'
        . '<th style="width:34px;">No</th><th>Model</th><th style="width:55px;">CB</th><th style="width:55px;">FOT</th>'
        . '<th style="width:55px;">FW</th><th style="width:55px;">PART</th><th style="width:65px;">OTHERS</th><th style="width:180px;">Remarks</th>'
        . '</tr></thead><tbody>'
        . ($lines ? $rowsHtml : '<tr><td colspan="7" class="c">Tidak ada baris.</td><td>' . $remarksHtml . '</td></tr>')
        . '</tbody></table>'
        . '<div class="summary">Total &mdash; CB: ' . $tcb . ' &nbsp; FOT: ' . $tfot . ' &nbsp; FW: ' . $tfw
        . ' &nbsp; PART: ' . $tpart . ' &nbsp; OTHERS: ' . $tothers . '</div>'
        . signoff_footer_html($pdo, 'painting_prod', (int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => $pageNo, 'total' => $total, 'body' => $body];
}

pdf_render([
    'title'        => 'Painting Daily Report — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, 'PAINTING DAILY REPORT'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_painting_prod_checksheets.php',
    'toolbarLabel' => $periodLabel . ' (' . $total . ' hari)',
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data Painting Daily Report untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
