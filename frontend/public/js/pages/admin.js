/** Administrator: roles & permissions, system settings, season mode, security center, integrations, backup & restore, system health. */
import { $, $$, esc, safeUrl } from '../core/dom.js';
import { api, upload, download } from '../core/http.js';
import { can, getUser } from '../core/session.js';
import { t } from '../core/i18n.js';
import { ftime, bytes, ago, badge } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy, fieldErrors } from '../core/ui.js';
import { setShop } from '../core/store.js';
import { applySeason } from '../core/theme.js';

/* ---------------- roles & permissions ---------------- */
export async function renderRoles(view) {
  const d = await api('/roles');
  let role = d.roles.find((r) => r.editable) || d.roles[0];
  const edit = can('roles', 'edit');
  const paint = () => {
    const perms = role.permissions || {};
    let group = '';
    view.innerHTML = `<div class="tabs" id="rt">${d.roles.map((r) => `<button class="tab ${r.id === role.id ? 'active' : ''}" data-id="${r.id}">${esc(r.label)} <span class="muted">(${r.users})</span></button>`).join('')}</div>
      ${role.locked ? '<div class="alert" style="margin-bottom:12px">The Administrator always has every permission, so the shop can never be locked out.</div>' : !role.editable ? '<div class="alert" style="margin-bottom:12px">Clients only see the shop and their own account, cart, orders and chat — this is fixed.</div>' : '<p class="muted">Tick what this role may do. Changes apply the next time those users open a page; the server checks every request.</p>'}
      ${role.editable ? `<div class="table-wrap"><table class="matrix"><thead><tr><th>Module</th>${d.actions.map((a) => `<th>${esc(a)}</th>`).join('')}</tr></thead><tbody>
        ${d.modules.map((m) => { const head = m.group !== group ? `<tr class="grp"><td colspan="${d.actions.length + 1}">${esc(m.group)}</td></tr>` : ''; group = m.group;
          return head + `<tr><td>${esc(m.label)}</td>${d.actions.map((a) => `<td><input type="checkbox" data-m="${m.key}" data-a="${a}" ${(perms[m.key] || []).includes(a) ? 'checked' : ''} ${edit ? '' : 'disabled'} aria-label="${esc(m.label)} ${a}"></td>`).join('')}</tr>`; }).join('')}
      </tbody></table></div>
      ${edit ? '<div class="form-actions"><button class="btn btn-ghost" id="reset">Reset to defaults</button><button class="btn btn-primary" id="save">Save permissions</button></div>' : ''}` : ''}`;
    $$('#rt .tab').forEach((b) => b.addEventListener('click', () => { role = d.roles.find((r) => String(r.id) === b.dataset.id); paint(); }));
    $('#save')?.addEventListener('click', (e) => busy(e.target, async () => {
      const p = {};
      $$('.matrix input:checked').forEach((c) => (p[c.dataset.m] ||= []).push(c.dataset.a));
      role.permissions = (await api(`/roles/${role.id}`, { method: 'PUT', body: { permissions: p } })).permissions;
      toast(`Permissions of ${role.label} saved`); paint();
    }));
    $('#reset')?.addEventListener('click', (e) => busy(e.target, async () => { if (!confirm(`Reset ${role.label} to the default permissions?`)) return; role.permissions = (await api(`/roles/${role.id}/reset`, { method: 'POST' })).permissions; toast('Reset'); paint(); }));
  };
  paint();
}

/* ---------------- settings groups ---------------- */
const yesNo = (k, v) => `<select class="input" id="s_${k}"><option value="1" ${v === '1' ? 'selected' : ''}>Yes</option><option value="0" ${v !== '1' ? 'selected' : ''}>No</option></select>`;
const field = (k, label, html, help = '', full = false) => `<div class="field ${full ? 'full' : ''}"><label for="s_${k}">${esc(label)}</label>${html}${help ? `<span class="help">${help}</span>` : ''}<span class="err" id="e_${k}"></span></div>`;
const text = (k, v, type = 'text', extra = '') => `<input class="input" id="s_${k}" type="${type}" value="${esc(v ?? '')}" ${extra}>`;

