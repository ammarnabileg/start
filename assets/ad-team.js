/* فريق الحملة: المسؤول والمهام والملاحظات. الملاحظة المرتبطة بيوم تظهر علامة على الرسم اليومي (ACP.ev) */
(function () {
  var X = window.ADT, A = window.ACP, box = document.getElementById('adt'); if (!X || !A || !box) return; var T = X.T, busy = false;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n) { return window.uic ? uic(n, 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function meta(a) { return '<small>' + a.filter(Boolean).join(' · ') + '</small>'; }
  function draw() {
    var d = X.d;
    document.getElementById('adt-g').innerHTML = (d.tags || []).map(function (g) { return '<span class="ads-tag"><bdi>' + esc(g) + '</bdi><button type="button" data-untag="' + esc(g) + '" aria-label="' + esc(T.untag.replace('%s', function () { return g; })) + '">×</button></span>'; }).join('');
    document.getElementById('adt-t').innerHTML = d.tasks.map(function (t) { return '<li class="' + (t.done ? 'done' : '') + '" data-id="' + t.id + '"><button type="button" class="adt-c" data-op="' + (t.done ? 'open' : 'done') + '" role="checkbox" aria-checked="' + !!t.done + '" aria-label="' + esc((t.done ? T.open : T.done) + ': ' + t.body) + '"' + (t.tick ? '' : ' disabled') + '>' + (t.done ? ic('check') : '') + '</button><div><p dir="auto">' + esc(t.body) + '</p>' +
      meta([t.who ? '<b dir="auto">' + esc(t.who) + '</b>' : '', t.day ? esc(T.due.replace('%s', '\u2068' + t.day + '\u2069')) : '', t.late ? '<em>' + esc(T.late) + '</em>' : '']) + '</div>' + del(t) + '</li>'; }).join('') || '<li class="none">' + esc(T.noT) + '</li>';
    document.getElementById('adt-n').innerHTML = d.notes.map(function (n) { return '<li data-id="' + n.id + '"><div><p dir="auto">' + esc(n.body) + '</p>' + meta([n.by ? '<b dir="auto">' + esc(n.by) + '</b>' : '', n.who ? esc(T.to.replace('%s', function () { return '\u2068' + n.who + '\u2069'; })) : '', n.day ? esc(T.on.replace('%s', '\u2068' + n.day + '\u2069')) : esc(n.at)]) + '</div>' + del(n) + '</li>'; }).join('') || '<li class="none">' + esc(T.noN) + '</li>';
    A.notes = d.notes.filter(function (n) { return n.day; }).map(function (n) { return { d: n.day, t: n.body }; }); document.dispatchEvent(new Event('acp-ev'));
  }
  function del(x) { return x.del ? '<button type="button" class="adt-x" data-op="del" title="' + esc(T.del) + '" aria-label="' + esc(T.del + ': ' + x.body) + '">' + ic('trash') + '</button>' : ''; }
  function send(o, then) {
    if (busy) return; busy = true; box.setAttribute('aria-busy', 'true'); var f = new FormData(); f.append('_csrf', A.csrf); f.append('ajax', '1'); f.append('action', 'team'); for (var k in o) f.append(k, o[k]);
    fetch(A.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.team) X.d = j.team; toast(j.msg || T.err, j.ok ? 'success' : 'error'); draw(); if (then) then(!!j.ok); })
      .catch(function () { toast(T.err, 'error'); if (then) then(false); }).then(function () { busy = false; box.removeAttribute('aria-busy'); });
  }
  box.addEventListener('submit', function (e) { var f = e.target.closest('.adt-f'); if (!f) return; e.preventDefault(); var o = { op: f.dataset.op }; [].forEach.call(f.elements, function (i) { if (i.name) o[i.name] = i.value; });
    send(o, function (ok) { if (!ok) return; f.reset(); var d = f.elements.day; d.value = ''; d.dispatchEvent(new Event('input', { bubbles: true })); d.dispatchEvent(new Event('change', { bubbles: true })); f.elements.body.focus(); }); });
  box.addEventListener('click', function (e) { var b = e.target.closest('li [data-op]'); if (!b) return; var id = b.closest('li').dataset.id, op = b.dataset.op;
    if (op !== 'del') return send({ op: op, item: id }); var x = X.d.tasks.concat(X.d.notes).filter(function (i) { return String(i.id) === id; })[0]; fxOk(T.delQ.replace('%s', function () { return '\u2068' + (x ? x.body.slice(0, 60) : '') + '\u2069'; }), function () { send({ op: 'del', item: id }); }, { danger: true }); });
  var gf = document.getElementById('adt-gf'); gf.addEventListener('submit', function (e) { e.preventDefault(); send({ op: 'tag', body: gf.elements.body.value }, function (ok) { if (ok) gf.reset(); }); });
  box.addEventListener('click', function (e) { var b = e.target.closest('[data-untag]'); if (b) send({ op: 'untag', body: b.dataset.untag }); });
  var own = document.getElementById('adt-own'); own.addEventListener('change', function () { send({ op: 'owner', user: own.value }, function () { own.value = X.d.owner || ''; }); });
  if (window.DPick) DPick.enhance(box);
  draw();
})();
