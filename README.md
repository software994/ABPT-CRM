# ABPTOne Connect — Developer & Maintenance SOP (`README.md`)

> **Portal URL Pattern:** `index.php` (Login) → `index_user.php?page=<module>&subpage=<file>` (Authenticated Portal)  
> **Runtime Requirement:** Strictly compatible with **PHP 5.4+** through **PHP 8.x** (using PDO).  
> **Styling Rule:** All CSS lives strictly inside [`assets/css/app.css`](assets/css/app.css) (never add `<style>` tags or inline `style="..."` inside PHP files).

---

## 1. Folder & File Structure (At a Glance)

```text
ABPT-CRM/
├── .env                        # Live DB credentials (server-only, never commit)
├── .env.example                # Template for .env
├── .htaccess                   # Blocks .env & directory listing, routes requests
├── architecture/               # DB Architecture ERD & FK relationship diagrams (Mermaid.js)
│   ├── db_architecture.md      # Markdown Mermaid ER Diagram & FK/Join reference table
│   └── db_viewer.html          # Browser-viewable Mermaid diagram viewer
├── db.php                      # PDO DB connection, .env loader, query_all/query_one/exec_run, APP_BASE
├── index.php                   # Login page + 404 handler (redirects active session to dashboard)
├── chk_login.php               # Handles POST login, forgot_password, help_chat
├── logout.php                  # Ends DB session, logs audit event, clears cookie -> index.php
├── index_user.php              # ONE central session guard + shared preferences + ?page/?ajax router
├── include/
│   ├── .htaccess               # Denies direct browser access to include/
│   ├── tables.php              # Table constants (tbl_users, tbl_invoices, tbl_orders, etc.) & schema guard
│   ├── session.php             # require_login(), get_auth_context(), cookie/JSON/date/INR helpers
│   ├── queries.php             # ALL SQL queries in one flat file, grouped by table
│   ├── pdf_helper.php          # Backend-only Invoice / SO PDF URL builder & stream proxy
│   ├── header.php              # HTML <head>, SVG icons/logo/loader helpers, topbar/sidebar/mobile shell
│   ├── header/
│   │   └── customer.php        # Navigation tabs array ($header_tabs) for role = 'customer'
│   └── footer.php              # Toast container + Global Help Chat Widget + closing tags
├── info/
│   └── user_home.php           # Role -> default dashboard router (when ?page is omitted)
├── dashboard/
│   └── customer.php            # Customer Dashboard (?ajax=dashboard + UI view)
├── invoices/
│   └── all_invoices.php        # Invoices List + Search + PDF Modal (?ajax=invoices/invoice_detail/invoice_pdf)
├── orders/
│   └── ongoing_orders.php      # Ongoing Orders / Order Report (?ajax=orders + UI view)
├── analytics/
│   └── analytics.php           # Analytics Tab: Billing Analytics + FY Summary + Most Ordered Items
├── user/
│   └── user_profile.php        # My Profile + Sessions + Audit Log (?ajax=profile + UI view)
└── assets/
    ├── css/app.css             # Master CSS file for the entire portal + login page
    ├── js/app.js               # Shared JS helpers (ABPT.fmtDate, ABPT.inr, ABPT.api, billing chart, loader)
    ├── icon.svg                # Favicon
    └── img/welcome-banner.jpg  # Dashboard welcome banner background
```

---

## 2. Quick Lookup: Where to Edit What

