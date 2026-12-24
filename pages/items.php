<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/shell.php';

$ctx = require_staff_shell();
$org = $ctx['org'];
render_shell_start($ctx, '/items', 'Item Master & Locations');
?>
<div class="page-header">
  <div class="flex-center">
    <h1 class="page-title">Item Master &amp; Locations</h1>
    <span id="itemsCountPill" class="page-count-pill">0 Items (1 ms)</span>
  </div>
  <div class="flex gap-8">
    <button type="button" class="jblue-outline-button" onclick="setItemQuery({tab:'setup'})">Columns &amp; Excel Upload</button>
    <button type="button" class="jblue-button" onclick="openNewItemModal()"><?= icon_svg('plus', 13) ?> Add Item</button>
  </div>
</div>

<div id="itemsTabsBar" class="view-tabs-bar">
  <button type="button" class="view-tab" data-tab="catalog" onclick="setItemQuery({tab:'catalog'})">Catalog &amp; Search (0)</button>
  <button type="button" class="view-tab" data-tab="locations" onclick="setItemQuery({tab:'locations'})">Warehouse Location Map</button>
  <button type="button" class="view-tab" data-tab="movements" onclick="setItemQuery({tab:'movements'})">Inward / Outward Log (0)</button>
  <button type="button" class="view-tab" data-tab="setup" onclick="setItemQuery({tab:'setup'})">Schema, Locations &amp; Excel Upload</button>
</div>

<div id="itemsViewport"></div>

