<?php
/**
 * Assembling — Rework / HOLD Tag: create a new tag (the green QC card), and see
 * the tags that are still open (HOLD / REWORK) right below the form.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/rework.php';
require_login();
$pdo = get_db();

$department = rework_department($pdo);
if (!$department) {
    header('Location: index.php');
    exit;
}
require_department_access((int)$department['id']);
$_SESSION['section_route'] = REWORK_ROUTE;

$st = $pdo->prepare('SELECT name FROM m_assy_model WHERE department_id = ? AND is_active = 1 ORDER BY sort_order, name');
$st->execute([$department['id']]);
$modelNames = $st->fetchAll(PDO::FETCH_COLUMN);

// OPs used before, as quick picks (a new one can still be typed).
$st = $pdo->prepare("SELECT op FROM t_rework_tag WHERE department_id = ? AND op IS NOT NULL AND op <> '' GROUP BY op ORDER BY COUNT(*) DESC, op LIMIT 50");
$st->execute([$department['id']]);
$opNames = $st->fetchAll(PDO::FETCH_COLUMN);

$st = $pdo->prepare(
    "SELECT t.*, op.name AS operator_name FROM t_rework_tag t
     LEFT JOIN m_user op ON op.id = t.operator_id
     WHERE t.department_id = ? AND t.status IN ('hold','rework')
     ORDER BY FIELD(t.status,'hold','rework'), t.tanggal, t.id"
);
$st->execute([$department['id']]);
$openTags = $st->fetchAll();
$statuses = rework_statuses();

// Numbers for the summary tiles: open now, and closed this month.
$st = $pdo->prepare(
    "SELECT status, COUNT(*) n FROM t_rework_tag
     WHERE department_id = ? AND (status IN ('hold','rework')
        OR (YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())))
     GROUP BY status"
);
$st->execute([$department['id']]);
$counts = array_merge(['hold' => 0, 'ok' => 0, 'rework' => 0, 'scrap' => 0], array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR)));

$base_url = '';
$active_nav = 'checksheet';
$section_route = REWORK_ROUTE;
$page_title = 'Rework (HOLD Tag)';
$page_subtitle = $department['name'] . ' · Identification Quality Control';
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumb = build_checksheet_breadcrumb($pdo, $department, REWORK_ROUTE);
$extra_css = ['rework.css'];
require __DIR__ . '/includes/app_top.php';
$me = current_user();
?>

<div class="rwn-layout">
    <!-- New tag -->
    <section class="rwn-form-card">
        <header class="rwn-form-head">
            <span class="rwn-form-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>
            </span>
            <span class="rwn-form-heading">
                <h2>Create a new HOLD tag</h2>
                <small>Identification · Quality Control</small>
            </span>
        </header>

        <div class="rwn-form" id="rw-form">
            <div class="rwn-group-title">Item</div>
            <div class="rwn-field">
                <label for="f_model">Model</label>
                <input type="text" id="f_model" placeholder="Search / type a model…" autocomplete="off">
            </div>
            <div class="rwn-field">
                <label for="f_part">Part Name</label>
                <input type="text" id="f_part" maxlength="150" placeholder="e.g. Cylinder head" autocomplete="off">
            </div>
            <div class="rwn-row">
                <div class="rwn-field">
                    <label for="f_qty">Qty</label>
                    <span class="rwn-suffix"><input type="number" id="f_qty" min="1" step="1" inputmode="numeric" placeholder="0"><em>pcs</em></span>
                </div>
                <div class="rwn-field">
                    <label for="f_tanggal">Production Date</label>
                    <input type="date" id="f_tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
                </div>
            </div>

            <div class="rwn-group-title">Finding</div>
            <div class="rwn-field">
                <label for="f_op">OP <small>process / station where the NG was found</small></label>
                <input type="text" id="f_op" maxlength="100" list="rw-op-list" placeholder="e.g. OP 30 – Install cylinder head" autocomplete="off">
                <datalist id="rw-op-list"><?php foreach ($opNames as $o): ?><option value="<?= htmlspecialchars($o) ?>"><?php endforeach; ?></datalist>
            </div>
            <div class="rwn-field">
                <label for="f_remarks">Remark</label>
                <textarea id="f_remarks" class="rw-bullets" rows="4" placeholder="- Problem / finding. Press Enter for the next point."></textarea>
            </div>

            <div class="rwn-note">
                <span class="rw-pill rw-hold rw-pill-sm">HOLD</span>
                <span>A new tag always starts as <b>HOLD</b>, then REWORK → re-inspection → OK / SCRAP.</span>
            </div>
        </div>

        <footer class="rwn-form-foot">
            <span class="rwn-who">
                <span class="rwn-avatar"><?= htmlspecialchars(user_initials($me['name'] ?? '-')) ?></span>
                <span><small>Incharge · Operator</small><b><?= htmlspecialchars($me['name'] ?? '-') ?></b></span>
            </span>
            <button type="button" class="rwn-submit" id="btn-create">Create HOLD Tag</button>
            <span class="rw-error rwn-error" id="rw-error" role="alert"></span>
        </footer>
    </section>

    <!-- Summary + open tags -->
    <div class="rwn-side">
        <div class="rwn-stats">
            <?php foreach ([
                'hold'   => 'waiting for rework',
                'rework' => 'waiting for re-inspection',
                'ok'     => 'released this month',
                'scrap'  => 'scrapped this month',
            ] as $k => $hint): ?>
            <a class="rwn-stat rwn-stat-<?= $k ?>" href="view_rework_tags.php?status=<?= $k ?>">
                <small><?= $statuses[$k]['label'] ?></small>
                <b><?= $counts[$k] ?></b>
                <span><?= $hint ?></span>
            </a>
            <?php endforeach; ?>
        </div>

        <section class="rwn-open-card">
            <header class="rwn-open-head">
                <h2>Open tags<?php if ($openTags): ?> <span class="rwn-count"><?= count($openTags) ?></span><?php endif; ?></h2>
                <a href="view_rework_tags.php" class="rw-link">View all tags →</a>
            </header>
            <?php if (!$openTags): ?>
                <div class="rwn-empty">
                    <span class="rwn-empty-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    </span>
                    <b>All clear</b>
                    <span>No HOLD / REWORK tags are open.</span>
                </div>
            <?php else: ?>
                <div class="rwn-open-list">
                    <?php foreach ($openTags as $t): $s = $statuses[$t['status']];
                        $age = max(0, (int)floor((time() - strtotime($t['created_at'])) / 86400)); ?>
                    <a class="rwn-open-item rwn-open-<?= $t['status'] ?>" href="rework_tag.php?id=<?= (int)$t['id'] ?>">
                        <span class="rwn-open-top">
                            <span class="rw-pill rw-pill-sm <?= $s['cls'] ?>"><?= $s['label'] ?></span>
                            <b class="rwn-tagno"><?= htmlspecialchars($t['tag_no']) ?></b>
                            <span class="rwn-age<?= $age >= 3 ? ' is-late' : '' ?>"><?= $age === 0 ? 'today' : $age . ($age === 1 ? ' day' : ' days') ?></span>
                        </span>
                        <span class="rwn-open-title"><?= htmlspecialchars($t['model']) ?> · <?= htmlspecialchars($t['part_name']) ?></span>
                        <span class="rwn-open-meta">
                            <?php if (!empty($t['op'])): ?><span><?= htmlspecialchars($t['op']) ?></span><?php endif; ?>
                            <span>Qty <?= (int)$t['qty'] ?></span>
                            <span>Produced <?= rework_date_id($t['tanggal']) ?></span>
                            <span><?= htmlspecialchars($t['operator_name'] ?? '-') ?></span>
                        </span>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<script src="assets/js/combo-select.js"></script>
<script>
    const DEPARTMENT_ID = <?= json_encode((int)$department['id']) ?>;
    const MODEL_NAMES = <?= json_encode($modelNames) ?>;
</script>
<script src="assets/js/rework.js?v=<?= @filemtime(__DIR__ . '/assets/js/rework.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
