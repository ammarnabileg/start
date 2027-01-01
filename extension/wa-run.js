/* منفّذ الإرسال داخل واتساب ويب. يعمل فقط بعد أن يبدأ المستخدم حملة من صفحة «إرسال واتساب»، وفي التبويب المحدد لها.
   كل رقم يمر بحالات تُحفظ قبل الفعل: wait ثم open ثم sending ثم النتيجة. من توقف عند sending لا يُعاد أبدًا، فلا تصل رسالة مرتين. */
(function () {
  if (window.__ungizWaRun || window.top !== window) return; window.__ungizWaRun = 1;
  const AR = (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, zz = ms => new Promise(r => setTimeout(r, ms));
  const get = k => new Promise((r, j) => { try { chrome.storage.local.get(k, v => chrome.runtime.lastError ? j(Error('ctx')) : r(v)); } catch (e) { j(e); } }), put = o => new Promise((r, j) => { try { chrome.storage.local.set(o, () => chrome.runtime.lastError ? j(Error(chrome.runtime.lastError.message)) : r()); } catch (e) { j(e); } });
  const msg = m => new Promise(r => { try { chrome.runtime.sendMessage(m, x => { void chrome.runtime.lastError; r(x || { error: 'x' }); }); } catch (e) { r({ error: 'x' }); } });
  const seen = e => !!(e && e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden'), $$ = (s, r) => [...(r || document).querySelectorAll(s)], day = () => new Date().toLocaleDateString('en-CA');
  let me = 0, busy = false, fresh = true, ask = false, skip = false;

  /* ---- قراءة واتساب ويب ---- عناوين عناصره نصوص فقط، ويمكن تصحيحها من الموقع (assets/ext/wa-rules.js) إن غيّر واتساب صفحته، بلا تنزيل الإضافة من جديد */
  const RU = {
    side: '#side', box: '#main footer div[contenteditable="true"]', head: '#main header', pops: '[role="dialog"],[data-animate-modal-popup="true"],[role="alertdialog"]', qr: '[data-ref] canvas, canvas[aria-label], [data-testid="qrcode"]',
    send: '[data-icon="send"],[data-icon="wds-ic-send-filled"],[data-testid="send"],[data-testid="compose-btn-send"]', out: '#main [data-id]', err: '[data-icon="msg-error"],[data-icon="error"],[data-icon="recalled"]', clock: '[data-icon="msg-time"]',
    pane: '#pane-side', row: '[role="listitem"],[role="row"]'
  }, RX = {
    warn: /\bspam\b|temporarily|restricted|\bbanned\b|suspend|تقييد|محظور|حظر حساب|مؤقت/i, bad: /invalid|isn.t on whatsapp|not on whatsapp|غير صالح|غير صحيح|ليس (لديه|على|مسجل)|غير مسجل/i, other: /another window|use here|نافذة أخرى|استخدام هنا/i, sendName: /^(send|إرسال|ارسال)( |$)/i
  }, RU0 = Object.assign({}, RU), RX0 = Object.assign({}, RX);
  /** يعود كل مفتاح إلى الأصل ثم يُطبق التصحيح الصالح وحده */
  function rules(o) {
    Object.assign(RU, RU0); Object.assign(RX, RX0); if (!o || typeof o !== 'object') return; const good = v => typeof v === 'string' && v && v.length < 600;
    for (const k in RU) if (good(o[k])) try { document.createDocumentFragment().querySelector(o[k]); RU[k] = o[k]; } catch (e) { /* عنوان غير صالح */ }
    for (const k in RX) if (good(o[k])) try { const x = new RegExp(o[k], 'i'); if (!x.test('')) RX[k] = x; } catch (e) { /* تعبير غير صالح */ }
  }
  const box = () => $$(RU.box).find(seen), head = () => { const h = document.querySelector(RU.head); return h ? h.innerText.split('\n')[0] : ''; };
  const pops = () => $$(RU.pops).filter(seen).map(e => e.innerText).join('\n');
  const login = () => !document.querySelector(RU.side) && !!document.querySelector(RU.qr);
  const sendBtn = media => { const a = $$(RU.send).concat($$('button[aria-label],[role="button"][aria-label]').filter(b => RX.sendName.test(b.getAttribute('aria-label')))).filter(seen).filter(b => !b.closest(RU.side) && (media ? !b.closest('footer') : !!b.closest('#main footer'))); const x = a[0]; return x ? x.closest('button,[role="button"]') || x : null; };
  const outs = () => $$(RU.out).filter(r => /^true_/.test(r.getAttribute('data-id')) || r.querySelector('.message-out') || r.classList.contains('message-out'));
  const bare = s => String(s || '').replace(/[\p{Extended_Pictographic}\u{1F1E6}-\u{1F1FF}\u{1F3FB}-\u{1F3FF}\uFE0F\u200B-\u200F\u20E3\u2060\uFEFF\s]/gu, ''); // الرموز التعبيرية تظهر صورًا في واتساب
  const until = async (fn, ms, step) => { const t = Date.now(); for (;;) { const v = fn(); if (v) return v; if (Date.now() - t > ms) return null; await zz(step || 200); } };
  const E = (s, e) => { const x = Error(e || s); x.s = s; return x; }, P = why => { const x = Error(why); x.pause = why; return x; };

  async function type(b, t) {
    b.focus(); const d = new DataTransfer(); d.setData('text/plain', t); b.dispatchEvent(new ClipboardEvent('paste', { clipboardData: d, bubbles: true, cancelable: true }));
    if (!await until(() => bare(b.innerText) === bare(t), 2000) && !bare(b.innerText)) { b.focus(); document.execCommand('insertText', false, t); await until(() => bare(b.innerText) === bare(t), 1500); }
    if (bare(b.innerText) !== bare(t)) { b.focus(); document.execCommand('selectAll'); document.execCommand('delete'); throw E('fail', T('تعذّرت كتابة الرسالة', 'Could not write the message')); }
  }
  async function file() {
    const f = (await get('apWaFile')).apWaFile; if (!f) throw P('file'); return [f].concat(Array.isArray(f.more) ? f.more : []).map(f => { const s = atob(f.data), u = new Uint8Array(s.length); for (let i = 0; i < s.length; i++) u[i] = s.charCodeAt(i); return new File([u], f.name, { type: f.type }); });
  }
  /* ---- حدود الوقت والعدد ---- */
  const RAMP = [20, 30, 45, 65, 90, 120, 160], today = D => D && D.d === day() ? D : { d: day(), n: 0, days: D ? (D.days || 0) + (D.n ? 1 : 0) : 0 };
  const capOf = (R, D) => R.ramp ? Math.min(R.cap, RAMP[today(D).days] || R.cap) : R.cap;
  const nap = R => { const n = Date.now(); if (R.start && n < R.start) return ['start', R.start]; if (R.from != null && R.to != null && R.from < R.to) { const d = new Date(), h = d.getHours() + d.getMinutes() / 60, o = new Date(d); if (h < R.from || h >= R.to) { if (h >= R.to) o.setDate(o.getDate() + 1); o.setHours(R.from, 0, 0, 0); return ['hours', +o]; } } return R.next > n ? ['gap', R.next] : null; };
  const gapOf = R => R.gap2 > R.gap ? Math.round(R.gap + Math.random() * (R.gap2 - R.gap)) : R.gap; // فاصل متغير بين حدين
  const mark = async (p, o) => { const m = (await get('apWaPh')).apWaPh || {}; m[p] = Object.assign({}, m[p], o); await put({ apWaPh: m }); };

  /* ---- من وصلته الرسالة ومن قرأها ومن ردّ: من قائمة المحادثات الظاهرة، بلا فتح أي محادثة ---- */
  const STOP = /^\s*(stop|unsubscribe|إيقاف|ايقاف|الغاء|إلغاء|الغاء الاشتراك|إلغاء الاشتراك)\s*[.!]?\s*$/i;
  function rows() { return (p => p ? $$(RU.row, p) : [])(document.querySelector(RU.pane)).filter(r => !r.querySelector(RU.row)).map(r => { const s = $$('span[title]', r), ic = $$('[data-icon]', r).map(e => [e.getAttribute('data-icon'), (e.getAttribute('aria-label') || '') + ' ' + (e.closest('[aria-label]') ? e.closest('[aria-label]').getAttribute('aria-label') : '')]).find(x => /check|status-time/.test(x[0]) && !/mute|pin/.test(x[0])); const un = $$('[aria-label]', r).some(e => /unread|غير مقروء/i.test(e.getAttribute('aria-label'))); return { t: s[0] ? s[0].getAttribute('title').trim() : '', x: s[1] ? s[1].getAttribute('title').replace(/[\u200e\u200f\u202a-\u202e]/g, '').trim() : '', out: ic ? (/dblcheck/.test(ic[0]) ? (/\bread\b|ack|قُرئت|مقروء/i.test(ic[1] + ic[0]) ? 3 : 2) : 1) : 0, un, draft: /^(draft|مسودة)\s*:/i.test(r.innerText.split('\n').pop() || '') }; }).filter(r => r.t); }
  let scanning = false, calm = false;
  async function scan(R, full) {
    if (scanning) return; scanning = true; const { apWaHist: H = [] } = await get('apWaHist'), all = (R ? [R] : []).concat(H).filter(c => !c.test), old = Date.now() - 14 * 864e5; let cr = false, ch = false; const todo = [];
    const ix = {}; all.forEach(c => c.items.forEach(i => { if (i.title && i.at > old && ['sent', 'unsure'].includes(i.s)) (ix[i.title] = ix[i.title] || []).push([c, i]); }));
    const look = () => rows().forEach(r => { const l = ix[r.t]; if (!l || r.draft || new Set(l.map(x => x[1].p)).size > 1) return; const [c, i] = l.reduce((a, b) => b[1].at > a[1].at ? b : a); if (i.rp) return; const D = () => { if (c === R) cr = true; else ch = true; };
      if (r.out) { if (r.out > (i.rd || 0)) { i.rd = r.out; D(); } } else if (Date.now() - i.at > 4000 && (i.rd || r.un)) { i.rp = Date.now(); i.rt = r.x.slice(0, 120); i.rd = 3; D(); todo.push([c, i]); } });
    try { look(); const pane = full && document.querySelector(RU.pane); if (pane) { const was = pane.scrollTop; for (let n = 0; n < 60 && pane.scrollTop + pane.clientHeight < pane.scrollHeight - 4; n++) { pane.scrollTop += pane.clientHeight * .8; await zz(250); look(); } pane.scrollTop = was; }
      const keep = async () => { const o = {}; if (cr) o.apWa = R; if (ch) o.apWaHist = H; if (cr || ch) await put(o); }; await keep();
      for (const [c, i] of todo) { if (STOP.test(i.rt)) { const x = await msg({ tool: 'ext_wa_stop', args: { phone: '+' + i.p } }); i.stop = x.error ? 0 : 1; } if (i.lead) await msg({ tool: 'ext_wa_reply', args: { lead_id: i.lead, text: i.rt, pipe: i.stop ? '' : c.pipe || '', stage: i.stop ? '' : c.stage || '' } }); }
      if (todo.length) await keep();
    } finally { scanning = false; }
  }
  /** أرقام من راسلوك ولم تحفظهم: عنوان المحادثة هو الرقم نفسه. تُقرأ القائمة وحدها، ولا تُفتح أي محادثة ولا مجموعة */
  async function pull() {
    const pane = document.querySelector(RU.pane); if (!pane) return { error: 'login' }; if (busy || scanning || calm) return { error: 'busy' }; scanning = true; const nums = {}, named = new Set(), was = pane.scrollTop;
    const look = () => rows().forEach(r => { const t = r.t.replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').trim(); if (/^\+[\d\s()-]{8,24}$/.test(t)) nums[t.replace(/\D/g, '')] = 1; else named.add(t); });
    try { pane.scrollTop = 0; await zz(300); look(); for (let n = 0; n < 150 && pane.scrollTop + pane.clientHeight < pane.scrollHeight - 4; n++) { pane.scrollTop += pane.clientHeight * .8; await zz(220); look(); } } finally { pane.scrollTop = was; scanning = false; }
    return { items: Object.keys(nums), named: named.size };
  }
  /** أرقام أعضاء المجموعة المفتوحة: من عنوانها، ثم من قائمة أعضائها. لا يُضغط إلا عنوان المجموعة وزر عرض الأعضاء */
  async function group() {
    const hd = document.querySelector('#main header'); if (!document.querySelector(RU.pane)) return { error: 'login' }; if (busy || scanning || calm) return { error: 'busy' }; if (!hd) return { error: 'group' }; scanning = true;
    const nums = {}, clean = t => String(t || '').replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/\u00a0/g, ' ').trim(), add = t => { t = clean(t); if (/^\+[\d\s()-]{8,24}$/.test(t)) nums[t.replace(/\D/g, '')] = 1; };
    try {
      const sub = $$('span', hd).map(s => clean(s.getAttribute('title') || (s.children.length ? '' : s.textContent))).filter(t => /[,،]/.test(t)).sort((a, b) => b.length - a.length)[0] || '', name = clean(head()); sub.split(/[,،]/).forEach(add);
      const out = e => !e.closest('#main') && !e.closest(RU.side) && seen(e), areas = () => $$('div,section').filter(e => out(e) && e.scrollHeight > e.clientHeight + 30 && e.clientHeight > 120 && /auto|scroll/.test(getComputedStyle(e).overflowY)), look = a => $$('span', a).forEach(s => { if (!s.children.length) add(s.textContent); });
      const walk = async a => { a.scrollTop = 0; await zz(250); look(a); for (let n = 0, same = 0; n < 220 && same < 3; n++) { const p = a.scrollTop; a.scrollTop += a.clientHeight * .8; await zz(220); look(a); same = a.scrollTop === p ? same + 1 : 0; } };
      if (sub && !areas().length) { (hd.querySelector('[role="button"] span[title]') || hd.querySelector('span[title]') || hd).click(); await until(() => areas().length, 4000); }
      const all = $$('button,[role="button"]').find(b => out(b) && /^(view all|عرض الكل|عرض جميع)/i.test(clean(b.textContent)) && /[\d٠-٩]/.test(b.textContent)); if (all) { all.click(); await zz(900); }
      for (const a of areas().slice(-2)) await walk(a);
      return sub || Object.keys(nums).length ? { items: Object.keys(nums), name } : { error: 'group' };
    } finally { scanning = false; }
  }
  /** إخفاء الأسماء والرسائل أثناء مشاركة الشاشة. يظهر ما يمر عليه المؤشر */
  function blur(on) {
    let s = document.getElementById('ungiz-blur'); if (!on) { if (s) s.remove(); return; } if (s) return; s = document.createElement('style'); s.id = 'ungiz-blur';
    s.textContent = '#pane-side span[title],#pane-side img,#main header span,#main header img,#main [data-id]{filter:blur(7px)!important;transition:filter .12s}#pane-side :is([role=listitem],[role=row]):hover :is(span[title],img),#main header:hover :is(span,img),#main [data-id]:hover{filter:none!important}'; document.head.append(s);
  }
  get('apWaBlur').then(v => blur(v.apWaBlur)).catch(() => {});

  /** مهمة متابعة لمن لم يرد بعد المدة المختارة. تُراجع القائمة كلها أولًا، حين لا يستعمل المستخدم الصفحة */
  let touch = Date.now(); ['pointerdown', 'keydown', 'wheel'].forEach(e => addEventListener(e, () => { touch = Date.now(); }, { passive: true, capture: true }));
  async function follow(R) {
    const due = l => { const o = []; l.forEach(c => { if (c.follow && !c.test) c.items.forEach(i => { if (i.lead && i.s === 'sent' && !i.rp && !i.task && Date.now() > i.at + c.follow * 864e5) o.push([c, i]); }); }); return o; };
    let H = (await get('apWaHist')).apWaHist || []; if (!due((R ? [R] : []).concat(H)).length || (!document.hidden && Date.now() - touch < 60000)) return; await scan(R, true); H = (await get('apWaHist')).apWaHist || [];
    const d = new Date(Date.now() + 36e5), at = new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 16); for (const [c, i] of due((R ? [R] : []).concat(H)).slice(0, 20)) { i.task = 1; await put(c === R ? { apWa: R } : { apWaHist: H }); const x = await msg({ tool: 'ext_task_add', args: { title: T('متابعة واتساب: لم يرد ', 'WhatsApp follow-up: no reply from ') + (i.name || '+' + i.p), due: at, lead_id: i.lead } }); if (x.error) { i.task = 0; await put(c === R ? { apWa: R } : { apWaHist: H }); break; } }
  }
  setInterval(async () => { if (busy || document.hidden && Date.now() % 3 > 1) return; try { const { apWa: R, apWaHist: H } = await get(['apWa', 'apWaHist']); if (busy || calm || (!R && !(H || []).length)) return; calm = true; await scan(R, false); await follow(R); } catch (e) { /* حُدّثت الإضافة */ } calm = false; }, 20000);

  const alive = async id => { const c = (await get('apWaCtl')).apWaCtl; return !!(c && c.id === id && c.status === 'run' && c.tab === me); };

  /** يفتح المحادثة ويكتب ويرسل. قبل الضغط مباشرة تُحفظ الحالة sending */
  async function deliver(R, it, save) {
    let t0 = Date.now(); const got = await until(() => { const p = pops(); if (login()) return 'login'; if (p && RX.warn.test(p)) return 'warn'; if (p && RX.other.test(p)) return 'other'; if (p && RX.bad.test(p)) return 'nowa'; return box() ? 'ok' : ''; }, 75000, 400);
    if (got === 'nowa') throw E('nowa'); if (!got) throw E('fail', T('لم تُفتح المحادثة', 'The chat did not open')); if (got !== 'ok') throw P(got);
    await zz(1200); let b = box(); const who = head(); if (!b) throw E('fail', T('لم تُفتح المحادثة', 'The chat did not open'));
    if (bare(b.innerText) && bare(b.innerText) !== bare(it.text)) throw E('skip', T('في المحادثة مسودة لم تُرسل', 'The chat has an unsent draft'));
    it.title = who;
    if (R.manual && it.n > 1 && it.text) { const l = outs().pop(); if (l && bare(l.innerText).includes(bare(it.text))) { it.s = 'sent'; it.at = Date.now(); return; } } // أرسلها المستخدم ثم أُعيد تحميل الصفحة
    const media = !!R.file; if (media) {
      const d = new DataTransfer(); (await file()).forEach(f => d.items.add(f)); b.focus(); b.dispatchEvent(new ClipboardEvent('paste', { clipboardData: d, bubbles: true, cancelable: true }));
      if (!await until(() => sendBtn(true), 20000)) throw E('fail', T('تعذّر إرفاق الملف', 'Could not attach the file'));
      if (it.text) { const c = await until(() => $$('[contenteditable="true"]').filter(seen).find(x => !x.closest('footer') && !x.closest(RU.side) && !x.closest('[role="search"]')), 6000); if (!c) throw E('fail', T('لم تظهر خانة التعليق', 'The caption box did not appear')); if (bare(c.innerText) !== bare(it.text)) await type(c, it.text); }
    } else if (bare(b.innerText) !== bare(it.text)) await type(b, it.text);
    const btn = await until(() => sendBtn(media), 6000); if (!btn) throw E('fail', T('لم يظهر زر الإرسال', 'The send button did not appear'));
    if (who !== head()) throw E('fail', T('تغيّرت المحادثة أثناء الإرسال', 'The chat changed while sending')); if (RX.warn.test(pops())) throw P('warn');
    const was = new Set(outs().map(r => r.getAttribute('data-id')));
    if (!await alive(R.id)) throw P(''); // أوقفه المستخدم قبل الضغط
    const count = async () => { const D = today((await get('apWaDay')).apWaDay); D.n++; await put({ apWaDay: D }); };
    if (R.manual) { // المستخدم يضغط إرسال بنفسه
      ask = true; bar(R, (await get('apWaCtl')).apWaCtl); skip = false; let went = 0;
      try { for (;;) { await zz(300); if (outs().some(r => !was.has(r.getAttribute('data-id')))) break; if (skip) throw E('skip', T('تخطّاه المستخدم', 'Skipped by you')); if (!await alive(R.id)) throw P(''); if (head() !== who && !sendBtn(true)) { if (++went > 8) throw P('moved'); } else went = 0; if (RX.warn.test(pops())) throw P('warn'); } } finally { ask = false; }
      await count(); it.at = Date.now();
    } else { it.s = 'sending'; it.at = Date.now(); await count(); await save(); btn.click(); }
    const m = await until(() => { const n = outs().filter(r => !was.has(r.getAttribute('data-id'))).pop(); if (!n) return null; if (n.querySelector(RU.err)) return 'err'; return n.querySelector(RU.clock) ? null : 'ok'; }, media ? 120000 : 40000, 300);
    if (m === 'err') throw E('fail', T('واتساب رفض الرسالة', 'WhatsApp refused the message')); if (RX.warn.test(pops())) { it.s = 'unsure'; await save(); throw P('warn'); } if (!m) throw E('unsure');
    it.s = 'sent';
  }

  async function loop() {
    if (busy) return; busy = true; while (scanning || calm) await zz(100); let left = false;
    let tick = 0; try { for (;;) {
      const { apWa: R, apWaCtl: C, apWaDay: D } = await get(['apWa', 'apWaCtl', 'apWaDay']); bar(R, C); if (!R || !C || C.status !== 'run' || C.tab !== me || C.id !== R.id) break;
      const save = () => put({ apWa: R, apWaBeat: Date.now() }), stop = (s, why) => put({ apWaCtl: Object.assign({}, C, { status: s, why: why || '' }) });
      const cut = R.items.find(x => x.s === 'sending'); if (cut) { cut.s = 'unsure'; await save(); continue; } // انقطع عند الضغط: ربما وصلت، فلا تُعاد
      const it = R.items.find(x => x.s === 'open') || R.items.find(x => x.s === 'wait'); if (!it) { await stop('done'); continue; }
      if (today(D).n >= capOf(R, D)) { if (it.s === 'open') { it.s = 'wait'; await save(); } await stop('pause', 'cap'); continue; }
      if (it.s === 'wait') {
        const w = nap(R); if (w) { if (!((++tick) % 4)) { await put({ apWaBeat: Date.now() }); await scan(R, false); } await zz(Math.min(1000, Math.max(50, w[1] - Date.now()))); continue; }
        const c = await msg({ tool: 'ext_wa_check', args: { phones: ['+' + it.p] } }), x = c.data && c.data.items && c.data.items[0]; if (!x) { await stop('pause', c.error === 'BAD_TOKEN' || c.error === 'NO_TOKEN' ? 'key' : 'net'); continue; }
        if (x.out) { it.s = 'out'; await save(); continue; } if (x.p !== it.p) { it.s = 'fail'; it.e = T('رقم غير صالح', 'Invalid number'); await save(); continue; }
        if (!await alive(R.id)) continue; it.s = 'open'; it.n = 1; await save(); left = true; location.assign('/send?phone=' + it.p); return;
      }
      const nav = (performance.getEntriesByType('navigation')[0] || {}).name || '', here = fresh && new RegExp('phone=(%2B)?' + it.p + '(\\D|$)').test(nav); fresh = false;
      if (!here) { if ((it.n || 0) >= 3) { it.s = 'fail'; it.e = T('لم تُفتح المحادثة', 'The chat did not open'); await save(); continue; } it.n = (it.n || 0) + 1; await save(); left = true; location.assign('/send?phone=' + it.p); return; }
      let why = null; const beat = setInterval(() => { put({ apWaBeat: Date.now() }).catch(() => {}); }, 10000);
      try { await deliver(R, it, save); } catch (e) { if (e.message === 'ctx' || /context/i.test(e.message)) throw e; if (e.pause != null) { why = e.pause; if (it.s === 'open') it.s = 'wait'; } else { it.s = e.s || (it.s === 'sending' ? 'unsure' : 'fail'); it.e = e.s && e.message !== e.s ? e.message : ''; if (!e.s) it.e = String(e.message).slice(0, 120); } } finally { clearInterval(beat); }
      if (why != null) { await save(); if (why) await stop('pause', why); continue; }
      const ok = it.s === 'sent', pressed = ok || it.s === 'unsure'; R.done = (R.done || 0) + 1; R.streak = ok || it.s === 'skip' ? 0 : (R.streak || 0) + 1; if (!ok && it.s !== 'skip') R.bad = (R.bad || 0) + 1; if (pressed) R.sent = (R.sent || 0) + 1; if (!it.at || !pressed) it.at = Date.now(); if (pressed) await mark(it.p, { t: it.at }); if (it.s === 'nowa') await mark(it.p, { x: Date.now() });
      R.next = Date.now() + 1000 * (pressed && R.batch && R.sent % R.batch === 0 && !R.manual ? Math.max(R.rest * 60, R.gap) : pressed && !R.manual ? gapOf(R) : 3); await save();
      if (ok && it.lead && !R.test) { const l = await msg({ tool: 'ext_wa_log', args: { lead_id: it.lead, text: it.text, file: R.file ? R.file.name : '' } }); it.log = l.error ? 0 : 1; await save(); }
      if (R.streak >= 3 || (R.done >= 10 && R.bad / R.done > .3)) { if (R.items.some(x => x.s === 'wait')) { R.done = R.bad = R.streak = 0; await save(); await stop('pause', 'fails'); } }
    } } catch (e) { /* حُدّثت الإضافة أو أُغلقت: تبقى الحالة محفوظة */ } finally { if (!left) busy = false; }
  }

  /* ---- شريط التقدم داخل واتساب ---- */
  let host, root; const WHY = { cap: T('وصلت إلى الحد اليومي. تابع غدًا.', 'Daily limit reached. Continue tomorrow.'), net: T('تعذّر الاتصال بـ ungiz.com', 'Could not reach ungiz.com'), key: T('مفتاح الربط غير صالح', 'The connection key is not valid'), login: T('سجّل الدخول إلى واتساب ويب', 'Sign in to WhatsApp Web'), warn: T('ظهر تحذير من واتساب. راجعه قبل المتابعة.', 'WhatsApp showed a warning. Review it before you continue.'), other: T('واتساب مفتوح في نافذة أخرى', 'WhatsApp is open in another window'), fails: T('فشلت رسائل كثيرة، فتوقف الإرسال', 'Too many messages failed, so sending stopped'), file: T('الملف المرفق غير موجود', 'The attached file is missing'), moved: T('انتقلت إلى محادثة أخرى', 'You moved to another chat'), closed: T('أُغلق المتصفح أو صفحة واتساب', 'The browser or the WhatsApp page was closed') };
  function bar(R, C) {
    const on = R && C && C.id === R.id && C.tab === me && (C.status === 'run' || C.status === 'pause'); if (!on) { if (host) { host.remove(); host = null; } return; }
    if (!host || !host.isConnected) { host = document.createElement('div'); host.style.cssText = 'position:fixed;z-index:2147483000;bottom:18px;left:50%;transform:translateX(-50%)'; root = host.attachShadow({ mode: 'closed' }); document.body.append(host);
      const st = document.createElement('style'); st.textContent = ':host{all:initial}div{font:600 13px/1.5 "Alexandria",system-ui,"Segoe UI",Tahoma,sans-serif;background:#081510;color:#fff;border-radius:16px;padding:12px 16px;display:flex;gap:14px;align-items:center;max-width:92vw}p{margin:0;min-width:170px}small{display:block;font-weight:500;color:#b9c6bf}i{display:block;height:4px;border-radius:9px;background:#2b3a32;margin-top:6px;overflow:hidden}i u{display:block;height:100%;background:#0cd273}button{font:inherit;min-height:44px;padding:0 16px;border-radius:12px;border:0;background:#0cd273;color:#06140d;font-weight:700;cursor:pointer}.q{background:#24332b;color:#fff}[hidden]{display:none}button:focus-visible{outline:2px solid #fff;outline-offset:2px}';
      const d = document.createElement('div'); d.dir = AR ? 'rtl' : 'ltr'; d.setAttribute('role', 'status'); const p = document.createElement('p'), b = document.createElement('b'), s = document.createElement('small'), i = document.createElement('i'); i.append(document.createElement('u')); p.append(b, s, i); const k = document.createElement('button'); const q = document.createElement('button'); q.className = 'q'; q.textContent = T('تخطٍّ', 'Skip'); q.onclick = () => { skip = true; }; const v = document.createElement('button'); v.className = 'q'; v.textContent = T('التفاصيل', 'Details'); v.onclick = () => window.__ungizWaWin && window.__ungizWaWin(true); d.append(p, k, q, v); root.append(st, d); }
    const n = R.items.length, x = R.items.filter(y => !['wait', 'open', 'sending'].includes(y.s)).length, run = C.status === 'run', z = nap(R), w = z ? Math.round((z[1] - Date.now()) / 1000) : 0;
    root.querySelector('b').textContent = T('إرسال واتساب: ', 'WhatsApp sending: ') + x + ' / ' + n; root.querySelector('small').textContent = run ? (ask ? T('الرسالة جاهزة، اضغط إرسال', 'The message is ready, press send') : z && z[0] !== 'gap' ? T('يبدأ ', 'Starts ') + new Date(z[1]).toLocaleString(AR ? 'ar-EG-u-nu-latn' : 'en-GB', { weekday: 'short', hour: '2-digit', minute: '2-digit' }) : w > 0 ? T('الرسالة التالية بعد ', 'Next message in ') + (w > 90 ? Math.ceil(w / 60) + T(' دقيقة', ' min') : w + T(' ثانية', ' s')) : T('جارٍ الإرسال، لا تغلق الصفحة', 'Sending, keep this page open')) : WHY[C.why] || T('متوقف مؤقتًا', 'Paused'); root.querySelector('u').style.width = (n ? x / n * 100 : 0) + '%';
    root.querySelector('.q').hidden = !(run && ask); const k = root.querySelector('button'); k.textContent = run ? T('إيقاف مؤقت', 'Pause') : T('متابعة', 'Resume'); k.onclick = () => msg({ wa: run ? 'pause' : 'start' });
  }
  chrome.runtime.onMessage.addListener((m, s, send) => { if (m && m.waGroup) { group().catch(() => ({ error: 'x' })).then(send); return true; } if (m && m.waPull) { pull().catch(() => ({ error: 'x' })).then(send); return true; } if (m && m.waPing) { send({ ok: 1 }); loop(); } if (m && m.waScan) { (async () => { const { apWa: R } = await get('apWa'); if (busy && !R) return; if (!busy || (R && nap(R))) await scan(busy ? null : R, true); })().catch(() => {}).then(() => send({ ok: 1 })); return true; } });
  chrome.storage.onChanged.addListener((c, a) => { if (a === 'local' && c.apWaRules) rules(c.apWaRules.newValue); if (a === 'local' && c.apWaBlur) blur(c.apWaBlur.newValue); if (a !== 'local' || !c.apWaCtl) return; get(['apWa', 'apWaCtl']).then(v => { bar(v.apWa, v.apWaCtl); loop(); }).catch(() => {}); });
  get('apWaRules').then(v => rules(v.apWaRules)).catch(() => {}).then(() => msg({ wa: 'tab' })).then(r => { me = r.tab || 0; loop(); });
})();
