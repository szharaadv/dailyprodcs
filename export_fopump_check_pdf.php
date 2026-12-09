<?php
/**
 * FO Pump — Check Sheet — print-to-PDF (daily or monthly).
 * One page per submitted record (per model); columns = one per sample.
 * Mirrors includes/export_builders.php::export_build_fopump_check.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/export_builders.php'; // _x_isng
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_check_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
        "SELECT h.id, h.tanggal, h.created_at, h.prod_date_code, m.name AS model_name, ck.name AS checker
         FROM t_fopump_check_header h JOIN m_fopump_check_model m ON m.id=h.model_id
         LEFT JOIN m_user ck ON ck.id=h.checker_id
         WHERE h.department_id=? AND h.status='submitted' AND h.tanggal=? ORDER BY m.sort_order, m.id"
    );
    $hq->execute([$department_id, $date]);
} else {
    $month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
    $year  = (int)($_GET['year'] ?? date('Y'));
    $periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;
    $hq = $pdo->prepare(
        "SELECT h.id, h.tanggal, h.created_at, h.prod_date_code, m.name AS model_name, ck.name AS checker
         FROM t_fopump_check_header h JOIN m_fopump_check_model m ON m.id=h.model_id
         LEFT JOIN m_user ck ON ck.id=h.checker_id
         WHERE h.department_id=? AND h.status='submitted' AND MONTH(h.tanggal)=? AND YEAR(h.tanggal)=? ORDER BY h.tanggal, m.sort_order, m.id"
    );
    $hq->execute([$department_id, $month, $year]);
}
$headers = $hq->fetchAll();
$items = $pdo->query("SELECT id, checking_item, standard FROM m_fopump_check_item WHERE model_id IS NULL AND is_active=1 ORDER BY sort_order, id")->fetchAll();

$e = 'pdf_e';
// Collect each record's samples/values first so we can pick one orientation.
$built = [];
$maxSamples = 0;
foreach ($headers as $h) {
    $sq = $pdo->prepare("SELECT id, sample_no FROM t_fopump_check_sample WHERE header_id=? ORDER BY sort_order, id");
    $sq->execute([$h['id']]);
    $samples = $sq->fetchAll();
    $maxSamples = max($maxSamples, count($samples));
    $vq = $pdo->prepare("SELECT checklist_item_id, sample_id, actual_result FROM t_fopump_check_detail WHERE header_id=?");
    $vq->execute([$h['id']]);
    $vals = [];
    foreach ($vq->fetchAll() as $d) $vals[$d['checklist_item_id'] . '-' . $d['sample_id']] = $d['actual_result'];
    $built[] = ['h' => $h, 'samples' => $samples, 'vals' => $vals];
}
$orientation = $maxSamples > 6 ? 'landscape' : 'portrait';
$cellCls = fn($v) => (_x_isng($v) || $v === 'FALSE') ? 'ng' : ($v !== '' ? 'ok' : 'c');

$pages = [];
$total = count($built);
foreach ($built as $b) {
    $h = $b['h']; $samples = $b['samples']; $vals = $b['vals'];
    $thead = '<tr><th style="width:30px;">No</th><th>Checking Item</th><th style="width:110px;">Standard</th>';
    foreach ($samples as $sm) $thead .= '<th>No.' . $e($sm['sample_no']) . '</th>';
    $thead .= '</tr>';
    $n = 0; $rowsHtml = '';
    foreach ($items as $it) {
        $n++;
        $rowsHtml .= '<tr><td class="c">' . $n . '</td><td>' . $e($it['checking_item']) . '</td><td class="c">' . $e($it['standard'] ?: '-') . '</td>';
        foreach ($samples as $sm) {
            $v = $vals[$it['id'] . '-' . $sm['id']] ?? '';
            $rowsHtml .= '<td class="' . $cellCls($v) . '">' . $e($v !== '' ? $v : '-') . '</td>';
        }
        $rowsHtml .= '</tr>';
    }
    $colspan = 3 + count($samples);
    $body = '<div class="banner">FO Pump Check &nbsp;|&nbsp; Model: ' . $e($h['model_name'])
        . ' &nbsp;|&nbsp; Checker: ' . $e($h['checker'] ?? '-') . ' &nbsp;|&nbsp; Tanggal: ' . $e($h['tanggal'])
        . ($h['prod_date_code'] ? ' &nbsp;|&nbsp; Prod Code: ' . $e($h['prod_date_code']) : '') . '</div>'
        . '<table class="data"><thead>' . $thead . '</thead><tbody>'
        . ($items ? $rowsHtml : '<tr><td colspan="' . $colspan . '" class="c">Tidak ada item.</td></tr>')
        . '</tbody></table>'
        . signoff_footer_html($pdo, 'fopump_check', (int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => $total, 'body' => $body];
}

pdf_render([
    'title'        => 'FO Pump Check Sheet — ' . $periodLabel,
    'orientation'  => $orientation,
    'meta'         => pdf_doc_meta($section, 'FO PUMP CHECK SHEET'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_fopump_check_checksheets.php?' . http_build_query($isDaily
                        ? ['month' => (int)date('n', strtotime($date)), 'year' => (int)date('Y', strtotime($date))]
                        : ['month' => $month, 'year' => $year]),
    'toolbarLabel' => $periodLabel . ' (' . $total . ' record)',
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data check untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