async function settingsForm(view, group, build, after) {
  const s = await api(`/settings/${group}`);
  const editable = can(group === 'general' ? 'settings' : group, 'edit');
  view.innerHTML = `<form id="sf" class="card" novalidate><div class="form-grid">${build(s)}</div>${editable ? `<div class="form-actions"><button class="btn btn-primary">${t('Save changes')}</button></div>` : ''}</form><div id="extra"></div>`;
  if (!editable) $$('#sf .input').forEach((i) => (i.disabled = true));
  $('#sf').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    const body = {};
    $$('#sf [id^="s_"]').forEach((el) => { body[el.id.slice(2)] = el.value === '' ? null : el.value; });
    try {
      const saved = await api(`/settings/${group}`, { method: 'PUT', body });
      toast(t('Saved'));
      setShop(await api('/public/settings'));
      after?.(saved);
    } catch (err) { fieldErrors(err.errors, $('#sf')); throw err; }
  }); };
  return s;
}

export async function renderSettings(view) {
  await settingsForm(view, 'general', (s) => `
    ${field('shop_name', 'Shop name', text('shop_name', s.shop_name))}${field('shop_name_km', 'Shop name (Khmer)', text('shop_name_km', s.shop_name_km))}
    <div class="field full"><label>Logo</label><div class="inline"><span class="brand-mark" id="logoPrev" style="width:56px;height:56px">${s.logo ? `<img src="${esc(safeUrl(s.logo))}" alt="">` : 'ត'}</span><input type="file" id="logoFile" accept="image/*"><input type="hidden" id="s_logo" value="${esc(s.logo)}"><button type="button" class="btn btn-ghost btn-sm" id="noLogo">Remove</button></div></div>
    ${field('shop_phone', 'Phone', text('shop_phone', s.shop_phone))}${field('shop_email', 'Email', text('shop_email', s.shop_email, 'email'))}${field('shop_address', 'Address', text('shop_address', s.shop_address), '', true)}
    ${field('exchange_rate', 'Exchange rate (riel per 1 USD)', text('exchange_rate', s.exchange_rate, 'number', 'step="1" min="1000"'), 'Prices are kept in USD; riel amounts are shown with this rate.')}
    ${field('default_language', 'Default language', `<select class="input" id="s_default_language"><option value="en" ${s.default_language === 'en' ? 'selected' : ''}>English</option><option value="km" ${s.default_language === 'km' ? 'selected' : ''}>ខ្មែរ Khmer</option></select>`)}
    ${field('tax_rate', 'Tax (VAT) %', text('tax_rate', s.tax_rate, 'number', 'step="0.1" min="0"'))}${field('tax_included', 'Prices include tax', yesNo('tax_included', s.tax_included))}
    ${field('gift_wrap_fee', 'Gift wrap fee (USD)', text('gift_wrap_fee', s.gift_wrap_fee, 'number', 'step="0.01" min="0"'))}${field('commission_rate', 'Default seller commission %', text('commission_rate', s.commission_rate, 'number', 'step="0.1" min="0"'))}
    ${field('points_per_dollar', 'Loyalty points per $1', text('points_per_dollar', s.points_per_dollar, 'number', 'step="0.1" min="0"'))}${field('point_value', 'Value of 1 point (USD)', text('point_value', s.point_value, 'number', 'step="0.001" min="0"'))}
    ${field('min_redeem_points', 'Points needed to redeem', text('min_redeem_points', s.min_redeem_points, 'number', 'step="1" min="0"'))}`, () => location.reload());
  $('#logoFile').onchange = async (e) => { const f = e.target.files[0]; if (!f) return; try { const { path } = await upload(f); $('#s_logo').value = path; $('#logoPrev').innerHTML = `<img src="${esc(path)}" alt="">`; } catch (err) { toast(err.message, true); } };
  $('#noLogo').onclick = () => { $('#s_logo').value = ''; $('#logoPrev').textContent = 'ត'; };
}

