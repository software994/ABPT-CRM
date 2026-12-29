<?php
/*
 * index_user.php — Main Authenticated Portal Entry Point (matches new3/index_user.php)
 *
 * 1. Runs ONE centralized session check: require_login()
 * 2. Handles all AJAX JSON & PDF proxy requests (?ajax=...)
 * 3. Renders header + switch($page) page file + footer
 */

require_once __DIR__ . '/include/session.php';

$ajax = isset($_REQUEST['ajax']) ? strtolower(trim((string)$_REQUEST['ajax'])) : '';

/* ==========================================================================
 * CENTRAL SESSION CHECK (ONE PLACE FOR THE ENTIRE PORTAL)
 * ========================================================================== */
$session = require_login($ajax !== '');

$oid      = $session['oid'];
$uid      = $session['uid'];
$custName = $session['name'];
$custUser = $session['user'];
$customer = $session['customer'];

/* ==========================================================================
 * AJAX / PDF PROXY HANDLERS (?ajax=...)
 * ========================================================================== */
if ($ajax !== '') {
    try {
        switch ($ajax) {
            case 'dashboard':
                if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    json_err('Method not allowed', 405);
                }
                $invoices = invoices_list_for_customer($oid, $custName, $custUser);
                $ongoing  = orders_list_ongoing($oid, $custName, $custUser, $invoices);
                $billing  = invoices_compute_billing_summary($invoices);

                $updates = array();
                foreach (array_slice($ongoing, 0, 6) as $o) {
                    $t = trim(isset($o['updated_at']) ? (string)$o['updated_at'] : '');
                    if ($t === '' || strpos($t, '0000-00-00') === 0) {
                        $fb = trim(isset($o['order_date']) ? (string)$o['order_date'] : '');
                        $t = ($fb !== '' && strpos($fb, '0000-00-00') !== 0) ? substr($fb, 0, 16) : date('Y-m-d H:i');
                    } else {
                        $t = substr($t, 0, 16);
                    }
                    $updates[] = array(
                        'time' => $t,
                        'message' => 'Your Case ' . $o['caseno'] . ' (' . $o['item_name'] . ') is now at ' . $o['stage'] . ' stage.',
                    );
                }
                foreach (array_slice($invoices, 0, 6) as $inv) {
                    $t = trim(isset($inv['created_at']) ? (string)$inv['created_at'] : '');
                    if ($t === '' || strpos($t, '0000-00-00') === 0) {
                        $fb = trim(isset($inv['invoice_date']) ? (string)$inv['invoice_date'] : '');
                        $t = ($fb !== '' && strpos($fb, '0000-00-00') !== 0) ? substr($fb, 0, 16) : date('Y-m-d H:i');
                    } else {
                        $t = substr($t, 0, 16);
                    }
                    $msg = $inv['status'] === 'Paid'
                        ? 'Invoice ' . $inv['invoice_no'] . ' has been marked as Paid.'
                        : 'Invoice ' . $inv['invoice_no'] . ' (' . inr_fmt($inv['invoice_total']) . ') is ' . $inv['status'] . ' (Due: ' . fmt_date_abpt(isset($inv['due_date']) ? (string)$inv['due_date'] : '') . ').';
                    $updates[] = array('time' => $t, 'message' => $msg);
                }
                usort($updates, 'sort_updates_desc');

                json_ok(array(
                    'kpis' => array(
                        'invoiceCount' => count($invoices),
                        'totalBilled' => $billing['totalBilled'],
                        'balanceDue' => $billing['balanceDue'],
                        'activeCasesCount' => orders_distinct_case_count($ongoing),
                    ),
                    'billing' => $billing,
                    'recentInvoices' => array_slice($invoices, 0, 5),
                    'ongoingOrders' => $ongoing,
                    'latestUpdates' => array_slice($updates, 0, 6),
                ));
                break;

            case 'invoices':
                if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    json_err('Method not allowed', 405);
                }
                json_ok(array('invoices' => invoices_list_for_customer($oid, $custName, $custUser)));
                break;

            case 'invoice_detail':
                require_once __DIR__ . '/include/pdf_helper.php';
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    json_err('Method not allowed', 405);
                }
                $body = read_json_body();
                $invNo = trim(isset($body['invoice_no']) ? (string)$body['invoice_no'] : (isset($body['id']) ? (string)$body['id'] : ''));
                $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $oid, $custName) : null;
                if (!$inv) {
                    json_err('Invoice not found.', 404);
                }
                $found = pdf_find_available($inv);
                logs_add($oid, $uid, $custUser, 'Invoices', 'Viewed Invoice PDF', 'Invoice', $invNo, 'Opened Invoice PDF view');
                json_ok(array(
                    'pdf_available' => $found,
                    'pdf_proxy_url' => $found ? app_url('/index_user.php?ajax=invoice_pdf&invoice_no=' . rawurlencode($invNo)) : '',
                ));
                break;

            case 'invoice_pdf':
                require_once __DIR__ . '/include/pdf_helper.php';
                $invNo = trim(isset($_GET['invoice_no']) ? (string)$_GET['invoice_no'] : '');
                $inv = $invNo !== '' ? invoices_find_for_customer($invNo, $oid, $custName) : null;
                if (!$inv) {
                    http_response_code(404);
                    exit('Invoice Not Found');
                }
                pdf_stream_for_invoice($inv);
                break;

            case 'orders':
                if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    json_err('Method not allowed', 405);
                }
                $invoices = invoices_list_for_customer($oid, $custName, $custUser);
                json_ok(array('orders' => orders_list_ongoing($oid, $custName, $custUser, $invoices)));
                break;

            case 'analytics':
                if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    json_err('Method not allowed', 405);
                }
                $invoices = invoices_list_for_customer($oid, $custName, $custUser);
                $billing  = invoices_compute_billing_summary($invoices);

                $items = array();
                $fromInvoices = false;
                try {
                    $items = invoice_details_item_counts($oid, $custName);
                    $fromInvoices = count($items) > 0;
                } catch (Exception $ignored) {
                }
                if (!$fromInvoices) {
                    $ongoing = orders_list_ongoing($oid, $custName, $custUser, $invoices);
                    $items = orders_item_fallback_counts($ongoing);
                }

                json_ok(array(
                    'billing' => $billing,
                    'items' => $items,
                    'fromInvoices' => $fromInvoices,
                ));
                break;

            case 'profile':
                if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                    json_err('Method not allowed', 405);
                }
                json_ok(array(
                    'customer' => $customer,
                    'sessions' => sessions_list_by_customer($uid),
                    'auditLogs' => logs_list_by_customer($oid, $uid, $custUser),
                ));
                break;

            case 'preferences':
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    json_err('Method not allowed', 405);
                }
                $body = read_json_body();
                if (!isset($body['header_layout'])) {
                    json_err('No preference fields supplied.');
                }
                $layout = $body['header_layout'] === 'vertical' ? 'vertical' : 'horizontal';
                $prefs = read_ui_prefs_cookie();
                $prefs['header_layout'] = $layout;
                write_ui_prefs_cookie($prefs);

                $customer['header_layout'] = $layout;
                logs_add($oid, $uid, $custUser, 'Preferences', 'Switched Layout', 'UI', $layout);
                json_ok(array('customer' => $customer));
                break;

            default:
                json_err('Unknown AJAX endpoint', 404);
        }
    } catch (Exception $e) {
        json_err($e->getMessage(), 500);
    }
    exit;
}

