/** Shop settings (from /api/public/settings) and the guest cart kept in this browser until sign-in. */
let settings = { exchange_rate: 4100, shop_name: 'Tos Decor', season: { active: false }, categories: [], payment_methods: [] };

export const shop = () => settings;
export const setShop = (s) => { settings = s; };

const CART = 'tos_guest_cart';

export const guestCart = () => { try { return JSON.parse(localStorage.getItem(CART) || '[]'); } catch { return []; } };
export const saveGuestCart = (items) => { try { localStorage.setItem(CART, JSON.stringify(items)); } catch { /* storage off */ } };
export const clearGuestCart = () => { try { localStorage.removeItem(CART); } catch { /* storage off */ } };

/** meta (name, variant, price, image, product_id) is only for showing the guest cart; prices are recalculated at checkout */
export function addGuestCart(variant_id, quantity, meta = {}) {
  const items = guestCart();
  const line = items.find((i) => i.variant_id === variant_id);
  if (line) line.quantity += quantity; else items.push({ variant_id, quantity, ...meta });
  saveGuestCart(items);
  return items.reduce((s, i) => s + i.quantity, 0);
}
