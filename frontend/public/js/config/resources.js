/**
 * Generic list / form screens, declared as data (rendered by pages/resource-list.js).
 *   cols   : [header, row => html, { sort, cls }]
 *   fields : form inputs (see pages/resource-form.js)
 *   module : permission module (defaults to endpoint)
 */
import { esc, safeUrl } from '../core/dom.js';
import { api } from '../core/http.js';
import { badge, money, fdate, ftime, options, stars } from '../core/format.js';
import { askReason, modal, toast } from '../core/ui.js';
import { can } from '../core/session.js';
import { t, L } from '../core/i18n.js';

const strong = (v) => `<strong>${esc(v ?? '')}</strong>`;
const two = (a, b) => `${esc(a ?? '')}${b ? `<div class="muted">${esc(b)}</div>` : ''}`;
const yes = (v) => (Number(v) ? badge('yes', { yes: 'ok' }) : badge('no', { no: '' }));
const img = (src) => (src ? `<img class="thumb" src="${esc(safeUrl(src))}" alt="">` : '<span class="thumb"></span>');
const signed = (n) => `<strong class="${n < 0 ? 'neg' : 'pos-num'}">${n > 0 ? '+' : ''}${n}</strong>`;
const variantLabel = (r) => two(r.product_name, [r.sku, r.size, r.color].filter(Boolean).join(' · '));
const bools = (...keys) => (body) => { for (const k of keys) if (body[k] === null) body[k] = false; return body; };

