<?php
/**
 * SIMULASI (lokal saja — JANGAN diupload ke server).
 * "Mulai" membuat aplikasi menganggap hari ini Sabtu 19/12/2026 (cookie
 * dp_sim_today, hanya dibaca di localhost), lalu logout supaya alurnya
 * dicoba dari login. "Selesai" mengembalikan tanggal asli dan menghapus
 * keterangan simulasi.
 */
require_once __DIR__ . '/config/db.php';
$SIM = '2026-12-19';

$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (!in_array($host, ['localhost', '127.0.0.1'], true)) { http_response_code(404); exit; }

$act = $_GET['act'] ?? '';
if ($act === 'mulai' || $act === 'selesai') {
    if ($act === 'mulai') {
        setcookie('dp_sim_today', $SIM, 0, '/');
    } else {
        setcookie('dp_sim_today', '', time() - 3600, '/');
        try { get_db()->prepare('DELETE FROM t_offday_reason WHERE tanggal = ?')->execute([$SIM]); } catch (Throwable $e) {}
    }
    $_SESSION = [];
    session_destroy();
    header('Location: ' . ($act === 'mulai' ? 'login.php' : 'simulasi_sabtu.php'));
    exit;
}
$aktif = ($_COOKIE['dp_sim_today'] ?? '') === $SIM;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simulasi Sabtu — Daily Prod</title>
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
    <style>
        body { min-height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center; padding: 24px; background: var(--bg); font-family: Inter, sans-serif; }
        .card { max-width: 440px; background: var(--surface); border: 1px solid var(--line); border-radius: 20px; box-shadow: var(--shadow-md); padding: 26px 28px; }
        h1 { margin: 0 0 6px; font: 700 20px Oswald, sans-serif; text-transform: uppercase; color: var(--brand-ink); }
        p, li { font-size: 13.5px; color: var(--fg-2); line-height: 1.55; }
        ol { padding-left: 18px; margin: 10px 0 18px; }
        .btn { display: block; text-align: center; padding: 13px; border-radius: 12px; font-weight: 600; text-decoration: none; }
        .go { background: var(--brand); color: #fff; }
        .stop { background: var(--surface-2); color: var(--fg); border: 1px solid var(--line-strong); margin-top: 8px; }
        .tag { display: inline-block; background: #f7c948; color: #4a3500; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 99px; }
    </style>
</head>
<body>
<div class="card">
    <span class="tag"><?= $aktif ? 'SIMULASI AKTIF' : 'SIMULASI' ?></span>
    <h1 style="margin-top:8px;">Coba hari Sabtu</h1>
    <p>Aplikasi akan menganggap hari ini <b>Sabtu, 19 Desember 2026</b>, hanya di laptop ini.</p>
    <ol>
        <li>Klik <b>Mulai</b>. Kamu otomatis logout.</li>
        <li>Login dengan nama siapa saja.</li>
        <li>Muncul halaman keterangan masuk kerja. Isi, lalu lanjut ke aplikasi.</li>
        <li>Keterangannya tampil di pojok kanan atas, dan ada di menu YADIN Calendar.</li>
    </ol>
    <a class="btn go" href="?act=mulai"><?= $aktif ? 'Mulai ulang dari login' : 'Mulai simulasi' ?> &rarr;</a>
    <?php if ($aktif): ?><a class="btn stop" href="?act=selesai">Selesai — kembali ke tanggal asli</a><?php endif; ?>
</div>
</body>
</html>
