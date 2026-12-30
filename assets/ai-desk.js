/* مكتب الوكيل ومشهد الفريق: التحكم والموافقات والتراجع، وحركة الروبوتات وشاشاتها، وإعادة عرض اليوم */
(function () {
  var A = window.ADK, L = window.AIL, F = document.getElementById('ai-workforce'), D = document.getElementById('adk'), B = document.getElementById('adk-b'); if (!A || !L || !D) return;
  var W = A.w, cur = '', RM = matchMedia('(prefers-reduced-motion: reduce)'), rep = null, $ = function (i) { return document.getElementById(i); };
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  function btn(c, x, f) { var b = el('button', c, x); b.type = 'button'; b.onclick = function () { f(b); }; return b; }
  function toast(m, bad) { if (window.fxToast) window.fxToast(m, bad ? 'error' : 'success'); }
  function get(k) { return fetch(A.u + (A.u.indexOf('?') < 0 ? '?' : '&') + 'k=' + k, { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }); }
  function post(o, b) { var f = new FormData(); f.append('_csrf', A.csrf); Object.keys(o).forEach(function (k) { f.append(k, o[k]); }); if (b) b.disabled = true;
    return fetch(A.u, { method: 'POST', body: f, headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).catch(function () { return { ok: 0, msg: W.err }; }).then(function (j) { if (b) b.disabled = false; toast(j.msg || W.err, !j.ok); return j; }); }
  function ask(q, red) { return window.fxAsk ? window.fxAsk(q, { danger: red }) : Promise.resolve(true); }
  function ago(t) { var m = Math.max(0, Math.floor((Date.now() / 1000 - t) / 60)); return m < 1 ? L.w.now : m < 60 ? L.w.m.replace('%s', m) : L.w.h.replace('%s', Math.floor(m / 60)); }

  /* ما تغيّر: الجزء المختلف وحده مظلل */
  function mark(box, x, y, cls) { var i = 0, j = 0; while (i < x.length && x[i] === y[i]) i++; while (j < x.length - i && j < y.length - i && x[x.length - 1 - j] === y[y.length - 1 - j]) j++;
    var e = x.length - j; box.append(x.slice(0, i)); if (e > i) box.appendChild(el('mark', cls, x.slice(i, e))); box.append(x.slice(e)); if (!x) box.appendChild(el('i', '', W.empty)); }
  function diff(rows) { var d = el('details', 'adk-df'); d.appendChild(el('summary', '', W.diff)); rows.forEach(function (r) { var g = el('div', 'g'); g.appendChild(el('b', '', r[0])); [[W.before, r[1], r[2], 'o'], [W.after, r[2], r[1], 'n']].forEach(function (z) { var p = el('div', z[3]); p.appendChild(el('small', '', z[0])); var q = el('p'); q.dir = 'auto'; mark(q, String(z[1] || ''), String(z[2] || ''), z[3]); p.appendChild(q); g.appendChild(p); }); d.appendChild(g); }); return d; }
  function op(r, tag) {
    var c = el('div', 'adk-op'), h = el('div', 'hd'), tx = el('div', 'tx'); tx.appendChild(el('b', '', r.ttl || r.l)); if (r.item) { var it = el('span', 'it', r.item); it.dir = 'auto'; tx.appendChild(it); }
    tx.appendChild(el('small', '', (tag ? (L.names[r.k] || '') + ' · ' : '') + r.s + ' · ' + ago(r.t))); h.appendChild(tx); c.appendChild(h);
    if (r.why) c.appendChild(el('p', 'why', r.why)); if (r.rows) { var dl = el('dl'); r.rows.forEach(function (x) { dl.appendChild(el('dt', '', x[0])); var dd = el('dd', '', x[1]); dd.dir = 'auto'; dl.appendChild(dd); }); c.appendChild(dl); }
    if (r.diff && r.diff.length) c.appendChild(diff(r.diff));
    var f = el('div', 'ft'), go = function (o) { return function (b) { var run = function () { post({ do: o, id: r.id }, b).then(function (j) { load(cur); }); }; if (o === 'undo') ask(W.undoQ).then(function (y) { if (y) run(); }); else if (o === 'yes' && r.red) ask(W.delQ, true).then(function (y) { if (y) run(); }); else run(); }; };
    if (!r.act) c.appendChild(el('p', 'mut', W.hid));
    else if (r.st === 'wait') f.append(btn('btn-primary btn-sm', W.yes, go('yes')), btn('btn-ghost btn-sm', W.no, go('no')));
    else if (r.st === 'fail') f.append(btn('btn-primary btn-sm', W.retry, go('retry')), btn('btn-ghost btn-sm', W.skip, go('skip')));
    else if (r.undo) f.appendChild(btn('btn-ghost btn-sm', W.undo, go('undo')));
    if (r.st === 'undone' || r.st === 'no') h.appendChild(el('span', 'badge', r.st === 'no' ? W.refused : W.undone)); if (f.childNodes.length) c.appendChild(f); return c;
  }
  function sec(t, kids) { var s = el('section'); s.appendChild(el('h3', '', t)); kids.forEach(function (k) { s.appendChild(k); }); return s; }
  function sw(t, h, on, dis, f) { var l = el('label', 'adk-sw'), x = el('span'), i = el('input'); i.type = 'checkbox'; i.setAttribute('role', 'switch'); i.checked = on; i.disabled = dis; x.appendChild(el('b', '', t)); x.appendChild(el('small', '', h)); l.append(x, i); i.onchange = function () { f(i); }; return l; }
  function hours(v, f) { var s = el('select', 'input'); s.appendChild(new Option(W.never, '')); for (var h = 0; h < 24; h++) s.appendChild(new Option((h < 10 ? '0' : '') + h + ':00', h)); s.value = v == null ? '' : String(v); s.onchange = function () { f(s); }; return s; }
  function desk(d) {
    var o = $('adk-o'); o.href = d.url; o.textContent = W.open; o.hidden = false; $('adk-t').textContent = d.name;
    if (d.desc) B.appendChild(el('p', 'mut', d.desc)); if (d.off) B.appendChild(el('p', 'adk-off', W.paused));
    var k = el('div', 'adk-k'); [[d.today, W.today], [d.week, W.week], [d.rate == null ? W.none : d.rate + '%', W.rate], [d.saved || W.none, W.saved]].forEach(function (x) { var c = el('div'); c.append(el('b', typeof x[0] === 'string' && x[0] === W.none ? 'no' : '', typeof x[0] === 'number' ? x[0].toLocaleString('en-US') : x[0]), el('span', '', x[1])); k.appendChild(c); }); B.appendChild(k);
    if (d.tip) { var t = el('div', 'adk-tip'), a = el('a', 'btn-ghost btn-sm', d.tip[2]); a.href = d.tip[1]; var x = el('div'); x.append(el('small', '', W.tip), el('p', '', d.tip[0])); t.append(x, a); B.appendChild(t); }
    if (A.chat) { var f = el('form', 'adk-as'), ta = el('textarea', 'input'); ta.rows = 2; ta.maxLength = 1500; ta.placeholder = W.ph; ta.setAttribute('aria-label', W.assign); var sb = el('button', 'btn-primary', W.send); f.append(ta, sb); f.onsubmit = function (e) { e.preventDefault(); var v = ta.value.trim(); if (!v) { ta.focus(); return; } D.close(); if (!window.CPAsk || !window.CPAsk(d.name + ': ' + v)) toast(W.noai, true); }; ta.onkeydown = function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); f.requestSubmit(); } }; B.appendChild(sec(W.assign, [f])); } else B.appendChild(sec(W.assign, [el('p', 'mut', W.noai)]));
    if (d.wait.length) B.appendChild(sec(W.wait, d.wait.map(function (r) { return op(r); }))); if (d.fail.length) B.appendChild(sec(W.fail, d.fail.map(function (r) { return op(r); })));
    B.appendChild(sec(W.ops, d.ops.length ? d.ops.map(function (r) { return op(r); }) : [el('p', 'mut', W.ops0)]));
    var set = function (o, inv) { return function (i) { post({ do: o, k: d.k, on: (inv ? !i.checked : i.checked) ? 1 : '' }, i).then(function (j) { if (!j.ok) i.checked = !i.checked; else load(d.k); }); }; };
    var pl = el('div', 'adk-sw'), px = el('span'); px.append(el('b', '', W.plan), el('small', '', W.planH)); var hs = hours(d.plan, function (s) { post({ do: 'plan', k: d.k, h: s.value }, s).then(function (j) { if (!j.ok) s.value = d.plan == null ? '' : d.plan; }); }); hs.setAttribute('aria-label', W.plan); pl.append(px, hs);
    var ct = [sw(W.off, W.offH, !d.off, !d.boss, set('off', true)), sw(W.ask, W.askH, d.ask, !d.boss, set('ask')), pl]; if (!d.boss) ct.push(el('p', 'mut', W.boss)); B.appendChild(sec(W.ctl, ct));
  }
  function load(k) {
    cur = k; if (!D.open) { D.showModal(); document.documentElement.style.overflow = 'hidden'; } var keep = B.scrollTop; if (!B.childNodes.length || B.dataset.k !== k) { B.textContent = ''; for (var i = 0; i < 4; i++) B.appendChild(el('div', 'adk-sk')); $('adk-t').textContent = L.names[k] || (k === '_wait' ? W.wait : k === '_fail' ? W.fail : W.eve); $('adk-o').hidden = true; keep = 0; $('adk-t').focus(); }
    get(k).then(function (j) { if (cur !== k) return; B.textContent = ''; B.dataset.k = k; if (!j.ok) { B.appendChild(el('p', 'mut', j.msg || W.err)); return; }
      if (k === '_wait' || k === '_fail') { if (!j.rows.length) { B.appendChild(el('p', 'adk-0', k === '_wait' ? W.wait0 : W.fail0)); if (k === '_wait') B.appendChild(el('p', 'mut', W.waitH)); } j.rows.forEach(function (r) { B.appendChild(op(r, true)); }); }
      else if (k === '_eve') { B.appendChild(el('p', 'mut', W.eveH)); if (!j.phone) { var p = el('p', 'adk-tip'), a = el('a', 'btn-primary btn-sm', W.link); a.href = j.url; p.append(el('span', '', W.eveN), a); B.appendChild(p); } var h = hours(j.h, function (s) { post({ do: 'eve', h: s.value }, s).then(function (x) { if (!x.ok) s.value = j.h == null ? '' : j.h; else j.h = s.value; }); }); h.setAttribute('aria-label', W.eve); h.disabled = !j.phone && j.h == null; B.appendChild(h); var t = el('div', 'adk-wa'); String(j.text).split('\n').forEach(function (l) { var q = el('p'); l.split('*').forEach(function (x, i) { q.appendChild(i % 2 ? el('b', '', x) : document.createTextNode(x)); }); t.appendChild(q); }); B.appendChild(sec(W.eveP, [t])); }
      else desk(j); B.scrollTop = keep; }).catch(function () { if (cur === k) { B.textContent = ''; B.appendChild(el('p', 'mut', W.err)); } });
  }
  D.querySelector('.adk-x').onclick = function () { D.close(); }; D.addEventListener('close', function () { document.documentElement.style.overflow = ''; cur = ''; B.dataset.k = ''; B.textContent = ''; });
  var down = null; D.addEventListener('mousedown', function (e) { down = e.target; }); D.addEventListener('click', function (e) { if (e.target !== D || down !== D) return; var r = D.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) D.close(); });
  if (F) F.addEventListener('click', function (e) { var g = e.target.closest('.aw-tag'); if (!g || e.ctrlKey || e.metaKey || e.shiftKey || document.fullscreenElement) return; e.preventDefault(); load(g.dataset.role); });

  /* ---------- المشهد ---------- */
  var NS = 'http://www.w3.org/2000/svg', HX = { content: 117, publishing: 346, ads: 595, analytics: 846, tenders: 1080, crm: 1354, automation: 1617, communications: 1854 }, SX = { content: 254, publishing: 488, ads: 732, analytics: 970, tenders: 1214, crm: 1474, automation: 1727, communications: 1974 }, bob = {}, scr = {};
  var svg = F && F.querySelector('svg'), box = F && F.querySelector('.aw-tags');
  function sv(t, a) { var e = document.createElementNS(NS, t); Object.keys(a).forEach(function (k) { e.setAttribute(k, a[k]); }); return e; }
  if (svg && box) { var img = svg.querySelector('#original-art'), df = sv('defs', {}), gr = sv('radialGradient', { id: 'adkG' }); gr.append(sv('stop', { offset: '.72', 'stop-color': '#fff' }), sv('stop', { offset: '1', 'stop-color': '#000' })); df.appendChild(gr); svg.insertBefore(df, img.nextSibling);
    var after = df; Object.keys(HX).forEach(function (k) { if (!box.querySelector('[data-role="' + k + '"]')) return; var m = sv('mask', { id: 'adkM' + k, maskUnits: 'userSpaceOnUse', x: HX[k] - 90, y: 90, width: 180, height: 270 }); m.appendChild(sv('ellipse', { cx: HX[k], cy: 222, rx: 84, ry: 126, fill: 'url(#adkG)' })); df.appendChild(m);
      var g = sv('g', { 'class': 'adk-bob' }), u = sv('use', { href: '#original-art', mask: 'url(#adkM' + k + ')' }); g.style.transformOrigin = HX[k] + 'px 345px'; g.appendChild(u); after.after(g); after = g;
      var ty = sv('g', { 'class': 'adk-ty' }); [0, 1, 2].forEach(function (i) { ty.appendChild(sv('circle', { cx: HX[k] + 60 + i * 15, cy: 300, r: 5 })); }); svg.appendChild(ty); bob[k] = [g, ty];
      var d = el('div', 'adk-scr'); d.style.left = SX[k] / 20.48 + '%'; d.dir = 'auto'; box.appendChild(d); scr[k] = d; }); }
  function scene(st, run) {
    Object.keys(bob).forEach(function (k) { bob[k].forEach(function (g) { g.classList.toggle('on', !!run[k]); }); });
    Object.keys(scr).forEach(function (k) { var v = (st.scr || {})[k], d = scr[k], sig = JSON.stringify(v || ''); if (d.dataset.v !== sig) { d.dataset.v = sig; d.textContent = ''; if (Array.isArray(v)) { var mx = Math.max.apply(null, v) || 1; v.forEach(function (n) { var i = el('i'); i.style.height = Math.max(6, n / mx * 100) + '%'; d.appendChild(i); }); } else if (v) d.appendChild(el('span', '', v)); } d.classList.toggle('on', !!v); d.classList.toggle('bars', Array.isArray(v)); });
    if (F) [].forEach.call(F.querySelectorAll('.aw-tag'), function (g) { var k = g.dataset.role, b = (st.by || {})[k] || {}, off = (st.off || []).indexOf(k) >= 0, n = (b.wait || 0) + (b.fail || 0), m = g.querySelector('.adk-n'); g.classList.toggle('adk-paused', off); if (n && !m) { m = el('em', 'adk-n'); g.appendChild(m); } if (m) { m.hidden = !n; m.textContent = n; m.title = b.wait ? W.wait : W.fail; } });
  }
  function bars(st) { var h = $('al-bt'), l = st.bt || []; h.hidden = !l.length; h.textContent = ''; l.forEach(function (b) { var p = Math.round(b.d / b.n * 100), r = el('div', 'r' + (b.d >= b.n ? ' ok' : '')), t = el('div', 't'); t.append(el('b', '', b.l), el('span', '', W.of.replace('%s', b.d.toLocaleString('en-US')).replace('%s', b.n.toLocaleString('en-US')))); var q = el('div', 'q'); q.setAttribute('role', 'progressbar'); q.setAttribute('aria-valuenow', p); q.setAttribute('aria-valuemin', 0); q.setAttribute('aria-valuemax', 100); q.setAttribute('aria-label', b.l); var i = el('i'); i.style.width = p + '%'; q.appendChild(i); r.append(t, q); h.appendChild(r); }); }
  /* إنجاز كبير: مرة واحدة لكل إنجاز على هذا الجهاز */
  function party(st) { (st.cel || []).forEach(function (c) { var k = 'adk-cel-' + c[0]; try { if (localStorage.getItem(k)) return; localStorage.setItem(k, '1'); } catch (e) { return; } toast(c[1]); if (RM.matches || !F || document.hidden) return;
    var r = F.getBoundingClientRect(), root = document.fullscreenElement || document.body, C = ['#10b981', '#22d3ee', '#a78bfa', '#fbbf24', '#f472b6']; for (var i = 0; i < 70; i++) (function (i) { var p = el('i', 'adk-cf'); p.style.cssText = 'left:' + (r.left + r.width / 2) + 'px;top:' + Math.max(80, r.top + r.height * .55) + 'px;background:' + C[i % 5]; root.appendChild(p); var a = Math.random() * Math.PI * 2, d = 120 + Math.random() * r.width * .4; p.animate([{ transform: 'none', opacity: 1 }, { transform: 'translate(' + Math.cos(a) * d + 'px,' + (Math.sin(a) * d * .5 - 140) + 'px) rotate(300deg)', opacity: 1, offset: .5 }, { transform: 'translate(' + Math.cos(a) * d * 1.2 + 'px,' + (Math.sin(a) * d * .5 + 260) + 'px) rotate(800deg)', opacity: 0 }], { duration: 1900 + Math.random() * 700, easing: 'cubic-bezier(.2,.7,.4,1)' }).onfinish = function () { p.remove(); }; })(i); }); }
  window.ADKDraw = function (st, run) { [['al-w', st.wait], ['al-f', st.fail]].forEach(function (x) { var e = $(x[0]); e.hidden = !x[1]; e.textContent = x[1] || ''; }); if (!rep) scene(st, run); bars(st); party(st); };

  /* ---------- إعادة عرض اليوم ---------- */
  function stopRep() { if (!rep) return; clearInterval(rep.tm); window.AIWorkforceSignals.setStates = rep.set; rep.set(rep.last || {}); rep = null; $('al-play').hidden = true; window.AILive.again(); }
  function replay(tl) {
    var ks = Object.keys(tl).map(Number).sort(function (a, b) { return a - b; }); if (!ks.length) { toast(W.day0); return; } stopRep(); var a = Math.max(0, ks[0] - 2), z = ks[ks.length - 1] + 2, P = $('al-play'), sig = window.AIWorkforceSignals; if (!sig) return;
    P.textContent = ''; P.hidden = false; rep = { set: sig.setStates, last: null, i: a, on: true }; sig.setStates = function (s) { rep.last = s; }; var clk = el('b', 'k'), cnt = el('span'), rg = el('input'), pb = btn('btn-ghost btn-sm', W.pause, function () { rep.on = !rep.on; if (rep.on && rep.i >= z) rep.i = a; pb.textContent = rep.on ? W.pause : W.go; }); rg.type = 'range'; rg.min = a; rg.max = z; rg.setAttribute('aria-label', W.day); clk.dir = 'ltr';
    rg.oninput = function () { rep.i = +rg.value; show(); }; var x = btn('btn-ghost btn-sm', W.close, stopRep); P.append(clk, cnt, rg, pb, x);
    function show() { var i = Math.floor(rep.i), m = i * 5, s = {}, n = 0, r = {}; ks.forEach(function (q) { if (q > i) return; Object.keys(tl[q]).forEach(function (k) { Object.keys(tl[q][k]).forEach(function (c) { n += tl[q][k][c]; }); if (i - q < 2) { s[k] = 1; r[k] = 1; } }); }); clk.textContent = ('0' + Math.floor(m / 60) % 24).slice(-2) + ':' + ('0' + m % 60).slice(-2); cnt.textContent = W.opsN.replace('%s', n.toLocaleString('en-US')); rg.value = i; rep.set(s); Object.keys(bob).forEach(function (k) { bob[k].forEach(function (g) { g.classList.toggle('on', !!r[k]); }); }); }
    show(); rep.tm = setInterval(function () { if (!rep.on || document.hidden) return; rep.i += (z - a) / 100; if (rep.i >= z) { rep.i = z; rep.on = false; pb.textContent = W.go; } show(); }, 300); F.scrollIntoView({ block: 'center', behavior: RM.matches ? 'auto' : 'smooth' });
  }

  /* ---------- شاشة العرض ---------- */
  var T = document.querySelector('.dh-team'), wl = null, tv = document.querySelector('[data-adk="_tv"]'); if (T && T.requestFullscreen && tv) tv.hidden = false;
  document.addEventListener('fullscreenchange', function () { var on = document.fullscreenElement === T; if (T) T.classList.toggle('adk-tv', on); if (on && navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { wl = l; if (document.fullscreenElement !== T) { l.release(); wl = null; } }).catch(function () {}); else if (wl) { wl.release(); wl = null; } });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-adk]'); if (!b) return; var k = b.dataset.adk; if (k === '_tv') { if (document.fullscreenElement) document.exitFullscreen(); else T.requestFullscreen().catch(function () { toast(W.err, true); }); } else if (k === '_day') { b.disabled = true; get(k).then(function (j) { if (j.ok) replay(j.tl || {}); else toast(j.msg, true); }).catch(function () { toast(W.err, true); }).then(function () { b.disabled = false; }); } else load(k); });
  window.AILive.again();
})();
