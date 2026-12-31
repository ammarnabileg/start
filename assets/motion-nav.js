/* التنقل: معاينة الاسم، وتقسيم الشاشة، والرجوع بالسحب، والجولة. يُحمّل عند أول حركة للمؤشر أو اللمس */
(function () {
  var C = JSON.parse(document.getElementById('mn-c').textContent), H = document.documentElement, RTL = H.dir === 'rtl', calm = function () { return matchMedia('(prefers-reduced-motion:reduce)').matches; }, fine = matchMedia('(hover:hover) and (pointer:fine)').matches, B = document.body;
  function el(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function path(u) { return u.pathname + u.search + u.hash; }
  function here() { return location.pathname + location.search + location.hash; }
  function page(u) { return u.searchParams.get('p') || u.pathname.replace(/^.*\//, ''); }
  function inside(a) { var h = a && a.getAttribute('href'); if (!h || h[0] === '#' || a.target || a.hasAttribute('download')) return null; try { var u = new URL(h, location.href); return u.origin === location.origin && !/\b(logout|switch|pref|split|export|ajax)\b/.test(u.search + u.pathname) ? u : null; } catch (e) { return null; } }
  function wide() { return innerWidth >= 1024 && window.top === window; }
  function split(b) { location.href = C.split + (C.split.indexOf('?') < 0 ? '?' : '&') + 'a=' + encodeURIComponent(here()) + '&b=' + encodeURIComponent(b); }

  /* ---- 63: المعاينة ---- */
  var pk = null, pkT = 0, pkFor = null, mem = {};
  function target(n) {
    if (!n.closest || n.closest('.mn-pk,dialog input,.mk-x')) return null; var a = n.closest('a[href]'), u = a && inside(a), id;
    if (u) { if (page(u) === 'prospects' && (id = +u.searchParams.get('lead'))) return { at: a, k: 'l', id: id }; if (page(u) === 'vendors' && (id = +(/^#v=(\d+)$/.exec(u.hash) || 0)[1])) return { at: a, k: 'v', id: id }; }
    var r = n.closest('[data-mk-row][data-id]'), nm = r && n.closest('b'); var bt = n.closest('button'); if (!nm || bt && nm.contains(bt) && nm.textContent.trim() !== bt.textContent.trim()) return null; return r.closest('#pr') ? { at: nm, k: 'l', id: +r.dataset.id } : r.closest('#vd') ? { at: nm, k: 'v', id: +r.dataset.id } : null;
  }
  function shut() { clearTimeout(pkT); pkFor = null; if (pk) { pk.remove(); pk = null; } }
  function show(t, d) {
    if (pkFor !== t.at || !t.at.isConnected) return; if (pk) pk.remove(); var c = pk = el('div', 'mn-pk'), h = el('div', 'mn-h'), i = el('i', 'mn-av', (d.name || '?').trim().slice(0, 1)), x = el('div', 'mn-n'); c.setAttribute('role', 'dialog'); c.setAttribute('aria-label', C.t.pk + ' ' + d.name);
    if (d.img) { var g = new Image(); g.alt = ''; g.onload = function () { if (g.naturalWidth > 8) { i.textContent = ''; i.appendChild(g); } }; g.src = d.img; }
    var n = el('b', '', d.name); n.dir = 'auto'; x.appendChild(n); x.appendChild(el('small', '', [d.k, d.sub].filter(Boolean).join(' · '))); h.appendChild(i); h.appendChild(x); if (d.st) h.appendChild(el('span', 'badge', d.st)); c.appendChild(h);
    if (d.rows.length) { var l = el('dl'); d.rows.forEach(function (r) { l.appendChild(el('dt', '', r[0])); var v = el('dd', '', r[1]); v.dir = 'auto'; l.appendChild(v); }); c.appendChild(l); }
    var f = el('div', 'mn-f'), lk = function (u, s, m) { var a = el('a', m ? 'btn-primary' : 'btn-ghost', s); a.href = u; f.appendChild(a); }; lk(d.url, C.t.open, 1); if (d.tel) lk('tel:' + d.tel.replace(/[^\d+]/g, ''), C.t.call); if (d.mail) lk('mailto:' + d.mail, C.t.mail);
    if (wide()) { var s = el('button', 'btn-ghost', C.t.side); s.type = 'button'; s.onclick = function () { split(path(new URL(d.url, location.href))); }; f.appendChild(s); } c.appendChild(f);
    (t.at.closest('dialog[open]') || B).appendChild(c); var r = t.at.getBoundingClientRect(), w = c.offsetWidth, hh = c.offsetHeight, up = r.bottom + hh + 14 > innerHeight && r.top > hh + 14;
    c.style.left = Math.max(8, Math.min(innerWidth - w - 8, RTL ? r.right - w : r.left)) + 'px'; c.style.top = (up ? r.top - hh - 6 : r.bottom + 6) + 'px';
    if (!calm()) c.animate([{ opacity: 0, transform: 'translateY(' + (up ? 6 : -6) + 'px) scale(.98)' }, { opacity: 1, transform: 'none' }], { duration: 150, easing: 'ease-out' });
    c.addEventListener('pointerleave', later);
  }
  function later() { clearTimeout(pkT); pkT = setTimeout(shut, 260); }
  function peek(t, wait) { if (pkFor === t.at) { clearTimeout(pkT); return; } shut(); pkFor = t.at; pkT = setTimeout(function () { var k = t.k + t.id; if (mem[k] && Date.now() - mem[k].at < 6e4) return show(t, mem[k].d);
    fetch((t.k === 'l' ? C.lead : C.ven) + t.id, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) { if (!d || !d.ok) return; mem[k] = { at: Date.now(), d: d }; show(t, d); }).catch(function () {}); }, wait); }
  if (fine) document.addEventListener('pointerover', function (e) { if (e.pointerType === 'touch' || e.buttons) return; if (pk && pk.contains(e.target)) return clearTimeout(pkT); var t = target(e.target); if (t) peek(t, 480); else if (pkFor) { if (pk) later(); else shut(); } }, { passive: true });
  addEventListener('keydown', function (e) { if (e.key === 'Escape' && pk) { e.stopPropagation(); shut(); } }, true); addEventListener('scroll', function () { if (pk) shut(); }, { capture: true, passive: true }); addEventListener('click', function (e) { if (pk && !pk.contains(e.target)) shut(); else if (!pk) shut(); }, true);

  /* ---- 64: اسحب أي رابط إلى حافة الشاشة ليفتح بجانب صفحتك ---- */
  var dz = null, url = null; function over() { if (dz) { dz.remove(); dz = null; } url = null; }
  document.addEventListener('dragstart', function (e) { shut(); var a = e.target.closest && e.target.closest('a[href]'), u = a && wide() && inside(a); if (!u || a.closest('[draggable=true],[data-mk-row]')) return; url = path(u);
    setTimeout(function () { if (!url) return; dz = el('div', 'mn-dz'); dz.appendChild(el('b', '', C.t.drop)); B.appendChild(dz); if (!calm()) dz.animate([{ opacity: 0, transform: 'translateX(' + (RTL ? -40 : 40) + 'px)' }, { opacity: 1, transform: 'none' }], { duration: 180, easing: 'ease-out' });
      dz.addEventListener('dragover', function (ev) { ev.preventDefault(); ev.dataTransfer.dropEffect = 'link'; dz.classList.add('on'); }); dz.addEventListener('dragleave', function () { dz.classList.remove('on'); }); dz.addEventListener('drop', function (ev) { ev.preventDefault(); var g = url; over(); if (g) split(g); }); }, 0); });
  document.addEventListener('dragend', over);

  /* ---- 66: الرجوع بالسحب من الحافة والصفحة السابقة تحتها ---- */
  var ios = /iP(hone|ad|od)/.test(navigator.userAgent) || navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1, SK = 'mnBack', main = document.getElementById('main');
  function snap() { /* نسخة للعرض وحدها: بلا سكربتات ولا قيم مكتوبة */
    if (innerWidth >= 1024 || ios || !main) return; try { var c = main.cloneNode(true); c.querySelectorAll('script,iframe,dialog,template,video,audio').forEach(function (n) { n.remove(); }); var h = c.innerHTML; if (h.length > 4e5) h = ''; sessionStorage.setItem(SK, JSON.stringify({ w: C.who, u: here(), y: Math.round(scrollY), h: h })); } catch (e) { try { sessionStorage.removeItem(SK); } catch (x) {} } }
  if (matchMedia('(pointer:coarse)').matches && !ios && window.top === window) (function () {
    var prev = null; try { prev = JSON.parse(sessionStorage.getItem(SK)); } catch (e) {} if (prev && (prev.w !== C.who || prev.u === here())) prev = null; addEventListener('pagehide', snap);
    var ref = null; try { ref = document.referrer && new URL(document.referrer); } catch (e) {} if (!prev || !ref || ref.origin !== location.origin || history.length < 2 || path(ref).split('#')[0] !== prev.u.split('#')[0]) return;
    var s = null, un = null, dx = 0;
    function drop() { if (un) un.remove(); un = null; main.style.cssText = main.dataset.mn || ''; delete main.dataset.mn; B.classList.remove('mn-sw'); s = null; }
    function under() { un = el('iframe', 'mn-un'); un.setAttribute('sandbox', 'allow-same-origin'); un.setAttribute('aria-hidden', 'true'); un.tabIndex = -1; var hd = [].map.call(document.querySelectorAll('link[rel=stylesheet],style'), function (n) { return n.outerHTML; }).join(''); un.srcdoc = '<!doctype html><html lang="' + H.lang + '" dir="' + H.dir + '" class="' + H.className + '"><head><base href="' + document.baseURI.replace(/"/g, '') + '">' + hd + '</head><body class="' + B.className + '" style="overflow:hidden"><main class="' + main.className + '" style="transform:translateY(' + -prev.y + 'px)">' + prev.h + '</main></body></html>'; main.parentNode.insertBefore(un, main); }
    addEventListener('touchstart', function (e) { if (e.touches.length > 1 || s) return; var t = e.touches[0], x = RTL ? innerWidth - t.clientX : t.clientX; if (x > 36 || document.querySelector('dialog[open],#cp:not([inert])') || e.target.closest('input,textarea,select,[contenteditable],canvas') || !main.contains(e.target)) return; s = { x: t.clientX, y: t.clientY, on: 0, t: Date.now() }; dx = 0; }, { passive: true });
    addEventListener('touchmove', function (e) { if (!s) return; var t = e.touches[0]; dx = Math.max(0, (t.clientX - s.x) * (RTL ? -1 : 1)); if (!s.on) { if (Math.abs(t.clientY - s.y) > 12 && dx < 14) { s = null; return; } if (dx < 14) return; s.on = 1; main.dataset.mn = main.style.cssText; under(); B.classList.add('mn-sw'); } if (e.cancelable) e.preventDefault(); main.style.transform = 'translateX(' + (RTL ? -dx : dx) + 'px)'; }, { passive: false });
    function end(e) { if (!s) return; if (!s.on) { s = null; return; } var go = e.type === 'touchend' && (dx > innerWidth * .38 || dx > 60 && Date.now() - s.t < 260), x = go ? innerWidth : 0, f = function () { if (go) history.back(); setTimeout(drop, go ? 1200 : 0); }; if (calm()) return f(); s.on = 2; var a = main.animate([{ transform: 'translateX(' + (RTL ? -dx : dx) + 'px)' }, { transform: 'translateX(' + (RTL ? -x : x) + 'px)' }], { duration: 200, easing: 'ease-out', fill: 'forwards' }); a.onfinish = function () { if (!go) a.cancel(); f(); }; }
    addEventListener('touchend', end); addEventListener('touchcancel', end); addEventListener('pageshow', function (e) { if (e.persisted) { main.getAnimations().forEach(function (a) { a.cancel(); }); drop(); } });
  })();
  document.addEventListener('submit', function (e) { if (/\b(logout|switch)\b/.test(e.target.getAttribute('action') || '')) { removeEventListener('pagehide', snap); try { sessionStorage.removeItem(SK); } catch (x) {} } }, true);

  /* ---- 68: الجولة: ضوء ينتقل بين الأزرار ---- */
  function tour() {
    var L = C.tour.map(function (s) { var n = [].filter.call(document.querySelectorAll(s[0]), function (x) { var r = x.getBoundingClientRect(); return r.width && r.right > 8 && r.left < innerWidth - 8; })[0]; return n && { n: n, t: s[1], d: s[2] }; }).filter(Boolean), i = 0; if (!L.length) return;
    var D = el('dialog', 'mn-tr'), sp = el('i', 'mn-sp'), bx = el('div', 'mn-bx'), h = el('b'), p = el('p'), ct = el('small'), pv = el('button', 'btn-ghost', C.t.prev), nx = el('button', 'btn-primary'), x = el('button', 'mn-cl', C.t.skip), ft = el('div', 'mn-ft'); [pv, nx, x].forEach(function (b) { b.type = 'button'; }); h.id = 'mn-tt'; D.setAttribute('aria-labelledby', 'mn-tt'); bx.setAttribute('aria-live', 'polite');
    [ct, x].forEach(function (n) { bx.appendChild(n); }); bx.appendChild(h); bx.appendChild(p); ft.appendChild(pv); ft.appendChild(nx); bx.appendChild(ft); D.appendChild(sp); D.appendChild(bx); B.appendChild(D); D.showModal(); var was = null;
    function put(mv) { var s = L[i], r = s.n.getBoundingClientRect(), pad = 6, a = { x: r.left - pad, y: r.top - pad, w: r.width + pad * 2, h: Math.min(r.height, innerHeight * .6) + pad * 2 }; a.y = Math.max(4, a.y); a.x = Math.max(4, a.x); a.w = Math.min(a.w, innerWidth - a.x - 4);
      sp.style.cssText = 'left:' + a.x + 'px;top:' + a.y + 'px;width:' + a.w + 'px;height:' + a.h + 'px'; h.textContent = s.t; p.textContent = s.d; ct.textContent = (i + 1) + ' / ' + L.length; pv.hidden = !i; nx.textContent = i === L.length - 1 ? C.t.done : C.t.next;
      var w = bx.offsetWidth, hh = bx.offsetHeight, below = a.y + a.h + 14 + hh < innerHeight, above = a.y - 14 - hh > 0, X, Y; if (below || above) { X = a.x + a.w / 2 - w / 2; Y = below ? a.y + a.h + 14 : a.y - 14 - hh; } else { Y = a.y + 20; X = a.x + a.w + 14 + w < innerWidth ? a.x + a.w + 14 : a.x - w - 14; } X = Math.max(12, Math.min(innerWidth - w - 12, X)); Y = Math.max(12, Math.min(innerHeight - hh - 12, Y)); bx.style.left = X + 'px'; bx.style.top = Y + 'px';
      if (mv && was && !calm()) { sp.animate([{ transform: 'translate(' + (was.x - a.x) + 'px,' + (was.y - a.y) + 'px) scale(' + was.w / a.w + ',' + was.h / a.h + ')' }, { transform: 'none' }], { duration: 420, easing: 'cubic-bezier(.3,.8,.3,1)' }); bx.animate([{ opacity: 0 }, { opacity: 0, offset: .4 }, { opacity: 1 }], { duration: 420 }); } was = a; was.X = X; }
    function go(k) { i = k; L[i].n.scrollIntoView({ block: 'nearest' }); put(1); nx.focus(); }
    pv.onclick = function () { go(i - 1); }; nx.onclick = function () { i === L.length - 1 ? D.close() : go(i + 1); }; x.onclick = function () { D.close(); }; var rs = function () { put(); }; addEventListener('resize', rs); D.onclose = function () { removeEventListener('resize', rs); D.remove(); };
    D.addEventListener('keydown', function (e) { var d = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (!d) return; if (RTL) d = -d; if (L[i + d]) go(i + d); }); put(); nx.focus();
  }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-tour-go]'); if (!b) return; var d = b.closest('details'); if (d) d.open = false; tour(); });
  var early = window.mnQ; window.mnQ = null; if (early) tour();
})();
