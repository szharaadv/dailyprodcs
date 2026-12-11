<?php
/**
 * Digital sign-off footer for the PDF exports.
 *
 * Pulls the already-recorded Checker/Foreman/Supervisor sign-off (names +
 * timestamps from each header's *_id / *_at columns, see includes/signoff.php)
 * and renders it as an e-signature block, so an exported sheet shows it was
 * digitally checked & approved instead of blank "(   )" boxes.
 *
 * Which boxes appear is per approval chain (confirmed with the business):
 *   - Painting group    : Foreman  -> Supervisor
 *   - Assembling group  : Foreman  -> Supervisor
 *   - FO Pump group     : Operator -> Foreman   (Foreman is the final approver)
 *
 * All styling is inlined so it renders identically whether the export uses the
 * shared wrapper (includes/pdf_report.php) or a standalone page (torque/painting).
 */
require_once __DIR__ . '/signoff.php';

/**
 * Ordered sign-off boxes for a checksheet type, given who filled it.
 *
 * FO Pump group: Operator (filler) -> Foreman (final approver), regardless of title.
 *
 * Painting & Assembling group: the person who fills ("Checked by") IS the approver
 * at their own level, so it depends on the filler's job title:
 *   - Supervisor filler  -> ONE box: "Disetujui oleh (Supervisor)" = the filler, and
 *     the sheet is approved by that single signature (no separate Supervisor stage).
 *   - otherwise (Foreman/other) -> "Diperiksa oleh (Foreman)" = the filler, then a
 *     separate "Disetujui oleh (Supervisor)" stage.
 */
function signoff_chain(string $type, ?string $fillerTitle = null): array
{
    // FO Pump: filler (Operator) -> Foreman as final approver.
    if (in_array($type, ['fopump', 'fopump_check', 'fopump_test', 'fopump_reject'], true)) {
        return [
            ['slot' => 'filler',  'title' => 'Dibuat oleh',   'role' => 'Operator'],
            ['slot' => 'foreman', 'title' => 'Disetujui oleh', 'role' => 'Foreman'],
        ];
    }

    // Painting & Assembling: a Supervisor filler approves with a single signature.
    if (strcasecmp((string)$fillerTitle, 'Supervisor') === 0) {
        return [
            ['slot' => 'filler', 'title' => 'Disetujui oleh', 'role' => 'Supervisor'],
        ];
    }

    // Filler shown as Foreman; the Supervisor approves separately.
    return [
        ['slot' => 'filler',     'title' => 'Diperiksa oleh', 'role' => 'Foreman'],
        ['slot' => 'supervisor', 'title' => 'Disetujui oleh', 'role' => 'Supervisor'],
    ];
}

/** Back-compat wrapper: boxes without knowing the filler's title. */
function signoff_boxes(string $type): array
{
    return signoff_chain($type, null);
}

