/* نافذة «إرسال واتساب» داخل واتساب ويب نفسه: تعرض صفحة الإضافة في إطار فوق المحادثات، بلا تبويب جديد.
   تُخفى عند بدء الإرسال لأن واتساب يعيد التحميل مع كل محادثة، وتعود بالنتائج عند الانتهاء. */
(function () {
  if (window.__ungizWaWin || window.top !== window) return;
  const AR = (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e;
  let host, box, fr, back, born = 0, dk = false, pin;
  /* مثبتة بجانب المحادثات: تبقى صفحة واتساب ظاهرة وقابلة للاستعمال */
  const FULL = 'position:fixed;inset:0;z-index:2147483001;', DOCK = 'position:fixed;inset-block:0;' + (AR ? 'left' : 'right') + ':0;width:430px;z-index:2147483001;', can = () => innerWidth >= 1000;
  function lay() {
    if (!host) return; const d = host.style.display, on = dk && can(); host.style.cssText = (on ? DOCK : FULL) + 'display:' + d; box.classList.toggle('dk', on); box.setAttribute('aria-modal', String(!on)); pin.hidden = !can(); pin.setAttribute('aria-pressed', String(on)); pin.title = on ? T('عرض بحجم كامل', 'Full size') : T('تثبيت بجانب المحادثات', 'Dock beside the chats'); pin.setAttribute('aria-label', pin.title);
    let s = document.getElementById('ungiz-dock'); if (!on || d === 'none') { if (s) s.remove(); return; } if (!s) { s = document.createElement('style'); s.id = 'ungiz-dock'; s.textContent = '#app{width:calc(100vw - 430px)!important;margin-' + (AR ? 'left' : 'right') + ':430px!important;margin-' + (AR ? 'right' : 'left') + ':0!important;min-width:0!important}'; document.head.append(s); }
  }
  addEventListener('resize', lay);
  function build(end) {
    host = document.createElement('div'); host.id = 'ungiz-wa-win'; host.style.cssText = 'position:fixed;inset:0;z-index:2147483001;display:none'; const r = host.attachShadow({ mode: 'closed' });
    const st = document.createElement('style'); st.textContent = '*{box-sizing:border-box}.bg{position:absolute;inset:0;background:rgba(4,12,8,.6)}.w{position:absolute;inset:0;margin:auto;width:min(1240px,calc(100% - 48px));height:min(880px,calc(100% - 48px));display:flex;flex-direction:column;border-radius:20px;overflow:hidden;background:#081510;animation:i .16s ease-out}.h{display:flex;align-items:center;justify-content:space-between;padding:4px 16px;padding-inline-end:4px;color:#fff;font:650 14px/1.5 "Alexandria",system-ui,"Segoe UI",Tahoma,sans-serif}button{width:44px;height:44px;border:0;border-radius:12px;background:none;color:#fff;cursor:pointer;display:grid;place-items:center}button:hover{background:#24332b}button:focus-visible{outline:2px solid #0cd273;outline-offset:-2px}iframe{flex:1;width:100%;border:0;background:#fff;color-scheme:normal}@keyframes i{from{opacity:0;transform:translateY(8px)}}button[hidden]{display:none}.a{display:flex}.w.dk{inset:0;width:100%;height:100%;border-radius:0;animation:none;box-shadow:0 0 24px rgba(0,0,0,.25)}[aria-pressed=true]{color:#0cd273}@media(max-width:760px){.w{width:100%;height:100%;border-radius:0}}@media(prefers-reduced-motion:reduce){.w{animation:none}}@media(prefers-color-scheme:dark){iframe{background:#0b120e}}';
    const bg = document.createElement('div'); bg.className = 'bg'; bg.onclick = () => show(false);
    box = document.createElement('div'); box.className = 'w'; box.dir = AR ? 'rtl' : 'ltr'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', T('إرسال واتساب', 'WhatsApp sending'));
    const h = document.createElement('div'); h.className = 'h'; const t = document.createElement('span'); t.textContent = T('إرسال واتساب', 'WhatsApp sending'); const x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', T('إغلاق', 'Close')); x.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>'; x.onclick = () => show(false); pin = document.createElement('button'); pin.type = 'button'; pin.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M' + (AR ? 9 : 15) + ' 4v16"/></svg>'; pin.onclick = () => { dk = !dk; chrome.storage.local.set({ apWaDock: dk ? 1 : 0 }); lay(); }; const ac = document.createElement('span'); ac.className = 'a'; ac.append(pin, x); h.append(t, ac);
    fr = document.createElement('iframe'); fr.title = T('إرسال واتساب', 'WhatsApp sending'); fr.allow = 'clipboard-write'; fr.src = chrome.runtime.getURL('wa-send.html') + '?in=wa' + (end ? '&end=1' : ''); box.append(h, fr); r.append(st, bg, box); document.body.append(host); born = Date.now();
  }
  /** الإغلاق إخفاء فقط، فلا يضيع ما كُتب */
  function show(on, end) {
    if (on) { try { if (!host || !host.isConnected) build(end); } catch (e) { return; } if (host.style.display === 'none') { if (Date.now() - born > 18e5) { born = Date.now(); fr.src = chrome.runtime.getURL('wa-send.html') + '?in=wa'; } /* نافذة قديمة: تُقرأ الشاشات من جديد، والمسودة محفوظة */ back = document.activeElement; host.style.display = 'block'; lay(); fr.focus(); } }
    else if (host && host.style.display !== 'none') { host.style.display = 'none'; lay(); if (back && back.isConnected && back.focus) back.focus(); }
  }
  window.__ungizWaWin = show;
  addEventListener('message', e => { if (fr && e.source === fr.contentWindow && e.data === 'ungiz-wa-close') show(false); });
  addEventListener('keydown', e => { if (e.key === 'Escape' && !(dk && can()) && host && host.style.display !== 'none') { e.stopPropagation(); show(false); } }, true);
  chrome.runtime.onMessage.addListener((m, s, send) => { if (m && m.waWin) { show(true); send({ ok: 1 }); } });
  chrome.storage.onChanged.addListener((c, a) => {
    if (a !== 'local' || !c.apWaCtl) return; const n = c.apWaCtl.newValue || {}, o = c.apWaCtl.oldValue || {};
    if (n.status === 'run') chrome.storage.local.get('apWa', v => { if (!(v.apWa && v.apWa.start > Date.now())) show(false); }); else if (n.status === 'done' && o.status === 'run') chrome.runtime.sendMessage({ wa: 'tab' }, r => { if (r && r.tab === n.tab) show(true, 1); });
  });
  chrome.storage.local.get(['apWaWin', 'apWaDock'], v => { dk = !!v.apWaDock; lay(); if (v.apWaWin && Date.now() - v.apWaWin < 120000) chrome.storage.local.remove('apWaWin', () => show(true)); });
})();
