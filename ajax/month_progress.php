<?php
/**
 * Fill progress of a monthly check sheet, for the status bar above its grid:
 *   GET type=washing|paint_viscosity|3s3t&department_id=&month=&year=
 *   GET type=bakeoven&bakeoven_id=&month=&year=
 * → {unit,total,done,missed[],upcoming[],blocker,supervisor_signed}
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/signoff.php';
header('Content-Type: application/json');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Silakan login lagi.']);
    exit;
}

$pdo   = get_db();
$type  = (string)($_GET['type'] ?? '');
$month = (int)($_GET['month'] ?? 0);
$year  = (int)($_GET['year'] ?? 0);
$dept  = (int)($_GET['department_id'] ?? 0);
$oven  = (int)($_GET['bakeoven_id'] ?? 0);

$tables = [
    'washing'         => 't_washing_header',
    'paint_viscosity' => 't_paint_viscosity_header',
    '3s3t'            => 't_3s3t_header',
    'bakeoven'        => 't_bakeoven_header',
];
if (!isset($tables[$type]) || $month < 1 || $month > 12 || $year < 2000) {
    http_response_code(400);
    echo json_encode(['error' => 'Parameter tidak valid.']);
    exit;
}

if ($type === 'bakeoven') {
    $d = $pdo->prepare('SELECT department_id FROM m_bakeoven WHERE id = ?');
    $d->execute([$oven]);
    $dept = (int)$d->fetchColumn();
    $h = $pdo->prepare('SELECT id, supervisor_id FROM t_bakeoven_header WHERE bakeoven_id = ? AND month = ? AND year = ?');
    $h->execute([$oven, $month, $year]);
} else {
    $h = $pdo->prepare("SELECT id, supervisor_id FROM {$tables[$type]} WHERE department_id = ? AND month = ? AND year = ? ORDER BY id LIMIT 1");
    $h->execute([$dept, $month, $year]);
}
$h = $h->fetch() ?: ['id' => 0, 'supervisor_id' => null];
if (!$dept) {
    echo json_encode(['error' => 'Department tidak ditemukan.']);
    exit;
}

$p = signoff_month_progress($pdo, $type, (int)$h['id'], [
    'department_id' => $dept, 'month' => $month, 'year' => $year, 'ref_id' => $oven,
]);
$p['blocker'] = ($p['missed'] || $p['upcoming']) ? signoff_month_blocker($pdo, $type, (int)$h['id']) : null;
if ($p['blocker'] === null && ($p['missed'] || $p['upcoming'])) {
    $p['blocker'] = 'Belum bisa di-approve Supervisor: bulan ini belum terisi semua.';
}
$p['supervisor_signed'] = !empty($h['supervisor_id']);
echo json_encode($p);
