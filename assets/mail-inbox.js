/* «بريدي»: قائمة الوارد وفتح الرسالة في إطار معزول */
(function () {
  var W = document.getElementById('mi'); if (!W) return;
  var T = JSON.parse(document.getElementById('mi-t').textContent), L = W.querySelector('.mi-list'), N = W.querySelector('.mi-n'), D = W.querySelector('dialog'), K = W.querySelector('.mi-cmp'), F = K.querySelector('form'), E = F.querySelector('.mi-er'), GO = F.querySelector('footer .btn-primary'), H = D.querySelector('h2'), I = D.querySelector('.mi-in');
  var Q = W.querySelector('.mi-fl'), G = W.querySelector('.mi-g'), PV = W.querySelector('.mi-pv'), KY = W.querySelector('.mi-ky'), SP = document.querySelector('[data-mi-sp]'), WD = matchMedia('(min-width:1280px)'), NV = W.querySelector('.mb-nav'), opn = '', shown = 0, qd = '';
  // ما تستعمله ملفات البريد الأخرى (mail-list.js وما بعده)
  var MH = window.MI = { W: W, L: L, D: D, T: T, e: e, ic: ic, get: get, post: post, act: function (x, k, b) { return act(x, k, b); }, pr: function () { return pr; }, setp: setp, open: open, say: say, picking: function () { return pk; }, sc: function () { return SC(); }, PV: PV, box: function () { return box; }, att: function (i, a, d) { return att(i, a, d); }, tone: tone, ini: ini, face: face, split: function () { return side2(); }, find: function (v) { if (D.open) D.close(); Q.elements.q.value = v; find(); }, compose: function (o) { return compose(o); }, quick: function (o, t, go) { return quick(o, t, go); }, size: size, frame: frame, BF: function () { return BF; } };
  var r = 'all', box = W.dataset.box, seq = 0, oseq = 0, days = '';
  function e(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function get(q) {
    var u = new URL(W.dataset.u, location.href); q.box = q.box || box; for (var k in q) u.searchParams.set(k, q[k]);
    return fetch(u, { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(function (x) { return x.text(); }).then(function (t) { var j; try { j = JSON.parse(t); } catch (x) { throw new Error(T.err); } if (j.error) throw new Error(j.error); return j; }, function () { throw new Error(T.err); });
  }
  function fail(el, m, fn) { el.innerHTML = '<div class="ds-state" role="alert"><div class="ds-state-text">' + e(m) + '</div>' + (MH.hint ? MH.hint() : '') + '<button type="button" class="btn-ghost mt-3">' + e(T.retry) + '</button></div>'; el.querySelector('button').onclick = fn; }
  // كلمات البحث تُبرز بعد تهريب النص، فلا يصل من الرسالة أي وسم
  function hl(t) { t = String(t == null ? '' : t); if (!qd) return e(t); var w = qd.split(/\s+/).filter(function (x) { return x.length > 1; }).map(function (x) { return x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }); if (!w.length) return e(t); return t.split(new RegExp('(' + w.join('|') + ')', 'gi')).map(function (x, i) { return i % 2 ? '<mark>' + e(x) + '</mark>' : e(x); }).join(''); }
  var LC = document.documentElement.lang === 'en' ? 'en-GB' : 'ar-u-nu-latn', RT = window.Intl && Intl.RelativeTimeFormat ? new Intl.RelativeTimeFormat(LC, { numeric: 'always', style: 'short' }) : null, td = '', yd = '';
  function ago(m) { var s = Date.now() / 1000 - m.ts; if (!RT || s < 0 || s > 43200) return m.t; return s < 3600 ? RT.format(-Math.max(1, Math.round(s / 60)), 'minute') : RT.format(-Math.round(s / 3600), 'hour'); }
  function dayl(d) { if (d === td) return T.li.td; if (d === yd) return T.li.yd; var a = d.split('/'); if (a.length < 3) return d; try { return new Date(+a[2], a[1] - 1, +a[0]).toLocaleDateString(LC, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); } catch (x) { return d; } }
  function qa(a, i, l) { return '<button type="button" ' + a + ' title="' + e(l) + '" aria-label="' + e(l) + '">' + ic(i, 'w-4 h-4') + '</button>'; }
  // المورد أو الموزع: ممتلئ إن كان صاحب الرسالة، ومفرّغ باسمه إن كان داخلها. المفتاح يُظهر المفرّغ ولا يخفي رسائل
  function vp(v) { if (!v) return ''; return '<em class="mi-kd ' + (v.r === 'v' ? 'v' : 'd') + '" title="' + e(v.n) + '">' + e(T.sh2.vr[v.r]) + '</em>'; }
  MH.vin = function (l) { if (!l || !l.length) return ''; var X = T.sh2, v = l.some(function (x) { return x.r !== 'd'; }), d = l.some(function (x) { return x.r !== 'v'; }), k = v && d ? 'b' : v ? 'v' : 'd'; return '<em class="mi-kd vo ' + (k === 'd' ? 'd' : 'v') + '" title="' + e(l.map(function (x) { return x.n + ' (' + X.vw[x.h] + ')'; }).join(document.documentElement.lang === 'en' ? ', ' : '، ')) + '">' + e(X.vi[k]) + '<span>: <bdi>' + e(l[0].n) + '</bdi>' + (l.length > 1 ? ' <bdi>+' + (l.length - 1) + '</bdi>' : '') + '</span></em>'; };
  function row(m) {
    var h = '', g = T.mg && T.mg.on; if (pr.so !== 'from' && (qd || ff().b || ff().from || ff().to || r === 'week' || r === 'all') && m.d !== days) { days = m.d; h = '<h3 class="mi-day">' + e(dayl(m.d)) + '</h3>'; }
    return h + '<div class="mi-row' + (m.u ? ' un' : '') + (m.id === opn ? '" aria-current="true' : '') + '" data-kd="' + m.k + '" data-cl="' + (m.cl || m.k === 'c' ? 1 : '') + '" data-kr="' + (m.vd ? (m.vd.w === 's' ? (m.vd.r === 'v' ? 'v' : 'd') : '') : m.k === 'c' ? 'c' : '') + '"' + (m.vd && m.vd.w === 's' ? ' data-kl="' + e(T.sh2.vr[m.vd.r]) + '"' : '') + ' data-ck="' + m.ck + '" data-ts="' + m.ts + '" data-nm="' + e(m.f.n) + '" data-em="' + e(m.f.e) + '" data-id="' + e(m.id) + '"' + (m.z ? ' data-z' : '') + '><button type="button" class="mi-rb"><i class="mi-av" data-c="' + tone(m.f.e || m.f.n) + '" aria-hidden="true">' + e(ini(m.f.n)) + face(m.f.e, m.lg) + '</i><span class="mi-top">' + (m.u ? '<i class="mi-dot"><span class="sr-only">' + e(T.unread) + '</span></i>' : '') + '<b dir="auto">' + (m.to ? e(T.toh).replace('%s', function () { return hl(m.f.n); }) : hl(m.f.n)) + '</b>' + (m.dr ? '<em class="mi-kd">' + e(T.dr) + '</em>' : '') + (m.k === 'c' || m.cl ? '<em class="mi-kd c">' + e(T.kd.c) + '</em>' : '') + vp(m.vd) + MH.vin(m.vi) + (m.a ? '<span class="mi-clip" title="' + e(T.att) + '"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 11-9.2 9.2a6 6 0 0 1-8.500-8.500L12.600 2.500a4 4 0 0 1 5.700 5.700l-9.200 9.200a2 2 0 0 1-2.900-2.900l8.500-8.500"/></svg><span class="sr-only">' + e(T.att) + '</span></span>' : '') + '<time title="' + e(m.d + ' ' + m.t) + '">' + e(ago(m)) + '</time></span><span class="mi-s" dir="auto">' + hl(m.s || T.nosub) + '</span><span class="mi-p" dir="auto">' + hl(m.p) + '</span>' + (m.as ? '<span class="mi-a mi-as">' + e(m.as.me ? T.mk.tome : T.mk.to.replace('%s', function () { return m.as.n; })) + '</span>' : '') + (m.z ? '<span class="mi-a">' + e(T.mk.until.replace('%s', m.z)) + '</span>' : '') + (MH.chips ? MH.chips(m) : '') + (m.nc ? '<span class="mi-a" data-nc="' + m.ck + '">' + e(T.nn.replace('%s', m.nc)) + '</span>' : '') + '</button><button type="button" class="mi-cn" hidden aria-expanded="false"></button><span class="mi-qa">' + (g ? qa('data-q="' + (m.u ? 'read' : 'unread') + '"', 'mail', m.u ? T.mg.rd : T.mg.un) + (ff().fo === 'archive' ? '' : qa('data-q="arch"', 'folder', T.li.ar)) + (ff().fo === 'deleteditems' ? '' : qa('data-q="del"', 'trash', T.mg.rm)) : '') + (m.ck && !m.dr ? qa('data-q="snooze"', 'clock', T.mk.snooze) + (T.sh ? qa('data-q="assign"', 'user', T.mk.assign) : '') : '') + '</span></div>';
  }
  function flat(m) { days = m.d; return row(m); }
  // قائمة رسائل علامة واحدة: مثبتة أو تسمية أو حالة
  MH.tview = function (v, b) {
    keep0(); fv = 't:' + v; press(b); lay(); var s = ++seq; N.textContent = ''; L.setAttribute('aria-busy', 'true'); L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>';
    get({ ajax: 'tagged', v: v }).then(function (j) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); N.textContent = T.count.replace('%s', j.items.length); L.innerHTML = (j.items.length ? j.items.map(flat).join('') : '<div class="ds-state"><div class="ds-state-text">' + e(T.tg.none) + '</div></div>') + (j.gone || j.more ? '<p class="mf-h mf-e">' + e(j.more ? T.tg.more : T.tg.gone.replace('%s', j.gone)) + '</p>' : ''); }).catch(function (x) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); fail(L, x.message, function () { MH.tview(v, b); }); });
  };
  MH.views = {}; MH.view = function (v, b) { keep0(); fv = v; press(b); lay(); ++seq; N.textContent = ''; }; MH.fail = fail; MH.kind = function (n) { return kind(n); }; MH.down = function (u, n) { down(u, n); };
  MH.reload = function () { stash = {}; if (MH.views[fv]) return MH.views[fv](W.querySelector('[data-f="' + fv + '"]')); if (fv.slice(0, 2) === 't:') { var k = fv.slice(2), b = W.querySelector('[data-f="' + fv + '"]'); if (b) return MH.tview(k, b); } if (!fv) load(0); }; MH.fv = function () { return fv; }; MH.byid = byid; MH.sel = function () { return all(selN()); }; MH.ubar = ubar; MH.dlg = function (h, x) { mgDlg(h, x); return [TM, TF]; }; MH.seld = function () { selOff(); }; MH.last = function () { return qd; }; MH.stale = function () { stash = {}; };
  // تفضيلات العرض على هذا الجهاز
  var pr = { dn: 'cozy', ln: '1', so: 'new', gr: '1', ac: 'green', bg: 'none', hc: '0', mo: '1', kc: '1' }; try { var p0 = JSON.parse(localStorage.getItem('mi_view') || '{}'); Object.keys(pr).forEach(function (k) { if (typeof p0[k] === 'string') pr[k] = p0[k]; }); } catch (x) {}
  function look() { W.dataset.dn = pr.dn; W.dataset.ln = pr.ln; ['ac', 'bg', 'hc', 'mo', 'kc'].forEach(function (k) { W.dataset[k] = pr[k]; }); } look();
  function setp(k, v) { pr[k] = v; try { localStorage.setItem('mi_view', JSON.stringify(pr)); } catch (x) {} look(); if (k === 'so' || k === 'gr') { stash = {}; if (!fv) load(0); } }
  // المحادثة صف واحد: أحدث رسالة، وبقية رسائلها المحمّلة خلفها
  function gron() { return pr.gr === '1' && pr.so !== 'old' && !qd && !ff().b && ff().fo !== 'drafts'; }
  function kids(x) { var o = [], y = x.nextElementSibling; while (y && y.dataset.kid === x.dataset.id) { o.push(y); y = y.nextElementSibling; } return o; }
  function all(l) { var o = []; l.forEach(function (x) { o.push(x); if (!x.classList.contains('ex')) kids(x).forEach(function (y) { o.push(y); }); }); return o; }
  function group() {
    if (pr.so === 'from') { var a = [].slice.call(L.querySelectorAll('.mi-row')); a.sort(function (x, y) { return x.dataset.nm.localeCompare(y.dataset.nm, LC) || y.dataset.ts - x.dataset.ts; }); var mo = L.querySelector('.mi-more'); a.forEach(function (x) { L.insertBefore(x, mo); }); }
    var h = {}, on = gron(); L.querySelectorAll('.mi-row').forEach(function (x) { var k = x.dataset.ck, p = h[k]; if (!on || !k || !p) { delete x.dataset.kid; if (k) h[k] = { x: x, l: x, n: 1, u: x.classList.contains('un') }; return; } x.dataset.kid = p.x.dataset.id; p.l.after(x); p.l = x; p.n++; p.u = p.u || x.classList.contains('un'); });
    Object.keys(h).forEach(function (k) { var p = h[k], c = p.x.querySelector('.mi-cn'); c.hidden = p.n < 2; c.textContent = p.n; c.title = T.li.th.replace('%s', p.n); c.setAttribute('aria-label', c.title); p.x.classList.toggle('mu', p.n > 1); p.x.classList.toggle('ku', p.u); });
  }
  function ini(n) { var p = String(n || '').replace(/[^\p{L}\p{N}\s]/gu, ' ').trim().split(/\s+/); return ((p[0] || '؟').charAt(0) + (/^[\x00-\x7f]/.test(p[0] || '') && p[1] ? p[1].charAt(0) : '')).toUpperCase(); }
  // صورة الزميل من Microsoft فوق شعار شركته. ما لا يصل منها يُزال فتبقى الأحرف
  function dmn(a) { return String(a || '').toLowerCase().split('@')[1] || ''; }
  function face(a, lg) { return (lg ? '<img src="' + e(lg) + '" alt="" loading="lazy">' : '') + (T.pho && dmn(a) === T.pho.d ? '<img class="ph" src="' + e(T.pho.u + (T.pho.u.indexOf('?') < 0 ? '?' : '&') + 'ajax=photo&e=' + encodeURIComponent(a)) + '" alt="" loading="lazy">' : ''); }
  W.addEventListener('error', function (ev) { if (ev.target.matches && ev.target.matches('.mi-av img')) ev.target.remove(); }, true);
  function tone(s) { var h = 0; s = String(s || '').toLowerCase(); for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) >>> 0; return h % 6; }
  function ff() { var x = Q.elements; return { fo: x.fo.value, from: x.from.value, to: x.to.value, u: x.u.checked ? 1 : 0, a: x.a.checked ? 1 : 0, c: x.c.checked ? 1 : 0, b: x.b.checked ? 1 : 0 }; }
  // تقسيم الشاشة: الرسالة بجانب القائمة على الشاشات العريضة، وفي نافذة على غيرها
  var sp = true; try { sp = localStorage.getItem('mi_split') !== '0'; } catch (x) {}
  var popF = false; function side2() { return sp && WD.matches && !fv && !popF; }
  MH.can = function () { return sp && WD.matches && !fv; }; MH.popped = function () { return popF; };
  // الرسالة في نافذة فوق القائمة، ثم رجوعها إلى جانبها
  MH.pop = function (id, on) { var w = D.open; if (w) { popF = false; D.close(); } setTimeout(function () { popF = on && MH.can(); lay(); open(id); }, w ? 60 : 0); /* حدث الإغلاق يصل متأخرًا */ };
  D.addEventListener('close', function () { if (popF) { popF = false; lay(); } });
  MH.fget = function () { return fd ? Promise.resolve(fd) : get({ ajax: 'follow' }).then(function (j) { fd = j; return j; }); };
  function lay() { var on = side2(); if (G.classList.contains('on') !== on && D.open) D.close(); G.classList.toggle('on', on); SP.setAttribute('aria-pressed', sp ? 'true' : 'false'); SP.title = T.spl[sp ? 1 : 0]; }
  SP.onclick = function () { sp = !sp; try { localStorage.setItem('mi_split', sp ? '1' : '0'); } catch (x) {} var id = D.open ? opn : ''; lay(); if (id) setTimeout(function () { open(id); }, 60); /* حدث الإغلاق يصل متأخرًا ويمحو المحتوى */ };
  function here(id) { opn = id; L.querySelectorAll('.mi-row').forEach(function (x) { if (x.dataset.id === id) x.setAttribute('aria-current', 'true'); else x.removeAttribute('aria-current'); }); }
  MH.goF = function (k) { var b = W.querySelector('[data-f="' + k + '"]'); if (b) b.click(); }; MH.picks = function () { return picks(); }; MH.pre = function (o) { return compose(o); }; MH.repaint = function () { paint(); };
  function press(b) { selOff(); if (D.open) D.close(); nav(); W.querySelectorAll('[data-r],[data-f],[data-my],.mb-g [data-la]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
  // متابعات: مراجعة واحدة لكل القوائم
  var fv = '', fd = null;
  function follow() {
    keep0(); lay(); var s = ++seq; N.textContent = ''; L.setAttribute('aria-busy', 'true');
    if (fd) return paint();
    L.innerHTML = '<p class="mf-h" role="status">' + e(T.fl) + '</p><div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>';
    get({ ajax: 'follow' }).then(function (j) { fd = j; if (s === seq) paint(); }).catch(function (x) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); fail(L, x.message, follow); });
  }
  function paint() {
    if (MH.fpaint && MH.fpaint(fv, fd)) return;
    var H = { quote: [T.fq, T.fq0], gone: [T.fv, T.fv0], miss: [T.fm1, T.fm0], due: [T.fd1, T.fd0], offer: [T.co1, T.co0] }[fv], l = fd[fv], n = fd.n[fv]; L.setAttribute('aria-busy', 'false'); N.textContent = T.fn.replace('%s', n);
    L.innerHTML = (l.length ? '<p class="mf-h">' + e(H[0]) + (n > l.length ? ' ' + e(T.f100) : '') + '</p>' : '<div class="ds-state"><div class="ds-state-text">' + e(H[1]) + '</div></div>') + l.map(function (x, i) {
      return '<article class="mf" data-i="' + i + '"><div class="mi-top">' + (fv === 'offer' ? '<input type="checkbox" data-c aria-label="' + e(T.cp.replace('%s', function () { return x.n; })) + '">' : '') + '<b dir="auto">' + e(x.n) + '</b>' + (x.more > 0 ? '<small>' + e(T.fm.replace('%s', x.more)) + '</small>' : '') + (x.lead ? '<a class="mi-a" href="' + e(x.lead.u) + '"><bdi>' + e(T.fc.replace('%s', function () { return x.lead.n; })) + '</bdi></a>' : '') + '<time' + (x.hot ? ' class="mf-hot"' : '') + '>' + e(x.ago) + '</time></div><span class="mi-s" dir="auto">' + e(x.s) + '</span><span class="mi-p"><bdi dir="ltr">' + e(x.e) + '</bdi> · ' + e(x.x) + '</span><div class="mi-ln">' + (x.pre ? '<button type="button" class="btn-primary" data-w>' + e(fv === 'miss' ? T.fr : T.fw) + '</button>' : '') + (x.id ? '<button type="button" class="btn-ghost" data-o>' + e(T.fo) + '</button>' : '') + '<button type="button" class="btn-ghost" data-s>' + e(T.fs) + '</button></div></article>'; }).join('') + '<p class="mf-h mf-e">' + e(fd.foot) + '</p>';
    if (fv === 'gone' && fd.aud.length) L.insertAdjacentHTML('afterbegin', '<div class="mf-c"><button type="button" class="btn-ghost" data-au>' + e(T.au.replace('%s', fd.aud.length)) + '</button></div>');
    if (fv === 'offer' && l.length) { L.insertAdjacentHTML('afterbegin', '<div class="mf-c"><div class="mi-ln"><button type="button" class="btn-primary" data-k disabled>' + e(T.cb) + '</button><span role="status"></span></div><div class="mf-r" tabindex="-1"></div></div>'); picks(); } if (MH.fdone) MH.fdone(fv, fd);
  }
  // مقارنة عروض الموردين المحددة
  function picks() { var n = L.querySelectorAll('.mf:not(.off) [data-c]:checked').length, k = L.querySelector('[data-k]'); if (!k) return n; k.disabled = n < 2 || n > 8 || k.dataset.busy === '1'; L.querySelector('.mf-c [role=status]').textContent = T.cs.replace('%s', n); return n; }
  L.addEventListener('change', function (ev) { if (ev.target.matches('[data-c]')) picks(); });
  function compare(k) {
    var R = L.querySelector('.mf-r'), ids = [].map.call(L.querySelectorAll('.mf:not(.off) [data-c]:checked'), function (c) { return fd.offer[+c.closest('.mf').dataset.i].id; }); k.dataset.busy = '1'; k.disabled = true; R.innerHTML = '<p role="status">' + e(T.cl) + '</p><div class="mi-sk"></div>';
    post({ action: 'cmp', ids: JSON.stringify(ids) }).then(function (j) { if (!R.isConnected) return; k.dataset.busy = ''; picks(); if (!j.ok) { R.innerHTML = '<p class="mi-er" role="alert">' + e(j.error || T.err) + '</p>'; return; }
      var H = T.ch, no = '<span class="mi-mu">' + e(T.cno) + '</span>';
      if (MH.cmp) { R.innerHTML = MH.cmp(j) + '<p class="mi-mu">' + (j.mix ? e(T.cmx) + ' ' : '') + e(T.cnt) + '</p>'; return R.focus(); } R.innerHTML = '<table><thead><tr>' + H.map(function (h) { return '<th scope="col">' + e(h) + '</th>'; }).join('') + '</tr></thead><tbody>' + j.rows.map(function (x) { return '<tr><td data-l="' + e(H[0]) + '"><b dir="auto">' + e(x.n) + '</b></td><td data-l="' + e(H[1]) + '">' + (x.amt ? '<b><bdi dir="ltr">' + e(x.amt) + '</bdi></b>' + (x.low ? ' <span class="badge">' + e(T.clo) + '</span>' : '') : '<span class="mi-mu">' + e(x.why) + '</span>') + '</td><td data-l="' + e(H[2]) + '">' + (x.lead ? '<bdi>' + e(x.lead) + '</bdi>' + (x.fast ? ' <span class="badge">' + e(T.cfa) + '</span>' : '') : no) + '</td><td data-l="' + e(H[3]) + '">' + (x.valid ? '<bdi>' + e(x.valid) + '</bdi>' : no) + '</td><td data-l="' + e(H[4]) + '"><button type="button" class="btn-ghost" data-co="' + e(x.id) + '"><bdi>' + e(x.file || T.fo) + '</bdi></button></td></tr>'; }).join('') + '</tbody></table><p class="mi-mu">' + (j.mix ? e(T.cmx) + ' ' : '') + e(T.cnt) + '</p>'; R.focus(); });
  }
  L.addEventListener('click', function (ev) {
    var kb = ev.target.closest('[data-k]'), cob = ev.target.closest('[data-co]'); if (ev.target.closest('.mf-x')) return; if (kb) return compare(kb); if (ev.target.closest('[data-au]')) { var q = T.auq.replace('%s', fd.aud.length), go = fd.aud.join('\n'); return void (window.fxAsk ? fxAsk(q, { ok: T.auo }) : Promise.resolve(confirm(q))).then(function (ok) { if (!ok) return; try { sessionStorage.setItem('mail_aud', T.ws + '|' + go); } catch (x) { return say(T.err, 'error'); } location.href = T.auu; }); } if (cob) return open(cob.dataset.co);
    var a = ev.target.closest('.mf'), b = ev.target.closest('button'); if (!a || !b || fv === 'mine' || fv === 'later') return; /* أزرار «متابعتي» لها أوامرها */ var x = fd[fv][+a.dataset.i], v = fv;
    if (b.matches('[data-w]')) return compose({ pre: x.pre }); if (b.matches('[data-o]')) return open(x.id);
    var on = b.matches('[data-s]'); b.disabled = true;
    post({ action: 'skip', k: x.k, on: on ? 1 : 0 }).then(function (j) { b.disabled = false; if (!j.ok) { if (window.fxToast) fxToast(j.error || T.err, 'error'); return; } fd.n[v] += on ? -1 : 1; if (fv === v) N.textContent = T.fn.replace('%s', fd.n[v]); if (!on) { a.classList.remove('off'); a.querySelector('.mf-u').remove(); a.querySelector('[data-s]').focus(); picks(); return; } a.classList.add('off'); a.insertAdjacentHTML('beforeend', '<div class="mi-ln mf-u" role="status"><span>' + e(T.fu) + '</span><button type="button" class="btn-ghost" data-z>' + e(T.fun) + '</button></div>'); a.querySelector('[data-z]').focus(); picks(); });
  });
  W.querySelectorAll('[data-f]').forEach(function (b) { b.onclick = function () { fv = b.dataset.f; press(b); follow(); }; });
  // العملاء يُميَّزون بعد التحميل، فتصفيتهم على ما هو معروض
  function only() { var c = ff().c, n = 0, o = L.querySelector('.mi-nc'); if (o) o.remove(); group(); L.querySelectorAll('.mi-row').forEach(function (x) { x.hidden = (!!c && !x.dataset.cl) || ('z' in x.dataset && !qd && ff().fo === 'inbox'); var hd = x.dataset.kid && [].filter.call(L.querySelectorAll('.ex'), function (y) { return y.dataset.id === x.dataset.kid; })[0]; if (x.dataset.kid && !hd) x.hidden = true; if (!x.hidden) n++; }); L.querySelectorAll('.mi-day').forEach(function (d) { var y = d.nextElementSibling, any = false; while (y && y.matches('.mi-row')) { if (!y.hidden) any = true; y = y.nextElementSibling; } d.hidden = !any; }); if (c && !n && shown) L.insertAdjacentHTML('afterbegin', '<div class="ds-state mi-nc"><div class="ds-state-text">' + e(T.nocu) + '</div></div>'); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function nav() { if (MH.nav) MH.nav(fv, Q.elements.fo.value, qd); NV.querySelectorAll('[data-fo]').forEach(function (x) { if (!fv && x.dataset.fo === Q.elements.fo.value) x.setAttribute('aria-current', 'true'); else x.removeAttribute('aria-current'); }); }
  NV.addEventListener('click', function (ev) { var b = ev.target.closest('[data-fo]'); if (!b) return; Q.elements.fo.value = b.dataset.fo; if (D.open) D.close(); fv = ''; again(0, 1); }); MH.again = function () { again(); };
  function mark2() { nav(); var f = ff(), n = (f.from ? 1 : 0) + (f.to ? 1 : 0) + f.u + f.a + f.c + f.b + (r !== 'all' && !qd ? 1 : 0), b = Q.querySelector('[data-ft] b'); b.textContent = n; b.hidden = !n; var lock = !!(qd || f.b || f.from || f.to); W.querySelectorAll('[data-r]').forEach(function (x) { x.setAttribute('aria-pressed', !fv && !lock && x.dataset.r === r ? 'true' : 'false'); }); if (MH.marked) MH.marked(); }
  function again(sk, back) { fv = ''; selOff(); W.querySelectorAll('[data-f],[data-my],.mb-g [data-la]').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); }); load(sk || 0, back); }
  function find() { var v = Q.elements.q.value.trim(), o = Q.querySelector('[data-any]'); if (!!v !== !!qd) { o.hidden = o.disabled = !v; if (!v) Q.elements.fo.value = 'inbox'; } if (v && v !== qd) Q.elements.fo.value = 'any'; NV.querySelector('[data-fo=any]').hidden = !v; qd = v; again(); }
  Q.addEventListener('submit', function (ev) { ev.preventDefault(); ev.stopPropagation(); find(); });
  Q.elements.q.addEventListener('search', function () { if (!Q.elements.q.value && qd) find(); });
  Q.addEventListener('change', function (ev) { var n = ev.target.name; if (n === 'c' && !fv) { mark2(); return only(); } if (n && n !== 'q') again(); });
  Q.querySelector('[data-ft]').onclick = function () { var p = Q.querySelector('.mi-ft'); p.hidden = !p.hidden; this.setAttribute('aria-expanded', p.hidden ? 'false' : 'true'); };
  var rk = false; Q.querySelector('[data-fx]').onclick = function () { var x = Q.elements; if (!rk) r = 'all'; x.from.value = x.to.value = ''; x.u.checked = x.a.checked = x.c.checked = x.b.checked = false; ['from', 'to'].forEach(function (k) { x[k].dispatchEvent(new Event('input', { bubbles: true })); }); again(); };
  // الرجوع إلى قائمة فُتحت قبل قليل يعيدها كما كانت، بموضع التمرير نفسه
  var stash = {}, ck0 = '', nx = '', gone = 0, tot = null, SC = function () { return L.scrollHeight > L.clientHeight + 4 && getComputedStyle(L).overflowY !== 'visible' ? L : document.scrollingElement; };
  function key() { var f = ff(); return [r, qd, f.fo, f.from, f.to, f.u, f.a, f.b, MH.tb || ''].join('|'); }
  function keep0() { if (ck0 && shown && !L.querySelector('.ds-state')) { var b = document.createDocumentFragment(), y = SC().scrollTop; while (L.firstChild) b.appendChild(L.firstChild); stash[ck0] = { b: b, y: y, nx: nx, shown: shown, days: days, tot: tot, gone: gone, at: Date.now() }; } ck0 = ''; }
  function count() { N.textContent = tot === null ? T.loaded.replace('%s', Math.max(0, shown - gone)) : T.count.replace('%s', Math.max(0, tot - gone)); }
  function more() { var o = L.querySelector('.mi-more'); if (o) o.remove(); if (!nx) return; L.insertAdjacentHTML('beforeend', '<div class="mi-more"><button type="button" class="btn-ghost">' + e(T.more) + '</button></div>'); L.querySelector('.mi-more button').onclick = function () { if (this.disabled) return; this.disabled = true; this.textContent = T.li.lo; load(nx[0] === 't' ? nx : String(Math.max(0, nx - gone))); }; if (MH.more) MH.more(L.querySelector('.mi-more')); }
  function load(skip, back) {
    var kk = key(); if (!skip && kk !== ck0) keep0(); var st = !skip && back && stash[kk]; lay(); mark2(); var s = ++seq, f = ff(); if (!skip) { ck0 = ''; gone = 0; }
    if (st && Date.now() - st.at < 120000) { delete stash[kk]; L.innerHTML = ''; L.appendChild(st.b); nx = st.nx; shown = st.shown; days = st.days; tot = st.tot; gone = st.gone; ck0 = kk; L.setAttribute('aria-busy', 'false'); here(opn); count(); more(); only(); SC().scrollTop = st.y; return; }
    L.setAttribute('aria-busy', 'true');
    if (!skip) { days = ''; shown = 0; N.textContent = ''; L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; }
    get({ ajax: 'list', r: r, skip: skip || 0, q: qd, fo: f.fo, from: f.from, to: f.to, u: f.u, a: f.a, b: f.b, so: pr.so === 'old' ? 'old' : '', tb: MH.tb && !qd && f.fo === 'inbox' ? MH.tb : '' }).then(function (j) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false'); if (!skip) L.innerHTML = ''; else { var o = L.querySelector('.mi-more'); if (o) o.remove(); }
      shown += j.items.length; tot = j.total === null ? null : j.total + gone; td = j.td; yd = j.yd; ck0 = kk; count();
      if (!shown) { L.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + e(qd || f.from || f.to || f.u || f.a || f.b || f.fo !== 'inbox' ? T.none2 : T.none) + '</div></div>'; if (MH.empty) MH.empty(qd, f); if (!j.next) return; }
      j.items.forEach(function (x) { if (x.f.e) seen[x.f.e.toLowerCase()] = x.f.n; });
      if (!skip && j.pins && j.pins.length) { var pk0 = {}; j.pins.forEach(function (x) { pk0[x.id] = 1; }); L.insertAdjacentHTML('beforeend', '<h3 class="mi-day mi-pd">' + e(T.tg.pins) + '</h3>' + j.pins.map(flat).join('') + '<h3 class="mi-day">' + e(T.tg.rest) + '</h3>'); days = ''; j.items = j.items.filter(function (x) { return !pk0[x.id]; }); }
      L.insertAdjacentHTML('beforeend', j.items.map(row).join(''));
      nx = j.next || ''; more();
      only(); if (MH.listed) MH.listed(j, skip, f, qd);
    }).catch(function (x) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false');
      var o = L.querySelector('.mi-more'); fail(skip && o ? o : L, x.message, function () { load(skip); });
    });
  }
  function ppl(l, a) { var n = a.length, sep = T.rd.to === 'إلى' ? '، ' : ', ', b = function (x) { return '<bdi title="' + e(x.e) + '">' + e(x.n) + '</bdi>'; }; return n ? '<p class="mr-to"><span>' + e(l) + ':</span> ' + a.slice(0, n > 5 ? 4 : 5).map(b).join(sep) + (n > 5 ? '<span hidden>' + sep + a.slice(4).map(b).join(sep) + '</span> <button type="button" data-mr>' + e(T.rd.more.replace('%s', n - 4)) + '</button>' : '') + '</p>' : ''; }
  // نوع الملف على بطاقة المرفق
  function kind(n) { var x = (/\.([a-z0-9]{1,5})$/i.exec(n) || [])[1] || ''; x = x.toLowerCase(); return [x.toUpperCase().slice(0, 4) || '•', /^pdf$/.test(x) ? 'r' : /^(xlsx?|csv)$/.test(x) ? 'g' : /^(docx?|rtf|txt)$/.test(x) ? 'b' : /^pptx?$/.test(x) ? 'o' : /^(png|jpe?g|gif|webp|svg|bmp)$/.test(x) ? 'v' : 'n']; }
  function size(k) { return k >= 1024 ? (k / 1024).toFixed(1) + ' MB' : k + ' KB'; }
  // المرفق يُجلب ثم يُعرض هنا: الصور وPDF والنصوص فقط
  var pu = '', pn = '', ps = 0;
  function att(id, a, dl) {
    var s = ++ps, u = new URL(W.dataset.u, location.href), P = PV.querySelector('.mi-pb'); u.searchParams.set('ajax', 'att'); u.searchParams.set('box', box); u.searchParams.set('id', id); u.searchParams.set('aid', a.i);
    if (!dl) { PV.querySelector('h2').textContent = a.n; PV.querySelector('[data-pd]').hidden = true; P.innerHTML = '<p class="mi-mu" role="status">' + e(T.pvl) + '</p>'; if (!PV.open) PV.showModal(); }
    return fetch(u, { cache: 'no-store' }).then(function (x) { if (/json/.test(x.headers.get('content-type') || '')) return x.json().then(function (j) { throw new Error(j.error || T.err); }); if (!x.ok) throw new Error(T.err); return x.blob(); }, function () { throw new Error(T.err); }).then(function (b) {
      if (dl) return down(URL.createObjectURL(b), a.n); if (s !== ps || !PV.open) return; free(); pu = URL.createObjectURL(b); pn = a.n; PV.querySelector('[data-pd]').hidden = false;
      if (/^image\//.test(b.type)) { P.innerHTML = '<img alt="">'; P.firstChild.src = pu; P.firstChild.alt = a.n; } else if (/pdf/.test(b.type)) { P.innerHTML = '<iframe></iframe>'; P.firstChild.title = a.n; P.firstChild.src = pu; } else if (/^text\//.test(b.type)) b.slice(0, 400000).text().then(function (t) { if (s === ps) { P.innerHTML = '<pre dir="auto"></pre>'; P.firstChild.textContent = t; } }); else { PV.close(); down(URL.createObjectURL(b), a.n); }
    }).catch(function (x) { if (dl) say(x.message, 'error'); else if (s === ps) P.innerHTML = '<p class="mi-er" role="alert">' + e(x.message) + '</p>'; });
  }
  function down(u, n) { var l = document.createElement('a'); l.href = u; l.download = n; document.body.appendChild(l); l.click(); l.remove(); setTimeout(function () { if (u !== pu) URL.revokeObjectURL(u); }, 60000); }
  function free() { if (pu) URL.revokeObjectURL(pu); pu = ''; }
  PV.querySelector('[data-pd]').onclick = function () { if (pu) down(pu, pn); };
  PV.addEventListener('close', function () { ps++; free(); PV.querySelector('.mi-pb').innerHTML = ''; });
  [PV, KY].forEach(function (d) { d.querySelector('[data-x]').onclick = function () { d.close(); }; d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); }); });
  // بقية رسائل المحادثة، كل رسالة تُفتح في مكانها
  function thread(id, cv, s) {
    if (!cv) return; get({ ajax: 'thread', id: id, cv: cv }).then(function (j) {
      if (s !== oseq || !D.open || !j.items.length) return; var b = document.createElement('section'); b.className = 'mi-th'; b.innerHTML = '<h3>' + e(T.th.replace('%s', j.items.length)) + '</h3>' + (T.ths ? '<div class="mi-ln"><button type="button" class="btn-ghost" data-sm>' + e(T.ths) + '</button><p class="mi-mu">' + e(T.thn) + '</p></div><div class="mi-sm" aria-live="polite"></div>' : '') + j.items.map(function (x, i) { return '<details data-i="' + i + '"><summary><b dir="auto">' + e(x.n) + '</b><time><bdi dir="ltr">' + e(x.d) + '</bdi></time><span dir="auto">' + e(x.p) + '</span></summary><div></div></details>'; }).join(''); (I.querySelector('.mr-m') || I).appendChild(b);
      var sm = b.querySelector('[data-sm]'); if (sm) sm.onclick = function () { var o = b.querySelector('.mi-sm'); sm.disabled = true; o.innerHTML = '<div class="mi-sk"></div>'; post({ action: 'ai', op: 'sum', cv: cv }).then(function (r) { if (!o.isConnected) return; sm.disabled = false; o.innerHTML = r.ok ? '<ol>' + r.lines.map(function (l) { return '<li dir="auto">' + e(l) + '</li>'; }).join('') + '</ol>' + (r.by ? '<p class="mi-mu">' + e(r.by) + '</p>' : '') : '<p class="mi-er" role="alert">' + e(r.error || T.err) + '</p>'; }); };
      b.querySelectorAll('details').forEach(function (d) { d.addEventListener('toggle', function () { if (!d.open || d.dataset.ok) return; d.dataset.ok = '1'; var o = d.querySelector('div'); (function go() { o.innerHTML = '<div class="mi-sk"></div>'; get({ ajax: 'open', id: j.items[+d.dataset.i].id }).then(function (m) { if (!d.isConnected) return; o.innerHTML = BF; frame(m.b, false, o.firstChild, j.items[+d.dataset.i].id); }).catch(function (x) { if (d.isConnected) fail(o, x.message, go); }); })(); }); });
    }).catch(function () {});
  }
  // allow-same-origin بلا allow-scripts: لا يعمل أي سكربت، ونقرأ ارتفاع النص فقط ليظهر كاملًا بلا شريط تمرير داخلي
  var BF = '<iframe class="mr-f" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" aria-label="' + e(T.body) + '"></iframe>', cids = {};
  function frame(b, img, f, id) {
    // بلا سكربتات ولا اتصال بالخارج، والروابط تفتح في تبويب جديد
    var d = new DOMParser().parseFromString(b, 'text/html');
    d.querySelectorAll('script,iframe,object,embed,form,meta,base,link,frame,template,noscript').forEach(function (x) { x.remove(); });
    d.querySelectorAll('*').forEach(function (x) { [].slice.call(x.attributes).forEach(function (a) { var n = a.name.toLowerCase(); if (/^on/.test(n) || n === 'srcdoc' || n === 'target' || n === 'ping' || /^(xlink:)?href$/.test(n) && !/^\s*(https?:|mailto:|tel:|#)/i.test(a.value)) x.removeAttribute(a.name); }); });
    d.querySelectorAll('img').forEach(function (x) { var u = x.getAttribute('src') || ''; if (/^\s*cid:/i.test(u)) { x.setAttribute('data-cid', u.trim().slice(4)); x.removeAttribute('src'); } });
    d.head.insertAdjacentHTML('afterbegin', '<meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:' + (img ? ' https:' : '') + '"><meta name="referrer" content="no-referrer"><base target="_blank"><style>body{font:15px/1.65 system-ui,sans-serif;color:#111}</style>');
    d.head.insertAdjacentHTML('beforeend', '<style>html,body{height:auto!important;min-height:0!important}html{overflow-y:hidden;background:#fff}body{margin:0!important;padding:4px 2px 14px!important;overflow-wrap:anywhere}img{max-width:100%;height:auto}img[data-cid]{visibility:hidden}</style>');
    if (!d.documentElement.dir && !d.body.dir) { var tx0 = d.body.textContent.slice(0, 6000), ar0 = (tx0.match(/[\u0600-\u06ff]/g) || []).length, la0 = (tx0.match(/[a-z]/gi) || []).length; d.documentElement.dir = ar0 + la0 < 4 ? 'auto' : ar0 > la0 * .6 ? 'rtl' : 'ltr'; }
    if (MH.body) MH.body(d);
    f.onload = function () {
      var c = f.contentDocument; if (!c || !c.body) return; var n = 0, h = 0;
      function fit() { if (!f.isConnected || n > 40) return; var y = Math.ceil(Math.max(c.body.scrollHeight, c.body.getBoundingClientRect().height)) + (c.documentElement.scrollWidth > c.documentElement.clientWidth ? 18 : 2); if (Math.abs(y - h) > 2) { n++; h = y; f.style.height = Math.max(60, Math.min(y, 30000)) + 'px'; } }
      if (MH.framed) MH.framed(c, function () { n = 0; h = 0; fit(); }); fit(); if (window.ResizeObserver) new ResizeObserver(fit).observe(c.body); c.querySelectorAll('img').forEach(function (i) { i.addEventListener('load', fit); });
      var l = [].slice.call(c.querySelectorAll('img[data-cid]')); if (!l.length || !id) return;
      (cids[id] = cids[id] || get({ ajax: 'cid', id: id }).catch(function () { delete cids[id]; return { c: {} }; })).then(function (j) { l.forEach(function (i) { var k = i.dataset.cid; try { k = decodeURIComponent(k); } catch (x) {} var u = j.c[k]; if (u) { i.src = u; i.removeAttribute('data-cid'); } else if (i.alt) i.replaceWith(c.createTextNode(i.alt)); else i.remove(); }); fit(); });
    };
    f.srcdoc = '<!doctype html>' + d.documentElement.outerHTML;
  }
  function open(id) {
    var s = ++oseq, B = D.querySelector('.mr-t'); H.textContent = ''; B.innerHTML = ''; cids = {}; nav2(id); I.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div>'; var foc = document.activeElement; if (!D.open) { if (side2()) { D.show(); if (foc && L.contains(foc)) foc.focus({ preventScroll: true }); } else D.showModal(); } D.scrollTop = 0; here(id);
    (MH.take && MH.take(id) || get({ ajax: 'open', id: id })).then(function (m) {
      if (s !== oseq || !D.open) return; H.textContent = m.s || T.nosub; H.dir = 'auto';
      var ext = /\bsrcset\s*=|(<img\b[^>]*\bsrc\s*=\s*["']?\s*(https?:)?\/\/)|url\(\s*["']?(https?:)?\/\//i.test(m.b);
      I.innerHTML = '<div class="mi-two"><div class="mr-m"><div class="mi-meta mb-from"><i class="mi-av" data-c="' + tone(m.f.e || m.f.n) + '" aria-hidden="true">' + e(ini(m.f.n)) + face(m.f.e, m.lg) + '</i><time><bdi dir="ltr">' + e(m.d) + '</bdi></time><p><b dir="auto">' + e(m.f.n) + '</b> <bdi dir="ltr">' + (m.f.n === m.f.e ? '' : e(m.f.e)) + '</bdi></p>' + ppl(T.to, m.to) + ppl(T.cc, m.cc) + '</div>' +
        (m.as ? '<p class="mi-mu mi-asn">' + e(m.as.me ? T.mk.tome : T.mk.to.replace('%s', function () { return m.as.n; })) + '</p>' : '') + '<p class="mi-ty" role="status" hidden></p>' +
        (ext && !m.io ? '<div class="mi-img"><span>' + e(T.img) + '</span><button type="button" class="btn-ghost" data-im>' + e(T.show) + '</button>' + (m.me || m.wr.length ? '' : '<button type="button" class="btn-ghost" data-ia>' + e(T.r2.al) + '</button>') + '</div>' : ext ? '<div class="mi-img"><span>' + e(T.r2.io) + '</span><button type="button" class="btn-ghost" data-ix>' + e(T.r2.ino) + '</button></div>' : '') + BF +
        (m.at.length ? '<div class="mr-at"><h3>' + e(T.att) + ' <span>' + m.at.length + '</span></h3><ul>' + m.at.map(function (a) { var k = kind(a.n), c = '<i data-k="' + k[1] + '" aria-hidden="true">' + e(k[0]) + '</i><span><b dir="auto">' + e(a.n) + '</b><small dir="ltr">' + size(a.k) + '</small></span>'; return '<li>' + (a.i ? '<button type="button" class="mr-c" ' + (a.v ? 'data-pv' : 'data-dl') + '="' + e(a.i) + '">' + c + '</button>' + (a.v ? '<button type="button" class="mr-b" data-dl="' + e(a.i) + '">' + ic('download', 'w-[18px] h-[18px]') + '</button>' : '') : '<span class="mr-c">' + c + '</span>') + '</li>'; }).join('') + '</ul></div>' : '') +
        (m.me ? '' : '<div class="mr-rp"><button type="button" data-re="0">' + ic('undo', 'w-[18px] h-[18px]') + '<span>' + e(T.rd.ph.replace('%s', function () { return m.f.n; })) + '</span></button></div>') + '</div></div>';
      var tb = function (at, i, l, c) { return '<button type="button" class="' + (c === 1 ? 'btn-primary' : c ? 'btn-ghost' : 'mr-b') + '" ' + at + ' title="' + e(l) + '" aria-label="' + e(l) + '">' + ic(i, 'w-[18px] h-[18px]') + (c ? '<span>' + e(l) + '</span>' : '') + '</button>'; };
      B.innerHTML = (m.me ? '' : tb('data-re="0"', 'undo', T.reply, 1)) + (!m.me && m.to.length + m.cc.length > 1 ? tb('data-re="1"', 'users', T.all, 2) : '') + tb('data-re="2"', 'redo', T.fwd, 2) + '<i></i>' + (m.ck ? tb('data-t="snooze"', 'clock', T.mk.snooze) + (T.sh ? tb('data-t="assign"', 'user', T.mk.assign) : '') : '') + tb('data-t="turn"', 'users', T.mk.turn) + (T.mg && T.mg.on ? '<i></i>' + tb('data-g="' + (m.u ? 'read' : 'unread') + '"', 'mail', m.u ? T.mg.rd : T.mg.un) + tb('data-g="move"', 'folder', T.mg.mv) + tb('data-g="del"', 'trash', T.mg.rm) : '') + (m.w ? '<i></i><a class="mr-b" target="_blank" rel="noopener noreferrer" href="' + e(m.w) + '" title="' + e(T.outlook) + '" aria-label="' + e(T.outlook) + '">' + ic('link', 'w-[18px] h-[18px]') + '</a>' : '');
      var mr = I.querySelectorAll('[data-mr]'); mr.forEach(function (b) { b.onclick = function () { b.previousElementSibling.hidden = false; b.remove(); }; });
      B.querySelectorAll('[data-t]').forEach(function (b) { b.onclick = function () { team(b.dataset.t, [{ id: id, ck: m.ck }], m); }; }); B.querySelectorAll('[data-g]').forEach(function (b) { b.onclick = function () { mgo(b.dataset.g, [id], b); }; }); typ(m.ty || []); if (T.sh && m.ck) watch(m.ck, s);
      var ro = function (k) { var a = k === '1', org = { b: m.b, i: id }; if (k === '2') return { re: id, fwd: 1, org: org, title: T.fwt.replace('%s', function () { return m.s || T.nosub; }) }; return { re: id, ck: m.ck, all: a, org: org, who: [m.f.e].concat(m.to.concat(m.cc).map(function (x) { return x.e; }).filter(function (x) { return x.toLowerCase() !== m.f.e.toLowerCase(); })), title: a ? T.reall : T.re.replace('%s', function () { return m.f.n; }) }; };
      D.querySelectorAll('[data-re]').forEach(function (b) { b.onclick = function () { if (busy || unT) return say(T.wt); D.close(); compose(ro(b.dataset.re)); }; });
      I.querySelectorAll('[data-pv],[data-dl]').forEach(function (b) { var k = b.dataset.pv || b.dataset.dl, a = m.at.filter(function (y) { return y.i === k; })[0]; var lb = (b.dataset.pv ? T.pv : T.dl) + ': ' + a.n; b.title = lb; b.setAttribute('aria-label', lb); b.onclick = function () { b.disabled = true; att(id, a, !b.dataset.pv).then(function () { b.disabled = false; }); }; });
      orgBar(m); side(m); people(m); thread(id, m.cv, s); var fr = I.querySelector('.mr-f'); var sf = !!m.io && !m.wr.length; frame(m.b, sf, fr, id); var g = I.querySelector('[data-im]'), g2 = I.querySelector('[data-ia]'), g3 = I.querySelector('[data-ix]'), imgs = function (on) { frame(m.b, on, fr, id); I.querySelector('.mi-img').remove(); };
      if (g) g.onclick = function () { imgs(true); }; if (g2) g2.onclick = function () { g2.disabled = true; post({ action: 'imgok', e: m.f.e, on: 1 }).then(function (j) { if (!j.ok) { g2.disabled = false; return say(j.error || T.err, 'error'); } if (s === oseq) imgs(true); say(T.r2.io); }); }; if (g3) g3.onclick = function () { g3.disabled = true; post({ action: 'imgok', e: m.f.e, on: 0 }).then(function (j) { if (!j.ok) { g3.disabled = false; return say(j.error || T.err, 'error'); } if (s === oseq) imgs(false); }); };
      if (MH.opened) MH.opened(m, id, ro);
    }).catch(function (x) { if (s === oseq) fail(I, x.message, function () { open(id); }); });
  }
  // السابقة والتالية من القائمة الظاهرة
  function near(id, n) { var a = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }), i = a.findIndex(function (x) { return x.dataset.id === id; }); return i < 0 ? null : a[i + n]; }
  function nav2(id) { D.querySelectorAll('[data-nv]').forEach(function (b) { b.disabled = !near(id, +b.dataset.nv); b.onclick = function () { var r = near(opn, +b.dataset.nv); if (r) { r.scrollIntoView({ block: 'nearest' }); open(r.dataset.id); } }; }); D.querySelector('.mr-n').hidden = !near(id, 0); }
  function post(d) { var f = new FormData(); d.box = d.box || box; for (var k in d) f.append(k, d[k]); return fetch(W.dataset.u, { method: 'POST', body: f, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }); }
  function say(m, k) { if (window.fxToast) fxToast(m, k || 'success'); else N.textContent = m; }
  // شركة المرسل: تُضاف إلى قائمة واحدة، والمضافة من قبل لا تُعرض
  function orgBar(m) {
    if (!m.og) return; var o = m.og, d = document.createElement('div'); d.className = 'mi-og';
    d.innerHTML = '<p><span>' + e(T.pp.as) + '</span> <b dir="auto">' + e(o.n) + '</b>' + (o.n === o.d ? '' : ' <bdi dir="ltr">' + e(o.d) + '</bdi>') + '</p><div>' + o.k.map(function (k) { return '<button type="button" class="btn-ghost" data-o="' + k + '">' + e(T.og[k]) + '</button>'; }).join('') + '</div><p class="mi-er" role="alert" hidden></p>';
    I.querySelector('.mi-meta').insertAdjacentElement('afterend', d); var x = d.querySelector('.mi-er'), B = d.querySelectorAll('button');
    B.forEach(function (b) { b.onclick = function () { x.hidden = true; B.forEach(function (y) { y.disabled = true; });
      post({ action: 'org_add', kind: b.dataset.o, email: m.f.e }).then(function (j) { if (!j.ok) { x.textContent = j.error || T.err; x.hidden = false; B.forEach(function (y) { y.disabled = false; }); return; }
        d.innerHTML = '<p role="status" tabindex="-1">' + e(j.m) + ' <a href="' + e(j.u) + '">' + e(T.og.o) + '</a></p>'; d.firstChild.focus(); if (b.dataset.o === 'v' && m.pp) m.pp(); }); }; });
  }
  // ملف العميل والملاحظات بجانب الرسالة
  // بطاقة المرسل وشركته ومن راسلوك منها. كل شخص وكل شركة قد يكون عميلًا وموردًا معًا: المسجّل بعلامة، والناقص بزر إضافة
  function people(m) {
    var P = T.pp, dm = String(m.f.e || '').split('@')[1] || '', c = I.querySelector('.mi-side'), two = I.querySelector('.mi-two'); if (m.me) return; if (!c) { c = document.createElement('div'); c.className = 'mi-side'; two.appendChild(c); two.className = 'mi-two'; }
    var F = document.createElement('section'), S = document.createElement('section'), fe = String(m.f.e || '').toLowerCase(), self = { n: m.f.n, e: m.f.e || '' }, l = [], j = null, all = false, q = ''; F.className = 'pc'; S.className = 'mr-pp';
    F.innerHTML = '<div class="ms-cd"><i class="mi-av" data-c="' + tone(m.f.e || m.f.n) + '" aria-hidden="true">' + e(ini(m.f.n)) + face(m.f.e, m.lg) + '</i><div class="ms-ci"><b dir="auto">' + e(m.f.n) + '</b><small class="pc-t" dir="auto" hidden></small>' + (dm ? '<span class="pc-e"><bdi dir="ltr">' + e(m.f.e) + '</bdi><button type="button" class="mr-cp" data-cp="' + e(m.f.e) + '" title="' + e(T.r2.cp.replace('%s', function () { return m.f.e; })) + '" aria-label="' + e(T.r2.cp.replace('%s', function () { return m.f.e; })) + '">' + ic('copy', 'w-3.5 h-3.5') + '</button></span>' : '') + '</div></div><div class="rcs" data-w="me"></div><p class="mi-mu pc-n" role="status" hidden></p>';
    c.prepend(F); if (!dm) return; c.insertBefore(S, c.querySelector('.mi-nt'));
    function f2(s, a, b) { return s.replace('%1$s', function () { return a; }).replace('%2$s', function () { return b; }); }
    // الدور: 1 مسجّل، و0 يمكن إضافته، و-1 لدى مورد آخر، وغير ذلك لا يظهر
    function chip(k, on, l1, list, who, u) {
      if (on === undefined || on === null) return ''; var at = ' class="rc ' + k + (on ? ' on' : '') + '" title="' + e(f2(on ? P.reg : P.add, who, list)) + '" aria-label="' + e(f2(on ? P.reg : P.add, who, list)) + '"', h = (on < 0 ? '' : ic(on ? 'check' : 'plus', 'w-3.5 h-3.5')) + '<span>' + e(l1) + '</span>';
      return on ? (u ? '<a' + at + ' href="' + e(u) + '">' + h + '</a>' : '<span' + at + ' role="img">' + h + '</span>') : '<button type="button"' + at + ' data-r="' + k + '">' + h + '</button>';
    }
    function canV() { return j && j.v ? !!j.v.ed : m.co && m.co.k.indexOf('v') > -1; }
    function roles(x, me) {
      var vc = x.vc === 1 ? 1 : x.vc === -1 ? -1 : canV() && !m.cw ? 0 : null, lk = me && m.lead && !m.lead.locked ? m.lead.u : '';
      return (T.tg.crm ? chip('c', x.lc ? 1 : m.cw ? null : 0, T.kd.c, P.cust, x.n, lk) : '') + chip('v', vc, vc === -1 ? P.ov : T.kd.v, P.vend, x.n, me && vc === 1 && m.v ? m.v.u : '');
    }
    function comp() {
      var o = m.co; if (!o) return ''; var one = function (k, lb, li) { var i = o.in[k]; return i ? chip(k, 1, lb, li, o.n, i.u) : o.k.indexOf(k) > -1 ? chip(k, 0, lb, li, o.n) : ''; };
      return '<div class="pp-co"><i class="pp-b mi-av" aria-hidden="true">' + ic('building', 'w-5 h-5') + face('', m.lg) + '</i><div><h3 dir="auto">' + e(o.n) + '</h3>' + (o.n === o.d ? '' : '<bdi dir="ltr">' + e(o.d) + '</bdi>') + '</div></div><div class="rcs" data-w="co">' + one('t', o.in.t && o.in.t.cl ? T.kd.c : T.og.t, o.in.t && o.in.t.cl ? P.cust : P.targ) + one('v', T.og.v, P.vend) + one('c', T.og.c, P.comp).replace('class="rc c', 'class="rc r') + '</div>';
    }
    function me() {
      var g = m.v && m.v.c || {}, ld = m.lead && !m.lead.locked ? m.lead : null, sg0 = m.sig || {}, t = [g.t || sg0.title || (ld ? ld.c : ''), g.p || (ld ? ld.ph : '') || sg0.phone].filter(Boolean), b = F.querySelector('.pc-t'), n = F.querySelector('.pc-n');
      b.hidden = !t.length; b.innerHTML = t.map(function (x) { return '<bdi>' + e(x) + '</bdi>'; }).join(' · '); n.textContent = m.vn || ''; n.hidden = !m.vn; var w = F.querySelector('.rcs'); w.innerHTML = roles(self, 1); w.hidden = !w.innerHTML; bind(w, self);
    }
    function row(x) {
      return '<li data-e="' + e(x.e.toLowerCase()) + '"><button type="button" class="pp-n" title="' + e(x.e) + '" aria-label="' + e(P.see.replace('%s', function () { return x.n; })) + '"><i class="mi-av" data-c="' + tone(x.e) + '" aria-hidden="true">' + e(ini(x.n)) + face(x.e, dmn(x.e) === dmn(m.f.e) ? m.lg : '') + '</i><span><b dir="auto">' + e(x.n) + '</b><small>' + (x.c ? e(x.c === 1 ? P.one : P.c.replace('%s', x.c)) + ' · ' + e(x.d) : '<bdi dir="ltr">' + e(x.e) + '</bdi>') + '</small></span></button><div class="rcs" role="group" aria-label="' + e(P.act.replace('%s', function () { return x.n; })) + '">' + roles(x) + '</div></li>';
    }
    function rows() {
      var U = S.querySelector('ul'), w = q.trim().toLowerCase(), a = l.filter(function (x) { return !w || (x.n + ' ' + x.e).toLowerCase().indexOf(w) > -1; }), sh = all || w ? a.slice(0, 50) : a.slice(0, 5); if (!U) return;
      U.innerHTML = sh.map(row).join(''); var nf = S.querySelector('.pp-0'); nf.hidden = !!sh.length || !w;
      U.querySelectorAll('li').forEach(function (li) { var x = l.filter(function (y) { return y.e.toLowerCase() === li.dataset.e; })[0]; li.querySelector('.pp-n').onclick = function () { msgs(x); }; bind(li.querySelector('.rcs'), x); });
      var al = S.querySelector('[data-al]'); if (al) al.hidden = all || !!w;
    }
    function draw(foc) {
      me(); var left = j && j.v && j.v.ed ? [self].concat(l).filter(function (x) { return x.vc === 0; }).slice(0, 50) : [], h = comp();
      if (!j) h += '<p class="mi-mu" role="status">' + e(P.wait) + '</p>';
      else if (j.er) h += '<p class="mi-er" role="alert">' + e(j.er) + '</p>';
      else if (l.length) h += '<div class="pp-t"><h4>' + e(P.oth) + ' <span>' + l.length + '</span></h4>' + (left.length > 1 ? '<button type="button" class="pp-x" data-vl>' + e(P.vall.replace('%s', left.length)) + '</button>' : '') + '</div>' + (l.length > 6 ? '<input type="search" class="input" maxlength="80" dir="auto" placeholder="' + e(P.se) + '" aria-label="' + e(P.se) + '">' : '') + '<ul></ul><p class="mi-mu pp-0" role="status" hidden>' + e(P.nf) + '</p>' + (l.length > 5 ? '<button type="button" class="pp-x pp-al" data-al>' + e(P.all.replace('%s', l.length)) + '</button>' : '') + (j.more ? '<p class="mi-mu">' + e(P.more) + '</p>' : '');
      else if (m.co) h += '<p class="mi-mu">' + e(P.none) + '</p>';
      S.innerHTML = h; S.hidden = !h; rows(); var W0 = S.querySelector('[data-w=co]'); if (W0) W0.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { org(b.classList.contains('r') ? 'c' : b.dataset.r); }; });
      var s = S.querySelector('input'); if (s) { s.value = q; s.oninput = function () { q = s.value; rows(); }; }
      var vl = S.querySelector('[data-vl]'); if (vl) vl.onclick = function () { addv(left); }; var al = S.querySelector('[data-al]'); if (al) al.onclick = function () { all = true; rows(); var n = S.querySelectorAll('.pp-n')[5]; if (n) n.focus(); };
      if (foc) { var z = foc === fe ? F.querySelector('.rc') : foc === 'co' ? S.querySelector('.rc') : (S.querySelector('li[data-e="' + CSS.escape(foc) + '"] .pp-n')); if (z) { if (!z.matches('a,button')) z.tabIndex = -1; z.focus({ preventScroll: true }); } }
    }
    function bind(w, x) { w.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { b.dataset.r === 'c' ? client(x) : team1(x); }; }); }
    function lock() { [F, S].forEach(function (z) { z.querySelectorAll('button.rc,[data-vl]').forEach(function (b) { b.disabled = true; }); }); }
    function bad(r) { draw(); say(r.error || T.err, 'error'); }
    function sg(x) { return m.sig && String(m.sig.email).toLowerCase() === x.e.toLowerCase() ? m.sig : {}; }
    function msgs(x) { if (D.open) D.close(); Q.elements.q.value = x.e; find(); L.scrollIntoView({ block: 'nearest' }); }
    function client(x) { var g = sg(x); lock(); post({ action: 'lead_add', both: 1, name: x.n, email: x.e, title: g.title || '', phone: g.phone || '', company: g.company || (m.co ? m.co.n : '') }).then(function (r) { if (!F.isConnected) return; if (!r.ok) return bad(r); x.lc = 1; if (x === self) { m.lead = r.lead; if (m.setlead) m.setlead(r.lead); } draw(x.e.toLowerCase()); say(r.merged ? T.lm : T.lok); }); }
    function addv(w) { lock(); return post({ action: 'pv_add', email: m.f.e, l: JSON.stringify(w.map(function (x) { var g = sg(x); return { name: x.n, email: x.e, title: g.title || '', phone: g.phone || '' }; })) }).then(function (r) { if (!F.isConnected) return; if (!r.ok) return bad(r); [self].concat(l).forEach(function (x) { if (r.ok_l.indexOf(x.e.toLowerCase()) > -1) x.vc = 1; }); draw(w[0].e.toLowerCase()); say(P.vok.replace('%s', r.n)); }); }
    function org(k) { lock(); return post({ action: 'org_add', kind: k, email: m.f.e }).then(function (r) { if (!F.isConnected) return; if (!r.ok) { bad(r); return; } m.co.k = m.co.k.filter(function (y) { return y !== k && y !== 'c'; }); m.co.in[k] = { u: r.u }; m.og = null; if (k === 'v') { j = Object.assign(j || {}, { v: { n: m.co.n, u: r.u, ed: 1 } }); [self].concat(l).forEach(function (y) { if (!y.vc) y.vc = 0; }); } draw('co'); say(r.m); return true; }); }
    function team1(x) { if (j && j.v) return addv([x]); window.fxAsk(f2(P.aq, m.co.n, x.n), { ok: P.aqo }).then(function (ok) { if (ok) org('v').then(function (d) { if (d) addv([x]); }); }); }
    self.lc = m.lead ? 1 : 0; self.vc = m.v ? (m.v.c ? 1 : undefined) : undefined; draw();
    (m.pp = function () { get({ ajax: 'comates', e: m.f.e }).catch(function (x) { return { er: x.message || T.err }; }).then(function (r) {
      if (!F.isConnected) return; j = r; l = (r.p || []).filter(function (x) { if (x.e.toLowerCase() !== fe) return true; self.vc = x.vc; self.lc = x.lc || self.lc; return false; }); if (r.v && self.vc === undefined) self.vc = m.v && m.v.c ? 1 : 0; if (m.vn && m.v && m.v.c) self.vc = 1; draw();
    }); })();
  }
  function side(m) {
    var c = document.createElement('div'); c.className = 'mi-side'; c.innerHTML = '<section class="mi-ld"></section><section class="mi-nt"></section>'; var two = I.querySelector('.mi-two'); two.appendChild(c);
    var A = c.firstChild, B = c.lastChild;
    function lead(l) {
      if (!l) { A.hidden = true; return; } A.hidden = false;
      if (l && l.locked) { A.innerHTML = '<h3>' + e(T.lt) + '</h3><p class="mi-mu">' + e(T.ll) + '</p>'; return; }
      A.innerHTML = '<h3 class="pp-h"><span>' + e(T.lt) + '</span><em class="badge">' + e(l.st) + '</em></h3>' + (l.n && l.n !== m.f.n ? '<p class="mi-nm"><b dir="auto">' + e(l.n) + '</b></p>' : '') + (l.o ? '<p class="mi-mu">' + e(T.lw) + ': <bdi>' + e(l.o) + '</bdi></p>' : '') + (l.nx ? '<p class="mi-mu">' + e(T.lx) + ': ' + e(l.nx) + '</p>' : '') +
        (l.dl.length ? '<h4>' + e(T.ld) + '</h4><ul>' + l.dl.map(function (d) { return '<li><span dir="auto">' + e(d.t) + '</span><small>' + e([d.v, d.s].filter(Boolean).join(' · ')) + '</small></li>'; }).join('') + '</ul>' : '') +
        (l.a.length ? '<h4>' + e(T.lh) + '</h4><ul>' + l.a.map(function (a) { return '<li><span dir="auto">' + e([a.k, a.b].filter(Boolean).join(': ')) + '</span><small>' + e(a.d) + '</small></li>'; }).join('') + '</ul>' : '') +
        '<p class="mi-ln"><a class="btn-ghost" href="' + e(l.u) + '">' + e(T.lo) + '</a>' + '</p>';
    }
    m.setlead = lead;
    function notes(l, keep) {
      B.innerHTML = '<h3>' + e(T.nt) + '</h3><p class="mi-mu">' + e(T.nd) + '</p>' + (l.length ? '<ul>' + l.map(function (n) { return '<li><span dir="auto">' + e(n.b) + '</span><small><bdi>' + e(n.n) + '</bdi> · <bdi dir="ltr">' + e(n.d) + '</bdi>' + (n.del ? ' <button type="button" data-nx="' + n.id + '" aria-label="' + e(T.nx) + '">' + e(T.nx) + '</button>' : '') + '</small></li>'; }).join('') + '</ul>' : '') +
        '<form data-no-ajax><textarea class="input" name="body" rows="2" maxlength="2000" dir="auto" required aria-label="' + e(T.np) + '" placeholder="' + e(T.np) + '"></textarea><p class="mi-er" role="alert" hidden></p><button class="btn-ghost">' + e(T.na) + '</button></form>';
      var f = B.querySelector('form'), g = f.querySelector('button'), x = f.querySelector('.mi-er');
      if (keep) f.elements.body.value = keep;
      function done(j, sent) { if (!j.ok) { x.textContent = j.error || T.err; x.hidden = false; return; } notes(j.notes, sent ? '' : f.elements.body.value); mark(j.notes.length); }
      f.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); if (g.disabled) return; g.disabled = true; x.hidden = true; post({ action: 'note_add', ck: m.ck, body: f.elements.body.value }).then(function (j) { g.disabled = false; done(j, true); }); };
      B.querySelectorAll('[data-nx]').forEach(function (b) { b.onclick = function () { (window.fxAsk ? fxAsk(T.nq, { danger: true }) : Promise.resolve(confirm(T.nq))).then(function (ok) { if (ok) post({ action: 'note_del', ck: m.ck, id: b.dataset.nx }).then(function (j) { done(j); }); }); }; });
    }
    function mark(n) { L.querySelectorAll('.mi-row').forEach(function (r) { if (r.dataset.ck !== m.ck) return; var b = r.querySelector('[data-nc]'); if (b) b.remove(); if (n) r.querySelector('.mi-rb').insertAdjacentHTML('beforeend', '<span class="mi-a" data-nc="' + m.ck + '">' + e(T.nn.replace('%s', n)) + '</span>'); }); }
    lead(m.lead); if (m.v && m.v.auto) post({ action: 'vc_add', auto: 1, name: m.sig.name, title: m.sig.title, email: m.sig.email, phone: m.sig.phone }).then(function (j) { if (!j.ok || !j.did || !c.isConnected) return; m.v = j.v; m.vn = T.vka; if (m.pp) m.pp(); }); if (m.ck) notes(m.notes); else B.remove(); if (!c.children.length) { c.remove(); two.classList.remove('mi-two'); }
  }
  // ---- متابعة: تأجيل وإسناد وتحويل، وتحديد عدة رسائل
  var TM = W.querySelector('.mi-tm'), TF = TM.querySelector('form'), SL = W.querySelector('.mi-sel'), MS = W.querySelector('[data-ms]'), pk = false, wt = null, bt0 = null;
  function mk(d) { d.action = 'mark'; return post(d); }
  function fld(l, h) { return '<label class="block"><span class="label">' + e(l) + '</span>' + h + '</label>'; }
  function team(k, l, m) {
    var M = T.mk, h = ''; TM.querySelector('h2').textContent = M[k];
    if (k === 'turn') {
      if (!T.crm) return meet(m); TM.querySelector('h2').textContent = M.turn; TF.innerHTML = '<div class="mi-ln"><button type="button" class="btn-ghost" data-go="task">' + e(M.task) + '</button>' + (m.lead && !m.lead.locked ? '<button type="button" class="btn-ghost" data-go="deal">' + e(M.deal) + '</button>' + '<button type="button" class="btn-ghost" data-go="quote">' + e(M.quote) + '</button>' : '') + '<button type="button" class="btn-ghost" data-go="meet">' + e(M.meet) + '</button></div>';
      TF.querySelectorAll('[data-go]').forEach(function (b) { b.onclick = function () { if (b.dataset.go !== 'meet') return team(b.dataset.go, l, m); TM.close(); meet(m); }; }); TF.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); }; if (!TM.open) TM.showModal(); return;
    }
    var slots = '<div class="mc-ao">' + T.sl.map(function (x) { return '<button type="button" class="btn-ghost" data-v="' + e(x[0]) + '">' + e(x[1]) + '</button>'; }).join('') + '</div>', dt = '<input type="datetime-local" class="input" name="at">';
    if (k === 'snooze') h = '<p class="mi-mu">' + e(M.zh) + '</p>' + slots + fld(M.at, dt); if (k === 'assign') h = '<p class="mi-mu">' + e(M.ah) + '</p>' + fld(M.mem, '<select class="input" name="to">' + T.mb.map(function (x) { return '<option value="' + x.id + '"' + (x.id === T.uid ? ' selected' : '') + '>' + e(x.n) + '</option>'; }).join('') + '</select>');
    if (k === 'task') h = fld(M.tt, '<input class="input" name="title" maxlength="255" dir="auto">') + fld(M.td, dt) + slots; if (k === 'deal' || k === 'quote') h = fld(M.dt, '<input class="input" name="title" maxlength="190" dir="auto">') + fld(M.dv, '<input class="input" name="value" inputmode="decimal" dir="ltr">');
    TF.innerHTML = h + '<p class="mi-er" role="alert" hidden></p><p class="mi-ln"><button class="btn-primary">' + e(M.save) + '</button><button type="button" class="btn-ghost" data-no>' + e(M.cancel) + '</button></p>'; var X = TF.elements, er = TF.querySelector('.mi-er'), go = TF.querySelector('.btn-primary'); if (X.title) X.title.value = m.s || '';
    TF.querySelectorAll('[data-v]').forEach(function (b) { b.onclick = function () { X.at.value = b.dataset.v; X.at.dispatchEvent(new Event('input', { bubbles: true })); }; }); TF.querySelector('[data-no]').onclick = function () { TM.close(); };
    TF.onsubmit = function (ev) {
      ev.preventDefault(); ev.stopPropagation(); if (go.disabled) return; go.disabled = true; er.hidden = true; var p;
      if (k === 'snooze' || k === 'assign') p = mk({ op: k, ids: JSON.stringify(l), at: X.at ? X.at.value : '', to: X.to ? X.to.value : '' });
      else { var f = new FormData(), d = k === 'task' ? { action: 'task_add', title: X.title.value, due: X.at.value, lead: m.lead && !m.lead.locked ? m.lead.id : 0 } : { action: 'deal_save', id: m.lead.id, title: X.title.value, value: X.value.value, status: 'open' }; for (var i in d) f.append(i, d[i]); p = fetch(T.crm, { method: 'POST', body: f, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }); }
      p.then(function (j) { go.disabled = false; if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return; } TM.close(); if (k === 'quote') { var id = (j.deals || []).reduce(function (a, x) { return Math.max(a, +x.id); }, 0), qu = new URL(T.doc, location.href); qu.searchParams.set('deal', id); location.href = qu; return; } say({ snooze: M.zok, assign: M.aok, task: M.tok, deal: M.dok }[k]); if (k === 'snooze' || k === 'assign') { selOff(); if (D.open) D.close(); fv === 'mine' ? mine() : fv || load(0); } });
    };
    if (!TM.open) TM.showModal(); (X.at && k === 'snooze' ? TF.querySelector('[data-v]') : X[0]).focus();
  }
  // إدارة الرسائل: لا شيء إلا بضغطة، والحذف نقل إلى «المحذوفة» مع تراجع
  var G2 = T.mg, UB = null, ubT = null;
  function ubar(m, list) {
    clearTimeout(ubT); if (UB) UB.remove(); UB = document.createElement('div'); UB.className = 'mg-u'; UB.setAttribute('role', 'status'); UB.innerHTML = '<span>' + e(m) + '</span><button type="button">' + e(G2.undo) + '</button>'; W.appendChild(UB); ubT = setTimeout(function () { if (UB) UB.remove(); UB = null; }, 12000);
    UB.querySelector('button').onclick = function () { var b = this; clearTimeout(ubT); b.disabled = true; var bad = 0; (function step(i) { return post({ action: 'mg', op: 'undo', ids: JSON.stringify(list.slice(i, i + 50)) }).then(function (j) { bad += j.bad || 0; if (!j.ok || i + 50 >= list.length) { if (j.ok) j.bad = bad; return j; } return step(i + 50); }); })(0).then(function (j) { if (UB) UB.remove(); UB = null; say(j.ok ? (j.bad ? G2.bad.replace('%s', j.bad) : G2.undone) : j.error || T.err, j.ok && !j.bad ? '' : 'error'); if (!fv) load(0); }); };
  }
  function mgo(op, ids, b, to) {
    if (!ids.length) return; if (op === 'move' && !to) return mgMove(ids, b); if (b) b.disabled = true;
    return post({ action: 'mg', op: op === 'del' ? 'move' : op, to: op === 'del' ? 'deleteditems' : to || '', ids: JSON.stringify(ids) }).then(function (j) {
      if (b) b.disabled = false; if (!j.ok) { say(j.error || T.err, 'error'); return false; } var n = j.done.length;
      stash = {}; if (op === 'read' || op === 'unread') { j.done.forEach(function (d) { var x = byid(d.old); if (x) unr(x, op === 'unread'); }); only(); say(j.bad ? G2.bad.replace('%s', j.bad) : op === 'read' ? G2.okr : G2.oku, j.bad ? 'error' : ''); if (b && I.contains(b)) { b.dataset.g = op === 'read' ? 'unread' : 'read'; b.textContent = op === 'read' ? G2.un : G2.rd; } }
      else { if (D.open) D.close(); ubar((op === 'del' ? G2.okd : G2.okm).replace('%s', n) + (j.bad ? '. ' + G2.bad.replace('%s', j.bad) : ''), j.done.map(function (x) { return { id: x.id, from: x.from }; })); }
      fd = null; selOff(); if (!fv && op !== 'read' && op !== 'unread') rowsOut(j.done.map(function (d) { return d.old; })); return true;
    });
  }
  function byid(id) { return [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return x.dataset.id === id; })[0]; }
  function unr(x, on) { x.classList.toggle('un', on); var d = x.querySelector('.mi-dot'), q = x.querySelector('[data-q=read],[data-q=unread]'); if (d && !on) d.remove(); if (!d && on) x.querySelector('.mi-top').insertAdjacentHTML('afterbegin', '<i class="mi-dot"><span class="sr-only">' + e(T.unread) + '</span></i>'); if (q) { q.dataset.q = on ? 'read' : 'unread'; q.title = on ? G2.rd : G2.un; q.setAttribute('aria-label', q.title); } }
  // الصف يخرج بحركة قصيرة وتبقى القائمة في موضعها
  function rowsOut(ids) { var l = ids.map(byid).filter(Boolean); l.forEach(function (x) { x.style.height = x.offsetHeight + 'px'; x.classList.add('bye'); }); setTimeout(function () { l.forEach(function (x) { if (!x.isConnected) return; x.remove(); gone++; }); if (fv) return; count(); only(); if (![].some.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; })) load(0); }, 230); }
  function mgDlg(h, html) { TM.querySelector('h2').textContent = h; TF.innerHTML = html + '<p class="mi-er" role="alert" hidden></p>'; TF.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); }; if (!TM.open) TM.showModal(); }
  function mgMove(ids, b) {
    var row1 = function (l) { return '<div class="mi-ln">' + l.map(function (x) { return '<button type="button" class="btn-ghost" dir="auto" data-to="' + e(x[0]) + '">' + e(x[1]) + '</button>'; }).join('') + '</div>'; };
    function bind() { TF.querySelectorAll('[data-to]').forEach(function (x) { x.onclick = function () { TF.querySelectorAll('button').forEach(function (y) { y.disabled = true; }); mgo('move', ids, b, x.dataset.to).then(function (ok) { TF.querySelectorAll('button').forEach(function (y) { y.disabled = false; }); if (ok) TM.close(); }); }; }); }
    mgDlg(G2.to, row1(Object.keys(G2.fo).map(function (k) { return [k, G2.fo[k]]; })) + '<div data-own><div class="mi-sk"></div></div>'); bind();
    var o = TF.querySelector('[data-own]'); get({ ajax: 'mgf' }).then(function (j) { if (!o.isConnected) return; o.innerHTML = j.items.length ? '<p class="label">' + e(G2.mine) + '</p>' + row1(j.items.map(function (x) { return [x.i, x.n]; })) : ''; bind(); }).catch(function (x) { if (o.isConnected) o.innerHTML = '<p class="mi-er" role="alert">' + e(x.message) + '</p>'; });
  }
  var GS = document.querySelector('[data-gs]'); if (GS) GS.onclick = function () {
    mgDlg(G2.on ? G2.set : G2.h, '<p class="mi-mu">' + e(G2.on ? G2.offp : G2.p) + '</p><p class="mi-ln"><button type="button" class="' + (G2.on ? 'btn-ghost' : 'btn-primary') + '" data-ok>' + e(G2.on ? G2.off : G2.go) + '</button></p>');
    TF.querySelector('[data-ok]').onclick = function () { var b = this, x = TF.querySelector('.mi-er'); b.disabled = true; x.hidden = true; post({ action: G2.on ? 'mg_off' : 'mg_on' }).then(function (j) { if (j.ok) { if (j.url) location.href = j.url; else location.reload(); return; } b.disabled = false; x.textContent = j.error || T.err; x.hidden = false; }); };
  };
  SL.querySelectorAll('[data-g]').forEach(function (b) { b.onclick = function () { mgo(b.dataset.g, all(selN()).map(function (x) { return x.dataset.id; }), b); }; });
  function meet(m) { var u = 'https://outlook.office.com/calendar/deeplink/compose?subject=' + encodeURIComponent(m.s || '') + (m.me ? '' : '&to=' + encodeURIComponent(m.f.e)); window.open(u, '_blank', 'noopener,noreferrer'); }
  TM.querySelector('[data-x]').onclick = function () { TM.close(); };
  function selN() { var l = [].slice.call(L.querySelectorAll('.mi-row.pk:not([hidden])')); var n = all(l).length; SL.querySelector('b').textContent = T.mk.n.replace('%s', n); SL.querySelectorAll('[data-t],[data-g]').forEach(function (b) { b.disabled = !n || n > 50; }); if (n > 50) SL.querySelector('b').textContent += ' · ' + T.mk.max; msD(); return l; }
  // زر «تحديد» بثلاث ضغطات: إظهار المربعات، ثم تحديد الكل، ثم إلغاء الكل
  function msR() { return [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }); }
  function msA() { var a = msR(); return !!a.length && a.every(function (x) { return x.classList.contains('pk'); }); }
  function msD() { var s = MS.querySelector('span'), a = pk && msA(), some = pk && !a && !!L.querySelector('.mi-row.pk:not([hidden])'), t = !pk ? T.mk.s0 : a ? T.mk.s2 : T.mk.s1; if (s) s.textContent = t; MS.setAttribute('aria-label', t); MS.setAttribute('aria-pressed', pk ? 'true' : 'false'); MS.dataset.s = a ? 'all' : some ? 'some' : ''; }
  function selOff() { if (!pk) return; pk = false; msD(); SL.hidden = true; L.classList.remove('pk'); L.querySelectorAll('.mi-row').forEach(function (x) { x.classList.remove('pk'); x.querySelector('.mi-rb').removeAttribute('aria-pressed'); }); }
  function pkOn() { pk = true; lastRow = null; SL.hidden = false; L.classList.add('pk'); L.querySelectorAll('.mi-rb').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); }); selN(); }
  function rowSel(x, on) { x.classList.toggle('pk', on); x.querySelector('.mi-rb').setAttribute('aria-pressed', on ? 'true' : 'false'); }
  var lastRow = null; MS.onclick = function () { if (!pk) { if (fv) return again(); return pkOn(); } if (msA() || !msR().length) return selOff(); msR().forEach(function (x) { rowSel(x, true); }); selN(); };
  // النقر على الصورة أو مع Shift أو Ctrl يبدأ التحديد، وShift يحدد ما بين صفين
  L.addEventListener('click', function (ev) {
    var b = ev.target.closest('.mi-row'); if (!b || ev.target.closest('.mi-qa,.mi-cn')) return; if (!pk) { if (!ev.shiftKey && !ev.ctrlKey && !ev.metaKey && !ev.target.closest('.mi-av')) return; pkOn(); } ev.preventDefault(); ev.stopImmediatePropagation(); var s = getSelection(); if (s && ev.shiftKey) s.removeAllRanges();
    var on = !b.classList.contains('pk'), a = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }), i = lastRow && lastRow.isConnected ? a.indexOf(lastRow) : -1, k = a.indexOf(b); if (ev.shiftKey && i >= 0) { on = true; a.slice(Math.min(i, k), Math.max(i, k) + 1).forEach(function (x) { rowSel(x, true); }); } else rowSel(b, on); lastRow = b; selN();
  }, true);
  SL.querySelector('[data-sa]').onclick = function () { [].forEach.call(L.querySelectorAll('.mi-row'), function (x) { if (!x.hidden) rowSel(x, true); }); selN(); };
  SL.querySelector('[data-so]').onclick = selOff;
  SL.querySelectorAll('[data-t]').forEach(function (b) { b.onclick = function () { team(b.dataset.t, selN().map(function (x) { return { id: x.dataset.id, ck: x.dataset.ck }; })); }; });
  // من يرد الآن في البريد المشترك
  function typ(l) { [I.querySelector('.mi-ty'), K.querySelector('.mi-ty')].forEach(function (p) { if (!p) return; p.hidden = !l.length; p.textContent = l.length ? T.mk.ty.replace('%s', function () { return l.join('، '); }) : ''; }); }
  function watch(ck, s) { clearInterval(wt); wt = setInterval(function () { if (s !== oseq || !D.open) return clearInterval(wt); if (document.hidden) return; mk({ op: 'typing', ck: ck, on: 0 }).then(function (j) { if (j.ok && s === oseq && D.open) typ(j.who); }); }, 20000); }
  function beat() { clearInterval(bt0); if (!T.sh || !cur.re || cur.fwd || !cur.ck) return; var ck = cur.ck; function b() { mk({ op: 'typing', ck: ck, on: 1 }).then(function (j) { if (j.ok && K.open && cur.ck === ck) typ(j.who); }); } b(); bt0 = setInterval(b, 20000); K.addEventListener('close', function () { clearInterval(bt0); mk({ op: 'typing', ck: ck, on: 0 }); }, { once: true }); }
  // «متابعتي»: المؤجل ومن ننتظر رده وما أُسند إليّ
  function mine() {
    keep0(); fv = 'mine'; press(W.querySelector('[data-my]')); lay(); var s = ++seq; N.textContent = ''; L.setAttribute('aria-busy', 'true'); L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div>';
    get({ ajax: 'mine' }).then(function (j) {
      if (s !== seq) return; var M = T.mk; L.setAttribute('aria-busy', 'false'); N.textContent = M.cnt.replace('%s', j.items.length);
      L.innerHTML = j.items.length ? j.items.map(function (x, i) { var st = x.k === 'assign' ? (x.w ? M.by.replace('%s', function () { return x.w; }) : M.tome) : (x.due ? M.due : x.k === 'remind' ? M.remind : M.snooze) + ' · ' + x.w; return '<article class="mf" data-m="' + i + '"><div class="mi-top"><b dir="auto">' + e(x.n || (x.gone ? M.gone : T.nosub)) + '</b><time' + (x.due ? ' class="mf-hot"' : '') + '>' + e(st) + '</time></div>' + (x.k === 'remind' || x.gone ? '' : '<span class="mi-s" dir="auto">' + e(x.s || T.nosub) + '</span>') + '<div class="mi-ln">' + (x.id ? '<button type="button" class="btn-primary" data-o1>' + e(M.open) + '</button>' : '') + (x.k === 'remind' ? '<button type="button" class="btn-primary" data-w1>' + e(M.again) + '</button>' : '') + '<button type="button" class="btn-ghost" data-e1>' + e(M.end) + '</button></div></article>'; }).join('') + '<p class="mf-h mf-e">' + e(M.keep) + '</p>' : '<div class="ds-state"><div class="ds-state-text">' + e(M.none) + '</div></div>';
      L.querySelectorAll('[data-m]').forEach(function (a) { var x = j.items[+a.dataset.m], o = a.querySelector('[data-o1]'), w = a.querySelector('[data-w1]'), n = a.querySelector('[data-e1]'); if (o) o.onclick = function () { open(x.id); }; if (w) w.onclick = function () { compose({ pre: { to: x.to, subject: '', body: '' } }); }; n.onclick = function () { n.disabled = true; mk({ op: 'end', id: x.i }).then(function (r) { if (!r.ok) { n.disabled = false; return say(r.error || T.err, 'error'); } say(T.mk.fin); mine(); }); }; });
    }).catch(function (x) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); fail(L, x.message, mine); });
  }
  W.querySelector('[data-my]').onclick = mine;
  function later() {
    keep0(); fv = 'later'; press(W.querySelector('[data-la]')); lay(); var s = ++seq, M = T.mk; N.textContent = ''; L.setAttribute('aria-busy', 'true'); L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div>';
    get({ ajax: 'later' }).then(function (j) {
      if (s !== seq) return; L.setAttribute('aria-busy', 'false'); N.textContent = T.count.replace('%s', j.items.length);
      L.innerHTML = j.items.length ? j.items.map(function (x) { return '<article class="mf"><div class="mi-top"><b dir="auto">' + e(x.n || T.nosub) + '</b><time>' + e(M.later.replace('%s', x.t)) + '</time></div><span class="mi-s" dir="auto">' + e(x.s || T.nosub) + '</span>' + (x.w ? '<div class="mi-ln"><a class="btn-ghost" target="_blank" rel="noopener noreferrer" href="' + e(x.w) + '">' + e(M.lout) + '</a></div>' : '') + '</article>'; }).join('') : '<div class="ds-state"><div class="ds-state-text">' + e(M.lnone) + '</div></div>';
    }).catch(function (x) { if (s !== seq) return; L.setAttribute('aria-busy', 'false'); fail(L, x.message, later); });
  }
  W.querySelector('[data-la]').onclick = later;
  // كتابة رسالة أو رد
  var cur = {}, nonce = '', busy = false, fs = [], ch = {}, cb = box, unT = null, svT = null, seen = {}, sgT = null, sq = 0, ED = F.querySelector('.mc-ed'), SU = F.querySelector('#mc-su'), FR = F.querySelector('#mc-from'), SG = F.querySelector('.mc-sug'), SV = F.querySelector('.mc-sv'), OP = F.querySelector('.mc-op'), SB = F.querySelector('.mc-sg'), FI = F.querySelector('footer [type=file]'), AT = F.querySelector('.mc-at'), UN = W.querySelector('.mc-un'), $q = function (x) { return F.querySelector(x); };
  var MX = 3145728, RX = /^[^\s@<>(),;:"\[\]]+@[^\s@<>(),;:"\[\]]+\.[^\s@<>(),;:"\[\]]{2,}$/;
  function err(m) { E.textContent = m || ''; E.hidden = !m; if (m) E.scrollIntoView({ block: 'nearest' }); }
  function ask(m) { return window.fxAsk ? fxAsk(m) : Promise.resolve(confirm(m)); }
  function rnd() { var a = new Uint8Array(12); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  // ---- المستلمون
  function chips(k) { return $q('[data-chips="' + k + '"]'); }
  function show(k, on) { $q('[data-row="' + k + '"]').hidden = !on; var b = F.querySelectorAll('[data-add="' + k + '"]'); b.forEach(function (x) { x.hidden = on; }); }
  function draw(k) { var c = chips(k), i = c.querySelector('input'); c.querySelectorAll('.mc-c').forEach(function (x) { x.remove(); }); ch[k].forEach(function (a) { var s = document.createElement('span'); s.className = 'mc-c' + (RX.test(a) ? '' : ' bad'); s.innerHTML = '<bdi dir="ltr">' + e(a) + '</bdi><button type="button" aria-label="' + e(T.rmv.replace('%s', function () { return a; })) + '">×</button>'; s.querySelector('button').onclick = function () { ch[k] = ch[k].filter(function (y) { return y !== a; }); draw(k); i.focus(); keep(); }; if (MH.chip) MH.chip(s, a, k); c.insertBefore(s, i); }); }
  function add(k, v) { v.replace(/[^,;،؛\n<]*<([^>]+)>/g, ' $1 ').split(/[\s,;،؛]+/).forEach(function (a) { a = a.trim(); if (a && !ch[k].some(function (y) { return y.toLowerCase() === a.toLowerCase(); })) ch[k].push(a.slice(0, 190)); }); draw(k); }
  function flush() { ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { var i = chips(k).querySelector('input'); if (i.value.trim()) { add(k, i.value); i.value = ''; } }); shutS(); }
  function shutS() { SG.hidden = true; SG.innerHTML = ''; F.querySelectorAll('[role=combobox]').forEach(function (i) { i.setAttribute('aria-expanded', 'false'); i.removeAttribute('aria-activedescendant'); }); }
  function sug(k, i) {
    var v = i.value.trim(), s = ++sq; clearTimeout(sgT); if (v.length < 2) return shutS();
    sgT = setTimeout(function () { get({ ajax: 'people', q: v }).then(function (j) { return j.items; }, function () { return []; }).then(function (l) {
      if (s !== sq || document.activeElement !== i) return; var lo = v.toLowerCase(); Object.keys(seen).forEach(function (x) { if (l.length < 8 && (x + ' ' + seen[x]).toLowerCase().indexOf(lo) >= 0 && !l.some(function (y) { return y.e.toLowerCase() === x; })) l.push({ n: seen[x], e: x, k: '' }); });
      l = l.filter(function (x) { return ch[k].indexOf(x.e) < 0; }); if (!l.length) return shutS();
      SG.innerHTML = l.map(function (x, n) { return '<li role="option" id="mc-o' + n + '" aria-selected="' + (n ? 'false' : 'true') + '" data-e="' + e(x.e) + '"><b dir="auto">' + e(x.n || x.e) + '</b><bdi dir="ltr">' + e(x.e) + '</bdi>' + (x.k ? '<small>' + e(x.k) + '</small>' : '') + '</li>'; }).join('');
      SG.dataset.k = k; var r = chips(k).getBoundingClientRect(), f = F.getBoundingClientRect(); SG.style.top = (r.bottom - f.top + 4) + 'px'; SG.style.insetInlineStart = Math.max(8, document.dir === 'rtl' ? f.right - r.right : r.left - f.left) + 'px'; SG.hidden = false; i.setAttribute('aria-expanded', 'true'); i.setAttribute('aria-activedescendant', 'mc-o0');
    }); }, 220);
  }
  function pickS(li) { var k = SG.dataset.k, i = chips(k).querySelector('input'); sq++; i.value = ''; add(k, li.dataset.e); shutS(); i.focus(); keep(); }
  SG.addEventListener('mousedown', function (ev) { ev.preventDefault(); var li = ev.target.closest('li'); if (li) pickS(li); });
  ['to', 'cc', 'bcc', 'rto'].forEach(function (k) {
    ch[k] = []; var c = chips(k), i = c.querySelector('input'); c.addEventListener('click', function (ev) { if (ev.target === c) i.focus(); });
    i.addEventListener('input', function () { if (/[,;،؛\s]$/.test(i.value)) { sq++; add(k, i.value); i.value = ''; shutS(); } else sug(k, i); keep(); });
    i.addEventListener('paste', function (ev) { var t = (ev.clipboardData || window.clipboardData).getData('text'); if (/@.*[\s,;<]/.test(t)) { ev.preventDefault(); add(k, t); keep(); } });
    i.addEventListener('blur', function () { setTimeout(function () { sq++; if (i.value.trim()) { add(k, i.value); i.value = ''; } if (SG.dataset.k === k) shutS(); }, 120); });
    i.addEventListener('keydown', function (ev) {
      var o = [].slice.call(SG.querySelectorAll('li')), n = o.findIndex(function (x) { return x.getAttribute('aria-selected') === 'true'; });
      if (!SG.hidden && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp')) { ev.preventDefault(); n = (n + (ev.key === 'ArrowDown' ? 1 : o.length - 1)) % o.length; o.forEach(function (x, y) { x.setAttribute('aria-selected', y === n ? 'true' : 'false'); }); i.setAttribute('aria-activedescendant', 'mc-o' + n); o[n].scrollIntoView({ block: 'nearest' }); return; }
      if (!SG.hidden && ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); return shutS(); }
      if ((ev.key === 'Enter' && !ev.ctrlKey && !ev.metaKey) || (ev.key === 'Tab' && !SG.hidden)) { if (!SG.hidden && n >= 0) { ev.preventDefault(); return pickS(o[n]); } if (ev.key === 'Enter') { ev.preventDefault(); sq++; if (i.value.trim()) { add(k, i.value); i.value = ''; keep(); } } return; }
      if (ev.key === 'Backspace' && !i.value && ch[k].length) { ch[k].pop(); draw(k); keep(); }
    });
  });
  F.querySelectorAll('[data-add]').forEach(function (b) { b.onclick = function () { show(b.dataset.add, true); chips(b.dataset.add).querySelector('input').focus(); }; });
  // ---- المحرر
  function own() { var c = ED.cloneNode(true), s = c.querySelector('[data-sigb]'), g = document.createElement('div'); g.innerHTML = sgT2(sgv(cb)); if (s && s.textContent.replace(/\s+/g, '') === g.textContent.replace(/\s+/g, '')) s.remove(); /* توقيع لم يُمس لا يُعد نصًا */ return c.textContent.replace(/\u00a0/g, ' ').trim(); }
  function ph() { ED.classList.toggle('mt', !ED.textContent.trim() && !ED.querySelector('li,blockquote,hr,img,table')); }
  function sel() { var s = getSelection(); return s.rangeCount && ED.contains(s.anchorNode) ? s.getRangeAt(0).cloneRange() : null; }
  var last = null; function restore() { if (document.activeElement === ED && sel()) return; /* إعادة التحديد تُلغي التنسيق المختار قبل الكتابة */ ED.focus(); if (last) { var s = getSelection(); s.removeAllRanges(); s.addRange(last); } }
  function state() { last = sel() || last; F.querySelectorAll('[data-cmd]').forEach(function (b) { var c = b.dataset.cmd, on = false; if (/^(bold|italic|underline|strikeThrough|insert\w+List)$/.test(c)) try { on = document.queryCommandState(c); } catch (x) {} b.setAttribute('aria-pressed', on ? 'true' : 'false'); }); }
  document.addEventListener('selectionchange', function () { if (K.open && sel()) state(); });
  function run(c, v) { restore(); try { document.execCommand('styleWithCSS', false, c === 'foreColor'); } catch (x) {} document.execCommand(c, false, v); ph(); state(); keep(); }
  function url(v) { v = (v || '').trim(); if (!v) return ''; if (RX.test(v)) return 'mailto:' + v; if (!/^[a-z]+:/i.test(v)) v = 'https://' + v; return /^(https?:\/\/[^\s"'<>]+\.[^\s"'<>]+|mailto:[^\s"'<>]+)$/i.test(v) ? v : null; }
  F.querySelectorAll('[data-cmd]').forEach(function (b) {
    b.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
    b.onclick = function () { var c = b.dataset.cmd; if (c === 'rtl' || c === 'ltr') { ED.dir = c; ED.focus(); return keep(); } if (c === 'formatBlock') { var q = last && (last.startContainer.closest ? last.startContainer : last.startContainer.parentNode).closest('blockquote'); return q && ED.contains(q) ? run('outdent') : run(c, 'blockquote'); }
      if (c === 'createLink') { var at = last; return fxAsk(T.lnk, { input: 'https://', max: 2000, ltr: 1, ok: T.lka }).then(function (v) { var u = url(v === 'https://' ? '' : v); if (u === '') return; if (!u) return err(T.badl); err(); last = at; ED.focus(); if (last) { var s = getSelection(); s.removeAllRanges(); s.addRange(last); } if (!last || last.collapsed) { document.execCommand('insertHTML', false, '<a href="' + e(u) + '">' + e(u.replace(/^mailto:/, '')) + '</a>'); ph(); return keep(); } run(c, u); }); } run(c); };
  });
  $q('[data-color]').addEventListener('input', function () { run('foreColor', this.value); });
  function plain(el) { el.addEventListener('paste', function (ev) { var d = ev.clipboardData; if (!d) return; var f = [].slice.call(d.files || []); if (f.length && el === ED && !d.getData('text/plain')) { ev.preventDefault(); var g = f.filter(function (x) { return /^image\//.test(x.type); }); if (g.length) imgs(g); return g.length < f.length ? files(f.filter(function (x) { return g.indexOf(x) < 0; })) : 0; } var tb = el === ED && cells(d.getData('text/html')); if (tb) { ev.preventDefault(); return html(tb); } ev.preventDefault(); document.execCommand('insertText', false, d.getData('text/plain')); }); }
  plain(ED); ED.addEventListener('input', function () { ph(); keep(); }); SU.addEventListener('input', keep);
  // ---- الصور والجداول داخل النص
  var CI = /^ci-[a-z0-9]{6,20}$/, CB = $q('.mc-cb'), IF = $q('[data-imgf]'), TB = $q('[data-tbl]'), hot = null, grid = false;
  function pics() { return [].slice.call(ED.querySelectorAll('img[data-ci]')).filter(function (x) { return !x.closest('[data-sigb]'); }); }
  function spic() { return [].slice.call(ED.querySelectorAll('[data-sigb] img[data-ci]')); }
  function rich() { return [].some.call(ED.querySelectorAll('img,table'), function (x) { return !x.closest('[data-sigb]'); }); }
  function noimg(x) { var c = x.cloneNode(true); c.querySelectorAll('img').forEach(function (i) { i.remove(); }); return c.innerHTML; }
  function bin(u) { var b = atob(u.slice(u.indexOf(',') + 1)), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return new Blob([a], { type: /^data:([^;]+)/.exec(u)[1] }); }
  function html(h) { restore(); document.execCommand('insertHTML', false, h); ph(); keep(); }
  function shrink(f, mx) { // يصغّر الصورة داخل المتصفح. الشفافة تبقى PNG
    return createImageBitmap(f).then(function (b) {
      var k = Math.min(1, mx / Math.max(b.width, b.height)), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(b.width * k)); c.height = Math.max(1, Math.round(b.height * k)); var x = c.getContext('2d'); x.drawImage(b, 0, 0, c.width, c.height); var al = false;
      if (f.type !== 'image/jpeg') { var d = x.getImageData(0, 0, c.width, c.height).data; for (var i = 3; i < d.length; i += 4) if (d[i] < 250) { al = true; break; } }
      return new Promise(function (ok) { c.toBlob(function (o) { if (o) o.w = c.width; ok(o); }, al ? 'image/png' : 'image/jpeg', .85); });
    });
  }
  function imgs(l) {
    var at = last; if (pics().length + l.length > 10) return err(T.md.max); err();
    l.reduce(function (p, f) { return p.then(function () {
      return shrink(f, 1600).then(function (b) { if (!b) throw 0; var keepO = f.type === 'image/gif' || (f.type === 'image/png' && f.size <= b.size) /* صور JPG تُعاد كتابتها دائمًا لحذف بيانات الموقع */, w = b.w; if (keepO) b = f; return new Promise(function (ok, no) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.onerror = no; r.readAsDataURL(b); }).then(function (u) { if (!K.open) return; if (at) { last = at; at = null; } html('<img data-ci="ci-' + rnd().slice(0, 16) + '" src="' + u + '" alt="' + e(f.name.replace(/\.\w+$/, '')) + '" width="' + Math.min(600, w) + '">'); }); });
    }); }, Promise.resolve()).catch(function () { err(T.md.bad); }).then(drawF);
  }
  function cells(h) { // جدول منسوخ من Excel أو صفحة: النص والخانات فقط
    if (!/<table/i.test(h || '')) return ''; var t = new DOMParser().parseFromString(h, 'text/html').querySelector('table'); if (t) t.querySelectorAll('script,style').forEach(function (x) { x.remove(); }); if (!t || t.rows.length * (t.rows[0] ? t.rows[0].cells.length : 0) < 2) return '';
    return '<table><tbody>' + [].slice.call(t.rows, 0, 100).map(function (r) { return '<tr>' + [].slice.call(r.cells, 0, 15).map(function (c) { var g = c.tagName.toLowerCase(); return '<' + g + '>' + (e(c.textContent.replace(/\s+/g, ' ').trim()) || '<br>') + '</' + g + '>'; }).join('') + '</tr>'; }).join('') + '</tbody></table><div><br></div>';
  }
  function cellAt() { var r = sel(), n = r && r.startContainer; n = n && (n.nodeType === 1 ? n : n.parentNode); n = n && n.closest('td,th'); return n && ED.contains(n) ? n : null; }
  function bt(l) { return l.map(function (x) { return '<button type="button" class="btn-ghost" data-c="' + x[0] + '">' + e(x[1]) + '</button>'; }).join(''); }
  function bar(x) { // شريط الصورة أو الجدول المحدد
    if (grid || rec) return; if (x === hot && (!x || !CB.hidden)) return; ED.querySelectorAll('.on').forEach(function (i) { i.removeAttribute('class'); }); hot = x; CB.hidden = !x; if (!x) return; var m = T.md;
    if (x.tagName === 'IMG') { x.className = 'on'; CB.innerHTML = bt([['w240', m.s], ['w420', m.m], ['w600', m.l], ['alt', m.alt], ['idel', m.idel]]); } else CB.innerHTML = bt([['row', m.row], ['col', m.col], ['rdel', m.rdel], ['cdel', m.cdel], ['tdel', m.tdel]]);
  }
  function put1(c) { var g = document.createRange(), s = getSelection(); ED.focus(); g.setStart(c, 0); g.collapse(true); s.removeAllRanges(); s.addRange(g); last = g; }
  function cell(t) { var c = document.createElement(t); c.innerHTML = '<br>'; return c; }
  function tRow(r) { var n = document.createElement('tr'); [].forEach.call(r.cells, function () { n.appendChild(cell('td')); }); r.parentNode.insertBefore(n, r.nextSibling); return n; }
  function gridOff() { grid = false; TB.setAttribute('aria-expanded', 'false'); CB.hidden = true; CB.classList.remove('gr'); hot = null; }
  CB.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
  CB.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'), c = b && b.dataset.c, x = hot; if (!b) return;
    if (b.dataset.g) { var g = b.dataset.g.split('x'), h = ''; for (var i = 0; i < +g[0]; i++) { h += '<tr>'; for (var j = 0; j < +g[1]; j++) h += i ? '<td><br></td>' : '<th><br></th>'; h += '</tr>'; } gridOff(); html('<table data-new="1"><tbody>' + h + '</tbody></table><div><br></div>'); var t = ED.querySelector('table[data-new]'); if (t) { t.removeAttribute('data-new'); put1(t.rows[0].cells[0]); bar(cellAt()); } return; }
    if (c === 'stop') return hush(); if (c === 'ar-EG' || c === 'en-US') { lg = c; var o = rec; rec = null; if (o) o.abort(); return listen(); } if (!x || !ED.contains(x)) return bar(null);
    if (/^w\d+$/.test(c)) x.setAttribute('width', Math.min(+c.slice(1), x.naturalWidth || 1600)); else if (c === 'idel') { x.remove(); hot = null; CB.hidden = true; drawF(); }
    else if (c === 'alt') return fxAsk(T.md.altq, { input: x.alt, max: 200, ok: T.md.save }).then(function (v) { if (typeof v === 'string') { x.alt = v; keep(); } });
    else { var r = x.parentNode, tb = x.closest('table'), n = x.cellIndex, to = x; if (c === 'row') to = tb.rows.length < 100 ? tRow(r).cells[n] : x; else if (c === 'col') { if (r.cells.length < 15) [].forEach.call(tb.rows, function (y) { var z = y.cells[n] || y.lastElementChild; z.parentNode.insertBefore(cell(z.tagName), z.nextSibling); }); to = r.cells[n + 1] || x; } else if (c === 'rdel') { to = (tb.rows[r.rowIndex + 1] || tb.rows[r.rowIndex - 1] || { cells: [] }).cells[n]; r.remove(); } else if (c === 'cdel') { to = r.cells[n + 1] || r.cells[n - 1]; [].slice.call(tb.rows).forEach(function (y) { if (y.cells[n]) y.cells[n].remove(); }); } else to = null; if (!to) { var nx = tb.nextSibling; if (!nx) { nx = document.createElement('div'); nx.innerHTML = '<br>'; tb.parentNode.appendChild(nx); } tb.remove(); put1(nx); hot = null; CB.hidden = true; } else { put1(to); bar(to); } }
    ph(); keep();
  });
  ED.addEventListener('click', function (ev) { if (ev.target.tagName === 'IMG') { hot = null; bar(ev.target); } });
  document.addEventListener('selectionchange', function () { if (!K.open || !sel()) return; var c = cellAt(); if (c) { if (hot && hot.tagName !== 'IMG' && !CB.hidden) hot = c; else bar(c); } else if (!hot || hot.tagName !== 'IMG' || !sel().collapsed) bar(null); });
  ED.addEventListener('input', function () { if (hot && !ED.contains(hot)) bar(null); if (!AT.hidden || pics().length) drawF(); });
  ED.addEventListener('keydown', function (ev) { if (ev.key !== 'Tab' || ev.ctrlKey || ev.altKey) return; var c = cellAt(); if (!c) return; var l = [].slice.call(c.closest('table').querySelectorAll('td,th')), n = l[l.indexOf(c) + (ev.shiftKey ? -1 : 1)]; if (!n && ev.shiftKey) return; ev.preventDefault(); if (!n) { if (c.closest('table').rows.length >= 100) return; n = tRow(c.parentNode).cells[0]; keep(); } put1(n); });
  $q('[data-img]').onclick = function () { from(this, 'image', IF, imgs); }; IF.onchange = function () { var l = [].slice.call(IF.files); IF.value = ''; if (l.length) imgs(l); };
  TB.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
  TB.onclick = function () { if (grid) return gridOff(); hush(); bar(null); grid = true; TB.setAttribute('aria-expanded', 'true'); CB.hidden = false; CB.classList.add('gr'); var h = ''; for (var i = 1; i < 6; i++) for (var j = 1; j < 7; j++) h += '<button type="button" data-g="' + i + 'x' + j + '" aria-label="' + e(T.md.size.replace('%s', i).replace('%s', j)) + '"></button>'; CB.innerHTML = '<div>' + h + '</div><span aria-hidden="true"></span>'; };
  function gHi(ev) { var b = ev.target.closest && ev.target.closest('[data-g]'); if (!b) return; var g = b.dataset.g.split('x'); CB.querySelectorAll('[data-g]').forEach(function (x) { var y = x.dataset.g.split('x'); x.classList.toggle('on', +y[0] <= +g[0] && +y[1] <= +g[1]); }); CB.querySelector('span').textContent = b.getAttribute('aria-label'); } CB.addEventListener('mouseover', gHi); CB.addEventListener('focusin', gHi);
  // ---- الإملاء بالصوت: يحوّله المتصفح، ولا يمر الصوت بالمنصة
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition, MI = $q('[data-mic]'), rec = null, lg = '';
  function hush() { var o = rec; rec = null; if (grid) gridOff(); if (o) { o.stop(); MI.setAttribute('aria-pressed', 'false'); CB.hidden = true; hot = null; } }
  function listen() {
    var o = new SR(); rec = o; o.lang = lg; o.interimResults = true; o.continuous = true; MI.setAttribute('aria-pressed', 'true'); CB.hidden = false; CB.innerHTML = '<span class="mc-li"><i></i><bdi></bdi></span>' + bt([['ar-EG', T.md.ar], ['en-US', T.md.en], ['stop', T.md.stop]]); CB.querySelector('[data-c="' + lg + '"]').setAttribute('aria-pressed', 'true'); var s = CB.querySelector('bdi'); s.textContent = T.md.lis;
    o.onresult = function (ev) { var t = ''; for (var i = ev.resultIndex; i < ev.results.length; i++) { var v = ev.results[i][0].transcript; if (!ev.results[i].isFinal) t += v; else if (K.open && v.trim()) { restore(); var g = sel(), p = g && g.startContainer.nodeType === 3 ? g.startContainer.data.slice(0, g.startOffset) : ''; document.execCommand('insertText', false, (p && !/\s$/.test(p) ? ' ' : '') + v.trim()); ph(); keep(); } } if (rec === o) s.textContent = t || T.md.lis; };
    o.onerror = function (ev) { if (rec !== o || /aborted|no-speech/.test(ev.error)) return; hush(); err(/not-allowed|service/.test(ev.error) ? T.md.mno : T.md.merr); };
    o.onend = function () { if (rec !== o) return; if (!K.open) return hush(); try { o.start(); } catch (x) { hush(); } }; // يتوقف المتصفح بعد صمت قصير، فنكمل حتى يوقفه العضو
    try { o.start(); } catch (x) { hush(); err(T.md.merr); }
  }
  if (SR) { MI.hidden = false; MI.addEventListener('mousedown', function (ev) { ev.preventDefault(); }); MI.onclick = function () { if (rec) return hush(); err(); hush(); var t = own(), a = (t.match(/[\u0600-\u06ff]/g) || []).length, b = (t.match(/[a-z]/gi) || []).length; lg = (a === b ? document.documentElement.lang === 'ar' : a > b) ? 'ar-EG' : 'en-US'; var ok = 0; try { ok = localStorage.getItem('mi_mic'); } catch (x) {} if (ok) return listen(); var at = last; fxAsk(T.md.ask, { ok: T.md.yes }).then(function (y) { if (!y) return; try { localStorage.setItem('mi_mic', '1'); } catch (x) {} last = at; listen(); }); }; }
  // ---- مساعد الكتابة: يقترح، والعضو يقرر
  var AI = $q('.mc-ai:not(.mc-tp)'), AR = AI && AI.querySelector('.mc-ar'), aq = 0;
  function bodyT() { var c = ED.cloneNode(true), s = c.querySelector('[data-sigb]'); if (s) s.remove(); c.style.cssText = 'position:fixed;inset-inline-start:0;top:0;width:600px;opacity:0;pointer-events:none;white-space:pre-wrap'; c.removeAttribute('contenteditable'); c.removeAttribute('role'); K.appendChild(c); var t = c.innerText; c.remove(); return t.replace(/\u00a0/g, ' ').replace(/\n{3,}/g, '\n\n').trim(); }
  function aiOff() { aq++; if (!AI) return; AR.innerHTML = ''; AI.querySelectorAll('[data-ai]').forEach(function (b) { b.disabled = false; }); }
  function put(t) { var s = ED.querySelector('[data-sigb]'), old = ED.innerHTML; if (s) s.remove(); ED.innerHTML = t.split('\n').map(function (l) { return '<div>' + (l.trim() ? e(l) : '<br>') + '</div>'; }).join(''); if (s) { ED.insertAdjacentHTML('beforeend', '<div><br></div>'); ED.appendChild(s); } last = null; ph(); keep(); return old; }
  function aiGo(op) {
    var inp = AI.querySelector('input'), tx = bodyT(), s = ++aq, cx = cur; err(); if (op === 'write' && !inp.value.trim()) return inp.focus(); AR.innerHTML = '<p role="status">' + e(T.aiw) + '</p><div class="mi-sk"></div>'; AI.querySelectorAll('[data-ai]').forEach(function (b) { b.disabled = true; });
    var d = new FormData(), a = { action: 'ai', op: op, text: tx, ask: inp.value, re: cur.re || '', box: cur.re ? box : cb }; for (var k in a) d.append(k, a[k]);
    fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) {
      if (s !== aq || cur !== cx) return; AI.querySelectorAll('[data-ai]').forEach(function (b) { b.disabled = false; }); if (!j.ok) { AR.innerHTML = '<p class="mi-er" role="alert">' + e(j.error || T.err) + '</p>'; return; } var by = j.by ? '<p class="mi-mu">' + e(j.by) + '</p>' : '';
      if (op === 'subj') { AR.innerHTML = '<p>' + e(T.ais) + '</p><div class="mc-ao">' + j.lines.map(function (l) { return '<button type="button" class="btn-ghost" data-su dir="auto">' + e(l) + '</button>'; }).join('') + '</div>' + by; AR.querySelectorAll('[data-su]').forEach(function (b, i) { b.onclick = function () { SU.value = j.lines[i].slice(0, 250); keep(); aiOff(); SU.focus(); }; }); return; }
      AR.innerHTML = '<div class="mc-a2">' + (tx ? '<div><h4>' + e(T.aio) + '</h4><div dir="auto">' + e(tx) + '</div></div>' : '') + '<div class="nw"><h4>' + e(T.ain) + '</h4><div dir="auto">' + e(j.text) + '</div></div></div>' + (/\[[^\]\n]{2,80}\]/.test(j.text) ? '<p>' + e(T.aip) + '</p>' : '') + (ED.querySelector('b,i,u,s,strong,em,ul,ol,a,blockquote,font,span[style],img,table') && tx ? '<p class="mi-mu">' + e(T.aif) + '</p>' : '') + by + '<div class="mi-ln"><button type="button" class="btn-primary" data-use>' + e(T.aiu) + '</button><button type="button" class="btn-ghost" data-no>' + e(T.aix) + '</button></div>'; AR.scrollIntoView({ block: 'nearest' });
      AR.querySelector('[data-no]').onclick = function () { aiOff(); ED.focus(); };
      AR.querySelector('[data-use]').onclick = function () { var old = put(j.text); inp.value = ''; AR.innerHTML = '<div class="mi-ln" role="status"><span>' + e(T.aiz) + '</span><button type="button" class="btn-ghost" data-bk>' + e(T.aib) + '</button></div>'; AR.querySelector('[data-bk]').onclick = function () { ED.innerHTML = old; last = null; ph(); keep(); aiOff(); ED.focus(); }; ED.focus(); };
    });
  }
  if (AI) { AI.querySelectorAll('[data-ai]').forEach(function (b) { b.onclick = function () { aiGo(b.dataset.ai); }; }); AI.querySelector('input').addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && !ev.ctrlKey && !ev.metaKey) { ev.preventDefault(); if (!AI.querySelector('[data-ai=write]').disabled) aiGo('write'); } }); $q('[data-aib]').onclick = function () { panel(this, AI, AI.hidden); if (!AI.hidden) AI.querySelector('input').focus(); }; }
  // ---- المرفقات
  function sz(n) { return n < 1048576 ? Math.max(1, Math.round(n / 1024)) + ' ' + T.kb : (n / 1048576).toFixed(1) + ' MB'; }
  function sum() { return pics().concat(spic()).reduce(function (a, x) { return a + Math.floor((x.src.length - x.src.indexOf(',')) * .75); }, fs.reduce(function (a, f) { return a + f.size; }, 0)); }
  // يمسح موقع التصوير من صورة JPG دون إعادة ضغطها. يعيد null إن لم يكن فيها موقع
  function noGps(f) {
    return f.arrayBuffer().then(function (a) {
      var v = new DataView(a), u = new Uint8Array(a), p = 2, hit = false; if (a.byteLength < 4 || v.getUint16(0) !== 0xFFD8) return null;
      while (p + 4 <= a.byteLength && u[p] === 0xFF && u[p + 1] !== 0xDA) {
        var n = v.getUint16(p + 2), end = Math.min(a.byteLength, p + 2 + n), h = String.fromCharCode.apply(null, u.subarray(p + 4, Math.min(end, p + 32)));
        if (u[p + 1] === 0xE1 && h.indexOf('http://ns.adobe.com/') === 0) { var tx = new TextDecoder('latin1').decode(u.subarray(p, end)); if (/GPS|exif:gps/i.test(tx)) { u.fill(32, p + 4, end); hit = true; } }
        if (u[p + 1] === 0xE1 && h.indexOf('Exif') === 0) { var b = p + 10, le = u[b] === 0x49, d = b + v.getUint32(b + 4, le), c = v.getUint16(d, le);
          for (var i = 0; i < c; i++) { var q = d + 2 + i * 12; if (v.getUint16(q, le) !== 0x8825) continue; var g = b + v.getUint32(q + 8, le), m = v.getUint16(g, le);
            for (var j = 0; j < m; j++) { var r = g + 2 + j * 12, ln = v.getUint32(r + 4, le) * ([0, 1, 1, 2, 4, 8, 1, 1, 2, 4, 8][v.getUint16(r + 2, le)] || 1); if (ln > 4) { var o = b + v.getUint32(r + 8, le); if (o + ln <= end) u.fill(0, o, o + ln); } u.fill(0, r, r + 12); }
            if (m) hit = true; v.setUint16(g, 0, le); } }
        if (n < 2) break; p = p + 2 + n;
      }
      return hit ? new File([u], f.name, { type: f.type }) : null;
    }).catch(function () { return null; });
  }
  var LK = AT.querySelector('.mc-lk'), LB = LK.querySelector('button'); LK.querySelector('p').textContent = T.lb.ask; LB.textContent = T.lb.go;
  function link(ids) { var d = new FormData(); d.append('action', 'share'); d.append('box', box); d.append('ids', JSON.stringify(ids)); return fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) { if (!j.ok) throw new Error(j.error || T.err); var s = (j.n > 1 ? T.lb.lkn : T.lb.lk).replace('%1$s', function () { return j.n > 1 ? j.n : j.name; }).replace('%2$s', j.size); var g = ED.querySelector('[data-sigb]'), h = '<div dir="auto"><a href="' + e(j.url) + '">' + e(s) + '</a></div>'; if (g) g.insertAdjacentHTML('beforebegin', h); else ED.insertAdjacentHTML('beforeend', h); ph(); keep(); say(T.lb.ok); }); }
  // يرفع أكبر الملفات أولًا حتى يتسع الباقي داخل الرسالة
  LB.onclick = function () {
    var l = fs.slice().sort(function (a, b) { return b.size - a.size; }), n = sum(), up = [], cx = cur, bad = null; l.forEach(function (f) { if (n > MX) { up.push(f); n -= f.size; } }); up.forEach(function (f) { if (f.size > T.mx) bad = f; }); if (!up.length) return;
    if (bad) return err(T.lb.max.replace('%1$s', function () { return bad.name; }).replace('%2$s', sz(T.mx))); LB.disabled = true; GO.disabled = true; var ids = [], tot = up.reduce(function (a, f) { return a + f.size; }, 0), dn = 0;
    up.reduce(function (p, f) { return p.then(function () { return new Promise(function (ok, no) { var x = new XMLHttpRequest(), d = new FormData(); d.append('action', 'upload'); d.append('folder', T.lb.dir); d.append('files[]', f, f.name); x.open('POST', T.mu); x.setRequestHeader('Accept', 'application/json'); x.setRequestHeader('X-CSRF-Token', T.csrf); x.setRequestHeader('X-WS-ID', T.ws); x.upload.onprogress = function (ev) { LB.textContent = T.lb.up.replace('%s', Math.min(99, Math.round((dn + ev.loaded) / tot * 100))).replace('%%', '%'); }; x.onerror = function () { no(new Error(T.err)); }; x.onload = function () { var j; try { j = JSON.parse(x.responseText); } catch (z) { j = {}; } if (!j.ok || !j.items || !j.items[0]) return no(new Error(j.error || T.err)); dn += f.size; ids.push(j.items[0].id); ok(); }; x.send(d); }); }); }, Promise.resolve())
      .then(function () { if (cx !== cur || !K.open) return; return link(ids).then(function () { fs = fs.filter(function (f) { return up.indexOf(f) < 0; }); }); }).catch(function (x) { err(x.message); }).then(function () { LB.disabled = false; GO.disabled = false; LB.textContent = T.lb.go; var m = E.textContent; drawF(); if (m && m !== T.big) err(m); });
  };
  // مصدر الملف أو الصورة: رفع جديد أو مكتبة الوسائط أو OneDrive
  var SM = document.createElement('div'), smB = null; SM.className = 'mc-src'; SM.id = 'mc-src'; SM.setAttribute('popover', 'auto'); SM.setAttribute('role', 'menu'); F.appendChild(SM);
  function wait(on) { var b = $q('[data-file]'); b.disabled = on; b.setAttribute('aria-busy', on ? 'true' : 'false'); if (on) SV.textContent = T.sr.w; else if (SV.textContent === T.sr.w) SV.textContent = ''; }
  function grab(l) { return Promise.all(l.map(function (x) { return fetch(x.url).then(function (r) { if (!r.ok) throw new Error(T.err); return r.blob(); }).then(function (b) { return new File([b], x.name, { type: x.mime || b.type }); }); })); }
  function from(b, k, inp, put) {
    var im = k === 'image', li = $q('[data-lib]'), od = $q('[data-od]'), cx = cur; if (!li && (im || !od) || !SM.showPopover) return inp.click();
    if (smB === b) return SM.hidePopover();
    var row = function (at, i, t, d) { return '<button type="button" role="menuitem" data-s="' + at + '"><i aria-hidden="true">' + ic(i, 'w-5 h-5') + '</i><span><b>' + e(t) + '</b><small>' + e(d) + '</small></span></button>'; };
    SM.innerHTML = row('f', 'upload', T.sr.f, im ? T.sr.id : T.sr.fd) + (li ? row('l', im ? 'image' : 'folder', T.sr.l, T.sr.ld) : '') + (od && !im ? row('o', 'cloud', T.sr.o, T.sr.od) : ''); SM.setAttribute('aria-label', b.getAttribute('aria-label') || b.textContent.trim());
    SM.querySelectorAll('button').forEach(function (x) { x.onclick = function () {
      var s = x.dataset.s; SM.hidePopover(); if (s === 'f') return inp.click(); if (s === 'o') return od.click(); if (!im) return li.click();
      window.mediaPick({ accept: 'image', multiple: true, public: false }).then(function (l) { if (!l || !l.length || cx !== cur || !K.open) return; wait(true); return grab(l.slice(0, 10)).then(function (a) { if (cx === cur && K.open) return put(a); }).catch(function (z) { (put === sgAdd ? sgN : err)(z.message); }).then(function () { wait(false); }); });
    }; });
    SM.showPopover(); smB = b; b.setAttribute('aria-expanded', 'true'); var r = b.getBoundingClientRect(), w = SM.offsetWidth, h = SM.offsetHeight, up = r.top - h - 8 > 8;
    SM.style.top = (up ? r.top - h - 8 : Math.min(r.bottom + 8, innerHeight - h - 8)) + 'px'; SM.style.left = Math.max(8, Math.min(document.documentElement.dir === 'rtl' ? r.right - w : r.left, innerWidth - w - 8)) + 'px'; SM.querySelector('button').focus();
  }
  SM.addEventListener('toggle', function (ev) { if (ev.newState !== 'closed' || !smB) return; var b = smB; b.setAttribute('aria-expanded', 'false'); if (SM.contains(document.activeElement) || document.activeElement === document.body) b.focus(); setTimeout(function () { if (smB === b) smB = null; }, 60); });
  SM.addEventListener('keydown', function (ev) { var d = { ArrowDown: 1, ArrowUp: -1 }[ev.key]; if (!d) return; ev.preventDefault(); var a = [].slice.call(SM.children); a[(a.indexOf(document.activeElement) + d + a.length) % a.length].focus(); });
  var LI = $q('[data-lib]'); if (LI) LI.onclick = function () {
    var cx = cur; window.mediaPick({ multiple: true, public: false }).then(function (l) {
      if (!l || !l.length || cx !== cur || !K.open) return; var n = sum(), big = [], jobs = []; err();
      l.forEach(function (x) { if (n + x.size > MX || fs.length + jobs.length >= 20) return big.push(x.id); n += x.size; jobs.push(fetch(x.url).then(function (r) { if (!r.ok) throw new Error(T.err); return r.blob(); }).then(function (b) { if (b.size !== x.size) throw new Error(T.err); return new File([b], x.name, { type: x.mime }); })); });
      if (big.length && !T.mu) { big = []; err(T.big); } LI.disabled = true; wait(true);
      return Promise.all(jobs).then(function (a) { if (cx !== cur || !K.open) return; if (a.length) files(a); if (big.length) return fxAsk(T.lb.lib, { title: T.lb.go, ok: T.lb.go }).then(function (y) { if (y && cx === cur && K.open) return link(big); }); }).catch(function (x) { err(x.message); }).then(function () { LI.disabled = false; wait(false); });
    });
  };
  // ---- OneDrive: التصفح والاختيار من مكتبة الوسائط. الملف يصل إلى المتصفح ثم يُعامل كأي مرفق
  var OB = $q('[data-od]'), OD = null; if (OB) OB.onclick = function () { var cx = cur; window.mediaLoad(function () { if (!OD && cx === cur && K.open) drive(cx); }, function () { err(T.err); }); };
  function drive(cx) {
    var ex; OD = document.createElement('dialog'); OD.className = 'od-d'; OD.setAttribute('aria-labelledby', 'od-h'); OD.dataset.ownGuard = '1';
    OD.innerHTML = '<div class="od-b"><header><h2 id="od-h">OneDrive</h2><button type="button" class="btn-ghost dlg-x" data-x aria-label="' + e(MEDIA.od.close) + '">×</button></header><div class="od-m"></div></div>'; K.parentNode.appendChild(OD);
    OD.querySelector('[data-x]').onclick = function () { if (!ex.busy()) OD.close(); }; OD.addEventListener('cancel', function (ev) { if (ev.target === OD && ex.busy()) ev.preventDefault(); });
    OD.addEventListener('close', function (ev) { if (ev.target !== OD) return; ex.end(); OD.remove(); OD = null; if (K.open) OB.focus(); }); OD.showModal();
    ex = window.Media.drive(OD.querySelector('.od-m'), { add: MEDIA.od.att, max: 20 - fs.length - pics().length, maxT: T.md.max20, one: function (x, u) { return fetch(u({ ajax: 'file', id: x.i })).then(function (q) { return q.ok ? q.blob() : q.json().then(function (j) { throw new Error(j.error || T.err); }, function () { throw new Error(T.err); }); }).then(function (b) { return new File([b], x.n, { type: x.m }); }); }, done: function (l) { if (OD) OD.close(); if (cx === cur && K.open) { err(); files(l); } } });
  }
  function files(l) { l.forEach(function (f) { if (fs.some(function (x) { var o = x.mo || x; return o.name === f.name && o.size === f.size; })) return; fs.push(f); function gp() { if (f.type === 'image/jpeg') noGps(f).then(function (n) { var i = fs.indexOf(f); if (!n || i < 0) return; n.mo = f; n.gp = 1; fs[i] = n; drawF(); }); } if (f.size <= 1048576) gp(); if (/^image\/(jpeg|png|webp)$/.test(f.type) && f.size > 1048576) shrink(f, 2000).then(function (b) { var i = fs.indexOf(f); if (i < 0) return; if (!b || b.size > f.size * .8) return gp(); /* لم يفد التصغير: نحذف الموقع من الأصل */ var n = new File([b], f.name.replace(/\.\w+$/, '') + (b.type === 'image/png' ? '.png' : '.jpg'), { type: b.type }); n.mo = f; fs[i] = n; drawF(); }).catch(gp); }); drawF(); }
  function drawF() { AT.hidden = !fs.length && !pics().length; var u = AT.querySelector('ul'), n = sum(); u.innerHTML = ''; fs.forEach(function (f, i) { var li = document.createElement('li'); li.innerHTML = '<bdi>' + e(f.name) + '</bdi><small>' + e(sz(f.size)) + (f.gp ? ' · ' + e(T.lb.gps) : f.mo ? ' · ' + e(T.md.shr.replace('%s', sz(f.mo.size))) : '') + '</small>' + (f.mo ? '<button type="button" class="mc-or">' + e(T.md.orig) + '</button>' : '') + '<button data-r type="button" aria-label="' + e(T.rmv.replace('%s', function () { return f.name; })) + '">×</button>'; li.querySelector('[data-r]').onclick = function () { fs.splice(i, 1); drawF(); }; if (f.mo) li.querySelector('.mc-or').onclick = function () { fs[i] = f.mo; drawF(); }; u.appendChild(li); }); if (MH.files) MH.files(u, fs); var s = AT.querySelector('span'); s.textContent = T.used.replace('%s', (n ? Math.max(0.1, n / 1048576) : 0).toFixed(1)); s.classList.toggle('bad', n > MX); LK.hidden = !(n > MX && T.mu && fs.length); if (n > MX && LK.hidden) err(T.big); else if (E.textContent === T.big) err(); }
  $q('[data-file]').onclick = function () { from(this, 'any', FI); }; FI.onchange = function () { files([].slice.call(FI.files)); FI.value = ''; };
  var dz = $q('.mc-dz'), dn = 0; function hasF(ev) { return ev.dataTransfer && [].indexOf.call(ev.dataTransfer.types, 'Files') >= 0; }
  K.addEventListener('dragenter', function (ev) { if (hasF(ev)) { dn++; dz.hidden = false; } }); K.addEventListener('dragleave', function (ev) { if (hasF(ev) && --dn <= 0) { dn = 0; dz.hidden = true; } }); K.addEventListener('dragover', function (ev) { if (hasF(ev)) ev.preventDefault(); }); K.addEventListener('drop', function (ev) { if (!hasF(ev)) return; ev.preventDefault(); dn = 0; dz.hidden = true; files([].slice.call(ev.dataTransfer.files)); });
  // ---- المسودة: على هذا الجهاز فقط، سبعة أيام
  function dk() { return 'mid|' + T.uid + '|' + T.ws + '|' + (cur.re ? box + '|' + (cur.fwd ? 'f' : 'r') + '|' + cur.re : cur.pre ? 'p' + hx(JSON.stringify(cur.pre)) : 'new' + (cur.k || '')); } // للرسالة الجاهزة مسودتها، فلا تمحو مسودة رسالتك الجديدة
  function hx(s) { var h = 5381; for (var i = 0; i < s.length; i++) h = (h * 33 ^ s.charCodeAt(i)) >>> 0; return h.toString(36) + s.length; }
  function full() { return own() || pics().length || ED.querySelector('table') || SU.value.trim() && !cur.re || ['to', 'cc', 'bcc'].some(function (k) { return ch[k].length || chips(k).querySelector('input').value.trim(); }); }
  function drop() { clearTimeout(svT); try { localStorage.removeItem(dk()); } catch (x) {} SV.textContent = ''; }
  function save(f) { clearTimeout(svT); if ((!K.open && f !== 1) || window.noDraft) return; try { if (!full()) return drop(); localStorage.setItem(dk(), JSON.stringify({ t: Date.now(), c: ch, s: SU.value, h: noimg(ED), b: cb, d: ED.dir, i: $q('[data-imp]').value })); SV.textContent = T.saved; } catch (x) {} }
  function keep() { SV.textContent = ''; clearTimeout(svT); svT = setTimeout(save, 700); }
  try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf('mid|') === 0) { var v = JSON.parse(localStorage.getItem(k) || '{}'); if (!v.t || Date.now() - v.t > 6048e5) localStorage.removeItem(k); } }); } catch (x) {}
  // وسوم المسودة المحفوظة تُنظَّف قبل وضعها في الصفحة
  function sgT2(h) { return h.replace(/<img\b[^>]*>/gi, ''); }
  // ---- التوقيع: كما لُصق. يُحذف ما ينفّذ أوامر فقط، والخادم يعيد الفحص نفسه عند الحفظ والإرسال
  var SK = /^(SCRIPT|STYLE|IFRAME|FRAME|OBJECT|EMBED|FORM|INPUT|BUTTON|TEXTAREA|SELECT|SVG|MATH|TEMPLATE|NOSCRIPT|TITLE|META|LINK|BASE|XML|AUDIO|VIDEO)$/i, SA = /^(align|valign|width|height|border|cellpadding|cellspacing|bgcolor|color|face|size|dir|colspan|rowspan|span|nowrap|alt|title|lang|start|type|hspace|vspace|style|data-ci|data-miss|href|src)$/;
  function sgSafe(h) { var d = typeof h === 'string' ? new DOMParser().parseFromString(h, 'text/html') : h; [].slice.call(d.body.querySelectorAll('*')).forEach(function (x) { if (SK.test(x.tagName)) return x.remove(); if (x.tagName.indexOf(':') > 0) { while (x.firstChild) x.before(x.firstChild); return x.remove(); }
      [].slice.call(x.attributes).forEach(function (a) { if (!SA.test(a.name) || (a.name === 'href' && !/^(https?:\/\/|mailto:|tel:)/i.test(a.value.trim())) || (a.name === 'src' && !/^(https:\/\/|data:image\/(png|jpeg|gif);base64,)/i.test(a.value)) || (a.name === 'style' && /url\s*\(|expression|javascript|position\s*:/i.test(a.value))) { if (a.name === 'style') { var st = a.value.split(';').filter(function (y) { return !/url\s*\(|expression|javascript|position\s*:/i.test(y); }).join(';'); x.setAttribute('style', st); } else x.removeAttribute(a.name); } });
      if (x.tagName === 'IMG' && !x.getAttribute('src') && !x.hasAttribute('data-miss')) x.remove(); });
    var cm = d.createNodeIterator(d.body, NodeFilter.SHOW_COMMENT), cn, cl = []; while ((cn = cm.nextNode())) cl.push(cn); cl.forEach(function (n) { n.remove(); }); return d.body.innerHTML; }
  // Word وOutlook يكتبان التنسيق في <style>: ننقله إلى العناصر نفسها لأن برامج البريد تحذف <style>
  function sgCss(d) { [].slice.call(d.querySelectorAll('style')).forEach(function (el) { var sh; try { sh = new CSSStyleSheet(); sh.replaceSync(el.textContent.replace(/<!--|-->/g, '')); } catch (x) { return; }
      [].slice.call(sh.cssRules).forEach(function (r) { if (!r.selectorText || /:/.test(r.selectorText)) return; var l; try { l = d.body.querySelectorAll(r.selectorText); } catch (x) { return; } [].forEach.call(l, function (x) { var own = x.getAttribute('style') || ''; for (var i = 0; i < r.style.length; i++) { var k = r.style[i]; if (!x.style.getPropertyValue(k) || (x.__c || {})[k]) { x.style.setProperty(k, r.style.getPropertyValue(k)); (x.__c = x.__c || {})[k] = 1; } } if (own && own.indexOf('mso-') >= 0) x.setAttribute('style', x.getAttribute('style')); }); }); }); }
  // Outlook على ويندوز لا يعطي المتصفح ملف الصورة، لكنها موجودة داخل نسخة RTF بالترتيب نفسه
  function rtfI(r) { var o = [], m, rx = /\{\\pict[\s\S]+?\\bliptag-?\d+(?:\\blipupi-?\d+)?(?:\{\\\*\\blipuid\s?[\da-fA-F]+)?[\s}]*?([\da-fA-F\s]{40,})\}/g; if (!r || r.length > 2e7) return o; while ((m = rx.exec(r))) { var t = /\\pngblip/.test(m[0]) ? 'png' : /\\jpegblip/.test(m[0]) ? 'jpeg' : ''; if (!t) continue; var hx0 = m[1].replace(/\s/g, ''), b = ''; for (var i = 0; i < hx0.length - 1; i += 2) b += String.fromCharCode(parseInt(hx0.substr(i, 2), 16)); o.push('data:image/' + t + ';base64,' + btoa(b)); } return o; }
  var SE = SB.querySelector('iframe.mc-se'), SH = SB.querySelector('.mc-sh'), SN = SB.querySelector('.mc-sn'), SF = SB.querySelector('[data-sf]'), slot = null, sgOld = null, sgBs = '';
  function sgB() { return SE.contentDocument.body; }
  function sgN(m) { SN.hidden = !m; SN.textContent = m || ''; sgH(); }
  function sgH() { try { var b = sgB(), hh = SE.contentDocument.documentElement; hh.style.zoom = 1; var z = Math.min(1, SE.clientWidth / Math.max(1, hh.scrollWidth)); hh.style.zoom = z < 1 ? Math.max(.45, z) : ''; SE.style.height = Math.min(420, Math.max(120, Math.ceil(b.getBoundingClientRect().height * (z < 1 && !CSS.supports('zoom', '1') ? z : 1)) + 30)) + 'px'; } catch (x) {} if (MH.sgchg) MH.sgchg(); }
  MH.sgbody = sgB; MH.sgsafe = sgSafe; MH.sgh = sgH; MH.sgbase = function () { sgBs = sgB().innerHTML; }; MH.sgkey = function () { return cb + '#' + (MH.sgid ? MH.sgid() : 1); };
  function sgM() { var n = sgB().querySelectorAll('img[data-miss]').length; sgN(n ? T.sgx.miss.replace('%s', n) : ''); return n; }
  function sgBlank(x) { var w = parseInt(x.getAttribute('width') || x.style.width, 10) || 120, h = parseInt(x.getAttribute('height') || x.style.height, 10) || 50; x.setAttribute('data-miss', '1'); x.setAttribute('src', 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'); if (!x.hasAttribute('width') && !x.style.width) x.setAttribute('width', w); if (!x.hasAttribute('height') && !x.style.height) x.setAttribute('height', h); x.title = T.sgx.pick; }
  function sgIn(h, rtf, files) { var d = new DOMParser().parseFromString(h, 'text/html'); sgCss(d); var im = [].slice.call(d.body.querySelectorAll('img')), loc = im.filter(function (x) { return !/^(https:|data:image\/)/i.test(x.getAttribute('src') || ''); }), rs = rtfI(rtf), jobs = [];
    im.forEach(function (x) { x.removeAttribute('srcset'); if (/^http:/i.test(x.getAttribute('src') || '')) { x.setAttribute('src', x.getAttribute('src').replace(/^http:/i, 'https:')); loc = loc.filter(function (y) { return y !== x; }); } });
    loc.forEach(function (x, i) { var u = rs.length >= loc.length ? rs[i] : ''; if (u) { x.setAttribute('src', u); x.setAttribute('data-ci', 'ci-' + rnd().slice(0, 16)); } else if (files && files.length === loc.length && files.length) jobs.push(sgF(files[i]).then(function (v) { x.setAttribute('src', v); x.setAttribute('data-ci', 'ci-' + rnd().slice(0, 16)); }, function () { sgBlank(x); })); else sgBlank(x); });
    im.forEach(function (x) { var s = x.getAttribute('src') || ''; if (/^data:image\/(png|jpeg|gif);base64,/i.test(s) && !x.hasAttribute('data-ci') && !x.hasAttribute('data-miss')) x.setAttribute('data-ci', 'ci-' + rnd().slice(0, 16)); else if (/^data:/i.test(s) && !/^data:image\/(png|jpeg|gif)/i.test(s)) jobs.push(fetch(s).then(function (r) { return r.blob(); }).then(sgF).then(function (v) { x.setAttribute('src', v); x.setAttribute('data-ci', 'ci-' + rnd().slice(0, 16)); }, function () { sgBlank(x); })); });
    return Promise.all(jobs).then(function () { var o = sgSafe(d); return /<table/i.test(o) && !/\bdir=|direction\s*:/i.test(o) ? '<div dir="ltr">' + o + '</div>' : o; }); }
  // ملف صورة: PNG وJPG وGIF كما هي، وغيرها يتحول إلى PNG
  function sgF(f) { return (/^image\/(png|jpeg|gif)$/.test(f.type) ? Promise.resolve(f) : createImageBitmap(f).then(function (b) { var c = document.createElement('canvas'); c.width = b.width; c.height = b.height; c.getContext('2d').drawImage(b, 0, 0); return new Promise(function (ok) { c.toBlob(ok, 'image/png'); }); })).then(function (b) { return new Promise(function (ok, no) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.onerror = no; r.readAsDataURL(b); }); }); }
  function sgPut(h) { sgB().focus(); SE.contentDocument.execCommand('insertHTML', false, '<br id="sgm">'); var m = SE.contentDocument.getElementById('sgm'), t = SE.contentDocument.createElement('div'); t.innerHTML = h; if (!m) { sgB().append.apply(sgB(), [].slice.call(t.childNodes)); } else { var top = m; while (top.parentNode !== sgB()) top = top.parentNode; var solo = /<(table|div|p)\b/i.test(h); [].slice.call(t.childNodes).forEach(function (n) { solo ? top.before(n) : m.before(n); }); m.remove(); if (solo && top.parentNode && !top.textContent.trim() && !(top.querySelector && top.querySelector('img,table'))) top.remove(); } [].forEach.call(sgB().querySelectorAll('img'), function (i) { i.onload = sgH; }); sgM(); }
  function sgOpen(h) { var d = SE.contentDocument; d.open(); d.write('<!doctype html><html><head><style>body{margin:12px;font:14px/normal Arial,Tahoma,sans-serif;color:#222;background:#fff;outline:0;min-height:90px}img[data-miss]{outline:2px dashed #B42318;background:#fdecea;cursor:pointer}</style></head><body></body></html>'); d.close(); var b = d.body; b.contentEditable = 'true'; b.setAttribute('role', 'textbox'); b.setAttribute('aria-multiline', 'true'); b.setAttribute('aria-label', SE.title); b.dir = 'auto'; b.innerHTML = sgSafe(h || ''); sgBs = b.innerHTML; sgOld = null; SH.hidden = true; SE.hidden = false; $q('[data-sh]').setAttribute('aria-pressed', 'false'); $q('[data-sp]').setAttribute('aria-pressed', 'false'); sgN(''); [].forEach.call(b.querySelectorAll('img'), function (i) { i.onload = sgH; }); if (MH.sgshown) MH.sgshown(h || '');
    b.addEventListener('input', sgH); b.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.preventDefault(); $q('[data-sc]').onclick(); } }); b.addEventListener('click', function (ev) { var x = ev.target.closest && ev.target.closest('img[data-miss]'); if (x) { slot = x; SF.click(); } else if (ev.target.closest && ev.target.closest('a')) ev.preventDefault(); });
    b.addEventListener('paste', function (ev) { var c = ev.clipboardData; if (!c) return; var hh = c.getData('text/html'), fl = [].slice.call(c.files || []).filter(function (f) { return /^image\//.test(f.type); }); if (!hh && !fl.length) return; ev.preventDefault(); if (!hh || (fl.length && !new DOMParser().parseFromString(hh, 'text/html').body.textContent.trim() && !/https:\/\//.test(hh))) return sgAdd(fl); sgIn(hh, c.getData('text/rtf'), fl).then(sgPut).catch(function () { sgN(T.err); }); }); }
  function sgAdd(l) { return l.reduce(function (p, f) { return p.then(function () { return sgF(f).then(function (u) { if (slot && slot.isConnected) { slot.setAttribute('src', u); slot.setAttribute('data-ci', 'ci-' + rnd().slice(0, 16)); slot.removeAttribute('data-miss'); slot.removeAttribute('title'); slot = sgB().querySelector('img[data-miss]'); sgM(); } else { slot = null; sgPut('<img src="' + u + '" data-ci="ci-' + rnd().slice(0, 16) + '" alt="">'); } }); }); }, Promise.resolve()).catch(function () { sgN(T.sgx.bad); }); }
  SF.onchange = function () { var l = [].slice.call(this.files); this.value = ''; if (l.length) sgAdd(l); };
  $q('[data-si]').onclick = function () { slot = null; from(this, 'image', SF, sgAdd); };
  function sgCode(on) { $q('[data-sh]').setAttribute('aria-pressed', on ? 'true' : 'false'); if (on) { SH.value = ''; SH.hidden = false; SE.hidden = true; SH.focus(); return Promise.resolve(); } var v = SH.value.trim(); SH.hidden = true; SE.hidden = false; return v ? sgIn(v, '', []).then(function (h) { sgB().innerHTML = h; [].forEach.call(sgB().querySelectorAll('img'), function (i) { i.onload = sgH; }); sgM(); }) : Promise.resolve(); }
  $q('[data-sh]').onclick = function () { if (sgOld !== null) return; sgCode(SH.hidden); };
  function sgPost(test) { var d = new FormData(); d.append('action', 'sig'); d.append('box', cb); if (MH.sgid) d.append('sid', MH.sgid()); if (test) d.append('test', '1'); d.append('html', sgB().innerHTML); var cd = !test && MH.sgcard && MH.sgcard(); if (cd) d.append('card', cd); return fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }); }
  $q('[data-sp]').onclick = function () { var b = this; if (sgOld !== null) { sgB().innerHTML = sgOld; sgOld = null; sgB().contentEditable = 'true'; b.setAttribute('aria-pressed', 'false'); return sgM(); } (SH.hidden ? Promise.resolve() : sgCode(false)).then(function () { if (sgM()) return; b.disabled = true; return sgPost(1).then(function (j) { b.disabled = false; if (!j.ok) return sgN(j.error || T.err); sgOld = sgB().innerHTML; sgB().innerHTML = j.html; sgB().contentEditable = 'false'; b.setAttribute('aria-pressed', 'true'); sgH(); }); }); };
  function safe(h) { var d = new DOMParser().parseFromString(h, 'text/html'); d.querySelectorAll('[data-sigb]').forEach(function (n) { n.innerHTML = sgSafe(n.innerHTML); }); var ok = /^(DIV|P|BR|B|STRONG|I|EM|U|S|STRIKE|UL|OL|LI|A|BLOCKQUOTE|SPAN|FONT|HR|TABLE|TBODY|TR|TD|TH|IMG)$/; [].slice.call(d.body.querySelectorAll('*')).forEach(function (x) { if (x.parentNode && x.parentNode.closest && x.parentNode.closest('[data-sigb]')) return; if (!ok.test(x.tagName) || (x.tagName === 'IMG' && !(CI.test(x.dataset.ci || '') && /^data:image\/(png|jpeg|gif);base64,/.test(x.getAttribute('src') || '')))) return x.remove(); if (x.tagName === 'IMG') return [].slice.call(x.attributes).forEach(function (a) { if (!/^(src|alt|width|data-ci)$/.test(a.name)) x.removeAttribute(a.name); }); [].slice.call(x.attributes).forEach(function (a) { if (!/^(style|dir|color|data-sigb|data-bt|data-cols|data-lay)$/.test(a.name) && !(a.name === 'href' && url(a.value))) x.removeAttribute(a.name); }); }); return d.body.innerHTML; }
  function sgv(b) { return (MH.sgv ? MH.sgv(b) : T.sig[b]) || ''; } MH.sgopen = function (h) { sign(); if (!SB.hidden) { sgOpen(h); sgH(); } };
  function sign() { var o = ED.querySelector('[data-sigb]'), h = sgv(cb); if (o) o.remove(); if (h) ED.insertAdjacentHTML('beforeend', '<div data-sigb="1" dir="auto">' + sgSafe(h) + '</div>'); ph(); }
  // ---- الفتح والإغلاق
  // القوالب والمساعد والخيارات: لوحة واحدة مفتوحة أسفل النص، فيبقى النص ظاهرًا فوقها
  var PN = [['[data-tpb]', '.mc-tp'], ['[data-aib]', '.mc-ai:not(.mc-tp)'], ['[data-opt]', '.mc-op'], ['[data-sig]', '.mc-sg']].map(function (x) { return [$q(x[0]), $q(x[1])]; }).filter(function (x) { return x[0] && x[1]; });
  PN.forEach(function (x) { var h = document.createElement('div'), t = x[1].getAttribute('aria-label') || x[1].querySelector('legend').textContent, w = document.createElement('div'); w.className = 'mc-pn'; w.hidden = true; h.className = 'mc-ph'; h.innerHTML = '<b>' + e(t) + '</b><button type="button" class="mr-b" aria-label="' + e(T.x) + '">' + ic('x', 'w-[18px] h-[18px]') + '</button>'; h.querySelector('button').onclick = function () { if (x[1] === SB) return $q('[data-sc]').onclick(); panel(x[0], x[1], false); x[0].focus(); }; F.insertBefore(w, E); w.append(h, x[1]); });
  function panel(b, el, on) { if (on) PN.forEach(function (x) { if (x[1] !== el && !x[1].hidden) panel(x[0], x[1], false); }); if (el.parentNode.className === 'mc-pn') el.parentNode.hidden = !on; el.hidden = !on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) el.scrollIntoView({ block: 'nearest' }); }
  function cshow() { if (K.classList.contains('mc-mi') && innerWidth > 900) K.show(); else K.showModal(); }
  function compose(o) {
    if (unT || busy) return say(T.wt); if (MH.before && MH.before(o)) return; if (MH.sgr) MH.sgr(); cur = o; nonce = rnd(); F.reset(); err(); fs = []; drawF(); ch = { to: [], cc: [], bcc: [], rto: [] }; ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { chips(k).querySelector('input').value = ''; draw(k); show(k, k === 'to'); }); cb = box; FR.value = box; FR.disabled = !!o.re || FR.options.length < 2; ED.innerHTML = ''; ED.dir = 'auto'; last = null; SV.textContent = ''; drawF(); bar(null); hush();
    var rp = !!o.re && !o.fwd; var Q = $q('.mc-q'); Q.hidden = !o.re; Q.textContent = o.fwd ? T.qf : T.qr;
    if (o.org) { Q.innerHTML = '<details><summary>' + e(o.fwd ? T.qf : T.rd.og) + '</summary></details>'; var q1 = Q.firstChild; q1.ontoggle = function () { if (!q1.open || q1.children[1]) return; q1.insertAdjacentHTML('beforeend', BF); frame(o.org.b, false, q1.lastChild, o.org.i); }; }
    var RT = $q('[data-row=rt]'), wh = rp ? (o.all ? o.who : (o.who || []).slice(0, 1)).filter(Boolean) : [], own1 = (FR.options[FR.selectedIndex] || FR.options[0] || { text: '' }).text.split(' ')[0].toLowerCase(); if (o.all) wh = wh.filter(function (x) { return x.toLowerCase() !== own1; }); RT.hidden = !wh.length; RT.querySelector('.mc-ro').innerHTML = wh.map(function (x) { return '<span class="mc-c"><bdi dir="ltr">' + e(x) + '</bdi></span>'; }).join(''); $q('[data-row=to]').hidden = rp; $q('[data-row=subject]').hidden = !!o.re; F.querySelectorAll('.mc-new').forEach(function (x) { x.hidden = !!o.re; }); tedit(null); panel($q('[data-tpb]'), TP, false); tpl().catch(function () {}); UD.value = undoN(); $q('[data-best]').hidden = true; aiOff(); if (AI) { panel($q('[data-aib]'), AI, false); AI.querySelector('[data-ai=subj]').hidden = !!o.re; } panel($q('[data-opt]'), OP, false); panel($q('[data-sig]'), SB, false); GO.textContent = T.send;
    K.querySelector('h2').textContent = o.title || T.new; var d = null; try { d = JSON.parse(localStorage.getItem(dk()) || 'null'); } catch (x) {}
    if (d && d.t && Date.now() - d.t < 6048e5) { ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { ch[k] = ((d.c || {})[k] || []).filter(function (x) { return typeof x === 'string'; }); draw(k); if (ch[k].length && !rp) show(k, true); }); SU.value = d.s || ''; ED.innerHTML = safe(d.h || ''); var o1 = ED.querySelector('[data-sigb]'), sg1 = (MH.sgm ? MH.sgm(d.b, o1 ? o1.textContent : '') : T.sig[d.b]) || ''; if (o1 && sg1 && o1.textContent.replace(/\s+/g, '') === new DOMParser().parseFromString(sg1, 'text/html').body.textContent.replace(/\s+/g, '')) o1.innerHTML = sgSafe(sg1); /* المسودة لا تحفظ الصور */ if (/^(rtl|ltr)$/.test(d.d)) ED.dir = d.d; if (!o.re && T.sig[d.b] !== undefined) { cb = d.b; FR.value = cb; } $q('[data-imp]').value = d.i || ''; SV.textContent = T.back; }
    else { ED.innerHTML = '<div><br></div>'; sign(); }
    if (o.pre && SV.textContent !== T.back) { add('to', o.pre.to || ''); SU.value = o.pre.subject || ''; ED.innerHTML = e(o.pre.body || '').replace(/\n/g, '<br>') + '<br>'; sign(); }
    ph(); cshow(); typ([]); beat(); if (MH.wrote) MH.wrote(); if (rp || (o.pre && ch.to.length)) { ED.focus(); var s = getSelection(), g = document.createRange(); g.setStart(ED, 0); g.collapse(true); s.removeAllRanges(); s.addRange(g); } else chips('to').querySelector('input').focus();
  }
  // رد سريع من نافذة القراءة: يمر بالفحص نفسه ومهلة التراجع نفسها
  function quick(o, t, go) { if (busy || unT) return say(T.wt); if (D.open) D.close(); compose(o); var old = SV.textContent === T.back, x = document.createElement('div'); if (t) x.innerHTML = t.split(/\r?\n/).map(function (l) { return '<div>' + (e(l) || '<br>') + '</div>'; }).join(''); while (x.lastChild) ED.insertBefore(x.lastChild, ED.firstChild); ph(); keep(); if (go && !old) F.requestSubmit(); }
  function shut() { if (busy) return; if (!SB.hidden && MH.sgdirty()) return $q('[data-sc]').onclick(); hush(); flush(); if (fs.length || pics().length) return ask(T.fatt).then(function (ok) { if (ok) { save(); K.close(); } }); save(); K.close(); }
  $q('[data-dis]').onclick = function () { flush(); (full() || fs.length ? ask(T.disc) : Promise.resolve(true)).then(function (ok) { if (ok) { drop(); K.close(); } }); };
  $q('[data-fs]').onclick = function () { var on = K.classList.toggle('mc-big'); this.setAttribute('aria-label', on ? T.small : T.full); this.title = on ? T.small : T.full; };
  $q('[data-opt]').onclick = function () { panel(this, OP, OP.hidden); if (!OP.hidden) best(); };
  $q('[data-when]').onclick = function () { panel($q('[data-opt]'), OP, true); best(); $q('[data-at]').closest('label').scrollIntoView({ block: 'nearest' }); var x = OP.querySelector('[data-slots] button:not([hidden])'); if (x) x.focus(); };
  $q('[data-at]').onchange = function () { GO.textContent = this.value ? T.schb : T.send; };
  FR.onchange = function () { cb = FR.value; if (MH.sgr) { MH.sgr(); MH.sgpaint(); } if (!SB.hidden) sgOpen(sgv(cb)); sign(); keep(); };
  $q('[data-sig]').onclick = function () { var o = SB.hidden; panel(this, SB, o); if (o) { if (MH.sgpaint) MH.sgpaint(); sgOpen(sgv(cb)); sgH(); } };
  MH.sgdirty = function () { return (sgOld !== null ? sgOld : sgB().innerHTML) !== sgBs || (!SH.hidden && !!SH.value.trim()); };
  $q('[data-sc]').onclick = function () { function go() { panel($q('[data-sig]'), SB, false); sign(); $q('[data-sig]').focus(); } if (!T.gp || !MH.sgdirty()) return go(); window.fxAsk(T.gp.sg.lq, { ok: T.gp.sg.lo, danger: true }).then(function (y) { if (y) go(); }); };
  $q('[data-ss]').onclick = function () { var b = this, k = cb; (SH.hidden ? Promise.resolve() : sgCode(false)).then(function () { if (sgM()) return sgN(T.sgx.left); b.disabled = true; return sgPost().then(function (j) { b.disabled = false; if (!j.ok) return sgN(j.error || T.err); if (MH.sgsaved) MH.sgsaved(MH.sgkey()); if (MH.sgset) MH.sgset(k, j.html); else T.sig[k] = j.html; if (cb === k) sign(); panel($q('[data-sig]'), SB, false); say(T.ssv); }); }); };
  // ---- الإرسال: خمس ثوان للتراجع، ثم الطلب الفعلي
  F.addEventListener('submit', function (ev) {
    ev.preventDefault(); ev.stopPropagation(); if (busy || unT) return; err(); hush(); flush();
    var rp = cur.re && !cur.fwd, bad = rp ? '' : ['to', 'cc', 'bcc', 'rto'].map(function (k) { return ch[k].filter(function (a) { return !RX.test(a); })[0]; }).filter(Boolean)[0];
    if (bad) return err(T.badm.replace('%s', function () { return bad; })); if (!rp && !ch.to.length) { err(T.noto); return chips('to').querySelector('input').focus(); } if (!cur.re && !SU.value.trim()) { err(T.nosu); return SU.focus(); } if (!own() && !fs.length && !pics().length && !cur.fwd) { err(T.nobo); return ED.focus(); } if (sum() > MX) return err(T.big); if (fs.length + pics().length + spic().length > 20) return err(T.md.max20);
    var at = $q('[data-at]').value; busy = true;
    ready().then(function (l) { if (MH.check && !cur.re) MH.check(l); var w = warns(l).concat(MH.warn && !cur.re ? MH.warn(l) : []); return (w.length ? (window.fxAsk ? fxAsk(w.join('\n') + '\n' + T.fx.go, { ok: T.fx.any, cancel: T.fx.back }) : ask(w.join('\n'))) : Promise.resolve(true)).then(function (ok) { busy = false; if (!ok) return; save(); K.close(); var n = undoN(); UN.hidden = false; (function tick() { UN.querySelector('span').textContent = T.wait.replace('%s', n); if (n === undoN()) { UN.classList.remove('go'); UN.style.setProperty('--un', n + 's'); void UN.offsetWidth; UN.classList.add('go'); } if (n-- > 0) unT = setTimeout(tick, 1000); else { unT = null; UN.hidden = true; go(at, l); } })(); }); }).catch(function (x) { busy = false; err(x.message || T.err); });
  });
  UN.querySelector('button').onclick = function () { clearTimeout(unT); unT = null; UN.hidden = true; cshow(); ED.focus(); };
  function build(at, html, subj, to, v) {
    var d = new FormData(); if (MH.extra && !cur.re) MH.extra(d, v); d.append('action', 'send'); d.append('box', cur.re ? box : cb); d.append('nonce', to ? rnd() : nonce); html = html.replace(/\u200b/g, ''); html = ED.dir !== 'auto' ? '<div dir="' + ED.dir + '">' + html + '</div>' : html; d.append('html', html);
    if (cur.re) { d.append('re', cur.re); if (cur.who && cur.who[0]) d.append('qw', cur.who[0]); if (cur.all) d.append('all', '1'); if (cur.fwd) d.append('fwd', '1'); } else { d.append('subject', subj); if (at) d.append('at', at); if (ch.rto.length) d.append('rto', ch.rto.join(',')); } if (to) d.append('to', to); else if (!cur.re || cur.fwd) ['to', 'cc', 'bcc'].forEach(function (k) { d.append(k, ch[k].join(',')); });
    var rm = $q('[data-rem]').value; if (rm) { d.append('rem', rm); d.append('remto', to || (cur.re && !cur.fwd ? cur.who.slice(0, 1) : ch.to).join(',')); }
    d.append('imp', $q('[data-imp]').value); if ($q('[data-rr]').checked) d.append('rr', '1'); if ($q('[data-dr]').checked) d.append('dr', '1'); fs.forEach(function (f) { d.append('att[]', f, f.name); }); if (html.indexOf('data-ci') > 0) { var t = new DOMParser().parseFromString(html, 'text/html'), sn = {}; t.querySelectorAll('img[data-ci]').forEach(function (x) { var k = x.dataset.ci; if (!sn[k]) { sn[k] = 1; d.append('inl[]', bin(x.src), k); } x.setAttribute('src', 'cid:' + k); x.removeAttribute('data-ci'); }); d.set('html', t.body.innerHTML); } d.append('nf', d.getAll('att[]').length + d.getAll('inl[]').length); return d;
  }
  function push(d) { return MH.push && d.getAll('att[]').length ? MH.push(d, T.unsure) : fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.text(); }).then(function (t) { return JSON.parse(t); }).catch(function () { return { error: T.unsure, maybe: true }; }); }
  function back(m) { if (D.open && !side2()) D.close(); if (!K.open) cshow(); err(m); }
  function go(at, list) {
    busy = true; N.textContent = T.sending; var sep = list.length > 1 || (list[0] && list[0].sep), n = 0;
    function end() { busy = false; N.textContent = ''; if (cur.pre && fd) ['quote', 'gone', 'miss', 'due', 'offer'].forEach(function (k) { var c = fd[k].length; fd[k] = fd[k].filter(function (x) { return x.pre !== cur.pre; }); if (fd[k].length < c) { fd.n[k]--; if (fv === k) paint(); } }); drop(); fs = []; say(at ? T.sch : sep ? T.fx.n.replace('%s', n) : T.sent); }
    if (!sep) { var v = list[0] || {}; return push(build(at, fill(ED.innerHTML, v, true), fill(SU.value, v), '', v)).then(function (j) { if (j.ok) { end(); if (j.note) say(j.note, 'error'); return; } busy = false; N.textContent = ''; if (j.maybe) nonce = rnd(); /* حُذّر المستخدم: ضغطه من جديد إرسال مقصود */ back(j.error || T.err); }); }
    (function next() {
      if (n >= list.length) return end(); var v = list[n]; N.textContent = T.sending + ' ' + (n + 1) + ' / ' + list.length;
      push(build(at, fill(ED.innerHTML, v, true), fill(SU.value, v), v.e, v)).then(function (j) { if (j.ok) { n++; ch.to = ch.to.filter(function (x) { return x !== v.e; }); draw('to'); save(1); /* لا يبقى في المسودة من وصلته */ return next(); } busy = false; N.textContent = ''; save(1); back(T.fx.part.replace('%1$s', n).replace('%2$s', list.length).replace('%3$s', function () { return j.error || T.err; })); });
    })();
  }
  // ---- القوالب والخانات
  var TP = $q('.mc-tp'), tl = null, te = 0, fc = {}, TKR = /\{\{(name|company|me|mycompany)\}\}/g;
  function fill(s, v, h) { return s.replace(TKR, function (m, k) { var x = k === 'me' ? T.me : k === 'mycompany' ? T.co : k === 'name' ? v.n : v.c; return x ? (h ? e(x) : x) : m; }); }
  function info(a) { var k = a.toLowerCase(); if (!fc[k]) fc[k] = get({ ajax: 'fill', e: a }).catch(function () { delete fc[k]; return { n: '', c: '', w: null }; }); return fc[k]; }
  function tpl() { return tl ? Promise.resolve(tl) : get({ ajax: 'tpl' }).then(function (j) { tl = j.items; return tl; }); }
  function tdraw() {
    if (MH.tgal) MH.tgal(tl);
  }
  function tedit(x) { te = x ? x.id : 0; TP.querySelector('[data-tn]').value = x ? x.n : ''; TP.querySelector('[data-tc]').value = x ? x.c : ''; var p = TP.querySelector('[data-ten]'); p.hidden = !x; p.textContent = x ? T.tp.ed2.replace('%s', function () { return x.n; }) : ''; TP.querySelector('[data-ts]').textContent = x ? T.tp.upd : T.tp.save; if (MH.tgform) MH.tgform(!!x); }
  function tuse(x) { if (!cur.re && !SU.value.trim()) SU.value = x.s; if ((own() || rich()) && /data-lay/.test(x.b)) { var at = ED.querySelector('[data-sigb]'), dv = document.createElement('div'); dv.innerHTML = safe(x.b); while (dv.firstChild) ED.insertBefore(dv.firstChild, at); } else if (own() || rich()) { restore(); document.execCommand('insertHTML', false, safe(x.b)); } else { var s = ED.querySelector('[data-sigb]'); if (s) s.remove(); ED.innerHTML = safe(x.b) + (s ? '<div><br></div>' : ''); if (s) ED.appendChild(s); } last = null; ph(); keep(); }
  $q('[data-tpb]').onclick = function () { var b = this; panel(b, TP, TP.hidden); if (!TP.hidden && MH.tgopen) { tedit(null); MH.tgopen(); } if (!TP.hidden) tpl().then(tdraw).catch(function (x) { err(x.message); }); };
  TP.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return; var x = tl && tl[+(b.dataset.u || b.dataset.e || b.dataset.d || 0)];
    if (b.dataset.u) { tedit(null); tuse(x); ED.focus(); } else if (b.dataset.e) (own() || rich() ? ask(T.disc) : Promise.resolve(true)).then(function (ok) { if (!ok) return; var s = ED.querySelector('[data-sigb]'); ED.innerHTML = safe(x.b); if (s) ED.appendChild(s); if (!cur.re) SU.value = x.s; tedit(x); ph(); keep(); TP.querySelector('[data-tn]').focus(); });
    else if (b.dataset.d) fxAsk(T.tp.q.replace('%s', function () { return x.n; }), { danger: true }).then(function (ok) { if (!ok) return; var d = new FormData(); d.append('action', 'tpl_del'); d.append('box', cb); d.append('id', x.id); tpost(d); });
  });
  TP.addEventListener('mousedown', function (ev) { if (ev.target.closest('[data-tk]')) ev.preventDefault(); });
  TP.querySelectorAll('[data-tk]').forEach(function (b) { b.onclick = function () { if (document.activeElement === SU) SU.setRangeText('{{' + b.dataset.tk + '}}', SU.selectionStart, SU.selectionEnd, 'end'); else { restore(); document.execCommand('insertText', false, '{{' + b.dataset.tk + '}}'); } ph(); keep(); }; });
  function tpost(d) { return fetch(W.dataset.u, { method: 'POST', body: d, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) { if (!j.ok) { err(j.error || T.err); return false; } err(); tl = j.items; tdraw(); return true; }); }
  TP.querySelector('[data-ts]').onclick = function () { var b = this, d = new FormData(), c = ED.cloneNode(true), s = c.querySelector('[data-sigb]'); if (s) s.remove(); var a = { action: 'tpl_save', box: cb, id: te, name: TP.querySelector('[data-tn]').value, code: TP.querySelector('[data-tc]').value, subject: cur.re ? '' : SU.value, html: noimg(c) }; for (var k in a) d.append(k, a[k]); b.disabled = true; tpost(d).then(function (ok) { b.disabled = false; if (ok) { tedit(null); say(pics().length ? T.md.noimg : T.tp.ok); } }); };
  // «/الاختصار» ثم مسافة داخل الرسالة
  ED.addEventListener('keydown', function (ev) {
    if (ev.key !== ' ' || ev.ctrlKey || ev.isComposing || !tl) return; var g = sel(); if (!g || !g.collapsed || g.startContainer.nodeType !== 3) return; var m = /(?:^|\s)\/([\p{L}\p{N}_-]{2,30})$/u.exec(g.startContainer.data.slice(0, g.startOffset)); if (!m) return; var x = tl.filter(function (y) { return y.c === m[1].toLowerCase(); })[0]; if (!x) return;
    ev.preventDefault(); g.setStart(g.startContainer, g.startOffset - m[1].length - 1); var s = getSelection(); s.removeAllRanges(); s.addRange(g); document.execCommand('insertHTML', false, safe(x.b)); if (!cur.re && !SU.value.trim()) SU.value = x.s; ph(); keep();
  });
  // ---- فحص قبل الإرسال
  function mail0() { var o = cur.re ? [].filter.call(FR.options, function (x) { return x.value === box; })[0] : FR.selectedOptions[0]; return o ? o.text.split(' · ')[0].trim().toLowerCase() : ''; }
  function dom(a) { return a.split('@').pop().toLowerCase(); }
  function hit(re, s) { re.lastIndex = 0; return re.test(s); }
  function ready() { // المستلمون بقيم خاناتهم، أو خطأ يمنع الإرسال
    var rp = cur.re && !cur.fwd, sep = !cur.re && $q('[data-sep]').checked, to = rp ? (cur.all ? [] : cur.who.slice(0, 1)) : ch.to.slice(), raw = ED.innerHTML + ' ' + (cur.re ? '' : SU.value), per = /\{\{(name|company)\}\}/.test(raw);
    if (sep && (ch.cc.length || ch.bcc.length)) return Promise.reject(new Error(T.fx.only)); if (sep && to.length > 20) return Promise.reject(new Error(T.fx.max)); if (per && !sep && to.length !== 1) return Promise.reject(new Error(T.fx.many));
    return Promise.all((sep ? to : to.slice(0, 1)).map(function (a) { return info(a).then(function (i) { return { e: a, n: i.n, c: i.c, sep: sep }; }); })).then(function (l) { l.forEach(function (v) { var x = document.createElement('div'); x.innerHTML = safe(fill(ED.innerHTML, v, true)); var m = /\{\{\s*([\p{L}\p{N}_ -]{1,40}?)\s*\}\}/u.exec(x.textContent + ' ' + (cur.re ? '' : fill(SU.value, v))); if (m) throw new Error(T.fx.no.replace('%1$s', function () { return '«' + ({ name: T.fx.name, company: T.fx.company, me: T.fx.me, mycompany: T.fx.mycompany }[m[1]] || m[1]) + '»'; }).replace('%2$s', function () { return v.e; })); }); return l; });
  }
  function warns(l) {
    var o = [], t = own(), g = /^\s*(?:dear|hi|hello|مرحبًا|مرحبا|أهلًا|أهلا|عزيزي|عزيزتي|السيد|السيدة|الأستاذ|الأستاذة)\s+(?:mr\.?|mrs\.?|ms\.?|dr\.?|eng\.?|أ\.|د\.|م\.)?\s*([\p{L}'-]{3,})/iu.exec(t), mine = dom(mail0()), who = cur.re && !cur.fwd ? (cur.all ? cur.who : cur.who.slice(0, 1)) : ch.to.concat(ch.cc, ch.bcc);
    if (g && l.length === 1 && l[0].n) { var a = g[1].toLowerCase(), n = l[0].n.toLowerCase(), la = /^[\x00-\x7f]+$/; if (!/^(all|team|sir|madam|there|everyone|الجميع|الفريق|بكم|بك|المحترم)$/.test(a) && la.test(a) === la.test(n) && n.split(/\s+/).indexOf(a) < 0) o.push(T.fx.nm.replace('%1$s', function () { return g[1]; }).replace('%2$s', function () { return l[0].n; })); }
    if (ED.querySelector('a[data-bt]:not([href])')) o.push(T.gx.bt0);
    ED.querySelectorAll('a[href]').forEach(function (x) { var m = /^(?:https?:\/\/)?((?:[a-z0-9-]+\.)+[a-z]{2,})(?:[/?#:]|$)/i.exec(x.textContent.trim()), h = ''; try { h = new URL(x.href).hostname; } catch (y) {} if (m && h && m[1].toLowerCase().replace(/^www\./, '') !== h.replace(/^www\./, '')) o.push(T.fx.ln.replace('%1$s', function () { return m[1]; }).replace('%2$s', function () { return h; })); });
    if (mine && !(l[0] && l[0].sep) && !/^(gmail|outlook|hotmail|live|yahoo|icloud)\./.test(mine)) { var inn = who.some(function (x) { return dom(x) === mine && x.toLowerCase() !== mail0(); }), ex = who.filter(function (x) { return dom(x) !== mine; }); if (inn && ex.length) o.push(T.fx.ex.replace('%s', function () { return ex.slice(0, 5).join(', ') + (ex.length > 5 ? ' …' : ''); })); }
    if (!fs.length && !cur.fwd && /مرفق|attach/i.test(t)) o.push(T.noat.split(/[.] /)[0] + '.'); if (/\[[^\]\n]{2,80}\]/.test(t)) o.push(T.aih.split(/[.] /)[0] + '.'); return o;
  }
  // ---- المعاينة والمواعيد
  var CP = W.querySelector('.mc-pv');
  $q('[data-prv]').onclick = function () { flush(); var a = cur.re && !cur.fwd ? cur.who[0] : ch.to[0]; (a ? info(a) : Promise.resolve({})).then(function (v) { CP.querySelector('h2').textContent = cur.re ? T.fx.pr : fill(SU.value, v) || T.nosub; CP.querySelector('iframe').srcdoc = '<!doctype html><html dir="auto"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:"><style>body{font:14px/1.7 Arial,Tahoma,sans-serif;margin:16px;color:#111;background:#fff;overflow-wrap:anywhere}img{max-width:100%;height:auto}table:not([data-lay],[data-sigb] *){border-collapse:collapse;width:100%;margin:8px 0}:is(td,th):not([data-lay] *,[data-sigb] *){border:1px solid #c9d1cd;padding:6px 10px;vertical-align:top}[data-lay]{border-spacing:0}[data-lay] td{padding:0}[data-bt]{display:inline-block;padding:11px 24px;border-radius:8px;color:#fff;font-weight:700;text-decoration:none}</style></head><body><div dir="' + (ED.dir || 'auto') + '">' + fill(ED.innerHTML, v, true) + '</div></body></html>'; if (!CP.open) CP.showModal(); }); };
  CP.querySelectorAll('[data-w]').forEach(function (b) { b.onclick = function () { CP.classList.toggle('ph', b.dataset.w === '1'); CP.querySelectorAll('[data-w]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }; }); CP.querySelector('[data-x]').onclick = function () { CP.close(); };
  function best() { var b = $q('[data-best]'); b.hidden = true; if (cur.re || !ch.to.length) return; var a = ch.to[0]; info(a).then(function (i) { if (ch.to[0] !== a || !i.w) return; b.dataset.sl = i.w.at; b.textContent = i.w.l; b.hidden = false; }); }
  F.querySelectorAll('[data-sl]').forEach(function (b) { b.onclick = function () { var x = $q('[data-at]'); x.value = b.dataset.sl; x.dispatchEvent(new Event('input', { bubbles: true })); x.dispatchEvent(new Event('change', { bubbles: true })); }; });
  var UD = $q('[data-undo]'); function undoN() { var n = 5; try { n = +localStorage.getItem('mi_undo') || 5; } catch (x) {} return [5, 10, 30].indexOf(n) < 0 ? 5 : n; } UD.onchange = function () { try { localStorage.setItem('mi_undo', UD.value); } catch (x) {} };
  addEventListener('beforeunload', function (ev) { if (K.open) { flush(); save(); } if (unT || busy) { ev.preventDefault(); ev.returnValue = ''; } });
  K.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); F.requestSubmit(); } });
  MH.w = { K: K, F: F, ED: ED, SU: SU, OP: OP, RX: RX, seen: seen, run: run, html: html, imgs: imgs, bar: bar, keep: keep, ph: ph, draw: draw, drawF: drawF, safe: safe, opn: cshow, beat: beat, hush: hush, flush: flush, full: full, save: save, dk: dk, sz: sz, tuse: tuse, tedit: tedit, sign: sign, fill: fill, restore: restore, bin: bin, tpl: tpl, chips: chips, show: show,
    st: function () { return { cur: cur, ch: ch, fs: fs, cb: cb, nonce: nonce, busy: busy || !!unT }; }, box: function (v) { cb = v; FR.value = v; }, setN: function (v) { nonce = v; }, setF: function (l) { fs = l; drawF(); }, setCh: function (o) { ch = o; ['to', 'cc', 'bcc', 'rto'].forEach(function (k) { draw(k); if (ch[k].length && !(cur.re && !cur.fwd)) show(k, true); }); }, last: function (v) { if (v !== undefined) last = v; return last; } };
  $q('[data-cx]').onclick = shut; K.addEventListener('cancel', function (ev) { if (ev.target !== K) return; ev.preventDefault(); shut(); });
  document.querySelector('[data-mi-new]').onclick = function () { if (busy || unT) return say(T.wt); compose({}); };
  L.addEventListener('click', function (ev) {
    var b = ev.target.closest('.mi-row'); if (!b) return; var c = ev.target.closest('.mi-cn'), q = ev.target.closest('[data-q]'); if (c) { var x = b.classList.toggle('ex'); c.setAttribute('aria-expanded', x ? 'true' : 'false'); return only(); }
    if (ev.target.closest('[data-pop]')) return MH.pop(b.dataset.id, true); if (q) return act(b, q.dataset.q, q); if (ev.target.closest('.mi-rb')) open(b.dataset.id);
  });
  function act(x, k, b) { if (k === 'snooze' || k === 'assign') return team(k, [{ id: x.dataset.id, ck: x.dataset.ck }]); return mgo(k === 'arch' ? 'move' : k, all([x]).map(function (y) { return y.dataset.id; }), b, k === 'arch' ? 'archive' : ''); }
  D.querySelector('[data-x]').onclick = function () { D.close(); };
  D.addEventListener('click', function (ev) { if (ev.target === D) D.close(); });
  D.addEventListener('close', function () { oseq++; here(''); H.textContent = ''; I.innerHTML = ''; D.querySelector('.mr-t').innerHTML = ''; });
  W.querySelectorAll('[data-r]').forEach(function (b) { b.onclick = function () { r = b.dataset.r; fv = ''; press(b); if (ff().from || ff().to) { rk = true; Q.querySelector('[data-fx]').click(); rk = false; } else { if (qd) { Q.elements.q.value = ''; find(); } else load(0); } }; });
  WD.addEventListener('change', lay);
  // الاختصارات: خارج الحقول والنوافذ فقط، وبموضع المفتاح حتى تعمل مع لوحة المفاتيح العربية
  document.querySelector('[data-mi-ky]').onclick = function () { KY.showModal(); };
  document.addEventListener('keydown', function (ev) {
    if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.shiftKey || ev.isComposing || ev.defaultPrevented) return; var t = ev.target; if (t !== document.body && !W.contains(t) || t.closest && t.closest('input,textarea,select,[contenteditable=true]')) return;
    var inn = D.open, top = [].filter.call(document.querySelectorAll('dialog[open]'), function (x) { return x !== D; }).length; if (top) return; var k = ev.code, b = null;
    if (k === 'KeyR' || k === 'KeyA' || k === 'KeyF') b = inn && D.querySelector('[data-re="' + { KeyR: 0, KeyA: 1, KeyF: 2 }[k] + '"]'); else if (k === 'KeyN' && (!inn || side2())) b = document.querySelector('[data-mi-new]');
    else if (k === 'Delete') b = inn && D.querySelector('[data-g=del]');
    else if (k === 'Slash' && (!inn || side2())) { ev.preventDefault(); return Q.elements.q.focus(); }
    else if ((k === 'KeyJ' || k === 'KeyK') && !fv) { var a = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }), i = a.findIndex(function (x) { return x.dataset.id === opn; }), n = a[i < 0 ? 0 : i + (k === 'KeyJ' ? 1 : -1)]; if (n) { ev.preventDefault(); n.scrollIntoView({ block: 'nearest' }); open(n.dataset.id); if (side2()) n.querySelector('.mi-rb').focus({ preventScroll: true }); } return; }
    if (b) { ev.preventDefault(); b.click(); }
  });
  var bx = W.querySelector('.mi-box'); if (bx) bx.onchange = function () { box = bx.value; var u = new URL(location.href); u.searchParams.set('box', box); location.href = u; };
  document.querySelector('[data-mi-re]').onclick = function () { fd = null; stash = {}; if (fv === 'mine') mine(); else if (fv === 'later') later(); else if (fv.slice(0, 2) === 't:' || MH.views[fv]) MH.reload(); else if (fv) follow(); else load(0); };
  // ملخص الصباح على واتساب
  (function () {
    var M = W.querySelector('.mv-d'), f = M.querySelector('form'), st = M.querySelector('[data-mvn]'), v = T.mv;
    document.querySelector('[data-mv]').onclick = function () { M.showModal(); }; M.querySelector('[data-x]').onclick = function () { M.close(); };
    function show() { if (st) { var m = v.on ? (T.mvn[v.note] ? T.mvn[v.note] + ' ' : '') + T.mvo : T.mvn[v.note] || ''; st.textContent = m; st.hidden = !m; } if (f) { f.querySelector('.btn-primary').textContent = T.mvb[v.on ? 1 : 0]; f.querySelector('[data-mvx]').hidden = !v.on;
      f.querySelector('[data-mvl]').innerHTML = v.nums.map(function (n) { return '<label class="mc-ck"><input type="checkbox" name="num" value="' + e(n.id) + '"' + (n.sel ? ' checked' : '') + '><span><bdi dir="ltr">' + e(n.ph) + '</bdi>' + (n.main ? ' <b class="badge">' + e(T.mvl.main) + '</b>' : '') + '<small class="mi-mu">' + e(n.off ? T.mvl.off : v.on && n.sel ? T.mvl.left.replace('%s', n.left) : '') + '</small></span></label>'; }).join(''); } }
    show(); if (!f) return; var er = f.querySelector('.mi-er'), P = f.querySelector('.mv-p'), go = f.querySelector('.btn-primary');
    function save(on) { if (go.disabled) return; go.disabled = true; er.hidden = true; var was = v.on; post({ action: 'voice', on: on, mbox: f.elements.mbox.value, hour: f.elements.hour.value, nums: [].map.call(f.querySelectorAll('[name=num]:checked'), function (x) { return x.value; }).join(','), consent: f.elements.consent.checked ? 1 : 0 }).then(function (j) { go.disabled = false; if (!j.ok) { er.textContent = j.error || T.err; er.hidden = false; return; } v = j.v; if (!on) f.elements.consent.checked = false; show(); say(on ? (was ? T.mvu : T.mvs) : T.mvx); if (on) M.close(); }); }
    f.onsubmit = function (ev) { ev.preventDefault(); ev.stopPropagation(); save(1); }; f.querySelector('[data-mvx]').onclick = function () { save(0); };
    f.elements.mbox.onchange = function () { P.hidden = true; };
    f.querySelector('[data-mvp]').onclick = function () { var b = this, u = new URL(W.dataset.u, location.href); u.searchParams.set('ajax', 'voice'); u.searchParams.set('box', f.elements.mbox.value); b.disabled = true; P.hidden = false; P.textContent = T.mvw; fetch(u, { cache: 'no-store' }).then(function (x) { return x.json(); }).catch(function () { return { error: T.err }; }).then(function (j) { b.disabled = false; P.textContent = j.error || j.text; }); };
  })();
  if (/[?&]f=mine\b/.test(location.search)) mine(); else load(0);
  var m0 = new URLSearchParams(location.search).get('m'); if (m0) setTimeout(function () { open(m0); }, 0);
  // رسالة جاهزة من صفحة أخرى: تأتي بعد # فلا تصل إلى سجلات الخادم، ولا تُرسل إلا بضغطة
  if (location.hash.indexOf('#new=') === 0) { try { var pre = JSON.parse(decodeURIComponent(location.hash.slice(5))); ['to', 'subject', 'body'].forEach(function (k) { pre[k] = typeof pre[k] === 'string' ? pre[k].slice(0, 20000) : ''; }); compose({ pre: pre }); } catch (x) {} history.replaceState(null, '', location.pathname + location.search); }
})();
