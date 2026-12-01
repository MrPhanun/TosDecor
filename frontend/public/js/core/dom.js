/** DOM helpers shared by every page. */
export const $ = (selector, root = document) => root.querySelector(selector);
export const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

const ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

/** Escape any value before putting it inside an HTML string (XSS protection for every template). */
export const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ESC[c]);

/** only allow same-site paths or http(s) links in href/src built from data */
export const safeUrl = (url) => {
  const u = String(url ?? '');
  return /^(\/|#|https?:\/\/)/i.test(u) && !/^\/\//.test(u) ? u : '';
};

export const debounce = (fn, ms = 300) => {
  let t;
  return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
};

/** read #/route?x=1 query values */
export const hashParams = () => new URLSearchParams((location.hash.split('?')[1]) || '');
