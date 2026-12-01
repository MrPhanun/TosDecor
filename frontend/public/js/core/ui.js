/** Modal, toast, confirm/prompt dialogs and the loading placeholder. */
import { $, esc } from './dom.js';
import { t } from './i18n.js';

export function toast(message, isError = false) {
  const el = document.createElement('div');
  el.className = 'toast' + (isError ? ' error' : '');
  el.setAttribute('role', isError ? 'alert' : 'status');
  el.textContent = message;
  $('#toasts').append(el);
  setTimeout(() => el.remove(), isError ? 6000 : 3500);
}

let onClose = null;

export const modal = {
  open(title, html, { wide = false, closed } = {}) {
    $('#modalTitle').textContent = title;
    $('#modalBody').innerHTML = html;
    $('#modalCard').classList.toggle('wide', wide);
    $('#modal').hidden = false;
    onClose = closed || null;
    setTimeout(() => $('#modalBody input:not([type=hidden]), #modalBody select, #modalBody textarea, #modalBody button')?.focus(), 30);
    return $('#modalBody');
  },
  close() {
    if ($('#modal').hidden) return;
    $('#modal').hidden = true;
    $('#modalBody').innerHTML = '';
    const cb = onClose; onClose = null; cb?.();
  },
  get open_() { return !$('#modal').hidden; },
};

export function initModal() {
  $('#modalClose').onclick = modal.close;
  $('#modal').addEventListener('mousedown', (e) => { if (e.target.id === 'modal') modal.close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') modal.close(); });
}

/** ask for a required reason (reject, cancel ...). Resolves to the text, or null if cancelled. */
export function askReason(title, { label = t('Reason'), required = true, placeholder = '', okLabel = t('Save'), danger = false } = {}) {
  return new Promise((resolve) => {
    let done = false;
    const body = modal.open(title, `
      <form id="reasonForm" class="stack">
        <div class="field"><label for="reasonText">${esc(label)}${required ? ' *' : ''}</label><textarea class="input" id="reasonText" rows="3" maxlength="255" placeholder="${esc(placeholder)}" ${required ? 'required' : ''}></textarea></div>
        <div class="form-actions"><button type="button" class="btn btn-ghost" id="reasonCancel">${t('Cancel')}</button><button class="btn ${danger ? 'btn-danger' : 'btn-primary'}">${esc(okLabel)}</button></div>
      </form>`, { closed: () => { if (!done) resolve(null); } });
    body.querySelector('#reasonCancel').onclick = modal.close;
    body.querySelector('#reasonForm').onsubmit = (e) => {
      e.preventDefault();
      const v = body.querySelector('#reasonText').value.trim();
      if (required && !v) return;
      done = true; modal.close(); resolve(v);
    };
  });
}

export const loading = () => `<div class="loading"><span class="spinner"></span>${t('Loading…')}</div>`;

/** run an async action from a button: disables it, shows errors as toasts */
export async function busy(button, fn) {
  if (button) button.disabled = true;
  try { return await fn(); } catch (err) { toast(err.message, true); return undefined; } finally { if (button) button.disabled = false; }
}

/** show Laravel field errors under the matching inputs (#e_<field>) */
export function fieldErrors(errors, root = document) {
  root.querySelectorAll('.err').forEach((e) => (e.textContent = ''));
  for (const [k, msgs] of Object.entries(errors || {})) {
    const el = root.querySelector(`#e_${CSS.escape(k.replace(/\.(\d+)\./, '_$1_').replace(/\./g, '_'))}`) || root.querySelector(`#e_${CSS.escape(k.split('.')[0])}`);
    if (el) el.textContent = msgs[0];
  }
}
