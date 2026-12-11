<?php
/**
 * Bake Oven Temperature — print-to-PDF.
 *   monthly : one page per oven, grid = check-times (down) x days (across).
 *   daily   : one page per oven, that date's temps per check-time.
 * Data mirrors includes/export_builders.php::export_build_bakeoven.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='bakeoven_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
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
$ovens = $pdo->prepare("SELECT id, name FROM m_bakeoven WHERE department_id=? AND is_active=1 ORDER BY sort_order, id");
$ovens->execute([$department_id]);
$ovens = $ovens->fetchAll();

$timesStmt = $pdo->prepare("SELECT id, time_label FROM m_bakeoven_time WHERE bakeoven_id=? AND is_active=1 ORDER BY sort_order, id");
$hdrStmt   = $pdo->prepare("SELECT h.id, af.name AS asst, fo.name AS foreman, sv.name AS supervisor
                            FROM t_bakeoven_header h
                            LEFT JOIN m_user af ON af.id=h.asst_foreman_id
                            LEFT JOIN m_user fo ON fo.id=h.foreman_id
                            LEFT JOIN m_user sv ON sv.id=h.supervisor_id
                            WHERE h.bakeoven_id=? AND h.month=? AND h.year=? LIMIT 1");
$detStmt   = $pdo->prepare("SELECT time_id, day, actual_temp FROM t_bakeoven_detail WHERE header_id=?");

$pages = [];
foreach ($ovens as $ov) {
    $timesStmt->execute([$ov['id']]);
    $times = $timesStmt->fetchAll();
    $hdrStmt->execute([$ov['id'], $month, $year]);
    $hdr = $hdrStmt->fetch();
    $vals = [];
    if ($hdr) {
        $detStmt->execute([$hdr['id']]);
        foreach ($detStmt->fetchAll() as $d) $vals[$d['time_id'] . '-' . (int)$d['day']] = $d['actual_temp'];
    }

    $signs = $hdr ? signoff_footer_recorded_html($pdo, 't_bakeoven_header', [
        ['col' => 'foreman_id',    'title' => 'Diperiksa oleh', 'role' => 'Foreman'],
        ['col' => 'supervisor_id', 'title' => 'Disetujui oleh', 'role' => 'Supervisor'],
    ], (int)$hdr['id'], 'bakeoven') : '';

    if ($isDaily) {
        $rowsHtml = ''; $n = 0;
        foreach ($times as $t) {
            $n++;
            $v = $vals[$t['id'] . '-' . $day] ?? '';
            $rowsHtml .= '<tr><td class="c">' . $n . '</td><td>' . $e($t['time_label']) . '</td>'
                . '<td class="c">' . $e($v !== '' ? $v : '-') . '</td></tr>';
        }
        $body = '<div class="banner">Bake Oven: ' . $e($ov['name']) . ' &nbsp;|&nbsp; Tanggal: ' . $e($date) . '</div>'
            . '<table class="data"><thead><tr><th style="width:40px;">No</th><th>Waktu Cek</th><th style="width:140px;">Actual Temp (&deg;C)</th></tr></thead><tbody>'
            . ($times ? $rowsHtml : '<tr><td colspan="3" class="c">Belum ada waktu cek.</td></tr>')
            . '</tbody></table>' . $signs;
    } else {
        // Monthly grid: times down, days across.
        $head = '<tr><th style="width:26px;">No</th><th style="width:70px;">Waktu Cek</th>';
        for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) $head .= '<th>' . $dcol . '</th>';
        $head .= '</tr>';
        $rowsHtml = ''; $n = 0;
        foreach ($times as $t) {
            $n++;
            $rowsHtml .= '<tr><td class="c">' . $n . '</td><td class="lbl">' . $e($t['time_label']) . '</td>';
            for ($dcol = 1; $dcol <= $daysInMonth; $dcol++) {
                $v = $vals[$t['id'] . '-' . $dcol] ?? '';
                $rowsHtml .= '<td class="c">' . $e($v) . '</td>';
            }
            $rowsHtml .= '</tr>';
        }
        $body = '<div class="banner">Bake Oven: ' . $e($ov['name']) . '</div>'
            . '<table class="grid"><thead>' . $head . '</thead><tbody>'
            . ($times ? $rowsHtml : '<tr><td colspan="' . ($daysInMonth + 2) . '" class="c">Belum ada waktu cek.</td></tr>')
            . '</tbody></table>' . $signs;
    }
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => count($ovens), 'body' => $body];
}

pdf_render([
    'title'        => 'Bake Oven Temperature — ' . $periodLabel,
    'orientation'  => $isDaily ? 'portrait' : 'landscape',
    'meta'         => pdf_doc_meta($section, strtoupper(trim($section['name'])) . ' CHECK SHEET'),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_bakeoven_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data Bake Oven untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