export async function renderSeason(view) {
  const s = await settingsForm(view, 'season', (v) => `
    <div class="full alert ${v.active_now ? 'ok' : ''}" id="seasonState">${v.active_now ? '✦ Khmer New Year mode is <b>ON</b>: festive colours, garland, greeting strip and season-only banners are showing.' : 'Khmer New Year mode is <b>off</b> right now.'}</div>
    ${field('season_mode', 'Mode', `<select class="input" id="s_season_mode"><option value="auto" ${v.season_mode === 'auto' ? 'selected' : ''}>Automatic — on between the dates below</option><option value="on" ${v.season_mode === 'on' ? 'selected' : ''}>Always on (preview / extend)</option><option value="off" ${v.season_mode === 'off' ? 'selected' : ''}>Off</option></select>`)}
    <div></div>
    ${field('season_start', 'Starts (MM-DD)', text('season_start', v.season_start, 'text', 'pattern="\\d{2}-\\d{2}" placeholder="04-13"'), 'Khmer New Year is usually 13 or 14 April.')}${field('season_end', 'Ends (MM-DD)', text('season_end', v.season_end, 'text', 'placeholder="04-16"'))}
    ${field('season_greeting_km', 'Greeting (Khmer)', text('season_greeting_km', v.season_greeting_km))}${field('season_greeting_en', 'Greeting (English)', text('season_greeting_en', v.season_greeting_en))}
    <div class="full muted">Banners marked "Show only in Khmer New Year mode" in <a href="#/contents">Content</a> appear only while the mode is on.</div>`, (saved) => {
    applySeason(saved.active_now);
    $('#seasonState').className = `full alert ${saved.active_now ? 'ok' : ''}`;
    $('#seasonState').innerHTML = saved.active_now ? '✦ Khmer New Year mode is <b>ON</b>.' : 'Khmer New Year mode is <b>off</b> right now.';
  });
  return s;
}

