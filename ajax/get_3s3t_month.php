<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/edit_requests.php';
header('Content-Type: application/json');

$pdo = get_db();
$department_id = (int)($_GET['department_id'] ?? 0);
$month = (int)($_GET['month'] ?? 0);
$year = (int)($_GET['year'] ?? 0);

if (!$department_id || !$month || !$year) {
    echo json_encode(['items' => [], 'header' => null, 'details' => new stdClass()]);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT id, category, item_pemeriksaan, standar_kriteria
     FROM m_3s3t_item WHERE department_id = ? AND is_active = 1 ORDER BY sort_order, id'
);
$stmt->execute([$department_id]);
$items = $stmt->fetchAll();

// One 3S-3T sheet per department per month (no per-line split).
$stmt = $pdo->prepare('SELECT * FROM t_3s3t_header WHERE department_id = ? AND month = ? AND year = ? ORDER BY id LIMIT 1');
$stmt->execute([$department_id, $month, $year]);
$header = $stmt->fetch() ?: null;

$details = new stdClass();
if ($header) {
    $stmt = $pdo->prepare('SELECT * FROM t_3s3t_detail WHERE header_id = ?');
    $stmt->execute([$header['id']]);
    foreach ($stmt->fetchAll() as $d) {
        $details->{$d['item_id']} = $d;
    }
}

$unlocked = $header && has_active_unlock($pdo, '3s3t', $header['id']);

echo json_encode(['items' => $items, 'header' => $header, 'details' => $details, 'unlocked' => $unlocked]);
