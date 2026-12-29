/* المنافسين: أرقام فوق، كروت بمكانك قدام كل منافس، لوحة جانبية لكل منافس (تغييرات/أسعار/عروض)،
   سجل تغييرات متجمّع بالأيام مع فلاتر، ومقارنة أسعار بشريط مكان؛ كل الإجراءات من غير reload */
(function () {
  var docBound = false, curEsc = null, curTab = null;
  function boot() {
  // live.js بيبدّل محتوى الصفحة من غير ما يشغّل الملفات الخارجية تاني، فبنعيد الربط على العناصر الجديدة
  var X = window.CX, root = document.getElementById('cx'); if (!X || !root || root.__cxBound) return; root.__cxBound = 1; var T = X.T, D = X.d, K = X.kinds;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  /* رابط خارجي آمن: http/https فقط، فالروابط آتية من مواقع وإعلانات لا نتحكم فيها */
  function hu(s) { s = String(s == null ? '' : s).trim(); return /^https?:\/\//i.test(s) ? esc(s) : '#'; }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function f(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function num(v) { return (+v || 0).toLocaleString('en-US'); }
  function kfmt(v) { if (v == null) return '-'; var a = Math.abs(v), s = v < 0 ? '-' : ''; return s + (a >= 1e6 ? (a / 1e6).toFixed(a >= 1e7 ? 0 : 1) + 'M' : a >= 1e4 ? (a / 1e3).toFixed(a >= 1e5 ? 0 : 1) + 'K' : a.toLocaleString('en-US')); }
  var KC = { price_up: '#dc2626', price_down: '#147A4D', price: '#d97706', offer_new: '#078248', offer_gone: '#5C6862', svc_new: '#078248', svc_gone: '#5C6862', hours: '#5C6862', down: '#dc2626', up: '#147A4D', soc_bio: '#078248', soc_name: '#078248', soc_link: '#078248', ad_new: '#078248', ad_stop: '#5C6862', page_new: '#078248', seo: '#078248', tech_new: '#078248', code_new: '#ea580c', rating: '#ca8a04', rev_bad: '#dc2626' };
  var KI = { price_up: 'trend_up', price_down: 'trend_down', price: 'tag', offer_new: 'star', offer_gone: 'star', svc_new: 'plus', svc_gone: 'trash', hours: 'clock', down: 'alert', up: 'check', soc_bio: 'pencil', soc_name: 'pencil', soc_link: 'link', ad_new: 'megaphone', ad_stop: 'megaphone', page_new: 'plus', seo: 'search', tech_new: 'sliders', code_new: 'tag', rating: 'star', rev_bad: 'star' };
  var GR = [['#078248', '#0CD273'], ['#078248', '#0CD273'], ['#147A4D', '#0CD273'], ['#ea580c', '#f59e0b'], ['#078248', '#2DD680'], ['#A52E3B', '#f97316']];
  function grad(n) { var h = 0; for (var i = 0; i < n.length; i++) h = (h * 31 + n.charCodeAt(i)) >>> 0; var g = GR[h % GR.length]; return 'linear-gradient(135deg,' + g[0] + ',' + g[1] + ')'; }
  function post(d) { var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', '1'); Object.keys(d).forEach(function (k) { fd.append(k, d[k]); });
    return fetch(X.self, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { return JSON.parse(t.slice(t.indexOf('{'))); }).catch(function () { return { ok: false, net: 1, error: T.net }; }); }
  function after(j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); return false; } (j.flash || []).forEach(function (m) { toast(m.msg, m.type === 'error' ? 'error' : 'success'); }); D = j.d; paint(); if (typeof ovLoad === 'function') ovLoad(); return true; }
  var flt = { kind: '', cid: '' }, onlyCheap = false;

  /* مكانك قدام كل منافس: كام خدمة هو أرخص/أغلى */
  function stand(cid) { var ch = 0, ex = 0; D.prices.forEach(function (r) { var h = r.them[cid]; if (h && h.d != null) { if (h.d < 0) ch++; else if (h.d > 0) ex++; } }); return { ch: ch, ex: ex }; }
  function pl(n, k, disp) { var F = (T.pl || {})[k] || ['%s', '%s', '%s', '%s'], m = n % 100, s = (disp != null && /[KM]$/.test(disp)) ? F[3] : n === 1 ? F[0] : n === 2 ? F[1] : (m >= 3 && m <= 10 ? F[2] : F[3]); return s.replace('%s', disp != null ? disp : n); }
  var PLAT = [[/facebook\.com|fb\.com/, 'Facebook', 'f'], [/instagram\.com/, 'Instagram', 'IG'], [/linkedin\.com/, 'LinkedIn', 'in'], [/twitter\.com|\/\/(www\.)?x\.com/, 'X', 'X'], [/tiktok\.com/, 'TikTok', 'TT'], [/youtube\.com|youtu\.be/, 'YouTube', 'YT'], [/snapchat\.com/, 'Snapchat', 'SC'], [/wa\.me|whatsapp\.com/, 'WhatsApp', 'WA'], [/google\.[a-z.]+\/maps|maps\.app\.goo\.gl|g\.page/, 'Google Maps', 'G'], [/t\.me|telegram/, 'Telegram', 'TG']];
  function lk(l) { var p = null; PLAT.some(function (x) { if (x[0].test(l)) { p = x; return true; } return false; }); return '<a class="cx-lk' + (p ? ' cx-plat' : '') + '" href="' + hu(l) + '" target="_blank" rel="noopener" title="' + esc(p ? p[1] : l) + '" aria-label="' + esc(p ? p[1] : l) + '">' + (p ? '<i>' + p[2] + '</i>' : ic('link')) + '</a>'; }
  function evRow(e, withName) { var c = KC[e.kind] || '#5C6862';
    return '<div class="cx-ev" style="--c:' + c + '"><span class="cx-evi">' + ic(KI[e.kind] || 'dots', 'w-3.5 h-3.5') + '</span><div class="min-w-0 flex-1"><div class="text-sm"><b class="cx-k">' + esc(K[e.kind] || e.kind) + '</b> ' + (withName ? '<b class="text-ink-900" dir="auto">' + esc(e.cname) + '</b>' + (e.title ? ' · ' : '') : '') + (e.title ? '<span class="text-ink-700 cx-evt" dir="auto">' + esc(e.title) + '</span>' : '') + (e.x > 1 ? ' <em class="cx-x2" title="' + esc(f(T.times, e.x)) + '">×' + e.x + '</em>' : '') + '</div>' + (e.detail ? '<div class="text-xs text-ink-500 cx-evd" dir="auto">' + esc(e.detail) + '</div>' : '') + '</div><small class="text-[11px] text-ink-400 whitespace-nowrap">' + esc(e.date) + '</small></div>'; }
  function dayLabel(d) { if (d === X.today) return T.today; if (d === X.yday) return T.yday; // يوم الشركة لا يوم الجهاز
    return d.split('-').reverse().join('/'); }

  function addForm() { var L = { s1: T.fs1, s2: T.fs2, s3: T.fs3, next: T.fnext, back: T.fback, hint: T.fh1, h2: T.fh2 };
    return '<form class="cx-add cxm" data-add novalidate role="dialog" aria-modal="true" aria-labelledby="cxm-t"><div class="cxm-h"><b id="cxm-t">' + esc(T.add) + '</b><button type="button" class="cxm-x" data-cxm-close aria-label="' + esc(T.close) + '">✕</button></div>' +
    '<ol class="cxm-steps"><li class="on" data-si="1"><i>1</i>' + esc(L.s1) + '</li><li data-si="2"><i>2</i>' + esc(L.s2) + '</li><li data-si="3"><i>3</i>' + esc(L.s3) + '</li></ol>' +
    '<div class="cxm-p" data-step="1"><p class="cxm-hint">' + esc(L.hint) + '</p>' +
    '<label><span>' + esc(T.url) + '</span><div class="cx-url"><span class="cx-fav" data-fav>' + ic('link') + '</span><input name="url" class="input" dir="ltr" placeholder="https://example.com" autocomplete="off"></div></label>' +
    '<label><span>' + esc(T.name) + '</span><input name="name" maxlength="120" class="input" autocomplete="off"></label>' +
    '<div class="cxm-f"><span></span><button type="button" class="btn-primary" data-cxm-next>' + esc(L.next) + '</button></div></div>' +
    '<div class="cxm-p hidden" data-step="2"><p class="cxm-hint">' + esc(L.h2) + '</p>' +
    '<label><span>' + esc(T.links) + ' <small>' + esc(T.linksH) + '</small></span><textarea name="links" rows="3" class="input" dir="ltr" placeholder="https://instagram.com/…"></textarea></label>' +
    '<label><span>' + esc(T.note) + ' <small>' + esc(T.opt) + '</small></span><input name="note" maxlength="500" class="input"></label>' +
    '<div class="cxm-f"><button type="button" class="btn-ghost" data-cxm-back>' + esc(L.back) + '</button><button class="btn-primary" data-go>' + esc(T.addGo) + '</button></div></div>' +
    '<div class="cxm-p hidden" data-step="3"><div class="cxm-read"><span class="ai-spin"></span><b>' + esc(T.reading) + '</b><div class="cxm-bar"><i></i></div></div></div>' +
    '<p class="cx-wait hidden"></p></form>'; }
  function cxmGo(fm, n) { fm.querySelectorAll('[data-step]').forEach(function (x) { x.classList.toggle('hidden', x.dataset.step !== String(n)); });
    fm.querySelectorAll('[data-si]').forEach(function (x) { x.classList.toggle('on', +x.dataset.si <= n); x.classList.toggle('done', +x.dataset.si < n); }); }
  var backF = null;
  /* فتح النافذة لإضافة جديدة أو لتعديل منافس: كل فتح يبدأ من حالة معروفة، فلا يبقى رقم تعديل أُلغي */
  function cxmOpen(v, id) { var pp = root.querySelector('[data-pop]'), fm = pp && pp.querySelector('[data-add]'); if (!fm) return; backF = document.activeElement; fm.reset(); delete fm.dataset.editId; if (id) fm.dataset.editId = id;
    ['name', 'url', 'links', 'note'].forEach(function (k) { fm.elements[k].value = (v && v[k]) || ''; }); fm.querySelector('#cxm-t').textContent = id ? T.edit : T.add; var go = fm.querySelector('[data-go]'); go.disabled = false; go.textContent = id ? T.save : T.addGo; fm.querySelector('.cx-wait').classList.add('hidden');
    pp.classList.remove('hidden'); cxmGo(fm, 1); fm.elements.url.focus(); }
  function trap(box, e) { var fs = [].filter.call(box.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea,summary'), function (x) { return x.offsetParent !== null; }), a = fs[0], z = fs[fs.length - 1], n = document.activeElement; if (!a) return;
    if (!box.contains(n) || (e.shiftKey && n === a) || (!e.shiftKey && n === z)) { e.preventDefault(); (e.shiftKey ? z : a).focus(); } }
  function cxmClose() { var pp = root.querySelector('[data-pop]'); if (!pp || pp.classList.contains('hidden')) return false; pp.classList.add('hidden'); if (backF && backF.isConnected) backF.focus(); var fm = pp.querySelector('[data-add]'); if (fm && !fm.querySelector('[data-step="3"]:not(.hidden)')) { fm.reset(); delete fm.dataset.editId; cxmGo(fm, 1); } return true; }
  root.addEventListener('click', function (e) { var t = e.target;
    if (t.closest && t.closest('[data-cxm-close]')) { cxmClose(); return; }
    if (t.classList && t.classList.contains('cx-pop')) { cxmClose(); return; }
    var fm = t.closest && t.closest('.cxm'); if (!fm) return;
    if (t.closest('[data-cxm-back]')) { cxmGo(fm, 1); return; }
    if (t.closest('[data-cxm-next]')) { var u = fm.url.value.trim(); if (!u) { fm.url.focus(); fm.url.classList.add('cxm-bad'); return; } if (!/^https?:\/\//i.test(u)) fm.url.value = 'https://' + u;
      if (!fm.name.value.trim()) { try { var h = new URL(fm.url.value).hostname.replace(/^www\./, ''); fm.name.value = h.split('.')[0].replace(/^./, function (c) { return c.toUpperCase(); }); } catch (x) {} }
      fm.url.classList.remove('cxm-bad'); cxmGo(fm, 2); fm.links.focus(); } });
  root.addEventListener('submit', function (e) { var fm = e.target.closest && e.target.closest('.cxm'); if (fm && fm.url.value.trim()) cxmGo(fm, 3); }, true);

  /* منافسون مقترحون */
  var sgBusy = false, sgErr = '';
  function sugHtml() { var g = D.sug; if (!g || !X.can) return ''; var full = D.comps.filter(function (c) { return !c.self; }).length >= 15;
    return '<div class="cx-bh"><div><b>' + esc(T.sgT) + '</b><p class="cs-sub !mb-0">' + esc(T.sgH) + '</p></div>' + (g.ready && g.ai ? '<button type="button" class="btn-ghost !py-1.5 !text-xs border border-ink-200" data-sggo' + (sgBusy ? ' disabled' : '') + '>' + ic('refresh') + esc(g.at ? T.sgMore : T.sgGo) + '</button>' : '') + '</div>' +
      (sgBusy ? '<p class="cs-pend" role="status"><span class="ai-spin"></span>' + esc(T.sgBusy) + '</p>' : sgErr ? '<p class="cs-err" role="alert">' + esc(sgErr) + '</p>' : '') +
      (!g.ready ? '<p class="cs-note">' + esc(T.sgKb) + ' <a class="link" href="' + esc(X.kb) + '">' + esc(T.kbL) + '</a></p>' : g.list.length ? '<div class="cx-sg' + (sgBusy ? ' is-busy' : '') + '">' + g.list.map(function (x) {
        return '<article class="cx-sgc" data-sg="' + esc(x.host) + '"><div class="flex items-center gap-3"><span class="cx-av" style="background:' + grad(x.name) + '">' + esc(x.name.charAt(0)) + '<img class="co-lg" src="index.php?p=competitors&ajax=logo&sug=' + encodeURIComponent(x.host) + '" alt="" loading="lazy" decoding="async" onload="this.parentNode.classList.add(\'has-lg\')" onerror="this.remove()"></span><div class="min-w-0 flex-1"><b class="cx-nm text-ink-900" dir="auto">' + esc(x.name) + '</b><a class="text-xs link block" dir="ltr" href="' + hu(x.url) + '" target="_blank" rel="noopener">' + esc(x.host) + '</a></div></div>' +
          (x.why ? '<p dir="auto">' + esc(x.why) + '</p>' : '') + (x.wins ? '<span class="cx-sgw">' + esc(f(T.sgWins, x.wins)) + '</span>' : '') +
          '<div class="cx-sga"><button type="button" class="btn-primary !py-1.5 !text-xs" data-sgadd' + (full || sgBusy ? ' disabled' : '') + '>' + ic('plus') + esc(T.sgAdd) + '</button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-sgno' + (sgBusy ? ' disabled' : '') + '>' + esc(T.sgNo) + '</button></div></article>'; }).join('') + '</div>' : !sgBusy && !sgErr && g.at ? '<p class="text-sm text-ink-500">' + esc(T.sgNone) + '</p>' : ''); }
  function sugPaint() { var s = root.querySelector('[data-sug]'); if (s) s.innerHTML = sugHtml(); }
  /* زر الرأس: ينقل إلى القسم، ويبدأ البحث إن لم تكن هناك اقتراحات معروضة */
  function sugTop() { var s = root.querySelector('[data-sug]'), g = D.sug; if (!s) return; s.scrollIntoView({ block: 'start', behavior: 'smooth' }); if (g.ready && !g.ai) { toast(T.sgAi, 'error'); return; } if (g.ready && !g.list.length) sugRun(false); }
  function sugRun(auto) { if (sgBusy) return; sgBusy = true; sgErr = ''; sugPaint(); post({ action: 'sug_run', auto: auto ? 1 : '' }).then(function (j) { sgBusy = false; if (j && j.sug) D.sug = j.sug; if (!j || !j.ok) sgErr = (j && j.error) || T.err; sugPaint(); }); }
  root.addEventListener('click', function (e) { var b, card, h; if (e.target.closest('[data-sggo]')) { sugRun(false); return; }
    if ((b = e.target.closest('[data-sgadd],[data-sgno]'))) { card = b.closest('[data-sg]'); h = card.dataset.sg; var x = D.sug.list.filter(function (y) { return y.host === h; })[0]; if (!x) return; card.querySelectorAll('button').forEach(function (z) { z.disabled = true; });
      if (b.hasAttribute('data-sgno')) { post({ action: 'sug_no', host: h }).then(function (j) { if (j && j.ok) D.sug = j.sug; else toast((j && j.error) || T.err, 'error'); sugPaint(); }); return; }
      b.textContent = T.sgAdding; post({ action: 'add', name: x.name, url: x.url, links: '', note: '' }).then(function (j) { if (!after(j)) sugPaint(); }); } });

  function paint() { var cs = D.comps;
    if (!cs.length) { headActs(null); root.innerHTML = '<div class="ds-state"><span class="ds-state-ico">' + ic('eye', 'w-7 h-7') + '</span><h2 class="ds-state-title">' + esc(T.emptyT) + '</h2><p class="ds-state-text">' + esc(T.emptyD) + '</p><div class="ds-state-actions"><button type="button" class="btn-primary" data-open-add>' + ic('plus') + esc(T.first) + '</button>' + (X.can && D.sug ? '<button type="button" class="btn-ghost border border-ink-200" data-sgtop>' + ic('search') + esc(T.sgGo) + '</button>' : '') + '</div></div>' + (X.can && D.sug ? '<section class="cx-box cx-sug" data-sug>' + sugHtml() + '</section>' : '') + '<div class="cx-pop hidden" data-pop>' + addForm() + '</div>'; var sb = root.querySelector('[data-sgtop]'); if (sb) sb.onclick = sugTop; return; }
    var k = D.k;
    var h = '<div class="ui-head"><p>' + esc(T.intro) + '</p><div class="cx-addw"><span class="cx-cap tabular-nums" title="' + esc(f(T.capT, 15)) + '">' + esc(f(T.cap, cs.filter(function (c) { return !c.self; }).length, 15)) + '</span>' + (X.can && D.sug ? '<button type="button" class="btn-ghost border border-ink-200" data-sgtop>' + ic('search') + esc(T.sgGo) + '</button>' : '') + '<button type="button" class="btn-primary" data-open-add>' + ic('plus') + esc(T.add) + '</button></div></div><div class="ui-kpis cx-k5">' + [[k.n, pl(k.n, 'kN', ''), '#078248', 'eye'], [k.changes, pl(k.changes, 'kCh', ''), '#078248', 'refresh'], [k.up, T.kUp, '#dc2626', 'trend_up'], [k.down, T.kDown, '#147A4D', 'trend_down'], [k.cheaper, T.kCheap, '#ea580c', 'tag']].filter(function (x, i) { return i < 2 || (k.up + k.down + k.cheaper) > 0; }).map(function (x) {
      return '<div class="ui-kpi"><b>' + num(x[0]) + '</b><span>' + esc(x[1]) + '</span></div>'; }).join('') + '</div><div class="cx-pop hidden" data-pop>' + addForm() + '</div>';
    // الكروت
    cs = cs.slice().sort(function (a, b) { return (b.self || 0) - (a.self || 0); });
    h += '<section class="cx-cards">' + cs.map(function (c) { var st = stand(c.id), ev = D.events.filter(function (e) { return e.cid === c.id; }), last = ev[0];
      return '<article class="cx-card' + (c.self ? ' is-self' : '') + '" data-cid="' + c.id + '" tabindex="0" role="group" aria-label="' + esc(c.name) + '"><div class="flex items-start gap-3"><span class="cx-av" style="background:' + grad(c.name) + '">' + esc(c.name.charAt(0)) + lgo(c) + '</span><div class="min-w-0 flex-1"><b class="cx-nm text-ink-900" dir="auto" title="' + esc(c.name) + '">' + esc(c.name) + '</b>' + (c.self ? ' <span class="cx-you">' + esc(T.oYou) + '</span>' : '') + (c.host && hu(c.url) !== '#' ? '<a class="text-xs link block" dir="ltr" href="' + hu(c.url) + '" target="_blank" rel="noopener" data-stop>' + esc(c.host) + '</a>' : '') + '</div>' +
        '<span class="cx-st ' + (!c.checked ? 'never' : c.ok ? 'ok' : 'bad') + '" title="' + esc(c.checked + (!c.ok && c.err ? ' - ' + c.err : '')) + '"><i></i>' + esc(!c.checked ? T.never : c.ok ? f(T.chk, c.ago) : T.down) + '</span></div>' +
        '<div class="cx-mini">' + (c.services.length ? '<span>' + esc(pl(c.services.length, 'svc')) + '</span>' : '') + (c.offers.length ? '<span>' + esc(pl(c.offers.length, 'offer')) + '</span>' : '') + (st.ch ? '<span class="cheap">' + esc(f(T.cheaperIn, st.ch)) + '</span>' : '') + (st.ex ? '<span class="exp">' + esc(f(T.pricierIn, st.ex)) + '</span>' : '') + '</div>' +
        (c.self ? '' : c.lastDays != null ? '<p class="cx-last' + (c.lastDays > 30 ? ' idle' : '') + '">' + esc(c.lastDays === 0 ? T.oLastToday : f(c.lastDays > 30 ? T.idleOn : T.lastOn, f(T.ago, pl(c.lastDays, 'day')))) + '</p>' : '') + (c.checked && !c.ok ? '<p class="cx-why">' + esc(T.whyDown) + (c.err ? ' <small dir="auto">(' + esc(c.err) + ')</small>' : '') + '</p>' : '') + (c.rate ? '<div class="cs-cardl"><span class="cg-st">★</span><b>' + c.rate.avg + '</b> ' + esc(f(T.gCard, kfmt(c.rate.n), c.rate.b)) + '</div>' : '') + (c.soc && c.soc.followers ? '<div class="cs-cardl">' + ic('users', 'w-3.5 h-3.5') + '<span>' + esc(pl(c.soc.followers, 'fol', kfmt(c.soc.followers))) + (c.soc.n ? ' ' + esc(f(T.onAcc, pl(c.soc.n, 'acc'))) : '') + '</span>' + (c.soc.g7 != null && c.soc.g7 !== 0 ? ' <em class="' + (c.soc.g7 > 0 ? 'up' : 'dn') + '">' + (c.soc.g7 > 0 ? '+' : '') + kfmt(c.soc.g7) + ' ' + esc(T.sWeek) + '</em>' : '') + '</div>' : '') +
        (last ? evRow(last) : '<p class="text-xs text-ink-400">' + esc(c.self ? T.selfH : T.noCh) + '</p>') +
        (c.self ? '' : '<div class="mt-2 text-[11px] font-semibold text-brand-600 flex items-center gap-1">' + esc(T.drill) + ic('chevron-left', 'w-3.5 h-3.5 cx-chl') + '</div>') +
        '<div class="cx-acts" data-stop><button type="button" class="btn-ghost !py-1 !text-xs" data-check>' + ic('refresh') + '<span>' + esc(T.check) + '</span></button>' + c.links.map(lk).join('') +
        '<span class="cx-end">' + (c.self ? '' : '<button type="button" class="cx-lk" data-edit title="' + esc(T.edit) + '" aria-label="' + esc(T.edit) + '">' + ic('pencil') + '</button>') +
        (c.self ? '' : '<button type="button" class="cx-del" data-del title="' + esc(T.del) + '" aria-label="' + esc(T.del + ': ' + c.name) + '">' + ic('trash') + '</button>') + '</span></div></article>'; }).join('') + '</section>';
    if (X.can) h += '<section class="cx-box cx-sug" data-sug>' + sugHtml() + '</section>';
    // السجل + المقارنة
    var base = D.events.filter(function (e) { return flt.old || e.recent; }), nOld = D.events.length - D.events.filter(function (e) { return e.recent; }).length;
    var evs = base.filter(function (e) { return (!flt.kind || e.kind === flt.kind) && (!flt.cid || e.cid === +flt.cid); }), used = {}; base.forEach(function (e) { used[e.kind] = (used[e.kind] || 0) + 1; });
    var days = []; evs.forEach(function (e) { var g = days[days.length - 1]; if (!g || g.d !== e.day) days.push(g = { d: e.day, l: [] }); g.l.push(e); });
    var ovH = '<div data-ov class="cx-ov">' + (OV ? ovHtml(OV) : '<p class="text-sm text-ink-400 p-3"><span class="ai-spin"></span> ' + esc(T.oLoading) + '</p>') + '</div>';
    var wn = {}; cs.forEach(function (c) { wn[c.id] = c.name; });
    if (D.week) h += '<section class="cx-box cx-week"><div class="cx-bh"><b>' + esc(T.week) + ' <small class="cx-per">' + esc(T.weekD) + '</small></b></div>' + (D.week.filter(function (w) { return wn[w.cid]; }).map(function (w) { return '<p><b dir="auto">' + esc(wn[w.cid]) + '</b> ' + w.k.map(function (x) { return '<span>' + esc(K[x[0]] || x[0]) + ' <i>' + num(x[1]) + '</i></span>'; }).join('') + '</p>'; }).join('') || '<p class="text-sm text-ink-500">' + esc(T.weekNo) + '</p>') + '</section>';
    h += '<div class="cx-grid"><section class="cx-box"><div class="cx-bh"><b>' + esc(T.feed) + (flt.old ? '' : ' <small class="cx-per">' + esc(T.last30) + '</small>') + '</b><select data-fc class="cx-sel" aria-label="' + esc(T.allC) + '"><option value="">' + esc(T.allC) + '</option>' + cs.map(function (c) { return '<option value="' + c.id + '"' + (+flt.cid === c.id ? ' selected' : '') + '>' + esc(c.name) + '</option>'; }).join('') + '</select></div>' +
      (base.length ? '<div class="cx-chips"><button type="button" data-fk=""' + (!flt.kind ? ' class="on"' : '') + '>' + esc(T.all) + ' <i>' + base.length + '</i></button>' + Object.keys(used).map(function (kk) { return '<button type="button" aria-pressed="' + (flt.kind === kk) + '" data-fk="' + kk + '" style="--c:' + (KC[kk] || '#5C6862') + '"' + (flt.kind === kk ? ' class="on"' : '') + '>' + esc(K[kk] || kk) + ' <i>' + used[kk] + '</i></button>'; }).join('') + '</div>' : '') +
      '<div class="cx-feed">' + (days.length ? days.map(function (g) { return '<div class="cx-day"><span>' + esc(dayLabel(g.d)) + '</span>' + g.l.map(function (e) { return evRow(e, true); }).join('') + '</div>'; }).join('') : '<p class="text-sm text-ink-400 p-2">' + esc(T.feedNone) + '</p>') + (!flt.old && nOld ? '<button type="button" class="cx-older" data-older>' + esc(f(T.older, nOld)) + '</button>' : '') + '</div></section>';
    var hCmp = h.length, anyMatch = D.prices.some(function (r) { return cs.some(function (c) { var x = r.them[c.id]; return x && x.n != null; }); });
    h += '<section class="cx-box cx-cmp"><div class="cx-bh"><b>' + esc(T.cmp) + '</b>' + (D.prices.length ? '<label class="cx-only"><input type="checkbox" data-only' + (onlyCheap ? ' checked' : '') + '> ' + esc(T.onlyCheap) + '</label>' : '') + '</div><p class="text-xs text-ink-500 mb-3">' + esc(T.cmpD) + '</p>';
    if (!D.prices.length) h += '<div class="cx-none">' + esc(T.cmpNone) + ' <a class="link" href="' + esc(X.kb) + '">' + esc(T.kbL) + '</a></div>';
    else { var has = function (r) { return cs.some(function (c) { var x = r.them[c.id]; return x && x.n != null; }); }, lone = D.prices.filter(function (r) { return !has(r); });
      var rows = D.prices.filter(has).filter(function (r) { return !onlyCheap || cs.some(function (c) { var x = r.them[c.id]; return x && x.d != null && x.d < 0; }); });
      h += '<div class="cx-rows">' + rows.map(function (r) { var pts = cs.map(function (c) { var x = r.them[c.id]; return x && x.n != null ? { c: c, x: x } : null; }).filter(Boolean), all = pts.map(function (p) { return p.x.n; }).concat(r.mn != null ? [r.mn] : []),
          lo = Math.min.apply(null, all), hi = Math.max.apply(null, all), pos = function (v) { return hi === lo ? 50 : (v - lo) / (hi - lo) * 100; };
        return '<div class="cx-row"><div class="cx-rn"><b>' + esc(r.name) + '</b><span dir="auto">' + esc(T.mine) + ': ' + esc(r.mine || '-') + '</span></div>' +
          '<div class="cx-bar">' + (all.length > 1 ? '<i class="cx-rng"></i>' : '') + pts.map(function (p) { return '<span class="cx-dot ' + (p.x.d < 0 ? 'ch' : p.x.d > 0 ? 'ex' : '') + '" style="--x:' + pos(p.x.n) + '%" title="' + esc(p.c.name + ': ' + p.x.price + (p.x.d != null ? ' (' + (p.x.d > 0 ? '+' : '') + p.x.d + '%)' : '')) + '">' + esc(p.c.name.charAt(0)) + '</span>'; }).join('') +
          (r.mn != null ? '<span class="cx-me" style="--x:' + pos(r.mn) + '%" title="' + esc(T.mine + ': ' + r.mine) + '">' + esc(T.pos) + '</span>' : '') + '</div>' +
          '<div class="cx-vals">' + pts.map(function (p) { return '<span class="' + (p.x.d < 0 ? 'ch' : p.x.d > 0 ? 'ex' : '') + '"><b>' + esc(p.c.name) + '</b> <span dir="auto">' + esc(p.x.price) + '</span>' + (p.x.d ? ' <em>' + (p.x.d > 0 ? '+' : '') + p.x.d + '%</em>' : '') + '</span>'; }).join('') + '</div></div>'; }).join('') + '</div>' +
        (lone.length ? '<details class="cx-lone"><summary>' + esc(f(T.lone, lone.length)) + '</summary><p>' + lone.map(function (r) { return esc(r.name) + ' <span dir="auto">(' + esc(r.mine || '-') + ')</span>'; }).join(T.sep) + '</p></details>' : '') +
        '<p class="cx-leg"><span class="ch">●</span> ' + esc(T.cheap) + ' <span class="ex">●</span> ' + esc(T.exp) + '</p>'; }
    h += '</section>'; if (!anyMatch) h = h.slice(0, hCmp).replace('<div class="cx-grid">', '<div class="cx-grid one">'); // مفيش أسعار تتقارن (الشائع في B2B): القسم كله ملوش لازمة
    root.innerHTML = h + '</div>' + ovH + sheetHtml(); headActs(root.querySelector('.cx-addw')); }
  // زر الإضافة في صف العنوان، فوق كل التنبيهات
  function headActs(el) { var s = document.getElementById('pg-acts'); if (!s) return; s.innerHTML = ''; if (!el) return; s.appendChild(el); el.querySelector('[data-open-add]').onclick = function () { cxmOpen(null); }; var sb = el.querySelector('[data-sgtop]'); if (sb) sb.onclick = sugTop; }

  /* لوحة المنافس */
  // شعار المنافس فوق الحرف الأول، ويبقى الحرف إن لم يوجد شعار
  function lgo(c) { return c.host ? '<img class="co-lg" src="index.php?p=competitors&ajax=logo&id=' + c.id + '&h=' + encodeURIComponent(c.host) + '" alt="" loading="lazy" decoding="async" onload="this.parentNode.classList.add(\'has-lg\')" onerror="this.remove()">' : ''; }
  var openId = null, sTab = 'ch', sq = '';
  function sheetHtml() { return '<div class="cx-sh' + (openId ? ' open' : '') + '" data-sh><div class="cx-shb" data-shx></div><aside role="dialog" aria-modal="true" aria-labelledby="cx-sht" tabindex="-1"' + (openId ? '' : ' inert') + '>' + (openId ? sheetBody() : '') + '</aside></div>'; }
  function skel(n) { var s = ''; for (var i = 0; i < (n || 3); i++) s += '<div class="ds-skel ds-skel-card" style="height:84px"></div>'; return '<div class="cx-skel">' + s + '</div>'; }
  function sumBody(c, ev, st) {
    var kp = [[ev.length, T.sumKh, '#078248'], [c.ads || 0, T.sumAds, '#078248']]; if (c.services.length) kp.push([c.services.length, T.sumSvc, '#078248']); if (c.offers.length) kp.push([c.offers.length, T.sumOff, '#078248']);
    if (c.rate) kp.push(['★ ' + c.rate.avg, T.sumRate, '#ca8a04']);
    if (c.soc && c.soc.followers) kp.push([kfmt(c.soc.followers), T.sumFol, '#078248']);
    var tiles = '<div class="cx-sumk">' + kp.map(function (x) { return '<div style="--c:' + x[2] + '"><b>' + (typeof x[0] === 'number' ? num(x[0]) : esc(x[0])) + '</b><small>' + esc(x[1]) + '</small></div>'; }).join('') + '</div>';
    var stand2 = (st.ch || st.ex) ? '<div class="cx-mini mb-3">' + (st.ch ? '<span class="cheap">' + esc(f(T.cheaperIn, st.ch)) + '</span>' : '') + (st.ex ? '<span class="exp">' + esc(f(T.pricierIn, st.ex)) + '</span>' : '') + '</div>' : '';
    var recent = '<h4 class="cx-sumh">' + esc(T.sumRecent) + '</h4>' + (ev.length ? ev.slice(0, 6).map(function (e) { return evRow(e); }).join('') : '<p class="text-sm text-ink-400">' + esc(T.sumNoData) + '</p>');
    var jumps = [['ads', T.tAds, 'megaphone'], ['soc', T.tSoc, 'users'], ['rev', T.tRev, 'star'], ['site', T.tSite, 'globe']];
    var explore = '<h4 class="cx-sumh mt-4">' + esc(T.sumExplore) + '</h4><div class="cx-sumj">' + jumps.map(function (x) { return '<button type="button" data-st="' + x[0] + '" class="cx-jbtn">' + ic(x[2], 'w-4 h-4') + '<span>' + esc(x[1]) + '</span>' + ic('chevron-left', 'w-4 h-4 ms-auto opacity-50') + '</button>'; }).join('') + '</div>';
    return tiles + stand2 + recent;
  }
  function sheetBody() { var c = D.comps.filter(function (x) { return x.id === openId; })[0]; if (!c) return ''; var ev = D.events.filter(function (e) { return e.cid === c.id; }), st = stand(c.id);
    var multi = navList().length > 1;
    var nav = multi ? '<div class="cx-nav"><button type="button" class="cx-navb" data-shnav="-1" title="' + esc(T.navPrev) + '" aria-label="' + esc(T.navPrev) + '">' + ic('chevron-right', 'w-4 h-4') + '</button><button type="button" class="cx-navb" data-shnav="1" title="' + esc(T.navNext) + '" aria-label="' + esc(T.navNext) + '">' + ic('chevron-left', 'w-4 h-4') + '</button></div>' : '';
    var head = '<header><span class="cx-av" style="background:' + grad(c.name) + '">' + esc(c.name.charAt(0)) + lgo(c) + '</span><div class="min-w-0 flex-1"><b id="cx-sht" class="block text-lg text-ink-900 truncate">' + esc(c.name) + '</b>' + (c.host && hu(c.url) !== '#' ? '<a class="text-xs link" dir="ltr" href="' + hu(c.url) + '" target="_blank" rel="noopener">' + esc(c.host) + ' ↗</a>' : '') + (c.note ? '<p class="text-xs text-ink-500 mt-1">' + esc(c.note) + '</p>' : '') + '</div>' + nav + '<button type="button" class="cx-x" data-shx title="' + esc(T.close) + '" aria-label="' + esc(T.close) + '">' + ic('x', 'w-5 h-5') + '</button></header>' +
      '<nav class="cx-tabs" aria-label="' + esc(T.actT) + '">' + [['sum', T.tSum, ''], ['ch', T.tCh, ev.length], ['ads', T.tAds, c.ads || 0], ['soc', T.tSoc, c.soc ? c.soc.n : 0], ['off', T.tOff, c.offers.length], ['svc', T.tSvc, c.services.length], ['rev', T.tRev, c.rate ? '★' + c.rate.avg : ''], ['site', T.tSite, '']].filter(function (x) { return !((x[0] === 'off' || x[0] === 'svc') && !x[2] && sTab !== x[0]); }).map(function (x) { return '<button type="button" data-st="' + x[0] + '"' + (sTab === x[0] ? ' class="on" aria-current="true"' : '') + '>' + esc(x[1]) + (x[2] !== '' ? ' <i>' + x[2] + '</i>' : '') + '</button>'; }).join('') + '</nav>';
    var body = '';
    if (sTab === 'sum') body = sumBody(c, ev, st);
    if (sTab === 'ch') body = ev.length ? ev.map(function (e) { return evRow(e); }).join('') : '<p class="text-sm text-ink-400">' + esc(T.noCh) + '</p>';
    if (sTab === 'svc') { var mine = {}; D.prices.forEach(function (r) { var x = r.them[c.id]; if (x) mine[x.price + '|' + r.name] = r; });
      var list = c.services.filter(function (s) { return !sq || s.name.toLowerCase().indexOf(sq) >= 0; });
      body = '<label class="mk-search !w-full !h-9 mb-3"><input type="search" data-sq value="' + esc(sq) + '" placeholder="' + esc(T.find) + '"></label>' + (c.services.length ? '<div class="cx-svcs">' + list.map(function (s) { var r = D.prices.filter(function (p) { var x = p.them[c.id]; return x && x.price === s.price && p.name === s.name && x.n != null; })[0], x = r ? r.them[c.id] : null;
        return '<div class="cx-svc"><span dir="auto">' + esc(s.name) + '</span><b dir="auto">' + esc(s.price) + '</b>' + (x && x.d ? '<em class="' + (x.d < 0 ? 'ch' : 'ex') + '" title="' + esc(T.vs + ' ' + r.mine) + '">' + (x.d > 0 ? '+' : '') + x.d + '%</em>' : '<em></em>') + '</div>'; }).join('') + '</div>' : '<p class="text-sm text-ink-400">' + esc(T.noSvc) + '</p>'); }
    if (sTab === 'soc') body = '<div data-soc>' + (SOC[c.id] ? socBody(c, SOC[c.id]) : skel()) + '</div>';
    if (sTab === 'ads') body = '<div data-ads>' + (ADS[c.id] ? adsBody(c, ADS[c.id]) : skel()) + '</div>';
    if (sTab === 'rev') body = '<div data-rev>' + (REV[c.id] ? revBody(c, REV[c.id]) : skel()) + '</div>';
    if (sTab === 'site') body = '<div data-site>' + (SITE[c.id] ? siteBody(c, SITE[c.id]) : skel()) + '</div>';
    if (sTab === 'off') body = c.offers.length ? c.offers.map(function (o) { return '<div class="cx-off">' + ic('star') + '<span dir="auto">' + esc(o) + '</span></div>'; }).join('') : '<p class="text-sm text-ink-400">' + esc(T.noOff) + '</p>';
    return head + '<div class="cx-shc">' + body + '</div>'; }

  /* ---------- السوشيال ---------- */
  var SOC = {}, socF = { pl: '', sort: 'new', q: '', more: 30 }, pollT = null;
  var PL = { instagram: ['#e1306c', 'IG'], tiktok: ['#081510', 'TT'], facebook: ['#1877f2', 'FB'], youtube: ['#ff0000', 'YT'] };
  var TY = { reel: 'Reels', image: 'tImage', carousel: 'tCarousel', video: 'tVideo', short: 'Shorts', text: 'tText' };
  function tyName(t) { var k = TY[t] || t; return T[k] || k; }
  function plBadge(pl) { var x = PL[pl] || ['#5C6862', pl.slice(0, 2).toUpperCase()]; return '<i class="cs-pl" style="--c:' + x[0] + '">' + x[1] + '</i>'; }
  function spark(sr) { if (!sr || sr.length < 2) return '<div class="cs-spk none">' + esc(T.sSoon) + '</div>'; var v = sr.map(function (r) { return r[1]; }), lo = Math.min.apply(null, v), hi = Math.max.apply(null, v), w = 160, h = 36;
    var pts = v.map(function (y, i) { return (i / (v.length - 1) * w).toFixed(1) + ',' + (hi === lo ? h / 2 : h - 3 - (y - lo) / (hi - lo) * (h - 6)).toFixed(1); }).join(' ');
    return '<svg class="cs-spk" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none"><polyline points="' + pts + '" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/></svg>'; }
  function delta(g) { if (!g) return '<span class="cs-d">-</span>'; return '<span class="cs-d ' + (g.abs > 0 ? 'up' : g.abs < 0 ? 'dn' : '') + '">' + (g.abs > 0 ? '+' : '') + kfmt(g.abs) + (g.pct != null ? ' (' + (g.pct > 0 ? '+' : '') + g.pct + '%)' : '') + '</span>'; }
  function postRow(x, rank) { var m = [x.views != null ? ic('eye', 'w-3 h-3') + kfmt(x.views) : '', ic('heart', 'w-3 h-3') + kfmt(x.likes), ic('chat', 'w-3 h-3') + kfmt(x.comments), x.shares != null ? ic('share', 'w-3 h-3') + kfmt(x.shares) : ''].filter(Boolean).map(function (z) { return '<span>' + z + '</span>'; }).join('');
    return '<a class="cs-post" href="' + hu(x.url || '#') + '" target="_blank" rel="noopener">' + starBtn('post', x.id) + (rank ? '<b class="cs-rk">' + rank + '</b>' : '') + (x.thumb ? '<img src="' + esc(x.thumb) + '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">' : '') +
      '<div class="min-w-0 flex-1"><div class="cs-pm">' + plBadge(x.platform) + '<span>' + esc(tyName(x.type)) + '</span>' + (x.paid ? '<span class="cs-paid">' + esc(T.sPaid) + '</span>' : '') + '<span class="ms-auto">' + esc(x.at) + '</span></div>' +
      '<p dir="auto">' + esc(x.caption || '-') + '</p><div class="cs-pn">' + m + (x.er != null ? '<span class="cs-er">' + esc(T.sEr) + ' <bdi dir="ltr">' + x.er + '%</bdi></span>' : '') + '</div></div></a>'; }
  function socBody(c, r) {
    var h = '<div class="cs-head"><div>' + (r.accounts.length ? '<b>' + kfmt(r.total) + '</b> ' + esc(T.sFolAll) : esc(T.sNoAcc)) + '</div>' +
      (r.on ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-srefresh' + (r.accounts.some(function (a) { return a.pending; }) ? ' disabled' : '') + '>' + ic('refresh') + '<span>' + esc(r.accounts.some(function (a) { return a.pending; }) ? T.sReading : T.sRefresh) + '</span></button>' : '') + '</div>';
    if (!r.on && r.accounts.length) h += '<div class="cs-note">' + esc(T.sOff) + '</div>';
    if (r.fast) h += '<div class="cs-fast">' + ic('trend_up', 'w-4 h-4') + esc(f(T.sFast, r.fast.platform, (r.fast.pct > 0 ? '+' : '') + r.fast.pct + '%')) + '</div>';
    h += r.accounts.map(function (a) {
      return '<div class="cs-acc' + (a.ok || a.pending ? '' : ' bad') + '"><div class="cs-ah">' + plBadge(a.platform) + '<div class="min-w-0 flex-1"><a class="font-semibold text-ink-900 truncate block" href="' + hu(a.url) + '" target="_blank" rel="noopener" dir="ltr">' + esc(a.name || a.handle) + '</a><small dir="ltr">@' + esc(a.handle.replace(/^@/, '')) + '</small></div>' +
        (a.pending ? '<span class="cs-pend"><span class="ai-spin"></span>' + esc(T.sReading) + '</span>' : a.checked ? '<small class="text-ink-400">' + esc(a.checked) + '</small>' : '') + '</div>' +
        (!a.ok && !a.pending && a.err ? '<p class="cs-err">' + esc(a.err) + '</p>' : '') + (!a.checked && !a.pending ? '<p class="cs-err">' + esc(r.on ? T.sNever : T.sNoRead) + '</p>' : '') +
        (a.followers != null ? '<div class="cs-am"><div><small>' + esc(T.sFol) + '</small><b>' + kfmt(a.followers) + '</b></div><div><small>' + esc(T.s7) + '</small>' + delta(a.g7) + '</div><div><small>' + esc(T.s30) + '</small>' + delta(a.g30) + '</div>' +
          '<div><small>' + esc(T.sPw) + '</small><b>' + a.perWeek + '</b></div><div><small>' + esc(T.sErAvg) + '</small><b><bdi dir="ltr">' + (a.er != null ? a.er + '%' : '-') + '</bdi></b></div></div>' + ((a.reach != null || a.v7) ? '<div class="cs-ax">' + (a.reach != null ? '<span>' + esc(T.sReach) + ': <b><bdi dir="ltr">' + a.reach + '%</bdi></b></span>' : '') + (a.v7 ? '<span>' + esc(T.sV7) + ': <b>' + kfmt(a.v7.avg) + '</b> <small>(' + esc(f(T.sV7n, a.v7.n)) + ')</small></span>' : '') + '</div>' : '') + spark(a.series) + (a.tracked ? '<small class="cs-since">' + esc(f(T.sSince, a.tracked)) + '</small>' : '') : '') + '</div>'; }).join('');
    // روابط
    h += '<details class="cs-links"' + (r.accounts.length ? '' : ' open') + '><summary>' + ic('link', 'w-3.5 h-3.5') + esc(T.sLinks) + '</summary><p>' + esc(T.sLinksH) + '</p><textarea data-slinks rows="3" class="input" dir="ltr" placeholder="https://instagram.com/…">' + esc(c.links.join('\n')) + '</textarea><button type="button" class="btn-primary !py-1.5 !text-xs" data-slsave>' + esc(T.sSave) + '</button></details>';
    if (!r.posts.length) return h + (r.accounts.length ? '<p class="text-sm text-ink-400 mt-3">' + esc(T.sNoPosts) + '</p>' : '');
    // أفضل 10
    if (r.top.length) h += '<section class="cs-sec"><h4>' + esc(T.sTop) + '</h4>' + r.top.map(function (x, i) { return postRow(x, i + 1); }).join('') + '</section>';
    // أحسن كونتنت: نمط أعلى ثلث تفاعلًا مقابل أدنى ثلث
    if (r.contentWin) { var cwT = r.contentWin.top, cwL = r.contentWin.low;
      var cwCol = function (lbl, cls, p) { return '<div class="' + cls + '"><b>' + esc(lbl) + ' <i dir="ltr">' + (p.er) + '%</i></b><span>' + esc(T.sCwType) + ': ' + esc(p.type ? tyName(p.type) : '-') + ' <em>' + p.typePct + '%</em></span><span>' + esc(T.sCwTags) + ': <em dir="ltr">' + p.tags + '</em></span><span>' + esc(T.sCwCap) + ': <em dir="ltr">' + p.cap + '</em></span></div>'; };
      h += '<section class="cs-sec cmp-ins"><h4>' + esc(T.sCwT) + '</h4><p class="cs-sub">' + esc(T.sCwH) + '</p><div class="cmp-ins-g">' + cwCol(T.sCwTop, 'win', cwT) + cwCol(T.sCwLow, 'weak', cwL) + '</div></section>'; }
    // 13-15: التعامل مع العملاء من التعليقات
    var cm = r.cmt || {}, dur = function (m) { return m == null ? '-' : m < 60 ? (window.en1 || String)(f(T.sMin, m)) : m < 1440 ? (window.en1 || String)(f(Math.round(m / 60) >= 3 && Math.round(m / 60) <= 10 ? T.sHrs : T.sHr, Math.round(m / 60))) : (window.en1 || String)(f(T.sDay, Math.round(m / 1440))); };
    var cItem = function (x, extra) { return '<div class="cs-cm">' + plBadge(x.pl) + '<div class="min-w-0 flex-1"><div class="cs-pm"><b dir="auto">' + esc(x.who || '-') + '</b>' + (extra || '') + '<span class="ms-auto">' + esc(x.at) + '</span></div><p dir="auto">' + esc(x.text) + '</p>' + (x.replied ? '<small class="cs-rep">' + esc(T.sReplied) + '</small>' : '<small class="cs-norep">' + esc(T.sNoRep) + '</small>') + '</div></div>'; };
    if (cm.n) {
      h += '<section class="cs-sec"><h4>' + esc(T.sCust) + ' <small>' + esc(f(T.sCustN, cm.n)) + '</small></h4><div class="cs-kp"><div><small>' + esc(T.sRate) + '</small><b><bdi dir="ltr">' + (cm.rate != null ? cm.rate + '%' : '-') + '</bdi></b><i>' + esc(f(T.sRepOf, cm.replied, cm.n)) + '</i></div><div><small>' + esc(T.sSpeed) + '</small><b>' + esc(dur(cm.median)) + '</b><i>' + esc(T.sMedian) + '</i></div>' +
        Object.keys(cm.byPl).map(function (k) { var x = cm.byPl[k]; return '<div><small>' + esc({ instagram: 'Instagram', tiktok: 'TikTok', facebook: 'Facebook', youtube: 'YouTube' }[k] || k) + '</small><b><bdi dir="ltr">' + Math.round(x.r / x.n * 100) + '%</bdi></b><i>' + esc(f(T.sRepOf, x.r, x.n)) + '</i></div>'; }).join('') + '</div></section>';
      h += '<section class="cs-sec"><h4>' + esc(T.sNeg) + ' <small>' + cm.neg.length + '</small></h4>' + (cm.neg.length ? '<div class="cs-chips mb-2">' + Object.keys(cm.negWords).map(function (k) { return '<span class="cs-chip neg">' + esc(k) + ' <i>' + cm.negWords[k] + '</i></span>'; }).join('') + '</div>' + cm.neg.map(function (x) { return cItem(x, '<span class="cs-w">' + esc(x.w) + '</span>'); }).join('') : '<p class="text-xs text-ink-400">' + esc(T.sNegNone) + '</p>') + '</section>';
      var TP = { price: T.qPrice, place: T.qPlace, time: T.qTime, delivery: T.qDel, stock: T.qStock, other: T.qOther };
      if (cm.qs.length) h += '<section class="cs-sec"><h4>' + esc(T.sQs) + '</h4><p class="cs-sub">' + esc(T.sQsH) + '</p><div class="cs-chips mb-2">' + Object.keys(cm.qTopics).map(function (k) { return '<span class="cs-chip">' + esc(TP[k] || k) + ' <i>' + cm.qTopics[k] + '</i></span>'; }).join('') + '</div>' + cm.qs.map(function (x) { return cItem(x, (x.topics || []).map(function (t2) { return '<span class="cs-w q">' + esc(TP[t2] || t2) + '</span>'; }).join('')); }).join('') + '</section>';
    } else if (r.accounts.length && r.posts.length) h += '<section class="cs-sec"><h4>' + esc(T.sCust) + '</h4><p class="text-xs text-ink-400">' + esc(T.sCmtSoon) + '</p></section>';
    // نوع المحتوى
    var mt = 0; Object.keys(r.mix).forEach(function (k) { mt += r.mix[k]; });
    if (mt) h += '<section class="cs-sec"><h4>' + esc(T.sMix) + ' <small>' + esc(f(T.s90, mt)) + '</small></h4><div class="cs-mix">' + Object.keys(r.mix).map(function (k) { var pc = Math.round(r.mix[k] / mt * 100); return '<div><span>' + esc(tyName(k)) + '</span><i><b style="width:' + pc + '%"></b></i><em><bdi dir="ltr">' + pc + '%</bdi></em></div>'; }).join('') + '</div></section>';
    // أوقات النشر
    var mx = 0; r.heat.forEach(function (d) { d.forEach(function (v) { if (v > mx) mx = v; }); });
    if (mx) { var best = [], days = T.sDays.split(','); r.heat.forEach(function (d, di) { d.forEach(function (v, hh) { if (v) best.push([v, di, hh]); }); }); best.sort(function (a, b) { return b[0] - a[0]; });
      h += '<section class="cs-sec"><h4>' + esc(T.sHeat) + '</h4><p class="cs-sub">' + esc(T.sBest) + ': ' + best.slice(0, 3).map(function (b) { return days[b[1]] + ' ' + (b[2] % 12 || 12) + (b[2] < 12 ? T.am : T.pm); }).join(T.sep) + '</p>';
      // الذهب: أفضل وقت تفاعلًا (مش أكتر نشر) + الفجوة بينهم
      var bt = r.bestTimes, bands = T.sBands.split(',');
      if (bt && bt.n >= 4 && (bt.bestDow != null || bt.bestBand != null)) {
        var parts = [];
        if (bt.bestDow != null) parts.push(days[bt.bestDow] + ' <em dir="ltr">' + bt.dow[bt.bestDow].er + '%</em>');
        if (bt.bestBand != null) parts.push(bands[bt.bestBand] + ' <em dir="ltr">' + bt.band[bt.bestBand].er + '%</em>');
        h += '<div class="cs-bt">' + ic('trend_up', 'w-4 h-4') + '<span><b>' + esc(T.sBestEng) + ':</b> ' + parts.join(' · ') + (bt.postDow != null && bt.bestDow != null && bt.postDow !== bt.bestDow ? ' <small class="cs-btgap">' + esc(f(T.sBtGap, days[bt.postDow], days[bt.bestDow])) + '</small>' : '') + '</span></div>';
      }
      h += '<div class="cs-heat"><span></span>' + [0, 3, 6, 9, 12, 15, 18, 21].map(function (x) { return '<em style="grid-column:span 3">' + (x % 12 || 12) + (x < 12 ? T.am : T.pm) + '</em>'; }).join('') +
        r.heat.map(function (d, di) { return '<span>' + esc(days[di]) + '</span>' + d.map(function (v, hh) { return '<i style="--o:' + (v ? (0.18 + v / mx * 0.82).toFixed(2) : 0) + '" title="' + esc(days[di] + ' ' + hh + ':00 - ' + v) + '"></i>'; }).join(''); }).join('') + '</div></section>'; }
    // هاشتاجات ومنشن
    var chips = function (o, pre) { return Object.keys(o).map(function (k) { return '<span class="cs-chip" dir="auto">' + pre + esc(k) + ' <i>' + o[k] + '</i></span>'; }).join(''); };
    if (Object.keys(r.tags).length) h += '<section class="cs-sec"><h4>' + esc(T.sTags) + '</h4><div class="cs-chips">' + chips(r.tags, '#') + '</div></section>';
    if (Object.keys(r.ments).length) h += '<section class="cs-sec"><h4>' + esc(T.sMents) + '</h4><div class="cs-chips">' + chips(r.ments, '@') + '</div></section>';
    if (r.paid && r.paid.n) h += '<section class="cs-sec"><h4>' + esc(T.sPaidT) + ' <small>' + esc(f(T.s90n, r.paid.n)) + '</small></h4>' + (Object.keys(r.paid.partners).length ? '<p class="cs-sub">' + esc(T.sPartners) + '</p><div class="cs-chips mb-2">' + chips(r.paid.partners, '@') + '</div>' : '') + r.paid.list.map(function (x) { return postRow(x); }).join('') + '</section>';
    if (r.music && Object.keys(r.music).length) h += '<section class="cs-sec"><h4>' + esc(T.sMusic) + '</h4><div class="cs-chips">' + Object.keys(r.music).map(function (k) { return '<span class="cs-chip" dir="auto">♪ ' + esc(k) + ' <i>' + r.music[k] + '</i></span>'; }).join('') + '</div></section>';
    // كل المنشورات
    var pls = {}; r.posts.forEach(function (x) { pls[x.platform] = 1; });
    var list = r.posts.filter(function (x) { return (!socF.pl || x.platform === socF.pl) && (!socF.q || (x.caption || '').toLowerCase().indexOf(socF.q) >= 0); });
    if (socF.sort === 'eng') list = list.slice().sort(function (a, b) { return b.eng - a.eng; });
    h += '<section class="cs-sec"><h4>' + esc(T.sAll) + ' <small>' + list.length + '</small></h4><div class="cs-ftr"><select data-sfp class="cx-sel"><option value="">' + esc(T.sAllPl) + '</option>' + Object.keys(pls).map(function (k) { return '<option value="' + k + '"' + (socF.pl === k ? ' selected' : '') + '>' + esc((PL[k] ? { instagram: 'Instagram', tiktok: 'TikTok', facebook: 'Facebook', youtube: 'YouTube' }[k] : k)) + '</option>'; }).join('') + '</select>' +
      '<select data-ssort class="cx-sel"><option value="new">' + esc(T.sNew) + '</option><option value="eng"' + (socF.sort === 'eng' ? ' selected' : '') + '>' + esc(T.sMost) + '</option></select><input type="search" data-sq2 class="input !h-8 !text-xs flex-1" placeholder="' + esc(T.sFind) + '" value="' + esc(socF.q) + '"></div>' +
      list.slice(0, socF.more).map(function (x) { return postRow(x); }).join('') + (list.length > socF.more ? '<button type="button" class="btn-ghost w-full !text-xs" data-smore>' + esc(T.sMore) + '</button>' : '') + '</section>';
    return h; }
  /* فشل التحميل الأول: رسالة وزر إعادة بدل هيكل انتظار لا ينتهي */
  function loadBad(sel, tab, j) { var a = root.querySelector(sel); if (a && a.querySelector('.cx-skel')) a.innerHTML = '<div class="cs-note" role="alert">' + esc((j && j.error) || T.err) + ' <button type="button" class="link font-semibold" data-st="' + tab + '">' + esc(T.retry) + '</button></div>'; }
  function socPaint() { var a = root.querySelector('[data-soc]'); var c = D.comps.filter(function (x) { return x.id === openId; })[0]; if (a && c && SOC[c.id]) a.innerHTML = socBody(c, SOC[c.id]); }
  function socLoad(id, action, extra) { return post(Object.assign({ action: action || 'social', id: id }, extra || {})).then(function (j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); if (openId === id) { if (SOC[id]) { if (action !== 'links') socPaint(); } else loadBad('[data-soc]', 'soc', j); } return j; } SOC[id] = j.r; if (j.links) D.comps.forEach(function (c) { if (c.id === id) c.links = j.links; }); if (openId === id && sTab === 'soc') socPaint(); socWatch(id); return j; }); }
  function socWatch(id) { clearTimeout(pollT); var r = SOC[id]; if (!r || !r.accounts.some(function (a) { return a.pending; }) || openId !== id) return; pollT = setTimeout(function () { socLoad(id, 'social_poll'); }, 8000); }

  /* ---------- الإعلانات ---------- */
  var ADS = {}, adF = { pl: '', q: '', more: 20 }, adT = null;
  var APL = { facebook: ['#1877f2', 'FB'], instagram: ['#e1306c', 'IG'], messenger: ['#13EC80', 'MS'], audience_network: ['#5C6862', 'AN'], threads: ['#081510', 'TH'], whatsapp: ['#147A4D', 'WA'] };
  var APN = { facebook: 'Facebook', instagram: 'Instagram', messenger: 'Messenger', audience_network: 'Audience Network', threads: 'Threads', whatsapp: 'WhatsApp' };
  function apl(p) { var x = APL[p] || ['#5C6862', p.slice(0, 2).toUpperCase()]; return '<i class="cs-pl" style="--c:' + x[0] + '" title="' + esc(APN[p] || p) + '">' + x[1] + '</i>'; }
  function adCard(a) {
    return '<div class="ca-ad' + (a.active ? '' : ' off') + '">' + starBtn('ad', a.id) + (a.thumb ? '<img src="' + esc(a.thumb) + '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="caNoImg(this)">' : '<span class="ca-noimg">' + ic('megaphone', 'w-5 h-5') + '</span>') +
      '<div class="min-w-0 flex-1"><div class="cs-pm"><span class="ca-days' + (a.days >= 30 ? ' win' : '') + '">' + (a.days >= 30 ? '🏆 ' : '') + esc(f(a.active ? T.aDays : T.aRan, a.days)) + '</span>' + (a.isNew && a.active ? '<span class="ca-new">' + esc(T.aNewB) + '</span>' : '') + '<span class="ca-pls">' + a.platforms.map(apl).join('') + '</span></div>' +
      (a.title ? '<b class="ca-t" dir="auto">' + esc(a.title) + '</b>' : '') + '<p dir="auto">' + esc(a.body || '-') + '</p>' +
      '<div class="ca-meta">' + (a.cta ? '<span class="ca-cta">' + esc(a.cta) + '</span>' : '') + '<span>' + esc(T['f_' + a.format] || a.format) + '</span>' + (a.variants > 1 ? '<span>' + esc(f(T.aVar, a.variants)) + '</span>' : '') + '<span>' + esc(a.start) + (a.end ? ' ← ' + esc(a.end) : '') + '</span>' +
      (a.host ? '<a class="link" href="' + hu(a.link) + '" target="_blank" rel="noopener" dir="ltr">' + esc(a.host) + '</a>' : '') + '<a class="link ms-auto" href="' + hu(a.lib) + '" target="_blank" rel="noopener">' + esc(T.aLib) + ' ↗</a></div></div></div>'; }
  function bars(o, nameF, den) { var t = den || 0; if (!t) Object.keys(o).forEach(function (k) { t += o[k]; }); return '<div class="cs-mix">' + Object.keys(o).map(function (k) { var pc = Math.round(o[k] / t * 100); return '<div><span>' + esc(nameF(k)) + '</span><i><b style="width:' + pc + '%"></b></i><em><bdi dir="ltr">' + o[k] + '</bdi></em></div>'; }).join('') + '</div>'; }
  function adsBody(c, r) {
    var busy = r.pending, h = '<div class="cs-head"><div>' + (r.checked ? '<small class="text-ink-400">' + esc(T.aChecked) + ' ' + esc(r.checked) + '</small>' : '') + '</div>' + (r.on && r.page ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-arefresh' + (busy ? ' disabled' : '') + '>' + ic('refresh') + '<span>' + esc(busy ? T.sReading : T.aRefresh) + '</span></button>' : '') + '</div>';
    var lib = '<div data-adlib>' + libBody(c.id) + '</div>', has = r.active.length || r.stopped.length;
    if (!r.on && has) h += '<p class="cs-note">' + esc(T.lOff) + ' <a class="link" href="' + hu(r.lib) + '" target="_blank" rel="noopener">' + esc(T.aLibB) + '</a></p>';
    else h += lib;
    if (!r.on && !has) { return h + '<div class="cs-sec" style="text-align:center;padding:1.6rem 1rem"><b class="block text-ink-900">' + esc(T.aLibT) + '</b><p class="cs-sub" style="margin:.4rem auto 1rem;max-width:520px">' + esc(T.aLibH) + '</p><a class="btn-primary inline-flex" href="' + hu(r.lib) + '" target="_blank" rel="noopener">' + esc(T.aLibB) + ' ↗</a>' +
      '<details class="cs-links" style="text-align:start;margin-top:1rem"' + (r.pid ? '' : ' open') + '><summary>' + esc(T.aPidT) + (r.pid ? ' ✓' : '') + '</summary><p>' + esc(T.aPidH) + '</p><input class="input" data-apid dir="ltr" placeholder="https://www.facebook.com/ads/library/?...view_all_page_id=..." value="' + esc(r.pid) + '"><button type="button" class="btn-primary !py-1.5 !text-xs mt-2" data-apidsave>' + esc(T.aPidS) + '</button></details></div>'; }
    if (!r.page && !has) return h + '<div class="cs-note">' + esc(T.aNoPage) + '</div>';
    if (r.err) h += '<p class="cs-err">' + esc(r.err) + '</p>';
    if (busy) h += '<p class="cs-pend mb-2"><span class="ai-spin"></span>' + esc(T.aBusy) + '</p>';
    var k = r.k;
    h += '<div class="cs-kp">' + [[k.active, T.aActive, ''], [k.win, T.aWin, T.aWinH], [k.weak, T.aWeak, T.aWeakH], [k.new, T.aNew, T.aNewH], [k.avgDays, T.aAvg, T.aAvgH]].map(function (x) { return '<div><small>' + esc(x[1]) + '</small><b>' + x[0] + '</b>' + (x[2] ? '<i>' + esc(x[2]) + '</i>' : '') + '</div>'; }).join('') + '</div>';
    if (!r.checked && !busy) return h + '<p class="text-sm text-ink-400 mt-3">' + esc(T.aNever) + '</p>';
    if (!k.active) return h + '<p class="text-sm text-ink-400 mt-3">' + esc(T.aNone) + '</p>' + stoppedHtml(r) + (!r.on && has ? lib : '');
    if (Object.keys(r.platforms).length) h += '<section class="cs-sec"><h4>' + esc(T.aPl) + '</h4>' + bars(r.platforms, function (p) { return APN[p] || p; }, r.k.active) + '</section>';
    if (Object.keys(r.formats).length > 1 || Object.keys(r.ctas).length) h += '<section class="cs-sec"><h4>' + esc(T.aFmt) + '</h4>' + bars(r.formats, function (x) { return T['f_' + x] || x; }) + (Object.keys(r.ctas).length ? '<p class="cs-sub" style="margin-top:.8rem">' + esc(T.aCtas) + '</p><div class="cs-chips">' + Object.keys(r.ctas).map(function (x) { return '<span class="cs-chip">' + esc(x) + ' <i>' + r.ctas[x] + '</i></span>'; }).join('') + '</div>' : '') + '</section>';
    // خلاصة: إيه اللي بيميّز الرابح عن الخاسر عنده (شكل + زر إجراء + متوسط العمر)
    if (r.insight && (r.insight.win.n >= 2 || r.insight.weak.n >= 2)) {
      var inW = r.insight.win, inK = r.insight.weak, vv = function (x) { return x ? esc((T['f_' + x.v] || x.v)) + ' <em>' + x.pct + '%</em>' : '<span class="text-ink-400">-</span>'; };
      h += '<section class="cs-sec cmp-ins"><h4>' + esc(T.aInsT) + '</h4><p class="cs-sub">' + esc(T.aInsH) + '</p><div class="cmp-ins-g">' +
        '<div class="win"><b>🏆 ' + esc(T.aInsWin) + ' <i>' + inW.n + '</i></b><span>' + esc(T.aFmt2) + ': ' + vv(inW.fmt) + '</span><span>' + esc(T.aCta2) + ': ' + vv(inW.cta) + '</span><span>' + esc(T.aAvgD2) + ': <em dir="ltr">' + inW.avgDays + '</em></span></div>' +
        '<div class="weak"><b>📉 ' + esc(T.aInsWeak) + ' <i>' + inK.n + '</i></b><span>' + esc(T.aFmt2) + ': ' + vv(inK.fmt) + '</span><span>' + esc(T.aCta2) + ': ' + vv(inK.cta) + '</span><span>' + esc(T.aAvgD2) + ': <em dir="ltr">' + inK.avgDays + '</em></span></div>' +
        '</div></section>';
    }
    if (r.win.length) h += '<section class="cs-sec"><h4>' + esc(T.aWinT) + ' <small>' + r.win.length + '</small></h4><p class="cs-sub">' + esc(T.aWinD) + '</p>' + '<div class="ca-grid">' + r.win.map(adCard).join('') + '</div></section>';
    if (r.weak.length) h += '<section class="cs-sec"><h4>' + esc(T.aWeakT) + ' <small>' + r.weak.length + '</small></h4><p class="cs-sub">' + esc(T.aWeakD) + '</p>' + '<div class="ca-grid">' + r.weak.map(adCard).join('') + '</div></section>';
    if (r.new.length) h += '<section class="cs-sec"><h4>' + esc(T.aNewT) + ' <small>' + r.new.length + '</small></h4>' + '<div class="ca-grid">' + r.new.map(adCard).join('') + '</div></section>';
    if (r.landing.length) h += '<section class="cs-sec"><h4>' + esc(T.aLand) + ' <small>' + r.landing.length + '</small></h4>' + r.landing.map(function (l) { return '<div class="ca-lp"><div class="flex items-center gap-2"><a class="link truncate flex-1" dir="ltr" href="' + hu(l.url) + '" target="_blank" rel="noopener">' + esc(l.url.replace(/^https?:\/\/(www\.)?/, '')) + '</a><span class="ca-n">' + esc(f(T.aLpN, l.n)) + '</span></div>' +
      (l.ok === null ? '<small class="text-ink-400">' + esc(T.aLpWait) + '</small>' : l.ok ? ((l.title || l.h1) ? '<b dir="auto">' + esc(l.h1 || l.title) + '</b>' : '') + (l.descr ? '<p dir="auto">' + esc(l.descr) + '</p>' : '') + (l.prices.length ? '<div class="cs-chips">' + l.prices.map(function (x) { return '<span class="cs-chip" dir="auto">' + esc(x) + '</span>'; }).join('') + '</div>' : '') : '<small class="cs-err">' + esc(T.aLpBad) + '</small>') + '</div>'; }).join('') + '</section>';
    var pls = {}; r.active.forEach(function (a) { a.platforms.forEach(function (p) { pls[p] = 1; }); });
    var list = r.active.filter(function (a) { return (!adF.pl || a.platforms.indexOf(adF.pl) >= 0) && (!adF.q || ((a.body || '') + ' ' + (a.title || '')).toLowerCase().indexOf(adF.q) >= 0); });
    h += '<section class="cs-sec"><h4>' + esc(T.aAll) + ' <small>' + list.length + '</small></h4><div class="cs-ftr"><select data-afp class="cx-sel"><option value="">' + esc(T.sAllPl) + '</option>' + Object.keys(pls).map(function (p) { return '<option value="' + p + '"' + (adF.pl === p ? ' selected' : '') + '>' + esc(APN[p] || p) + '</option>'; }).join('') + '</select><input type="search" data-aq class="input !h-8 !text-xs flex-1" placeholder="' + esc(T.aFind) + '" value="' + esc(adF.q) + '"></div>' +
      list.slice(0, adF.more).map(adCard).join('') + (list.length > adF.more ? '<button type="button" class="btn-ghost w-full !text-xs" data-amore>' + esc(T.sMore) + '</button>' : '') + '</section>';
    return h + stoppedHtml(r) + (!r.on && has ? lib : ''); }
  function stoppedHtml(r) { return r.stopped.length ? '<details class="cs-links mt-3"><summary>' + esc(f(T.aStopped, r.k.stopped)) + '</summary>' + r.stopped.map(adCard).join('') + '</details>' : ''; }
  // إعلانات المنافس من مكتبتي Meta وLinkedIn (المصدر نفسه في صفحات الحملات)
  var LIB = {}, libBusy = {};
  // روابط صور Meta تنتهي بعد مدة: نضع أيقونة مكان الصورة بدل فراغ
  window.caNoImg = function (i) { var x = document.createElement('span'); x.className = 'ca-noimg'; x.innerHTML = ic('megaphone', 'w-5 h-5'); i.replaceWith(x); };
  function libCard(a) { var ht = /^https:/.test(a.img || '');
    return '<div class="ca-ad">' + (ht ? '<img src="' + esc(a.img) + '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="caNoImg(this)">' : '<span class="ca-noimg">' + ic('megaphone', 'w-5 h-5') + '</span>') + '<div class="min-w-0 flex-1"><b class="ca-t" dir="auto">' + esc(a.head || a.who) + '</b>' + (a.body ? '<p dir="auto">' + esc(a.body) + '</p>' : '') +
      '<div class="ca-meta">' + (a.video ? '<span>' + esc(T.lVid) + '</span>' : a.kind ? '<span>' + esc(a.kind) + '</span>' : '') + (a.from ? '<span>' + esc(T.lFrom) + ' <bdi dir="ltr">' + esc(a.from) + '</bdi></span>' : '') + (a.to ? '<span>' + esc(T.lTo) + ' <bdi dir="ltr">' + esc(a.to) + '</bdi></span>' : '') + (a.imp ? '<span>' + esc(T.lImp) + ' <bdi dir="ltr">' + esc(a.imp) + '</bdi></span>' : '') + (a.host ? '<span dir="ltr">' + esc(a.host) + '</span>' : '') +
      (a.url ? '<a class="link ms-auto" href="' + hu(a.url) + '" target="_blank" rel="noopener noreferrer">' + esc(T.lOpen) + '</a>' : '') + '</div></div></div>'; }
  function libBody(id) { var L = LIB[id], h = '<section class="cs-sec"><div class="flex flex-wrap items-center gap-2"><h4 class="flex-1">' + esc(T.lT) + '</h4>' + (L ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-lre' + (libBusy[id] ? ' disabled' : '') + '>' + ic('refresh') + '<span>' + esc(T.lRe) + '</span></button>' : '') + '</div><p class="cs-sub">' + esc(T.lH) + '</p>';
    if (!L) return h + '<p class="cs-pend" role="status"><span class="ai-spin"></span>' + esc(T.lBusy) + '</p></section>';
    return h + [['meta', 'Meta'], ['linkedin', 'LinkedIn']].map(function (x) { var r = L[x[0]] || { rows: [] }; return '<h5 class="ca-libh">' + x[1] + ' <small>' + r.rows.length + '</small></h5>' + (r.err ? '<p class="cs-err">' + esc(r.err) + '</p>' : '') + (r.rows.length ? '<div class="ca-grid">' + r.rows.map(libCard).join('') + '</div>' : r.err ? '' : '<p class="cs-sub">' + esc(T.lNone) + '</p>'); }).join('') + '</section>'; }
  function libPaint(id) { var b = openId === id && root.querySelector('[data-adlib]'); if (b) b.innerHTML = libBody(id); }
  function libLoad(id, force) { if (libBusy[id] || (LIB[id] && !force)) return; libBusy[id] = 1; libPaint(id);
    var bad = { rows: [], err: T.err }; post(force ? { action: 'ads_lib', id: id, force: 1 } : { action: 'ads_lib', id: id }).then(function (j) { LIB[id] = j && j.ok ? j.r : { meta: bad, linkedin: bad }; }, function () { LIB[id] = { meta: bad, linkedin: bad }; }).then(function () { libBusy[id] = 0; libPaint(id); }); }
  function adsPaint() { var a = root.querySelector('[data-ads]'), c = D.comps.filter(function (x) { return x.id === openId; })[0]; if (a && c && ADS[c.id]) a.innerHTML = adsBody(c, ADS[c.id]); }
  function adsLoad(id, action) { return post({ action: action || 'ads', id: id }).then(function (j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); if (openId === id) { if (ADS[id]) adsPaint(); else loadBad('[data-ads]', 'ads', j); } return j; } ADS[id] = j.r; D.comps.forEach(function (c) { if (c.id === id) c.ads = j.r.k.active; }); if (openId === id && sTab === 'ads') { adsPaint(); libLoad(id); } clearTimeout(adT); if (j.r.pending && openId === id) adT = setTimeout(function () { adsLoad(id, 'ads_poll'); }, 8000); return j; }); }

  /* ---------- الموقع ---------- */
  var SITE = {}, rkT = null;
  var TG = { platform: T.wPlat, track: T.wTrack, chat: T.wChat };
  function grade(v, good, ok) { return v == null ? '' : v <= good ? 'g' : v <= ok ? 'o' : 'b'; }
  function siteBody(c, r) {
    var h = '<div class="cs-head"><div>' + (r.checked ? '<small class="text-ink-400">' + esc(T.aChecked) + ' ' + esc(r.checked) + '</small>' : '') + '</div><button type="button" class="btn-ghost !py-1 !text-xs" data-wcheck>' + ic('refresh') + '<span>' + esc(T.wCheck) + '</span></button></div>';
    // B2B: عملاؤه، مشاريعه، شهاداته، الوظائف المفتوحة
    var bb = r.b2b, chips = function (a, cls) { return '<div class="cb-chips">' + a.slice(0, 40).map(function (x) { return '<span class="' + (cls || '') + '">' + esc(x) + '</span>'; }).join('') + (a.length > 40 ? '<span>+' + (a.length - 40) + '</span>' : '') + '</div>'; };
    h += '<section class="cs-sec cb-box"><h4>' + esc(T.bTitle) + (bb && bb.at ? ' <small>' + esc(bb.at) + '</small>' : '') + '</h4>';
    if (!bb) h += '<p class="text-xs text-ink-400">' + esc(T.bWait) + '</p>';
    else {
      var certs = (bb.certs || []).concat(bb.vendors || []);
      h += '<div class="cs-kp">' + [[T.bClients, (bb.clients || []).length], [T.bProjects, (bb.projects || []).length], [T.bCerts, certs.length], [T.bJobs, bb.jobsN || 0]].map(function (k) { return '<div><small>' + esc(k[0]) + '</small><b>' + k[1] + '</b></div>'; }).join('') + '</div>';
      h += '<div class="cb-flags">' + [[bb.rfq, T.bRfq], [!!bb.profile, T.bProfile], [bb.cr, T.bCr]].map(function (x) { return '<span class="' + (x[0] ? 'on' : '') + '">' + (x[0] ? '✓ ' : '✕ ') + esc(x[1]) + '</span>'; }).join('') + (bb.profile ? ' <a class="link text-xs" href="' + hu(bb.profile) + '" target="_blank" rel="noopener">PDF ↗</a>' : '') + '</div>';
      if (certs.length) h += '<h5>' + esc(T.bCerts) + '</h5>' + chips(certs, 'cert');
      if ((bb.clients || []).length) h += '<h5>' + esc(T.bClients) + '</h5>' + chips(bb.clients);
      if ((bb.projects || []).length) h += '<h5>' + esc(T.bProjects) + '</h5><ul class="cb-list">' + bb.projects.slice(0, 15).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
      if ((bb.jobs || []).length) h += '<h5>' + esc(T.bJobs) + '</h5><ul class="cb-list">' + bb.jobs.slice(0, 12).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
      var pg = Object.keys(bb.pages || {}); if (!pg.length && !certs.length) h += '<p class="text-xs text-ink-400">' + esc(T.bNone) + '</p>';
      else if (pg.length) h += '<p class="text-[11px] text-ink-400 mt-2">' + esc(T.bPages) + ': ' + pg.map(function (k) { return '<a class="link" href="' + hu(bb.pages[k]) + '" target="_blank" rel="noopener">' + esc(T['bp_' + k] || k) + '</a>'; }).join(' · ') + '</p>';
    }
    h += '</section>';
    var up = r.up, psi = r.psi && r.psi.score != null ? r.psi : null, dm = r.domain && r.domain.created ? r.domain : null;
    var ring = function (v, lbl, sub) { var ok = v != null, n = ok ? Math.max(0, Math.min(100, Math.round(v))) : 0, cl = !ok ? 'na' : n >= 80 ? 'good' : n >= 55 ? 'mid' : 'bad', C = 2 * Math.PI * 34;
      return '<div class="wh-ring ' + cl + '"><svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="34" class="bg"/><circle cx="40" cy="40" r="34" class="fg" stroke-dasharray="' + (C * n / 100).toFixed(1) + ' ' + C.toFixed(1) + '"/></svg><b>' + (ok ? n : '–') + '</b><span>' + esc(lbl) + '</span>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'; };
    var seoV = r.seoCrawl && r.seoCrawl.agg && r.seoCrawl.agg.avg != null ? r.seoCrawl.agg.avg : (r.seo && r.seo.score != null ? r.seo.score : null), vals = [seoV, psi ? psi.score : null, up.pct].filter(function (x) { return x != null; }),
      hp = vals.length ? Math.round(vals.reduce(function (x, y) { return x + +y; }, 0) / vals.length) : null, hcl = hp == null ? 'na' : hp >= 80 ? 'good' : hp >= 55 ? 'mid' : 'bad';
    h += '<section class="wh-hero"><div class="wh-main ' + hcl + '"><small>' + esc(T.whHealth) + '</small><b>' + (hp == null ? '–' : hp) + '<i>/100</i></b><span>' + esc(hp == null ? T.whNone : hp >= 80 ? T.wScGood : hp >= 55 ? T.wScMid : T.wScBad) + '</span>' +
      '<div class="wh-mini">' + [[T.wAge, dm ? (dm.years ? f(T.wYears, dm.years) : f(T.wMonths, dm.months)) : '–'], [T.wPages, r.pagesN != null ? kfmt(r.pagesN) : '–'], [T.wMs, up.ms != null ? (up.ms / 1000).toFixed(1) + 's' : '–']].map(function (x) { return '<div><small>' + esc(x[0]) + '</small><b dir="ltr">' + esc(String(x[1])) + '</b></div>'; }).join('') + '</div></div>' +
      '<div class="wh-rings">' + ring(seoV, 'SEO', r.seoCrawl && r.seoCrawl.agg && r.seoCrawl.agg.pages ? f(T.wAdvPages, r.seoCrawl.agg.pages) : T.wScore) + ring(psi ? psi.score : null, T.wSpeed, psi ? T.wMobile : T.wWeekly) + ring(up.pct, T.wUp, up.days ? f(T.wUpH, up.ok, up.days) : '') + '</div></section>';
    // أهم المشاكل مرتّبة بالخطورة
    var top = []; (r.seo && r.seo.issues || []).forEach(function (x) { top.push({ s: x.s, m: x.m, n: 0 }); });
    var CC = (r.seoCrawl && r.seoCrawl.agg && r.seoCrawl.agg.cnt) || {}, LBL = { broken: T.wiBroken, noindex: T.wiNoindex, noTitle: T.wiNoTitle, noDesc: T.wiNoDesc, noH1: T.wiNoH1, multiH1: T.wiMultiH1, thin: T.wiThin, noCanon: T.wiNoCanon, noViewport: T.wiNoViewport, noHttps: T.wiNoHttps, mixed: T.wiMixed, lowAlt: T.wiLowAlt, noOg: T.wiNoOg, noSchema: T.wiNoSchema, big: T.wiBig }, BAD = { broken: 1, noindex: 1, noTitle: 1, noH1: 1, noViewport: 1, noHttps: 1 };
    Object.keys(LBL).forEach(function (k) { if (CC[k] > 0) top.push({ s: BAD[k] ? 'bad' : 'warn', m: LBL[k], n: CC[k] }); });
    top.sort(function (x, y) { return (x.s === 'bad' ? 0 : 1) - (y.s === 'bad' ? 0 : 1) || y.n - x.n; });
    if (top.length) { var nb = top.filter(function (x) { return x.s === 'bad'; }).length;
      h += '<section class="wh-iss"><div class="wh-iss-h"><b>' + esc(T.whTop) + '</b><span class="bad">' + nb + ' ' + esc(T.whCrit) + '</span><span class="warn">' + (top.length - nb) + ' ' + esc(T.whWarn) + '</span></div>' +
        top.slice(0, 6).map(function (x) { return '<div class="wh-i ' + x.s + '"><i>' + (x.s === 'bad' ? '!' : '•') + '</i><span dir="auto">' + esc(x.m) + '</span>' + (x.n ? '<em>' + x.n + ' ' + esc(T.whPg) + '</em>' : '') + '</div>'; }).join('') + '</section>'; }
    if (up.series.length) h += '<div class="cw-up" title="' + esc(T.wUpBar) + '">' + up.series.map(function (d) { return '<i class="' + (d[1] ? 'ok' : 'bad') + '" title="' + esc(d[0] + (d[1] ? ' ✓ ' + (d[2] ? (d[2] / 1000).toFixed(1) + 's' : '') : ' ✗')) + '"></i>'; }).join('') + '</div>';
    if (psi) { var m = [['LCP', psi.lcp != null ? (psi.lcp / 1000).toFixed(1) + 's' : '-', grade(psi.lcp, 2500, 4000)], ['FCP', psi.fcp != null ? (psi.fcp / 1000).toFixed(1) + 's' : '-', grade(psi.fcp, 1800, 3000)], ['CLS', psi.cls != null ? psi.cls.toFixed(2) : '-', grade(psi.cls, 0.1, 0.25)], ['TBT', psi.tbt != null ? Math.round(psi.tbt) + 'ms' : '-', grade(psi.tbt, 200, 600)]];
      h += '<section class="cs-sec"><h4>' + esc(T.wPsi) + ' <small>' + esc(psi.at || '') + '</small></h4><div class="cw-psi">' + m.map(function (x) { return '<span class="' + x[2] + '"><small>' + x[0] + '</small><b dir="ltr">' + x[1] + '</b></span>'; }).join('') + '</div><p class="cs-sub mt-1">' + esc(T.wPsiH) + '</p></section>'; }
    else if (r.psi && r.psi.err) h += '<p class="cs-err">' + esc(r.psi.err) + '</p>';
    var tg = Object.keys(r.tech).filter(function (k) { return r.tech[k].length; });
    if (tg.length) h += '<section class="cs-sec"><h4>' + esc(T.wTech) + '</h4>' + tg.map(function (k) { return '<p class="cs-sub">' + esc(TG[k]) + '</p><div class="cs-chips mb-2">' + r.tech[k].map(function (x) { return '<span class="cs-chip">' + esc(x) + '</span>'; }).join('') + '</div>'; }).join('') +
      (r.tech.track.some(function (x) { return /Pixel|Google Ads/.test(x); }) ? '<p class="cw-hint">' + esc(T.wTrackH) + '</p>' : '') + '</section>';
    if ((r.pay.pay || []).length || (r.pay.ship || []).length) h += '<section class="cs-sec"><h4>' + esc(T.wPay) + '</h4>' + ((r.pay.pay || []).length ? '<div class="cs-chips mb-2">' + r.pay.pay.map(function (x) { return '<span class="cs-chip">' + esc(T['p_' + x] || x) + '</span>'; }).join('') + '</div>' : '') + ((r.pay.ship || []).length ? '<p class="cs-sub">' + esc(T.wShip) + '</p><div class="cs-chips">' + r.pay.ship.map(function (x) { return '<span class="cs-chip">' + esc(T['p_' + x] || x) + '</span>'; }).join('') + '</div>' : '') + '</section>';
    if (r.codes.length) h += '<section class="cs-sec"><h4>' + esc(T.wCodes) + '</h4>' + r.codes.map(function (x) { return '<div class="cw-code"><b dir="ltr">' + esc(x.code) + '</b>' + (x.pct ? '<span>' + esc(f(T.wOff, x.pct + '%')) + '</span>' : '') + '<small>' + esc(f(T.wSeen, x.since)) + '</small></div>'; }).join('') + '</section>';
    if (r.seo) { var sv = r.seo, yn = function (v) { return v ? '<span class="cw-y">✓</span>' : '<span class="cw-n">✗</span>'; };
      var sc = (sv.score == null ? null : sv.score), scc = sc == null ? 'mid' : (sc >= 80 ? 'good' : sc >= 55 ? 'mid' : 'bad'), scl = sc == null ? '' : (sc >= 80 ? T.wScGood : sc >= 55 ? T.wScMid : T.wScBad);
      var wlen = function (len, lo, hi) { return len ? ' <em class="cw-len ' + (len < lo || len > hi ? 'warn' : 'ok') + '" dir="ltr">' + len + '</em>' : ''; };
      h += '<section class="cs-sec"><h4>' + esc(T.wSeo) + '</h4>';
      if (sc != null) h += '<div class="cw-score ' + scc + '"><div class="cw-score-n"><b>' + sc + '</b><small>/100</small></div><div class="cw-score-t"><b>' + esc(T.wScore) + '</b><span>' + esc(scl) + '</span></div></div>';
      if (sv.issues && sv.issues.length) h += '<ul class="cw-iss">' + sv.issues.map(function (x) { return '<li class="' + (x.s === 'bad' ? 'bad' : 'warn') + '"><span>' + (x.s === 'bad' ? '✗' : '!') + '</span>' + esc(x.m) + '</li>'; }).join('') + '</ul>';
      else h += '<p class="cw-iss-ok"><span class="cw-y">✓</span>' + esc(T.wSeoClean) + '</p>';
      h += '<div class="cw-seo">' + [[T.wTitle, sv.title, wlen(sv.titleLen, 15, 65)], [T.wDesc, sv.desc, wlen(sv.descLen, 70, 170)], ['H1', sv.h1, '']].map(function (x) { return '<div><small>' + esc(x[0]) + x[2] + '</small><p dir="auto">' + (x[1] ? esc(x[1]) : '<span class="cw-n">' + esc(T.wMissing) + '</span>') + '</p></div>'; }).join('') + '</div>' +
        '<div class="cw-facts"><span>' + esc(T.wLang) + ': <b>' + esc(sv.lang || '-') + '</b></span><span>H1: <b>' + sv.h1n + '</b></span><span>H2: <b>' + sv.h2n + '</b></span>' + (sv.h3n ? '<span>H3: <b>' + sv.h3n + '</b></span>' : '') + '<span>' + esc(T.wWords) + ': <b>' + kfmt(sv.words) + '</b></span>' +
        (sv.imgAltPct != null ? '<span>' + esc(T.wImgAlt) + ': <b>' + sv.imgAltPct + '%</b></span>' : '') + (sv.linksInt || sv.linksExt ? '<span>' + esc(T.wLinks) + ': <b dir="ltr">' + sv.linksInt + '</b>/<b dir="ltr">' + sv.linksExt + '</b></span>' : '') +
        '<span>' + esc(T.wMobile2) + ' ' + yn(sv.viewport) + '</span><span>Canonical ' + yn(sv.canonical) + '</span><span>Open Graph ' + yn(sv.og) + '</span><span>Twitter ' + yn(sv.tw) + '</span><span>hreflang ' + yn(sv.hreflang) + (sv.hreflang ? ' <small dir="ltr">' + (sv.hreflangs || []).slice(0, 6).join(' ') + '</small>' : '') + '</span>' + (sv.noindex ? '<span class="cw-n">noindex!</span>' : '') + (sv.amp ? '<span>AMP ✓</span>' : '') + '</div>' +
        (sv.schema && sv.schema.length ? '<p class="cs-sub mt-2">' + esc(T.wSchema) + '</p><div class="cs-chips">' + sv.schema.map(function (x) { return '<span class="cs-chip" dir="ltr">' + esc(x) + '</span>'; }).join('') + '</div>' : '') + '</section>'; }
    h += advSeo(r.seoCrawl || {});
    h += advOffers(r.seoCrawl || {});
    if (r.newPages.length) h += '<section class="cs-sec"><h4>' + esc(T.wNewP) + ' <small>' + r.newPages.length + '</small></h4><p class="cs-sub">' + esc(T.wNewPH) + '</p>' + r.newPages.map(function (p) { return '<a class="cw-pg" href="' + hu(p.url) + '" target="_blank" rel="noopener"><span dir="ltr">' + esc(p.path || p.url) + '</span><small>' + esc(p.at) + '</small></a>'; }).join('') + '</section>';
    else if (r.pagesN) h += '<section class="cs-sec"><h4>' + esc(T.wNewP) + '</h4><p class="text-xs text-ink-400">' + esc(T.wNewPNone) + '</p></section>';
    if (dm) h += '<section class="cs-sec"><h4>' + esc(T.wDom) + '</h4><div class="cw-facts"><span dir="ltr"><b>' + esc(dm.domain) + '</b></span><span>' + esc(T.wCreated) + ': <b>' + esc(dm.created) + '</b></span>' + (dm.expires ? '<span>' + esc(T.wExp) + ': <b>' + esc(dm.expires) + '</b></span>' : '') + (dm.registrar ? '<span>' + esc(T.wReg) + ': <b>' + esc(dm.registrar) + '</b></span>' : '') + '</div></section>';
    // الترتيب في جوجل
    var rk = r.rank;
    if (rk.on || rk.rows.length) {
    h += '<section class="cs-sec"><h4>' + esc(T.wRank) + (rk.at ? ' <small>' + esc(rk.at) + '</small>' : '') + '</h4><p class="cs-sub">' + esc(T.wRankH) + '</p>';
    if (rk.rows.length) h += '<div class="ag-rtb cw-rk"><table><thead><tr><th>' + esc(T.wKw) + '</th><th dir="ltr">' + esc(rk.host) + '</th>' + (rk.mine ? '<th>' + esc(T.wYou) + '</th>' : '') + '</tr></thead><tbody>' + rk.rows.map(function (x) {
      var cell = function (d) { var v = x.cells[d] || {}; return '<td>' + (!x.read ? '<span class="text-ink-400">…</span>' : v.pos ? '<b>#' + v.pos + '</b>' + (v.move ? ' <em class="' + (v.move > 0 ? 'up' : 'dn') + '">' + (v.move > 0 ? '▲' : '▼') + Math.abs(v.move) + '</em>' : '') : '<span class="text-ink-400">' + esc(T.wNo30) + '</span>') + '</td>'; };
      return '<tr><td dir="auto">' + esc(x.kw) + '</td>' + cell(rk.host) + (rk.mine ? cell(rk.mine) : '') + '</tr>'; }).join('') + '</tbody></table></div>' + (!rk.mine ? '<p class="cs-sub">' + esc(T.wNoMine) + '</p>' : '');
    if (rk.pending) h += '<p class="cs-pend mb-2"><span class="ai-spin"></span>' + esc(T.wRankBusy) + '</p>';
    h += '<details class="cs-links"' + (rk.kw.length ? '' : ' open') + '><summary>' + ic('search', 'w-3.5 h-3.5') + esc(T.wKwEdit) + '</summary><p>' + esc(T.wKwH) + '</p><textarea data-wkw rows="4" class="input" dir="auto">' + esc(rk.kw.join('\n')) + '</textarea><button type="button" class="btn-primary !py-1.5 !text-xs" data-wkwsave' + (rk.on ? '' : ' disabled') + '>' + esc(T.wKwSave) + '</button></details></section>'; }
    return h; }
  // SEO تقني متقدم: زحف كل صفحات الموقع
  function advSeo(sc) {
    var busy = seoCrawling, h = '<section class="cs-sec adv-seo"><h4>' + esc(T.wAdvT) + '</h4><p class="cs-sub">' + esc(T.wAdvH) + '</p>';
    var ag = sc.agg;
    h += '<div class="flex items-center gap-2 flex-wrap mb-2">' +
      '<button type="button" class="btn-primary !py-1.5 !text-xs" data-seocrawl' + (busy ? ' disabled' : '') + '>' + (busy ? '<span class="ai-spin"></span>' + esc(T.wAdvBusy) : ic('search', 'w-3.5 h-3.5') + esc(ag ? T.wAdvAgain : T.wAdvRun)) + '</button>' +
      (sc.at ? '<small class="text-ink-400">' + esc(T.aChecked) + ' ' + esc(sc.at) + '</small>' : (sc.known ? '<small class="text-ink-400">' + esc(f(T.wAdvKnown, sc.known)) + '</small>' : '')) + '</div>';
    if (busy) h += '<p class="cs-pend mb-2"><span class="ai-spin"></span>' + esc(seoCrawlMsg || T.wAdvBusy) + '</p>';
    if (!ag || !ag.pages) return h + (busy ? '' : '<p class="text-xs text-ink-400">' + esc(T.wAdvNone) + '</p>') + '</section>';
    var avg = ag.avg, scc = avg == null ? 'mid' : (avg >= 80 ? 'good' : avg >= 55 ? 'mid' : 'bad');
    h += '<div class="cw-score ' + scc + '"><div class="cw-score-n"><b>' + (avg == null ? '-' : avg) + '</b><small>/100</small></div><div class="cw-score-t"><b>' + esc(T.wAdvScore) + '</b><span>' + esc(f(T.wAdvPages, ag.pages)) + '</span></div></div>';
    // كروت المشاكل على مستوى الموقع
    var C = ag.cnt || {}, defs = [['broken', T.wiBroken, 'bad'], ['noindex', T.wiNoindex, 'bad'], ['noTitle', T.wiNoTitle, 'bad'], ['noDesc', T.wiNoDesc, 'warn'], ['noH1', T.wiNoH1, 'bad'], ['multiH1', T.wiMultiH1, 'warn'],
      ['thin', T.wiThin, 'warn'], ['noCanon', T.wiNoCanon, 'warn'], ['canonOther', T.wiCanonOther, 'warn'], ['noViewport', T.wiNoViewport, 'bad'], ['noHttps', T.wiNoHttps, 'bad'], ['mixed', T.wiMixed, 'warn'],
      ['lowAlt', T.wiLowAlt, 'warn'], ['noOg', T.wiNoOg, 'warn'], ['noSchema', T.wiNoSchema, 'warn'], ['noCharset', T.wiNoCharset, 'warn'], ['longTitle', T.wiLongTitle, 'warn'], ['shortTitle', T.wiShortTitle, 'warn'], ['redirect', T.wiRedirect, 'warn'], ['big', T.wiBig, 'warn']];
    var cards = defs.filter(function (d) { return (C[d[0]] || 0) > 0; });
    if (cards.length) h += '<div class="adv-grid">' + cards.map(function (d) { return '<div class="adv-c ' + d[2] + '"><b>' + C[d[0]] + '</b><span>' + esc(d[1]) + '</span></div>'; }).join('') + '</div>';
    else h += '<p class="cw-iss-ok"><span class="cw-y">✓</span>' + esc(T.wAdvClean) + '</p>';
    // عناوين مكررة
    if (ag.dupTitle && ag.dupTitle.length) h += '<p class="cs-sub mt-2 font-semibold">' + esc(T.wDupTitle) + '</p>' + ag.dupTitle.map(function (x) { return '<div class="adv-dup"><span dir="auto">' + esc(x.v) + '</span><i>' + f(T.wDupN, x.n) + '</i></div>'; }).join('');
    // صفحات مكسورة
    if (ag.broken && ag.broken.length) h += '<p class="cs-sub mt-2 font-semibold text-rose-600">' + esc(T.wBrokenT) + '</p>' + ag.broken.map(function (x) { return '<div class="adv-brk"><a href="' + hu(x.url) + '" target="_blank" rel="noopener" dir="ltr">' + esc(x.url.replace(/^https?:\/\/(www\.)?/, '')) + '</a><i dir="ltr">' + (x.http || '—') + '</i></div>'; }).join('');
    // أسوأ الصفحات
    if (ag.worst && ag.worst.length) h += '<p class="cs-sub mt-2 font-semibold">' + esc(T.wWorst) + '</p>' + ag.worst.map(function (x) { var pc = x.score >= 80 ? 'good' : x.score >= 55 ? 'mid' : 'bad'; return '<div class="adv-pg"><a href="' + hu(x.url) + '" target="_blank" rel="noopener" dir="ltr" class="flex-1 truncate">' + esc((x.url.replace(/^https?:\/\/(www\.)?[^/]+/, '') || '/')) + '</a><span class="adv-sc ' + pc + '">' + x.score + '</span>' + (x.issues && x.issues[0] ? '<small dir="auto">' + esc(x.issues[0].m) + '</small>' : '') + '</div>'; }).join('');
    // schema على مستوى الموقع
    if (ag.schema && Object.keys(ag.schema).length) h += '<p class="cs-sub mt-2">' + esc(T.wSchema) + '</p><div class="cs-chips">' + Object.keys(ag.schema).map(function (k) { return '<span class="cs-chip" dir="ltr">' + esc(k) + ' <i>' + ag.schema[k] + '</i></span>'; }).join('') + '</div>';
    // robots.txt
    var rb = sc.robots;
    if (rb && rb.ok) h += '<p class="cs-sub mt-2 font-semibold">robots.txt</p>' + (rb.has ? '<div class="cw-facts"><span>Disallow: <b dir="ltr">' + (rb.disallow || 0) + '</b></span><span>Sitemaps: <b dir="ltr">' + ((rb.sitemaps || []).length) + '</b></span>' + (rb.delay ? '<span>Crawl-delay: <b dir="ltr">' + rb.delay + '</b></span>' : '') + (rb.blocksAll ? '<span class="cw-n">' + esc(T.wRobotsBlock) + '</span>' : '') + '</div>' : '<p class="text-xs text-amber-600">' + esc(T.wNoRobots) + '</p>');
    return h + '</section>';
  }
  // العروض والخصومات والأسعار المرصودة عبر الموقع كله (من الزحف)
  function advOffers(sc) {
    var o = (sc.agg || {}).offers; if (!o || (!(o.disc || []).length && !(o.snips || []).length && !o.priceN)) return '';
    var h = '<section class="cs-sec"><h4>' + esc(T.wOffT) + '</h4><p class="cs-sub">' + esc(T.wOffH) + '</p>';
    if (o.maxDisc) h += '<div class="off-max">' + ic('tag', 'w-4 h-4') + '<b>' + esc(f(T.wOffMax, o.maxDisc)) + '</b></div>';
    if ((o.disc || []).length) h += '<div class="cs-chips mb-2">' + o.disc.map(function (p) { return '<span class="cs-chip off-d" dir="ltr">' + p + '% ' + esc(T.wOffOff) + '</span>'; }).join('') + '</div>';
    if (o.priceN) h += '<div class="cw-facts"><span>' + esc(T.wOffPrices) + ': <b dir="ltr">' + o.priceN + '</b></span>' + (o.priceMin != null && o.priceMax != null ? '<span>' + esc(T.wOffRange) + ': <b dir="ltr">' + kfmt(o.priceMin) + ' – ' + kfmt(o.priceMax) + '</b></span>' : '') + '</div>';
    if ((o.snips || []).length) h += '<p class="cs-sub mt-2 font-semibold">' + esc(T.wOffSnips) + '</p>' + o.snips.map(function (s) { return '<a class="off-s" href="' + hu(s.url || '#') + '" target="_blank" rel="noopener"><span dir="auto">' + esc(s.t) + '</span>' + ic('external', 'w-3 h-3') + '</a>'; }).join('');
    if ((o.prices || []).length) h += '<p class="cs-sub mt-2">' + esc(T.wOffAll) + '</p><div class="cs-chips">' + o.prices.slice(0, 24).map(function (p) { return '<span class="cs-chip" dir="auto">' + esc(p) + '</span>'; }).join('') + '</div>';
    return h + '</section>';
  }
  var seoCrawling = false, seoCrawlMsg = '';
  function seoCrawlRun(id) {
    if (seoCrawling) return; seoCrawling = true; seoCrawlMsg = T.wAdvBusy; sitePaint();
    var total = 0;
    function step() {
      return post({ action: 'seo_crawl', id: id }).then(function (j) {
        if (!j || !j.ok) { throw new Error((j && j.error) || T.err); }
        if (j.seo && SITE[id]) SITE[id].seoCrawl = j.seo;
        var p = j.prog || {}; total += (p.audited || 0);
        seoCrawlMsg = f(T.wAdvProg, p.done || total, p.remaining || 0);
        if (openId === id && sTab === 'site') sitePaint();
        if (p.more && p.audited > 0) return new Promise(function (res) { setTimeout(function () { res(step()); }, 400); });
        return true;
      });
    }
    step().then(function () { seoCrawling = false; seoCrawlMsg = ''; if (openId === id && sTab === 'site') sitePaint(); toast(T.wAdvDone, true); })
      .catch(function (err) { seoCrawling = false; seoCrawlMsg = ''; if (openId === id && sTab === 'site') sitePaint(); toast((err && err.message) || T.err, 'error'); });
  }
  function sitePaint() { var a = root.querySelector('[data-site]'), c = D.comps.filter(function (x) { return x.id === openId; })[0]; if (a && c && SITE[c.id]) a.innerHTML = siteBody(c, SITE[c.id]); }
  function siteLoad(id, action, extra) { return post(Object.assign({ action: action || 'site', id: id }, extra || {})).then(function (j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); if (openId === id) { if (SITE[id]) { if (action !== 'kw_save') sitePaint(); } else loadBad('[data-site]', 'site', j); } return j; } if (j.r) { Object.keys(SITE).forEach(function (k) { if (SITE[k]) SITE[k].rank = Object.assign({}, SITE[k].rank, { kw: j.r.rank.kw, rows: SITE[k].rank.rows, pending: j.r.rank.pending }); }); SITE[id] = j.r; }
    if (openId === id && sTab === 'site') sitePaint(); clearTimeout(rkT); if (j.r && j.r.rank.pending && openId === id) rkT = setTimeout(function () { siteLoad(id, 'rank_poll'); }, 10000); return j; }); }

  /* ---------- التقييمات (خرائط جوجل) ---------- */
  var REV = {}, rvT = null;
  function stars(v) { var h = ''; for (var i = 1; i <= 5; i++) h += '<i class="' + (v >= i - 0.25 ? 'on' : v >= i - 0.75 ? 'half' : '') + '">★</i>'; return '<span class="cg-stars">' + h + '</span>'; }
  function rspark(sr) { var v = sr.map(function (r) { return r[1]; }).filter(function (x) { return x != null; }); if (v.length < 2) return ''; var lo = Math.min.apply(null, v), hi = Math.max.apply(null, v), w = 120, h = 26;
    return '<svg class="cg-spk" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none"><polyline points="' + v.map(function (y, i) { return (i / (v.length - 1) * w).toFixed(1) + ',' + (hi === lo ? h / 2 : h - 3 - (y - lo) / (hi - lo) * (h - 6)).toFixed(1); }).join(' ') + '" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/></svg>'; }
  function dur(m) { return m == null ? '-' : m < 60 ? (window.en1 || String)(f(T.sMin, m)) : m < 1440 ? (window.en1 || String)(f(Math.round(m / 60) >= 3 && Math.round(m / 60) <= 10 ? T.sHrs : T.sHr, Math.round(m / 60))) : (window.en1 || String)(f(T.sDay, Math.round(m / 1440))); }
  function revBody(c, r) {
    var busy = r.pending, h = '<div class="cs-head"><div>' + (r.branches.length ? '<small class="text-ink-400">' + esc(f(T.gBranches, r.branches.length)) + '</small>' : '') + '</div>' +
      (r.on && r.links.length ? '<button type="button" class="btn-ghost !py-1 !text-xs" data-grefresh' + (busy ? ' disabled' : '') + '>' + ic('refresh') + '<span>' + esc(busy ? T.sReading : T.gRefresh) + '</span></button>' : '') + '</div>';
    if (r.err) h += '<p class="cs-err">' + esc(r.err) + '</p>';
    if (busy) h += '<p class="cs-pend mb-2"><span class="ai-spin"></span>' + esc(T.gBusy) + '</p>';
    if (r.found !== null && r.found !== '' && !busy) h += '<p class="cw-hint mb-2">' + esc(+r.found ? f(T.gFound, r.found) : T.gFound0) + '</p>';
    if (r.branches.length) {
      var rv = r.rev;
      h += '<div class="cs-kp">' + [[T.gAvg, r.avg != null ? '<span class="cg-big">' + r.avg + '</span>' + stars(r.avg) : '-', ''], [T.gTotal, kfmt(r.total), f(T.gOnB, r.branches.length)],
        [T.gRate, rv.rate != null ? '<bdi dir="ltr">' + rv.rate + '%</bdi>' : '-', rv.n ? f(T.sRepOf, rv.replied, rv.n) : T.gNoRev], [T.gSpeed, esc(dur(rv.median)), T.sMedian]].map(function (x) { return '<div><small>' + esc(x[0]) + '</small><b>' + x[1] + '</b>' + (x[2] ? '<i>' + esc(x[2]) + '</i>' : '') + '</div>'; }).join('') + '</div>';
      if (r.insight) h += '<div class="cmp-ins-g cg-ins">' + ic('bulb') + '<p dir="auto">' + esc(r.insight) + '</p></div>';
      if (rv.n && r.v30 != null) h += '<p class="cs-sub cg-vel">' + ic('refresh', 'w-3.5 h-3.5') + esc(f(T.gVel, r.v30)) + (r.mom != null && r.mom !== 0 ? ' · <bdi dir="ltr" class="' + (r.mom > 0 ? 'cg-up' : 'cg-dn') + '">' + (r.mom > 0 ? '+' : '') + r.mom + '★</bdi> ' + esc(T.gMom) : '') + '</p>';
      if (rv.n) { var mx = Math.max.apply(null, [1, 2, 3, 4, 5].map(function (k) { return rv.dist[k]; })) || 1;
        h += '<section class="cs-sec"><h4>' + esc(T.gDist) + ' <small>' + esc(f(T.gLast90, rv.n)) + '</small></h4><div class="cg-dist">' + [5, 4, 3, 2, 1].map(function (k) { return '<div><span>' + k + '★</span><i><b class="s' + k + '" style="width:' + Math.round(rv.dist[k] / mx * 100) + '%"></b></i><em>' + rv.dist[k] + '</em></div>'; }).join('') + '</div></section>'; }
      if (Object.keys(rv.words).length) h += '<section class="cs-sec"><h4>' + esc(T.gWords) + '</h4><p class="cs-sub">' + esc(T.gWordsH) + '</p><div class="cs-chips">' + Object.keys(rv.words).map(function (k) { return '<span class="cs-chip neg">' + esc(k) + ' <i>' + rv.words[k] + '</i></span>'; }).join('') + '</div></section>';
      if (rv.bad.length) h += '<section class="cs-sec"><h4>' + esc(T.gBad) + ' <small>' + rv.bad.length + '</small></h4>' + rv.bad.map(function (x) { return '<div class="cg-rv"><div class="cs-pm"><span class="cg-s">' + '★'.repeat(x.stars) + '<i>' + '★'.repeat(5 - x.stars) + '</i></span><b dir="auto">' + esc(x.who || '-') + '</b><span>· ' + esc(x.branch) + '</span><span class="ms-auto">' + esc(x.at) + '</span></div>' +
        (x.text ? '<p dir="auto">' + esc(x.text) + '</p>' : '<p class="text-ink-400">' + esc(T.gNoText) + '</p>') + (x.reply ? '<div class="cg-reply"><small>' + esc(T.gReply) + '</small><p dir="auto">' + esc(x.reply) + '</p></div>' : '<small class="cs-norep">' + esc(T.sNoRep) + '</small>') + '</div>'; }).join('') + '</section>';
      h += '<section class="cs-sec"><h4>' + esc(T.gBrT) + '</h4>' + r.branches.map(function (b) {
        var dr = b.dRating != null && b.dRating !== 0 ? '<em class="' + (b.dRating > 0 ? 'up' : 'dn') + '">' + (b.dRating > 0 ? '+' : '') + b.dRating + '</em>' : '', dc = b.dCount ? '<em class="up">+' + b.dCount + '</em>' : '';
        return '<div class="cg-br"><div class="flex items-start gap-2"><div class="min-w-0 flex-1"><b class="block truncate" dir="auto">' + esc(b.title) + '</b>' + (b.address ? '<small class="block text-ink-500" dir="auto">' + esc(b.address) + '</small>' : '') + (b.category ? '<small class="text-ink-400">' + esc(b.category) + '</small>' : '') + '</div>' +
          (b.closed ? '<span class="cg-closed">' + esc(T.gClosed) + '</span>' : '') + '<div class="cg-rt">' + (b.rating != null ? '<b>' + b.rating + ' <span class="cg-st">★</span></b>' + dr : '-') + '<small>' + esc(f(T.gRevN, kfmt(b.count))) + ' ' + dc + '</small></div></div>' + rspark(b.series) +
          '<div class="ca-meta mt-1">' + (b.url ? '<a class="link" href="' + hu(b.url) + '" target="_blank" rel="noopener">' + esc(T.gMap) + ' ↗</a>' : '') + (b.hours.length ? '<details class="cg-hrs"><summary>' + esc(T.gHours) + '</summary>' + b.hours.map(function (x) { return '<div><span>' + esc(x.day) + '</span><span dir="auto">' + esc(x.hours) + '</span></div>'; }).join('') + '</details>' : '') + (b.checked ? '<span class="ms-auto">' + esc(b.checked) + '</span>' : '') + '</div></div>'; }).join('') + '</section>';
    } else if (!busy) h += '<p class="text-sm text-ink-400 mt-2">' + esc(r.links.length ? T.gNever : T.gNoLinks) + '</p>';
    h += '<details class="cs-links"' + (r.links.length ? '' : ' open') + '><summary>' + ic('pin', 'w-3.5 h-3.5') + esc(T.gLinks) + '</summary><p>' + esc(T.gLinksH) + '</p><textarea data-gmaps rows="3" class="input" dir="ltr" placeholder="https://maps.app.goo.gl/…">' + esc(r.links.join('\n')) + '</textarea><div class="flex gap-2 flex-wrap"><button type="button" class="btn-primary !py-1.5 !text-xs" data-gsave' + (r.on ? '' : ' disabled') + '>' + esc(T.sSave) + '</button>' +
      '<button type="button" class="btn-ghost !py-1.5 !text-xs border border-ink-200" data-gfind' + (r.on && !busy ? '' : ' disabled') + '>' + ic('search') + esc(f(T.gFind, c.name)) + '</button></div></details>';
    return h; }
  function revPaint() { var a = root.querySelector('[data-rev]'), c = D.comps.filter(function (x) { return x.id === openId; })[0]; if (a && c && REV[c.id]) a.innerHTML = revBody(c, REV[c.id]); }
  function revLoad(id, action, extra) { return post(Object.assign({ action: action || 'reviews', id: id }, extra || {})).then(function (j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); if (openId === id) { if (REV[id]) { if (action !== 'maps_save') revPaint(); } else loadBad('[data-rev]', 'rev', j); } return j; } REV[id] = j.r;
    if (openId === id && sTab === 'rev') revPaint(); clearTimeout(rvT); if (j.r.pending && openId === id) rvT = setTimeout(function () { revLoad(id, 'reviews_poll'); }, 8000); return j; }); }

  /* ---------- 42-50: المقارنة، التقويم، المحفوظات، الاكتشاف، التنبيهات ---------- */
  var OV = null, dsT = null, ovOpen = { rules: false };
  function isSaved(k, id) { var s = (D.saved || {})[k] || []; return s.indexOf(+id) >= 0; }
  function starBtn(k, id) { return id ? '<button type="button" class="cx-star' + (isSaved(k, id) ? ' on' : '') + '" aria-pressed="' + isSaved(k, id) + '" aria-label="' + esc(T.oSave) + '" data-star="' + k + ':' + id + '" title="' + esc(T.oSave) + '">★</button>' : ''; }
  function fmtV(k, v) { if (v == null) return '-'; if (k === 'followers' || k === 'reviews') return kfmt(v); if (k === 'g7') return (v > 0 ? '+' : '') + kfmt(v); if (k === 'er' || k === 'revReply' || k === 'uptime') return v + '%'; return String(v); }
  function ovHtml(o) {
    var tb = o.table, h = '';
    // 42-43: أنت قدامهم
    h += '<section class="cx-box"><div class="cx-bh"><b>' + esc(T.oCmp) + '</b><span class="flex gap-2"><a class="btn-ghost !py-1 !text-xs border border-ink-200" href="' + esc(X.self + (X.self.indexOf('?') >= 0 ? '&' : '?') + 'export=csv') + '">' + ic('download') + esc(T.oCsv) + '</a><button type="button" class="btn-ghost !py-1 !text-xs border border-ink-200" data-print>' + esc(T.oPrint) + '</button></span></div>';
    if (!o.hasSelf) h += '<div class="cx-none">' + esc(T.oNoSelf) + ' <form method="post" style="display:inline"><input type="hidden" name="_csrf" value="' + esc(X.csrf) + '"><input type="hidden" name="action" value="self_add"><button class="btn-primary !py-1 !text-xs">' + esc(T.oAddSelf) + '</button></form></div>';
    if (o.hasSelf && !tb.sum && tb.rows.length) h += '<p class="cs-sub">' + esc(T.oSelfWait) + '</p>';
    if (tb.sum) h += '<p class="cx-sum">' + esc(f(T.oSum, tb.sum.first, tb.sum.of)) + (tb.sum.last ? ' · <span class="dn">' + esc(f(T.oSumLast, tb.sum.last)) + '</span>' : '') + (tb.sum.none ? ' · <span class="text-ink-500 font-normal">' + esc(f(T.oNoneSelf, (function (n, F) { var m = n % 100; return (n === 1 ? F[0] : n === 2 ? F[1] : m >= 3 && m <= 10 ? F[2] : F[3]).replace('%s', n); })(tb.sum.none, T.plInd))) + '</span>' : '') + '</p>';
    if (tb.rows.length) h += '<div class="ag-rtb cx-cmpt"><table><thead><tr><th></th>' + tb.cols.map(function (c) { return '<th class="' + (c.self ? 'me' : '') + '">' + esc(c.name) + (c.self ? ' <small>(' + esc(T.oYou) + ')</small>' : '') + '</th>'; }).join('') + '</tr></thead><tbody>' +
      tb.rows.map(function (r) { return '<tr><td>' + esc(r.label) + '</td>' + r.cells.map(function (x, i) { return '<td class="' + (tb.cols[i].self ? 'me ' : '') + (x.best ? 'best' : x.worst ? 'worst' : '') + '"><b dir="ltr">' + esc(fmtV(r.key, x.v)) + '</b>' + (x.rank && r.n > 1 ? '<small>#' + x.rank + '</small>' : '') + '</td>'; }).join('') + '</tr>'; }).join('') +
      '<tr><td>' + esc(T.oLastAct) + '</td>' + tb.cols.map(function (c) { return '<td class="' + (c.self ? 'me' : '') + '">' + (c.last == null ? '-' : c.last === 0 ? esc(T.oToday) : esc(f(T.ago, pl(c.last, 'day')))) + '</td>'; }).join('') + '</tr></tbody></table></div>' + (tb.same && tb.same.length ? '<p class="cs-sub mt-2">' + esc(T.oSame) + ' ' + esc(tb.same.join(T.sep)) + '</p>' : '') + '<p class="cs-sub mt-2">' + esc(T.oCmpH) + '</p>';
    else h += '<p class="text-sm text-ink-400">' + esc(T.oNoData) + '</p>';
    h += '</section>';
    // 47: التقويم
    var se = o.seasons, mn0 = T.oMonths.split(','), mn = (se.ym || []).length === 12 ? se.ym.map(function (k, i) { var p = k.split('-'), nm = mn0[+p[1] - 1]; return nm; }) : mn0, seR = (se.ym || []).length === 12 ? se.ym[0].split('-').reverse().join('/') + ' – ' + se.ym[11].split('-').reverse().join('/') : '';
    var hSeas = h.length;
    h += '<section class="cx-box"><div class="cx-bh"><b>' + esc(T.oSeas) + '</b>' + (seR ? '<small class="text-ink-400" dir="ltr">' + esc(seR) + '</small>' : se.since ? '<small class="text-ink-400">' + esc(f(T.oSince, se.since)) + '</small>' : '') + '</div><p class="cs-sub">' + esc(T.oSeasH) + '</p>';
    if (se.rows.length) { var mx = 1; se.rows.forEach(function (r) { r.m.forEach(function (v) { if (v > mx) mx = v; }); });
      h += '<div class="cx-seas"><span></span>' + mn.map(function (m) { return '<em>' + esc(m) + '</em>'; }).join('') + se.rows.map(function (r) { return '<span dir="auto">' + esc(r.name) + '</span>' + r.m.map(function (v, i) { return '<i style="--o:' + (v ? (0.2 + v / mx * 0.8).toFixed(2) : 0) + '" title="' + esc(mn[i] + ': ' + v) + '">' + (v || '') + '</i>'; }).join(''); }).join('') + '</div>'; }
    h += '</section>'; if (!se.rows.length) h = h.slice(0, hSeas); // مفيش عروض مسجلة: مانعرضش كارت فاضي
    // 49: المحفوظات
    if (o.saved.length) h += '<section class="cx-box"><div class="cx-bh"><b>' + esc(T.oSaved) + ' <small class="text-ink-400">' + o.saved.length + '</small></b></div>' + (o.saved.length ? '<div class="cx-saved">' + o.saved.map(function (v) { return '<div class="cx-sv">' + (v.thumb ? '<img src="' + esc(v.thumb) + '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">' : '') + '<div class="min-w-0 flex-1"><div class="cs-pm"><b>' + esc(v.cname) + '</b><span>' + esc(v.kind === 'ad' ? T.oAd : T.oPost) + '</span><span class="ms-auto">' + esc(v.at) + '</span></div><p dir="auto">' + esc(v.text || '-') + '</p>' +
      '<div class="ca-meta">' + (v.meta ? '<span>' + esc(v.meta) + '</span>' : '') + (v.url ? '<a class="link" href="' + hu(v.url) + '" target="_blank" rel="noopener">' + esc(T.oOpen) + ' ↗</a>' : '') + '<button type="button" class="link ms-auto" data-svdel="' + v.id + '">' + esc(T.oUnsave) + '</button></div><input class="input !h-8 !text-xs mt-1" data-svnote="' + v.id + '" value="' + esc(v.note) + '" placeholder="' + esc(T.oNote) + '"></div></div>'; }).join('') + '</div>' : '<p class="text-xs text-ink-400">' + esc(T.oSavedNone) + '</p>') + '</section>';
    // 44-45: التنبيهات
    var R = o.rules, row = function (k, label, extra) { return '<label class="cx-rule"><input type="checkbox" data-rk="' + k + '"' + (R[k].on ? ' checked' : '') + '><span>' + label + '</span>' + (extra || '') + '</label>'; }, num = function (k, f2, v, w) { return '<input type="number" class="input cx-rn" data-rk="' + k + '" data-rf="' + f2 + '" value="' + v + '" step="' + (w || 1) + '" min="0" aria-label="' + esc(num.L[k]) + '">'; }; num.L = { price_drop: T.rPriceDrop, price_up: T.rPriceUp, burst: T.rBurst, rating_drop: T.rRating };
    h += '<section class="cx-box"><details' + (ovOpen.rules ? ' open' : '') + ' data-rules><summary class="cx-bh cx-sumr"><b>' + esc(T.oRules) + '</b><small class="text-ink-400">' + esc(T.oRulesH) + '</small>' + ic('chevron-down', 'w-4 h-4 cx-chev') + '</summary><div class="cx-rules">' +
      row('price_drop', esc(T.rPriceDrop), num('price_drop', 'pct', R.price_drop.pct) + '%') + row('price_up', esc(T.rPriceUp), num('price_up', 'pct', R.price_up.pct) + '%') + row('burst', esc(T.rBurst), num('burst', 'n', R.burst.n) + esc(T.rPerDay)) + row('ads_start', esc(T.rAdsStart)) + row('ad_new', esc(T.rAdNew)) +
      row('rating_drop', esc(T.rRating), num('rating_drop', 'd', R.rating_drop.d, 0.1)) + row('rev_bad', esc(T.rRevBad)) + row('code_new', esc(T.rCode)) + row('offer_new', esc(T.rOffer)) + row('tech_new', esc(T.rTech)) + row('page_new', esc(T.rPage)) + row('down', esc(T.rDown)) +
      '<hr><small class="text-ink-500 font-semibold">B2B</small>' + row('client_new', esc(T.rClient)) + row('project_new', esc(T.rProject)) + row('cert_new', esc(T.rCert)) + row('jobs_up', esc(T.rJobs)) +
      '<hr>' + row('email', esc(T.rEmail) + (o.emails.length ? ' <small dir="ltr">(' + esc(o.emails.join(', ')) + ')</small>' : ' <small class="cs-err">' + esc(T.rNoEmail) + '</small>')) + row('digest', esc(T.rDigest)) +
      '<div class="flex gap-2 flex-wrap mt-2"><button type="button" class="btn-primary !py-1.5 !text-xs" data-rsave>' + esc(T.oSaveRules) + '</button><form method="post"><input type="hidden" name="_csrf" value="' + esc(X.csrf) + '"><input type="hidden" name="action" value="digest_now"><button class="btn-ghost !py-1.5 !text-xs border border-ink-200">' + esc(T.rDigestNow) + '</button></form></div></div></details></section>';
    return h; }
  function ovPaint() { var a = root.querySelector('[data-ov]'); if (a && OV) a.innerHTML = ovHtml(OV); }
  function ovLoad(action, extra) { return post(Object.assign({ action: action || 'overview' }, extra || {})).then(function (j) { if (!j || !j.ok) { toast((j && j.error) || T.err, 'error'); ovPaint(); return j; } if (j.o) OV = j.o; ovPaint(); clearTimeout(dsT); if (OV && OV.disc.pending) dsT = setTimeout(function () { ovLoad('disc_poll'); }, 10000); return j; }); }
  var backS = null;
  function openSheet(id) { if (!openId) backS = id; openId = id; sTab = 'sum'; sq = ''; var sh = root.querySelector('[data-sh]'), as = sh.querySelector('aside'); as.inert = false; as.innerHTML = sheetBody(); sh.classList.add('open'); document.documentElement.classList.add('hub-lock'); as.focus({ preventScroll: true }); }
  /* تنقّل بين المنافسين داخل اللوحة بدون إغلاق */
  function navList() { return D.comps.filter(function (x) { return !x.self; }); }
  function navSheet(dir) { var l = navList(), i = -1; l.forEach(function (c, k) { if (c.id === openId) i = k; }); if (i < 0 || l.length < 2) return; var n = (i + dir + l.length) % l.length; openSheet(l[n].id); }
  function closeSheet() { clearTimeout(pollT); clearTimeout(adT); clearTimeout(rkT); clearTimeout(rvT); openId = null; var sh = root.querySelector('[data-sh]'); if (sh) { sh.classList.remove('open'); sh.querySelector('aside').inert = true; } var bk = backS && root.querySelector('[data-cid="' + backS + '"]'); if (bk) bk.focus({ preventScroll: true }); document.documentElement.classList.remove('hub-lock'); }

  root.addEventListener('click', function (e) { var t = e.target, b;
    if ((b = t.closest('[data-star]'))) { e.preventDefault(); e.stopPropagation(); var sp = b.dataset.star.split(':'); post({ action: 'save_toggle', kind: sp[0], ref: sp[1] }).then(function (j) { if (!j || !j.ok) return toast((j && j.error) || T.err, 'error'); D.saved = j.ids; root.querySelectorAll('[data-star="' + b.dataset.star + '"]').forEach(function (x) { x.classList.toggle('on', j.on); x.setAttribute('aria-pressed', String(j.on)); }); toast(j.on ? T.oSavedT : T.oUnsavedT); if (OV) { OV.saved = j.saved; ovPaint(); } }); return; }
    if (t.closest('[data-print]')) { document.documentElement.classList.add('cx-printing'); window.print(); setTimeout(function () { document.documentElement.classList.remove('cx-printing'); }, 500); return; }
    if ((b = t.closest('[data-svdel]'))) { b.disabled = true; ovLoad('saved_del', { sid: b.dataset.svdel }).then(function (j) { if (j && j.ids) D.saved = j.ids; }); return; }
    if ((b = t.closest('[data-rsave]'))) { var R = {}; root.querySelectorAll('[data-rk]').forEach(function (i) { var k = i.dataset.rk; R[k] = R[k] || {}; if (i.type === 'checkbox') R[k].on = i.checked ? 1 : 0; else R[k][i.dataset.rf] = i.value; }); b.disabled = true;
      post({ action: 'rules_save', rules: JSON.stringify(R) }).then(function (j) { b.disabled = false; if (!j || !j.ok) return toast((j && j.error) || T.err, 'error'); OV.rules = j.rules; toast(T.sSaved); }); return; }
    if (t.closest('[data-open-add]')) { cxmOpen(null); return; }
    if ((b = t.closest('[data-fk]'))) { flt.kind = b.dataset.fk; paint(); return; }
    if ((b = t.closest('[data-st]'))) { sTab = b.dataset.st; root.querySelector('[data-sh] aside').innerHTML = sheetBody(); if (sTab === 'soc') { socF = { pl: '', sort: 'new', q: '', more: 30 }; socLoad(openId); } if (sTab === 'ads') { adF = { pl: '', q: '', more: 20 }; adsLoad(openId); } if (sTab === 'site') siteLoad(openId); if (sTab === 'rev') revLoad(openId); return; }
    if ((b = t.closest('[data-grefresh]'))) { b.disabled = true; b.querySelector('span').textContent = T.sReading; revLoad(openId, 'reviews_refresh').then(function (j) { if (j && j.ok) toast(T.gStarted); }); return; }
    if ((b = t.closest('[data-gfind]'))) { b.disabled = true; revLoad(openId, 'reviews_find').then(function (j) { if (j && j.ok) toast(T.gFinding); }); return; }
    if ((b = t.closest('[data-gsave]'))) { b.disabled = true; revLoad(openId, 'maps_save', { maps: root.querySelector('[data-gmaps]').value }).then(function (j) { b.disabled = false; if (j && j.ok) toast(j.bad ? j.badT || f(T.gBadLinks, j.bad) : T.gStarted, j.bad ? 'error' : 'success'); }); return; }
    if ((b = t.closest('[data-wcheck]'))) { b.disabled = true; b.querySelector('span').textContent = T.checking; siteLoad(openId, 'site_check').then(function (j) { if (j && j.ok) toast(T.sSaved); }); return; }
    if (t.closest('[data-seocrawl]')) { seoCrawlRun(openId); return; }
    if ((b = t.closest('[data-wkwsave]'))) { b.disabled = true; var kwv = root.querySelector('[data-wkw]').value; siteLoad(openId, 'kw_save', { kw: kwv }).then(function (j) { b.disabled = false; if (j && j.ok) toast(j.msg || (j.started ? T.wRankStarted : T.sSaved)); }); return; }
    if ((b = t.closest('[data-apidsave]'))) { var iv = root.querySelector('[data-apid]'); b.disabled = true; post({ action: 'ads_pid', id: openId, v: iv ? iv.value : '' }).then(function (j) { b.disabled = false; if (!j || !j.ok) return toast((j && j.error) || T.err, 'error'); ADS[openId] = j.r; adsPaint(); toast(T.saved || '✓', true); }); return; }
    if (t.closest('[data-lre]')) { libLoad(openId, true); return; }
    if ((b = t.closest('[data-arefresh]'))) { b.disabled = true; b.querySelector('span').textContent = T.sReading; adsLoad(openId, 'ads_refresh').then(function (j) { if (j && j.ok) toast(T.aStarted); }); return; }
    if (t.closest('[data-amore]')) { adF.more += 20; adsPaint(); return; }
    if ((b = t.closest('[data-srefresh]'))) { b.disabled = true; b.querySelector('span').textContent = T.sReading; socLoad(openId, 'social_refresh').then(function (j) { if (j && j.ok) toast(j.started ? f(T.sStarted, j.started) : T.sNoAcc); }); return; }
    if ((b = t.closest('[data-slsave]'))) { var ta = root.querySelector('[data-slinks]'); b.disabled = true; socLoad(openId, 'links', { links: ta.value }).then(function (j) { b.disabled = false; if (j && j.ok) toast(j.started ? f(T.sStarted, j.started) : T.sSaved); }); return; }
    if (t.closest('[data-smore]')) { socF.more += 30; socPaint(); return; }
    if ((b = t.closest('[data-shnav]'))) { navSheet(+b.dataset.shnav); return; }
    if (t.closest('[data-shx]')) { closeSheet(); return; }
    if (t.closest('[data-older]')) { flt.old = true; paint(); return; }
    var card = t.closest('[data-cid]'); if (!card) return; var id = +card.dataset.cid;
    if ((b = t.closest('[data-check]'))) { b.disabled = true; b.classList.add('pd-busy'); b.querySelector('span').textContent = T.checking; post({ action: 'check', id: id }).then(function (j) { if (!after(j)) paint(); }); return; }
    if (t.closest('[data-edit]')) { var cc = D.comps.filter(function (x) { return x.id === id; })[0]; if (!cc) return; cxmOpen({ name: cc.name, url: cc.url, links: (cc.links || []).join('\n'), note: cc.note }, id); return; }
    if ((b = t.closest('[data-del]'))) { var bb = b; (window.fxAsk ? fxAsk(T.delFull || T.delQ, { danger: true }) : Promise.resolve(confirm(T.delFull || T.delQ))).then(function (ok) { if (!ok) return; b = bb; // تأكيد بنافذة المنصة: الحذف بيمسح كل بيانات المتابعة
      card.classList.add('pd-out'); post({ action: 'del', id: id }).then(function (j) { if (j && j.ok === false) { card.classList.remove('pd-out'); toast(j.error || T.err, 'error'); return; } after(j); }).catch(function () { card.classList.remove('pd-out'); toast(T.err, 'error'); }); }); return; }
    if (t.closest('[data-stop]')) return; openSheet(id); });
  root.addEventListener('keydown', function (e) { var c = e.target.closest('[data-cid]'); if (c && e.key === 'Enter' && e.target === c) openSheet(+c.dataset.cid); });
  curEsc = function () { if (cxmClose()) return; if (openId) closeSheet(); };
  curTab = function (e) { var pp = root.querySelector('[data-pop]:not(.hidden) form'), sh = openId && root.querySelector('[data-sh] aside'); if (pp || sh) trap(pp || sh, e); };
  if (!docBound) { docBound = true; document.addEventListener('keydown', function (e) { if (document.querySelector('dialog[open]')) return; if (e.key === 'Escape' && curEsc) curEsc(); if (e.key === 'Tab' && curTab) curTab(e); }); }
  root.addEventListener('change', function (e) { if (e.target.matches('[data-svnote]')) { post({ action: 'saved_note', sid: e.target.dataset.svnote, note: e.target.value }).then(function (j) { if (j && j.ok) toast(T.sSaved); else toast((j && j.error) || T.err, 'error'); }); return; } if (e.target.matches('[data-afp]')) { adF.pl = e.target.value; adF.more = 20; adsPaint(); return; } if (e.target.matches('[data-sfp]')) { socF.pl = e.target.value; socF.more = 30; socPaint(); return; } if (e.target.matches('[data-ssort]')) { socF.sort = e.target.value; socPaint(); return; } if (e.target.matches('[data-fc]')) { flt.cid = e.target.value; paint(); } if (e.target.matches('[data-only]')) { onlyCheap = e.target.checked; paint(); } });
  root.addEventListener('input', function (e) { var t = e.target;
    if (t.matches('[data-aq]')) { adF.q = t.value.trim().toLowerCase(); adsPaint(); var n3 = root.querySelector('[data-aq]'); n3.focus(); n3.setSelectionRange(n3.value.length, n3.value.length); return; }
    if (t.matches('[data-sq2]')) { socF.q = t.value.trim().toLowerCase(); socPaint(); var n2 = root.querySelector('[data-sq2]'); n2.focus(); n2.setSelectionRange(n2.value.length, n2.value.length); return; }
    if (t.matches('[data-sq]')) { sq = t.value.trim().toLowerCase(); var a = root.querySelector('[data-sh] aside'); a.innerHTML = sheetBody(); var n = a.querySelector('[data-sq]'); n.focus(); n.setSelectionRange(n.value.length, n.value.length); }
    if (t.name === 'url' && t.closest('[data-add]')) { var v = t.value.trim().replace(/^https?:\/\//, '').split('/')[0], fv = t.closest('[data-add]').querySelector('[data-fav]'); fv.textContent = v ? v.charAt(0).toUpperCase() : ''; if (!v) fv.innerHTML = ic('link'); fv.classList.toggle('on', !!v);
      var nm = t.form.name; if (v && !nm.value) nm.placeholder = v.replace(/^www\./, '').split('.')[0]; } });
  root.addEventListener('submit', function (e) { var fm = e.target.closest('[data-add]'); if (!fm) return; e.preventDefault(); if (!fm.name.value.trim() && fm.name.placeholder) fm.name.value = fm.name.placeholder;
    if (!fm.url.value.trim()) { cxmGo(fm, 1); fm.url.focus(); return; } var bt = fm.querySelector('[data-go]'); if (bt.disabled) return; bt.disabled = true; fm.querySelector('.cx-wait').classList.remove('hidden');
    var editId = fm.dataset.editId || '';
    var payload = editId ? { action: 'edit', id: editId, name: fm.name.value, url: fm.url.value, links: fm.links.value, note: fm.note.value } : { action: 'add', name: fm.name.value, url: fm.url.value, links: fm.links.value, note: fm.note.value };
    post(payload).then(function (j) { if (!after(j)) { cxmGo(fm, 2); bt.disabled = false; fm.querySelector('.cx-wait').classList.add('hidden'); return; } if (j && j.focus) { var c = root.querySelector('[data-cid="' + String(j.focus).replace('c', '') + '"]'); if (c) { c.classList.add('cx-new'); c.scrollIntoView({ block: 'center', behavior: 'smooth' }); } } })
      .catch(function () { cxmGo(fm, 2); bt.disabled = false; fm.querySelector('.cx-wait').classList.add('hidden'); toast(T.err, 'error'); }); });
  root.addEventListener('toggle', function (e) { if (e.target.matches && e.target.matches('[data-rules]')) ovOpen.rules = e.target.open; }, true);
  root.classList.toggle('cx-ro', !X.can);
  paint(); ovLoad();
  }
  boot();
  document.addEventListener('live:swapped', boot);
})();

/* الجوال: زر المساعد العائم يختفي أثناء التمرير لأسفل حتى لا يغطي البطاقات */
(function () { if (!document.getElementById('cx') || window.matchMedia('(min-width:1024px)').matches) return; var fab = document.querySelector('button.fixed.bottom-5.end-5.rounded-full'); if (!fab) return; var y = window.scrollY, tm; fab.style.transition = 'transform .2s,opacity .2s';
  window.addEventListener('scroll', function () { var n = window.scrollY, down = n > y + 6 && n > 120; if (down || n < y - 6) { fab.style.transform = down ? 'translateY(90px)' : ''; fab.style.opacity = down ? '0' : ''; } y = n; clearTimeout(tm); tm = setTimeout(function () { fab.style.transform = ''; fab.style.opacity = ''; }, 1400); }, { passive: true }); })();
