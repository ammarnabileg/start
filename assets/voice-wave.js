/* مشغّل التسجيل الصوتي: موجة من الصوت نفسه، والنص يضيء مع التقدم. إن لم يسمح مصدر الملف بقراءته ظهر شريط تقدم بلا موجة */
(function () {
  var W = window.VWW; if (!W) return; var N = 44, now = null;
  function mk(t, c) { var d = document.createElement(t); d.className = c; return d; }
  function tm(s) { s = isFinite(s) ? Math.max(0, Math.round(s)) : 0; return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function up(a) {
    if (a.dataset.vw) return; a.dataset.vw = 1;
    var w = mk('div', 'vw'), b = mk('button', 'vw-p'), s = mk('div', 'vw-s'), t = mk('span', 'vw-t'), sp = mk('button', 'vw-x'), bars = [], got = false, raf = 0, words = [], ends = [], P = [1, 1.5, 2], pi = 0;
    b.type = sp.type = 'button'; sp.textContent = '1×'; sp.setAttribute('aria-label', W.s); t.dir = sp.dir = 'ltr'; s.tabIndex = 0; s.setAttribute('role', 'slider'); s.setAttribute('aria-label', W.k); s.dir = 'ltr';
    for (var i = 0; i < N; i++) { var x = mk('i', ''); s.appendChild(x); bars.push(x); }
    w.append(b, s, t, sp); a.controls = false; a.hidden = true; a.after(w);
    function ico() { b.setAttribute('aria-label', a.paused ? W.p : W.h); b.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' + (a.paused ? 'M7 4l13 8-13 8z' : 'M6 4h4v16H6zM14 4h4v16h-4z') + '"/></svg>'; }
    var tx = a.closest('.pd-voice'), tp = tx && tx.nextElementSibling && tx.nextElementSibling.tagName === 'P' ? tx.nextElementSibling : null;
    // كلمات النص: زمن كل كلمة تقديري بحسب طولها، فلا توقيت محفوظ مع التفريغ
    function split() { if (words.length || !tp) return; var l = tp.textContent.split(/(\s+)/), sum = 0; tp.textContent = ''; l.forEach(function (k) { if (!k.trim()) return tp.append(k); var z = mk('span', 'vw-w'); z.textContent = k; tp.append(z); words.push(z); sum += k.length + 2 + (/[.،,؟?!]$/.test(k) ? 4 : 0); ends.push(sum); }); ends = ends.map(function (e) { return e / (sum || 1); }); }
    function draw() { var d = a.duration || 0, p = d ? a.currentTime / d : 0; bars.forEach(function (x, i) { x.classList.toggle('on', i / N < p); }); t.textContent = tm(a.currentTime) + (isFinite(d) && d ? ' / ' + tm(d) : ''); s.setAttribute('aria-valuemin', 0); s.setAttribute('aria-valuemax', Math.round(d) || 0); s.setAttribute('aria-valuenow', Math.round(a.currentTime)); s.setAttribute('aria-valuetext', tm(a.currentTime)); words.forEach(function (z, i) { z.classList.toggle('on', p > 0 && (i ? ends[i - 1] : 0) <= p); }); if (tp) tp.classList.toggle('vw-tx', p > 0 && p < 1); }
    function loop() { draw(); raf = a.paused ? 0 : requestAnimationFrame(loop); }
    function peaks() { // مرة واحدة عند أول تشغيل، والصوت الذي نُزّل للموجة هو نفسه الذي يُشغَّل
      if (got || !window.AudioContext) return Promise.resolve(); got = true;
      return fetch(a.currentSrc || a.src).then(function (r) { if (!r.ok || +r.headers.get('content-length') > 8e6) throw 0; return r.blob(); }).then(function (f) { var c = new AudioContext(); return f.arrayBuffer().then(function (z) { return c.decodeAudioData(z); }).then(function (d) { var h = d.getChannelData(0), k = Math.floor(h.length / N), m = 0, v = []; for (var i = 0; i < N; i++) { var q = 0; for (var j = 0; j < k; j += 8) q = Math.max(q, Math.abs(h[i * k + j])); v.push(q); m = Math.max(m, q); } bars.forEach(function (x, i) { x.style.transform = 'scaleY(' + Math.max(.12, v[i] / (m || 1)) + ')'; }); w.classList.add('ok'); a.src = URL.createObjectURL(f); }).finally(function () { c.close(); }); }).catch(function () {});
    }
    b.onclick = function () { if (!a.paused) return a.pause(); split(); b.disabled = true; peaks().then(function () { b.disabled = false; if (now && now !== a) now.pause(); now = a; return a.play(); }).catch(function () { t.textContent = W.e; }); };
    a.addEventListener('play', function () { ico(); if (!raf) loop(); }); ['pause', 'ended', 'loadedmetadata', 'seeked'].forEach(function (k) { a.addEventListener(k, function () { ico(); draw(); }); }); a.addEventListener('error', function () { t.textContent = W.e; });
    sp.onclick = function () { pi = (pi + 1) % 3; a.defaultPlaybackRate = a.playbackRate = P[pi]; sp.textContent = P[pi] + '×'; };
    s.onclick = function (e) { if (!a.duration) return; var r = s.getBoundingClientRect(); a.currentTime = a.duration * Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)); draw(); };
    s.onkeydown = function (e) { var d = { ArrowRight: 5, ArrowLeft: -5 }[e.key]; if (!d || !a.duration) return; e.preventDefault(); e.stopPropagation(); a.currentTime = Math.max(0, Math.min(a.duration, a.currentTime + d)); draw(); };
    ico(); draw();
  }
  function all(r) { r.querySelectorAll(W.q).forEach(up); }
  all(document); var rt = document.querySelector(W.r); if (rt) new MutationObserver(function () { all(rt); }).observe(rt, { childList: true, subtree: true });
})();
