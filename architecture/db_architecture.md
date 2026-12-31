# ABPTOne Connect — Database Architecture (`rahulrsk_abptone`)

> Complete Entity-Relationship Diagram (ERD), Foreign Key / Join Mapping, and Data Flow for all 6 portal tables defined in [`include/tables.php`](../include/tables.php) and queried in [`include/queries.php`](../include/queries.php).

> **Tip:** To view interactive rendered diagrams in your browser, open [`architecture/db_viewer.html`](db_viewer.html). On GitHub or VS Code Markdown Preview, the Mermaid blocks below render automatically.

---

## 1. Entity-Relationship Diagram (Mermaid `erDiagram`)

```mermaid
erDiagram
    all_users {
        int user_id PK "Auto-increment primary user ID"
        varchar user_name UK "Unique customer login code (e.g. C10331)"
        varchar account_name "Full customer company name"
        varchar user_pwd "Hashed or legacy password"
        varchar role "Portal role (customer)"
        int org_id "Organization ID (default 1)"
        varchar user_status "active / disabled"
        datetime created_at "Account creation timestamp"
        varchar created_by "Creator actor"
        datetime updated_at "Last update timestamp"
        varchar updated_by "Updater actor"
    }

    customer_sessions {
        int id PK "Auto-increment session row ID"
        int org_id FK "Links to all_users.org_id"
        int customer_id FK "FK -> all_users.user_id"
        varchar session_token UK "Random 48-char hex cookie token"
        varchar ip_address "Client IP address"
        varchar user_agent "Browser user-agent string"
        tinyint is_active "1 = Active, 0 = Logged out"
        datetime login_at "Session login timestamp"
        datetime last_seen_at "Last authenticated request"
    }

    all_logs {
        int id PK "Auto-increment audit log ID"
        int user_id FK "Nullable FK -> all_users.user_id"
        int org_id FK "Links to all_users.org_id"
        varchar module "Auth, Security, Help, Invoices, Preferences"
        varchar action "Event name (Login, Viewed PDF, etc.)"
        text desc "Human-readable event details"
        varchar ip_address "Client IP address"
        datetime created_at "Event timestamp"
        varchar created_by "Links to all_users.user_name"
    }

    all_invoices {
        varchar invoice_no PK "Primary invoice number (e.g. I2627510)"
        varchar invoice_date "YYYY-MM-DD"
        varchar due_date "YYYY-MM-DD (fallback +15 days)"
        varchar invoice_status "Paid, Partial, Overdue, Unpaid"
        varchar customer_name FK "Links to all_users.account_name"
        decimal exchange_rate "FX multiplier to INR"
        varchar so_no "Sales Order No (PDF fallback key)"
        decimal invoice_subtotal "Subtotal excl. GST (for Billing Analytics)"
        decimal invoice_total "Grand total incl. GST"
        decimal invoice_balance "Pending balance amount"
        varchar sales_person "Assigned sales person name"
        varchar customer_po_no "Customer PO reference"
        varchar caseno FK "Links to all_orders.caseno"
        varchar transporter_name "Logistics transporter name"
        varchar tracking_no "AWB / LR / Docket tracking no"
        datetime created_at "Record created timestamp"
        varchar created_by "Creator actor"
        datetime updated_at "Record updated timestamp"
        varchar updated_by "Updater actor"
    }

    invoice_details {
        int id PK "Auto-increment line item ID"
        varchar invoice_no FK "FK -> all_invoices.invoice_no"
        varchar item_name "Item SKU / part code"
        text item_desc "Item technical description"
        decimal qty "Billed item quantity"
        decimal unit_price "Per-unit price"
        decimal line_total "Line item total amount"
    }

    all_orders {
        int order_id PK "Auto-increment order line ID"
        varchar order_no "Sales Order No (links to all_invoices.so_no)"
        int org_id FK "Links to all_users.org_id"
        varchar order_date "YYYY-MM-DD"
        varchar item_name "Ordered item SKU / code"
        text item_desc "Ordered item description"
        decimal qty_ordered "Total ordered quantity"
        decimal qty_invoiced "Delivered / invoiced quantity"
        decimal item_rate "Unit item rate"
        decimal item_total "Line total"
        decimal exchange_rate "FX multiplier to INR"
        decimal order_subtotal "Order subtotal"
        decimal order_total "Order grand total"
        varchar sales_person "Sales person name"
        varchar customer_po_date "PO date"
        varchar customer_po_no "PO number (also cust_po_no)"
        varchar caseno "Case number (links to all_invoices.caseno)"
        decimal invoiced_amt "Already invoiced amount"
        decimal balance_amt "Remaining order amount"
        varchar expected_date "Scheduled / expected delivery date"
        varchar order_status "Open, Confirmed, Delivered, etc."
        datetime created_at "Record created timestamp"
        varchar created_by "Creator actor"
        datetime updated_at "Record updated timestamp"
        varchar updated_by "Updater actor"
    }

    all_users ||--o{ customer_sessions : "customer_id -> user_id"
    all_users ||--o{ all_logs : "user_id -> user_id / org_id"
    all_users ||--o{ all_invoices : "account_name = customer_name"
    all_users ||--o{ all_orders : "org_id / customer_name"
    all_invoices ||--o{ invoice_details : "invoice_no -> invoice_no"
    all_orders }o--o{ all_invoices : "caseno = caseno / order_no = so_no"
```

