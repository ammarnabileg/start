/* «بريدي»: قائمة الوارد وفتح الرسالة في إطار معزول */
(function () {
  var W = document.getElementById('mi'); if (!W) return;
  var T = JSON.parse(document.getElementById('mi-t').textContent), L = W.querySelector('.mi-list'), N = W.querySelector('.mi-n'), D = W.querySelector('dialog'), K = W.querySelector('.mi-cmp'), F = K.querySelector('form'), E = F.querySelector('.mi-er'), GO = F.querySelector('footer .btn-primary'), H = D.querySelector('h2'), I = D.querySelector('.mi-in');
  var r = 'today', box = W.dataset.box, seq = 0, oseq = 0, days = '';
  function e(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function get(q) {
    var u = new URL(W.dataset.u, location.href); q.box = box; for (var k in q) u.searchParams.set(k, q[k]);
    return fetch(u, { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(function (x) { return x.text(); }).then(function (t) { var j; try { j = JSON.parse(t); } catch (x) { throw new Error(T.err); } if (j.error) throw new Error(j.error); return j; }, function () { throw new Error(T.err); });
  }
  function fail(el, m, fn) { el.innerHTML = '<div class="ds-state" role="alert"><div class="ds-state-text">' + e(m) + '</div><button type="button" class="btn-ghost mt-3">' + e(T.retry) + '</button></div>'; el.querySelector('button').onclick = fn; }
  function row(m) {
    var h = ''; if (r === 'week' && m.d !== days) { days = m.d; h = '<h3 class="mi-day">' + e(m.d) + '</h3>'; }
    return h + '<button type="button" class="mi-row' + (m.u ? ' un' : '') + '" data-ck="' + m.ck + '" data-id="' + e(m.id) + '"><span class="mi-top"><b dir="auto">' + e(m.f.n) + '</b>' + (m.u ? '<i class="mi-dot"><span class="sr-only">' + e(T.unread) + '</span></i>' : '') + '<time>' + e(m.t) + '</time></span><span class="mi-s" dir="auto">' + e(m.s || T.nosub) + '</span><span class="mi-p" dir="auto">' + e(m.p) + '</span>' + (m.a ? '<span class="mi-a">' + e(T.att) + '</span>' : '') + (m.nc ? '<span class="mi-a" data-nc="' + m.ck + '">' + e(T.nn.replace('%s', m.nc)) + '</span>' : '') + '</button>';
  }
  function press(b) { W.querySelectorAll('[data-r],[data-f]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
  // متابعات: مراجعة واحدة لكل القوائم
  var fv = '', fd = null;
  function follow() {
    var s = ++seq; N.textContent = ''; L.setAttribute('aria-busy', 'true');
    if (fd) return paint();
    L.innerHTML = '<p class="mf-h" role="status">' + e(T.fl) + '</p><div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>';
    get({ ajax: 'follow' }).then(function (j) { fd = j; if (s === seq) paint(); }).catch(function (x) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); fail(L, x.message, follow); });
  }
  function paint() {
    var H = { quote: [T.fq, T.fq0], gone: [T.fv, T.fv0], miss: [T.fm1, T.fm0], due: [T.fd1, T.fd0], offer: [T.co1, T.co0] }[fv], l = fd[fv], n = fd.n[fv]; L.setAttribute('aria-busy', 'false'); N.textContent = T.fn.replace('%s', n);
    L.innerHTML = (l.length ? '<p class="mf-h">' + e(H[0]) + (n > l.length ? ' ' + e(T.f100) : '') + '</p>' : '<div class="ds-state"><div class="ds-state-text">' + e(H[1]) + '</div></div>') + l.map(function (x, i) {
      return '<article class="mf" data-i="' + i + '"><div class="mi-top">' + (fv === 'offer' ? '<input type="checkbox" data-c aria-label="' + e(T.cp.replace('%s', function () { return x.n; })) + '">' : '') + '<b dir="auto">' + e(x.n) + '</b>' + (x.more > 0 ? '<small>' + e(T.fm.replace('%s', x.more)) + '</small>' : '') + (x.lead ? '<a class="mi-a" href="' + e(x.lead.u) + '"><bdi>' + e(T.fc.replace('%s', function () { return x.lead.n; })) + '</bdi></a>' : '') + '<time' + (x.hot ? ' class="mf-hot"' : '') + '>' + e(x.ago) + '</time></div><span class="mi-s" dir="auto">' + e(x.s) + '</span><span class="mi-p"><bdi dir="ltr">' + e(x.e) + '</bdi> · ' + e(x.x) + '</span><div class="mi-ln">' + (x.pre ? '<button type="button" class="btn-primary" data-w>' + e(fv === 'miss' ? T.fr : T.fw) + '</button>' : '') + (x.id ? '<button type="button" class="btn-ghost" data-o>' + e(T.fo) + '</button>' : '') + '<button type="button" class="btn-ghost" data-s>' + e(T.fs) + '</button></div></article>'; }).join('') + '<p class="mf-h mf-e">' + e(fd.foot) + '</p>';
    if (fv === 'gone' && fd.aud.length) L.insertAdjacentHTML('afterbegin', '<div class="mf-c"><button type="button" class="btn-ghost" data-au>' + e(T.au.replace('%s', fd.aud.length)) + '</button></div>');
    if (fv === 'offer' && l.length) { L.insertAdjacentHTML('afterbegin', '<div class="mf-c"><div class="mi-ln"><button type="button" class="btn-primary" data-k disabled>' + e(T.cb) + '</button><span role="status"></span></div><div class="mf-r" tabindex="-1"></div></div>'); picks(); }
  }
  // مقارنة عروض الموردين المحددة
  function picks() { var n = L.querySelectorAll('.mf:not(.off) [data-c]:checked').length, k = L.querySelector('[data-k]'); if (!k) return n; k.disabled = n < 2 || n > 8 || k.dataset.busy === '1'; L.querySelector('.mf-c [role=status]').textContent = T.cs.replace('%s', n); return n; }
  L.addEventListener('change', function (ev) { if (ev.target.matches('[data-c]')) picks(); });
  function compare(k) {
    var R = L.querySelector('.mf-r'), ids = [].map.call(L.querySelectorAll('.mf:not(.off) [data-c]:checked'), function (c) { return fd.offer[+c.closest('.mf').dataset.i].id; }); k.dataset.busy = '1'; k.disabled = true; R.innerHTML = '<p role="status">' + e(T.cl) + '</p><div class="mi-sk"></div>';
    post({ action: 'cmp', ids: JSON.stringify(ids) }).then(function (j) { if (!R.isConnected) return; k.dataset.busy = ''; picks(); if (!j.ok) { R.innerHTML = '<p class="mi-er" role="alert">' + e(j.error || T.err) + '</p>'; return; }
      var H = T.ch, no = '<span class="mi-mu">' + e(T.cno) + '</span>';
      R.innerHTML = '<table><thead><tr>' + H.map(function (h) { return '<th scope="col">' + e(h) + '</th>'; }).join('') + '</tr></thead><tbody>' + j.rows.map(function (x) { return '<tr><td data-l="' + e(H[0]) + '"><b dir="auto">' + e(x.n) + '</b></td><td data-l="' + e(H[1]) + '">' + (x.amt ? '<b><bdi dir="ltr">' + e(x.amt) + '</bdi></b>' + (x.low ? ' <span class="badge">' + e(T.clo) + '</span>' : '') : '<span class="mi-mu">' + e(x.why) + '</span>') + '</td><td data-l="' + e(H[2]) + '">' + (x.lead ? '<bdi>' + e(x.lead) + '</bdi>' + (x.fast ? ' <span class="badge">' + e(T.cfa) + '</span>' : '') : no) + '</td><td data-l="' + e(H[3]) + '">' + (x.valid ? '<bdi>' + e(x.valid) + '</bdi>' : no) + '</td><td data-l="' + e(H[4]) + '"><button type="button" class="btn-ghost" data-co="' + e(x.id) + '"><bdi>' + e(x.file || T.fo) + '</bdi></button></td></tr>'; }).join('') + '</tbody></table><p class="mi-mu">' + (j.mix ? e(T.cmx) + ' ' : '') + e(T.cnt) + '</p>'; R.focus(); });
  }
  L.addEventListener('click', function (ev) {
    var kb = ev.target.closest('[data-k]'), cob = ev.target.closest('[data-co]'); if (kb) return compare(kb); if (ev.target.closest('[data-au]')) { var q = T.auq.replace('%s', fd.aud.length), go = fd.aud.join('\n'); return void (window.fxAsk ? fxAsk(q, { ok: T.auo }) : Promise.resolve(confirm(q))).then(function (ok) { if (!ok) return; try { sessionStorage.setItem('mail_aud', T.ws + '|' + go); } catch (x) { return say(T.err, 'error'); } location.href = T.auu; }); } if (cob) return open(cob.dataset.co);
    var a = ev.target.closest('.mf'), b = ev.target.closest('button'); if (!a || !b) return; var x = fd[fv][+a.dataset.i], v = fv;
    if (b.matches('[data-w]')) return compose({ pre: x.pre }); if (b.matches('[data-o]')) return open(x.id);
    var on = b.matches('[data-s]'); b.disabled = true;
    post({ action: 'skip', k: x.k, on: on ? 1 : 0 }).then(function (j) { b.disabled = false; if (!j.ok) { if (window.fxToast) fxToast(j.error || T.err, 'error'); return; } fd.n[v] += on ? -1 : 1; if (fv === v) N.textContent = T.fn.replace('%s', fd.n[v]); if (!on) { a.classList.remove('off'); a.querySelector('.mf-u').remove(); a.querySelector('[data-s]').focus(); picks(); return; } a.classList.add('off'); a.insertAdjacentHTML('beforeend', '<div class="mi-ln mf-u" role="status"><span>' + e(T.fu) + '</span><button type="button" class="btn-ghost" data-z>' + e(T.fun) + '</button></div>'); a.querySelector('[data-z]').focus(); picks(); });
  });
  W.querySelectorAll('[data-f]').forEach(function (b) { b.onclick = function () { fv = b.dataset.f; press(b); follow(); }; });
  function load(skip) {
    var s = ++seq; L.setAttribute('aria-busy', 'true');
    if (!skip) { days = ''; N.textContent = ''; L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; }
    get({ ajax: 'list', r: r, skip: skip || 0 }).then(function (j) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false'); if (!skip) L.innerHTML = ''; else { var o = L.querySelector('.mi-more'); if (o) o.remove(); }
      N.textContent = T.count.replace('%s', j.total);
      if (!skip && !j.items.length) { L.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + e(T.none) + '</div></div>'; return; }
      j.items.forEach(function (x) { if (x.f.e) seen[x.f.e.toLowerCase()] = x.f.n; });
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
      I.innerHTML = '<div class="mi-meta"><p><b dir="auto">' + e(m.f.n) + '</b> <bdi dir="ltr">' + e(m.f.e) + '</bdi></p><p><time><bdi dir="ltr">' + e(m.d) + '</bdi></time></p>' + ppl(T.to, m.to) + ppl(T.cc, m.cc) + '</div>' +
        (m.at.length ? '<div class="mi-at"><b>' + e(T.att) + '</b>' + m.at.map(function (a) { return '<span><bdi>' + e(a.n) + '</bdi> · ' + a.k + ' ' + e(T.kb) + '</span>'; }).join('') + '</div>' : '') +
        (ext ? '<div class="mi-img"><span>' + e(T.img) + '</span><button type="button" class="btn-ghost">' + e(T.show) + '</button></div>' : '') +
        '<iframe sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="' + e(T.body) + '"></iframe>' + (m.w ? '<p class="mi-w"><a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="' + e(m.w) + '">' + e(T.outlook) + '</a></p>' : '');
      I.querySelector('.mi-meta').insertAdjacentHTML('afterend', '<div class="mi-act">' + (m.me ? '' : '<button type="button" class="btn-primary" data-re="0">' + e(T.reply) + '</button>') + (!m.me && m.to.length + m.cc.length > 1 ? '<button type="button" class="btn-ghost" data-re="1">' + e(T.all) + '</button>' : '') + '<button type="button" class="btn-ghost" data-re="2">' + e(T.fwd) + '</button></div>');
      I.querySelectorAll('[data-re]').forEach(function (b) { b.onclick = function () { if (busy || unT) return say(T.wt); var a = b.dataset.re === '1'; D.close(); if (b.dataset.re === '2') return compose({ re: id, fwd: 1, title: T.fwt.replace('%s', function () { return m.s || T.nosub; }) }); compose({ re: id, all: a, title: a ? T.reall : T.re.replace('%s', function () { return m.f.n; }) }); }; });
      side(m); frame(m.b, false); var g = I.querySelector('.mi-img button'); if (g) g.onclick = function () { frame(m.b, true); I.querySelector('.mi-img').remove(); };
    }).catch(function (x) { if (s === oseq) fail(I, x.message, function () { open(id); }); });
  }
  function post(d) { var f = new FormData(); d.box = box; for (var k in d) f.append(k, d[k]); return fetch(W.dataset.u, { method: 'POST', body: f, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }); }
  function say(m, k) { if (window.fxToast) fxToast(m, k || 'success'); else N.textContent = m; }
  // ملف العميل والملاحظات بجانب الرسالة
  function side(m) {
    var c = document.createElement('div'); c.className = 'mi-side'; c.innerHTML = '<section class="mi-ld"></section><section class="mi-nt"></section>'; var fr = I.querySelector('iframe'), two = document.createElement('div'); two.className = 'mi-two'; fr.parentNode.insertBefore(two, fr); two.appendChild(fr); two.appendChild(c);
    var A = c.firstChild, B = c.lastChild;
    function lead(l) {
      if (!l && (m.v || !m.sig)) { A.remove(); return; }
      if (l && l.locked) { A.innerHTML = '<h3>' + e(T.lt) + '</h3><p class="mi-mu">' + e(T.ll) + '</p>'; return; }
      if (!l) { A.innerHTML = '<h3>' + e(T.lt) + '</h3><p class="mi-mu">' + e(T.ln) + '</p><button type="button" class="btn-ghost" data-la>' + e(T.la) + '</button>'; A.querySelector('[data-la]').onclick = add; return; }
      var w = l.ph.replace(/\D/g, '');
      A.innerHTML = '<h3>' + e(T.lt) + '</h3><p class="mi-nm"><b dir="auto">' + e(l.n) + '</b><span class="badge">' + e(l.st) + '</span></p>' + (l.c ? '<p class="mi-mu" dir="auto">' + e(l.c) + '</p>' : '') + (l.o ? '<p class="mi-mu">' + e(T.lw) + ': <bdi>' + e(l.o) + '</bdi></p>' : '') + (l.nx ? '<p class="mi-mu">' + e(T.lx) + ': ' + e(l.nx) + '</p>' : '') +
        (l.dl.length ? '<h4>' + e(T.ld) + '</h4><ul>' + l.dl.map(function (d) { return '<li><span dir="auto">' + e(d.t) + '</span><small>' + e([d.v, d.s].filter(Boolean).join(' · ')) + '</small></li>'; }).join('') + '</ul>' : '') +
        (l.a.length ? '<h4>' + e(T.lh) + '</h4><ul>' + l.a.map(function (a) { return '<li><span dir="auto">' + e([a.k, a.b].filter(Boolean).join(': ')) + '</span><small>' + e(a.d) + '</small></li>'; }).join('') + '</ul>' : '') +
        '<p class="mi-ln"><a class="btn-ghost" href="' + e(l.u) + '">' + e(T.lo) + '</a>' + (w.length > 7 ? '<a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="https://wa.me/' + w + '">' + e(T.wa) + '</a>' : '') + '</p>';
    }
    // المرسل من مورد أو موزع: يُضاف إلى أشخاص شركته لا إلى العملاء
    function vend(v, note) {
      var V = c.querySelector('.mi-vn'); if (!V) { V = document.createElement('section'); V.className = 'mi-vn'; c.insertBefore(V, c.firstChild); } var p = v.c;
      V.innerHTML = '<h3>' + e(T.vt) + '</h3><p class="mi-nm"><b dir="auto">' + e(v.n) + '</b><span class="badge">' + e(v.r) + '</span></p><p class="mi-mu">' + e(T.vh) + '</p>' + (p ? '<p><b dir="auto">' + e(p.n) + '</b>' + (p.t ? ' · <bdi>' + e(p.t) + '</bdi>' : '') + (p.p ? ' · <bdi dir="ltr">' + e(p.p) + '</bdi>' : '') + '</p>' : '') + '<p class="mi-mu" role="status">' + e(note || (p ? T.vk2 : T.v0)) + '</p><p class="mi-ln">' + (v.new ? '<button type="button" class="btn-ghost" data-va>' + e(p ? T.vf : T.va) + '</button>' : '') + '<a class="btn-ghost" href="' + e(v.u) + '">' + e(T.vo) + '</a></p>';
      var b = V.querySelector('[data-va]'); if (b) b.onclick = function () { add(V, v); };
    }
    function add(V, v) {
      if (!V || !V.nodeType) V = null; var A = V || c.querySelector('.mi-ld');
      A.innerHTML = '<h3>' + e(V ? T.va : T.la) + '</h3><p class="mi-mu">' + e(T.ls) + '</p><form data-no-ajax novalidate>' + Object.keys(T.f).filter(function (k) { return !V || k !== 'company'; }).map(function (k) { return '<label class="block"><span class="label">' + e(T.f[k]) + '</span><input class="input" name="' + k + '" maxlength="190" dir="' + (k === 'email' || k === 'phone' ? 'ltr' : 'auto') + '"' + (k === 'email' ? ' readonly' : '') + ' value="' + e(m.sig[k]) + '"></label>'; }).join('') + '<p class="mi-er" role="alert" hidden></p><p class="mi-ln"><button class="btn-primary">' + e(V ? T.vs : T.lv) + '</button><button type="button" class="btn-ghost">' + e(T.cancel) + '</button></p></form>';
      var f = A.querySelector('form'), g = f.querySelector('.btn-primary'), x = f.querySelector('.mi-er'); f.elements.name.focus(); f.querySelector('.btn-ghost').onclick = function () { V ? vend(v) : lead(null); };
      f.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (g.disabled) return; g.disabled = true; x.hidden = true; var d = { action: V ? 'vc_add' : 'lead_add' }; Object.keys(T.f).forEach(function (k) { if (f.elements[k]) d[k] = f.elements[k].value; });
        post(d).then(function (j) { g.disabled = false; if (!j.ok) { x.textContent = j.error || T.err; x.hidden = false; return; } if (V) { vend(j.v); return say(T.vk); } lead(j.lead); say(j.merged ? T.lm : T.lok); }); };
    }
    function notes(l, keep) {
      B.innerHTML = '<h3>' + e(T.nt) + '</h3><p class="mi-mu">' + e(T.nd) + '</p>' + (l.length ? '<ul>' + l.map(function (n) { return '<li><span dir="auto">' + e(n.b) + '</span><small><bdi>' + e(n.n) + '</bdi> · <bdi dir="ltr">' + e(n.d) + '</bdi>' + (n.del ? ' <button type="button" data-nx="' + n.id + '" aria-label="' + e(T.nx) + '">' + e(T.nx) + '</button>' : '') + '</small></li>'; }).join('') + '</ul>' : '') +
        '<form data-no-ajax><textarea class="input" name="body" rows="2" maxlength="2000" dir="auto" required aria-label="' + e(T.np) + '" placeholder="' + e(T.np) + '"></textarea><p class="mi-er" role="alert" hidden></p><button class="btn-ghost">' + e(T.na) + '</button></form>';
      var f = B.querySelector('form'), g = f.querySelector('button'), x = f.querySelector('.mi-er');
      if (keep) f.elements.body.value = keep;
      function done(j, sent) { if (!j.ok) { x.textContent = j.error || T.err; x.hidden = false; return; } notes(j.notes, sent ? '' : f.elements.body.value); mark(j.notes.length); }
      f.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (g.disabled) return; g.disabled = true; x.hidden = true; post({ action: 'note_add', ck: m.ck, body: f.elements.body.value }).then(function (j) { g.disabled = false; done(j, true); }); };
      B.querySelectorAll('[data-nx]').forEach(function (b) { b.onclick = function () { (window.fxAsk ? fxAsk(T.nq, { danger: true }) : Promise.resolve(confirm(T.nq))).then(function (ok) { if (ok) post({ action: 'note_del', ck: m.ck, id: b.dataset.nx }).then(function (j) { done(j); }); }); }; });
    }
    function mark(n) { L.querySelectorAll('.mi-row').forEach(function (r) { if (r.dataset.ck !== m.ck) return; var b = r.querySelector('[data-nc]'); if (b) b.remove(); if (n) r.insertAdjacentHTML('beforeend', '<span class="mi-a" data-nc="' + m.ck + '">' + e(T.nn.replace('%s', n)) + '</span>'); }); }
    lead(m.lead); if (m.v) { vend(m.v); if (m.v.auto) post({ action: 'vc_add', auto: 1, name: m.sig.name, title: m.sig.title, email: m.sig.email, phone: m.sig.phone }).then(function (j) { if (j.ok && j.did && c.isConnected && !c.querySelector('.mi-vn form')) vend(j.v, T.vka); }); } if (m.ck) notes(m.notes); else B.remove(); if (!c.children.length) { c.remove(); two.classList.remove('mi-two'); }
  }
  // كتابة رسالة أو رد
  var cur = {}, nonce = '', busy = false, fs = [], ch = {}, cb = box, unT = null, svT = null, seen = {}, sgT = null, sq = 0, ED = F.querySelector('.mc-ed'), SU = F.querySelector('#mc-su'), FR = F.querySelector('#mc-from'), SG = F.querySelector('.mc-sug'), SV = F.querySelector('.mc-sv'), OP = F.querySelector('.mc-op'), SB = F.querySelector('.mc-sg'), FI = F.querySelector('footer [type=file]'), AT = F.querySelector('.mc-at'), UN = W.querySelector('.mc-un'), $q = function (x) { return F.querySelector(x); };
  var MX = 3145728, RX = /^[^\s@<>(),;:"\[\]]+@[^\s@<>(),;:"\[\]]+\.[^\s@<>(),;:"\[\]]{2,}$/;
  function err(m) { E.textContent = m || ''; E.hidden = !m; if (m) E.scrollIntoView({ block: 'nearest' }); }
  function ask(m) { return window.fxAsk ? fxAsk(m) : Promise.resolve(confirm(m)); }
  function rnd() { var a = new Uint8Array(12); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  // ---- المستلمون
  function chips(k) { return $q('[data-chips="' + k + '"]'); }
  function show(k, on) { $q('[data-row="' + k + '"]').hidden = !on; var b = F.querySelectorAll('[data-add="' + k + '"]'); b.forEach(function (x) { x.hidden = on; }); }
  function draw(k) { var c = chips(k), i = c.querySelector('input'); c.querySelectorAll('.mc-c').forEach(function (x) { x.remove(); }); ch[k].forEach(function (a) { var s = document.createElement('span'); s.className = 'mc-c' + (RX.test(a) ? '' : ' bad'); s.innerHTML = '<bdi dir="ltr">' + e(a) + '</bdi><button type="button" aria-label="' + e(T.rmv.replace('%s', function () { return a; })) + '">×</button>'; s.querySelector('button').onclick = function () { ch[k] = ch[k].filter(function (y) { return y !== a; }); draw(k); i.focus(); keep(); }; c.insertBefore(s, i); }); }
  function add(k, v) { v.replace(/[^,;،؛\n<]*<([^>]+)>/g, ' $1 ').split(/[\s,;،؛]+/).forEach(function (a) { a = a.trim(); if (a && !ch[k].some(function (y) { return y.toLowerCase() === a.toLowerCase(); })) ch[k].push(a.slice(0, 190)); }); draw(k); }
  function flush() { ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { var i = chips(k).querySelector('input'); if (i.value.trim()) { add(k, i.value); i.value = ''; } }); shutS(); }
  function shutS() { SG.hidden = true; SG.innerHTML = ''; F.querySelectorAll('[role=combobox]').forEach(function (i) { i.setAttribute('aria-expanded', 'false'); i.removeAttribute('aria-activedescendant'); }); }
  function sug(k, i) {
    var v = i.value.trim(), s = ++sq; clearTimeout(sgT); if (v.length < 2) return shutS();
    sgT = setTimeout(function () { get({ ajax: 'people', q: v }).then(function (j) { return j.items; }, function () { return []; }).then(function (l) {
      if (s !== sq || document.activeElement !== i) return; var lo = v.toLowerCase(); Object.keys(seen).forEach(function (x) { if (l.length < 8 && (x + ' ' + seen[x]).toLowerCase().indexOf(lo) >= 0 && !l.some(function (y) { return y.e.toLowerCase() === x; })) l.push({ n: seen[x], e: x, k: '' }); });
      l = l.filter(function (x) { return ch[k].indexOf(x.e) < 0; }); if (!l.length) return shutS();
      SG.innerHTML = l.map(function (x, n) { return '<li role="option" id="mc-o' + n + '" aria-selected="' + (n ? 'false' : 'true') + '" data-e="' + e(x.e) + '"><b dir="auto">' + e(x.n || x.e) + '</b><bdi dir="ltr">' + e(x.e) + '</bdi>' + (x.k ? '<small>' + e(x.k) + '</small>' : '') + '</li>'; }).join('');
      SG.dataset.k = k; var r = chips(k).getBoundingClientRect(), f = F.getBoundingClientRect(); SG.style.top = (r.bottom - f.top + 4) + 'px'; SG.style.insetInlineStart = Math.max(8, document.dir === 'rtl' ? f.right - r.right : r.left - f.left) + 'px'; SG.hidden = false; i.setAttribute('aria-expanded', 'true'); i.setAttribute('aria-activedescendant', 'mc-o0');
    }); }, 220);
  }
  function pickS(li) { var k = SG.dataset.k, i = chips(k).querySelector('input'); sq++; i.value = ''; add(k, li.dataset.e); shutS(); i.focus(); keep(); }
  SG.addEventListener('mousedown', function (ev) { ev.preventDefault(); var li = ev.target.closest('li'); if (li) pickS(li); });
  ['to', 'cc', 'bcc', 'rto'].forEach(function (k) {
    ch[k] = []; var c = chips(k), i = c.querySelector('input'); c.addEventListener('click', function (ev) { if (ev.target === c) i.focus(); });
    i.addEventListener('input', function () { if (/[,;،؛\s]$/.test(i.value)) { sq++; add(k, i.value); i.value = ''; shutS(); } else sug(k, i); keep(); });
    i.addEventListener('paste', function (ev) { var t = (ev.clipboardData || window.clipboardData).getData('text'); if (/@.*[\s,;<]/.test(t)) { ev.preventDefault(); add(k, t); keep(); } });
    i.addEventListener('blur', function () { setTimeout(function () { sq++; if (i.value.trim()) { add(k, i.value); i.value = ''; } if (SG.dataset.k === k) shutS(); }, 120); });
    i.addEventListener('keydown', function (ev) {
      var o = [].slice.call(SG.querySelectorAll('li')), n = o.findIndex(function (x) { return x.getAttribute('aria-selected') === 'true'; });
      if (!SG.hidden && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp')) { ev.preventDefault(); n = (n + (ev.key === 'ArrowDown' ? 1 : o.length - 1)) % o.length; o.forEach(function (x, y) { x.setAttribute('aria-selected', y === n ? 'true' : 'false'); }); i.setAttribute('aria-activedescendant', 'mc-o' + n); o[n].scrollIntoView({ block: 'nearest' }); return; }
      if (!SG.hidden && ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); return shutS(); }
      if ((ev.key === 'Enter' && !ev.ctrlKey && !ev.metaKey) || (ev.key === 'Tab' && !SG.hidden)) { if (!SG.hidden && n >= 0) { ev.preventDefault(); return pickS(o[n]); } if (ev.key === 'Enter') { ev.preventDefault(); sq++; if (i.value.trim()) { add(k, i.value); i.value = ''; keep(); } } return; }
      if (ev.key === 'Backspace' && !i.value && ch[k].length) { ch[k].pop(); draw(k); keep(); }
    });
  });
  F.querySelectorAll('[data-add]').forEach(function (b) { b.onclick = function () { show(b.dataset.add, true); chips(b.dataset.add).querySelector('input').focus(); }; });
  // ---- المحرر
  function own() { var c = ED.cloneNode(true), s = c.querySelector('[data-sigb]'), g = document.createElement('div'); g.innerHTML = safe(T.sig[cb] || ''); if (s && s.textContent.replace(/\s+/g, '') === g.textContent.replace(/\s+/g, '')) s.remove(); /* توقيع لم يُمس لا يُعد نصًا */ return c.textContent.replace(/\u00a0/g, ' ').trim(); }
  function ph() { ED.classList.toggle('mt', !ED.textContent.trim() && !ED.querySelector('li,blockquote,hr')); }
  function sel() { var s = getSelection(); return s.rangeCount && ED.contains(s.anchorNode) ? s.getRangeAt(0).cloneRange() : null; }
  var last = null; function restore() { if (document.activeElement === ED && sel()) return; /* إعادة التحديد تُلغي التنسيق المختار قبل الكتابة */ ED.focus(); if (last) { var s = getSelection(); s.removeAllRanges(); s.addRange(last); } }
  function state() { last = sel() || last; F.querySelectorAll('[data-cmd]').forEach(function (b) { var c = b.dataset.cmd, on = false; if (/^(bold|italic|underline|strikeThrough|insert\w+List)$/.test(c)) try { on = document.queryCommandState(c); } catch (x) {} b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
  document.addEventListener('selectionchange', function () { if (K.open && sel()) state(); });
  function run(c, v) { restore(); try { document.execCommand('styleWithCSS', false, c === 'foreColor'); } catch (x) {} document.execCommand(c, false, v); ph(); state(); keep(); }
  function url(v) { v = (v || '').trim(); if (!v) return ''; if (RX.test(v)) return 'mailto:' + v; if (!/^[a-z]+:/i.test(v)) v = 'https://' + v; return /^(https?:\/\/[^\s"'<>]+\.[^\s"'<>]+|mailto:[^\s"'<>]+)$/i.test(v) ? v : null; }
  F.querySelectorAll('[data-cmd]').forEach(function (b) {
    b.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
    b.onclick = function () { var c = b.dataset.cmd; if (c === 'rtl' || c === 'ltr') { ED.dir = c; ED.focus(); return keep(); } if (c === 'formatBlock') { var q = last && (last.startContainer.closest ? last.startContainer : last.startContainer.parentNode).closest('blockquote'); return q && ED.contains(q) ? run('outdent') : run(c, 'blockquote'); }
      if (c === 'createLink') { var at = last; return fxAsk(T.lnk, { input: 'https://', max: 2000, ltr: 1, ok: T.lka }).then(function (v) { var u = url(v === 'https://' ? '' : v); if (u === '') return; if (!u) return err(T.badl); err(); last = at; ED.focus(); if (last) { var s = getSelection(); s.removeAllRanges(); s.addRange(last); } if (!last || last.collapsed) { document.execCommand('insertHTML', false, '<a href="' + e(u) + '">' + e(u.replace(/^mailto:/, '')) + '</a>'); ph(); return keep(); } run(c, u); }); } run(c); };
  });
  $q('[data-color]').addEventListener('input', function () { run('foreColor', this.value); });
  function plain(el) { el.addEventListener('paste', function (ev) { var d = ev.clipboardData; if (!d) return; var f = [].slice.call(d.files || []); if (f.length && el === ED && !d.getData('text/plain')) { ev.preventDefault(); return files(f); } ev.preventDefault(); document.execCommand('insertText', false, d.getData('text/plain')); }); }
  plain(ED); plain(SB.querySelector('.mc-se')); ED.addEventListener('input', function () { ph(); keep(); }); SU.addEventListener('input', keep);
  // ---- المرفقات
  function sz(n) { return n < 1048576 ? Math.max(1, Math.round(n / 1024)) + ' ' + T.kb : (n / 1048576).toFixed(1) + ' MB'; }
  function sum() { return fs.reduce(function (a, f) { return a + f.size; }, 0); }
  function files(l) { l.forEach(function (f) { if (!fs.some(function (x) { return x.name === f.name && x.size === f.size; })) fs.push(f); }); drawF(); }
  function drawF() { AT.hidden = !fs.length; var u = AT.querySelector('ul'), n = sum(); u.innerHTML = ''; fs.forEach(function (f, i) { var li = document.createElement('li'); li.innerHTML = '<bdi>' + e(f.name) + '</bdi><small>' + e(sz(f.size)) + '</small><button type="button" aria-label="' + e(T.rmv.replace('%s', function () { return f.name; })) + '">×</button>'; li.querySelector('button').onclick = function () { fs.splice(i, 1); drawF(); }; u.appendChild(li); }); var s = AT.querySelector('span'); s.textContent = T.used.replace('%s', (n ? Math.max(0.1, n / 1048576) : 0).toFixed(1)); s.classList.toggle('bad', n > MX); if (n > MX) err(T.big); else if (E.textContent === T.big) err(); }
  $q('[data-file]').onclick = function () { FI.click(); }; FI.onchange = function () { files([].slice.call(FI.files)); FI.value = ''; };
  var dz = $q('.mc-dz'), dn = 0; function hasF(ev) { return ev.dataTransfer && [].indexOf.call(ev.dataTransfer.types, 'Files') >= 0; }
  K.addEventListener('dragenter', function (ev) { if (hasF(ev)) { dn++; dz.hidden = false; } }); K.addEventListener('dragleave', function (ev) { if (hasF(ev) && --dn <= 0) { dn = 0; dz.hidden = true; } }); K.addEventListener('dragover', function (ev) { if (hasF(ev)) ev.preventDefault(); }); K.addEventListener('drop', function (ev) { if (!hasF(ev)) return; ev.preventDefault(); dn = 0; dz.hidden = true; files([].slice.call(ev.dataTransfer.files)); });
  // ---- المسودة: على هذا الجهاز فقط، سبعة أيام
  function dk() { return 'mid|' + T.uid + '|' + T.ws + '|' + (cur.re ? box + '|' + (cur.fwd ? 'f' : 'r') + '|' + cur.re : cur.pre ? 'p' + hx(JSON.stringify(cur.pre)) : 'new'); } // للرسالة الجاهزة مسودتها، فلا تمحو مسودة رسالتك الجديدة
  function hx(s) { var h = 5381; for (var i = 0; i < s.length; i++) h = (h * 33 ^ s.charCodeAt(i)) >>> 0; return h.toString(36) + s.length; }
  function full() { return own() || SU.value.trim() && !cur.re || ['to', 'cc', 'bcc'].some(function (k) { return ch[k].length || chips(k).querySelector('input').value.trim(); }); }
  function drop() { clearTimeout(svT); try { localStorage.removeItem(dk()); } catch (x) {} SV.textContent = ''; }
  function save() { clearTimeout(svT); if (!K.open || window.noDraft) return; try { if (!full()) return drop(); localStorage.setItem(dk(), JSON.stringify({ t: Date.now(), c: ch, s: SU.value, h: ED.innerHTML, b: cb, d: ED.dir, i: $q('[data-imp]').value })); SV.textContent = T.saved; } catch (x) {} }
  function keep() { SV.textContent = ''; clearTimeout(svT); svT = setTimeout(save, 700); }
  try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf('mid|') === 0) { var v = JSON.parse(localStorage.getItem(k) || '{}'); if (!v.t || Date.now() - v.t > 6048e5) localStorage.removeItem(k); } }); } catch (x) {}
  // وسوم المسودة المحفوظة تُنظَّف قبل وضعها في الصفحة
  function safe(h) { var d = new DOMParser().parseFromString(h, 'text/html'), ok = /^(DIV|P|BR|B|STRONG|I|EM|U|S|STRIKE|UL|OL|LI|A|BLOCKQUOTE|SPAN|FONT|HR)$/; [].slice.call(d.body.querySelectorAll('*')).forEach(function (x) { if (!ok.test(x.tagName)) return x.remove(); [].slice.call(x.attributes).forEach(function (a) { if (!/^(style|dir|color|data-sigb)$/.test(a.name) && !(a.name === 'href' && url(a.value))) x.removeAttribute(a.name); }); }); return d.body.innerHTML; }
  function sign() { var o = ED.querySelector('[data-sigb]'); if (o) o.remove(); if (T.sig[cb]) ED.insertAdjacentHTML('beforeend', '<div data-sigb="1">' + safe(T.sig[cb]) + '</div>'); ph(); }
  // ---- الفتح والإغلاق
  function panel(b, el, on) { el.hidden = !on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) el.scrollIntoView({ block: 'nearest' }); }
  function compose(o) {
    if (unT) return; cur = o; nonce = rnd(); F.reset(); err(); fs = []; drawF(); ch = { to: [], cc: [], bcc: [], rto: [] }; ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { chips(k).querySelector('input').value = ''; draw(k); show(k, k === 'to'); }); cb = box; FR.value = box; FR.disabled = !!o.re || FR.options.length < 2; ED.innerHTML = ''; ED.dir = 'auto'; last = null; SV.textContent = '';
    var rp = !!o.re && !o.fwd; var Q = $q('.mc-q'); Q.hidden = !o.re; Q.textContent = o.fwd ? T.qf : T.qr; $q('[data-row=to]').hidden = rp; $q('[data-row=subject]').hidden = !!o.re; F.querySelectorAll('.mc-new').forEach(function (x) { x.hidden = !!o.re; }); panel($q('[data-opt]'), OP, false); panel($q('[data-sig]'), SB, false); GO.textContent = T.send;
    K.querySelector('h2').textContent = o.title || T.new; var d = null; try { d = JSON.parse(localStorage.getItem(dk()) || 'null'); } catch (x) {}
    if (d && d.t && Date.now() - d.t < 6048e5) { ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { ch[k] = ((d.c || {})[k] || []).filter(function (x) { return typeof x === 'string'; }); draw(k); if (ch[k].length && !rp) show(k, true); }); SU.value = d.s || ''; ED.innerHTML = safe(d.h || ''); if (/^(rtl|ltr)$/.test(d.d)) ED.dir = d.d; if (!o.re && T.sig[d.b] !== undefined) { cb = d.b; FR.value = cb; } $q('[data-imp]').value = d.i || ''; SV.textContent = T.back; }
    else { ED.innerHTML = '<div><br></div>'; sign(); }
    if (o.pre && SV.textContent !== T.back) { add('to', o.pre.to || ''); SU.value = o.pre.subject || ''; ED.innerHTML = e(o.pre.body || '').replace(/\n/g, '<br>') + '<br>'; sign(); }
    ph(); K.showModal(); if (rp || (o.pre && ch.to.length)) { ED.focus(); var s = getSelection(), g = document.createRange(); g.setStart(ED, 0); g.collapse(true); s.removeAllRanges(); s.addRange(g); } else chips('to').querySelector('input').focus();
  }
  function shut() { if (busy) return; flush(); if (fs.length) return ask(T.fatt).then(function (ok) { if (ok) { save(); K.close(); } }); save(); K.close(); }
  $q('[data-dis]').onclick = function () { flush(); (full() || fs.length ? ask(T.disc) : Promise.resolve(true)).then(function (ok) { if (ok) { drop(); K.close(); } }); };
  $q('[data-fs]').onclick = function () { var on = K.classList.toggle('mc-big'); this.setAttribute('aria-label', on ? T.small : T.full); this.title = on ? T.small : T.full; };
  $q('[data-opt]').onclick = function () { panel(this, OP, OP.hidden); };
  $q('[data-at]').onchange = function () { GO.textContent = this.value ? T.schb : T.send; };
  FR.onchange = function () { cb = FR.value; if (!SB.hidden) SB.querySelector('.mc-se').innerHTML = safe(T.sig[cb] || ''); sign(); keep(); };
  $q('[data-sig]').onclick = function () { if (SB.hidden) SB.querySelector('.mc-se').innerHTML = safe(T.sig[cb] || ''); panel(this, SB, SB.hidden); if (!SB.hidden) SB.querySelector('.mc-se').focus(); };
  $q('[data-sc]').onclick = function () { panel($q('[data-sig]'), SB, false); };
  $q('[data-ss]').onclick = function () { var b = this, k = cb, d = new FormData(); d.append('action', 'sig'); d.append('box', k); d.append('html', SB.querySelector('.mc-se').innerHTML); b.disabled = true; fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) { b.disabled = false; if (!j.ok) return err(j.error || T.err); err(); T.sig[k] = j.html; if (cb === k) sign(); panel($q('[data-sig]'), SB, false); say(T.ssv); }); };
  // ---- الإرسال: خمس ثوان للتراجع، ثم الطلب الفعلي
  F.addEventListener('submit', function (ev) {
    ev.preventDefault(); ev.stopPropagation(); if (busy || unT) return; err(); flush();
    var rp = cur.re && !cur.fwd, bad = rp ? '' : ['to', 'cc', 'bcc', 'rto'].map(function (k) { return ch[k].filter(function (a) { return !RX.test(a); })[0]; }).filter(Boolean)[0];
    if (bad) return err(T.badm.replace('%s', function () { return bad; })); if (!rp && !ch.to.length) { err(T.noto); return chips('to').querySelector('input').focus(); } if (!cur.re && !SU.value.trim()) { err(T.nosu); return SU.focus(); } if (!own() && !fs.length && !cur.fwd) { err(T.nobo); return ED.focus(); } if (sum() > MX) return err(T.big);
    var at = $q('[data-at]').value; busy = true;
    (!fs.length && !cur.fwd && /مرفق|attach/i.test(own()) ? ask(T.noat) : Promise.resolve(true)).then(function (ok) { busy = false; if (!ok) return; save(); K.close(); var n = 5; UN.hidden = false; (function tick() { UN.querySelector('span').textContent = T.wait.replace('%s', n); if (n-- > 0) unT = setTimeout(tick, 1000); else { unT = null; UN.hidden = true; go(at); } })(); });
  });
  UN.querySelector('button').onclick = function () { clearTimeout(unT); unT = null; UN.hidden = true; K.showModal(); ED.focus(); };
  function go(at) {
    var c = ED.cloneNode(true), d = new FormData(); d.append('action', 'send'); d.append('box', cur.re ? box : cb); d.append('nonce', nonce); if (ED.dir !== 'auto') { var w = document.createElement('div'); w.innerHTML = '<div dir="' + ED.dir + '">' + c.innerHTML + '</div>'; c = w; } d.append('html', c.innerHTML);
    if (cur.re) { d.append('re', cur.re); if (cur.all) d.append('all', '1'); if (cur.fwd) d.append('fwd', '1'); } else { d.append('subject', SU.value); if (at) d.append('at', at); if (ch.rto.length) d.append('rto', ch.rto.join(',')); } if (!cur.re || cur.fwd) ['to', 'cc', 'bcc'].forEach(function (k) { d.append(k, ch[k].join(',')); });
    d.append('imp', $q('[data-imp]').value); if ($q('[data-rr]').checked) d.append('rr', '1'); if ($q('[data-dr]').checked) d.append('dr', '1'); fs.forEach(function (f) { d.append('att[]', f, f.name); });
    busy = true; N.textContent = T.sending;
    fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.text(); }).then(function (t) { var j; try { j = JSON.parse(t); } catch (x) { throw 0; } return j; }).catch(function () { return { error: T.unsure }; }).then(function (j) {
      busy = false; N.textContent = ''; if (!j.ok) { if (j.maybe) nonce = rnd(); /* حُذّر المستخدم: ضغطه من جديد إرسال مقصود */ if (D.open) D.close(); if (!K.open) K.showModal(); return err(j.error || T.err); }
      if (cur.pre && fd) ['quote', 'gone', 'miss', 'due', 'offer'].forEach(function (k) { var n = fd[k].length; fd[k] = fd[k].filter(function (x) { return x.pre !== cur.pre; }); if (fd[k].length < n) { fd.n[k]--; if (fv === k) paint(); } });
      drop(); fs = []; say(at ? T.sch : T.sent);
    });
  }
  addEventListener('beforeunload', function (ev) { if (K.open) { flush(); save(); } if (unT || busy) { ev.preventDefault(); ev.returnValue = ''; } });
  K.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); F.requestSubmit(); } });
  $q('[data-cx]').onclick = shut; K.addEventListener('cancel', function (ev) { if (ev.target !== K) return; ev.preventDefault(); shut(); });
  document.querySelector('[data-mi-new]').onclick = function () { if (busy || unT) return say(T.wt); compose({}); };
  L.addEventListener('click', function (ev) { var b = ev.target.closest('.mi-row'); if (b) open(b.dataset.id); });
  D.querySelector('[data-x]').onclick = function () { D.close(); };
  D.addEventListener('click', function (ev) { if (ev.target === D) D.close(); });
  D.addEventListener('close', function () { oseq++; H.textContent = ''; I.innerHTML = ''; });
  W.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { r = b.dataset.r; fv = ''; press(b); load(0); }; });
  var bx = W.querySelector('.mi-box'); if (bx) bx.onchange = function () { box = bx.value; var u = new URL(location.href); u.searchParams.set('box', box); location.href = u; };
  document.querySelector('[data-mi-re]').onclick = function () { fd = null; if (fv) follow(); else load(0); };
  // ملخص الصباح على واتساب
  (function () {
    var M = W.querySelector('.mv-d'), f = M.querySelector('form'), st = M.querySelector('[data-mvn]'), v = T.mv;
    document.querySelector('[data-mv]').onclick = function () { M.showModal(); }; M.querySelector('[data-x]').onclick = function () { M.close(); };
    function show() { if (st) { var m = v.on ? (T.mvn[v.note] ? T.mvn[v.note] + ' ' : '') + T.mvo.replace('%s', v.left) : T.mvn[v.note] || ''; st.textContent = m; st.hidden = !m; } if (f) { f.querySelector('.btn-primary').textContent = T.mvb[v.on ? 1 : 0]; f.querySelector('[data-mvx]').hidden = !v.on; } }
    show(); if (!f) return; var er = f.querySelector('.mi-er'), P = f.querySelector('.mv-p'), go = f.querySelector('.btn-primary');
    function save(on) { if (go.disabled) return; go.disabled = true; er.hidden = true; var was = v.on; post({ action: 'voice', on: on, mbox: f.elements.mbox.value, hour: f.elements.hour.value, consent: f.elements.consent.checked ? 1 : 0 }).then(function (j) { go.disabled = false; if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return; } v = j.v; if (!on) f.elements.consent.checked = false; show(); say(on ? (was ? T.mvu : T.mvs) : T.mvx); if (on) M.close(); }); }
    f.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); save(1); }; f.querySelector('[data-mvx]').onclick = function () { save(0); };
    f.elements.mbox.onchange = function () { P.hidden = true; };
    f.querySelector('[data-mvp]').onclick = function () { var b = this, u = new URL(W.dataset.u, location.href); u.searchParams.set('ajax', 'voice'); u.searchParams.set('box', f.elements.mbox.value); b.disabled = true; P.hidden = false; P.textContent = T.mvw; fetch(u, { cache: 'no-store' }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) { b.disabled = false; P.textContent = j.error || j.text; }); };
  })();
  load(0);
  // رسالة جاهزة من صفحة أخرى: تأتي بعد # فلا تصل إلى سجلات الخادم، ولا تُرسل إلا بضغطة
  if (location.hash.indexOf('#new=') === 0) { try { var pre = JSON.parse(decodeURIComponent(location.hash.slice(5))); ['to', 'subject', 'body'].forEach(function (k) { pre[k] = typeof pre[k] === 'string' ? pre[k].slice(0, 20000) : ''; }); compose({ pre: pre }); } catch (x) {} history.replaceState(null, '', location.pathname + location.search); }
})();