| What you want to change | Exact file(s) to edit |
|---|---|
| Database credentials | `.env` (see `.env.example`) |
| Database table names / auto-columns | `include/tables.php` |
| SQL queries (Users, Sessions, Logs, Orders, Invoices, Items) | `include/queries.php` |
| Login UI / Forgot password form | `index.php` |
| Login validation / Vendor block / Help chat bot replies | `chk_login.php` |
| Session timeout/cookie / central `require_login()` | `include/session.php` |
| Logout redirect or audit log action | `logout.php` |
| Header logo, topbar icons, sidebar layout, My Profile link | `include/header.php` |
| Which navigation tabs a role sees | `include/header/<role>.php` (e.g. `include/header/customer.php`) |
| Which default dashboard a role lands on | `info/user_home.php` + `dashboard/<role>.php` |
| Footer toast / Global Help chat UI & quick chips | `include/footer.php` |
| Dashboard KPIs, Recent Invoices (5), Ongoing Orders preview, Latest Updates | `dashboard/customer.php` |
| Invoices table columns, search fields, PDF modal | `invoices/all_invoices.php` |
| Invoice / SO PDF base URLs (`trading_invoice/`, `trading_so/`) | `include/pdf_helper.php` |
| Ongoing Orders / Order Report columns, search, filtering | `orders/ongoing_orders.php` + `include/queries.php` (`orders_list_ongoing`) |
| Analytics charts, FY summary, Most Ordered Items | `analytics/analytics.php` + `include/queries.php` (`invoices_compute_billing_summary`, `invoice_details_item_counts`) |
| My Profile / Customer Sessions / Audit Log | `user/user_profile.php` + `include/queries.php` |
| Billing Bar Chart SVG, Date (`dd Mon yyyy`), INR (`₹`), Qty formatting | `assets/js/app.js` (`window.ABPT`) |
| Colors, fonts, table dividers/11px font size, responsive mobile CSS | `assets/css/app.css` + bump `ABPT_ASSET_VER` in `include/header.php` |

---

## 3. Detailed SOPs

### SOP 1: How Backend Data Flows in Every Module Page
Each module file has **two parts inside the same file** (so you never have to hunt across folders):
1. **Top PHP block (`if (isset($ajax) && ...)`)** — runs ONLY when JS fetches `index_user.php?ajax=<endpoint>` and exits with `json_ok(...)`.
2. **Bottom HTML + JS block** — renders inside `#custMainBody` when `index_user.php?page=<module>&subpage=<file>` is opened.

**To change backend data on a page:**
- **Dashboard (`dashboard/customer.php`):**
  - Edit the `if (isset($ajax) && $ajax === 'dashboard')` block (lines 7–56) to add/remove KPIs, change the number of Recent Invoices (`array_slice($invoices, 0, 5)`), or change Latest Updates formatting/limit (`array_slice($updates, 0, 6)`).
  - If the underlying SQL needs a new column or filter, edit `invoices_list_for_customer()` or `orders_list_ongoing()` in `include/queries.php`.
- **Invoices (`invoices/all_invoices.php`):**
  - Edit `if ($ajax === 'invoices')` to modify what invoice fields are returned.
  - Edit `if ($ajax === 'invoice_detail')` or `if ($ajax === 'invoice_pdf')` for PDF availability check & audit logging.
  - Remote PDF folders are defined **only** in `include/pdf_helper.php`:
    - `INVOICE_PDF_BASE_PATH` (`.../trading_invoice/`)
    - `SO_PDF_BASE_PATH` (`.../trading_so/`)
- **Ongoing Orders / Order Report (`orders/ongoing_orders.php`):**
  - Edit `if (isset($ajax) && $ajax === 'orders')` in `orders/ongoing_orders.php`.
  - Edit `orders_list_ongoing()` in `include/queries.php` to change SQL columns, PO fallback, expected date fallback, or which order statuses are excluded as completed (`void`, `cancelled`, `delivered`, `closed`, `invoiced`, `fulfilled`, `completed`, or `qty_invoiced >= qty_ordered`).
- **Analytics (`analytics/analytics.php`):**
  - Edit `invoices_compute_billing_summary()` in `include/queries.php` for YoY / Quarterly / Monthly FY calculations (`invoice_subtotal * exchange_rate`).
  - Edit `invoice_details_item_counts()` (and fallback `orders_item_fallback_counts()`) in `include/queries.php` for Most Ordered Items.
- **Profile, Sessions & Audit Log (`user/user_profile.php`):**
  - Edit `if (isset($ajax) && $ajax === 'profile')` in `user/user_profile.php`, or `sessions_list_by_customer()` / `logs_list_by_customer()` in `include/queries.php`.

