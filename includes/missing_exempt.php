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
        $out->{$r['tanggal']} = missing_exempt_reason_label($r['reason']);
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

/** The small ✕ button beside a missed date (Super Admin only, else ''). */
function missing_exempt_button(string $scope, int $deptId, int $refId, string $date, string $label): string
{
    if (!is_superadmin()) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    return '<button type="button" class="missing-exempt-btn js-exempt-add"'
        . ' data-scope="' . $e($scope) . '" data-department-id="' . $deptId . '"'
        . ' data-ref-id="' . $refId . '" data-date="' . $e($date) . '"'
        . ' data-label="' . $e($label) . '"'
        . ' title="Mark ' . $e(date('d/m', strtotime($date))) . ' as no production (not counted as missing)"'
        . ' aria-label="Mark as no production">&times;</button>';
}

/** Human label for each scope (admin list page). */
function missing_exempt_scope_labels(): array
{
    return [
        'painting'        => 'Painting Check Sheet',
        'assy'            => 'Torque (Assembling)',
        'fopump'          => 'FO Pump Daily Report',
        'painting_prod'   => 'Painting Daily Report',
        'bakeoven'        => 'Bake Oven Temperature',
        'paint_viscosity' => 'Paint Viscosity',
        'washing'         => 'Washing',
        'jig'             => 'Sub Assembly (Jig)',
    ];
}

/** Reason stored for dates pulled in automatically (= "belum dikonfirmasi"). */
const MISSING_EXEMPT_UNCONFIRMED = 'Belum diisi — perlu konfirmasi dept'; // stored value — keep as is

/** Display text for a stored reason (the placeholder above is shown in English). */
function missing_exempt_reason_label(?string $reason): string
{
    if ($reason === MISSING_EXEMPT_UNCONFIRMED) return 'Not filled — needs dept confirmation';
    if ($reason === 'Tidak ada pengerjaan') return 'No production';
    return (string)$reason;
}

/**
 * Every missed working day $from..$to on every checksheet that has the
 * "tidak ada pengerjaan" ✕, as [scope, department_id, ref_id, Y-m-d] rows.
 * Same rules as the banners / grids:
 *   painting (per condition), assy, fopump, painting_prod : no submitted sheet that day
 *   bakeoven (per oven)  : any active time empty, or no paraf
 *   paint_viscosity      : any active item empty
 *   washing              : the whole day row empty
 *   jig (per jig)        : every active item empty
 * A sheet is only checked from its first ever record, so days before a
 * checksheet went live are not reported. Dates already exempted are skipped.
 */
