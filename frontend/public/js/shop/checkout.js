/** Cart, checkout (coupon, points, delivery by province, gift wrap + greeting card, payment) and the payment step. */
import { $, $$, esc, safeUrl } from '../core/dom.js';
import { api } from '../core/http.js';
import { t, L } from '../core/i18n.js';
import { money, riel, dual } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy, modal } from '../core/ui.js';
import { getUser, isClient, signedIn } from '../core/session.js';
import { shop, guestCart, saveGuestCart } from '../core/store.js';
import { drawQr } from '../core/codes.js';
import { setCartCount } from '../layout/shell.js';
import { RESOURCES } from '../config/resources.js';
import { openForm } from '../pages/resource-form.js';

function totalsHtml(q) {
  const row = (label, v, cls = '') => `<div class="${cls}"><span>${label}</span><span>${v}</span></div>`;
  return `<div class="totals">
    ${row(t('Subtotal'), money(q.subtotal))}
    ${q.promo_discount ? row(`${t('Promotions')}${q.bundles.length ? ` <span class="muted">(${q.bundles.map((b) => esc(b.name)).join(', ')})</span>` : ''}`, `−${money(q.promo_discount)}`, 'pos-num') : ''}
    ${q.coupon_discount ? row(`${t('Coupon')} ${esc(q.coupon?.code || '')}`, `−${money(q.coupon_discount)}`, 'pos-num') : ''}
    ${q.points_discount ? row(`${t('Loyalty points')} (${q.points_used})`, `−${money(q.points_discount)}`, 'pos-num') : ''}
    ${q.delivery_fee ? row(t('Delivery fee'), money(q.delivery_fee)) : ''}
    ${q.gift_wrap_fee ? row(t('Gift wrap'), money(q.gift_wrap_fee)) : ''}
    ${row(`${t('Tax')} ${q.tax_rate}% ${q.tax_included ? `(${t('incl.')})` : ''}`, money(q.tax_amount), 'muted')}
    ${row(t('Grand total'), `<span>${money(q.total)}<div class="khr" style="text-align:right">${riel(q.total)}</div></span>`, 'grand')}
  </div>`;
}

/* ---------------- cart ---------------- */
export async function renderCart(view) {
  if (!signedIn()) return guestCartView(view);
  const q = await api('/cart');
  paintCart(view, q);
}

