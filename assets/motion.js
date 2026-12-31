/* حركات المنصة المشتركة: transform وopacity فقط، ومن أوقف الحركة في جهازه لا يرى منها شيئًا */
(function () {
  var H = document.documentElement, AR = H.lang === 'ar', RTL = H.dir === 'rtl', mq = matchMedia('(prefers-reduced-motion:reduce)');
  function calm() { return mq.matches || document.hidden || !document.body.animate; }
  function all(s, r) { return [].slice.call((r || document).querySelectorAll(s)); }
  function box(r, cls, host) { var d = document.createElement('div'); d.className = 'mo-x ' + cls; d.setAttribute('aria-hidden', 'true'); d.style.cssText = 'left:' + r.left + 'px;top:' + r.top + 'px;width:' + r.width + 'px;height:' + r.height + 'px'; (host || document.body).appendChild(d); var q = d.getBoundingClientRect(); if (Math.abs(q.left - r.left) > 1 || Math.abs(q.top - r.top) > 1) { d.style.left = r.left * 2 - q.left + 'px'; d.style.top = r.top * 2 - q.top + 'px'; } return d; }
  var OK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path pathLength="1" stroke-dasharray="1" d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
  function tickIn(d) { d.querySelector('path').animate([{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], { duration: 260, delay: 60, fill: 'backwards', easing: 'ease-out' }); }
  function gone(d, wait) { var a = d.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 220, delay: wait, fill: 'forwards' }); a.onfinish = function () { d.remove(); }; }

  /* ---- الوضع الداكن ينتشر من زره ---- */
  var pass = false;
  addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-theme-toggle]'); if (!b || pass || calm() || !document.startViewTransition || e.ctrlKey || e.metaKey) return;
    e.preventDefault(); e.stopImmediatePropagation();
    var r = b.getBoundingClientRect(), x = e.clientX || r.left + r.width / 2, y = e.clientY || r.top + r.height / 2;
    H.style.setProperty('--tx', x + 'px'); H.style.setProperty('--ty', y + 'px'); H.style.setProperty('--tr', Math.ceil(Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y))) + 'px'); H.classList.add('mo-th');
    var t = document.startViewTransition(function () { pass = true; try { b.click(); } finally { pass = false; } }), end = function () { H.classList.remove('mo-th'); }; t.finished.then(end, end); if (t.ready) t.ready.catch(function () {});
  }, true);

  /* ---- الزر ينضغط ---- */
  var dn = null;
  function up() { if (!dn) return; var a = dn; dn = null; a[1].cancel(); if (a[0].isConnected) a[0].animate([{ scale: a[2] }, { scale: 1 }], { duration: 180, easing: 'cubic-bezier(.3,1.6,.5,1)' }); }
  document.addEventListener('pointerdown', function (e) {
    if (calm() || e.button) return; var b = e.target.closest && e.target.closest('button,.btn-primary,.btn-ghost,.btn-danger,.hn-b,.chip'); if (!b || b.disabled || b.matches('[role=tab],[role=switch],[role=option],[role=gridcell],[data-no-press]') || b.closest('.ui-tabs,.tmx-tabs,.dz-stage')) return;
    var r = b.getBoundingClientRect(); if (r.width > 420 || r.height > 72) return; var s = r.width > 180 ? .98 : .955; up(); dn = [b, b.animate([{ scale: 1 }, { scale: s }], { duration: 90, fill: 'forwards' }), s];
  }, true);
  ['pointerup', 'pointercancel', 'dragstart'].forEach(function (k) { addEventListener(k, up, true); }); addEventListener('blur', up);

  /* ---- زر الحفظ: علامة صح بعد نجاح حقيقي، لا بمجرد انتهاء الطلب ---- */
  var busy = [], fin = null, okAt = 0;
  function saved() { if (!fin || performance.now() - fin.at > 400 || performance.now() - okAt > 400) return; var f = fin, b = f.b, r = f.r; fin = null; okAt = 0; if (calm()) return;
    if (b.isConnected) r = b.getBoundingClientRect(); else { if (scrollY !== f.y) return; var n = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); b = n && n.closest('button'); if (!b) return; r = b.getBoundingClientRect(); }
    if (r.width < 34 || r.height < 24 || !b.closest('.btn-primary')) return; var d = box(r, 'mo-ok', b.closest('dialog[open]')); d.style.borderRadius = getComputedStyle(b).borderRadius; d.innerHTML = OK; tickIn(d); gone(d, 1000); }

  /* ---- الكارت يكبر ويصير هو الصفحة، ويرجع إلى مكانه عند العودة ---- */
  var CARD = '.fm-card,.ab-proj,.ads-row,article,.card,li,tr', put = function (o) { try { o ? sessionStorage.setItem('mo:open', JSON.stringify(o)) : sessionStorage.removeItem('mo:open'); } catch (x) {} }, idOf = function (u) { try { var q = new URL(u, location.href); return q.origin === location.origin ? q.searchParams.get('id') : null; } catch (x) { return null; } }, pageOf = function (u) { u = new URL(u, location.href); return u.searchParams.get('p') || u.pathname.replace(/^.*\//, ''); }, card = null;
  function opening(e) {
    if (!('onpageswap' in window) || calm() || e.button || e.ctrlKey || e.metaKey || e.shiftKey || !e.target.closest) return; var a = e.target.closest('a[href]'), h = a ? !a.target && !a.hasAttribute('download') && a.getAttribute('href') : (e.target.closest('button,input,label,select') ? '' : (e.target.closest('[data-href]') || { dataset: {} }).dataset.href), id = h && idOf(h), c = id && !idOf(location.href) && (a || e.target).closest(CARD);
    if (!c || !c.closest('#main')) return; var r = c.getBoundingClientRect(); if (r.width * r.height > innerWidth * innerHeight * .6) return; card = c; put({ id: id, t: Date.now(), sel: CARD, from: pageOf(location.href) }); try { sessionStorage.setItem('mo:from', pageOf(location.href)); } catch (x) {}
  }
  addEventListener('pageswap', function (e) {
    if (!e.viewTransition || !e.activation || calm()) return; var to = e.activation.entry.url, me = idOf(location.href), from = null, clear = function () { if (card) card.style.viewTransitionName = ''; card = null; H.classList.remove('mo-in'); }; try { from = sessionStorage.getItem('mo:from'); } catch (x) {}
    if (card && card.isConnected && idOf(to)) card.style.viewTransitionName = 'vt-card';
    else if (me && !idOf(to) && from && from === pageOf(to) && scrollY < innerHeight) { put({ id: me, t: Date.now(), sel: CARD, back: 1 }); H.classList.add('mo-in'); } else return;
    e.viewTransition.finished.then(clear, clear);
  });

  /* ---- النسخ ---- */
  var lastB = null, lastT = 0; addEventListener('click', function (e) { lastB = e.target.closest && e.target.closest('button,a,[role=button]'); lastT = performance.now(); opening(e); }, true);
  function copied(b) { var s = b && b.isConnected && b.querySelector('svg'); if (!s || calm()) return; var r = s.getBoundingClientRect(); if (!r.width || r.width > 40) return; var d = box(r, '', b.closest('dialog[open]')); d.style.color = '#0a9a56'; d.innerHTML = OK; d.firstChild.style.cssText = 'width:100%;height:100%'; s.animate([{ opacity: 1, scale: 1 }, { opacity: 0, scale: .4, offset: .12 }, { opacity: 0, scale: .4, offset: .86 }, { opacity: 1, scale: 1 }], 1300); tickIn(d); gone(d, 950); }
  var cb = navigator.clipboard; if (cb && cb.writeText) try { var wt = cb.writeText.bind(cb); cb.writeText = function (v) { var b = performance.now() - lastT < 1500 ? lastB : null, p = wt(v); p.then(function () { copied(b); }, function () {}); return p; }; } catch (x) {}

  /* ---- الخانة الخاطئة تهتز ورسالتها تحتها ---- */
  var act = 0, bad = null, eid = 0;
  addEventListener('click', function (e) { if (e.target.closest && e.target.closest('button,input[type=submit]')) act = performance.now(); }, true); addEventListener('keydown', function (e) { if (e.key === 'Enter') act = performance.now(); }, true);
  function clear(el) { var m = el._mo; if (!m) return; el._mo = null; m.remove(); el.removeAttribute('aria-invalid'); var d = (el.getAttribute('aria-describedby') || '').split(' ').filter(function (x) { return x && x !== m.id; }).join(' '); d ? el.setAttribute('aria-describedby', d) : el.removeAttribute('aria-describedby'); }
  document.addEventListener('invalid', function (e) {
    var el = e.target; if (performance.now() - act > 600 || el.type === 'file' || el.type === 'radio' || el.type === 'checkbox' || el.closest('table,[data-no-er]') || !el.getClientRects().length) return; var r = el.getBoundingClientRect(); if (r.width < 90) return;
    e.preventDefault(); clear(el); var m = document.createElement('small'), at = el, p = el.parentNode; m.className = 'mo-er'; m.id = 'mo-er' + (++eid); m.textContent = el.validationMessage;
    while (p && p !== el.form && /flex|grid/.test(getComputedStyle(p).display) && getComputedStyle(p).flexDirection !== 'column' && p.children.length > 1) { at = p; p = p.parentNode; }
    if (at.parentNode && getComputedStyle(at.parentNode).position === 'relative' && at.parentNode.querySelector('button,svg') && at.parentNode !== el.form) at = at.parentNode;
    at.insertAdjacentElement('afterend', m); el._mo = m; el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + m.id).trim());
    if (!calm()) el.animate([0, -6, 5, -4, 3, 0].map(function (x) { return { translate: x + 'px 0' }; }), 320);
    if (!bad) { bad = el; setTimeout(function () { var b = bad; bad = null; if (b.isConnected) { b.focus({ preventScroll: true }); b.scrollIntoView({ block: 'nearest' }); } }, 0); }
  }, true);
  ['input', 'change'].forEach(function (k) { document.addEventListener(k, function (e) { if (e.target._mo) clear(e.target); }, true); });
  document.addEventListener('reset', function (e) { [].forEach.call(e.target.elements, clear); }, true);

  /* ---- خط التبويب ينزلق، ولو كان التبويب رابطًا لصفحة ---- */
  var TS = '.ui-tabs,.tmx-tabs', AC = '.on,[aria-selected=true],[aria-current=page],[aria-pressed=true]', tabs = new WeakMap();
  function onOf(t) { return [].filter.call(t.children, function (x) { return x.matches(AC); })[0]; }
  function at(t, x) { var a = t.getBoundingClientRect(), r = x.getBoundingClientRect(); return { l: r.left - a.left + t.scrollLeft, w: r.width, y: Math.round(r.top - a.top), b: a.bottom - r.bottom }; }
  function slide(t, f, x) { var g = at(t, x); if (calm() || !g.w || !f.w || f.y !== g.y || Math.abs(f.l - g.l) < 2) return; if (getComputedStyle(t).position === 'static') t.style.position = 'relative'; var i = document.createElement('i'); i.className = 'mo-tl'; i.setAttribute('aria-hidden', 'true'); i.style.width = '100px'; i.style.bottom = g.b + 'px'; t.appendChild(i); t.classList.add('mo-ta');
    var L = Math.min(f.l, g.l), R = Math.max(f.l + f.w, g.l + g.w), k = function (l, w) { return { transform: 'translateX(' + l + 'px) scaleX(' + w / 100 + ')' }; }, a = i.animate([k(f.l, f.w), k(L, R - L), k(g.l, g.w)], { duration: 300, easing: 'cubic-bezier(.3,.7,.3,1)', fill: 'both' }); a.onfinish = a.oncancel = function () { i.remove(); if (!t.querySelector('.mo-tl')) t.classList.remove('mo-ta'); }; }
  function look(t) { var x = onOf(t), o = tabs.get(t); if (!x) return; if (o && o.x !== x) slide(t, o.g, x); if (!t.classList.contains('mo-ta') || !o || o.x !== x) tabs.set(t, { x: x, g: at(t, x) }); }
  function key(t) { return 'moT:' + location.pathname + (/[?&]p=(\w+)/.exec(location.search) || ['', ''])[1] + ':' + all(TS).indexOf(t); }
  all(TS).forEach(function (t) { var s = null; try { s = JSON.parse(sessionStorage.getItem(key(t))); sessionStorage.removeItem(key(t)); } catch (x) {} look(t); var x = onOf(t); if (s && x && Date.now() - s.at < 5000) slide(t, s.g, x); });
  addEventListener('click', function (e) { var a = e.target.closest && e.target.closest('.ui-tabs>*,.tmx-tabs>*'); if (!a) return; var t = a.parentNode, x = onOf(t); if (x && x.getClientRects().length) { tabs.set(t, { x: x, g: at(t, x) }); if (a.href) try { sessionStorage.setItem(key(t), JSON.stringify({ at: Date.now(), g: at(t, x) })); } catch (z) {} } }, true);

  /* ---- شريط يمتلئ مع خطوات النموذج ---- */
  var ST = '#cp-steps,#bk-steps,.rfq-steps';
  function prog(o) { var li = [].filter.call(o.children, function (x) { return x.matches('li'); }), c = -1; if (li.length < 2) return; li.forEach(function (x, i) { if (x.matches('.on,[aria-current=step]') || x.querySelector('.on,[aria-current=step]')) c = i; }); if (c < 0) return; var b = o._pg; if (!b || !b.isConnected) { b = o._pg = document.createElement('div'); b.className = 'mo-pg'; b.setAttribute('aria-hidden', 'true'); b.innerHTML = '<i></i>'; o.insertAdjacentElement('afterend', b); b.offsetWidth; } b.hidden = o.hidden; b.firstChild.style.setProperty('--p', (c + 1) / li.length); }

  /* ---- رقم الإشعارات يتقلب، والجرس يهتز مرة ---- */
  function roll(b, o, n) { var r = b.getBoundingClientRect(); if (calm() || !r.width || r.top < 0 || r.bottom > innerHeight) return; var cs = getComputedStyle(b), d = box(r, '', b.closest('dialog[open]')); d.style.background = cs.backgroundColor; d.style.color = cs.color; d.style.borderRadius = cs.borderRadius; d.style.font = cs.font; [[o, 0, -110], [n, 110, 0]].forEach(function (x) { var s = document.createElement('span'); s.textContent = x[0]; s.style.gridArea = '1/1'; d.appendChild(s); s.animate([{ transform: 'translateY(' + x[1] + '%)' }, { transform: 'translateY(' + x[2] + '%)' }], { duration: 380, easing: 'cubic-bezier(.3,1.2,.4,1)', fill: 'both' }); }); setTimeout(function () { d.remove(); }, 400); }
  var nums = new WeakMap(), num = function (b) { var s = b.querySelector('[aria-hidden]') || b; return b.hidden ? '' : s.textContent.trim(); };
  function count(b) { var n = num(b), o = nums.get(b); nums.set(b, n); if (o !== undefined && +n > (+o || 0)) roll(b, o || '0', n); }
  all('[data-un],[data-bell-badge]').forEach(function (b) { nums.set(b, num(b)); new MutationObserver(function () { count(b); }).observe(b, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['hidden'] }); });
  var bell = document.getElementById('tb-bell'); if (bell) (function () { var n = +bell.dataset.n || 0, w = document.getElementById('nv'), k = 'moBell:' + (w && w.dataset.u || ''), o = null; try { o = sessionStorage.getItem(k); sessionStorage.setItem(k, n); } catch (x) {}
    if (o !== null && n > +o) setTimeout(function () { var s = bell.querySelector('svg'), b = bell.querySelector('[data-bell-badge]'); if (calm()) return; if (s) s.animate([0, 16, -13, 9, -6, 3, 0].map(function (x) { return { transform: 'rotate(' + x + 'deg)', transformOrigin: '50% 10%' }; }), 800); if (b) roll(b, o, n); }, 500); })();

  /* ---- النافذة تتمدد من البطاقة وتعود إليها ---- */
  var src = null; addEventListener('click', function (e) { var c = e.target.closest && e.target.closest('tr,li,article,[data-id],[data-cid],[data-k],.card'), r = c && !c.closest('dialog') && c.getBoundingClientRect(); src = r && r.height < innerHeight * .6 && r.width > 40 ? { c: c, at: performance.now() } : null; }, true);
  function grow(d) { if (calm() || !src || performance.now() - src.at > 900 || d.matches('[data-no-grow],.cs-dlg')) return; var s = src.c, f = s.getBoundingClientRect(), t = d.getBoundingClientRect(); src = null; if (!s.isConnected || !f.width || !t.width || t.width > innerWidth * .97 && t.height > innerHeight * .97 && innerWidth > 700) return; if (isSide(d)) return; d._from = s;
    d.animate([{ transform: 'translate(' + (f.left + f.width / 2 - t.left - t.width / 2) + 'px,' + (f.top + f.height / 2 - t.top - t.height / 2) + 'px) scale(' + Math.max(.12, f.width / t.width) + ',' + Math.max(.06, f.height / t.height) + ')', opacity: .25 }, { opacity: 1, offset: .55 }, { transform: 'none', opacity: 1 }], { duration: 280, easing: 'cubic-bezier(.2,.85,.25,1)' }); d._r = t; }
  function shrink(d) { var s = d._from, t = d._r; d._from = null; if (!s || calm() || !s.isConnected) return; var f = s.getBoundingClientRect(); if (!f.width || f.bottom < 0 || f.top > innerHeight) return; var g = box(t, ''), cs = getComputedStyle(d); g.style.background = cs.backgroundColor; g.style.borderRadius = cs.borderRadius || '16px'; g.style.boxShadow = '0 20px 50px -20px rgb(0 0 0/.35)'; g.animate([{ transform: 'none', opacity: .9 }, { transform: 'translate(' + (f.left + f.width / 2 - t.left - t.width / 2) + 'px,' + (f.top + f.height / 2 - t.top - t.height / 2) + 'px) scale(' + f.width / t.width + ',' + f.height / t.height + ')', opacity: 0 }], { duration: 240, easing: 'cubic-bezier(.4,0,.2,1)' }).onfinish = function () { g.remove(); }; }

  /* ---- اللوحة الجانبية تُسحب بالإصبع ---- */
  var SIDE = 'dialog.vd-drawer,dialog.cal-side,#adk,#pr-dlg,.intg-drawer.shadow-2xl,.ads-drawer';
  function isSide(d) { return d.matches(SIDE); }
  function dirty(d) { return all('input,textarea,select', d).some(function (x) { return x.type === 'hidden' || x.type === 'search' || x.disabled ? false : x.type === 'checkbox' || x.type === 'radio' ? x.checked !== x.defaultChecked : x.tagName === 'SELECT' ? [].some.call(x.options, function (o) { return o.selected !== o.defaultSelected; }) && [].some.call(x.options, function (o) { return o.defaultSelected; }) : x.value !== x.defaultValue; }); }
  function closeIt(d) { var x = d.querySelector('[data-x],.dlg-x,[data-close],[data-drawer-close],.wsx-x,header button[aria-label]'); if (x) return x.click(); var ev = new Event('cancel', { cancelable: true }); if (d.dispatchEvent(ev) && d.close) d.close(); }
  var S = null;
  document.addEventListener('touchstart', function (e) { S = null; if (e.touches.length > 1 || calm()) return; var d = e.target.closest && e.target.closest(SIDE); if (!d || e.target.closest('input,textarea,select,canvas,[contenteditable],[draggable=true],[data-drag]')) return; for (var n = e.target; n && n !== d; n = n.parentElement) if (n.scrollWidth > n.clientWidth + 4 && /auto|scroll/.test(getComputedStyle(n).overflowX)) return; var r = d.getBoundingClientRect(), left = r.left <= 1 && r.right >= innerWidth - 1 ? RTL : r.left <= 1; S = { d: d, x: e.touches[0].clientX, y: e.touches[0].clientY, g: left ? -1 : 1, w: r.width, t: performance.now(), on: 0, m: 0 }; }, { passive: true });
  document.addEventListener('touchmove', function (e) { if (!S) return; var x = e.touches[0].clientX - S.x, y = e.touches[0].clientY - S.y; if (!S.on) { if (Math.abs(y) > 10 && Math.abs(y) > Math.abs(x)) { S = null; return; } if (x * S.g < 14 || Math.abs(x) < Math.abs(y) * 1.6) return; S.on = 1; S.dirty = dirty(S.d); } if (e.cancelable) e.preventDefault(); S.m = Math.max(0, x * S.g); if (S.dirty) S.m = Math.min(46, S.m * .3); if (S.a) S.a.cancel(); S.a = S.d.animate([{ transform: 'translateX(' + S.m * S.g + 'px)' }, { transform: 'translateX(' + S.m * S.g + 'px)' }], { duration: 1, fill: 'forwards' }); }, { passive: false });
  function end() { var s = S; S = null; if (!s || !s.on) return; var v = s.m / Math.max(1, performance.now() - s.t), out = !s.dirty && (s.m > s.w * .35 || v > .6 && s.m > 40), z = 'translateX(' + s.m * s.g + 'px)', back = function () { if (s.a) s.a.cancel(); s.d.animate([{ transform: z }, { transform: 'translateX(' + -s.m * .05 * s.g + 'px)', offset: .7 }, { transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' }); }; if (!out) return back();
    var a = s.d.animate([{ transform: z }, { transform: 'translateX(' + s.w * s.g + 'px)' }], { duration: 170, easing: 'ease-out', fill: 'forwards' }); a.onfinish = function () { if (s.a) s.a.cancel(); closeIt(s.d); requestAnimationFrame(function () { a.cancel(); if (s.d.open && s.d.tagName === 'DIALOG') back(); }); }; }
  document.addEventListener('touchend', end); document.addEventListener('touchcancel', end);

  /* ---- الصف المحذوف يُطوى ---- */
  var del = null, DW = /حذف|إزالة|أرشف|delete|remove|archive/i;
  addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('button,a,[role=menuitem]'); if (!b || b.closest('dialog.fx-ask')) return; if (!DW.test((b.getAttribute('aria-label') || '') + ' ' + (b.title || '') + ' ' + b.textContent.slice(0, 60))) return; var r = b.closest('tr,li,article,.kb-row,[data-id],.card'); if (!r || !r.parentElement || r.contains(document.getElementById('main'))) { return; } var q = r.getBoundingClientRect(); if (q.height > 260 || !q.height) return; del = { r: r, p: r.parentElement, i: [].indexOf.call(r.parentElement.children, r), n: r.parentElement.children.length, h: q.height, at: performance.now(), c: r.cloneNode(true) }; }, true);
  function fold() { var d = del; if (!d || d.r.isConnected) return; del = null; if (calm() || performance.now() - d.at > 20000 || !d.p.isConnected || d.p.children.length !== d.n - 1) return; var ds = getComputedStyle(d.p), tr = d.r.tagName === 'TR'; if (!tr && (/grid/.test(ds.display) || /flex/.test(ds.display) && ds.flexDirection !== 'column')) return;
    var g = document.createElement(d.r.tagName), inn = document.createElement('div'), h = d.h; g.setAttribute('aria-hidden', 'true'); g.inert = true; g.style.cssText = 'padding:0;border:0;margin:0;min-height:0;list-style:none;overflow:hidden;pointer-events:none'; inn.style.cssText = 'overflow:hidden;height:' + h + 'px'; if (tr) { var td = document.createElement('td'); td.colSpan = 99; td.style.cssText = 'padding:0;border:0'; td.appendChild(inn); g.appendChild(td); } else { all('[id],[name]', d.c).forEach(function (x) { x.removeAttribute('id'); x.removeAttribute('name'); }); inn.innerHTML = d.c.innerHTML; g.appendChild(inn); }
    d.p.insertBefore(g, d.p.children[d.i] || null); inn.animate([{ height: h + 'px', opacity: 1 }, { height: 0, opacity: 0 }], { duration: 240, easing: 'cubic-bezier(.4,0,.2,1)', fill: 'forwards' }).onfinish = function () { g.remove(); }; }

  /* ---- عدّاد دائري بجانب «تراجع» ---- */
  var UN = [['.pr-undo', 15000], ['.mg-u', 12000], ['#ld-undo', 10000], ['.mx-undo', 8000], ['.kb-undobar:not(.kb-draft)', 7000]];
  function ring(n) { UN.forEach(function (u) { var b = n.matches(u[0]) ? n : n.querySelector(u[0]); if (!b || b._rg) return; var k = b.querySelector('button'); if (!k) return; b._rg = 1; k.insertAdjacentHTML('beforebegin', '<svg class="mo-rg" viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="8"/><circle cx="10" cy="10" r="8" pathLength="1" stroke-dasharray="1"/></svg>'); if (!mq.matches) k.previousElementSibling.lastChild.animate([{ strokeDashoffset: 0 }, { strokeDashoffset: 1 }], { duration: u[1], fill: 'forwards' }); }); }

  /* ---- مراقب واحد لكل ما سبق ---- */
  new MutationObserver(function (l) {
    var T = new Set(), P = new Set();
    l.forEach(function (m) { var t = m.target;
      if (m.type === 'attributes') {
        if (m.attributeName === 'open') { if (t.tagName === 'DIALOG') t.open ? grow(t) : shrink(t); return; }
        if (m.attributeName === 'aria-busy') { if (t.tagName !== 'BUTTON') return; if (t.getAttribute('aria-busy') === 'true') busy.push({ b: t, r: t.getBoundingClientRect(), y: scrollY }); else busy = busy.filter(function (x) { if (x.b !== t) return true; x.at = performance.now(); fin = x; return false; }); return; }
        var q = t.closest(TS); if (q) T.add(q); q = t.closest(ST); if (q) P.add(q); return; }
      if (t.closest) { var w = t.closest(TS); if (w && !(m.addedNodes[0] && m.addedNodes[0].className === 'mo-tl')) T.add(w); w = t.closest(ST); if (w) P.add(w); }
      [].forEach.call(m.addedNodes, function (n) { if (n.nodeType !== 1 || n.classList.contains('mo-x')) return; ring(n); if (t.classList && t.classList.contains('fx-stack') && n.getAttribute('role') === 'status') okAt = performance.now(); if (n.matches(TS)) T.add(n); else if (n.firstElementChild) all(TS, n).forEach(function (x) { T.add(x); }); if (n.matches(ST)) P.add(n); else all(ST, n).forEach(function (x) { P.add(x); }); });
    });
    T.forEach(look); P.forEach(prog); if (del) fold(); if (fin) saved();
  }).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['open', 'aria-busy', 'class', 'aria-selected', 'aria-current', 'aria-pressed'] });
  all(ST).forEach(prog);
})();
