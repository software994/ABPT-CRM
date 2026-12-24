'use client';

import React, { useState, useEffect, useCallback, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { Plus, QrCode, Upload, Download } from 'lucide-react';
import AppShell from '@/components/AppShell';
import { useAuth } from '@/components/AuthContext';

const inr = (n) => '₹' + Math.round(Number(n || 0)).toLocaleString('en-IN');

function BarcodeSvg({ code }) {
  const str = String(code || '890400000001');
  let x = 10;
  const rects = [];
  for (let i = 0; i < str.length; i++) {
    const v = str.charCodeAt(i);
    [1 + (v % 3), 1 + ((v >> 1) % 2), 1 + ((v >> 2) % 3), 1 + ((v >> 3) % 2)].forEach((w, idx) => {
      if (idx % 2 === 0) rects.push(<rect key={`${i}-${idx}`} x={x} y={8} width={w * 2} height={48} fill="#111" />);
      x += w * 2 + 1.5;
    });
  }
  return (
    <svg viewBox={`0 0 ${Math.max(220, x + 10)} 74`} style={{ width: '100%', maxWidth: 250, background: '#fff' }}>
      {rects}
      <text x={(x + 10) / 2} y="68" textAnchor="middle" fontFamily="JetBrains Mono, monospace" fontSize="11" fill="#111">{str}</text>
    </svg>
  );
}

function ItemsInner() {
  const { user, org, toast } = useAuth();
  const router = useRouter();
  const sp = useSearchParams();

  const tab = sp.get('tab') || 'catalog';
  const qParam = sp.get('q') || '';
  const makeParam = sp.get('make') || '';
  const stockParam = sp.get('stock') || '';

  const [qInput, setQInput] = useState(qParam);
  const [data, setData] = useState({ hits: [], total_hits: 0, took_ms: 1, facets: { makes: {} }, custom_columns: [], movements: [] });
  const [showNew, setShowNew] = useState(false);
  const [barcodeItem, setBarcodeItem] = useState(null);
  const [stockItem, setStockItem] = useState(null);

  // New Item form
  const [ni, setNi] = useState({ item_code: '', barcode: '', name: '', make: '', warehouse_bin: '', stock_qty: '10', selling_price: '1500', custom_data: {} });
  // Stock adjust form
  const [adj, setAdj] = useState({ movement_type: 'Inward Put-Away', qty: '10', location_code: '', remarks: 'Verified at rack' });
  // Schema & CSV setup
  const [whName, setWhName] = useState('');
  const [locSegs, setLocSegs] = useState('Zone,Aisle,Rack,Bin');
  const [locSep, setLocSep] = useState('-');
  const [colLabel, setColLabel] = useState('');
  const [colType, setColType] = useState('text');
  const [csvText, setCsvText] = useState('');

  const load = useCallback(async () => {
    const qs = new URLSearchParams({
      ...(qParam ? { q: qParam } : {}),
      ...(makeParam ? { make: makeParam } : {}),
      ...(stockParam ? { stock: stockParam } : {}),
    });
    const res = await fetch(`/api/items?${qs.toString()}`, { cache: 'no-store' });
    const d = await res.json();
    if (d.ok) {
      setData(d);
      if (d.org) {
        setWhName(d.org.warehouse_name || 'Main Warehouse');
        setLocSegs(JSON.parse(d.org.location_segments_json || '["Zone","Aisle","Rack","Bin"]').join(','));
        setLocSep(d.org.location_separator || '-');
      }
    }
  }, [qParam, makeParam, stockParam]);

  useEffect(() => { if (user?.onboarding_done) load(); }, [user, load]);

  function setQuery(updates) {
    const params = new URLSearchParams(sp.toString());
    Object.entries(updates).forEach(([k, v]) => {
      if (!v) params.delete(k);
      else params.set(k, v);
    });
    router.replace(`/items?${params.toString()}`);
  }

  useEffect(() => {
    const t = setTimeout(() => {
      if (qInput !== qParam) setQuery({ q: qInput });
    }, 220);
    return () => clearTimeout(t);
  }, [qInput]);

  async function saveNewItem(e) {
    e.preventDefault();
    const res = await fetch('/api/items', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'item_save', ...ni,
        unit_cost: Math.round(Number(ni.selling_price || 0) * 0.7),
      }),
    });
    const d = await res.json();
    if (!d.ok) return toast(d.error || 'Error saving item');
    toast(`Item ${d.item_code} saved!`);
    setShowNew(false);
    setNi({ item_code: '', barcode: '', name: '', make: '', warehouse_bin: '', stock_qty: '10', selling_price: '1500', custom_data: {} });
    load();
  }

  async function saveStockAdj(e) {
    e.preventDefault();
    const qty = Math.abs(Number(adj.qty) || 0);
    const delta = adj.movement_type === 'Outward Pick' ? -qty : qty;
    const res = await fetch('/api/items', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'stock_adjust', item_id: stockItem.id, movement_type: adj.movement_type, qty_change: delta, location_code: adj.location_code, remarks: adj.remarks }),
    });
    const d = await res.json();
    if (d.ok) {
      toast(d.guidance);
      setStockItem(null);
      load();
    }
  }

  async function importCsv() {
    const lines = csvText.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    if (lines.length < 2) return toast('Provide header + at least 1 row.');
    const headers = lines[0].split(',').map((h) => h.trim().toLowerCase());
    const rows = lines.slice(1).map((ln) => {
      const vals = ln.split(',').map((v) => v.trim());
      const obj = { custom_data: {} };
      headers.forEach((h, i) => {
        if (['item_code', 'barcode', 'name', 'make', 'stock_qty', 'unit_cost', 'selling_price', 'location', 'warehouse_bin'].includes(h)) obj[h] = vals[i] || '';
        else if (h) obj.custom_data[h] = vals[i] || '';
      });
      return obj;
    }).filter((r) => r.item_code);
    const res = await fetch('/api/items', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'items_bulk_import', rows }),
    });
    const d = await res.json();
    if (d.ok) {
      toast(`Imported ${d.created} new & updated ${d.updated} items!`);
      setQuery({ tab: 'catalog' });
      load();
    }
  }

  function downloadTemplate() {
    const ch = (data.custom_columns || []).map((c) => c.col_key);
    const headers = ['item_code', 'name', 'make', 'stock_qty', 'unit_cost', 'selling_price', 'location', ...ch];
    const sample = ['ITM-1001', 'Sample Valve', 'FITOK', '25', '1200', '1850', 'Z1-A01-R02-B03', ...ch.map(() => 'Value')];
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([`${headers.join(',')}\n${sample.join(',')}\n`], { type: 'text/csv' }));
    a.download = 'item_master_locations.csv';
    a.click();
  }

  const zones = {};
  data.hits.forEach((it) => {
    const z = it.location_zone || 'Unassigned';
    if (!zones[z]) zones[z] = [];
    zones[z].push(it);
  });

  return (
    <AppShell onRefresh={load}>
      <div className="page-header">
        <div className="flex-center">
          <h1 className="page-title">Item Master &amp; Locations</h1>
          <span className="page-count-pill">{data.total_hits} Items ({data.took_ms} ms)</span>
        </div>
        <div className="flex gap-8">
          <button type="button" className="jblue-outline-button" onClick={() => setQuery({ tab: 'setup' })}>Columns &amp; Excel Upload</button>
          <button type="button" className="jblue-button" onClick={() => setShowNew(true)}><Plus size={13} /> Add Item</button>
        </div>
      </div>

      <div className="view-tabs-bar">
        {[
          { id: 'catalog', label: `Catalog & Search (${data.total_hits})` },
          { id: 'locations', label: 'Warehouse Location Map' },
          { id: 'movements', label: `Inward / Outward Log (${data.movements.length})` },
          { id: 'setup', label: 'Schema, Locations & Excel Upload' },
        ].map((t) => (
          <button key={t.id} type="button" className={`view-tab ${tab === t.id ? 'active' : ''}`} onClick={() => setQuery({ tab: t.id })}>
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'catalog' ? (
        <div className="ev-split-shell">
          <aside className="ev-split-sidebar">
            <div style={{ padding: '0 12px 10px' }} className="fw-700 fs-12 text-teal">Stock Filters</div>
            <button type="button" className={`ev-split-nav-item ${stockParam === '' ? 'active' : ''}`} onClick={() => setQuery({ stock: '' })}>All Items</button>
            <button type="button" className={`ev-split-nav-item ${stockParam === 'in_stock' ? 'active' : ''}`} onClick={() => setQuery({ stock: 'in_stock' })}>In Stock</button>
            <button type="button" className={`ev-split-nav-item ${stockParam === 'low' ? 'active' : ''}`} onClick={() => setQuery({ stock: 'low' })}>Low Stock</button>

            <div style={{ padding: '14px 12px 6px' }} className="fw-700 fs-12 text-teal">Make / Brand</div>
            <button type="button" className={`ev-split-nav-item ${makeParam === '' ? 'active' : ''}`} onClick={() => setQuery({ make: '' })}>All Makes</button>
            {Object.entries(data.facets?.makes || {}).map(([m, cnt]) => (
              <button key={m} type="button" className={`ev-split-nav-item ${makeParam === m ? 'active' : ''}`} onClick={() => setQuery({ make: m })}>
                <span>{m}</span><span>{cnt}</span>
              </button>
            ))}
          </aside>

          <section className="ev-split-main">
            <div className="flex-between mb-12 gap-12 flex-wrap">
              <input
                className="form-input"
                style={{ flex: 1, minWidth: 240, border: 'none', borderBottom: '2px solid var(--ev-sky-500)', borderRadius: 0 }}
                placeholder="Search item code, barcode, name, bin location, or custom column..."
                value={qInput}
                onChange={(e) => setQInput(e.target.value)}
              />
              <span className="jstatus-pill pill-amber">{data.total_hits} Matches &bull; {data.took_ms} ms</span>
            </div>

            <div className="table-wrap">
              <table className="crm-table">
                <thead>
                  <tr>
                    <th>Code / Barcode</th><th>Item Name</th><th>Bin Location</th>
                    {data.custom_columns.map((c) => <th key={c.id}>{c.col_label}</th>)}
                    <th>On Hand</th><th>Free</th><th>Price</th><th className="text-right">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {data.hits.map((it) => {
                    const free = it.stock_qty - it.allocated_qty;
                    return (
                      <tr key={it.id}>
                        <td><code>{it.item_code}</code><div className="fs-11 text-muted">{it.barcode}</div></td>
                        <td className="fw-600">{it.name}<div className="fs-11 text-muted">{it.make}</div></td>
                        <td><span className="jstatus-pill pill-navy">{it.warehouse_bin}</span></td>
                        {data.custom_columns.map((c) => <td key={c.id}>{(it.custom_data && it.custom_data[c.col_key]) || '—'}</td>)}
                        <td className="fw-700">{it.stock_qty} {it.unit}</td>
                        <td><span className={`jstatus-pill ${free <= it.reorder_level ? 'pill-danger' : 'pill-cyan'}`}>{free}</span></td>
                        <td className="fw-700 text-teal">{inr(it.selling_price)}</td>
                        <td className="text-right">
                          <div className="flex gap-6" style={{ justifyContent: 'flex-end' }}>
                            <button type="button" className="jblue-outline-button btn-sm" onClick={() => setBarcodeItem(it)}><QrCode size={11} /> Barcode</button>
                            <button type="button" className="jblue-button btn-sm" onClick={() => { setStockItem(it); setAdj({ movement_type: 'Inward Put-Away', qty: '10', location_code: it.warehouse_bin || '', remarks: 'Verified at rack' }); }}>In / Out</button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                  {data.hits.length === 0 ? <tr><td colSpan={10} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No items yet. Add items or upload CSV/Excel.</td></tr> : null}
                </tbody>
              </table>
            </div>
          </section>
        </div>
      ) : tab === 'locations' ? (
        <div className="page-body">
          <div className="grid-3">
            {Object.entries(zones).map(([z, list]) => (
              <div key={z} className="card card-body" style={{ borderTop: '3px solid var(--ev-sky-500)' }}>
                <div className="flex-between mb-8"><strong className="text-teal">Zone: {z}</strong><span className="jstatus-pill pill-info">{list.length} Items</span></div>
                {list.map((it) => (
                  <div key={it.id} style={{ padding: 8, background: '#f8fbff', borderRadius: 3, marginBottom: 6 }}>
                    <div className="flex-between"><code>{it.warehouse_bin}</code><span className="jstatus-pill pill-cyan">{it.stock_qty - it.allocated_qty} {it.unit}</span></div>
                    <div className="fw-600 mt-4">{it.name}</div>
                  </div>
                ))}
              </div>
            ))}
            {Object.keys(zones).length === 0 ? <div className="card card-body text-muted">No warehouse bins populated yet.</div> : null}
          </div>
        </div>
      ) : tab === 'movements' ? (
        <div className="page-body">
          <div className="table-wrap">
            <table className="crm-table">
              <thead><tr><th>Time</th><th>Item</th><th>Direction</th><th>Qty</th><th>Balance</th><th>Location &amp; Guidance</th><th>Staff</th></tr></thead>
              <tbody>
                {data.movements.map((m) => (
                  <tr key={m.id}>
                    <td className="fs-11 text-muted">{m.created_at}</td>
                    <td className="fw-600">{m.item_code} — {m.item_name}</td>
                    <td><span className="jstatus-pill pill-info">{m.movement_type}</span></td>
                    <td className={m.qty_change >= 0 ? 'text-green fw-700' : 'text-red fw-700'}>{m.qty_change >= 0 ? `+${m.qty_change}` : m.qty_change}</td>
                    <td>{m.balance_after}</td>
                    <td><code>{m.location_code}</code> <span className="fs-11 text-muted">{m.guidance_note}</span></td>
                    <td>{m.staff_name}</td>
                  </tr>
                ))}
                {data.movements.length === 0 ? <tr><td colSpan={7} className="text-muted" style={{ textAlign: 'center', padding: 28 }}>No stock movements logged yet.</td></tr> : null}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        <div className="page-body">
          <div className="grid-2 mb-12">
            <div className="card">
              <div className="card-header"><h3 className="card-title">1. Warehouse Location Format</h3><span className="jstatus-pill pill-info">{org?.location_format}</span></div>
              <div className="card-body">
                <div className="form-group"><label className="form-label">Warehouse Name</label><input className="form-input" value={whName} onChange={(e) => setWhName(e.target.value)} /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Segments</label><input className="form-input" value={locSegs} onChange={(e) => setLocSegs(e.target.value)} /></div>
                  <div className="form-group"><label className="form-label">Separator</label><select className="form-select" value={locSep} onChange={(e) => setLocSep(e.target.value)}><option value="-">Hyphen (-)</option><option value="/">Slash (/)</option></select></div>
                </div>
                <button
                  type="button"
                  className="jblue-button"
                  onClick={async () => {
                    await fetch('/api/items', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'location_format_save', warehouse_name: whName, segments: locSegs.split(',').map((s) => s.trim()).filter(Boolean), separator: locSep }) });
                    toast('Location format updated!');
                    load();
                  }}
                >
                  Save Location Format
                </button>
              </div>
            </div>

            <div className="card">
              <div className="card-header"><h3 className="card-title">2. Custom Item Master Columns</h3></div>
              <div className="card-body">
                <div className="flex gap-8 mb-12">
                  <input className="form-input" placeholder="e.g., Voltage, Grade, Expiry" value={colLabel} onChange={(e) => setColLabel(e.target.value)} />
                  <select className="form-select" style={{ width: 110 }} value={colType} onChange={(e) => setColType(e.target.value)}><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option></select>
                  <button
                    type="button"
                    className="jblue-button"
                    onClick={async () => {
                      if (!colLabel.trim()) return;
                      await fetch('/api/items', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'column_add', col_label: colLabel, col_type: colType }) });
                      setColLabel('');
                      toast('Custom column added!');
                      load();
                    }}
                  >
                    + Add
                  </button>
                </div>
                <div className="flex gap-8 flex-wrap">
                  {data.custom_columns.map((c) => (
                    <span key={c.id} className="jstatus-pill pill-info">
                      {c.col_label} ({c.col_type})
                      <button type="button" style={{ background: 'none', border: 'none', color: '#fff', cursor: 'pointer', marginLeft: 4 }} onClick={async () => { await fetch('/api/items', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'column_delete', id: c.id }) }); load(); }}>&times;</button>
                    </span>
                  ))}
                </div>
              </div>
            </div>
          </div>

          <div className="card">
            <div className="card-header">
              <h3 className="card-title">3. Upload Excel / CSV Item Master &amp; Locations</h3>
              <button type="button" className="jblue-outline-button" onClick={downloadTemplate}><Download size={12} /> Download CSV Template</button>
            </div>
            <div className="card-body">
              <div className="form-grid mb-12">
                <div className="form-group">
                  <label className="form-label">Choose CSV File</label>
                  <input
                    type="file"
                    accept=".csv,.txt"
                    className="form-input"
                    onChange={(e) => {
                      const f = e.target.files?.[0];
                      if (!f) return;
                      const r = new FileReader();
                      r.onload = () => setCsvText(String(r.result || ''));
                      r.readAsText(f);
                    }}
                  />
                </div>
                <div className="form-group">
                  <label className="form-label">Or Paste CSV Rows</label>
                  <textarea className="form-textarea" rows={4} value={csvText} onChange={(e) => setCsvText(e.target.value)} placeholder={'item_code,name,make,stock_qty,selling_price,location\nITM-101,Valve 1/2,FITOK,25,1850,Z1-A01-R02-B03'} />
                </div>
              </div>
              <button type="button" className="btn-emerald" onClick={importCsv}><Upload size={12} /> Import Items &amp; Update Locations</button>
            </div>
          </div>
        </div>
      )}

      {/* NEW ITEM MODAL */}
      {showNew ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Add Item to Master</h3><button type="button" className="modal-close" onClick={() => setShowNew(false)}>&times;</button></div>
            <form onSubmit={saveNewItem}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Item Code *</label><input className="form-input" value={ni.item_code} onChange={(e) => setNi({ ...ni, item_code: e.target.value })} required /></div>
                  <div className="form-group"><label className="form-label">Barcode (Auto if blank)</label><input className="form-input" value={ni.barcode} onChange={(e) => setNi({ ...ni, barcode: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Item Name *</label><input className="form-input" value={ni.name} onChange={(e) => setNi({ ...ni, name: e.target.value })} required /></div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Make / Brand</label><input className="form-input" value={ni.make} onChange={(e) => setNi({ ...ni, make: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Location ({org?.location_format}) *</label><input className="form-input" value={ni.warehouse_bin} onChange={(e) => setNi({ ...ni, warehouse_bin: e.target.value })} placeholder="Z1-A01-R02-B03" required /></div>
                </div>
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Opening Qty</label><input type="number" className="form-input" value={ni.stock_qty} onChange={(e) => setNi({ ...ni, stock_qty: e.target.value })} /></div>
                  <div className="form-group"><label className="form-label">Selling Price (₹)</label><input type="number" className="form-input" value={ni.selling_price} onChange={(e) => setNi({ ...ni, selling_price: e.target.value })} /></div>
                </div>
                {data.custom_columns.map((c) => (
                  <div key={c.id} className="form-group">
                    <label className="form-label">{c.col_label}</label>
                    <input type={c.col_type === 'number' ? 'number' : c.col_type === 'date' ? 'date' : 'text'} className="form-input" onChange={(e) => setNi({ ...ni, custom_data: { ...ni.custom_data, [c.col_key]: e.target.value } })} />
                  </div>
                ))}
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Save Item</button></div>
            </form>
          </div>
        </div>
      ) : null}

      {barcodeItem ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Barcode Label — {barcodeItem.item_code}</h3><button type="button" className="modal-close" onClick={() => setBarcodeItem(null)}>&times;</button></div>
            <div className="modal-body" style={{ textAlign: 'center' }}>
              <div className="fw-700 mb-4">{barcodeItem.name}</div>
              <div className="fs-11 text-muted mb-12">Location: {barcodeItem.warehouse_bin} &bull; {inr(barcodeItem.selling_price)}</div>
              <BarcodeSvg code={barcodeItem.barcode} />
            </div>
            <div className="modal-foot"><button type="button" className="jblue-button" onClick={() => window.print()}>Print Label</button></div>
          </div>
        </div>
      ) : null}

      {stockItem ? (
        <div className="modal-backdrop">
          <div className="modal-card">
            <div className="modal-head"><h3>Inward Put-Away / Outward Pick — {stockItem.item_code}</h3><button type="button" className="modal-close" onClick={() => setStockItem(null)}>&times;</button></div>
            <form onSubmit={saveStockAdj}>
              <div className="modal-body">
                <div className="form-grid">
                  <div className="form-group"><label className="form-label">Movement</label><select className="form-select" value={adj.movement_type} onChange={(e) => setAdj({ ...adj, movement_type: e.target.value })}><option>Inward Put-Away</option><option>Outward Pick</option></select></div>
                  <div className="form-group"><label className="form-label">Qty</label><input type="number" min={1} className="form-input" value={adj.qty} onChange={(e) => setAdj({ ...adj, qty: e.target.value })} /></div>
                </div>
                <div className="form-group"><label className="form-label">Bin Location</label><input className="form-input" value={adj.location_code} onChange={(e) => setAdj({ ...adj, location_code: e.target.value })} /></div>
                <div className="form-group"><label className="form-label">Remarks</label><input className="form-input" value={adj.remarks} onChange={(e) => setAdj({ ...adj, remarks: e.target.value })} /></div>
              </div>
              <div className="modal-foot"><button type="submit" className="jblue-button">Confirm Movement</button></div>
            </form>
          </div>
        </div>
      ) : null}
    </AppShell>
  );
}

export default function ItemsPage() {
  return <Suspense fallback={<div style={{ padding: 30 }}>Loading items...</div>}><ItemsInner /></Suspense>;
}