export async function renderSecurity(view) {
  await settingsForm(view, 'security', (s) => `
    <div class="full"><h3>Password rules</h3></div>
    ${field('password_min_length', 'Minimum length', text('password_min_length', s.password_min_length, 'number', 'min="6" max="64"'))}${field('password_mixed_case', 'Require upper and lower case', yesNo('password_mixed_case', s.password_mixed_case))}
    ${field('password_numbers', 'Require a number', yesNo('password_numbers', s.password_numbers))}${field('password_symbols', 'Require a symbol', yesNo('password_symbols', s.password_symbols))}
    <div class="full"><h3>Sign-in</h3></div>
    ${field('max_login_attempts', 'Failed attempts before lock (0 = never)', text('max_login_attempts', s.max_login_attempts, 'number', 'min="0"'))}${field('lockout_minutes', 'Lock for (minutes)', text('lockout_minutes', s.lockout_minutes, 'number', 'min="1"'))}
    ${field('session_timeout_minutes', 'Sign out after inactivity (minutes, 0 = never)', text('session_timeout_minutes', s.session_timeout_minutes, 'number', 'min="0"'))}
    ${field('two_factor_mode', 'Two-step sign-in (code by email)', `<select class="input" id="s_two_factor_mode">${[['off', 'Off'], ['optional', 'Optional — each user chooses in their profile'], ['staff', 'Required for staff'], ['all', 'Required for everyone']].map(([v, l]) => `<option value="${v}" ${s.two_factor_mode === v ? 'selected' : ''}>${l}</option>`).join('')}</select>`)}`);
  const extra = $('#extra');
  async function sessions() {
    const d = await api('/security/sessions');
    extra.innerHTML = `
      ${d.locked.length ? `<section class="card" style="margin-top:16px"><h3>Locked accounts</h3>${d.locked.map((u) => `<div class="li"><span><b>${esc(u.name)}</b> <span class="muted">${esc(u.email)} · until ${ftime(u.locked_until)}</span></span><button class="btn btn-ghost btn-sm" data-unlock="${u.id}">Unlock</button></div>`).join('')}</section>` : ''}
      <section class="card" style="margin-top:16px"><div class="card-head"><h3>Signed-in sessions (${d.sessions.length})</h3><button class="btn btn-ghost btn-sm" id="rs">Refresh</button></div>
      <div class="table-wrap" style="box-shadow:none"><table class="responsive"><thead><tr><th>User</th><th>Device</th><th>Signed in</th><th>Last active</th><th>Expires</th><th></th></tr></thead><tbody>
      ${d.sessions.map((s) => `<tr><td data-label="User"><b>${esc(s.name)}</b> ${badge(s.role, {})}<div class="muted">${esc(s.email)}</div></td><td data-label="Device" class="small">${esc(s.device)}</td><td data-label="Signed in">${ftime(s.created_at)}</td><td data-label="Last active">${s.last_used_at ? ago(s.last_used_at) : '—'}</td><td data-label="Expires">${s.expires_at ? ftime(s.expires_at) : 'never'}</td>
        <td class="actions">${s.id === d.current_token ? '<span class="badge ok">this browser</span>' : `${can('security', 'edit') ? `<button class="btn btn-ghost btn-sm" data-end="${s.id}">End session</button><button class="btn btn-danger btn-sm" data-user="${s.user_id}" data-name="${esc(s.name)}">Sign out everywhere</button>` : ''}`}</td></tr>`).join('')}
      </tbody></table></div></section>`;
    $('#rs').onclick = sessions;
    $$('[data-end]', extra).forEach((b) => b.addEventListener('click', () => busy(b, async () => { await api(`/security/sessions/${b.dataset.end}`, { method: 'DELETE' }); toast('Session ended'); sessions(); })));
    $$('[data-user]', extra).forEach((b) => b.addEventListener('click', () => busy(b, async () => { if (!confirm(`Force ${b.dataset.name} to sign out of every device?`)) return; const r = await api(`/security/users/${b.dataset.user}/logout`, { method: 'POST' }); toast(`${r.signed_out} session(s) ended`); sessions(); })));
    $$('[data-unlock]', extra).forEach((b) => b.addEventListener('click', () => busy(b, async () => { await api(`/security/users/${b.dataset.unlock}/unlock`, { method: 'POST' }); toast('Unlocked'); sessions(); })));
  }
  await sessions();
}