---

## 2. Foreign Key & Join Relationship Flow (`flowchart LR`)

> Because MIS/ERP data is synced across tables without strict InnoDB `ON DELETE CASCADE` locks, relationships below show the exact SQL keys used in [`include/queries.php`](../include/queries.php).

```mermaid
flowchart LR
    U["all_users (PK: user_id, UK: user_name)"]
    CS["customer_sessions (PK: id, UK: session_token)"]
    LG["all_logs (PK: id)"]
    OR["all_orders (PK: order_id)"]
    INV["all_invoices (PK: invoice_no)"]
    ID["invoice_details (PK: id)"]
    PDF["Remote PDF Store (trading_invoice / trading_so)"]

    CS -->|"FK: customer_id = user_id"| U
    LG -->|"FK: user_id = user_id AND org_id = org_id"| U
    INV -->|"Customer Match: customer_name = account_name"| U
    OR -->|"Order Match: org_id / customer_name / customer_code"| U
    OR <-->|"Case & PO Link: caseno = caseno, order_no = so_no"| INV
    ID -->|"FK: invoice_no = invoice_no"| INV
    INV -->|"PDF Lookup: invoice_no / so_no"| PDF
```

---

## 3. Foreign Keys & Key Links Reference Table

| Child / Source Table | Column | References (Parent Table.Column) | Constraint / Relationship Type | Used In Function (`include/queries.php`) |
|---|---|---|---|---|
| `customer_sessions` | `customer_id` | `all_users.user_id` | Hard Logical FK (`JOIN`) | `get_auth_context()`, `db_list()` in `user/user_profile.php` |
| `customer_sessions` | `org_id` | `all_users.org_id` | Tenant / Org Scope | `db_insert()` in `chk_login.php` |
| `all_logs` | `user_id` | `all_users.user_id` | Nullable Logical FK | `logs_add()`, `db_list()` in `user/user_profile.php` |
| `all_logs` | `org_id`, `created_by` | `all_users.org_id`, `all_users.user_name` | Org + Actor Scope | `db_list()` in `user/user_profile.php` |
| `all_invoices` | `customer_name` | `all_users.account_name` | Case-insensitive Customer Link | `getListOfInvoicesByDate()` (all pages) |
| `all_invoices` | `caseno` | `all_orders.caseno` | Cross-Module Case Link (`IN` subquery) | `orders_caseno_subquery()`, `getListOfInvoicesByDate()` |
| `all_invoices` | `so_no`, `customer_po_no` | `all_orders.order_no`, `all_orders.customer_po_no` | SO PDF Fallback & Missing PO Backfill | `getListOfOngoingOrdersByDate()`, `pdf_candidates()` |
| `invoice_details` | `invoice_no` | `all_invoices.invoice_no` | Logical FK (`JOIN` trimmed) | `getListOfItemCountsByQty()` |
| `all_orders` | `org_id`, `customer_name` | `all_users.org_id`, `all_users.account_name` | Customer Scoping (`customer_code` / `acct_id` also supported) | `getListOfOngoingOrdersByDate()`, `orders_caseno_subquery()` |

---

## 4. Upstream ERP Source (`abptone_new_mis`) Mapping Summary

When seeding or syncing portal tables from the MIS database (`abptone_new_mis`):
- `all_users` ← seeded from `all_accts` (`user_name` = customer code, `account_name` = customer name).
- `all_invoices` ← `invoice_no` & billing/PO/case/sales_person from `trading_invoices`; `transporter_name` & `tracking_no` from `trading_shipments` / `trading_dispatch_pdf_sync`.
- `invoice_details` ← item rows (`invoice_no`, `item_name`, `item_desc`, `qty`, `unit_price`, `line_total`) from `trading_invoices`.
- `all_orders` ← sales order & item status rows; `expected_date` updated from `trading_po.po_scheduled_delivery_date` matching `(caseno, item_name)`.
