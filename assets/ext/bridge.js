/* الجسر بين شاشات الإضافة المعروضة من الموقع وبين الإضافة نفسها. الصفحة لا ترى مفتاح الربط، ولا تملك إلا الأوامر التي تسمح بها الإضافة في wa-frame.js.
   من يعدّل الشاشات: لا تستعمل أمرًا جديدًا إلا بعد فحص X.v، فقد تكون إضافة المستخدم أقدم. */
(function () {
  const wait = {}, on = []; let n = 0, home = '', hi; const ready = new Promise(r => { hi = r; });
  const ask = (op, a) => ready.then(() => new Promise((r, j) => { const id = ++n; wait[id] = [r, j]; parent.postMessage({ ug: 1, id, op, a }, home); }));
  addEventListener('message', e => {
    const m = e.data; if (e.source !== parent || parent === window || !/^chrome-extension:\/\//.test(e.origin) || !m || m.ug !== 1) return;
    if (m.hi) { if (!home) { home = e.origin; Object.assign(X, m.hi); hi(); } return; }
    if (m.ch) { on.forEach(f => f(m.ch)); return; }
    const w = wait[m.id]; if (!w) return; delete wait[m.id]; m.er ? w[1](Error(m.er)) : w[0](m.r);
  });
  const X = window.ungizX = { v: 0, ext: '', inWa: 0, end: 0, ready, get: k => ask('get', k), put: o => ask('put', o), del: k => ask('del', k), send: m => ask('msg', m).catch(() => ({ error: 'x' })), tabs: () => ask('tabs').catch(() => 0), wa: (phone, text) => ask('wa', text ? { p: phone, t: text } : phone || ''), close: () => ask('close'), update: () => ask('upd'), change: f => on.push(f) };
  if (parent !== window) parent.postMessage({ ug: 1, op: 'hi' }, '*'); // تحية بلا أي بيانات
  else document.addEventListener('DOMContentLoaded', () => { document.body.className = 'one'; document.getElementById('m').innerHTML = '<h2>ungiz.com</h2><p>' + ((navigator.language || '').startsWith('ar') ? 'افتح هذه الصفحة من إضافة ungiz.com في المتصفح.' : 'Open this page from the ungiz.com browser extension.') + '</p>'; });
})();
