<?php
/*
 * index_user.php — Main Authenticated Portal Entry Point (matches new3/index_user.php)
 *
 * Keeps ONLY code that is common to ALL pages:
 *   1. Central session check: require_login()
 *   2. Common UI preference toggle (?ajax=preferences)
 *   3. Thin dispatcher forwarding ?ajax= to its own module file
 *   4. Header + switch($page)/switch($subpage) + Footer
 */

require_once __DIR__ . '/include/session.php';

$ajax = isset($_REQUEST['ajax']) ? strtolower(trim((string)$_REQUEST['ajax'])) : '';

/* ==========================================================================
 * CENTRAL SESSION CHECK (ONE PLACE FOR THE ENTIRE PORTAL)
 * ========================================================================== */
$session = require_login($ajax !== '');

$oid               = $session['oid'];
$uid               = $session['uid'];
$custName          = $session['name'];
$custUser          = $session['user'];
$customer          = $session['customer'];
$session_user_role = strtolower(trim((string)(isset($customer['role']) ? $customer['role'] : 'customer')));

/* ==========================================================================
 * AJAX DISPATCHER (only the requested module runs — no cross-page overhead)
 * ========================================================================== */
if ($ajax !== '') {
    try {
        switch ($ajax) {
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

            case 'dashboard':
                require_once(__DIR__ . '/dashboard/customer.php');
                break;

            case 'invoices':
            case 'invoice_detail':
            case 'invoice_pdf':
                require_once(__DIR__ . '/invoices/all_invoices.php');
                break;

            case 'orders':
                require_once(__DIR__ . '/orders/ongoing_orders.php');
                break;

            case 'analytics':
                require_once(__DIR__ . '/analytics/analytics.php');
                break;

            case 'profile':
                require_once(__DIR__ . '/user/user_profile.php');
                break;

            default:
                json_err('Unknown AJAX endpoint', 404);
        }
    } catch (Exception $e) {
        json_err($e->getMessage(), 500);
    }
    exit;
}

/* ==========================================================================
 * PAGE ROUTER (matches new3/index_user.php switch($page) / switch($subpage))
 * ========================================================================== */
$page    = isset($_GET['page']) ? strtolower(trim((string)$_GET['page'])) : '';
$subpage = isset($_GET['subpage']) ? strtolower(trim((string)$_GET['subpage'])) : '';

$pageTitles = array(
    'dashboard' => 'Dashboard',
    'invoices'  => 'Invoices',
    'orders'    => 'Ongoing Orders',
    'analytics' => 'Analytics',
    'user'      => 'My Profile',
);
$activeTab = isset($pageTitles[$page]) ? $page : 'dashboard';
$pageTitle = $pageTitles[$activeTab];

require_once __DIR__ . '/include/header.php';
require_once __DIR__ . '/include/footer.php';

render_portal_header($session, $activeTab, $pageTitle);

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
