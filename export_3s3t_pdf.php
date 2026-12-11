<?php
/**
 * Checksheet 3S-3T — print-to-PDF (monthly only; it is a weekly audit, so there
 * is no daily view). One page per department (no per-line split), grid = items (down) x weeks 1-5 (across).
 * Data mirrors includes/export_builders.php::export_build_3s3t.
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
    $section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='3s3t_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
}
if (!$section) { http_response_code(404); exit('Section tidak ditemukan.'); }
$department_id = (int)$section['department_id'];

$monthNames = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$month = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
$year  = (int)($_GET['year'] ?? date('Y'));
$periodLabel = 'Month : ' . $monthNames[$month] . ' ' . $year;

$e = 'pdf_e';
$hq = $pdo->prepare("SELECT h.id, h.line, op.name AS operator
                     FROM t_3s3t_header h LEFT JOIN m_user op ON op.id=h.operator_id
                     WHERE h.department_id=? AND h.month=? AND h.year=? ORDER BY h.id");
$hq->execute([$department_id, $month, $year]);
$headers = $hq->fetchAll();

$dq = $pdo->prepare(
    "SELECT i.category, i.item_pemeriksaan, i.standar_kriteria, d.week1, d.week2, d.week3, d.week4, d.week5, d.remarks
     FROM t_3s3t_detail d JOIN m_3s3t_item i ON i.id=d.item_id WHERE d.header_id=? ORDER BY i.sort_order, i.id"
);

// Sign-off footer from what is picked on the sheet itself: the OP (operator)
// dropdown is who checked it, the per-row PIC (Supervisor) is who approves it.
// A stamped approval (supervisor_id/_at) still wins when present.
$sq = $pdo->prepare(
    "SELECT h.created_at, h.checker_at, op.name AS op_name, op.title AS op_title,
            sv.name AS sv_name, h.supervisor_at,
            (SELECT u.name FROM t_3s3t_detail d JOIN m_user u ON u.id = d.pic_id
             WHERE d.header_id = h.id AND u.title = 'Supervisor'
             GROUP BY u.id ORDER BY COUNT(*) DESC LIMIT 1) AS pic_name
     FROM t_3s3t_header h
     LEFT JOIN m_user op ON op.id = h.operator_id
     LEFT JOIN m_user sv ON sv.id = h.supervisor_id
     WHERE h.id = ?"
);
$signsOf = function (int $hid) use ($sq, $pdo): string {
    $sq->execute([$hid]);
    $s = $sq->fetch() ?: [];
    $approver = !empty($s['supervisor_at']) ? ($s['sv_name'] ?? null) : ($s['pic_name'] ?? null);
    // Not every week of the month is filled yet → no Supervisor approval.
    if (signoff_month_blocker($pdo, '3s3t', $hid) !== null) $approver = null;
    return _signoff_cells_html([
        ['title' => 'Diperiksa oleh', 'role' => $s['op_title'] ?: 'Operator', 'name' => $s['op_name'] ?? null,
         'at' => !empty($s['op_name']) ? ($s['checker_at'] ?: $s['created_at']) : null],
        ['title' => 'Disetujui oleh', 'role' => 'Supervisor', 'name' => $approver,
         'at' => $approver ? ($s['supervisor_at'] ?: $s['created_at']) : null],
    ]);
};

$pages = [];
$total = count($headers);
foreach ($headers as $h) {
    $dq->execute([$h['id']]);
    $rows = $dq->fetchAll();
    $rowsHtml = ''; $n = 0;
    foreach ($rows as $r) {
        $n++;
        $rowsHtml .= '<tr><td class="c">' . $n . '</td><td>' . $e($r['category']) . '</td><td>' . $e($r['item_pemeriksaan']) . '</td>'
            . '<td>' . $e($r['standar_kriteria'] ?: '-') . '</td>';
        foreach (['week1', 'week2', 'week3', 'week4', 'week5'] as $w) {
            $v = $r[$w];
            $cls = _x_isng($v) ? 'ng' : (($v ?? '') !== '' ? 'ok' : 'c');
            $rowsHtml .= '<td class="' . $cls . '">' . $e(($v ?? '') !== '' ? $v : '-') . '</td>';
        }
        $rowsHtml .= '<td>' . $e($r['remarks']) . '</td></tr>';
    }
    $body = '<div class="banner">Checksheet 3S-3T &nbsp;|&nbsp; Department: ' . $e($h['line']) . ' &nbsp;|&nbsp; Operator: ' . $e($h['operator'] ?? '-') . '</div>'
        . '<table class="data"><thead><tr>'
        . '<th style="width:28px;">No</th><th style="width:90px;">Category</th><th>Item Pemeriksaan</th><th style="width:120px;">Standar/Kriteria</th>'
        . '<th style="width:34px;">M1</th><th style="width:34px;">M2</th><th style="width:34px;">M3</th><th style="width:34px;">M4</th><th style="width:34px;">M5</th>'
        . '<th style="width:110px;">Remarks</th>'
        . '</tr></thead><tbody>'
        . ($rows ? $rowsHtml : '<tr><td colspan="10" class="c">Belum ada isian.</td></tr>')
        . '</tbody></table>'
        . $signsOf((int)$h['id']);
    $pages[] = ['period' => $periodLabel, 'pageNo' => count($pages) + 1, 'total' => $total, 'body' => $body];
}

pdf_render([
    'title'        => 'Checksheet 3S-3T — ' . $periodLabel,
    'orientation'  => 'portrait',
    'meta'         => pdf_doc_meta($section, strtoupper(trim($section['name']))),
    'logo'         => pdf_logo_data_uri(),
    'backHref'     => 'view_checksheets.php',
    'toolbarLabel' => $periodLabel,
    'autoprint'    => ($_GET['print'] ?? '') === '1',
    'emptyText'    => 'Tidak ada data 3S-3T untuk ' . $periodLabel . '.',
    'pages'        => $pages,
]);
