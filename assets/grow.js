/* تقرير الأداة المجانية: النسخ والتعديل والتصدير والمتابعة. ما يعلّمه الزائر يبقى في متصفحه وحده ولا يُرسل */
(function () {
  var D = document, H = D.documentElement, dk = false, $ = function (s, r) { return [].slice.call((r || D).querySelectorAll(s)); };
  addEventListener('beforeprint', function () { if ((dk = H.classList.contains('dark'))) H.classList.remove('dark'); $('.gw-body details').forEach(function (d) { d.open = true; }); }); addEventListener('afterprint', function () { if (dk) H.classList.add('dark'); });
  $('[data-gf]').forEach(function (f) {
    var file = f.querySelector('input[type=file]'), b = f.querySelector('button'), w = f.querySelector('.gw-wait');
    file.addEventListener('change', function () { var x = file.files[0] && file.files[0].size > file.dataset.max * 1048576; file.setCustomValidity(x ? file.dataset.msg : ''); if (x) file.reportValidity(); });
    f.addEventListener('submit', function () { b.disabled = true; w.hidden = false; w.scrollIntoView({ block: 'nearest' }); });
    addEventListener('pageshow', function (e) { if (e.persisted) { b.disabled = false; w.hidden = true; } });
  });
  D.addEventListener('click', function (e) {
    var c = e.target.closest('[data-cp]'), t;
    if (c) { t = D.getElementById(c.dataset.cp).innerText; var s = c.querySelector('span'), o = c.dataset.t || (c.dataset.t = s.textContent), done = function () { s.textContent = c.dataset.ok; clearTimeout(c._t); c._t = setTimeout(function () { s.textContent = o; }, 1800); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done, function () { getSelection().selectAllChildren(D.getElementById(c.dataset.cp)); }); else getSelection().selectAllChildren(D.getElementById(c.dataset.cp)); return; }
    if (e.target.closest('[data-print]')) return window.print();
    var a = e.target.closest('[data-again]'); if (a) { var n = D.getElementById('gw-new'); n.hidden = !n.hidden; a.setAttribute('aria-expanded', !n.hidden); if (!n.hidden) n.querySelector('input[name=u]').focus(); }
  });
  var nv = D.querySelector('.gw-nav');
  if (nv && window.IntersectionObserver) { var io = new IntersectionObserver(function (l) { l.forEach(function (x) { if (!x.isIntersecting) return; $('a', nv).forEach(function (a) { var on = a.hash === '#' + x.target.id; if (on) { a.setAttribute('aria-current', 'true'); if (nv.scrollWidth > nv.clientWidth) nv.scrollBy({ left: a.getBoundingClientRect().left - nv.getBoundingClientRect().left - (nv.clientWidth - a.offsetWidth) / 2 }); } else a.removeAttribute('aria-current'); }); }); }, { rootMargin: '-25% 0px -65% 0px' }); $('.gw-body>section').forEach(function (s) { io.observe(s); }); }
  var rc = D.querySelector('.gw-rc'); if (rc && window.IntersectionObserver) new IntersectionObserver(function (l) { D.querySelector('.gw-top').classList.toggle('on', !l[0].isIntersecting); }).observe(rc);
  tools();
  var c = D.getElementById('gr-c'); if (!c || !window.fetch) return;
  c.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[name=co]'); if (!b) return; ev.preventDefault();
    var box = D.getElementById('gr-p' + b.value), open = box.hidden; box.hidden = !open; b.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (!open || box.dataset.ok || box.dataset.busy) return; box.dataset.busy = 1; box.textContent = c.dataset.wait;
    var d = new FormData(c); d.append('co', b.value); d.append('ajax', '1');
    fetch(c.action, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.text().then(function (h) { box.innerHTML = h; if (r.ok) box.dataset.ok = 1; }); }).catch(function () { box.textContent = c.dataset.err; }).then(function () { delete box.dataset.busy; });
  });

  function tools() {
    var J = D.getElementById('gj'); if (!J) return; J = JSON.parse(J.textContent); var T = J.t, $i = function (i) { return D.getElementById(i); }, calm = matchMedia('(prefers-reduced-motion:reduce)').matches, M = {};
    try { M = JSON.parse(localStorage.getItem('gw:' + J.k)) || {}; } catch (x) {} ['st', 'sv', 'co', 'fx', 'rd', 'ed'].forEach(function (k) { M[k] = M[k] || {}; });
    if (M.v !== J.v) { M.v = J.v; M.ed = {}; M.fx = {}; } // تحليل جديد: نصوصه ونتائجه هي المعتمدة
    function save() { try { localStorage.setItem('gw:' + J.k, JSON.stringify(M)); } catch (x) {} }
    function f(s, a, b) { return s.replace('%1$s', a).replace('%2$s', b).replace('%s', a); }
    function el(t, c, x) { var n = D.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
    function btn(x, fn) { var b = el('button', '', x); b.type = 'button'; if (fn) b.onclick = function () { fn(b); }; return b; }
    function put(t, b) { var o = b.dataset.o || (b.dataset.o = b.textContent), s = b.querySelector('span,bdi') || b, done = function () { s.textContent = T.ok; clearTimeout(b._t); b._t = setTimeout(function () { s.textContent = o.trim(); }, 1700); }; function old() { var a = el('textarea'); a.value = t; a.style.cssText = 'position:fixed;opacity:0'; D.body.appendChild(a); a.select(); try { if (D.execCommand('copy')) done(); } catch (x) {} a.remove(); } if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t).then(done, old); else old(); }
    function file(name, type, body) { var a = el('a'); a.href = URL.createObjectURL(new Blob([body], { type: type })); a.download = name; D.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000); }
    function ymd(d) { return d.getFullYear() + ('0' + (d.getMonth() + 1)).slice(-2) + ('0' + d.getDate()).slice(-2); }
    function ics(name, ev) { var esc = function (s) { return s.replace(/\\/g, '\\\\').replace(/([;,])/g, '\\$1').replace(/\r?\n/g, '\\n'); }, fold = function (l) { return Array.from(l).reduce(function (a, c, i) { return a + (i && i % 24 === 0 ? '\r\n ' : '') + c; }, ''); }, now = new Date().toISOString().replace(/[-:]|\.\d+/g, ''), o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//ungiz//report//AR'];
      ev.forEach(function (e, i) { var b = new Date(e[0] + 'T00:00:00'), n = new Date(b); n.setDate(n.getDate() + 1); o.push('BEGIN:VEVENT', 'UID:' + J.k + '-' + ymd(b) + '-' + (e[3] || i) + '@ungiz', 'DTSTAMP:' + now, 'DTSTART;VALUE=DATE:' + ymd(b), 'DTEND;VALUE=DATE:' + ymd(n), fold('SUMMARY:' + esc(e[1]))); if (e[2]) o.push(fold('DESCRIPTION:' + esc(e[2]))); o.push('END:VEVENT'); }); o.push('END:VCALENDAR'); file(name + '.ics', 'text/calendar;charset=utf-8', o.join('\r\n') + '\r\n'); }
    function segs(box, l, fn) { box.hidden = false; box.setAttribute('role', 'group'); l.forEach(function (t, i) { var b = btn(t, function () { $('button[aria-pressed]', box).forEach(function (x) { x.setAttribute('aria-pressed', x === b); }); fn(i); }); b.setAttribute('aria-pressed', i === 0); box.appendChild(b); }); }
    function check(on, label, fn) { var c = el('input'); c.type = 'checkbox'; c.checked = !!on; c.setAttribute('aria-label', label); c.onchange = function () { fn(c.checked); save(); }; return c; }
    function svg(d) { return '<svg class="w-5 h-5" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>'; }

    /* الخطوات */
    var nx = $i('gw-nx'); if (nx) (function () { var li = $('li', nx), cn = nx.querySelector('.gw-cn'); function sum() { var n = li.filter(function (l) { return l.classList.contains('dn'); }).length; cn.textContent = n ? f(T.done, n, li.length) : ''; }
      li.forEach(function (l) { var t = l.querySelector('b').textContent, w = el('label', 'gw-tk gw-np'); l.classList.toggle('dn', !!M.st[t]); w.title = T.mark; w.appendChild(check(M.st[t], T.mark + ': ' + t, function (v) { v ? M.st[t] = 1 : delete M.st[t]; l.classList.toggle('dn', v); sum(); })); l.appendChild(w); }); sum(); })();

    /* المنافسات */
    var tn = $i('gw-tn'), rows = tn ? $('li', tn) : [], dated = rows.filter(function (l) { return l.dataset.d; });
    function tev(l) { return [l.dataset.d, T.cl + l.querySelector('b').textContent, l.querySelector('small').textContent + '\n' + l.querySelector('a').href, l.dataset.id]; }
    if (tn) (function () { var no = el('p', 'gw-no', T.none), mode = 0; no.hidden = true; tn.after(no);
      function view(m) { mode = m; var l = m === 1 ? rows.slice().sort(function (a, b) { return (a.dataset.d || '9') < (b.dataset.d || '9') ? -1 : 1; }) : rows, n = 0; l.forEach(function (x) { tn.appendChild(x); x.hidden = m === 2 && !M.sv[x.dataset.id]; if (!x.hidden) n++; }); no.hidden = n > 0; }
      rows.forEach(function (l) { var s = btn('', function () { var id = l.dataset.id, v = !M.sv[id]; v ? M.sv[id] = 1 : delete M.sv[id]; s.setAttribute('aria-pressed', v); save(); if (mode === 2) view(2); }), w = el('div', 'gw-ta gw-np'); l.classList.add('js'); s.innerHTML = svg('M12 4l2.5 5 5.5.8-4 3.9 1 5.5-5-2.7-5 2.7 1-5.5-4-3.9 5.5-.8z'); s.title = T.star; s.setAttribute('aria-label', T.star); s.setAttribute('aria-pressed', !!M.sv[l.dataset.id]); w.appendChild(s);
        if (l.dataset.d) { var c = btn('', function () { ics(T.fn + '-' + l.dataset.id, [tev(l)]); }); c.innerHTML = svg('M5 6h14v14H5zM5 10h14M9 3v4M15 3v4M12 13v4M10 15h4'); c.title = T.cal; c.setAttribute('aria-label', T.cal); w.appendChild(c); } l.appendChild(w); });
      segs($i('gw-tf'), [T.rel, T.soon, T.sv], view); })();

    /* الشركات */
    $('#gr-c>div').forEach(function (d, i) { var n = (J.cs[i] || [''])[0], w = el('label', 'gw-ctd gw-np'); d.classList.add('js'); d.classList.toggle('dn', !!M.co[n]); w.append(check(M.co[n], T.cont + ': ' + n, function (v) { v ? M.co[n] = 1 : delete M.co[n]; d.classList.toggle('dn', v); }), T.cont); d.insertBefore(w, d.children[1]); });

    /* النصوص: تعديل وعدّ واستعادة وفتح في القناة */
    $('[data-ed]').forEach(function (d) {
      var k = d.dataset.ed, p = $i('gw-' + k); if (k !== 'a') $('br', p).forEach(function (x) { x.remove(); }); var orig = p.innerHTML, bar = el('div', 'gw-tl gw-np'), n = el('small'), lim = { p: 3000, x: 280 }[k], sel = null, back = btn(T.rst, function () { p.innerHTML = orig; delete M.ed[k]; if (sel) sel.value = ''; save(); cnt(); });
      function txt() { return p.innerText.trim(); } function cnt() { var c = Array.from(txt()).length, o = lim && c > lim; n.textContent = f(T.chars, c) + (o ? ' · ' + f(T.over, lim) : ''); n.className = o ? 'no' : ''; back.hidden = M.ed[k] == null; }
      if (typeof M.ed[k] === 'string') { p.textContent = M.ed[k]; p.style.whiteSpace = 'pre-wrap'; }
      try { p.contentEditable = 'plaintext-only'; } catch (x) { p.contentEditable = 'true'; } p.setAttribute('role', 'textbox'); p.setAttribute('aria-multiline', 'true'); p.setAttribute('aria-label', T.edit); p.title = T.edit; p.spellcheck = false;
      p.addEventListener('input', function () { M.ed[k] = p.innerText; save(); cnt(); }); p.addEventListener('paste', function (e) { if (p.contentEditable !== 'true') return; e.preventDefault(); D.execCommand('insertText', false, e.clipboardData.getData('text/plain')); });
      function open(t, u) { bar.appendChild(btn(t, function () { var h = u(encodeURIComponent(txt())); if (/^mailto/.test(h)) location.href = h; else window.open(h, '_blank', 'noopener'); })); }
      if (k === 'o' && J.cs.length) { var l = el('label', '', T.to), was = ''; sel = el('select'); sel.add(new Option(T.any, '')); J.cs.forEach(function (c) { sel.add(new Option(c[0], c[0])); }); sel.onchange = function () { var t = txt(); if (was && t.indexOf(was) === 0) t = t.slice(was.length).trim(); was = sel.value ? f(T.hi, sel.value) : ''; p.textContent = (was ? was + '\n\n' : '') + t; p.style.whiteSpace = 'pre-wrap'; M.ed[k] = p.textContent; save(); cnt(); }; l.appendChild(sel); bar.appendChild(l); J.cs.some(function (c) { var h = f(T.hi, c[0]); if (txt().indexOf(h) === 0) { was = h; sel.value = c[0]; return true; } return false; }); }
      bar.append(n, back); if (k === 'o') { open(T.em, function (t) { return 'mailto:?subject=' + encodeURIComponent(f(T.sub, J.n)) + '&body=' + t.replace(/%0A/g, '%0D%0A'); }); open(T.wa, function (t) { return 'https://wa.me/?text=' + t; }); }
      if (k === 'p') { var ph = btn(T.ph, function () { ph.setAttribute('aria-pressed', d.classList.toggle('ph')); }); ph.setAttribute('aria-pressed', 'false'); bar.appendChild(ph); open(T.li, function (t) { return 'https://www.linkedin.com/feed/?shareActive=true&text=' + t; }); }
      if (k === 'x') open(T.tw, function (t) { return 'https://twitter.com/intent/tweet?text=' + t; }); d.appendChild(bar); cnt();
    });

    /* الألوان، والأسبوع، والمناصب */
    $('[data-hex]').forEach(function (b) { b.onclick = function () { put(b.dataset.hex, b); }; });
    var wk = $i('gw-wk'), wl = wk ? $('li', wk) : [];
    if (wl.length) { var wf = $i('gw-wf'); wf.hidden = false; wf.append(btn(T.wcal, function () { var s = new Date(); s.setDate(s.getDate() + ((7 - s.getDay()) % 7 || 7)); ics(T.fn + '-week', wl.map(function (l, i) { var d = new Date(s); d.setDate(d.getDate() + i); var y = ymd(d); return [y.slice(0, 4) + '-' + y.slice(4, 6) + '-' + y.slice(6), l.querySelector('b').textContent, l.querySelector('span').textContent.trim(), 'w' + i]; })); }), btn(T.wcp, function (b) { put(wl.map(function (l) { return l.querySelector('small').textContent + ': ' + l.querySelector('b').textContent + ' (' + l.querySelector('span').textContent.trim() + ')'; }).join('\n'), b); })); }
    var jt = $i('gw-jt'); if (jt) { var jf = el('div', 'gw-fl2 gw-np'); jf.appendChild(btn(T.jcp, function (b) { put($('.gw-tags span', jt).map(function (s) { return s.textContent; }).join('\n'), b); })); jt.after(jf); }

    /* الأسئلة والردود */
    var qa = $i('gw-qa'); if (qa) { var q = $('.q', qa), a = $('.a', qa), pick = function (i) { q.forEach(function (x, j) { x.setAttribute('aria-expanded', i === j); a[j].hidden = i !== j; }); }; qa.classList.add('js'); q.forEach(function (x, i) { x.tabIndex = 0; x.setAttribute('role', 'button'); x.title = T.qh; a[i].id = 'gw-a' + i; x.setAttribute('aria-controls', a[i].id); a[i].setAttribute('aria-live', 'polite'); x.onclick = function () { pick(i); }; x.onkeydown = function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(i); } }; }); pick(0); }

    /* فحص الموقع */
    var sc = $i('gw-sc'), fx = $i('gw-fx'), fl = fx ? $('li', fx) : [];
    if (sc) { var ok = +sc.dataset.ok, al = +sc.dataset.all, rg = sc.querySelector('.gw-rg'), msg = sc.querySelector('.gw-sct'), nb = sc.querySelector('b'), sum = function () { var n = fl.filter(function (l) { return l.classList.contains('dn'); }).length; rg.style.setProperty('--q', n ? (ok + n) / al * 100 : 0); msg.textContent = n ? f(T.now, ok + n, al) : fl.length ? T.exp : ''; };
      fl.forEach(function (l) { var t = l.querySelector('b').textContent; l.classList.add('js'); l.classList.toggle('dn', !!M.fx[t]); l.insertBefore(check(M.fx[t], T.fx + ': ' + t, function (v) { v ? M.fx[t] = 1 : delete M.fx[t]; l.classList.toggle('dn', v); sum(); }), l.firstChild); }); sum();
      if (fl.length) { var ff = $i('gw-ff'); ff.hidden = false; ff.appendChild(btn(T.dev, function (b) { put(T.devh + '\n' + fl.filter(function (l) { return !l.classList.contains('dn'); }).map(function (l, i) { var s = l.querySelector('small'); return (i + 1) + '. ' + l.querySelector('b').textContent + (s ? ': ' + s.textContent : ''); }).join('\n'), b); })); }
      if (!calm && window.IntersectionObserver) { var p0 = rg.style.getPropertyValue('--p'); rg.style.setProperty('--p', 0); nb.textContent = '0'; var io2 = new IntersectionObserver(function (l) { if (!l[0].isIntersecting) return; io2.disconnect(); rg.style.setProperty('--p', p0); var t0 = 0; requestAnimationFrame(function g(t) { t0 = t0 || t; var p = Math.min(1, (t - t0) / 700); nb.textContent = Math.round(ok * p); if (p < 1) requestAnimationFrame(g); }); }, { threshold: .4 }); io2.observe(rg); addEventListener('beforeprint', function () { rg.style.setProperty('--p', p0); nb.textContent = ok; }); } }
    var ca = $i('gw-ca'); if (ca) segs($i('gw-cf'), [T.all, T.bad, T.good], function (i) { $('li', ca).forEach(function (l) { l.hidden = i === 1 ? l.className !== 'no' : i === 2 ? l.className !== 'ok' : false; }); });

    /* التصدير */
    var ex = $i('gw-ex'); ex.hidden = false; if (!dated.length) ex.querySelector('[data-ex=ics]').hidden = true;
    ex.addEventListener('click', function (e) { var b = e.target.closest('button'), k = b && b.dataset.ex; if (!k) return;
      if (k === 'ics') ics(T.fn + '-' + J.k, dated.map(tev));
      if (k === 'csv') { var cell = function (v) { v = String(v || '').replace(/\s+/g, ' ').trim(); if (/^[=+\-@]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; }; file(T.fn + '-' + J.k + '.csv', 'text/csv;charset=utf-8', '\ufeff' + [T.h].concat(rows.map(function (l) { return [T.ht, l.querySelector('b').textContent, l.querySelector('small').textContent, l.dataset.d, l.querySelector('a').href]; }), J.cs.map(function (c) { return [T.hc, c[0], c[1], '', c[2]]; })).map(function (r) { return r.map(cell).join(','); }).join('\r\n')); }
      if (k === 'txt') { var o = [J.n, D.querySelector('.gw-po').innerText]; $('.gw-body>section').forEach(function (s) { var h = s.querySelector('h2'); o.push('\n## ' + h.innerText); $('#gw-tn li,.gw-aw li,#gr-c>div>button,#gw-o,#gw-p,#gw-x,#gw-a,#gw-wk li,#gw-jt span,#gw-qa p,#gw-fx li,.gw-kb>div', s).forEach(function (x) { var q = x.cloneNode(true); $('.gw-np,em,svg,input,i', q).forEach(function (y) { y.remove(); }); $('small,dd,b,br,p', q).forEach(function (y) { y.after(/^(BR|P)$/.test(y.tagName) ? '\n' : ' '); }); o.push('• ' + q.textContent.replace(/[ \t]+/g, ' ').trim()); }); }); put(o.join('\n').replace(/\n{3,}/g, '\n\n'), b); } });

    /* التمرير: خط التقدم وما قُرئ وظهور الأقسام */
    var pr = D.querySelector('.gw-pz'), links = $('.gw-nav a'), q0 = 0;
    links.forEach(function (a) { a.classList.toggle('rd', !!M.rd[a.hash]); });
    function scr() { q0 = 0; var mx = H.scrollHeight - innerHeight; pr.style.setProperty('--p', mx > 0 ? scrollY / mx : 0); links.forEach(function (a) { if (M.rd[a.hash]) return; var s = D.querySelector(a.hash); if (s && scrollY > 200 && s.getBoundingClientRect().bottom < innerHeight) { M.rd[a.hash] = 1; a.classList.add('rd'); save(); } }); }
    addEventListener('scroll', function () { if (!q0) q0 = requestAnimationFrame(scr); }, { passive: true }); scr();
    if (!calm && window.IntersectionObserver) { var ro = new IntersectionObserver(function (l) { l.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); ro.unobserve(x.target); } }); }, { rootMargin: '0px 0px -6% 0px' }); $('.gw-body :is(.gw-doc,.gw-in,.gw-l,.gw-co,.gw-wk,.gw-deep,.gw-kb,.gw-fx)').forEach(function (x) { if (x.getBoundingClientRect().top > innerHeight) { x.classList.add('rv'); ro.observe(x); } }); }
  }
})();
