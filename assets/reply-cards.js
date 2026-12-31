/* ثلاثة ردود مقترحة كبطاقات تُسحب إلى خانة الكتابة أو تُضغط. لا يُطلب شيء قبل ضغطة، ولا يُرسل شيء */
window.ReplyCards = function (o) { // host, into, run() -> Promise<[نص]>, put(text), w
  var W = o.w, calm = matchMedia('(prefers-reduced-motion:reduce)').matches, box = document.createElement('div'), b = document.createElement('button'), row = document.createElement('div'), seq = 0;
  box.className = 'rpc'; b.type = 'button'; b.className = 'rpc-b'; b.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M7 8h13v12H7zM4 16V4h13"/></svg><span></span>'; row.className = 'rpc-r'; row.setAttribute('role', 'group'); row.setAttribute('aria-label', W.t); row.hidden = true;
  function lab(t) { b.lastChild.textContent = t; } lab(W.t); box.append(b, row); o.host.insertBefore(box, o.host.contains(o.into) ? o.into : o.host.firstChild);
  function say(t, bad) { row.hidden = false; row.innerHTML = ''; var p = document.createElement('p'); p.className = 'rpc-m'; p.setAttribute('role', bad ? 'alert' : 'status'); p.textContent = t; row.appendChild(p); }
  function use(c, t) { o.put(t); row.hidden = true; row.innerHTML = ''; lab(W.t); }
  function card(t, i) {
    var c = document.createElement('button'), x0, y0, id = null, mv = false; c.type = 'button'; c.className = 'rpc-c'; c.dir = 'auto'; c.textContent = t; c.title = W.h;
    c.onclick = function () { if (!mv) use(c, t); };
    c.onpointerdown = function (e) { if (e.button) return; id = e.pointerId; x0 = e.clientX; y0 = e.clientY; mv = false; };
    c.onpointermove = function (e) { if (e.pointerId !== id) return; var x = e.clientX - x0, y = e.clientY - y0; if (!mv) { if (Math.abs(x) + Math.abs(y) < 8) return; mv = true; c.setPointerCapture(id); c.classList.add('on'); } c.style.transform = 'translate(' + x + 'px,' + y + 'px) rotate(' + Math.max(-6, Math.min(6, x / 30)) + 'deg)'; o.into.classList.toggle('rpc-in', over(e)); };
    function over(e) { var r = o.into.getBoundingClientRect(); return e.clientX > r.left - 12 && e.clientX < r.right + 12 && e.clientY > r.top - 24 && e.clientY < r.bottom + 24; }
    function up(e) { if (e.pointerId !== id) return; id = null; var hit = mv && e.type === 'pointerup' && over(e); o.into.classList.remove('rpc-in'); c.classList.remove('on'); if (hit) return use(c, t); var f = c.style.transform; c.style.transform = ''; if (mv && !calm) c.animate([{ transform: f }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.9,.3,1.2)' }); setTimeout(function () { mv = false; }, 0); }
    c.onpointerup = c.onpointercancel = up; row.appendChild(c); if (!calm) c.animate([{ transform: 'translateY(26px) rotate(' + (1 - i) * 5 + 'deg)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 300, delay: i * 80, fill: 'backwards', easing: 'cubic-bezier(.2,.8,.3,1.1)' });
  }
  b.onclick = function () { var me = ++seq; b.disabled = true; lab(W.l); say(W.l); o.run().then(function (l) { if (me !== seq || !box.isConnected) return; row.innerHTML = ''; l.slice(0, 3).forEach(card); lab(W.a); var p = document.createElement('p'); p.className = 'rpc-m'; p.textContent = W.h; row.appendChild(p); }).catch(function (e) { if (me === seq) { say(e && e.message || W.e, true); lab(W.t); } }).then(function () { if (me === seq) b.disabled = false; }); };
  return { off: function () { seq++; box.remove(); } };
};
/* المحادثات: الزر نفسه الذي كان يقترح ردًا واحدًا */
(function () {
  var f = document.getElementById('ibx-compose'), W = window.RCW; if (!f || !W) return; var ta = f.elements.message, h = document.createElement('div'); h.className = 'mx-3 mt-2'; f.before(h);
  window.ReplyCards({ host: h, into: f, w: W, put: function (t) { var p = ta.value; ta.value = t; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); if (p.trim() && window.fxToast) { var m = window.fxToast(W.r, 'success'), u = document.createElement('button'); u.type = 'button'; u.className = 'ms-2 underline font-bold'; u.textContent = W.u; u.onclick = function () { u.remove(); if (ta.value === t) { ta.value = p; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.focus(); } }; if (m && m.appendChild) m.appendChild(u); } },
    run: function () { var d = new FormData(), th = document.getElementById('thread'); d.append('task', 'reply'); d.append('many', 1); d.append('text', ta.value); d.append('context', th ? th.innerText.replace(/\n{3,}/g, '\n\n').slice(-3000) : ''); return fetch('index.php?p=ai_task', { method: 'POST', body: d, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } }).then(function (r) { return r.json(); }, function () { throw new Error(W.e); }).then(function (j) { if (j.error || !j.list) throw new Error(j.error || W.e); return j.list; }); } });
})();
