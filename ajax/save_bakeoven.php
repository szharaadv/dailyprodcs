<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/calendar_lib.php';
require_once __DIR__ . '/../includes/edit_requests.php';
require_once __DIR__ . '/../includes/signoff.php';
header('Content-Type: application/json');

$pdo = get_db();
$input = json_decode(file_get_contents('php://input'), true) ?: [];

$bakeoven_id = (int)($input['bakeoven_id'] ?? 0);
$month = (int)($input['month'] ?? 0);
$year = (int)($input['year'] ?? 0);

if (!$bakeoven_id || !$month || !$year || $month < 1 || $month > 12) {
    http_response_code(400);
    echo json_encode(['error' => 'bakeoven_id, month and year are required.']);
    exit;
}

$stmt = $pdo->prepare('SELECT id FROM t_bakeoven_header WHERE bakeoven_id = ? AND month = ? AND year = ?');
$stmt->execute([$bakeoven_id, $month, $year]);
$header_id = $stmt->fetchColumn();

if (!$header_id) {
    $ins = $pdo->prepare('INSERT INTO t_bakeoven_header (bakeoven_id, month, year) VALUES (?, ?, ?)');
    $ins->execute([$bakeoven_id, $month, $year]);
    $header_id = (int)$pdo->lastInsertId();
}
$header_id = (int)$header_id;
$stmt = $pdo->prepare('SELECT department_id FROM m_bakeoven WHERE id = ?');
$stmt->execute([$bakeoven_id]);
$bk_department_id = (int)$stmt->fetchColumn();

// An Admin-approved edit request bypasses the "current period only"/"today
// only" locks for this specific month's record — see includes/edit_requests.php.
$unlocked = has_active_unlock($pdo, 'bakeoven', $header_id);

// Header-level field (Foreman / Supervisor / Keterangan).
if (isset($input['field'])) {
    $allowed = ['foreman_id' => true, 'supervisor_id' => true, 'notes' => true];
    $field = $input['field'];
    if (!isset($allowed[$field])) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid field.']);
        exit;
    }
    if (!$unlocked && !is_current_period($month, $year)) {
        http_response_code(409);
        echo json_encode(['error' => 'This month has passed and can no longer be changed.']);
        exit;
    }
    $value = trim((string)($input['value'] ?? ''));
    if ($field === 'notes') {
        $value = $value !== '' ? $value : null;
    } else {
        $value = $value !== '' ? (int)$value : null;
    }
    // Supervisor may only sign once every working day of the month is filled.
    if ($field === 'supervisor_id' && $value !== null && ($why = signoff_month_blocker($pdo, 'bakeoven', $header_id)) !== null) {
        http_response_code(409);
        echo json_encode(['error' => $why]);
        exit;
    }
    $stmt = $pdo->prepare("UPDATE t_bakeoven_header SET `$field` = ? WHERE id = ?");
    $stmt->execute([$value, $header_id]);
    echo json_encode(['ok' => true, 'header_id' => $header_id]);
    exit;
}

// Daily Paraf (who checked that day).
if (isset($input['paraf_day'])) {
    $day = (int)$input['paraf_day'];
    $user_id = trim((string)($input['user_id'] ?? ''));
    if ($day < 1 || $day > 31) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid day.']);
        exit;
    }
    if (!$unlocked && !is_today_ymd($day, $month, $year)) {
        $stmt = $pdo->prepare('SELECT 1 FROM t_bakeoven_paraf WHERE header_id = ? AND day = ?');
        $stmt->execute([$header_id, $day]);
        $isEmpty = !$stmt->fetchColumn();
        if (!is_catchup_writable($isEmpty, $day, $month, $year)) {
            http_response_code(409);
            echo json_encode(['error' => 'This date has passed or not yet come and cannot be changed.']);
            exit;
        }
    }
    if (!$unlocked) fill_day_guard_json($pdo, $bk_department_id, sprintf('%04d-%02d-%02d', $year, $month, $day));
    if ($user_id === '') {
        $pdo->prepare('DELETE FROM t_bakeoven_paraf WHERE header_id = ? AND day = ?')->execute([$header_id, $day]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO t_bakeoven_paraf (header_id, day, user_id) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)'
        );
        $stmt->execute([$header_id, $day, (int)$user_id]);
    }
    echo json_encode(['ok' => true, 'header_id' => $header_id]);
    exit;
}

// Temperature cell (Time + Day).
$time_id = (int)($input['time_id'] ?? 0);
$day = (int)($input['day'] ?? 0);
$actual_temp = trim((string)($input['actual_temp'] ?? ''));

if (!$time_id || $day < 1 || $day > 31) {
    http_response_code(400);
    echo json_encode(['error' => 'time_id and a valid day are required.']);
    exit;
}
if (!$unlocked && !is_today_ymd($day, $month, $year)) {
    $stmt = $pdo->prepare('SELECT actual_temp FROM t_bakeoven_detail WHERE header_id = ? AND time_id = ? AND day = ?');
    $stmt->execute([$header_id, $time_id, $day]);
    $existingTemp = $stmt->fetchColumn();
    $isEmpty = $existingTemp === false || $existingTemp === null || $existingTemp === '';
    if (!is_catchup_writable($isEmpty, $day, $month, $year)) {
        http_response_code(409);
        echo json_encode(['error' => 'This date has passed or not yet come and cannot be changed.']);
        exit;
    }
}
// Holiday locked; Saturday/Sunday needs the department's reason first.
if (!$unlocked) fill_day_guard_json($pdo, $bk_department_id, sprintf('%04d-%02d-%02d', $year, $month, $day));

if ($actual_temp === '') {
    $pdo->prepare('DELETE FROM t_bakeoven_detail WHERE header_id = ? AND time_id = ? AND day = ?')->execute([$header_id, $time_id, $day]);
} else {
    $stmt = $pdo->prepare(
        'INSERT INTO t_bakeoven_detail (header_id, time_id, day, actual_temp) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE actual_temp = VALUES(actual_temp)'
    );
    $stmt->execute([$header_id, $time_id, $day, $actual_temp]);
}

echo json_encode(['ok' => true, 'header_id' => $header_id]);
