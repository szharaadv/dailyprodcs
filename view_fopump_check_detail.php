<?php
/**
 * FO Pump — Check Sheet: one day's results shown inside the app (not the
 * print report). One card per model checked that day: Model / FOP Code /
 * Part No / Prod. Date Code / Checker, the item × sample grid with NG cells
 * marked, and the Operator → Foreman sign-off. Export PDF opens the report.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/signoff.php';
require_once __DIR__ . '/includes/export_builders.php'; // _x_isng, fopump_check_standard
require_login();
$pdo = get_db();

$section = $pdo->query("SELECT * FROM m_checksheet_section WHERE route='fopump_check_list.php' AND is_active=1 ORDER BY id LIMIT 1")->fetch();
$department_id = (int)($section['department_id'] ?? 0);

$date = (string)($_GET['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
    header('Location: view_fopump_check_checksheets.php');
    exit;
}

$hq = $pdo->prepare(
    "SELECT h.*, m.name AS model_name, m.fop_code, m.part_no,
            ck.name AS checker_name, fo.name AS foreman_name
     FROM t_fopump_check_header h
     JOIN m_fopump_check_model m ON m.id = h.model_id
     LEFT JOIN m_user ck ON ck.id = h.checker_id
     LEFT JOIN m_user fo ON fo.id = h.foreman_id
     WHERE h.department_id = ? AND h.status = 'submitted' AND h.tanggal = ?
     ORDER BY m.sort_order, m.id"
);
$hq->execute([$department_id, $date]);
$records = $hq->fetchAll();

$items = $pdo->query("SELECT id, checking_item, standard, standard_source FROM m_fopump_check_item WHERE model_id IS NULL AND is_active=1 ORDER BY sort_order, id")->fetchAll();
$isNg = fn($v) => $v === 'FALSE' || _x_isng($v);

$totalNg = 0;
foreach ($records as &$r) {
    $sq = $pdo->prepare('SELECT id, sample_no FROM t_fopump_check_sample WHERE header_id = ? ORDER BY sort_order, id');
    $sq->execute([$r['id']]);
    $r['samples'] = $sq->fetchAll();
    $vq = $pdo->prepare('SELECT checklist_item_id, sample_id, actual_result FROM t_fopump_check_detail WHERE header_id = ?');
    $vq->execute([$r['id']]);
    $r['vals'] = [];
    $r['ng'] = 0;
    foreach ($vq->fetchAll() as $d) {
        $v = trim((string)$d['actual_result']);
        $r['vals'][$d['checklist_item_id'] . '-' . $d['sample_id']] = $v;
        if ($isNg($v)) $r['ng']++;
    }
    $totalNg += $r['ng'];
}
unset($r);

// Prev / next day that has a submitted check.
$nav = $pdo->prepare("SELECT MAX(tanggal) FROM t_fopump_check_header WHERE department_id=? AND status='submitted' AND tanggal < ?");
$nav->execute([$department_id, $date]);
$prevDay = $nav->fetchColumn() ?: null;
$nav = $pdo->prepare("SELECT MIN(tanggal) FROM t_fopump_check_header WHERE department_id=? AND status='submitted' AND tanggal > ?");
$nav->execute([$department_id, $date]);
$nextDay = $nav->fetchColumn() ?: null;

$back = isset($_GET['back']) && $_GET['back'] !== '' ? (string)$_GET['back'] : http_build_query(['month' => (int)date('n', strtotime($date)), 'year' => (int)date('Y', strtotime($date))]);
$backHref = 'view_fopump_check_checksheets.php?' . $back;
$backQ = '&back=' . urlencode($back);

$hariNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulanNames = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$ts = strtotime($date);
$dateLabel = $hariNames[(int)date('w', $ts)] . ', ' . date('j', $ts) . ' ' . $bulanNames[(int)date('n', $ts)] . ' ' . date('Y', $ts);

$base_url = '';
$active_nav = 'view-checksheets';
$section_route = 'fopump_check_list.php';
$page_title = 'FO Pump Check · ' . date('d/m/Y', $ts);
$page_subtitle = $dateLabel . ' · ' . count($records) . ' model';
require __DIR__ . '/includes/app_top.php';
?>

<div class="checksheet-card">
    <div class="dept-context">
        <a href="<?= htmlspecialchars($backHref) ?>" class="dept-switch-link">&larr; Kembali ke daftar</a>
        <span class="detail-daynav">
            <?php if ($prevDay): ?><a class="dept-switch-link" href="view_fopump_check_detail.php?date=<?= $prevDay ?><?= $backQ ?>">&larr; Hari sebelumnya</a><?php else: ?><span class="dept-switch-link dept-switch-link-disabled">&larr; Hari sebelumnya</span><?php endif; ?>
            <?php if ($nextDay): ?><a class="dept-switch-link" href="view_fopump_check_detail.php?date=<?= $nextDay ?><?= $backQ ?>">Hari berikutnya &rarr;</a><?php else: ?><span class="dept-switch-link dept-switch-link-disabled">Hari berikutnya &rarr;</span><?php endif; ?>
        </span>
        <a href="export_fopump_check_pdf.php?date=<?= htmlspecialchars($date) ?>" target="_blank" class="dept-switch-link dept-switch-link-next">Export PDF &rarr;</a>
    </div>

    <div class="fopv-summary">
        <span class="fopv-date"><?= htmlspecialchars($dateLabel) ?></span>
        <span><?= count($records) ?> model · <?= array_sum(array_map(fn($r) => count($r['samples']), $records)) ?> sample</span>
        <?php if ($records): ?>
            <span class="cs-status <?= $totalNg ? 'cs-status-draft' : 'cs-status-submitted' ?>"><?= $totalNg ? $totalNg . ' NG' : 'All OK' ?></span>
        <?php endif; ?>
    </div>
</div>

<?php if (!$records): ?>
    <div class="empty-state">Tidak ada FO Pump Check yang sudah disubmit pada <?= htmlspecialchars($dateLabel) ?>.</div>
<?php endif; ?>

<?php foreach ($records as $r): $ov = signoff_overall($r, 'fopump_check'); ?>
<div class="checksheet-card fopv-card">
    <div class="fopv-head">
        <h2 class="fopv-model"><?= htmlspecialchars($r['model_name']) ?></h2>
        <?php if ($r['ng']): ?><span class="cs-status cs-status-draft"><?= $r['ng'] ?> NG</span><?php else: ?><span class="cs-status cs-status-submitted">All OK</span><?php endif; ?>
        <span class="signoff-badge <?= $ov['cls'] ?>"><?= htmlspecialchars($ov['label']) ?></span>
        <a class="dept-switch-link fopv-edit" href="fopump_check_list.php?department_id=<?= $department_id ?>&model_id=<?= (int)$r['model_id'] ?>">Buka check sheet &rarr;</a>
    </div>

    <div class="form-grid-top fopv-info">
        <div class="field-block"><label>Model</label><div class="static-value"><?= htmlspecialchars($r['model_name']) ?></div></div>
        <div class="field-block"><label>FOP Code</label><div class="static-value"><?= htmlspecialchars($r['fop_code'] ?: '-') ?></div></div>
        <div class="field-block"><label>Part No.</label><div class="static-value"><?= htmlspecialchars($r['part_no'] ?: '-') ?></div></div>
        <div class="field-block"><label>Prod. Date Code</label><div class="static-value"><?= htmlspecialchars($r['prod_date_code'] ?: '-') ?></div></div>
        <div class="field-block"><label>Checker</label><div class="static-value"><?= htmlspecialchars($r['checker_name'] ?: '-') ?></div></div>
    </div>

    <div class="table-wrap">
        <table class="fopump-check-table fopv-table">
            <thead>
                <tr>
                    <th style="width:40px">No</th>
                    <th class="fopv-item">Checking Item</th>
                    <th>Standard</th>
                    <?php foreach ($r['samples'] as $s): ?><th>No.<?= htmlspecialchars($s['sample_no']) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i => $it): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td class="fopv-item"><?= htmlspecialchars($it['checking_item']) ?></td>
                    <td class="fopv-std"><?= htmlspecialchars(fopump_check_standard($it, $r) ?: '-') ?></td>
                    <?php foreach ($r['samples'] as $s): $v = $r['vals'][$it['id'] . '-' . $s['id']] ?? ''; ?>
                        <td class="<?= $v === '' ? 'fopv-empty' : ($isNg($v) ? 'fopv-ng' : 'fopv-ok') ?>"><?= $v === '' ? '-' : htmlspecialchars($v === 'TRUE' ? '✓' : ($v === 'FALSE' ? '✕' : $v)) ?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="<?= 3 + count($r['samples']) ?>" class="empty">Tidak ada item.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?= signoff_render_stepper($r, null, null, 'fopump_check') ?>
</div>
<?php endforeach; ?>

<?php require __DIR__ . '/includes/app_bottom.php'; ?>
