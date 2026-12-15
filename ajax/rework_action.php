<?php
/**
 * Rework / HOLD Tag actions (JSON POST):
 *   {action:'create', department_id, model, part_name, op, qty, tanggal, remarks}
 *   {action:'status', id, to, note}
 *   {action:'approve', id, role:'foreman'|'supervisor'}
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/rework.php';
header('Content-Type: application/json');

function rw_fail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

if (current_user() === null) rw_fail('Please sign in again.', 401);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') rw_fail('Invalid method.', 405);

$pdo = get_db();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$uid = (int)(current_user()['id'] ?? 0) ?: null;
$action = (string)($in['action'] ?? '');

/** Bullet-style text: CRLF → LF, drop empty "- " points. */
function rw_clean_text($s): string
{
    $s = str_replace("\r\n", "\n", (string)$s);
    $s = preg_replace('/^-\s*$/m', '', $s);
    return trim(preg_replace("/\n{2,}/", "\n", $s));
}

function rw_tag_for_write(PDO $pdo, int $id): array
{
    $tag = rework_load($pdo, $id);
    if (!$tag) rw_fail('Tag not found.', 404);
    if (!can_access_department((int)$tag['department_id'])) rw_fail('You do not have access to this department.', 403);
    return $tag;
}

if ($action === 'create') {
    $dept = (int)($in['department_id'] ?? 0);
    if (!$dept || !can_access_department($dept)) rw_fail('You do not have access to this department.', 403);
    $model = trim((string)($in['model'] ?? ''));
    $part = trim((string)($in['part_name'] ?? ''));
    $op = mb_substr(trim((string)($in['op'] ?? '')), 0, 100);
    $qty = (int)($in['qty'] ?? 0);
    $tanggal = (string)($in['tanggal'] ?? '');
    $remarks = rw_clean_text($in['remarks'] ?? '');

    $missing = [];
    if ($model === '') $missing[] = 'Model';
    if ($part === '') $missing[] = 'Part Name';
    if ($op === '') $missing[] = 'OP';
    if ($qty <= 0) $missing[] = 'Qty';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !strtotime($tanggal)) $missing[] = 'Production Date';
    if ($missing) rw_fail('Please fill in: ' . implode(', ', $missing) . '.');
    if ($tanggal > date('Y-m-d')) rw_fail('Production date cannot be in the future.');

    $pdo->beginTransaction();
    try {
        // Lock the month's numbers so two tags made at once don't get the same number.
        $pdo->query("SELECT id FROM t_rework_tag WHERE tag_no LIKE 'RW-" . date('ym', strtotime($tanggal)) . "-%' FOR UPDATE")->fetchAll();
        $tagNo = rework_next_tag_no($pdo, $tanggal);
        $pdo->prepare(
            'INSERT INTO t_rework_tag (department_id, tag_no, model, part_name, op, qty, tanggal, status, remarks, operator_id)
             VALUES (?,?,?,?,?,?,?,\'hold\',?,?)'
        )->execute([$dept, $tagNo, $model, $part, $op, $qty, $tanggal, $remarks !== '' ? $remarks : null, $uid]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO t_rework_tag_log (tag_id, from_status, to_status, note, user_id) VALUES (?,?,?,?,?)')
            ->execute([$id, null, 'hold', 'Tag created', $uid]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        rw_fail('Failed to save: ' . $e->getMessage(), 500);
    }
    echo json_encode(['ok' => true, 'id' => $id, 'tag_no' => $tagNo]);
    exit;
}

if ($action === 'status') {
    $tag = rw_tag_for_write($pdo, (int)($in['id'] ?? 0));
    $to = (string)($in['to'] ?? '');
    $note = rw_clean_text($in['note'] ?? '');
    $allowed = rework_transitions($tag['status']);
    if (!isset($allowed[$to])) {
        $all = ['hold' => ['rework', 'scrap'], 'rework' => ['ok', 'hold', 'scrap']];
        rw_fail(in_array($to, $all[$tag['status']] ?? [], true)
            ? 'Only a Foreman / Supervisor can make this decision.'
            : 'Status ' . strtoupper($tag['status']) . ' cannot be changed to ' . strtoupper($to) . '.', 403);
    }
    if ($note === '') rw_fail('Please fill in: ' . $allowed[$to]['note'] . '.');

    $pdo->beginTransaction();
    $st = $pdo->prepare('UPDATE t_rework_tag SET status = ?, closed_at = ? WHERE id = ? AND status = ?');
    $st->execute([$to, in_array($to, ['ok', 'scrap'], true) ? date('Y-m-d H:i:s') : null, $tag['id'], $tag['status']]);
    if ($st->rowCount() === 0) {
        $pdo->rollBack();
        rw_fail('Someone else just changed this tag. Reload the page.', 409);
    }
    $pdo->prepare('INSERT INTO t_rework_tag_log (tag_id, from_status, to_status, note, user_id) VALUES (?,?,?,?,?)')
        ->execute([$tag['id'], $tag['status'], $to, $note, $uid]);
    $pdo->commit();
    echo json_encode(['ok' => true, 'status' => $to]);
    exit;
}

if ($action === 'approve') {
    $tag = rw_tag_for_write($pdo, (int)($in['id'] ?? 0));
    $role = (string)($in['role'] ?? '');
    if ($role !== rework_can_approve($tag)) {
        if ($role === 'supervisor' && empty($tag['foreman_at'])) rw_fail('The Foreman must approve first.', 409);
        rw_fail('You cannot approve as ' . ucfirst($role) . ' on this tag.', 403);
    }
    $col = $role === 'foreman' ? 'foreman' : 'supervisor';
    $st = $pdo->prepare("UPDATE t_rework_tag SET {$col}_id = ?, {$col}_at = NOW() WHERE id = ? AND {$col}_at IS NULL");
    $st->execute([$uid, $tag['id']]);
    if ($st->rowCount() === 0) rw_fail('This tag is already approved.', 409);
    echo json_encode(['ok' => true]);
    exit;
}

rw_fail('Unknown action.');