export const RESOURCES = {
  /* ================= master data ================= */
  categories: {
    title: 'Categories', sub: 'Group products in the shop (Khmer names are shown when the shop is in Khmer).', icon: 'layers', noun: 'category', endpoint: 'categories', soft: true, export: true,
    cols: [['Category', (r) => `<div class="cell-flex">${img(r.image)}${two(r.name, r.name_km)}</div>`, { sort: 'name' }], ['Parent', (r) => esc(r.parent_name || '—')], ['Products', (r) => esc(r.product_count), { sort: 'product_count', cls: 'num' }], ['Order', (r) => esc(r.sort), { sort: 'sort', cls: 'num' }]],
    fields: [{ k: 'name', l: 'Name (English)', req: 1 }, { k: 'name_km', l: 'Name (Khmer)' }, { k: 'parent_id', l: 'Parent category', t: 'select', from: 'categories' }, { k: 'sort', l: 'Display order', t: 'number', def: 0 }, { k: 'image', l: 'Image', t: 'image', full: 1 }],
  },
  brands: {
    title: 'Brands', sub: 'Makers and brands of the decorations.', icon: 'tag', noun: 'hot', endpoint: 'brands', soft: true, export: true,
    cols: [['Brand', (r) => strong(r.name), { sort: 'name' }], ['Country', (r) => esc(r.country || '—')]],
    fields: [{ k: 'name', l: 'Brand name', req: 1 }, { k: 'country', l: 'Country' }],
  },
  units: {
    title: 'Units', sub: 'How products are counted and sold.', icon: 'list', noun: 'unit', endpoint: 'units',
    cols: [['Unit', (r) => strong(r.name), { sort: 'name' }], ['Short', (r) => esc(r.short)]],
    fields: [{ k: 'name', l: 'Unit name', req: 1 }, { k: 'short', l: 'Short form', req: 1, ph: 'pcs' }],
  },
  'delivery-zones': {
    title: 'Delivery zones', sub: 'Groups of provinces with a base delivery fee.', icon: 'truck', noun: 'zone', endpoint: 'delivery-zones',
    cols: [['Zone', (r) => two(r.name, r.notes)], ['Base fee', (r) => money(r.base_fee), { cls: 'num' }], ['Provinces', (r) => esc(r.province_count), { cls: 'num' }]],
    fields: [{ k: 'name', l: 'Zone name', req: 1 }, { k: 'base_fee', l: 'Base fee (USD)', t: 'money', req: 1 }, { k: 'notes', l: 'Notes (delivery time…)', full: 1 }],
  },
  provinces: {
    title: 'Provinces & delivery fees', sub: 'The delivery fee charged at checkout for each of the 25 provinces.', icon: 'pin', noun: 'province', endpoint: 'provinces', perPage: 25, export: true,
    filters: [{ param: 'delivery_zone_id', label: 'Zone', from: 'delivery-zones' }],
    cols: [['Province', (r) => two(r.name, r.name_km), { sort: 'name' }], ['Zone', (r) => esc(r.zone_name || '—')], ['Delivery fee', (r) => `${money(r.effective_fee)}${r.delivery_fee === null ? ' <span class="muted">(zone)</span>' : ''}`, { sort: 'effective_fee', cls: 'num' }], ['Days', (r) => esc(r.delivery_days), { cls: 'num' }]],
    fields: [{ k: 'name', l: 'Province', req: 1 }, { k: 'name_km', l: 'Name (Khmer)' }, { k: 'delivery_zone_id', l: 'Delivery zone', t: 'select', from: 'delivery-zones' },
      { k: 'delivery_fee', l: 'Own delivery fee (blank = zone fee)', t: 'money' }, { k: 'delivery_days', l: 'Delivery days', t: 'number', req: 1, def: 2 }],
  },
  'payment-methods': {
    title: 'Payment methods', sub: 'Switch payment methods on or off for checkout and the POS. Connection details are under Integrations.', icon: 'card', noun: 'payment method', endpoint: 'payment-methods', noSearch: true,
    cols: [['Method', (r) => two(r.name, r.name_km)], ['Code', (r) => `<code>${esc(r.code)}</code>`], ['Online checkout', (r) => yes(r.is_online)], ['POS', (r) => yes(r.pos)], ['Active', (r) => yes(r.active)], ['Order', (r) => esc(r.sort), { cls: 'num' }]],
    fields: [{ k: 'name', l: 'Name', req: 1 }, { k: 'name_km', l: 'Name (Khmer)' }, { k: 'is_online', l: 'Offer at online checkout', t: 'bool' }, { k: 'pos', l: 'Offer at the POS', t: 'bool' }, { k: 'active', l: 'Active', t: 'bool' }, { k: 'sort', l: 'Display order', t: 'number' }],
  },
  couriers: {
    title: 'Couriers', sub: 'Delivery companies and riders. Tracking link: use {code} where the tracking number goes.', icon: 'truck', noun: 'courier', endpoint: 'couriers',
    cols: [['Courier', (r) => two(r.name, r.company)], ['Phone', (r) => esc(r.phone || '—')], ['Tracking link', (r) => esc(r.tracking_url || '—')], ['Active', (r) => yes(r.active)]],
    fields: [{ k: 'name', l: 'Name', req: 1 }, { k: 'company', l: 'Company' }, { k: 'phone', l: 'Phone' }, { k: 'active', l: 'Active', t: 'bool', def: '1' }, { k: 'tracking_url', l: 'Tracking link', t: 'url', full: 1, ph: 'https://courier.example/track/{code}' }],
  },

  /* ================= content ================= */
  contents: {
    title: 'Content management', sub: 'Homepage banners, announcements, FAQ, terms and policies — in English and Khmer.', icon: 'file', noun: 'content item', endpoint: 'contents', tabParam: 'type',
    tabs: [{ value: 'banner', label: 'Banners' }, { value: 'announcement', label: 'Announcements' }, { value: 'faq', label: 'FAQ' }, { value: 'terms', label: 'Terms' }, { value: 'policy', label: 'Policies' }],
    cols: [['Title', (r) => `<div class="cell-flex">${r.image ? img(r.image) : ''}${two(r.title, r.title_km)}</div>`], ['Type', (r) => badge(r.type, {})], ['Season only', (r) => yes(r.season_only)], ['Active', (r) => yes(r.active)], ['Order', (r) => esc(r.sort), { cls: 'num' }]],
    fields: [
      { k: 'type', l: 'Type', t: 'select', o: options('banner', 'announcement', 'faq', 'terms', 'policy'), req: 1 }, { k: 'active', l: 'Active', t: 'bool', def: '1' },
      { k: 'title', l: 'Title (English)', req: 1 }, { k: 'title_km', l: 'Title (Khmer)' }, { k: 'body', l: 'Text (English)', t: 'textarea' }, { k: 'body_km', l: 'Text (Khmer)', t: 'textarea' },
      { k: 'image', l: 'Image', t: 'image' }, { k: 'link', l: 'Link (e.g. #/specials)' }, { k: 'season_only', l: 'Show only in Khmer New Year mode', t: 'bool', def: '0' }, { k: 'sort', l: 'Display order', t: 'number', def: 0 },
    ],
  },

  /* ================= suppliers ================= */
  suppliers: {
    title: 'Suppliers', sub: 'Who you buy from, and how much you still owe them.', icon: 'store', noun: 'supplier', endpoint: 'suppliers', soft: true, export: true,
    cols: [['Supplier', (r) => two(r.name, r.address), { sort: 'name' }], ['Contact', (r) => two(r.contact_person, r.phone)], ['Email', (r) => esc(r.email || '—')], ['Purchase orders', (r) => esc(r.po_count), { cls: 'num' }], ['Balance owed', (r) => `<strong class="${r.balance > 0 ? 'neg' : ''}">${money(r.balance)}</strong>`, { sort: 'balance', cls: 'num' }]],
    fields: [{ k: 'name', l: 'Supplier name', req: 1, full: 1 }, { k: 'contact_person', l: 'Contact person' }, { k: 'phone', l: 'Phone' }, { k: 'email', l: 'Email', t: 'email' }, { k: 'address', l: 'Address' }, { k: 'notes', l: 'Notes', full: 1 }],
    actions: [{ id: 'pos', label: 'Purchase orders', run: (r) => { location.hash = `#/purchase-orders?supplier_id=${r.id}`; } }],
  },

  /* ================= pricing ================= */
  coupons: {
    title: 'Coupons', sub: 'Codes customers type at checkout.', icon: 'tag', noun: 'coupon', endpoint: 'coupons', soft: true, export: true,
    filters: [{ param: 'type', label: 'Type', options: options('percent', 'fixed') }],
    cols: [['Code', (r) => `<code style="font-weight:700">${esc(r.code)}</code>`, { sort: 'code' }], ['Discount', (r) => (r.type === 'percent' ? `${Number(r.value)}%` : money(r.value))], ['Min. order', (r) => money(r.min_order), { cls: 'num' }],
      ['Used', (r) => `${r.used_count}${r.max_uses ? ' / ' + r.max_uses : ''}`, { sort: 'used_count', cls: 'num' }], ['Valid', (r) => `${r.starts_at ? fdate(r.starts_at) : '…'} → ${r.ends_at ? fdate(r.ends_at) : '…'}`, { sort: 'ends_at' }], ['Active', (r) => yes(r.active)]],
    fields: [{ k: 'code', l: 'Code', req: 1, help: 'Letters, numbers, - and _' }, { k: 'type', l: 'Type', t: 'select', o: [{ value: 'percent', label: 'Percent (%)' }, { value: 'fixed', label: 'Fixed amount ($)' }], req: 1 },
      { k: 'value', l: 'Value', t: 'money', req: 1 }, { k: 'min_order', l: 'Minimum order ($)', t: 'money', def: 0 }, { k: 'max_uses', l: 'Maximum uses (blank = unlimited)', t: 'number' },
      { k: 'active', l: 'Active', t: 'bool', def: '1' }, { k: 'starts_at', l: 'Starts', t: 'datetime' }, { k: 'ends_at', l: 'Ends', t: 'datetime' }],
  },
  promotions: {
    title: 'Promotions', sub: 'Season discounts (all or one category), timed flash sales on chosen products, and bundle deals (buy all the products together).', icon: 'sparkle', noun: 'promotion', endpoint: 'promotions',
    filters: [{ param: 'type', label: 'Type', options: [{ value: 'season', label: 'Season discount' }, { value: 'flash', label: 'Flash sale' }, { value: 'bundle', label: 'Bundle deal' }] }],
    cols: [['Promotion', (r) => strong(r.name)], ['Type', (r) => badge(r.type)], ['Discount', (r) => (r.discount_type === 'percent' ? `${Number(r.value)}%` : money(r.value))],
      ['Applies to', (r) => esc(r.type === 'season' ? (r.category_name || 'Everything') : r.product_names.join(', '))], ['Period', (r) => `${ftime(r.starts_at)}<div class="muted">→ ${ftime(r.ends_at)}</div>`],
      ['Now', (r) => (r.running ? badge('running', { running: 'ok' }) : (r.active ? badge('scheduled', { scheduled: 'info' }) : badge('off', {})))]],
    fields: [{ k: 'name', l: 'Name', req: 1, full: 1 }, { k: 'type', l: 'Type', t: 'select', o: [{ value: 'season', label: 'Season discount' }, { value: 'flash', label: 'Flash sale' }, { value: 'bundle', label: 'Bundle deal' }], req: 1 },
      { k: 'active', l: 'Active', t: 'bool', def: '1' }, { k: 'discount_type', l: 'Discount', t: 'select', o: [{ value: 'percent', label: 'Percent (%)' }, { value: 'fixed', label: 'Fixed amount ($)' }], req: 1 }, { k: 'value', l: 'Value', t: 'money', req: 1 },
      { k: 'category_id', l: 'Category (blank = everything)', t: 'select', from: 'categories', show: (v) => v.type === 'season' }, { k: 'product_ids', l: 'Products', t: 'multi', from: 'products', show: (v) => v.type !== 'season', help: 'Flash sale: the products on sale. Bundle: the customer must buy all of them.' },
      { k: 'starts_at', l: 'Starts', t: 'datetime', req: 1 }, { k: 'ends_at', l: 'Ends', t: 'datetime', req: 1 }],
  },

  /* ================= stock ================= */
  'stock-movements': {
    title: 'Stock movements', sub: 'Every change to stock: purchases, sales, returns, cancellations and adjustments, with the running balance.', icon: 'layers', noun: 'movement', endpoint: 'stock-movements', module: 'inventory', perPage: 25, export: true,
    filters: [{ param: 'type', label: 'Type', options: options('purchase', 'sale', 'pos', 'return', 'cancel', 'adjust', 'initial') }, { param: 'date', label: 'Date', t: 'date' }],
    cols: [['When', (r) => ftime(r.created_at)], ['Product', variantLabel], ['Type', (r) => badge(r.type)], ['Change', (r) => signed(r.quantity), { cls: 'num' }], ['Balance', (r) => esc(r.balance_after), { cls: 'num' }], ['Note', (r) => esc(r.note || '')], ['By', (r) => esc(r.user_name || '—')]],
  },
  'stock-adjustments': {
    title: 'Stock adjustments & counts', sub: 'Damaged, lost or found items, and stock counts. Each adjustment is applied after a Manager approves it.', icon: 'clipboard', noun: 'adjustment', endpoint: 'stock-adjustments', export: true, addLabel: 'Report damaged / lost / count',
    tabs: [{ value: '', label: 'All' }, { value: 'pending', label: 'Waiting' }, { value: 'approved', label: 'Approved' }, { value: 'rejected', label: 'Rejected' }],
    filters: [{ param: 'reason', label: 'Reason', options: options('damaged', 'lost', 'count', 'found', 'other') }],
    buttons: [{ label: 'Stock count sheet', perm: ['stock-adjustments', 'add'], run: () => { location.hash = '#/stock-count'; } }],
    cols: [['Date', (r) => ftime(r.created_at)], ['Product', variantLabel], ['Reason', (r) => badge(r.reason, {})], ['System', (r) => esc(r.system_qty), { cls: 'num' }], ['Change', (r) => signed(r.quantity_change), { cls: 'num' }],
      ['Status', (r) => badge(r.status)], ['Requested by', (r) => two(r.requested_by_name, r.note)], ['Approved by', (r) => esc(r.approved_by_name || '—')]],
    fields: [{ k: 'variant_id', l: 'Product', t: 'variant', req: 1, full: 1 }, { k: 'reason', l: 'Reason', t: 'select', o: [{ value: 'damaged', label: 'Damaged' }, { value: 'lost', label: 'Lost / missing' }, { value: 'found', label: 'Found extra' }, { value: 'count', label: 'Stock count (enter what is on the shelf)' }, { value: 'other', label: 'Other (remove)' }], req: 1 },
      { k: 'quantity', l: 'Quantity', t: 'number', min: 1, show: (v) => v.reason !== 'count' }, { k: 'counted_qty', l: 'Counted on the shelf', t: 'number', min: 0, show: (v) => v.reason === 'count' }, { k: 'note', l: 'Note', full: 1 }],
  },
  'stock-requests': {
    title: 'Stock requests', sub: 'Sellers ask the Manager to restock an item.', icon: 'refresh', noun: 'stock request', endpoint: 'stock-requests', addLabel: 'Request restock',
    tabs: [{ value: '', label: 'All' }, { value: 'pending', label: 'Waiting' }, { value: 'approved', label: 'Approved' }, { value: 'ordered', label: 'Ordered' }, { value: 'rejected', label: 'Rejected' }],
    cols: [['Date', (r) => fdate(r.created_at)], ['Product', variantLabel], ['In stock', (r) => `<strong class="${r.stock <= r.reorder_point ? 'neg' : ''}">${esc(r.stock)}</strong>`, { cls: 'num' }], ['Asked for', (r) => esc(r.quantity), { cls: 'num' }],
      ['Status', (r) => badge(r.status)], ['Requested by', (r) => two(r.requested_by_name, r.note)], ['Answer', (r) => two(r.decision_note, r.decided_by_name)]],
    fields: [{ k: 'variant_id', l: 'Product', t: 'variant', req: 1, full: 1 }, { k: 'quantity', l: 'Quantity needed', t: 'number', req: 1, min: 1 }, { k: 'note', l: 'Why (customers asking, season…)', full: 1 }],
    noEdit: true,
    actions: [
      { id: 'approve', label: 'Approve', cls: 'btn-primary', perm: ['stock-requests', 'edit'], show: (r) => r.status === 'pending', run: async (r, c) => { await api(`/stock-requests/${r.id}`, { method: 'PUT', body: { status: 'approved' } }); toast('Approved'); c.reload(); } },
      { id: 'order', label: 'Create PO', perm: ['purchase-orders', 'add'], show: (r) => ['pending', 'approved'].includes(r.status), run: (r) => { location.hash = `#/purchase-orders?new=${r.variant_id}&qty=${r.quantity}`; } },
      { id: 'reject', label: 'Reject', cls: 'btn-danger', perm: ['stock-requests', 'edit'], show: (r) => r.status === 'pending', run: async (r, c) => { const why = await askReason('Reject stock request', { danger: true, okLabel: t('Reject') }); if (why === null) return; await api(`/stock-requests/${r.id}`, { method: 'PUT', body: { status: 'rejected', decision_note: why } }); c.reload(); } },
    ],
  },

  /* ================= sales ================= */
  approvals: {
    title: 'Approval center', sub: 'New products, price changes, discounts, refunds and stock adjustments waiting for a decision. Rejecting needs a reason.', icon: 'check', noun: 'request', endpoint: 'approvals', export: true,
    tabs: [{ value: 'pending', label: 'Waiting' }, { value: 'approved', label: 'Approved' }, { value: 'rejected', label: 'Rejected' }, { value: '', label: 'All' }],
    filters: [{ param: 'type', label: 'Type', options: [{ value: 'product', label: 'New product' }, { value: 'price_change', label: 'Price change' }, { value: 'discount', label: 'Discount' }, { value: 'refund', label: 'Refund' }, { value: 'stock_adjustment', label: 'Stock adjustment' }] }],
    cols: [['Requested', (r) => ftime(r.created_at)], ['Type', (r) => badge(r.type, { product: 'info', price_change: 'warn', discount: 'gold', refund: 'danger', stock_adjustment: 'hot' })], ['Request', (r) => strong(r.summary)],
      ['By', (r) => two(r.requested_by_name, r.requested_by_role)], ['Status', (r) => badge(r.status)], ['Decision', (r) => (r.decided_at ? two(r.decision_reason || '—', `${r.decided_by_name || ''} · ${fdate(r.decided_at)}`) : '')]],
    actions: [
      { id: 'open', label: 'Open', show: (r) => r.type === 'product', run: (r) => { location.hash = `#/products?edit=${r.ref_id}`; } },
      { id: 'approve', label: 'Approve', cls: 'btn-primary', perm: ['approvals', 'edit'], show: (r) => r.status === 'pending', run: async (r, c) => { await api(`/approvals/${r.id}/decide`, { method: 'POST', body: { approve: true } }); toast('Approved'); c.reload(); } },
      { id: 'reject', label: 'Reject', cls: 'btn-danger', perm: ['approvals', 'edit'], show: (r) => r.status === 'pending', run: async (r, c) => { const why = await askReason('Reject: ' + r.summary, { danger: true, okLabel: t('Reject') }); if (why === null) return; await api(`/approvals/${r.id}/decide`, { method: 'POST', body: { approve: false, reason: why } }); toast('Rejected'); c.reload(); } },
    ],
  },
  returns: {
    title: 'Returns & refunds', sub: 'Receive returned items, raise refund requests (approved in the Approval center) and answer cancellation requests.', icon: 'undo', noun: 'return', endpoint: 'returns', export: true, noAdd: true,
    tabs: [{ value: 'requested', label: 'New requests' }, { value: 'received', label: 'Received' }, { value: 'refund_requested', label: 'Refund waiting' }, { value: 'refunded', label: 'Refunded' }, { value: 'rejected', label: 'Rejected' }, { value: '', label: 'All' }],
    filters: [{ param: 'kind', label: 'Kind', options: [{ value: 'return', label: 'Return' }, { value: 'cancel', label: 'Cancellation' }] }],
    cols: [['Request', (r) => two(r.return_no, fdate(r.created_at))], ['Order', (r) => `<a href="#/orders?open=${r.order_id}">${esc(r.order_no)}</a>`], ['Kind', (r) => badge(r.kind, { return: 'gold', cancel: 'warn' })],
      ['Item', (r) => (r.kind === 'cancel' ? '<span class="muted">Whole order</span>' : two(`${r.product_name} × ${r.quantity}`, r.variant_name))], ['Customer', (r) => esc(r.customer_name || '—')],
      ['Reason', (r) => `${esc(r.reason)}${r.photo ? ` <a href="${esc(safeUrl(r.photo))}" target="_blank" rel="noopener">photo</a>` : ''}${r.staff_note ? `<div class="muted">${esc(r.staff_note)}</div>` : ''}`],
      ['Status', (r) => badge(r.kind === 'cancel' && r.status === 'received' ? 'approved' : r.status)], ['Refund', (r) => (Number(r.refund_amount) ? money(r.refund_amount) : '—'), { cls: 'num' }]],
    actions: [
      { id: 'receive', label: 'Receive item', cls: 'btn-primary', perm: ['returns', 'edit'], show: (r) => r.kind === 'return' && r.status === 'requested', run: receiveReturn },
      { id: 'refund', label: 'Ask refund', cls: 'btn-primary', perm: ['returns', 'edit'], show: (r) => r.kind === 'return' && r.status === 'received', run: refundReturn },
      { id: 'approve', label: 'Approve cancel', cls: 'btn-primary', perm: ['order-control', 'edit'], show: (r) => r.kind === 'cancel' && r.status === 'requested', run: async (r, c) => { if (!confirm(`Cancel order ${r.order_no}? Stock goes back and any payment is refunded.`)) return; await api(`/returns/${r.id}/approve-cancel`, { method: 'POST' }); toast('Order cancelled'); c.reload(); } },
      { id: 'reject', label: 'Reject', cls: 'btn-danger', perm: ['returns', 'edit'], show: (r) => ['requested', 'received'].includes(r.status) && !(r.kind === 'cancel' && r.status === 'received'), run: async (r, c) => { const why = await askReason('Reject ' + r.return_no, { danger: true, okLabel: t('Reject') }); if (why === null) return; await api(`/returns/${r.id}/reject`, { method: 'POST', body: { reason: why } }); c.reload(); } },
    ],
  },
  'cash-closings': {
    title: 'Cash closing history', icon: 'receipt', noun: 'closing', endpoint: 'cash-closings', export: true, noAdd: true,
    filters: [{ param: 'seller_id', label: 'Seller', from: 'sellers', module: 'commissions' }],
    cols: [['Date', (r) => fdate(r.date)], ['Seller', (r) => esc(r.seller_name)], ['Opening float', (r) => money(r.opening_float), { cls: 'num' }], ['Cash sales', (r) => money(r.cash_sales), { cls: 'num' }],
      ['Expected', (r) => money(r.expected_cash), { cls: 'num' }], ['Counted', (r) => money(r.counted_cash), { cls: 'num' }], ['Difference', (r) => `<strong class="${Math.abs(r.difference) >= 0.01 ? 'neg' : 'pos-num'}">${money(r.difference)}</strong>`, { cls: 'num' }], ['Note', (r) => esc(r.note || '')]],
  },
  reviews: {
    title: 'Reviews', sub: 'Ratings from verified buyers. Hide a review if it breaks the shop rules.', icon: 'star', noun: 'review', endpoint: 'reviews', export: true,
    tabs: [{ value: '', label: 'All' }, { value: 'visible', label: 'Visible' }, { value: 'hidden', label: 'Hidden' }],
    filters: [{ param: 'rating', label: 'Stars', options: [5, 4, 3, 2, 1].map((n) => ({ value: n, label: '★'.repeat(n) })) }],
    cols: [['Date', (r) => fdate(r.created_at)], ['Product', (r) => strong(r.product_name)], ['Customer', (r) => esc(r.user_name)], ['Rating', (r) => stars(r.rating)],
      ['Comment', (r) => `${esc(r.comment || '')}${r.photo ? ` <a href="${esc(safeUrl(r.photo))}" target="_blank" rel="noopener">photo</a>` : ''}`], ['Status', (r) => badge(r.status)]],
    noEdit: true,
    actions: [{ id: 'toggle', label: (r) => (r.status === 'visible' ? 'Hide' : 'Show'), perm: ['reviews', 'edit'], run: async (r, c) => { await api(`/reviews/${r.id}`, { method: 'PUT', body: { status: r.status === 'visible' ? 'hidden' : 'visible' } }); c.reload(); } }],
  },
  customers: {
    title: 'Customers', sub: 'Client accounts, what they bought and their loyalty points.', icon: 'heart', noun: 'customer', endpoint: 'customers', export: true, noAdd: true,
    cols: [['Customer', (r) => two(r.name, r.email), { sort: 'name' }], ['Phone', (r) => esc(r.phone || '—')], ['Verified', (r) => yes(r.email_verified_at || r.phone_verified_at)], ['Orders', (r) => esc(r.order_count), { sort: 'order_count', cls: 'num' }],
      ['Spent', (r) => money(r.total_spent), { sort: 'total_spent', cls: 'num' }], ['Points', (r) => esc(r.points), { cls: 'num' }], ['Joined', (r) => fdate(r.created_at), { sort: 'created_at' }], ['Status', (r) => badge(r.status)]],
    actions: [{ id: 'chat', label: 'Chat', perm: ['chat', 'view'], run: (r) => { location.hash = `#/chat?client=${r.id}`; } }, { id: 'orders', label: 'Orders', run: (r) => { location.hash = `#/orders?q=${encodeURIComponent(r.phone || r.name)}`; } }],
  },

  /* ================= administration ================= */
  users: {
    title: 'Users & accounts', sub: 'Create, edit, block and delete accounts for every role.', icon: 'users', noun: 'user', endpoint: 'users', soft: true, export: true,
    filters: [{ param: 'role', label: 'Role', from: 'roles' }, { param: 'status', label: 'Status', options: options('active', 'blocked') }],
    cols: [['Name', (r) => two(r.name, r.email), { sort: 'name' }], ['Phone', (r) => esc(r.phone || '—')], ['Role', (r) => badge(r.role_label, {}), { sort: 'role' }],
      ['Status', (r) => `${badge(r.status)}${r.locked ? ' ' + badge('locked', { locked: 'danger' }) : ''}`], ['Verified', (r) => yes(r.verified)], ['Signed in', (r) => `${r.sessions ? `<span class="badge ok">${r.sessions} active</span>` : ''}<div class="muted">${r.last_login_at ? ftime(r.last_login_at) : 'never'}</div>`, { sort: 'last_login_at' }]],
    fields: [{ k: 'name', l: 'Full name', req: 1 }, { k: 'email', l: 'Email', t: 'email', req: 1 }, { k: 'phone', l: 'Phone' }, { k: 'role', l: 'Role', t: 'select', from: 'roles', req: 1 },
      { k: 'status', l: 'Status', t: 'select', o: [{ value: 'active', label: 'Active' }, { value: 'blocked', label: 'Blocked' }], req: 1, def: 'active' }, { k: 'language', l: 'Language', t: 'select', o: [{ value: 'en', label: 'English' }, { value: 'km', label: 'ខ្មែរ Khmer' }], def: 'en' },
      { k: 'password', l: 'Password', t: 'password', req: 1, help: 'Leave blank when editing to keep the current password.' }, { k: 'commission_rate', l: 'Commission % (sellers; blank = shop default)', t: 'number', step: '0.1' }],
    actions: [
      { id: 'block', label: (r) => (r.status === 'active' ? 'Block' : 'Unblock'), perm: ['users', 'edit'], run: async (r, c) => { await c.patch(r, { status: r.status === 'active' ? 'blocked' : 'active' }); toast(r.status === 'active' ? 'Blocked and signed out' : 'Unblocked'); c.reload(); } },
      { id: 'logout', label: 'Force sign-out', perm: ['security', 'edit'], show: (r) => r.sessions > 0, run: async (r, c) => { if (!confirm(`Sign ${r.name} out of every device?`)) return; const x = await api(`/security/users/${r.id}/logout`, { method: 'POST' }); toast(`${x.signed_out} session(s) ended`); c.reload(); } },
    ],
  },
  'audit-logs': {
    title: 'Audit trail', sub: 'Every change: who, when, the old value and the new value.', icon: 'list', noun: 'entry', endpoint: 'audit-logs', perPage: 25, export: true,
    filters: [{ param: 'user_id', label: 'User', from: 'staff' }, { param: 'action', label: 'Action', options: options('created', 'updated', 'deleted', 'restored', 'approved', 'rejected', 'login', 'login_failed', 'exported', 'backup', 'force_logout', 'blocked') }, { param: 'date', label: 'Date', t: 'date' }],
    cols: [['Time', (r) => ftime(r.created_at)], ['User', (r) => two(r.user_name || 'System', r.user_role)], ['Action', (r) => badge(r.action, { deleted: 'danger', login_failed: 'danger', created: 'ok', approved: 'ok', rejected: 'warn', updated: 'info' })],
      ['Record', (r) => `${esc(r.entity)}${r.entity_id ? ' #' + esc(r.entity_id) : ''}`], ['Change', (r) => diffCell(r)], ['IP', (r) => `<span class="muted">${esc(r.ip || '')}</span>`]],
    rowClick: (r) => showAudit(r),
  },

  /* ================= client's own records (storefront) ================= */
  addresses: {
    title: 'My addresses', icon: 'pin', noun: 'address', endpoint: 'addresses', owner: true, noSearch: true, addLabel: 'Add address', empty: 'No saved address yet.',
    cols: [['Label', (r) => `${strong(r.label)} ${r.is_default ? badge('default', { default: 'ok' }) : ''}`], ['Recipient', (r) => two(r.recipient, r.phone)], ['Address', (r) => two(r.address_line, L(r, 'province_name'))]],
    fields: [{ k: 'label', l: 'Label', req: 1, def: 'Home', ph: 'Home, Office…' }, { k: 'recipient', l: 'Recipient', req: 1 }, { k: 'phone', l: 'Phone', req: 1 },
      { k: 'province_id', l: 'Province', t: 'select', o: [], req: 1 }, { k: 'address_line', l: 'House, street, village / sangkat', req: 1, full: 1 }, { k: 'is_default', l: 'Set as default', t: 'bool', def: '0' }],
    beforeSave: bools('is_default'),
  },
  loyalty: {
    title: 'Points history', icon: 'award', noun: 'entry', endpoint: 'loyalty', owner: true, deny: ['add', 'edit', 'delete', 'export'], noSearch: true, empty: 'No points yet — you earn points on every order.',
    cols: [['Date', (r) => fdate(r.created_at)], ['Points', (r) => signed(r.points), { cls: 'num' }], ['Why', (r) => badge(r.reason)], ['Order', (r) => esc(r.order_no || r.note || '')]],
  },
};