function paintCart(view, q) {
  setCartCount(q.items.reduce((s, i) => s + i.quantity, 0));
  if (!q.items.length) {
    view.innerHTML = `<div class="card empty"><div style="font-size:42px">🏮</div><h2>${t('Your cart is empty.')}</h2><p><a class="btn btn-primary" href="#/specials">${t('Khmer New Year Specials')}</a></p></div>`;
    return;
  }
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Your cart')}</h1>
    <div class="cart-layout"><section class="card">${q.items.map((i) => `
      <div class="cart-line" data-v="${i.variant_id}">
        <a href="#/product?id=${i.product_id}"><img src="${esc(safeUrl(i.image) || '/favicon.svg')}" alt=""></a>
        <div><a href="#/product?id=${i.product_id}" style="color:inherit;text-decoration:none"><b>${esc(L(i, 'product_name'))}</b></a><div class="muted">${esc(i.variant_name)} · ${esc(i.sku)}</div>
          <div class="price" style="font-size:15px">${money(i.unit_price)}${i.unit_price < i.list_price ? `<span class="strike">${money(i.list_price)}</span> <span class="badge danger">${esc(i.promo || '')}</span>` : ''}</div>
          ${!i.available ? '<span class="badge danger">No longer for sale</span>' : i.quantity > i.stock ? `<span class="badge warn">${t('Only')} ${i.stock} ${t('left')}</span>` : ''}</div>
        <div style="display:grid;gap:6px;justify-items:end"><div class="qty"><button data-d="-1" aria-label="Less">−</button><input value="${i.quantity}" type="number" min="0" max="${i.stock}" aria-label="${t('Quantity')}"><button data-d="1" aria-label="More">+</button></div>
          <b>${money(i.line_total)}</b><button class="btn btn-ghost btn-sm" data-remove>${t('Delete')}</button></div>
      </div>`).join('')}</section>
      <aside class="card summary"><h3>${t('Total')}</h3>${totalsHtml(q)}
        <p class="muted small">${t('Delivery fee')}, ${t('Coupon').toLowerCase()} & ${t('Loyalty points').toLowerCase()} → ${t('Checkout')}</p>
        <a class="btn btn-primary btn-lg btn-block" href="#/checkout">${t('Checkout')} →</a>
        <a class="btn btn-ghost btn-block" style="margin-top:8px" href="#/shop">${t('Continue shopping')}</a></aside></div>`;
  const update = async (vid, qty) => paintCart(view, await api(`/cart/${vid}`, { method: 'PUT', body: { quantity: qty } }));
  $$('.cart-line', view).forEach((line) => {
    const vid = line.dataset.v;
    const input = line.querySelector('input');
    line.querySelectorAll('[data-d]').forEach((b) => b.addEventListener('click', () => busy(b, () => update(vid, Math.max(0, Number(input.value) + Number(b.dataset.d))))));
    input.addEventListener('change', () => busy(null, () => update(vid, Math.max(0, Number(input.value) || 0))));
    line.querySelector('[data-remove]').addEventListener('click', (e) => busy(e.target, () => update(vid, 0)));
  });
}

function guestCartView(view) {
  const items = guestCart();
  setCartCount(items.reduce((s, i) => s + i.quantity, 0));
  if (!items.length) { view.innerHTML = `<div class="card empty"><div style="font-size:42px">🏮</div><h2>${t('Your cart is empty.')}</h2><p><a class="btn btn-primary" href="#/specials">${t('Khmer New Year Specials')}</a></p></div>`; return; }
  const sub = items.reduce((s, i) => s + (i.price || 0) * i.quantity, 0);
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Your cart')}</h1><div class="cart-layout"><section class="card">${items.map((i, n) => `
    <div class="cart-line"><img src="${esc(safeUrl(i.image) || '/favicon.svg')}" alt=""><div><b>${esc(i.name || 'Item')}</b><div class="muted">${esc(i.variant || '')}</div><div class="price" style="font-size:15px">${money(i.price)}</div></div>
    <div style="display:grid;gap:6px;justify-items:end"><span>× ${i.quantity}</span><button class="btn btn-ghost btn-sm" data-n="${n}">${t('Delete')}</button></div></div>`).join('')}</section>
    <aside class="card summary"><h3>${t('Subtotal')}</h3><div class="totals"><div class="grand"><span>${t('Subtotal')}</span><span>${dual(sub)}</span></div></div>
    <p class="muted">${t('Sign in to continue')}: ${t('Track your orders and save addresses')}.</p>
    <a class="btn btn-primary btn-lg btn-block" href="/login.html?next=${encodeURIComponent('#/checkout')}">${t('Sign in')} → ${t('Checkout')}</a>
    <a class="btn btn-ghost btn-block" style="margin-top:8px" href="/login.html?register=1&next=${encodeURIComponent('#/checkout')}">${t('Create account')}</a></aside></div>`;
  $$('[data-n]', view).forEach((b) => b.addEventListener('click', () => { const it = guestCart(); it.splice(Number(b.dataset.n), 1); saveGuestCart(it); guestCartView(view); }));
}

/* ---------------- checkout ---------------- */
async function provinceOptions() {
  const provs = await api('/public/provinces');
  RESOURCES.addresses.fields.find((f) => f.k === 'province_id').o = [{ value: '', label: '— Select —' }, ...provs.map((p) => ({ value: p.id, label: `${L(p, 'name')} — ${money(p.fee)}` }))];
  return provs;
}

