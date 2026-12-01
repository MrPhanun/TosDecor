/** Pages every signed-in user has: notifications, profile (verification, password, two-step sign-in, Telegram), customer chat. */
import { $, $$, esc, safeUrl, hashParams } from '../core/dom.js';
import { api, upload } from '../core/http.js';
import { t } from '../core/i18n.js';
import { ftime, ago, money, badge } from '../core/format.js';
import { icon } from '../core/icons.js';
import { toast, busy, fieldErrors } from '../core/ui.js';
import { getUser, updateUser, isClient, can } from '../core/session.js';
import { shop } from '../core/store.js';
import { refreshCounters } from '../layout/shell.js';

const NICON = { order: 'cart', payment: 'money', stock: 'box', approval: 'check', chat: 'chat', return: 'undo', cash: 'receipt', announcement: 'bell' };

export async function renderNotifications(view) {
  let page = 1;
  const wrap = isClient() ? `<h1 style="margin-bottom:14px">${t('Notifications')}</h1>` : '';
  async function load() {
    const res = await api(`/notifications?page=${page}`);
    view.innerHTML = `${wrap}<div class="toolbar"><span class="spacer"></span><button class="btn btn-ghost" id="readAll">${t('Mark all as read')}</button></div>
      <div class="card"><div class="list">${res.data.map((n) => `<a class="li" href="${esc(safeUrl(n.link) || '#/notifications')}" data-id="${n.id}" style="${n.read_at ? '' : 'font-weight:600'}">
        <span class="inline" style="flex-wrap:nowrap"><span class="stat"><span class="ic" style="margin:0;width:34px;height:34px">${icon(NICON[n.type] || 'bell', 18)}</span></span><span>${esc(n.title)}${n.body ? `<div class="muted" style="font-weight:400;white-space:pre-line">${esc(n.body)}</div>` : ''}</span></span>
        <span class="muted nowrap">${n.read_at ? '' : '<span class="badge hot">new</span> '}${ago(n.created_at)}</span></a>`).join('') || `<div class="empty">${t('Nothing here yet.')}</div>`}</div></div>
      <div class="pager"><span>${res.total ? `${t('Showing')} ${res.from}–${res.to} ${t('of')} ${res.total}` : ''}</span><div><button class="btn btn-ghost btn-sm" id="prev" ${page <= 1 ? 'disabled' : ''}>${t('Previous')}</button><button class="btn btn-ghost btn-sm" id="next" ${page >= res.last_page ? 'disabled' : ''}>${t('Next')}</button></div></div>`;
    $('#readAll').onclick = (e) => busy(e.target, async () => { await api('/notifications/read-all', { method: 'POST' }); refreshCounters(); load(); });
    $('#prev').onclick = () => { page--; load(); };
    $('#next').onclick = () => { page++; load(); };
    $$('a.li[data-id]', view).forEach((a) => a.addEventListener('click', () => { api(`/notifications/${a.dataset.id}/read`, { method: 'POST' }).catch(() => {}); }));
  }
  await load();
}