/* booleans default off when blank */
for (const key of ['payment-methods', 'couriers', 'coupons', 'promotions', 'contents']) {
  const keys = RESOURCES[key].fields.filter((f) => f.t === 'bool').map((f) => f.k);
  RESOURCES[key].beforeSave = bools(...keys);
}

function diffCell(r) {
  const keys = Object.keys({ ...(r.old_values || {}), ...(r.new_values || {}) }).slice(0, 3);
  if (!keys.length) return `<span class="muted">${esc(r.description || '')}</span>`;
  return keys.map((k) => `<div class="small"><b>${esc(k)}</b>: <span class="strike">${esc(fmtVal(r.old_values?.[k]))}</span> → ${esc(fmtVal(r.new_values?.[k]))}</div>`).join('') + (Object.keys({ ...(r.old_values || {}), ...(r.new_values || {}) }).length > 3 ? '<div class="muted small">… click for all</div>' : '');
}
const fmtVal = (v) => (v === undefined ? '—' : v === null ? 'empty' : String(v).slice(0, 60));

function showAudit(r) {
  const keys = Object.keys({ ...(r.old_values || {}), ...(r.new_values || {}) });
  modal.open(`${r.action} ${r.entity}${r.entity_id ? ' #' + r.entity_id : ''}`, `
    <dl class="kv"><dt>When</dt><dd>${ftime(r.created_at)}</dd><dt>User</dt><dd>${esc(r.user_name || 'System')} (${esc(r.user_role || '—')})</dd><dt>IP</dt><dd>${esc(r.ip || '—')}</dd><dt>Device</dt><dd class="small">${esc(r.user_agent || '—')}</dd>${r.description ? `<dt>Note</dt><dd>${esc(r.description)}</dd>` : ''}</dl>
    ${keys.length ? `<div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>Field</th><th>Old value</th><th>New value</th></tr></thead><tbody>${keys.map((k) => `<tr><td><b>${esc(k)}</b></td><td>${esc(fmtVal(r.old_values?.[k]))}</td><td>${esc(fmtVal(r.new_values?.[k]))}</td></tr>`).join('')}</tbody></table></div>` : ''}`, { wide: true });
}

