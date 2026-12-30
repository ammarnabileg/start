/* الرد الذكي في صفحة المساعد: الإعدادات والحالة والسجل والتجربة */
(function () {
  var C = window.AGN; if (!C) return;
  var root = document.getElementById('ag'), T = C.T, st = C.st, $ = function (s) { return root.querySelector(s); }, $$ = function (s) { return root.querySelectorAll(s); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }); }
  // حفظ متتابع: ردّ قديم لا يعيد إعدادًا غيّرته بعده
  var chain = Promise.resolve();
  function fail(b) { return function () { if (b) b.disabled = false; toast(T.err, 'error'); }; }
  function toast(m, t) { if (window.fxToast) fxToast(m, t); }
  var lf = '';
  var DE = {}; function paint() { var c = st.cfg;
    var SE = {}; document.querySelectorAll('[data-sugs] [data-sid]').forEach(function (x) { var q = x.querySelector('[data-q]'), a = x.querySelector('[data-a]'); if (q.value !== q.defaultValue || a.value !== a.defaultValue) SE[x.dataset.sid] = [q.value, a.value]; });
    $('[data-on]').classList.toggle('on', st.on); $('[data-on]').setAttribute('aria-checked', st.on);
    var s = $('[data-status]'); s.className = 'ag-s ' + (st.active ? 'ok' : st.on ? 'warn' : '');
    s.textContent = !st.on ? T.off : st.issues.length ? T.blocked : T.on;
    $('[data-issues]').innerHTML = st.on ? st.issues.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') : '';
    $$('[data-seg]').forEach(function (g) { g.querySelectorAll('[data-v]').forEach(function (b) { b.classList.toggle('on', b.dataset.v === c[g.dataset.seg]); }); });
    $('[data-f=comments]').classList.toggle('on', !!c.comments); $('[data-f=comments]').disabled = c.mode !== 'send' || !C.owner;
    $$('[data-pause]').forEach(function (b) { b.classList.toggle('on', +b.dataset.pause === +c.pause); });
    ['replies', 'handoffs', 'drafts'].forEach(function (k) { $('[data-k=' + k + ']').textContent = st.today[k]; }); $('[data-k=paused]').textContent = st.paused.length; $('[data-k=last]').textContent = st.last || '-';
    $$('[data-pl]').forEach(function (b) { b.classList.toggle('on', c.platforms.indexOf(b.dataset.pl) > -1); });
    $$('[data-opt]').forEach(function (g) { g.querySelectorAll('[data-v]').forEach(function (b) { b.classList.toggle('on', b.dataset.v === c[g.dataset.opt]); }); });
    var sg = $('[data-sig]'); if (document.activeElement !== sg) sg.value = c.sig || '';
    $$('[data-save]').forEach(function (b) { b.classList.toggle('on', !!c.save[b.dataset.save]); b.disabled = !C.owner; });
    var cp = $('[data-cap]'); if (document.activeElement !== cp) cp.value = c.save.cap || 0; cp.disabled = !C.owner;
    var gt = $('[data-greet]'); if (document.activeElement !== gt) gt.value = c.save.greetText || ''; gt.classList.toggle('hidden', !c.save.greet);
    $('[data-free]').textContent = T.freeToday.replace('%s', st.saved.free).replace('%s', st.saved.ai);
    $('[data-cachen]').textContent = T.cacheN.replace('%s', st.saved.cached); $('[data-model]').textContent = st.model || '-';
    $('[data-dn]').textContent = st.drafts.length || ''; $('[data-drafts-box]').classList.toggle('hidden', c.mode !== 'draft' && !st.drafts.length);
    // تعديلات المستخدم على المسودات تفضل بعد أي تحديث (طالما المسودة نفسها ماتغيّرتش)
    document.querySelectorAll('[data-drafts] [data-did]').forEach(function (x) { var ta = x.querySelector('textarea'); if (ta && ta.value !== ta.defaultValue) DE[x.dataset.did + '|' + x.dataset.v] = ta.value; });
    $('[data-drafts]').innerHTML = st.drafts.length ? st.drafts.map(function (d) { return '<div class="ag-dr" data-did="' + esc(d.id) + '" data-v="' + esc(d.v || '') + '"><div class="ag-lh"><b>' + esc(d.who || '') + '</b><small>' + esc([d.platform, d.at].filter(Boolean).join(' · ')) + '</small>' + (d.handoff ? '<span class="ag-tag hand">' + esc(T.handDraft) + '</span>' : '') + '<a href="' + esc(d.link) + '" class="ms-auto link text-xs">' + esc(T.open) + '</a></div>' +
      (d.in ? '<p class="ag-in" dir="auto">' + esc(d.in) + '</p>' : '') + '<textarea dir="auto" rows="2">' + esc(d.text) + '</textarea><div class="ag-dra">' + (d.canSend && C.owner ? '<button type="button" class="btn-primary !py-1 !text-xs" data-dsend>' + esc(T.send) + '</button>' : '<a class="btn-ghost !py-1 !text-xs" href="' + esc(d.link) + '">' + esc(T.openToSend) + '</a>') + (C.owner ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-ddrop>' + esc(T.discard) + '</button>' : '') + '</div></div>'; }).join('') : '<p class="ag-empty">' + esc(T.noDrafts) + '</p>';
    $('[data-sn]').textContent = st.suggest.length || '';
    document.querySelectorAll('[data-drafts] [data-did]').forEach(function (x) { var k = x.dataset.did + '|' + x.dataset.v, ta = x.querySelector('textarea'); if (ta && DE[k] != null) ta.value = DE[k]; });
    $('[data-sugs]').innerHTML = st.suggest.length ? st.suggest.map(function (x) { return '<div class="ag-sgi" data-sid="' + esc(x.id) + '">' + (x.human ? '<small class="ag-src">' + esc(T.fromStaff) + '</small>' : '') + '<input dir="auto" data-q value="' + esc(x.q) + '"><textarea dir="auto" rows="2" data-a>' + esc(x.a) + '</textarea>' + (!C.owner ? '' : '<div class="ag-dra"><button type="button" class="btn-primary !py-1 !text-xs" data-sadd>' + esc(T.add) + '</button><button type="button" class="btn-ghost !py-1 !text-xs" data-sdrop>' + esc(T.discard) + '</button></div>') + '</div>'; }).join('') : '<p class="ag-empty">' + esc(T.noSug) + '</p>';
    $$('[data-sugs] [data-sid]').forEach(function (x) { var v = SE[x.dataset.sid]; if (v) { x.querySelector('[data-q]').value = v[0]; x.querySelector('[data-a]').value = v[1]; } });
    $('[data-rated]').textContent = T.rated.replace('%s', st.rated.up).replace('%s', st.rated.down);
    var hk = $('[data-hook]'); hk.className = 'ag-hook ' + (st.hook.on ? 'ok' : st.on ? 'warn' : '');
    hk.innerHTML = st.hook.on ? uic('zap', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(T.hookOn) + (st.hook.last ? ' · ' + esc(T.hookLast.replace('%s', st.hook.last)) : '') : (st.on ? uic('alert', 'w-4 h-4 inline-block align-[-3px]') + ' ' + esc(st.hook.err || T.hookOff) + (C.owner ? ' <button type="button" class="link" data-hookfix>' + esc(T.hookFix) + '</button>' : '') : '');
    $('[data-pn]').textContent = st.paused.length || '';
    $('[data-skn]').textContent = st.skips.length || '';
    $('[data-skips]').innerHTML = st.skips.length ? st.skips.map(function (x) { return '<div class="ag-sk"><div class="min-w-0 flex-1"><div class="ag-skh"><b dir="auto">' + esc(x.who || '-') + '</b>' + (x.platform ? '<span>' + esc(x.platform) + '</span>' : '') + '<small>' + esc(x.ago) + '</small></div>' + (x.in ? '<p dir="auto">' + esc(x.in) + '</p>' : '') + '<em>' + esc(x.why) + '</em></div>' + (x.link ? '<a class="link text-xs" href="' + esc(x.link) + '">' + esc(T.openConv) + '</a>' : '') + '</div>'; }).join('') : '<p class="ag-empty">' + esc(T.noSkips) + '</p>';
    $('[data-paused]').innerHTML = st.paused.length ? st.paused.map(function (p) { return '<div class="ag-pi"><span class="ag-pic">' + (p.kind === 'comment' ? '💬' : '✉️') + '</span><div class="min-w-0 flex-1"><b>' + esc(p.name || p.key) + '</b><small>' + esc([p.platform, T.left.replace('%s', p.mins)].filter(Boolean).join(' · ')) + '</small></div>' + (C.owner ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-resume="' + esc(p.key) + '">' + esc(T.resume) + '</button>' : '') + '</div>'; }).join('') : '<p class="ag-empty">' + esc(T.noPaused) + '</p>';
    var L = st.log.filter(function (x) { return !lf || (lf === 'handoff' ? x.handoff : lf === 'draft' ? x.draft : x.kind === lf); });
    $('[data-log]').innerHTML = L.length ? L.map(function (x) { var tag = x.handoff ? ['hand', T.handoff] : x.draft ? ['draft', T.draft] : ['ok', T.reply];
      return '<div class="ag-li"><div class="ag-lh"><span class="ag-tag ' + tag[0] + '">' + esc(tag[1]) + '</span><b>' + esc(x.who || '') + '</b><small>' + esc([x.kind === 'comment' ? T.comment : T.msg, x.platform, x.at].filter(Boolean).join(' · ')) + '</small>' + (x.link ? '<a href="' + esc(x.link) + '" class="ms-auto link text-xs">' + esc(T.open) + '</a>' : '') + '</div>' +
        '<p class="ag-in" dir="auto">' + esc(x.in || '') + '</p>' + (x.out ? '<p class="ag-o" dir="auto">' + esc(x.out) + (x.edited ? ' <i class="ag-ed">' + esc(T.edited) + '</i>' : '') + '</p>' : '') + (x.reason ? '<small class="ag-why">' + esc(T.why) + ': ' + esc(x.reason) + '</small>' : '') +
        (x.out && x.id && C.owner ? '<div class="ag-rate" data-lid="' + esc(x.id) + '"><button type="button" data-rate="up" aria-label="' + esc(T.good) + '" aria-pressed="' + (x.rate === 'up') + '" class="' + (x.rate === 'up' ? 'on' : '') + '" title="' + esc(T.good) + '">👍</button><button type="button" data-rate="down" aria-label="' + esc(T.bad) + '" aria-pressed="' + (x.rate === 'down') + '" class="' + (x.rate === 'down' ? 'on' : '') + '" title="' + esc(T.bad) + '">👎</button>' + (x.fix ? '<small class="ag-fixd">✓ ' + esc(x.fix) + '</small>' : '') + '</div>' : '') + '</div>'; }).join('') : '<p class="ag-empty">' + esc(T.noLog) + '</p>';
    // حالة كل زر لقارئ الشاشة، وما لا يملك العضو تغييره لا يبدو قابلًا للضغط
    $$('.ag-sw').forEach(function (b) { b.setAttribute('aria-checked', b.classList.contains('on')); });
    $$('[data-seg] [data-v],[data-opt] [data-v],[data-pause],[data-pl]').forEach(function (b) { b.setAttribute('aria-pressed', b.classList.contains('on')); b.disabled = !C.owner; }); }
  paint();
  var savedT; function save(d) { if (!C.owner) return; chain = chain.then(function () { return post(Object.assign({ action: 'agent_save' }, d)); }).then(function (j) { if (j.cfg) { st = j; paint(); } if (!j.ok) return toast(j.error || T.err, 'error'); if (j.warn) toast(j.warn, 'error'); var s = $('[data-saved]'); s.classList.add('show'); clearTimeout(savedT); savedT = setTimeout(function () { s.classList.remove('show'); }, 1400); }).catch(function () { toast(T.err, 'error'); }); }
  root.addEventListener('click', function (e) { var b;
    if ((b = e.target.closest('[data-on]'))) { save({ on: st.on ? '0' : '1' }); return; }
    if ((b = e.target.closest('[data-seg] [data-v]'))) { var g = b.closest('[data-seg]').dataset.seg; if (g === 'mode' && b.dataset.v === 'send' && st.cfg.mode !== 'send' && !(window.fxRe ? fxRe : confirm)(T.sendWarn, { danger: false })) return; var d = {}; d[g] = b.dataset.v; save(d); return; }
    if ((b = e.target.closest('[data-f=comments]'))) { save({ comments: st.cfg.comments ? '0' : '1' }); return; }
    if ((b = e.target.closest('[data-pause]'))) { save({ pause: b.dataset.pause }); return; }
    if ((b = e.target.closest('[data-pl]'))) { var ps = st.cfg.platforms.slice(), ix = ps.indexOf(b.dataset.pl); if (ix > -1) ps.splice(ix, 1); else ps.push(b.dataset.pl); save({ platforms: ps.join(',') }); return; }
    if ((b = e.target.closest('[data-opt] [data-v]'))) { var o2 = {}; o2[b.closest('[data-opt]').dataset.opt] = b.dataset.v; save(o2); return; }
    if ((b = e.target.closest('[data-dsend],[data-ddrop]'))) { var dr = b.closest('[data-did]'), snd = b.hasAttribute('data-dsend'); b.disabled = true;
      post({ action: 'agent_draft', id: dr.dataset.did, v: dr.dataset.v || '', do: snd ? 'send' : 'drop', text: dr.querySelector('textarea').value }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } st = j; paint(); if (snd) toast(T.sent); }).catch(function () { b.disabled = false; toast(T.err, 'error'); }); return; }
    if ((b = e.target.closest('[data-rate]'))) { var rw = b.closest('[data-lid]'), v = b.dataset.rate;
      if (v === 'up') { post({ action: 'agent_rate', id: rw.dataset.lid, v: 'up' }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); st = j; paint(); toast(T.thanks); }).catch(fail()); return; }
      if (rw.querySelector('.ag-fix')) return; var fx = document.createElement('div'); fx.className = 'ag-fix'; fx.innerHTML = '<textarea dir="auto" rows="2" placeholder="' + esc(T.fixPh) + '"></textarea><button type="button" class="btn-primary !py-1 !text-xs">' + esc(T.saveFix) + '</button>'; rw.after(fx); fx.querySelector('textarea').focus();
      fx.querySelector('button').addEventListener('click', function () { post({ action: 'agent_rate', id: rw.dataset.lid, v: 'down', fix: fx.querySelector('textarea').value }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); fx.remove(); st = j; paint(); toast(T.thanks); }).catch(fail()); }); return; }
    if ((b = e.target.closest('[data-sadd],[data-sdrop]'))) { var si = b.closest('[data-sid]'), add = b.hasAttribute('data-sadd'); b.disabled = true;
      post({ action: 'agent_suggest', id: si.dataset.sid, do: add ? 'add' : 'drop', q: si.querySelector('[data-q]').value, a: si.querySelector('[data-a]').value }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } st = j; paint(); if (add) toast(T.added); }).catch(fail(b)); return; }
    if ((b = e.target.closest('[data-save]'))) { var o3 = {}; o3['save_' + b.dataset.save] = st.cfg.save[b.dataset.save] ? '0' : '1'; save(o3); return; }
    if ((b = e.target.closest('[data-clearcache]'))) { if (!(window.fxRe ? fxRe : confirm)(T.clearQ)) return; save({ clearCache: '1' }); return; }
    if ((b = e.target.closest('[data-hookfix]'))) { b.disabled = true; post({ action: 'agent_hook' }).then(function (j) { if (j.cfg) { st = j; paint(); } else b.disabled = false; if (!j.ok) toast(j.error || T.err, 'error'); }).catch(fail(b)); return; }
    if ((b = e.target.closest('[data-resume]'))) { b.disabled = true; post({ action: 'agent_resume', key: b.dataset.resume }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || T.err, 'error'); } st = j; paint(); }).catch(fail(b)); return; }
    if ((b = e.target.closest('[data-lf]'))) { lf = b.dataset.lf; $$('[data-lf]').forEach(function (x) { x.classList.toggle('on', x === b); }); paint(); return; }
    if ((b = e.target.closest('[data-run]'))) { b.disabled = true; var o = b.innerHTML; b.textContent = T.running; post({ action: 'agent_run' }).then(function (j) { b.disabled = false; b.innerHTML = o; if (!j.ok) return toast(j.error || T.err, 'error'); st = j; paint(); toast(T.ran.replace('%s', j.n)); }).catch(function () { b.disabled = false; b.innerHTML = o; toast(T.err, 'error'); }); return; }
    if ((b = e.target.closest('[data-ch]'))) { $$('[data-ch]').forEach(function (x) { x.classList.toggle('on', x === b); }); return; }
    if ((b = e.target.closest('[data-sug]'))) { var ta = $('[data-test] textarea'); ta.value = b.textContent; ta.focus(); return; }
  });
  var rDays = 7;
  function money(v) { return '$' + (v < 0.01 && v > 0 ? v.toFixed(4) : v.toFixed(2)); }
  function rep() { var box = $('[data-rep]'); if (!box) return; var want = rDays; post({ action: 'agent_report', days: rDays }).then(function (j) { if (want !== rDays) return; if (!j.ok) { box.innerHTML = '<p class="ag-empty">' + esc(j.error || T.err) + '</p>'; return; } var r = j.r;
    var tile = function (l, v, s) { return '<div class="ag-rt"><small>' + esc(l) + '</small><b>' + v + '</b>' + (s ? '<i>' + esc(s) + '</i>' : '') + '</div>'; };
    var h = '<div class="ag-rts">' + tile(T.rFree, r.free, r.freePct + '%') + tile(T.rAi, r.ai, r.fast ? T.rFast.replace('%s', r.fast) : '') + tile(T.rCost, money(r.cost), T.rAvg.replace('%s', money(r.avg))) + tile(T.rMonth, money(r.month), T.rSaved.replace('%s', money(r.saved))) + '</div>';
    h += '<p class="ag-rbr">' + esc(T.rBreak.replace('%1', r.byFree.greet).replace('%2', r.byFree.faq).replace('%3', r.byFree.cache).replace('%4', r.byFree.skip)) + '</p>';
    if (r.models.length) h += '<div class="ag-rtb"><table><thead><tr><th>' + esc(T.rModel) + '</th><th>' + esc(T.rType) + '</th><th>' + esc(T.rN) + '</th><th>' + esc(T.rTok) + '</th><th>' + esc(T.rCostH) + '</th></tr></thead><tbody>' + r.models.map(function (m) { return '<tr><td dir="ltr">' + esc(m.model) + '</td><td>' + esc(m.task) + '</td><td>' + m.n + '</td><td dir="ltr">' + m.tin + ' / ' + m.tout + '</td><td dir="ltr">' + money(m.cost) + (m.unk ? ' *' : '') + '</td></tr>'; }).join('') + '</tbody></table></div>';
    else h += '<p class="ag-hint">' + esc(T.rNone) + '</p>';
    h += '<ul class="ag-tips">' + r.tips.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
    if (r.histStart) h += '<p class="ag-hint">' + esc(T.rSince.replace('%s', r.histStart)) + '</p>';
    h += '<button type="button" class="btn-ghost !py-1.5 !text-xs border border-ink-200" data-rcopy>' + esc(T.rCopy) + '</button>';
    box.innerHTML = h; box._r = r; }).catch(function () { box.innerHTML = '<p class="ag-empty">' + esc(T.err) + '</p>'; }); }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-rdays]'); if (b) { rDays = +b.dataset.rdays; $$('[data-rdays]').forEach(function (x) { x.classList.toggle('on', x === b); }); rep(); return; }
    if (e.target.closest('[data-rcopy]')) { var r = $('[data-rep]')._r; if (!r) return; var t = 'Smart Reply report (' + r.days + 'd)\nfree: ' + r.free + ' (' + r.freePct + '%) greet ' + r.byFree.greet + ' faq ' + r.byFree.faq + ' cache ' + r.byFree.cache + ' skip ' + r.byFree.skip + '\nAI: ' + r.ai + ' (fast ' + r.fast + ') cap: ' + r.cap + '\ncost: ' + money(r.cost) + ' avg ' + money(r.avg) + ' month~' + money(r.month) + '\n' + r.models.map(function (m) { return m.model + ' [' + (m.fast ? 'fast' : 'reply') + '] n=' + m.n + ' tok=' + m.tin + '/' + m.tout + ' ' + money(m.cost); }).join('\n');
      (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { toast(T.rCopied); }, function () { window.prompt('', t); }); } });
  // التقرير يُحمّل عند فتح التبويب فقط، لا مع كل زيارة لصفحة الإعدادات
  var repDone = false; function shown() { return root.offsetParent !== null; } function first() { if (!repDone && shown()) { repDone = true; rep(); } }
  document.addEventListener('ai-tab', function () { first(); }); first();
  var cpT; $('[data-cap]').addEventListener('input', function () { var v = this.value; clearTimeout(cpT); cpT = setTimeout(function () { save({ cap: v }); }, 700); });
  var grT; $('[data-greet]').addEventListener('input', function () { var v = this.value; clearTimeout(grT); grT = setTimeout(function () { save({ greetText: v }); }, 700); });
  var sgT; $('[data-sig]').addEventListener('input', function () { var v = this.value; clearTimeout(sgT); sgT = setTimeout(function () { save({ sig: v }); }, 700); });
  function trace(j) {
    var st = [];
    if (j.src && j.src !== 'ai') st.push(['✓', T.tFree]);
    else {
      if (j.smart) st.push(j.routed ? ['🔎', j.look && j.look.length ? T.tLook + ': ' + (function (l) { var g = {}, o = []; l.forEach(function (x) { var p = x.split(' › '); var k = p[0]; if (!(k in g)) { g[k] = []; o.push(k); } if (p[1]) g[k].push(p.slice(1).join(' › ')); }); return o.map(function (k) { return g[k].length ? k + ' (' + g[k].join('، ') + ')' : k; }).join(' · '); })(j.look) : T.tNoLook] : ['↺', T.tFallback]);
      st.push(['🤖', (j.fast ? T.tFast : T.tStrong) + (j.model ? ' · ' + j.model : '')]);
      st.push(j.guard ? ['⚠', T.tGuard + ': ' + j.guard] : ['🛡', T.tSafe]);
    }
    var meta = [j.cost != null ? '$' + (+j.cost).toFixed(5) : '', j.ms ? (j.ms / 1000).toFixed(1) + 's' : ''].filter(Boolean).join(' · ');
    return '<ol class="ag-trace">' + st.map(function (s) { return '<li><i>' + s[0] + '</i><span>' + esc(s[1]) + '</span></li>'; }).join('') + '</ol>' + (meta ? '<div class="ag-tmeta" dir="ltr">' + esc(meta) + '</div>' : '');
  }
  if ($('[data-test]')) $('[data-test]').addEventListener('submit', function (e) { e.preventDefault(); var f = this, m = f.m.value.trim(), out = $('[data-out]'), btn = f.querySelector('.btn-primary'); if (!m) return f.m.focus();
    btn.disabled = true; out.classList.remove('hidden'); out.className = 'ag-out'; out.innerHTML = '<span class="ag-dots">' + esc(T.testing) + '</span>';
    post({ action: 'agent_test', m: m, ch: (root.querySelector('[data-ch].on') || {}).dataset.ch || 'message' }).then(function (j) { btn.disabled = false;
      if (!j.ok) { out.className = 'ag-out err'; out.textContent = j.error || T.err; return; }
      out.className = 'ag-out ' + (j.action === 'handoff' ? 'hand' : 'ok'); out.innerHTML = '<b>' + esc(j.action === 'handoff' ? T.willHand : T.willReply) + (j.src && j.src !== 'ai' ? ' <i class="ag-freebadge">' + esc(T.free) + '</i>' : '') + '</b>' + (j.reply ? '<p dir="auto">' + esc(j.reply) + '</p>' : '') + (j.reason ? '<small>' + esc(T.why) + ': ' + esc(j.reason) + '</small>' : '') + trace(j); })
      .catch(function () { btn.disabled = false; out.className = 'ag-out err'; out.textContent = T.err; }); });
  // تحديث الحالة كل دقيقة
  setInterval(function () { var ae = document.activeElement; if (document.hidden || !shown() || root.querySelector('.ag-fix') || (ae && root.contains(ae) && /^(TEXTAREA|INPUT)$/.test(ae.tagName))) return; // لا تحديث أثناء الكتابة
    fetch(C.url + '&ajax=agent_state', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) { st = j; paint(); } }).catch(function () {}); }, 60000);
})();
