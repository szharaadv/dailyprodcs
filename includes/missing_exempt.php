<?php
/**
 * "Tidak ada pengerjaan" exemptions for missed dates (table t_missing_exempt).
 *
 * A Super Admin can mark one missed working day of one checksheet (and one
 * condition / oven inside it) as "no work that day", so it stops showing in
 * the Missing-checks banner / as a missed grid cell. Unlike the YADIN Calendar
 * (m_holiday), it only affects that one checksheet + condition, not every line.
 *
 *   scope  : painting | assy | fopump | painting_prod  (Missing-checks banners)
 *            bakeoven | paint_viscosity | washing | jig (monthly day grids)
 *   ref_id : condition_id (painting) / bakeoven_id / jig_id; 0 = whole sheet
 *
 * Set/cleared via ajax/missing_exempt.php; buttons wired by
 * assets/js/missing-exempt.js (loaded from includes/app_bottom.php).
 */
require_once __DIR__ . '/auth.php';

function missing_exempt_scopes(): array
{
    return ['painting', 'assy', 'fopump', 'painting_prod', 'bakeoven', 'paint_viscosity', 'washing', 'jig'];
}

/**
 * For the monthly grids' JSON: exempted days of one month as Y-m-d => reason
 * (an object, so it encodes as {} when empty).
 */
function missing_exempt_day_map(PDO $pdo, string $scope, int $deptId, int $month, int $year, int $refId = 0): stdClass
{
    $out = new stdClass();
    if ($deptId <= 0 || $month < 1 || $month > 12 || $year <= 0) return $out;
    $first = sprintf('%04d-%02d-01', $year, $month);
    foreach (missing_exempt_map($pdo, $scope, $deptId, $first, date('Y-m-t', strtotime($first)), $refId) as $r) {
        $out->{$r['tanggal']} = $r['reason'];
    }
    return $out;
}

/**
 * Exemptions in a date range, keyed "ref_id|Y-m-d" => row (tanggal, reason,
 * created_by_name). Pass $refId to limit to one condition / oven.
 */
function missing_exempt_map(PDO $pdo, string $scope, int $deptId, string $start, string $end, ?int $refId = null): array
{
    $sql = 'SELECT e.ref_id, e.tanggal, e.reason, u.name AS created_by_name
            FROM t_missing_exempt e
            LEFT JOIN m_user u ON u.id = e.created_by
            WHERE e.scope = ? AND e.department_id = ? AND e.tanggal BETWEEN ? AND ?';
    $params = [$scope, $deptId, $start, $end];
    if ($refId !== null) { $sql .= ' AND e.ref_id = ?'; $params[] = $refId; }
    $sql .= ' ORDER BY e.tanggal';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    } catch (PDOException $e) {
        return []; // table not migrated yet on this server — behave as before
    }
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[(int)$r['ref_id'] . '|' . $r['tanggal']] = $r;
    }
    return $map;
}

/** Drop exempted dates from a missing-date list. */
function missing_exempt_filter(array $dates, array $map, int $refId = 0): array
{
    return array_values(array_filter($dates, fn($d) => !isset($map[$refId . '|' . $d])));
}

/**
 * Exempt rows for one ref, in date order. Pass $workingDays to keep only days
 * that would otherwise count (a day later made a holiday in the YADIN
 * Calendar is already not missing, so it needs no "tidak ada pengerjaan" note).
 */
function missing_exempt_rows_for(array $map, int $refId = 0, ?array $workingDays = null): array
{
    $wd = $workingDays !== null ? array_flip($workingDays) : null;
    return array_values(array_filter($map, fn($r) => (int)$r['ref_id'] === $refId
        && ($wd === null || isset($wd[$r['tanggal']]))));
}

/** The small ✕ button beside a missed date (Super Admin only, else ''). */
function missing_exempt_button(string $scope, int $deptId, int $refId, string $date, string $label): string
{
    if (!is_superadmin()) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    return '<button type="button" class="missing-exempt-btn js-exempt-add"'
        . ' data-scope="' . $e($scope) . '" data-department-id="' . $deptId . '"'
        . ' data-ref-id="' . $refId . '" data-date="' . $e($date) . '"'
        . ' data-label="' . $e($label) . '"'
        . ' title="Tandai ' . $e(date('d/m', strtotime($date))) . ' tidak ada pengerjaan (tidak dihitung missing)"'
        . ' aria-label="Tandai tidak ada pengerjaan">&times;</button>';
}

/**
 * "Tidak ada pengerjaan: 21/09 (alasan)" line under a banner row, listing the
 * exempted dates. Visible to everyone (so nobody wonders where a date went);
 * only a Super Admin gets the "batalkan" (undo) control.
 */
function missing_exempt_note_html(array $rows, string $scope, int $deptId): string
{
    if (!$rows) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $sa = is_superadmin();
    $items = [];
    foreach ($rows as $r) {
        $d = $r['tanggal'];
        $tip = 'Ditandai' . ($r['created_by_name'] ? ' oleh ' . $r['created_by_name'] : '');
        $item = '<span class="missing-exempt-item" title="' . $e($tip) . '"><b>' . $e(date('d/m', strtotime($d))) . '</b> &middot; ' . $e($r['reason']);
        if ($sa) {
            $item .= ' <button type="button" class="missing-exempt-undo js-exempt-remove"'
                . ' data-scope="' . $e($scope) . '" data-department-id="' . $deptId . '"'
                . ' data-ref-id="' . (int)$r['ref_id'] . '" data-date="' . $e($d) . '"'
                . ' title="Batalkan — hitung lagi sebagai missing">batalkan</button>';
        }
        $items[] = $item . '</span>';
    }
    return '<div class="missing-exempt-note">Tidak ada pengerjaan: ' . implode(' ', $items) . '</div>';
}
