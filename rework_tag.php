<?php
/**
 * One Rework / HOLD Tag: the card itself (printable at card size), the status
 * flow HOLD → REWORK → OK / SCRAP with the allowed next steps, Foreman /
 * Supervisor approval, and the full change history.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/rework.php';
require_login();
$pdo = get_db();

$id = (int)($_GET['id'] ?? 0);
$tag = $id ? rework_load($pdo, $id) : null;
if (!$tag) {
    header('Location: view_rework_tags.php');
    exit;
}
if (!can_access_department((int)$tag['department_id'])) {
    header('Location: index.php?denied=1');
    exit;
}
$_SESSION['department_id'] = (int)$tag['department_id'];
$_SESSION['section_route'] = REWORK_ROUTE;

$statuses = rework_statuses();
$s = $statuses[$tag['status']];
$log = rework_log($pdo, $id);
$next = rework_transitions($tag['status']);
$approveAs = rework_can_approve($tag);
$isFinal = in_array($tag['status'], ['ok', 'scrap'], true);

// Flow steps for the stepper; the last one is OK or SCRAP, whichever happened.
$reached = array_column($log, 'to_status');
$flow = [
    ['key' => 'hold',   'label' => 'HOLD',   'done' => true],
    ['key' => 'rework', 'label' => 'REWORK', 'done' => in_array('rework', $reached, true) || $isFinal && $tag['status'] === 'ok'],
    ['key' => $tag['status'] === 'scrap' ? 'scrap' : 'ok',
     'label' => $tag['status'] === 'scrap' ? 'SCRAP' : 'OK · Release', 'done' => $isFinal],
];

$base_url = '';
$active_nav = 'view-checksheets';
$section_route = REWORK_ROUTE;
$page_title = 'Tag ' . $tag['tag_no'];
$page_subtitle = $tag['department_name'] . ' · Rework (HOLD Tag)';
$extra_css = ['rework.css'];
require __DIR__ . '/includes/app_top.php';
?>

<div class="rwn-toolbar no-print">
    <a href="view_rework_tags.php" class="rwn-back">← All tags</a>
    <button type="button" class="rwn-ghost" onclick="window.print()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        Print card
    </button>
</div>
<?php if (!empty($_GET['new'])): ?>
<div class="rwn-flash no-print">
    <span class="rwn-flash-icon">✓</span>
    <span><b>Tag <?= htmlspecialchars($tag['tag_no']) ?> created.</b> Print the card and attach it to the part.</span>
</div>
<?php endif; ?>

<!-- Summary of this tag -->
<section class="rwn-hero rwn-hero-<?= $tag['status'] ?> no-print">
    <span class="rw-pill rw-pill-lg <?= $s['cls'] ?>"><?= $s['label'] ?></span>
    <span class="rwn-hero-main">
        <span class="rwn-hero-no"><?= htmlspecialchars($tag['tag_no']) ?></span>
        <b><?= htmlspecialchars($tag['model']) ?> · <?= htmlspecialchars($tag['part_name']) ?></b>
        <small><?= htmlspecialchars($s['desc']) ?></small>
    </span>
    <span class="rwn-hero-facts">
        <span><small>Qty</small><b><?= (int)$tag['qty'] ?></b></span>
        <span><small>OP</small><b><?= htmlspecialchars($tag['op'] ?? '') !== '' ? htmlspecialchars($tag['op']) : '-' ?></b></span>
        <span><small>Production</small><b><?= rework_date_id($tag['tanggal']) ?></b></span>
    </span>
</section>

<div class="rw-detail rwn-detail">
    <!-- The card, as printed -->
    <div class="rwn-card-frame">
    <div class="rwn-frame-label no-print">Physical card · print preview</div>
    <div class="rw-card rw-print-card">
        <div class="rw-card-box">
            <div class="rw-card-title">IDENTIFICATION</div>
            <div class="rw-card-sub">QUALITY CONTROL</div>
            <div class="rw-card-no"><?= htmlspecialchars($tag['tag_no']) ?></div>
            <dl class="rw-card-fields">
                <dt>MODEL</dt><dd><?= htmlspecialchars($tag['model']) ?></dd>
                <dt>PART NAME</dt><dd><?= htmlspecialchars($tag['part_name']) ?></dd>
                <dt>OP</dt><dd><?= htmlspecialchars($tag['op'] ?? '') !== '' ? htmlspecialchars($tag['op']) : '-' ?></dd>
                <dt>QTY</dt><dd><?= (int)$tag['qty'] ?></dd>
                <dt>PROD. DATE</dt><dd><?= rework_date_id($tag['tanggal']) ?></dd>
                <dt>STATUS</dt><dd class="rw-card-status"><?= $s['label'] ?></dd>
            </dl>
            <div class="rw-card-company">PT. YADIN</div>
            <table class="rw-card-sign">
                <tr>
                    <th rowspan="2" class="rw-card-remark-h">REMARK:<div class="rw-card-remark"><?= rework_text_html($tag['remarks']) ?></div></th>
                    <th colspan="2">APPROVED</th>
                    <th>INCHARGE</th>
                </tr>
                <tr>
                    <td><?= $tag['supervisor_at'] ? '✓ ' . htmlspecialchars($tag['supervisor_name'] ?? '') . '<small>' . rework_dt_id($tag['supervisor_at']) . '</small>' : '' ?><span>SUPERVISOR</span></td>
                    <td><?= $tag['foreman_at'] ? '✓ ' . htmlspecialchars($tag['foreman_name'] ?? '') . '<small>' . rework_dt_id($tag['foreman_at']) . '</small>' : '' ?><span>FOREMAN</span></td>
                    <td><?= htmlspecialchars($tag['operator_name'] ?? '') ?><small><?= rework_dt_id($tag['created_at']) ?></small><span>OPERATOR</span></td>
                </tr>
            </table>
        </div>
    </div>
    </div>

    <!-- Flow, actions, approvals, history -->
    <div class="rw-side no-print">
        <div class="rwn-panel">
            <h3 class="rwn-h3">Status flow</h3>
            <ol class="rw-flow">
                <?php foreach ($flow as $f): ?>
                    <li class="<?= $f['done'] ? 'is-done' : '' ?> <?= $f['key'] === $tag['status'] ? 'is-now' : '' ?> rw-flow-<?= $f['key'] ?>"><?= $f['label'] ?></li>
                <?php endforeach; ?>
            </ol>

            <?php if ($next): ?>
                <div class="rw-next">
                    <div class="rw-next-label">Next step</div>
                    <?php foreach ($next as $to => $t): ?>
                        <button type="button" class="btn <?= $to === 'scrap' ? 'btn-danger-outline' : ($to === 'hold' ? 'btn-draft' : 'btn-submit') ?>"
                                data-rw-to="<?= $to ?>" data-rw-label="<?= htmlspecialchars($t['label']) ?>" data-rw-note="<?= htmlspecialchars($t['note']) ?>">
                            <?= htmlspecialchars($t['label']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php elseif (!$isFinal): ?>
                <p class="rw-hint">This status is waiting for the Foreman / Supervisor decision (re-inspection).</p>
            <?php else: ?>
                <p class="rw-hint">Tag closed (<?= $s['label'] ?>) on <?= rework_dt_id($tag['closed_at']) ?>.</p>
            <?php endif; ?>
        </div>

        <div class="rwn-panel">
            <h3 class="rwn-h3">Approval</h3>
            <div class="rw-approvals">
                <div class="rw-appr <?= $tag['foreman_at'] ? 'is-done' : '' ?>">
                    <span>Foreman</span>
                    <b><?= $tag['foreman_at'] ? '✓ ' . htmlspecialchars($tag['foreman_name'] ?? '') : 'Pending' ?></b>
                    <small><?= $tag['foreman_at'] ? rework_dt_id($tag['foreman_at']) : '' ?></small>
                    <?php if ($approveAs === 'foreman'): ?><button type="button" class="btn btn-submit btn-sm" data-rw-approve="foreman">Approve</button><?php endif; ?>
                </div>
                <div class="rw-appr <?= $tag['supervisor_at'] ? 'is-done' : '' ?>">
                    <span>Supervisor</span>
                    <b><?= $tag['supervisor_at'] ? '✓ ' . htmlspecialchars($tag['supervisor_name'] ?? '') : ($tag['foreman_at'] ? 'Pending' : 'After Foreman') ?></b>
                    <small><?= $tag['supervisor_at'] ? rework_dt_id($tag['supervisor_at']) : '' ?></small>
                    <?php if ($approveAs === 'supervisor'): ?><button type="button" class="btn btn-submit btn-sm" data-rw-approve="supervisor">Approve</button><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="rwn-panel">
            <h3 class="rwn-h3">History</h3>
            <ol class="rw-log">
                <?php foreach (array_reverse($log) as $l): $ts = $statuses[$l['to_status']] ?? ['label' => strtoupper($l['to_status']), 'cls' => '']; ?>
                    <li>
                        <div class="rw-log-head">
                            <?php if ($l['from_status']): ?><span class="rw-pill rw-pill-sm <?= $statuses[$l['from_status']]['cls'] ?? '' ?>"><?= $statuses[$l['from_status']]['label'] ?? strtoupper($l['from_status']) ?></span> →<?php endif; ?>
                            <span class="rw-pill rw-pill-sm <?= $ts['cls'] ?>"><?= $ts['label'] ?></span>
                            <small><?= htmlspecialchars($l['user_name'] ?? '-') ?> · <?= rework_dt_id($l['created_at']) ?></small>
                        </div>
                        <?php if (trim((string)$l['note']) !== ''): ?><div class="rw-log-note"><?= rework_text_html($l['note'] === 'Tag dibuat' ? 'Tag created' : $l['note']) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
</div>

<dialog id="rw-status-dialog" class="rw-dialog">
    <h3 class="rw-dlg-title"></h3>
    <label class="rw-dlg-label" for="rw-dlg-note"></label>
    <textarea id="rw-dlg-note" class="rw-bullets" rows="4"></textarea>
    <div class="rw-error" role="alert"></div>
    <div class="rw-dlg-actions">
        <button type="button" class="btn btn-draft rw-dlg-cancel">Cancel</button>
        <button type="button" class="btn btn-submit rw-dlg-ok">Save</button>
    </div>
</dialog>

<script>const TAG_ID = <?= (int)$tag['id'] ?>;</script>
<script src="assets/js/rework.js?v=<?= @filemtime(__DIR__ . '/assets/js/rework.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
