<?php
/**
 * Bulk sign-off: stamp the current user's signature on many records at once.
 * Body: { type: string, header_ids: int[] }. The signer's role decides which
 * line is stamped (foreman / supervisor); Admin stamps both pending lines.
 * Each stamp still goes through signoff_stamp() so all scope/gate rules apply.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/signoff.php';
require_login();
header('Content-Type: application/json');

$pdo = get_db();
$input = json_decode(file_get_contents('php://input'), true) ?: [];

$type = (string)($input['type'] ?? '');
$ids  = array_values(array_filter(array_unique(array_map('intval', (array)($input['header_ids'] ?? []))), fn($i) => $i > 0));

$role = user_signoff_role(); // checker | foreman | supervisor | admin | null
if (!in_array($role, ['foreman', 'supervisor', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Peran Anda tidak bisa menandatangani.']);
    exit;
}
if ($type === '' || !$ids) {
    http_response_code(400);
    echo json_encode(['error' => 'Data tidak lengkap.']);
    exit;
}

// Admin clears both pending lines per row; a foreman/supervisor only their own.
// Foreman first so a daily row ends up signed in the right order.
$roles = $role === 'admin' ? ['foreman', 'supervisor'] : [$role];

$signed = 0; $skipped = 0;
foreach ($ids as $hid) {
    foreach ($roles as $r) {
        $res = signoff_stamp($pdo, $type, $hid, $r);
        if (!empty($res['ok'])) $signed++; else $skipped++;
    }
}
echo json_encode(['success' => true, 'signed' => $signed, 'skipped' => $skipped]);