function missing_exempt_collect_missed(PDO $pdo, string $from, string $to): array
{
    require_once __DIR__ . '/calendar_lib.php';
    if ($to < $from) return [];
    $work = get_working_days($pdo, $from, $to);
    $col = function (string $sql, array $a = []) use ($pdo): array {
        $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchAll(PDO::FETCH_COLUMN);
    };
    $one = fn(string $sql, array $a = []) => $col($sql, $a)[0] ?? null;
    $parts = fn(string $d) => [(int)substr($d, 0, 4), (int)substr($d, 5, 2), (int)substr($d, 8, 2)];
    $out = [];

    // One submitted header per day (whole sheet).
    foreach (['assy' => 't_assy_header', 'fopump' => 't_fopump_header', 'painting_prod' => 't_painting_prod_header'] as $sc => $t) {
        foreach ($col("SELECT DISTINCT department_id FROM $t") as $dept) {
            $start = $one("SELECT MIN(DATE(tanggal)) FROM $t WHERE department_id = ?", [$dept]);
            $have = array_flip($col("SELECT DISTINCT DATE(tanggal) FROM $t WHERE department_id = ? AND status = 'submitted' AND tanggal BETWEEN ? AND ?", [$dept, $from, $to]));
            foreach ($work as $d) if ($d >= $start && !isset($have[$d])) $out[] = [$sc, (int)$dept, 0, $d];
        }
    }
    // Painting check sheet, per active condition.
    foreach ($pdo->query('SELECT id, department_id FROM m_condition WHERE is_active = 1')->fetchAll() as $c) {
        $start = $one('SELECT MIN(DATE(tanggal)) FROM t_checksheet_header WHERE condition_id = ?', [$c['id']]);
        if (!$start) continue;
        $have = array_flip($col("SELECT DISTINCT DATE(tanggal) FROM t_checksheet_header WHERE condition_id = ? AND status = 'submitted' AND tanggal BETWEEN ? AND ?", [$c['id'], $from, $to]));
        foreach ($work as $d) if ($d >= $start && !isset($have[$d])) $out[] = ['painting', (int)$c['department_id'], (int)$c['id'], $d];
    }
    // Monthly grids: $headerId(y, m) gives the month's header id (or null).
    $grid = function (string $sc, int $dept, int $ref, callable $headerId, callable $isMissed) use ($work, $parts, &$out) {
        $first = null;
        foreach ($work as $d) {
            [$y, $m, $day] = $parts($d);
            $hid = $headerId($y, $m);
            if ($first === null) { if (!$hid) continue; $first = true; } // not live yet
            if ($isMissed($hid, $day)) $out[] = [$sc, $dept, $ref, $d];
        }
    };
    foreach ($pdo->query('SELECT id, department_id FROM m_bakeoven WHERE is_active = 1')->fetchAll() as $o) {
        $times = array_map('intval', $col('SELECT id FROM m_bakeoven_time WHERE bakeoven_id = ? AND is_active = 1', [$o['id']]));
        if (!$times) continue;
        $grid('bakeoven', (int)$o['department_id'], (int)$o['id'],
            fn($y, $m) => $one('SELECT id FROM t_bakeoven_header WHERE bakeoven_id = ? AND month = ? AND year = ?', [$o['id'], $m, $y]),
            fn($hid, $day) => !$hid
                || (int)$one("SELECT COUNT(DISTINCT time_id) FROM t_bakeoven_detail WHERE header_id = ? AND day = ? AND actual_temp <> '' AND time_id IN (" . implode(',', $times) . ')', [$hid, $day]) < count($times)
                || !(int)$one('SELECT COUNT(*) FROM t_bakeoven_paraf WHERE header_id = ? AND day = ? AND user_id IS NOT NULL', [$hid, $day]));
    }
    foreach ($col('SELECT DISTINCT department_id FROM m_paint_viscosity_item WHERE is_active = 1') as $dept) {
        $items = array_map('intval', $col('SELECT id FROM m_paint_viscosity_item WHERE department_id = ? AND is_active = 1', [$dept]));
        $grid('paint_viscosity', (int)$dept, 0,
            fn($y, $m) => $one('SELECT id FROM t_paint_viscosity_header WHERE department_id = ? AND month = ? AND year = ?', [$dept, $m, $y]),
            fn($hid, $day) => !$hid
                || (int)$one("SELECT COUNT(DISTINCT item_id) FROM t_paint_viscosity_detail WHERE header_id = ? AND day = ? AND actual_result <> '' AND item_id IN (" . implode(',', $items) . ')', [$hid, $day]) < count($items));
    }
    foreach ($col('SELECT DISTINCT department_id FROM t_washing_header') as $dept) {
        $grid('washing', (int)$dept, 0,
            fn($y, $m) => $one('SELECT id FROM t_washing_header WHERE department_id = ? AND month = ? AND year = ?', [$dept, $m, $y]),
            fn($hid, $day) => !$hid || !(int)$one("SELECT COUNT(*) FROM t_washing_detail WHERE header_id = ? AND day = ? AND (COALESCE(ganti_air,'') <> '' OR COALESCE(temperatur_air,'') <> '' OR COALESCE(penambahan_gildaon,'') <> '' OR COALESCE(total_acid,'') <> '' OR checker_id IS NOT NULL OR control_id IS NOT NULL)", [$hid, $day]));
    }
    foreach ($pdo->query('SELECT id, department_id FROM m_jig WHERE is_active = 1')->fetchAll() as $j) {
        $grid('jig', (int)$j['department_id'], (int)$j['id'],
            fn($y, $m) => $one('SELECT id FROM t_jigheader WHERE jig_id = ? AND month = ? AND year = ?', [$j['id'], $m, $y]),
            fn($hid, $day) => !$hid || !(int)$one("SELECT COUNT(*) FROM t_jig_detail d JOIN m_jigitem i ON i.id = d.jig_item_id AND i.is_active = 1 WHERE d.header_id = ? AND d.day = ? AND d.result <> ''", [$hid, $day]));
    }

    $have = array_flip(array_map(fn($r) => implode('|', $r),
        $pdo->query('SELECT scope, department_id, ref_id, tanggal FROM t_missing_exempt')->fetchAll(PDO::FETCH_NUM)));
    return array_values(array_filter($out, fn($r) => !isset($have[implode('|', $r)])));
}