export async function renderIntegrations(view) {
  const sec = (title, help, inner) => `<div class="full" style="margin-top:6px"><h3>${title}</h3><p class="muted small" style="margin:2px 0 0">${help}</p></div>${inner}`;
  await settingsForm(view, 'integrations', (s) => `
    ${sec('KHQR (Bakong)', 'Customers scan a KHQR code at checkout and at the POS. Staff confirm the payment in the order.', `${field('khqr_enabled', 'Enabled', yesNo('khqr_enabled', s.khqr_enabled))}${field('khqr_account_id', 'Bakong account ID', text('khqr_account_id', s.khqr_account_id), 'e.g. shopname@aclb')}${field('khqr_merchant_name', 'Merchant name on the QR', text('khqr_merchant_name', s.khqr_merchant_name))}${field('khqr_city', 'City', text('khqr_city', s.khqr_city))}`)}
    ${sec('ABA PayWay', 'Merchant ID and API key from ABA. Without them, customers pay in the ABA app with the order number as reference.', `${field('aba_enabled', 'Enabled', yesNo('aba_enabled', s.aba_enabled))}${field('aba_merchant_id', 'Merchant ID', text('aba_merchant_id', s.aba_merchant_id))}${field('aba_api_key', 'API key', text('aba_api_key', s.aba_api_key, 'password', 'autocomplete="off"'), 'Stored on the server; only the last 4 characters are shown.')}${field('aba_api_url', 'API URL', text('aba_api_url', s.aba_api_url))}`)}
    ${sec('Wing', 'Wing merchant details.', `${field('wing_enabled', 'Enabled', yesNo('wing_enabled', s.wing_enabled))}${field('wing_merchant_id', 'Merchant ID', text('wing_merchant_id', s.wing_merchant_id))}${field('wing_api_key', 'API key', text('wing_api_key', s.wing_api_key, 'password', 'autocomplete="off"'))}`)}
    ${sec('Telegram', 'A bot from @BotFather. The shop chat ID receives new orders and low-stock alerts; customers can add their own chat ID in their profile.', `${field('telegram_enabled', 'Enabled', yesNo('telegram_enabled', s.telegram_enabled))}${field('telegram_bot_token', 'Bot token', text('telegram_bot_token', s.telegram_bot_token, 'password', 'autocomplete="off"'))}${field('telegram_chat_id', 'Shop chat / group ID', text('telegram_chat_id', s.telegram_chat_id))}<div class="field"><label>&nbsp;</label><button type="button" class="btn btn-ghost" data-test="telegram">Send test message</button></div>`)}
    ${sec('SMS', 'Any SMS provider with an HTTP API (POST to, from, text with a bearer key). Used for phone verification codes.', `${field('sms_enabled', 'Enabled', yesNo('sms_enabled', s.sms_enabled))}${field('sms_api_url', 'Provider URL', text('sms_api_url', s.sms_api_url))}${field('sms_api_key', 'API key', text('sms_api_key', s.sms_api_key, 'password', 'autocomplete="off"'))}${field('sms_sender', 'Sender name', text('sms_sender', s.sms_sender))}<div class="field"><label>&nbsp;</label><button type="button" class="btn btn-ghost" data-test="sms">Send test SMS to me</button></div>`)}
    ${sec('Email', 'Order updates and codes. The mail server itself is set in the server .env file (MAIL_*).', `${field('mail_enabled', 'Send emails', yesNo('mail_enabled', s.mail_enabled))}<div class="field"><label>&nbsp;</label><button type="button" class="btn btn-ghost" data-test="email">Send test email to ${esc(getUser().email)}</button></div>`)}
    ${sec('Google Sheet backup', 'Used by the "Backup to Google Sheet" button on Backup & restore. Make a Google Sheet, add <a href="/files/google-sheet-backup.gs.txt" target="_blank" rel="noopener">this Apps Script</a> (setup steps are at the top of the file), deploy it as a web app and paste its URL and token here. Only orders, products, stock and customers are sent — never password hashes or payment details.', `${field('gsheet_enabled', 'Enabled', yesNo('gsheet_enabled', s.gsheet_enabled))}${field('gsheet_url', 'Apps Script web app URL', text('gsheet_url', s.gsheet_url, 'password', 'autocomplete="off" placeholder="https://script.google.com/macros/s/…/exec"'), 'Stored on the server; only the last 4 characters are shown.')}${field('gsheet_token', 'Token (same as TOKEN in the script)', text('gsheet_token', s.gsheet_token, 'password', 'autocomplete="off"'))}`)}`);
  $$('[data-test]').forEach((b) => b.addEventListener('click', () => busy(b, async () => {
    try { const r = await api(`/integrations/test/${b.dataset.test}`, { method: 'POST' }); toast(r.message); } catch (err) { toast(err.message, true); }
  })));
}