/* ---------------- profile ---------------- */
export async function renderProfile(view) {
  const u = await api('/me');
  updateUser(u);
  const rules = shop().password_rules || {};
  const ruleText = `At least ${rules.min || 8} characters${rules.mixed ? ', upper and lower case' : ''}${rules.numbers ? ', a number' : ''}${rules.symbols ? ', a symbol' : ''}.`;
  view.innerHTML = `${isClient() ? `<h1 style="margin-bottom:14px">${t('Profile')}</h1>` : ''}
    ${!u.verified ? `<section class="card" style="margin-bottom:16px;border-color:var(--warn)"><h3>${t('Verify your account')}</h3><p class="muted">We sent a 6-digit code when you registered. Ask for a new one if it expired.</p>
      <form id="vf" class="inline"><select class="input" id="via" style="max-width:160px"><option value="email">${t('Email')}</option>${u.phone ? `<option value="phone">${t('Phone')} (SMS)</option>` : ''}</select>
      <input class="input" id="vcode" inputmode="numeric" maxlength="6" placeholder="${t('Verification code')}" style="max-width:180px"><button class="btn btn-primary">${t('Verify')}</button><button type="button" class="btn btn-ghost" id="resend">${t('Send code again')}</button></form><p class="muted small" id="devCode"></p></section>` : ''}
    <div class="grid-2">
      <section class="card"><h3>${t('My account')}</h3><form id="pf" class="stack">
        <div class="inline"><span class="avatar" style="width:64px;height:64px" id="av">${u.avatar ? `<img src="${esc(safeUrl(u.avatar))}" alt="">` : esc(u.name.charAt(0))}</span><input type="file" id="avFile" accept="image/*"><input type="hidden" id="avatar" value="${esc(u.avatar || '')}"></div>
        <div class="field"><label for="name">${t('Name')}</label><input class="input" id="name" value="${esc(u.name)}" required><span class="err" id="e_name"></span></div>
        <div class="field"><label>${t('Email')}</label><input class="input" value="${esc(u.email)}" disabled></div>
        <div class="field"><label for="phone">${t('Phone')}</label><input class="input" id="phone" value="${esc(u.phone || '')}"><span class="err" id="e_phone"></span></div>
        <div class="field"><label for="language">${t('Language')}</label><select class="input" id="language"><option value="en" ${u.language === 'en' ? 'selected' : ''}>English</option><option value="km" ${u.language === 'km' ? 'selected' : ''}>ខ្មែរ</option></select></div>
        <hr class="divider"><b>${t('Notifications')}</b>
        <label class="check"><input type="checkbox" id="notify_email" ${u.notify_email ? 'checked' : ''}> ${t('Notify me by email')}</label>
        <label class="check"><input type="checkbox" id="notify_telegram" ${u.notify_telegram ? 'checked' : ''}> ${t('Notify me on Telegram')}</label>
        <div class="field"><label for="telegram_chat_id">Telegram chat ID</label><input class="input" id="telegram_chat_id" value="${esc(u.telegram_chat_id || '')}" placeholder="e.g. 123456789"><span class="help">Message the shop's Telegram bot, then paste the chat ID it replies with.</span></div>
        <label class="check"><input type="checkbox" id="two_factor_enabled" ${u.two_factor_enabled ? 'checked' : ''}> ${t('Two-step sign-in')} — a code by email each time you sign in</label>
        <div class="form-actions"><button class="btn btn-primary">${t('Save changes')}</button></div></form></section>
      <section class="card"><h3>${t('Change password')}</h3><form id="cp" class="stack">
        <div class="field"><label for="cur">${t('Current password')}</label><input class="input" id="cur" type="password" autocomplete="current-password" required><span class="err" id="e_current_password"></span></div>
        <div class="field"><label for="np">${t('New password')}</label><input class="input" id="np" type="password" autocomplete="new-password" required><span class="help">${esc(ruleText)}</span><span class="err" id="e_password"></span></div>
        <div class="field"><label for="np2">${t('Confirm password')}</label><input class="input" id="np2" type="password" autocomplete="new-password" required></div>
        <p class="muted small">Changing the password signs you out on your other devices.</p>
        <div class="form-actions"><button class="btn btn-primary">${t('Change password')}</button></div></form></section>
    </div>`;

  $('#avFile').onchange = async (e) => { const f = e.target.files[0]; if (!f) return; try { const { path } = await upload(f); $('#avatar').value = path; $('#av').innerHTML = `<img src="${esc(path)}" alt="">`; } catch (err) { toast(err.message, true); } };
  $('#pf').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    try {
      const me = await api('/me', { method: 'PUT', body: { name: $('#name').value, phone: $('#phone').value || null, language: $('#language').value, avatar: $('#avatar').value || null, telegram_chat_id: $('#telegram_chat_id').value || null,
        notify_email: $('#notify_email').checked, notify_telegram: $('#notify_telegram').checked, two_factor_enabled: $('#two_factor_enabled').checked } });
      updateUser(me);
      const changedLang = (localStorage.getItem('tos_lang') || 'en') !== me.language;
      try { localStorage.setItem('tos_lang', me.language); } catch { /* storage off */ }
      toast(t('Saved'));
      if (changedLang) location.reload();
    } catch (err) { fieldErrors(err.errors, $('#pf')); throw err; }
  }); };
  $('#cp').onsubmit = (e) => { e.preventDefault(); busy(e.submitter, async () => {
    try { await api('/me/password', { method: 'PUT', body: { current_password: $('#cur').value, password: $('#np').value, password_confirmation: $('#np2').value } }); toast('Password changed'); e.target.reset(); } catch (err) { fieldErrors(err.errors, $('#cp')); throw err; }
  }); };
  $('#vf')?.addEventListener('submit', (e) => { e.preventDefault(); busy(e.submitter, async () => { updateUser(await api('/me/verify', { method: 'POST', body: { code: $('#vcode').value.trim(), via: $('#via').value } })); toast('Verified — thank you!'); renderProfile(view); }); });
  $('#resend')?.addEventListener('click', (e) => busy(e.target, async () => { const r = await api('/me/verify/resend', { method: 'POST', body: { via: $('#via').value } }); toast('Code sent'); if (r.dev_code) $('#devCode').textContent = `Developer machine — your code is ${r.dev_code}`; }));
}

/* ---------------- chat ---------------- */
export async function renderChat(view) {
  return isClient() ? clientChat(view) : staffChat(view);
}

function bubbles(msgs, myId, client) {
  return msgs.map((m) => {
    const mine = client ? m.sender_id === myId : m.sender_role !== 'client';
    return `<div class="msg ${mine ? 'mine' : ''}">${esc(m.body)}<small>${!client && mine ? esc(m.sender_name) + ' · ' : client && !mine ? esc(m.sender_name) + ' · ' : ''}${ftime(m.created_at)}</small></div>`;
  }).join('');
}