<!-- NEW ITEM MODAL -->
<div id="newItemModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3>Add Item to Master</h3><button type="button" class="modal-close" onclick="document.getElementById('newItemModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveNewItem(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Item Code *</label><input id="niCode" class="form-input" required /></div>
          <div class="form-group"><label class="form-label">Barcode (Auto if blank)</label><input id="niBarcode" class="form-input" /></div>
        </div>
        <div class="form-group"><label class="form-label">Item Name *</label><input id="niName" class="form-input" required /></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Make / Brand</label><input id="niMake" class="form-input" /></div>
          <div class="form-group"><label id="niLocLabel" class="form-label">Location (<?= e($org['location_format'] ?? 'Zone-Aisle-Rack-Bin') ?>) *</label><input id="niBin" class="form-input" placeholder="Z1-A01-R02-B03" required /></div>
        </div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Opening Qty</label><input id="niQty" type="number" class="form-input" value="10" /></div>
          <div class="form-group"><label class="form-label">Selling Price (₹)</label><input id="niPrice" type="number" class="form-input" value="1500" /></div>
        </div>
        <div id="niCustomFields"></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Save Item</button></div>
    </form>
  </div>
</div>

<!-- BARCODE MODAL -->
<div id="barcodeModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="bcTitle">Barcode Label</h3><button type="button" class="modal-close" onclick="document.getElementById('barcodeModal').style.display='none'">&times;</button></div>
    <div id="bcBody" class="modal-body" style="text-align:center;"></div>
    <div class="modal-foot"><button type="button" class="jblue-button" onclick="window.print()">Print Label</button></div>
  </div>
</div>

<!-- STOCK IN/OUT MODAL -->
<div id="stockModal" class="modal-backdrop" style="display:none;">
  <div class="modal-card">
    <div class="modal-head"><h3 id="stTitle">Inward Put-Away / Outward Pick</h3><button type="button" class="modal-close" onclick="document.getElementById('stockModal').style.display='none'">&times;</button></div>
    <form onsubmit="saveStockAdj(event)">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Movement</label><select id="adjType" class="form-select"><option>Inward Put-Away</option><option>Outward Pick</option></select></div>
          <div class="form-group"><label class="form-label">Qty</label><input id="adjQty" type="number" min="1" class="form-input" value="10" /></div>
        </div>
        <div class="form-group"><label class="form-label">Bin Location</label><input id="adjBin" class="form-input" /></div>
        <div class="form-group"><label class="form-label">Remarks</label><input id="adjRemarks" class="form-input" value="Verified at rack" /></div>
      </div>
      <div class="modal-foot"><button type="submit" class="jblue-button">Confirm Movement</button></div>
    </form>
  </div>
</div>

<script>
  let itemsData = { hits: [], total_hits: 0, took_ms: 1, facets: { makes: {} }, custom_columns: [], movements: [], org: {} };
  let curStockItemId = null;
  let itemSearchTimer = null;

  function barcodeSvgHtml(code) {
    const str = String(code || '890400000001');
    let x = 10;
    const rects = [];
    for (let i = 0; i < str.length; i++) {
      const v = str.charCodeAt(i);
      [1 + (v % 3), 1 + ((v >> 1) % 2), 1 + ((v >> 2) % 3), 1 + ((v >> 3) % 2)].forEach((w, idx) => {
        if (idx % 2 === 0) rects.push('<rect x="' + x + '" y="8" width="' + (w * 2) + '" height="48" fill="#111" />');
        x += w * 2 + 1.5;
      });
    }
    return '<svg viewBox="0 0 ' + Math.max(220, x + 10) + ' 74" style="width:100%;max-width:250px;background:#fff;">' +
      rects.join('') +
      '<text x="' + ((x + 10) / 2) + '" y="68" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="11" fill="#111">' + ABPT.esc(str) + '</text></svg>';
  }

  function setItemQuery(updates) {
    ABPT.replaceQuery(updates, '/items');
    loadItems();
  }

  function openNewItemModal() {
    const cols = itemsData.custom_columns || [];
    document.getElementById('niCustomFields').innerHTML = cols.map((c) => {
      const tp = c.col_type === 'number' ? 'number' : (c.col_type === 'date' ? 'date' : 'text');
      return '<div class="form-group"><label class="form-label">' + ABPT.esc(c.col_label) + '</label><input type="' + tp + '" class="form-input ni-custom-inp" data-key="' + ABPT.esc(c.col_key) + '" /></div>';
    }).join('');
    document.getElementById('newItemModal').style.display = 'flex';
  }

  function showBarcode(id) {
    const it = itemsData.hits.find((x) => Number(x.id) === Number(id));
    if (!it) return;
    document.getElementById('bcTitle').textContent = 'Barcode Label — ' + it.item_code;
    document.getElementById('bcBody').innerHTML = '<div class="fw-700 mb-4">' + ABPT.esc(it.name) + '</div><div class="fs-11 text-muted mb-12">Location: ' + ABPT.esc(it.warehouse_bin) + ' &bull; ' + ABPT.inr(it.selling_price) + '</div>' + barcodeSvgHtml(it.barcode);
    document.getElementById('barcodeModal').style.display = 'flex';
  }

  function showStockAdj(id) {
    const it = itemsData.hits.find((x) => Number(x.id) === Number(id));
    if (!it) return;
    curStockItemId = it.id;
    document.getElementById('stTitle').textContent = 'Inward Put-Away / Outward Pick — ' + it.item_code;
    document.getElementById('adjBin').value = it.warehouse_bin || '';
    document.getElementById('stockModal').style.display = 'flex';
  }

  function renderItemsView() {
    const sp = ABPT.getQuery();
    const tab = sp.get('tab') || 'catalog';
    const q = sp.get('q') || '';
    const make = sp.get('make') || '';
    const stock = sp.get('stock') || '';

    document.getElementById('itemsCountPill').textContent = itemsData.total_hits + ' Items (' + itemsData.took_ms + ' ms)';
    document.querySelectorAll('#itemsTabsBar .view-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
      if (b.dataset.tab === 'catalog') b.textContent = 'Catalog & Search (' + itemsData.total_hits + ')';
      if (b.dataset.tab === 'movements') b.textContent = 'Inward / Outward Log (' + (itemsData.movements || []).length + ')';
    });

    const el = document.getElementById('itemsViewport');
    const cols = itemsData.custom_columns || [];

    if (tab === 'catalog') {
      const makesHtml = Object.entries(itemsData.facets?.makes || {}).map(([m, cnt]) => (
        '<button type="button" class="ev-split-nav-item ' + (make === m ? 'active' : '') + '" onclick="setItemQuery({make:' + JSON.stringify(m) + '})"><span>' + ABPT.esc(m) + '</span><span>' + cnt + '</span></button>'
      )).join('');

      el.innerHTML =
        '<div class="ev-split-shell">' +
          '<aside class="ev-split-sidebar">' +
            '<div style="padding:0 12px 10px;" class="fw-700 fs-12 text-teal">Stock Filters</div>' +
            '<button type="button" class="ev-split-nav-item ' + (stock === '' ? 'active' : '') + '" onclick="setItemQuery({stock:\'\'})">All Items</button>' +
            '<button type="button" class="ev-split-nav-item ' + (stock === 'in_stock' ? 'active' : '') + '" onclick="setItemQuery({stock:\'in_stock\'})">In Stock</button>' +
            '<button type="button" class="ev-split-nav-item ' + (stock === 'low' ? 'active' : '') + '" onclick="setItemQuery({stock:\'low\'})">Low Stock</button>' +
            '<div style="padding:14px 12px 6px;" class="fw-700 fs-12 text-teal">Make / Brand</div>' +
            '<button type="button" class="ev-split-nav-item ' + (make === '' ? 'active' : '') + '" onclick="setItemQuery({make:\'\'})">All Makes</button>' +
            makesHtml +
          '</aside>' +
          '<section class="ev-split-main">' +
            '<div class="flex-between mb-12 gap-12 flex-wrap">' +
              '<input id="itemLiveSearch" class="form-input" style="flex:1;min-width:240px;border:none;border-bottom:2px solid var(--ev-sky-500);border-radius:0;" placeholder="Search item code, barcode, name, bin location, or custom column..." value="' + ABPT.esc(q) + '" />' +
              '<span class="jstatus-pill pill-amber">' + itemsData.total_hits + ' Matches &bull; ' + itemsData.took_ms + ' ms</span>' +
            '</div>' +
            '<div class="table-wrap"><table class="crm-table"><thead><tr><th>Code / Barcode</th><th>Item Name</th><th>Bin Location</th>' +
              cols.map((c) => '<th>' + ABPT.esc(c.col_label) + '</th>').join('') +
              '<th>On Hand</th><th>Free</th><th>Price</th><th class="text-right">Actions</th></tr></thead><tbody>' +
              (itemsData.hits.length ? itemsData.hits.map((it) => {
                const free = Number(it.stock_qty) - Number(it.allocated_qty);
                return '<tr>' +
                  '<td><code>' + ABPT.esc(it.item_code) + '</code><div class="fs-11 text-muted">' + ABPT.esc(it.barcode) + '</div></td>' +
                  '<td class="fw-600">' + ABPT.esc(it.name) + '<div class="fs-11 text-muted">' + ABPT.esc(it.make) + '</div></td>' +
                  '<td><span class="jstatus-pill pill-navy">' + ABPT.esc(it.warehouse_bin) + '</span></td>' +
                  cols.map((c) => '<td>' + ABPT.esc((it.custom_data && it.custom_data[c.col_key]) || '—') + '</td>').join('') +
                  '<td class="fw-700">' + it.stock_qty + ' ' + ABPT.esc(it.unit) + '</td>' +
                  '<td><span class="jstatus-pill ' + (free <= Number(it.reorder_level) ? 'pill-danger' : 'pill-cyan') + '">' + free + '</span></td>' +
                  '<td class="fw-700 text-teal">' + ABPT.inr(it.selling_price) + '</td>' +
                  '<td class="text-right"><div class="flex gap-6" style="justify-content:flex-end;">' +
                    '<button type="button" class="jblue-outline-button btn-sm" onclick="showBarcode(' + it.id + ')">Barcode</button>' +
                    '<button type="button" class="jblue-button btn-sm" onclick="showStockAdj(' + it.id + ')">In / Out</button>' +
                  '</div></td>' +
                '</tr>';
              }).join('') : '<tr><td colspan="10" class="text-muted" style="text-align:center;padding:28px;">No items yet. Add items or upload CSV/Excel.</td></tr>') +
            '</tbody></table></div>' +
          '</section>' +
        '</div>';

      const inp = document.getElementById('itemLiveSearch');
      inp.focus();
      inp.setSelectionRange(inp.value.length, inp.value.length);
      inp.addEventListener('input', function () {
        clearTimeout(itemSearchTimer);
        const val = this.value;
        itemSearchTimer = setTimeout(() => setItemQuery({ q: val }), 220);
      });
    } else if (tab === 'locations') {
      const zones = {};
      itemsData.hits.forEach((it) => {
        const z = it.location_zone || 'Unassigned';
        if (!zones[z]) zones[z] = [];
        zones[z].push(it);
      });
      const keys = Object.keys(zones);
      el.innerHTML = '<div class="page-body">' + (keys.length ? '<div class="grid-3">' + keys.map((z) => (
        '<div class="card card-body" style="border-top:3px solid var(--ev-sky-500);">' +
          '<div class="flex-between mb-8"><strong class="text-teal">Zone: ' + ABPT.esc(z) + '</strong><span class="jstatus-pill pill-info">' + zones[z].length + ' Items</span></div>' +
          zones[z].map((it) => '<div style="padding:8px;background:#f8fbff;border-radius:3px;margin-bottom:6px;"><div class="flex-between"><code>' + ABPT.esc(it.warehouse_bin) + '</code><span class="jstatus-pill pill-cyan">' + (Number(it.stock_qty) - Number(it.allocated_qty)) + ' ' + ABPT.esc(it.unit) + '</span></div><div class="fw-600 mt-4">' + ABPT.esc(it.name) + '</div></div>').join('') +
        '</div>'
      )).join('') + '</div>' : '<div class="card card-body text-muted">No warehouse bins populated yet.</div>') + '</div>';
    } else if (tab === 'movements') {
      const mv = itemsData.movements || [];
      el.innerHTML = '<div class="page-body"><div class="table-wrap"><table class="crm-table"><thead><tr><th>Time</th><th>Item</th><th>Direction</th><th>Qty</th><th>Balance</th><th>Location &amp; Guidance</th><th>Staff</th></tr></thead><tbody>' +
        (mv.length ? mv.map((m) => '<tr><td class="fs-11 text-muted">' + ABPT.esc(m.created_at) + '</td><td class="fw-600">' + ABPT.esc(m.item_code) + ' — ' + ABPT.esc(m.item_name) + '</td><td><span class="jstatus-pill pill-info">' + ABPT.esc(m.movement_type) + '</span></td><td class="' + (Number(m.qty_change) >= 0 ? 'text-green' : 'text-red') + ' fw-700">' + (Number(m.qty_change) >= 0 ? '+' + m.qty_change : m.qty_change) + '</td><td>' + m.balance_after + '</td><td><code>' + ABPT.esc(m.location_code) + '</code> <span class="fs-11 text-muted">' + ABPT.esc(m.guidance_note) + '</span></td><td>' + ABPT.esc(m.staff_name) + '</td></tr>').join('')
          : '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:28px;">No stock movements logged yet.</td></tr>') +
        '</tbody></table></div></div>';
    } else {
      const segsVal = itemsData.org?.location_segments_json ? JSON.parse(itemsData.org.location_segments_json).join(',') : 'Zone,Aisle,Rack,Bin';
      el.innerHTML =
        '<div class="page-body">' +
          '<div class="grid-2 mb-12">' +
            '<div class="card">' +
              '<div class="card-header"><h3 class="card-title">1. Warehouse Location Format</h3><span class="jstatus-pill pill-info">' + ABPT.esc(itemsData.org?.location_format || '') + '</span></div>' +
              '<div class="card-body">' +
                '<div class="form-group"><label class="form-label">Warehouse Name</label><input id="setWhName" class="form-input" value="' + ABPT.esc(itemsData.org?.warehouse_name || 'Main Warehouse') + '" /></div>' +
                '<div class="form-grid">' +
                  '<div class="form-group"><label class="form-label">Segments</label><input id="setLocSegs" class="form-input" value="' + ABPT.esc(segsVal) + '" /></div>' +
                  '<div class="form-group"><label class="form-label">Separator</label><select id="setLocSep" class="form-select"><option value="-"' + ((itemsData.org?.location_separator || '-') === '-' ? ' selected' : '') + '>Hyphen (-)</option><option value="/"' + (itemsData.org?.location_separator === '/' ? ' selected' : '') + '>Slash (/)</option></select></div>' +
                '</div>' +
                '<button type="button" class="jblue-button" onclick="saveLocFormat()">Save Location Format</button>' +
              '</div>' +
            '</div>' +
            '<div class="card">' +
              '<div class="card-header"><h3 class="card-title">2. Custom Item Master Columns</h3></div>' +
              '<div class="card-body">' +
                '<div class="flex gap-8 mb-12">' +
                  '<input id="setColLabel" class="form-input" placeholder="e.g., Voltage, Grade, Expiry" />' +
                  '<select id="setColType" class="form-select" style="width:110px;"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option></select>' +
                  '<button type="button" class="jblue-button" onclick="addCustomCol()">+ Add</button>' +
                '</div>' +
                '<div class="flex gap-8 flex-wrap">' +
                  cols.map((c) => '<span class="jstatus-pill pill-info">' + ABPT.esc(c.col_label) + ' (' + ABPT.esc(c.col_type) + ')<button type="button" style="background:none;border:none;color:#fff;cursor:pointer;margin-left:4px;" onclick="delCustomCol(' + c.id + ')">&times;</button></span>').join('') +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
          '<div class="card">' +
            '<div class="card-header"><h3 class="card-title">3. Upload Excel / CSV Item Master &amp; Locations</h3><button type="button" class="jblue-outline-button" onclick="downloadTemplate()">Download CSV Template</button></div>' +
            '<div class="card-body">' +
              '<div class="form-grid mb-12">' +
                '<div class="form-group"><label class="form-label">Choose CSV File</label><input type="file" accept=".csv,.txt" class="form-input" onchange="readItemCsvFile(this)" /></div>' +
                '<div class="form-group"><label class="form-label">Or Paste CSV Rows</label><textarea id="itemsCsvText" class="form-textarea" rows="4" placeholder="item_code,name,make,stock_qty,selling_price,location&#10;ITM-101,Valve 1/2,FITOK,25,1850,Z1-A01-R02-B03"></textarea></div>' +
              '</div>' +
              '<button type="button" class="btn-emerald" onclick="importItemsCsv()">Import Items &amp; Update Locations</button>' +
            '</div>' +
          '</div>' +
        '</div>';
    }
  }

  async function loadItems() {
    const sp = ABPT.getQuery();
    const qs = new URLSearchParams();
    if (sp.get('q')) qs.set('q', sp.get('q'));
    if (sp.get('make')) qs.set('make', sp.get('make'));
    if (sp.get('stock')) qs.set('stock', sp.get('stock'));
    const d = await ABPT.api('/api/items?' + qs.toString());
    if (!d.ok) return;
    itemsData = d;
    renderItemsView();
  }

  async function saveNewItem(e) {
    e.preventDefault();
    const customData = {};
    document.querySelectorAll('.ni-custom-inp').forEach((inp) => {
      if (inp.value) customData[inp.dataset.key] = inp.value;
    });
    const price = Number(document.getElementById('niPrice').value || 0);
    const d = await ABPT.api('/api/items', {
      method: 'POST',
      body: {
        action: 'item_save',
        item_code: document.getElementById('niCode').value,
        barcode: document.getElementById('niBarcode').value,
        name: document.getElementById('niName').value,
        make: document.getElementById('niMake').value,
        warehouse_bin: document.getElementById('niBin').value,
        stock_qty: document.getElementById('niQty').value,
        selling_price: price,
        unit_cost: Math.round(price * 0.7),
        custom_data: customData,
      },
    });
    if (!d.ok) return ABPT.toast(d.error || 'Error saving item');
    ABPT.toast('Item ' + d.item_code + ' saved!');
    document.getElementById('newItemModal').style.display = 'none';
    e.target.reset();
    loadItems();
  }

  async function saveStockAdj(e) {
    e.preventDefault();
    const moveType = document.getElementById('adjType').value;
    const qty = Math.abs(Number(document.getElementById('adjQty').value) || 0);
    const delta = moveType === 'Outward Pick' ? -qty : qty;
    const d = await ABPT.api('/api/items', {
      method: 'POST',
      body: {
        action: 'stock_adjust',
        item_id: curStockItemId,
        movement_type: moveType,
        qty_change: delta,
        location_code: document.getElementById('adjBin').value,
        remarks: document.getElementById('adjRemarks').value,
      },
    });
    if (d.ok) {
      ABPT.toast(d.guidance);
      document.getElementById('stockModal').style.display = 'none';
      loadItems();
    }
  }

  async function saveLocFormat() {
    await ABPT.api('/api/items', {
      method: 'POST',
      body: {
        action: 'location_format_save',
        warehouse_name: document.getElementById('setWhName').value,
        segments: document.getElementById('setLocSegs').value.split(',').map((s) => s.trim()).filter(Boolean),
        separator: document.getElementById('setLocSep').value,
      },
    });
    ABPT.toast('Location format updated!');
    loadItems();
  }

  async function addCustomCol() {
    const lbl = document.getElementById('setColLabel').value.trim();
    if (!lbl) return;
    await ABPT.api('/api/items', { method: 'POST', body: { action: 'column_add', col_label: lbl, col_type: document.getElementById('setColType').value } });
    ABPT.toast('Custom column added!');
    loadItems();
  }

  async function delCustomCol(id) {
    await ABPT.api('/api/items', { method: 'POST', body: { action: 'column_delete', id } });
    loadItems();
  }

  function readItemCsvFile(input) {
    const f = input.files?.[0];
    if (!f) return;
    const r = new FileReader();
    r.onload = () => { document.getElementById('itemsCsvText').value = String(r.result || ''); };
    r.readAsText(f);
  }

  async function importItemsCsv() {
    const txt = document.getElementById('itemsCsvText').value;
    const lines = txt.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    if (lines.length < 2) return ABPT.toast('Provide header + at least 1 row.');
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
    const d = await ABPT.api('/api/items', { method: 'POST', body: { action: 'items_bulk_import', rows } });
    if (d.ok) {
      ABPT.toast('Imported ' + d.created + ' new & updated ' + d.updated + ' items!');
      setItemQuery({ tab: 'catalog' });
    }
  }

  function downloadTemplate() {
    const ch = (itemsData.custom_columns || []).map((c) => c.col_key);
    const headers = ['item_code', 'name', 'make', 'stock_qty', 'unit_cost', 'selling_price', 'location', ...ch];
    const sample = ['ITM-1001', 'Sample Valve', 'FITOK', '25', '1200', '1850', 'Z1-A01-R02-B03', ...ch.map(() => 'Value')];
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([headers.join(',') + '\n' + sample.join(',') + '\n'], { type: 'text/csv' }));
    a.download = 'item_master_locations.csv';
    a.click();
  }

  window.ABPT_PAGE_REFRESH = loadItems;
  loadItems();
</script>
<?php
render_shell_end($ctx);
