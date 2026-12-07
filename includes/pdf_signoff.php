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

/** Ordered sign-off boxes for a checksheet type: slot + box title + role label. */
function signoff_boxes(string $type): array
{
    // FO Pump: filler (Operator) -> Foreman as final approver.
    $operatorForeman = [
        ['slot' => 'filler',  'title' => 'Dibuat oleh',   'role' => 'Operator'],
        ['slot' => 'foreman', 'title' => 'Disetujui oleh', 'role' => 'Foreman'],
    ];
    // Painting & Assembling: Foreman -> Supervisor (the filler is not a signer).
    $foremanSupervisor = [
        ['slot' => 'foreman',    'title' => 'Diperiksa oleh', 'role' => 'Foreman'],
        ['slot' => 'supervisor', 'title' => 'Disetujui oleh', 'role' => 'Supervisor'],
    ];

    switch ($type) {
        case 'fopump':
        case 'fopump_check':
        case 'fopump_test':
        case 'fopump_reject':
            return $operatorForeman;
        default: // painting, painting_prod, paint_viscosity, washing, assy, 3s3t
            return $foremanSupervisor;
    }
}

/** Fetch the signer names/times for one header and render the footer HTML. */
function signoff_footer_html(PDO $pdo, string $type, int $headerId): string
{
    $cfg = signoff_types()[$type] ?? null;
    if (!$cfg) return _signoff_footer_markup($type, []);

    if ($headerId > 0) {
        $sql = "SELECT h.checker_at, h.foreman_at, h.supervisor_at,
                       cc.name AS filler_name, ff.name AS foreman_name, ss.name AS supervisor_name
                FROM {$cfg['table']} h
                LEFT JOIN m_user cc ON cc.id = h.{$cfg['checker_col']}
                LEFT JOIN m_user ff ON ff.id = h.foreman_id
                LEFT JOIN m_user ss ON ss.id = h.supervisor_id
                WHERE h.id = ?";
        $st = $pdo->prepare($sql);
        $st->execute([$headerId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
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
    $boxes = signoff_boxes($type);
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

    $cells = '';
    $anyApproved = false;
    $lastIdx = count($boxes) - 1;
    foreach ($boxes as $i => $b) {
        [$name, $at] = _signoff_slot_value($b['slot'], $row);
        $signed = !empty($at);
        if ($signed && $i === $lastIdx) $anyApproved = true;

        $inner = '<div style="font-weight:700;font-size:11px;margin-bottom:6px;">' . $esc($b['title']) . ',</div>';
        if ($signed) {
            $pill = '<div style="display:inline-block;background:#e8f7ee;color:#1f7a3d;border:1px solid #bfe6cd;'
                  . 'font-size:9.5px;font-weight:700;padding:2px 8px;border-radius:9px;">&#10003; Ditandatangani digital</div>';
            $inner .= $pill
                . '<div style="font-weight:700;font-size:12px;margin-top:6px;">' . $esc($name ?: '-') . '</div>'
                . '<div style="font-size:9.5px;color:#666;margin-top:1px;">' . $esc($b['role']) . ' &middot; ' . $esc(signoff_time($at)) . '</div>';
        } else {
            $inner .= '<div style="margin-top:40px;border-top:1px solid #333;padding-top:4px;min-width:170px;">'
                . '(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>'
                . '<div style="font-size:9.5px;color:#999;margin-top:2px;">Menunggu ' . $esc($b['role']) . '</div>';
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
