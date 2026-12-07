<?php
/**
 * Renders the "Export PDF" control (Bulanan + Harian) for a checksheet section.
 * Before include, set:
 *   $export_route  - the section route (e.g. 'washing_list.php')
 *   $export_dept   - department id
 *
 * Every checksheet maps to a print-to-PDF endpoint; [endpoint, hasDaily].
 * hasDaily=false for sheets with no daily dimension (weekly 3S-3T, monthly reject).
 * (The old Excel .xls export via export_checksheet.php has been retired.)
 *
 * Optional flags before include:
 *   $export_hide_daily = true  -> render only "Export Bulanan" in this bar
 *                                 (use when each date row carries its own daily
 *                                 export via cs_daily_export_url()).
 */
if (!function_exists('cs_export_pdf_map')) {
    /** Single source of truth: route => [pdf endpoint, hasDaily]. */
    function cs_export_pdf_map(): array
    {
        return [
            'painting_list.php'        => ['export_painting_pdf.php', true],
            'assembly_list.php'        => ['export_torque_pdf.php', true],
            'painting_prod_list.php'   => ['export_painting_prod_pdf.php', true],
            'bakeoven_list.php'        => ['export_bakeoven_pdf.php', true],
            'paint_viscosity_list.php' => ['export_paint_viscosity_pdf.php', true],
            '3s3t_list.php'            => ['export_3s3t_pdf.php', false],   // weekly audit: monthly only
            'washing_list.php'         => ['export_washing_pdf.php', true],
            'sub_assembly_list.php'    => ['export_jig_pdf.php', true],
            'fopump_list.php'          => ['export_fopump_pdf.php', true],
            'fopump_check_list.php'    => ['export_fopump_check_pdf.php', true],
            'fopump_test_list.php'     => ['export_fopump_test_pdf.php', true],
            'fopump_reject_list.php'   => ['export_fopump_reject_pdf.php', false], // monthly tally only
        ];
    }

    /** Resolve the active section id for a route+department. */
    function cs_export_section_id(PDO $pdo, string $route, int $deptId): int
    {
        $st = $pdo->prepare('SELECT id FROM m_checksheet_section WHERE route = ? AND department_id = ? AND is_active = 1 LIMIT 1');
        $st->execute([$route, $deptId]);
        return (int)$st->fetchColumn();
    }

    /**
     * Build the "Export Harian" URL for one specific date, or null if the route
     * has no daily export / no active section. $back = page to return to.
     */
    function cs_daily_export_url(PDO $pdo, string $route, int $deptId, string $date, string $back = ''): ?string
    {
        $map = cs_export_pdf_map();
        if (!isset($map[$route])) return null;
        [$endpoint, $hasDaily] = $map[$route];
        if (!$hasDaily) return null;
        $sid = cs_export_section_id($pdo, $route, $deptId);
        if (!$sid) return null;
        $q = ['section_id' => $sid, 'mode' => 'daily', 'date' => $date, 'print' => 1];
        if ($back !== '') $q['back'] = $back;
        return $endpoint . '?' . http_build_query($q);
    }
}