async function receiveReturn(r, c) {
  const body = modal.open(`Receive ${r.return_no}`, `
    <p>${esc(r.product_name)} × ${esc(r.quantity)} — <i>${esc(r.reason)}</i></p>
    ${r.photo ? `<p><img src="${esc(safeUrl(r.photo))}" alt="Customer photo" style="max-height:180px;border-radius:12px"></p>` : ''}
    <form id="rcv" class="stack"><div class="choices">
      <label class="choice"><input type="radio" name="restock" value="1" checked><span><b>Put back in stock</b><div class="muted">The item is fine and can be sold again.</div></span></label>
      <label class="choice"><input type="radio" name="restock" value="0"><span><b>Do not restock</b><div class="muted">Damaged or used — written off.</div></span></label>
    </div><div class="field"><label for="rcvNote">Note</label><input class="input" id="rcvNote" maxlength="255"></div>
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="rcvCancel">${t('Cancel')}</button><button class="btn btn-primary">Mark received</button></div></form>`);
  body.querySelector('#rcvCancel').onclick = modal.close;
  body.querySelector('#rcv').onsubmit = async (e) => {
    e.preventDefault();
    try { await api(`/returns/${r.id}/receive`, { method: 'POST', body: { restock: body.querySelector('input[name=restock]:checked').value === '1', note: body.querySelector('#rcvNote').value } }); modal.close(); toast('Received'); c.reload(); } catch (err) { toast(err.message, true); }
  };
}

async function refundReturn(r, c) {
  const max = (Number(r.unit_price) * Number(r.quantity)).toFixed(2);
  const body = modal.open(`Refund for ${r.return_no}`, `<form id="rf2" class="stack"><p class="muted">Paid by ${esc(r.payment_method || '—')}. The refund goes to the Approval center${can('approvals', 'edit') ? ' and is approved at once because you can approve' : ''}.</p>
    <div class="field"><label for="amt">Refund amount (max ${money(max)})</label><input class="input" id="amt" type="number" step="0.01" min="0.01" max="${max}" value="${max}" required></div>
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="c2">${t('Cancel')}</button><button class="btn btn-primary">Ask refund</button></div></form>`);
  body.querySelector('#c2').onclick = modal.close;
  body.querySelector('#rf2').onsubmit = async (e) => {
    e.preventDefault();
    try { const x = await api(`/returns/${r.id}/refund`, { method: 'POST', body: { amount: Number(body.querySelector('#amt').value) } }); modal.close(); toast(x.status === 'refunded' ? 'Refunded' : 'Sent for approval'); c.reload(); } catch (err) { toast(err.message, true); }
  };
}
