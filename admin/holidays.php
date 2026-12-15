<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();
$pdo = get_db();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = $_POST['id'] ?? '';
    $tanggal = trim($_POST['tanggal'] ?? '');
    $label = trim($_POST['label'] ?? '');
    $is_workday = isset($_POST['is_workday']) ? 1 : 0;

    $d = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$d || $d->format('Y-m-d') !== $tanggal) {
        $error = 'A valid date is required.';
    } elseif ($label === '') {
        $error = 'Label is required.';
    } else {
        try {
            if ($id !== '') {
                $stmt = $pdo->prepare('UPDATE m_holiday SET tanggal=?, label=?, is_workday=? WHERE id=?');
                $stmt->execute([$tanggal, $label, $is_workday, (int)$id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO m_holiday (tanggal, label, is_workday) VALUES (?, ?, ?)');
                $stmt->execute([$tanggal, $label, $is_workday]);
            }
            header('Location: holidays.php?saved=1&year=' . substr($tanggal, 0, 4));
            exit;
        } catch (PDOException $e) {
            $error = "A holiday entry for $tanggal already exists.";
        }
    }
}

if (($_GET['action'] ?? '') === 'delete' && isset($_GET['id'])) {
    $stmt = $pdo->prepare('DELETE FROM m_holiday WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    header('Location: holidays.php?deleted=1&year=' . (int)($_GET['year'] ?? date('Y')));
    exit;
}

$editRow = null;
if (($_GET['action'] ?? '') === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM m_holiday WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editRow = $stmt->fetch();
}

$year = (int)($_GET['year'] ?? (isset($editRow['tanggal']) ? substr($editRow['tanggal'], 0, 4) : date('Y')));

$stmt = $pdo->prepare('SELECT * FROM m_holiday WHERE YEAR(tanggal) = ? ORDER BY tanggal');
$stmt->execute([$year]);
$rows = $stmt->fetchAll();

// Saturday/Sunday worked this year: who logged in and why (t_offday_reason, offday_reason.php).
$offdayNotes = [];
try {
    $st = $pdo->prepare(
        'SELECT n.*, u.name AS user_name, u.title AS user_title FROM t_offday_reason n
         LEFT JOIN m_user u ON u.id = n.user_id
         WHERE YEAR(n.tanggal) = ? ORDER BY n.tanggal DESC, u.name'
    );
    $st->execute([$year]);
    $offdayNotes = $st->fetchAll();
} catch (Throwable $e) { /* table not created yet */ }
$offdayJenis = ['lembur' => 'Lembur', 'ganti_hari' => 'Ganti hari kerja', 'view' => 'View'];

$yearsStmt = $pdo->query('SELECT DISTINCT YEAR(tanggal) y FROM m_holiday ORDER BY y');
$years = $yearsStmt->fetchAll(PDO::FETCH_COLUMN);
if (!in_array((int)date('Y'), $years, true)) $years[] = (int)date('Y');
if (!in_array($year, $years, true)) $years[] = $year;
sort($years);

$base_url = '../';
$active_nav = 'config-holidays';
$page_title = 'Company Calendar';
$page_subtitle = 'Master Data · Working calendar used by every checksheet\'s Date picker';
require __DIR__ . '/../includes/app_top.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-ok">Data saved.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-ok">Data deleted.</div><?php endif; ?>

<form method="post" class="admin-form">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= htmlspecialchars($editRow['id'] ?? '') ?>">

    <div class="form-grid">
        <div class="form-row">
            <label>Date</label>
            <input type="date" name="tanggal" value="<?= htmlspecialchars($editRow['tanggal'] ?? '') ?>" required>
        </div>
        <div class="form-row">
            <label>Label</label>
            <input type="text" name="label" value="<?= htmlspecialchars($editRow['label'] ?? '') ?>" placeholder="e.g. YADIN Collective Leave" required>
        </div>
        <div class="form-row">
            <label>Type</label>
            <label class="checkbox-item" style="margin-top:10px;">
                <input type="checkbox" name="is_workday" <?= !empty($editRow['is_workday']) ? 'checked' : '' ?>>
                Working day (a normally-off Saturday made mandatory to compensate a moved holiday)
            </label>
        </div>
    </div>

    <div class="form-row">
        <button type="submit" class="btn"><?= $editRow ? 'Update' : 'Add' ?></button>
        <?php if ($editRow): ?><a href="holidays.php?year=<?= $year ?>" class="btn btn-secondary">Cancel</a><?php endif; ?>
    </div>
</form>

<form method="get" class="toolbar-filter" style="margin-bottom:12px;">
    <label for="year">Year</label>
    <select id="year" name="year" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?>
            <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
    </select>
</form>

<div class="table-scroll">
<table class="admin-table">
    <thead>
        <tr>
            <th>Date</th>
            <th>Day</th>
            <th>Label</th>
            <th>Type</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= htmlspecialchars(date('d/m/Y', strtotime($row['tanggal']))) ?></td>
            <td><?= htmlspecialchars(date('D', strtotime($row['tanggal']))) ?></td>
            <td><?= htmlspecialchars($row['label']) ?></td>
            <td><?= $row['is_workday'] ? '<span class="badge badge-ok">Working Day</span>' : '<span class="badge badge-off">Holiday / Leave</span>' ?></td>
            <td class="row-actions">
                <a href="holidays.php?action=edit&id=<?= $row['id'] ?>&year=<?= $year ?>">Edit</a>
                <a href="holidays.php?action=delete&id=<?= $row['id'] ?>&year=<?= $year ?>" onclick="return confirm('Delete this calendar entry?')" class="danger">Delete</a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">No calendar entries for <?= $year ?> yet.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>

<h3 class="admin-form-title" style="margin-top:28px;">Sabtu / Minggu yang diisi (<?= $year ?>)</h3>
<p class="admin-form-hint">Libur di kalender atas tetap dikunci. Sabtu/Minggu biasa: setiap orang yang login wajib mengisi keterangan masuk kerja dulu (sekali per hari), baru bisa mengisi check sheet. Sabtu/Minggu tidak dihitung "terlewat".</p>
<div class="table-scroll">
<table class="admin-table">
    <thead>
        <tr><th>Tanggal</th><th>Hari</th><th>Nama</th><th>Alasan</th><th>Keterangan</th><th>Diisi jam</th></tr>
    </thead>
    <tbody>
        <?php foreach ($offdayNotes as $n): ?>
        <tr>
            <td><?= htmlspecialchars(date('d/m/Y', strtotime($n['tanggal']))) ?></td>
            <td><?= (int)date('N', strtotime($n['tanggal'])) === 6 ? 'Sabtu' : 'Minggu' ?></td>
            <td><?= htmlspecialchars($n['user_name'] ?? '-') ?><?php if (!empty($n['user_title'])): ?> <small style="color:var(--fg-3)"><?= htmlspecialchars($n['user_title']) ?></small><?php endif; ?></td>
            <td><span class="badge badge-ok"><?= htmlspecialchars($offdayJenis[$n['jenis']] ?? $n['jenis']) ?></span></td>
            <td><?= htmlspecialchars($n['keterangan'] ?? '-') ?></td>
            <td><?= htmlspecialchars(date('H:i', strtotime($n['created_at']))) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$offdayNotes): ?><tr><td colspan="6" class="empty">Belum ada Sabtu/Minggu yang diisi di <?= $year ?>.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>

<?php require __DIR__ . '/../includes/app_bottom.php'; ?>
