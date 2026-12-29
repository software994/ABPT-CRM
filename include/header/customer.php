<?php
/*
 * include/header/customer.php — Navigation Tabs for Role: 'customer'
 * Matches new3/include/header/<role>.php pattern.
 *
 * To add a new role (e.g. 'vendor'):
 *   1. Create include/header/vendor.php with that role's $header_tabs array.
 *   2. Add an `else if ($session_user_role == 'vendor')` line in include/header.php.
 */

$header_tabs = array(
    'dashboard' => array(
        'label' => 'Dashboard',
        'icon'  => 'dashboard',
        'href'  => '/index_user.php?page=dashboard&subpage=customer',
    ),
    'invoices' => array(
        'label' => 'Invoices',
        'icon'  => 'file',
        'href'  => '/index_user.php?page=invoices&subpage=all_invoices',
    ),
    'orders' => array(
        'label' => 'Ongoing Orders',
        'icon'  => 'package',
        'href'  => '/index_user.php?page=orders&subpage=ongoing_orders',
    ),
    'analytics' => array(
        'label' => 'Analytics',
        'icon'  => 'trending',
        'href'  => '/index_user.php?page=analytics&subpage=analytics',
    ),
);
