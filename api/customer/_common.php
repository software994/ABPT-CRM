<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/db/invoices.php';
require_once dirname(__DIR__, 2) . '/db/invoice_details.php';
require_once dirname(__DIR__, 2) . '/db/orders.php';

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
