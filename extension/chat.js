// رد ذكي داخل Gmail وواتساب ويب: لا يقرأ شيئًا إلا بعد أن تفتح اللوحة وتوافق، ولا يرسل بدلًا منك أبدًا
(function () {
  if (window.__aipushChat || window.top !== window) return; window.__aipushChat = 1;
  const WA = location.hostname === 'web.whatsapp.com', AR = (document.documentElement.lang || navigator.language || '').toLowerCase().startsWith('ar') || (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, L = AR ? 'ar' : 'en';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const K = window.__ungizKit, errText = e => e === 'NO_TOKEN' ? T('الإضافة غير مربوطة بحسابك بعد.', 'The extension is not connected to your account yet.') : e === 'BAD_TOKEN' ? T('مفتاح الربط أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'Your key was revoked or is invalid. Create a new one.') : e;
  const RELOAD = T('أعد تحميل الصفحة (حُدّثت الإضافة).', 'Reload the page (extension updated).');
  const ask = (tool, args) => new Promise(r => { try { chrome.runtime.sendMessage({ tool, args }, x => { void chrome.runtime.lastError; r(x || { error: RELOAD }); }); } catch (e) { r({ error: RELOAD }); } });
  const say = m => { try { chrome.runtime.sendMessage(m); } catch (e) { toast(RELOAD, 1); } };
  const S = p => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>', X = S('<path d="M18 6 6 18M6 6l12 12"/>'), SP = S('<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>');
  // Gmail يمنع innerHTML بلا سياسة موثوقة، فنبني العناصر عبر DOMParser
  const set = (el, h) => { el.replaceChildren(...new DOMParser().parseFromString('<body>' + h + '</body>', 'text/html').body.childNodes); };
  const toast = (m, bad) => { const t = document.createElement('div'); t.className = 'ap-toast in' + (bad ? ' bad' : ''); t.setAttribute('role', 'status'); t.textContent = m; document.body.appendChild(t); setTimeout(() => t.remove(), 2800); };
  const seen = e => !!(e && e.offsetParent !== null);

  // ---- قراءة المحادثة المفتوحة ----
  function readWa() {
    const m = document.querySelector('#main'); if (!m) return null; const h = m.querySelector('header'), n = h ? (h.querySelector('span[dir="auto"]') || h).innerText.split('\n')[0].trim() : ''; let phone = '', group = false; const th = [];
    m.querySelectorAll('[data-id]').forEach(r => { const id = r.getAttribute('data-id') || ''; if (/@g\.us/.test(id)) group = true; const p = /(\d{8,15})@c\.us/.exec(id); if (p) phone = p[1];
      const b = r.querySelector('.copyable-text[data-pre-plain-text], [data-pre-plain-text]'); if (!b) return; const t = (b.querySelector('.selectable-text') || b).innerText.trim(); if (t) th.push({ me: /^true_/.test(id) || !!r.querySelector('.message-out') || r.classList.contains('message-out'), text: t }); });
    if (!phone && /^\+?[\d\s()-]{9,}$/.test(n)) phone = n.replace(/\D/g, ''); return { key: 'wa:' + (group ? 'g:' : '') + n + phone, name: phone && /^\+?[\d\s()-]+$/.test(n) ? '' : n, phone: group ? '' : phone, group, thread: th.slice(-14), channel: 'whatsapp' };
  }
  function readMail() {
    const ms = [...document.querySelectorAll('div.adn')].filter(seen); if (!ms.length) return null; const mine = ((/([^\s@]+@[^\s@]+\.[^\s@]+)/.exec(document.title.split(' - ').slice(-2).join(' ')) || [])[1] || '').toLowerCase(); let email = '', name = ''; const th = [];
    ms.forEach(m => { const f = m.querySelector('.gD[email]'), b = m.querySelector('.a3s'); if (!f || !b) return; const e = f.getAttribute('email').toLowerCase(), my = !!mine && e === mine; if (!my) { email = e; name = f.getAttribute('name') || f.innerText; } else if (!email) { const to = [...m.querySelectorAll('.g2[email]')].find(x => x.getAttribute('email').toLowerCase() !== mine); if (to) { email = to.getAttribute('email').toLowerCase(); name = to.getAttribute('name') || ''; } }
      const c = b.cloneNode(true); c.querySelectorAll('.gmail_quote, .gmail_signature, blockquote').forEach(x => x.remove()); const t = (c.innerText || c.textContent).trim(); if (t) th.push({ me: my, text: t.slice(0, 1200) }); });
    const s = document.querySelector('h2.hP'); return th.length ? { key: 'gm:' + email + (s ? s.innerText : '') + location.hash, email, name, mine, thread: th.slice(-8), channel: 'email' } : null;
  }
  const read = () => { try { return WA ? readWa() : readMail(); } catch (e) { return null; } };
  const box = () => WA ? document.querySelector('#main footer div[contenteditable="true"]') : [...document.querySelectorAll('div[role="textbox"][contenteditable="true"]')].filter(seen).pop();
  function insert(t) {
    const b = box(); if (!b) { copy(t); return toast(T('نُسخ الرد. اضغط «رد» ثم الصقه.', 'Reply copied. Press Reply, then paste it.')); } if (!cur || (read() || {}).key !== cur.key) return toast(T('تغيّرت المحادثة. اطلب ردًا جديدًا.', 'The conversation changed. Ask for a new reply.'), 1);
    b.focus(); const s = getSelection(), r = document.createRange(); r.selectNodeContents(b); r.collapse(!WA); s.removeAllRanges(); s.addRange(r);
    if (WA) { const d = new DataTransfer(); d.setData('text/plain', t); b.dispatchEvent(new ClipboardEvent('paste', { clipboardData: d, bubbles: true, cancelable: true })); setTimeout(() => { if (!b.innerText.includes(t.slice(0, 12))) document.execCommand('insertText', false, t); }, 250); } else document.execCommand('insertText', false, t);
    toast(T('أُضيف الرد. راجعه ثم أرسله بنفسك.', 'Reply added. Review it, then send it yourself.'));
  }
  const copy = t => navigator.clipboard.writeText(t).catch(() => toast(T('تعذر النسخ.', 'Could not copy.'), 1));

  const TK = window.__ungizTalk({ ask, toast, set, T, L, esc, err: errText, read, insert, open: p => say({ open: p }) });
  // ---- اللوحة ----
  let panel, tab, cur = null, reps = [], seq = 0;
  function ui() {
    if (panel && panel.isConnected) return; tab = document.createElement('button'); tab.id = 'ap-tab'; tab.title = T('رد ذكي من ungiz.com', 'ungiz.com smart reply'); tab.setAttribute('aria-label', tab.title); set(tab, '<b>' + K.MARK + '</b>'); document.body.append(tab); K.drag(tab, () => open(true));
    panel = document.createElement('aside'); panel.id = 'ap-panel'; panel.setAttribute('dir', AR ? 'rtl' : 'ltr'); panel.setAttribute('aria-label', 'ungiz.com'); set(panel, '<header class="ap-h"><span class="ap-logo">' + K.MARK + '</span><div class="ap-ht"><b>ungiz.com</b><small>' + T('مساعد المحادثة', 'Chat assistant') + '</small></div>' + '<button class="ap-ib" data-k="close" aria-label="' + T('إغلاق', 'Close') + '">' + X + '</button></header>' + (WA ? '<div style="padding:16px 16px 0"><button class="ap-btn pri full" data-k="bulk">' + T('إرسال رسائل جماعية', 'Send to many people') + '</button></div>' : '') + '<div class="ap-c" id="ap-c"></div>'); panel.addEventListener('click', click); panel.addEventListener('input', e => TK.input(e, panel)); panel.addEventListener('change', TK.change); document.body.append(panel); K.dock(panel);
    ['keydown', 'keypress', 'keyup'].forEach(n => panel.addEventListener(n, e => { if (n === 'keydown' && e.key === 'Escape') open(false); e.stopPropagation(); })); // اختصارات Gmail لا تعمل أثناء الكتابة هنا
  }
  const isOpen = () => panel && panel.classList.contains('open');
  function open(on) { ui(); panel.classList.toggle('open', on); tab.classList.toggle('hide', on); seq++; if (on) start(); }
  const C = h => set(document.getElementById('ap-c'), h), sk = '<div class="ap-sk" style="height:88px"></div><div class="ap-sk"></div>';
  const errBox = e => { const k = e === 'NO_TOKEN' || e === 'BAD_TOKEN'; return '<p class="ap-err">' + esc(e === 'NO_TOKEN' ? T('الإضافة غير مربوطة بحسابك بعد.', 'The extension is not connected to your account yet.') : e === 'BAD_TOKEN' ? T('مفتاح الربط أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'Your key was revoked or is invalid. Create a new one.') : e) + '</p>' + (k ? '<div class="ap-actions"><button class="ap-btn" data-k="key">' + T('أنشئ مفتاحًا', 'Create a key') + '</button><button class="ap-btn pri" data-k="setup">' + T('أدخل المفتاح', 'Enter key') + '</button></div>' : ''); };
  function start() {
    chrome.storage.local.get('apChatOk', v => { if (!isOpen()) return; if (!v || !v.apChatOk) return C('<div class="ap-card"><h4 class="ap-sec">' + T('قبل أن تبدأ', 'Before you start') + '</h4><p>' + T('عند طلب رد، تُرسل آخر رسائل المحادثة المفتوحة فقط إلى ungiz.com، وإلى مزود الذكاء الاصطناعي المربوط بشركتك لكتابة الرد. لا تُحفظ الرسائل في المنصة إلا إذا ضغطت «احفظ المحادثة».', 'When you ask for a reply, only the latest messages of the open conversation go to ungiz.com and to the AI provider connected to your company. Messages are stored only if you press “Save the chat”.') + '</p><p>' + T('هذه اللوحة لا ترسل أي رسالة بدلًا منك.', 'This panel never sends a message for you.') + '</p><button class="ap-btn pri full" data-k="ok">' + T('موافق', 'I agree') + '</button></div>'); show(); });
  }
  async function show() {
    const n = ++seq; cur = read(); reps = []; if (!cur) return C('<div class="ap-empty">' + SP + '<b>' + T('افتح محادثة', 'Open a conversation') + '</b><p>' + T('سيظهر هنا تاريخ العميل واقتراحات الرد.', 'The customer history and reply ideas will appear here.') + '</p></div>');
    C(sk); const c = cur, r = await TK.find(c); if (n !== seq) return; const dom = c.mine && K.domOf(c.mine) === K.domOf(c.email) ? '' : K.domOf(c.email), sx = !c.group && dom ? await ask('ext_status', { domain: dom }) : {}; if (n !== seq) return; const co = (sx.data || {}).company, ven = co && co.vendor; if (r.error) return C(errBox(r.error)); const l = r.data.lead;
    C('<div class="ap-card ap-hero"><span class="ap-av">' + esc((c.name || c.email || '#').charAt(0)) + '</span><div class="ap-hi"><b dir="auto">' + esc(c.name || c.phone || c.email) + '</b><small>' + esc(l ? [l.title, l.company].filter(Boolean).join(' · ') : c.email || c.phone || '') + '</small>' + (l ? '<a class="ap-badge ok" data-k="go" data-v="' + esc(l.url) + '">' + esc(T('في عملائك · ', 'In your leads · ') + l.stage) + '</a>' : '<span class="ap-badge new">' + (c.group ? T('محادثة جماعية', 'Group chat') : T('غير مسجل في عملائك', 'Not in your leads')) + '</span>') + '</div></div>' +
      TK.card() + TK.tools(c) + (l && l.acts.length ? '<details class="ap-card ap-msg"><summary>' + T('آخر ما جرى معه', 'Latest history') + '</summary><ul class="ap-ul">' + l.acts.map(a => '<li><b>' + esc(a.kind + ' · ' + a.at) + '</b> ' + esc(a.body) + '</li>').join('') + '</ul></details>' : '') +
      (l ? K.follow(l.id) : c.group || !(c.email || c.phone) ? '' : '<div class="ap-quick"><button class="ap-btn" data-k="lead">+ ' + T('أضفه إلى عملائي', 'Add to my leads') + '</button>' + (ven ? '<button class="ap-btn" data-k="team" data-v="' + (+ven.id) + '">+ ' + T('أضفه إلى فريق المورد', 'Add to vendor team') + '</button>' : '') + '</div>') + K.company(dom, co) +
      '<div class="ap-card ap-form"><label>' + T('ماذا تريد أن تقول؟ (اختياري)', 'What do you want to say? (optional)') + '<textarea id="ap-goal" rows="2" dir="auto" maxlength="300"></textarea></label><button class="ap-btn pri full" data-k="write">' + SP + T('اقترح 3 ردود', 'Suggest 3 replies') + '</button></div><div id="ap-reps" aria-live="polite"></div>');
  }
  async function write(b) {
    const o = document.getElementById('ap-reps'), n = seq; cur = Object.assign(read() || {}, { key: cur.key }); if (!cur.thread || !cur.thread.length) return set(o, '<p class="ap-note">' + T('لم تظهر رسائل نصية في المحادثة المفتوحة.', 'No text messages are visible in the open conversation.') + '</p>'); b.disabled = true; set(o, sk + '<p class="ap-hint">' + T('جارٍ كتابة الردود…', 'Writing replies…') + '</p>');
    const r = await ask('ext_insight', { kind: 'reply', channel: cur.channel, email: cur.email, phone: cur.phone, name: cur.group ? '' : cur.name, thread: cur.thread, goal: document.getElementById('ap-goal').value, lang: L }); b.disabled = false; if (n !== seq) return; if (r.error) return set(o, errBox(r.error));
    reps = r.data.replies; set(o, reps.map((x, i) => '<div class="ap-card ap-rep"><h4 class="ap-sec">' + esc(x.tone) + '</h4><p dir="auto">' + esc(x.text) + '</p><div class="ap-quick"><button class="ap-btn" data-k="copy" data-i="' + i + '">' + T('نسخ', 'Copy') + '</button><button class="ap-btn pri" data-k="ins" data-i="' + i + '">' + T('أضفه إلى الرد', 'Add to reply') + '</button></div></div>').join(''));
  }
  async function addTo(b) { const c = cur, v = +b.dataset.v, a = { name: c.name || '', email: c.email || '', phone: c.phone || '' }; b.disabled = true; const r = v ? await ask('save_vendor_contact', Object.assign({ vendor_id: v }, a)) : await ask('crm_add_lead', a); b.disabled = false; if (r.error) return toast(errText(r.error), 1); toast(v ? T('أُضيف إلى فريق المورد', 'Added to the vendor team') : T('أُضيف إلى عملائك', 'Added to your leads')); if (v) { b.disabled = true; b.textContent = '✓ ' + T('في فريق المورد', 'In the vendor team'); } else if (cur === c) show(); }
  function click(e) {
    if (TK.click(e, panel, show)) return;
    if (K.click(e, { ask, open: p => say({ open: p }), toast, err: errText, done: () => { const x = seq; setTimeout(() => { if (x === seq && isOpen()) show(); }, 900); } })) return;
    const b = e.target.closest('[data-k]'); if (!b) return; const k = b.dataset.k;
    if (k === 'close') open(false); else if (k === 'bulk') { open(false); say({ wa: 'page' }); } else if (k === 'lead' || k === 'team') addTo(b); else if (k === 'ok') chrome.storage.local.set({ apChatOk: 1 }, show); else if (k === 'write') write(b); else if (k === 'go') say({ open: b.dataset.v }); else if (k === 'key') say({ open: '/index.php?p=connect_ai' }); else if (k === 'setup') say({ setup: 1 });
    else if (k === 'copy') copy(reps[+b.dataset.i].text).then(() => toast(T('تم النسخ', 'Copied'))); else if (k === 'ins') insert(reps[+b.dataset.i].text);
  }
  setInterval(() => { ui(); if (!isOpen() || !document.getElementById('ap-c').querySelector('.ap-hero, .ap-empty')) return; const k = (read() || {}).key; if (k !== (cur || {}).key) show(); }, 1200); ui();
})();
