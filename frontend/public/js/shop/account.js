/** Client account: my orders + tracking, cancellation, returns, reviews, wishlist, loyalty, addresses, help pages. */
import { $, $$, esc, safeUrl } from '../core/dom.js';
import { api, upload } from '../core/http.js';
import { t, L } from '../core/i18n.js';
import { money, riel, dual, badge, fdate, ftime } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy, modal, askReason } from '../core/ui.js';
import { RESOURCES } from '../config/resources.js';
import { renderList } from '../pages/resource-list.js';
import { grid } from './catalog.js';
import { showPayment } from './checkout.js';
import { setCartCount } from '../layout/shell.js';

const STEP = { placed: 'Placed', accepted: 'Accepted', packed: 'Packed', shipped: 'Shipped', delivered: 'Delivered', cancelled: 'Cancelled' };

/* ---------------- my orders ---------------- */
export async function renderMyOrders(view, params) {
  if (params.get('open')) { location.replace(`#/order?id=${params.get('open')}`); return; }
  let status = '';
  let page = 1;
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('My orders')}</h1>
    <div class="tabs" id="tabs">${[['', 'All'], ['pending', 'Placed'], ['accepted', 'Accepted'], ['shipped', 'Shipped'], ['delivered', 'Delivered'], ['cancelled', 'Cancelled']].map(([v, l], i) => `<button class="tab ${i ? '' : 'active'}" data-v="${v}">${t(l)}</button>`).join('')}</div>
    <div id="list" class="stack"></div><div class="pager" id="pager"></div>`;
  async function load() {
    const res = await api(`/my/orders?page=${page}${status ? '&status=' + status : ''}`);
    $('#list').innerHTML = res.data.map((o) => `<a class="card order-card" href="#/order?id=${o.id}" style="color:inherit;text-decoration:none">
        <img src="${esc(safeUrl(o.image) || '/favicon.svg')}" alt=""><div><b>${esc(o.order_no)}</b> ${badge(o.status)} ${o.payment_status !== 'paid' && !['cancelled', 'returned'].includes(o.status) ? badge(o.payment_status) : ''}
        <div class="muted">${ftime(o.created_at)} · ${o.item_count} item(s) · ${o.channel === 'pos' ? 'in store' : esc(String(o.payment_method).toUpperCase())}</div></div><div class="right"><b>${money(o.total)}</b><div class="khr">${riel(o.total)}</div></div></a>`).join('')
      || `<div class="card empty">${t('Nothing here yet.')} <a href="#/specials">${t('Khmer New Year Specials')} →</a></div>`;
    $('#pager').innerHTML = res.last_page > 1 ? `<span></span><div><button class="btn btn-ghost btn-sm" id="prev" ${page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>` : '';
    $('#prev')?.addEventListener('click', () => { page--; load(); });
    $('#next')?.addEventListener('click', () => { page++; load(); });
  }
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b)); status = b.dataset.v; page = 1; load(); };
  await load();
}

/* ---------------- order detail / tracking ---------------- */
export async function renderOrder(view, params) {
  const id = Number(params.get('id'));
  const d = await api(`/my/orders/${id}`);
  const o = d.order;
  const steps = o.status === 'cancelled' ? d.timeline : ['placed', 'accepted', 'packed', 'shipped', 'delivered'].map((s) => d.timeline.find((x) => x.status === s) || { status: s, at: null });
  const lastDone = [...steps].reverse().find((s) => s.at)?.status;
  const delivered = ['delivered', 'completed'].includes(o.status);
  const paidPending = d.payments.some((p) => p.status === 'pending' && p.reference);

  view.innerHTML = `
    <a href="#/my-orders" class="muted">← ${t('My orders')}</a>
    <div class="card-head" style="margin:10px 0 14px"><h1>${t('Order')} ${esc(o.order_no)}</h1><div class="inline">${badge(o.status)} ${badge(o.payment_status)}</div></div>
    ${d.payment_info && d.payment_info.type !== 'cod' && o.payment_status !== 'paid' ? `<div class="alert ${paidPending ? '' : 'warn'}" style="margin-bottom:14px">${paidPending ? 'We received your payment confirmation — the shop is checking it.' : `Waiting for your ${esc(String(o.payment_method).toUpperCase())} payment of <b>${money(o.total)}</b>.`} ${paidPending ? '' : `<button class="btn btn-primary btn-sm" id="payNow">Pay now</button>`}</div>` : ''}
    <div class="cart-layout">
      <div class="stack">
        <section class="card"><h3>${t('Track order')}</h3><ol class="timeline">${steps.map((s) => `<li class="${s.status === 'cancelled' ? 'cancel' : s.status === lastDone && !delivered ? 'now' : s.at ? 'done' : ''}"><span class="dot">${s.at ? icon(s.status === 'cancelled' ? 'x' : 'check', 14) : ''}</span><div><b>${t(STEP[s.status] || s.status)}</b><div class="muted">${s.at ? ftime(s.at) : '—'}</div></div></li>`).join('')}</ol>
          ${d.delivery ? `<div class="card" style="box-shadow:none;background:var(--surface-2)"><b>${icon('truck', 16)} ${esc(d.delivery.courier_name || 'Courier')}</b> ${badge(d.delivery.status)}<div class="muted">${d.delivery.tracking_no ? `Tracking ${esc(d.delivery.tracking_no)}` : ''} ${d.delivery.tracking_link ? `<a href="${esc(safeUrl(d.delivery.tracking_link))}" target="_blank" rel="noopener">${t('Track order')} ↗</a>` : ''} ${d.delivery.courier_phone ? '· ☎ ' + esc(d.delivery.courier_phone) : ''}</div></div>` : ''}
          ${o.cancel_reason ? `<p class="muted">${t('Reason')}: ${esc(o.cancel_reason)}</p>` : ''}
        </section>
        <section class="card"><h3>Items</h3>${d.items.map((i) => `<div class="cart-line"><img src="${esc(safeUrl(i.image) || '/favicon.svg')}" alt=""><div><b>${esc(i.product_name)}</b><div class="muted">${esc(i.variant_name || '')} · ${money(i.unit_price)} × ${i.quantity}${i.returned_qty ? ` · ${i.returned_qty} returned` : ''}</div></div>
          <div style="display:grid;gap:6px;justify-items:end"><b>${money(i.line_total)}</b>${delivered && i.product_id ? `${d.reviewed.includes(i.product_id) ? '<span class="badge ok">Reviewed</span>' : `<button class="btn btn-ghost btn-sm" data-review="${i.product_id}" data-name="${esc(i.product_name)}">★ ${t('Write a review')}</button>`}${i.quantity > i.returned_qty ? `<button class="btn btn-ghost btn-sm" data-return="${i.id}" data-max="${i.quantity - i.returned_qty}" data-name="${esc(i.product_name)}">${t('Request return')}</button>` : ''}` : ''}</div></div>`).join('')}</section>
        ${d.returns.length ? `<section class="card"><h3>${t('Returns')}</h3>${d.returns.map((r) => `<div class="li"><span>${esc(r.return_no)} · ${esc(r.kind)} · ${esc(r.reason)}${r.staff_note ? `<div class="muted">${esc(r.staff_note)}</div>` : ''}</span>${badge(r.status)}</div>`).join('')}</section>` : ''}
      </div>
      <aside class="stack summary">
        <section class="card"><h3>${t('Total')}</h3><div class="totals">
          <div><span>${t('Subtotal')}</span><span>${money(o.subtotal)}</span></div>
          ${Number(o.promo_discount) ? `<div class="pos-num"><span>${t('Promotions')}</span><span>−${money(o.promo_discount)}</span></div>` : ''}
          ${Number(o.coupon_discount) ? `<div class="pos-num"><span>${t('Coupon')} ${esc(o.coupon_code)}</span><span>−${money(o.coupon_discount)}</span></div>` : ''}
          ${Number(o.points_discount) ? `<div class="pos-num"><span>${t('Loyalty points')} (${o.points_used})</span><span>−${money(o.points_discount)}</span></div>` : ''}
          ${Number(o.delivery_fee) ? `<div><span>${t('Delivery fee')}</span><span>${money(o.delivery_fee)}</span></div>` : ''}
          ${Number(o.gift_wrap_fee) ? `<div><span>${t('Gift wrap')}</span><span>${money(o.gift_wrap_fee)}</span></div>` : ''}
          <div class="muted"><span>${t('Tax')}</span><span>${money(o.tax_amount)}</span></div>
          <div class="grand"><span>${t('Grand total')}</span><span>${dual(o.total)}</span></div></div>
          ${o.points_earned ? `<p class="muted small">+${o.points_earned} ${t('points')} earned</p>` : ''}</section>
        <section class="card"><dl class="kv"><dt>${t('Date')}</dt><dd>${ftime(o.created_at)}</dd>${o.shipping_address ? `<dt>${t('Delivery')}</dt><dd>${esc(o.customer_name)}, ${esc(o.customer_phone)}<br>${esc(o.shipping_address)}</dd>` : ''}
          <dt>${t('Payment method')}</dt><dd>${esc(String(o.payment_method || '').toUpperCase())}</dd>${o.gift_wrap ? `<dt>${t('Gift wrap')}</dt><dd>${o.greeting_card !== 'none' ? `${o.greeting_card === 'km' ? 'Khmer' : 'English'} card: “${esc(o.greeting_message || '')}”` : 'Yes'}</dd>` : ''}</dl></section>
        <section class="card stack" style="gap:8px">
          <a class="btn btn-ghost btn-block" href="#/doc?type=invoice&id=${o.id}">${icon('file', 18)} ${t('Invoice')} (PDF)</a>
          <button class="btn btn-ghost btn-block" id="reorder">${icon('refresh', 18)} ${t('Reorder')}</button>
          ${['pending', 'accepted', 'packed'].includes(o.status) ? `<button class="btn btn-danger btn-block" id="cancel">${t('Cancel order')}</button>` : ''}
          <a class="btn btn-ghost btn-block" href="#/chat">${icon('chat', 18)} ${t('Chat with us')}</a>
        </section>
      </aside>
    </div>`;

  const reload = () => renderOrder(view, params);
  $('#payNow')?.addEventListener('click', () => showPayment(o, d.payment_info, reload));
  if (params.get('pay') && d.payment_info && d.payment_info.type !== 'cod' && o.payment_status !== 'paid' && !paidPending) {
    history.replaceState(null, '', `#/order?id=${id}`);
    showPayment(o, d.payment_info, reload);
  }
  $('#reorder').onclick = (e) => busy(e.currentTarget, async () => { const r = await api(`/my/orders/${id}/reorder`, { method: 'POST' }); setCartCount(r.count); toast(`${r.added} item(s) added to your cart`); location.hash = '#/cart'; });
  $('#cancel')?.addEventListener('click', async () => {
    const why = await askReason(t('Cancel order') + ' ' + o.order_no, { danger: true, okLabel: t('Cancel order'), placeholder: 'Ordered by mistake, changed my mind…' });
    if (why === null) return;
    try { const r = await api(`/my/orders/${id}/cancel`, { method: 'POST', body: { reason: why } }); toast(r.message); reload(); } catch (err) { toast(err.message, true); }
  });
  $$('[data-review]').forEach((b) => b.addEventListener('click', () => reviewForm(Number(b.dataset.review), b.dataset.name, reload)));
  $$('[data-return]').forEach((b) => b.addEventListener('click', () => returnForm(id, Number(b.dataset.return), Number(b.dataset.max), b.dataset.name, reload)));
}

