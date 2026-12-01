/** Page chrome: staff sidebar + top bar, storefront header + footer, counters, language and theme switches. */
import { $, $$, esc, safeUrl, debounce } from '../core/dom.js';
import { api } from '../core/http.js';
import { icon } from '../core/icons.js';
import { getUser, signedIn, can, clearSession, isClient, ROLE_LABEL } from '../core/session.js';
import { t, L, lang, setLang } from '../core/i18n.js';
import { toggleTheme, theme } from '../core/theme.js';
import { shop, guestCart } from '../core/store.js';
import { STAFF_NAV, CLIENT_MENU } from '../config/nav.js';

export function signOut() {
  api('/logout', { method: 'POST' }).catch(() => {});
  clearSession();
  location.href = '/login.html';
}

const logo = () => (shop().logo ? `<img src="${esc(safeUrl(shop().logo))}" alt="">` : 'ត');

function langSwitch() {
  return `<span class="lang-switch" role="group" aria-label="${t('Language')}"><button data-lang="km" class="${lang() === 'km' ? 'on' : ''}">ខ្មែរ</button><button data-lang="en" class="${lang() === 'en' ? 'on' : ''}">EN</button></span>`;
}

function bindSwitches(root) {
  root.querySelectorAll('[data-lang]').forEach((b) => b.addEventListener('click', () => {
    setLang(b.dataset.lang);
    if (signedIn()) { const u = getUser(); api('/me', { method: 'PUT', body: { name: u.name, phone: u.phone, language: b.dataset.lang, avatar: u.avatar, telegram_chat_id: u.telegram_chat_id, notify_email: u.notify_email, notify_telegram: u.notify_telegram, two_factor_enabled: u.two_factor_enabled } }).catch(() => {}); }
    location.reload();
  }));
  root.querySelectorAll('[data-theme-toggle]').forEach((b) => b.addEventListener('click', () => { toggleTheme(); b.innerHTML = icon(theme() === 'dark' ? 'sun' : 'moon'); }));
}

const themeBtn = () => `<button class="icon-btn" data-theme-toggle aria-label="${t('Dark mode')} / ${t('Light mode')}" title="${t('Dark mode')} / ${t('Light mode')}">${icon(theme() === 'dark' ? 'sun' : 'moon')}</button>`;

/* ====================== staff ====================== */
export function buildStaff() {
  const u = getUser();
  $('#staffLogo').innerHTML = logo();
  $('#staffShop').textContent = shop().shop_name;
  $('#meName').textContent = u.name;
  $('#meRole').textContent = t(ROLE_LABEL[u.role] || u.role);
  $('#meAvatar').innerHTML = u.avatar ? `<img src="${esc(safeUrl(u.avatar))}" alt="">` : esc((u.name || '?').replace(/[^A-Za-zក-៿]/g, '').charAt(0).toUpperCase() || '?');
  $('#logout').textContent = t('Sign out');
  $('#logout').onclick = signOut;
  $('#burger').innerHTML = icon('menu');
  $('#burger').onclick = () => { $('#side').classList.add('open'); $('#scrim').classList.add('show'); };
  $('#scrim').onclick = closeDrawer;
  $('#seasonStrip').innerHTML = `<span class="festive">${esc(shop().season.greeting_km || 'សួស្តីឆ្នាំថ្មី')}</span>${esc(shop().season.greeting_en || '')} · Khmer New Year mode is on`;

  const html = [];
  let pendingGroup = null;
  for (const [route, label, ic, module] of STAFF_NAV) {
    if (route === 'group') { pendingGroup = label; continue; }
    if (!can(module, 'view')) continue;
    if (pendingGroup) { html.push(`<div class="group">${esc(t(pendingGroup))}</div>`); pendingGroup = null; }
    const counter = { approvals: 'approvals', chat: 'chat', orders: 'orders' }[route];
    html.push(`<a href="#/${route}" data-k="${route}">${icon(ic, 18)}<span>${esc(t(label))}</span>${counter ? `<em class="count" data-count="${counter}" hidden></em>` : ''}</a>`);
  }
  html.push(`<div class="group">${t('Shop')}</div><a href="#/" data-k="shop-home">${icon('store', 18)}<span>View the shop</span></a>`);
  $('#nav').innerHTML = html.join('');

  $('#topRight').innerHTML = `${langSwitch()}${themeBtn()}<a class="icon-btn" href="#/notifications" aria-label="${t('Notifications')}">${icon('bell')}<em class="count" data-count="notifications" hidden></em></a><a class="icon-btn" href="#/profile" aria-label="${t('Profile')}">${icon('user')}</a>`;
  bindSwitches($('#topRight'));
}

