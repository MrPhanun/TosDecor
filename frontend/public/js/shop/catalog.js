/** Storefront: home, browse / search / Khmer New Year Specials, product page. */
import { $, $$, esc, safeUrl } from '../core/dom.js';
import { bannerImages } from '../core/design.js';
import { api } from '../core/http.js';
import { t, L } from '../core/i18n.js';
import { riel, money, badge, stars, fdate } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy } from '../core/ui.js';
import { isClient, signedIn, isStaff } from '../core/session.js';
import { shop, addGuestCart } from '../core/store.js';
import { setCartCount } from '../layout/shell.js';

let wish = null;
async function wishIds() {
  if (!isClient()) return new Set();
  if (!wish) wish = new Set((await api('/wishlist')).ids);
  return wish;
}

export async function toggleWish(productId, btn) {
  if (!signedIn()) { location.href = '/login.html?next=' + encodeURIComponent(location.hash); return; }
  if (!isClient()) return toast('Staff accounts cannot keep a wishlist.', true);
  const { saved } = await api(`/wishlist/${productId}`, { method: 'POST' });
  (await wishIds())[saved ? 'add' : 'delete'](productId);
  btn?.classList.toggle('on', saved);
  toast(saved ? t('Saved for later') : 'Removed from wishlist');
}

export function productCard(p, wished = false) {
  const promo = p.price < p.list_price;
  return `<article class="pcard">
    <a class="pimg" href="#/product?id=${p.id}"><img src="${esc(safeUrl(p.image) || '/favicon.svg')}" alt="${esc(L(p, 'name'))}" loading="lazy"></a>
    <div class="tags">${p.is_kny_special ? `<span class="badge tag-kny">✦ ${t('New Year Specials')}</span>` : ''}${promo ? `<span class="badge danger">${esc(p.flash_ends ? t('Flash sale') : (p.promo === 'Sale' ? t('Sale') : p.promo))} −${Math.round((1 - p.price / p.list_price) * 100)}%</span>` : ''}</div>
    <button class="icon-btn wish ${wished ? 'on' : ''}" data-wish="${p.id}" aria-label="${t('Wishlist')}">${icon('heart', 18)}</button>
    <div class="pbody">
      <a class="pname" href="#/product?id=${p.id}">${esc(L(p, 'name'))}${p.name_km && L(p, 'name') !== p.name_km ? `<small class="km">${esc(p.name_km)}</small>` : ''}</a>
      <div class="price">${money(p.price)}${promo ? `<span class="strike">${money(p.list_price)}</span>` : ''}</div>
      <div class="inline small">${p.stock_status !== 'in_stock' ? badge(p.stock_status) : ''}${p.rating ? `${stars(p.rating)} <span class="muted">(${p.review_count})</span>` : ''}${p.variant_count > 1 ? `<span class="muted">${p.variant_count} options</span>` : ''}</div>
    </div>
  </article>`;
}

function bindCards(root) {
  root.querySelectorAll('[data-wish]').forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); busy(b, () => toggleWish(Number(b.dataset.wish), b)); }));
}

export async function grid(root, items) {
  const w = await wishIds();
  root.innerHTML = items.length ? `<div class="products">${items.map((p) => productCard(p, w.has(p.id))).join('')}</div>` : `<div class="empty">${t('No results.')}</div>`;
  bindCards(root);
}

