<?php
require_once __DIR__ . '/config/db.php'; // starts this app's own session

/* Clear THIS app's session only (cookie PHPSESSID, host-only to
 * dailycsprod.yadin.com). The portal's session lives in a different cookie
 * under a different name (ONEYADIN_SSO, domain .yadin.com) and is never
 * touched from here — destroying it would sign the person out of every One
 * YADIN app at once, from any one of them. */
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

/* Then hand sign-out to the portal, which is what actually holds the sign-in.
 * Without this the person would land back on index.php and the SSO gate,
 * seeing a live ONEYADIN_SSO cookie, would sign them straight back in.
 *
 * The URL is built here rather than borrowed from includes/sso.php: this page
 * is in DPCS_PUBLIC, so it must keep working even when the gate does not. */
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
$portal = ($host === 'yadin.com' || str_ends_with($host, '.yadin.com'))
    ? "$scheme://yadin.com"
    : "$scheme://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/one-yadin';

header('Location: ' . $portal . '/logout');
exit;
