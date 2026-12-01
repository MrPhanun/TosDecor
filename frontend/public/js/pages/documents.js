/**
 * Numbered documents laid out for printing — "Download PDF" uses the browser's Save as PDF, which keeps Khmer text correct.
 * #/doc?type=invoice|receipt|packing-slip|delivery-note|purchase-order&id=…   #/doc?type=statement&seller=…&month=…   #/doc?type=label&variant=…
 */
import { $, esc, safeUrl } from '../core/dom.js';
import { api } from '../core/http.js';
import { t } from '../core/i18n.js';
import { money, riel, fdate, ftime } from '../core/format.js';
import { barcodeSvg } from '../core/codes.js';
import { shop } from '../core/store.js';

const TITLE = { invoice: 'Invoice', receipt: 'Receipt', 'packing-slip': 'Packing slip', 'delivery-note': 'Delivery note', 'purchase-order': 'Purchase order', statement: 'Commission statement', label: 'Shelf label' };
const TITLE_KM = { invoice: 'វិក្កយបត្រ', receipt: 'បង្កាន់ដៃ', 'packing-slip': 'បញ្ជីវេចខ្ចប់', 'delivery-note': 'លិខិតដឹកជញ្ជូន', 'purchase-order': 'បញ្ជាទិញ', statement: 'របាយការណ៍កម្រៃជើងសារ', label: 'ស្លាកតម្លៃ' };

const head = (type, number, date, s = shop()) => `<div class="doc-head">
  <div class="shop">${s.logo ? `<img src="${esc(safeUrl(s.logo))}" alt="" style="height:44px">` : ''}<strong>${esc(s.shop_name)}</strong><div>${esc(s.shop_name_km || '')}</div><div class="muted">${esc(s.shop_address || '')}<br>${esc(s.shop_phone || '')} · ${esc(s.shop_email || '')}</div></div>
  <div style="text-align:right"><h1>${esc(TITLE[type])}</h1><div class="festive" style="font-size:15px">${esc(TITLE_KM[type])}</div><div><b>${esc(number || '')}</b></div><div class="muted">${esc(date || '')}</div></div></div>`;

const tools = (extra = '') => `<div class="doc-tools noprint"><button class="btn btn-ghost" onclick="history.back()">← ${t('Back')}</button>${extra}<button class="btn btn-primary" id="printBtn">${t('Download PDF')} / ${t('Print')}</button></div>`;

function itemsTable(items, withPrice = true) {
  return `<div class="table-wrap"><table><thead><tr><th>#</th><th>Item</th><th>SKU</th><th class="num">Qty</th>${withPrice ? '<th class="num">Unit price</th><th class="num">Amount</th>' : '<th>✓</th>'}</tr></thead><tbody>
    ${items.map((i, n) => `<tr><td>${n + 1}</td><td><b>${esc(i.product_name)}</b><div class="muted">${esc(i.variant_name || '')}</div></td><td>${esc(i.sku || '')}</td><td class="num">${i.quantity}${i.returned_qty ? ` <span class="muted">(−${i.returned_qty})</span>` : ''}</td>
      ${withPrice ? `<td class="num">${money(i.unit_price)}${Number(i.list_price) > Number(i.unit_price) ? `<div class="strike small">${money(i.list_price)}</div>` : ''}</td><td class="num">${money(i.line_total)}</td>` : '<td>☐</td>'}</tr>`).join('')}
  </tbody></table></div>`;
}

function orderTotals(o) {
  const r = (l, v, c = '') => `<div class="${c}"><span>${l}</span><span>${v}</span></div>`;
  return `<div class="totals" style="margin-top:12px">${r('Subtotal', money(o.subtotal))}
    ${Number(o.promo_discount) ? r('Promotions', '−' + money(o.promo_discount)) : ''}${Number(o.coupon_discount) ? r(`Coupon ${esc(o.coupon_code)}`, '−' + money(o.coupon_discount)) : ''}
    ${Number(o.manual_discount) ? r('Discount', '−' + money(o.manual_discount)) : ''}${Number(o.points_discount) ? r(`Points (${o.points_used})`, '−' + money(o.points_discount)) : ''}
    ${Number(o.delivery_fee) ? r('Delivery', money(o.delivery_fee)) : ''}${Number(o.gift_wrap_fee) ? r('Gift wrap', money(o.gift_wrap_fee)) : ''}
    ${r(`Tax ${shop().tax_rate}%${shop().tax_included ? ' (included)' : ''}`, money(o.tax_amount))}
    ${r('<b>Total</b>', `<b>${money(o.total)}</b>`, 'grand')}${r('', riel(o.total), 'muted')}</div>`;
}