/* ---------------- home ---------------- */
export async function renderHome(view) {
  const [h] = await Promise.all([api('/public/home'), wishIds()]);
  const s = shop();
  const banners = h.banners.length ? h.banners : [{ title: s.shop_name, body: 'Khmer New Year decorations', image: '/img/products/lantern-red.svg', link: '#/specials' }];
  view.innerHTML = `
    ${isStaff() ? '<div class="alert" style="margin-bottom:14px">You are viewing the shop as staff. <a href="#/dashboard">Back to the workspace →</a></div>' : ''}
    <section class="hero" id="hero" aria-roledescription="carousel"></section>
    ${h.announcements.map((a) => `<div class="alert warn" style="margin-bottom:10px"><b>${esc(L(a, 'title'))}</b> — ${esc(L(a, 'body'))}</div>`).join('')}
    ${h.flash ? `<div class="card" style="display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-bottom:6px;border-color:var(--danger)"><div><b>⚡ ${esc(h.flash.name)}</b><div class="muted">${h.flash.discount_type === 'percent' ? Number(h.flash.value) + '%' : money(h.flash.value)} off</div></div><span class="flash-timer">${t('Ends in')} <span data-countdown="${esc(h.flash.ends_at)}"></span></span></div>` : ''}
    <div class="section"><h2>✦ ${t('Khmer New Year Specials')}</h2><a href="#/specials">${t('See all')} →</a></div><div id="specials"></div>
    <div class="section"><h2>${t('Shop by category')}</h2></div>
    <div class="cat-row">${s.categories.filter((c) => !c.parent_id).map((c) => `<a class="cat-tile" href="#/shop?category_id=${c.id}">${esc(L(c, 'name'))}${c.name_km && L(c, 'name') !== c.name_km ? `<small class="km">${esc(c.name_km)}</small>` : ''}</a>`).join('')}</div>
    ${h.best_sellers.length ? `<div class="section"><h2>${t('Best sellers')}</h2><a href="#/shop?sort=popular">${t('See all')} →</a></div><div id="best"></div>` : ''}
    <div class="section"><h2>${t('New arrivals')}</h2><a href="#/shop">${t('See all')} →</a></div><div id="newest"></div>`;

  let i = 0;
  const hero = $('#hero');
  // each banner slide gets its own picture (chosen in Administration → Design & theme), faded in when the slide changes
  const SCENES = bannerImages();
  SCENES.forEach((src) => { new Image().src = src; });
  const paint = () => {
    const b = banners[i];
    hero.style.setProperty('--scene', `url("${SCENES[i % SCENES.length]}")`);
    hero.classList.remove('swap'); void hero.offsetWidth; hero.classList.add('swap');
    hero.innerHTML = `<div class="copy">${s.season.active && i === 0 ? `<div class="festive">${esc(s.season.greeting_km)}</div>` : ''}<h2>${esc(L(b, 'title'))}</h2><p>${esc(L(b, 'body') || '')}</p>
      <div><a class="btn btn-gold btn-lg" href="${esc(safeUrl(b.link) || '#/specials')}">${t('Shop')} →</a></div></div>
      <span></span>
      ${banners.length > 1 ? `<div class="dots">${banners.map((_, n) => `<button aria-label="Banner ${n + 1}" class="${n === i ? 'on' : ''}" data-n="${n}"></button>`).join('')}</div>` : ''}`;
    hero.querySelectorAll('[data-n]').forEach((d) => d.addEventListener('click', () => { i = Number(d.dataset.n); paint(); }));
  };
  paint();
  if (banners.length > 1) {
    const timer = setInterval(() => { if (!document.body.contains(hero)) return clearInterval(timer); i = (i + 1) % banners.length; paint(); }, 6000);
  }
  await grid($('#specials'), h.specials);
  if ($('#best')) await grid($('#best'), h.best_sellers);
  await grid($('#newest'), h.new_arrivals);
  countdowns(view);
}

