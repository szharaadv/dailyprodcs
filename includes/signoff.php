<?php
/**
 * FO Pump Check role-based sign-off queue helpers.
 *
 * "Pending for me" = a submitted record whose line for my role isn't signed
 * yet: Foreman → foreman_at is NULL; Supervisor → supervisor_at is NULL.
 * Admin sees every still-incomplete record (either line unsigned) as an
 * overview. Checkers are fillers, not approvers, so they have no queue.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/calendar_lib.php';

/**
 * How complete a monthly sheet is, for the Supervisor gate and the status bar
 * above the grid. Returns null for types that aren't gated.
 *   unit     'hari' (working days) or 'minggu' (3S-3T weeks)
 *   total    working days / weeks that need filling (exempt days excluded)
 *   done     how many of those are fully filled
 *   missed   unfilled ones that are already past (or today)
 *   upcoming unfilled ones still to come
 * Rules per type:
 *   washing         — 4 values + Checker + Control per working day
 *   paint_viscosity — every active item per working day
 *   bakeoven        — every active check time per working day
 *   3s3t            — every active item for every week of the month (OK/NG)
 * $headerId may be 0 (month not started yet): then nothing is filled.
 */
function signoff_month_progress(PDO $pdo, string $type, int $headerId, ?array $key = null): ?array
{
    $today = date('Y-m-d');
    $out = ['unit' => 'hari', 'total' => 0, 'done' => 0, 'missed' => [], 'upcoming' => []];

    $headers = [
        'washing'         => 'SELECT department_id, month, year, 0 AS ref_id FROM t_washing_header WHERE id = ?',
        'paint_viscosity' => 'SELECT department_id, month, year, 0 AS ref_id FROM t_paint_viscosity_header WHERE id = ?',
        'bakeoven'        => 'SELECT b.department_id, h.month, h.year, h.bakeoven_id AS ref_id FROM t_bakeoven_header h
                              JOIN m_bakeoven b ON b.id = h.bakeoven_id WHERE h.id = ?',
        '3s3t'            => 'SELECT department_id, month, year, 0 AS ref_id FROM t_3s3t_header WHERE id = ?',
    ];
    if (!isset($headers[$type])) return null;
    if ($headerId > 0) {
        $h = $pdo->prepare($headers[$type]);
        $h->execute([$headerId]);
        $h = $h->fetch();
    } else {
        $h = $key; // ['department_id','month','year','ref_id'] of a month with no header yet
    }
    if (!$h) return null;

    $first = sprintf('%04d-%02d-01', $h['year'], $h['month']);
    $last  = date('Y-m-t', strtotime($first));

    if ($type === '3s3t') {
        $out['unit'] = 'minggu';
        $weeks = (int)ceil((int)date('t', strtotime($first)) / 7);
        $items = $pdo->prepare('SELECT id FROM m_3s3t_item WHERE department_id = ? AND is_active = 1');
        $items->execute([$h['department_id']]);
        $items = $items->fetchAll(PDO::FETCH_COLUMN);
        $byItem = [];
        if ($headerId > 0) {
            $rows = $pdo->prepare('SELECT * FROM t_3s3t_detail WHERE header_id = ?');
            $rows->execute([$headerId]);
            foreach ($rows as $r) $byItem[$r['item_id']] = $r;
        }
        $curMonth = date('Y-m') === substr($first, 0, 7);
        $curWeek  = (int)ceil((int)date('j') / 7);
        for ($w = 1; $w <= $weeks; $w++) {
            $out['total']++;
            $full = (bool)$items;
            foreach ($items as $it) {
                if ((string)($byItem[$it]["week$w"] ?? '') === '') { $full = false; break; }
            }
            if ($full) { $out['done']++; continue; }
            $future = $first > $today || ($curMonth && $w >= $curWeek); // this week is still open
            $out[$future ? 'upcoming' : 'missed'][] = $w;
        }
        return $out;
    }

    // Day-based sheets: how many "slots" a day needs, and which days have them all.
    $need = 1;
    if ($type === 'paint_viscosity') {
        $q = $pdo->prepare('SELECT COUNT(*) FROM m_paint_viscosity_item WHERE department_id = ? AND is_active = 1');
        $q->execute([$h['department_id']]);
        $need = (int)$q->fetchColumn();
        $doneSql = "SELECT d.day, COUNT(DISTINCT d.item_id) AS n FROM t_paint_viscosity_detail d
                    JOIN m_paint_viscosity_item i ON i.id = d.item_id AND i.is_active = 1
                    WHERE d.header_id = ? AND COALESCE(d.actual_result, '') <> '' GROUP BY d.day";
    } elseif ($type === 'bakeoven') {
        $q = $pdo->prepare('SELECT COUNT(*) FROM m_bakeoven_time WHERE bakeoven_id = ? AND is_active = 1');
        $q->execute([$h['ref_id']]);
        $need = (int)$q->fetchColumn();
        $doneSql = "SELECT d.day, COUNT(DISTINCT d.time_id) AS n FROM t_bakeoven_detail d
                    JOIN m_bakeoven_time t ON t.id = d.time_id AND t.is_active = 1
                    WHERE d.header_id = ? AND COALESCE(d.actual_temp, '') <> '' GROUP BY d.day";
    } else {
        $doneSql = "SELECT day, 1 AS n FROM t_washing_detail
                    WHERE header_id = ?
                      AND COALESCE(ganti_air, '') <> '' AND COALESCE(temperatur_air, '') <> ''
                      AND COALESCE(penambahan_gildaon, '') <> '' AND COALESCE(total_acid, '') <> ''
                      AND checker_id IS NOT NULL AND control_id IS NOT NULL";
    }
    if ($need === 0) return $out; // nothing set up to fill

    $done = [];
    if ($headerId > 0) {
        $d = $pdo->prepare($doneSql);
        $d->execute([$headerId]);
        foreach ($d as $r) if ((int)$r['n'] >= $need) $done[(int)$r['day']] = true;
    }

    // Days marked "tidak ada pengerjaan" don't need filling.
    $exempt = [];
    try {
        $e = $pdo->prepare('SELECT tanggal FROM t_missing_exempt WHERE scope = ? AND department_id = ? AND ref_id IN (0, ?) AND tanggal BETWEEN ? AND ?');
        $e->execute([$type, (int)$h['department_id'], (int)$h['ref_id'], $first, $last]);
        $exempt = array_flip($e->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $ex) { /* table not migrated yet */ }

    foreach (get_working_days($pdo, $first, $last) as $wd) {
        if (isset($exempt[$wd])) continue;
        $out['total']++;
        $day = (int)substr($wd, 8, 2);
        if (isset($done[$day])) { $out['done']++; continue; }
        $out[$wd >= $today ? 'upcoming' : 'missed'][] = $day; // today isn't "missed" yet
    }
    return $out;
}

/**
 * Why a monthly sheet can't get its Supervisor approval yet, or null when it can:
 * every working day (or week, for 3S-3T) of the month must be fully filled — or
 * marked "tidak ada pengerjaan". Days still to come count as unfilled, so the
 * running month can't be approved early. Other types are never blocked.
 */
function signoff_month_blocker(PDO $pdo, string $type, int $headerId): ?string
{
    $p = signoff_month_progress($pdo, $type, $headerId);
    if ($p === null) return null;
    $missing = array_merge($p['missed'], $p['upcoming']);
    if (!$missing) return null;
    $list = count($missing) > 8 ? implode(', ', array_slice($missing, 0, 8)) . ', …' : implode(', ', $missing);
    $what = $p['unit'] === 'minggu' ? 'minggu belum lengkap (minggu ' : 'hari kerja belum lengkap (tgl ';
    return 'Belum bisa di-approve Supervisor: ' . count($missing) . " $what$list).";
}

/** The sheet types that use signoff_month_blocker(). */
function signoff_month_gated_types(): array
{
    return ['washing', 'paint_viscosity', 'bakeoven', '3s3t'];
}

/**
 * Checksheet types that carry the Checker → Foreman → Supervisor sign-off.
 * Each header table has checker/foreman/supervisor _id + _at columns (the
 * "checker" id column may be named differently, e.g. operator_id) and a
 * `tanggal` day column. Add a new checksheet here to fold it into the queue.
 */
function signoff_types(): array
{
    return [
        'fopump_check' => [
            'label' => 'FO Pump Check', 'route' => 'fopump_check_list.php',
            'table' => 't_fopump_check_header', 'checker_col' => 'checker_id', 'period' => 'daily',
            'join' => 'JOIN m_fopump_check_model m ON m.id = h.model_id',
            'title_expr' => 'm.name', 'order' => 'm.sort_order, m.id',
        ],
        'assy' => [
            'label' => 'Torque', 'route' => 'assembly_list.php',
            'table' => 't_assy_header', 'checker_col' => 'checker_id', 'period' => 'daily',
            'join' => 'JOIN m_assy_model m ON m.id = h.model_id',
            'title_expr' => "CONCAT(m.name, IFNULL(CONCAT(' · Eng ', NULLIF(h.no_engine, '')), ''))",
            'order' => 'm.sort_order, m.id',
        ],
        'painting' => [
            'label' => 'Painting', 'route' => 'painting_list.php',
            'table' => 't_checksheet_header', 'checker_col' => 'checker_id', 'period' => 'daily',
            'join' => 'JOIN m_condition m ON m.id = h.condition_id',
            'title_expr' => "CONCAT(m.name, ' · ', DATE_FORMAT(h.tanggal, '%d/%m'))",
            'order' => 'm.sort_order, m.id',
        ],
        'fopump' => [
            'label' => 'FO Pump Report', 'route' => 'fopump_list.php',
            'table' => 't_fopump_header', 'checker_col' => 'operator_id', 'period' => 'daily',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT('Report ', DATE_FORMAT(h.tanggal, '%d/%m/%Y'))",
            'order' => 'h.id',
        ],
        'painting_prod' => [
            'label' => 'Painting Report', 'route' => 'painting_prod_list.php',
            'table' => 't_painting_prod_header', 'checker_col' => 'checker_id', 'period' => 'daily',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT('Report ', DATE_FORMAT(h.tanggal, '%d/%m/%Y'))",
            'order' => 'h.id',
        ],
        'fopump_test' => [
            'label' => 'FO Pump Test', 'route' => 'fopump_test_list.php',
            'table' => 't_fopump_test_header', 'checker_col' => 'checker_id', 'period' => 'ongoing',
            'join' => 'JOIN m_fopump_test_model m ON m.id = h.model_id',
            'title_expr' => 'm.name', 'order' => 'm.id',
        ],
        // --- Monthly grid checksheets (per-month sign-off) ---
        'paint_viscosity' => [
            'label' => 'Paint Viscosity', 'route' => 'paint_viscosity_list.php',
            'table' => 't_paint_viscosity_header', 'checker_col' => 'checker_id', 'period' => 'monthly',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT(LPAD(h.month,2,'0'), '/', h.year)", 'order' => 'h.id',
        ],
        'washing' => [
            'label' => 'Washing', 'route' => 'washing_list.php',
            'table' => 't_washing_header', 'checker_col' => 'checker_id', 'period' => 'monthly',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT(LPAD(h.month,2,'0'), '/', h.year)", 'order' => 'h.id',
        ],
        'fopump_reject' => [
            'label' => 'FO Pump Reject', 'route' => 'fopump_reject_list.php',
            'table' => 't_fopump_reject_header', 'checker_col' => 'checker_id', 'period' => 'monthly',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT(LPAD(h.month,2,'0'), '/', h.year)", 'order' => 'h.id',
        ],
        '3s3t' => [
            'label' => 'Checksheet 3S-3T', 'route' => '3s3t_list.php',
            'table' => 't_3s3t_header', 'checker_col' => 'operator_id', 'period' => 'monthly',
            'join' => 'JOIN m_department m ON m.id = h.department_id',
            'title_expr' => "CONCAT('Line ', h.line, ' · ', LPAD(h.month,2,'0'), '/', h.year)", 'order' => 'h.id',
        ],
    ];
}

/** The sign-off type for a section route (e.g. 'assembly_list.php' → 'assy'), or null. */
function signoff_type_for_route(?string $route): ?string
{
    if (!$route) return null;
    foreach (signoff_types() as $type => $cfg) {
        if ($cfg['route'] === $route) return $type;
    }
    return null;
}

/**
 * Whether the person who fills a sheet ("Checked by") is already the Foreman for
 * that checksheet. True for the Painting/Assembling groups — there the filler is
 * a Foreman, so the check itself is the Foreman step and only the Supervisor
 * signs separately (no separate "Menunggu Foreman"). False for the FO Pump group
 * (filler = Operator, Foreman is a separate approver).
 */
function signoff_filler_is_foreman(string $type): bool
{
    return !in_array($type, ['fopump', 'fopump_check', 'fopump_test', 'fopump_reject'], true);
}

/**
 * Department ids the current user may approve for a given section route,
 * from m_user_section (the "Visible on check sheets" assignment in
 * Management → Users). This is how a Painting foreman/supervisor is kept
 * separate from an Assembling one. Empty = not an approver for that section.
 */
function _signoff_user_dept_ids(PDO $pdo, int $uid, string $route): array
{
    $stmt = $pdo->prepare(
        'SELECT DISTINCT s.department_id
         FROM m_user_section us
         JOIN m_checksheet_section s ON s.id = us.section_id
         WHERE us.user_id = ? AND s.route = ? AND s.is_active = 1'
    );
    $stmt->execute([$uid, $route]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * The "which records are eligible for sign-off" fragment, by period. Sign-off is
 * NOT restricted to the current day/month — any already-submitted sheet (incl.
 * older dates) can still be signed, so a Foreman/Supervisor can backfill the
 * digital signature on past sheets. The sign time is always NOW() (honest), the
 * sheet's own date is unchanged.
 *  - daily / ongoing: any submitted record.
 *  - monthly: any grid header (status filter only if the table carries one).
 * Pass $alias = '' for a single-table UPDATE (bare column names).
 */
function _signoff_period_where(array $cfg, string $alias = 'h'): string
{
    $p = ($alias === '') ? '' : $alias . '.';
    switch ($cfg['period'] ?? 'daily') {
        case 'monthly':
            // Monthly grids may auto-create a header with no status column; the
            // checker_at gate (see _signoff_pending_where) keeps empty ones out.
            return !empty($cfg['has_status']) ? "{$p}status = 'submitted'" : '1=1';
        case 'ongoing':
        default: // daily + ongoing
            return "{$p}status = 'submitted'";
    }
}

/**
 * The WHERE fragment (on alias h) selecting rows pending for the given role.
 * Monthly grids auto-create a header before anyone signs, so there the Checker
 * must have finalized (checker_at set) before it enters the Foreman/Supervisor
 * queue. Daily/ongoing sheets only exist once submitted, so no such gate.
 */
function _signoff_pending_where(?string $role, string $period = 'daily'): ?string
{
    $gate = $period === 'monthly' ? 'h.checker_at IS NOT NULL AND ' : '';
    switch ($role) {
        case 'foreman':    return $gate . 'h.foreman_at IS NULL';
        case 'supervisor': return $gate . 'h.supervisor_at IS NULL';
        case 'admin':      return $gate . '(h.foreman_at IS NULL OR h.supervisor_at IS NULL)';
        default:           return null; // checker / none → no queue
    }
}

/**
 * Per-type pending fragment. For checksheets where the filler is the Foreman
 * (Painting/Assembling groups) there is NO separate Foreman stage — the check is
 * the Foreman step — so only the Supervisor is ever pending there. FO Pump keeps
 * the Checker→Foreman→Supervisor queue.
 */
function _signoff_pending_where_type(array $cfg, string $type, ?string $role, string $period = 'daily'): ?string
{
    if (signoff_filler_is_foreman($type)) {
        $gate = $period === 'monthly' ? 'h.checker_at IS NOT NULL AND ' : '';
        if ($role === 'supervisor' || $role === 'admin') {
            // When the filler is a Supervisor, their single signature already
            // approves the sheet — it never needs a separate Supervisor step, so
            // exclude those records from the queue.
            $ck = $cfg['checker_col'];
            $notSup = "COALESCE((SELECT u.title FROM m_user u WHERE u.id = h.$ck), '') <> 'Supervisor'";
            return $gate . "$notSup AND h.supervisor_at IS NULL";
        }
        return null; // foreman/checker/none: nothing extra to sign here
    }
    // FO Pump group: the Foreman is the final approver — no Supervisor stage.
    if ($role === 'foreman' || $role === 'admin') return 'h.foreman_at IS NULL';
    return null;
}

/**
 * Records awaiting the current user's sign-off today. Pass $onlyType to scope
 * to one checksheet (per-section queue); null counts across all types.
 */
function signoff_pending_count(PDO $pdo, ?string $role, ?string $onlyType = null): int
{
    if (_signoff_pending_where($role) === null) return 0;
    $uid = (int)(current_user()['id'] ?? 0);
    $admin = is_admin();
    $total = 0;
    foreach (signoff_types() as $type => $cfg) {
        if ($onlyType !== null && $type !== $onlyType) continue;
        $deptCond = '';
        if (!$admin) {
            $depts = _signoff_user_dept_ids($pdo, $uid, $cfg['route']);
            if (!$depts) continue; // not an approver for this section
            $deptCond = ' AND ' . ($cfg['dept_col'] ?? 'h.department_id') . ' IN (' . implode(',', $depts) . ')';
        }
        $cond = _signoff_pending_where_type($cfg, $type, $role, $cfg['period'] ?? 'daily');
        if ($cond === null) continue; // nothing pending for this role on this type
        if (in_array($type, signoff_month_gated_types(), true)) {
            // Only months that are complete can be approved (see signoff_month_blocker).
            $ids = $pdo->query(
                "SELECT h.id FROM {$cfg['table']} h {$cfg['join']} WHERE " . _signoff_period_where($cfg) . " AND $cond$deptCond"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $id) if (signoff_month_blocker($pdo, $type, (int)$id) === null) $total++;
            continue;
        }
        $total += (int) $pdo->query(
            "SELECT COUNT(*) FROM {$cfg['table']} h {$cfg['join']} WHERE " . _signoff_period_where($cfg) . " AND $cond$deptCond"
        )->fetchColumn();
    }
    return $total;
}

/**
 * The "belongs to month M / year Y" fragment for a type, used by the approval
 * filter. Date source differs by period: daily uses h.tanggal, ongoing uses
 * h.created_at, monthly uses the h.month/h.year columns.
 */
function _signoff_month_where(array $cfg, int $month, int $year): string
{
    switch ($cfg['period'] ?? 'daily') {
        case 'monthly': return "h.year = $year AND h.month = $month";
        case 'ongoing': return "YEAR(h.created_at) = $year AND MONTH(h.created_at) = $month";
        default:        return "YEAR(h.tanggal) = $year AND MONTH(h.tanggal) = $month";
    }
}

/**
 * Pending rows, each tagged with type/label/route/title. $onlyType scopes to one
 * checksheet; $month/$year (both > 0) scope to one period so the list stays short.
 */
function signoff_pending_rows_all(PDO $pdo, ?string $role, ?string $onlyType = null, ?int $month = null, ?int $year = null): array
{
    if (_signoff_pending_where($role) === null) return [];
    $uid = (int)(current_user()['id'] ?? 0);
    $admin = is_admin();
    $monthFilter = ($month && $year);
    $all = [];
    foreach (signoff_types() as $type => $cfg) {
        if ($onlyType !== null && $type !== $onlyType) continue;
        $deptCond = '';
        if (!$admin) {
            $depts = _signoff_user_dept_ids($pdo, $uid, $cfg['route']);
            if (!$depts) continue; // not an approver for this section
            $deptCond = ' AND ' . ($cfg['dept_col'] ?? 'h.department_id') . ' IN (' . implode(',', $depts) . ')';
        }
        if ($monthFilter) $deptCond .= ' AND ' . _signoff_month_where($cfg, (int)$month, (int)$year);
        $cond = _signoff_pending_where_type($cfg, $type, $role, $cfg['period'] ?? 'daily');
        if ($cond === null) continue; // nothing pending for this role on this type
        $sql = "SELECT h.id AS header_id, h.department_id,
                       {$cfg['title_expr']} AS title,
                       cc.name AS checker_name, h.checker_at,
                       ff.name AS foreman_name, h.foreman_at,
                       ss.name AS supervisor_name, h.supervisor_at
                FROM {$cfg['table']} h
                {$cfg['join']}
                LEFT JOIN m_user cc ON cc.id = h.{$cfg['checker_col']}
                LEFT JOIN m_user ff ON ff.id = h.foreman_id
                LEFT JOIN m_user ss ON ss.id = h.supervisor_id
                WHERE " . _signoff_period_where($cfg) . " AND $cond$deptCond
                ORDER BY {$cfg['order']}";
        foreach ($pdo->query($sql)->fetchAll() as $r) {
            // A month that isn't complete yet stays out of the Supervisor queue.
            if (signoff_month_blocker($pdo, $type, (int)$r['header_id']) !== null) continue;
            $r['type'] = $type;
            $r['type_label'] = $cfg['label'];
            $r['route'] = $cfg['route'];
            $all[] = $r;
        }
    }
    return $all;
}

/**
 * Stamp the current user's Foreman/Supervisor signature on one record. Only
 * today's submitted record, only if that line isn't signed yet. Returns
 * ['ok' => bool] (ok=false when nothing was stamped, e.g. already signed).
 */
function signoff_stamp(PDO $pdo, string $type, int $headerId, string $role): array
{
    $cfg = signoff_types()[$type] ?? null;
    if (!$cfg) return ['ok' => false, 'error' => 'Jenis checksheet tidak dikenal.'];

    if ($role === 'checker')        { $idCol = $cfg['checker_col']; $atCol = 'checker_at'; }
    elseif ($role === 'foreman')    { $idCol = 'foreman_id';        $atCol = 'foreman_at'; }
    elseif ($role === 'supervisor') { $idCol = 'supervisor_id';     $atCol = 'supervisor_at'; }
    else return ['ok' => false, 'error' => 'Peran Anda tidak bisa menandatangani.'];

    // Painting/Assembling groups have no separate Foreman stage (the filler IS the
    // Foreman), so a separate Foreman stamp there does nothing.
    if ($role === 'foreman' && signoff_filler_is_foreman($type)) {
        return ['ok' => false, 'error' => 'Checksheet ini tidak memakai tahap Foreman terpisah (pengisi dianggap Foreman).'];
    }

    // FO Pump group ends at the Foreman — there is no Supervisor stage.
    if ($role === 'supervisor' && !signoff_filler_is_foreman($type)) {
        return ['ok' => false, 'error' => 'FO Pump hanya disetujui oleh Foreman (tidak ada tahap Supervisor).'];
    }

    if ($role === 'supervisor' && ($why = signoff_month_blocker($pdo, $type, $headerId)) !== null) {
        return ['ok' => false, 'error' => $why];
    }

    $uid = (int)(current_user()['id'] ?? 0);
    if ($uid <= 0) return ['ok' => false, 'error' => 'Sesi tidak valid.'];

    // Section scope: unless Admin, the signer must be assigned (m_user_section)
    // to this checksheet's section in the record's own department.
    if (!is_admin()) {
        $deptCol = $cfg['dept_col'] ?? 'h.department_id';
        $dStmt = $pdo->prepare("SELECT $deptCol FROM {$cfg['table']} h {$cfg['join']} WHERE h.id = ?");
        $dStmt->execute([$headerId]);
        $dept = (int)$dStmt->fetchColumn();
        if (!in_array($dept, _signoff_user_dept_ids($pdo, $uid, $cfg['route']), true)) {
            return ['ok' => false, 'error' => 'Anda bukan approver untuk section/departemen ini.'];
        }
    }

    // On monthly grids, Foreman/Supervisor can only sign after the Checker has
    // finalized the month (matches the queue's gate).
    $gate = '';
    if (($cfg['period'] ?? 'daily') === 'monthly' && in_array($role, ['foreman', 'supervisor'], true)) {
        $gate = ' AND checker_at IS NOT NULL';
    }

    $stmt = $pdo->prepare(
        "UPDATE {$cfg['table']} SET $idCol = ?, $atCol = NOW()
         WHERE id = ? AND $atCol IS NULL AND " . _signoff_period_where($cfg, '') . $gate
    );
    $stmt->execute([$uid, $headerId]);
    return ['ok' => $stmt->rowCount() > 0];
}

/**
 * The sign-off steps for a header row, each: label/name/at/signed. For the
 * Painting/Assembling groups (filler = Foreman) this is a 2-step chain where the
 * Foreman step shows the filler (checker); otherwise the full Checker→Foreman→
 * Supervisor chain.
 */
function signoff_steps(?array $h, ?string $type = null): array
{
    if ($type !== null && signoff_filler_is_foreman($type)) {
        return [
            ['role' => 'foreman',    'label' => 'Foreman',    'name' => $h['checker_name'] ?? null,    'at' => $h['checker_at'] ?? null],
            ['role' => 'supervisor', 'label' => 'Supervisor', 'name' => $h['supervisor_name'] ?? null, 'at' => $h['supervisor_at'] ?? null],
        ];
    }
    // FO Pump group: two people only (as on the PDF) — the Operator who made the
    // sheet, then the Foreman who approves it. A submitted sheet counts as made
    // even when the operator's own stamp time is missing (older records).
    return [
        ['role' => 'checker', 'label' => 'Dibuat · Operator',     'name' => $h['checker_name'] ?? null,
         'at' => $h ? ($h['checker_at'] ?? null) ?: ($h['created_at'] ?? null) : null],
        ['role' => 'foreman', 'label' => 'Disetujui · Foreman',   'name' => $h['foreman_name'] ?? null, 'at' => $h['foreman_at'] ?? null],
    ];
}

/** Overall status of a record: label + css class (done|waiting|empty). */
function signoff_overall(?array $h, ?string $type = null): array
{
    if (!$h) return ['label' => 'Belum diisi', 'cls' => 'empty'];
    if ($type !== null && signoff_filler_is_foreman($type)) {
        if (!empty($h['supervisor_at'])) return ['label' => 'Selesai', 'cls' => 'done'];
        if (!empty($h['checker_at']))    return ['label' => 'Menunggu Supervisor', 'cls' => 'waiting'];
        return ['label' => 'Belum diisi', 'cls' => 'empty'];
    }
    // FO Pump group: Operator -> Foreman (final).
    if (!empty($h['foreman_at'])) return ['label' => 'Selesai', 'cls' => 'done'];
    return ['label' => 'Menunggu Foreman', 'cls' => 'waiting'];
}

/** Format a datetime for display, or '' when null. */
function signoff_time(?string $at): string
{
    if (!$at) return '';
    $t = strtotime($at);
    return $t ? date('d/m/Y H:i', $t) : '';
}

/**
 * Render the shared stepper HTML for a header. $nextRole marks which pending
 * step is "next" (highlight); $youRole marks the viewer's own pending line.
 */
function signoff_render_stepper(?array $h, ?string $nextRole = null, ?string $youRole = null, ?string $type = null): string
{
    $steps = signoff_steps($h, $type);
    $out = '<div class="signoff-stepper">';
    foreach ($steps as $i => $s) {
        $signed = !empty($s['at']);
        $cls = 'signoff-step';
        $dot = (string)($i + 1);
        if ($signed) { $cls .= ' done'; $dot = '&#10003;'; }
        elseif ($youRole && $s['role'] === $youRole) { $cls .= ' you'; }
        elseif ($nextRole && $s['role'] === $nextRole) { $cls .= ' next'; }

        $out .= '<div class="' . $cls . '">';
        $out .= '<span class="signoff-dot">' . $dot . '</span>';
        $out .= '<div class="signoff-role">' . htmlspecialchars($s['label']) . '</div>';
        if ($signed) {
            $out .= '<div class="signoff-name">' . htmlspecialchars($s['name'] ?? '—') . '</div>';
            $out .= '<div class="signoff-time">' . htmlspecialchars(signoff_time($s['at'])) . '</div>';
        } elseif ($youRole && $s['role'] === $youRole) {
            $out .= '<div class="signoff-hint">Giliran Anda</div>';
        } else {
            $out .= '<div class="signoff-name" style="color:#9aa1ab;">belum</div>';
        }
        $out .= '</div>';
    }
    $out .= '</div>';
    return $out;
}

/** Which role is "next" to act (first unsigned in order), or null if complete. */
function signoff_next_role(?array $h, ?string $type = null): ?string
{
    if ($type !== null && signoff_filler_is_foreman($type)) {
        if (!$h || empty($h['checker_at'])) return 'checker'; // sheet not filled yet
        if (empty($h['supervisor_at'])) return 'supervisor';
        return null;
    }
    // FO Pump group: Operator -> Foreman (final).
    if (!$h) return 'checker';
    return empty($h['foreman_at']) ? 'foreman' : null;
}

/** Full rows (model + signer names/times) awaiting the current user's sign-off. */
function signoff_pending_rows(PDO $pdo, ?string $role): array
{
    $cond = _signoff_pending_where($role);
    if ($cond === null) return [];
    return $pdo->query(
        "SELECT h.id, h.model_id, h.department_id, h.prod_date_code,
                m.name AS model_name,
                c.name AS checker_name, h.checker_at,
                f.name AS foreman_name, h.foreman_at,
                s.name AS supervisor_name, h.supervisor_at
         FROM t_fopump_check_header h
         JOIN m_fopump_check_model m ON m.id = h.model_id
         LEFT JOIN m_user c ON c.id = h.checker_id
         LEFT JOIN m_user f ON f.id = h.foreman_id
         LEFT JOIN m_user s ON s.id = h.supervisor_id
         WHERE h.status = 'submitted' AND h.tanggal = CURDATE() AND $cond
         ORDER BY m.sort_order, m.id"
    )->fetchAll();
}
