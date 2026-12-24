import { getAuthContext, jsonOk, jsonErr } from '@/lib/auth';
import { logAudit, notifyOrg } from '@/lib/db';

export async function GET(req) {
  const { db, user } = await getAuthContext();
  if (!user) return jsonErr('Unauthorized', 401);

  const oid = user.org_id;
  const sp = new URL(req.url).searchParams;
  const q = String(sp.get('q') || '').trim();
  const make = String(sp.get('make') || '').trim();
  const stock = String(sp.get('stock') || '').trim();
  const t0 = Date.now();

  const where = ['org_id = ?'];
  const args = [oid];
  if (make) { where.push('make = ?'); args.push(make); }
  if (stock === 'in_stock') { where.push('(stock_qty - allocated_qty) > 0'); }
  if (stock === 'low') { where.push('(stock_qty - allocated_qty) <= reorder_level'); }

  const rows = db.prepare(`SELECT * FROM items WHERE ${where.join(' AND ')} ORDER BY id DESC`).all(...args);
  const tokens = q ? q.toLowerCase().split(/\s+/).filter(Boolean) : [];

  const scored = [];
  for (const r of rows) {
    const customData = JSON.parse(r.custom_data_json || '{}');
    const customFlat = Object.values(customData).join(' ');
    const hay = `${r.item_code} ${r.barcode} ${r.name} ${r.make} ${r.category} ${r.warehouse_bin} ${r.description} ${customFlat}`.toLowerCase();

    let score = 1;
    if (tokens.length) {
      let matches = 0;
      for (const tk of tokens) {
        if (r.item_code.toLowerCase() === tk || r.barcode.toLowerCase() === tk) {
          score += 50; matches++;
        } else if (r.name.toLowerCase().includes(tk) || r.warehouse_bin.toLowerCase().includes(tk)) {
          score += 20; matches++;
        } else if (hay.includes(tk)) {
          score += 8; matches++;
        }
      }
      if (matches === 0) continue;
    }

    scored.push({
      ...r,
      custom_data: customData,
      available_qty: r.stock_qty - r.allocated_qty,
      _score: score,
    });
  }

  scored.sort((a, b) => b._score - a._score || b.id - a.id);

  const makeFacets = {};
  const allOrgItems = db.prepare('SELECT make FROM items WHERE org_id = ?').all(oid);
  for (const row of allOrgItems) {
    if (row.make) makeFacets[row.make] = (makeFacets[row.make] || 0) + 1;
  }

  const customColumns = db.prepare('SELECT * FROM item_custom_columns WHERE org_id = ? ORDER BY sort_order ASC, id ASC').all(oid);
  const movements = db.prepare('SELECT * FROM stock_movements WHERE org_id = ? ORDER BY id DESC LIMIT 80').all(oid);
  const org = db.prepare('SELECT * FROM organizations WHERE id = ?').get(oid);

  return jsonOk({
    hits: scored,
    total_hits: scored.length,
    took_ms: Math.max(1, Date.now() - t0),
    facets: { makes: makeFacets },
    custom_columns: customColumns,
    movements,
    org,
  });
}

