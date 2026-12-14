<?php
/**
 * Shared branded print-to-PDF report wrapper for checksheet exports.
 *
 * House style matches export_torque_pdf.php / export_painting_pdf.php: a logo +
 * doc-box header, dark banner(s), green-header data tables, and an A4 print
 * layout. Each export_<name>_pdf.php builds its "pages" (HTML bodies) and hands
 * them to pdf_render().
 */
require_once __DIR__ . '/auth.php';

/** Logo as a data URI (works in the browser's print-to-PDF). '' if none. */
function pdf_logo_data_uri(): string
{
    foreach (['logo.png', 'yanmar-seeklogo.png'] as $f) {
        $p = dirname(__DIR__) . '/assets/img/' . $f;
        if (is_file($p)) return 'data:image/png;base64,' . base64_encode(file_get_contents($p));
    }
    return '';
}

/** Doc-box metadata off the section row, with fallbacks. */
function pdf_doc_meta(array $section, string $titleFallback): array
{
    return [
        'title' => trim((string)($section['doc_title'] ?? '')) ?: $titleFallback,
        'no'    => trim((string)($section['doc_no'] ?? '')) ?: '-',
        'rev'   => ($section['doc_rev'] ?? '') !== '' ? $section['doc_rev'] : '0',
        'date'  => trim((string)($section['doc_date'] ?? '')) ?: '-',
    ];
}

function pdf_e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

/**
 * Render the whole report document and exit.
 *
 * @param array $o {
 *   title:        string  browser-tab title
 *   orientation:  'portrait'|'landscape'
 *   meta:         array   from pdf_doc_meta()
 *   logo:         string  from pdf_logo_data_uri()
 *   backHref:     string  "Kembali" link
 *   toolbarLabel: string  print-button suffix (e.g. "Bulan : November 2026 (3 page)")
 *   autoprint:    bool    open the print dialog on load
 *   emptyText:    string  shown when there are no pages
 *   pages:        array[] each: ['period'=>, 'pageNo'=>, 'total'=>, 'body'=>html]
 * }
 */
