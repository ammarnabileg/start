/* منشئ الحملات: شريط خطوات (الحملة ← المجموعات ← الإعلانات ← المراجعة والإطلاق) بحالة كل خطوة،
   أزرار السابق/التالي، ومعاينة حية احترافية حسب المنصة والمكان (فيد / ستوري / ريلز…) مع الكاروسيل وتبديل النسخ */
(function () {
  var X = window.ABX, A = window.AB, root = document.getElementById('ab-app'); if (!X || !A || !root || !A.px) return;
  var D = X.D, S = X.S, P = A.px, esc = X.esc, fmt = X.fmt;
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  var setName = function (si) { return D.adSets[si].name || fmt(S.setN, si + 1); }, adName = function (si, ai) { return D.adSets[si].ads[ai].name || fmt(S.adN, ai + 1); };

  /* ---------- ترتيب الخطوات ---------- */
  function seq() { var o = [{ t: 'campaign', s: 0, a: 0 }]; D.adSets.forEach(function (st, si) { o.push({ t: 'adset', s: si, a: 0 }); st.ads.forEach(function (ad, ai) { o.push({ t: 'ad', s: si, a: ai }); }); }); o.push({ t: 'launch' }); return o; }
  function idx(cur) { var q = seq(); if (LV) return q.length - 1; for (var i = 0; i < q.length; i++) if (q[i].t === cur.t && (cur.t === 'campaign' || q[i].s === cur.s) && (cur.t !== 'ad' || q[i].a === cur.a)) return i; return 0; }
  function label(n) { return n.t === 'campaign' ? S.campaign : n.t === 'adset' ? setName(n.s) : n.t === 'ad' ? setName(n.s) + ' › ' + adName(n.s, n.a) : P.review; }
  var LV = false;
  function go(n) { if (n.t === 'launch') { LV = true; X.rerender(); window.scrollTo({ top: Math.max(0, root.getBoundingClientRect().top + scrollY - 80), behavior: 'smooth' }); return; }
    LV = false; X.go(n.t, n.s, n.a); window.scrollTo({ top: Math.max(0, root.getBoundingClientRect().top + scrollY - 80), behavior: 'smooth' }); }

  /* ---------- شريط الخطوات ---------- */
  function steps(iss) { var cur = X.sel(), errs = function (t) { return iss.filter(function (x) { return x.lvl === 'err' && (t === 'launch' || x.t === t); }).length; },
      tips = iss.filter(function (x) { return x.lvl !== 'err'; }).length, nAds = D.adSets.reduce(function (a, s) { return a + s.ads.length; }, 0),
      st = [['campaign', P.s1, 'target', X.gk() ? S.kinds[X.kindOf()][0] : (S.goals[D.campaign.goal] || [''])[0], errs('campaign')], ['adset', P.s2, 'users', (window.en1 || String)(fmt(P.nSets, D.adSets.length)), errs('adset')], ['ad', P.s3, 'image', (window.en1 || String)(fmt(P.nAds, nAds)), errs('ad')], ['launch', P.s4, 'spark', tips ? fmt(S.nTips, tips) : P.review, errs('launch')]];
    var gone = A.state === 'launched';
    if (gone) return '<nav class="ab-steps" style="display:none"></nav>'; // أُطلقت: لا معنى لسؤال «جاهز للإطلاق؟»
    var done = st.filter(function (x) { return !x[4]; }).length, pct = Math.round(done / 4 * 100);
    return '<nav class="ab-steps" aria-label="' + esc(P.steps) + '"><div class="ab-ring" style="--p:' + pct + '"><b>' + pct + '%</b></div>' + st.map(function (x, i) { var on = LV ? x[0] === 'launch' : cur.t === x[0], ok = !x[4];
      return '<button type="button" class="ab-step' + (on ? ' on' : '') + (ok ? ' ok' : ' bad') + '" data-step="' + x[0] + '"' + (on ? ' aria-current="step"' : '') + '><span class="ab-si">' + (ok && !on ? '✓' : ic(x[2], 'w-4 h-4')) + '</span><span class="min-w-0 text-start"><small>' + esc(fmt(P.stepN, i + 1)) + '</small><b>' + esc(x[1]) + '</b><em>' + (x[4] ? '<i>' + esc(fmt(P.nErr, x[4])) + '</i>' : esc(x[3])) + '</em></span></button>' + (i < 3 ? '<span class="ab-line' + (ok ? ' ok' : '') + '"></span>' : ''); }).join('') + '</nav>'; }
  function navBar() { var q = seq(), i = idx(X.sel()), pv = q[i - 1], nx = q[i + 1];
    var RT = document.documentElement.dir === 'rtl'; return '<div class="ab-nav">' + (pv ? '<button type="button" class="btn-ghost" data-nav="' + (i - 1) + '">' + ic(RT ? 'chevron-right' : 'chevron-left', 'w-4 h-4') + '<span class="truncate max-w-[22ch]">' + esc(label(pv)) + '</span></button>' : '<span></span>') +
      '<span class="text-[11px] text-ink-400 tabular-nums">' + (i + 1) + ' / ' + q.length + '</span>' +
      (nx ? '<button type="button" class="btn-primary" data-nav="' + (i + 1) + '"><span class="truncate max-w-[26ch]">' + esc(fmt(P.next, label(nx))) + '</span>' + ic(RT ? 'chevron-left' : 'chevron-right', 'w-4 h-4') + '</button>' : '<span></span>') + '</div>'; }
  root.addEventListener('click', function (e) { var b = e.target.closest('[data-step]'), n = e.target.closest('[data-nav]'), g = e.target.closest('[data-go],[data-x]'), v;
    if (g && !b && !n) LV = false; if (e.target.closest('[data-pvgo]')) { document.getElementById('ab-preview').scrollIntoView({ block: 'start', behavior: 'smooth' }); return; }
    if (n) return go(seq()[+n.dataset.nav]);
    if (!b) return; v = b.dataset.step; var iss = X.issues().filter(function (x) { return x.lvl === 'err' && x.t === v; })[0];
    if (v === 'launch') return go({ t: 'launch' }); if (iss) return go({ t: iss.t, s: iss.s || 0, a: iss.a || 0 }); go({ t: v, s: 0, a: 0 }); });


  /* ---------- شريط المجموعات/الإعلانات المضغوط (بديل الشجرة) ---------- */
  // الخطوة في العنوان: التحديث يبقيك مكانك، وزر الرجوع يعيدك خطوة
  function hash() { var c = X.sel(); return LV ? '#launch' : c.t === 'campaign' ? '#campaign' : '#' + c.t + '-' + c.s + (c.t === 'ad' ? '-' + c.a : ''); }
  function fromHash() { var m = /^#(campaign|launch|adset|ad)(?:-(\d+))?(?:-(\d+))?$/.exec(location.hash); if (!m) return false; if (m[1] === 'launch') { LV = true; X.rerender(); return true; } var s = +m[2] || 0, a = +m[3] || 0; if (m[1] !== 'campaign' && (!D.adSets[s] || m[1] === 'ad' && !D.adSets[s].ads[a])) return false; LV = false; X.go(m[1], s, a); return true; }
  window.addEventListener('popstate', fromHash); var ready = false;
  document.addEventListener('ab:render', function (e) { if (!ready || e.detail && e.detail.soft) return; var h = hash(); if (location.hash !== h) history.pushState(history.state, '', h); var m = document.getElementById('ab-multi'); if (m) m.hidden = !LV && X.sel().t !== 'campaign'; });
  window.addEventListener('load', function () { fromHash(); ready = true; if (!location.hash) history.replaceState(history.state, '', hash()); });
  function lk() { return !(A.state === 'draft' || A.state === 'failed') || !!(A.progress && (A.progress.done || []).length); }
  function chips() { var cur = X.sel(); if (LV || cur.t === 'campaign') return '';
    var h = '<div class="ab-chips">';
    D.adSets.forEach(function (st, si) { var on = cur.s === si;
      h += '<button type="button" class="ab-chip' + (on && cur.t === 'adset' ? ' on' : on ? ' cur' : '') + '" data-go="adset|' + si + '|">' + ic('users', 'w-3.5 h-3.5') + '<span>' + esc(setName(si)) + '</span></button>';
      if (cur.t === 'ad' && on) st.ads.forEach(function (ad, ai) { h += '<button type="button" class="ab-chip sub' + (cur.a === ai ? ' on' : '') + '" data-go="ad|' + si + '|' + ai + '">' + ic('image', 'w-3.5 h-3.5') + '<span>' + esc(adName(si, ai)) + '</span></button>'; });
      if (cur.t === 'ad' && on && !lk()) h += '<button type="button" class="ab-chip add" data-x="addad|' + si + '">' + esc('+ ' + S.addAd) + '</button>'; });
    if (cur.t === 'adset' && !lk()) h += '<button type="button" class="ab-chip add" data-x="addset">' + esc('+ ' + S.addSet) + '</button>';
    // الشجرة القديمة مخفية: بلا هذين الزرين لا يمكن نسخ مجموعة أو إعلان ولا حذفهما
    if (cur.t === 'ad') h += '<button type="button" class="ab-chip lg:hidden" data-pvgo>' + ic('eye', 'w-3.5 h-3.5') + '<span>' + esc(S.seePv) + '</span></button>';
    if (!lk()) { var ref = cur.t + '|' + cur.s + '|' + (cur.t === 'ad' ? cur.a : ''), nmx = cur.t === 'ad' ? adName(cur.s, cur.a) : setName(cur.s);
      h += '<span class="ms-auto flex gap-1"><button type="button" class="ab-chip" data-x="dup|' + ref + '" aria-label="' + esc(S.duplicate + ' ' + nmx) + '">' + ic('copy', 'w-3.5 h-3.5') + '<span>' + esc(S.duplicate) + '</span></button><button type="button" class="ab-chip" data-x="del|' + ref + '" aria-label="' + esc(S.del + ' ' + nmx) + '">' + ic('trash', 'w-3.5 h-3.5') + '<span>' + esc(S.del) + '</span></button></span>'; }
    return h + '</div>'; }

  /* ---------- المعاينة الحية ---------- */
  var PL = { meta: [['fb', 'Facebook'], ['ig', 'Instagram'], ['story', P.story]], linkedin: [['li', 'LinkedIn']], tiktok: [['tt', 'TikTok']], x: [['x', 'X']], pinterest: [['pin', 'Pinterest']], google: [['gd', 'Google']] };
  var place = null, vi = 0, card = 0;
  function host(u) { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return ''; } }
  function pick(ad) { var hs = [ad.headline].concat(ad.headlines || []).filter(Boolean), bs = [ad.body].concat(ad.bodies || []).filter(Boolean), n = Math.max(hs.length, bs.length, 1);
    return { n: n, h: hs.length ? hs[vi % hs.length] : '', b: bs.length ? bs[vi % bs.length] : '' }; }
  // المرن والمخصص للمكان والكتالوج تُعرض كصورة أو فيديو مما أُضيف لها
  function flat(ad, tall) { if (X.gk()) return Object.assign({}, ad, { format: 'image', imageUrl: tall ? (ad.squareUrl || ad.imageUrl) : (ad.imageUrl || ad.squareUrl) }); var v = ad.assetKind === 'video', o = Object.assign({}, ad), u = ad.format === 'flex' ? ((ad.assets || []).filter(Boolean)[0] || '') : ad.format === 'placement' ? (tall ? ad.storyUrl : v ? ad.videoUrl : ad.imageUrl) : null; if (u === null) return ad; o.format = v ? 'video' : 'image'; o.thumbnailUrl = ''; o[v ? 'videoUrl' : 'imageUrl'] = u; return o; }
  function media(ad, tall) { ad = flat(ad, tall); if (ad.format === 'catalog') return '<div class="ab-pm' + (tall ? ' tall' : '') + '"><span class="ab-ph">' + ic('image', 'w-10 h-10') + '<small>' + esc(S.goals.catalog_sales[1]) + '</small></span></div>';
    var src = ad.format === 'video' ? ad.thumbnailUrl : ad.imageUrl, cls = tall ? 'ab-pm tall' : 'ab-pm';
    if (ad.format === 'carousel') { var cs = (ad.cards || []).length ? ad.cards : [{}];
      return '<div class="ab-car" data-car>' + cs.map(function (c, k) { return '<div class="ab-cc"><div class="ab-pm sq">' + (c.imageUrl ? '<img src="' + esc(c.imageUrl) + '" alt="" onerror="this.outerHTML=\'<span class=ab-imgbad>' + esc(S.imgBad) + '</span>\'">' : '<span class="ab-ph">' + ic('image', 'w-8 h-8') + '</span>') + '</div><div class="ab-cct"><b dir="auto">' + esc(c.headline || P.noHead) + '</b>' + (c.description ? '<small dir="auto">' + esc(c.description) + '</small>' : '') + '</div></div>'; }).join('') + '</div>' +
        (cs.length > 1 ? '<div class="ab-dots">' + cs.map(function (_, k) { return '<i class="' + (k === 0 ? 'on' : '') + '"></i>'; }).join('') + '</div>' : ''); }
    return '<div class="' + cls + '">' + (ad.format === 'video' && !src && /^https:\/\//.test(ad.videoUrl || '') ? '<video src="' + esc(ad.videoUrl) + '" muted playsinline controls preload="metadata" style="width:100%;height:100%;object-fit:cover"></video>' : src ? '<img src="' + esc(src) + '" alt="" onerror="this.outerHTML=\'<span class=ab-imgbad>' + esc(S.imgBad) + '</span>\'">' : '<span class="ab-ph">' + ic(ad.format === 'video' ? 'play' : 'image', 'w-10 h-10') + '<small>' + esc(ad.format === 'video' ? P.noVideo : P.noImg) + '</small></span>') + (ad.format === 'video' && src ? '<span class="ab-play">▶</span>' : '') + '</div>'; }
  function more(t, n) { t = String(t || ''); return t.length > n ? esc(t.slice(0, n).trim()) + '… <b class="ab-more">' + esc(P.seeMore) + '</b>' : esc(t); }
  function frame(ad, pl) { var c = pick(ad), cta = { messages: S.chatCta, page_likes: S.likeCta }[D.campaign.goal] || (S.ctas || {})[ad.cta] || ad.cta, nm = D.accName || A.platformLabel, av = '<span class="ab-av">' + esc((nm || '?').charAt(0)) + '</span>', h = host(ad.linkUrl);
    if (pl === 'story' || pl === 'tt') return '<div class="ab-ph9">' + media(ad, true) + '<div class="ab-sto-top">' + av + '<b>' + esc(nm) + '</b><small>' + esc(P.sponsored) + '</small></div>' +
      '<div class="ab-sto-bot"><p dir="auto">' + more(c.b, 90) + '</p><span class="ab-sto-cta">' + esc(pl === 'tt' ? cta : '⌃ ' + cta) + '</span></div>' + (pl === 'tt' ? '<div class="ab-tt-side"><i>♥</i><i>💬</i><i>↗</i></div>' : '') + '</div>';
    if (pl === 'ig') return '<div class="ab-feed"><div class="ab-fh">' + av + '<div><b>' + esc(nm) + '</b><small>' + esc(P.sponsored) + '</small></div><span class="ms-auto">⋯</span></div>' + media(ad) +
      '<div class="ab-igcta"><span>' + esc(cta) + '</span><span>›</span></div><div class="ab-igic">♡ 💬 ➤<span class="ms-auto">⌑</span></div><p class="ab-fb-t" dir="auto"><b>' + esc(nm) + '</b> ' + more(c.b, 125) + '</p></div>';
    if (pl === 'x') return '<div class="ab-feed p-3"><div class="flex gap-2">' + av + '<div class="min-w-0 flex-1"><b class="text-[13px] text-[#081510]">' + esc(nm) + '</b> <small class="text-[#5C6862]">· ' + esc(P.promoted) + '</small><p class="text-[13px] text-[#081510] mt-0.5" dir="auto">' + more(c.b, 280) + '</p><div class="mt-2 overflow-hidden rounded-2xl border border-[#DDE5E0]">' + media(ad) + '<div class="px-3 py-2 text-[12px] text-[#5C6862]">' + esc(h) + '</div></div></div></div></div>';
    var li = pl === 'li';
    return '<div class="ab-feed"><div class="ab-fh">' + av + '<div><b>' + esc(nm) + '</b><small>' + esc(li ? P.promoted : P.sponsored) + ' · 🌐</small></div><span class="ms-auto">⋯</span></div><p class="ab-fb-t" dir="auto">' + more(c.b, li ? 150 : 125) + '</p>' + media(ad) +
      (ad.format === 'carousel' ? '' : '<div class="ab-link"><div class="min-w-0 flex-1">' + (h ? '<small dir="ltr">' + esc(h) + '</small>' : '') + '<b dir="auto">' + esc(c.h || P.noHead) + '</b></div><span class="ab-cta">' + esc(cta) + '</span></div>') +
      '<div class="ab-react">' + (li ? '<span>👍 ' + esc(P.like) + '</span><span>💬 ' + esc(P.comment) + '</span><span>↗ ' + esc(P.share) + '</span>' : '<span>👍</span><span>💬</span><span>↗</span>') + '</div></div>'; }
  function checks(ad, c) { var o = [], lim = { fb: [125, 40], ig: [125, 40], li: [150, 70], x: [280, 70], tt: [100, 40], story: [90, 40] }[place] || [125, 40];
    if (c.b.length > lim[0]) o.push(fmt(P.cutBody, lim[0])); if (c.h.length > lim[1]) o.push(fmt(P.cutHead, lim[1]));
    if (ad.format === 'image' && !ad.imageUrl) o.push(P.noImg); if (!ad.linkUrl && ['messages', 'page_likes', 'lead_generation'].indexOf(D.campaign.goal) < 0) o.push(P.noLink);
    return o; }
  function preview() { var box = document.getElementById('ab-preview'), s = X.sel(); if (!box) return;
    if (s.t !== 'ad') { box.innerHTML = ''; return; } var ad = D.adSets[s.s] && D.adSets[s.s].ads[s.a]; if (!ad) return;
    var pls = PL[D.platform] || [['fb', P.feed]]; if (!place || !pls.some(function (x) { return x[0] === place; })) place = pls[0][0];
    var c = pick(ad); if (vi >= c.n) vi = 0; var w = checks(ad, c);
    box.innerHTML = '<section class="card ab-pv"><div class="flex items-center gap-2 mb-3"><b class="text-sm text-ink-900 me-auto">' + ic('eye', 'w-4 h-4 inline') + ' ' + esc(P.live) + '</b>' +
      (pls.length > 1 ? '<div class="ab-seg">' + pls.map(function (x) { return '<button type="button" data-pl="' + x[0] + '" aria-pressed="' + (x[0] === place) + '" class="' + (x[0] === place ? 'on' : '') + '">' + esc(x[1]) + '</button>'; }).join('') + '</div>' : '<span class="text-[11px] text-ink-500">' + esc(pls[0][1]) + '</span>') + '</div>' +
      '<div class="ab-stage"><div class="p3w"><div class="p3' + (place === 'story' || place === 'tt' ? ' tall' : '') + '">' + [-9, -5, -1, 3].map(function (z) { return '<i class="p3-b" style="--z:' + z + 'px"></i>'; }).join('') + '<div class="ab-phone' + (place === 'story' || place === 'tt' ? ' tall' : '') + '">' + frame(ad, place) + '</div><i class="p3-g"></i></div></div></div>' +
      (c.n > 1 ? '<div class="ab-var"><button type="button" data-vi="-1" aria-label="' + esc(P.prev) + '">‹</button><span>' + esc(fmt(P.variant, vi + 1, c.n)) + '</span><button type="button" data-vi="1" aria-label="' + esc(P.nextV) + '">›</button></div>' : '') +
      (w.length ? '<ul class="ab-warn">' + w.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '<p class="ab-good">✓ ' + esc(P.looksGood) + '</p>') + '</section>';
    var car = box.querySelector('[data-car]'); if (car) car.addEventListener('scroll', function () { var k = Math.round(Math.abs(car.scrollLeft) / (car.firstChild.offsetWidth + 8)); box.querySelectorAll('.ab-dots i').forEach(function (d, j) { d.classList.toggle('on', j === k); }); }); }
  root.addEventListener('click', function (e) { var b = e.target.closest('#ab-preview [data-pl]'), v = e.target.closest('#ab-preview [data-vi]');
    if (b) { place = b.dataset.pl; preview(); } if (v) { var ad = D.adSets[X.sel().s].ads[X.sel().a], n = pick(ad).n; vi = (vi + +v.dataset.vi + n) % n; preview(); } });

  /* ---------- كل رسم ---------- */
  document.addEventListener('ab:render', function (e) { var iss = (e.detail && e.detail.issues) || X.issues();
    var top = root.firstElementChild; if (!top) return; var old = root.querySelector('.ab-steps'); if (old) old.outerHTML = steps(iss); else top.insertAdjacentHTML('afterend', steps(iss));
    root.classList.add('ab-wz'); root.dataset.cur = LV ? 'launch' : X.sel().t;
    var ed = document.getElementById('ab-editor'); if (ed && !(e.detail && e.detail.soft)) { var nb = root.querySelector('.ab-nav'); if (nb) nb.remove(); var oc = ed.querySelector('.ab-chips'); if (oc) oc.remove(); ed.insertAdjacentHTML('afterbegin', chips()); root.insertAdjacentHTML('beforeend', navBar()); }
    var on = root.querySelector('.ab-steps [aria-current]'), bar = on && on.parentNode; if (bar && bar.scrollWidth > bar.clientWidth) { var a = on.getBoundingClientRect(), b = bar.getBoundingClientRect(); bar.scrollLeft += a.left + a.width / 2 - b.left - b.width / 2; } // الخطوة الحالية ظاهرة على الجوال
    preview(); });
  X.rerender();
})();
