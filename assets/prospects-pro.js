/* العملاء المستهدفين: لوحة المراحل (سحب وإفلات)، طابور الاتصال، عميل جديد، دمج المكررين، Apollo بالجملة */
(function () {
  var C = window.PR, LP = window.LeadPopup, root = document.getElementById('pr'); if (!C || !C.P || !LP || !root || !window.PRList) return;
  var P = C.P, T = P.T, list = window.PRList, L = C.L;
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function api(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { [].concat(d[k]).forEach(function (v) { f.append(k, v); }); });
    return fetch(P.api, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  function jd(r) { return LP.jd(r); }
  function no() { toast(L.err, 'error'); }
  function vis() { return list.rows().filter(function (r) { return r.style.display !== 'none'; }); }
  function dlg(id) { var d = $(id); d.addEventListener('click', function (e) { if ((e.target === d && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(d.getBoundingClientRect())) || e.target.closest('[data-close]')) d.close(); }); return d; }
  var GR = [['#078248', '#0CD273'], ['#078248', '#0CD273'], ['#147A4D', '#0CD273'], ['#ea580c', '#f59e0b'], ['#078248', '#2DD680'], ['#A52E3B', '#f97316']];
  function grad(n) { var h = 0; for (var i = 0; i < n.length; i++) h = (h * 31 + n.charCodeAt(i)) >>> 0; var g = GR[h % GR.length]; return 'linear-gradient(135deg,' + g[0] + ',' + g[1] + ')'; }
  function num(v) { return Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 }); }

  /* ---------- لوحة المراحل ---------- */
  var board = $('pr-board'), table = root.querySelector('.mk-table'), view = 'list';
  try { view = localStorage.getItem('pr-view') || 'list'; } catch (e) {}
  var SCOL = { new: '#5C6862', contacted: '#078248', qualified: '#078248', proposal: '#d97706', negotiation: '#ea580c', won: '#147A4D', lost: '#dc2626' };
  var LW = JSON.parse(document.getElementById('lj-w').textContent);
  function card(r) { var S, d = jd(r), heat = d.stage === 'won' ? 100 : d.stage === 'lost' ? 0 : +(d.score || 0), hc = heat >= 70 ? '#dc2626' : heat >= 40 ? '#d97706' : '#078248'; // ألوان أغمق: النص الأبيض بيتقري (كان 2.1 تباين)
    var m = /^(\d+)\/(\d+)\/(\d+)$/.exec(d.last || d.added || ''), idle = m && d.stage !== 'won' && d.stage !== 'lost' && d.stage !== 'new' && !(d.next && !d.due) ? Math.floor((Date.now() - new Date(+m[3], m[2] - 1, +m[1])) / 864e5) : 0; // الراكدة تبهت مع الوقت، ومعها السبب مكتوبًا
    return '<article class="pr-card' + (idle >= 30 ? ' id2' : idle >= 14 ? ' id1' : '') + '" role="button" draggable="true" data-id="' + d.id + '" tabindex="0" aria-label="' + esc(L.card.replace('%s', d.name || '')) + '"><div class="flex items-center gap-2"><span class="pr-av" style="background:' + grad(d.name || '?') + '">' + esc((d.name || '?').trim().charAt(0).toUpperCase()) + '</span>' +
      '<div class="min-w-0 flex-1"><b class="block truncate text-sm text-ink-900" dir="auto">' + esc(d.name) + '</b><small class="block truncate text-[11px] text-ink-500" dir="auto">' + esc(d.company || d.title || d.src || '') + '</small></div><span class="pr-heat" style="--c:' + hc + '">' + heat + '</span></div>' +
      '<div class="flex flex-wrap items-center gap-1 mt-2">' + (d.stage === 'won' ? '<span class="lj-w">' + esc(LW.won) + '</span>' : idle >= 14 ? '<span class="pr-idle">' + esc(LW.idle.replace('%s', idle)) + '</span>' : '') + (d.next ? '<span class="pr-tag' + (d.due ? ' due' : '') + '">' + ic('calendar', 'w-3 h-3') + esc(d.next_s || d.next.slice(0, 5)) + '</span>' : '') + (d.value ? '<span class="pr-tag val">' + esc(num(d.value)) + '</span>' : '') +
      '<span class="ms-auto flex gap-0.5">' + (Object.keys(P.stages).length ? (S = window.LP.st(d), '') + '<select class="pr-cst" data-bst aria-label="' + esc(L.moveTo) + '">' + Object.keys(S).map(function (k) { return '<option value="' + k + '"' + (k === d.stage ? ' selected' : '') + '>' + esc(S[k]) + '</option>'; }).join('') + '</select>' : '') + (d.phone ? '<a class="pr-ca" aria-label="' + esc(L.call) + '" href="tel:' + esc(d.phone) + '" data-blog="call">' + ic('phone', 'w-3.5 h-3.5') + '</a>' : '') + (d.wa ? '<a class="pr-ca" aria-label="' + esc(L.wa) + '" href="https://wa.me/' + esc(d.wa) + '" target="_blank" rel="noopener" data-blog="wa">' + ic('chat', 'w-3.5 h-3.5') + '</a>' : '') + '</span></div></article>'; }
  // كل عمود يُحمَّل وحده: ما جاء من القائمة، ثم صفحات مرحلته من الخادم
  var more = {}, busyC = {}, failC = {}, gen = 0;
  function cards() { var h = {}, a = vis(); a.forEach(function (r) { h[r.dataset.id] = 1; }); Object.keys(more).forEach(function (id) { if (h[id] || rowOf(id) !== more[id]) delete more[id]; else a.push(more[id]); }); return a; }
  function have(k) { return cards().filter(function (r) { return jd(r).stage === k; }).length; }
  function total(k) { var b = (C.byStage || {})[k]; return b ? b.n : 0; }
  function loadCol(k) { if (busyC[k]) return; busyC[k] = 1; delete failC[k]; var g = gen, size = +root.dataset.mkPage || 100, pages = Math.ceil(total(k) / size), at = Math.min(Math.floor(have(k) / size), Math.max(0, pages - 1)), tried = 0;
    function done(bad) { if (g !== gen) return; delete busyC[k]; if (bad) failC[k] = 1; paint(); }
    (function step() { var u = new URL(window.PRUrl('rows', list.state(), (at + tried) % Math.max(1, pages))); u.searchParams.set('stage', k);
      fetch(u.toString(), { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { if (g !== gen) return; var j = JSON.parse(t.slice(t.indexOf('{'))), d = document.createElement('div'), n = 0; if (!j.ok) return done(1); d.innerHTML = j.html;
        d.querySelectorAll('[data-mk-row]').forEach(function (r) { if (rowOf(r.dataset.id)) return; more[r.dataset.id] = r; n++; });
        if (!n && ++tried < pages) return step(); if (!n && C.byStage && C.byStage[k]) C.byStage[k].n = have(k); done(); }).catch(function () { done(1); }); })(); }
  var auto = {};
  function paint() { if (view !== 'board') return; var rows = cards(), by = {}, B = Object.assign({}, C.board); rows.forEach(function (r) { var s = jd(r).stage; if (!B[s]) B[s] = P.stages[s] || s; }); Object.keys(C.byStage || {}).forEach(function (s) { if (!B[s] && total(s)) B[s] = P.stages[s] || s; }); Object.keys(B).forEach(function (k) { by[k] = []; }); rows.forEach(function (r) { var s = jd(r).stage; (by[s] = by[s] || []).push(r); });
    var sx = board.scrollLeft, ys = {}; board.querySelectorAll('.pr-col').forEach(function (c) { ys[c.dataset.col] = c.querySelector('.pr-colb').scrollTop; });
    Object.keys(B).forEach(function (k) { if (!auto[k] && by[k].length < Math.min(25, total(k))) { auto[k] = 1; loadCol(k); } });
    board.innerHTML = Object.keys(B).map(function (k) { var sum = by[k].reduce(function (a, r) { return a + (+jd(r).value || 0); }, 0);
      var bs = (C.byStage || {})[k] || null, tn = bs ? bs.n : by[k].length, tv = bs ? bs.v : sum, left = tn - by[k].length; return '<section class="pr-col" data-col="' + k + '" style="--c:' + (SCOL[k] || '#5C6862') + '"><header><i></i><b>' + esc(B[k]) + '</b><span>' + num(tn) + '</span>' + (tv ? '<em>' + esc(num(tv)) + '</em>' : '') + '</header><div class="pr-colb">' +
        (by[k].length ? by[k].map(card).join('') : left > 0 ? '' : '<p class="pr-drop">' + esc(T.drop) + '</p>') +
        (left > 0 ? (failC[k] ? '<p class="pr-colerr" role="alert">' + esc(T.colErr) + '</p>' : '') + '<button type="button" class="btn-ghost pr-colmore' + (busyC[k] ? ' pd-busy' : '') + '" data-colmore' + (busyC[k] ? ' disabled' : '') + '>' + esc(failC[k] ? T.again : T.more.replace('%s', num(left))) + '</button>' : '') + '</div></section>'; }).join('');
    board.querySelectorAll('.pr-col').forEach(function (c) { if (ys[c.dataset.col]) c.querySelector('.pr-colb').scrollTop = ys[c.dataset.col]; }); board.scrollLeft = sx; }
  window.PRBoard = function (fresh) { if (fresh) { gen++; more = {}; busyC = {}; failC = {}; auto = {}; } if (view === 'board') paint(); };
  board.addEventListener('click', function (e) { var b = e.target.closest('[data-colmore]'); if (!b) return; loadCol(b.closest('.pr-col').dataset.col); paint(); });
  function setView(v) { view = v = v === 'board' ? 'board' : 'list'; try { localStorage.setItem('pr-view', v); } catch (e) {} root.querySelectorAll('.pr-view [data-view]').forEach(function (b) { b.classList.toggle('on', b.dataset.view === v); b.setAttribute('aria-pressed', b.dataset.view === v ? 'true' : 'false'); });
    table.classList.toggle('hidden', v === 'board'); board.classList.toggle('hidden', v !== 'board'); paint(); }
  root.querySelector('.pr-view').addEventListener('click', function (e) { var b = e.target.closest('[data-view]'); if (b) setView(b.dataset.view); });
  var pt; function later() { clearTimeout(pt); pt = setTimeout(function () { paint(); qCount(); }, 60); }
  root.addEventListener('input', later); root.addEventListener('change', later); root.addEventListener('click', function (e) { if (e.target.closest('[data-mk-stat], #pf-reset')) later(); });
  document.addEventListener('change', function (e) { if (e.target.closest('#pr-filters')) later(); });
  function rowOf(id) { return root.querySelector('[data-mk-row][data-id="' + id + '"]') || more[id] || null; }
  board.addEventListener('click', function (e) { var a = e.target.closest('a[data-blog]'); if (a) { var f = new FormData(), r0 = rowOf(a.closest('.pr-card').dataset.id); f.append('_csrf', C.csrf); f.append('action', 'log'); f.append('id', jd(r0).id); f.append('kind', a.dataset.blog);
      fetch(C.selfUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) { if (!j.ok) return toast(j.error || L.err, 'error'); if (j.stage && j.stage !== jd(r0).stage) { LP.upd(r0, 'stage', j.stage); pill(r0, j.stage); paint(); } }).catch(no); return; } if (e.target.closest('a,select')) return; var c = e.target.closest('.pr-card'); if (c) LP.open(rowOf(c.dataset.id)); });
  board.addEventListener('keydown', function (e) { var c = e.target.closest('.pr-card'); if (c && e.target === c && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); LP.open(rowOf(c.dataset.id)); } });
  function pill(r, st) { var p = r.querySelector('[data-stage-pill]'); r.dataset.stage = r.dataset.sStage = st; if (p) { (p.firstChild || p).textContent = window.LP.st(jd(r))[st] || st; p.className = p.className.replace(/pr-st-\S+/, 'pr-st-' + st); } }
  function move(r, st) { var d = jd(r); if (d.stage === st) return;
    if (st === 'lost') { paint(); LP.open(r); setTimeout(function () { var b = document.querySelector('#pd-stages [data-stg="lost"]'); if (b) b.click(); }, 250); return; }
    LP.bulk([d.id], 'stage', { stage: st }).then(function (j) { if (!j.ok) { toast(j.error || L.err, 'error'); return paint(); }
      var bs = C.byStage || {}, v = +d.value || 0; if (bs[d.stage]) { bs[d.stage].n--; bs[d.stage].v -= v; } if (bs[st]) { bs[st].n++; bs[st].v += v; } // عدّاد العمود يتحدث مع النقل
      LP.upd(r, 'stage', st); pill(r, st); toast((window.LP.st(jd(r))[st] || st) + ' ✓'); paint(); if (st === 'won') { var sp = board.querySelector('.pr-card[data-id="' + d.id + '"] .lj-w'); if (sp && !matchMedia('(prefers-reduced-motion:reduce)').matches) sp.animate([{ transform: 'rotate(8deg) scale(3)', opacity: 0 }, { transform: 'rotate(-7deg) scale(.92)', opacity: 1, offset: .7 }, { transform: 'rotate(-7deg)' }], { duration: 420, easing: 'cubic-bezier(.5,0,.8,.4)' }); } }).catch(function () { no(); paint(); }); }
  board.addEventListener('change', function (e) { var s = e.target.closest('[data-bst]'); if (!s) return; e.stopPropagation(); move(rowOf(s.closest('.pr-card').dataset.id), s.value); }); // بديل السحب: لوحة المفاتيح واللمس
  // سحب وإفلات بين المراحل
  var drag = null;
  board.addEventListener('dragstart', function (e) { var c = e.target.closest('.pr-card'); if (!c) return; drag = c; if (window.MO) MO.tilt(e, c); c.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', c.dataset.id); } catch (x) {} });
  board.addEventListener('dragend', function () { if (drag) drag.classList.remove('dragging'); drag = null; board.querySelectorAll('.pr-col.over').forEach(function (c) { c.classList.remove('over'); }); });
  board.addEventListener('dragover', function (e) { var col = e.target.closest('.pr-col'); if (!col || !drag) return; e.preventDefault(); board.querySelectorAll('.pr-col.over').forEach(function (c) { if (c !== col) c.classList.remove('over'); }); col.classList.add('over'); });
  board.addEventListener('drop', function (e) { var col = e.target.closest('.pr-col'); if (!col || !drag) return; e.preventDefault(); col.classList.remove('over'); var st = col.dataset.col, r = rowOf(drag.dataset.id), d = jd(r); if (d.stage === st) return;
    if (st !== 'lost') { var go = window.MO && MO.snap(board, '.pr-card', 'id'); col.querySelector('.pr-colb').prepend(drag); if (go) go(); var ph = col.querySelector('.pr-drop'); if (ph) ph.remove(); drag.classList.add('pr-land'); }
    move(r, st); });
  LP.host({ rows: vis, onChange: function () { later(); }, onNext: function (r, j) { var c = r.querySelector('[data-c=next]'), d = jd(r); if (c && !j.next && d.stage !== 'won' && d.stage !== 'lost') { c.innerHTML = ''; var i = document.createElement('i'); i.className = 'pr-nx'; i.textContent = C.nxNone; c.appendChild(i); } },
    onOwner: function (r, v) { var b = r.querySelector('[data-qown]'), nm = C.members[v] || ''; if (!b) return; b.textContent = nm ? nm.charAt(0).toUpperCase() : ''; b.title = nm; b.classList.toggle('none', !nm); },
    onDelete: function (r) { delete more[r.dataset.id]; list.remove(r); later(); } });
  setView(view);

  /* ---------- طابور الاتصال ---------- */
  function qRows() { return vis().filter(function (r) { var d = jd(r); return d.phone && d.stage !== 'won' && d.stage !== 'lost'; }).sort(function (a, b) { var x = jd(a), y = jd(b); return (y.due || 0) - (x.due || 0) || (y.score || 0) - (x.score || 0); }); }
  function qCount() { var n = C.qN != null ? C.qN : qRows().length, b = root.querySelector('.pr-qn:not([data-fresh])'); b.textContent = n ? num(n) : ''; $('pr-queue').disabled = !n; }
  window.PRQueueN = qCount;
  function srv(k) { var u = k === 'queue' ? new URL(window.PRUrl('queue', list.state())) : new URL(location.href); u.searchParams.delete('lead'); u.searchParams.set('ajax', k); return fetch(u.toString(), { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }); }
  function rowFor(d) { var ex = rowOf(d.id); if (ex) return ex; var e = document.createElement('div'); e.dataset.j = JSON.stringify(d); e.dataset.id = d.id; e.dataset.stage = d.stage; return e; }
  $('pr-queue').addEventListener('click', function () { var b = this; b.disabled = true; srv('queue').then(function (j) { b.disabled = false; var q = (j.leads || []).map(rowFor); if (!q.length) return toast(T.qNone, 'error'); LP.queue(q); if (j.total > q.length) toast(T.qOver.replace('%s', num(q.length)).replace('%s', num(j.total)), 'info'); }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); });
  qCount(); if (P.queue) setTimeout(function () { $('pr-queue').click(); }, 400);

  /* ---------- عميل جديد ---------- */
  var ad = dlg('pr-add'), af = $('pr-add-f');
  if (/^#add(=|$)/.test(location.hash) || location.hash === '#AADDC3') setTimeout(function () { var b = $('pr-add-btn'), n = ''; if (!b) return; b.click(); try { n = decodeURIComponent(location.hash.slice(5)); } catch (e) {} if (/^#add=/.test(location.hash) && n) { af.name.value = n.slice(0, 120); if (/^\+?[\d\s()-]{7,}$/.test(n) && af.phone) { af.phone.value = n; af.name.value = ''; } history.replaceState(null, '', location.pathname + location.search); } }, 0); // رابط "ضيف عميل" من أي مكان
  $('pr-add-btn').addEventListener('click', function () { af.reset(); var mn = $('pr-add-menu'); if (mn && mn.hidePopover) try { mn.hidePopover(); } catch (e) {} $('pr-add-dup').classList.add('hidden'); ad.showModal(); af.name.focus(); });
  function norm(p) { return String(p || '').replace(/\D/g, '').slice(-9); }
  var dcT = 0, dcN = 0; af.addEventListener('input', function (e) { if (!/^(phone|email)$/.test(e.target.name)) return; clearTimeout(dcT); var my = ++dcN; dcT = setTimeout(function () { var p0 = af.phone.value.trim(), e0 = af.email.value.trim(); if (norm(p0).length < 8 && e0.indexOf('@') < 1) return;
      var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'dupc'); f.append('phone', p0); f.append('email', e0); fetch(C.selfUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (my !== dcN || !j.ok || !j.dup) return; var p = $('pr-add-dup'); p.textContent = j.dup; p.classList.remove('hidden'); }).catch(function () {}); }, 600); }); // في كل العملاء لا في المعروض وحده
  af.addEventListener('input', function () { var ph = norm(af.phone.value), em = af.email.value.trim().toLowerCase(), hit = null;
    if (ph.length >= 8 || em.indexOf('@') > 0) list.rows().some(function (r) { var d = jd(r); if ((ph.length >= 8 && norm(d.phone) === ph) || (em && (d.email || '').toLowerCase() === em)) { hit = d; return true; } });
    var p = $('pr-add-dup'); p.classList.toggle('hidden', !hit); if (hit) p.textContent = T.dupFound.replace('%s', hit.name); });
  af.addEventListener('submit', function (e) { e.preventDefault(); var b = af.querySelector('button:not([type=button])'); if (b.disabled) return;
    var send = function (ask) { b.disabled = true;
      return api({ action: 'add', ask: ask, pl: window.PR && PR.pl || 'sales', name: af.name.value, phone: af.phone.value, email: af.email.value, company: af.company.value, title: af.title.value }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error');
        if (j.exists) return fxAsk(T.addDup.replace('%s', function () { return j.name; }), { ok: T.addOpen }).then(function (ok) { if (ok) return send(''); });
        if (!j.merged) toast(T.added); location.href = C.selfUrl + (window.PR && PR.pl && PR.pl !== 'sales' ? '&pl=' + encodeURIComponent(PR.pl) : '') + '&lead=' + j.lead.id; }).catch(function () { b.disabled = false; toast(L.err, 'error'); }); };
    send(1); });

  /* ---------- دمج المكررين ---------- */
  var pairs = [], pi = 0, mergedAny = false, mg = dlg('pr-merge'), keep = 'a', take = {};
  var dupT = 0, dupMore = false; function dups() { clearTimeout(dupT); dupT = setTimeout(function () { srv('dups').then(function (j) { if (!j.ok) return; var L2 = j.leads || {};
      pairs = (j.pairs || []).filter(function (p) { return L2[p[0]] && L2[p[1]]; }).map(function (p) { return [rowFor(L2[p[0]]), rowFor(L2[p[1]])]; });
      dupMore = !!j.more; badge(); }).catch(function () {}); }, 300); }
  function badge() { var b = $('pr-dups'); b.classList.toggle('hidden', !pairs.length); b.querySelector('span').textContent = T.dups.replace('%s', pairs.length + (dupMore ? '+' : '')); }
  var FL = ['name', 'phone', 'email', 'company', 'title', 'stage', 'country'];
  function mgPaint() { var p = pairs[pi]; if (!p) { mg.close(); if (mergedAny) toast(T.mgDone); if (mergedAny) location.reload(); return; } var a = jd(p[0]), b = jd(p[1]); take = {};
    $('pr-mg-pos').textContent = (pi + 1) + ' / ' + pairs.length;
    var side = function (d, k) { return '<div class="pr-mgc' + (keep === k ? ' keep' : '') + '" data-side="' + k + '"><button type="button" class="pr-mgk" data-keep="' + k + '">' + (keep === k ? '✓ ' : '') + esc(T.keep) + '</button>' +
      FL.map(function (f) { var v = f === 'stage' ? (P.stages[d.stage] || d.stage) : d[f], o = (k === 'a' ? b : a)[f], diff = String(v || '') !== String(o || '');
        return '<div' + (diff ? ' role="button" tabindex="0"' : '') + ' class="pr-mgf' + (diff ? ' diff' : '') + (take[f] === k || (!take[f] && keep === k) ? ' pick' : '') + '" data-f="' + f + '" data-from="' + k + '"><small>' + esc(T.f[f]) + '</small><span dir="auto">' + esc(v || '-') + '</span></div>'; }).join('') + '</div>'; };
    $('pr-mg').innerHTML = '<div class="grid grid-cols-2 gap-3">' + side(a, 'a') + side(b, 'b') + '</div>'; }
  $('pr-mg').addEventListener('click', function (e) { var k = e.target.closest('[data-keep]'); if (k) { keep = k.dataset.keep; take = {}; return mgPaint(); }
    var f = e.target.closest('.pr-mgf.diff'); if (!f) return; take[f.dataset.f] = f.dataset.from;
    this.querySelectorAll('.pr-mgf[data-f="' + f.dataset.f + '"]').forEach(function (x) { x.classList.toggle('pick', x === f); }); });
  $('pr-mg').addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.pr-mgf.diff')) { e.preventDefault(); e.target.click(); } });
  $('pr-dups').addEventListener('click', function () { if (!pairs.length) return; pi = 0; keep = 'a'; mgPaint(); mg.showModal(); });
  $('pr-mg-skip').addEventListener('click', function () { var p = pairs[pi], b = this, f = new FormData(); if (!p) return; b.disabled = true; f.append('_csrf', C.csrf); f.append('action', 'nodup'); f.append('a', jd(p[0]).id); f.append('b', jd(p[1]).id);
    fetch(C.selfUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); pairs.splice(pi, 1); badge(); keep = 'a'; mgPaint(); }).catch(function () { b.disabled = false; no(); }); }); // لا يُعرض الزوج مرة أخرى
  $('pr-mg-go').addEventListener('click', function () { var p = pairs[pi], a = jd(p[0]), b = jd(p[1]), kid = keep === 'a' ? a.id : b.id, btn = this, d = { action: 'merge', a: a.id, b: b.id, keep: kid };
    Object.keys(take).forEach(function (f) { if (take[f] !== keep) d['pick[' + (f === 'stage' ? 'stage' : f) + ']'] = 'drop'; });
    var K = keep === 'a' ? a : b, D = keep === 'a' ? b : a, gone0 = FL.filter(function (f) { return f !== 'phone' && f !== 'email'; }).map(function (f) { var o = keep === 'a' ? 'b' : 'a', win = take[f] ? take[f] : (String(K[f] || '') === '' ? o : keep), v = win === keep ? D[f] : K[f], w = win === keep ? K[f] : D[f]; return v && String(v) !== String(w || '') ? T.f[f] + ': ' + (f === 'stage' ? P.stages[v] || v : v) : ''; }).filter(Boolean);
    fxAsk(T.mgAsk.split('%a').join(D.name || '-').replace('%b', K.name || '-') + (gone0.length ? ' ' + T.mgDrop.replace('%s', gone0.join('، ')) : ''), { danger: true, ok: T.mgOk }).then(function (yes) { if (!yes) return;
    btn.disabled = true; api(d).then(function (j) { btn.disabled = false; if (!j.ok) return toast(j.error || L.err, 'error'); mergedAny = true; toast(T.merged); if (j.trash && LP.undoBar) { try { sessionStorage.setItem('pr_undo', j.trash + '|' + Date.now()); } catch (e) {} LP.undoBar(j.trash, T.mgUndo); mg.appendChild(document.getElementById('ld-undo')); }
      var gone = rowOf(j.gone); if (gone) { delete more[j.gone]; list.remove(gone); } var gid = +j.gone; pairs = pairs.filter(function (x) { return +jd(x[0]).id !== gid && +jd(x[1]).id !== gid; }); badge(); keep = 'a'; mgPaint(); }).catch(function () { btn.disabled = false; toast(L.err, 'error'); }); }); });
  if (window.requestIdleCallback) requestIdleCallback(dups, { timeout: 5000 }); else setTimeout(dups, 1500); // بعد أن تهدأ الصفحة

  // بعد آخر زوج تُعاد الصفحة: يبقى زر التراجع ظاهرًا
  try { var ud = (sessionStorage.getItem('pr_undo') || '').split('|'); sessionStorage.removeItem('pr_undo'); if (+ud[0] && Date.now() - ud[1] < 15000) (function w(n) { if (LP.undoBar) LP.undoBar(+ud[0], T.mgUndo); else if (n) setTimeout(function () { w(n - 1); }, 200); })(25); } catch (e) {}
  /* ---------- Apollo بالجملة ---------- */
  function ids() { return list.selected().map(function (r) { return jd(r).id; }); }
  if ($('pb-enrich')) $('pb-enrich').addEventListener('click', function () { var s = ids(), b = this; if (!s.length) return; b.disabled = true; b.classList.add('pd-busy');
    var n0 = Math.min(25, s.length), off = function () { b.disabled = false; b.classList.remove('pd-busy'); };
    fxAsk(L.revAsk.replace('%s', n0)).then(function (ok) { if (ok === false || ok === null) return off();
      return LP.bulk(s.slice(0, 25), 'enrich', {}).then(function (j) { off(); if (!j.ok) return toast(j.error || L.err, 'error');
        toast(T.enriched.replace('%s', j.done) + (s.length > 25 ? ' ' + L.revOver : '') + (j.error ? ' ' + j.error : ''), j.error ? 'info' : 'success'); setTimeout(function () { location.reload(); }, 1800); }); }).catch(function () { off(); no(); }); });
  var sq = $('pr-seq') ? dlg('pr-seq') : null, seqPick = null;
  if ($('pb-seq')) $('pb-seq').addEventListener('click', function () { var s = ids(); if (!s.length) return; seqPick = null; $('pr-seq-go').disabled = true; $('pr-seq-l').innerHTML = '<p class="text-xs text-ink-500">' + esc(T.seqLoad) + '</p>'; sq.showModal();
    api({ action: 'seqs', id: s[0] }).then(function (j) { if (!j.ok) { $('pr-seq-l').innerHTML = '<p class="text-xs text-red-600">' + esc(j.error || L.err) + '</p>'; return; }
      $('pr-seq-l').innerHTML = (j.seqs || []).length ? j.seqs.map(function (q) { return '<button type="button" class="pd-plan w-full" data-seq="' + esc(q.id) + '" data-n="' + esc(q.name) + '"><b>' + esc(q.name) + '</b><span class="text-[10px] ' + (q.active ? 'text-lime-700' : 'text-ink-400') + '">' + (q.active ? '●' : '○') + '</span></button>'; }).join('') : '<p class="text-xs text-ink-500">' + esc(T.noSeq) + '</p>';
      $('pr-seq-acc').innerHTML = (j.accounts || []).map(function (a) { return '<option value="' + esc(a.id) + '">' + esc(a.email) + '</option>'; }).join(''); }).catch(function () { $('pr-seq-l').innerHTML = '<p class="text-xs text-red-600">' + esc(L.err) + '</p>'; }); });
  if (sq) { $('pr-seq-l').addEventListener('click', function (e) { var b = e.target.closest('[data-seq]'); if (!b) return; seqPick = b; this.querySelectorAll('[data-seq]').forEach(function (x) { x.classList.toggle('ring-2', x === b); x.classList.toggle('ring-brand-500', x === b); }); $('pr-seq-go').disabled = !$('pr-seq-acc').value; });
    $('pr-seq-go').addEventListener('click', function () { var b = this; b.disabled = true; var s = ids(), i = 0, tot = 0, sk = 0, er = '';
      (function step() { if (i >= s.length) { b.disabled = false; sq.close(); return toast(L.seqOver.replace('%s', tot).replace('%s', sk) + (er ? ' ' + er : ''), er ? 'info' : 'success'); }
        var part = s.slice(i, i + 50); i += 50; LP.bulk(part, 'seq', { seq: seqPick.dataset.seq, acc: $('pr-seq-acc').value, seq_name: seqPick.dataset.n }).then(function (j) { if (!j.ok) { b.disabled = false; return toast(j.error || L.err, 'error'); } tot += j.done || 0; sk += j.skip || 0; er = j.error || er; step(); }).catch(function () { b.disabled = false; no(); }); })(); }); }
})();
