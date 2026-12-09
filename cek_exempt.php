<?php
/**
 * TEMPORARY diagnostic for the "✕ tidak ada pengerjaan" button.
 * Upload to the server root, open it in the browser while logged in, then DELETE it.
 * Shows only yes/no checks — no data, no passwords.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
header('Content-Type: text/html; charset=utf-8');

$rows = [];
$ok = fn($b) => $b ? '<b style="color:#1f7a3d">OK</b>' : '<b style="color:#c0392b">BELUM</b>';

// 1. Who is logged in
$u = current_user();
$rows[] = ['Login', $u ? $ok(true) : $ok(false), $u ? 'role = <b>' . htmlspecialchars($u['role'] ?? '-') . '</b>' : 'belum login — login dulu lalu buka halaman ini lagi'];
$rows[] = ['Role superadmin', $ok(function_exists('is_superadmin') && is_superadmin()), 'tombol ✕ hanya muncul untuk role superadmin'];

// 2. New files present + actually new
$files = [
    'includes/missing_exempt.php'   => 'missing_exempt_button',
    'ajax/missing_exempt.php'       => null,
    'assets/js/missing-exempt.js'   => null,
    'view_assy_checksheets.php'     => 'missing_exempt_',
    'view_checksheets.php'          => 'missing_exempt_',
    'includes/app_bottom.php'       => 'missing-exempt.js',
    'assets/css/style.css'          => 'missing-exempt-btn',
];
foreach ($files as $f => $needle) {
    $path = __DIR__ . '/' . $f;
    $exists = is_file($path);
    $isNew = $exists && ($needle === null || strpos((string)file_get_contents($path), $needle) !== false);
    $info = !$exists ? 'file tidak ada di server' : (!$isNew ? 'file ada tapi masih VERSI LAMA' : 'versi baru · diubah ' . date('d/m/Y H:i', filemtime($path)));
    $rows[] = ['File ' . $f, $ok($isNew), $info];
}

// 3. Table
try {
    $pdo = get_db();
    $n = $pdo->query('SELECT COUNT(*) FROM t_missing_exempt')->fetchColumn();
    $rows[] = ['Tabel t_missing_exempt', $ok(true), "ada · $n tanggal ditandai"];
} catch (Throwable $e) {
    $rows[] = ['Tabel t_missing_exempt', $ok(false), 'belum ada — jalankan db/migrations/2026_12_missing_exempt.sql'];
}

// 4. PHP opcache may keep serving the old file for a while
$oc = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
$rows[] = ['PHP OPcache', $oc && !empty($oc['opcache_enabled']) ? 'aktif' : 'tidak aktif', $oc && !empty($oc['opcache_enabled']) ? 'kalau file sudah baru tapi tampilan belum berubah: restart Apache/PHP' : ''];

$rows[] = ['Lokasi folder', '', htmlspecialchars(__DIR__)];
$rows[] = ['Database', '', htmlspecialchars(DB_NAME)];
?>
<!doctype html><html><head><meta charset="utf-8"><title>Cek tombol ✕</title>
<style>body{font-family:system-ui,sans-serif;padding:20px}td{padding:6px 12px;border-bottom:1px solid #eee}</style></head>
<body><h2>Cek tombol ✕ (tidak ada pengerjaan)</h2><table>
<?php foreach ($rows as $r): ?><tr><td><?= $r[0] ?></td><td><?= $r[1] ?></td><td><?= $r[2] ?></td></tr><?php endforeach; ?>
</table><p style="color:#888">Hapus file cek_exempt.php dari server setelah selesai.</p></body></html>
