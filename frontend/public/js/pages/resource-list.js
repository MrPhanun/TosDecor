/**
 * Generic list screen for every entry in RESOURCES: tabs, filters, search, sortable columns, paging,
 * trash + restore (soft-deleted records), Excel (CSV) export, row actions and the add / edit form.
 */
import { $, $$, esc } from '../core/dom.js';
import { api, download } from '../core/http.js';
import { can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { toast, loading } from '../core/ui.js';
import { lookup, clearLookups } from '../core/lookup.js';
import { openForm } from './resource-form.js';

function filterControl(f, lists) {
  const id = 'flt_' + f.param;
  if (['date', 'month'].includes(f.t)) return `<label class="flt"><span>${esc(t(f.label))}</span><input class="input" type="${f.t}" id="${id}" value="${esc(f.def || '')}"></label>`;
  const opts = [{ value: '', label: `${t('All')}` }, ...(f.from ? lists[f.param].map((o) => ({ value: o.id, label: o.label })) : f.options)];
  return `<label class="flt"><span>${esc(t(f.label))}</span><select class="input" id="${id}">${opts.map((o) => `<option value="${esc(o.value)}" ${String(o.value) === String(f.def ?? '') ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}</select></label>`;
}

/**
 * @param {HTMLElement} view
 * @param {object} cfg resource definition (see config/resources.js)
 * @param {object} [opts] { initial: {param: value} } preset filters from the URL
 */
export async function renderList(view, cfg, opts = {}) {
  const mod = cfg.module || cfg.endpoint;
  const perm = (a) => (cfg.owner ? !(cfg.deny || []).includes(a) : can(mod, a)) && !(cfg.deny || []).includes(a);
  const state = { q: '', page: 1, rows: [], tab: cfg.tabs?.[0]?.value ?? null, sort: cfg.defaultSort || null, dir: 'desc', trashed: false, ...opts.initial };
  const filters = (cfg.filters || []).filter((f) => !f.module || can(f.module));
  const lists = {};
  for (const f of filters) if (f.from) lists[f.param] = await lookup(f.from);
  const buttons = (cfg.buttons || []).filter((b) => !b.perm || can(...b.perm));

  view.innerHTML = `
    ${cfg.intro ? `<div class="alert" style="margin-bottom:14px">${cfg.intro}</div>` : ''}
    ${cfg.tabs ? `<div class="tabs" id="tabs">${cfg.tabs.map((tb) => `<button class="tab ${String(tb.value) === String(state.tab) ? 'active' : ''}" data-v="${esc(tb.value)}">${esc(t(tb.label))}</button>`).join('')}</div>` : ''}
    <div id="above"></div>
    <div class="toolbar">
      ${filters.map((f) => filterControl({ ...f, def: state[f.param] ?? f.def }, lists)).join('')}
      ${cfg.noSearch ? '' : `<input class="input search" id="q" type="search" value="${esc(state.q || '')}" placeholder="${t('Search')}…" aria-label="${t('Search')}">`}
      <span class="spacer"></span>
      ${cfg.soft && perm('delete') ? `<label class="check small"><input type="checkbox" id="trashed"> ${t('Trash')}</label>` : ''}
      ${buttons.map((b, i) => `<button class="btn ${b.cls || 'btn-ghost'}" data-btn="${i}">${esc(t(b.label))}</button>`).join('')}
      ${cfg.export && perm('export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}
      ${cfg.fields && perm('add') && !cfg.noAdd ? `<button class="btn btn-primary" id="add">+ ${esc(cfg.addLabel || t('Add') + ' ' + cfg.noun)}</button>` : ''}
    </div>
    <div class="table-wrap"><table class="responsive">
      <thead><tr>${cfg.cols.map(([h, , o = {}]) => `<th class="${o.sort ? 'sortable' : ''} ${o.cls || ''}" data-sort="${o.sort || ''}">${esc(t(h))}<span class="arrow"></span></th>`).join('')}<th></th></tr></thead>
      <tbody id="rows"><tr><td colspan="${cfg.cols.length + 1}">${loading()}</td></tr></tbody>
    </table></div>
    <div class="pager" id="pager"></div>`;

  const query = (extra = {}) => {
    const p = new URLSearchParams({ page: state.page, per_page: cfg.perPage || 15, ...(cfg.params || {}), ...extra });
    if (state.q) p.set('q', state.q);
    if (state.tab !== null && state.tab !== '') p.set(cfg.tabParam || 'status', state.tab);
    if (state.sort) { p.set('sort', state.sort); p.set('dir', state.dir); }
    if (state.trashed) p.set('trashed', 1);
    for (const f of filters) { const v = $('#flt_' + f.param)?.value; if (v) p.set(f.param, v); }
    return p.toString();
  };

  const actionsFor = (r) => {
    if (state.trashed) return `<button class="btn btn-ghost btn-sm" data-act="restore" data-id="${r.id}">${t('Restore')}</button>`;
    return [
      ...(cfg.actions || []).filter((a) => (!a.perm || can(...a.perm)) && (!a.show || a.show(r))).map((a) => `<button class="btn ${a.cls || 'btn-ghost'} btn-sm" data-act="${a.id}" data-id="${r.id}">${esc(t(typeof a.label === 'function' ? a.label(r) : a.label))}</button>`),
      cfg.fields && perm('edit') && !cfg.noEdit && (!cfg.canEdit || cfg.canEdit(r)) ? `<button class="btn btn-ghost btn-sm" data-act="edit" data-id="${r.id}">${t('Edit')}</button>` : '',
      perm('delete') && !cfg.noDelete && (!cfg.canDelete || cfg.canDelete(r)) ? `<button class="btn btn-danger btn-sm" data-act="del" data-id="${r.id}">${t('Delete')}</button>` : '',
    ].join('');
  };

  async function load() {
    try {
      const res = await api(`/${cfg.endpoint}?${query()}`);
      state.rows = res.data;
      $('#rows').innerHTML = state.rows.length
        ? state.rows.map((r) => `<tr class="${cfg.rowClick ? 'clickable' : ''}" data-id="${r.id}">${cfg.cols.map(([h, fn, o = {}]) => `<td data-label="${esc(t(h))}" class="${o.cls || ''}">${fn(r)}</td>`).join('')}<td class="actions">${actionsFor(r)}</td></tr>`).join('')
        : `<tr><td colspan="${cfg.cols.length + 1}" class="empty">${esc(cfg.empty || t('Nothing here yet.'))}</td></tr>`;
      $('#pager').innerHTML = `<span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span>
        <div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>`;
      $('#prev').onclick = () => { state.page--; load(); };
      $('#next').onclick = () => { state.page++; load(); };
      $$('th.sortable').forEach((th) => { th.querySelector('.arrow').textContent = th.dataset.sort === state.sort ? (state.dir === 'asc' ? '▲' : '▼') : ''; });
      cfg.afterLoad?.(res, ctx);
    } catch (err) {
      $('#rows').innerHTML = `<tr><td colspan="${cfg.cols.length + 1}" class="empty">${esc(err.message)}</td></tr>`;
    }
  }
  const reload = () => { state.page = 1; return load(); };

  /** PUT the row back with some fields changed (approve / mark as … buttons) */
  async function patch(row, changes) {
    const body = {};
    for (const f of cfg.fields || []) if (f.t !== 'password') body[f.k] = row[f.k] ?? null;
    await api(`/${cfg.endpoint}/${row.id}`, { method: 'PUT', body: { ...body, ...changes } });
  }

  const ctx = { cfg, reload: load, patch, rows: () => state.rows, query, view };
  const builtins = {
    edit: (row) => openForm(cfg, row, load),
    async del(row) {
      if (!confirm(cfg.soft ? `Move this ${cfg.noun} to the trash? You can restore it later.` : `Delete this ${cfg.noun}? This cannot be undone.`)) return;
      await api(`/${cfg.endpoint}/${row.id}`, { method: 'DELETE' });
      clearLookups(); toast(t('Deleted')); load();
    },
    async restore(row) { await api(`/${cfg.endpoint}/${row.id}/restore`, { method: 'POST' }); clearLookups(); toast('Restored'); load(); },
  };

  let timer;
  $('#q')?.addEventListener('input', (e) => { clearTimeout(timer); timer = setTimeout(() => { state.q = e.target.value.trim(); reload(); }, 300); });
  $('#add')?.addEventListener('click', () => (cfg.onAdd ? cfg.onAdd(ctx) : openForm(cfg, null, load)));
  $('#export')?.addEventListener('click', (e) => { e.target.disabled = true; download(`/${cfg.endpoint}?${query({ export: 'csv', page: 1 })}`, `${cfg.endpoint}.csv`).catch((err) => toast(err.message, true)).finally(() => { e.target.disabled = false; }); });
  $('#trashed')?.addEventListener('change', (e) => { state.trashed = e.target.checked; reload(); });
  $('#tabs')?.addEventListener('click', (e) => {
    const b = e.target.closest('.tab'); if (!b) return;
    $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b));
    state.tab = b.dataset.v; reload();
  });
  filters.forEach((f) => $('#flt_' + f.param).addEventListener('change', reload));
  $$('th.sortable').forEach((th) => th.addEventListener('click', () => {
    if (state.sort === th.dataset.sort) state.dir = state.dir === 'asc' ? 'desc' : 'asc'; else { state.sort = th.dataset.sort; state.dir = 'asc'; }
    reload();
  }));
  view.querySelectorAll('[data-btn]').forEach((b) => b.addEventListener('click', async () => {
    try { await buttons[b.dataset.btn].run(ctx); } catch (err) { toast(err.message, true); }
  }));
  $('#rows').addEventListener('click', async (e) => {
    const button = e.target.closest('button[data-act]');
    const tr = e.target.closest('tr[data-id]');
    if (!button && tr && cfg.rowClick && !e.target.closest('a')) { cfg.rowClick(state.rows.find((r) => String(r.id) === tr.dataset.id), ctx); return; }
    if (!button) return;
    const row = state.rows.find((r) => String(r.id) === button.dataset.id);
    const custom = (cfg.actions || []).find((a) => a.id === button.dataset.act);
    button.disabled = true;
    try { await (custom ? custom.run(row, ctx) : builtins[button.dataset.act](row)); } catch (err) { toast(err.message, true); } finally { button.disabled = false; }
  });

  if (cfg.above) cfg.above($('#above'), ctx);
  await load();
  return ctx;
}
