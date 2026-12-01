/** Light / dark mode (follows the device until the user picks one) and the Khmer New Year season look. */
const KEY = 'tos_theme';

const stored = () => { try { return localStorage.getItem(KEY); } catch { return null; } };

export const theme = () => stored() || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');

export function applyTheme() {
  document.documentElement.dataset.theme = theme();
}

export function toggleTheme() {
  const next = theme() === 'dark' ? 'light' : 'dark';
  try { localStorage.setItem(KEY, next); } catch { /* private mode */ }
  applyTheme();
  return next;
}

export function applySeason(on) {
  document.documentElement.dataset.season = on ? 'on' : 'off';
  document.querySelector('meta[name=theme-color]')?.setAttribute('content', on ? '#5c1d13' : '#3b150f');
}

matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', () => { if (!stored()) applyTheme(); });