export function closeDrawer() {
  $('#side')?.classList.remove('open');
  $('#scrim')?.classList.remove('show');
}

export function setHeading(title, sub) {
  $('#pageTitle').textContent = t(title || '');
  $('#pageSub').textContent = sub ? t(sub) : '';
  document.title = `${t(title || '')} · ${shop().shop_name}`;
}

export function markActive(route) {
  $$('#nav a').forEach((a) => a.classList.toggle('active', a.dataset.k === route));
  $$('#shopNav a').forEach((a) => a.classList.toggle('active', a.dataset.k === route));
}

/* ====================== storefront ====================== */
export function buildShop() {
  const s = shop();
  $('#shopLogo').innerHTML = logo();
  $('#shopName').textContent = lang() === 'km' && s.shop_name_km ? s.shop_name_km : s.shop_name;
  $('#shopTag').textContent = s.season.active ? (lang() === 'km' ? s.season.greeting_km : s.season.greeting_en) : t('Khmer New Year Specials');
  $('#shopQ').placeholder = t('Search decorations…');

  const u = getUser();
  const account = signedIn()
    ? `<div class="menu"><button class="icon-btn" id="acctBtn" aria-haspopup="true" aria-expanded="false" aria-label="${t('My account')}">${icon('user')}<em class="count" data-count="notifications" hidden></em></button>
        <div class="menu-pop" id="acctPop" hidden><div class="who"><b>${esc(u.name)}</b><div class="muted">${esc(u.email)}</div></div>
        ${isClient() ? CLIENT_MENU.map(([r, l, ic]) => `<a href="#/${r}">${icon(ic, 18)} ${esc(t(l))}${r === 'chat' ? '<em class="count" data-count="chat" hidden style="margin-left:auto"></em>' : ''}</a>`).join('') : `<a href="#/dashboard">${icon('home', 18)} ${t('Dashboard')}</a>`}
        <button id="shopLogout">${icon('logout', 18)} ${t('Sign out')}</button></div></div>`
    : `<a class="btn btn-primary btn-sm" href="/login.html?next=${encodeURIComponent(location.hash || '#/')}">${t('Sign in')}</a>`;
  $('#shopActions').innerHTML = `${langSwitch()}${themeBtn()}
    ${isClient() || !signedIn() ? `<a class="icon-btn" href="#/wishlist" aria-label="${t('Wishlist')}">${icon('heart')}</a><a class="icon-btn" href="#/cart" aria-label="${t('Cart')}">${icon('cart')}<em class="count" data-count="cart" hidden></em></a>` : ''}
    ${account}`;
  bindSwitches($('#shopActions'));
  if ($('#acctBtn')) {
    $('#acctBtn').onclick = (e) => { e.stopPropagation(); const p = $('#acctPop'); p.hidden = !p.hidden; $('#acctBtn').setAttribute('aria-expanded', String(!p.hidden)); };
    document.addEventListener('click', (e) => { if (!e.target.closest('.menu')) $('#acctPop').hidden = true; });
    $('#acctPop').addEventListener('click', (e) => { if (e.target.closest('a')) $('#acctPop').hidden = true; });
    $('#shopLogout').onclick = signOut;
  }

  const top = s.categories.filter((c) => !c.parent_id);
  $('#shopNav').innerHTML = `<a href="#/" data-k="home">${t('Home')}</a><a href="#/specials" data-k="specials" class="special">✦ ${t('New Year Specials')}</a><a href="#/shop" data-k="shop">${t('All products')}</a>`
    + top.map((c) => `<a href="#/shop?category_id=${c.id}" data-k="cat-${c.id}">${esc(L(c, 'name'))}</a>`).join('');

  $('#shopFoot').innerHTML = `
    <div><h4>${esc(s.shop_name)}</h4><div>${esc(s.shop_address || '')}</div><div>${esc(s.shop_phone || '')}</div><div>${esc(s.shop_email || '')}</div></div>
    <div><h4>${t('Help')}</h4><a href="#/page?type=faq">${t('FAQ')}</a><a href="#/page?type=terms">${t('Terms')}</a><a href="#/page?type=policy">${t('Policies')}</a>${isClient() ? `<a href="#/chat">${t('Chat with us')}</a>` : ''}</div>
    <div><h4>${t('Payment method')}</h4><div>${s.payment_methods.map((p) => esc(L(p, 'name'))).join(' · ')}</div><div class="small" style="margin-top:6px">USD · 1 USD = ៛${Number(s.exchange_rate).toLocaleString()}</div></div>
    <div><h4>${s.season.active ? esc(s.season.greeting_km) : t('Khmer New Year Specials')}</h4><div>${esc(s.season.active ? s.season.greeting_en : `Season ${s.season.start} → ${s.season.end}`)}</div>${signedIn() && !isClient() ? '<a href="#/dashboard">→ Staff workspace</a>' : ''}</div>`;

  initSearch();
}

