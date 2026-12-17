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
 // An item is {id, title} for the program summary. Ticks on the tour list and program page add periods:
 // [departure ids] or, on private package prices, rates: ['departure id:position'].
 const sync = (group, attr, picked) => {
  const boxes = [...group.querySelectorAll('[' + attr + ']')];
  boxes.forEach(box => { box.checked = picked.includes(box.getAttribute(attr)); });
  const ticked = boxes.filter(box => box.checked).length;
  return {ticked, total: boxes.length};
 };
 const setAll = (all, {ticked, total}) => {
  all.checked = ticked > 0 && ticked === total;
  all.indeterminate = ticked > 0 && ticked < total;
 };
 const render = () => {
  localStorage.setItem(STORE, JSON.stringify(selection));
  const ids = new Set(selection.map(item => item.id));
  document.querySelectorAll('[data-copy-select]').forEach(box => { box.checked = ids.has(box.dataset.copySelect); });
  document.querySelectorAll('[data-period-tour]').forEach(group => {
   setAll(group.querySelector('[data-period-all]'), sync(group, 'data-period-id', selection.find(item => item.id === group.dataset.periodTour)?.periods || []));
  });
  document.querySelectorAll('[data-rate-tour]').forEach(group => {
   const picked = selection.find(item => item.id === group.dataset.rateTour)?.rates || [];
   group.querySelectorAll('[data-rate-panel]').forEach(panel => {
    const counts = sync(panel, 'data-rate-key', picked);
    setAll(panel.querySelector('[data-rate-all]'), counts);
    // On tour list cards only one service level shows at a time, so its tab carries the number picked.
    const tab = group.querySelector('button[data-rate-level="' + panel.dataset.ratePanel + '"]');
    if (!tab) return;
    if (counts.ticked) tab.dataset.picked = counts.ticked;
    else delete tab.dataset.picked;
   });
  });
  const count = key => selection.reduce((sum, item) => sum + (item[key]?.length || 0), 0);
  bar.querySelector('[data-copy-periods]').textContent = [[count('periods'), 'พีเรียด'], [count('rates'), 'ราคา']].filter(([n]) => n).map(([n, unit]) => ' · ' + n + ' ' + unit).join('');
  bar.querySelector('[data-copy-count]').textContent = selection.length;
  bar.hidden = !selection.length;
  document.body.classList.toggle('has-copy-bar', selection.length > 0);
 };
 document.addEventListener('change', event => {
  const box = event.target.closest('[data-copy-select]');
  if (!box) return;
  selection = selection.filter(item => item.id !== box.dataset.copySelect);
  if (box.checked) selection.push({id: box.dataset.copySelect, title: box.dataset.title});
  status.textContent = '';
  render();
 });
 // Periods and private package prices, on the tour list and the program page: ticking one adds its program to the
 // selection with just what is ticked; unticking the last tick of a program takes it out again. A program page has a
 // table per private travel window, so ticks of the program outside this group are kept.
 const pick = (group, id, title, key, attr) => {
  const index = selection.findIndex(item => item.id === id);
  const boxes = [...group.querySelectorAll('[' + attr + ']')];
  const here = boxes.map(box => box.getAttribute(attr));
  const values = [...(selection[index]?.[key] || []).filter(value => !here.includes(value)), ...boxes.filter(box => box.checked).map(box => box.getAttribute(attr))];
  const item = {...(index < 0 ? {id, title} : selection[index]), [key]: values};
  if (!values.length) delete item[key];
  if (!item.periods && !item.rates) selection = selection.filter(entry => entry.id !== id);
  else if (index < 0) selection.push(item);
  else selection[index] = item;
  status.textContent = '';
  render();
 };
 document.addEventListener('change', event => {
  const box = event.target.closest('[data-period-id], [data-period-all], [data-rate-key], [data-rate-all]');
  const periods = box?.closest('[data-period-tour]');
  const rates = box?.closest('[data-rate-tour]');
  if (periods) {
   if (box.matches('[data-period-all]')) periods.querySelectorAll('[data-period-id]').forEach(line => { line.checked = box.checked; });
   pick(periods, periods.dataset.periodTour, periods.dataset.title, 'periods', 'data-period-id');
  } else if (rates) {
   if (box.matches('[data-rate-all]')) box.closest('[data-rate-panel]').querySelectorAll('[data-rate-key]').forEach(line => { line.checked = box.checked; });
   pick(rates, rates.dataset.rateTour, rates.dataset.title, 'rates', 'data-rate-key');
  }
 });
 document.querySelector('[data-copy-all]')?.addEventListener('click', () => {
  document.querySelectorAll('[data-copy-select]').forEach(box => {
   if (!selection.some(item => item.id === box.dataset.copySelect)) selection.push({id: box.dataset.copySelect, title: box.dataset.title});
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
   (item.periods || []).forEach(period => data.append('periods[' + item.id + '][]', period));
   (item.rates || []).forEach(rate => data.append('rates[' + item.id + '][]', rate));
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
