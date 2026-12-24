<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

try {
    $ctx = get_auth_context();
    $user = $ctx['user'];
    if (!$user) {
        json_err('Unauthorized', 401);
    }

    $oid = (int)$user['org_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $q = trim((string)($_GET['q'] ?? ''));
        $make = trim((string)($_GET['make'] ?? ''));
        $stock = trim((string)($_GET['stock'] ?? ''));
        $t0 = microtime(true);

        $where = ['org_id = ?'];
        $args = [$oid];
        if ($make !== '') {
            $where[] = 'make = ?';
            $args[] = $make;
        }
        if ($stock === 'in_stock') {
            $where[] = '(stock_qty - allocated_qty) > 0';
        } elseif ($stock === 'low') {
            $where[] = '(stock_qty - allocated_qty) <= reorder_level';
        }

        $rows = query_all('SELECT * FROM items WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC', $args);
        $tokens = $q !== '' ? array_values(array_filter(preg_split('/\s+/', strtolower($q)))) : [];

        $scored = [];
        foreach ($rows as $r) {
            $customData = json_decode((string)($r['custom_data_json'] ?? '{}'), true) ?: [];
            $customFlat = implode(' ', array_map('strval', array_values($customData)));
            $hay = strtolower($r['item_code'] . ' ' . $r['barcode'] . ' ' . $r['name'] . ' ' . $r['make'] . ' ' . $r['category'] . ' ' . $r['warehouse_bin'] . ' ' . ($r['description'] ?? '') . ' ' . $customFlat);

            $score = 1;
            if (!empty($tokens)) {
                $matches = 0;
                foreach ($tokens as $tk) {
                    if (strtolower($r['item_code']) === $tk || strtolower((string)$r['barcode']) === $tk) {
                        $score += 50;
                        $matches++;
                    } elseif (str_contains(strtolower($r['name']), $tk) || str_contains(strtolower((string)$r['warehouse_bin']), $tk)) {
                        $score += 20;
                        $matches++;
                    } elseif (str_contains($hay, $tk)) {
                        $score += 8;
                        $matches++;
                    }
                }
                if ($matches === 0) {
                    continue;
                }
            }

            $r['custom_data'] = $customData;
            $r['available_qty'] = (float)$r['stock_qty'] - (float)$r['allocated_qty'];
            $r['_score'] = $score;
            $scored[] = $r;
        }

        usort($scored, function ($a, $b) {
            if ($b['_score'] !== $a['_score']) {
                return $b['_score'] <=> $a['_score'];
            }
            return $b['id'] <=> $a['id'];
        });

        $makeFacets = [];
        foreach (query_all('SELECT make FROM items WHERE org_id = ?', [$oid]) as $row) {
            if (!empty($row['make'])) {
                $m = (string)$row['make'];
                $makeFacets[$m] = ($makeFacets[$m] ?? 0) + 1;
            }
        }

        $customColumns = query_all('SELECT * FROM item_custom_columns WHERE org_id = ? ORDER BY sort_order ASC, id ASC', [$oid]);
        $movements = query_all('SELECT * FROM stock_movements WHERE org_id = ? ORDER BY id DESC LIMIT 80', [$oid]);
        $org = query_one('SELECT * FROM organizations WHERE id = ?', [$oid]);

        json_ok([
            'hits' => $scored,
            'total_hits' => count($scored),
            'took_ms' => max(1, (int)round((microtime(true) - $t0) * 1000)),
            'facets' => ['makes' => $makeFacets],
            'custom_columns' => $customColumns,
            'movements' => $movements,
            'org' => $org,
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_err('Method not allowed', 405);
    }

    $body = read_json_body();
    $action = (string)($body['action'] ?? '');

    if ($action === 'item_save') {
        $code = trim((string)($body['item_code'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        if ($code === '' || $name === '') {
            json_err('Item code and item name are required.');
        }

        $bin = trim((string)($body['warehouse_bin'] ?? 'Z1-A01-R01-B01'));
        $zoneParts = preg_split('/[-\\/]/', $bin);
        $zone = !empty($zoneParts[0]) ? $zoneParts[0] : 'General';
        $barcode = trim((string)($body['barcode'] ?? '')) ?: ('8904' . random_int(10000000, 89999999));

        exec_run(
            'INSERT INTO items (org_id, item_code, barcode, name, description, make, category, hsn_code, unit, stock_qty, reorder_level, unit_cost, selling_price, gst_rate, location_zone, warehouse_bin, custom_data_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               name = VALUES(name), make = VALUES(make), stock_qty = VALUES(stock_qty),
               unit_cost = VALUES(unit_cost), selling_price = VALUES(selling_price),
               location_zone = VALUES(location_zone), warehouse_bin = VALUES(warehouse_bin),
               custom_data_json = VALUES(custom_data_json), updated_at = NOW()',
            [
                $oid, $code, $barcode, $name,
                (string)($body['description'] ?? ''),
                (string)($body['make'] ?? ''),
                (string)($body['category'] ?? 'General'),
                (string)($body['hsn_code'] ?? ''),
                (string)($body['unit'] ?? 'PCS'),
                (float)($body['stock_qty'] ?? 0),
                (float)($body['reorder_level'] ?? 5),
                (float)($body['unit_cost'] ?? 0),
                (float)($body['selling_price'] ?? 0),
                (float)($body['gst_rate'] ?? 18),
                $zone, $bin,
                json_encode($body['custom_data'] ?? new stdClass()),
            ]
        );

        log_audit($oid, (int)$user['id'], $user['full_name'], 'Items', 'Saved Item', 'Item', $code, "$name @ $bin");
        json_ok(['item_code' => $code, 'barcode' => $barcode]);
    }

    if ($action === 'items_bulk_import') {
        $rows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
        if (empty($rows)) {
            json_err('No rows found to import.');
        }

        $res = with_transaction(function (PDO $pdo) use ($rows, $oid) {
            $created = 0;
            $updated = 0;
            foreach ($rows as $r) {
                $code = trim((string)($r['item_code'] ?? ''));
                $name = trim((string)($r['name'] ?? ''));
                if ($code === '' || $name === '') {
                    continue;
                }
                $bin = trim((string)($r['warehouse_bin'] ?? $r['location'] ?? 'Z1-A01-R01-B01'));
                $zp = preg_split('/[-\\/]/', $bin);
                $zone = !empty($zp[0]) ? $zp[0] : 'General';
                $existing = tx_query_one($pdo, 'SELECT id, custom_data_json FROM items WHERE org_id = ? AND item_code = ?', [$oid, $code]);

                if ($existing) {
                    $oldCustom = json_decode((string)($existing['custom_data_json'] ?? '{}'), true) ?: [];
                    $mergedCustom = array_merge($oldCustom, is_array($r['custom_data'] ?? null) ? $r['custom_data'] : []);
                    tx_exec_run(
                        $pdo,
                        "UPDATE items SET name = ?, make = COALESCE(NULLIF(?,''), make), stock_qty = ?, unit_cost = ?, selling_price = ?, location_zone = ?, warehouse_bin = ?, custom_data_json = ?, updated_at = NOW() WHERE id = ?",
                        [$name, (string)($r['make'] ?? ''), (float)($r['stock_qty'] ?? 0), (float)($r['unit_cost'] ?? 0), (float)($r['selling_price'] ?? 0), $zone, $bin, json_encode($mergedCustom), $existing['id']]
                    );
                    $updated++;
                } else {
                    $barcode = !empty($r['barcode']) ? (string)$r['barcode'] : ('8904' . random_int(10000000, 89999999));
                    tx_exec_run(
                        $pdo,
                        'INSERT INTO items (org_id, item_code, barcode, name, make, unit, stock_qty, unit_cost, selling_price, location_zone, warehouse_bin, custom_data_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$oid, $code, $barcode, $name, (string)($r['make'] ?? ''), (string)($r['unit'] ?? 'PCS'), (float)($r['stock_qty'] ?? 0), (float)($r['unit_cost'] ?? 0), (float)($r['selling_price'] ?? 0), $zone, $bin, json_encode($r['custom_data'] ?? new stdClass())]
                    );
                    $created++;
                }
            }
            return ['created' => $created, 'updated' => $updated];
        });

        log_audit($oid, (int)$user['id'], $user['full_name'], 'Items', 'Excel/CSV Import', 'Items', "{$res['created']} new, {$res['updated']} updated");
        notify_org($oid, $user['full_name'], 'Item Master Updated', "Imported {$res['created']} new & updated {$res['updated']} item locations.", 'Items', '/items');
        json_ok($res);
    }

    if ($action === 'stock_adjust') {
        $itemId = (int)($body['item_id'] ?? 0);
        $item = query_one('SELECT * FROM items WHERE id = ? AND org_id = ?', [$itemId, $oid]);
        if (!$item) {
            json_err('Item not found.');
        }
        $delta = (float)($body['qty_change'] ?? 0);
        $newQty = max(0.0, (float)$item['stock_qty'] + $delta);
        $loc = trim((string)($body['location_code'] ?? $item['warehouse_bin'] ?? ''));
        $zp = preg_split('/[-\\/]/', $loc);
        $zone = !empty($zp[0]) ? $zp[0] : (string)$item['location_zone'];
        $moveType = (string)($body['movement_type'] ?? ($delta >= 0 ? 'Inward Put-Away' : 'Outward Pick'));
        $guidance = $delta >= 0 ? "Place at $loc" : "Pick from $loc";

        exec_run('UPDATE items SET stock_qty = ?, warehouse_bin = ?, location_zone = ?, updated_at = NOW() WHERE id = ?', [$newQty, $loc, $zone, $itemId]);
        exec_run(
            'INSERT INTO stock_movements (org_id, item_id, item_code, item_name, movement_type, qty_change, balance_after, location_code, guidance_note, reference_no, staff_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$oid, $itemId, $item['item_code'], $item['name'], $moveType, $delta, $newQty, $loc, "$guidance • " . ($body['remarks'] ?? ''), 'ADJ-' . substr((string)time(), -5), $user['full_name']]
        );
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Items', $moveType, 'Item', $item['item_code'], ($delta >= 0 ? "+$delta" : (string)$delta) . " @ $loc");
        json_ok(['guidance' => $guidance, 'balance_after' => $newQty]);
    }

    if ($action === 'location_format_save') {
        $segs = is_array($body['segments'] ?? null) && !empty($body['segments']) ? array_values($body['segments']) : ['Zone', 'Aisle', 'Rack', 'Bin'];
        $sep = ($body['separator'] ?? '-') === '/' ? '/' : '-';
        $fmt = implode($sep, $segs);
        exec_run('UPDATE organizations SET warehouse_name = ?, location_format = ?, location_separator = ?, location_segments_json = ? WHERE id = ?', [(string)($body['warehouse_name'] ?? 'Main Warehouse'), $fmt, $sep, json_encode($segs), $oid]);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Items', 'Updated Location Format', 'Organization', (string)$oid, $fmt);
        json_ok(['org' => query_one('SELECT * FROM organizations WHERE id = ?', [$oid])]);
    }

    if ($action === 'column_add') {
        $label = trim((string)($body['col_label'] ?? ''));
        $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');
        if ($label === '' || $key === '') {
            json_err('Valid column label is required.');
        }
        exec_run('INSERT IGNORE INTO item_custom_columns (org_id, col_key, col_label, col_type) VALUES (?, ?, ?, ?)', [$oid, $key, $label, $body['col_type'] ?? 'text']);
        log_audit($oid, (int)$user['id'], $user['full_name'], 'Items', 'Added Custom Column', 'Schema', $key, $label);
        json_ok();
    }

    if ($action === 'column_delete') {
        exec_run('DELETE FROM item_custom_columns WHERE id = ? AND org_id = ?', [(int)($body['id'] ?? 0), $oid]);
        json_ok();
    }

    json_err('Unknown items action');
} catch (Throwable $e) {
    json_err($e->getMessage(), 500);
}
