/* تجربة البريد: الإعدادات في مكان واحد، والاختصارات، والرسائل الجديدة، والتحميل المسبق، والجولة، ووضع التركيز */
(function () {
  var M = window.MI, T = M && M.T, X = T && T.ux; if (!X) return;
  var W = M.W, L = M.L, D = M.D, e = M.e, ic = M.ic, HT = document.documentElement, rtl = HT.dir === 'rtl', V = document.getElementById('mi-vw'), Q = W.querySelector('.mi-fl'), LV = el('<p class="sr-only" role="status" aria-live="polite"></p>');
  function el(h) { var d = document.createElement('div'); d.innerHTML = h; return d.firstElementChild; }
  function q(s) { return W.querySelector(s); }
  function one(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (x) {} return ''; }
  // ---- قارئ الشاشة: رابط تخطٍّ، واسم القائمة، وإعلان الرسالة المفتوحة
  L.id = L.id || 'mi-l'; L.tabIndex = -1; L.setAttribute('role', 'region'); L.setAttribute('aria-label', T.ux.sk); W.prepend(el('<a class="mu-sk" href="#' + L.id + '">' + e(X.sk) + '</a>')); W.firstElementChild.onclick = function (ev) { ev.preventDefault(); var r = L.querySelector('.mi-row:not([hidden]) .mi-rb'); (r || L).focus(); }; W.appendChild(LV);
  var nv0 = M.nav; M.nav = function (fv, fo, qd) { if (nv0) nv0(fv, fo, qd); var b = q('.mb-nav [data-fo][aria-current] span, .mb-g [aria-pressed=true] span'); if (b) L.setAttribute('aria-label', b.textContent); };
  // ---- تحميل الرسالة التالية مسبقًا: قراءة فقط، ولا يغيّر حالة الرسالة
  var pre = {}, ptm = 0, saver = navigator.connection && navigator.connection.saveData;
  M.take = function (id) { clearTimeout(ptm); var p = pre[id]; delete pre[id]; return p && Date.now() - p.t < 60000 ? p.p : null; };
  function ahead(id) { clearTimeout(ptm); if (saver) return; ptm = setTimeout(function () { var a = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }), i = a.findIndex(function (x) { return x.dataset.id === id; }), n = i < 0 ? null : a[i + 1]; if (!n || pre[n.dataset.id] || !D.open) return; var k = n.dataset.id; pre = {}; pre[k] = { t: Date.now(), p: M.get({ ajax: 'open', id: k }) }; pre[k].p.catch(function () { delete pre[k]; }); }, 700); }
  var op0 = M.opened; M.opened = function (m, id, ro) { if (op0) op0(m, id, ro); LV.textContent = X.op.replace('%s', function () { return m.s || T.nosub; }); ahead(id); };
  var post0 = M.post; if (post0) W.addEventListener('click', function (ev) { if (ev.target.closest('[data-g],[data-t],[data-q],[data-ia],[data-ix]')) pre = {}; }, true);
  // ---- الحالات الفارغة والأخطاء
  function art(k) { return '<svg class="mu-art" viewBox="0 0 160 110" fill="none" aria-hidden="true"><ellipse cx="80" cy="100" rx="56" ry="6" class="a0"/>' + (k ? '<rect x="38" y="22" width="68" height="52" rx="8" class="a1"/><path d="M48 36h40M48 47h30M48 58h36" class="a2"/><circle cx="104" cy="66" r="19" class="a3"/><path d="m118 80 14 14" class="a4"/>' : '<path d="M30 46 80 14l50 32v42a8 8 0 0 1-8 8H38a8 8 0 0 1-8-8z" class="a1"/><rect x="46" y="26" width="68" height="46" rx="6" class="a3"/><path d="m66 48 10 10 19-20" class="a4"/><path d="m30 50 50 30 50-30v38a8 8 0 0 1-8 8H38a8 8 0 0 1-8-8z" class="a5"/>') + '</svg>'; }
  M.empty = function (qd, f) { var fl = !!(M.vd || qd || f.from || f.to || f.u || f.a || f.b), s = L.querySelector('.ds-state'); if (!s) return; s.insertAdjacentHTML('afterbegin', art(fl)); if (!fl) { if (f.fo === 'inbox') s.querySelector('.ds-state-text').insertAdjacentHTML('beforebegin', '<b class="mu-h">' + e(X.e1) + '</b>'); return; } s.insertAdjacentHTML('beforeend', '<p class="mi-mu">' + e(X.e2s) + '</p><button type="button" class="btn-ghost mt-3">' + e(X.e2b) + '</button>'); s.querySelector('button').onclick = function () { Q.elements.q.value = ''; M.find(''); Q.querySelector('[data-fx]').click(); }; };
  M.hint = function () { return navigator.onLine === false ? '<p class="mi-mu">' + e(X.off) + '</p>' : '<p class="mi-mu">' + e(X.hn) + ' <a class="mu-a" href="' + e(X.acc) + '">' + e(X.ha) + '</a></p>'; };
  addEventListener('online', function () { var b = L.querySelector('.ds-state[role=alert] button'); if (b) b.click(); });
  // ---- إشعار بالرسائل الجديدة: شريط فوق القائمة، ولا تتحرك القائمة وحدها
  var top = 0, NP = el('<div class="mu-nw" hidden><button type="button">' + ic('up', 'w-4 h-4') + '<span></span></button></div>'), T0 = document.title; q('.mi-g').before(NP);
  M.listed = function (j, skip, f, qd) { if (skip || qd || f.fo !== 'inbox' || M.pr().so === 'old') return; j.items.forEach(function (x) { if (x.ts > top) top = x.ts; }); NP.hidden = true; document.title = T0; };
  M.fresh = function (l) { if (!top) return; var n = l.filter(function (x) { return x.ts > top; }); if (!n.length) { NP.hidden = true; document.title = T0; return; } var k = n.length > 9 ? '9+' : n.length, s = NP.querySelector('span'), t = X.nw.replace('%s', k); s.textContent = t + ' · ' + n[0].n; NP.firstChild.title = n.slice(0, 3).map(function (x) { return x.n + ': ' + x.s; }).join('\n'); if (NP.hidden || LV.textContent !== t) LV.textContent = t; NP.hidden = false; document.title = '(' + k + ') ' + T0; };
  NP.firstChild.onclick = function () { NP.hidden = true; document.title = T0; if (!q('.mb-nav [data-fo=inbox][aria-current]') || Q.elements.q.value) { Q.elements.q.value = ''; M.find(''); q('.mb-nav [data-fo=inbox]').click(); } else document.querySelector('[data-mi-re]').click(); (M.sc() || L).scrollTop = 0; };
  // ---- كل إعدادات العرض في القائمة نفسها
  function rad(k, l, o, c) { return '<fieldset><legend>' + e(l) + '</legend><div class="mi-vs' + (c ? ' mu-cs' : '') + '">' + Object.keys(o).map(function (v) { return '<label' + (c ? ' title="' + e(o[v]) + '"' : '') + '><input type="radio" name="u_' + k + '" value="' + v + '"' + (M.pr()[k] === v ? ' checked' : '') + '><span' + (c ? ' data-c="' + v + '"></span><small>' + e(o[v]) + '</small><span hidden>' : '>' + e(o[v])) + '</span></label>'; }).join('') + '</div></fieldset>'; }
  function sw(k, l, on) { return '<label class="mu-sw"><span>' + e(l) + '</span><input type="checkbox" class="ui-switch" data-u="' + k + '"' + (on ? ' checked' : '') + '></label>'; }
  var S = document.createElement('div'); S.className = 'mu-set'; V.appendChild(S);
  // نافذة العرض: ثلاثة تبويبات قصيرة بدل قائمة طويلة، وكل اختيار يُطبَّق فورًا
  var TBS = Object.keys(X.tabs), VH = el('<header class="mv-h"><b>' + e(X.vt) + '</b><button type="button" class="mr-b" data-vx title="' + e(X.cl) + '" aria-label="' + e(X.cl) + '">' + ic('x', 'w-[18px] h-[18px]') + '</button></header>'), VT = el('<div class="mv-t" role="tablist" aria-label="' + e(X.vt) + '">' + TBS.map(function (k) { return '<button type="button" role="tab" data-vt="' + k + '">' + e(X.tabs[k]) + '</button>'; }).join('') + '</div>'), VF = el('<footer class="mv-f"><button type="button" data-m="to">' + e(X.to) + '</button><button type="button" data-m="rs">' + e(X.rs) + '</button></footer>');
  V.prepend(VH, VT); V.appendChild(VF); VH.lastChild.onclick = function () { V.hidePopover(); q('[data-vw]').focus(); };
  function vtab(k, f) { V.dataset.tab = k; VT.querySelectorAll('button').forEach(function (b) { var on = b.dataset.vt === k; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; if (on && f) b.focus(); }); } vtab('list');
  VT.onclick = function (ev) { var b = ev.target.closest('[data-vt]'); if (b) vtab(b.dataset.vt); };
  VT.onkeydown = function (ev) { var d = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ev.key]; if (!d) return; ev.preventDefault(); vtab(TBS[(TBS.indexOf(V.dataset.tab) + d + 3) % 3], 1); };
  function set() {
    S.innerHTML = '<div data-p="read"><div class="mu-z"><span>' + e(X.sz) + '</span><button type="button" data-z="-10" aria-label="' + e(T.r2.zo) + '">−</button><b role="status">' + M.rp('sz') + '%</b><button type="button" data-z="10" aria-label="' + e(T.r2.zi) + '">+</button></div>' + sw('hi', X.hi, M.rp('hi')) + sw('dk', X.dk, M.rp('dk')) + sw('sd', X.sd, M.rp('sd')) + '</div>' +
      '<div data-p="look">' + rad('ac', X.ac, X.acs, 1) + '<p class="mi-mu mv-n">' + e(X.ach) + '</p>' + rad('bg', X.bg, X.bgs) + (T.tg.crm ? sw('kc', X.kc, M.pr().kc === '1') + '<p class="mv-k" aria-hidden="true">' + X.kl.map(function (l, i) { return '<span data-kr="' + 'cvd'.charAt(i) + '">' + e(l) + '</span>'; }).join('') + '</p>' : '') + sw('hc', X.hc, M.pr().hc === '1') + sw('mo', X.mo, M.pr().mo === '1') + '</div>';
  }
  V.addEventListener('beforetoggle', function (ev) { if (ev.newState === 'open') set(); });
  S.addEventListener('change', function (ev) { var i = ev.target, k = i.dataset.u; if (i.type === 'radio') return M.setp(i.name.slice(2), i.value); if (k === 'hc' || k === 'mo' || k === 'kc') return M.setp(k, i.checked ? '1' : '0'); M.rp(k, i.checked ? 1 : 0); var c = L.querySelector('.mi-row[aria-current]'); if (k === 'hi' && D.open && c) M.open(c.dataset.id); });
  V.addEventListener('click', function (ev) {
    var z = ev.target.closest('[data-z]'), m = ev.target.closest('[data-m]'); if (z) { var v = Math.max(80, Math.min(180, M.rp('sz') + +z.dataset.z)); M.rp('sz', v); S.querySelector('.mu-z b').textContent = v + '%'; } if (!m) return; m = m.dataset.m; V.hidePopover(); if (m === 'to') tour(0);
    if (m === 'rs') { var d = { dn: 'cozy', ln: '1', so: 'new', gr: '1', ac: 'green', bg: 'none', hc: '0', mo: '1', kc: '1' }; Object.keys(d).forEach(function (k) { if (M.pr()[k] !== d[k]) M.setp(k, d[k]); }); V.querySelectorAll('input[name^=v_]').forEach(function (i) { i.checked = d[i.name.slice(2)] === i.value; }); ['sz', 'dk', 'hi', 'sd'].forEach(function (k) { M.rp(k, k === 'sz' ? 100 : 1); }); M.say(X.rsd); }
  });
  // ---- وضع التركيز: يخفي قوائم الموقع والبريد
  var FX = el('<button type="button" class="mu-fx btn-ghost" hidden>' + ic('x', 'w-4 h-4') + '<span>' + e(X.fox) + '</span></button>'); W.appendChild(FX); FX.onclick = function () { focus(false); };
  function focus(on) { HT.classList.toggle('mi-focus', on); FX.hidden = !on; FB.setAttribute('aria-pressed', on ? 'true' : 'false'); if (on) FX.focus(); }
  var FB = el('<button type="button" class="mb-ib ms-zn" aria-pressed="false" title="' + e(X.fo) + '" aria-label="' + e(X.fo) + '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H3v5M16 3h5v5M8 21H3v-5M16 21h5v-5"/></svg></button>'); q('[data-mi-re]').after(FB); FB.onclick = function () { focus(!HT.classList.contains('mi-focus')); };
  // ---- الجولة: تُعرض مرة واحدة، ولا تحجب الصفحة
  var TC = el('<div class="mu-t" role="dialog" aria-live="polite" hidden></div>'), hl = null; W.appendChild(TC);
  function tend() { TC.hidden = true; if (hl) hl.classList.remove('mu-hl'); hl = null; q('.mb-nav').scrollTop = 0; one('mi_tour', '1'); }
  function tour(i) {
    var s = X.tr.filter(function (x) { var n = document.querySelector(x[0]); return n && n.offsetWidth; }); if (hl) hl.classList.remove('mu-hl'); if (i >= s.length) return tend(); hl = document.querySelector(s[i][0]); hl.classList.add('mu-hl'); hl.scrollIntoView({ block: 'nearest' }); TC.hidden = false; TC.setAttribute('aria-label', s[i][1]);
    TC.innerHTML = '<small>' + e(X.ts.replace('%1$s', i + 1).replace('%2$s', s.length)) + '</small><b>' + e(s[i][1]) + '</b><p>' + e(s[i][2]) + '</p><div class="mi-ln"><button type="button" class="btn-primary">' + e(i === s.length - 1 ? X.te : X.tn) + '</button>' + (i < s.length - 1 ? '<button type="button" class="btn-ghost">' + e(X.tk) + '</button>' : '') + '</div>'; var b = TC.querySelectorAll('button'); b[0].onclick = function () { tour(i + 1); }; if (b[1]) b[1].onclick = tend; b[0].focus({ preventScroll: true });
    var r = hl.getBoundingClientRect(), w = TC.offsetWidth, h = TC.offsetHeight, x = rtl ? r.right - w : r.left, y = r.bottom + 12; if (y + h > innerHeight - 76) y = r.top - h - 12; if (y < 76) { y = Math.min(Math.max(76, r.top), innerHeight - h - 76); x = rtl ? r.left - w - 12 : r.right + 12; } TC.style.left = Math.max(10, Math.min(x, innerWidth - w - 10)) + 'px'; TC.style.top = Math.max(10, y) + 'px';
  }
  // ---- الاختصارات: على الرسالة التي عليها التركيز، أو المفتوحة
  var gk = 0;
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { if (!TC.hidden) { ev.preventDefault(); return tend(); } if (HT.classList.contains('mi-focus') && !document.querySelector('dialog:modal') && !W.classList.contains('zen')) focus(false); return; }
    if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.isComposing || ev.defaultPrevented) return; var t = ev.target; if ((t !== document.body && !W.contains(t)) || t.closest('input,textarea,select,[contenteditable=true],[popover],[role=toolbar],[role=tablist]') || [].some.call(document.querySelectorAll('dialog[open]'), function (x) { return x !== D; })) return; var k = ev.code;
    if (ev.key === '?' || ev.key === '؟') { ev.preventDefault(); return document.querySelector('[data-mi-ky]').click(); } if (ev.shiftKey) return; if (D.open && D.matches(':modal')) return;
    if (gk && Date.now() - gk < 1200) { gk = 0; var f = { KeyI: 'inbox', KeyS: 'sentitems', KeyD: 'drafts' }[k]; if (f) { ev.preventDefault(); q('.mb-nav [data-fo=' + f + ']').click(); return; } } if (k === 'KeyG') { gk = Date.now(); return; }
    if (k === 'KeyZ') { ev.preventDefault(); return focus(!HT.classList.contains('mi-focus')); }
    var a = [].filter.call(L.querySelectorAll('.mi-row'), function (x) { return !x.hidden; }), c = t.closest('.mi-row') || L.querySelector('.mi-row[aria-current]:not([hidden])'), i = a.indexOf(c); if (!a.length) return;
    if (k === 'ArrowDown' || k === 'ArrowUp') { if (!L.contains(t)) return; ev.preventDefault(); var n = a[i < 0 ? 0 : i + (k === 'ArrowDown' ? 1 : -1)]; if (n) n.querySelector('.mi-rb').focus(); return; } if (!c) return;
    if (k === 'KeyX') { ev.preventDefault(); if (!M.picking()) q('[data-ms]').click(); c.querySelector('.mi-rb').click(); return; }
    var o = { KeyE: ['arch'], KeyS: ['snooze'], KeyU: ['read', 'unread'] }[k]; if (!o) return; for (var j = 0; j < o.length; j++) if (c.querySelector('[data-q=' + o[j] + ']')) { ev.preventDefault(); pre = {}; M.act(c, o[j]); return; }
  });
})();