**To add a completely new `?ajax=<name>` endpoint:**
1. Add the `case '<name>': require_once(__DIR__ . '/<module>/<file>.php'); break;` inside the `switch ($ajax)` block in `index_user.php`.
2. Handle `if (isset($ajax) && $ajax === '<name>') { ... json_ok(...); }` at the top of `<module>/<file>.php`.

---

### SOP 2: How to Change Order Report / Ongoing Orders
Depending on whether you want to change the **backend filter/columns** or the **frontend UI**:

1. **Change which orders are hidden/shown (e.g. include/exclude a status):**
   - Open `include/queries.php` → find `orders_list_ongoing()`.
   - Update the excluded status list:
     ```php
     if (in_array($st, array('void', 'cancelled', 'canceled', 'draft', 'delivered', 'closed', 'invoiced', 'fulfilled', 'completed'), true)) {
         continue;
     }
     ```
2. **Add a new SQL column from `all_orders` (e.g. `sales_person` or `customer_po_date`):**
   - Open `include/queries.php` → `orders_list_ongoing()`.
   - Add it to the `SELECT` list using `pick_existing_col($cols, 'ao', array('sales_person')) AS sales_person`.
3. **Change the Ongoing Orders KPI count on Dashboard:**
   - Open `include/queries.php` → `orders_distinct_case_count()` (currently counts distinct `caseno` values).
4. **Update the Ongoing Orders page UI (`orders/ongoing_orders.php`):**
   - Edit `renderOrders()` to change table headers, cell order, or searchable fields (`hay` array).
5. **Update the Dashboard Ongoing Orders preview card (`dashboard/customer.php`):**
   - Edit `ordRows` and the `<table class="crm-table"><thead>...` inside `renderDash()` in `dashboard/customer.php`.

---

### SOP 3: How to Change Column Order (or Add/Remove Columns) in Any Frontend Table
Every table is rendered cleanly with a **`<thead>` header row** and a **`<tr>` body builder** in the same JS function. **Always update BOTH `<thead>` and `<tr>` in the exact same column sequence** (and update `colspan` on the empty-state `<tr><td colspan="...">`).

Example in **`invoices/all_invoices.php`** (`renderInvoices()`):
1. Reorder or edit `<td>` cells inside `var rows = list.map(function (inv) { ... })`:
   ```javascript
   return '<tr>'
     + '<td><code>' + ABPT.esc(inv.po_no || '-') + '</code></td>'
     + '<td class="cell-nowrap">' + ABPT.esc(ABPT.fmtDate(inv.invoice_date)) + '</td>'
     + '<td><code>' + ABPT.esc(inv.invoice_no) + '</code></td>'
     // ...move or add columns here in the exact order you want
   ```
2. Match the exact same order in `<table class="crm-table"><thead><tr>...</tr></thead>` right below it:
   ```html
   <thead><tr><th>PO No</th><th>Invoice Date</th><th>Invoice No</th>...</tr></thead>
   ```
3. **If adding a new column & wanting it searchable:** add the field (e.g. `inv.new_field`) into `var hay = [ ... ].join(' ').toLowerCase();` inside `.filter(...)`.
4. **If adding/removing columns:** update `colspan="13"` in the two empty-state `"No invoices match your search."` rows so the empty message stays full-width.

**Table locations across the portal:**
- Dashboard → Recent Invoices (5 rows) & Ongoing Orders: `dashboard/customer.php` (`renderDash()`)
- Invoices tab → Full Invoices Table: `invoices/all_invoices.php` (`renderInvoices()`)
- Ongoing Orders tab → Full Orders Table: `orders/ongoing_orders.php` (`renderOrders()`)
- Analytics tab → FY Billing Summary & Most Ordered Items: `analytics/analytics.php` (`renderAnalytics()`)
- My Profile tab → Customer Sessions & Audit Log: `user/user_profile.php`

---

