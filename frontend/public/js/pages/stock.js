/** Inventory control (levels, reorder points, low-stock alerts, value), stock count sheet, purchase orders + receiving, daily cash closing. */
import { $, $$, esc, hashParams } from '../core/dom.js';
import { api, download } from '../core/http.js';
import { can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { money, riel, badge, fdate, ftime, today } from '../core/format.js';
import { icon } from '../core/icons.js';
import { lookup } from '../core/lookup.js';
import { toast, modal, busy, loading } from '../core/ui.js';
import { RESOURCES } from '../config/resources.js';
import { renderList } from './resource-list.js';

/* ---------------- inventory ---------------- */
export async function renderInventory(view) {
  const s = await api('/inventory/summary');
  const cats = await lookup('categories');
  const state = { level: hashParams().get('level') || '', category_id: '', q: '', page: 1, sort: '', dir: 'desc' };
  view.innerHTML = `
    <div class="cards">
      <div class="card stat"><div class="ic">${icon('box')}</div><div class="num">${s.units.toLocaleString()}</div><div class="lbl">Units in stock · ${s.skus} SKUs</div></div>
      <div class="card stat"><div class="ic">${icon('money')}</div><div class="num">${money(s.cost_value)}</div><div class="lbl">Stock value at cost</div><div class="hint">At selling price: ${money(s.retail_value)}</div></div>
      <a class="card stat" href="#/inventory?level=alert" data-level="alert"><div class="ic">${icon('alert')}</div><div class="num ${s.low + s.out ? 'neg' : ''}">${s.low + s.out}</div><div class="lbl">Low-stock alerts</div><div class="hint">${s.low} low · ${s.out} out of stock</div></a>
      <a class="card stat" href="#/stock-adjustments"><div class="ic">${icon('clipboard')}</div><div class="num">${s.pending_adjustments}</div><div class="lbl">Adjustments waiting</div><div class="hint">${s.open_requests} stock requests open</div></a>
    </div>
    <div class="tabs" id="tabs">${[['', 'All'], ['alert', 'Alerts'], ['low', 'Low'], ['out', 'Out of stock']].map(([v, l]) => `<button class="tab ${v === state.level ? 'active' : ''}" data-v="${v}">${l}</button>`).join('')}</div>
    <div class="toolbar"><label class="flt"><span>Category</span><select class="input" id="cat"><option value="">${t('All')}</option>${cats.map((c) => `<option value="${c.id}">${esc(c.label)}</option>`).join('')}</select></label>
      <input class="input search" id="q" type="search" placeholder="Product, SKU or barcode…"><span class="spacer"></span>
      ${can('stock-adjustments', 'add') ? '<a class="btn btn-ghost" href="#/stock-count">Stock count</a>' : ''}${can('stock-requests', 'add') && !can('purchase-orders', 'add') ? '<a class="btn btn-ghost" href="#/stock-requests">Request restock</a>' : ''}
      ${can('purchase-orders', 'add') ? '<a class="btn btn-ghost" href="#/purchase-orders?new=1">New purchase order</a>' : ''}${can('inventory', 'export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}</div>
    <div class="table-wrap"><table class="responsive"><thead><tr><th class="sortable" data-sort="name">Product</th><th>SKU</th><th class="num sortable" data-sort="stock">Stock</th><th class="num">Reorder at</th><th class="num">On order</th><th class="num sortable" data-sort="sold_30d">Sold 30 d</th><th class="num sortable" data-sort="stock_value">Value</th><th></th></tr></thead><tbody id="rows"></tbody></table></div>
    <div class="pager" id="pager"></div>`;
  const query = (x = {}) => { const q = new URLSearchParams({ page: state.page, ...x }); for (const k of ['level', 'category_id', 'q', 'sort']) if (state[k]) q.set(k, state[k]); if (state.sort) q.set('dir', state.dir); return q; };
  async function load() {
    const res = await api('/inventory?' + query());
    $('#rows').innerHTML = res.data.map((r) => `<tr><td data-label="Product"><b>${esc(r.name)}</b><div class="muted">${esc(r.variant)} · ${esc(r.category_name || '')}</div></td><td data-label="SKU">${esc(r.sku)}<div class="muted small">${esc(r.barcode || '')}</div></td>
      <td class="num" data-label="Stock"><b class="${r.level !== 'ok' ? 'neg' : ''}">${r.stock}</b> ${r.level !== 'ok' ? badge(r.level) : ''}</td><td class="num" data-label="Reorder at">${r.reorder_point}</td><td class="num" data-label="On order">${r.on_order || '—'}</td>
      <td class="num" data-label="Sold 30 d">${r.sold_30d}</td><td class="num" data-label="Value">${money(r.stock_value)}</td>
      <td class="actions"><a class="btn btn-ghost btn-sm" href="#/stock-movements?variant_id=${r.id}">History</a><a class="btn btn-ghost btn-sm" href="#/doc?type=label&variant=${r.id}&copies=8">Label</a></td></tr>`).join('') || `<tr><td colspan="8" class="empty">${t('No results.')}</td></tr>`;
    $('#pager').innerHTML = `<span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>`;
    $('#prev').onclick = () => { state.page--; load(); };
    $('#next').onclick = () => { state.page++; load(); };
  }
  const reload = () => { state.page = 1; load(); };
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b)); state.level = b.dataset.v; reload(); };
  $('#cat').onchange = (e) => { state.category_id = e.target.value; reload(); };
  let timer;
  $('#q').oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { state.q = e.target.value.trim(); reload(); }, 300); };
  $$('th.sortable').forEach((th) => th.addEventListener('click', () => { state.dir = state.sort === th.dataset.sort && state.dir === 'asc' ? 'desc' : 'asc'; state.sort = th.dataset.sort; reload(); }));
  $('#export')?.addEventListener('click', (e) => busy(e.target, () => download('/inventory?' + query({ export: 'csv' }), 'stock.csv')));
  await load();
}

