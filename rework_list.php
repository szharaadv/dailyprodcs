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

// OP yang pernah dipakai, sebagai pilihan cepat (tetap bisa ketik baru).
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

<div class="rw-layout">
    <div class="checksheet-card rw-form-card">
        <div class="rw-card-head">
            <div class="rw-card-title">IDENTIFICATION</div>
            <div class="rw-card-sub">QUALITY CONTROL</div>
        </div>

        <div class="rw-form" id="rw-form">
            <div class="field-block">
                <label for="f_model">Model</label>
                <input type="text" id="f_model" placeholder="Cari / ketik model…" autocomplete="off">
            </div>
            <div class="field-block">
                <label for="f_part">Part Name</label>
                <input type="text" id="f_part" maxlength="150" autocomplete="off">
            </div>
            <div class="field-block">
                <label for="f_op">OP <small class="rw-label-hint">proses / stasiun tempat NG ditemukan</small></label>
                <input type="text" id="f_op" maxlength="100" list="rw-op-list" placeholder="contoh: OP 30 – Pasang cylinder head" autocomplete="off">
                <datalist id="rw-op-list"><?php foreach ($opNames as $o): ?><option value="<?= htmlspecialchars($o) ?>"><?php endforeach; ?></datalist>
            </div>
            <div class="rw-form-row">
                <div class="field-block">
                    <label for="f_qty">Qty</label>
                    <input type="number" id="f_qty" min="1" step="1" inputmode="numeric">
                </div>
                <div class="field-block">
                    <label for="f_tanggal">Tgl. Produksi</label>
                    <input type="date" id="f_tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
                </div>
            </div>
            <div class="field-block">
                <label>Status</label>
                <div class="rw-status-fixed"><span class="rw-pill rw-hold">HOLD</span> <small>tag baru selalu dimulai dari HOLD</small></div>
            </div>
            <div class="field-block">
                <label for="f_remarks">Remark</label>
                <textarea id="f_remarks" class="rw-bullets" rows="4" placeholder="- Masalah / temuan. Tekan Enter untuk poin berikutnya."></textarea>
            </div>
            <div class="rw-incharge">Incharge · Operator: <b><?= htmlspecialchars($me['name'] ?? '-') ?></b></div>
            <div class="rw-actions">
                <span class="rw-error" id="rw-error" role="alert"></span>
                <button type="button" class="btn btn-submit" id="btn-create">Buat Tag HOLD</button>
            </div>
        </div>
    </div>

    <div class="checksheet-card rw-open-card">
        <div class="rw-open-head">
            <h2>Tag yang masih terbuka</h2>
            <a href="view_rework_tags.php" class="rw-link">Lihat semua tag →</a>
        </div>
        <?php if (!$openTags): ?>
            <p class="rw-empty">Tidak ada tag HOLD / REWORK. 👍</p>
        <?php else: ?>
            <div class="rw-open-list">
                <?php foreach ($openTags as $t): $s = $statuses[$t['status']]; ?>
                    <a class="rw-open-item" href="rework_tag.php?id=<?= (int)$t['id'] ?>">
                        <span class="rw-pill <?= $s['cls'] ?>"><?= $s['label'] ?></span>
                        <span class="rw-open-main">
                            <b><?= htmlspecialchars($t['tag_no']) ?></b> · <?= htmlspecialchars($t['model']) ?> · <?= htmlspecialchars($t['part_name']) ?><?= !empty($t['op']) ? ' · ' . htmlspecialchars($t['op']) : '' ?>
                            <small>Qty <?= (int)$t['qty'] ?> · produksi <?= rework_date_id($t['tanggal']) ?> · <?= htmlspecialchars($t['operator_name'] ?? '-') ?></small>
                        </span>
                        <span class="rw-open-age"><?= max(0, (int)floor((time() - strtotime($t['created_at'])) / 86400)) ?> hari</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="assets/js/combo-select.js"></script>
<script>
    const DEPARTMENT_ID = <?= json_encode((int)$department['id']) ?>;
    const MODEL_NAMES = <?= json_encode($modelNames) ?>;
</script>
<script src="assets/js/rework.js?v=<?= @filemtime(__DIR__ . '/assets/js/rework.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/includes/app_bottom.php'; ?>
