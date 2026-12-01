/** The single place that talks to the Laravel API (/api/*). */
import { getToken, clearSession, signedIn } from './session.js';

export class ApiError extends Error {
  constructor(message, status, errors, data) {
    super(message);
    this.status = status;
    this.errors = errors;      // Laravel validation errors: { field: [messages] }
    this.data = data;
  }
}

const headers = (json) => {
  const h = { Accept: 'application/json' };
  if (json) h['Content-Type'] = 'application/json';
  const tok = getToken();
  if (tok) h.Authorization = 'Bearer ' + tok;
  return h;
};

function expired() {
  clearSession();
  if (!location.pathname.startsWith('/login')) location.href = '/login.html?expired=1&next=' + encodeURIComponent(location.hash || '#/');
}

/** @param {string} path e.g. '/orders?page=2'  @param {{method?: string, body?: any}} options */
export async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch('/api' + path, { method, headers: headers(body !== undefined), body: body !== undefined ? JSON.stringify(body) : undefined });
  if (res.status === 401 && signedIn() && !path.startsWith('/login')) { expired(); throw new ApiError('Your session has ended. Please sign in again.', 401); }
  if (res.status === 204) return null;
  const text = await res.text();
  let data;
  try { data = text ? JSON.parse(text) : null; } catch {
    throw new ApiError(`The server did not answer properly (HTTP ${res.status}).`, res.status);
  }
  if (!res.ok) {
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new ApiError((data?.message && !/\(and \d+ more/.test(data.message) ? data.message : first) || data?.message || 'Request failed', res.status, data?.errors, data);
  }
  return data;
}

/**
 * Shrink a photo before upload: at most `max` px wide/high, re-compressed (JPEG for photos, WebP for PNGs so
 * transparency survives). Small images and GIFs (may be animated) are sent unchanged. The server checks again.
 */
export async function resizeImage(file, max = 1000) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || typeof createImageBitmap !== 'function') return file;
  let bmp;
  try { bmp = await createImageBitmap(file); } catch { return file; }
  const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
  if (scale === 1 && file.size < 400 * 1024) { bmp.close?.(); return file; }
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(bmp.width * scale);
  canvas.height = Math.round(bmp.height * scale);
  const ctx = canvas.getContext('2d');
  const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
  if (type === 'image/jpeg') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height); }
  ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height);
  bmp.close?.();
  const blob = await new Promise((r) => canvas.toBlob(r, type, 0.85));
  if (!blob || (scale === 1 && blob.size >= file.size)) return file;
  const ext = blob.type === 'image/jpeg' ? 'jpg' : blob.type === 'image/webp' ? 'webp' : 'png';
  return new File([blob], file.name.replace(/\.\w+$/, '') + '.' + ext, { type: blob.type });
}

/** multipart upload -> JSON. Images going to /uploads are resized first. */
export async function upload(file, path = '/uploads') {
  const form = new FormData();
  form.append('file', path === '/uploads' ? await resizeImage(file) : file);
  const h = headers(false);
  const res = await fetch('/api' + path, { method: 'POST', headers: h, body: form });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new ApiError(data.errors?.file?.[0] || data.message || 'Upload failed', res.status);
  return data;
}

/** download a file (CSV, backup) with the bearer token and save it */
export async function download(path, fallbackName = 'download') {
  const res = await fetch('/api' + path, { headers: headers(false) });
  if (!res.ok) {
    const data = await res.json().catch(() => ({}));
    throw new ApiError(data.message || 'Download failed', res.status);
  }
  const name = (res.headers.get('Content-Disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || fallbackName;
  const url = URL.createObjectURL(await res.blob());
  const a = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.append(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 2000);
}
