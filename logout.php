<?php
/*
 * logout.php — Ends the Active Customer Session and Redirects to Login
 * Matches new3/logout.php style. Works for both AJAX POST and direct GET links.
 */

require_once __DIR__ . '/include/session.php';

try {
    $ctx = getAuthContext();
    if (!empty($ctx['token'])) {
        dbUpdate(tbl_sessions, array('is_active' => 0), 'session_token = ?', array($ctx['token']));
    }
    if (!empty($ctx['customer'])) {
        $c = $ctx['customer'];
        addLog((int)$c['org_id'], (int)$c['user_id'], $c['user_name'], 'Auth', 'Customer Logout', 'Session', $c['user_name'], 'Signed out of portal');
    }
} catch (Exception $ignored) {
}

clearSessionCookie();

$isAjax = ($_SERVER['REQUEST_METHOD'] === 'POST')
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if ($isAjax) {
    jsonOk();
}

header('Location: ' . appUrl('/index.php'));
exit;
