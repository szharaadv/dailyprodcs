<?php
/**
 * One YADIN SSO gate for the Daily Production Check Sheet.
 *
 * Loaded through `php_value auto_prepend_file` in the app's .htaccess, so it
 * runs before every PHP page of this app without a single page having to
 * require it. IF THAT .htaccess LINE IS EVER LOST (a redeploy, a git clean),
 * the whole gate goes silent and the app falls back to its old name-picker
 * login — so check that line first if sign-in behaviour ever looks wrong.
 *
 * WHAT IT DOES
 *   1. reads the portal's shared session cookie (ONEYADIN_SSO, .yadin.com)
 *   2. takes the role One YADIN published for system 42
 *   3. finds the matching m_user row BY EMPLOYEE NUMBER and calls
 *      establish_session_for() — the app's own session seam, already written
 *      for this (see includes/auth.php)
 *
 * So nobody ever sees login.php again: the portal authenticates, this maps the
 * person onto their m_user row, and the app behaves exactly as if they had
 * picked their own name.
 *
 * WHAT STAYS LOCAL
 * One YADIN owns identity — name, employee number, email — and `role`
 * (superadmin / admin / user; the role names in the portal are deliberately
 * this app's own three, so the grant IS the app role). All of those are
 * rewritten from the portal on every sign-in, which is why they are read-only
 * in Management -> Users.
 *
 * `title` (Operator / Staff / Foreman / Supervisor, which drives the FO Pump
 * sign-off chain) comes from the hub too — from Employee Master's `position`,
 * since One YADIN itself has no such field. Checked against the roster before
 * switching it on: the master reproduced 16 of the 20 titles exactly, fixed
 * two (Sintiara's was the meaningless "Mrs. Raharjo") and had nothing for the
 * two contract workers, whose existing value is therefore left alone.
 *
 * The ONLY thing still set in this app is m_user_section ("Visible on check
 * sheets") — which check sheet a person may be picked on as "Checked by".
 * Nothing in the hub knows or could know that.
 *
 * ROLE FRESHNESS
 * The portal also publishes system_id => [roles] into its session at login
 * (login_user() in one-yadin/includes/auth.php) so apps need not query
 * one_yadin at all. This app does not rely on that, because the snapshot is
 * only as fresh as the person's last PORTAL sign-in: a grant made in the
 * Access Console would not reach them, and a revoke would not either, until
 * they signed out of the hub and back in. That caught us twice during
 * rollout.
 *
 * Instead the grant is read live from one_yadin.system_access_roles on every
 * request. This app can do that where ship. cannot: config/db.php connects as
 * root on the same MySQL server, so the portal's tables are already reachable
 * — no widened grant, no second connection. Cost is one indexed SELECT per
 * request; the gain is that granting access is a single action with no "now
 * ask them to sign out and back in" attached. The login-time snapshot is kept
 * only as a fallback for the (near-impossible) case of the portal tables
 * being unreadable while this app's own database is fine.
 */

if (defined('DPCS_SSO_LOADED')) {
    return;
}
define('DPCS_SSO_LOADED', true);

/** This app's id in one_yadin.systems. Must match the registered row. */
define('DPCS_SYSTEM_ID', 42);

/**
 * Pages that must keep working with no portal session at all.
 *   dashboard_public.php - the shop-floor status board, public by design
 *   logout.php           - has to run AFTER sign-out, when there is no session
 * login.php is deliberately NOT here: the gate signs people in before it is
 * reached, and login.php is now only a redirect onward.
 */
define('DPCS_PUBLIC', ['dashboard_public.php', 'logout.php']);

/** Portal base URL, on whichever scheme this request arrived on. */
function dpcs_portal_base(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
    $onBase = ($host === 'yadin.com' || str_ends_with($host, '.yadin.com'));
    return $onBase
        ? "$scheme://yadin.com"
        : "$scheme://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/one-yadin";
}

/** Absolute URL of the page being requested, to return to after signing in. */
function dpcs_here(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return "$scheme://" . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/');
}

/**
 * A small standalone "you cannot come in" page.
 *
 * It cannot use app_top.php / the sidebar: those expect a signed-in user, and
 * in every case that lands here there isn't one. A redirect with a toast would
 * be lost, so say it plainly on its own page.
 */
