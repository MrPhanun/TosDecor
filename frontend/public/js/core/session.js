/** Signed-in user + token. "Keep me signed in" uses localStorage, otherwise sessionStorage (cleared when the browser closes). */
const TOKEN = 'tos_token';
const USER = 'tos_user';

const stores = () => { try { return [localStorage, sessionStorage]; } catch { return []; } };
const read = (k) => { for (const s of stores()) { const v = s.getItem(k); if (v) return v; } return null; };

export const getToken = () => read(TOKEN);
export const signedIn = () => Boolean(getToken());
export const getUser = () => { try { return JSON.parse(read(USER) || 'null'); } catch { return null; } };

export function saveSession(token, user, remember) {
  clearSession();
  const s = remember ? localStorage : sessionStorage;
  s.setItem(TOKEN, token);
  s.setItem(USER, JSON.stringify(user));
}

export function updateUser(user) {
  const s = localStorage.getItem(TOKEN) ? localStorage : sessionStorage;
  s.setItem(USER, JSON.stringify(user));
}

export function clearSession() {
  for (const s of stores()) { s.removeItem(TOKEN); s.removeItem(USER); }
}

export const role = () => getUser()?.role || 'guest';
export const isStaff = () => signedIn() && !['client', 'guest'].includes(role());
export const isClient = () => signedIn() && role() === 'client';

/** can('products', 'add') — mirrors the server's permission matrix (the server always checks again) */
export const can = (module, action = 'view') => (getUser()?.permissions?.[module] || []).includes(action);

export const ROLE_LABEL = { administrator: 'Administrator', manager: 'Manager', seller: 'Seller', client: 'Client' };
