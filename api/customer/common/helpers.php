<?php
$abptRoot = dirname(dirname(dirname(__DIR__)));
require_once $abptRoot . '/includes/auth.php';
require_once $abptRoot . '/db/invoices.php';
require_once $abptRoot . '/db/invoice_details.php';
require_once $abptRoot . '/db/orders.php';

/**
 * Auth guard for all customer API endpoints; returns customer/org/oid/uid/name/user or exits with 401 JSON.
 * Used in: api/customer/dashboard.php, api/customer/invoices.php, api/customer/orders.php, api/customer/analytics.php, api/customer/profile.php
 */
function require_customer_api()
{
    $ctx = get_auth_context();
    $customer = $ctx['customer'];
    if (!$customer) {
        json_err('Customer portal authentication required.', 401);
    }
    return [
        'customer' => $customer,
        'org' => $ctx['org'],
        'oid' => (int)$customer['org_id'],
        'uid' => (int)$customer['user_id'],
        'name' => (string)(!empty($customer['acct_name']) ? $customer['acct_name'] : $customer['user_name']),
        'user' => (string)$customer['user_name'],
    ];
}

/**
 * Formats a YYYY-MM-DD date string into "dd Mon yyyy" without dashes (returns "-" when empty/zero).
 * Used in: api/customer/dashboard.php
 */
function fmt_date_abpt($val)
{
    $raw = trim((string)$val);
    if ($raw === '' || $raw === '-' || strpos($raw, '0000-00-00') === 0) {
        return '-';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $idx = (int)$m[2] - 1;
        if ($idx >= 0 && $idx < 12) {
            return $m[3] . ' ' . $months[$idx] . ' ' . $m[1];
        }
    }
    return $raw;
}

/**
 * Formats a number as an Indian Rupee string with Indian comma grouping (e.g. ₹1,84,685).
 * Used in: api/customer/dashboard.php
 */
function inr_fmt($num)
{
    $n = round((float)(isset($num) ? $num : 0));
    $neg = $n < 0;
    $s = (string)abs((int)$n);
    if (strlen($s) > 3) {
        $s = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($s, 0, -3)) . ',' . substr($s, -3);
    }
    return ($neg ? '-' : '') . '₹' . $s;
}
