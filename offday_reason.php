<?php
/**
 * Right after login on a plain Saturday / Sunday (not a holiday, not a YADIN
 * "Working Day"): the user says why they work today — Lembur / Ganti hari
 * kerja / View — once per day. require_login() sends them here; after
 * saving they continue to where they were going.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/calendar_lib.php';
$pdo = get_db();

$next = $_GET['next'] ?? ($_POST['next'] ?? 'index.php');
if (!preg_match('#^/?[a-zA-Z0-9_\-./]+\.php(\?.*)?$#', $next)) $next = 'index.php';

$me = current_user();
if (!$me) {
    header('Location: login.php?next=' . urlencode($next));
    exit;
}
$uid = (int)($me['id'] ?? 0);
$today = offday_today();
if (day_kind($pdo, $today) !== 'weekend' || offday_reason($pdo, $uid, $today)) {
    header('Location: ' . $next); // nothing to ask today
    exit;
}

$jenisList = offday_jenis_labels();
$jenis = (string)($_POST['jenis'] ?? '');
$ket = trim(preg_replace('/\s+/', ' ', (string)($_POST['keterangan'] ?? '')));
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($jenisList[$jenis])) {
        $error = 'Choose why you are working today first.';
    } else {
        $pdo->prepare(
            'INSERT INTO t_offday_reason (user_id, tanggal, jenis, keterangan) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE jenis = VALUES(jenis), keterangan = VALUES(keterangan)'
        )->execute([$uid, $today, $jenis, $ket !== '' ? mb_substr($ket, 0, 255) : null]);
        $_SESSION['offday_ok'][$uid . '|' . $today] = true;
        header('Location: ' . $next);
        exit;
    }
}

$hari = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$t = strtotime($today);
$icons = ['lembur' => '⏱️', 'ganti_hari' => '🔁', 'view' => '👁️'];
$hints = ['lembur' => 'Extra work outside the schedule', 'ganti_hari' => 'Making up a working day that was given off', 'view' => 'Only viewing check sheets'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekend work reason — Daily Prod</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= @filemtime(__DIR__ . '/assets/css/app.css') ?: 1 ?>">
    <style>
        body {
            min-height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center; padding: 24px;
            background:
                radial-gradient(900px 500px at 15% -10%, rgba(166,58,47,.14), transparent 60%),
                radial-gradient(900px 600px at 110% 120%, rgba(127,42,34,.12), transparent 55%),
                var(--bg);
        }
        .od-card { width: 100%; max-width: 460px; background: var(--surface); border: 1px solid var(--line); border-radius: 20px; box-shadow: var(--shadow-md); overflow: hidden; }
        .od-head { background: linear-gradient(145deg, #9b3328, var(--brand-deep)); color: #fff; padding: 26px 28px 24px; display: flex; align-items: center; gap: 18px; }
        .od-cal { flex: none; width: 74px; border-radius: 14px; background: #fff; color: var(--brand-ink); text-align: center; overflow: hidden; box-shadow: 0 4px 14px rgba(0,0,0,.22); }
        .od-cal-top { background: #f3d9d5; font: 700 11px Inter, sans-serif; letter-spacing: .08em; text-transform: uppercase; padding: 4px 0; }
        .od-cal-day { font: 700 32px/1.05 Oswald, sans-serif; padding: 4px 0 0; }
        .od-cal-mon { font: 600 12px Inter, sans-serif; padding: 0 0 7px; color: var(--fg-3); }
        .od-head h1 { margin: 0; font: 700 20px/1.2 Oswald, sans-serif; text-transform: uppercase; letter-spacing: .02em; }
        .od-head p { margin: 5px 0 0; font-size: 13px; color: rgba(255,255,255,.82); line-height: 1.45; }
        .od-sim { display: inline-block; margin-top: 8px; background: #f7c948; color: #4a3500; font: 700 10.5px Inter, sans-serif; letter-spacing: .06em; padding: 2px 8px; border-radius: 99px; }
        .od-body { padding: 24px 28px 26px; }
        .od-hello { margin: 0 0 4px; font: 600 16px Inter, sans-serif; color: var(--fg); }
        .od-sub { margin: 0 0 18px; font-size: 13px; color: var(--fg-3); line-height: 1.5; }
        .od-label { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--fg-3); margin-bottom: 8px; }
        .od-options { display: flex; flex-direction: column; gap: 8px; margin-bottom: 16px; }
        .od-option { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1.5px solid var(--line-strong); border-radius: 12px; cursor: pointer; transition: border-color .15s, background .15s, box-shadow .15s; }
        .od-option:hover { border-color: var(--brand); }
        .od-option input { position: absolute; opacity: 0; pointer-events: none; }
        .od-option .od-ico { width: 38px; height: 38px; flex: none; border-radius: 10px; background: var(--surface-2); display: flex; align-items: center; justify-content: center; font-size: 19px; }
        .od-option b { display: block; font-size: 14.5px; color: var(--fg); }
        .od-option small { display: block; font-size: 12px; color: var(--fg-3); margin-top: 1px; }
        .od-option .od-check { margin-left: auto; width: 20px; height: 20px; border-radius: 50%; border: 2px solid var(--line-strong); flex: none; }
        .od-option:has(input:checked) { border-color: var(--brand); background: var(--brand-soft); box-shadow: 0 0 0 3px var(--brand-soft); }
        .od-option:has(input:checked) .od-check { border-color: var(--brand); background: var(--brand) url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12l5 5 9-10'/%3E%3C/svg%3E") center/12px no-repeat; }
        .od-option:has(input:checked) .od-ico { background: #fff; }
        .od-text { width: 100%; box-sizing: border-box; padding: 12px 14px; border: 1px solid var(--line-strong); border-radius: 12px; font: 500 14.5px Inter, sans-serif; color: var(--fg); background: var(--surface-2); resize: vertical; min-height: 70px; }
        .od-text:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 4px var(--brand-soft); background: var(--surface); }
        .od-btn { margin-top: 18px; width: 100%; padding: 13px; border: none; border-radius: 12px; background: var(--brand); color: #fff; font: 600 15px Inter, sans-serif; cursor: pointer; box-shadow: 0 4px 14px rgba(127,42,34,.28); }
        .od-btn:hover { background: var(--brand-ink); }
        .od-alert { background: var(--crit-soft); color: var(--crit); border-radius: 10px; padding: 10px 13px; font-size: 13px; font-weight: 500; margin-bottom: 16px; }
        .od-foot { margin: 16px 0 0; text-align: center; font-size: 12.5px; color: var(--fg-3); }
        .od-foot a { color: var(--brand); font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="od-card">
    <div class="od-head">
        <div class="od-cal">
            <div class="od-cal-top"><?= $hari[(int)date('w', $t)] ?></div>
            <div class="od-cal-day"><?= date('j', $t) ?></div>
            <div class="od-cal-mon"><?= $bulan[(int)date('n', $t)] . ' ' . date('Y', $t) ?></div>
        </div>
        <div>
            <h1>Today is not a working day</h1>
            <p>According to the YADIN Calendar, <?= htmlspecialchars(tanggal_hari_id($today)) ?> is a weekend day off.</p>
            <?php if (offday_is_simulated()): ?><span class="od-sim">SIMULATION</span><?php endif; ?>
        </div>
    </div>
    <div class="od-body">
        <p class="od-hello">Hi, <?= htmlspecialchars($me['name']) ?> 👋</p>
        <p class="od-sub">Before filling in check sheets, tell us why you are working today. You only need to do this once today.</p>

        <?php if ($error): ?><div class="od-alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="post">
            <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">
            <span class="od-label">Reason for working</span>
            <div class="od-options">
                <?php foreach ($jenisList as $k => $label): ?>
                <label class="od-option">
                    <input type="radio" name="jenis" value="<?= $k ?>" <?= $jenis === $k ? 'checked' : '' ?> required>
                    <span class="od-ico"><?= $icons[$k] ?></span>
                    <span><b><?= htmlspecialchars($label) ?></b><small><?= htmlspecialchars($hints[$k]) ?></small></span>
                    <span class="od-check"></span>
                </label>
                <?php endforeach; ?>
            </div>
            <label class="od-label" for="keterangan">Note <span style="text-transform:none;letter-spacing:0;font-weight:500">(optional)</span></label>
            <textarea class="od-text" id="keterangan" name="keterangan" maxlength="255" placeholder="e.g. Overtime to meet the export target"><?= htmlspecialchars($ket) ?></textarea>
            <button type="submit" class="od-btn">Save &amp; continue &rarr;</button>
        </form>
        <p class="od-foot">Not <?= htmlspecialchars($me['name']) ?>? <a href="logout.php">Logout</a></p>
    </div>
</div>
</body>
</html>