/** count what is on the shelf; differences go to the Approval center as "count" adjustments */
export async function renderStockCount(view) {
  const cats = await lookup('categories');
  view.innerHTML = `<div class="alert" style="margin-bottom:14px">Count what is physically on the shelf and type the number. Only lines you fill in are sent; each difference becomes a stock adjustment for approval.</div>
    <div class="toolbar"><label class="flt"><span>Category</span><select class="input" id="cat"><option value="">${t('All')}</option>${cats.map((c) => `<option value="${c.id}">${esc(c.label)}</option>`).join('')}</select></label>
    <input class="input search" id="q" type="search" placeholder="Filter…"><span class="spacer"></span><button class="btn btn-ghost" onclick="window.print()">Print count sheet</button></div>
    <div class="printable"><div class="table-wrap"><table><thead><tr><th>Product</th><th>SKU</th><th class="num">System</th><th>Counted</th><th class="num">Difference</th></tr></thead><tbody id="rows">${'<tr><td colspan="5">' + loading() + '</td></tr>'}</tbody></table></div></div>
    <div class="form-grid" style="margin-top:14px"><div class="field"><label for="note">Note</label><input class="input" id="note" value="Stock count ${today()}"></div><div class="field" style="justify-content:end"><button class="btn btn-primary btn-lg" id="send">Send count</button></div></div>`;
  const counted = {};
  async function load() {
    const q = new URLSearchParams({ per_page: 100 });
    if ($('#cat').value) q.set('category_id', $('#cat').value);
    if ($('#q').value.trim()) q.set('q', $('#q').value.trim());
    const res = await api('/inventory?' + q);
    $('#rows').innerHTML = res.data.map((r) => `<tr><td><b>${esc(r.name)}</b><div class="muted">${esc(r.variant)}</div></td><td>${esc(r.sku)}</td><td class="num">${r.stock}</td>
      <td><input class="input" type="number" min="0" data-v="${r.id}" data-s="${r.stock}" value="${counted[r.id] ?? ''}" style="max-width:110px" aria-label="Counted ${esc(r.sku)}"></td><td class="num" id="d${r.id}"></td></tr>`).join('');
    $$('#rows input').forEach((inp) => {
      const paint = () => { const v = inp.value; const d = v === '' ? '' : Number(v) - Number(inp.dataset.s); $('#d' + inp.dataset.v).innerHTML = d === '' ? '' : `<b class="${d < 0 ? 'neg' : d > 0 ? 'pos-num' : ''}">${d > 0 ? '+' : ''}${d}</b>`; if (v === '') delete counted[inp.dataset.v]; else counted[inp.dataset.v] = Number(v); };
      inp.addEventListener('input', paint); paint();
    });
  }
  $('#cat').onchange = load;
  let timer;
  $('#q').oninput = () => { clearTimeout(timer); timer = setTimeout(load, 300); };
  $('#send').onclick = (e) => busy(e.target, async () => {
    const lines = Object.entries(counted).map(([variant_id, c]) => ({ variant_id: Number(variant_id), counted: c }));
    if (!lines.length) return toast('Type at least one counted quantity.', true);
    const r = await api('/inventory/count', { method: 'POST', body: { lines, note: $('#note').value } });
    toast(r.differences ? `${r.differences} difference(s) sent for approval` : 'Everything matches the system — nothing to adjust.');
    location.hash = '#/stock-adjustments';
  });
  await load();
}

