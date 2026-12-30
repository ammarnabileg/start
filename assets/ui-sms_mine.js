/* رقمي: محادثة SMS من خط الموبايل - إرسال، عدّاد الأجزاء، تحديث تلقائي للرسايل والحالة. */
(function () {
  var X = window.SMX; if (!X) return;
  var S = X.s;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  var q = $('#sm-q');
  if (q) q.addEventListener('input', function () { var s = q.value.trim().toLowerCase(), n = 0; $$('.sm-th').forEach(function (a) { var ok = !s || a.dataset.q.indexOf(s) > -1; a.style.display = ok ? '' : 'none'; if (ok) n++; }); $('#sm-qnone').classList.toggle('hidden', !s || n > 0); });

  var box = $('#sm-msgs'); if (!box || !X.to) return;
  var last = 0, seen = {};
  function tick(st) { return { pending: '🕓', processed: '✓', sent: '✓', delivered: '✓✓', failed: '!', unknown: '?' }[st] || ''; }
  var byId = {};
  function bubble(m, el) {
    var out = m.direction === 'out'; el = el || document.createElement('div'); byId[m.id] = m;
    el.className = 'flex ' + (out ? 'justify-end' : 'justify-start'); el.dataset.id = m.id;
    el.innerHTML = '<div class="max-w-[78%] rounded-2xl px-3.5 py-2 text-sm ' + (out ? (m.state === 'failed' ? 'bg-red-600 text-white' : 'bg-brand-600 text-white') + ' rounded-se-sm' : 'bg-white border border-ink-200 text-ink-900 rounded-ss-sm') + '">'
      + '<div class="whitespace-pre-wrap break-words" dir="auto">' + esc(m.body) + '</div>'
      + '<div class="sm-meta text-[11px] mt-1 opacity-90 flex items-center gap-1 justify-end">' + esc(m.time || (m.created_at || '').slice(11, 16)) + (out ? ' <span class="sm-st" title="' + esc(S[m.state] || '') + '"><span aria-hidden="true">' + tick(m.state) + '</span><span class="sr-only">' + esc(S[m.state] || '') + '</span></span>' : '') + '</div>'
      + ((m.state === 'failed' || m.state === 'unknown') && m.error ? '<div class="text-[11px] mt-1">' + esc(m.error) + '</div>' : '')
      + (m.state === 'failed' && X.can ? '<button type="button" class="sm-re underline text-xs mt-1 min-h-[28px]" data-re="' + m.id + '">' + esc(S.retry) + '</button>' : '') + '</div>';
    return el;
  }
  function add(rows) {
    var stick = box.scrollHeight - box.scrollTop - box.clientHeight < 80, mine = rows.some(function (m) { return m.direction === 'out' && !seen[m.id]; });
    rows.forEach(function (m) { if (seen[m.id]) return; seen[m.id] = 1; box.appendChild(bubble(m)); last = Math.max(last, +m.id); });
    if (stick || mine) box.scrollTop = box.scrollHeight;
  }
  add(X.msgs);
  box.scrollTop = box.scrollHeight;

  var live = $('#sm-live'), busy = false, dead = false, wait = 8000, first = X.msgs.reduce(function (n, m) { return Math.min(n, +m.id); }, X.msgs.length ? Infinity : 0);
  function say(ok, msg) { live.textContent = msg; live.classList.toggle('text-red-600', !ok); }
  function post(d) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); fd.append('to', X.to); Object.keys(d).forEach(function (k) { fd.append(k, d[k]); }); return fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(json); }
  function json(r) { if (r.redirected || (r.headers.get('content-type') || '').indexOf('json') < 0) { dead = true; say(false, S.gone); throw new Error(S.gone); } return r.json(); }
  function poll() {
    if (busy || dead) return; busy = true;
    fetch(X.url + '&ajax=1&to=' + encodeURIComponent(X.to) + '&after=' + last + '&from=' + first, { credentials: 'same-origin' }).then(json).then(function (d) {
      if (d.error) { dead = true; say(false, d.error); return; }
      var rows = d.rows || []; add(rows); wait = 8000; say(true, S.live);
      if (!document.hidden && rows.some(function (m) { return m.direction === 'in'; })) post({ action: 'seen' }).catch(function () {});
      (d.states || []).forEach(function (s) { var m = byId[s.id], el = box.querySelector('[data-id="' + s.id + '"]'); if (!m || !el || (m.state === s.state && (m.error || '') === (s.error || ''))) return; m.state = s.state; m.error = s.error; bubble(m, el); });
    }).catch(function () { if (!dead) { wait = Math.min(60000, wait * 2); say(false, S.off); } }).finally(function () { busy = false; });
  }
  (function loop() { setTimeout(function () { if (!document.hidden) poll(); if (!dead) loop(); }, wait); })();
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  say(true, S.live);
  function ask(m) { return window.fxAsk ? window.fxAsk(m) : Promise.resolve(confirm(m)); }
  function send(text) {
    var go = function (o) { return post({ action: 'send', text: text, opt_ok: o ? '1' : '' }).then(function (d) { if (!d.ok && d.ask && !o) return ask(d.error).then(function (y) { return y ? go(true) : false; }); if (!d.ok) window.aiToast && window.aiToast(d.error || S.err, 'error'); poll(); return !!d.ok; }, function (e) { window.aiToast && window.aiToast(e && e.message === S.gone ? S.gone : S.off, 'error'); return false; }); };
    return X.opted ? ask(S.optQ).then(function (y) { return y ? go(true) : false; }) : go(false);
  }
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-re]'); if (!b) return; var m = byId[b.dataset.re];
    ask(f(S.retryQ, '\u2066' + X.to + '\u2069')).then(function (y) { if (!y) return; b.disabled = true; send(m.body).then(function (ok) { b.disabled = false; if (ok) b.remove(); }); });
  });

  var ta = $('#sm-text'), cnt = $('#sm-count'), form = $('#sm-form'), btn = $('#sm-send'); if (!form) return; // مرسل باسم: مفيش رد
  var nseg = 0;
  function count() {
    var t = ta.value.trim(), uni = !/^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-./0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/.test(t), n = uni ? t.length : t.length + (t.match(/[\^{}\\\[~\]|€]/g) || []).length;
    var per = uni ? (n > 70 ? 67 : 70) : (n > 160 ? 153 : 160), seg = n ? Math.ceil(n / per) : 0; nseg = seg;
    cnt.textContent = f(S.seg, n, seg) + (seg > 10 ? ' · ' + S.long : (uni ? ' · ' + S.unicode : ''));
    cnt.className = 'text-[11px] mt-1 ' + (seg > 3 ? 'text-amber-700' : 'text-ink-500');
  }
  ta.addEventListener('input', count); count();
  ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.isComposing) { e.preventDefault(); form.requestSubmit(); } });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = ta.value.trim(); if (!text || btn.disabled) return;
    if (nseg > 10) { window.aiToast && window.aiToast(S.long, 'error'); return; }
    btn.disabled = true;
    (nseg > 1 ? ask(f(S.sendQ, nseg)) : Promise.resolve(true)).then(function (y) { return y ? send(text) : false; })
      .then(function (ok) { if (ok) { ta.value = ''; count(); } }).finally(function () { btn.disabled = false; ta.focus(); });
  });
})();
