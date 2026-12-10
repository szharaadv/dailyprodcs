<?php
/**
 * Today's check sheet status block: "N not filled today" summary with chips,
 * then one list per department / group with a Filled / Not filled pill per
 * sheet. Shared by Home (index.php) and dashboard.php.
 *
 * Expects $sections (from dashboard_sections()) and optionally $base_url.
 */
require_once __DIR__ . '/dashboard.php';

$__base = $base_url ?? '';
$__missing = array_values(array_filter($sections, fn($s) => $s['state'] === 'missing'));

// Group by group_label (e.g. FO Pump) when set, else by department — so a
// grouped product line reads as its own section, not buried under its department.
$__byDept = [];
foreach ($sections as $s) {
    $__byDept[!empty($s['group_label']) ? $s['group_label'] : $s['dept_name']][] = $s;
}

$__stateMeta = [
    'missing'  => ['label' => 'Not filled', 'cls' => 'ds-pill-missing'],
    'filled'   => ['label' => 'Filled',     'cls' => 'ds-pill-filled'],
    'optional' => ['label' => 'As needed',  'cls' => 'ds-pill-optional'],
    'off'      => ['label' => 'Off day',    'cls' => 'ds-pill-off'],
];
$__href = fn($s) => $__base . $s['route'] . '?department_id=' . (int)$s['department_id'];
?>
<div class="ds-summary">
    <div class="ds-summary-main <?= count($__missing) ? 'ds-summary-warn' : 'ds-summary-ok' ?>">
        <div class="ds-summary-num"><?= count($__missing) ?></div>
        <div class="ds-summary-text">
            <?= count($__missing) ? 'check sheet(s) not filled today' : 'All required check sheets are done 🎉' ?>
        </div>
    </div>
    <?php if ($__missing): ?>
    <div class="ds-summary-list">
        <?php foreach ($__missing as $s): ?>
            <a class="ds-chip" href="<?= htmlspecialchars($__href($s)) ?>"><?= htmlspecialchars($s['name']) ?> &rarr;</a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php foreach ($__byDept as $deptName => $rows): ?>
<div class="ds-group">
    <div class="ds-group-title"><?= htmlspecialchars($deptName) ?></div>
    <div class="ds-list">
        <?php foreach ($rows as $s): $meta = $__stateMeta[$s['state']]; ?>
        <a class="ds-row ds-row-<?= $s['state'] ?>" href="<?= htmlspecialchars($__href($s)) ?>">
            <div class="ds-row-main">
                <div class="ds-row-name"><?= htmlspecialchars($s['name']) ?></div>
                <div class="ds-row-freq"><?= htmlspecialchars(dashboard_freq_label($s['freq'])) ?></div>
            </div>
            <span class="ds-pill <?= $meta['cls'] ?>"><?= htmlspecialchars($meta['label']) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<p class="import-hint" style="margin-top:16px;font-size:12px;color:var(--fg-3);">
    "As needed" = not required every day (e.g. only when there's data).
    <?php if (is_admin()): ?>Set which are required in <a href="<?= $__base ?>admin/dashboard_settings.php">Dashboard Settings</a>.<?php endif; ?>
</p>
