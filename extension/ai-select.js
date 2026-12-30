// أدوات النص المحدد: بطاقة فوق الصفحة تُحقن عند اختيار أداة من قائمة الزر الأيمن فقط
(function () {
  if (window.__ungizText) return;
  const AR = (chrome.i18n.getUILanguage() || '').startsWith('ar'), T = (a, e) => AR ? a : e, MAX = 5000;
  const TOOLS = [['sum', T('تلخيص', 'Summarise')], ['explain', T('شرح', 'Explain')], ['rephrase', T('إعادة صياغة', 'Rephrase')], ['improve', T('تصحيح وتحسين', 'Fix and improve')], ['tone_pro', T('نبرة مهنية', 'Professional tone')], ['tone_friendly', T('نبرة ودودة', 'Friendly tone')], ['tone_confident', T('نبرة واثقة', 'Confident tone')], ['tone_persuasive', T('نبرة مقنعة', 'Persuasive tone')], ['tone_simple', T('نبرة بسيطة', 'Casual tone')], ['shorter', T('أقصر', 'Shorter')], ['longer', T('أطول', 'Longer')], ['tagline', T('شعارات', 'Taglines')], ['post_short', T('منشور قصير', 'Short post')], ['post_long', T('منشور طويل', 'Long post')]];
  const CSS = ':host{all:initial;position:fixed!important;inset:auto;margin:0;padding:0;border:0;background:none;overflow:visible;z-index:2147483647}*{box-sizing:border-box}' +
    '.c{--b:#fff;--k:#0b1512;--m:#5b6b65;--l:#dfe6e3;--s:#f5f8f7;--g:#067a48;--g0:#e8f9f0;--r:#b42318;width:min(420px,calc(100vw - 24px));max-height:min(620px,calc(100vh - 24px));display:flex;flex-direction:column;background:var(--b);color:var(--k);border:1px solid var(--l);border-radius:18px;font:14px/1.6 system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;filter:drop-shadow(0 14px 34px rgba(0,20,12,.22));animation:i .18s ease-out}' +
    '@keyframes i{from{opacity:0;transform:translateY(8px) scale(.98)}}@keyframes p{50%{opacity:.45}}' +
    'header{display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--l);cursor:grab;touch-action:none;user-select:none}.m{width:26px;height:26px;border-radius:8px;background:linear-gradient(#12c777,#067a48);position:relative}.m:after{content:"";position:absolute;inset:7px 6px 8px;background:#fff;clip-path:polygon(50% 0,100% 100%,0 100%)}header b{flex:1;font-size:14px;font-weight:700}' +
    '.x{width:32px;height:32px;border:0;border-radius:9px;background:none;color:var(--m);font:20px/1 system-ui;cursor:pointer}.x:hover{background:var(--s)}' +
    '.b{padding:14px;overflow:auto;display:flex;flex-direction:column;gap:12px}.q{color:var(--m);font-size:13px;border-inline-start:3px solid #12b76a;padding-inline-start:10px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;overflow-wrap:anywhere}' +
    '.o{display:grid;grid-template-columns:1.3fr 1fr;gap:8px}label{font-size:12px;color:var(--m);display:block}select,textarea{width:100%;font:inherit;font-size:14px;color:var(--k);background:var(--b);border:1px solid var(--l);border-radius:11px;padding:9px 10px;margin-top:4px}textarea{resize:vertical;min-height:150px;line-height:1.75}' +
    '.f{display:flex;flex-wrap:wrap;gap:8px}.f button{flex:1;min-width:110px;min-height:40px;padding:8px 12px;border-radius:12px;border:1px solid var(--l);background:var(--b);color:var(--k);font:600 13.5px/1.3 system-ui,"Segoe UI",Tahoma,sans-serif;cursor:pointer}.f button:hover{background:var(--s)}.f .p{background:var(--g);border-color:var(--g);color:#fff}.f .p:hover{background:#05643b}button:disabled{opacity:.5;cursor:default}' +
    ':focus-visible{outline:2px solid var(--g);outline-offset:2px}p{margin:0}.n{font-size:12.5px;color:var(--m)}.e{background:#fef3f2;color:#b42318;border-radius:11px;padding:10px 12px}.k i{display:block;height:13px;border-radius:7px;background:var(--l);margin:10px 0;animation:p 1.2s infinite}[hidden]{display:none!important}' +
    '@media(prefers-color-scheme:dark){.c{--b:#111a17;--k:#eef4f1;--m:#a3b3ac;--l:#2a3833;--s:#1a2622;--g0:#123324}.e{background:#3a1714;color:#ffb4ab}:focus-visible{outline-color:#3ddc97}}@media(prefers-reduced-motion:reduce){*{animation:none!important}}';
  const el = (t, a, ...c) => { const e = document.createElement(t); Object.entries(a || {}).forEach(([k, v]) => k === 'on' ? e.addEventListener('click', v) : k in e && k !== 'list' ? (e[k] = v) : e.setAttribute(k, v)); e.append(...c.filter(x => x != null)); return e; };
  const get = k => new Promise(r => chrome.storage.local.get(k, v => r((v || {})[k])));
  const ask = a => new Promise(r => { const no = { error: T('أعد تحميل الصفحة (حُدّثت الإضافة).', 'Reload the page (extension updated).') }; try { chrome.runtime.sendMessage({ tool: 'ext_text', args: a }, x => { void chrome.runtime.lastError; r(x || no); }); } catch (e) { r(no); } });
  const say = m => { try { chrome.runtime.sendMessage(m); } catch (e) { return; } };
  // النص المحدد ومكانه. الاستبدال متاح في الحقول القابلة للكتابة فقط، ولا نقرأ حقول كلمات المرور
  function grab(fallback) {
    let a = document.activeElement; while (a && a.shadowRoot && a.shadowRoot.activeElement) a = a.shadowRoot.activeElement;
    if (a && a.tagName === 'INPUT' && a.type === 'password') return { text: '' };
    if (a && /^(TEXTAREA|INPUT)$/.test(a.tagName)) { let s = null, e = null; try { s = a.selectionStart; e = a.selectionEnd; } catch (x) { s = null; } if (s != null && e > s) return { text: a.value.slice(s, e), el: a, s, e, edit: !a.readOnly && !a.disabled }; }
    const g = getSelection(), r = g && g.rangeCount ? g.getRangeAt(0).cloneRange() : null, t = g ? String(g) : ''; if (!t.trim()) return { text: fallback || '' };
    const n = r.commonAncestorContainer, h = (n.nodeType === 1 ? n : n.parentElement).closest('[contenteditable]:not([contenteditable="false"])');
    return { text: t, range: r, host: h, edit: !!(h && h.isContentEditable) };
  }
  let live = null;
  window.__ungizText = async (kind, fallback) => {
    if (live) live.close(false); const src = grab(fallback), back = document.activeElement; let n = 0, undo = null;
    const box = src.range ? src.range.getBoundingClientRect() : src.el ? src.el.getBoundingClientRect() : { left: innerWidth / 2 - 210, bottom: 60, top: 60 };
    const host = document.createElement('div'); host.id = 'ungiz-text'; const root = host.attachShadow({ mode: 'closed' }), sheet = new CSSStyleSheet(); sheet.replaceSync(CSS); root.adoptedStyleSheets = [sheet];
    const at = src.el || src.host || (src.range && src.range.commonAncestorContainer.parentElement), dlg = at && at.closest && at.closest('dialog[open]'); (dlg || document.documentElement).append(host);
    const shut = f => { n++; host.remove(); removeEventListener('keydown', esc, true); live = null; if (f && back && back.isConnected && back.focus) back.focus({ preventScroll: true }); }; const esc = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); shut(true); } }; addEventListener('keydown', esc, true); live = { close: shut };
    ['keydown', 'keypress', 'keyup', 'input', 'paste', 'copy', 'cut', 'mousedown', 'pointerdown', 'click', 'focusin', 'beforeinput'].forEach(x => host.addEventListener(x, e => e.stopPropagation())); // اختصارات الموقع لا تلتقط الكتابة هنا
    const pick = el('select', {}, ...TOOLS.map(([v, l]) => el('option', { value: v }, l))); pick.value = kind; const lang = el('select', {}, ...[['', T('لغة النص', 'Same as text')], ['ar', T('العربية', 'Arabic')], ['en', 'English']].map(([v, l]) => el('option', { value: v }, l))); lang.value = kind === 'sum' || kind === 'explain' ? (AR ? 'ar' : 'en') : '';
    const body = el('div', { className: 'b' }), title = el('b', { id: 't' }), head = el('header', {}, el('span', { className: 'm', 'aria-hidden': 'true' }), title, el('button', { type: 'button', className: 'x', 'aria-label': T('إغلاق', 'Close'), on: () => shut(true) }, '×'));
    const card = el('section', { className: 'c', role: 'dialog', 'aria-labelledby': 't', tabIndex: -1, dir: AR ? 'rtl' : 'ltr', lang: AR ? 'ar' : 'en' }, head, body), name = () => { title.textContent = TOOLS.find(x => x[0] === pick.value)[1]; }; name(); root.append(card);
    host.setAttribute('popover', 'manual'); if (host.showPopover) try { host.showPopover(); } catch (e) { host.removeAttribute('popover'); }
    let X = Math.min(Math.max(12, box.left), innerWidth - Math.min(420, innerWidth - 24) - 12), Y = box.bottom + 10; const put = () => { const h = card.offsetHeight; host.style.left = Math.max(12, Math.min(X, innerWidth - card.offsetWidth - 12)) + 'px'; host.style.top = Math.max(12, Math.min(Y, innerHeight - h - 12)) + 'px'; };
    head.addEventListener('pointerdown', e => { if (e.target.closest('button')) return; const b = card.getBoundingClientRect(), dx = e.clientX - b.left, dy = e.clientY - b.top; head.setPointerCapture(e.pointerId); const mv = v => { X = v.clientX - dx; Y = v.clientY - dy; put(); }; head.addEventListener('pointermove', mv); head.addEventListener('lostpointercapture', () => head.removeEventListener('pointermove', mv), { once: true }); });
    const draw = (...c) => { body.replaceChildren(...c); put(); }, btn = (l, f, p) => el('button', { type: 'button', className: p ? 'p' : '', on: f }, l), quote = () => el('div', { className: 'q', dir: 'auto' }, src.text.trim().slice(0, 300));
    const status = el('p', { className: 'n', role: 'status' }), note = m => { status.textContent = m; put(); }, copy = t => navigator.clipboard.writeText(t).then(() => note(T('نُسخ النص.', 'Copied.')), () => { const a = root.querySelector('textarea'); if (a) { a.select(); note(document.execCommand('copy') ? T('نُسخ النص.', 'Copied.') : T('تعذر النسخ. انسخ النص المحدد يدويًا.', 'Could not copy. Copy the selected text manually.')); } });
    const opts = () => el('div', { className: 'o' }, el('label', {}, T('الأداة', 'Tool'), pick), el('label', {}, T('اللغة', 'Language'), lang));
    const type = t => document.execCommand('insertText', false, t);
    function replace(t) {
      if (src.el) {
        const e = src.el; if (!e.isConnected || e.value.slice(src.s, src.e) !== src.text) return note(T('تغيّر النص في الصفحة بعد تحديده. انسخ النتيجة والصقها.', 'The text on the page changed. Copy the result and paste it.'));
        const was = src.text, v0 = e.value; e.focus(); e.setSelectionRange(src.s, src.e); if (!type(t) || e.value === v0) return note(T('لا يقبل هذا الحقل الاستبدال. استخدم النسخ.', 'This field does not accept replacing. Use copy.'));
        const got = e.value.slice(src.s, e.value.length - (v0.length - src.e)); undo = () => { if (e.value.slice(src.s, src.s + got.length) !== got) return false; e.focus(); e.setSelectionRange(src.s, src.s + got.length); type(was); src.e = src.s + was.length; return true; }; src.e = src.s + got.length; src.text = got;
      } else {
        const h = src.host, s = getSelection(); if (!h.isConnected || String(src.range).replace(/\s+/g, '') !== src.text.replace(/\s+/g, '')) return note(T('تغيّر النص في الصفحة بعد تحديده. انسخ النتيجة والصقها.', 'The text on the page changed. Copy the result and paste it.'));
        const v0 = h.innerText; h.focus(); s.removeAllRanges(); s.addRange(src.range); type(t); if (h.innerText === v0) return note(T('لا يقبل هذا الحقل الاستبدال. استخدم النسخ.', 'This field does not accept replacing. Use copy.')); const v1 = h.innerText; undo = () => { if (h.innerText !== v1) return false; h.focus(); return document.execCommand('undo') && h.innerText !== v1; };
      }
      const keep = root.querySelector('textarea').value; done(keep, true); note(T('استُبدل النص. راجعه قبل الإرسال.', 'Text replaced. Review it before sending.'));
    }
    function done(t, swapped) {
      const a = el('textarea', { value: t, dir: 'auto', maxLength: 12000 }); a.setAttribute('aria-label', T('النتيجة', 'Result')); a.rows = Math.min(12, Math.max(5, Math.ceil(t.length / 45) + (t.match(/\n/g) || []).length));
      const f = el('div', { className: 'f' }, swapped ? btn(T('تراجع', 'Undo'), () => { const ok = undo && undo(); if (!ok) return note(T('تعذر التراجع. استخدم Ctrl+Z في الحقل.', 'Could not undo. Use Ctrl+Z in the field.')); shut(false); }, 1) : src.edit ? btn(T('استبدال', 'Replace'), () => replace(a.value), 1) : null, btn(T('نسخ', 'Copy'), () => copy(a.value), !src.edit && !swapped), swapped ? null : btn(T('إعادة المحاولة', 'Try again'), run));
      status.textContent = ''; draw(quote(), swapped ? '' : opts(), a, f, status); if (!swapped) f.firstElementChild.focus({ preventScroll: true });
    }
    async function run() {
      name(); const me = ++n; draw(quote(), el('div', { className: 'k', role: 'status', 'aria-label': T('جارٍ الكتابة', 'Writing') }, el('i'), el('i'), el('i')), el('p', { className: 'n' }, T('جارٍ الكتابة…', 'Writing…'))); card.focus({ preventScroll: true });
      const r = await ask({ kind: pick.value, text: src.text.trim(), out: lang.value, lang: AR ? 'ar' : 'en' }); if (me !== n) return; if (!r.error) return done(r.data.text);
      const key = r.error === 'NO_TOKEN' || r.error === 'BAD_TOKEN'; draw(quote(), el('p', { className: 'e', role: 'alert' }, r.error === 'NO_TOKEN' ? T('الإضافة غير مربوطة بحسابك بعد.', 'The extension is not connected to your account yet.') : r.error === 'BAD_TOKEN' ? T('مفتاح الربط أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'Your key was revoked or is invalid. Create a new one.') : String(r.error)), key ? '' : opts(), el('div', { className: 'f' }, key ? btn(T('أدخل المفتاح', 'Enter key'), () => say({ setup: 1 }), 1) : btn(T('إعادة المحاولة', 'Try again'), run, 1)));
    }
    if (src.text.trim().length < 2) return draw(el('p', { className: 'e' }, T('لم يظهر نص محدد. حدّد النص ثم أعد المحاولة.', 'No selected text was found. Select text and try again.')));
    if (src.text.trim().length > MAX) return draw(el('p', { className: 'e' }, T('النص المحدد طويل. حدّد حتى 5000 حرف.', 'The selected text is too long. Select up to 5000 characters.')));
    if (await get('apTextOk')) return run();
    const ok = btn(T('موافق، تابع', 'Agree and continue'), () => { chrome.storage.local.set({ apTextOk: 1 }); run(); }, 1);
    draw(quote(), el('p', {}, T('يُرسل النص الذي حددته فقط إلى ungiz.com، ثم إلى مزود الذكاء الاصطناعي المربوط بشركتك. لا نحفظه، ولا يُرسل شيء قبل اختيارك أداة من القائمة.', 'Only the text you selected is sent to ungiz.com, then to the AI provider connected to your company. We do not store it, and nothing is sent until you pick a tool from the menu.')), el('div', { className: 'f' }, ok, btn(T('إلغاء', 'Cancel'), () => shut(true)))); ok.focus({ preventScroll: true });
  };
})();
