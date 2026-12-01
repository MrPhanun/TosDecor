/**
 * Staff orders: all orders for the Manager (assign to Sellers, cancel), assigned + new orders for Sellers.
 * Detail: confirm payments, accept → pack → ship (courier + tracking) → deliver, packing slip, invoice, delivery note.
 */
import { $, $$, esc, hashParams } from '../core/dom.js';
import { api, download } from '../core/http.js';
import { can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { money, riel, badge, ftime } from '../core/format.js';
import { lookup } from '../core/lookup.js';
import { toast, modal, busy, askReason, loading } from '../core/ui.js';

export async function renderOrders(view) {
  const p = hashParams();
  const all = can('order-control', 'view');
  const state = { status: p.get('status') || '', channel: '', payment_status: '', seller_id: '', q: p.get('q') || '', page: 1, mine: '' };
  const sellers = all ? await lookup('sellers') : [];
  view.innerHTML = `
    <div class="tabs" id="tabs">${[['', 'All'], ['pending', 'New'], ['accepted', 'Accepted'], ['packed', 'Packed'], ['shipped', 'Shipped'], ['delivered', 'Delivered'], ['completed', 'Walk-in'], ['cancelled', 'Cancelled']].map(([v, l]) => `<button class="tab ${v === state.status ? 'active' : ''}" data-v="${v}">${l}</button>`).join('')}</div>
    <div class="toolbar">
      <label class="flt"><span>Channel</span><select class="input" id="channel"><option value="">${t('All')}</option><option value="online">Online</option><option value="pos">Walk-in (POS)</option></select></label>
      <label class="flt"><span>Payment</span><select class="input" id="pay"><option value="">${t('All')}</option>${['unpaid', 'pending', 'partial', 'paid', 'refunded'].map((s) => `<option>${s}</option>`).join('')}</select></label>
      ${all ? `<label class="flt"><span>Seller</span><select class="input" id="seller"><option value="">${t('All')}</option>${sellers.map((s) => `<option value="${s.id}">${esc(s.label)}</option>`).join('')}</select></label>` : '<label class="check small"><input type="checkbox" id="mine"> Only mine</label>'}
      <input class="input search" id="q" type="search" value="${esc(state.q)}" placeholder="Order no., customer name or phone…">
      <span class="spacer"></span>${can('orders', 'export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}${can('pos', 'add') ? '<a class="btn btn-primary" href="#/pos">+ Walk-in sale</a>' : ''}
    </div>
    ${all ? '' : '<p class="muted small">You see orders assigned to you and new online orders nobody has accepted yet.</p>'}
    <div class="table-wrap"><table class="responsive"><thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Payment</th><th class="num">Total</th><th>Seller</th><th></th></tr></thead><tbody id="rows"></tbody></table></div>
    <div class="pager" id="pager"></div>`;

  const query = (extra = {}) => {
    const q = new URLSearchParams({ page: state.page, ...extra });
    for (const k of ['status', 'channel', 'payment_status', 'seller_id', 'q', 'mine']) if (state[k]) q.set(k, state[k]);
    return q.toString();
  };
  async function load() {
    const res = await api('/orders?' + query());
    $('#rows').innerHTML = res.data.map((o) => `<tr class="clickable" data-id="${o.id}">
      <td data-label="Order"><b>${esc(o.order_no)}</b><div class="muted">${ftime(o.created_at)} · ${o.channel === 'pos' ? 'walk-in' : 'online'}</div></td>
      <td data-label="Customer">${esc(o.customer_name || 'Walk-in')}<div class="muted">${esc(o.customer_phone || '')} ${esc(o.province_name || '')}</div></td>
      <td data-label="Status">${badge(o.status)}${o.gift_wrap ? ' <span title="Gift wrap">🎁</span>' : ''}</td>
      <td data-label="Payment">${badge(o.payment_status)}<div class="muted small">${esc(String(o.payment_method || '').toUpperCase())}</div></td>
      <td class="num" data-label="Total"><b>${money(o.total)}</b><div class="khr">${riel(o.total)}</div></td>
      <td data-label="Seller">${esc(o.seller_name || '—')}</td><td class="actions"><button class="btn btn-ghost btn-sm">Open</button></td></tr>`).join('') || `<tr><td colspan="7" class="empty">${t('No results.')}</td></tr>`;
    $('#pager').innerHTML = `<span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>`;
    $('#prev').onclick = () => { state.page--; load(); };
    $('#next').onclick = () => { state.page++; load(); };
  }
  const reload = () => { state.page = 1; load(); };
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b)); state.status = b.dataset.v; reload(); };
  $('#channel').onchange = (e) => { state.channel = e.target.value; reload(); };
  $('#pay').onchange = (e) => { state.payment_status = e.target.value; reload(); };
  $('#seller')?.addEventListener('change', (e) => { state.seller_id = e.target.value; reload(); });
  $('#mine')?.addEventListener('change', (e) => { state.mine = e.target.checked ? 1 : ''; reload(); });
  let timer;
  $('#q').oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { state.q = e.target.value.trim(); reload(); }, 300); };
  $('#export')?.addEventListener('click', (e) => busy(e.target, () => download('/orders?' + query({ export: 'csv' }), 'orders.csv')));
  $('#rows').addEventListener('click', (e) => { const tr = e.target.closest('tr[data-id]'); if (tr) openOrder(Number(tr.dataset.id), load); });
  await load();
  if (p.get('open')) openOrder(Number(p.get('open')), load);
}

