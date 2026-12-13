// Member accounts on the public site: sign-in/sign-up dialog, favorites, and the admin role's multi-program copy.
(() => {
 const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
 const dialog = document.getElementById('member-dialog');
 const PENDING = 'rv-member-pending';
 const post = (url, data) => fetch(url, {method: 'POST', body: data, credentials: 'same-origin', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest'}})
  .then(async response => ({ok: response.ok, status: response.status, body: await response.json().catch(() => ({}))}));

 // ---- Sign-in / sign-up dialog (guests only) ----
 // Sign-up runs in two steps: the form, then the code emailed to the address (account/register/verify).
 let pendingEmail = dialog?.dataset.pendingEmail || '';
 let resendAt = Date.now() + Number(dialog?.dataset.resendIn || 0) * 1000;
 let countdownTimer = null;
 const showPanel = (id, tabName) => {
  dialog.querySelectorAll('[role="tab"]').forEach(tab => tab.setAttribute('aria-selected', String(tab.dataset.memberTab === tabName)));
  dialog.querySelectorAll('.member-form').forEach(panel => { panel.hidden = panel.id !== id; });
  dialog.querySelector('#' + id + ' input:not([type="hidden"]):not([tabindex="-1"])')?.focus();
 };
 const tickCountdown = () => {
  const button = dialog.querySelector('[data-verify-resend]');
  const left = Math.ceil((resendAt - Date.now()) / 1000);
  button.disabled = left > 0;
  dialog.querySelector('[data-verify-countdown]').textContent = left > 0 ? ' (' + left + ' วินาที)' : '';
  if (left <= 0) { clearInterval(countdownTimer); countdownTimer = null; }
 };
 const showVerify = () => {
  dialog.querySelector('[data-verify-email]').textContent = pendingEmail;
  showPanel('member-verify', 'register');
  if (!countdownTimer) countdownTimer = setInterval(tickCountdown, 1000);
  tickCountdown();
 };
 const showTab = name => {
  if (!dialog) return;
  if (name === 'register' && pendingEmail) showVerify();
  else showPanel('member-' + name, name);
 };
 const restartSignup = message => {
  pendingEmail = '';
  showPanel('member-register', 'register');
  const error = dialog.querySelector('#member-register [data-form-error]');
  error.textContent = message;
  error.hidden = !message;
 };
 let recaptchaLoading = null;
 const loadRecaptcha = () => {
  const key = dialog?.dataset.recaptcha;
  if (!key || window.grecaptcha) return Promise.resolve();
  recaptchaLoading ||= new Promise(resolve => {
   const script = document.createElement('script');
   script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
   script.async = true;
   script.onload = resolve;
   script.onerror = resolve;
   document.head.append(script);
  });
  return recaptchaLoading;
 };
 const openDialog = (tab = 'login', reason = '') => {
  if (!dialog) return;
  const intro = dialog.querySelector('[data-member-reason]');
  intro.textContent = reason;
  intro.hidden = !reason;
  if (!dialog.open) dialog.showModal();
  showTab(tab);
  loadRecaptcha();
 };
 window.rvMemberLogin = openDialog;

 document.addEventListener('click', event => {
  const opener = event.target.closest('[data-member-open]');
  if (opener) { event.preventDefault(); openDialog(opener.dataset.memberOpen); }
 });
 if (dialog) {
  dialog.addEventListener('click', event => {
   if (event.target === dialog || event.target.closest('[data-member-close]')) dialog.close();
   const tab = event.target.closest('[data-member-tab]');
   if (tab) showTab(tab.dataset.memberTab);
  });
  dialog.addEventListener('close', () => {
   // Closing without signing in drops whatever the visitor was trying to do.
   sessionStorage.removeItem(PENDING);
  });
  if (dialog.hasAttribute('data-open-on-load')) openDialog('login', 'กรุณาเข้าสู่ระบบเพื่อดูหน้าบัญชีของคุณ');

  dialog.querySelectorAll('[data-member-form]').forEach(form => {
   const formError = form.querySelector('[data-form-error]');
   const hints = new Map([...form.querySelectorAll('[data-field-error]')].map(el => [el, el.textContent]));
   const reset = () => {
    formError.hidden = true;
    hints.forEach((text, el) => { el.textContent = text; el.classList.remove('is-error'); });
    form.querySelectorAll('[aria-invalid]').forEach(input => input.removeAttribute('aria-invalid'));
   };
   form.addEventListener('submit', async event => {
    event.preventDefault();
    reset();
    if (!form.checkValidity()) {
     const invalid = form.querySelector(':invalid');
     invalid?.setAttribute('aria-invalid', 'true');
     formError.textContent = 'กรุณากรอกข้อมูลให้ครบถ้วน';
     formError.hidden = false;
     invalid?.focus();
     return;
    }
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    try {
     if (form.elements.recaptcha_token && dialog.dataset.recaptcha) {
      await loadRecaptcha();
      form.elements.recaptcha_token.value = window.grecaptcha
       ? await new Promise(resolve => grecaptcha.ready(() => grecaptcha.execute(dialog.dataset.recaptcha, {action: 'register'}).then(resolve, () => resolve(''))))
       : '';
     }
     const result = await post(form.action, new FormData(form));
     if (result.ok && result.body.verify) {
      pendingEmail = result.body.email;
      resendAt = Date.now() + Number(result.body.resend_in || 0) * 1000;
      form.elements.password.value = form.elements.password_confirm.value = '';
      dialog.querySelector('[data-verify-form]').reset();
      dialog.querySelector('[data-verify-status]').textContent = '';
      showVerify();
      return;
     }
     if (!result.ok && result.body.restart) { restartSignup(result.body.error); return; }
     if (result.ok && result.body.ok) {
      // Pending actions run after the reload, once the page knows who is signed in.
      location.reload();
      return;
     }
     formError.textContent = result.body.error || ([403, 419].includes(result.status) ?'หน้าเว็บหมดอายุ กรุณาโหลดหน้าใหม่' : 'ไม่สามารถดำเนินการได้ กรุณาลองใหม่');
     formError.hidden = false;
     Object.entries(result.body.fields || {}).forEach(([name, message]) => {
      const hint = form.querySelector('[data-field-error="' + name + '"]');
      if (hint) { hint.textContent = message; hint.classList.add('is-error'); }
      form.elements[name]?.setAttribute?.('aria-invalid', 'true');
     });
     (form.querySelector('[aria-invalid="true"]') || formError).focus?.();
    } catch {
     formError.textContent = 'เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่';
     formError.hidden = false;
    } finally {
     button.disabled = false;
    }
   });
  });
 }

 if (dialog) {
  const status = dialog.querySelector('[data-verify-status]');
  dialog.querySelector('[data-verify-resend]').addEventListener('click', async event => {
   const button = event.currentTarget;
   button.disabled = true;
   status.textContent = 'กำลังส่งรหัสใหม่…';
   try {
    const result = await post(button.dataset.url, new FormData());
    if (!result.ok && !result.body.email) { restartSignup(result.body.error || 'การสมัครหมดอายุ กรุณากรอกข้อมูลสมัครใหม่'); return; }
    if (result.body.resend_in !== undefined) resendAt = Date.now() + Number(result.body.resend_in) * 1000;
    status.textContent = result.ok ? 'ส่งรหัสใหม่แล้ว รหัสเดิมใช้ไม่ได้อีก' : (result.body.error || 'ส่งรหัสไม่สำเร็จ');
   } catch {
    status.textContent = 'เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่';
   } finally {
    if (!countdownTimer) countdownTimer = setInterval(tickCountdown, 1000);
    tickCountdown();
   }
  });
  dialog.querySelector('[data-verify-cancel]').addEventListener('click', event => {
   post(event.currentTarget.dataset.url, new FormData()).catch(() => {});
   restartSignup('');
  });
  // Codes are digits only; strip spaces or dashes pasted from the email.
  dialog.querySelector('.member-code').addEventListener('input', event => {
   event.target.value = event.target.value.replace(/\D+/g, '').slice(0, 6);
  });
 }

 // ---- Header account menu ----
 document.addEventListener('click', event => {
  document.querySelectorAll('.member-menu[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
 });
 document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  const menu = document.querySelector('.member-menu[open]');
  if (menu) { menu.open = false; menu.querySelector('summary').focus(); }
 });

 // ---- Favorites ----
 const setFavorite = (id, on) => {
  document.querySelectorAll('[data-favorite="' + id + '"]').forEach(button => {
   button.classList.toggle('is-active', on);
   button.setAttribute('aria-pressed', String(on));
   button.setAttribute('aria-label', (on ? 'นำออกจากรายการโปรด' : 'เพิ่มในรายการโปรด') + button.getAttribute('aria-label').replace(/^[^:]*/, ''));
   button.querySelector('.material-icons').textContent = on ? 'favorite' : 'favorite_border';
   const label = button.querySelector('span');
   if (label) label.textContent = on ? 'อยู่ในรายการโปรด' : 'บันทึกเป็นรายการโปรด';
  });
 };
 const setCount = count => {
  const badge = document.querySelector('[data-favorite-count]');
  if (!badge) return;
  badge.textContent = count;
  badge.hidden = !count;
  badge.closest('a')?.setAttribute('aria-label', 'รายการโปรด ' + count + ' โปรแกรม');
 };
 const toggleFavorite = async button => {
  button.disabled = true;
  try {
   const result = await post(button.dataset.url, new FormData());
   if (result.status === 401) { location.reload(); return; }
   if (!result.ok) throw new Error(result.body.error);
   setFavorite(button.dataset.favorite, result.body.favorite);
   setCount(result.body.count);
  } catch (error) {
   alert(error.message || 'บันทึกรายการโปรดไม่สำเร็จ กรุณาลองใหม่');
  } finally {
   button.disabled = false;
  }
 };
 document.addEventListener('click', event => {
  const button = event.target.closest('[data-favorite]');
  if (!button) return;
  event.preventDefault();
  if (dialog) {
   sessionStorage.setItem(PENDING, JSON.stringify({favorite: button.dataset.favorite}));
   openDialog('login', 'เข้าสู่ระบบหรือสมัครสมาชิก เพื่อบันทึกโปรแกรมนี้ไว้ในรายการโปรด');
   return;
  }
  toggleFavorite(button);
 });
 // After signing in from a heart, save that program (only adds; a second tap removes as usual).
 if (!dialog) {
  const pending = JSON.parse(sessionStorage.getItem(PENDING) || 'null');
  sessionStorage.removeItem(PENDING);
  const button = pending?.favorite && document.querySelector('[data-favorite="' + CSS.escape(pending.favorite) + '"]');
  if (button && !button.classList.contains('is-active')) toggleFavorite(button);
 }

 // ---- Admin role: pick programs across pages, copy them as one block of text ----
 const bar = document.querySelector('[data-copy-bar]');
 if (!bar) return;
 const STORE = 'rv-copy-selection';
 const read = () => { try { return JSON.parse(localStorage.getItem(STORE) || '[]').filter(item => /^\d+$/.test(item.id)); } catch { return []; } };
 let selection = read();
 const status = bar.querySelector('[data-copy-status]');
 const render = () => {
  localStorage.setItem(STORE, JSON.stringify(selection));
  const ids = new Set(selection.map(item => item.id));
  document.querySelectorAll('[data-copy-select]').forEach(box => { box.checked = ids.has(box.dataset.copySelect); });
  const picked = new Set(selection.flatMap(item => (item.rates || []).map(key => item.id + '#' + key)));
  document.querySelectorAll('[data-copy-rate]').forEach(box => { box.checked = picked.has(box.dataset.copyRate + '#' + box.value); });
  document.querySelectorAll('[data-copy-level]').forEach(levelBox => {
   const rows = [...levelBox.closest('tbody').querySelectorAll('[data-copy-rate]')];
   const on = rows.filter(box => box.checked).length;
   levelBox.checked = rows.length > 0 && on === rows.length;
   levelBox.indeterminate = on > 0 && on < rows.length;
  });
  bar.querySelector('[data-copy-count]').textContent = selection.length;
  bar.hidden = !selection.length;
  document.body.classList.toggle('has-copy-bar', selection.length > 0);
 };
 document.addEventListener('change', event => {
  const box = event.target.closest('[data-copy-select]');
  if (!box) return;
  const kept = selection.find(item => item.id === box.dataset.copySelect);
  selection = selection.filter(item => item.id !== box.dataset.copySelect);
  if (box.checked) selection.push({id: box.dataset.copySelect, title: box.dataset.title, whole: true, rates: kept?.rates || []});
  status.textContent = '';
  render();
 });
 // Rate rows on a private program's price table: the program joins the selection carrying the picked rows,
 // and leaves it again when its last row is cleared (unless it was also ticked as a whole program).
 const pickRates = (boxes, on) => {
  boxes.forEach(box => {
   const id = box.dataset.copyRate;
   let item = selection.find(entry => entry.id === id);
   if (!item && !on) return;
   if (!item) selection.push(item = {id, title: box.dataset.title, rates: []});
   item.rates = (item.rates || []).filter(key => key !== box.value);
   if (on) item.rates.push(box.value);
   if (!item.rates.length && !item.whole) selection = selection.filter(entry => entry !== item);
  });
  status.textContent = '';
  render();
 };
 document.addEventListener('change', event => {
  const row = event.target.closest('[data-copy-rate]');
  if (row) return pickRates([row], row.checked);
  const level = event.target.closest('[data-copy-level]');
  if (level) pickRates([...level.closest('tbody').querySelectorAll('[data-copy-rate]')], level.checked);
 });
 document.querySelector('[data-copy-all]')?.addEventListener('click', () => {
  document.querySelectorAll('[data-copy-select]').forEach(box => {
   if (!selection.some(item => item.id === box.dataset.copySelect)) selection.push({id: box.dataset.copySelect, title: box.dataset.title, whole: true});
  });
  render();
 });
 bar.querySelector('[data-copy-clear]').addEventListener('click', () => { selection = []; status.textContent = ''; render(); });
 window.addEventListener('storage', event => { if (event.key === STORE) { selection = read(); render(); } });

 const fallbackCopy = text => {
  const area = document.createElement('textarea');
  area.value = text;
  area.setAttribute('readonly', '');
  area.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
  document.body.append(area);
  area.select();
  const ok = document.execCommand('copy');
  area.remove();
  return ok;
 };
 bar.querySelector('[data-copy-run]').addEventListener('click', async event => {
  const button = event.currentTarget;
  const data = new FormData();
  selection.forEach(item => {
   data.append('ids[]', item.id);
   (item.rates || []).forEach(key => data.append('rates[' + item.id + '][]', key));
  });
  button.disabled = true;
  status.textContent = 'กำลังเตรียมข้อความ…';
  const textPromise = post(button.dataset.url, data).then(result => {
   if (!result.ok) throw new Error(result.body.error || 'คัดลอกไม่สำเร็จ');
   return result.body.text;
  });
  try {
   let copied = false;
   // A promised ClipboardItem keeps the click's permission while the text is fetched (needed by Safari).
   if (window.ClipboardItem && navigator.clipboard?.write) {
    try {
     await navigator.clipboard.write([new ClipboardItem({'text/plain': textPromise.then(text => new Blob([text], {type: 'text/plain'}))})]);
     copied = true;
    } catch {}
   }
   const text = await textPromise;
   if (!copied && navigator.clipboard?.writeText) {
    try { await navigator.clipboard.writeText(text); copied = true; } catch {}
   }
   if (!copied) copied = fallbackCopy(text);
   status.textContent = copied ? 'คัดลอกแล้ว ' + selection.length + ' โปรแกรม วางในแชตได้เลย' : 'เบราว์เซอร์ไม่อนุญาตให้คัดลอก';
  } catch (error) {
   status.textContent = error.message || 'คัดลอกไม่สำเร็จ กรุณาลองใหม่';
  } finally {
   button.disabled = false;
  }
 });
 render();
})();