export async function POST(req) {
  try {
    const { db, user } = await getAuthContext();
    if (!user) return jsonErr('Unauthorized', 401);

    const oid = user.org_id;
    const body = await req.json();
    const action = body.action || '';

    if (action === 'item_save') {
      const code = String(body.item_code || '').trim();
      const name = String(body.name || '').trim();
      if (!code || !name) return jsonErr('Item code and item name are required.');

      const bin = String(body.warehouse_bin || 'Z1-A01-R01-B01').trim();
      const zone = bin.split(/[-/]/)[0] || 'General';
      const barcode = String(body.barcode || `8904${Math.floor(10000000 + Math.random() * 89999999)}`).trim();

      db.prepare(`
        INSERT INTO items (org_id, item_code, barcode, name, description, make, category, hsn_code, unit, stock_qty, reorder_level, unit_cost, selling_price, gst_rate, location_zone, warehouse_bin, custom_data_json)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(org_id, item_code) DO UPDATE SET
          name = excluded.name, make = excluded.make, stock_qty = excluded.stock_qty,
          unit_cost = excluded.unit_cost, selling_price = excluded.selling_price,
          location_zone = excluded.location_zone, warehouse_bin = excluded.warehouse_bin,
          custom_data_json = excluded.custom_data_json, updated_at = datetime('now')
      `).run(
        oid, code, barcode, name,
        String(body.description || ''),
        String(body.make || ''),
        String(body.category || 'General'),
        String(body.hsn_code || ''),
        String(body.unit || 'PCS'),
        Number(body.stock_qty || 0),
        Number(body.reorder_level || 5),
        Number(body.unit_cost || 0),
        Number(body.selling_price || 0),
        Number(body.gst_rate ?? 18),
        zone, bin,
        JSON.stringify(body.custom_data || {})
      );

      logAudit(db, oid, user.id, user.full_name, 'Items', 'Saved Item', 'Item', code, `${name} @ ${bin}`);
      return jsonOk({ item_code: code, barcode });
    }

    if (action === 'items_bulk_import') {
      const rows = Array.isArray(body.rows) ? body.rows : [];
      if (!rows.length) return jsonErr('No rows found to import.');

      let created = 0;
      let updated = 0;
      db.exec('BEGIN');
      try {
        for (const r of rows) {
          const code = String(r.item_code || '').trim();
          const name = String(r.name || '').trim();
          if (!code || !name) continue;
          const bin = String(r.warehouse_bin || r.location || 'Z1-A01-R01-B01').trim();
          const zone = bin.split(/[-/]/)[0] || 'General';
          const existing = db.prepare('SELECT id, custom_data_json FROM items WHERE org_id = ? AND item_code = ?').get(oid, code);

          if (existing) {
            const mergedCustom = { ...JSON.parse(existing.custom_data_json || '{}'), ...(r.custom_data || {}) };
            db.prepare(`
              UPDATE items SET name = ?, make = COALESCE(NULLIF(?,''), make), stock_qty = ?, unit_cost = ?, selling_price = ?,
                               location_zone = ?, warehouse_bin = ?, custom_data_json = ?, updated_at = datetime('now')
              WHERE id = ?
            `).run(name, r.make || '', Number(r.stock_qty || 0), Number(r.unit_cost || 0), Number(r.selling_price || 0), zone, bin, JSON.stringify(mergedCustom), existing.id);
            updated++;
          } else {
            const barcode = r.barcode || `8904${Math.floor(10000000 + Math.random() * 89999999)}`;
            db.prepare(`
              INSERT INTO items (org_id, item_code, barcode, name, make, unit, stock_qty, unit_cost, selling_price, location_zone, warehouse_bin, custom_data_json)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            `).run(oid, code, barcode, name, r.make || '', r.unit || 'PCS', Number(r.stock_qty || 0), Number(r.unit_cost || 0), Number(r.selling_price || 0), zone, bin, JSON.stringify(r.custom_data || {}));
            created++;
          }
        }
        db.exec('COMMIT');
      } catch (e) {
        db.exec('ROLLBACK');
        throw e;
      }

      logAudit(db, oid, user.id, user.full_name, 'Items', 'Excel/CSV Import', 'Items', `${created} new, ${updated} updated`);
      notifyOrg(db, oid, user.full_name, 'Item Master Updated', `Imported ${created} new & updated ${updated} item locations.`, 'Items', '/items');
      return jsonOk({ created, updated });
    }

    if (action === 'stock_adjust') {
      const itemId = Number(body.item_id);
      const item = db.prepare('SELECT * FROM items WHERE id = ? AND org_id = ?').get(itemId, oid);
      if (!item) return jsonErr('Item not found.');
      const delta = Number(body.qty_change || 0);
      const newQty = Math.max(0, item.stock_qty + delta);
      const loc = String(body.location_code || item.warehouse_bin || '').trim();
      const zone = loc.split(/[-/]/)[0] || item.location_zone;
      const moveType = body.movement_type || (delta >= 0 ? 'Inward Put-Away' : 'Outward Pick');
      const guidance = delta >= 0 ? `Place at ${loc}` : `Pick from ${loc}`;

      db.prepare("UPDATE items SET stock_qty = ?, warehouse_bin = ?, location_zone = ?, updated_at = datetime('now') WHERE id = ?").run(newQty, loc, zone, itemId);
      db.prepare(`
        INSERT INTO stock_movements (org_id, item_id, item_code, item_name, movement_type, qty_change, balance_after, location_code, guidance_note, reference_no, staff_name)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(oid, itemId, item.item_code, item.name, moveType, delta, newQty, loc, `${guidance} • ${body.remarks || ''}`, `ADJ-${Date.now().toString().slice(-5)}`, user.full_name);

      logAudit(db, oid, user.id, user.full_name, 'Items', moveType, 'Item', item.item_code, `${delta >= 0 ? '+' : ''}${delta} @ ${loc}`);
      return jsonOk({ guidance, balance_after: newQty });
    }

    if (action === 'location_format_save') {
      const segs = Array.isArray(body.segments) && body.segments.length ? body.segments : ['Zone', 'Aisle', 'Rack', 'Bin'];
      const sep = body.separator === '/' ? '/' : '-';
      const fmt = segs.join(sep);
      db.prepare('UPDATE organizations SET warehouse_name = ?, location_format = ?, location_separator = ?, location_segments_json = ? WHERE id = ?')
        .run(String(body.warehouse_name || 'Main Warehouse'), fmt, sep, JSON.stringify(segs), oid);
      logAudit(db, oid, user.id, user.full_name, 'Items', 'Updated Location Format', 'Organization', oid, fmt);
      return jsonOk({ org: db.prepare('SELECT * FROM organizations WHERE id = ?').get(oid) });
    }

    if (action === 'column_add') {
      const label = String(body.col_label || '').trim();
      const key = label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
      if (!label || !key) return jsonErr('Valid column label is required.');
      db.prepare('INSERT OR IGNORE INTO item_custom_columns (org_id, col_key, col_label, col_type) VALUES (?, ?, ?, ?)')
        .run(oid, key, label, body.col_type || 'text');
      logAudit(db, oid, user.id, user.full_name, 'Items', 'Added Custom Column', 'Schema', key, label);
      return jsonOk();
    }

    if (action === 'column_delete') {
      db.prepare('DELETE FROM item_custom_columns WHERE id = ? AND org_id = ?').run(Number(body.id), oid);
      return jsonOk();
    }

    return jsonErr('Unknown items action');
  } catch (err) {
    return jsonErr(err.message || 'Server error', 500);
  }
}