if (!empty($export_route) && !empty($export_dept)) {
    $__sid = cs_export_section_id($pdo, $export_route, (int)$export_dept);

    $__pdfMap = cs_export_pdf_map();

    if ($__sid && isset($__pdfMap[$export_route])) {
        [$__pdfEndpoint, $__pdfHasDaily] = $__pdfMap[$export_route];
        $__m = max(1, min(12, (int)($_GET['month'] ?? date('n'))));
        $__y = (int)($_GET['year'] ?? date('Y'));
        $__names = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        // Merge the monthly export with the page's own filter bar so Month/Year
        // aren't duplicated. The page sets $export_period_from_filter to:
        //   'both' -> page filters by Month + Year   (hide both pickers here)
        //   'year' -> page filters by Year only      (hide Year, keep Month picker)
        //   (unset/false) -> page has no period filter (keep both pickers)
        $__mode = $export_period_from_filter ?? false;
        if ($__mode === true) $__mode = 'both';
        $__hideMonth = ($__mode === 'both');
        $__hideYear  = ($__mode === 'both' || $__mode === 'year');
        // Default the daily date to a day that actually HAS a filled checksheet
        // in the selected period — the latest submitted record's date — so Export
        // Harian never points at an empty day. Falls back to the 1st of the month
        // (or today for the current month) when no record / unknown table.
        $__dailyDefault = ($__m === (int)date('n') && $__y === (int)date('Y'))
            ? date('Y-m-d') : sprintf('%04d-%02d-01', $__y, $__m);
        // route => [header table, date expression] for the daily record sheets.
        $__dailyMap = [
            'painting_list.php'      => ['t_checksheet_header', 'tanggal'],
            'assembly_list.php'      => ['t_assy_header', 'tanggal'],
            'fopump_list.php'        => ['t_fopump_header', 'tanggal'],
            'painting_prod_list.php' => ['t_painting_prod_header', 'tanggal'],
            'fopump_check_list.php'  => ['t_fopump_check_header', 'tanggal'],
            'fopump_test_list.php'   => ['t_fopump_test_header', 'DATE(created_at)'],
        ];
        if (isset($__dailyMap[$export_route])) {
            [$__dTbl, $__dCol] = $__dailyMap[$export_route];
            try {
                $__dq = $pdo->prepare(
                    "SELECT MAX($__dCol) FROM $__dTbl
                     WHERE department_id = ? AND status = 'submitted'
                       AND YEAR($__dCol) = ? AND MONTH($__dCol) = ?"
                );
                $__dq->execute([(int)$export_dept, $__y, $__m]);
                $__latest = $__dq->fetchColumn();
                if ($__latest) $__dailyDefault = $__latest;
            } catch (Throwable $__e) { /* keep fallback */ }
        }

        // Where "Kembali" on the PDF should return to: the page that launched the
        // export (restoring its filter query), not a hard-coded guess. The export
        // opens in a new tab (target=_blank) so history.back() is unavailable.
        $__backSelf = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $__backQs   = $_SERVER['QUERY_STRING'] ?? '';
        $__back     = $__backSelf !== '' ? $__backSelf . ($__backQs !== '' ? '?' . $__backQs : '') : '';

        $__monthOptions = '';
        for ($i = 1; $i <= 12; $i++) {
            $__monthOptions .= '<option value="' . $i . '"' . ($i === $__m ? ' selected' : '') . '>' . $__names[$i] . '</option>';
        }
        $__yearOptions = '';
        for ($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++) {
            $__yearOptions .= '<option value="' . $y . '"' . ($y === $__y ? ' selected' : '') . '>' . $y . '</option>';
        }
        ?>
        <div class="export-bar">
            <div class="export-bar-title">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <span>Export PDF</span>
            </div>
            <form action="<?= $__pdfEndpoint ?>" method="get" target="_blank" class="export-bar-form">
                <input type="hidden" name="section_id" value="<?= $__sid ?>">
                <input type="hidden" name="mode" value="monthly">
                <input type="hidden" name="print" value="1">
                <?php if ($__back !== ''): ?><input type="hidden" name="back" value="<?= htmlspecialchars($__back, ENT_QUOTES) ?>"><?php endif; ?>
                <?php $__chip = 'display:inline-block;padding:7px 12px;background:#f3eceb;border:1px solid #e3d3d1;border-radius:7px;font-weight:700;color:#7a2f27;white-space:nowrap;'; ?>
                <?php if ($__hideMonth && $__hideYear): ?>
                    <input type="hidden" name="month" value="<?= $__m ?>">
                    <input type="hidden" name="year" value="<?= $__y ?>">
                    <span class="export-field"><span>Periode</span><span class="export-period-chip" style="<?= $__chip ?>"><?= $__names[$__m] . ' ' . $__y ?></span></span>
                <?php else: ?>
                    <?php if ($__hideMonth): ?>
                        <input type="hidden" name="month" value="<?= $__m ?>">
                    <?php else: ?>
                        <label class="export-field"><span>Bulan</span><select name="month" class="export-select"><?= $__monthOptions ?></select></label>
                    <?php endif; ?>
                    <?php if ($__hideYear): ?>
                        <input type="hidden" name="year" value="<?= $__y ?>">
                        <span class="export-field"><span>Tahun</span><span class="export-period-chip" style="<?= $__chip ?>"><?= $__y ?></span></span>
                    <?php else: ?>
                        <label class="export-field"><span>Tahun</span><select name="year" class="export-select"><?= $__yearOptions ?></select></label>
                    <?php endif; ?>
                <?php endif; ?>
                <button type="submit" class="btn export-btn">Export Bulanan</button>
            </form>
            <?php if ($__pdfHasDaily && empty($export_hide_daily)): ?>
            <form action="<?= $__pdfEndpoint ?>" method="get" target="_blank" class="export-bar-form export-bar-form-alt">
                <input type="hidden" name="section_id" value="<?= $__sid ?>">
                <input type="hidden" name="mode" value="daily">
                <input type="hidden" name="print" value="1">
                <?php if ($__back !== ''): ?><input type="hidden" name="back" value="<?= htmlspecialchars($__back, ENT_QUOTES) ?>"><?php endif; ?>
                <label class="export-field"><span>Tanggal</span><input type="date" name="date" value="<?= $__dailyDefault ?>" class="export-select"></label>
                <button type="submit" class="btn btn-secondary export-btn">Export Harian</button>
            </form>
            <?php endif; ?>
        </div>
        <?php
    }
}