export function countdowns(root) {
  const els = $$('[data-countdown]', root);
  if (!els.length) return;
  const tick = () => {
    if (!document.body.contains(els[0])) return clearInterval(timer);
    for (const el of els) {
      const s = Math.max(0, (new Date(el.dataset.countdown.replace(' ', 'T')) - Date.now()) / 1000);
      el.textContent = `${Math.floor(s / 86400)}d ${String(Math.floor((s % 86400) / 3600)).padStart(2, '0')}:${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
    }
  };
  const timer = setInterval(tick, 1000);
  tick();
}

/* ---------------- browse / search / specials ---------------- */
export async function renderBrowse(view, params, special = false) {
  const s = shop();
  const state = { q: params.get('q') || '', category_id: params.get('category_id') || '', sort: params.get('sort') || '', min: params.get('min') || '', max: params.get('max') || '', page: 1 };
  const cat = s.categories.find((c) => String(c.id) === state.category_id);
  view.innerHTML = `
    ${special ? `<section class="hero" style="min-height:180px"><div class="copy"><div class="festive">${esc(s.season.greeting_km || 'សួស្តីឆ្នាំថ្មី')}</div><h2>${t('Khmer New Year Specials')}</h2><p>Decorations picked for Sangkran: lanterns, five-colour flags, sand stupa kits, offerings and gifts.</p></div><span></span></section>` : ''}
    <div class="filters">
      <aside class="filter-box card">
        <div><div class="label" style="margin-bottom:6px">${t('Categories')}</div><div class="cats">
          <a href="#/${special ? 'specials' : 'shop'}" class="${!state.category_id ? 'active' : ''}">${t('All products')}</a>
          ${s.categories.filter((c) => !c.parent_id).map((c) => `<a href="#/${special ? 'specials' : 'shop'}?category_id=${c.id}" class="${String(c.id) === state.category_id ? 'active' : ''}">${esc(L(c, 'name'))}</a>`).join('')}
        </div></div>
        <form id="priceForm" class="stack" style="gap:8px"><div class="label">${t('Price')} (USD)</div>
          <div class="inline"><input class="input" id="min" type="number" min="0" step="0.5" placeholder="${t('Min $')}" value="${esc(state.min)}" style="flex:1;min-width:0"><input class="input" id="max" type="number" min="0" step="0.5" placeholder="${t('Max $')}" value="${esc(state.max)}" style="flex:1;min-width:0"></div>
          <div class="inline"><button class="btn btn-primary btn-sm">${t('Apply')}</button><button type="button" class="btn btn-ghost btn-sm" id="clearPrice">${t('Clear')}</button></div></form>
      </aside>
      <section>
        <div class="toolbar">
          <h1 style="font-size:22px">${special ? '' : esc(state.q ? `“${state.q}”` : (cat ? L(cat, 'name') : t('All products')))}</h1>
          <span class="muted" id="count"></span><span class="spacer"></span>
          <label class="flt"><span>${t('Sort')}</span><select class="input" id="sort">
            ${[['', t('Newest')], ['price_asc', t('Price: low to high')], ['price_desc', t('Price: high to low')], ['popular', t('Most popular')], ['rating', t('Top rated')]].map(([v, l]) => `<option value="${v}" ${v === state.sort ? 'selected' : ''}>${l}</option>`).join('')}
          </select></label>
        </div>
        <div id="results"></div>
        <div class="pager" id="pager"></div>
      </section>
    </div>`;

  async function load() {
    const p = new URLSearchParams({ page: state.page, per_page: 12 });
    for (const k of ['q', 'category_id', 'sort', 'min', 'max']) if (state[k]) p.set(k, state[k]);
    if (special) p.set('special', 1);
    const res = await api('/public/products?' + p);
    $('#count').textContent = `${res.total} ${t('products')}`;
    await grid($('#results'), res.data);
    $('#pager').innerHTML = res.last_page > 1 ? `<span>${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${state.page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${state.page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div>` : '';
    $('#prev')?.addEventListener('click', () => { state.page--; load(); scrollTo(0, 0); });
    $('#next')?.addEventListener('click', () => { state.page++; load(); scrollTo(0, 0); });
  }
  $('#sort').onchange = (e) => { state.sort = e.target.value; state.page = 1; load(); };
  $('#priceForm').onsubmit = (e) => { e.preventDefault(); state.min = $('#min').value; state.max = $('#max').value; state.page = 1; load(); };
  $('#clearPrice').onclick = () => { state.min = state.max = ''; $('#min').value = $('#max').value = ''; load(); };
  $('#shopQ').value = state.q;
  await load();
}

/* ---------------- product page ---------------- */
export async function renderProduct(view, params) {
  const id = Number(params.get('id'));
  const [d, w] = await Promise.all([api(`/public/products/${id}`), wishIds()]);
  const p = d.product;
  const images = p.images.length ? p.images : ['/favicon.svg'];
  const sizes = [...new Set(d.variants.map((v) => v.size).filter(Boolean))];
  const colors = [...new Set(d.variants.map((v) => v.color).filter(Boolean))];
  let sel = { size: d.variants[0]?.size ?? null, color: d.variants[0]?.color ?? null };
  const current = () => d.variants.find((v) => (v.size ?? null) === sel.size && (v.color ?? null) === sel.color)
    || d.variants.find((v) => (v.size ?? null) === sel.size) || d.variants[0];

  view.innerHTML = `
    <nav class="muted small" style="margin-bottom:12px"><a href="#/">${t('Home')}</a> › <a href="#/shop?category_id=${p.category_id}">${esc(L(p, 'category_name'))}</a> › ${esc(L(p, 'name'))}</nav>
    <div class="pdp">
      <div class="pdp-gallery"><div class="main-img"><img id="mainImg" src="${esc(safeUrl(images[0]))}" alt="${esc(L(p, 'name'))}"></div>
        ${images.length > 1 ? `<div class="thumbs">${images.map((src, i) => `<button class="${i ? '' : 'on'}" data-src="${esc(safeUrl(src))}" aria-label="Photo ${i + 1}"><img src="${esc(safeUrl(src))}" alt=""></button>`).join('')}</div>` : ''}</div>
      <div class="pdp-info">
        <div class="inline">${p.is_kny_special ? `<span class="badge tag-kny">✦ ${t('New Year Specials')}</span>` : ''}${p.brand_name ? `<span class="badge">${esc(p.brand_name)}</span>` : ''}</div>
        <h1>${esc(L(p, 'name'))}</h1>
        ${p.name_km && L(p, 'name') !== p.name_km ? `<div class="km muted" style="font-size:18px">${esc(p.name_km)}</div>` : ''}
        ${d.rating ? `<div>${stars(d.rating)} <span class="muted">${d.rating} · ${d.reviews.length} ${t('Reviews')}</span></div>` : ''}
        <div id="priceBox"></div>
        ${sizes.length > 1 || (sizes.length === 1 && colors.length > 1) ? `<div class="opt-group"><div class="label">${t('Size')}</div><div class="chips" id="sizes">${sizes.map((s) => `<button class="chip" data-size="${esc(s)}">${esc(s)}</button>`).join('')}</div></div>` : ''}
        ${colors.length > 1 ? `<div class="opt-group"><div class="label">${t('Color')}</div><div class="chips" id="colors">${colors.map((c) => `<button class="chip" data-color="${esc(c)}">${esc(c)}</button>`).join('')}</div></div>` : ''}
        <div class="inline"><div class="qty"><button type="button" id="qm" aria-label="Less">−</button><input id="qty" type="number" min="1" value="1" aria-label="${t('Quantity')}"><button type="button" id="qp" aria-label="More">+</button></div>
          <button class="btn btn-primary btn-lg" id="add">${icon('cart', 18)} ${t('Add to cart')}</button>
          <button class="icon-btn wish ${w.has(p.id) ? 'on' : ''}" id="wishBtn" aria-label="${t('Wishlist')}" style="border:1px solid var(--line)">${icon('heart')}</button></div>
        <div id="stockBox"></div>
        ${p.description ? `<div class="card"><p style="margin:0;white-space:pre-line">${esc(p.description)}</p>${p.unit_name ? `<div class="muted" style="margin-top:6px">Sold per ${esc(p.unit_name.toLowerCase())}</div>` : ''}</div>` : ''}
        <div class="muted small">${icon('truck', 16)} ${t('Delivery')}: Phnom Penh 1 day · provinces 1–5 days · ${icon('gift', 16)} ${t('Gift wrap')} ${money(shop().gift_wrap_fee)}</div>
      </div>
    </div>
    <div class="grid-2" style="margin-top:28px">
      <section class="card"><h3>${t('Reviews')}</h3>${d.reviews.map((r) => `<div class="review"><div class="inline">${stars(r.rating)}<b>${esc(r.name)}</b><span class="muted">${fdate(r.created_at)}</span></div>${r.comment ? `<div>${esc(r.comment)}</div>` : ''}${r.photo ? `<img src="${esc(safeUrl(r.photo))}" alt="Review photo" loading="lazy">` : ''}</div>`).join('') || `<p class="muted">${t('No reviews yet.')}</p>`}
        <p class="muted small">Only customers who received this product can review it — from “${t('My orders')}”.</p></section>
      <section><h3 style="margin-bottom:12px">${t('You may also like')}</h3><div id="related"></div></section>
    </div>`;

  const paint = () => {
    const v = current();
    if (!v) return;
    const promo = v.price < v.list_price;
    $('#priceBox').innerHTML = `<div class="pdp-price">${money(v.price)}${promo ? ` <span class="strike">${money(v.list_price)}</span> <span class="badge danger">${esc(v.flash_ends ? t('Flash sale') : v.promo)}</span>` : ''}</div><div class="khr">${riel(v.price)}</div>
      ${v.flash_ends ? `<span class="flash-timer">⚡ ${t('Ends in')} <span data-countdown="${esc(v.flash_ends)}"></span></span>` : ''}`;
    $('#stockBox').innerHTML = `${badge(v.stock_status)} ${v.stock_status === 'low_stock' ? `<span class="muted">${t('Only')} ${v.stock} ${t('left')}</span>` : ''} <span class="muted small">SKU ${esc(v.sku)}</span>`;
    $('#add').disabled = v.stock < 1;
    $('#qty').max = Math.max(1, v.stock);
    $$('#sizes .chip').forEach((c) => c.classList.toggle('active', c.dataset.size === v.size));
    $$('#colors .chip').forEach((c) => {
      c.classList.toggle('active', c.dataset.color === v.color);
      c.disabled = !d.variants.some((x) => x.color === c.dataset.color && (!sel.size || x.size === sel.size));
    });
    countdowns($('#priceBox'));
  };
  $$('#sizes .chip').forEach((c) => c.addEventListener('click', () => { sel.size = c.dataset.size; if (!d.variants.some((x) => x.size === sel.size && x.color === sel.color)) sel.color = d.variants.find((x) => x.size === sel.size)?.color ?? null; paint(); }));
  $$('#colors .chip').forEach((c) => c.addEventListener('click', () => { sel.color = c.dataset.color; paint(); }));
  $$('.thumbs button').forEach((b) => b.addEventListener('click', () => { $('#mainImg').src = b.dataset.src; $$('.thumbs button').forEach((x) => x.classList.toggle('on', x === b)); }));
  $('#qm').onclick = () => { $('#qty').value = Math.max(1, Number($('#qty').value) - 1); };
  $('#qp').onclick = () => { $('#qty').value = Math.min(Number($('#qty').max) || 999, Number($('#qty').value) + 1); };
  $('#wishBtn').onclick = (e) => busy(e.currentTarget, () => toggleWish(p.id, $('#wishBtn')));
  $('#add').onclick = (e) => busy(e.currentTarget, async () => {
    const v = current();
    const qty = Math.max(1, Number($('#qty').value) || 1);
    if (isStaff()) return toast('Staff accounts use the POS to sell.', true);
    if (!signedIn()) {
      setCartCount(addGuestCart(v.id, qty, { name: L(p, 'name'), variant: v.name, price: v.price, image: images[0], product_id: p.id }));
      toast(t('Added to cart'));
      return;
    }
    const r = await api('/cart', { method: 'POST', body: { variant_id: v.id, quantity: qty } });
    setCartCount(r.count);
    toast(r.limited ? `Only ${r.quantity} available — your cart has the maximum.` : t('Added to cart'));
  });
  paint();
  await grid($('#related'), d.related);
}
