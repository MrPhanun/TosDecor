/** Entry point for index.html: storefront for guests and clients, workspace for staff. */
import { api } from './core/http.js';
import { signedIn, getUser, updateUser, isClient } from './core/session.js';
import { setShop, guestCart, clearGuestCart } from './core/store.js';
import { applyTheme, applySeason } from './core/theme.js';
import { applyDesign } from './core/design.js';
import { setLang } from './core/i18n.js';
import { initModal } from './core/ui.js';
import { startRouter } from './layout/router.js';
import { refreshCounters } from './layout/shell.js';

async function init() {
  applyTheme();
  initModal();
  try {
    const s = await api('/public/settings');
    setShop(s);
    applySeason(s.season.active);
    applyDesign(s.design);
    document.documentElement.dataset.defaultLang = s.default_language;
  } catch { /* the shop still works with defaults */ }

  if (signedIn()) {
    try {
      const me = await api('/me');
      updateUser(me);
      let chosen = null;
      try { chosen = localStorage.getItem('tos_lang'); } catch { /* storage off */ }
      if (!chosen && me.language) setLang(me.language);
      if (isClient() && guestCart().length) {
        await api('/cart/merge', { method: 'POST', body: { items: guestCart() } });
        clearGuestCart();
      }
    } catch { /* api() already handled an expired session */ }
  }
  document.documentElement.lang = (() => { try { return localStorage.getItem('tos_lang') || getUser()?.language || document.documentElement.dataset.defaultLang || 'en'; } catch { return 'en'; } })();

  startRouter();
  setInterval(refreshCounters, 45000);
}

init();
