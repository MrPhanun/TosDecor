/** POS for walk-in sales: scan a barcode (or search), discount, split payment (cash + QR), change, receipt. */
import { $, $$, esc, safeUrl, debounce } from '../core/dom.js';
import { api } from '../core/http.js';
import { money, riel } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy, modal } from '../core/ui.js';
import { shop } from '../core/store.js';
import { drawQr } from '../core/codes.js';

export async function renderPos(view) {
  const cart = [];            // { id, name, variant, sku, price, list_price, stock, image, quantity }
  const methods = shop().payment_methods.filter((m) => m.pos);
  let payments = [{ method: 'cash', amount: '' }];
  let quote = null;

  view.innerHTML = `<div class="pos">
    <section class="stack">
      <form class="pos-scan" id="scan"><input class="input" id="code" placeholder="Scan barcode or type SKU, then Enter" autocomplete="off" autofocus aria-label="Barcode"><button class="btn btn-primary">${icon('scan', 18)} Add</button></form>
      <input class="input" id="find" type="search" placeholder="…or search products by name" aria-label="Search products">
      <div class="pos-results" id="results"></div>
    </section>
    <aside class="card pos-cart">
      <div class="card-head"><h3>Current sale</h3><button class="btn btn-ghost btn-sm" id="clear">Clear</button></div>
      <div id="lines"></div>
      <div class="form-grid" style="margin-top:10px">
        <div class="field"><label for="dtype">Discount</label><div class="inline" style="flex-wrap:nowrap"><select class="input" id="dtype" style="max-width:90px"><option value="amount">$</option><option value="percent">%</option></select><input class="input" id="dval" type="number" min="0" step="0.01" placeholder="0"></div></div>
        <div class="field"><label for="coupon">Coupon</label><input class="input" id="coupon" style="text-transform:uppercase"></div>
        <div class="field full"><label for="cphone">Customer phone (loyalty points)</label><input class="input" id="cphone" inputmode="tel" placeholder="Optional"><span class="help" id="cust"></span></div>
      </div>
      <div id="totals"></div>
      <div id="pays"></div>
      <button type="button" class="btn btn-ghost btn-sm" id="addPay">+ Split payment</button>
      <div class="field" style="margin-top:10px"><label for="given">Cash given by customer</label><input class="input" id="given" type="number" min="0" step="0.01"><span class="help" id="change"></span></div>
      <button class="btn btn-primary btn-lg btn-block" id="pay" style="margin-top:12px" disabled>Complete sale</button>
    </aside></div>`;

  const add = (v) => {
    const line = cart.find((l) => l.id === v.id);
    if ((line?.quantity || 0) + 1 > v.stock) return toast(`Only ${v.stock} of ${v.name} in stock.`, true);
    if (line) line.quantity++; else cart.push({ ...v, quantity: 1 });
    refresh();
  };

  async function refresh() {
    $('#lines').innerHTML = cart.map((l, i) => `<div class="pos-line"><div><b>${esc(l.name)}</b><div class="muted small">${esc(l.variant)} · ${esc(l.sku)} · ${money(l.price)}</div></div>
      <div class="qty"><button data-q="${i}" data-d="-1" aria-label="Less">−</button><input data-i="${i}" value="${l.quantity}" type="number" min="1" max="${l.stock}" aria-label="Quantity"><button data-q="${i}" data-d="1" aria-label="More">+</button></div><b>${money(l.price * l.quantity)}</b></div>`).join('') || '<p class="muted">Scan an item to start.</p>';
    $$('[data-q]').forEach((b) => b.addEventListener('click', () => { const l = cart[b.dataset.q]; l.quantity = Math.min(l.stock, l.quantity + Number(b.dataset.d)); if (l.quantity < 1) cart.splice(b.dataset.q, 1); refresh(); }));
    $$('#lines input').forEach((inp) => inp.addEventListener('change', () => { const l = cart[inp.dataset.i]; l.quantity = Math.max(0, Math.min(l.stock, Number(inp.value) || 0)); if (!l.quantity) cart.splice(inp.dataset.i, 1); refresh(); }));
    if (!cart.length) { quote = null; $('#totals').innerHTML = ''; $('#pay').disabled = true; paintPays(); return; }
    try {
      quote = await api('/pos/preview', { method: 'POST', body: body() });
      $('#cust').textContent = quote.customer ? `✓ ${quote.customer.name} · ${quote.customer.points} points` : ($('#cphone').value ? 'No customer account with this phone — the sale is recorded as walk-in.' : '');
      $('#totals').innerHTML = `<div class="totals"><div><span>Subtotal</span><span>${money(quote.subtotal)}</span></div>
        ${quote.promo_discount ? `<div class="pos-num"><span>Promotions</span><span>−${money(quote.promo_discount)}</span></div>` : ''}${quote.coupon_discount ? `<div class="pos-num"><span>Coupon</span><span>−${money(quote.coupon_discount)}</span></div>` : ''}
        ${quote.coupon_error && $('#coupon').value ? `<div class="err">${esc(quote.coupon_error)}</div>` : ''}${quote.manual_discount ? `<div class="pos-num"><span>Discount</span><span>−${money(quote.manual_discount)}</span></div>` : ''}
        <div class="muted"><span>Tax ${quote.tax_rate}%${quote.tax_included ? ' incl.' : ''}</span><span>${money(quote.tax_amount)}</span></div>
        <div class="grand"><span>Total</span><span>${money(quote.total)}<div class="khr" style="text-align:right">${riel(quote.total)}</div></span></div></div>`;
      if (payments.length === 1) payments[0].amount = quote.total;
      paintPays();
      $('#pay').disabled = false;
    } catch (err) { toast(err.message, true); }
  }

  const body = () => ({ items: cart.map((l) => ({ variant_id: l.id, quantity: l.quantity })), discount_type: $('#dtype').value, discount_value: Number($('#dval').value) || 0,
    coupon: $('#coupon').value.trim() || null, customer_phone: $('#cphone').value.trim() || null });

  function paintPays() {
    $('#pays').innerHTML = payments.map((p, i) => `<div class="pay-row"><select class="input" data-pm="${i}">${methods.map((m) => `<option value="${m.code}" ${m.code === p.method ? 'selected' : ''}>${esc(m.name)}</option>`).join('')}</select>
      <input class="input" data-pa="${i}" type="number" step="0.01" min="0" value="${p.amount === '' ? '' : Number(p.amount).toFixed(2)}" aria-label="Amount">
      ${p.method === 'cash' ? (payments.length > 1 ? `<button type="button" class="btn btn-danger btn-sm" data-pr="${i}">×</button>` : '<span></span>') : `<button type="button" class="btn btn-gold btn-sm" data-qr="${i}">QR</button>`}</div>`).join('');
    $$('[data-pm]').forEach((s) => s.addEventListener('change', () => { payments[s.dataset.pm].method = s.value; paintPays(); }));
    $$('[data-pa]').forEach((s) => s.addEventListener('input', () => { payments[s.dataset.pa].amount = s.value; changeHint(); }));
    $$('[data-pr]').forEach((b) => b.addEventListener('click', () => { payments.splice(b.dataset.pr, 1); paintPays(); }));
    $$('[data-qr]').forEach((b) => b.addEventListener('click', () => showQr(Number(payments[b.dataset.qr].amount) || quote?.total || 0)));
    changeHint();
  }
  function changeHint() {
    if (!quote) { $('#change').textContent = ''; return; }
    const nonCash = payments.filter((p) => p.method !== 'cash').reduce((s, p) => s + Number(p.amount || 0), 0);
    const cashDue = Math.max(0, quote.total - nonCash);
    const given = Number($('#given').value || 0);
    $('#change').innerHTML = payments.some((p) => p.method === 'cash') ? `Cash due ${money(cashDue)} (${riel(cashDue)})${given ? ` · <b>Change ${money(Math.max(0, given - cashDue))}</b> (${riel(Math.max(0, given - cashDue))})` : ''}` : '';
  }
  async function showQr(amount) {
    const { qr } = await api('/pos/khqr', { method: 'POST', body: { amount } });
    const b = modal.open('Customer scans to pay', `<div class="stack" style="justify-items:center"><div class="qr-box"><span class="khqr-head">KHQR</span><img id="qrImg" alt="KHQR"><b style="font-size:22px">${money(amount)}</b><span class="muted">${riel(amount)}</span></div><p class="muted">Check the payment arrived in the shop's bank app, then complete the sale.</p><button class="btn btn-primary" id="ok">Done</button></div>`);
    drawQr(b.querySelector('#qrImg'), qr).catch((e) => toast(e.message, true));
    b.querySelector('#ok').onclick = modal.close;
  }

  $('#scan').onsubmit = (e) => { e.preventDefault(); const code = $('#code').value.trim(); if (!code) return; busy(null, async () => { add(await api('/pos/lookup?code=' + encodeURIComponent(code))); $('#code').value = ''; $('#code').focus(); }); };
  $('#find').oninput = debounce(async (e) => {
    const q = e.target.value.trim();
    if (q.length < 2) { $('#results').innerHTML = ''; return; }
    const rows = await api('/variants?sellable=1&q=' + encodeURIComponent(q));
    $('#results').innerHTML = rows.map((r, i) => `<button class="pos-tile" data-r="${i}" ${r.stock < 1 ? 'disabled' : ''}><img src="${esc(safeUrl(r.image) || '/favicon.svg')}" alt=""><b>${esc(r.name)}</b><span class="muted small">${esc(r.variant)}</span><span><b>${money(r.price)}</b> <span class="muted small">· ${r.stock} left</span></span></button>`).join('') || '<p class="muted">No match.</p>';
    $$('[data-r]').forEach((b) => b.addEventListener('click', () => add(rows[b.dataset.r])));
  }, 250);
  ['dtype', 'dval', 'coupon', 'cphone'].forEach((id) => $('#' + id).addEventListener('change', refresh));
  $('#given').oninput = changeHint;
  $('#addPay').onclick = () => { if (payments.length >= 3) return; payments.push({ method: methods.find((m) => m.code !== 'cash')?.code || 'khqr', amount: '' }); paintPays(); };
  $('#clear').onclick = () => { cart.length = 0; payments = [{ method: 'cash', amount: '' }]; $('#dval').value = $('#coupon').value = $('#cphone').value = $('#given').value = ''; refresh(); };
  $('#pay').onclick = (e) => busy(e.currentTarget, async () => {
    const given = Number($('#given').value || 0);
    const res = await api('/pos/checkout', { method: 'POST', body: { ...body(), payments: payments.map((p) => ({ method: p.method, amount: Number(p.amount || 0) })), cash_given: given || null } });
    toast(`Sale ${res.order.order_no} completed${res.change ? ` — change ${money(res.change)}` : ''}`);
    location.hash = `#/doc?type=receipt&id=${res.order.id}${res.change ? `&change=${res.change}&given=${res.cash_given}` : ''}`;
  });
  paintPays();
  refresh();
}