const party = (o) => `<div class="grid-2" style="margin-bottom:14px"><div><div class="muted">Customer</div><b>${esc(o.customer_name || 'Walk-in customer')}</b><div>${esc(o.customer_phone || '')}</div><div>${esc(o.shipping_address || '')}</div></div>
  <div><div class="muted">Order</div><b>${esc(o.order_no)}</b><div>${o.channel === 'pos' ? 'Walk-in (POS)' : 'Online'} · ${esc(String(o.payment_method || '').toUpperCase())}</div>${o.seller_name ? `<div>Seller: ${esc(o.seller_name)}</div>` : ''}</div></div>`;

export async function renderDoc(view, params) {
  const type = params.get('type');
  let html = '';
  if (type === 'statement') {
    const s = await api(`/commissions/${Number(params.get('seller'))}?month=${encodeURIComponent(params.get('month'))}`);
    html = `<div class="doc printable">${head('statement', s.month, `Printed ${ftime(new Date().toISOString())}`)}
      <div class="grid-2" style="margin-bottom:14px"><div><div class="muted">Seller</div><b>${esc(s.seller.name)}</b><div>${esc(s.seller.email || '')}</div></div><div><div class="muted">Rate</div><b>${s.rate}%</b> of sales (excluding delivery, after refunds)</div></div>
      <div class="table-wrap"><table><thead><tr><th>Order</th><th>Date</th><th>Channel</th><th>Customer</th><th class="num">Total</th><th class="num">Refunded</th><th class="num">Base</th><th class="num">Commission</th></tr></thead><tbody>
      ${s.lines.map((l) => `<tr><td>${esc(l.order_no)}</td><td>${fdate(l.delivered_at || l.created_at)}</td><td>${l.channel === 'pos' ? 'Walk-in' : 'Online'}</td><td>${esc(l.customer_name || '')}</td><td class="num">${money(l.total)}</td><td class="num">${l.refunded ? money(l.refunded) : '—'}</td><td class="num">${money(l.base)}</td><td class="num">${money(l.commission)}</td></tr>`).join('') || '<tr><td colspan="8" class="empty">No sales this month.</td></tr>'}
      </tbody></table></div><div class="totals" style="margin-top:12px"><div><span>Orders</span><span>${s.orders} (${s.pos_orders} walk-in, ${s.online_orders} online)</span></div><div><span>Commission base</span><span>${money(s.base)}</span></div><div class="grand"><span>Commission</span><span>${money(s.commission)}</span></div></div>
      <div class="grid-2" style="margin-top:40px"><div>Seller signature: ____________________</div><div>Manager signature: ____________________</div></div></div>`;
  } else if (type === 'label') {
    const l = await api(`/labels/${Number(params.get('variant'))}`);
    const copies = Math.min(30, Number(params.get('copies')) || 6);
    html = `<div class="printable label-sheet">${Array.from({ length: copies }, () => `<div class="shelf-label"><b>${esc(l.name)}</b><div class="km small">${esc(l.name_km || '')}</div><div class="small">${esc(l.variant)}</div>${barcodeSvg(l.barcode)}<div class="small">${esc(l.barcode)}</div><div style="font-size:20px;font-weight:800">${money(l.price)}</div><div class="small">${riel(l.price)}</div></div>`).join('')}</div>`;
  } else {
    const d = await api(`/documents/${encodeURIComponent(type)}/${Number(params.get('id'))}`);
    if (type === 'purchase-order') {
      const po = d.po;
      html = `<div class="doc printable">${head(type, po.po_number, `Ordered ${fdate(po.order_date)}${po.expected_date ? ' · expected ' + fdate(po.expected_date) : ''}`)}
        <div class="grid-2" style="margin-bottom:14px"><div><div class="muted">Supplier</div><b>${esc(po.supplier_name)}</b><div>${esc(po.contact_person || '')}</div><div>${esc(po.supplier_phone || '')} ${esc(po.supplier_email || '')}</div><div>${esc(po.supplier_address || '')}</div></div><div><div class="muted">Status</div><b>${esc(po.status)}</b>${po.notes ? `<div>${esc(po.notes)}</div>` : ''}</div></div>
        <div class="table-wrap"><table><thead><tr><th>#</th><th>Item</th><th>SKU</th><th class="num">Ordered</th><th class="num">Received</th><th class="num">Unit cost</th><th class="num">Amount</th></tr></thead><tbody>
        ${d.items.map((i, n) => `<tr><td>${n + 1}</td><td><b>${esc(i.product_name)}</b><div class="muted">${esc(i.variant_name)}</div></td><td>${esc(i.sku)}</td><td class="num">${i.quantity}</td><td class="num">${i.received_qty}</td><td class="num">${money(i.unit_cost)}</td><td class="num">${money(i.line_total)}</td></tr>`).join('')}
        </tbody></table></div><div class="totals" style="margin-top:12px"><div class="grand"><span>Total</span><span>${money(po.total)}</span></div><div><span>Paid</span><span>${money(po.paid_amount)}</span></div><div><span>Balance</span><span>${money(po.total - po.paid_amount)}</span></div></div>
        <div class="grid-2" style="margin-top:40px"><div>Prepared by: ____________________</div><div>Received by: ____________________</div></div></div>`;
    } else {
      const o = d.order;
      const inv = d.invoice;
      const paid = d.payments.filter((p) => p.status === 'paid');
      if (type === 'receipt') {
        html = `<div class="doc receipt-80 printable" style="text-align:center"><b style="font-size:16px">${esc(d.shop.shop_name)}</b><div>${esc(d.shop.shop_name_km || '')}</div><div class="small">${esc(d.shop.shop_address || '')}<br>${esc(d.shop.shop_phone || '')}</div>
          <hr class="divider"><div><b>${t('Receipt')} · បង្កាន់ដៃ</b></div><div class="small">${esc(inv?.invoice_no || '')} · ${esc(o.order_no)}<br>${ftime(o.created_at)}${o.seller_name ? ' · ' + esc(o.seller_name) : ''}</div><hr class="divider">
          <div style="text-align:left">${d.items.map((i) => `<div class="li" style="padding:4px 0"><span>${esc(i.product_name)} <span class="muted">${esc(i.variant_name || '')}</span><br>${i.quantity} × ${money(i.unit_price)}</span><b>${money(i.line_total)}</b></div>`).join('')}</div>
          <div style="text-align:left">${orderTotals(o)}</div><hr class="divider">
          <div style="text-align:left">${paid.map((p) => `<div class="li" style="padding:2px 0"><span>${esc(p.kind === 'refund' ? 'Refund ' : '')}${esc(p.method.toUpperCase())} ${esc(p.payment_no)}</span><span>${money(p.amount)}</span></div>`).join('')}${params.get('change') ? `<div class="li" style="padding:2px 0"><span>Cash given</span><span>${money(params.get('given'))}</span></div><div class="li" style="padding:2px 0"><b>Change</b><b>${money(params.get('change'))}</b></div>` : ''}</div>
          ${o.points_earned ? `<div class="small">+${o.points_earned} loyalty points</div>` : ''}
          <div class="foot"><span class="festive">${esc(d.shop.season?.greeting_km || 'សូមអរគុណ')}</span><br>Thank you! Exchange within 7 days with this receipt.</div></div>`;
      } else {
        const withPrice = type === 'invoice';
        html = `<div class="doc printable">${head(type, type === 'invoice' ? inv?.invoice_no : type === 'delivery-note' ? d.delivery?.delivery_no : o.order_no, ftime(type === 'invoice' ? inv?.issued_at : o.created_at))}
          ${party(o)}
          ${type === 'delivery-note' && d.delivery ? `<p><b>Courier:</b> ${esc(d.delivery.courier_name || '—')} ${d.delivery.tracking_no ? '· Tracking ' + esc(d.delivery.tracking_no) : ''} · <b>Fee:</b> ${money(d.delivery.fee)} ${o.payment_method === 'cod' && o.payment_status !== 'paid' ? `· <b>Collect cash: ${money(o.total)} (${riel(o.total)})</b>` : ''}</p>` : ''}
          ${o.gift_wrap ? `<div class="alert" style="margin-bottom:12px">🎁 <b>Gift wrap</b>${o.greeting_card !== 'none' ? ` · ${o.greeting_card === 'km' ? 'Khmer' : 'English'} greeting card: “${esc(o.greeting_message || '')}”` : ''}</div>` : ''}
          ${itemsTable(d.items, withPrice)}
          ${withPrice ? orderTotals(o) + `<p class="muted">Payment: ${paid.length ? paid.map((p) => `${esc(p.method.toUpperCase())} ${money(p.amount)} (${esc(p.payment_no)}${p.kind === 'refund' ? ', refund' : ''})`).join(', ') : esc(o.payment_status)}</p>` : ''}
          ${type !== 'invoice' ? '<div class="grid-2" style="margin-top:40px"><div>Packed / delivered by: ____________________</div><div>Received by (customer): ____________________</div></div>' : ''}
          <div class="foot"><span class="festive">${esc(d.shop.season?.greeting_km || 'សូមអរគុណ')}</span> · Thank you for shopping with ${esc(d.shop.shop_name)}!</div></div>`;
      }
    }
  }
  view.innerHTML = tools() + html;
  $('#printBtn').onclick = () => window.print();
}