export async function openOrder(id, onChange) {
  modal.open('Order', loading(), { wide: true });
  const d = await api(`/orders/${id}`);
  const o = d.order;
  const couriers = d.next === 'shipped' ? await lookup('couriers') : [];
  const pending = d.payments.filter((p) => p.status === 'pending' && p.kind === 'payment');
  const paid = d.payments.filter((p) => p.status === 'paid' && p.kind === 'payment').reduce((s, p) => s + Number(p.amount), 0);
  const due = Math.max(0, Number(o.total) - paid);
  const needsPayment = d.next === 'accepted' && o.payment_method !== 'cod' && o.payment_status !== 'paid';
  const doc = (type, label) => `<a class="btn btn-ghost btn-sm" href="#/doc?type=${type}&id=${o.id}">${label}</a>`;

  const body = modal.open(`Order ${o.order_no}`, `
    <div class="inline" style="margin-bottom:12px">${badge(o.status)} ${badge(o.payment_status)} ${badge(o.channel)} <span class="muted">${ftime(o.created_at)}</span></div>
    <div class="grid-2">
      <div class="stack">
        <section class="card" style="box-shadow:none"><h3>Customer</h3><dl class="kv"><dt>Name</dt><dd>${esc(o.customer_name || 'Walk-in')} ${o.customer_account ? `<span class="muted">(${esc(o.customer_email)})</span>` : ''}</dd><dt>Phone</dt><dd>${esc(o.customer_phone || '—')}</dd>
          ${o.shipping_address ? `<dt>Deliver to</dt><dd>${esc(o.shipping_address)}</dd>` : ''}${o.note ? `<dt>Note</dt><dd>${esc(o.note)}</dd>` : ''}
          ${o.gift_wrap ? `<dt>Gift</dt><dd>🎁 Wrap${o.greeting_card !== 'none' ? ` + ${o.greeting_card === 'km' ? 'Khmer' : 'English'} card: “${esc(o.greeting_message || '')}”` : ''}</dd>` : ''}
          <dt>Seller</dt><dd>${esc(o.seller_name || 'Not assigned')}</dd></dl>
          ${o.customer_id && can('chat', 'view') ? `<a class="btn btn-ghost btn-sm" href="#/chat?client=${o.customer_id}" style="margin-top:8px">Chat with customer</a>` : ''}</section>
        <section class="card" style="box-shadow:none"><h3>Items</h3>${d.items.map((i) => `<div class="li"><span><b>${esc(i.product_name)}</b> <span class="muted">${esc(i.variant_name || '')} · ${esc(i.sku || '')}</span><div class="muted">${i.quantity} × ${money(i.unit_price)}${i.returned_qty ? ` · ${i.returned_qty} returned` : ''}</div></span><b>${money(i.line_total)}</b></div>`).join('')}
          <div class="totals"><div><span>Subtotal</span><span>${money(o.subtotal)}</span></div>${Number(o.promo_discount) + Number(o.coupon_discount) + Number(o.manual_discount) + Number(o.points_discount) ? `<div class="pos-num"><span>Discounts</span><span>−${money(Number(o.promo_discount) + Number(o.coupon_discount) + Number(o.manual_discount) + Number(o.points_discount))}</span></div>` : ''}
          ${Number(o.delivery_fee) ? `<div><span>Delivery</span><span>${money(o.delivery_fee)}</span></div>` : ''}${Number(o.gift_wrap_fee) ? `<div><span>Gift wrap</span><span>${money(o.gift_wrap_fee)}</span></div>` : ''}<div class="grand"><span>Total</span><span>${money(o.total)} <span class="khr">${riel(o.total)}</span></span></div></div></section>
      </div>
      <div class="stack">
        ${d.can.process && d.next ? `<section class="card" style="box-shadow:none;border-color:var(--brand)"><h3>Next step</h3>
          ${needsPayment ? `<div class="alert warn">Confirm the ${esc(String(o.payment_method).toUpperCase())} payment before accepting.</div>` : ''}
          ${d.next === 'shipped' ? `<div class="form-grid" style="margin-bottom:10px"><div class="field"><label for="courier">Courier</label><select class="input" id="courier"><option value="">—</option>${couriers.map((c) => `<option value="${c.id}">${esc(c.label)}</option>`).join('')}</select></div><div class="field"><label for="track">Tracking no.</label><input class="input" id="track"></div></div>` : ''}
          <button class="btn btn-primary btn-block" id="advance" ${needsPayment ? 'disabled' : ''}>Mark as ${esc(d.next)}</button>
          ${d.next === 'packed' ? '<p class="muted small" style="margin-top:6px">Print the packing slip to pick the items.</p>' : ''}</section>` : ''}
        <section class="card" style="box-shadow:none"><h3>Payments</h3>${d.payments.map((p) => `<div class="li"><span>${esc(p.payment_no)} · ${esc(p.method.toUpperCase())} ${p.kind === 'refund' ? badge('refund') : ''}<div class="muted small">${p.reference ? 'Ref ' + esc(p.reference) + ' · ' : ''}${p.paid_at ? ftime(p.paid_at) : ftime(p.created_at)}${p.received_by_name ? ' · ' + esc(p.received_by_name) : ''}</div></span>
            <span class="inline"><b>${money(p.amount)}</b>${badge(p.status)}${p.status === 'pending' && d.can.process ? `<button class="btn btn-primary btn-sm" data-confirm="${p.id}">Confirm</button><button class="btn btn-danger btn-sm" data-reject="${p.id}">Not received</button>` : ''}</span></div>`).join('') || '<p class="muted">No payment yet.</p>'}
          ${d.can.process && due > 0.004 && !['cancelled', 'returned'].includes(o.status) && !pending.length ? `<button class="btn btn-ghost btn-sm" id="takePay" style="margin-top:8px">Take payment (${money(due)} due)</button>` : ''}</section>
        ${d.delivery ? `<section class="card" style="box-shadow:none"><h3>Delivery ${esc(d.delivery.delivery_no)}</h3><dl class="kv"><dt>Courier</dt><dd>${esc(d.delivery.courier_name || '—')}</dd><dt>Tracking</dt><dd>${esc(d.delivery.tracking_no || '—')}</dd><dt>Status</dt><dd>${badge(d.delivery.status)}</dd><dt>Fee</dt><dd>${money(d.delivery.fee)}</dd></dl></section>` : ''}
        ${d.can.assign && o.channel === 'online' && !['cancelled', 'delivered', 'returned'].includes(o.status) ? `<section class="card" style="box-shadow:none"><h3>Assign to seller</h3><div class="inline"><select class="input" id="assignTo" style="flex:1"><option value="">—</option>${d.sellers.map((s) => `<option value="${s.id}" ${s.id === o.seller_id ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}</select><button class="btn btn-ghost" id="assign">${t('Assign')}</button></div></section>` : ''}
        <section class="card" style="box-shadow:none"><h3>Timeline</h3><ol class="timeline">${d.timeline.map((s) => `<li class="${s.status === 'cancelled' ? 'cancel' : 'done'}"><span class="dot"></span><div><b>${esc(s.status)}</b><div class="muted">${ftime(s.at)}</div></div></li>`).join('')}</ol>${o.cancel_reason ? `<p class="muted">Reason: ${esc(o.cancel_reason)}</p>` : ''}</section>
        <div class="inline">${doc('invoice', 'Invoice')}${doc(o.channel === 'pos' ? 'receipt' : 'packing-slip', o.channel === 'pos' ? 'Receipt' : 'Packing slip')}${d.delivery ? doc('delivery-note', 'Delivery note') : ''}
          ${d.can.cancel ? '<button class="btn btn-danger btn-sm" id="cancel">Cancel order</button>' : ''}</div>
        ${d.returns.length ? `<section class="card" style="box-shadow:none"><h3>Returns</h3>${d.returns.map((r) => `<div class="li"><span>${esc(r.return_no)} · ${esc(r.kind)} · ${esc(r.reason)}</span>${badge(r.status)}</div>`).join('')}<a class="btn btn-ghost btn-sm" href="#/returns">Open returns</a></section>` : ''}
      </div>
    </div>`, { wide: true });

  const after = (msg) => { toast(msg); onChange?.(); openOrder(id, onChange); };
  $('#advance', body)?.addEventListener('click', (e) => busy(e.target, async () => {
    await api(`/orders/${id}/status`, { method: 'POST', body: { status: d.next, courier_id: $('#courier', body)?.value || null, tracking_no: $('#track', body)?.value || null } });
    after(`Order marked ${d.next}`);
  }));
  $$('[data-confirm]', body).forEach((b) => b.addEventListener('click', () => busy(b, async () => { await api(`/orders/${id}/payments/${b.dataset.confirm}/confirm`, { method: 'POST', body: { confirm: true } }); after('Payment confirmed'); })));
  $$('[data-reject]', body).forEach((b) => b.addEventListener('click', () => busy(b, async () => { if (!confirm('Mark this payment as not received? The customer is told to check it.')) return; await api(`/orders/${id}/payments/${b.dataset.reject}/confirm`, { method: 'POST', body: { confirm: false } }); after('Payment rejected'); })));
  $('#assign', body)?.addEventListener('click', (e) => busy(e.target, async () => { await api(`/orders/${id}/assign`, { method: 'POST', body: { seller_id: Number($('#assignTo', body).value) } }); after('Assigned'); }));
  $('#cancel', body)?.addEventListener('click', async () => {
    const why = await askReason(`Cancel ${o.order_no}`, { danger: true, okLabel: 'Cancel order', placeholder: 'Out of stock, customer asked…' });
    if (why === null) return openOrder(id, onChange);
    try { await api(`/orders/${id}/cancel`, { method: 'POST', body: { reason: why } }); after('Order cancelled — stock returned'); } catch (err) { toast(err.message, true); openOrder(id, onChange); }
  });
  $('#takePay', body)?.addEventListener('click', () => {
    const b2 = modal.open(`Take payment for ${o.order_no}`, `<form id="tp" class="stack"><div class="form-grid"><div class="field"><label for="m">Method</label><select class="input" id="m">${['cash', 'khqr', 'aba', 'wing'].map((m) => `<option value="${m}">${m.toUpperCase()}</option>`).join('')}</select></div>
      <div class="field"><label for="a">Amount</label><input class="input" id="a" type="number" step="0.01" min="0.01" max="${due.toFixed(2)}" value="${due.toFixed(2)}"></div><div class="field full"><label for="r">Reference</label><input class="input" id="r"></div></div>
      <div class="form-actions"><button type="button" class="btn btn-ghost" id="x">${t('Cancel')}</button><button class="btn btn-primary">${t('Save')}</button></div></form>`);
    b2.querySelector('#x').onclick = () => openOrder(id, onChange);
    b2.querySelector('#tp').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => { await api(`/orders/${id}/payments`, { method: 'POST', body: { method: b2.querySelector('#m').value, amount: Number(b2.querySelector('#a').value), reference: b2.querySelector('#r').value || null } }); after('Payment recorded'); }); };
  });
}

/* ---------------- delivery board ---------------- */
export async function renderDeliveries(view) {
  const COLS = { to_pack: 'To pack', ready: 'Ready to ship', in_transit: 'On the way', delivered: 'Delivered (3 days)', problem: 'Problems' };
  const edit = can('deliveries', 'edit');
  async function load() {
    const d = await api('/deliveries/board');
    view.innerHTML = `<div class="toolbar"><span class="muted">Click a ticket to set the courier, tracking number and status. Fees per province are under Provinces & delivery fees.</span><span class="spacer"></span>${can('deliveries', 'export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}<button class="btn btn-ghost" id="refresh">Refresh</button></div>
      <div class="board">${Object.entries(COLS).map(([k, label]) => `<div class="col"><h3><span>${label}</span><span class="badge">${d.columns[k].length}</span></h3>
        ${d.columns[k].map((r) => `<div class="ticket" data-o="${r.order_id}"><div class="inline" style="justify-content:space-between"><b>${esc(r.order_no)}</b>${r.payment_method === 'cod' ? '<span class="badge warn">COD</span>' : ''}</div>
          <div>${esc(r.customer_name)} · ${esc(r.province_name || '')}</div><div class="muted small">${esc(r.courier_name || 'No courier')}${r.tracking_no ? ' · ' + esc(r.tracking_no) : ''}</div><div class="inline small">${badge(r.status || r.order_status)}<span class="muted">${money(r.total)}</span></div></div>`).join('') || '<p class="muted small">—</p>'}</div>`).join('')}</div>`;
    $('#refresh').onclick = load;
    $('#export')?.addEventListener('click', (e) => busy(e.target, () => download('/deliveries?export=csv', 'deliveries.csv')));
    $$('.ticket').forEach((tk) => tk.addEventListener('click', () => {
      const r = Object.values(d.columns).flat().find((x) => String(x.order_id) === tk.dataset.o);
      if (!edit) return openOrder(r.order_id, load);
      const b = modal.open(`Delivery · ${r.order_no}`, `<p>${esc(r.customer_name)} · ${esc(r.customer_phone || '')}<br><span class="muted">${esc(r.shipping_address || '')}</span></p>
        <form id="df" class="stack"><div class="form-grid"><div class="field"><label for="dc">Courier</label><select class="input" id="dc"><option value="">—</option>${d.couriers.map((c) => `<option value="${c.id}" ${c.id === r.courier_id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></div>
        <div class="field"><label for="dt">Tracking no.</label><input class="input" id="dt" value="${esc(r.tracking_no || '')}"></div>
        <div class="field"><label for="ds">Status</label><select class="input" id="ds">${['pending', 'picked_up', 'in_transit', 'delivered', 'failed', 'returned'].map((s) => `<option value="${s}" ${s === (r.status || 'pending') ? 'selected' : ''}>${s.replace('_', ' ')}</option>`).join('')}</select></div>
        <div class="field"><label for="dn">Note</label><input class="input" id="dn" value="${esc(r.note || '')}"></div></div>
        <div class="form-actions"><button type="button" class="btn btn-ghost" id="dOpen">Open order</button><button class="btn btn-primary">${t('Save')}</button></div></form>`);
      b.querySelector('#dOpen').onclick = () => openOrder(r.order_id, load);
      b.querySelector('#df').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
        await api(`/deliveries/${r.order_id}`, { method: 'PUT', body: { courier_id: b.querySelector('#dc').value || null, tracking_no: b.querySelector('#dt').value || null, status: b.querySelector('#ds').value, note: b.querySelector('#dn').value || null } });
        modal.close(); toast('Delivery updated'); load();
      }); };
    }));
  }
  await load();
}
