/**
 * Product management: list with filters, and an editor with photo gallery, variants (size, colour), SKU / barcode,
 * cost and selling price, and the "Khmer New Year Special" tag. A Seller's changes wait for the Manager's approval.
 */
import { $, $$, esc, safeUrl, hashParams } from '../core/dom.js';
import { api, upload, download } from '../core/http.js';
import { can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { money, badge, ftime } from '../core/format.js';
import { lookup, clearLookups } from '../core/lookup.js';
import { toast, modal, busy, loading, fieldErrors } from '../core/ui.js';

const imgCell = (src) => (src ? `<img class="thumb" src="${esc(safeUrl(src))}" alt="">` : '<span class="thumb"></span>');

export async function renderProducts(view) {
  const p = hashParams();
  const state = { q: '', status: '', category_id: '', special: '', low: '', page: 1, sort: '', dir: 'desc', trashed: false };
  const cats = await lookup('categories');
  view.innerHTML = `
    <div class="tabs" id="tabs">${[['', 'All'], ['pending', 'Waiting for approval'], ['active', 'Active'], ['inactive', 'Hidden'], ['rejected', 'Rejected']].map(([v, l], i) => `<button class="tab ${i ? '' : 'active'}" data-v="${v}">${l}</button>`).join('')}</div>
    <div class="toolbar">
      <label class="flt"><span>Category</span><select class="input" id="cat"><option value="">${t('All')}</option>${cats.map((c) => `<option value="${c.id}">${esc(c.label)}</option>`).join('')}</select></label>
      <label class="check small"><input type="checkbox" id="special"> ✦ KNY specials</label><label class="check small"><input type="checkbox" id="low"> Low stock</label>
      <input class="input search" id="q" type="search" placeholder="Name, SKU or scan a barcode…">
      <span class="spacer"></span>
      ${can('products', 'delete') ? `<label class="check small"><input type="checkbox" id="trashed"> ${t('Trash')}</label>` : ''}
      ${can('products', 'export') ? `<button class="btn btn-ghost" id="export">⬇ ${t('Export Excel')}</button>` : ''}
      ${can('products', 'add') ? '<button class="btn btn-primary" id="add">+ Add product</button>' : ''}
    </div>
    ${can('approvals', 'edit') ? '' : '<p class="muted small">New products and price or discount changes are sent to the Manager for approval.</p>'}
    <div class="table-wrap"><table class="responsive"><thead><tr><th class="sortable" data-sort="name">Product</th><th>Category</th><th>Status</th><th class="num sortable" data-sort="min_price">Price</th><th class="num sortable" data-sort="stock">Stock</th><th>Variants</th><th class="sortable" data-sort="created_at">Added</th><th></th></tr></thead><tbody id="rows"></tbody></table></div>
    <div class="pager" id="pager"></div>`;

  async function load() {
    const q = new URLSearchParams({ page: state.page });
    for (const k of ['q', 'status', 'category_id', 'sort']) if (state[k]) q.set(k, state[k]);
    if (state.sort) q.set('dir', state.dir);
    if (state.special) q.set('special', 1);
    if (state.low) q.set('low', 1);
    if (state.trashed) q.set('trashed', 1);
    const res = await api('/products?' + q);
    $('#rows').innerHTML = res.data.map((r) => `<tr data-id="${r.id}" class="clickable">
      <td data-label="Product"><div class="cell-flex">${imgCell(r.image)}<div><b>${esc(r.name)}</b> ${r.is_kny_special ? '<span class="badge tag-kny">✦ KNY</span>' : ''}<div class="muted">${esc(r.name_km || '')}</div></div></div></td>
      <td data-label="Category">${esc(r.category_name || '—')}${r.brand_name ? `<div class="muted">${esc(r.brand_name)}</div>` : ''}</td>
      <td data-label="Status">${badge(r.status)}${r.pending_approvals ? ` <span class="badge warn">${r.pending_approvals} waiting</span>` : ''}</td>
      <td class="num" data-label="Price">${r.min_price === r.max_price ? money(r.min_price) : `${money(r.min_price)}–${money(r.max_price)}`}</td>
      <td class="num" data-label="Stock"><b class="${r.low_variants ? 'neg' : ''}">${r.stock}</b>${r.low_variants ? `<div class="small neg">${r.low_variants} low</div>` : ''}</td>
      <td data-label="Variants">${r.variant_count}</td><td data-label="Added">${ftime(r.created_at)}<div class="muted">${esc(r.created_by_name || '')}</div></td>
      <td class="actions">${state.trashed ? `<button class="btn btn-ghost btn-sm" data-restore="${r.id}">${t('Restore')}</button>` : `${can('products', 'edit') ? `<button class="btn btn-ghost btn-sm" data-edit="${r.id}">${t('Edit')}</button>` : ''}${can('products', 'delete') ? `<button class="btn btn-danger btn-sm" data-del="${r.id}">${t('Delete')}</button>` : ''}`}</td></tr>`).join('')
      || `<tr><td colspan="8" class="empty">${t('No results.')}</td></tr>`;
    $('#pager').innerHTML = `<span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>`;
    $('#prev').onclick = () => { state.page--; load(); };
    $('#next').onclick = () => { state.page++; load(); };
  }
  const reload = () => { state.page = 1; load(); };
  let timer;
  $('#q').oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { state.q = e.target.value.trim(); reload(); }, 300); };
  $('#cat').onchange = (e) => { state.category_id = e.target.value; reload(); };
  $('#special').onchange = (e) => { state.special = e.target.checked; reload(); };
  $('#low').onchange = (e) => { state.low = e.target.checked; reload(); };
  $('#trashed')?.addEventListener('change', (e) => { state.trashed = e.target.checked; reload(); });
  $('#tabs').onclick = (e) => { const b = e.target.closest('.tab'); if (!b) return; $$('#tabs .tab').forEach((x) => x.classList.toggle('active', x === b)); state.status = b.dataset.v; reload(); };
  $$('th.sortable').forEach((th) => th.addEventListener('click', () => { state.dir = state.sort === th.dataset.sort && state.dir === 'asc' ? 'desc' : 'asc'; state.sort = th.dataset.sort; reload(); }));
  $('#add')?.addEventListener('click', () => openEditor(null, load));
  $('#export')?.addEventListener('click', (e) => busy(e.target, () => download('/products?export=csv', 'products.csv')));
  $('#rows').addEventListener('click', async (e) => {
    const b = e.target.closest('button');
    if (b?.dataset.del) { if (!confirm('Move this product to the trash? It disappears from the shop; you can restore it.')) return; await busy(b, () => api(`/products/${b.dataset.del}`, { method: 'DELETE' })); toast(t('Deleted')); return load(); }
    if (b?.dataset.restore) { await busy(b, () => api(`/products/${b.dataset.restore}/restore`, { method: 'POST' })); toast('Restored'); return load(); }
    const tr = e.target.closest('tr[data-id]');
    if (tr && !state.trashed && (b?.dataset.edit || !b)) openEditor(Number(tr.dataset.id), load);
  });
  await load();
  if (p.get('edit')) openEditor(Number(p.get('edit')), load);
  if (p.get('new') && can('products', 'add')) openEditor(null, load);
}