function pdf_render(array $o): void
{
    $orientation = ($o['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
    $meta  = $o['meta'];
    $logo  = $o['logo'] ?? '';
    $pages = $o['pages'] ?? [];
    $pageW = $orientation === 'landscape' ? '297mm' : '210mm';
    $pageH = $orientation === 'landscape' ? '200mm' : '296mm';
    // "Kembali" target: prefer the ?back= page the export was launched from
    // (so it returns exactly where the user came from, filter preserved). Only
    // accept a safe same-directory relative *.php link to avoid open redirects.
    $backHref = $o['backHref'] ?? 'index.php';
    $reqBack  = (string)($_GET['back'] ?? '');
    if ($reqBack !== '' && preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_%=&.\-]*)?$/', $reqBack)) {
        $backHref = $reqBack;
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= pdf_e($o['title'] ?? 'Check Sheet Report') ?></title>
<style>
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: Calibri, "Segoe UI", Arial, sans-serif; margin: 0; background: #edeef0; color: #111; font-size: 11px; }
    .toolbar { position: sticky; top: 0; z-index: 5; display: flex; gap: 10px; justify-content: center;
        padding: 12px; background: #fff; border-bottom: 1px solid #e3e3e6; }
    .toolbar .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid transparent; font-size: 14px; cursor: pointer; text-decoration: none; }
    .btn-print { background: #9a342c; color: #fff; }
    .btn-back { background: #fff; color: #333; border-color: #d0d0d4; }

    .page { width: <?= $pageW ?>; min-height: <?= $pageH ?>; background: #fff; margin: 16px auto; padding: 12mm 10mm;
        box-shadow: 0 1px 4px rgba(0,0,0,.12); }
    table { border-collapse: collapse; width: 100%; }

    .head td { border: 1px solid #000; padding: 4px 6px; vertical-align: middle; }
    .head .logo { width: 96px; text-align: center; }
    .head .logo img { max-width: 88px; max-height: 44px; }
    .head .title { text-align: center; font-size: 16px; font-weight: 800; }
    .head .month { text-align: center; font-size: 11px; font-weight: 700; }
    .head .dl { font-weight: 700; white-space: nowrap; width: 70px; }
    .head .dv { width: 150px; }

    .banner { background: #2c3e50; color: #fff; font-weight: 700; padding: 6px 8px; margin-top: 12px; font-size: 11px; }
    /* Banner as label/value boxes (e.g. FO Pump Check): one box per field, no mid-line wrap. */
    .banner.banner-grid { display: flex; padding: 0; }
    .banner-grid .bi { flex: 1 1 auto; padding: 4px 10px; border-left: 1px solid rgba(255,255,255,.18); white-space: nowrap; }
    .banner-grid .bi:first-child { border-left: 0; }
    .banner-grid .bi small { display: block; font-size: 8px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #aebccb; }
    .banner-grid .bi b { display: block; font-size: 11.5px; }

    .data { margin-top: 0; }
    .data th { background: #1a9e7a; color: #fff; border: 1px solid #148f6e; padding: 5px 6px; font-size: 10.5px; }
    .data td { border: 1px solid #bfbfbf; padding: 3px 6px; }
    .data td.c { text-align: center; }
    .data td.ok { background: #e8f7ee; color: #1f7a3d; font-weight: 700; text-align: center; }
    .data td.ng { background: #fdecea; color: #c0392b; font-weight: 700; text-align: center; }

    /* Wide monthly matrix (items down, days/weeks across). */
    .grid th { background: #1a9e7a; color: #fff; border: 1px solid #148f6e; padding: 3px 4px; font-size: 9px; }
    .grid td { border: 1px solid #bfbfbf; padding: 2px 3px; font-size: 9px; }
    .grid td.c { text-align: center; }
    .grid td.lbl { white-space: nowrap; }
    .grid td.ok { background: #e8f7ee; color: #1f7a3d; font-weight: 700; text-align: center; }
    .grid td.ng { background: #fdecea; color: #c0392b; font-weight: 700; text-align: center; }

    .summary { background: #f2f2f2; font-style: italic; padding: 5px 8px; border: 1px solid #bfbfbf; border-top: none; font-size: 10.5px; }
    .signs { display: flex; justify-content: space-around; margin-top: 30px; }
    .signs .box { text-align: center; font-weight: 700; }
    .signs .line { margin-top: 46px; border-top: 1px solid #333; padding-top: 4px; min-width: 170px; }
    .empty { padding: 40px; text-align: center; color: #888; }

    @media print {
        body { background: #fff; }
        .toolbar { display: none; }
        /* Page margin 0 leaves the browser no room for its own header/footer
           (URL, date, "1/7"); the paper margin lives on .page instead, cloned
           onto every printed page when a sheet runs over one page. */
        .page { width: auto; min-height: auto; margin: 0; padding: 12mm 10mm; box-shadow: none; page-break-after: always;
                -webkit-box-decoration-break: clone; box-decoration-break: clone; }
        .page:last-child { page-break-after: auto; }
        @page { size: A4 <?= $orientation ?>; margin: 0; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <a class="btn btn-back" href="<?= pdf_e($backHref) ?>">&larr; Kembali</a>
    <button class="btn btn-print" onclick="window.print()">&#128424; Cetak / Simpan PDF<?= isset($o['toolbarLabel']) ? ' — ' . pdf_e($o['toolbarLabel']) : '' ?></button>
</div>

<?php if (!$pages): ?>
    <div class="page"><div class="empty"><?= pdf_e($o['emptyText'] ?? 'Tidak ada data.') ?></div></div>
<?php endif; ?>

<?php foreach ($pages as $p): ?>
<div class="page">
    <table class="head">
        <tr>
            <td rowspan="4" class="logo"><?= $logo ? '<img src="' . $logo . '" alt="logo">' : '' ?></td>
            <td colspan="3" rowspan="2" class="title"><?= pdf_e($meta['title']) ?></td>
            <td class="dl">No. Doc</td><td class="dv"><?= pdf_e($meta['no']) ?></td>
        </tr>
        <tr><td class="dl">Revision</td><td class="dv"><?= pdf_e($meta['rev']) ?></td></tr>
        <tr>
            <td colspan="3" rowspan="2" class="month"><?= strtoupper(pdf_e($p['period'])) ?></td>
            <td class="dl">Date</td><td class="dv"><?= pdf_e($meta['date']) ?></td>
        </tr>
        <tr><td class="dl">Page</td><td class="dv"><?= (int)($p['pageNo'] ?? 1) ?> / <?= (int)($p['total'] ?? 1) ?></td></tr>
    </table>
    <?= $p['body'] ?>
</div>
<?php endforeach; ?>

<?php if (!empty($o['autoprint']) && $pages): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
<?php
    exit;
}