/* ---------------- backup & restore ---------------- */
export async function renderBackups(view) {
  async function load() {
    const d = await api('/backups');
    view.innerHTML = `<div class="cards"><div class="card stat"><div class="ic">${icon('database')}</div><div class="num">${d.last_backup_at ? ago(d.last_backup_at) : 'Never'}</div><div class="lbl">Last backup</div><div class="hint">${d.last_backup_at ? ftime(d.last_backup_at) : ''}</div></div>
      <div class="card"><b>Automatic backups</b><p class="muted" style="margin:6px 0 0">A full backup is written every night (server scheduler) and also whenever an administrator opens this page and the last one is over a day old. The newest ${d.keep} are kept.</p></div></div>
      <div class="card" style="margin-bottom:14px"><div class="card-head"><b>Backup to Google Sheet</b>${can('backups', 'export') ? `<button class="btn btn-ghost" id="sheet" ${d.sheet.enabled ? '' : 'disabled'}>Backup to Google Sheet</button>` : ''}</div>
        <p class="muted small" style="margin:4px 0 0">Copies orders, products, stock and customers into a Google Sheet (one tab each). Password hashes, login tokens and payment details are never sent. ${d.sheet.enabled ? (d.sheet.last_at ? 'Last sent ' + ago(d.sheet.last_at) + '.' : 'Not sent yet.') : `Set it up first under <a href="#/integrations">Integrations</a>.`}</p></div>
      <div class="toolbar">${can('backups', 'edit') ? '<label class="btn btn-ghost" style="cursor:pointer">Restore from a file…<input type="file" id="upfile" accept=".sql" hidden></label>' : ''}<span class="spacer"></span>${can('backups', 'add') ? '<button class="btn btn-primary" id="now">Back up now</button>' : ''}</div>
      <div class="table-wrap"><table class="responsive"><thead><tr><th>File</th><th>Made</th><th>Kind</th><th class="num">Size</th><th></th></tr></thead><tbody>
      ${d.files.map((f) => `<tr><td data-label="File"><code>${esc(f.name)}</code></td><td data-label="Made">${ftime(f.created_at)}</td><td data-label="Kind">${badge(f.kind, { auto: 'info', manual: 'ok', 'before restore': 'warn', uploaded: 'info' })}</td><td class="num" data-label="Size">${bytes(f.size)}</td>
        <td class="actions">${can('backups', 'export') ? `<button class="btn btn-ghost btn-sm" data-dl="${esc(f.name)}">Download</button>` : ''}${can('backups', 'edit') ? `<button class="btn btn-primary btn-sm" data-restore="${esc(f.name)}">Restore</button>` : ''}${can('backups', 'delete') ? `<button class="btn btn-danger btn-sm" data-del="${esc(f.name)}">${t('Delete')}</button>` : ''}</td></tr>`).join('') || '<tr><td colspan="5" class="empty">No backups yet.</td></tr>'}
      </tbody></table></div>`;
    $('#sheet')?.addEventListener('click', (e) => busy(e.target, async () => {
      try {
        const r = await api('/backups/sheet', { method: 'POST' });
        toast('Sent to Google Sheet — ' + Object.entries(r.counts).map(([k, n]) => `${k} ${n}`).join(', '));
        load();
      } catch (err) { toast(err.message, true); }
    }));
    $('#upfile')?.addEventListener('change', async (e) => {
      const f = e.target.files[0];
      e.target.value = '';
      if (!f || !confirm(`Restore from ${f.name}?

All current data is replaced by this file. A safety backup of the current data is made first.`)) return;
      try {
        const r = await upload(f, '/backups/upload');
        alert(`Restored ${r.restored}.
Safety copy of the previous data: ${r.safety_copy}`);
        location.reload();
      } catch (err) { toast(err.message, true); }
    });
    $('#now')?.addEventListener('click', (e) => busy(e.target, async () => { const r = await api('/backups', { method: 'POST' }); toast('Backup written: ' + r.name); load(); }));
    $$('[data-dl]').forEach((b) => b.addEventListener('click', () => busy(b, () => download('/backups/' + encodeURIComponent(b.dataset.dl), b.dataset.dl))));
    $$('[data-del]').forEach((b) => b.addEventListener('click', () => busy(b, async () => { if (!confirm(`Delete ${b.dataset.del}?`)) return; await api('/backups/' + encodeURIComponent(b.dataset.del), { method: 'DELETE' }); load(); })));
    $$('[data-restore]').forEach((b) => b.addEventListener('click', () => busy(b, async () => {
      if (!confirm(`Restore ${b.dataset.restore}?\n\nAll current data is replaced by this backup. A safety backup of the current data is made first.`)) return;
      const r = await api('/backups/' + encodeURIComponent(b.dataset.restore) + '/restore', { method: 'POST' });
      alert(`Restored ${r.restored}.\nSafety copy of the previous data: ${r.safety_copy}`);
      location.reload();
    })));
  }
  await load();
}

