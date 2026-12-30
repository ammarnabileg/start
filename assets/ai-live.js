/* البث الحي للوكلاء: سجل العمليات، ومن طلبها، وما يفعله كل وكيل الآن */
(function () {
  var D = window.AIL, R = document.getElementById('ai-live'), F = document.getElementById('ai-workforce'); if (!D || !R) return;
  var $ = function (i) { return document.getElementById(i); }, W = D.w, S = null, seen = {}, skew = 0, first = true, shown = +$('al-n').textContent || 0;
  var RM = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)');
  var OK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>', NO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 6v7M12 18h.01"/></svg>';
  var CX = { content: 152, publishing: 378, ads: 604, analytics: 830, tenders: 1220, crm: 1446, automation: 1672, communications: 1900 }, acts = {};
  var box = F && F.querySelector('.aw-tags');
  if (box) Object.keys(CX).forEach(function (k) { if (!box.querySelector('[data-role="' + k + '"]')) return; var d = document.createElement('div'); d.className = 'al-act'; d.style.left = CX[k] / 20.48 + '%'; d.dir = document.documentElement.dir; box.appendChild(d); acts[k] = d; });
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  function ago(t) { var m = Math.floor((Date.now() / 1000 + skew - t) / 60); return m < 1 ? W.now : m < 60 ? W.m.replace('%s', m) : W.h.replace('%s', Math.floor(m / 60)); }
  function count(to) { var a = shown, t0 = performance.now(); shown = to; if (a === to || RM && RM.matches) { $('al-n').textContent = to.toLocaleString('en-US'); return; } (function f(ts) { var p = Math.min(1, Math.max(0, ts - t0) / 700); if (shown !== to) return; $('al-n').textContent = Math.round(a + (to - a) * p).toLocaleString('en-US'); if (p < 1) requestAnimationFrame(f); })(t0); }
  function mid(e) { var r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; }
  /* شعاع من التطبيق إلى النواة ثم إلى الوكيل */
  function fly(ev) {
    if (RM && RM.matches || document.hidden || !F || !Element.prototype.animate) return; var s = R.querySelector('[data-s="' + ev.s + '"] i'), c = F.querySelector('#central-pulse ellipse'), a = F.querySelector('.aw-tag[data-role="' + ev.k + '"]'); if (!s || !c || !a) return;
    var vr = F.getBoundingClientRect(); if (vr.bottom < 0 || vr.top > innerHeight) return;
    var pa = ev.pk && F.querySelector('.aw-tag[data-role="' + ev.pk + '"]'), p = [mid(pa || s), mid(c), mid(a)], o = el('div', 'al-orb'); (document.fullscreenElement || document.body).appendChild(o); var tr = function (q, z) { return { transform: 'translate(' + q[0] + 'px,' + q[1] + 'px) scale(' + z + ')' }; }; o.style.left = o.style.top = '0';
    o.animate([Object.assign(tr(p[0], .4), { offset: 0, easing: 'ease-in' }), Object.assign(tr(p[1], 1.9), { offset: .5, easing: 'ease-in-out' }), Object.assign(tr(p[2], .7), { offset: 1 })], { duration: 1500 }).onfinish = function () { o.remove(); };
  }
  function draw(st) {
    S = st; var ev = st.ev || [], feed = $('al-feed'), run = {}, fresh = []; feed.textContent = '';
    ev.slice(0, 5).forEach(function (e) {
      var li = el('li', (e.r ? 'run' : e.b ? 'bad' : '')), tx = el('span', 'tx', e.l), i = el('span', 'st'); if (!first && seen[e.i] !== e.n) { if (seen[e.i] == null) li.classList.add('new'); fresh.push(e); }
      if (e.n > 1) { var em = el('em', '', '×' + e.n); em.dir = 'ltr'; tx.appendChild(em); } tx.appendChild(el('small', '', (D.src[e.s] || '') + (e.b ? ' · ' + W.bad + (e.n > 1 ? ' (' + e.b + ')' : '') : '')));
      i.innerHTML = e.r ? '' : e.b ? NO : OK; i.setAttribute('role', 'img'); i.setAttribute('aria-label', e.r ? W.work : e.b ? W.bad : W.done);
      li.append(el('span', 'ag', D.names[e.k] || ''), tx, el('span', 'tm', ago(e.t)), i); feed.appendChild(li);
    });
    /* وكيل تسلّم العمل من زميله: التطبيق نفسه انتقل بينهما خلال ثلاث دقائق */
    fresh.forEach(function (e) { var i = ev.indexOf(e), q = ev.slice(i + 1).filter(function (x) { return x.s === e.s; })[0]; if (q && q.k !== e.k && e.t - q.t < 180) e.pk = q.k; });
    seen = {}; ev.forEach(function (e) { seen[e.i] = e.n; }); fresh.slice(0, 3).forEach(function (e, i) { setTimeout(function () { fly(e); }, i * 260); });
    var now = Date.now() / 1000 + skew, hot = {}, last = {}; ev.forEach(function (e) { if (now - e.t < 75 || e.r) { run[e.k] = 1; hot[e.s] = 1; } if (!last[e.k]) last[e.k] = e; });
    Object.keys(acts).forEach(function (k) { var e = last[k], d = acts[k], v = e && now - e.t < 3600; d.classList.toggle('on', !!v); d.classList.toggle('run', !!run[k]); if (v) { d.textContent = e.l; d.appendChild(el('small', '', (run[k] ? D.src[e.s] || '' : ago(e.t)) + (e.n > 1 ? ' · ' + e.n + '×' : ''))); } });
    [].forEach.call(R.querySelectorAll('.al-src li'), function (li) { var k = li.dataset.s, n = (st.src || {})[k] || 0; if (n || hot[k]) li.hidden = false; li.classList.toggle('on', !!hot[k]); li.querySelector('small').textContent = hot[k] ? W.work : n ? W.day.replace('%s', n.toLocaleString('en-US')) : st.full ? W.zero : ''; });
    /* بدل «جاهز»: متى عمل كل وكيل آخر مرة */
    if (F) [].forEach.call(F.querySelectorAll('.aw-tag'), function (g) { var t = (st.last || {})[g.dataset.role], x = g.querySelector('.aw-tst'); if (t) g.dataset.ago = ago(t); if (t && !g.classList.contains('on') && !+g.dataset.n && x) x.textContent = g.dataset.ago; g.classList.toggle('was', !!t); });
    var c = Object.keys(run).length, h = c > 1 ? W.many.replace('%s', c) : c ? W.one : ev[0] ? W.last.replace('%s', ago(ev[0].t)) : W.calm; if ($('al-h').textContent !== h) $('al-h').textContent = h;
    if (window.ADKDraw) window.ADKDraw(st, run); R.classList.toggle('al-live', c > 0); $('al-empty').hidden = ev.length > 0; count(st.n || 0); first = false; return c;
  }
  window.AILive = { set: function (st, now) { if (now) skew = now - Date.now() / 1000; return draw(st); }, busy: function () { return R.classList.contains('al-live'); } };
  window.AILive.again = function () { if (S) draw(S); };
  draw(D.st); setInterval(function () { if (S && !document.hidden) draw(S); }, 20000);
})();
