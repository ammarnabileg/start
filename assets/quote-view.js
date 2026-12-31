/* عرض السعر التفاعلي: حساب الإجمالي، والموافقة، والسؤال، ونبضة القراءة */
(function () {
  var C = JSON.parse(document.getElementById('qd').textContent), $ = function (i) { return document.getElementById(i); }, all = function (s) { return [].slice.call(document.querySelectorAll(s)); }, Q = C.it.map(function (x) { return x[0]; }), T = { total: 0 }, sent = false;
  function rd(x) { var a = Math.abs(x); return (x < 0 ? -1 : 1) * (+(Math.round(+(a + 'e' + C.dp)) + 'e-' + C.dp) || 0); }
  function mul(a, b) { return rd(+(a * b).toPrecision(15)); }
  function f(v) { var w = Math.abs(v - Math.round(v)) < 0.0005; return (v.toLocaleString('en-US', { minimumFractionDigits: w ? 0 : C.dp, maximumFractionDigits: w ? 0 : C.dp }) + ' ' + C.cur).trim(); }
  function row(i) { return document.querySelector('.it[data-i="' + i + '"]'); }
  function pick() { var o = { on: [], q: {} }; C.it.forEach(function (x, i) { var c = row(i).querySelector('.tg'); if (!c || c.checked) o.on.push(i); if (x[3]) o.q[i] = Q[i]; }); return o; }
  function calc() {
    var s = 0; C.it.forEach(function (x, i) { var r = row(i), c = r.querySelector('.tg'), v = mul(Q[i], x[1]), on = !c || c.checked; r.classList.toggle('off', !on); r.querySelector('.pr bdi').textContent = f(v); var o = r.querySelector('output'), u = r.querySelector('.u'); if (o) { o.textContent = Q[i]; var b = r.querySelectorAll('[data-q]'); b[0].disabled = Q[i] - 1 < Math.min(1, x[0]); b[1].disabled = Q[i] + 1 > x[3]; } if (u) u.textContent = Q[i]; if (on) s = rd(s + v); });
    var D = C.disc, dc = !D || s <= 0 ? 0 : D[0] === 'p' ? rd(+(s * Math.min(100, D[1]) / 100).toPrecision(15)) : Math.min(s, rd(D[1])), net = rd(s - dc), t = rd(+(net * C.tax / 100).toPrecision(15)); T = { total: rd(net + t) }; if ($('s5')) $('s5').textContent = f(-dc); $('s1').textContent = f(s); if ($('s2')) $('s2').textContent = f(t); $('s3').textContent = f(T.total); if ($('s4')) $('s4').textContent = f(T.total);
  }
  function send(d, beacon) { var b = new FormData(); for (var k in d) b.append(k, d[k]); if (beacon && navigator.sendBeacon) { navigator.sendBeacon(C.u, b); return; } return fetch(C.u, { method: 'POST', body: b, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: C.err }; }); }
  all('[data-print]').forEach(function (b) { b.onclick = function () { print(); }; });
  addEventListener('beforeprint', function () { all('details').forEach(function (d) { d.dataset.w = d.open ? 1 : ''; d.open = true; }); }); addEventListener('afterprint', function () { all('details').forEach(function (d) { d.open = !!d.dataset.w; }); });
  // الاختيار محفوظ على جهاز العميل حتى لا يضيع بتحديث الصفحة، ويُهمل إن تغيّر العرض
  var PK = 'qp' + C.k; function save() { try { localStorage.setItem(PK, JSON.stringify({ r: C.rev, p: pick() })); } catch (e) {} }
  if (!C.acc) {
    try { var W = JSON.parse(localStorage.getItem(PK) || 'null'); if (W && W.r === C.rev && Array.isArray(W.p.on)) C.it.forEach(function (x, i) { var c = row(i).querySelector('.tg'), n = +(W.p.q || {})[i]; if (c) c.checked = W.p.on.indexOf(i) >= 0; if (x[3] && n >= Math.min(1, x[0]) && n <= x[3]) Q[i] = n; }); } catch (e) {}
    calc();
    $('items').addEventListener('change', function () { calc(); save(); });
    $('items').addEventListener('click', function (e) { var b = e.target.closest('[data-q]'); if (!b) return; var i = +b.closest('.it').dataset.i; Q[i] = +(Math.min(C.it[i][3], Math.max(Math.min(1, C.it[i][0]), Q[i] + +b.dataset.q))).toFixed(3); calc(); save(); });
  }
  // ما كُتب ولم يُرسل يبقى بعد تحديث الصفحة، ويُحذف بعد الإرسال
  var TK = PK + 't', X = {}; try { X = JSON.parse(localStorage.getItem(TK) || '{}') || {}; } catch (e) {} all('.sign [name]').forEach(function (i) { if (typeof X[i.name] === 'string') i.value = X[i.name]; i.addEventListener('input', function () { X[i.name] = i.value; keep(); bad(i, false); }); });
  function keep() { try { localStorage.setItem(TK, JSON.stringify(X)); } catch (e) {} } function bad(i, on) { if (on) i.setAttribute('aria-invalid', 'true'); else i.removeAttribute('aria-invalid'); }
    var pane = function (n) { ['act', 'sg', 'qf', 'nf'].forEach(function (k) { if ($(k)) $(k).hidden = k !== n; }); $('er').hidden = true; }, go = function (n, sel) { $('ok').hidden = true; pane(n); var x = $(n).querySelector(sel); x.scrollIntoView({ block: 'center' }); x.focus({ preventScroll: true }); };
    if (!C.acc) { $('acc').onclick = $('acc2').onclick = function () { go('sg', 'input'); }; $('nob').onclick = function () { go('nf', 'textarea'); }; } $('ask').onclick = function () { go('qf', 'textarea'); }; all('[data-b]').forEach(function (b) { b.onclick = function () { pane('act'); ($('acc') || $('ask')).focus(); }; });
    var sub = function (F, d, done) { F.onsubmit = function (e) { e.preventDefault(); var b = F.querySelector('.pb'); if (b.disabled) return; b.disabled = true; $('er').hidden = true; send(d()).then(function (j) { b.disabled = false; if (!j.ok) { $('er').textContent = j.error || C.err; $('er').hidden = false; var i = F.querySelector('[name]'); bad(i, true); i.focus(); return; } var i = F.querySelector('[name]'); delete X[i.name]; keep(); done(); $('ok').textContent = j.m; $('ok').hidden = false; $('ok').scrollIntoView({ block: 'center' }); }); }; };
    if (!C.acc) sub($('sg'), function () { return { a: 'ok', sig: SG ? SG() : '', name: $('sg').elements.name.value, pick: JSON.stringify(pick()), total: T.total, rev: C.rev }; }, function () { sent = true; pane(''); if ($('mb')) $('mb').remove(); all('.tg,.qty button').forEach(function (x) { x.disabled = true; }); });
    if (!C.acc) sub($('nf'), function () { return { a: 'no', why: $('nf').elements.why.value }; }, function () { $('nf').elements.why.value = ''; pane('act'); $('nob').hidden = true; });
    sub($('qf'), function () { return { a: 'ask', q: $('qf').elements.q.value }; }, function () { $('qf').elements.q.value = ''; pane(sent ? '' : 'act'); });
  /* التوقيع بالإصبع أو الفأرة: نقاط صحيحة داخل 600×200، والاسم المكتوب يكفي لمن لا يرسم */
  var SG = null, pad = $('sgs'); if (pad) (function () { var x = pad.getContext('2d'), c = null, ink = 0, cl = $('sgx'); x.lineWidth = 4; x.lineCap = x.lineJoin = 'round'; x.strokeStyle = '#0b2a6b'; function at(e) { var r = pad.getBoundingClientRect(); return [(e.clientX - r.left) / r.width * 600, (e.clientY - r.top) / r.height * 200]; }
    pad.addEventListener('pointerdown', function (e) { if (e.button) return; e.preventDefault(); pad.setPointerCapture(e.pointerId); c = at(e); }); pad.addEventListener('pointermove', function (e) { if (!c) return; var q = at(e); if (Math.abs(q[0] - c[0]) + Math.abs(q[1] - c[1]) < 2) return; x.beginPath(); x.moveTo(c[0], c[1]); x.lineTo(q[0], q[1]); x.stroke(); c = q; ink++; cl.hidden = false; }); ['pointerup', 'pointercancel'].forEach(function (k) { pad.addEventListener(k, function () { c = null; }); });
    cl.onclick = function () { x.clearRect(0, 0, 600, 200); ink = 0; cl.hidden = true; }; SG = function () { return ink > 3 ? pad.toDataURL('image/png') : ''; }; })();
  var RM = matchMedia('(prefers-reduced-motion:reduce)').matches, SD = document.querySelector('.sgd img'), rtl = document.documentElement.dir === 'rtl'; if (SD && !RM) SD.animate([{ clipPath: rtl ? 'inset(0 0 0 100%)' : 'inset(0 100% 0 0)' }, { clipPath: 'inset(0)' }], { duration: 1400, easing: 'ease-in-out' });
  /* أول فتح للنسخة: البنود تنزل واحدًا بعد الآخر والإجمالي يكبر معها، أقل من ثانية ونصف */
  if (!C.acc && !RM && !document.hidden && scrollY < 40) (function () { var bk = PK + 'b'; try { if (localStorage.getItem(bk) === String(C.rev)) return; localStorage.setItem(bk, C.rev); } catch (e) { return; } var I = all('.it'), g = Math.min(110, 900 / I.length), t0 = performance.now(), end = I.length * g + 320, to = T.total; I.forEach(function (x, i) { x.animate([{ transform: 'translateY(22px)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 320, delay: i * g, fill: 'backwards', easing: 'cubic-bezier(.2,.8,.2,1)' }); });
    (function step(t) { if (T.total !== to) return; var k = Math.min(1, Math.max(0, (t - t0) / end)); $('s3').textContent = f(rd(to * (1 - Math.pow(1 - k, 3)))); if (k < 1) requestAnimationFrame(step); else calc(); })(t0); })();
  $('updb').onclick = function () { location.reload(); };
  if (C.prev) return;
  // نبضة القراءة: تبدأ بعد 3 ثوان من ظهور الصفحة فعلًا، فلا تُحسب برامج معاينة الروابط
  var vid = ''; try { vid = localStorage.getItem('qv') || ''; } catch (e) {} if (!/^[a-f0-9]{32}$/.test(vid)) { var a = new Uint8Array(16); crypto.getRandomValues(a); vid = [].map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); try { localStorage.setItem('qv', vid); } catch (e) {} }
  var S = {}, at = 'intro', seen = 0, tick = 0, idle = 0;
  ['scroll', 'pointermove', 'pointerdown', 'keydown', 'touchstart'].forEach(function (k) { addEventListener(k, function () { idle = 0; }, { passive: true }); });
  function here() { var m = innerHeight * 0.4, b = null, d = 1e9; all('[data-s]').forEach(function (x) { var r = x.getBoundingClientRect(), k = r.top <= m && r.bottom >= m ? 0 : Math.min(Math.abs(r.top - m), Math.abs(r.bottom - m)); if (x.dataset.s === 'sum' && innerWidth > 820 && ['sg', 'qf', 'nf'].every(function (i) { return !$(i) || $(i).hidden; })) k += 1e6; if (k < d) { d = k; b = x; } }); return b ? b.dataset.s : at; }
  function beat(bye) { var d = { a: 'beat', v: vid, s: JSON.stringify(S), at: at, rev: C.rev }; if (!C.acc && !sent) d.pick = JSON.stringify(pick()); if (bye) d.bye = 1; S = {}; tick = 0; var r = send(d, bye); if (r) r.then(function (j) { if (j && j.rev && j.rev !== C.rev && !sent) $('upd').hidden = false; }); }
  setInterval(function () { if (document.hidden || ++idle > 60) return; at = here(); S[at] = (S[at] || 0) + 1; seen++; tick++; if (seen === 3 || (seen > 3 && tick >= 10)) beat(); }, 1000);
  document.addEventListener('visibilitychange', function () { if (document.hidden && seen >= 3) beat(true); });
  addEventListener('pagehide', function () { if (!document.hidden && seen >= 3) beat(true); });
})();
