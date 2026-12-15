<?php
/**
 * Shared "working day" logic for View Checksheets' missing-check banners.
 * A working day is a weekday, adjusted by the YADIN calendar (m_holiday):
 * a holiday entry marks it non-working, an is_workday=1 entry (a
 * compensating Saturday) marks it working.
 */
function get_working_days(PDO $pdo, string $start, string $end): array
{
    if ($end < $start) return [];

    $stmt = $pdo->prepare('SELECT tanggal, is_workday FROM m_holiday WHERE tanggal BETWEEN ? AND ?');
    $stmt->execute([$start, $end]);
    $holidayMap = [];
    foreach ($stmt->fetchAll() as $h) { $holidayMap[$h['tanggal']] = (bool)$h['is_workday']; }

    $workingDays = [];
    $cursor = new DateTime($start);
    $endDt = new DateTime($end);
    while ($cursor <= $endDt) {
        $d = $cursor->format('Y-m-d');
        $isWorking = array_key_exists($d, $holidayMap) ? $holidayMap[$d] : ((int)$cursor->format('N') < 6);
        if ($isWorking) $workingDays[] = $d;
        $cursor->modify('+1 day');
    }
    return $workingDays;
}

/**
 * Whether a date is a "working" (checkable) day: a weekday, or a YADIN-marked
 * compensating Saturday, minus holidays. A checksheet may only be filled/
 * submitted on a working day; a non-working day is neither fillable nor flagged
 * "missing". Mark a weekend/holiday as a Working Day in the YADIN Calendar to
 * make it checkable.
 */
function is_working_day(PDO $pdo, string $date): bool
{
    return in_array($date, get_working_days($pdo, $date, $date), true);
}

/** Formats a "missing" banner's date list, e.g. "03/08, 04/08 (2 days)". */
function format_missing_dates(array $dates): string
{
    $formatted = implode(', ', array_map(fn($d) => date('d/m', strtotime($d)), $dates));
    return $formatted . ' (' . count($dates) . ' day' . (count($dates) !== 1 ? 's' : '') . ')';
}

/**
 * Rule: no backdating, no future-dating — a checksheet can only ever be
 * saved for "today" (the server's current date), never a past or future
 * date. For the single-date checksheets (Painting, Torque, FO Pump Daily
 * Report) this is enforced simply by ignoring the client's `tanggal` and
 * always writing date('Y-m-d') server-side.
 *
 * Same rule for the monthly-grid auto-save checksheets (Bake Oven, Sub
 * Assembly, Washing, Paint Viscosity): a day cell is only writable while
 * day/month/year together equal today.
 */
function is_today_ymd(int $day, int $month, int $year): bool
{
    return sprintf('%04d-%02d-%02d', $year, $month, $day) === date('Y-m-d');
}

/**
 * Whether day/month/year is exactly yesterday — used for the one-day "catch
 * up on a miss" grace window: a cell/record for yesterday can still be
 * filled in if it was never filled (still empty/missing), but never used to
 * overwrite something that's already there (that's still backdating and
 * still requires the Edit Request flow).
 */
function is_yesterday_ymd(int $day, int $month, int $year): bool
{
    return sprintf('%04d-%02d-%02d', $year, $month, $day) === date('Y-m-d', strtotime('-1 day'));
}

/**
 * Whether a specific cell/record can still be written to: today always can;
 * yesterday can too, but ONLY if it's still empty (a genuine miss, never
 * filled) — never to overwrite something that's already there. Any other
 * past day, or a non-empty yesterday, is not writable this way (needs an
 * approved Edit Request instead). Caller supplies $isEmpty from its own
 * table's current value.
 */
function is_catchup_writable(bool $isEmpty, int $day, int $month, int $year): bool
{
    if (is_today_ymd($day, $month, $year)) return true;
    return $isEmpty && is_yesterday_ymd($day, $month, $year);
}

/** Current month/year, for checksheets keyed by period only (no day), e.g. FO Pump Daily Reject. */
function is_current_period(int $month, int $year): bool
{
    return $month === (int) date('n') && $year === (int) date('Y');
}

/** 1-based week-of-month for "today" (day 1-7 = week 1, 8-14 = week 2, ...), for Checksheet 3S-3T. */
function current_week_of_month(): int
{
    return (int) ceil(((int) date('j')) / 7);
}

/* ---------------------------------------------------------------------------
 * Which days can be filled (fill rule, separate from the "missing" rule above):
 *   - holiday : a YADIN Calendar holiday (m_holiday, is_workday = 0) -> locked.
 *   - workday : Mon–Fri, or a weekend marked "Working Day" in the calendar.
 *   - weekend : a plain Saturday / Sunday -> everyone who logs in must first
 *               say why they work today (t_offday_reason, once per user per
 *               day: offday_reason.php right after login). Then check sheets
 *               may be filled as usual.
 * Weekends still never count as "missing" (get_working_days() is unchanged).
 * ------------------------------------------------------------------------- */

/** 'workday' | 'holiday' | 'weekend' for a Y-m-d date. */
function day_kind(PDO $pdo, string $date): string
{
    $stmt = $pdo->prepare('SELECT is_workday FROM m_holiday WHERE tanggal = ?');
    $stmt->execute([$date]);
    $h = $stmt->fetchColumn();
    if ($h !== false) return (int)$h === 1 ? 'workday' : 'holiday';
    return (int)date('N', strtotime($date)) >= 6 ? 'weekend' : 'workday';
}

