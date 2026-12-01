/**
 * Add / edit form generated from a resource definition.
 * field: { k, l, t (text|number|money|date|datetime|textarea|select|multi|bool|image|email|url|password|variant), o (options), from (lookup),
 *          req, full, def, help, step, min, max, show(row) }
 */
import { $, $$, esc, safeUrl } from '../core/dom.js';
import { api, upload } from '../core/http.js';
import { modal, toast, fieldErrors } from '../core/ui.js';
import { lookup, clearLookups } from '../core/lookup.js';
import { t } from '../core/i18n.js';

const required = (f, row) => f.req && !(f.t === 'password' && row);

function value(f, row) {
  const v = row ? row[f.k] : (typeof f.def === 'function' ? f.def() : f.def);
  if (v === null || v === undefined) return f.t === 'multi' ? [] : '';
  if (f.t === 'date') return String(v).slice(0, 10);
  if (f.t === 'datetime') return String(v).slice(0, 16).replace(' ', 'T');
  if (f.t === 'bool') return v === true || v === 1 || v === '1' ? '1' : '0';
  return v;
}

function input(f, row, lists) {
  const id = 'f_' + f.k;
  const v = value(f, row);
  const req = required(f, row) ? 'required' : '';
  switch (f.t) {
    case 'textarea': return `<textarea class="input" id="${id}" rows="${f.rows || 3}" ${req}>${esc(v)}</textarea>`;
    case 'bool': return `<select class="input" id="${id}"><option value="1" ${v === '1' ? 'selected' : ''}>${t('Yes')}</option><option value="0" ${v === '0' ? 'selected' : ''}>${t('No')}</option></select>`;
    case 'select': {
      const opts = f.from ? [{ value: '', label: '— Select —' }, ...lists[f.k].map((o) => ({ value: o.id, label: o.label }))] : f.o;
      return `<select class="input" id="${id}" ${req}>${opts.map((o) => `<option value="${esc(o.value)}" ${String(o.value) === String(v) ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}</select>`;
    }
    case 'multi': {
      const sel = (Array.isArray(v) ? v : []).map(String);
      return `<select class="input" id="${id}" multiple size="6">${lists[f.k].map((o) => `<option value="${esc(o.id)}" ${sel.includes(String(o.id)) ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}</select><span class="help">Ctrl / ⌘-click to pick several.</span>`;
    }
    case 'variant': return `<input class="input" id="${id}_q" placeholder="Type a product name or SKU…" autocomplete="off" value="${esc(row?.[f.k + '_label'] || '')}"><input type="hidden" id="${id}" value="${esc(v)}"><select class="input" id="${id}_pick" size="5" hidden></select>`;
    case 'image': return `<div class="inline"><img class="thumb" id="p_${f.k}" alt="" ${v ? `src="${esc(safeUrl(v))}"` : 'hidden'} style="width:64px;height:64px"><input type="hidden" id="${id}" value="${esc(v)}"><input type="file" id="u_${f.k}" accept="image/*"><span class="muted" id="s_${f.k}"></span></div>`;
    default: {
      const type = { number: 'number', money: 'number', date: 'date', datetime: 'datetime-local', email: 'email', url: 'url', password: 'password' }[f.t] || 'text';
      const attrs = [f.t === 'money' ? 'step="0.01" min="0"' : '', f.step ? `step="${f.step}"` : '', f.min !== undefined ? `min="${f.min}"` : '', f.max !== undefined ? `max="${f.max}"` : '', f.t === 'password' ? 'autocomplete="new-password"' : '', f.ph ? `placeholder="${esc(f.ph)}"` : ''].join(' ');
      return `<input class="input" id="${id}" type="${type}" ${attrs} value="${esc(v)}" ${req}>`;
    }
  }
}

export function formHtml(fields, row, lists, submitLabel) {
  return `<form id="rf" novalidate>
    <div class="form-grid">${fields.map((f) => `
      <div class="field ${f.full || ['textarea', 'multi'].includes(f.t) ? 'full' : ''}" data-k="${f.k}">
        <label for="f_${f.k}">${esc(t(f.l))}${required(f, row) ? ' *' : ''}</label>
        ${input(f, row, lists)}
        ${f.help ? `<span class="help">${esc(f.help)}</span>` : ''}
        <span class="err" id="e_${f.k}"></span>
      </div>`).join('')}</div>
    <div class="form-actions"><button type="button" class="btn btn-ghost" id="rfCancel">${t('Cancel')}</button><button class="btn btn-primary" type="submit">${esc(submitLabel || (row ? t('Save changes') : t('Save')))}</button></div>
  </form>`;
}

export function collect(fields, fixed = {}) {
  const body = { ...fixed };
  for (const f of fields) {
    const el = $('#f_' + f.k);
    if (!el) continue;
    let v;
    if (f.t === 'multi') v = [...el.selectedOptions].map((o) => Number(o.value));
    else if (f.t === 'bool') v = el.value === '1';
    else v = el.value;
    if (f.t === 'password' && !v) continue;
    if (v === '' && f.t !== 'multi') v = null;
    if (f.t === 'datetime' && v) v = v.replace('T', ' ');
    body[f.k] = v;
  }
  return body;
}

export function bindInputs(fields) {
  for (const f of fields.filter((x) => x.t === 'image')) {
    $('#u_' + f.k).addEventListener('change', async (e) => {
      const file = e.target.files[0];
      if (!file) return;
      $('#s_' + f.k).textContent = 'Uploading…';
      try {
        const { path } = await upload(file);
        $('#f_' + f.k).value = path;
        Object.assign($('#p_' + f.k), { src: path, hidden: false });
        $('#s_' + f.k).textContent = '';
      } catch (err) { $('#s_' + f.k).textContent = ''; toast(err.message, true); }
    });
  }
  for (const f of fields.filter((x) => x.t === 'variant')) {
    const q = $('#f_' + f.k + '_q');
    const pick = $('#f_' + f.k + '_pick');
    let timer;
    q.addEventListener('input', () => {
      clearTimeout(timer);
      $('#f_' + f.k).value = '';
      timer = setTimeout(async () => {
        if (q.value.trim().length < 2) { pick.hidden = true; return; }
        const rows = await api('/variants?q=' + encodeURIComponent(q.value.trim()));
        pick.innerHTML = rows.map((r) => `<option value="${r.id}">${esc(r.label)} — stock ${r.stock}</option>`).join('') || '<option disabled>No match</option>';
        pick.hidden = false;
      }, 250);
    });
    const choose = () => { const o = pick.selectedOptions[0]; if (!o || o.disabled) return; $('#f_' + f.k).value = o.value; q.value = o.textContent; pick.hidden = true; };
    pick.addEventListener('change', choose);
    pick.addEventListener('click', choose);
  }
  // conditional fields: show(row-like values)
  const conditional = fields.filter((x) => x.show);
  const refresh = () => {
    const values = collect(fields);
    for (const f of conditional) $(`#rf .field[data-k="${f.k}"]`).hidden = !f.show(values);
  };
  if (conditional.length) { $$('#rf .input').forEach((el) => el.addEventListener('change', refresh)); refresh(); }
}

export async function listsFor(fields) {
  const lists = {};
  for (const f of fields) if (f.from) lists[f.k] = await lookup(f.from);
  return lists;
}

/** @param cfg resource definition  @param row existing record or null  @param onSaved callback(savedRow) */
export async function openForm(cfg, row, onSaved) {
  const fields = cfg.fields.filter((f) => !f.when || f.when(row));
  const lists = await listsFor(fields);
  modal.open(row ? `${t('Edit')} ${cfg.noun}` : (cfg.addLabel || `${t('Add')} ${cfg.noun}`), formHtml(fields, row, lists), { wide: fields.length > 8 });
  $('#rfCancel').onclick = modal.close;
  bindInputs(fields);
  $('#rf').onsubmit = async (e) => {
    e.preventDefault();
    const btn = $('#rf button[type=submit]');
    btn.disabled = true;
    try {
      const path = row ? (cfg.updatePath ? cfg.updatePath(row) : `/${cfg.endpoint}/${row.id}`) : `/${cfg.endpoint}`;
      let body = collect(fields, cfg.fixed);
      if (cfg.beforeSave) body = cfg.beforeSave(body, row);
      const saved = await api(path, { method: row ? 'PUT' : 'POST', body });
      clearLookups();
      modal.close();
      toast(row ? t('Saved') : `${cfg.noun.replace(/^./, (c) => c.toUpperCase())} added`);
      onSaved?.(saved);
    } catch (err) {
      fieldErrors(err.errors, $('#rf'));
      toast(err.message, true);
      btn.disabled = false;
    }
  };
}