/* ---------------- purchase orders ---------------- */
export async function renderPurchaseOrders(view) {
  const p = hashParams();
  const suppliers = await lookup('suppliers');
  const state = { status: '', supplier_id: p.get('supplier_id') || '', q: '', page: 1 };
  view.innerHTML = `<div class="tabs" id="tabs">${[['', 'All'], ['draft', 'Draft'], ['ordered', 'Ordered'], ['partial', 'Part received'], ['received', 'Received'], ['cancelled', 'Cancelled']].map(([v, l], i) => `<button class="tab ${i ? '' : 'active'}" data-v="${v}">${l}</button>`).join('')}</div>
    <div class="toolbar"><label class="flt"><span>Supplier</span><select class="input" id="supFilter"><option value="">${t('All')}</option>${suppliers.map((s) => `<option value="${s.id}" ${String(s.id) === state.supplier_id ? 'selected' : ''}>${esc(s.label)}</option>`).join('')}</select></label>
      <input class="input search" id="q" type="search" placeholder="PO number or supplier…"><span class="spacer"></span>${can('purchase-orders', 'export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}${can('purchase-orders', 'add') ? '<button class="btn btn-primary" id="add">+ New purchase order</button>' : ''}</div>
    <div class="table-wrap"><table class="responsive"><thead><tr><th>PO</th><th>Supplier</th><th>Status</th><th>Dates</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th></th></tr></thead><tbody id="rows"></tbody></table></div><div class="pager" id="pager"></div>`;
  const query = (x = {}) => { const q = new URLSearchParams({ page: state.page, ...x }); for (const k of ['status', 'supplier_id', 'q']) if (state[k]) q.set(k, state[k]); return q; };
  async function load() {
    const res = await api('/purchase-orders?' + query());
    $('#rows').innerHTML = res.data.map((r) => `<tr class="clickable" data-id="${r.id}"><td data-label="PO"><b>${esc(r.po_number)}</b><div class="muted">${r.line_count} line(s) · ${esc(r.created_by_name || '')}</div></td><td data-label="Supplier">${esc(r.supplier_name)}</td><td data-label="Status">${badge(r.status)}</td>
      <td data-label="Dates">${fdate(r.order_date)}${r.expected_date ? `<div class="muted">expected ${fdate(r.expected_date)}</div>` : ''}</td><td class="num" data-label="Total">${money(r.total)}</td><td class="num" data-label="Paid">${money(r.paid_amount)}</td>
      <td class="num" data-label="Balance"><b class="${r.total - r.paid_amount > 0.004 ? 'neg' : ''}">${money(r.total - r.paid_amount)}</b></td><td class="actions"><button class="btn btn-ghost btn-sm">Open</button></td></tr>`).join('') || `<tr><td colspan="8" class="empty">${t('No results.')}</td></tr>`;
    $('#pager').innerHTML = `<span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>`;
    $('#prev').onclick = () => { state.page--; load(); };
    $('#next').onclick = () => { state.page++; load(); };
  }
  const reload = () => { state.page = 1; load(); };
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b)); state.status = b.dataset.v; reload(); };
  $('#supFilter').onchange = (e) => { state.supplier_id = e.target.value; reload(); };
  let timer;
  $('#q').oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { state.q = e.target.value.trim(); reload(); }, 300); };
  $('#export')?.addEventListener('click', (e) => busy(e.target, () => download('/purchase-orders?' + query({ export: 'csv' }), 'purchase-orders.csv')));
  $('#add')?.addEventListener('click', () => poForm(null, load));
  $('#rows').addEventListener('click', (e) => { const tr = e.target.closest('tr[data-id]'); if (tr) openPo(Number(tr.dataset.id), load); });
  await load();
  if (p.get('new') && can('purchase-orders', 'add')) {
    const vid = Number(p.get('new'));
    const pre = p.get('qty') ? (await api('/variants?id=' + vid))[0] : null;
    poForm(null, load, pre ? [{ variant_id: pre.id, label: pre.label, quantity: Number(p.get('qty')) || 10, unit_cost: pre.cost_price }] : []);
  }
}

