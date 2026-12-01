/**
 * Design & theme: the look the Administrator picks (Administration → Design & theme).
 * A theme sets the colours (css/design.css) and its own default pictures and decorations;
 * the Administrator may override the sign-in picture, the banner pictures, the divider, the header garland
 * and the sidebar watermark. The last applied design is kept in this browser so pages open in the right look.
 */
const KEY = 'tos_design';

export const PICTURES = [
  { src: '/img/login-scene.webp', name: 'Pot-breaking + angkunh (combined)' },
  { src: '/img/sangkran-scene.webp', name: 'Pot-breaking game (Veay Kaam)' },
  { src: '/img/sangkran-angkunh.webp', name: 'Angkunh seed game' },
  { src: '/img/sangkran-scene.svg', name: 'Village tug-of-war (cartoon)' },
];

export const THEMES = [
  { id: 'sangkran', name: 'Sangkran village', km: 'ភូមិសង្ក្រាន្ត', about: 'Deep maroon and gold with the village-games paintings and five-colour flags.',
    swatch: ['#3b150f', '#d6a24a', '#fbf5ef'], login: '/img/login-scene.webp', banners: ['/img/sangkran-scene.webp', '/img/sangkran-angkunh.webp'], divider: 'flags', garland: 'on', watermark: 'village' },
  { id: 'neak', name: 'Neak Angkor gold', km: 'នាគអង្គរមាស', about: 'Dark bronze and temple gold, with the seven-headed naga divider and watermark.',
    swatch: ['#1d150d', '#d9ab4f', '#faf6ec'], login: '/img/sangkran-scene.webp', banners: ['/img/sangkran-scene.webp', '/img/sangkran-angkunh.webp'], divider: 'naga', garland: 'off', watermark: 'naga' },
  { id: 'cartoon', name: 'Village sunshine', km: 'ភូមិពន្លឺថ្ងៃ', about: 'Warm terracotta and sunflower yellow with the cartoon tug-of-war picture.',
    swatch: ['#8a3a1c', '#f5c04a', '#fff8ee'], login: '/img/sangkran-scene.svg', banners: ['/img/sangkran-scene.svg', '/img/sangkran-angkunh.webp'], divider: 'flags', garland: 'on', watermark: 'village' },
  { id: 'royal', name: 'Royal indigo', km: 'រាជវាំងខៀវ', about: 'Royal indigo and gold — calm and formal, good for the shop all year.',
    swatch: ['#1f2a5c', '#e3b74f', '#f6f7fc'], login: '/img/login-scene.webp', banners: ['/img/sangkran-angkunh.webp', '/img/sangkran-scene.webp'], divider: 'flags', garland: 'off', watermark: 'naga' },
  { id: 'ricefield', name: 'Rice-field green', km: 'វាលស្រែបៃតង', about: 'Fresh rice-field green and gold, with the angkunh game in the village.',
    swatch: ['#1f4030', '#e2b94f', '#f5faf4'], login: '/img/sangkran-angkunh.webp', banners: ['/img/sangkran-angkunh.webp', '/img/sangkran-scene.webp'], divider: 'flags', garland: 'on', watermark: 'village' },
];

const DIVIDERS = { flags: '/img/flag-divider.svg', naga: '/img/naga-divider.webp' };
const WATERMARKS = { village: '/img/sangkran-scene-faint.svg', naga: '/img/naga-hood-faint.webp' };

export const themeById = (id) => THEMES.find((t) => t.id === id) || THEMES[0];

/** the raw choice (from settings) turned into the actual pictures and decorations to show */
export function resolveDesign(d = {}) {
  const th = themeById(d.theme);
  const pick = (v, own) => (!v || v === 'theme' ? own : v);
  const banners = (d.banner_images || []).filter(Boolean);
  return {
    theme: th.id,
    login: d.login_image || th.login,
    banners: banners.length ? banners : th.banners,
    divider: pick(d.divider, th.divider),
    garland: pick(d.garland, th.garland),
    watermark: pick(d.watermark, th.watermark),
  };
}

const url = (src) => `url("${String(src).replace(/["\\\n]/g, '')}")`;

let current = resolveDesign();

export function applyDesign(d, remember = true) {
  current = resolveDesign(d || {});
  const root = document.documentElement;
  root.dataset.design = current.theme;
  root.dataset.divider = current.divider;
  root.dataset.garland = current.garland;
  root.style.setProperty('--login-scene', url(current.login));
  root.style.setProperty('--scene', url(current.banners[0]));
  root.style.setProperty('--naga-divider', DIVIDERS[current.divider] ? url(DIVIDERS[current.divider]) : 'none');
  root.style.setProperty('--watermark', WATERMARKS[current.watermark] ? url(WATERMARKS[current.watermark]) : 'none');
  const bar = getComputedStyle(root).getPropertyValue('--maroon').trim();
  if (bar) document.querySelector('meta[name=theme-color]')?.setAttribute('content', bar);
  if (remember) { try { localStorage.setItem(KEY, JSON.stringify(d || {})); } catch { /* storage off */ } }
  return current;
}

/** banner pictures of the shop home carousel, in order */
export const bannerImages = () => current.banners;

/* open every page in the last known look straight away, before the settings arrive */
try { const saved = JSON.parse(localStorage.getItem(KEY) || 'null'); if (saved) applyDesign(saved, false); } catch { /* storage off */ }
