<?php
/**
 * Mark / unmark a missed date as "tidak ada pengerjaan" (t_missing_exempt).
 * Super Admin only.
 *
 * POST JSON: { action: 'add'|'remove', scope, department_id, ref_id, tanggal, reason? }
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/missing_exempt.php';
header('Content-Type: application/json');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Sesi berakhir, silakan login lagi.']);
    exit;
}
if (!is_superadmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Hanya Super Admin yang bisa menandai tanggal tidak ada pengerjaan.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action  = (string)($in['action'] ?? '');
$scope   = (string)($in['scope'] ?? '');
$deptId  = (int)($in['department_id'] ?? 0);
$refId   = max(0, (int)($in['ref_id'] ?? 0));
$tanggal = (string)($in['tanggal'] ?? '');
$reason  = trim((string)($in['reason'] ?? ''));

$d = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!in_array($action, ['add', 'remove'], true)
    || !in_array($scope, missing_exempt_scopes(), true)
    || $deptId <= 0 || !$d || $d->format('Y-m-d') !== $tanggal) {
    http_response_code(400);
    echo json_encode(['error' => 'Data tidak lengkap.']);
    exit;
}
// Only a day that has already passed can be "missed".
if ($tanggal >= date('Y-m-d')) {
    http_response_code(400);
    echo json_encode(['error' => 'Hanya tanggal yang sudah lewat yang bisa ditandai.']);
    exit;
}

$pdo = get_db();

if ($action === 'remove') {
    $stmt = $pdo->prepare('DELETE FROM t_missing_exempt WHERE scope = ? AND department_id = ? AND ref_id = ? AND tanggal = ?');
    $stmt->execute([$scope, $deptId, $refId, $tanggal]);
    echo json_encode(['ok' => true]);
    exit;
}

if ($reason === '') $reason = 'Tidak ada pengerjaan';
$reason = mb_substr($reason, 0, 255);
$uid = (int)(current_user()['id'] ?? 0) ?: null;

$stmt = $pdo->prepare(
    'INSERT INTO t_missing_exempt (scope, department_id, ref_id, tanggal, reason, created_by)
     VALUES (?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE reason = VALUES(reason), created_by = VALUES(created_by), created_at = NOW()'
);
$stmt->execute([$scope, $deptId, $refId, $tanggal, $reason, $uid]);
echo json_encode(['ok' => true]);
