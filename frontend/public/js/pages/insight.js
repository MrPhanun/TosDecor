/** Reports (PDF via print, Excel via CSV), Khmer New Year sales forecast, Seller commission and performance. */
import { $, esc } from '../core/dom.js';
import { api, download } from '../core/http.js';
import { can, getUser } from '../core/session.js';
import { t } from '../core/i18n.js';
import { money, ftime, month, today } from '../core/format.js';
import { toast, busy, loading } from '../core/ui.js';
import { barChart } from './dashboard.js';

const REPORTS = [['sales', 'Sales'], ['profit-loss', 'Profit and loss'], ['stock-value', 'Stock value'], ['tax', 'Tax'], ['customers', 'Customers'], ['sellers', 'Sellers']];

export async function renderReports(view) {
  const y = new Date().getFullYear();
  view.innerHTML = `<div class="tabs" id="tabs">${REPORTS.map(([k, l], i) => `<button class="tab ${i ? '' : 'active'}" data-v="${k}">${l}</button>`).join('')}</div>
    <div class="toolbar noprint"><label class="flt"><span>From</span><input class="input" type="date" id="from" value="${today().slice(0, 8)}01"></label><label class="flt"><span>To</span><input class="input" type="date" id="to" value="${today()}"></label>
      <div class="chips"><button class="chip" data-p="month">This month</button><button class="chip" data-p="year">This year</button><button class="chip" data-p="season">New Year ${y - (today().slice(5) < '04-01' ? 1 : 0)}</button><button class="chip" data-p="last">Last 30 days</button></div>
      <span class="spacer"></span><button class="btn btn-ghost" id="pdf">${t('Download PDF')}</button>${can('reports', 'export') ? `<button class="btn btn-ghost" id="xls">⬇ ${t('Export Excel')}</button>` : ''}</div>
    <div id="report"></div>`;
  let type = 'sales';
  async function load() {
    $('#report').innerHTML = loading();
    const r = await api(`/reports/${type}?from=${$('#from').value}&to=${$('#to').value}`);
    const cell = (v, i) => (r.money.includes(i) && typeof v === 'number' ? money(v) : esc(v));
    $('#report').innerHTML = `<div class="doc printable" style="max-width:none">
      <div class="doc-head"><div class="shop"><strong>${esc(r.shop)}</strong><div class="muted">Generated ${ftime(r.generated_at)} by ${esc(getUser().name)}</div></div><div style="text-align:right"><h1>${esc(r.title)}</h1><div>${esc(r.period)}</div></div></div>
      <div class="table-wrap"><table><thead><tr>${r.columns.map((c, i) => `<th class="${i && r.money.includes(i) ? 'num' : ''}">${esc(c)}</th>`).join('')}</tr></thead><tbody>
        ${r.rows.map((row) => `<tr>${row.map((v, i) => `<td class="${typeof v === 'number' ? 'num' : ''}">${cell(v, i)}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${r.columns.length}" class="empty">No data for this period.</td></tr>`}
        ${r.totals ? `<tr style="font-weight:800;background:var(--surface-2)">${r.totals.map((v, i) => `<td class="${typeof v === 'number' ? 'num' : ''}">${cell(v, i)}</td>`).join('')}</tr>` : ''}
      </tbody></table></div>${(r.notes || []).map((n) => `<p class="muted">${esc(n)}</p>`).join('')}</div>`;
  }
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; view.querySelectorAll('.tab').forEach((x) => x.classList.toggle('active', x === b)); type = b.dataset.v; load(); };
  ['from', 'to'].forEach((id) => $('#' + id).addEventListener('change', load));
  view.querySelectorAll('[data-p]').forEach((c) => c.addEventListener('click', () => {
    const d = new Date();
    const iso = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const sy = today().slice(5) < '04-01' ? d.getFullYear() - 1 : d.getFullYear();
    const [f, to] = { month: [today().slice(0, 8) + '01', today()], year: [`${d.getFullYear()}-01-01`, today()], season: [`${sy}-04-01`, `${sy}-04-16`], last: [iso(new Date(Date.now() - 29 * 864e5)), today()] }[c.dataset.p];
    $('#from').value = f; $('#to').value = to; load();
  }));
  $('#pdf').onclick = () => window.print();
  $('#xls')?.addEventListener('click', (e) => busy(e.target, () => download(`/reports/${type}?format=csv&from=${$('#from').value}&to=${$('#to').value}`, `${type}.csv`)));
  await load();
}

export async function renderForecast(view) {
  const f = await api('/forecast');
  const need = f.rows.filter((r) => r.suggested_order > 0);
  view.innerHTML = `
    <div class="alert" style="margin-bottom:14px"><b>How the estimate works:</b> for each item, units sold in last year's New Year period (1 April – end of the holiday) × the shop's season-on-season trend (×${f.trend}).
      Items with no sales last season use their last-90-day rate × ${f.lift}× (how much busier the season is than a normal day). Suggested order = forecast − stock − already on order.</div>
    <div class="cards">
      <div class="card stat"><div class="num">${f.forecast_total.toLocaleString()}</div><div class="lbl">Units expected · ${esc(f.period)}</div></div>
      <div class="card stat"><div class="num">${f.last_total.toLocaleString()}</div><div class="lbl">Sold last season (${f.target_year - 1})</div><div class="hint">${f.prev_total.toLocaleString()} the season before</div></div>
      <div class="card stat"><div class="num">${need.length}</div><div class="lbl">Items to reorder</div></div>
      <div class="card stat"><div class="num">${money(f.order_total)}</div><div class="lbl">Suggested purchase (at cost)</div></div>
    </div>
    <div class="grid-2" style="margin-bottom:16px">${barChart('Units sold in each New Year period', f.series, { money: false })}
      <div class="card"><h3>Biggest gaps</h3><div class="list">${need.slice(0, 7).map((r) => `<div class="li"><span>${esc(r.product)}<div class="muted">${esc(r.variant)} · stock ${r.stock}</div></span><b class="neg">order ${r.suggested_order}</b></div>`).join('') || '<p class="muted">Stock covers the forecast. 🎉</p>'}</div></div></div>
    <div class="toolbar"><label class="check"><input type="checkbox" id="onlyNeed"> Only items to reorder</label><span class="spacer"></span>${can('forecast', 'export') ? `<button class="btn btn-ghost" id="xls">⬇ ${t('Export Excel')}</button>` : ''}${can('purchase-orders', 'add') ? '<a class="btn btn-primary" href="#/purchase-orders?new=1">New purchase order</a>' : ''}</div>
    <div class="table-wrap"><table class="responsive"><thead><tr><th>Product</th><th class="num">${f.target_year - 2}</th><th class="num">${f.target_year - 1}</th><th class="num">Last 90 d</th><th class="num">Forecast ${f.target_year}</th><th class="num">Stock</th><th class="num">On order</th><th class="num">Order</th><th>Basis</th></tr></thead><tbody id="rows"></tbody></table></div>`;
  const paint = () => {
    const rows = $('#onlyNeed').checked ? need : f.rows;
    $('#rows').innerHTML = rows.map((r) => `<tr><td data-label="Product"><b>${esc(r.product)}</b><div class="muted">${esc(r.variant)} · ${esc(r.sku)}</div></td><td class="num" data-label="${f.target_year - 2}">${r.prev_season}</td><td class="num" data-label="${f.target_year - 1}">${r.last_season}</td><td class="num" data-label="Last 90 d">${r.recent_90d}</td>
      <td class="num" data-label="Forecast"><b>${r.forecast}</b></td><td class="num" data-label="Stock">${r.stock}</td><td class="num" data-label="On order">${r.on_order || '—'}</td><td class="num" data-label="Order"><b class="${r.suggested_order ? 'neg' : ''}">${r.suggested_order || '—'}</b></td><td data-label="Basis" class="muted small">${esc(r.basis)}</td></tr>`).join('');
  };
  $('#onlyNeed').onchange = paint;
  $('#xls')?.addEventListener('click', (e) => busy(e.target, () => download('/forecast?format=csv', 'forecast.csv')));
  paint();
}

export async function renderCommissions(view) {
  const all = can('commissions', 'export');
  view.innerHTML = `<div class="toolbar"><label class="flt"><span>Month</span><input class="input" type="month" id="m" value="${month()}"></label><span class="spacer"></span><span class="muted">Commission = rate × (sales excluding delivery − refunds). Walk-in sales count when rung up; online orders when delivered.</span></div><div id="out"></div>`;
  async function load() {
    const r = await api('/commissions?month=' + $('#m').value);
    const total = r.rows.reduce((s, x) => s + x.commission, 0);
    $('#out').innerHTML = `${all ? `<div class="cards"><div class="card stat"><div class="num">${money(total)}</div><div class="lbl">Commission to pay · ${esc(r.month)}</div></div><div class="card stat"><div class="num">${money(r.rows.reduce((s, x) => s + x.base, 0))}</div><div class="lbl">Sales counted</div></div></div>` : ''}
      <div class="table-wrap"><table class="responsive"><thead><tr><th>Seller</th><th class="num">Orders</th><th class="num">Walk-in</th><th class="num">Online</th><th class="num">Sales counted</th><th class="num">Rate</th><th class="num">Commission</th><th></th></tr></thead><tbody>
      ${r.rows.map((x) => `<tr><td data-label="Seller"><b>${esc(x.seller.name)}</b></td><td class="num" data-label="Orders">${x.orders}</td><td class="num" data-label="Walk-in">${x.pos_orders}</td><td class="num" data-label="Online">${x.online_orders}</td><td class="num" data-label="Sales">${money(x.base)}</td><td class="num" data-label="Rate">${x.rate}%</td><td class="num" data-label="Commission"><b>${money(x.commission)}</b></td>
        <td class="actions"><a class="btn btn-ghost btn-sm" href="#/doc?type=statement&seller=${x.seller.id}&month=${r.month}">Monthly statement</a></td></tr>`).join('') || '<tr><td colspan="8" class="empty">No sellers.</td></tr>'}</tbody></table></div>`;
  }
  $('#m').onchange = () => load().catch((e) => toast(e.message, true));
  await load();
}
