/* إطار ثابت داخل الإضافة: يعرض شاشات «إرسال واتساب» من ungiz.com، فتتحدث وحدها. هنا حدود ما يُسمح للصفحة به:
   مفاتيح التخزين التي تبدأ بـ apWa فقط، وأدوات ext_ فقط، وفتح تبويب واتساب. مفتاح الربط لا يخرج من الإضافة. */
(function () {
  const V = 3, AR = (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, S = document.getElementById('s'), DEF = 'https://ungiz.com', WA = 'https://web.whatsapp.com/';
  const inWa = window.top !== window, ok = k => /^apWa[A-Za-z]*$/.test(k), le = () => chrome.runtime.lastError && chrome.runtime.lastError.message; let fr, org, up = false, to;
  document.documentElement.dir = AR ? 'rtl' : 'ltr'; document.documentElement.lang = AR ? 'ar' : 'en';
  const say = (t, b) => { S.hidden = false; S.textContent = t; if (b) { const k = document.createElement('button'); k.type = 'button'; k.textContent = T('إعادة المحاولة', 'Try again'); k.onclick = open; S.append(k); } };
  function open() {
    say(T('جارٍ الفتح…', 'Opening…')); up = false; if (fr) fr.remove(); clearTimeout(to);
    chrome.storage.local.get('server', v => {
      let s = String(v.server || DEF).replace(/\/+$/, ''); if (/^https?:\/\/(www\.)?shohad\.com/i.test(s) || !(/^https:\/\//i.test(s) || /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/.test(s))) s = DEF;
      org = new URL(s).origin; fr = document.createElement('iframe'); fr.title = 'ungiz.com'; fr.allow = 'clipboard-write'; fr.src = s + '/index.php?p=ext_app'; document.body.append(fr);
      to = setTimeout(() => { if (!up) say(T('تعذّر الاتصال بـ ungiz.com. تأكد من الإنترنت.', 'Could not reach ungiz.com. Check your connection.'), 1); }, 12000);
    });
  }
  const OPS = {
    get: (k, r) => { k = [].concat(k).filter(ok); chrome.storage.local.get(k, r); },
    put: (o, r, j) => { const x = {}; Object.keys(o || {}).filter(ok).forEach(k => { x[k] = o[k]; }); chrome.storage.local.set(x, () => { const e = le(); e ? j(e) : r(1); }); },
    del: (k, r) => chrome.storage.local.remove([].concat(k).filter(ok), () => r(1)),
    msg: (m, r, j) => { m = m || {}; const x = ['start', 'pause', 'stop', 'scan', 'pull', 'group'].includes(m.wa) ? { wa: m.wa } : typeof m.tool === 'string' && /^ext_[a-z_]+$/.test(m.tool) ? { tool: m.tool, args: m.args || {} } : null; if (!x) return j('denied'); chrome.runtime.sendMessage(x, v => { void chrome.runtime.lastError; r(v || { error: 'x' }); }); },
    tabs: (a, r) => chrome.tabs.query({ url: WA + '*' }, l => r((l || []).length)),
    wa: (p, r) => { const t = p && typeof p === 'object' ? String(p.t || '').slice(0, 3500) : ''; p = String((p && typeof p === 'object' ? p.p : p) || '').replace(/\D/g, ''); if (!p && inWa) { shut(); return r(1); } chrome.tabs.query({ url: WA + '*' }, l => { const u = p ? { url: WA + 'send?phone=' + p + (t ? '&text=' + encodeURIComponent(t) : '') } : {}; if (l && l[0]) { if (p && inWa) chrome.storage.local.get('apWaDock', v => { if (v.apWaDock) chrome.storage.local.set({ apWaWin: Date.now() }); }); /* المثبتة تعود بعد فتح المحادثة */ chrome.tabs.update(l[0].id, Object.assign({ active: true }, u)); chrome.windows.update(l[0].windowId, { focused: true }); } else chrome.tabs.create({ url: u.url || WA }); r(1); }); },
    upd: (a, r) => { chrome.tabs.create({ url: chrome.runtime.getURL('update.html') }); r(1); },
    close: (a, r) => { shut(); r(1); }
  };
  const shut = () => { if (inWa) parent.postMessage('ungiz-wa-close', WA.slice(0, -1)); }, post = m => { try { fr.contentWindow.postMessage(m, org); } catch (e) { /* أُغلق الإطار */ } };
  addEventListener('message', e => {
    const m = e.data; if (!fr || e.source !== fr.contentWindow || e.origin !== org || !m || m.ug !== 1) return;
    if (m.op === 'hi') { up = true; clearTimeout(to); S.hidden = true; fr.classList.add('on'); post({ ug: 1, hi: { v: V, ext: chrome.runtime.getManifest().version, inWa: inWa ? 1 : 0, end: /[?&]end=1/.test(location.search) ? 1 : 0 } }); fr.focus(); return; }
    const f = Object.prototype.hasOwnProperty.call(OPS, m.op) && OPS[m.op], j = er => post({ ug: 1, id: m.id, er: String(er || 'x') }); if (!f) return j('denied'); try { f(m.a, r => post({ ug: 1, id: m.id, r }), j); } catch (x) { j(x.message); }
  });
  chrome.storage.onChanged.addListener((c, a) => { if (a !== 'local' || !up) return; const ch = {}; Object.keys(c).filter(ok).forEach(k => { ch[k] = { newValue: c[k].newValue }; }); if (Object.keys(ch).length) post({ ug: 1, ch }); });
  open();
})();