/* ---------------- system health ---------------- */
export async function renderHealth(view) {
  const d = await api('/health');
  const s = d.storage;
  const usedPct = s.disk_total ? Math.round(((s.disk_total - s.disk_free) / s.disk_total) * 100) : 0;
  view.innerHTML = `<div class="cards">
      <div class="card stat"><div class="ic">${icon('alert')}</div><div class="num ${d.errors.length ? 'neg' : ''}">${d.errors.length}</div><div class="lbl">Errors in the last 7 days</div></div>
      <div class="card stat"><div class="ic">${icon('refresh')}</div><div class="num ${d.failed.length ? 'neg' : ''}">${d.failed.length}</div><div class="lbl">Failed tasks (email / Telegram / SMS)</div></div>
      <div class="card stat"><div class="ic">${icon('database')}</div><div class="num">${bytes(s.database)}</div><div class="lbl">Database</div><div class="hint">Uploads ${bytes(s.uploads)} · backups ${bytes(s.backups)} · logs ${bytes(s.logs)}</div></div>
      <div class="card stat"><div class="ic">${icon('box')}</div><div class="num">${usedPct}%</div><div class="lbl">Disk used</div><div class="hint">${bytes(s.disk_free)} free of ${bytes(s.disk_total)}</div></div></div>
    <div class="grid-2">
      <section class="card"><h3>Recent errors</h3><div class="list">${d.errors.map((e) => `<div class="li"><span class="small" style="overflow-wrap:anywhere"><span class="badge danger">${esc(e.level)}</span> ${esc(e.message)}</span><span class="muted nowrap small">${ftime(e.time)}</span></div>`).join('') || '<p class="muted">No errors. 🎉</p>'}</div></section>
      <section class="card"><div class="card-head"><h3>Failed tasks</h3>${d.failed.length && can('health', 'edit') ? '<button class="btn btn-ghost btn-sm" id="clear">Clear</button>' : ''}</div><div class="list">${d.failed.map((f) => `<div class="li"><span class="small"><b>${esc(f.queue)}</b> ${esc(f.payload)}<div class="muted" style="overflow-wrap:anywhere">${esc(f.exception)}</div></span><span class="muted nowrap small">${ftime(f.failed_at)}</span></div>`).join('') || '<p class="muted">Nothing failed.</p>'}</div></section>
      <section class="card"><h3>Largest tables</h3><div class="list">${s.tables.map((x) => `<div class="li"><span>${esc(x.name)} <span class="muted">${Number(x.row_count).toLocaleString()} rows</span></span><b>${bytes(x.bytes)}</b></div>`).join('')}</div></section>
      <section class="card"><h3>Application</h3><dl class="kv"><dt>PHP</dt><dd>${esc(d.app.php)}</dd><dt>Laravel</dt><dd>${esc(d.app.laravel)}</dd><dt>Environment</dt><dd>${esc(d.app.env)} ${d.app.debug ? badge('debug on', { 'debug on': 'warn' }) : ''}</dd><dt>Mail driver</dt><dd>${esc(d.app.mail)}</dd><dt>Server time</dt><dd>${esc(d.app.time)} (${esc(d.app.timezone)})</dd><dt>Last backup</dt><dd>${d.app.last_backup_at ? ftime(d.app.last_backup_at) : 'never'}</dd></dl></section>
    </div>`;
  $('#clear')?.addEventListener('click', (e) => busy(e.target, async () => { await api('/health/failed', { method: 'DELETE' }); renderHealth(view); }));
}
