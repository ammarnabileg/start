/* اسأل Copilot: المحادثة في ذاكرة الصفحة فقط */
(function () {
  var W = document.getElementById('mcp'); if (!W) return;
  var T = JSON.parse(document.getElementById('mcp-j').textContent), L = W.querySelector('.mcp-l'), F = W.querySelector('.mcp-f'), conv = '', busy = false, NB = document.querySelector('[data-mc-new]'), OFF = document.querySelector('[data-mc-off]');
  function say(m, k) { if (window.fxToast) fxToast(m, k); }
  function post(d) { var f = new FormData(); for (var k in d) f.append(k, d[k]); return fetch(W.dataset.u, { method: 'POST', body: f, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (r) { return r.json(); }).catch(function () { return { error: T.err }; }); }
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function inl(s) { // يُهرّب النص أولًا، ثم يُسمح بتنسيقات محدودة وروابط https فقط
    return esc(s).split(/(`[^`]+`)/).map(function (p, i) {
      if (i % 2) return '<code dir="ltr">' + p.slice(1, -1) + '</code>';
      return p.split(/(\[[^\]]+\]\(https:\/\/[^\s)]+\))/).map(function (q, j) { var m = j % 2 && /^\[([^\]]+)\]\((.+)\)$/.exec(q); return m ? '<a href="' + m[2] + '" target="_blank" rel="noopener noreferrer">' + m[1] + '</a>' : q.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>'); }).join('');
    }).join('');
  }
  function md(s) {
    var h = '', li = '', tb = []; function end() { if (li) { h += '</' + li + '>'; li = ''; } if (tb.length) { h += '<div class="mcp-t"><table>' + tb.map(function (r, i) { return '<tr>' + r.map(function (c) { var k = i ? 'td' : 'th'; return '<' + k + '>' + inl(c) + '</' + k + '>'; }).join('') + '</tr>'; }).join('') + '</table></div>'; tb = []; } }
    String(s).split(/\r?\n/).forEach(function (l) {
      var m; l = l.trim();
      if (/^\|.*\|$/.test(l)) { if (li) end(); if (!/^[|\s:-]+$/.test(l)) tb.push(l.slice(1, -1).split('|').map(function (x) { return x.trim(); })); return; }
      if ((m = /^([-*•]|\d+[.)])\s+(.*)/.exec(l))) { var k = /\d/.test(m[1]) ? 'ol' : 'ul'; if (li !== k) { end(); h += '<' + k + (k === 'ol' ? ' start="' + parseInt(m[1], 10) + '"' : '') + '>'; li = k; } h += '<li>' + inl(m[2]) + '</li>'; return; }
      if (!l) { if (tb.length) end(); return; } end(); if (/^(-{3,}|\*{3,})$/.test(l)) return;
      h += (m = /^#{1,6}\s+(.*)/.exec(l)) ? '<h3>' + inl(m[1].replace(/\*\*/g, '')) + '</h3>' : '<p>' + inl(l) + '</p>';
    }); end(); return h;
  }
  function add(e) { var x = L.querySelector('.mcp-e'); if (x) x.hidden = true; L.appendChild(e); L.scrollTop = L.scrollHeight; }
  function ask(q, web) {
    if (busy || !q) return; busy = true; F.querySelector('button').disabled = true; if (NB) { NB.hidden = false; NB.disabled = true; }
    var u = el('div', 'mcp-q'); u.dir = 'auto'; u.textContent = q; add(u); var a = el('div', 'mcp-a'), w = el('p', 'mcp-w', T.wait); w.setAttribute('role', 'status'); a.appendChild(w); add(a);
    var d = { action: 'ask', q: q, conv: conv }; if (web) d.web = 1;
    post(d).then(function (j) {
      busy = false; F.querySelector('button').disabled = false; if (NB) NB.disabled = false; a.textContent = '';
      if (!j.ok) { a.className = 'mcp-a bad'; a.appendChild(el('p', '', j.error || T.err)); var r = el('button', 'btn-ghost', T.again); r.type = 'button'; r.onclick = function () { if (busy) return; a.remove(); u.remove(); ask(q, web); }; a.appendChild(r); L.scrollTop = L.scrollHeight; return; }
      conv = j.conv; var b = el('div', 'mcp-m'); b.dir = (j.text.match(/[\u0600-\u06ff]/g) || []).length > (j.text.match(/[a-z]/gi) || []).length / 2 ? 'rtl' : 'ltr'; b.innerHTML = md(j.text); a.appendChild(b);
      if (j.src.length) { var s = el('div', 'mcp-s'); s.appendChild(el('b', '', T.src)); j.src.forEach(function (x) { var k = el('a', '', x.t); k.href = x.u; k.target = '_blank'; k.rel = 'noopener noreferrer'; k.dir = 'auto'; s.appendChild(k); }); a.appendChild(s); }
      var c = el('button', 'btn-ghost', T.copy); c.type = 'button'; c.onclick = function () { copy(b.innerText, T.copied); }; a.appendChild(c); L.scrollTop = u.offsetTop - L.offsetTop - 12;
    });
  }
  function copy(x, m) { var ok = function () { say(m, 'success'); }; if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(x).then(ok, function () { say(T.err, 'error'); }); else { var t = el('textarea'); t.value = x; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); ok(); } }
  function sure(m, b, d) { return window.fxAsk ? fxAsk(m, { ok: b, danger: d }) : Promise.resolve(false); }
  W.addEventListener('click', function (e) {
    var s = e.target.closest('[data-mc-s]'), c = e.target.closest('[data-mc-copy]'), l = e.target.closest('[data-mc-link]');
    if (s) ask(s.textContent.trim(), false); if (c) copy(c.dataset.mcCopy, T.lc);
    var o = e.target.closest('[data-mc-on]');
    if (o) { o.disabled = true; var sl = W.querySelector('.mcp-em'), er = W.querySelector('.mcp-er'); er.hidden = true; post({ action: 'on', em: sl ? sl.value : '' }).then(function (j) { if (j.ok) return location.reload(); o.disabled = false; er.textContent = j.error || T.err; er.hidden = false; if (j.need === 1) W.querySelector('.mcp-set details').open = true; if (j.need === 2) W.querySelector('.mcp-er+[data-mc-link]').hidden = false; }); }
    if (l) { l.disabled = true; post({ action: 'link' }).then(function (j) { if (j.url) location.href = j.url; else { l.disabled = false; say(j.error || T.err, 'error'); } }); }
  });
  if (OFF) OFF.onclick = function () { sure(T.off, T.offb, true).then(function (y) { if (y) post({ action: 'unlink' }).then(function (j) { if (j.ok) location.reload(); else say(j.error || T.err, 'error'); }); }); };
  if (!F) return; var X = F.querySelector('textarea');
  if (NB) NB.onclick = function () { sure(T.new, T.newb).then(function (y) { if (!y || busy) return; conv = ''; L.querySelectorAll('.mcp-q,.mcp-a').forEach(function (x) { x.remove(); }); L.querySelector('.mcp-e').hidden = false; NB.hidden = true; X.focus(); }); };
  F.addEventListener('submit', function (e) { e.preventDefault(); e.stopPropagation(); var q = X.value.trim(); if (busy || !q) return; X.value = ''; ask(q, F.web.checked); });
  X.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); F.requestSubmit(); } });
  function pre() { var h = /^#q=(.+)/.exec(location.hash); if (h) { try { X.value = decodeURIComponent(h[1]).slice(0, 4000); } catch (e) {} history.replaceState(null, '', location.pathname + location.search); X.focus(); } } pre(); window.addEventListener('hashchange', pre); // يُملأ السؤال فقط: لا يُرسل قبل ضغط المستخدم
})();