export async function renderCheckout(view) {
  if (!isClient()) { location.hash = '#/cart'; return; }
  const u = getUser();
  await provinceOptions();
  let addresses = (await api('/addresses?per_page=20')).data;
  const s = shop();
  const methods = s.payment_methods.filter((m) => m.is_online || m.code === 'cod');
  const state = { address_id: addresses.find((a) => a.is_default)?.id || addresses[0]?.id || null, payment_method: methods[0]?.code, coupon: '', points: 0, gift_wrap: false, greeting_card: 'none', greeting_message: '', note: '' };

  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Checkout')}</h1>
    ${u.verified ? '' : `<div class="alert warn" style="margin-bottom:14px">${t('Please verify your email or phone to place orders.')} <a href="#/profile">${t('Verify')} →</a></div>`}
    <div class="cart-layout"><div class="stack">
      <section class="card"><div class="card-head"><h3>1. ${t('Delivery address')}</h3><button class="btn btn-ghost btn-sm" id="addAddr">+ ${t('Add address')}</button></div><div class="choices" id="addrList"></div></section>
      <section class="card"><h3>2. ${t('Payment method')}</h3><div class="choices cols">${methods.map((m) => `<label class="choice"><input type="radio" name="pm" value="${esc(m.code)}" ${m.code === state.payment_method ? 'checked' : ''}><span><b>${esc(L(m, 'name'))}</b><div class="muted small">${{ khqr: 'Scan with any Bakong bank app', aba: 'ABA mobile / card', wing: 'Wing app', cod: 'Pay the courier in cash' }[m.code] || ''}</div></span></label>`).join('')}</div></section>
      <section class="card"><h3>3. ${t('Gift options')}</h3>
        <label class="check"><input type="checkbox" id="gift"> ${t('Gift wrap')} (+${money(s.gift_wrap_fee)})</label>
        <div id="giftBox" hidden style="margin-top:10px" class="stack"><div class="choices cols">
          ${[['none', t('No card')], ['km', t('Khmer card') + ' · កាតខ្មែរ'], ['en', t('English card')]].map(([v, l]) => `<label class="choice"><input type="radio" name="card" value="${v}" ${v === 'none' ? 'checked' : ''}><span>${l}</span></label>`).join('')}
        </div><div class="field" id="msgBox" hidden><label for="gmsg">${t('Your message')}</label><textarea class="input" id="gmsg" rows="2" maxlength="300" placeholder="សូមជូនពរឆ្នាំថ្មី សុខសប្បាយ… / Wishing you a happy New Year…"></textarea></div></div>
      </section>
      <section class="card"><h3>4. ${t('Note')}</h3><input class="input" id="note" maxlength="255" placeholder="Delivery instructions (optional)"></section>
    </div>
    <aside class="card summary"><h3>${t('Total')}</h3>
      <div class="inline" style="margin-bottom:8px"><input class="input" id="coupon" placeholder="${t('Coupon code')}" style="flex:1;text-transform:uppercase"><button class="btn btn-ghost" id="applyCoupon">${t('Apply')}</button></div>
      <div class="err" id="couponErr"></div>
      <div id="pointsBox"></div>
      <div id="items" class="small"></div>
      <div id="totals"></div>
      <button class="btn btn-primary btn-lg btn-block" id="place">${t('Place order')}</button>
      <p class="muted small" style="margin-top:8px">By placing the order you accept the <a href="#/page?type=terms">${t('Terms')}</a>.</p>
    </aside></div>`;

  const paintAddresses = () => {
    $('#addrList').innerHTML = addresses.map((a) => `<label class="choice"><input type="radio" name="addr" value="${a.id}" ${a.id === state.address_id ? 'checked' : ''}><span><b>${esc(a.label)}</b> · ${esc(a.recipient)} · ${esc(a.phone)}<div class="muted">${esc(a.address_line)}, ${esc(L(a, 'province_name'))}</div></span></label>`).join('') || `<p class="muted">${t('Add address')} ↑</p>`;
    $$('input[name=addr]').forEach((r) => r.addEventListener('change', () => { state.address_id = Number(r.value); quote(); }));
  };
  async function quote() {
    const p = new URLSearchParams();
    if (state.address_id) p.set('address_id', state.address_id);
    if (state.coupon) p.set('coupon', state.coupon);
    if (state.points) p.set('points', state.points);
    if (state.gift_wrap) p.set('gift_wrap', 1);
    const q = await api('/cart?' + p);
    if (!q.items.length) { location.hash = '#/cart'; return; }
    $('#couponErr').textContent = state.coupon && q.coupon_error ? q.coupon_error : '';
    if (state.coupon && q.coupon_error) state.coupon = '';        // a rejected code is not sent with the order
    $('#items').innerHTML = q.items.map((i) => `<div class="li"><span>${esc(L(i, 'product_name'))} <span class="muted">${esc(i.variant_name)} × ${i.quantity}</span></span><span>${money(i.line_total)}</span></div>`).join('');
    $('#totals').innerHTML = totalsHtml(q) + `<p class="muted small">${t('You will earn')} <b>${q.points_to_earn}</b> ${t('points')}.</p>`;
    $('#pointsBox').innerHTML = q.points_balance >= s.min_redeem_points
      ? `<label class="check" style="margin:6px 0 10px"><input type="checkbox" id="usePts" ${state.points ? 'checked' : ''}> ${t('Use points')}: ${q.points_balance} ${t('points')} (${t('worth')} ${money(q.points_balance * s.point_value)})</label>${q.points_error ? `<div class="err">${esc(q.points_error)}</div>` : ''}`
      : `<p class="muted small">${t('Loyalty points')}: ${q.points_balance} (redeem from ${s.min_redeem_points})</p>`;
    $('#usePts')?.addEventListener('change', (e) => { state.points = e.target.checked ? q.points_balance : 0; quote(); });
    $('#place').disabled = !state.address_id || !u.verified || q.items.some((i) => !i.available);
  }

  paintAddresses();
  $('#addAddr').onclick = () => openForm(RESOURCES.addresses, null, async (saved) => { addresses = (await api('/addresses?per_page=20')).data; state.address_id = saved.id; paintAddresses(); quote(); });
  $$('input[name=pm]').forEach((r) => r.addEventListener('change', () => { state.payment_method = r.value; }));
  $('#gift').onchange = (e) => { state.gift_wrap = e.target.checked; $('#giftBox').hidden = !e.target.checked; quote(); };
  $$('input[name=card]').forEach((r) => r.addEventListener('change', () => { state.greeting_card = r.value; $('#msgBox').hidden = r.value === 'none'; }));
  $('#applyCoupon').onclick = () => { state.coupon = $('#coupon').value.trim().toUpperCase(); quote(); };
  $('#coupon').onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); $('#applyCoupon').click(); } };
  $('#place').onclick = (e) => busy(e.currentTarget, async () => {
    const res = await api('/checkout', { method: 'POST', body: {
      address_id: state.address_id, payment_method: state.payment_method, coupon: state.coupon || null, points: state.points || null, gift_wrap: state.gift_wrap,
      greeting_card: state.gift_wrap ? state.greeting_card : 'none', greeting_message: state.gift_wrap && state.greeting_card !== 'none' ? $('#gmsg').value : null, note: $('#note').value || null,
    } });
    setCartCount(0);
    toast(t('Thank you for your order!'));
    location.hash = `#/order?id=${res.order.id}${res.payment.type !== 'cod' ? '&pay=1' : ''}`;
  });
  await quote();
}

