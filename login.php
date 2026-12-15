<?php
/**
 * Sign-in now happens in One YADIN, so this page no longer asks anything.
 *
 * includes/sso.php (the auto_prepend gate) has already read the portal
 * session, checked the grant for system 42 and called establish_session_for()
 * by the time this file runs — so anyone reaching here is signed in and all
 * that is left is to send them where they were going. The old name-picker
 * (choose your name from a list, no password) is gone on purpose: it let
 * anybody sign in as anybody.
 *
 * The page is kept rather than deleted because require_login() in
 * includes/auth.php still points at it, and an old bookmark or a cached form
 * post should land somewhere sensible instead of a 404.
 *
 * sso.php is required explicitly, and first, so this page still does the right
 * thing if the .htaccess prepend line is ever lost — it is a no-op when the
 * gate is working, because require_once sees it is already loaded.
 */
require_once __DIR__ . '/includes/sso.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$next = $_GET['next'] ?? ($_POST['next'] ?? 'index.php');
// Only allow relative redirects within this app.
if (!preg_match('#^[a-zA-Z0-9_\-./]+\.php(\?.*)?$#', $next)) {
    $next = 'index.php';
}

header('Location: ' . (current_user() !== null ? $next : 'index.php'));
exit;