function photoField() {
  return `<div class="field"><label>${t('Photo')}</label><div class="inline"><img id="ph" class="thumb" hidden style="width:64px;height:64px"><input type="file" id="phFile" accept="image/*"><input type="hidden" id="phPath"><span class="muted" id="phState"></span></div></div>`;
}
function bindPhoto(body) {
  body.querySelector('#phFile').onchange = async (e) => {
    const f = e.target.files[0]; if (!f) return;
    body.querySelector('#phState').textContent = 'Uploading…';
    try { const { path } = await upload(f); body.querySelector('#phPath').value = path; Object.assign(body.querySelector('#ph'), { src: path, hidden: false }); body.querySelector('#phState').textContent = ''; } catch (err) { body.querySelector('#phState').textContent = ''; toast(err.message, true); }
  };
}

function reviewForm(productId, name, done) {
  const body = modal.open(`${t('Write a review')}: ${name}`, `<form id="rv" class="stack">
    <div class="field"><label>${t('Rating')}</label><div class="chips" id="stars">${[5, 4, 3, 2, 1].map((n) => `<label class="chip"><input type="radio" name="rating" value="${n}" ${n === 5 ? 'checked' : ''} style="display:none">${'★'.repeat(n)}</label>`).join('')}</div></div>
    <div class="field"><label for="cm">Comment</label><textarea class="input" id="cm" rows="3" maxlength="2000"></textarea></div>${photoField()}
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="x">${t('Cancel')}</button><button class="btn btn-primary">${t('Send')}</button></div></form>`);
  const paint = () => $$('#stars .chip', body).forEach((c) => c.classList.toggle('active', c.querySelector('input').checked));
  $$('#stars input', body).forEach((i) => i.addEventListener('change', paint)); paint();
  bindPhoto(body);
  body.querySelector('#x').onclick = modal.close;
  body.querySelector('#rv').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    await api('/reviews', { method: 'POST', body: { product_id: productId, rating: Number(body.querySelector('input[name=rating]:checked').value), comment: body.querySelector('#cm').value || null, photo: body.querySelector('#phPath').value || null } });
    modal.close(); toast('Thank you for your review!'); done();
  }); };
}

