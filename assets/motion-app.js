/* حركات البيانات داخل الصفحات. الصفحات تستدعيها بـ window.MO، وتعمل كما هي إن غابت. البيانات تظهر فورًا، والحركة فوقها */
(function () {
  var mq = matchMedia('(prefers-reduced-motion:reduce)'), RTL = document.documentElement.dir === 'rtl', E = 'cubic-bezier(.2,.8,.2,1)';
  function calm() { return mq.matches || document.hidden || !document.body.animate; }
  function all(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function seen(r) { return r.width > 0 && r.bottom > 0 && r.top < innerHeight; }
  var WS = (document.querySelector('[data-ws]') || { dataset: {} }).dataset.ws || (window.WS_ID || ''), PG = (new URLSearchParams(location.search).get('p') || location.pathname) + '|' + WS;
  function mem(k, v) { try { if (v === undefined) return JSON.parse(sessionStorage.getItem('mo:' + k)); sessionStorage.setItem('mo:' + k, JSON.stringify(v)); } catch (e) {} return null; }
  function view(el, f) { if (!window.IntersectionObserver) return f(); var o = new IntersectionObserver(function (l) { if (l[0].isIntersecting) { o.disconnect(); if (!calm()) f(); } }, { threshold: .2 }); o.observe(el); }

  /* ينزلق كل عنصر من مكانه القديم إلى الجديد: صورة قبل التغيير، ثم play بعده */
  function snap(root, sel, key) {
    var was = new Map(), id = function (x) { return key && x.dataset[key] || x; };
    if (!calm()) all(sel, root).forEach(function (x) { var r = x.getBoundingClientRect(); if (seen(r)) was.set(id(x), r); });
    return function () { if (calm() || !was.size) return; var n = 0;
      all(sel, root).forEach(function (x) { if (n > 60) return; var a = was.get(id(x)); if (!a) return; var b = x.getBoundingClientRect(), dx = a.left - b.left, dy = a.top - b.top; if (!b.width || !dx && !dy || Math.abs(dy) > 2 * innerHeight) return; n++; x.animate([{ transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' }], { duration: 280, easing: E }); }); };
  }
  /* نفسها حين يأتي الجديد من الخادم بعد قليل */
  function track(root, sel, key) { if (calm() || !root) return; var go = snap(root, sel, key), o = new MutationObserver(function () { o.disconnect(); clearTimeout(t); go(); }), t = setTimeout(function () { o.disconnect(); }, 4000); o.observe(root, { childList: true }); }

  /* الرقم من قيمته السابقة إلى الحالية، ثم يضيء لحظة */
  function flash(el) { if (!calm()) el.animate([{ backgroundColor: 'rgb(7 130 72 / .28)' }, { backgroundColor: 'rgb(7 130 72 / 0)' }], { duration: 1100, easing: 'ease-out' }); }
  function num(el, from, lit) {
    var raw = el.textContent.trim(), m = raw.match(/^(\+?)(\d[\d,]*)$/); if (!m || calm()) return; var to = +m[2].replace(/,/g, ''), t0 = performance.now(); if (from === to) return;
    (function f() { if (!el.isConnected) return; var p = document.hidden ? 1 : Math.min(1, (performance.now() - t0) / 450); el.textContent = p < 1 ? m[1] + Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US') : raw; if (p < 1) requestAnimationFrame(f); else if (lit) flash(el); })();
  }
  function nums() {
    var L = all('.ui-kpi>b,.an-kpi bdi'); if (!L.length) return; var old = mem('n:' + PG) || {}, now = {};
    L.forEach(function (b) { var c = b.closest('.ui-kpi'), k = c.textContent.replace(b.textContent, '').replace(/[\d.,%+\-]+/g, '').trim().slice(0, 60), m = b.textContent.trim().match(/^\+?(\d[\d,]*)$/); if (!m || k in now) return; now[k] = +m[1].replace(/,/g, '');
      if (k in old) { if (old[k] !== now[k]) num(b, old[k], true); } else if (c.classList.contains('an-kpi') && now[k]) num(b, 0); });
    mem('n:' + PG, now);
  }

  /* الأشرطة تمتلئ واحدًا بعد الآخر، ومن بلغ الهدف يلمع مرة */
  function fill(L, gap) { L.forEach(function (b, i) { b.style.transformOrigin = RTL ? '100% 50%' : '0 50%'; b.animate([{ transform: 'scaleX(0)' }, { transform: 'none' }], { duration: 520, delay: i * (gap || 0), fill: 'backwards', easing: E }); }); }
  function flow(root, sel, gap) { if (!root || calm()) return; var L = all(sel, root); if (L.length) view(root, function () { fill(L, gap == null ? 140 : gap); }); }
  function goals() { all('.glx [role=progressbar]').forEach(function (p) { if (p._mo) return; p._mo = 1; view(p, function () { fill([p.firstElementChild]); if (+p.getAttribute('aria-valuenow') < 100) return; var s = document.createElement('i'); s.className = 'mo-sh'; s.setAttribute('aria-hidden', 'true'); p.appendChild(s); s.animate([{ transform: 'translateX(-120%)' }, { transform: 'translateX(320%)' }], { duration: 900, delay: 480, fill: 'both' }).onfinish = function () { s.remove(); }; }); }); }

  /* عنصر يطير من مكان إلى مكانه */
  function fly(el, from) { if (!el || !from || calm()) return; var a = from.getBoundingClientRect ? from.getBoundingClientRect() : from, b = el.getBoundingClientRect(); if (!b.width) return; el.animate([{ transform: 'translate(' + (a.left + a.width / 2 - b.left - b.width / 2) + 'px,' + (a.top + a.height / 2 - b.top - b.height / 2) + 'px) scale(.9)', opacity: .5 }, { transform: 'none', opacity: 1 }], { duration: 300, easing: E }); }
  function land(el) { if (el && !calm()) el.animate([{ transform: 'translateY(-26px) scale(1.08) rotate(-2deg)', opacity: 0 }, { transform: 'translateY(3px) scale(1) rotate(.6deg)', opacity: 1, offset: .65 }, { transform: 'none', opacity: 1 }], { duration: 460, easing: 'ease-out' }); }
  /* ما ظهر أول مرة منذ آخر زيارة في هذه النافذة */
  function fresh(k, ids) { ids = ids.map(String); var was = mem('f:' + k + '|' + WS); mem('f:' + k + '|' + WS, ids.slice(-1500)); return was ? ids.filter(function (x) { return was.indexOf(x) < 0; }) : []; }
  /* يضيء ما تغيّرت حالته واحدًا بعد الآخر */
  var lit = {}; function light(L) { var i = 0; L.forEach(function (x) { var k = x.textContent; if (lit[k]) return; lit[k] = 1; if (!calm()) x.animate([{ transform: 'scale(.86)', opacity: .35 }, { transform: 'scale(1.05)', opacity: 1, offset: .6 }, { transform: 'none' }], { duration: 420, delay: 130 * i++, fill: 'backwards', easing: 'ease-out' }); }); }
  var tk = {}; function tick(el, chat, st) { var o = tk[chat]; tk[chat] = st; if (!el || !o || o === st || calm()) return; all('path', el).forEach(function (p) { p.setAttribute('pathLength', 1); p.animate([{ strokeDasharray: '1', strokeDashoffset: 1 }, { strokeDasharray: '1', strokeDashoffset: 0 }], { duration: 420, easing: 'ease-out' }); }); el.animate([{ opacity: .3 }, { opacity: 1 }], { duration: 420 }); }
  function clear(img) { if (!img || calm()) return; var go = function () { img.animate([{ filter: 'blur(18px)', opacity: .4 }, { filter: 'blur(0)', opacity: 1 }], { duration: 700, easing: 'ease-out' }); }; img.complete ? go() : img.addEventListener('load', go, { once: true }); }
  /* آخر الكلمات المكتوبة بتدرّج لوني */
  function tail(md) { if (mq.matches) return; var w = document.createTreeWalker(md, 4), n, x = null; while ((n = w.nextNode())) if (n.data.trim()) x = n; if (!x) return; var m = x.data.match(/(?:\S+\s*){1,3}$/); if (!m) return; var s = document.createElement('span'); s.className = 'mo-w'; s.textContent = m[0]; x.data = x.data.slice(0, m.index); x.after(s); }
  /* صورة السحب مائلة قليلًا */
  function tilt(e, c) { if (mq.matches || !e.dataTransfer.setDragImage) return; var b = c.getBoundingClientRect(), h = document.createElement('div'), k = c.cloneNode(true); h.className = 'mo-dg'; h.style.width = b.width + 40 + 'px'; k.style.cssText = 'width:' + b.width + 'px;transform:rotate(' + (RTL ? -3 : 3) + 'deg);margin:20px'; k.removeAttribute('id'); h.appendChild(k); c.parentNode.appendChild(h); e.dataTransfer.setDragImage(h, e.clientX - b.left + 20, e.clientY - b.top + 20); setTimeout(function () { h.remove(); }, 0); }

  window.MO = { calm: calm, mem: mem, page: PG, snap: snap, track: track, num: num, flash: flash, flow: flow, goals: goals, fly: fly, land: land, fresh: fresh, light: light, tick: tick, clear: clear, tail: tail, tilt: tilt };
  nums(); goals(); flow(document.getElementById('acp-funnel'), '.acp-fbar'); all('.rp-sd').length && flow(document.querySelector('.rp-sd').parentNode, '.rp-sd .h-full', 90);
})();