/** KHQR code, or ABA / Wing reference; "I have paid" lets staff confirm */
export function showPayment(order, pay, onDone) {
  const body = modal.open(`${t('Payment method')}: ${pay.type.toUpperCase()}`, `
    <div class="stack" style="justify-items:center;text-align:center">
      <p>${t('Thank you for your order!')} <b>${esc(order.order_no)}</b></p>
      ${pay.type === 'khqr' ? `<div class="qr-box"><span class="khqr-head">KHQR</span><img id="qrImg" alt="KHQR"><b style="font-size:20px">${money(pay.amount)}</b><span class="muted">${riel(pay.amount)} · ${esc(pay.account || '')}</span></div><p class="muted">${t('Scan to pay with any Bakong / KHQR bank app')}</p>`
        : `<div class="card" style="width:100%"><dl class="kv"><dt>Pay to</dt><dd>${esc(pay.merchant)}</dd><dt>Amount</dt><dd>${dual(pay.amount)}</dd><dt>Reference</dt><dd><code>${esc(pay.reference)}</code></dd></dl></div>
           <p class="muted">${pay.connected ? 'You will be redirected to the payment page.' : `Open your ${pay.type.toUpperCase()} app, pay the amount with the reference, then press “${t('I have paid')}”.`}</p>`}
      <div class="field" style="width:100%"><label for="payRef">Transaction ID (optional)</label><input class="input" id="payRef" maxlength="80"></div>
      <div class="form-actions" style="width:100%;justify-content:center"><button class="btn btn-ghost" id="payLater">${t('Pay later')}</button><button class="btn btn-primary" id="paid">${icon('check', 18)} ${t('I have paid')}</button></div>
    </div>`);
  if (pay.type === 'khqr') drawQr(body.querySelector('#qrImg'), pay.qr).catch((e) => toast(e.message, true));
  body.querySelector('#payLater').onclick = modal.close;
  body.querySelector('#paid').onclick = (e) => busy(e.currentTarget, async () => {
    await api(`/my/orders/${order.id}/paid`, { method: 'POST', body: { reference: body.querySelector('#payRef').value || null } });
    modal.close();
    toast('Thank you! The shop will confirm your payment shortly.');
    onDone?.();
  });
}