function returnForm(orderId, itemId, max, name, done) {
  const body = modal.open(`${t('Request return')}: ${name}`, `<form id="rt" class="stack">
    <div class="field"><label for="rq">${t('Quantity')}</label><input class="input" id="rq" type="number" min="1" max="${max}" value="1"></div>
    <div class="field"><label for="rr">${t('Reason')} *</label><textarea class="input" id="rr" rows="2" maxlength="255" required placeholder="Damaged on arrival, wrong colour…"></textarea></div>${photoField()}
    <p class="muted small">Returns are accepted within 7 days of delivery. The refund is paid after the shop receives the item.</p>
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="x">${t('Cancel')}</button><button class="btn btn-primary">${t('Send')}</button></div></form>`);
  bindPhoto(body);
  body.querySelector('#x').onclick = modal.close;
  body.querySelector('#rt').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    const r = await api(`/my/orders/${orderId}/return`, { method: 'POST', body: { order_item_id: itemId, quantity: Number(body.querySelector('#rq').value), reason: body.querySelector('#rr').value, photo: body.querySelector('#phPath').value || null } });
    modal.close(); toast(`Return request ${r.return_no} sent`); done();
  }); };
}

/* ---------------- wishlist / returns / loyalty / addresses ---------------- */
export async function renderWishlist(view) {
  const w = await api('/wishlist');
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Wishlist')}</h1><div id="g"></div>`;
  if (!w.items.length) { $('#g').innerHTML = `<div class="card empty">${t('Your wishlist is empty.')} <a href="#/specials">${t('Khmer New Year Specials')} →</a></div>`; return; }
  await grid($('#g'), w.items);
}

