/** Sign in (every role, sent to their own page), two-step code, client registration + verification, password reset. */
import { $, $$ } from './core/dom.js';
import { api } from './core/http.js';
import { saveSession, signedIn, getUser } from './core/session.js';
import { setLang, t, lang } from './core/i18n.js';
import { applySeason } from './core/theme.js';
import { applyDesign } from './core/design.js';
import { fieldErrors } from './core/ui.js';

const params = new URLSearchParams(location.search);
const next = params.get('next') || '';
const remember = () => $('#remember')?.checked ?? true;
let challenge = null;
let pendingLogin = '';
let verifyVia = 'email';

const say = (text, kind = 'danger') => { const m = $('#msg'); m.className = `alert ${kind}`; m.textContent = text; m.hidden = !text; };
function show(id) { $$('.login-card form').forEach((f) => (f.hidden = f.id !== id)); say(''); $(`#${id} input`)?.focus(); }

/** where a user lands after sign-in: their own dashboard, or back to the page they came from */
function land(user) {
  const staff = user.role !== 'client';
  const target = next && next !== '#/' && (!staff || !/^#\/(checkout|cart|my-|order|wishlist|loyalty|addresses)/.test(next)) ? next : (staff ? '#/dashboard' : '#/');
  location.href = '/' + target;
}

async function finish(res) {
  saveSession(res.token, res.user, remember());
  if (res.user.language) setLang(res.user.language);
  land(res.user);
}

async function init() {
  if (signedIn() && !params.get('expired')) { land(getUser()); return; }
  document.documentElement.lang = lang();
  $$('[data-t]').forEach((el) => { el.textContent = t(el.dataset.t); });
  $$('[data-lang]').forEach((b) => { b.classList.toggle('on', b.dataset.lang === lang()); b.onclick = () => { setLang(b.dataset.lang); location.reload(); }; });
  $$('[data-go]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); show(a.dataset.go); }));
  $$('[data-show]').forEach((b) => b.addEventListener('click', () => { const i = $('#' + b.dataset.show); i.type = i.type === 'password' ? 'text' : 'password'; b.textContent = i.type === 'password' ? 'Show' : 'Hide'; }));
  if (params.get('expired')) say('Your session ended. Please sign in again.', 'warn');

  try {
    const s = await api('/public/settings');
    applySeason(s.season.active);
    applyDesign(s.design);
    $('#artShop').textContent = s.shop_name;
    document.title = `Sign in · ${s.shop_name}`;
    const r = s.password_rules;
    const rules = `At least ${r.min} characters${r.mixed ? ', upper and lower case' : ''}${r.numbers ? ', a number' : ''}${r.symbols ? ', a symbol' : ''}.`;
    $('#pwRules').textContent = rules; $('#pwRules2').textContent = rules;
  } catch { /* defaults */ }

  if (['localhost', '127.0.0.1'].includes(location.hostname)) {
    const demo = [['Administrator', 'admin@tosdecor.shop', 'Admin@12345'], ['Manager', 'manager@tosdecor.shop', 'Manager@12345'], ['Seller', 'seller1@tosdecor.shop', 'Seller@12345'], ['Client', 'client1@example.com', 'Client@12345']];
    $('#demo').hidden = false;
    $('#demo .chips').innerHTML = demo.map(([r], i) => `<button type="button" class="chip" data-d="${i}">${r}</button>`).join('');
    $$('[data-d]').forEach((b) => b.addEventListener('click', () => { [, $('#login').value, $('#password').value] = demo[b.dataset.d]; }));
  }
  if (params.get('register')) show('fRegister');

  $('#fLogin').onsubmit = (e) => submit(e, async () => {
    pendingLogin = $('#login').value.trim();
    if (!pendingLogin || !$('#password').value) throw new Error('Enter your email or phone and your password.');
    const res = await api('/login', { method: 'POST', body: { login: pendingLogin, password: $('#password').value } });
    if (res.two_factor) {
      challenge = res.challenge;
      $('#sentTo').textContent = res.sent_to;
      show('f2fa');
      if (res.dev_code) say(`Developer machine — the code is ${res.dev_code}`, 'info');
      return;
    }
    await finish(res);
  });
  $('#f2fa').onsubmit = (e) => submit(e, async () => finish(await api('/login/verify', { method: 'POST', body: { challenge, code: $('#code2').value.trim() } })));

  $('#fRegister').onsubmit = (e) => submit(e, async () => {
    if ($('#rPw').value !== $('#rPw2').value) throw new Error('The two passwords are not the same.');
    verifyVia = $('input[name=via]:checked').value;
    try {
      const res = await api('/register', { method: 'POST', body: { name: $('#rName').value.trim(), email: $('#rEmail').value.trim(), phone: $('#rPhone').value.trim() || null, password: $('#rPw').value, password_confirmation: $('#rPw2').value, verify_via: verifyVia, language: lang() } });
      saveSession(res.token, res.user, true);
      show('fVerify');
      say(res.dev_code ? `Account created. Developer machine — your code is ${res.dev_code}` : `Account created. We sent a code to your ${verifyVia === 'phone' ? 'phone' : 'email'}.`, 'ok');
    } catch (err) { fieldErrors(err.errors, $('#fRegister')); throw err; }
  });
  $('#fVerify').onsubmit = (e) => submit(e, async () => {
    const user = await api('/me/verify', { method: 'POST', body: { code: $('#vCode').value.trim(), via: verifyVia } });
    saveSession(localStorage.getItem('tos_token'), user, true);
    land(user);
  });
  $('#skipVerify').onclick = () => land(getUser());

  $('#fForgot').onsubmit = (e) => submit(e, async () => {
    pendingLogin = $('#fLoginId').value.trim();
    if (!pendingLogin) throw new Error('Enter your email or phone.');
    const res = await api('/password/forgot', { method: 'POST', body: { login: pendingLogin } });
    show('fReset');
    say(res.dev_code ? `Developer machine — the code is ${res.dev_code}` : res.message, 'info');
  });
  $('#fReset').onsubmit = (e) => submit(e, async () => {
    const res = await api('/password/reset', { method: 'POST', body: { login: pendingLogin, code: $('#rsCode').value.trim(), password: $('#rsPw').value, password_confirmation: $('#rsPw2').value } });
    show('fLogin');
    $('#login').value = pendingLogin;
    say(res.message, 'ok');
  });
}

async function submit(e, fn) {
  e.preventDefault();
  const btn = e.submitter || e.target.querySelector('button.btn-primary');
  btn.disabled = true;
  say('');
  try { await fn(); } catch (err) { say(err.message); } finally { btn.disabled = false; }
}

init();
