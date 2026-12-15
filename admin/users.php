<?php
/**
 * Management -> Users.
 *
 * This page NO LONGER creates or deletes people: One YADIN does. Somebody
 * exists here because they were granted the Daily Production Check Sheet
 * (system 42) in the Access Console, and their row is created automatically
 * the first time they sign in (see includes/sso.php). Revoking the grant is
 * what removes their access — deleting a row here would only have it recreated
 * on their next visit, and would orphan the check sheets that reference them.
 *
 * Identity is NOT set here either. Name, employee number and email all come
 * from One YADIN and are rewritten by the gate on every sign-in, so anything
 * typed here would be overwritten minutes later — they are shown read-only.
 *
 * Title is hub-owned as well: it comes from Employee Master's `position`
 * ("Assistant Foreman" collapsing to Foreman), because One YADIN has no title
 * field of its own.
 *
 * So the ONLY thing this page still sets is m_user_section — "Visible on check
 * sheets", i.e. which check sheet a person may be picked on as "Checked by".
 * Nothing in the hub knows that, and nothing else here is writable.
 *
 * Deactivating is gone for the same reason: taking somebody's access away is
 * revoking their grant in One YADIN, and a second switch here only made it
 * ambiguous which one was in force. The Status column still REPORTS is_active
 * and includes/sso.php still refuses an inactive row, so a value set straight
 * in the database is honoured — there is simply no way to set one from the app.
 *
 * The one exception is an employee number that is still EMPTY. That means a
 * row left over from before SSO which was never matched to anybody (only
 * "Faozi" is in that state), and filling it in is what attaches the row — and
 * the check-sheet assignments already on it — to its hub identity. Once set it
 * can never be edited again, so no hub-supplied value is ever typed over.
 *
 * The Role column shows what One YADIN says RIGHT NOW, read straight from its
 * tables — not the cached m_user.role, which only catches up when the person
 * next signs in and so can show yesterday's answer.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_superadmin();
$pdo = get_db();

$sections = $pdo->query(
    "SELECT s.id, s.name, s.group_label, d.name AS dept_name FROM m_checksheet_section s
     JOIN m_department d ON d.id = s.department_id
     WHERE s.is_active = 1
     ORDER BY d.sort_order, (s.group_label IS NOT NULL), s.group_label, s.sort_order"
)->fetchAll();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = $_POST['id'] ?? '';
    /* Name, email and title are not read from the form at all: the hub owns
     * them (One YADIN for name/email, Employee Master for title).
     * The employee number is accepted ONLY for a row that has none yet — see
     * the note at the top of this file. */
    $emp = trim($_POST['employee_number'] ?? '');
    $current = null;
    if ($id !== '') {
        $cs = $pdo->prepare('SELECT employee_number FROM m_user WHERE id = ?');
        $cs->execute([(int) $id]);
        $current = $cs->fetchColumn();
    }
    $empIsSettable = ($current === null || $current === false || trim((string) $current) === '');
    // App Role is deliberately NOT read from this form any more. One YADIN
    // owns it (system 42) and includes/sso.php writes this column on every
    // sign-in, so anything chosen here would be silently overwritten within
    // seconds. Change the grant in the One YADIN Access Console instead.
    $section_ids = array_map('intval', $_POST['section_ids'] ?? []);

    if ($id === '') {
        // Nothing reaches this branch from the UI any more; people arrive by
        // being granted the system in One YADIN, not by being typed in here.
        $error = 'New users are added in One YADIN, not here.';
    } elseif ($empIsSettable && $emp === '') {
        $error = 'Nomor karyawan wajib diisi untuk baris ini — tanpa itu orang ini tidak bisa masuk lewat One YADIN.';
    } else {
        try {
            $pdo->beginTransaction();
            if ($empIsSettable) {
                // The one permitted identity write: attaching a leftover
                // pre-SSO row to its hub account. See the note at the top.
                $pdo->prepare('UPDATE m_user SET employee_number = ? WHERE id = ?')
                    ->execute([$emp, (int)$id]);
            }
            $user_id = (int)$id;
            $pdo->prepare('DELETE FROM m_user_section WHERE user_id = ?')->execute([$user_id]);
            if ($section_ids) {
                $insSec = $pdo->prepare('INSERT INTO m_user_section (user_id, section_id) VALUES (?, ?)');
                foreach ($section_ids as $sid) {
                    $insSec->execute([$user_id, $sid]);
                }
            }
            $pdo->commit();
            header('Location: users.php?saved=1');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Nomor karyawan '$emp' sudah dipakai orang lain.";
        }
    }
}