async function poForm(po, onSaved, preset = []) {
  const suppliers = await lookup('suppliers');
  let items = po ? po.items.map((i) => ({ variant_id: i.variant_id, label: `${i.product_name} — ${i.variant_name} (${i.sku})`, quantity: i.quantity, unit_cost: i.unit_cost })) : preset;
  const h = po?.po;
  const body = modal.open(po ? `Edit ${h.po_number}` : 'New purchase order', `<form id="pf" class="stack">
    <div class="form-grid"><div class="field"><label for="sup">Supplier *</label><select class="input" id="sup" required><option value="">— Select —</option>${suppliers.map((s) => `<option value="${s.id}" ${s.id === h?.supplier_id ? 'selected' : ''}>${esc(s.label)}</option>`).join('')}</select></div>
      <div class="field"><label for="st">Status</label><select class="input" id="st"><option value="draft" ${h?.status === 'draft' ? 'selected' : ''}>Draft</option><option value="ordered" ${!h || h.status === 'ordered' ? 'selected' : ''}>Ordered (sent to supplier)</option></select></div>
      <div class="field"><label for="od">Order date</label><input class="input" id="od" type="date" value="${esc(h?.order_date?.slice(0, 10) || today())}"></div><div class="field"><label for="ed">Expected</label><input class="input" id="ed" type="date" value="${esc(h?.expected_date?.slice(0, 10) || '')}"></div>
      <div class="field full"><label for="nt">Notes</label><input class="input" id="nt" value="${esc(h?.notes || '')}"></div></div>
    <div class="field"><label for="vq">Add item</label><input class="input" id="vq" placeholder="Type a product name or SKU…" autocomplete="off"><select class="input" id="vpick" size="5" hidden></select></div>
    <div class="table-wrap" style="box-shadow:none"><table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit cost</th><th class="num">Amount</th><th></th></tr></thead><tbody id="lines"></tbody></table></div><div class="err" id="e_items"></div>
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="x">${t('Cancel')}</button><button class="btn btn-primary">${t('Save')}</button></div></form>`, { wide: true });
  const paint = () => {
    $('#lines', body).innerHTML = items.map((i, n) => `<tr><td>${esc(i.label)}</td><td class="num"><input class="input" type="number" min="1" data-n="${n}" data-k="quantity" value="${i.quantity}" style="max-width:90px"></td>
      <td class="num"><input class="input" type="number" min="0" step="0.01" data-n="${n}" data-k="unit_cost" value="${i.unit_cost}" style="max-width:100px"></td><td class="num">${money(i.quantity * i.unit_cost)}</td><td><button type="button" class="btn btn-danger btn-sm" data-rm="${n}">×</button></td></tr>`).join('')
      + `<tr><td colspan="3" class="right"><b>Total</b></td><td class="num"><b>${money(items.reduce((s, i) => s + i.quantity * i.unit_cost, 0))}</b></td><td></td></tr>`;
    $$('#lines input', body).forEach((inp) => inp.addEventListener('change', () => { items[inp.dataset.n][inp.dataset.k] = Number(inp.value); paint(); }));
    $$('[data-rm]', body).forEach((b) => b.addEventListener('click', () => { items.splice(b.dataset.rm, 1); paint(); }));
  };
  let timer;
  $('#vq', body).oninput = (e) => { clearTimeout(timer); timer = setTimeout(async () => {
    const q = e.target.value.trim(); const pick = $('#vpick', body);
    if (q.length < 2) { pick.hidden = true; return; }
    const rows = await api('/variants?q=' + encodeURIComponent(q));
    pick.innerHTML = rows.map((r) => `<option value="${r.id}" data-cost="${r.cost_price}">${esc(r.label)} — stock ${r.stock}</option>`).join(''); pick.hidden = !rows.length;
  }, 250); };
  $('#vpick', body).onchange = (e) => { const o = e.target.selectedOptions[0]; if (!o) return; if (!items.some((i) => i.variant_id === Number(o.value))) items.push({ variant_id: Number(o.value), label: o.textContent.split(' — stock')[0], quantity: 10, unit_cost: Number(o.dataset.cost) }); e.target.hidden = true; $('#vq', body).value = ''; paint(); };
  $('#x', body).onclick = modal.close;
  $('#pf', body).onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    const payload = { supplier_id: Number($('#sup', body).value) || null, status: $('#st', body).value, order_date: $('#od', body).value, expected_date: $('#ed', body).value || null, notes: $('#nt', body).value || null, items: items.map(({ variant_id, quantity, unit_cost }) => ({ variant_id, quantity, unit_cost })) };
    const r = await api(po ? `/purchase-orders/${h.id}` : '/purchase-orders', { method: po ? 'PUT' : 'POST', body: payload });
    modal.close(); toast(t('Saved')); onSaved(); openPo(r.id, onSaved);
  }); };
  paint();
}

