/* «بريدي»: قائمة الوارد وفتح الرسالة في إطار معزول */
(function () {
  var W = document.getElementById('mi'); if (!W) return;
  var T = JSON.parse(document.getElementById('mi-t').textContent), L = W.querySelector('.mi-list'), N = W.querySelector('.mi-n'), D = W.querySelector('dialog'), K = W.querySelector('.mi-cmp'), F = K.querySelector('form'), E = F.querySelector('.mi-er'), GO = F.querySelector('.mi-in>button'), H = D.querySelector('h2'), I = D.querySelector('.mi-in');
  var r = 'today', box = W.dataset.box, seq = 0, oseq = 0, days = '';
  function e(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function get(q) {
    var u = new URL(W.dataset.u, location.href); q.box = box; for (var k in q) u.searchParams.set(k, q[k]);
    return fetch(u, { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(function (x) { return x.text(); }).then(function (t) { var j; try { j = JSON.parse(t); } catch (x) { throw new Error(T.err); } if (j.error) throw new Error(j.error); return j; }, function () { throw new Error(T.err); });
  }
  function fail(el, m, fn) { el.innerHTML = '<div class="ds-state" role="alert"><div class="ds-state-text">' + e(m) + '</div><button type="button" class="btn-ghost mt-3">' + e(T.retry) + '</button></div>'; el.querySelector('button').onclick = fn; }
  function row(m) {
    var h = ''; if (r === 'week' && m.d !== days) { days = m.d; h = '<h3 class="mi-day">' + e(m.d) + '</h3>'; }
    return h + '<button type="button" class="mi-row' + (m.u ? ' un' : '') + '" data-id="' + e(m.id) + '"><span class="mi-top"><b dir="auto">' + e(m.f.n) + '</b>' + (m.u ? '<i class="mi-dot"><span class="sr-only">' + e(T.unread) + '</span></i>' : '') + '<time>' + e(m.t) + '</time></span><span class="mi-s" dir="auto">' + e(m.s || T.nosub) + '</span><span class="mi-p" dir="auto">' + e(m.p) + '</span>' + (m.a ? '<span class="mi-a">' + e(T.att) + '</span>' : '') + '</button>';
  }
  function load(skip) {
    var s = ++seq; L.setAttribute('aria-busy', 'true');
    if (!skip) { days = ''; N.textContent = ''; L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; }
    get({ ajax: 'list', r: r, skip: skip || 0 }).then(function (j) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false'); if (!skip) L.innerHTML = ''; else { var o = L.querySelector('.mi-more'); if (o) o.remove(); }
      N.textContent = T.count.replace('%s', j.total);
      if (!skip && !j.items.length) { L.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + e(T.none) + '</div></div>'; return; }
      L.insertAdjacentHTML('beforeend', j.items.map(row).join(''));
      if (j.next) { L.insertAdjacentHTML('beforeend', '<div class="mi-more"><button type="button" class="btn-ghost">' + e(T.more) + '</button></div>'); L.querySelector('.mi-more button').onclick = function () { this.disabled = true; load(j.next); }; }
    }).catch(function (x) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false');
      var o = L.querySelector('.mi-more'); fail(skip && o ? o : L, x.message, function () { load(skip); });
    });
  }
  function ppl(l, a) { return a.length ? '<p><span>' + e(l) + ':</span> ' + a.map(function (x) { return '<bdi title="' + e(x.e) + '">' + e(x.n) + '</bdi>'; }).join(', ') + '</p>' : ''; }
  function frame(b, img) {
    var f = I.querySelector('iframe');
    // بلا سكربتات ولا اتصال بالخارج، والروابط تفتح في تبويب جديد
    f.srcdoc = '<!doctype html><html dir="auto"><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:' + (img ? ' https:' : '') + '"><meta name="referrer" content="no-referrer"><base target="_blank"><style>body{font:15px/1.6 system-ui,sans-serif;margin:14px;color:#111;background:#fff;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style></head><body>' + b + '</body></html>';
  }
  function open(id) {
    var s = ++oseq; H.textContent = ''; I.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div>'; if (!D.open) D.showModal();
    get({ ajax: 'open', id: id }).then(function (m) {
      if (s !== oseq || !D.open) return; H.textContent = m.s || T.nosub; H.dir = 'auto';
      var ext = /\bsrcset\s*=|(<img\b[^>]*\bsrc\s*=\s*["']?\s*(https?:)?\/\/)|url\(\s*["']?(https?:)?\/\//i.test(m.b);
      I.innerHTML = '<div class="mi-meta"><p><b dir="auto">' + e(m.f.n) + '</b> <bdi dir="ltr">' + e(m.f.e) + '</bdi></p><p><time>' + e(m.d) + '</time></p>' + ppl(T.to, m.to) + ppl(T.cc, m.cc) + '</div>' +
        (m.at.length ? '<div class="mi-at"><b>' + e(T.att) + '</b>' + m.at.map(function (a) { return '<span><bdi>' + e(a.n) + '</bdi> · ' + a.k + ' ' + e(T.kb) + '</span>'; }).join('') + '</div>' : '') +
        (ext ? '<div class="mi-img"><span>' + e(T.img) + '</span><button type="button" class="btn-ghost">' + e(T.show) + '</button></div>' : '') +
        '<iframe sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="' + e(T.body) + '"></iframe>' + (m.w ? '<p class="mi-w"><a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="' + e(m.w) + '">' + e(T.outlook) + '</a></p>' : '');
      I.querySelector('.mi-meta').insertAdjacentHTML('afterend', '<div class="mi-act"><button type="button" class="btn-primary" data-re="0">' + e(T.reply) + '</button>' + (m.to.length + m.cc.length > 1 ? '<button type="button" class="btn-ghost" data-re="1">' + e(T.all) + '</button>' : '') + '</div>');
      I.querySelectorAll('[data-re]').forEach(function (b) { b.onclick = function () { var a = b.dataset.re === '1'; D.close(); compose({ re: id, all: a, title: a ? T.reall : T.re.replace('%s', function () { return m.f.n; }) }); }; });
      frame(m.b, false); var g = I.querySelector('.mi-img button'); if (g) g.onclick = function () { frame(m.b, true); I.querySelector('.mi-img').remove(); };
    }).catch(function (x) { if (s === oseq) fail(I, x.message, function () { open(id); }); });
  }
  // كتابة رسالة أو رد
  var cur = {}, nonce = '', busy = false;
  function err(m) { E.textContent = m || ''; E.hidden = !m; }
  function rnd() { var a = new Uint8Array(12); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  function dirty() { return ['to', 'cc', 'subject', 'body'].some(function (k) { return F.elements[k].value.trim(); }) || F.elements['att[]'].files.length; }
  function compose(o) { cur = o; nonce = rnd(); F.reset(); err(); K.querySelector('h2').textContent = o.title || T.new; K.querySelector('.mi-new').hidden = !!o.re; K.showModal(); F.elements[o.re ? 'body' : 'to'].focus(); }
  function shut() { if (busy) return; if (!dirty()) return K.close(); (window.fxAsk ? fxAsk(T.drop) : Promise.resolve(confirm(T.drop))).then(function (ok) { if (ok) K.close(); }); }
  F.addEventListener('submit', function (ev) {
    ev.preventDefault(); ev.stopPropagation(); if (busy) return; err();
    var n = 0, fs = F.elements['att[]'].files; for (var i = 0; i < fs.length; i++) n += fs[i].size; if (n > 3145728) return err(T.big);
    var d = new FormData(F); d.append('action', 'send'); d.append('box', box); d.append('nonce', nonce); if (cur.re) { d.append('re', cur.re); if (cur.all) d.append('all', '1'); }
    busy = true; GO.disabled = true; GO.textContent = T.sending;
    fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.text(); }).then(function (t) { var j; try { j = JSON.parse(t); } catch (x) { throw 0; } return j; }).catch(function () { return { error: T.unsure }; }).then(function (j) {
      busy = false; GO.disabled = false; GO.textContent = T.send; if (!j.ok) { if (j.maybe) nonce = rnd(); /* حُذّر المستخدم: ضغطه من جديد إرسال مقصود */ return err(j.error || T.err); }
      K.close(); if (window.fxToast) fxToast(T.sent, 'success'); else N.textContent = T.sent;
    });
  });
  K.querySelector('[data-cx]').onclick = shut; K.addEventListener('cancel', function (ev) { ev.preventDefault(); shut(); });
  document.querySelector('[data-mi-new]').onclick = function () { compose({}); };
  L.addEventListener('click', function (ev) { var b = ev.target.closest('.mi-row'); if (b) open(b.dataset.id); });
  D.querySelector('[data-x]').onclick = function () { D.close(); };
  D.addEventListener('click', function (ev) { if (ev.target === D) D.close(); });
  D.addEventListener('close', function () { oseq++; H.textContent = ''; I.innerHTML = ''; });
  W.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { r = b.dataset.r; W.querySelectorAll('[data-r]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); load(0); }; });
  var bx = W.querySelector('.mi-box'); if (bx) bx.onchange = function () { box = bx.value; var u = new URL(location.href); u.searchParams.set('box', box); location.href = u; };
  document.querySelector('[data-mi-re]').onclick = function () { load(0); };
  load(0);
})();