$editRow = null;
$editSectionIds = [];
if (($_GET['action'] ?? '') === 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM m_user WHERE id = ?');
    $stmt->execute([(int)$_GET['id']]);
    $editRow = $stmt->fetch();
    if ($editRow) {
        $stmt = $pdo->prepare('SELECT section_id FROM m_user_section WHERE user_id = ?');
        $stmt->execute([$editRow['id']]);
        $editSectionIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}

$rows = $pdo->query(
    /* The department prefix matters: two sections are both called
     * "Checksheet 3S-3T" (one per department), so without it the column reads
     * "Checksheet 3S-3T, Checksheet 3S-3T" and nobody can tell which is which. */
    "SELECT u.*, GROUP_CONCAT(CONCAT(d.name, ' / ', s.name) ORDER BY d.sort_order, s.sort_order SEPARATOR ', ') AS section_names
     FROM m_user u
     LEFT JOIN m_user_section us ON us.user_id = u.id
     LEFT JOIN m_checksheet_section s ON s.id = us.section_id
     LEFT JOIN m_department d ON d.id = s.department_id
     GROUP BY u.id
     ORDER BY u.name"
)->fetchAll();

/* What One YADIN says right now, employee_number => highest role.
 *
 * Read live rather than trusted from m_user.role: that column is a cache the
 * gate refreshes when somebody signs in, so between a change in the Access
 * Console and that person's next visit it is simply out of date — which is
 * exactly the moment an admin comes to this page to check.
 *
 * The join is on one_yadin's own ids; employee_number is only selected, never
 * joined on, because one_yadin's copy is utf8mb4_unicode_ci and dailyprod's is
 * utf8mb4_general_ci and MySQL refuses to compare them without a COLLATE. The
 * two lists are matched up in PHP below instead.
 */
/**
 * Employee numbers are compared as PHP array keys below, which is case- and
 * whitespace-sensitive, while MySQL's utf8mb4_general_ci is not. The hub stores
 * "Yanmar-220056" where this app stores "YANMAR-220056" for the same person, so
 * without this the gate lets them in while the table below reports "Tidak punya
 * akses". Normalise both sides of every lookup through here.
 */
function dpcs_emp_key($raw): string
{
    return strtoupper(trim((string) $raw));
}

$portalRoles = [];
$portalReadable = true;
try {
    $pr = $pdo->query(
        "SELECT u.employee_number,
                SUBSTRING_INDEX(
                    GROUP_CONCAT(sar.role ORDER BY FIELD(sar.role,'superadmin','admin','user')),
                    ',', 1) AS role
           FROM one_yadin.system_access_roles sar
           JOIN one_yadin.users u ON u.id = sar.user_id
          WHERE sar.system_id = " . (defined('DPCS_SYSTEM_ID') ? (int) DPCS_SYSTEM_ID : 42) . "
          GROUP BY u.id, u.employee_number"
    )->fetchAll();
    foreach ($pr as $r) {
        $portalRoles[dpcs_emp_key($r['employee_number'])] = $r['role'];
    }
} catch (PDOException $e) {
    // Portal tables unreadable — fall back to the cached column and say so,
    // rather than claiming nobody has access.
    $portalReadable = false;
}

$base_url = '../';
$active_nav = 'mgmt-users';
// No hardcoded section — let sidebar.php fall back to $_SESSION['section_route'],
// so Configuration keeps showing whichever department (Painting/Assembling) the
// user was last working in, instead of always snapping back to Painting.
$page_title = 'Users';
$page_subtitle = 'Management · Users';
require __DIR__ . '/../includes/app_top.php';
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-ok">Data saved.</div><?php endif; ?>

<p class="import-hint" style="margin:0 0 18px;">
    Daftar ini mengikuti <b>One YADIN</b>. Orang muncul di sini setelah diberi akses
    ke <i>Daily Production Check Sheet</i> di Access Console, dan barisnya dibuat
    otomatis saat ia pertama kali masuk. Untuk menambah atau mengeluarkan orang,
    serta mengubah <b>role</b>, ubah grant-nya di One YADIN &mdash; bukan di halaman ini.
    <b>Nama</b>, <b>nomor karyawan</b>, <b>email</b>, dan <b>role</b> ikut One YADIN;
    <b>Title</b> ikut Employee Master. Semuanya diperbarui otomatis tiap orang itu masuk,
    jadi tidak bisa diubah di sini. Satu-satunya yang diatur di halaman ini adalah
    <b>check sheet mana</b> orang itu boleh dipilih sebagai &ldquo;Checked by&rdquo;.
</p>
<?php if (!$portalReadable): ?>
    <div class="alert alert-error">Tidak bisa membaca data One YADIN saat ini, jadi kolom
        <b>App Role</b> di bawah menampilkan salinan lokal yang mungkin sudah usang.</div>
<?php endif; ?>

<div class="modal-overlay" id="user-modal" style="display:<?= ($editRow || $error) ? 'flex' : 'none' ?>;">
    <div class="modal-card">
        <div class="modal-card-header">
            <h3>Edit User</h3>
            <a href="users.php" class="modal-close" id="user-modal-close">&times;</a>
        </div>
        <form method="post" class="admin-form">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= htmlspecialchars($editRow['id'] ?? '') ?>">

            <div class="form-grid">
                <?php $empLocked = trim((string) ($editRow['employee_number'] ?? '')) !== ''; ?>
                <div class="form-row">
                    <label>Name</label>
                    <p style="margin:6px 0 0;font-weight:600;"><?= htmlspecialchars($editRow['name'] ?? '') ?></p>
                    <p class="import-hint">Diambil dari <b>One YADIN</b> dan diperbarui setiap kali orang ini masuk. Nama inilah yang muncul di dropdown dan di check sheet cetak. Untuk mengubahnya, perbaiki datanya di portal / Employee Master.</p>
                </div>
                <div class="form-row">
                    <label>Employee Number</label>
                    <?php if ($empLocked): ?>
                        <p style="margin:6px 0 0;font-weight:600;"><?= htmlspecialchars($editRow['employee_number']) ?></p>
                        <p class="import-hint">Kunci login One YADIN. Tidak bisa diubah dari sini &mdash; ini yang menghubungkan baris ini dengan akun portal.</p>
                    <?php else: ?>
                        <input type="text" name="employee_number" value="" placeholder="mis. 2006008" required>
                        <p class="import-hint"><b>Baris lama yang belum terhubung ke siapa pun.</b> Isi nomor karyawannya agar baris ini &mdash; berikut semua penugasan check sheet di bawah &mdash; menempel ke akun One YADIN orang tersebut. Setelah diisi, nomor ini tidak bisa diubah lagi.</p>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <label>Title</label>
                    <p style="margin:6px 0 0;font-weight:600;">
                        <?= ($editRow['title'] ?? '') !== ''
                                ? htmlspecialchars($editRow['title'])
                                : '<span class="import-hint">&mdash; tidak ada posisi di Employee Master</span>' ?>
                    </p>
                    <p class="import-hint">Diambil dari <b>Employee Master</b> (kolom Position) dan diperbarui tiap orang ini masuk.
                        <i>Assistant Foreman</i> dihitung sebagai <b>Foreman</b>. Inilah yang menentukan posisi orang ini di alur
                        sign-off FO Pump &mdash; kalau keliru, perbaiki posisinya di Employee Master.</p>
                </div>
                <div class="form-row">
                    <label>Email</label>
                    <p style="margin:6px 0 0;font-weight:600;">
                        <?php // $editRow is null while the modal is rendered hidden, so guard it. ?>
                        <?= ($editRow['email'] ?? '') !== ''
                                ? htmlspecialchars($editRow['email'])
                                : '<span class="import-hint">&mdash; belum ada di portal</span>' ?>
                    </p>
                    <p class="import-hint">Diambil dari <b>One YADIN</b>. Dipakai untuk notifikasi saat checksheet sampai ke level sign-off orang ini. Kalau salah atau kosong, perbaiki di portal.</p>
                </div>
                <div class="form-row">
                    <label>App Role</label>
                    <?php
                    // Live from the portal when we can see it, cached column otherwise.
                    $shownKey  = dpcs_emp_key($editRow['employee_number'] ?? '');
                    $shownRole = $portalRoles[$shownKey] ?? ($editRow['role'] ?? 'user');
                    $shownGranted = $editRow === null
                        || !$portalReadable
                        || isset($portalRoles[$shownKey]);
                    ?>
                    <p style="margin:6px 0 0;">
                        <?php if (!$shownGranted): ?>
                            <span class="badge badge-off">Tidak punya akses</span>
                        <?php else: ?>
                            <span class="badge <?= ['superadmin' => 'badge-accent', 'admin' => 'badge-ok'][$shownRole] ?? 'badge-off' ?>">
                                <?= $shownRole === 'superadmin' ? 'Super Admin' : ucfirst($shownRole) ?>
                            </span>
                        <?php endif; ?>
                    </p>
                    <p class="import-hint">Diatur di <b>One YADIN</b>, bukan di sini, dan yang ditampilkan adalah kondisi <b>saat ini</b> di portal. Untuk menaikkan/menurunkan role atau mencabut akses, ubah grant-nya di Access Console One YADIN &mdash; berlaku langsung, tidak perlu menunggu orangnya login ulang.</p>
                </div>
            </div>

            <div class="form-row">
                <label>Check sheets &amp; department access</label>
                <div class="checkbox-grid">
                    <?php $lastGroup = null; foreach ($sections as $s):
                        $grp = ($s['group_label'] !== null && $s['group_label'] !== '') ? $s['group_label'] : $s['dept_name'];
                        if ($grp !== $lastGroup): $lastGroup = $grp; ?>
                        <div class="checkbox-grid-label"><?= htmlspecialchars($grp) ?></div>
                    <?php endif; ?>
                        <label class="checkbox-item">
                            <input type="checkbox" name="section_ids[]" value="<?= $s['id'] ?>" <?= in_array($s['id'], $editSectionIds, true) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($s['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="import-hint">Tick the check sheets this person handles — they'll be pickable as "Checked by" there <b>and</b> get access to that check sheet's department. Ticking anything under <b>Assembling</b> opens the whole Assembling department, and so on. <b>Tick nothing → they can open nothing.</b> Admin &amp; Super Admin always see everything regardless.</p>
            </div>

            <div class="modal-actions">
                <a href="users.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn">Update</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('user-modal');
    modal.addEventListener('click', (e) => { if (e.target === modal) window.location.href = 'users.php'; });
})();
</script>

<div class="table-scroll">
<table class="admin-table">
    <thead>
        <tr>
            <th>Name</th>
            <th>Employee No.</th>
            <th>Title</th>
            <th>Email</th>
            <th>App Role</th>
            <th>Visible On</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= htmlspecialchars($row['name']) ?></td>
            <td><?= $row['employee_number']
                    ? htmlspecialchars($row['employee_number'])
                    : '<span class="badge badge-off" title="Tidak bisa login lewat One YADIN sampai nomor karyawan diisi">belum diisi</span>' ?></td>
            <td><?= htmlspecialchars($row['title'] ?? '') ?></td>
            <td><?= $row['email'] ? htmlspecialchars($row['email']) : '<span class="import-hint">—</span>' ?></td>
            <?php
            $emp_k     = dpcs_emp_key($row['employee_number'] ?? '');
            $granted   = !$portalReadable || isset($portalRoles[$emp_k]);
            $liveRole  = $portalRoles[$emp_k] ?? $row['role'];
            $roleBadge = ['superadmin' => 'badge-accent', 'admin' => 'badge-ok', 'user' => 'badge-off'][$liveRole] ?? 'badge-off';
            ?>
            <td>
                <?php if (!$granted): ?>
                    <span class="badge badge-off" title="Tidak ada grant untuk sistem ini di One YADIN — orang ini tidak bisa masuk">Tidak punya akses</span>
                <?php else: ?>
                    <span class="badge <?= $roleBadge ?>"><?= $liveRole === 'superadmin' ? 'Super Admin' : ucfirst($liveRole) ?></span>
                <?php endif; ?>
            </td>
            <td><?= $row['section_names'] ? htmlspecialchars($row['section_names']) : '<span class="import-hint">Not routed — won\'t appear on any check sheet</span>' ?></td>
            <td><?= $row['is_active'] ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Inactive</span>' ?></td>
            <td class="row-actions">
                <a href="users.php?action=edit&id=<?= $row['id'] ?>">Edit</a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada yang diberi akses di One YADIN.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>

<?php require __DIR__ . '/../includes/app_bottom.php'; ?>
