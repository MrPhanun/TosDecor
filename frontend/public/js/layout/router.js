/**
 * Hash router: #/route?param=value. Each route says which layout it uses (storefront or staff workspace),
 * who may open it (anyone, clients, or staff with the right permission) and how to render it.
 */
import { $, esc, hashParams } from '../core/dom.js';
import { isStaff, isClient, signedIn, can } from '../core/session.js';
import { t } from '../core/i18n.js';
import { modal, loading } from '../core/ui.js';
import { ROUTES } from '../config/routes.js';
import { RESOURCES } from '../config/resources.js';
import { renderList } from '../pages/resource-list.js';
import { buildStaff, buildShop, setHeading, markActive, closeDrawer, refreshCounters } from './shell.js';

let built = null;

function show(layout) {
  if (built === layout) return;
  $('#shopApp').hidden = layout !== 'shop';
  $('#staffApp').hidden = layout !== 'staff';
  layout === 'staff' ? buildStaff() : buildShop();
  built = layout;
}

/* one page at a time: if the user moves on while a page is still loading, the newest address is rendered
   right after, so a slow page can never write into the next one */
let running = null;
let again = false;
export async function route() {
  if (running) { again = true; return; }
  running = render();
  try { await running; } finally { running = null; }
  if (again) { again = false; route(); }
}

async function render() {
  modal.close();
  let key = location.hash.replace(/^#\/?/, '').split('?')[0];
  if (!key) key = isStaff() ? 'dashboard' : 'home';
  if (key === 'shop-home') key = 'home';
  const r = ROUTES[key];
  if (!r) { location.replace('#/'); return; }

  // access
  if (r.access === 'client' && !isClient()) {
    if (!signedIn()) { location.href = '/login.html?next=' + encodeURIComponent(location.hash); return; }
    location.replace(isStaff() ? '#/dashboard' : '#/'); return;
  }
  if (r.access === 'staff' && (!isStaff() || (r.module && !can(r.module, 'view')))) {
    if (!signedIn()) { location.href = '/login.html?next=' + encodeURIComponent(location.hash); return; }
    location.replace(isStaff() ? '#/dashboard' : '#/'); return;
  }
  if (r.access === 'signed' && !signedIn()) { location.href = '/login.html?next=' + encodeURIComponent(location.hash); return; }

  const layout = r.layout === 'auto' ? (isStaff() ? 'staff' : 'shop') : r.layout;
  show(layout);
  const res = r.resource ? RESOURCES[r.resource] : null;
  const title = r.title || res?.title;
  const sub = r.sub || res?.sub;
  closeDrawer();
  markActive(key === 'shop' && hashParams().get('category_id') ? 'cat-' + hashParams().get('category_id') : key);

  const view = layout === 'staff' ? $('#staffView') : $('#shopView');
  if (layout === 'staff') setHeading(title, sub); else document.title = `${title ? t(title) + ' · ' : ''}${document.querySelector('#shopName').textContent}`;
  view.innerHTML = loading();
  window.scrollTo(0, 0);
  try {
    if (res) {
      if (layout === 'shop') view.innerHTML = `<h1 style="margin-bottom:14px">${esc(t(title))}</h1><div id="rl"></div>`;
      await renderList(layout === 'shop' ? $('#rl') : view, res, { initial: Object.fromEntries(hashParams()) });
    } else {
      await r.render(view, hashParams());
    }
  } catch (err) {
    if (again) return;                       // the user already left this page
    console.error(err);
    view.innerHTML = `<div class="card"><h3>${t('Something went wrong.')}</h3><p class="muted">${esc(err.message)}</p></div>`;
  }
  view.focus({ preventScroll: true });
  refreshCounters();
}

export function startRouter() {
  window.addEventListener('hashchange', route);
  route();
}