function initSearch() {
  const q = $('#shopQ');
  const box = $('#suggest');
  let hl = -1;
  const go = () => { box.hidden = true; location.hash = `#/shop?q=${encodeURIComponent(q.value.trim())}`; };
  q.addEventListener('input', debounce(async () => {
    const term = q.value.trim();
    if (term.length < 2) { box.hidden = true; return; }
    const rows = await api('/public/suggest?q=' + encodeURIComponent(term)).catch(() => []);
    hl = -1;
    box.innerHTML = rows.map((r) => `<a href="${r.type === 'category' ? `#/shop?category_id=${r.id}` : `#/product?id=${r.id}`}">${r.image ? `<img src="${esc(safeUrl(r.image))}" alt="">` : icon('layers', 18)}<span>${esc(L(r, 'label'))}</span>${r.type === 'category' ? `<span class="muted" style="margin-left:auto">${t('Categories')}</span>` : ''}</a>`).join('')
      + `<a href="#/shop?q=${encodeURIComponent(term)}">${icon('search', 18)}<span>${t('Search')} “${esc(term)}”</span></a>`;
    box.hidden = false;
  }, 220));
  q.addEventListener('keydown', (e) => {
    const links = $$('a', box);
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      hl = (hl + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      links.forEach((a, i) => a.classList.toggle('hl', i === hl));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (hl >= 0 && links[hl]) { location.hash = links[hl].getAttribute('href'); box.hidden = true; } else go();
    } else if (e.key === 'Escape') box.hidden = true;
  });
  box.addEventListener('click', () => { box.hidden = true; });
  document.addEventListener('click', (e) => { if (!e.target.closest('.shop-search')) box.hidden = true; });
}

/* ====================== counters ====================== */
export async function refreshCounters() {
  const set = (name, n) => $$(`[data-count="${name}"]`).forEach((el) => { el.textContent = n > 99 ? '99+' : n; el.hidden = !n; });
  if (!signedIn()) { set('cart', guestCart().reduce((s, i) => s + i.quantity, 0)); return; }
  try {
    const c = await api('/counters');
    for (const [k, v] of Object.entries(c)) set(k, v);
  } catch { /* counters are optional */ }
}
export const setCartCount = (n) => $$('[data-count="cart"]').forEach((el) => { el.textContent = n; el.hidden = !n; });
