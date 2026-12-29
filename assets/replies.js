/* الردود المحفوظة: اكتب # في أي خانة فيها data-saved-replies */
(function () {
  var R = window.SAVED_REPLIES; if (!R) return;
  var csrf = function () { return (document.querySelector('meta[name=csrf-token]') || {}).content || ''; };
  var menu = null, ta = null, idx = 0, list = [], start = -1;
  function post(data) { var fd = new FormData(); for (var k in data) fd.append(k, data[k]); return fetch(location.pathname + '?p=' + encodeURIComponent(window.pgOf ? pgOf() : 'inbox'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } }).then(function (r) { return r.json(); }); }
  function say(m) { if (window.fxToast) fxToast(m, 'error'); else alert(m); }
  function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function close() { if (menu) menu.remove(); menu = null; start = -1; }
  function query() { var v = ta.value.slice(0, ta.selectionStart), m = v.match(/(^|\s)#([^\s#]*)$/); return m ? { q: m[2].toLowerCase(), at: v.length - m[2].length - 1 } : null; }
  function render() {
    if (!menu) {
      menu = document.createElement('div'); menu.className = 'fixed z-[70] w-80 max-h-72 overflow-y-auto rounded-2xl border border-ink-200 bg-white shadow-2xl p-1.5';
      if (window.fxTop) fxTop(menu, ta); else document.body.appendChild(menu);
    }
    var r = ta.getBoundingClientRect(); menu.style.left = Math.max(8, Math.min(r.left, innerWidth - 330)) + 'px'; menu.style.bottom = (innerHeight - r.top + 6) + 'px';
    menu.innerHTML = '';
    if (!list.length) { var e = document.createElement('p'); e.className = 'px-3 py-2 text-xs text-ink-500'; e.textContent = R.empty; menu.appendChild(e); }
    list.forEach(function (it, i) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'w-full text-start rounded-xl px-3 py-2 ' + (i === idx ? 'bg-brand-50' : 'hover:bg-ink-100');
      b.innerHTML = '<div class="text-xs font-semibold ' + (i === idx ? 'text-brand-700' : 'text-ink-900') + '">#' + esc(it.shortcut) + '</div><div class="text-[11px] text-ink-500 line-clamp-2">' + esc(it.body) + '</div>';
      b.onmousedown = function (ev) { ev.preventDefault(); idx = i; pick(); }; menu.appendChild(b);
    });
    var m = document.createElement('button'); m.type = 'button'; m.className = 'w-full text-start rounded-xl px-3 py-2 text-xs text-brand-700 hover:bg-brand-50 border-t border-ink-100 mt-1'; m.textContent = '⚙ ' + R.manage;
    m.onmousedown = function (ev) { ev.preventDefault(); close(); manage(); }; menu.appendChild(m);
    var on = menu.children[idx]; if (on) on.scrollIntoView({ block: 'nearest' });
  }
  function update() {
    var q = query(); if (!q) { close(); return; }
    start = q.at; list = R.items.filter(function (it) { return !q.q || it.shortcut.toLowerCase().indexOf(q.q) > -1 || it.body.toLowerCase().indexOf(q.q) > -1; }).slice(0, 12); idx = 0; render();
  }
  // المتغيرات: {الاسم} و{أنا} و{الشركة} (وبالإنجليزية {name} و{me} و{company}). في الرد على مجموعة يبقى {الاسم} ليُملأ لكل عميل
  function fill(b) {
    var f = ta.closest('#replyForm'), many = !f && !!ta.closest('dialog'), to = f && f.querySelector('#replyTo'), n = R.cust || '';
    if (to) { var rb = to.value && document.querySelector('[data-reply-to="' + (window.CSS && CSS.escape ? CSS.escape(to.value) : to.value) + '"]'); n = rb ? rb.dataset.replyName || '' : ''; }
    n = n.trim().split(/\s+/)[0] || ''; if (!many) b = b.replace(/\{(name|الاسم)\}/g, function () { return n; });
    b = b.replace(/\{(me|أنا)\}/g, function () { return R.me || ''; }).replace(/\{(company|الشركة)\}/g, function () { return R.co || ''; });
    return b.replace(/[ \t]{2,}/g, ' ').replace(/[ \t]+([،,!.؟?])/g, '$1');
  }
  function pick() {
    var it = list[idx]; if (!it) return;
    var end = ta.selectionStart, v = ta.value;
    var bd = fill(it.body); ta.value = v.slice(0, start) + bd + v.slice(end); var pos = start + bd.length; ta.setSelectionRange(pos, pos);
    ta.dispatchEvent(new Event('input', { bubbles: true })); close(); ta.focus();
    post({ action: 'reply_use', id: it.id });
  }
  document.addEventListener('input', function (e) { if (e.target.matches('textarea[data-saved-replies]')) { ta = e.target; update(); } });
  document.addEventListener('keydown', function (e) {
    if (!menu || e.target !== ta) return;
    if (e.key === 'ArrowDown') { idx = (idx + 1) % Math.max(1, list.length); render(); e.preventDefault(); e.stopImmediatePropagation(); }
    else if (e.key === 'ArrowUp') { idx = (idx - 1 + list.length) % Math.max(1, list.length); render(); e.preventDefault(); e.stopImmediatePropagation(); }
    else if ((e.key === 'Enter' || e.key === 'Tab') && list.length) { pick(); e.preventDefault(); e.stopImmediatePropagation(); }
    else if (e.key === 'Escape') { close(); e.preventDefault(); }
  }, true);
  document.addEventListener('click', function (e) { if (menu && !menu.contains(e.target)) close(); });

  // نافذة الإدارة
  function manage() {
    var d = document.createElement('dialog'); d.className = 'w-[min(520px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40';
    d.innerHTML = '<div class="flex items-center px-5 h-14 border-b border-ink-200"><b class="flex-1 text-ink-900"></b><button type="button" class="x p-2 rounded-lg text-ink-400 hover:bg-ink-100">✕</button></div>'
      + '<div class="p-5 space-y-3"><div class="grid grid-cols-[8rem_1fr] gap-2"><input class="sc input !mt-0" placeholder="' + esc(R.shortcut) + '" dir="auto"><textarea class="bd input !mt-0 text-sm" rows="2" placeholder="' + esc(R.body) + '"></textarea></div><p class="text-xs text-ink-500">' + esc(R.vars || '') + '</p><button type="button" class="add btn-primary !py-1.5 !text-xs">' + esc(R.add) + '</button><div class="lst space-y-2 max-h-80 overflow-y-auto"></div></div>';
    d.querySelector('b').textContent = R.manage; document.body.appendChild(d);
    function draw() {
      var l = d.querySelector('.lst'); l.innerHTML = '';
      R.items.forEach(function (it) {
        var row = document.createElement('div'); row.className = 'flex items-start gap-2 rounded-xl border border-ink-200 p-2.5';
        row.innerHTML = '<div class="flex-1 min-w-0"><div class="text-xs font-semibold text-ink-900">#' + esc(it.shortcut) + '</div><div class="text-xs text-ink-600 whitespace-pre-wrap">' + esc(it.body) + '</div></div><button type="button" class="text-xs text-red-600 hover:underline">' + esc(R.del) + '</button>';
        var db = row.querySelector('button'); if (R.canDel === false) db.remove(); else db.onclick = function () { if (!(window.fxRe ? fxRe : confirm)(R.delQ || '?')) return; post({ action: 'reply_del', id: it.id }).then(function (r) { if (r.items) { R.items = r.items; draw(); } else if (r.error) say(r.error); }); };
        l.appendChild(row);
      });
    }
    d.querySelector('.add').onclick = function () {
      var sc = d.querySelector('.sc'), bd = d.querySelector('.bd');
      var save = function (x) { return post(Object.assign({ action: 'reply_save', shortcut: sc.value, body: bd.value }, x)); };
      save({}).then(function (r) { return r.dup && r.can && r.ask && window.fxAsk ? fxAsk(r.ask, { ok: R.swap || R.save }).then(function (y) { return y ? save({ replace: 1 }) : null; }) : r; }).then(function (r) { if (!r) return; if (r.error) { say(r.error); sc.focus(); return; } R.items = r.items; sc.value = ''; bd.value = ''; draw(); sc.focus(); }).catch(function () { say((window.T && T.liveFailed) || 'Error'); });
    };
    d.querySelector('.x').onclick = function () { d.close(); };
    d.addEventListener('close', function () { d.remove(); });
    draw(); d.showModal();
  }
  window.manageSavedReplies = manage;
})();
