<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/auth.php';
require_once dirname(__DIR__, 3) . '/db/invoices.php';
require_once dirname(__DIR__, 3) . '/db/invoice_details.php';
require_once dirname(__DIR__, 3) . '/db/orders.php';

function require_customer_api(): array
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
        'name' => (string)($customer['acct_name'] ?: $customer['user_name']),
        'user' => (string)$customer['user_name'],
    ];
}

function fmt_date_abpt(?string $val): string
{
    $raw = trim((string)$val);
    if ($raw === '' || $raw === '-' || str_starts_with($raw, '0000-00-00')) {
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

function inr_fmt($num): string
{
    $n = round((float)($num ?? 0));
    $neg = $n < 0;
    $s = (string)abs((int)$n);
    if (strlen($s) > 3) {
        $s = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($s, 0, -3)) . ',' . substr($s, -3);
    }
    return ($neg ? '-' : '') . '₹' . $s;
}
