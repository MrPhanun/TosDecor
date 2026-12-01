/** Administration → Design & theme: pick a theme, the sign-in and banner pictures, and the decorations. Changes preview live. */
import { $, $$, esc } from '../core/dom.js';
import { api, upload } from '../core/http.js';
import { can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { toast, busy } from '../core/ui.js';
import { setShop } from '../core/store.js';
import { THEMES, PICTURES, themeById, applyDesign, resolveDesign } from '../core/design.js';

const list = (v) => String(v || '').split('|').filter(Boolean);
const nameOf = (src, gallery) => PICTURES.find((p) => p.src === src)?.name || (gallery.includes(src) ? 'Uploaded picture' : src.split('/').pop());

const DIVIDER = [['theme', 'Theme default'], ['flags', 'Five-colour flags + Rumdul flower'], ['naga', 'Gold naga'], ['none', 'None']];
const GARLAND = [['theme', 'Theme default'], ['on', 'Show'], ['off', 'Hide']];
const WATERMARK = [['theme', 'Theme default'], ['village', 'Village scene'], ['naga', 'Gold naga'], ['none', 'None']];

export async function renderDesign(view) {
  const s = await api('/settings/design');
  const edit = can('design', 'edit');
  const saved = { theme: s.design_theme, login_image: s.design_login_image, banner_images: list(s.design_banner_images), divider: s.design_divider, garland: s.design_garland, watermark: s.design_watermark };
  const st = { ...saved, banner_images: [...saved.banner_images], gallery: list(s.design_gallery) };
  let dirty = false;

  // leaving the page without saving puts the saved look back
  const revert = () => { if (dirty) applyDesign(saved); window.removeEventListener('hashchange', revert); };
  window.addEventListener('hashchange', revert);

  const preview = () => { applyDesign(st, false); };
  const pictures = () => [...PICTURES.map((p) => p.src), ...st.gallery];

  const tile = (src, { selected, order = 0, kind }) => `
    <button type="button" class="pic-tile ${selected ? 'on' : ''}" data-${kind}="${esc(src)}" ${edit ? '' : 'disabled'} aria-pressed="${selected}">
      <span class="pic-img" style="background-image:url('${esc(src)}')"></span>
      ${order ? `<span class="pic-order">${order}</span>` : ''}
      ${st.gallery.includes(src) && edit ? `<span class="pic-del" data-del="${esc(src)}" title="Remove from gallery" role="button" aria-label="Remove picture">×</span>` : ''}
      <span class="pic-name">${esc(nameOf(src, st.gallery))}</span>
    </button>`;

  const opts = (k, items) => `<select class="input" id="d_${k}" ${edit ? '' : 'disabled'}>${items.map(([v, l]) => `<option value="${v}" ${st[k] === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`;

  const paint = () => {
    const th = themeById(st.theme);
    const r = resolveDesign(st);
    view.innerHTML = `
      <div class="alert ${dirty ? 'warn' : ''}" id="dState" style="margin-bottom:14px">${dirty ? '<b>Previewing</b> — this page already shows your choice. Press <b>Save design</b> to apply it for everyone.' : 'This is the look every visitor sees now. Pick a theme or pictures below to preview them here first.'}</div>

      <section class="card"><div class="card-head"><h3>1 · Theme</h3><span class="muted">Colours for light and dark mode, plus the theme's own pictures and decorations</span></div>
        <div class="theme-grid">${THEMES.map((x) => `
          <button type="button" class="theme-card ${x.id === st.theme ? 'on' : ''}" data-theme-id="${x.id}" ${edit ? '' : 'disabled'} aria-pressed="${x.id === st.theme}">
            <span class="theme-mock" style="--c0:${x.swatch[0]};--c1:${x.swatch[1]};--c2:${x.swatch[2]}">
              <span class="tm-bar"><i></i><b></b></span>
              <span class="tm-hero" style="background-image:linear-gradient(to right, ${x.swatch[0]} 35%, transparent 75%), url('${esc(x.banners[0])}')"></span>
              <span class="tm-cards"><i></i><i></i><i></i></span>
            </span>
            <span class="theme-name">${esc(x.name)} <span class="km">${esc(x.km)}</span></span>
            <span class="muted small">${esc(x.about)}</span>
          </button>`).join('')}
        </div>
      </section>

      <section class="card" style="margin-top:16px"><div class="card-head"><h3>2 · Pictures</h3>
        ${edit ? `<label class="btn btn-ghost btn-sm"><input type="file" id="dUpload" accept="image/jpeg,image/png,image/webp" hidden>Upload a picture</label>` : ''}</div>
        <p class="muted small" style="margin-top:0">Wide pictures work best (about 16 : 10). Uploads are resized to 1000 px. Built-in pictures can't be removed; uploaded ones show a × to remove them.</p>

        <h4>Sign-in page picture</h4>
        <div class="pic-grid">
          <button type="button" class="pic-tile ${!st.login_image ? 'on' : ''}" data-login="" ${edit ? '' : 'disabled'}><span class="pic-img" style="background-image:url('${esc(th.login)}')"></span><span class="pic-badge">Theme default</span><span class="pic-name">${esc(nameOf(th.login, st.gallery))}</span></button>
          ${pictures().map((p) => tile(p, { selected: st.login_image === p, kind: 'login' })).join('')}
        </div>

        <h4 style="margin-top:18px">Shop banner pictures <span class="muted small">— click in the order the slides should show (up to 6)</span></h4>
        <div class="pic-grid">
          <button type="button" class="pic-tile ${!st.banner_images.length ? 'on' : ''}" data-banner-default ${edit ? '' : 'disabled'}><span class="pic-img" style="background-image:url('${esc(th.banners[0])}')"></span><span class="pic-badge">Theme default</span><span class="pic-name">${th.banners.length} theme pictures</span></button>
          ${pictures().map((p) => tile(p, { selected: st.banner_images.includes(p), order: st.banner_images.indexOf(p) + 1, kind: 'banner' })).join('')}
        </div>
        <p class="muted small">Showing now: ${r.banners.map((b, i) => `${i + 1}. ${esc(nameOf(b, st.gallery))}`).join(' · ')}</p>
      </section>

      <section class="card" style="margin-top:16px"><div class="card-head"><h3>3 · Decorations</h3></div>
        <div class="form-grid">
          <div class="field"><label for="d_divider">Divider under headings, footer and receipts</label>${opts('divider', DIVIDER)}<span class="deco-prev" style="background-image:${r.divider === 'none' ? 'none' : `url('${r.divider === 'naga' ? '/img/naga-divider.webp' : '/img/flag-divider.svg'}')`}"></span></div>
          <div class="field"><label for="d_garland">Flag garland under the shop header</label>${opts('garland', GARLAND)}<span class="deco-prev garland" style="background-image:${r.garland === 'on' ? "url('/img/flag-garland.svg')" : 'none'}"></span></div>
          <div class="field"><label for="d_watermark">Watermark behind the staff menu</label>${opts('watermark', WATERMARK)}<span class="muted small">Showing now in the menu on the left.</span></div>
        </div>
      </section>

      ${edit ? `<div class="form-actions" style="margin-top:16px">
        <button class="btn btn-ghost" id="dReset" type="button">Reset to Sangkran village</button>
        <a class="btn btn-ghost" href="/login.html" target="_blank" rel="noopener">Open sign-in page ↗</a>
        <a class="btn btn-ghost" href="/#/home" target="_blank" rel="noopener">Open shop ↗</a>
        <button class="btn btn-primary" id="dSave" type="button">Save design</button></div>` : ''}`;
    bind();
  };

  const change = (fn) => { fn(); dirty = true; preview(); paint(); };

  function bind() {
    if (!edit) return;
    $$('[data-theme-id]', view).forEach((b) => b.addEventListener('click', () => change(() => { st.theme = b.dataset.themeId; })));
    $$('[data-login]', view).forEach((b) => b.addEventListener('click', (e) => { if (e.target.closest('[data-del]')) return; change(() => { st.login_image = b.dataset.login; }); }));
    $('[data-banner-default]', view)?.addEventListener('click', () => change(() => { st.banner_images = []; }));
    $$('[data-banner]', view).forEach((b) => b.addEventListener('click', (e) => {
      if (e.target.closest('[data-del]')) return;
      const src = b.dataset.banner;
      if (!st.banner_images.includes(src) && st.banner_images.length >= 6) { toast('Up to 6 banner pictures', true); return; }
      change(() => { st.banner_images = st.banner_images.includes(src) ? st.banner_images.filter((x) => x !== src) : [...st.banner_images, src]; });
    }));
    $$('[data-del]', view).forEach((x) => x.addEventListener('click', (e) => {
      e.stopPropagation();
      const src = x.dataset.del;
      if (!confirm('Remove this picture from the gallery?')) return;
      change(() => { st.gallery = st.gallery.filter((p) => p !== src); st.banner_images = st.banner_images.filter((p) => p !== src); if (st.login_image === src) st.login_image = ''; });
    }));
    ['divider', 'garland', 'watermark'].forEach((k) => $(`#d_${k}`, view).addEventListener('change', (e) => change(() => { st[k] = e.target.value; })));
    $('#dUpload', view)?.addEventListener('change', async (e) => {
      const f = e.target.files[0]; if (!f) return;
      try {
        const { path } = await upload(f);
        if (st.gallery.length >= 40) { toast('The gallery is full (40 pictures) — remove one first', true); return; }
        change(() => { st.gallery = [...st.gallery, path]; });
        toast('Picture added — choose where to use it');
      } catch (err) { toast(err.message, true); }
    });
    $('#dReset', view).addEventListener('click', () => change(() => Object.assign(st, { theme: 'sangkran', login_image: '', banner_images: [], divider: 'theme', garland: 'theme', watermark: 'theme' })));
    $('#dSave', view).addEventListener('click', (e) => busy(e.target, async () => {
      const r = await api('/settings/design', { method: 'PUT', body: {
        design_theme: st.theme, design_login_image: st.login_image || null, design_banner_images: st.banner_images.join('|') || null,
        design_gallery: st.gallery.join('|') || null, design_divider: st.divider, design_garland: st.garland, design_watermark: st.watermark,
      } });
      Object.assign(saved, { theme: r.design_theme, login_image: r.design_login_image, banner_images: list(r.design_banner_images), divider: r.design_divider, garland: r.design_garland, watermark: r.design_watermark });
      const pub = await api('/public/settings');
      setShop(pub);
      applyDesign(pub.design);
      dirty = false;
      toast(t('Saved'));
      paint();
    }));
  }

  paint();
}