async function openPo(id, onChange) {
  modal.open('Purchase order', loading(), { wide: true });
  const d = await api(`/purchase-orders/${id}`);
  const po = d.po;
  const editable = can('purchase-orders', 'edit');
  const receiving = editable && ['ordered', 'partial'].includes(po.status);
  const body = modal.open(`${po.po_number} · ${po.supplier_name}`, `
    <div class="inline" style="margin-bottom:12px">${badge(po.status)} <span class="muted">Ordered ${fdate(po.order_date)}${po.expected_date ? ' · expected ' + fdate(po.expected_date) : ''}</span></div>
    <div class="table-wrap" style="box-shadow:none"><table><thead><tr><th>Item</th><th class="num">Ordered</th><th class="num">Received</th>${receiving ? '<th class="num">Receive now</th>' : ''}<th class="num">Unit cost</th><th class="num">Amount</th></tr></thead><tbody>
      ${d.items.map((i) => `<tr><td><b>${esc(i.product_name)}</b><div class="muted">${esc(i.variant_name)} · ${esc(i.sku)} · stock ${i.stock}</div></td><td class="num">${i.quantity}</td><td class="num">${i.received_qty}</td>
        ${receiving ? `<td class="num"><input class="input" type="number" min="0" max="${i.quantity - i.received_qty}" value="${i.quantity - i.received_qty}" data-line="${i.id}" style="max-width:90px" aria-label="Receive ${esc(i.sku)}"></td>` : ''}<td class="num">${money(i.unit_cost)}</td><td class="num">${money(i.line_total)}</td></tr>`).join('')}
    </tbody></table></div>
    <div class="totals" style="max-width:320px;margin-left:auto"><div class="grand"><span>Total</span><span>${money(po.total)}</span></div><div><span>Paid</span><span>${money(po.paid_amount)}</span></div><div><span>Balance</span><span><b class="${po.total - po.paid_amount > 0.004 ? 'neg' : ''}">${money(po.total - po.paid_amount)}</b></span></div></div>
    ${po.notes ? `<p class="muted">${esc(po.notes)}</p>` : ''}
    <div class="form-actions">
      <a class="btn btn-ghost" href="#/doc?type=purchase-order&id=${po.id}">Print / PDF</a>
      ${editable && ['draft', 'ordered'].includes(po.status) && !d.items.some((i) => i.received_qty) ? '<button class="btn btn-ghost" id="edit">Edit</button>' : ''}
      ${editable && po.status === 'draft' ? '<button class="btn btn-ghost" id="send">Mark as ordered</button>' : ''}
      ${editable && ['draft', 'ordered'].includes(po.status) && !d.items.some((i) => i.received_qty) ? '<button class="btn btn-danger" id="cancelPo">Cancel order</button>' : ''}
      ${editable && po.total - po.paid_amount > 0.004 && po.status !== 'cancelled' ? '<button class="btn btn-ghost" id="pay">Record payment</button>' : ''}
      ${receiving ? '<button class="btn btn-primary" id="receive">Receive goods</button>' : ''}
    </div>`, { wide: true });
  const again = (msg) => { toast(msg); onChange(); openPo(id, onChange); };
  $('#edit', body)?.addEventListener('click', () => poForm(d, onChange));
  $('#send', body)?.addEventListener('click', (e) => busy(e.target, async () => { await api(`/purchase-orders/${id}/status`, { method: 'POST', body: { status: 'ordered' } }); again('Marked as ordered'); }));
  $('#cancelPo', body)?.addEventListener('click', (e) => busy(e.target, async () => { if (!confirm('Cancel this purchase order?')) return; await api(`/purchase-orders/${id}/status`, { method: 'POST', body: { status: 'cancelled' } }); again('Cancelled'); }));
  $('#receive', body)?.addEventListener('click', (e) => busy(e.target, async () => {
    const lines = $$('[data-line]', body).map((i) => ({ id: Number(i.dataset.line), quantity: Number(i.value || 0) }));
    const r = await api(`/purchase-orders/${id}/receive`, { method: 'POST', body: { items: lines } });
    again(r.status === 'received' ? 'All goods received — stock updated' : 'Partly received — stock updated');
  }));
  $('#pay', body)?.addEventListener('click', () => {
    const due = (po.total - po.paid_amount).toFixed(2);
    const amt = prompt(`Amount paid to ${po.supplier_name} (balance ${money(due)}):`, due);
    if (amt === null) return;
    busy(null, async () => { await api(`/purchase-orders/${id}/pay`, { method: 'POST', body: { amount: Number(amt) } }); again('Payment recorded'); });
  });
}