const blankVariant = () => ({ id: null, size: '', color: '', sku: '', barcode: '', cost_price: '', price: '', sale_price: '', stock: 0, reorder_point: 5, active: 1 });

async function openEditor(id, onSaved) {
  modal.open(id ? 'Edit product' : 'Add product', loading(), { wide: true });
  const [cats, brands, units, data] = await Promise.all([lookup('categories'), lookup('brands'), lookup('units'), id ? api(`/products/${id}`) : null]);
  const p = data?.product || { name: '', name_km: '', description: '', category_id: '', brand_id: '', unit_id: '', images: [], is_kny_special: 0, status: 'active' };
  let images = [...(p.images || [])];
  let variants = data ? data.variants.filter((v) => v.active).map((v) => ({ ...v })) : [blankVariant()];
  const pending = data?.pending || [];
  const direct = can('approvals', 'edit');
  const sel = (list, v) => `<option value="">— Select —</option>${list.map((o) => `<option value="${o.id}" ${String(o.id) === String(v) ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}`;

  const body = modal.open(id ? `Edit: ${p.name}` : 'Add product', `
    ${pending.length ? `<div class="alert warn" style="margin-bottom:12px"><b>Waiting for approval:</b><ul style="margin:4px 0 0;padding-left:18px">${pending.map((a) => `<li>${esc(a.summary)}</li>`).join('')}</ul></div>` : ''}
    ${p.status === 'rejected' ? '<div class="alert danger" style="margin-bottom:12px">This product was rejected. Saving sends it for approval again.</div>' : ''}
    <form id="pe" novalidate class="stack">
      <div class="form-grid">
        <div class="field"><label for="p_name">Name (English) *</label><input class="input" id="p_name" value="${esc(p.name)}" required><span class="err" id="e_name"></span></div>
        <div class="field"><label for="p_name_km">Name (Khmer)</label><input class="input km" id="p_name_km" value="${esc(p.name_km || '')}"></div>
        <div class="field"><label for="p_cat">Category *</label><select class="input" id="p_cat" required>${sel(cats, p.category_id)}</select><span class="err" id="e_category_id"></span></div>
        <div class="field"><label for="p_brand">Brand</label><select class="input" id="p_brand">${sel(brands, p.brand_id)}</select></div>
        <div class="field"><label for="p_unit">Unit</label><select class="input" id="p_unit">${sel(units, p.unit_id)}</select></div>
        <div class="field"><label>Shop</label><label class="check"><input type="checkbox" id="p_kny" ${p.is_kny_special ? 'checked' : ''}> ✦ Khmer New Year Special</label>
          ${direct && id && ['active', 'inactive'].includes(p.status) ? `<label class="check"><input type="checkbox" id="p_hidden" ${p.status === 'inactive' ? 'checked' : ''}> Hide from the shop</label>` : ''}</div>
        <div class="field full"><label for="p_desc">Description</label><textarea class="input" id="p_desc" rows="3">${esc(p.description || '')}</textarea></div>
        <div class="field full"><label>Photos (first one is the main photo)</label><div class="gallery-edit" id="gal"></div><span class="err" id="e_images"></span></div>
      </div>
      <div><div class="card-head"><b>Variants</b><button type="button" class="btn btn-ghost btn-sm" id="addVar">+ Variant</button></div>
        <div class="table-wrap" style="box-shadow:none"><table class="variants"><thead><tr><th>Size</th><th>Colour</th><th>SKU *</th><th>Barcode</th><th>Cost *</th><th>Price *</th><th>Sale price</th><th>${id ? 'Stock' : 'Opening stock'}</th><th>Reorder at</th><th></th></tr></thead><tbody id="vars"></tbody></table></div>
        <span class="err" id="e_variants"></span>
        <p class="muted small">${direct ? 'Price and sale-price changes apply at once.' : 'Price and sale-price changes are sent to the Manager; the old price stays until approved.'} Stock changes go through purchase orders and stock adjustments.</p></div>
      <div class="form-actions">${id ? `<button type="button" class="btn btn-ghost" id="labels">Print shelf labels</button>` : ''}<button type="button" class="btn btn-ghost" id="pCancel">${t('Cancel')}</button><button class="btn btn-primary">${id ? t('Save changes') : 'Create product'}</button></div>
    </form>`, { wide: true });

  const paintGallery = () => {
    $('#gal', body).innerHTML = images.map((src, i) => `<figure><img src="${esc(safeUrl(src))}" alt=""><button type="button" data-rm="${i}" aria-label="Remove photo">×</button></figure>`).join('')
      + (images.length < 8 ? '<label class="upload-tile" title="Add photo">+<input type="file" accept="image/*" id="upImg" multiple></label>' : '');
    $$('[data-rm]', body).forEach((b) => b.addEventListener('click', () => { images.splice(Number(b.dataset.rm), 1); paintGallery(); }));
    $('#upImg', body)?.addEventListener('change', async (e) => {
      for (const f of [...e.target.files].slice(0, 8 - images.length)) {
        try { images.push((await upload(f)).path); } catch (err) { toast(err.message, true); }
      }
      paintGallery();
    });
  };
  const cell = (i, k, type = 'text', extra = '') => `<td><input class="input" data-i="${i}" data-k="${k}" type="${type}" ${type === 'number' ? 'step="0.01" min="0"' : ''} value="${esc(variants[i][k] ?? '')}" ${extra}><div class="err" id="e_variants_${i}_${k}"></div></td>`;
  const paintVariants = () => {
    $('#vars', body).innerHTML = variants.map((v, i) => `<tr>${cell(i, 'size')}${cell(i, 'color')}${cell(i, 'sku', 'text', 'required style="text-transform:uppercase"')}${cell(i, 'barcode')}${cell(i, 'cost_price', 'number')}${cell(i, 'price', 'number')}${cell(i, 'sale_price', 'number')}
      <td>${v.id ? `<b>${v.stock}</b>` : `<input class="input" data-i="${i}" data-k="stock" type="number" min="0" step="1" value="${esc(v.stock)}">`}</td>${cell(i, 'reorder_point', 'number', 'step="1"')}
      <td>${variants.length > 1 ? `<button type="button" class="btn btn-danger btn-sm" data-rmv="${i}" title="${v.id ? 'Switch off this variant' : 'Remove'}">×</button>` : ''}</td></tr>`).join('');
    $$('#vars input', body).forEach((inp) => inp.addEventListener('input', () => { variants[inp.dataset.i][inp.dataset.k] = inp.value; }));
    $$('[data-rmv]', body).forEach((b) => b.addEventListener('click', () => { variants.splice(Number(b.dataset.rmv), 1); paintVariants(); }));
  };
  paintGallery();
  paintVariants();
  $('#addVar', body).onclick = () => { const last = variants[variants.length - 1]; variants.push({ ...blankVariant(), cost_price: last?.cost_price || '', price: last?.price || '', reorder_point: last?.reorder_point ?? 5 }); paintVariants(); };
  $('#pCancel', body).onclick = modal.close;
  $('#labels', body)?.addEventListener('click', () => { modal.close(); location.hash = `#/doc?type=label&variant=${variants[0].id}&copies=8`; });

  const submit = async (confirmDuplicate = false) => {
    const payload = {
      name: $('#p_name', body).value.trim(), name_km: $('#p_name_km', body).value.trim() || null, description: $('#p_desc', body).value.trim() || null,
      category_id: $('#p_cat', body).value || null, brand_id: $('#p_brand', body).value || null, unit_id: $('#p_unit', body).value || null,
      images, is_kny_special: $('#p_kny', body).checked, confirm_duplicate: confirmDuplicate,
      variants: variants.map((v) => ({ id: v.id || null, size: v.size || null, color: v.color || null, sku: String(v.sku || '').trim(), barcode: v.barcode || null, cost_price: v.cost_price === '' ? null : Number(v.cost_price),
        price: v.price === '' ? null : Number(v.price), sale_price: v.sale_price === '' || v.sale_price === null ? null : Number(v.sale_price), stock: v.id ? undefined : Number(v.stock || 0), reorder_point: Number(v.reorder_point || 0), active: true })),
    };
    if ($('#p_hidden', body)) payload.status = $('#p_hidden', body).checked ? 'inactive' : 'active';
    try {
      const r = await api(id ? `/products/${id}` : '/products', { method: id ? 'PUT' : 'POST', body: payload });
      clearLookups();
      modal.close();
      toast(r.pending_approval ? 'Product saved — waiting for the Manager’s approval' : r.pending_requests ? `Saved — ${r.pending_requests} change(s) sent for approval` : t('Saved'));
      onSaved();
    } catch (err) {
      if (err.status === 409 && confirm(`${err.message}\n\nSave anyway?`)) return submit(true);
      fieldErrors(err.errors, body);
      toast(err.message, true);
    }
  };
  $('#pe', body).onsubmit = (e) => { e.preventDefault(); busy(e.submitter, () => submit()); };
}