/**
 * Comparator sorting dashboard update items newest-first by timestamp string.
 * Used in: index_user.php (ajax=dashboard)
 */
function sort_updates_desc($a, $b)
{
    return strcmp($b['time'], $a['time']);
}

$session_user_role = strtolower(trim((string)(isset($customer['role']) ? $customer['role'] : 'customer')));

/* ==========================================================================
 * PAGE ROUTER (matches new3/index_user.php switch($page) / switch($subpage))
 * ========================================================================== */
$page    = isset($_GET['page']) ? strtolower(trim((string)$_GET['page'])) : '';
$subpage = isset($_GET['subpage']) ? strtolower(trim((string)$_GET['subpage'])) : '';

if ($page === 'overview') {
    $page = 'dashboard';
} elseif ($page === 'cases') {
    $page = 'orders';
} elseif ($page === 'profile') {
    $page = 'user';
    $subpage = 'user_profile';
}

$activeTabMap = array(
    'dashboard' => 'dashboard',
    'invoices'  => 'invoices',
    'orders'    => 'orders',
    'analytics' => 'analytics',
    'user'      => 'profile',
);
$activeTab = isset($activeTabMap[$page]) ? $activeTabMap[$page] : 'dashboard';

$pageTitles = array(
    'dashboard' => 'Dashboard',
    'invoices'  => 'Invoices',
    'orders'    => 'Ongoing Orders',
    'analytics' => 'Analytics',
    'profile'   => 'My Profile',
);

require_once __DIR__ . '/include/header.php';
require_once __DIR__ . '/include/footer.php';

render_portal_header($session, $activeTab, $pageTitles[$activeTab]);

switch ($page) {
    case 'dashboard':
        switch ($subpage) {
            case 'customer':
                require_once(__DIR__ . '/dashboard/customer.php');
                break;

            default:
                require_once(__DIR__ . '/info/user_home.php');
                break;
        }
        break;

    case 'invoices':
        switch ($subpage) {
            case 'all_invoices':
            default:
                require_once(__DIR__ . '/invoices/all_invoices.php');
                break;
        }
        break;

    case 'orders':
        switch ($subpage) {
            case 'ongoing_orders':
            default:
                require_once(__DIR__ . '/orders/ongoing_orders.php');
                break;
        }
        break;

    case 'analytics':
        switch ($subpage) {
            case 'analytics':
            default:
                require_once(__DIR__ . '/analytics/analytics.php');
                break;
        }
        break;

    case 'user':
        switch ($subpage) {
            case 'user_profile':
            default:
                require_once(__DIR__ . '/user/user_profile.php');
                break;
        }
        break;

    default:
        require_once(__DIR__ . '/info/user_home.php');
        break;
}
?>
<script>
  var CUST_ACCT_NAME = <?php echo json_encode($custName); ?>;
  var CUST_LAYOUT = <?php echo json_encode(isset($customer['header_layout']) ? $customer['header_layout'] : 'horizontal'); ?>;
  /**
   * Toggles the top-right profile mega dropdown open/closed.
   * Used in: include/header.php (avatar button onclick)
   */
  function toggleProfileMenu(ev) {
    var el = document.getElementById('custProfileMega');
    if (!el) return;
    if (ev && ev.stopPropagation) ev.stopPropagation();
    el.classList.toggle('is-hidden');
  }
  window.addEventListener('click', function () {
    var el = document.getElementById('custProfileMega');
    if (el) el.classList.add('is-hidden');
  });
</script>
<?php
render_footer($custUser, true);
