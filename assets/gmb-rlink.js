/* رابط كتابة تقييم Google لكل فرع مع رمز QR للطباعة. الرابط من Google نفسه، ولا يُرسل شيء لأحد */
(function () {
  var S = window.GRL, d = document.getElementById('grl'), op = document.getElementById('grl-open'); if (!S || !d || !op) return;
  var $ = function (i) { return document.getElementById(i); }, sel = $('grl-loc'), box = $('grl-box'), st = $('grl-st'), url = '', run = 0;
  function name() { return sel.options[sel.selectedIndex].text.split(' · ')[0]; }
  function qr(cs) { var q = qrcode(0, 'M'); q.addData(url); q.make(); return { q: q, svg: q.createSvgTag({ cellSize: cs, margin: 8 }) }; }
  function load() {
    var my = ++run; url = ''; box.hidden = true; st.textContent = S.load; if (!sel.value) { st.textContent = S.pick; return; }
    fetch('index.php?p=gmb_reviews&rlink=1&loc=' + encodeURIComponent(sel.value), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) {
      if (my !== run) return; if (!j.url) { st.textContent = j.error || S.err; return; }
      url = j.url; st.textContent = ''; $('grl-url').value = url; $('grl-qr').innerHTML = qr(5).svg; $('grl-go').href = url; box.hidden = false;
    }).catch(function () { if (my === run) st.textContent = S.err; });
  }
  op.onclick = function () { d.showModal(); load(); }; sel.onchange = load; $('grl-x').onclick = function () { d.close(); };
  $('grl-copy').onclick = function () { var b = this, l = b.textContent, i = $('grl-url'); function done(m) { b.textContent = m; setTimeout(function () { b.textContent = l; }, 1500); } if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { done(S.ok); }, function () { i.select(); done(S.no); }); else { i.select(); done(S.no); } };
  $('grl-png').onclick = function () {
    var q = qr(5).q, n = q.getModuleCount(), k = Math.ceil(1000 / (n + 8)), c = document.createElement('canvas'), x = c.getContext('2d'); c.width = c.height = k * (n + 8); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.fillStyle = '#000';
    for (var i = 0; i < n; i++) for (var j = 0; j < n; j++) if (q.isDark(i, j)) x.fillRect((j + 4) * k, (i + 4) * k, k, k);
    var a = document.createElement('a'); a.href = c.toDataURL('image/png'); a.download = 'google-review-qr.png'; a.click();
  };
  $('grl-print').onclick = function () {
    var f = document.createElement('iframe'); f.style.cssText = 'position:fixed;width:0;height:0;border:0'; document.body.append(f); var w = f.contentDocument; w.documentElement.dir = document.documentElement.dir;
    w.body.style.cssText = 'font-family:sans-serif;text-align:center;padding:40px'; var h = w.createElement('h1'), p = w.createElement('p'), q = w.createElement('div'); h.textContent = name(); p.textContent = S.ask; p.style.fontSize = '22px'; q.innerHTML = qr(10).svg; w.body.append(h, p, q);
    f.contentWindow.focus(); f.contentWindow.print(); setTimeout(function () { f.remove(); }, 60000);
  };
})();
