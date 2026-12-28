/* Teams: قائمة المحادثات، وقراءة محادثة، والرد */
(function () {
  var W = document.getElementById('tm'); if (!W) return;
  var T = JSON.parse(document.getElementById('tm-j').textContent), $ = function (s) { return W.querySelector(s); };
  function e(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function read(x) { return x.text().then(function (t) { try { return JSON.parse(t); } catch (y) { return { error: T.err }; } }); }
  function get(q) { var u = new URL(W.dataset.u, location.href); for (var k in q) u.searchParams.set(k, q[k]); return fetch(u, { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(read, function () { return { error: T.err }; }); }
  function post(d) { var f = new FormData(); for (var k in d) f.append(k, d[k]); return fetch(W.dataset.u, { method: 'POST', body: f, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(read, function () { return { error: d.action === 'send' ? T.unsure : T.err, maybe: true }; }); }
  function say(m, k) { if (window.fxToast) window.fxToast(m, k || 'success'); }
  function ask(m, o) { return window.fxAsk ? window.fxAsk(m, o) : Promise.resolve(confirm(m)); }
  function fail(el, m, fn) { el.innerHTML = '<div class="ds-state" role="alert"><div class="ds-state-text">' + e(m) + '</div><button type="button" class="btn-ghost mt-3">' + e(T.retry) + '</button></div>'; el.querySelector('button').onclick = fn; }
  var SK = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>';
  var on = $('[data-tm-on]'), cp = $('[data-tm-copy]');
  if (on) on.onclick = function () { var x = $('.tm-set .mi-er'); on.disabled = true; x.hidden = true; post({ action: 'on' }).then(function (j) { if (j.ok) { location.href = j.url || W.dataset.u; return; } on.disabled = false; x.textContent = j.error || T.err; x.hidden = false; }); };
  if (cp) cp.onclick = function () { navigator.clipboard.writeText(cp.dataset.tmCopy).then(function () { say(T.copied); }, function () { say(T.err, 'error'); }); };
  var I = $('.tm-i'); if (!I) return;
  var V = $('.tm-v'), M = $('.tm-m'), F = V.querySelector('form'), X = F.querySelector('.mi-er'), TA = F.querySelector('textarea'), GO = F.querySelector('.btn-primary'), S = $('.tm-f input'), Z = $('.tm-0'), B = $('.tm-w');
  var all = [], next = '', today = '', kind = '', cur = null, ls = 0, cs = 0, older = '', drafts = {}, at = 0, busy = false;
  function paint() {
    var q = S.value.trim().toLowerCase(), l = all.filter(function (c) { return (!kind || (kind === 'u' ? c.u : c.k === kind)) && (!q || (c.n + ' ' + c.p).toLowerCase().indexOf(q) >= 0); });
    I.innerHTML = (l.length ? l.map(function (c) { return '<button type="button" class="mi-row' + (c.u ? ' un' : '') + '" data-id="' + e(c.id) + '"' + (cur && cur.id === c.id ? ' aria-current="true"' : '') + '><span class="mi-top"><b dir="auto">' + e(c.n) + '</b>' + (c.u ? '<i class="mi-dot"><span class="sr-only">' + e(T.un) + '</span></i>' : '') + '<time>' + e(c.d === today ? c.t : c.d) + '</time></span><span class="mi-p" dir="auto">' + (c.w ? e(c.w) + ': ' : '') + e(c.p) + '</span></button>'; }).join('') : '<div class="ds-state"><div class="ds-state-text">' + e(all.length ? T.nof : T.none) + '</div></div>') + (next ? '<div class="mi-more"><button type="button" class="btn-ghost" data-more>' + e(T.more) + '</button></div>' : '');
  }
  function list(skip) {
    var s = ++ls; I.setAttribute('aria-busy', 'true'); if (!skip && !all.length) I.innerHTML = SK;
    return get({ ajax: 'chats', skip: skip || '' }).then(function (j) {
      if (s !== ls) return; I.setAttribute('aria-busy', 'false');
      if (!j.ok) { if (all.length) { paint(); say(j.error || T.err, 'error'); } else fail(I, j.error || T.err, function () { list(); }); return; }
      at = Date.now(); today = j.today; next = j.next; if (!skip) all = []; j.items.forEach(function (c) { if (!all.some(function (y) { return y.id === c.id; })) all.push(c); }); paint();
    });
  }
  function bub(m, p) {
    return (!p || p.d !== m.d ? '<h3 class="tm-d">' + e(m.d) + '</h3>' : '') + '<article class="tm-x' + (m.me ? ' me' : '') + '">' + (!p || p.n !== m.n || p.d !== m.d ? '<b dir="auto">' + e(m.me ? T.you : m.n) + '</b>' : '') + '<div dir="auto">' + (m.x ? '<i>' + e(T.del) + '</i>' : m.at.filter(function (a) { return a.q; }).map(function (a) { return '<blockquote dir="auto">' + (a.n ? '<b>' + e(a.n) + '</b> ' : '') + e(a.q) + '</blockquote>'; }).join('') + m.b + (m.im ? '<p class="mi-mu" dir="auto">' + e(T.img) + '</p>' : '') + m.at.filter(function (a) { return !a.q; }).map(function (a) { return a.u ? '<a class="tm-a" target="_blank" rel="noopener noreferrer" href="' + e(a.u) + '"><bdi>' + e(a.n) + '</bdi></a>' : '<span class="tm-a"><bdi>' + e(a.n) + '</bdi></span>'; }).join('')) + '</div><small>' + e(m.t) + (m.e && !m.x ? ' · ' + e(T.ed) : '') + '</small></article>';
  }
  var ms = [];
  function thread() { M.innerHTML = (older ? '<div class="mi-more"><button type="button" class="btn-ghost" data-old>' + e(T.old) + '</button></div>' : '') + (ms.length ? ms.map(function (m, i) { return bub(m, ms[i - 1]); }).join('') : '<div class="ds-state"><div class="ds-state-text">' + e(T.empty) + '</div></div>'); M.querySelectorAll('a').forEach(function (a) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }); }
  function chat(quiet) {
    var s = ++cs, id = cur.id, low = M.scrollHeight - M.scrollTop - M.clientHeight < 60; if (!quiet) { ms = []; older = ''; M.innerHTML = SK; }
    return get({ ajax: 'chat', id: id }).then(function (j) {
      if (s !== cs || !cur || cur.id !== id) return; if (!j.ok) { if (quiet) say(j.error || T.err, 'error'); else fail(M, j.error || T.err, function () { chat(); }); return; }
      if (quiet && ms.length) { var k = {}; j.items.forEach(function (m) { k[m.id] = 1; }); var o = ms.filter(function (m) { return !k[m.id]; }), gap = o.length === ms.length; if (gap) { ms = j.items; older = j.next; } else ms = o.concat(j.items); } else { ms = j.items; older = j.next; }
      var y = M.scrollTop; thread(); M.scrollTop = !quiet || low ? M.scrollHeight : y;
    });
  }
  function open(id) {
    var c = all.filter(function (x) { return x.id === id; })[0]; if (!c || busy) return; if (cur) drafts[cur.id] = TA.value; cur = c; Z.hidden = true; V.hidden = false; B.classList.add('on');
    var h = V.querySelector('h2'), a = V.querySelector('header a'); h.textContent = c.n; a.hidden = !c.l; if (c.l) a.href = c.l; TA.value = drafts[id] || ''; X.hidden = true; paint(); h.focus({ preventScroll: true }); chat();
  }
  I.addEventListener('click', function (ev) { var r = ev.target.closest('[data-id]'), m = ev.target.closest('[data-more]'); if (r) open(r.dataset.id); if (m) { m.disabled = true; list(next); } });
  M.addEventListener('click', function (ev) { var b = ev.target.closest('[data-old]'); if (!b) return; b.disabled = true; var id = cur.id, s = cs; get({ ajax: 'chat', id: id, skip: older }).then(function (j) { if (s !== cs || cur.id !== id) return; if (!j.ok) { b.disabled = false; return say(j.error || T.err, 'error'); } var h = M.scrollHeight; older = j.next; ms = j.items.concat(ms); thread(); M.scrollTop = M.scrollHeight - h; }); });
  $('.tm-b').onclick = function () { B.classList.remove('on'); var r = I.querySelector('[aria-current]'); if (r) r.focus(); };
  S.addEventListener('input', paint);
  W.querySelectorAll('[data-k]').forEach(function (b) { b.onclick = function () { kind = b.dataset.k; W.querySelectorAll('[data-k]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); paint(); }; });
  function rnd() { var a = new Uint8Array(12); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  F.addEventListener('submit', function (ev) {
    ev.preventDefault(); ev.stopPropagation(); var t = TA.value.trim(); if (busy || !cur || !t) return TA.focus(); busy = true; GO.disabled = true; TA.readOnly = true; X.hidden = true; var c = cur;
    post({ action: 'send', id: c.id, text: t, nonce: rnd() }).then(function (j) {
      busy = false; GO.disabled = false; TA.readOnly = false; if (!j.ok) { X.textContent = j.error || T.err; X.hidden = false; return; }
      TA.value = ''; delete drafts[c.id]; if (j.m) { ms.push(j.m); thread(); M.scrollTop = M.scrollHeight; c.p = t.replace(/\s+/g, ' ').slice(0, 160); c.w = T.you; c.u = false; c.d = j.m.d; c.t = j.m.t; all = [c].concat(all.filter(function (x) { return x !== c; })); paint(); } TA.focus();
    });
  });
  TA.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); F.requestSubmit(); } });
  function again() { list(); if (cur && !busy) chat(true); }
  document.querySelector('[data-tm-re]').onclick = again;
  document.addEventListener('visibilitychange', function () { if (!document.hidden && at && Date.now() - at > 60000) again(); });
  document.querySelector('[data-tm-off]').onclick = function () { ask(T.offq, { danger: true, ok: T.offb }).then(function (ok) { if (ok) post({ action: 'off' }).then(function (j) { if (j.ok) location.href = W.dataset.u; else say(j.error || T.err, 'error'); }); }); };
  addEventListener('beforeunload', function (ev) { if (busy || TA.value.trim()) { ev.preventDefault(); ev.returnValue = ''; } });
  list();
})();