/** Holiday label from the YADIN Calendar, or '' when the date isn't a holiday. */
function holiday_label(PDO $pdo, string $date): string
{
    $stmt = $pdo->prepare('SELECT label FROM m_holiday WHERE tanggal = ? AND is_workday = 0');
    $stmt->execute([$date]);
    return (string)($stmt->fetchColumn() ?: '');
}

/** Choices for why someone works on a weekend. */
function offday_jenis_labels(): array
{
    return ['lembur' => 'Overtime', 'ganti_hari' => 'Replacement workday', 'view' => 'View'];
}

/**
 * "Today" for the weekend rule. Normally the server date; on a local copy
 * (localhost only) the cookie dp_sim_today set by simulasi_sabtu.php lets you
 * rehearse a Saturday on a weekday. Has no effect on the real server.
 */
function offday_today(): string
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $sim = $_COOKIE['dp_sim_today'] ?? '';
    if (in_array($host, ['localhost', '127.0.0.1'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sim)) return $sim;
    return date('Y-m-d');
}

function offday_is_simulated(): bool
{
    return offday_today() !== date('Y-m-d');
}

/** A user's reason for working on $date (with jenis_label), or null. */
function offday_reason(PDO $pdo, int $userId, string $date): ?array
{
    if (!$userId) return null;
    try {
        $stmt = $pdo->prepare('SELECT * FROM t_offday_reason WHERE user_id = ? AND tanggal = ?');
        $stmt->execute([$userId, $date]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null; // table not created yet on this server
    }
    if (!$row) return null;
    $row['jenis_label'] = offday_jenis_labels()[$row['jenis']] ?? $row['jenis'];
    return $row;
}

/** Day name + date, e.g. "Saturday, 19 December 2026". */
function tanggal_hari_id(string $date): string
{
    $hari = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $bulan = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $t = strtotime($date);
    return $hari[(int)date('w', $t)] . ', ' . date('j', $t) . ' ' . $bulan[(int)date('n', $t)] . ' ' . date('Y', $t);
}

/**
 * Whether the logged-in user must give today's weekend reason before using
 * the app (checked by require_login(), for every role).
 */
function offday_gate_needed(PDO $pdo): bool
{
    if (!function_exists('current_user') || !current_user()) return false;
    $uid = (int)(current_user()['id'] ?? 0);
    $today = offday_today();
    if (!empty($_SESSION['offday_ok'][$uid . '|' . $today])) return false;
    if (day_kind($pdo, $today) !== 'weekend' || offday_reason($pdo, $uid, $today)) {
        $_SESSION['offday_ok'][$uid . '|' . $today] = true;
        return false;
    }
    return true;
}

/**
 * Whether a check sheet may be filled on $date by the logged-in user.
 * Returns null when it may, otherwise:
 *   ['code' => 'holiday',   'error' => ...]  locked by the calendar
 *   ['code' => 'need_note', 'error' => ...]  weekend: give the reason first
 * ($departmentId is kept for the callers; the reason is per user.)
 */
function fill_day_block(PDO $pdo, int $departmentId, string $date): ?array
{
    $kind = day_kind($pdo, $date);
    if ($kind === 'workday') return null;
    if ($kind === 'holiday') {
        $label = holiday_label($pdo, $date);
        return ['code' => 'holiday', 'date' => $date,
            'error' => tanggal_hari_id($date) . ' is a holiday in the YADIN Calendar' . ($label !== '' ? ' (' . $label . ')' : '')
                . ', so check sheets cannot be filled. If there is production, ask an Admin to mark this date as a "Working Day" in the YADIN Calendar.'];
    }
    // The reason is asked for today only (right after login). A past weekend —
    // yesterday's catch-up, an Admin backdate or an approved edit — is not
    // asked again: nobody can give "today's" reason for a day already gone.
    if ($date !== date('Y-m-d')) return null;
    $uid = function_exists('current_user') && current_user() ? (int)(current_user()['id'] ?? 0) : 0;
    if (offday_reason($pdo, $uid, $date)) return null;
    return ['code' => 'need_note', 'date' => $date, 'day_label' => tanggal_hari_id($date),
        'error' => tanggal_hari_id($date) . ' is not a working day and you have not given your reason for working today. Reload the page (F5) to give it, then save again.'];
}

/**
 * For the ajax/save_*.php endpoints: stop with a JSON error when the day may
 * not be filled. A weekend without the user's reason (normally impossible:
 * require_login() asks for it first) answers 428 with the message.
 */
function fill_day_guard_json(PDO $pdo, int $departmentId, string $date): void
{
    $b = fill_day_block($pdo, $departmentId, $date);
    if (!$b) return;
    if ($b['code'] === 'holiday') {
        http_response_code(400);
        echo json_encode(['error' => $b['error']]);
    } else {
        http_response_code(428);
        echo json_encode(['error' => $b['error'], 'need_offday_note' => true, 'date' => $b['date'], 'day_label' => $b['day_label']]);
    }
    exit;
}
