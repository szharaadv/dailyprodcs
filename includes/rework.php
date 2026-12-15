<?php
/**
 * Assembling — Rework / HOLD Tag (the green "IDENTIFICATION · QUALITY CONTROL"
 * card). One tag = one batch of parts/units put on hold. Flow:
 *
 *   HOLD ──(rework done)──▶ REWORK ──(re-inspected)──▶ OK (released)
 *     │                       │                    └─▶ SCRAP
 *     └──────────▶ SCRAP      └──(still NG)──▶ HOLD (rework again)
 *
 * Anyone with Assembling access may create a tag and report a rework; the
 * re-inspection decision (OK / SCRAP / back to HOLD) and the approvals belong
 * to the Foreman / Supervisor (or Admin). Every change is logged.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/access.php';

const REWORK_ROUTE = 'rework_list.php';

/** Label + css class for each status. */
function rework_statuses(): array
{
    return [
        'hold'   => ['label' => 'HOLD',   'cls' => 'rw-hold',   'desc' => 'On hold, waiting for rework'],
        'rework' => ['label' => 'REWORK', 'cls' => 'rw-rework', 'desc' => 'Reworked, waiting for re-inspection'],
        'ok'     => ['label' => 'OK',     'cls' => 'rw-ok',     'desc' => 'Passed re-inspection, released'],
        'scrap'  => ['label' => 'SCRAP',  'cls' => 'rw-scrap',  'desc' => 'Not usable, scrapped'],
    ];
}

/** May the current user make the re-inspection decision / approve? */
function rework_is_foreman(): bool
{
    return is_admin() || strcasecmp((string)current_user_title(), 'Foreman') === 0;
}
function rework_is_supervisor(): bool
{
    return is_admin() || strcasecmp((string)current_user_title(), 'Supervisor') === 0;
}
function rework_is_decider(): bool
{
    return rework_is_foreman() || rework_is_supervisor();
}

/**
 * Status changes the current user may make from $status:
 * [to => ['label' => button text, 'note' => prompt for the note, 'decider' => bool]].
 */
function rework_transitions(string $status): array
{
    $all = [
        'hold' => [
            'rework' => ['label' => 'Rework done', 'note' => 'Rework action taken', 'decider' => false],
            'scrap'  => ['label' => 'Scrap',          'note' => 'Reason for scrap',                'decider' => true],
        ],
        'rework' => [
            'ok'     => ['label' => 'Re-inspection OK · Release', 'note' => 'Re-inspection result',            'decider' => true],
            'hold'   => ['label' => 'Still NG · Rework again', 'note' => 'Findings at re-inspection',      'decider' => true],
            'scrap'  => ['label' => 'Scrap',                  'note' => 'Reason for scrap',            'decider' => true],
        ],
    ];
    $out = [];
    foreach ($all[$status] ?? [] as $to => $t) {
        if (!$t['decider'] || rework_is_decider()) $out[$to] = $t;
    }
    return $out;
}

/** The Assembling department row the page works in (session / ?department_id), or null. */
function rework_department(PDO $pdo): ?array
{
    if (isset($_GET['department_id'])) $_SESSION['department_id'] = (int)$_GET['department_id'];
    $id = (int)($_SESSION['department_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM m_department WHERE id = ? AND is_active = 1 AND form_type = 'assembly'");
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) {
        // Fall back to the department that owns the Rework sheet.
        $d = $pdo->query("SELECT d.* FROM m_department d JOIN m_checksheet_section s ON s.department_id = d.id
                          WHERE s.route = '" . REWORK_ROUTE . "' AND s.is_active = 1 AND d.is_active = 1 LIMIT 1")->fetch();
        if ($d) $_SESSION['department_id'] = (int)$d['id'];
    }
    return $d ?: null;
}

/** Next tag number for the month of $date: RW-YYMM-001, 002, … */
function rework_next_tag_no(PDO $pdo, string $date): string
{
    $prefix = 'RW-' . date('ym', strtotime($date)) . '-';
    $st = $pdo->prepare('SELECT MAX(CAST(SUBSTRING(tag_no, ?) AS UNSIGNED)) FROM t_rework_tag WHERE tag_no LIKE ?');
    $st->execute([strlen($prefix) + 1, $prefix . '%']);
    return $prefix . str_pad((string)((int)$st->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
}

/** One tag with the people's names, or null. */
function rework_load(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        'SELECT t.*, d.name AS department_name,
                op.name AS operator_name, fo.name AS foreman_name, sv.name AS supervisor_name
         FROM t_rework_tag t
         JOIN m_department d ON d.id = t.department_id
         LEFT JOIN m_user op ON op.id = t.operator_id
         LEFT JOIN m_user fo ON fo.id = t.foreman_id
         LEFT JOIN m_user sv ON sv.id = t.supervisor_id
         WHERE t.id = ?'
    );
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Status history of a tag, oldest first. */
function rework_log(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT l.*, u.name AS user_name FROM t_rework_tag_log l LEFT JOIN m_user u ON u.id = l.user_id
                         WHERE l.tag_id = ? ORDER BY l.created_at, l.id');
    $st->execute([$id]);
    return $st->fetchAll();
}

/** Which approval the current user can give on $tag right now: 'foreman', 'supervisor' or null. */
function rework_can_approve(array $tag): ?string
{
    if (empty($tag['foreman_at'])) return rework_is_foreman() ? 'foreman' : null;
    if (empty($tag['supervisor_at'])) return rework_is_supervisor() ? 'supervisor' : null;
    return null;
}

/** Tags waiting for the current user's approval (for the sidebar badge / filter). */
function rework_pending_where(): ?string
{
    $f = rework_is_foreman(); $s = rework_is_supervisor();
    if ($f && $s) return '(t.foreman_at IS NULL OR t.supervisor_at IS NULL)';
    if ($f) return 't.foreman_at IS NULL';
    if ($s) return '(t.foreman_at IS NOT NULL AND t.supervisor_at IS NULL)';
    return null;
}

/** Remarks / notes as safe HTML, one line per point. */
function rework_text_html(?string $s): string
{
    return nl2br(htmlspecialchars(trim((string)$s)), false);
}

function rework_date_id(?string $d): string
{
    return $d ? date('d/m/Y', strtotime($d)) : '-';
}

function rework_dt_id(?string $d): string
{
    return $d ? date('d/m/Y H:i', strtotime($d)) : '-';
}