### SOP 4: How to Change Header, Tabs, Logo, and Profile Menu
- **Tabs shown to a role:** Open `include/header/customer.php` and add/remove/rename entries in `$header_tabs`. Changes automatically apply to **Horizontal Topbar**, **Vertical Left Sidebar**, and **Mobile Nav Bar**.
- **Logo / Title / Topbar Icons / Profile Dropdown (`My Profile`, `Switch Layout`, `Sign Out`):** Open `include/header.php`:
  - `brand_logo_html()` — Official SVG logo and portal title.
  - `icon_svg()` — Add new SVG icon paths here.
  - `render_portal_header()` — Topbar utility buttons, `#custProfileMega` dropdown, sidebar menu, mobile tabs, and `<h1 class="page-title">` page bar.
  - `ABPT_ASSET_VER` constant (line 8) — **Always bump this version string** (e.g. `'20261230b'`) whenever you edit `assets/css/app.css` or `assets/js/app.js` so users' browsers immediately load the latest file without cache issues.
- **How to add a new role (e.g. `vendor`):**
  1. Create `include/header/vendor.php` defining `$header_tabs` for vendor.
  2. In `include/header.php` (`render_portal_header`), add `else if ($session_user_role == 'vendor') { require_once(__DIR__ . '/header/vendor.php'); }`.
  3. Create `dashboard/vendor.php` and add `else if ($role_key == 'vendor') { require_once(dirname(__DIR__) . '/dashboard/vendor.php'); }` in `info/user_home.php`.
  4. Register any new `?page=` / `?subpage=` routes inside `index_user.php` (`$pageTitles` + `switch ($page)`).

---

### SOP 5: How to Change Footer & Global Help Chat Widget
- **Toast container & Help Widget UI / Quick-Reply Chips (`Orders & Invoices`, `Forgot Password`, `Contact Admin`):**
  - Open `include/footer.php`.
  - Edit the `#abptGlobalHelpWin` HTML markup or the `window.ABPT_HELP` JavaScript object.
  - Because `index.php` (Login) and `index_user.php` (Portal) both call `render_footer()`, changes apply **across the entire web app** automatically.
- **Help Bot Auto-Reply Logic & Audit Logging:**
  - Open `chk_login.php` and edit the `if ($action === 'help_chat')` block.

---

### SOP 6: How to Change CSS / Styling Safely
1. Edit **only** `assets/css/app.css`.
2. Keep the existing table divider and 11px table typography rules intact (`.crm-table th`, `.crm-table td`, `.crm-table tbody td`).
3. Keep `@media (max-width: 960px)` and `@media (max-width: 640px)` mobile rules intact so phone layouts never overflow.
4. Bump `ABPT_ASSET_VER` in `include/header.php` so browsers fetch the updated CSS.

---

## 4. PHP 5.4 Compatibility Rules (Strict for Live cPanel)
Live hosting (`/home/abptone/public_html/connect/`) runs **PHP 5.4**. Whenever editing any `.php` file, **DO NOT use**:
- `declare(strict_types=1);`
- Null coalescing `??` or `??=` (use `isset($x) ? $x : $default`)
- Scalar/return type hints like `function foo(string $a): array` (`array` and `PDO` parameter hints are OK)
- Arrow functions `fn($x) => ...` or spaceship `<=>`
- `Throwable` / `DateTimeImmutable` / `str_starts_with()` / `str_ends_with()` / `str_contains()`
- `dirname($path, 2)` (use `dirname(dirname($path))`)
- `setcookie($name, $val, array(...))` options array (use positional parameters)
- UTF-8 BOM at the start of `.php` files (`headers already sent` error!)

---

## 5. Deployment Checklist (cPanel)
1. Upload changed `.php`, `.css`, or `.js` files to your web root (e.g. `/home/abptone/public_html/connect/`).
2. **Never overwrite or delete `.env`** on the server.
3. Never commit `.env` to Git (`.gitignore` already excludes it).
4. After uploading CSS/JS updates, press **`Ctrl + Shift + R`** in the browser to clear cached assets.