function dpcs_stop(string $heading, string $body, string $hint = ''): void
{
    $portal = dpcs_portal_base();
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">',
         '<meta name="viewport" content="width=device-width,initial-scale=1">',
         '<title>Daily Prod &mdash; tidak ada akses</title>',
         '<style>body{font:15px/1.6 Inter,system-ui,sans-serif;background:#f7f5f4;color:#241e1c;',
         'display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:24px}',
         '.c{background:#fff;border:1px solid #e7e1df;border-radius:18px;padding:32px 34px;max-width:440px;',
         'box-shadow:0 12px 34px -20px rgba(0,0,0,.35)}',
         '.m{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;',
         'background:linear-gradient(145deg,#9b3328,#7f2a22);color:#fff;font:700 18px Oswald,sans-serif;margin-bottom:18px}',
         'h1{font:700 18px Oswald,sans-serif;text-transform:uppercase;letter-spacing:.03em;margin:0 0 10px}',
         'p{margin:0 0 14px;color:#5d5350}.h{font-size:12.5px;color:#8a7d79}',
         'a{color:#9b3328;font-weight:600;text-decoration:none}a:hover{text-decoration:underline}</style>',
         '</head><body><div class="c"><div class="m">DP</div>',
         '<h1>', htmlspecialchars($heading), '</h1>',
         '<p>', htmlspecialchars($body), '</p>',
         $hint !== '' ? '<p class="h">' . htmlspecialchars($hint) . '</p>' : '',
         '<p><a href="', htmlspecialchars($portal . '/systems'), '">&larr; Kembali ke One YADIN</a></p>',
         '</div></body></html>';
    exit;
}

/**
 * Reads the portal's session and returns its user array, or null.
 *
 * Must run before this app's own session is opened: it borrows the one session
 * slot PHP gives a request and hands it back pointed at this app's session, so
 * config/db.php's session_start() opens the right one.
 */
function dpcs_read_portal_user(): ?array
{
    if (empty($_COOKIE['ONEYADIN_SSO'])) {
        return null;                       // never signed in at the portal
    }
    if (session_status() !== PHP_SESSION_NONE) {
        return null;                       // too late to read it safely
    }

    /* The server has session.use_strict_mode=0, which would let an
     * attacker-chosen ONEYADIN_SSO value create a brand-new empty session
     * file. On for the read, back to the server default afterwards so this
     * gate changes nothing about the app's own session handling. */
    $savedStrict = ini_get('session.use_strict_mode');
    ini_set('session.use_strict_mode', '1');

    /* session_set_cookie_params() writes GLOBAL ini values, and config/db.php
     * starts the app session without naming a domain. Without putting these
     * back, the '.yadin.com' below would stick to this app's own PHPSESSID
     * cookie and broadcast it to every app on the domain. */
    $savedCookie = session_get_cookie_params();

    session_name('ONEYADIN_SSO');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '.yadin.com',
        // Not Secure, matching one-yadin: the hub is reached over http AND
        // https, and a Secure cookie set over https is never sent to an http
        // app, which breaks SSO silently.
        'secure'   => false,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    $user = $_SESSION['user'] ?? null;
    session_write_close();

    session_set_cookie_params($savedCookie);
    session_name('PHPSESSID');
    ini_set('session.use_strict_mode', $savedStrict === false ? '0' : (string) $savedStrict);

    /* session_write_close() does NOT clear the current session id. Without the
     * next line, config/db.php's session_start() reopens the PORTAL's session
     * file under the name PHPSESSID, and anything this app writes to
     * $_SESSION lands in the portal's session — which, when the app clears it
     * on logout, signs the person out of every One YADIN app at once. This was
     * reproduced while integrating the PPIC dashboard; do not remove it. */
    session_id(!empty($_COOKIE['PHPSESSID']) ? $_COOKIE['PHPSESSID'] : session_create_id());

    return (is_array($user) && isset($user['id'])) ? $user : null;
}

/**
 * This person's job title, from Employee Master, in the four words this app's
 * sign-off chain understands.
 *
 * "Assistant Foreman" collapses to Foreman, which is what the roster already
 * did by hand. Anything else — Manager, a blank position, a contract worker
 * with none recorded — returns null, and the caller then leaves whatever the
 * app already had rather than dropping somebody out of the sign-off chain on
 * the strength of a missing field.
 *
 * employee_number is CAST and COLLATEd on both sides: one_yadin and
 * employee_masters store it as utf8mb4_unicode_ci, dailyprod as
 * utf8mb4_general_ci, and MySQL refuses to compare them otherwise.
 */