/** Fetch the signer names/times for one header and render the footer HTML. */
function signoff_footer_html(PDO $pdo, string $type, int $headerId): string
{
    $cfg = signoff_types()[$type] ?? null;
    if (!$cfg) return _signoff_footer_markup($type, []);

    if ($headerId > 0) {
        // Daily/ongoing sheets only exist once the filler submits them, so a
        // submitted sheet with a filler but no checker_at (e.g. rows imported in
        // bulk before checker_at was recorded) still counts as signed by the
        // filler — at the sheet's created_at. Monthly grids keep checker_at as
        // the real "finalized" gate, so no fallback there.
        $period = $cfg['period'] ?? 'daily';
        $checkerAtExpr = $period === 'monthly'
            ? 'h.checker_at'
            : "COALESCE(h.checker_at, IF(h.status = 'submitted' AND h.{$cfg['checker_col']} IS NOT NULL, h.created_at, NULL))";
        $sql = "SELECT $checkerAtExpr AS checker_at, h.foreman_at, h.supervisor_at,
                       cc.name AS filler_name, cc.title AS filler_title,
                       ff.name AS foreman_name, ss.name AS supervisor_name
                FROM {$cfg['table']} h
                LEFT JOIN m_user cc ON cc.id = h.{$cfg['checker_col']}
                LEFT JOIN m_user ff ON ff.id = h.foreman_id
                LEFT JOIN m_user ss ON ss.id = h.supervisor_id
                WHERE h.id = ?";
        $st = $pdo->prepare($sql);
        $st->execute([$headerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        // An approval signed before the month was complete doesn't count yet.
        if (!empty($row['supervisor_at']) && signoff_month_blocker($pdo, $type, $headerId) !== null) {
            $row['supervisor_at'] = null;
        }
    } else {
        $row = [];
    }
    return _signoff_footer_markup($type, $row);
}

/** Slot -> [name, signed-at] from a fetched header row. */
function _signoff_slot_value(string $slot, array $row): array
{
    switch ($slot) {
        case 'filler':     return [$row['filler_name']     ?? null, $row['checker_at']    ?? null];
        case 'foreman':    return [$row['foreman_name']    ?? null, $row['foreman_at']    ?? null];
        case 'supervisor': return [$row['supervisor_name'] ?? null, $row['supervisor_at'] ?? null];
    }
    return [null, null];
}

/** Build the footer markup (fully inlined styles, print-color-adjust safe). */
function _signoff_footer_markup(string $type, array $row): string
{
    $items = [];
    foreach (signoff_chain($type, $row['filler_title'] ?? null) as $b) {
        [$name, $at] = _signoff_slot_value($b['slot'], $row);
        $items[] = ['title' => $b['title'], 'role' => $b['role'], 'name' => $name, 'at' => $at];
    }
    return _signoff_cells_html($items);
}

/**
 * Render a footer from an explicit list of signer cells.
 *   $items: ordered [ ['title','role','name','at'], ... ]
 * A cell counts as signed when it has both a name and an at-time. Shared by the
 * workflow footer (per-role *_at) and the recorded footer (ids + created_at).
 */
function _signoff_cells_html(array $items): string
{
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

    $cells = '';
    $anyApproved = false;
    $lastIdx = count($items) - 1;
    foreach ($items as $i => $it) {
        $name = $it['name'] ?? null;
        $at   = $it['at'] ?? null;
        $signed = !empty($at) && !empty($name);
        if ($signed && $i === $lastIdx) $anyApproved = true;

        $inner = '<div style="font-weight:700;font-size:11px;margin-bottom:6px;">' . $esc($it['title']) . ',</div>';
        if ($signed) {
            $pill = '<div style="display:inline-block;background:#e8f7ee;color:#1f7a3d;border:1px solid #bfe6cd;'
                  . 'font-size:9.5px;font-weight:700;padding:2px 8px;border-radius:9px;">&#10003; Ditandatangani digital</div>';
            // Name + role only — the signed date/time is intentionally not shown
            // on the PDF for now (the real timestamp is still stored in the DB).
            $inner .= $pill
                . '<div style="font-weight:700;font-size:12px;margin-top:6px;">' . $esc($name ?: '-') . '</div>'
                . '<div style="font-size:9.5px;color:#666;margin-top:1px;">' . $esc($it['role']) . '</div>';
        } else {
            $inner .= '<div style="margin-top:40px;border-top:1px solid #333;padding-top:4px;min-width:170px;">'
                . '(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>'
                . '<div style="font-size:9.5px;color:#999;margin-top:2px;">Menunggu ' . $esc($it['role']) . '</div>';
        }
        $cells .= '<div style="text-align:center;min-width:180px;">' . $inner . '</div>';
    }

    $note = $anyApproved
        ? '<div style="margin-top:14px;padding-top:8px;border-top:1px dashed #cfcfcf;text-align:center;'
          . 'font-size:9px;color:#888;">Dokumen disahkan secara elektronik melalui sistem Daily Production Checksheet '
          . '&middot; tidak memerlukan tanda tangan basah</div>'
        : '';

    return '<div style="display:flex;justify-content:space-around;margin-top:28px;">' . $cells . '</div>' . $note;
}

/**
 * Sign-off footer for header tables that record the signer *ids* but have no
 * per-role *_at timestamps (Bake Oven, Jig). The signer was recorded when the
 * sheet was submitted, so the single header created_at is used as the sign time
 * for every recorded signer.
 *
 *   $chain: ordered [ ['col' => 'foreman_id', 'title' => 'Diperiksa oleh', 'role' => 'Foreman'], ... ]
 */
function signoff_footer_recorded_html(PDO $pdo, string $table, array $chain, int $headerId, ?string $gateType = null): string
{
    // A month that is not fully filled yet has no valid Supervisor approval.
    $blocked = $gateType !== null && $headerId > 0 && signoff_month_blocker($pdo, $gateType, $headerId) !== null;
    $row = [];
    if ($headerId > 0 && $chain) {
        $selects = ['h.created_at'];
        $joins = '';
        foreach ($chain as $i => $c) {
            $a = 'u' . $i;
            $selects[] = "$a.name AS name$i";
            $joins .= " LEFT JOIN m_user $a ON $a.id = h." . $c['col'];
        }
        $sql = 'SELECT ' . implode(', ', $selects) . " FROM $table h$joins WHERE h.id = ?";
        $st = $pdo->prepare($sql);
        $st->execute([$headerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $createdAt = $row['created_at'] ?? null;
    $items = [];
    foreach ($chain as $i => $c) {
        $name = $row['name' . $i] ?? null;
        if ($blocked && $c['col'] === 'supervisor_id') $name = null;
        $items[] = [
            'title' => $c['title'],
            'role'  => $c['role'],
            'name'  => $name,
            // Recorded signers are "signed" at submission time.
            'at'    => $name ? $createdAt : null,
        ];
    }
    return _signoff_cells_html($items);
}
