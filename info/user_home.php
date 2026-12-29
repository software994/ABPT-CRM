<?php
/*
 * info/user_home.php — Role-Based Default Dashboard Loader
 * Matches new3/info/user_home.php exactly!
 *
 * Define here which dashboard opens for each role on login / default route.
 */

$role_key = strtolower(trim((string)(isset($session_user_role) ? $session_user_role : 'customer')));

if ($role_key == 'customer') {
    require_once(dirname(__DIR__) . '/dashboard/customer.php');
} else {
    // Default fallback dashboard
    require_once(dirname(__DIR__) . '/dashboard/customer.php');
}
