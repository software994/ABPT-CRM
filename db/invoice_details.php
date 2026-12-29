<?php
declare(strict_types=1);

require_once __DIR__ . '/tables.php';
require_once __DIR__ . '/orders.php';

/**
 * Aggregates item-wise invoice count and total qty from invoice_details joined with all_invoices for a customer, sorted by highest qty.
 * Used in: api/customer/analytics.php
 */
function invoice_details_item_counts(int $orgId, string $custName): array
{
    $cols = table_columns(TBL_INVOICE_DETAILS);
    $pick = static function (array $names) use ($cols): string {
        foreach ($names as $n) {
            if (isset($cols[strtolower($n)])) {
                return 'id.`' . $cols[strtolower($n)] . '`';
            }
        }
        return '';
    };

    $nameCol = $pick(['item_name', 'item_desc']);
    $descCol = $pick(['item_desc']);
    $qtyCol = $pick(['qty', 'item_qty']);
    $invCol = $pick(['invoice_no']);
    if ($nameCol === '' || $invCol === '') {
        return [];
    }

    $parts = array_values(array_filter([
        "NULLIF(TRIM($nameCol), '')",
        ($descCol !== '' && $descCol !== $nameCol) ? "NULLIF(TRIM($descCol), '')" : '',
    ]));
    $labelExpr = 'COALESCE(' . implode(', ', $parts) . ", 'ABPTOne Supply')";
    $qtyExpr = $qtyCol !== '' ? "COALESCE($qtyCol, 0)" : '1';
    $sub = orders_caseno_subquery($orgId, $custName);

    return query_all(
        "SELECT $labelExpr AS label,
                COUNT(DISTINCT ai.invoice_no) AS orders_count,
                SUM($qtyExpr) AS order_qty
         FROM " . TBL_INVOICE_DETAILS . ' id
         JOIN ' . TBL_INVOICES . " ai ON TRIM(ai.invoice_no) = TRIM($invCol)
         WHERE LOWER(TRIM(ai.customer_name)) = LOWER(TRIM(?)) OR {$sub['sql']}
         GROUP BY label
         ORDER BY order_qty DESC, orders_count DESC",
        array_merge([$custName], $sub['params'])
    );
}
