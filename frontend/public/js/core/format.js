/** Money (USD with KHR), dates, badges and option lists. */
import { esc } from './dom.js';
import { lang, t } from './i18n.js';
import { shop } from './store.js';

const n2 = (n) => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const money = (n) => (Number(n) < 0 ? '−$' : '$') + n2(Math.abs(Number(n || 0)));

/** riel, rounded to 100 like at the counter */
export const riel = (usd) => '៛' + (Math.round((Number(usd || 0) * (shop().exchange_rate || 4100)) / 100) * 100).toLocaleString('en-US');

/** "$12.50 · ៛51,300" */
export const dual = (usd) => `${money(usd)} <span class="khr">${riel(usd)}</span>`;

const toDate = (v) => new Date(String(v).replace(' ', 'T'));
const locale = () => (lang() === 'km' ? 'km-KH' : 'en-GB');

export const fdate = (v) => (v ? toDate(v).toLocaleDateString(locale(), { year: 'numeric', month: 'short', day: 'numeric' }) : '—');
export const ftime = (v) => (v ? toDate(v).toLocaleString(locale(), { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
export const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
export const month = () => today().slice(0, 7);
export const ago = (v) => {
  if (!v) return '';
  const s = (Date.now() - toDate(v).getTime()) / 1000;
  if (s < 60) return 'just now';
  if (s < 3600) return Math.floor(s / 60) + ' min ago';
  if (s < 86400) return Math.floor(s / 3600) + ' h ago';
  return fdate(v);
};
export const bytes = (b) => {
  const u = ['B', 'KB', 'MB', 'GB', 'TB'];
  let i = 0; let v = Number(b || 0);
  while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
  return `${v.toFixed(i ? 1 : 0)} ${u[i]}`;
};

export const STATUS = {
  active: 'ok', blocked: 'danger', pending: 'warn', approved: 'ok', rejected: 'danger', inactive: '', ordered: 'info', received: 'ok', partial: 'warn', draft: '', cancelled: 'danger',
  accepted: 'info', packed: 'info', shipped: 'hot', delivered: 'ok', completed: 'ok', returned: 'gold',
  unpaid: 'danger', paid: 'ok', refunded: 'gold', failed: 'danger',
  picked_up: 'info', in_transit: 'hot', requested: 'warn', refund_requested: 'warn',
  visible: 'ok', hidden: '', in_stock: 'ok', low_stock: 'warn', out_of_stock: 'danger', low: 'warn', out: 'danger', ok: 'ok',
  online: 'info', pos: 'gold', earn: 'ok', redeem: 'hot', refund: 'gold', adjust: '',
  sale: 'hot', purchase: 'ok', initial: '', return: 'gold', cancel: 'warn', season: 'gold', flash: 'danger', bundle: 'info',
};

const LABEL = { pos: 'walk-in', cod: 'cash on delivery', khqr: 'KHQR', aba: 'ABA', in_stock: 'In stock', low_stock: 'Low stock', out_of_stock: 'Out of stock' };

/** coloured pill */
export const badge = (value, colors = STATUS) => (value === null || value === undefined || value === '' ? '' : `<span class="badge ${colors[value] ?? ''}">${esc(t(LABEL[value] || String(value).replace(/_/g, ' ')))}</span>`);

/** ['walk_in','phone'] -> [{value:'walk_in', label:'Walk in'}] */
export const options = (...values) => values.map((v) => ({ value: v, label: (LABEL[v] || v.replace(/_/g, ' ')).replace(/^./, (c) => c.toUpperCase()) }));

export const stars = (n) => `<span class="stars" title="${Number(n || 0).toFixed(1)} / 5">${'★'.repeat(Math.round(n || 0))}${'☆'.repeat(5 - Math.round(n || 0))}</span>`;

export const pct = (v) => (v === null || v === undefined ? '—' : `<span class="${v >= 0 ? 'delta-up' : 'delta-down'}">${v >= 0 ? '▲' : '▼'} ${Math.abs(v)}%</span>`);