async function clientChat(view) {
  const me = getUser();
  view.innerHTML = `<h1 style="margin-bottom:14px">${t('Chat with us')}</h1>
    <section class="card convo" style="height:65vh;min-height:420px"><div class="convo-head"><b>${esc(shop().shop_name)}</b><div class="muted small">Sellers usually answer within a few minutes during opening hours.</div></div>
    <div class="msgs" id="msgs"></div><form class="compose" id="cf"><input class="input" id="body" maxlength="2000" placeholder="${t('Type a message…')}" autocomplete="off" required><button class="btn btn-primary">${t('Send')}</button></form></section>`;
  const load = async () => {
    const d = await api('/chat/messages');
    const box = $('#msgs');
    if (!box) return false;
    const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 40;
    box.innerHTML = bubbles(d.messages, me.id, true) || `<p class="muted">Ask us anything about decorations, delivery or your order. សួរយើងបានគ្រប់ពេល!</p>`;
    if (atBottom || !box.dataset.ready) { box.scrollTop = box.scrollHeight; box.dataset.ready = 1; }
    return true;
  };
  $('#cf').onsubmit = (e) => { e.preventDefault(); const v = $('#body').value.trim(); if (!v) return; busy(e.submitter, async () => { await api('/chat/messages', { method: 'POST', body: { body: v } }); $('#body').value = ''; await load(); $('#msgs').scrollTop = 1e9; }); };
  await load();
  refreshCounters();
  const timer = setInterval(async () => { if (!(await load().catch(() => false))) clearInterval(timer); }, 8000);
}

async function staffChat(view) {
  let current = Number(hashParams().get('client')) || null;
  const canSend = can('chat', 'add');
  view.innerHTML = `<div class="chat"><section class="card threads"><input class="input" id="tq" type="search" placeholder="${t('Search')}…" style="margin-bottom:8px"><div id="threads"></div></section>
    <section class="card convo"><div class="convo-head" id="ch"><span class="muted">Choose a conversation</span></div><div class="msgs" id="msgs"></div>
    ${canSend ? `<form class="compose" id="cf" hidden><input class="input" id="body" maxlength="2000" placeholder="${t('Type a message…')}" autocomplete="off" required><button class="btn btn-primary">${t('Send')}</button></form>` : ''}</section></div>`;
  let q = '';
  async function threads() {
    const rows = await api('/chat/threads' + (q ? '?q=' + encodeURIComponent(q) : ''));
    if (!$('#threads')) return false;
    if (!current && rows[0]) current = rows[0].client_id;
    $('#threads').innerHTML = rows.map((r) => `<div class="thread ${r.client_id === current ? 'active' : ''}" data-c="${r.client_id}"><div class="inline" style="justify-content:space-between"><b>${esc(r.name)}</b>${r.unread ? `<em class="count">${r.unread}</em>` : `<span class="muted small">${ago(r.last_at)}</span>`}</div><div class="muted small" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${r.sender_id === r.client_id ? '' : '↩ '}${esc(r.last_body)}</div></div>`).join('') || `<p class="muted">${t('Nothing here yet.')}</p>`;
    $$('.thread').forEach((th) => th.addEventListener('click', () => { current = Number(th.dataset.c); history.replaceState(null, '', `#/chat?client=${current}`); threads(); open(); }));
    return true;
  }
  async function open() {
    if (!current) return;
    const d = await api(`/chat/messages?client_id=${current}`);
    $('#ch').innerHTML = `<b>${esc(d.client.name)}</b> <span class="muted small">${esc(d.client.phone || '')} · ${esc(d.client.email)}</span>
      ${d.orders.length ? `<div class="chips" style="margin-top:6px">${d.orders.map((o) => `<a class="chip" href="#/orders?open=${o.id}">${esc(o.order_no)} · ${badge(o.status)} · ${money(o.total)}</a>`).join('')}</div>` : ''}`;
    const box = $('#msgs');
    box.innerHTML = bubbles(d.messages, getUser().id, false);
    box.scrollTop = box.scrollHeight;
    if ($('#cf')) $('#cf').hidden = false;
    refreshCounters();
  }
  $('#tq').oninput = (e) => { q = e.target.value.trim(); threads(); };
  $('#cf')?.addEventListener('submit', (e) => { e.preventDefault(); const v = $('#body').value.trim(); if (!v || !current) return; busy(e.submitter, async () => { await api('/chat/messages', { method: 'POST', body: { client_id: current, body: v } }); $('#body').value = ''; await open(); threads(); }); });
  await threads();
  await open();
  const timer = setInterval(async () => { if (!(await threads().catch(() => false))) clearInterval(timer); }, 10000);
}