function dpcs_master_title(PDO $pdo, string $employeeNumber): ?string
{
    $stmt = $pdo->prepare(
        'SELECT p.position_name
           FROM employee_masters.employee e
           LEFT JOIN employee_masters.position p ON p.position_id = e.position_id
          WHERE CAST(e.employee_number AS CHAR) COLLATE utf8mb4_general_ci
              = CAST(? AS CHAR) COLLATE utf8mb4_general_ci
          LIMIT 1'
    );
    $stmt->execute([$employeeNumber]);
    $position = (string) ($stmt->fetchColumn() ?: '');

    switch ($position) {
        case 'Operator':          return 'Operator';
        case 'Staff':             return 'Staff';
        case 'Foreman':           return 'Foreman';
        case 'Assistant Foreman': return 'Foreman';
        case 'Supervisor':        return 'Supervisor';
        default:                  return null;
    }
}

/**
 * The portal's name, in the form this app shows it.
 *
 * employee_masters stores names in CAPS ("BASUKI RACHMAN"), which shouts on a
 * printed check sheet, so it is title-cased here. Initials keep their dot
 * ("M. Chevi Aldi Pratama"). This is the ONLY place the displayed form is
 * decided, so dropdowns, headers and the Users page can never disagree.
 */
function dpcs_display_name(string $raw): string
{
    $raw = trim((string) preg_replace('/\s+/u', ' ', $raw));
    if ($raw === '') {
        return '';
    }
    return mb_convert_case(mb_strtolower($raw, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

/**
 * The app role this person holds, read LIVE from the portal's own tables.
 * Highest wins; null means no grant at all, which is what keeps somebody out.
 *
 * Keyed on the portal's user id (an int straight out of its session) rather
 * than the employee number, so this needs no COLLATE: one_yadin's
 * employee_number is utf8mb4_unicode_ci while dailyprod's is
 * utf8mb4_general_ci, and joining those two directly is an error.
 *
 * system_access_roles alone is the authority, exactly as login_user() treats
 * it — system_access says a card is visible, these rows say what the person
 * may do.
 */
function dpcs_live_role(PDO $pdo, int $portalUserId): ?string
{
    $stmt = $pdo->prepare(
        'SELECT role FROM one_yadin.system_access_roles WHERE system_id = ? AND user_id = ?'
    );
    $stmt->execute([DPCS_SYSTEM_ID, $portalUserId]);
    $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach (['superadmin', 'admin', 'user'] as $r) {
        if (in_array($r, $roles, true)) {
            return $r;
        }
    }
    return null;
}

/**
 * Fallback only: the role One YADIN published into its session at login. Used
 * when the portal's tables cannot be read — see ROLE FRESHNESS above.
 */
function dpcs_role_from(array $portalUser): ?string
{
    $roles = $portalUser['system_roles'][DPCS_SYSTEM_ID] ?? [];
    if (!is_array($roles)) {
        return null;
    }
    foreach (['superadmin', 'admin', 'user'] as $r) {
        if (in_array($r, $roles, true)) {
            return $r;
        }
    }
    return null;
}

// ---------------------------------------------------------------------------
// The gate itself. Wrapped in a closure so none of its locals leak into the
// global scope that every page of this app then runs in.
// ---------------------------------------------------------------------------
(function (): void {

    if (PHP_SAPI === 'cli') {
        return;                            // cron / maintenance scripts
    }
    if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), DPCS_PUBLIC, true)) {
        return;                            // public pages, see DPCS_PUBLIC
    }

    $portalUser = dpcs_read_portal_user();

    if (!$portalUser) {
        header('Location: ' . dpcs_portal_base() . '/login?return=' . urlencode(dpcs_here()));
        exit;
    }

    // From here on this app's own session is open (PHPSESSID, host-only).
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/auth.php';

    $pdo = get_db();

    try {
        $role = dpcs_live_role($pdo, (int) ($portalUser['id'] ?? 0));
    } catch (PDOException $e) {
        // The portal's tables are unreadable but this app's are fine — all but
        // impossible on one MySQL server. Fall back to what the portal put in
        // its session at login rather than locking everybody out.
        $role = dpcs_role_from($portalUser);
    }

    if ($role === null) {
        dpcs_stop(
            'Belum punya akses',
            'Anda sudah masuk One YADIN, tetapi belum diberi akses ke Daily Production Check Sheet.',
            'Minta akses lewat kartu aplikasi di One YADIN, atau hubungi IT.'
        );
    }

    $emp = trim((string) ($portalUser['employee_number'] ?? ''));

    if ($emp === '') {
        dpcs_stop(
            'Nomor karyawan kosong',
            'Akun One YADIN Anda tidak punya nomor karyawan, jadi tidak bisa dicocokkan dengan daftar pengguna aplikasi ini.',
            'Hubungi IT untuk melengkapi data akun portal Anda.'
        );
    }

    $stmt = $pdo->prepare('SELECT id, name, email, role, title, is_active FROM m_user WHERE employee_number = ?');
    $stmt->execute([$emp]);
    $u = $stmt->fetch();

    if (!$u) {
        /* Nobody is mapped to this employee number yet. Before inventing a
         * row, adopt an existing unmapped row whose name is exactly the
         * portal's — that quietly finishes the name-to-number matching for
         * anyone who was added by hand after the migration. */
        $adopt = $pdo->prepare(
            'UPDATE m_user SET employee_number = ?
              WHERE employee_number IS NULL AND UPPER(name) = UPPER(?) LIMIT 1'
        );
        $adopt->execute([$emp, (string) ($portalUser['name'] ?? '')]);

        if ($adopt->rowCount() === 0) {
            /* Still nothing, so create the row. Safe to do here, unlike in the
             * Machining Dashboard: a new m_user row has no m_user_section
             * assignments and no `title`, which means the person is not
             * offered in any check sheet's "Checked by" picker and is not in
             * the FO Pump sign-off chain. They can open the app at the role
             * the portal granted, and a superadmin fills in title + sections
             * in Management -> Users. Nothing is granted by omission. */
            $name = dpcs_display_name((string) ($portalUser['name'] ?? '')) ?: $emp;
            try {
                $pdo->prepare('INSERT INTO m_user (name, employee_number, role, email, is_active) VALUES (?, ?, ?, ?, 1)')
                    ->execute([$name, $emp, $role, $portalUser['email'] ?? null]);
            } catch (PDOException $e) {
                // m_user.name is UNIQUE and somebody else already holds this
                // exact name — keep both rows distinguishable.
                $pdo->prepare('INSERT INTO m_user (name, employee_number, role, email, is_active) VALUES (?, ?, ?, ?, 1)')
                    ->execute(["$name ($emp)", $emp, $role, $portalUser['email'] ?? null]);
            }
        }

        $stmt->execute([$emp]);
        $u = $stmt->fetch();
    }

    if (!$u) {
        dpcs_stop('Gagal menyiapkan akun', 'Tidak bisa membuat data pengguna untuk nomor karyawan ' . $emp . '.');
    }

    if (!$u['is_active']) {
        dpcs_stop(
            'Akun dinonaktifkan',
            'Nama Anda ada di aplikasi ini tetapi statusnya non-aktif, jadi belum bisa membuka check sheet.',
            'Minta superadmin mengaktifkan kembali di Management -> Users.'
        );
    }

    // One YADIN is the authority on role: keep the local column in step so the
    // Users page and anything reading m_user.role tell the same story.
    if ($u['role'] !== $role) {
        $pdo->prepare('UPDATE m_user SET role = ? WHERE id = ?')->execute([$role, $u['id']]);
        $u['role'] = $role;
    }

    /* ...and on identity. The name here is what every "Checked by" dropdown and
     * printed check sheet shows, so this is what makes the app agree with the
     * hub about who somebody is — it is how the old placeholder row called
     * "Admin" becomes a real person. Only written when it actually differs, so
     * the common case is a read and nothing more.
     *
     * Signed history is safe: check sheets reference m_user.id, never the name. */
    $wantName  = dpcs_display_name((string) ($portalUser['name'] ?? '')) ?: $u['name'];
    $wantEmail = trim((string) ($portalUser['email'] ?? '')) ?: null;

    // Null means Employee Master has no position this app can use — keep what
    // is already there rather than blanking somebody out of the sign-off chain.
    try {
        $wantTitle = dpcs_master_title($pdo, $emp) ?? $u['title'];
    } catch (PDOException $e) {
        $wantTitle = $u['title'];          // Employee Master unreadable
    }

    if ($u['name'] !== $wantName
        || ($u['email'] ?? null) !== $wantEmail
        || ($u['title'] ?? null) !== $wantTitle) {
        try {
            $pdo->prepare('UPDATE m_user SET name = ?, email = ?, title = ? WHERE id = ?')
                ->execute([$wantName, $wantEmail, $wantTitle, $u['id']]);
            $u['name']  = $wantName;
            $u['email'] = $wantEmail;
            $u['title'] = $wantTitle;
        } catch (PDOException $e) {
            // m_user.name is UNIQUE and a different row already holds this exact
            // name. Keep the two people distinguishable rather than refusing to
            // sign this one in.
            $pdo->prepare('UPDATE m_user SET name = ?, email = ?, title = ? WHERE id = ?')
                ->execute(["$wantName ($emp)", $wantEmail, $wantTitle, $u['id']]);
            $u['name']  = "$wantName ($emp)";
            $u['email'] = $wantEmail;
            $u['title'] = $wantTitle;
        }
    }

    establish_session_for($u);
    $_SESSION['sso_employee_number'] = $emp;
})();
