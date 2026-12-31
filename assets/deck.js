/* مراجعة بالسحب: بطاقة واحدة أمامك، يمين أو يسار، مع أزرار وأسهم وتراجع. تستعملها صفحة العملاء والبريد
   Deck({ W, h, items, card(item), keep:{l,fn}, drop:{l,fn}, more:[{l,fn}], next(), done(n) }) والدالة fn تعيد وعدًا بدالة التراجع */
(function () {
  var RM = matchMedia('(prefers-reduced-motion:reduce)');
  function el(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function btn(c, x) { var b = el('button', c, x); b.type = 'button'; return b; }
  window.Deck = function (o) {
    var W = o.W, q = o.items.slice(), D = el('dialog', 'dk'), H = el('header'), h = el('h2', '', o.h), n = el('span', 'dk-n'), X = btn('dk-x', '×'), bar = el('i', 'dk-b'), S = el('div', 'dk-s'), F = el('footer'), er = el('p', 'dk-e'), hs = [], did = 0, all = q.length, top = null, wait = 0, closed = false;
    h.id = 'dk-h'; D.setAttribute('aria-labelledby', 'dk-h'); X.setAttribute('aria-label', W.close); n.setAttribute('role', 'status'); er.setAttribute('role', 'alert'); [h, n, X].forEach(function (x) { H.appendChild(x); });
    var L = btn('dk-a no', o.drop.l), R = btn('dk-a ok', o.keep.l), Z = btn('btn-ghost', W.skip), U = btn('btn-ghost', W.undo), row = el('div', 'dk-r'), sub = el('div', 'dk-m'); row.dir = 'ltr'; L.dir = R.dir = 'auto'; row.appendChild(L); row.appendChild(R); F.appendChild(row); (o.more || []).forEach(function (m) { var b = btn('btn-ghost', m.l); b.onclick = function () { if (top) m.go ? m.go(q[0], D) : out(m.fn, 0, 1); }; sub.appendChild(b); }); sub.appendChild(Z); sub.appendChild(U); F.appendChild(sub); F.appendChild(el('p', 'dk-t', W.hint));
    [H, bar, er, S, F].forEach(function (x) { D.appendChild(x); }); document.body.appendChild(D);
    function draw(from) {
      S.textContent = ''; n.textContent = q.length ? W.left.replace('%s', q.length) : ''; bar.style.transform = 'scaleX(' + (all ? did / all : 1) + ')'; U.disabled = !hs.length || !!wait; [L, R, Z].forEach(function (b) { b.disabled = !q.length; }); [].forEach.call(sub.children, function (b) { if (b !== U) b.disabled = !q.length; });
      if (!q.length) { top = null; if (wait) return; var e = el('div', 'dk-0'); e.appendChild(el('b', '', o.zero)); if (did) e.appendChild(el('span', '', W.sum.replace('%s', did))); S.appendChild(e); if (D.open) (hs.length && !U.disabled ? U : X).focus(); if (o.next) o.next().then(function (l) { if (closed || !l.length) return; q = l; all = did + l.length; draw(); }); return; }
      [1, 0].forEach(function (i) { if (!q[i]) return; var c = el('article', 'dk-c' + (i ? ' b' : '')), g = el('span', 'dk-g'); c.appendChild(g); c.appendChild(o.card(q[i])); S.appendChild(c); if (i) { c.inert = true; return; } top = c; c.tabIndex = -1; hold(c, g); });
      if (D.open && (!D.contains(document.activeElement) || document.activeElement === D || document.activeElement.disabled)) top.focus({ preventScroll: true }); // تبديل البطاقة لا يُخرج لوحة المفاتيح من النافذة
      if (from && !RM.matches) top.animate([{ transform: 'translateX(' + from * 120 + '%) rotate(' + from * 14 + 'deg)' }, { transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' }); else if (!RM.matches) top.animate([{ transform: 'translateY(10px) scale(.96)' }, { transform: 'none' }], { duration: 200, easing: 'ease-out' });
    }
    function out(fn, dir, act) {
      if (!top) return; var it = q.shift(), c = top, r = c.getBoundingClientRect(); er.textContent = ''; did++; var m = /translateX?\((-?[\d.]+)px/.exec(c.style.transform), x0 = m ? +m[1] : 0;
      if (!RM.matches) { var g = c.cloneNode(true); g.className = 'dk-c dk-f'; g.inert = true; g.style.cssText = 'left:' + (r.left - x0) + 'px;top:' + r.top + 'px;width:' + c.offsetWidth + 'px;height:' + c.offsetHeight + 'px'; D.appendChild(g); g.animate([{ transform: c.style.transform || 'none', opacity: 1 }, { transform: dir ? 'translateX(' + dir * 130 + '%) rotate(' + dir * 18 + 'deg)' : 'translateY(-60%) scale(.9)', opacity: 0 }], { duration: 280, easing: 'ease-in', fill: 'forwards' }).onfinish = function () { g.remove(); }; }
      if (!act) { var sk = { it: it, dir: 0, un: null }; hs.push(sk); draw(); return; }
      wait++; draw(); var k = { it: it, dir: dir };
      Promise.resolve().then(function () { return fn(it); }).then(function (u) { wait--; if (u) { k.un = u; hs.push(k); } if (closed) return; q.length ? (U.disabled = !hs.length || !!wait) : draw(); }, function (e) { wait--; did--; q.unshift(it); er.textContent = e && e.message || W.err; if (!closed) draw(dir); });
    }
    function undo() { var k = hs.pop(); if (!k) return; er.textContent = ''; if (!k.un) { did--; q.unshift(k.it); return draw(k.dir); } wait++; U.disabled = true; k.un().then(function () { wait--; did--; q.unshift(k.it); draw(k.dir); }, function (e) { wait--; hs.push(k); er.textContent = e && e.message || W.err; draw(); }); }
    function hold(c, g) {
      var x0, y0, id = null, dx = 0, t0, on = false;
      c.addEventListener('pointerdown', function (e) { if (e.button || e.target.closest('a,button')) return; id = e.pointerId; x0 = e.clientX; y0 = e.clientY; dx = 0; t0 = e.timeStamp; on = false; });
      c.addEventListener('pointermove', function (e) { if (e.pointerId !== id) return; dx = e.clientX - x0; if (!on) { if (Math.abs(dx) < 8) return; if (Math.abs(e.clientY - y0) > Math.abs(dx)) { id = null; return; } on = true; c.setPointerCapture(id); } c.style.transform = 'translateX(' + dx + 'px) rotate(' + dx / 22 + 'deg)'; g.textContent = dx > 0 ? o.keep.l : o.drop.l; g.className = 'dk-g ' + (dx > 0 ? 'ok' : 'no'); g.style.opacity = Math.min(1, Math.abs(dx) / 90); });
      function end(e) { if (e.pointerId !== id) return; id = null; if (!on) return; var v = dx / Math.max(1, e.timeStamp - t0); if (e.type === 'pointerup' && (Math.abs(dx) > 110 || (Math.abs(dx) > 40 && Math.abs(v) > .6))) return dx > 0 ? out(o.keep.fn, 1, 1) : out(o.drop.fn, -1, 1); var f = c.style.transform; c.style.transform = ''; g.style.opacity = 0; if (!RM.matches) c.animate([{ transform: f }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.3,1.4,.5,1)' }); }
      c.addEventListener('pointerup', end); c.addEventListener('pointercancel', end);
    }
    R.onclick = function () { out(o.keep.fn, 1, 1); }; L.onclick = function () { out(o.drop.fn, -1, 1); }; Z.onclick = function () { out(null, 0); }; U.onclick = undo; X.onclick = function () { D.close(); };
    D.addEventListener('keydown', function (e) { if (e.ctrlKey || e.metaKey || e.altKey) return; var k = e.key; e.stopPropagation(); if (k === 'ArrowRight') R.click(); else if (k === 'ArrowLeft') L.click(); else if (k === 'ArrowDown') Z.click(); else if (k === 'z' || k === 'Z' || k === 'Backspace') U.disabled || undo(); else return; e.preventDefault(); });
    D.addEventListener('close', function () { closed = true; D.remove(); if (o.done) o.done(did); }); draw(); D.showModal(); R.focus(); return D;
  };
})();