export async function renderMyReturns(view) {
  const res = await api('/my/returns');
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('My returns')}</h1>
    <div class="table-wrap"><table class="responsive"><thead><tr><th>${t('Date')}</th><th>Request</th><th>${t('Order')}</th><th>Item</th><th>${t('Reason')}</th><th>${t('Status')}</th><th class="num">Refund</th></tr></thead><tbody>
    ${res.data.map((r) => `<tr><td data-label="${t('Date')}">${fdate(r.created_at)}</td><td data-label="Request">${esc(r.return_no)} ${badge(r.kind, { return: 'gold', cancel: 'warn' })}</td><td data-label="${t('Order')}"><a href="#/order?id=${r.order_id}">${esc(r.order_no)}</a></td>
      <td data-label="Item">${esc(r.product_name ? `${r.product_name} × ${r.quantity}` : 'Whole order')}</td><td data-label="${t('Reason')}">${esc(r.reason)}${r.staff_note ? `<div class="muted">${esc(r.staff_note)}</div>` : ''}</td><td data-label="${t('Status')}">${badge(r.kind === 'cancel' && r.status === 'received' ? 'approved' : r.status)}</td><td class="num" data-label="Refund">${Number(r.refund_amount) ? money(r.refund_amount) : '—'}</td></tr>`).join('') || `<tr><td colspan="7" class="empty">${t('Nothing here yet.')}</td></tr>`}
    </tbody></table></div>`;
}

export async function renderLoyalty(view) {
  const l = await api('/my/loyalty');
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Loyalty points')}</h1>
    <div class="cards"><div class="card stat"><div class="ic">${icon('award')}</div><div class="num">${l.balance}</div><div class="lbl">${t('Balance')} · ${t('worth')} ${money(l.value)}</div></div>
      <div class="card stat"><div class="ic">${icon('trend')}</div><div class="num">${l.earned}</div><div class="lbl">Points earned so far</div></div>
      <div class="card"><b>How it works</b><p class="muted" style="margin:6px 0 0">Earn ${l.points_per_dollar} point for every $1 when your order is delivered. Redeem from ${l.min_redeem} points at checkout: 1 point = ${money(l.point_value)}.</p></div></div>
    <h3 style="margin:10px 0">${t('History')}</h3><div id="hist"></div>`;
  await renderList($('#hist'), RESOURCES.loyalty);
}

export async function renderAddresses(view) {
  const provs = await api('/public/provinces');
  RESOURCES.addresses.fields.find((f) => f.k === 'province_id').o = [{ value: '', label: '— Select —' }, ...provs.map((p) => ({ value: p.id, label: `${L(p, 'name')} — delivery ${money(p.fee)}` }))];
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('My addresses')}</h1><div id="al"></div>`;
  await renderList($('#al'), RESOURCES.addresses);
}

export async function renderPage(view, params) {
  const type = params.get('type') || 'faq';
  const rows = await api('/public/pages?type=' + encodeURIComponent(type));
  const title = { faq: t('FAQ'), terms: t('Terms'), policy: t('Policies') }[type] || type;
  view.innerHTML = `<div class="page-doc"><h1 style="margin-bottom:14px">${esc(title)}</h1>
    ${type === 'faq' ? rows.map((r) => `<details><summary>${esc(L(r, 'title'))}</summary><p>${esc(L(r, 'body'))}</p></details>`).join('') : rows.map((r) => `<section class="card" style="margin-bottom:14px"><h3>${esc(L(r, 'title'))}</h3><p>${esc(L(r, 'body'))}</p></section>`).join('')}
    ${rows.length ? '' : `<p class="muted">${t('Nothing here yet.')}</p>`}</div>`;
}
