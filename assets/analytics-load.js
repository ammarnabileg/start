/* التحليلات: تحميل الأقسام، وتبديل الأرقام المحفوظة بالأحدث دون إعادة فتح الصفحة */
(function () {
  var C = window.ANL; if (!C) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  function runScripts(box, key) {
    var list = $$('script', box).filter(function (x) { return !x.type || /javascript|module/.test(x.type); }), i = 0; // بيانات JSON ليست سكربتًا
    (function next() {
      if (i >= list.length) return; var o = list[i++], n = uxScript(o, key);
      if (o.src) { if (/analytics-(ux|load)/.test(o.src) || $('script[src="' + o.getAttribute('src') + '"]') !== o && $('script[src="' + o.getAttribute('src') + '"]')) return next(); n.src = o.src; n.onload = n.onerror = next; o.replaceWith(n); }
      else { if (/window\.AN[XL]\s*=/.test(o.textContent)) { o.remove(); return next(); } n.textContent = o.textContent; o.replaceWith(n); next(); }
    })();
  }
  function get(src, fresh) {
    return fetch(src + '&solo=1' + (fresh ? '&fresh=1' : ''), { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html'), m = d.getElementById('an-main'); if (!m) throw 0; m.uxk = uxKey(d); return m;
    });
  }
  // الصناديق المعروضة: مكان المحتوى ورابطه
  var touched = new WeakSet();
  function put(box, m, main) {
    var h = box.offsetHeight; box.style.minHeight = h + 'px';
    if (main) { box.innerHTML = ''; while (m.firstChild) box.appendChild(document.importNode(m.firstChild, true)), m.removeChild(m.firstChild); }
    else { box.innerHTML = ''; box.appendChild(document.importNode(m, true)); box.firstChild.removeAttribute('id'); }
    runScripts(box, m.uxk); setTimeout(function () { box.style.minHeight = ''; }, 400);
  }
  ['pointerdown', 'keydown'].forEach(function (t) { document.addEventListener(t, function (e) { var b = e.target.closest && e.target.closest('.anx-body,#an-main'); if (b) touched.add(b); }, true); });

  /* ---------- وقت الأرقام وزر التحديث ---------- */
  var btn = $('#an-fresh'), at = {}, busy = 0;
  function ago(s) { var m = Math.round((Date.now() / 1000 - s) / 60); return m < 1 ? C.now : m < 60 ? C.min.replace('%s', m) : C.hour.replace('%s', Math.round(m / 60)); }
  function label() { if (!btn) return; var v = Object.keys(at).map(function (k) { return at[k]; }); btn.classList.toggle('on', busy > 0); btn.setAttribute('aria-busy', busy > 0 ? 'true' : 'false'); $('span', btn).textContent = busy ? C.busy : (v.length ? ago(Math.min.apply(null, v)) : ''); }
  function note(k, box) { var o = $('.an-old', box); at[k] = o ? +o.dataset.at : Date.now() / 1000; label(); return !!o; }
  // نسخة محفوظة قديمة: نطلب الأحدث ونبدّلها، إلا إذا بدأ العمل داخل القسم فلا نمحو ما فتحه
  function renew(k, box, src, main, force) {
    busy++; label();
    return get(src, true).then(function (m) { if (!force && touched.has(box)) { at[k] = at[k] || 0; return; } put(box, m, main); note(k, box); }).catch(function () {}).then(function () { busy--; label(); });
  }
  function load(sec, cb) {
    cb = cb || function () {};
    if (!sec.dataset.src || sec.dataset.st) return cb(); sec.dataset.st = '1';
    var b = $('.anx-body', sec);
    get(sec.dataset.src).then(function (m) { put(b, m); sec.dataset.st = '2'; if (note(sec.id, b)) renew(sec.id, b, sec.dataset.src); cb(); }).catch(function () {
      b.innerHTML = ''; var p = document.createElement('p'), x = document.createElement('button'); p.className = 'anx-err'; p.setAttribute('role', 'alert'); p.textContent = C.fail + ' ';
      x.type = 'button'; x.className = 'link'; x.textContent = C.retry; x.onclick = function () { b.innerHTML = '<div class="anx-skel"><i></i><i></i></div>'; delete sec.dataset.st; load(sec); };
      p.appendChild(x); b.appendChild(p); cb();
    });
  }
  var main = $('#an-main'), first = $('.anx-first'), secs = $$('.anx-sec:not(.anx-first)');
  if (main && main.dataset.src) { if (note('main', main)) renew('main', main, main.dataset.src, true); }
  if (first) load(first);
  setInterval(label, 30000);
  if (btn) btn.addEventListener('click', function () {
    if (busy) return; busy++; label();
    fetch(C.reset, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': ($('meta[name=csrf-token]') || {}).content || '', 'X-Requested-With': 'fetch' } }).catch(function () {}).then(function () {
      busy--; touched = new WeakSet();
      if (main && main.dataset.src) renew('main', main, main.dataset.src, true, true);
      if (first && first.dataset.st === '2') renew(first.id, $('.anx-body', first), first.dataset.src, false, true);
      secs.forEach(function (s) { if (s.dataset.st === '2') renew(s.id, $('.anx-body', s), s.dataset.src, false, true); }); label();
    });
  });

  /* ---------- حسابات الجمهور: حساب واحد في كل مرة ---------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-an-pick]'); if (!t) return; var w = t.closest('[data-an-picks]');
    $$('[data-an-pick]', w).forEach(function (x) { x.setAttribute('aria-pressed', x === t ? 'true' : 'false'); });
    $$('[data-an-pane]', w).forEach(function (x) { x.hidden = x.dataset.anPane !== t.dataset.anPick; });
  });
  if (!C.nav) return;

  /* ---------- الأقسام في صفحة واحدة ---------- */
  var nav = document.createElement('nav'); nav.className = 'anx-nav'; nav.setAttribute('aria-label', C.navL); nav.innerHTML = C.nav; $('#an-bar').appendChild(nav);
  nav.addEventListener('click', function (e) { var a = e.target.closest('a'); if (!a) return; e.preventDefault(); var t = $(a.getAttribute('href')); if (!t) return; if (t.classList.contains('anx-shut')) $('.anx-h', t).click(); load(t); scrollTo({ top: t.getBoundingClientRect().top + scrollY - 150, behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); });
  // المرور على اسم القسم يبدأ تحميله قبل الضغط
  nav.addEventListener('pointerover', function (e) { var a = e.target.closest('a'), t = a && $(a.getAttribute('href')); if (t) load(t); });
  var mob = matchMedia('(max-width:767px)').matches;
  // الجوال: الأقسام مطويّة ويُحمَّل ما يُفتح فقط
  if (mob) secs.forEach(function (s) {
    var h = $('.anx-h', s); s.classList.add('anx-shut'); h.setAttribute('role', 'button'); h.tabIndex = 0; h.setAttribute('aria-expanded', 'false');
    var tg = function () { var on = s.classList.toggle('anx-shut'); h.setAttribute('aria-expanded', String(!on)); if (!on) load(s); };
    h.addEventListener('click', function (e) { if (!e.target.closest('a')) tg(); }); h.addEventListener('keydown', function (e) { if (e.target === h && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); tg(); } });
  });
  else {
    var io = new IntersectionObserver(function (es) { es.forEach(function (x) { if (x.isIntersecting) { io.unobserve(x.target); load(x.target); } }); }, { rootMargin: '700px 0px' });
    secs.forEach(function (s) { io.observe(s); });
  }
  var all = [$('#an-s-overview')].concat(secs), tick = 0;
  function mark() {
    tick = 0; var k = 'overview'; all.forEach(function (x) { if (x && x.getBoundingClientRect().top <= 190) k = x.id.replace('an-s-', ''); });
    $$('a', nav).forEach(function (a) { var on = a.dataset.k === k; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
  }
  addEventListener('scroll', function () { if (!tick) tick = requestAnimationFrame(mark); }, { passive: true }); mark();
})();