/* ---------------- daily cash closing ---------------- */
export async function renderCashClosing(view) {
  const canClose = can('cash-closings', 'add');
  view.innerHTML = `${canClose ? '<section class="card" id="closeBox" style="margin-bottom:18px"></section>' : ''}<h3 style="margin-bottom:10px">History</h3><div id="hist"></div>`;
  async function form(date = today()) {
    const f = await api('/cash-closing/preview?date=' + date);
    const box = $('#closeBox');
    if (f.closed) {
      box.innerHTML = `<div class="card-head"><h3>Cash closing · ${fdate(f.date)}</h3><input class="input" type="date" id="cdate" value="${f.date}" max="${today()}" style="max-width:180px"></div>
        <div class="alert ${Math.abs(f.closed.difference) >= 0.01 ? 'warn' : 'ok'}">Closed at ${ftime(f.closed.created_at)}: expected ${money(f.closed.expected_cash)}, counted ${money(f.closed.counted_cash)} — difference <b>${money(f.closed.difference)}</b>.</div>`;
    } else {
      box.innerHTML = `<div class="card-head"><h3>Close the cash drawer · ${fdate(f.date)}</h3><input class="input" type="date" id="cdate" value="${f.date}" max="${today()}" style="max-width:180px"></div>
        <div class="grid-2"><div><dl class="kv"><dt>Walk-in sales</dt><dd>${f.sales_count}</dd><dt>Cash sales recorded</dt><dd>${money(f.cash_sales)}</dd><dt>Cash refunds</dt><dd>${money(f.cash_refunds)}</dd>
          ${f.other.map((o) => `<dt>${esc(o.method.toUpperCase())} (not in drawer)</dt><dd>${money(o.total)} · ${o.n}</dd>`).join('')}</dl></div>
        <form id="cc" class="stack"><div class="field"><label for="float">Opening float (cash at the start of the day)</label><input class="input" id="float" type="number" step="0.01" min="0" value="50"></div>
          <div class="field"><label for="counted">Cash counted in the drawer now</label><input class="input" id="counted" type="number" step="0.01" min="0" required></div>
          <div id="diff"></div><div class="field"><label for="cnote">Note (required if there is a difference)</label><input class="input" id="cnote" maxlength="255"></div>
          <button class="btn btn-primary">Close the day</button></form></div>`;
      const paint = () => {
        const expected = Number($('#float').value || 0) + f.cash_sales - f.cash_refunds;
        const c = $('#counted').value;
        const d = c === '' ? null : Number(c) - expected;
        $('#diff').innerHTML = `<div class="totals"><div><span>Expected in drawer</span><b>${money(expected)} <span class="khr">${riel(expected)}</span></b></div>${d === null ? '' : `<div><span>Difference</span><b class="${Math.abs(d) >= 0.01 ? 'neg' : 'pos-num'}">${d >= 0 ? '+' : ''}${money(d)} ${Math.abs(d) < 0.01 ? '✓ matches' : d < 0 ? 'short' : 'over'}</b></div>`}</div>`;
      };
      ['float', 'counted'].forEach((id) => $('#' + id).addEventListener('input', paint)); paint();
      $('#cc').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => { await api('/cash-closing', { method: 'POST', body: { date: f.date, opening_float: Number($('#float').value || 0), counted_cash: Number($('#counted').value), note: $('#cnote').value || null } }); toast('Day closed'); form(f.date); list(); }); };
    }
    $('#cdate').onchange = (e) => form(e.target.value);
  }
  const list = () => renderList($('#hist'), RESOURCES['cash-closings']);
  if (canClose) await form();
  await list();
}
