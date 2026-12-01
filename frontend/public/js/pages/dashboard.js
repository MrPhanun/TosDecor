/** Dashboard for every staff role (executive for Manager, personal for Seller, system for Administrator). */
import { esc, safeUrl } from '../core/dom.js';
import { api } from '../core/http.js';
import { money, riel, pct } from '../core/format.js';
import { icon } from '../core/icons.js';
import { t } from '../core/i18n.js';

const card = (c) => `<${c.link ? `a href="${esc(safeUrl(c.link))}"` : 'div'} class="card stat"><div class="ic">${icon(c.icon)}</div><div class="num">${c.money ? money(c.value) : esc(c.value)}</div><div class="lbl">${esc(t(c.label))}</div>${c.hint ? `<div class="hint">${esc(c.hint)}</div>` : c.money ? `<div class="hint">${riel(c.value)}</div>` : ''}</${c.link ? 'a' : 'div'}>`;

export function barChart(title, bars, { money: isMoney = true } = {}) {
  const max = Math.max(1, ...bars.map((b) => b.total));
  const fmt = (v) => (isMoney ? '$' + Math.round(v).toLocaleString() : Math.round(v).toLocaleString());
  return `<div class="card"><h3>${esc(title)}</h3><div class="bars" role="img" aria-label="${esc(title)}">${bars.map((b) => `<div class="bar" title="${esc(b.label)}: ${fmt(b.total)}"><b>${b.total ? fmt(b.total) : ''}</b><i class="${b.forecast ? 'future' : ''}" style="height:${Math.max(2, (b.total / max) * 150)}px"></i><span>${esc(b.label)}</span></div>`).join('')}</div></div>`;
}

function compare(c) {
  const max = Math.max(1, ...c.daily.flatMap((d) => [d.now, d.before]));
  const [now, before] = c.title.match(/\d{4}/g) || ['This year', 'Last year'];
  return `<div class="card"><h3>✦ ${esc(c.title)}</h3>
    <div class="table-wrap" style="box-shadow:none;margin-bottom:12px"><table><thead><tr><th></th><th class="num">${esc(now)}</th><th class="num">${esc(before)}</th><th class="num">Change</th></tr></thead><tbody>
      ${c.rows.map((r) => `<tr><td>${esc(r.label)}</td><td class="num"><b>${r.money ? money(r.now) : r.now}</b></td><td class="num">${r.money ? money(r.before) : r.before}</td><td class="num">${pct(r.change)}</td></tr>`).join('')}
    </tbody></table></div>
    <div class="bars" style="height:190px" role="img" aria-label="Daily sales, this season against last season">${c.daily.map((d) => `<div class="bar" title="${esc(d.label)}: ${money(d.now)} vs ${money(d.before)}"><div class="pair"><i style="height:${Math.max(2, (d.now / max) * 150)}px"></i><i class="alt" style="height:${Math.max(2, (d.before / max) * 150)}px"></i></div><span>${esc(d.label.split(' ')[0])}</span></div>`).join('')}</div>
    <div class="legend"><span style="--sw:var(--brand)">${esc(now)}</span><span style="--sw:var(--surface-3)">${esc(before)}</span></div></div>`;
}

const panel = (p) => `<div class="card"><h3>${esc(t(p.title))}</h3><div class="list">${p.rows.map((r) => `<${r.link ? `a href="${esc(safeUrl(r.link))}"` : 'div'} class="li"><span style="min-width:0">${esc(r.primary)}${r.secondary ? `<div class="muted">${esc(r.secondary)}</div>` : ''}</span>${r.right ? `<strong class="nowrap">${esc(r.right)}</strong>` : ''}</${r.link ? 'a' : 'div'}>`).join('') || `<div class="muted">${esc(p.empty || t('Nothing here yet.'))}</div>`}</div></div>`;

export async function renderDashboard(view) {
  const d = await api('/dashboard');
  view.innerHTML = `
    <div class="cards">${d.cards.map(card).join('')}</div>
    ${d.compare ? `<div class="grid-2" style="margin-bottom:16px">${compare(d.compare)}${d.chart ? barChart(d.chart.title, d.chart.bars) : ''}</div>` : d.chart ? `<div style="margin-bottom:16px">${barChart(d.chart.title, d.chart.bars)}</div>` : ''}
    <div class="grid-3">${d.panels.map(panel).join('')}</div>`;
}
