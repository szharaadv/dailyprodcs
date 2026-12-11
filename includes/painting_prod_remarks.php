<?php
/**
 * Painting Report Remarks: one free-text box per report
 * (t_painting_prod_header.remarks), each point on its own line starting "- ".
 * Reports saved before that column existed kept their remarks per line
 * (t_painting_prod_line.keterangan); those are shown as points instead.
 */
function pprod_remarks(?array $header, array $lines = []): string
{
    $txt = trim((string)($header['remarks'] ?? ''));
    if ($txt !== '') return $txt;
    $pts = [];
    foreach ($lines as $l) {
        $k = trim((string)($l['keterangan'] ?? ''));
        if ($k !== '') $pts[] = '- ' . $k;
    }
    return implode("\n", $pts);
}

/** Remarks as safe HTML: one line per point. */
function pprod_remarks_html(?array $header, array $lines = []): string
{
    return nl2br(htmlspecialchars(pprod_remarks($header, $lines)), false);
}
