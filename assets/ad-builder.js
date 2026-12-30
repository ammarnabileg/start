/* منشئ الحملات: حملة ← مجموعات ← إعلانات. الحالة كلها في AB.data، وبتتحفظ لوحدها.
   كل حقل بيظهر حسب AB.caps (قدرات المنصة في زيرنيو)، عشان مفيش اختيار يفشل وقت الإطلاق. */
/** مبلغ كما يكتبه الناس: أرقام عربية، 1,250، 12,5 */
window.abAmt = function (s, cur) {
  s = String(s || '').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/٫/g, '.').replace(/[٬،]/g, ',').replace(/[\s\u00a0\u200e\u200f]/g, '');
  // مثل ads_amount في الخادم
  if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) s = s.replace(/,/g, '');
  else if (/^\d{1,3}(\.\d{3})+,\d+$/.test(s) || /^\d{1,3}(\.\d{3}){2,}$/.test(s)) s = s.replace(/\./g, '').replace(',', '.');
  else if (/^\d+,\d+$/.test(s)) s = s.replace(',', '.');
  if (!/^\d+(\.\d+)?$/.test(s)) return 0;
  // ما يُرسل فعلًا: منزلتان إلى الأسفل، وبلا كسور في عملات مثل الين (كما في ads_cur_decimals)
  var q = ['JPY', 'KRW', 'VND', 'CLP', 'PYG', 'ISK', 'UGX', 'XAF', 'XOF', 'IDR', 'COP', 'HUF', 'TWD', 'CRC'].indexOf(cur) > -1 ? 1 : 100; return Math.floor(+s * q + 1e-6) / q;
};
(function () {
  var A = window.AB, root = document.getElementById('ab-app'); if (!A || !root) return;
  var S = A.s, C = A.caps, D = A.data, locked = !(A.state === 'draft' || A.state === 'failed') || !!(A.progress && A.progress.inflight != null);
  /** أُنشئ على المنصة بالفعل؟ (إطلاق توقف في منتصفه: الباقي فقط يُصحَّح) */
  var part = function () { return ((A.progress || {}).done || []).length > 0; };
  // نسخة مطابقة لـ ab_batch وab_multi في الخادم
  function multi(a) { var n = function (x, l) { return [x].concat(l || []).filter(Boolean).length; }; return ['carousel', 'flex', 'catalog'].indexOf(a.format) < 0 && (n(a.headline, a.headlines) > 1 || n(a.body, a.bodies) > 1); }
  function bulk(s) { var g = D.campaign.goal, f = {}; if (C.multiAds !== 'creatives') return false; if (g === 'messages') return true; if (s.split || g === 'page_likes' || s.ads.length < 2) return false;
    if (s.ads.some(function (a) { f[a.leadGenFormId || ''] = 1; return ['image', 'video'].indexOf(a.format) < 0 || multi(a); })) return false;
    return g !== 'lead_generation' ? !Object.keys(f).some(Boolean) : Object.keys(f).length === 1; }
  // نسخة مطابقة لـ ab_kind وab_google_errors في الخادم
  function kindOf() { var k = D.campaign.kind || ''; return (C.kinds || []).indexOf(k) >= 0 ? k : ''; }
  function gk() { var k = kindOf(); return k === 'pmax' || k === 'demand_gen'; }
  function gErr(ad) { var E = [], pm = kindOf() === 'pmax', u = function (v) { return /^https:\/\/./.test(v || ''); }, uq = function (a, l) { return [a].concat(l || []).map(function (x) { return String(x || '').trim(); }).filter(function (x, i, z) { return x && z.indexOf(x) === i; }).slice(0, 5); };
    var h = uq(ad.headline, ad.headlines), b = uq(ad.body, ad.bodies), yt = String(ad.ytId || '').trim(), hm = pm ? 30 : 40, big = function (l, n) { return l.some(function (x) { return x.length > n; }); };
    if (h.length < (pm ? 3 : 1)) E.push(pm ? S.iG3H : S.iHead); if (big(h, hm)) E.push(fmt(S.iHeadLen, hm)); if (b.length < (pm ? 2 : 1)) E.push(pm ? S.iG2D : S.iBody); if (big(b, 90)) E.push(fmt(S.iBodyLen, 90));
    if (pm && b.length && b.every(function (x) { return x.length > 60; })) E.push(S.iG60); if ((pm || yt) && (!String(ad.longHeadline || '').trim() || ad.longHeadline.length > 90)) E.push(S.iGLong);
    if (!String(ad.bizName || '').trim() || ad.bizName.length > 25) E.push(S.iGBiz); if (yt && !/^[A-Za-z0-9_-]{11}$/.test(yt) && !/(youtu\.be\/|[?&]v=|\/shorts\/|\/embed\/)[A-Za-z0-9_-]{11}(?![A-Za-z0-9_-])/.test(yt)) E.push(S.iGYt);
    if (!u(ad.logoUrl)) E.push(S.iGLogo); if ([ad.imageUrl, ad.squareUrl].some(function (x) { return x && !u(x); })) E.push(S.iImg);
    if (pm ? !(u(ad.imageUrl) && u(ad.squareUrl)) : (!yt && !u(ad.imageUrl) && !u(ad.squareUrl))) E.push(pm ? S.iGImg2 : S.iGImg1); if (!u(ad.linkUrl)) E.push(S.iLink); return E; }
  var campStep = function () { return C.campaignsEndpoint && kindOf() !== 'smart'; };
  // نسخة مطابقة لـ ab_formats في الخادم
  function fmtsOf() { var g = D.campaign.goal; if (g === 'catalog_sales') return ['catalog']; return C.formats.filter(function (f) { return f !== 'catalog' && !(['messages', 'page_likes'].indexOf(g) >= 0 && (f === 'flex' || f === 'placement')) && !(g === 'page_likes' && f === 'carousel'); }); }
  function fixFmt() { var l = fmtsOf(); if (D.platform === 'meta') D.adSets.forEach(function (st) { st.ads.forEach(function (a) { if (l.indexOf(a.format) < 0) { var was = a._pf; a._pf = a.format; a.format = l.indexOf(was) >= 0 ? was : l[0]; } }); }); }
  function made(t, si, ai) { var d = (A.progress || {}).done || [], i = campStep() ? 1 : 0, hit = false; if (!d.length) return false; if (t === 'campaign') return true;
    D.adSets.forEach(function (st, s) { if (bulk(st)) { if (s === si) hit = d.indexOf(i) >= 0; i++; return; } st.ads.forEach(function (x, a) { if (C.multiAds === 'none' && a > 0) return; if (s === si && a === (t === 'ad' ? ai : 0)) hit = d.indexOf(i) >= 0; i++; }); }); return hit; }
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var fmt = function (s) { var a = [].slice.call(arguments, 1); return String(s || '').replace(/%s/g, function () { return a.length ? a.shift() : ''; }); };
  var uid = function (p) { return p + Math.random().toString(16).slice(2, 8); };
  var clone = function (o) { return JSON.parse(JSON.stringify(o)); };
  var $ = function (s, r) { return (r || root).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || root).querySelectorAll(s)); };
  // مواعيد قديمة محفوظة: البداية الماضية تعني «فور التشغيل»، والنهاية الماضية تُمسح ليختار المستخدم غيرها
  var oldDates = false; if (!locked && !part()) ['startDate', 'endDate'].forEach(function (k) { if (D.campaign[k] && D.campaign[k] <= A.now) { D.campaign[k] = ''; oldDates = true; } });
  var sel = { t: 'campaign', s: 0, a: 0 };
  var money = function (n, cur) { try { return new Intl.NumberFormat('en-US', { style: cur ? 'currency' : 'decimal', currency: cur || undefined, maximumFractionDigits: ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'].indexOf(cur) > -1 ? 3 : 2 }).format(+n || 0); } catch (e) { return (+n || 0) + ' ' + (cur || ''); } };

  // ---- كل دول العالم بالعربي/الإنجليزي من المتصفح
  var ISO = 'AD AE AF AG AI AL AM AO AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BW BY BZ CA CD CF CG CH CI CK CL CM CN CO CR CU CV CW CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IM IN IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TG TH TJ TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW'.split(' ');
  var dn; try { dn = new Intl.DisplayNames([A.lang === 'ar' ? 'ar' : 'en'], { type: 'region' }); } catch (e) { dn = null; }
  var cname = function (c) { try { return dn ? dn.of(c) : c; } catch (e) { return c; } };
  var flag = function (c) { return c.length === 2 ? String.fromCodePoint.apply(null, c.split('').map(function (x) { return 127397 + x.charCodeAt(0); })) : ''; };
  var GROUPS = { gulf: ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'], mena: ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG', 'JO', 'LB', 'IQ', 'MA', 'DZ', 'TN', 'LY', 'PS', 'SD', 'YE', 'SY', 'MR'], levant: ['JO', 'LB', 'PS', 'SY', 'IQ'], maghreb: ['MA', 'DZ', 'TN', 'LY', 'MR'], eu: ['DE', 'FR', 'IT', 'ES', 'NL', 'BE', 'AT', 'SE', 'DK', 'FI', 'IE', 'PT', 'PL', 'CZ', 'GR', 'RO', 'HU'], na: ['US', 'CA'] };

  // ---- الحفظ التلقائي
  var saveT, saving = false, dirty = false, dead = false, retryT, seq = 0, chain = Promise.resolve(true), waiters = []; // حفظ أُلغي لصالح أحدث منه: من ينتظره يأخذ نتيجة الأحدث
  // الحفظ بيرجع Promise (الإطلاق بيستناه)، والطلبات بتمشي ورا بعض بالترتيب، و«اتحفظ» بيتعلّم بس لو آخر تعديل هو اللي اتحفظ ونجح
  function save(now) {
    if (locked) return Promise.resolve(true); if (dead) return Promise.resolve(false); dirty = true; clearTimeout(saveT); clearTimeout(retryT); var my = ++seq;
    return new Promise(function (res) { var olds = waiters; waiters = []; waiters.push(res); olds.forEach(function (o) { waiters.push(o); }); var mine = waiters; res = function (v) { mine.splice(0).forEach(function (w) { w(v); }); }; saveT = setTimeout(function () {
      waiters = []; chain = chain.then(function () { saving = true; paintSave(S.saving);
        var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('action', 'save'); fd.append('id', A.id); fd.append('rev', A.rev || ''); fd.append('data', JSON.stringify(D));
        return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          saving = false; if (j.ok) A.rev = j.rev; if (j.conflict) { dead = true; dirty = false; aiToast(j.error); } if (j.ok && my === seq) dirty = false; paintSave(j.ok ? fmt(S.savedAt, j.at) : (j.error || S.saveErr), !j.ok); res(!!j.ok); return true;
        }).catch(function () { saving = false; paintSave(S.saveErr, true); retryT = setTimeout(function () { if (dirty) save(true); }, 5000); res(false); return true; }); });
    }, now ? 0 : 700); });
  }
  function paintSave(t, bad) { var e = $('#ab-save'); if (e) { e.textContent = t; e.className = 'text-xs ' + (bad ? 'text-red-600' : 'text-ink-500'); } }
  window.addEventListener('beforeunload', function (e) { if (dirty || saving) { e.preventDefault(); e.returnValue = ''; } });

  var EU = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'.split(' ');
  function eu(t) { return (t.countries || []).concat((t.regions || []).concat(t.cities || [], t.pins || []).map(function (g) { return g.cc; })).some(function (c) { return EU.indexOf(c) >= 0; }); }
  /** بصمة المجموعة: الجمهور، ومعه الإعلانات إن طُلب. مثل ab_set_key في الخادم */
  /** هل تصل المجموعتان إلى المكان نفسه؟ دولة مشتركة، أو مدينة داخل دولة الأخرى، أو دائرتان متقاطعتان */
  function meet(a, b) { a = a.targeting || {}; b = b.targeting || {}; var pl = function (t) { return [].concat(t.regions || [], t.cities || []); }, has = function (t, c) { return c && (t.countries || []).indexOf(c) >= 0; };
    if ((a.countries || []).some(function (c) { return has(b, c); })) return true; var all = function (t) { return pl(t).concat(t.pins || []); };
    if (all(a).some(function (g) { return has(b, g.cc); }) || all(b).some(function (g) { return has(a, g.cc); })) return true;
    if (pl(a).some(function (g) { return pl(b).some(function (h) { return h.key === g.key; }); })) return true;
    return (a.pins || []).some(function (p) { return (b.pins || []).some(function (q) { var r = Math.PI / 180, x = (q.lng - p.lng) * r * Math.cos((p.lat + q.lat) / 2 * r), y = (q.lat - p.lat) * r; return Math.sqrt(x * x + y * y) * 6371 < (+p.radius || 0) + (+q.radius || 0); }); }); }
  function twin(st, ads, geo) { var t = st.targeting || {}, o = {}; Object.keys(t).sort().forEach(function (k) { var v = t[k]; if (geo && ['countries', 'regions', 'cities', 'pins'].indexOf(k) >= 0) return; if (Array.isArray(v)) { if (!v.length) return; v = v.map(function (x) { return x && typeof x === 'object' ? (x.id || x.key || x.lat + ',' + x.lng) + '|' + (x.radius || '') : String(x); }).sort(); } else if (v === '' || v == null || v === false) return; else v = String(v); o[k] = v; });
    return JSON.stringify([o, ads ? (st.ads || []).map(function (a) { return JSON.stringify(Object.keys(a).sort().filter(function (k) { return ['id', 'name', 'art', 'angle'].indexOf(k) < 0; }).map(function (k) { return [k, a[k]]; })); }).sort() : 0]); }
  function norm(v) { return String(v).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه'); }
  // ---- الفحص (قواعد ثابتة + قدرات المنصة)
  var POL = (S.pol || []).map(function (r) { try { return [new RegExp(r[0], /Lu/.test(r[0]) ? 'u' : 'iu'), r[1]]; } catch (e) { return null; } }).filter(Boolean); // متصفح قديم لا يعرف التعبير: نتخطاه
  function issues() {
    if (window.DPick) A.now = DPick.now(); // الصفحة قد تبقى مفتوحة ساعات
    var out = [], c = D.campaign, cbo = c.budgetLevel === 'campaign' && C.cbo;
    var add = function (lvl, msg, t, s, a) { out.push({ lvl: lvl, msg: msg, t: t, s: s, a: a }); };
    if (!String(c.name || '').trim()) add('err', S.iName, 'campaign');
    if (C.goals.indexOf(c.goal) < 0) add('err', S.iGoal, 'campaign');
    var PEG = { SAR: 3.75, AED: 3.6725, QAR: 3.64, BHD: .376, OMR: .3845, JOD: .709 }[D.currency]; // عملات مثبتة على الدولار
    var bud = function (b, m, t, s) { var n = abAmt(b.amount, D.currency), mn = D.currency === 'USD' ? C.minDaily || 0 : 0; if (PEG && C.minDaily && n > 0 && (b.type === 'lifetime' ? n / span() : n) < C.minDaily * PEG) add('warn', fmt(S.iMinAbout, money(C.minDaily * PEG, D.currency)), t, s); if (b.amount === '' || b.amount == null) add('err', m, t, s); else if (!(n > 0)) add('err', S.iAmt, t, s); else if (mn && (b.type === 'lifetime' ? n / span() : n) < mn) add('err', fmt(S.iMinDaily, money(mn, D.currency)), t, s); if (b.type === 'lifetime' && !c.endDate) add('err', S.iLifeEnd, t, s); };
    if (cbo) bud(c.budget, S.iBudget, 'campaign');
    if (c.endDate && c.endDate <= A.now) add('err', S.iPast, 'campaign'); else if (c.startDate && c.endDate && c.endDate <= c.startDate) add('err', S.iDates, 'campaign');
    if (/^\d{4}-\d\d-\d\d$/.test(c.offerEnd || '')) { if (c.offerEnd < String(A.now).slice(0, 10)) add('warn', fmt(S.iOfferPast, '\u2068' + c.offerEnd + '\u2069'), 'campaign'); else if (!c.endDate || c.endDate.slice(0, 10) > c.offerEnd) add('warn', fmt(S.iOffer, '\u2068' + c.offerEnd + '\u2069'), 'campaign'); }
    if ((c.bidStrategy === 'LOWEST_COST_WITH_BID_CAP' || c.bidStrategy === 'COST_CAP') && !(abAmt(c.bidAmount, D.currency) > 0)) add('err', S.iBid, 'campaign');
    if (c.bidStrategy === 'LOWEST_COST_WITH_MIN_ROAS' && !(+c.roasFloor > 0)) add('err', S.iRoas, 'campaign');
    var kd = kindOf(), evs = (S.eventsP || {})[D.platform] || {}; if (gk() && (D.adSets.length > 1 || (D.adSets[0] || { ads: [] }).ads.length > 1)) add('err', S.iKindOne, 'campaign');
    if (kd === 'smart') { if (D.adSets.length > 1) add('err', S.iSmartOne, 'campaign'); if (['conversions', 'lead_generation', 'app_promotion'].indexOf(c.goal) < 0) add('err', S.iSmartGoal, 'campaign'); else if (c.goal === 'lead_generation' && !c.pixelId) add('err', S.iPixel, 'campaign'); if (c.goal !== 'app_promotion' && !evs[c.event]) add('err', S.iEvent, 'campaign'); }
    if (D.platform === 'reddit' && c.goal === 'conversions' && !evs[c.event]) add('err', S.iEvent, 'campaign');
    var cat = c.goal === 'catalog_sales', conv = cat || c.goal === 'conversions'; if (cat && !/^\d{5,30}$/.test(c.productSetId || '')) add('err', S.iPset, 'campaign');
    if (conv && !c.pixelId) add('err', S.iPixel, 'campaign'); else if (conv && D.platform === 'meta' && !c.event) add('err', S.iEvent, 'campaign');
    if (c.goal === 'app_promotion' && !(c.appId && /^https:\/\/./.test(c.appUrl || ''))) add('err', S.iApp, 'campaign');
    if (c.goal === 'messages') { if (!S.dests[c.dest]) add('err', S.iDest, 'campaign'); if (c.dest === 'whatsapp' && String(c.waNumber || '').trim() && !/^(\+|00)[1-9]\d{7,14}$/.test(String(c.waNumber).replace(/[٠-٩]/g, function (x) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(x); }).replace(/[\s().-]/g, ''))) add('err', S.iWaNum, 'campaign'); if (!String(c.greet || '').trim() !== !String(c.prefill || '').trim()) add('err', S.iGreet, 'campaign'); }
    if (!D.adSets.length) add('err', S.iNoSets, 'campaign');
    D.adSets.forEach(function (st, si) {
      var tg = st.targeting;
      if (!cbo) bud(st.budget, S.iSetBudget, 'adset', si);
      if (!(tg.countries || []).length && !(tg.regions || []).length && !(tg.cities || []).length && !(C.targeting.pins && (tg.pins || []).length)) add('err', S.iGeo, 'adset', si);
      if (C.targeting.pins) (tg.pins || []).filter(function (x) { return !x.cc; }).slice(0, 1).forEach(function (x) { add('err', fmt(S.iPinCc, x.name || '-'), 'adset', si); });
      if (+tg.ageMin > +tg.ageMax) add('err', S.iAges, 'adset', si); if (tg.advantage && C.targeting.advantage && (+tg.ageMin < 18 || +tg.ageMin > 25 || +tg.ageMax < 65)) add('err', S.iAdv, 'adset', si);
      if ((C.targeting.placements || []).length && tg.placementsMode === 'manual' && !(tg.placements || []).length) add('err', S.iPlace, 'adset', si); if (D.platform === 'meta' && eu(tg) && !String(c.beneficiary || '').trim()) add('err', S.iEu, 'campaign');
      if (+tg.ageMax - +tg.ageMin < 5) add('warn', S.iNarrowAge, 'adset', si);
      if (!st.ads.length) add('err', S.iNoAds, 'adset', si); if (st.ads.length > 1 && st.ads.some(function (a) { return a.format === 'flex'; })) add('err', S.iFlexOne, 'adset', si);
      if (C.maxAdsPerSet && st.ads.length > C.maxAdsPerSet) add('err', fmt(S.iMaxAds, C.maxAdsPerSet), 'adset', si);
      st.ads.forEach(function (ad, ai) {
        var txt = (ad.headline + ' ' + ad.body + ' ' + (ad.headlines || []).join(' ') + ' ' + (ad.bodies || []).join(' ')).toLowerCase();
        if (gk()) { gErr(ad).forEach(function (m) { add('err', m, 'ad', si, ai); }); return; }
        if (!String(ad.body || '').trim()) add('err', S.iBody, 'ad', si, ai);
        if (C.maxBody && String(ad.body || '').length > C.maxBody) add('err', fmt(S.iBodyLen, C.maxBody), 'ad', si, ai);
        if (C.maxHeadline && [ad.headline].concat(ad.headlines || []).some(function (h) { return String(h || '').length > C.maxHeadline; })) add('err', fmt(S.iHeadLen, C.maxHeadline), 'ad', si, ai);
        if (fmtsOf().indexOf(ad.format) < 0) add('err', S.iFormat, 'ad', si, ai);
        var ok = function (u) { return /^https:\/\/./.test(u || ''); }, pool = (ad.assets || []).filter(Boolean);
        if (ad.format === 'flex' && (!pool.length || !pool.every(ok))) add('err', S.iFlex, 'ad', si, ai);
        if (ad.format === 'placement' && !(ok(ad.assetKind === 'video' ? ad.videoUrl : ad.imageUrl) && ok(ad.storyUrl))) add('err', S.iPlaceMedia, 'ad', si, ai);
        if (ad.format === 'image' && !/^https:\/\//.test(ad.imageUrl || '')) add('err', S.iImg, 'ad', si, ai);
        if (ad.format === 'video' && !/^https:\/\//.test(ad.videoUrl || '')) add('err', S.iVid, 'ad', si, ai);
        if (ad.format === 'carousel' && (ad.cards || []).length < 2) add('err', S.iCards, 'ad', si, ai); else if (ad.format === 'carousel' && ad.cards.some(function (k) { return !/^https:\/\//.test(k.imageUrl || '') || (k.linkUrl && !/^https:\/\//.test(k.linkUrl)); })) add('err', S.iCardMedia, 'ad', si, ai);
        var bare = ['page_likes', 'messages'].indexOf(c.goal) >= 0; if (c.goal !== 'page_likes' && ['meta', 'google', 'pinterest', 'linkedin', 'openai', 'reddit', 'microsoft'].indexOf(D.platform) >= 0 && (ad.format !== 'carousel' || D.platform !== 'meta') && !String(ad.headline || '').trim()) add('err', S.iHead, 'ad', si, ai);
        var needLink = !bare && ['lead_generation', 'page_visits'].indexOf(c.goal) < 0 && ['WHATSAPP_MESSAGE', 'MESSAGE_PAGE', 'INSTAGRAM_MESSAGE', 'CALL_NOW', 'LIKE_PAGE'].indexOf(ad.cta) < 0 && !ad.leadGenFormId; if (kindOf() === 'smart') needLink = c.goal !== 'app_promotion';
        if (!bare && (needLink || ad.linkUrl) && !/^https:\/\//.test(ad.linkUrl || '')) add('err', S.iLink, 'ad', si, ai);
        if (c.goal === 'lead_generation' && C.leadForm && !ad.leadGenFormId) add('err', S.iLeadForm, 'ad', si, ai);
        var rw = (S.riskWords || []).filter(function (w) { return norm(txt).indexOf(norm(w)) >= 0; })[0]; if (rw) add('warn', fmt(S.iRisk, rw), 'ad', si, ai); var raw = [ad.headline, ad.body].concat(ad.headlines || [], ad.bodies || []).join('\n'); if ((S.holes || []).some(function (h) { return raw.indexOf(h) >= 0; })) add('err', S.iHole, 'ad', si, ai);
        POL.forEach(function (r) { if (r[0].test(raw)) add('warn', r[1], 'ad', si, ai); });
      });
    });
    // تداخل الجماهير بين المجموعات (نفس الدول ونفس السن ومن غير اهتمامات مختلفة)
    for (var i = 0; i < D.adSets.length; i++) for (var j = i + 1; j < D.adSets.length; j++) {
      if (twin(D.adSets[i], 1) === twin(D.adSets[j], 1)) add('err', fmt(S.iTwin, setName(i), setName(j)), 'adset', j); else if (twin(D.adSets[i], 0, 1) === twin(D.adSets[j], 0, 1) && meet(D.adSets[i], D.adSets[j])) add('warn', fmt(S.iOverlap, setName(i), setName(j)), 'adset', j);
    }
    // ---- مستشار الحملة: قواعد مبنية على توصيات المنصات ودراسات حالة B2B (مش أخطاء: مابتمنعش الإطلاق)
    var A2 = S.adv || {}, pf = D.platform, tip = function (key, t, s2, a2) { if (A2[key]) add('tip', A2[key], t, s2, a2); };
    var dailyOf = function (st) { return cbo ? abAmt(c.budget.amount, D.currency) / Math.max(1, D.adSets.length) : abAmt(st.budget.amount, D.currency); };
    if ((pf === 'linkedin' || pf === 'meta') && ['traffic', 'engagement'].indexOf(c.goal) >= 0 && C.goals.indexOf('lead_generation') >= 0) tip('leadGoal', 'campaign');
    if (pf === 'meta' && D.adSets.length > 3) tip('consolidate', 'campaign');
    if ((pf === 'meta' || pf === 'tiktok') && ['lead_generation', 'conversions'].indexOf(c.goal) >= 0) tip('learning', 'campaign');
    if ((c.bidStrategy === 'COST_CAP' || c.bidStrategy === 'LOWEST_COST_WITH_BID_CAP') && !c.startDate) tip('looseBid', 'campaign');
    var hasAudList = (window.__abAud || []).length > 0;
    D.adSets.forEach(function (st, si) {
      var tg = st.targeting || {}, ads = st.ads || [];
      if (pf === 'linkedin') {
        var facets = ['industries', 'seniorities', 'jobFunctions', 'skills', 'companySizes'].filter(function (k) { return (tg[k] || []).length; }).length;
        if (!facets && !tg.audienceId) tip('liB2b', 'adset', si);
        if (facets > 3) tip('liHyper', 'adset', si);
        if (((tg.seniorities || []).length > 0) !== ((tg.jobFunctions || []).length > 0)) tip('liPair', 'adset', si);
        if ((tg.languages || []).length > 1) tip('liLang', 'adset', si);
        if (ads.length < 3 && C.maxAdsPerSet !== 1) tip('liAds', 'adset', si);
      }
      if (pf === 'meta') {
        if ((tg.interests || []).length + (tg.workPositions || []).length + (tg.behaviors || []).length > 8 && !tg.advantage) tip('metaBroad', 'adset', si);
        if (c.goal !== 'catalog_sales' && !ads.some(function (a) { return a.format === 'video' || a.assetKind === 'video'; }) && (C.formats || []).indexOf('video') >= 0) tip('metaVideo', 'adset', si);
      }
      if (hasAudList && !(tg.audienceExclude || []).length && ['lead_generation', 'conversions'].indexOf(c.goal) >= 0) tip('exclude', 'adset', si);
      if (['EG', 'SA', 'AE', 'KW', 'QA', 'BH', 'OM'].some(function (cc) { return (tg.countries || []).indexOf(cc) >= 0; }) && !ads.some(function (a) { return /[؀-ۿ]/.test((a.headline || '') + (a.body || '') + ((a.bodies || [])[0] || '')); })) tip('arabic', 'adset', si);
    });
    if (out.length && !out.some(function (x) { return x.lvl === 'err'; })) tip('afterLaunch', 'campaign');
    return out;
  }
  /** أيام الحملة من الآن (أو البداية) حتى النهاية. 1 إن لم تُحدد نهاية */
  function span() { var c = D.campaign, s = c.startDate > A.now ? c.startDate : A.now; return c.endDate ? Math.max(1, Math.ceil((new Date(c.endDate) - new Date(s)) / 864e5)) : 1; }
  /** [يومي, إجمالي ثابت] لكل ما سيُصرف فعلًا */
  function spend() { var cbo = D.campaign.budgetLevel === 'campaign' && C.cbo, r = [0, 0]; (cbo ? [D.campaign] : D.adSets).forEach(function (x) { r[x.budget.type === 'lifetime' ? 1 : 0] += abAmt(x.budget.amount, D.currency); }); return r; }
  var setName = function (si) { return D.adSets[si].name || fmt(S.setN, si + 1); };
  var adName = function (si, ai) { return D.adSets[si].ads[ai].name || fmt(S.adN, ai + 1); };

  // ---- الرسم
  function render() {
    var iss = issues(), errs = iss.filter(function (x) { return x.lvl === 'err'; }).length;
    root.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-4">'
      + '<a href="' + esc(A.listUrl) + '" class="link text-sm">' + esc(S.back) + '</a><span class="text-ink-300">/</span>'
      + '<b class="text-ink-900 truncate max-w-[40ch]">' + esc(D.campaign.name || S.untitled) + '</b>'
      + '<span class="text-[11px] rounded bg-ink-100 text-ink-700 px-1.5 py-0.5">' + esc(A.platformLabel) + ' · ' + esc(D.accName) + ' · ' + esc(D.currency) + '</span>'
      + (locked ? '<span class="text-[11px] rounded bg-lime-100 text-lime-800 px-1.5 py-0.5">' + esc(S.lockedTag) + '</span>' : '')
      + '<span id="ab-save" class="text-xs text-ink-500 ms-auto">' + esc(locked ? '' : S.autosave) + '</span>'
      + '<span id="ab-tools" class="flex flex-wrap gap-2"></span></div>'
      + '<div class="grid gap-4 xl:grid-cols-[280px_minmax(0,1fr)_340px] items-start">'
      + '<aside class="card p-3 xl:sticky xl:top-4" id="ab-tree">' + tree(iss) + '</aside>'
      + '<main id="ab-editor" class="space-y-4">' + editor() + '</main>'
      + '<aside class="space-y-4 xl:sticky xl:top-4" id="ab-side">' + side(iss, errs) + '</aside></div>';
    if (locked || made(sel.t, sel.s, sel.a)) $$('#ab-editor input, #ab-editor select, #ab-editor textarea, #ab-editor button[data-x]').forEach(function (x) { x.disabled = true; });
    document.dispatchEvent(new CustomEvent('ab:render', { detail: { issues: iss } }));
  }
  function badge(iss, t, s, a) { var n = iss.filter(function (x) { return x.lvl === 'err' && x.t === t && (s == null || x.s === s) && (a == null || x.a === a); }).length; return n ? '<span class="ms-auto text-[10px] rounded-full bg-red-600 text-white px-1.5">' + n + '</span>' : ''; }
  function tree(iss) {
    var on = function (t, s, a) { return sel.t === t && (s == null || sel.s === s) && (a == null || sel.a === a); };
    var item = function (t, s, a, label, sub, ico, lvl) {
      return '<div class="group flex items-center gap-1.5 rounded-lg ' + (on(t, s, a) ? 'bg-brand-50 text-brand-800' : 'hover:bg-ink-50 text-ink-700') + '" style="padding-inline-start:' + (lvl * 14 + 6) + 'px">'
        + '<button type="button" data-go="' + t + '|' + (s == null ? '' : s) + '|' + (a == null ? '' : a) + '" class="flex-1 min-w-0 flex items-center gap-2 py-1.5 text-start text-sm"><span class="shrink-0 text-ink-400">' + ico + '</span><span class="truncate">' + esc(label) + '</span>' + (sub ? '<span class="text-[11px] text-ink-400 shrink-0">' + esc(sub) + '</span>' : '') + badge(iss, t, s, a) + '</button>'
        + (t === 'campaign' || locked ? '' : '<span class="ab-tact hidden group-hover:flex shrink-0"><button type="button" data-x="dup|' + t + '|' + s + '|' + (a == null ? '' : a) + '" class="p-1 text-ink-400 hover:text-ink-900" title="' + esc(S.duplicate) + '" aria-label="' + esc(S.duplicate) + '">⧉</button><button type="button" data-x="del|' + t + '|' + s + '|' + (a == null ? '' : a) + '" class="p-1 text-ink-400 hover:text-red-600" title="' + esc(S.del) + '">✕</button></span>') + '</div>';
    };
    var cbo = D.campaign.budgetLevel === 'campaign' && C.cbo;
    var h = item('campaign', null, null, D.campaign.name || S.untitled, cbo && D.campaign.budget.amount ? money(abAmt(D.campaign.budget.amount, D.currency), D.currency) : '', '▣', 0);
    D.adSets.forEach(function (st, si) {
      h += item('adset', si, null, setName(si), !cbo && st.budget.amount ? money(abAmt(st.budget.amount, D.currency), D.currency) : '', '◫', 1);
      st.ads.forEach(function (ad, ai) { h += item('ad', si, ai, adName(si, ai), ad.format === 'video' ? '▶' : ad.format === 'carousel' ? '⧉' : '', '▭', 2); });
      if (!locked) h += '<button type="button" data-x="addad|' + si + '" class="text-xs link py-1" style="padding-inline-start:' + (2 * 14 + 10) + 'px">+ ' + esc(S.addAd) + '</button>';
    });
    if (!locked) h += '<button type="button" data-x="addset" class="mt-2 w-full rounded-lg border border-dashed border-ink-300 text-sm text-ink-600 py-2 hover:bg-ink-50">+ ' + esc(S.addSet) + '</button>';
    return h;
  }

  var big = function (n) { n = +n || 0; return n >= 1e6 ? (n / 1e6).toFixed(n >= 1e7 ? 0 : 1) + 'M' : n >= 1e3 ? Math.round(n / 1e3) + 'K' : String(n); };
  // ---- حقول مساعدة
  var field = function (label, inner, hint) { return '<label class="block"><span class="label">' + esc(label) + '</span>' + inner + (hint ? '<span class="block text-[11px] text-ink-500 mt-1">' + esc(hint) + '</span>' : '') + '</label>'; };
  // مجموعة أزرار أو خانات: ليست <label> حتى لا يضغط العنوان أول زر فيها
  var icpNote = {}; // نتيجة «اقترح من عملائي» تبقى تحت الزر بعد إعادة الرسم
  var fieldG = function (label, inner, hint) { return '<div role="group" aria-label="' + esc(label) + '"><span class="label">' + esc(label) + '</span>' + inner + (hint ? '<span class="block text-[11px] text-ink-500 mt-1">' + esc(hint) + '</span>' : '') + '</div>'; };
  var inp = function (path, val, attrs) { return '<input class="input" data-p="' + path + '" value="' + esc(val == null ? '' : val) + '" ' + (attrs || '') + '>'; };
  var selBox = function (path, val, opts) { return '<select class="input" data-p="' + path + '">' + opts.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(val) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>'; };
  var card = function (title, body, extra) { return '<section class="card p-5 space-y-4"><div class="flex items-center gap-2"><h3 class="font-bold text-ink-900 me-auto">' + esc(title) + '</h3>' + (extra || '') + '</div>' + body + '</section>'; };
  var chips = function (items, rmKey) { return '<div class="flex flex-wrap gap-1.5">' + items.map(function (x, i) { return '<span class="inline-flex items-center gap-1 rounded-full bg-brand-50 text-brand-800 text-xs px-2.5 py-1">' + x[0] + (locked ? '' : '<button type="button" data-x="rm|' + rmKey + '|' + i + '" class="opacity-60 hover:opacity-100" aria-label="' + esc(S.del) + '">×</button>') + '</span>'; }).join('') + '</div>'; };

  function editor() {
    if (sel.t === 'campaign') return campEditor();
    if (sel.t === 'adset') return setEditor(sel.s);
    return adEditor(sel.s, sel.a);
  }
  function campEditor() {
    var c = D.campaign, cbo = c.budgetLevel === 'campaign';
    var goals = '<div class="grid gap-2 grid-cols-2 lg:grid-cols-3">' + C.goals.map(function (g) { var on = c.goal === g; return '<button type="button" data-set="campaign.goal" data-v="' + g + '" aria-pressed="' + on + '" class="text-start rounded-xl border p-3 transition ' + (on ? 'border-brand-500 bg-brand-50' : 'border-ink-200 hover:border-ink-300') + '"><b class="block text-sm text-ink-900">' + esc((S.goals[g] || [g])[0]) + '</b><span class="text-[11px] text-ink-500">' + esc((S.goals[g] || ['', ''])[1]) + '</span></button>'; }).join('') + '</div>';
    var bud = (C.cbo ? '<div class="seg w-max">' + ['adset', 'campaign'].map(function (l) { return '<button type="button" data-set="campaign.budgetLevel" data-v="' + l + '" class="' + (c.budgetLevel === l ? 'on' : '') + '" aria-pressed="' + (c.budgetLevel === l) + '">' + esc(l === 'campaign' ? S.cbo : S.abo) + '</button>'; }).join('') + '</div><p class="text-[11px] text-ink-500">' + esc(cbo ? S.cboHint : S.aboHint) + '</p>' : '<p class="text-[11px] text-ink-500">' + esc(S.aboOnly) + '</p>')
      + (cbo && C.cbo ? '<div class="grid gap-3 sm:grid-cols-2">' + field(S.amount + ' (' + D.currency + ')', inp('campaign.budget.amount', c.budget.amount, 'type="text" inputmode="decimal" maxlength="20" dir="ltr"')) + field(S.budgetType, selBox('campaign.budget.type', c.budget.type, C.budgetTypes.map(function (t) { return [t, S[t]]; }))) + '</div>' : '');
    var bid = C.bid.length > 1 ? '<div class="grid gap-3 sm:grid-cols-2">' + field(S.bidStrategy, selBox('campaign.bidStrategy', c.bidStrategy, C.bid.map(function (b) { return [b, (S.bids[b] || b)]; })), (S.bidHints || {})[c.bidStrategy])
      + ((c.bidStrategy === 'LOWEST_COST_WITH_BID_CAP' || c.bidStrategy === 'COST_CAP') ? field(S.bidAmount + ' (' + D.currency + ')', inp('campaign.bidAmount', c.bidAmount, 'type="text" inputmode="decimal" maxlength="20" dir="ltr"')) : '')
      + (c.bidStrategy === 'LOWEST_COST_WITH_MIN_ROAS' ? field(S.roasFloor, inp('campaign.roasFloor', c.roasFloor, 'type="number" min="0" step="0.01" dir="ltr" placeholder="2.5"')) : '') + '</div>' : '';
    var dates = '<div class="grid gap-3 sm:grid-cols-2">' + field(S.start, inp('campaign.startDate', c.startDate, 'type="datetime-local" data-dp="start" data-dp-to="#ab-end" id="ab-start"')) + field(S.end, inp('campaign.endDate', c.endDate, 'type="datetime-local" data-dp="end" data-dp-from="#ab-start" id="ab-end"')) + '</div>'
      + (locked ? '' : '<div class="grid gap-3 sm:grid-cols-2 items-end">' + field(S.offerEnd, inp('campaign.offerEnd', c.offerEnd, 'type="date" data-dp="end" id="ab-offer"'), S.offerEndH) + (c.offerEnd && c.offerEnd >= String(A.now).slice(0, 10) && (!c.endDate || c.endDate.slice(0, 10) > c.offerEnd) ? '<div><p class="text-xs rounded-lg bg-amber-50 text-amber-900 px-3 py-2 mb-2" role="status">' + esc(fmt(S.iOffer, '\u2068' + c.offerEnd + '\u2069')) + '</p><button type="button" class="btn-ghost text-sm" data-x="offerfix">' + esc(S.offerFix) + '</button></div>' : '') + '</div>')
      + (!locked && (A.seasons || []).length ? '<div><span class="label">' + esc(S.seaT) + '</span><div class="flex flex-wrap gap-2 mt-1.5">' + A.seasons.map(function (z, i) { var on = c.startDate === z.s && c.endDate === z.e; return '<button type="button" class="chip' + (on ? ' on' : '') + '" aria-pressed="' + on + '" data-x="season|' + i + '"' + (z.x ? ' title="' + esc(S.seaA) + '"' : '') + '>' + esc(z.n) + ' <span dir="ltr" class="opacity-70">' + (z.x ? '≈ ' : '') + esc(z.dl) + '</span></button>'; }).join('') + '</div><p class="text-xs text-ink-600 mt-1.5">' + esc(S.seaH) + '</p></div>' : '');
    var special = C.special && C.special.length ? fieldG(S.special, '<div class="flex flex-wrap gap-2">' + C.special.map(function (x) { var on = (c.specialAdCategories || []).indexOf(x) >= 0; return '<label class="chip ' + (on ? 'on' : '') + '"><input type="checkbox" class="sr-only" data-toggle="campaign.specialAdCategories" value="' + x + '"' + (on ? ' checked' : '') + '>' + esc(S.specials[x] || x) + '</label>'; }).join('') + '</div>', S.specialHint) : '';
    var notes = (gk() ? [] : C.notes || []).map(function (n) { return '<p class="text-xs rounded-lg bg-amber-50 text-amber-900 px-3 py-2">' + esc((S.notesT || {})[n] || n) + '</p>'; }).join('');
    var ls = window.__abList || {}, px = ls.pixels, need = '', evl = D.platform === 'meta' ? S.events : (S.eventsP || {})[D.platform];
    var kinds = (C.kinds || []).length ? card(S.kindT, '<div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">' + C.kinds.map(function (k) { var on = kindOf() === k; return '<button type="button" data-set="campaign.kind" data-v="' + k + '" aria-pressed="' + on + '" class="text-start rounded-xl border p-3 transition ' + (on ? 'border-brand-500 bg-brand-50' : 'border-ink-200 hover:border-ink-300') + '"><b class="block text-sm text-ink-900">' + esc(S.kinds[k][0]) + '</b><span class="text-xs text-ink-600">' + esc(S.kinds[k][1]) + '</span></button>'; }).join('') + '</div>' + (gk() ? '<p class="text-xs text-ink-600 rounded-xl bg-ink-50 p-3">' + esc(S.pmBidH) + '</p>' : '')) : '';
    if (kindOf() === 'smart') bid = '';
    if (c.goal === 'catalog_sales') { var ps = ls.psets; if (!ps) loadList('psets');
      need = ps && ps.length ? field(S.pset, '<select class="input" data-p="campaign.productSetId"><option value="">' + esc(S.psetPick) + '</option>' + (c.productSetId && !ps.some(function (x) { return x.id === c.productSetId; }) ? '<option selected>' + esc(c.productSetId) + '</option>' : '') + ps.map(function (x) { return '<option value="' + esc(x.id) + '"' + (x.id === c.productSetId ? ' selected' : '') + '>' + esc(x.name) + '</option>'; }).join('') + '</select>')
        : field(S.psetId, inp('campaign.productSetId', c.productSetId, 'dir="ltr" inputmode="numeric" maxlength="30"'), ps ? S.psetNo + ' ' + S.psetH : S.psetH); }
    if (c.goal === 'conversions' || c.goal === 'catalog_sales' || (kindOf() === 'smart' && c.goal === 'lead_generation')) { if (!px) loadList('pixels'); need += '<div class="grid gap-3 sm:grid-cols-2">' + (px && px.length ? field(S.pixel, '<select class="input" data-p="campaign.pixelId" data-seg="0"><option value="">' + esc(S.pixelNone) + '</option>' + (c.pixelId && !px.some(function (x) { return x.id === c.pixelId; }) ? '<option selected>' + esc(c.pixelId) + '</option>' : '') + px.map(function (x) { return '<option value="' + esc(x.id) + '"' + (x.id === c.pixelId ? ' selected' : '') + '>' + esc(x.name + ' · ' + x.id) + '</option>'; }).join('') + '</select>') : field(S.pixelId, inp('campaign.pixelId', c.pixelId, 'inputmode="numeric" dir="ltr" maxlength="60"'), px ? S.pixelEmpty : S.loadingL))
      + (evl ? field(S.event, selBox('campaign.event', c.event, [['', '-']].concat(Object.keys(evl).map(function (k) { return [k, evl[k]]; })))) : '') + '</div>'; }
    if (c.goal === 'messages') need = '<div class="grid gap-3 sm:grid-cols-2">' + field(S.dest, selBox('campaign.dest', c.dest, Object.keys(S.dests).map(function (k) { return [k, S.dests[k]]; }))) + (c.dest === 'whatsapp' ? field(S.waNum, inp('campaign.waNumber', c.waNumber, 'inputmode="tel" dir="ltr" maxlength="20" placeholder="+966501234567"'), S.waNumH) : '') + '</div><div class="grid gap-3 sm:grid-cols-2">' + field(S.greet, inp('campaign.greet', c.greet, 'maxlength="300" placeholder="' + esc(S.greetPh) + '"')) + field(S.prefill, inp('campaign.prefill', c.prefill, 'maxlength="300" placeholder="' + esc(S.prefillPh) + '"')) + '</div>';
    if (c.goal === 'app_promotion') need = '<div class="grid gap-3 sm:grid-cols-2">' + field(S.appId, inp('campaign.appId', c.appId, 'dir="ltr" maxlength="60"')) + field(S.appUrl, inp('campaign.appUrl', c.appUrl, 'type="url" dir="ltr" placeholder="https://"')) + '</div>';
    if (D.platform === 'meta' && D.adSets.some(function (x) { return eu(x.targeting); })) special += field(S.beneficiary, inp('campaign.beneficiary', c.beneficiary, 'maxlength="200"'), S.beneficiaryH);
    goals += need;
    return card(S.campaign, notes + field(S.campName, inp('campaign.name', c.name, 'maxlength="200"')) + (locked ? '' : '<div class="flex flex-wrap items-center gap-2"><button type="button" class="btn-ghost text-sm" data-x="autoname">' + esc(S.nameSug) + '</button><span class="text-xs text-ink-600">' + esc(S.nameSugH) + '</span></div>')) + kinds + (gk() ? '' : card(S.goal, goals)) + card(S.budgetBid, bud + bid) + card(S.schedule, dates + special);
  }
  /** قوائم من الحساب (النماذج والـ Pixel): تُجلب مرة عند الحاجة */
  function loadList(k) { var o = window.__abList = window.__abList || {}, w = window.__abWait = window.__abWait || {}; if (w[k]) return; w[k] = 1; fetch(A.url + '&ajax=' + k + '&id=' + A.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { o[k] = j.items || []; }).catch(function () { o[k] = []; }).then(function () { rerender(); }); }
  function setEditor(si) {
    var st = D.adSets[si], tg = st.targeting, cbo = D.campaign.budgetLevel === 'campaign' && C.cbo, T = C.targeting, P = 'adSets.' + si;
    var head = card(S.adset, '<div class="grid gap-3 sm:grid-cols-2">' + field(S.setName, inp(P + '.name', st.name, 'maxlength="200" placeholder="' + esc(fmt(S.setN, si + 1)) + '"'))
      + (cbo ? '<p class="text-xs text-ink-500 self-end">' + esc(S.usesCbo) + '</p>' : field(S.amount + ' (' + D.currency + ')', inp(P + '.budget.amount', st.budget.amount, 'type="text" inputmode="decimal" maxlength="20" dir="ltr"')) + field(S.budgetType, selBox(P + '.budget.type', st.budget.type, C.budgetTypes.map(function (t) { return [t, S[t]]; })))) + '</div>' + (((C.opt || {})[D.campaign.goal] || []).length ? field(S.optL, selBox(P + '.optimizationGoal', st.optimizationGoal, [['', S.optDef]].concat(C.opt[D.campaign.goal].map(function (o) { return [o, S.opts[o]]; })))) : ''));
    // الأماكن
    var geo = '<div class="flex flex-wrap gap-1.5">' + Object.keys(GROUPS).map(function (g) { return '<button type="button" data-x="grp|' + si + '|' + g + '" class="rounded-full border border-dashed border-ink-300 text-xs px-2.5 py-1 hover:bg-ink-50">+ ' + esc(S.groups[g]) + '</button>'; }).join('') + '</div>'
      + '<div class="relative"><input class="input ab-cty" data-si="' + si + '" data-k="countries" placeholder="' + esc(S.searchCountry) + '" aria-label="' + esc(S.searchCountry) + '" autocomplete="off"><div class="ab-dd hidden absolute z-30 inset-x-0 mt-1 card max-h-64 overflow-y-auto"></div></div>'
      + chips(tg.countries.map(function (c) { return [flag(c) + ' ' + esc(cname(c))]; }), P + '.targeting.countries')
      + (T.regions || T.cities ? '<div class="relative">' + field(S.regionsCities, '<input class="input ab-geo" data-si="' + si + '" placeholder="' + esc(S.searchGeo) + '" autocomplete="off"><div class="ab-dd hidden absolute z-30 inset-x-0 mt-1 card max-h-64 overflow-y-auto"></div>', S.geoHint) + '</div>'
        + chips(tg.regions.concat(tg.cities).map(function (g) { return [esc(g.name) + ' <span class="opacity-60">' + esc(g.type === 'city' ? S.city : S.region) + (g.radius ? ' · ' + g.radius + 'km' : '') + '</span>']; }), P + '.targeting.geo') : '')
      + '<div id="ab-map"></div>'
      + (T.excludeCountries ? '<details class="text-sm"><summary class="cursor-pointer text-ink-600">' + esc(S.exclude) + ' (' + tg.excludeCountries.length + ')</summary><div class="mt-2 space-y-2"><div class="relative"><input class="input ab-cty" data-si="' + si + '" data-k="excludeCountries" placeholder="' + esc(S.searchCountry) + '" aria-label="' + esc(S.searchCountry) + '" autocomplete="off"><div class="ab-dd hidden absolute z-30 inset-x-0 mt-1 card max-h-64 overflow-y-auto"></div></div>' + chips(tg.excludeCountries.map(function (c) { return [flag(c) + ' ' + esc(cname(c))]; }), P + '.targeting.excludeCountries') + '</div></details>' : '');
    // الناس
    var people = kindOf() === 'pmax' ? '<p class="text-xs text-ink-600 rounded-xl bg-ink-50 p-3">' + esc(S.pmAud) + '</p>' : '<div class="grid gap-3 sm:grid-cols-3">' + field(S.ageMin, inp(P + '.targeting.ageMin', tg.ageMin, 'type="number" min="18" max="65"')) + field(S.ageMax, inp(P + '.targeting.ageMax', tg.ageMax, 'type="number" min="18" max="65"'))
      + field(S.gender, selBox(P + '.targeting.gender', tg.gender, [['all', S.gAll], ['male', S.gMale], ['female', S.gFemale]])) + '</div>'
      + (T.interests ? field(S.interests, '<div class="relative"><input class="input ab-int" data-si="' + si + '" data-dim="interest" placeholder="' + esc(S.searchInterest) + '" autocomplete="off"><div class="ab-dd hidden absolute z-30 inset-x-0 mt-1 card max-h-64 overflow-y-auto"></div></div>', S.interestHint) + chips(tg.interests.map(function (x) { return [esc(x.name) + (x.size ? ' <span class="opacity-60">' + big(x.size) + '</span>' : '')]; }), P + '.targeting.interests') : '')

      + (function () {
        // بحث بالشرايح لأي بُعد استهداف (المنصة بتدور عند Zernio)
        var srch = function (label, dim, k, ph, hint) { return field(label, '<div class="relative"><input class="input ab-int" data-si="' + si + '" data-dim="' + dim + '" data-k="' + k + '" placeholder="' + esc(ph || S.typeToSearch || '') + '" autocomplete="off"><div class="ab-dd hidden absolute z-30 inset-x-0 mt-1 card max-h-64 overflow-y-auto"></div></div>', hint) + chips((tg[k] || []).map(function (x) { return [esc(x.name || x.id)]; }), P + '.targeting.' + k); };
        var h = '';
        if (T.work) h += '<div class="rounded-xl border border-ink-200 p-3 space-y-3"><b class="block text-xs text-ink-700">' + esc(S.b2bMeta || '') + '</b>'
          + srch(S.workPositions, 'workPosition', 'workPositions', S.searchWork) + srch(S.workEmployers || '', 'workEmployer', 'workEmployers') + srch(S.workIndustries || '', 'workIndustry', 'workIndustries') + '</div>';
        if (T.behaviors) h += srch(S.behaviors || '', 'behavior', 'behaviors');
        if (T.b2b) h += '<div class="rounded-xl border border-ink-200 p-3 space-y-3"><b class="block text-xs text-ink-700">' + esc(S.b2bLi || '') + '</b><p class="text-[11px] text-ink-500">' + esc(S.b2bLiHint || '') + '</p>'
          + fieldG(S.presetsL || '', '<div class="flex flex-wrap gap-1.5 mt-1">' + (S.presets || []).map(function (pr, i) { return '<button type="button" class="rounded-full border border-ink-200 px-2.5 py-1 text-xs hover:border-brand-400" data-preset="' + si + '|' + i + '">' + esc(pr.name) + '</button>'; }).join('') + '<button type="button" class="rounded-full border border-brand-300 bg-brand-50 px-2.5 py-1 text-xs text-brand-800" data-icp="' + si + '">' + esc(S.icpBtn || '') + '</button></div><div aria-live="polite" data-icpmsg="' + si + '">' + (icpNote[si] || '') + '</div>', S.presetHint)
          + srch(S.industries || '', 'industry', 'industries', S.indPh) + srch(S.seniorities || '', 'seniority', 'seniorities', S.typeOne) + srch(S.jobFunctions || '', 'jobFunction', 'jobFunctions', S.typeOne) + srch(S.skills || '', 'skill', 'skills')
          + fieldG(S.companySizes || '', '<div class="flex flex-wrap gap-1.5">' + ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'].map(function (c) { var on = (tg.companySizes || []).indexOf(c) >= 0; return '<label class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs cursor-pointer ' + (on ? 'border-brand-400 bg-brand-50 text-brand-800' : 'border-ink-200 text-ink-600') + '"><input type="checkbox" class="sr-only" data-toggle="' + P + '.targeting.companySizes" value="' + c + '"' + (on ? ' checked' : '') + '>' + esc((S.sizes || {})[c] || c) + '</label>'; }).join('') + '</div>') + '</div>';
        if (T.languages) h += fieldG(S.languages || '', '<div class="flex flex-wrap gap-1.5">' + [['ar', S.langAr || 'العربية'], ['en', S.langEn || 'English']].map(function (l) { var on = (tg.languages || []).indexOf(l[0]) >= 0; return '<label class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs cursor-pointer ' + (on ? 'border-brand-400 bg-brand-50 text-brand-800' : 'border-ink-200 text-ink-600') + '"><input type="checkbox" class="sr-only" data-toggle="' + P + '.targeting.languages" value="' + l[0] + '"' + (on ? ' checked' : '') + '>' + esc(l[1]) + '</label>'; }).join('') + '</div>', D.platform === 'linkedin' ? S.langHint : '');
        if (T.advantage) h += '<label class="flex items-start gap-2 text-sm rounded-xl border border-ink-200 px-3 py-2"><input type="checkbox" class="mt-1" data-bool="' + P + '.targeting.advantage"' + (tg.advantage ? ' checked' : '') + '><span><b class="block text-xs text-ink-900">' + esc(S.advantage || '') + '</b><span class="block text-[11px] text-ink-500">' + esc(S.advantageHint || '') + '</span></span></label>';
        return h;
      })();
    // الجمهور المخصص
    var aud = (T.audience ? field(S.customAud, '<select class="input ab-aud" data-p="' + P + '.targeting.audienceId"><option value="">' + esc(S.none) + '</option>' + (tg.audienceId && !(window.__abAud || []).some(function (a) { return a.id === tg.audienceId; }) ? '<option value="' + esc(tg.audienceId) + '" selected>' + esc(S.kept + ' (' + tg.audienceId + ')') + '</option>' : '') + (window.__abAud || []).map(function (a) { return '<option value="' + esc(a.id) + '"' + (a.id === tg.audienceId ? ' selected' : '') + '>' + esc(a.name) + '</option>'; }).join('') + '</select>', window.__abAudErr ? S.audErr + ': ' + window.__abAudErr : S.audHint) : '')
      + (T.audience && (window.__abAud || []).length ? field(S.excludeAud || '', '<select class="input ab-aud" data-p="' + P + '.targeting.audienceExclude" data-arr="1"><option value="">' + esc(S.none) + '</option>' + (window.__abAud || []).map(function (a) { return '<option value="' + esc(a.id) + '"' + ((tg.audienceExclude || []).indexOf(a.id) >= 0 ? ' selected' : '') + '>' + esc(a.name) + '</option>'; }).join('') + '</select>', S.excludeAudHint) : '');
    // أماكن الظهور
    var pl = T.placements && T.placements.length ? '<div class="seg w-max">' + ['auto', 'manual'].map(function (m) { return '<button type="button" data-set="' + P + '.targeting.placementsMode" data-v="' + m + '" class="' + (tg.placementsMode === m ? 'on' : '') + '" aria-pressed="' + (tg.placementsMode === m) + '">' + esc(m === 'auto' ? S.plAuto : S.plManual) + '</button>'; }).join('') + '</div>'
      + (tg.placementsMode === 'manual' ? '<div class="grid gap-2 sm:grid-cols-2">' + T.placements.map(function (p) { var on = tg.placements.indexOf(p) >= 0; return '<label class="flex items-center gap-2 text-sm rounded-lg border border-ink-200 px-3 py-2"><input type="checkbox" data-toggle="' + P + '.targeting.placements" value="' + esc(p) + '"' + (on ? ' checked' : '') + '>' + esc(S.placementsL[p] || p) + '</label>'; }).join('') + '</div>' : '<p class="text-[11px] text-ink-500">' + esc(S.plAutoHint) + '</p>') : '';
    var dev = T.devices ? fieldG(S.devices, '<div class="flex flex-wrap gap-2">' + ['mobile', 'desktop'].map(function (x) { var on = tg.userDevice.indexOf(x) >= 0; return '<label class="chip ' + (on ? 'on' : '') + '"><input type="checkbox" class="sr-only" data-toggle="' + P + '.targeting.userDevice" value="' + x + '"' + (on ? ' checked' : '') + '>' + esc(S['dev_' + x]) + '</label>'; }).join('') + '</div>', S.devHint) : '';
    return head + card(S.locations, geo) + card(S.people, people + aud) + (pl || dev ? card(S.placementsT, pl + dev) : '') + '<div id="ab-reach"></div>';
  }
  function leadField(P, ad) { var l = (window.__abList || {}).forms; if (!l) loadList('forms'); return l && l.length ? field(S.leadForm, '<select class="input" data-p="' + P + '.leadGenFormId" data-seg="0"><option value="">' + esc(S.formPick) + '</option>' + (ad.leadGenFormId && !l.some(function (x) { return x.id === ad.leadGenFormId; }) ? '<option selected>' + esc(ad.leadGenFormId) + '</option>' : '') + l.map(function (x) { return '<option value="' + esc(x.id) + '"' + (x.id === ad.leadGenFormId ? ' selected' : '') + '>' + esc(x.name) + '</option>'; }).join('') + '</select>') : field(S.leadForm, inp(P + '.leadGenFormId', ad.leadGenFormId, 'dir="ltr"'), l ? S.formEmpty : S.loadingL); }
  function varBox(ad, P, si, ai, k, label, max) {
      var list = ad[k] || []; return fieldG(label, '<div class="space-y-2">' + list.map(function (v, i) { return '<div class="flex gap-2">' + (k === 'bodies' ? '<textarea rows="2" class="input" data-ai="ad_copy,improve,shorten" aria-label="' + esc(label + ' ' + (i + 1)) + '" data-p="' + P + '.' + k + '.' + i + '">' + esc(v) + '</textarea>' : '<input class="input" aria-label="' + esc(label + ' ' + (i + 1)) + '" data-p="' + P + '.' + k + '.' + i + '" value="' + esc(v) + '" maxlength="' + (max || 255) + '">') + (locked ? '' : '<button type="button" data-x="rmvar|' + si + '|' + ai + '|' + k + '|' + i + '" aria-label="' + esc(S.del) + '" class="text-ink-500 hover:text-red-600 px-2">✕</button>') + '</div>'; }).join('') + (locked || list.length >= 5 ? '' : '<button type="button" data-x="addvar|' + si + '|' + ai + '|' + k + '" class="link text-xs">+ ' + esc(S.addVariant) + '</button>') + '</div>', S.variantHint);
  }
  // مواد Performance Max وDemand Gen: نصوص وصور يركّب منها Google الإعلان
  function gEditor(ad, P, si, ai) {
    var pm = kindOf() === 'pmax', hm = pm ? 30 : 40, img = function (k, l, h) { return field(l, inp(P + '.' + k, ad[k] || '', 'type="url" dir="ltr" placeholder="https://" data-media="image"'), h); }, txt = function (k, l, n, h) { return field(l, inp(P + '.' + k, ad[k] || '', 'maxlength="' + n + '"'), h); };
    return card(S.media, '<div class="grid gap-3 sm:grid-cols-2">' + img('imageUrl', S.landUrl, S.landH) + img('squareUrl', S.sqUrl, S.sqH) + img('logoUrl', S.logoUrl, S.logoH) + field(S.yt, inp(P + '.ytId', ad.ytId || '', 'dir="ltr" maxlength="300" placeholder="https://youtu.be/"'), S.ytH) + '</div>')
      + card(S.copy, txt('headline', S.headline, hm) + varBox(ad, P, si, ai, 'headlines', S.moreHeadlines, hm) + txt('longHeadline', S.longHead, 90, S.longHeadH)
        + field(S.desc, '<textarea rows="2" maxlength="90" class="input" data-ai="ad_copy,improve,shorten" data-p="' + P + '.body">' + esc(ad.body) + '</textarea>', S.gTexts) + varBox(ad, P, si, ai, 'bodies', S.moreDesc))
      + card(S.ctaT, '<div class="grid gap-3 sm:grid-cols-2">' + txt('bizName', S.biz, 25, S.bizH) + field(S.linkUrl, inp(P + '.linkUrl', ad.linkUrl, 'type="url" dir="ltr" placeholder="https://"')) + '</div>');
  }
  function adEditor(si, ai) {
    var ad = D.adSets[si].ads[ai], P = 'adSets.' + si + '.ads.' + ai;
    if (gk()) return gEditor(ad, P, si, ai);
    var fmts = '<div class="seg w-max max-w-full flex-wrap">' + fmtsOf().map(function (f) { return '<button type="button" data-set="' + P + '.format" data-v="' + f + '" class="' + (ad.format === f ? 'on' : '') + '" aria-pressed="' + (ad.format === f) + '">' + esc(S.formats[f]) + '</button>'; }).join('') + '</div>';
    var kind = ad.assetKind === 'video' ? 'video' : 'image', kindSeg = fieldG(S.kindL, '<div class="seg w-max">' + ['image', 'video'].map(function (f) { return '<button type="button" data-set="' + P + '.assetKind" data-v="' + f + '" class="' + (kind === f ? 'on' : '') + '" aria-pressed="' + (kind === f) + '">' + esc(S.formats[f]) + '</button>'; }).join('') + '</div>');
    var mu = function (path, v) { return inp(path, v, 'type="url" dir="ltr" placeholder="https://" data-media="' + kind + '"'); }, al = (ad.assets || []).length ? ad.assets : [''];
    var media = ad.format === 'flex' ? kindSeg + '<div class="grid gap-3 sm:grid-cols-2">' + al.map(function (u, k) { return '<div class="flex gap-1 items-start"><div class="flex-1 min-w-0">' + field(fmt(S.assetN, k + 1), mu(P + '.assets.' + k, u)) + '</div>' + (locked || al.length < 2 ? '' : '<button type="button" data-x="rmasset|' + si + '|' + ai + '|' + k + '" aria-label="' + esc(S.del + ' ' + fmt(S.assetN, k + 1)) + '" class="text-red-600 min-w-[36px] min-h-[36px]">✕</button>') + '</div>'; }).join('') + '</div>' + (locked || al.length >= 10 ? '' : '<button type="button" data-x="addasset|' + si + '|' + ai + '" class="btn-ghost text-sm">+ ' + esc(S.addAsset) + '</button>')
      : ad.format === 'placement' ? kindSeg + '<div class="grid gap-3 sm:grid-cols-2">' + field(S.feedMedia, mu(P + (kind === 'video' ? '.videoUrl' : '.imageUrl'), kind === 'video' ? ad.videoUrl : ad.imageUrl)) + field(S.storyMedia, mu(P + '.storyUrl', ad.storyUrl)) + '</div>'
      : ad.format === 'catalog' ? field(S.catFmtL, selBox(P + '.catFmt', ad.catFmt || '', Object.keys(S.catFmts).map(function (k) { return [k, S.catFmts[k]]; })), S.catTags)
      : ad.format === 'image' ? field(S.imageUrl, inp(P + '.imageUrl', ad.imageUrl, 'type="url" dir="ltr" placeholder="https://" data-media="image"'), S.imgHint) + (locked ? '' : '<div class="flex flex-wrap gap-2 mt-2" data-adi="' + si + '|' + ai + '">' + ((C.formats || []).indexOf('placement') >= 0 && fmtsOf().indexOf('placement') >= 0 ? '<button type="button" class="btn-ghost text-xs" data-adi-do="img_sizes">' + esc(S.adi.sizes) + '</button>' : '') + '<button type="button" class="btn-ghost text-xs" data-adi-do="img_check">' + esc(S.adi.check) + '</button><button type="button" class="btn-ghost text-xs" data-adi-do="img_design" title="' + esc(S.adi.designN) + '">' + esc(S.adi.design) + '</button></div><div class="add-fix" data-adi-out aria-live="polite"></div>')
      : ad.format === 'video' ? '<div class="grid gap-3 sm:grid-cols-2">' + field(S.videoUrl, inp(P + '.videoUrl', ad.videoUrl, 'type="url" dir="ltr" placeholder="https://" data-media="video"')) + field(S.thumbUrl, inp(P + '.thumbnailUrl', ad.thumbnailUrl, 'type="url" dir="ltr" placeholder="https://" data-media="image"')) + '</div>'
      : '<div class="space-y-3">' + (ad.cards || []).map(function (cd, k) { var Q = P + '.cards.' + k; return '<div class="rounded-xl border border-ink-200 p-3 grid gap-2 sm:grid-cols-2"><b class="text-xs text-ink-500 sm:col-span-2 flex">' + esc(fmt(S.cardN, k + 1)) + (locked ? '' : '<button type="button" data-x="rmcard|' + si + '|' + ai + '|' + k + '" aria-label="' + esc(S.del + ' ' + fmt(S.cardN, k + 1)) + '" class="ms-auto text-red-600">✕</button>') + '</b>' + field(S.imageUrl, inp(Q + '.imageUrl', cd.imageUrl, 'type="url" dir="ltr" data-media="image"')) + field(S.linkUrl, inp(Q + '.linkUrl', cd.linkUrl, 'type="url" dir="ltr"')) + field(S.headline, inp(Q + '.headline', cd.headline, 'maxlength="' + (C.maxHeadline || 255) + '"')) + field(S.cardDesc, inp(Q + '.description', cd.description)) + '</div>'; }).join('')
        + (locked || (ad.cards || []).length >= 10 ? '' : '<button type="button" data-x="addcard|' + si + '|' + ai + '" class="btn-ghost text-sm">+ ' + esc(S.addCard) + '</button>') + '</div>';
    var variants = function (k, label, max) { return C.multiText && ad.format !== 'catalog' ? varBox(ad, P, si, ai, k, label, max) : ''; };
    var copy = field(S.headline, inp(P + '.headline', ad.headline, 'maxlength="' + (C.maxHeadline || 255) + '"'), '')
      + field(S.body, '<textarea rows="4" class="input" data-ai="ad_copy,improve,shorten" data-p="' + P + '.body">' + esc(ad.body) + '</textarea>', S.bodyHint) + variants('headlines', S.moreHeadlines, C.maxHeadline) + variants('bodies', S.moreBodies);
    var bare = { messages: S.noCtaMsg, page_likes: S.noCtaLike }[D.campaign.goal], cta = bare ? '<p class="text-sm text-ink-600">' + esc(bare) + '</p>' : '<div class="grid gap-3 sm:grid-cols-2">' + field(S.cta, selBox(P + '.cta', ad.cta, C.ctas.map(function (x) { return [x, S.ctas[x] || x]; }))) + field(S.linkUrl, inp(P + '.linkUrl', ad.linkUrl, 'type="url" dir="ltr" placeholder="https://"')) + '</div>' + (locked || D.adSets.reduce(function (n, x) { return n + x.ads.length; }, 0) < 2 ? '' : '<button type="button" class="text-xs font-semibold text-brand-700 underline min-h-[36px]" data-linkall="' + P + '">' + esc(S.linkAll) + '</button>')
      + (C.leadForm && D.campaign.goal === 'lead_generation' ? leadField(P, ad) : '');
    var toAll = D.adSets.length > 1 && !locked && !part() ? '<div class="mt-3 flex flex-wrap items-center gap-2"><button type="button" class="btn-ghost text-sm" data-x="adall|' + si + '|' + ai + '">' + esc(S.adAll) + '</button><span class="text-xs text-ink-500">' + esc(S.adAllH) + '</span></div>' : '';
    return toAll + card(S.ad, '<div class="grid gap-3 sm:grid-cols-2">' + field(S.adName, inp(P + '.name', ad.name, 'maxlength="200" placeholder="' + esc(fmt(S.adN, ai + 1)) + '"')) + '<div><span class="label">' + esc(S.format) + '</span><div class="mt-1.5">' + fmts + '</div></div></div>' + ((S.fmtHints || {})[ad.format] ? '<p class="text-xs text-ink-600 rounded-xl bg-ink-50 p-3">' + esc(S.fmtHints[ad.format]) + '</p>' : ''))
      + card(S.media, media) + card(S.copy, copy) + card(S.ctaT, cta);
  }
  var casesAll = false;
  function side(iss, errs) {
    var c = D.campaign, cbo = c.budgetLevel === 'campaign' && C.cbo, nAds = 0, sp = spend(), daily = sp[0], days = c.endDate ? span() : 0;
    D.adSets.forEach(function (st) { nAds += st.ads.length; });
    var sum = '<section class="card p-4 text-sm space-y-1.5"><b class="block text-ink-900 mb-1">' + esc(S.summary) + '</b>'
      + '<div class="flex justify-between"><span class="text-ink-500">' + esc(S.structure) + '</span><span>' + esc(fmt(S.structTxt, D.adSets.length, nAds)) + '</span></div>'
      + '<div class="flex justify-between"><span class="text-ink-500">' + esc(S.goal) + '</span><span>' + esc(gk() ? S.kinds[kindOf()][0] : (S.goals[c.goal] || [c.goal])[0]) + '</span></div>'
      + (daily ? '<div class="flex justify-between"><span class="text-ink-500">' + esc(S.dailyTotal) + '</span><b dir="ltr">' + esc(money(daily, D.currency)) + '</b></div><div class="flex justify-between"><span class="text-ink-500">' + esc(days ? fmt(S.forDays, days) : S.monthly) + '</span><span dir="ltr">' + esc(money(daily * (days || 30), D.currency)) + '</span></div>' : '')
      + (sp[1] ? '<div class="flex justify-between"><span class="text-ink-500">' + esc(S.lifeTotal) + '</span><b dir="ltr">' + esc(money(sp[1], D.currency)) + '</b></div>' : '')
      + '</section>';
    var chk = '<section class="card p-4"><div class="flex items-center gap-2 mb-2"><b class="text-sm text-ink-900 me-auto">' + esc(S.checks) + '</b><span class="text-xs ' + (errs ? 'text-red-600' : 'text-lime-700') + '">' + esc(errs ? fmt(S.nErr, errs) : S.allOk) + '</span></div>'
      + (iss.length ? '<ul class="space-y-1.5 max-h-80 overflow-y-auto">' + iss.map(function (x) { var where = x.t === 'campaign' ? S.campaign : x.t === 'adset' ? setName(x.s) : setName(x.s) + ' › ' + adName(x.s, x.a); return '<li><button type="button" data-go="' + x.t + '|' + (x.s == null ? '' : x.s) + '|' + (x.a == null ? '' : x.a) + '" class="w-full text-start rounded-lg px-2.5 py-1.5 text-xs ' + (x.lvl === 'err' ? 'bg-red-50 text-red-800' : x.lvl === 'tip' ? 'bg-brand-50 text-brand-900' : 'bg-amber-50 text-amber-900') + '"><b>' + esc(where) + ':</b> ' + esc(x.msg) + '</button></li>'; }).join('') + '</ul>' : '<p class="text-xs text-ink-500">' + esc(S.noIssues) + '</p>') + '</section>';
    // حملات مشابهة نجحت: نفس المنصة، ونفس الهدف الأول
    var cs = (A.cases || []).slice().sort(function (x, y) { return (y.g === c.goal) - (x.g === c.goal); }), nSame = cs.filter(function (x) { return x.g === c.goal; }).length;
    var cas = cs.length ? '<section class="card p-4" id="ab-cases"><div class="flex items-center gap-2 mb-1"><b class="text-sm text-ink-900 me-auto">' + esc(S.casesT) + '</b>' + (nSame ? '<span class="text-[11px] rounded bg-brand-50 text-brand-800 px-1.5 py-0.5">' + esc(S.casesSame) + ' · ' + nSame + '</span>' : '') + '</div>'
      + '<p class="text-[11px] text-ink-500 mb-2">' + esc(S.casesNote) + '</p><ul class="space-y-2.5">' + cs.map(function (x, i) {
        return '<li class="ab-case rounded-lg border border-ink-100 p-2.5' + (i >= 3 && !casesAll ? ' hidden' : '') + '"><div class="flex flex-wrap items-center gap-1.5 text-xs"><b class="text-ink-900">' + esc(x.c) + '</b><span class="text-ink-400">' + esc(x.r) + '</span>'
          + '<span class="ms-auto rounded bg-ink-100 text-ink-700 px-1.5 py-0.5 text-[10px]">' + esc((S.stages || {})[x.s] || x.s) + '</span></div>'
          + '<p class="text-xs font-semibold text-lime-700 mt-1">' + esc(x.res) + '</p><p class="text-xs text-ink-700 mt-0.5">' + esc(x.l) + '</p>'
          + '<a class="link text-[11px]" href="' + esc(x.u) + '" target="_blank" rel="noopener noreferrer">' + esc(S.casesSrc) + ' ↗</a></li>'; }).join('') + '</ul>'
      + (cs.length > 3 ? '<button type="button" class="link text-xs mt-2" data-cases-all>' + esc(casesAll ? S.casesLess : fmt(S.casesMore, cs.length)) + '</button>' : '') + '</section>' : '';
    return '<div id="ab-preview"></div>' + sum + chk + cas + '<div id="ab-launch"></div>';
  }

  // ---- مسارات البيانات
  function getP(path) { return path.split('.').reduce(function (o, k) { return o == null ? o : o[k]; }, D); }
  function setP(path, v) { var ks = path.split('.'), o = D; for (var i = 0; i < ks.length - 1; i++) o = o[ks[i]]; o[ks[ks.length - 1]] = v; }
  var keepFocus = function () { var a = document.activeElement; return a && a.dataset && a.dataset.p ? { p: a.dataset.p, s: a.selectionStart, e: a.selectionEnd } : null; };
  function rerender() { var f = keepFocus(); render(); if (f) { var el = root.querySelector('[data-p="' + f.p + '"]'); if (el) { el.focus(); try { el.setSelectionRange(f.s, f.e); } catch (e) {} } } }
  var rt; function soft() { clearTimeout(rt); rt = setTimeout(function () { var t = $('#ab-tree'), side2 = $('#ab-side'); var iss = issues(); if (t) t.innerHTML = tree(iss); if (side2) side2.innerHTML = side(iss, iss.filter(function (x) { return x.lvl === 'err'; }).length); document.dispatchEvent(new CustomEvent('ab:render', { detail: { issues: iss, soft: true } })); }, 150); }

  root.addEventListener('input', function (e) {
    var p = e.target.dataset.p; if (!p || locked) return;
    var v = e.target.type === 'number' ? (e.target.value === '' ? '' : +e.target.value) : e.target.value; if (e.target.dataset.arr) v = v ? [v] : []; setP(p, v); save(); soft();
  });
  root.addEventListener('change', function (e) {
    var bl = e.target.dataset.bool; if (bl && !locked) { setP(bl, e.target.checked ? 1 : 0); save(); rerender(); return; }
    var tg = e.target.dataset.toggle; if (tg && !locked) { var arr = getP(tg) || []; var i = arr.indexOf(e.target.value); if (e.target.checked && i < 0) arr.push(e.target.value); if (!e.target.checked && i >= 0) arr.splice(i, 1); setP(tg, arr); save(); rerender(); return; }
    if ((e.target.tagName === 'SELECT' && e.target.dataset.p) || /^campaign\.(offerEnd|endDate)$/.test(e.target.dataset.p || '')) { save(); rerender(); }
  });
  root.addEventListener('click', function (e) {
    var go = e.target.closest('[data-go]'), st = e.target.closest('[data-set]'), x = e.target.closest('[data-x]');
    if (go) { var g = go.dataset.go.split('|'); sel = { t: g[0], s: g[1] === '' ? 0 : +g[1], a: g[2] === '' ? 0 : +g[2] }; render(); window.scrollTo({ top: root.offsetTop - 10, behavior: 'smooth' }); return; }
    if (st && !locked) { e.preventDefault(); setP(st.dataset.set, st.dataset.v); if (st.dataset.set === 'campaign.goal') fixFmt(); if (/\.assetKind$/.test(st.dataset.set)) { var ka = getP(st.dataset.set.replace(/\.assetKind$/, '')); ka.assets = []; ka.storyUrl = ''; } // صور داخل خانة فيديو تُرفض
      if (st.dataset.v === 'flex' && /\.format$/.test(st.dataset.set)) { var fa = getP(st.dataset.set.replace(/\.format$/, '')); if (!(fa.assets || []).length) { fa.assets = [(fa.assetKind === 'video' ? fa.videoUrl : fa.imageUrl) || '']; } } if (st.dataset.set.slice(-7) === '.format') { var ad = getP(st.dataset.set.replace(/\.format$/, '')); if (st.dataset.v === 'carousel' && !(ad.cards || []).length) ad.cards = [{ imageUrl: '', linkUrl: '', headline: '', description: '' }, { imageUrl: '', linkUrl: '', headline: '', description: '' }]; } save(); rerender(); return; }
    if (!x || locked) return; var a = x.dataset.x.split('|'), cmd = a[0];
    if (part() && (cmd === 'dup' || cmd === 'del' || cmd === 'addset' || cmd === 'addad')) return aiToast(S.partOnly);
    if (cmd === 'addset') { var base = D.adSets[D.adSets.length - 1]; var ns = base ? clone(base) : null; if (ns) { ns.id = uid('s'); ns.name = ''; ns.ads = [newAd()]; ns.budget.amount = ''; // ميزانية جديدة يكتبها المستخدم: نسخها كان يضاعف الصرف بصمت
      } D.adSets.push(ns || { id: uid('s'), name: '', budget: { amount: '', type: 'daily' }, targeting: { countries: [A.myCountry], excludeCountries: [], regions: [], cities: [], pins: [], ageMin: 18, ageMax: 65, gender: 'all', languages: [], interests: [], behaviors: [], workPositions: [], workIndustries: [], workEmployers: [], industries: [], seniorities: [], jobFunctions: [], skills: [], companySizes: [], advantage: 0, audienceId: '', audienceExclude: [], placementsMode: 'auto', placements: [], userDevice: [], userOs: [] }, ads: [newAd()] }); sel = { t: 'adset', s: D.adSets.length - 1, a: 0 }; }
    else if (cmd === 'addad') { var si = +a[1]; var prev = D.adSets[si].ads[D.adSets[si].ads.length - 1]; var na = prev ? clone(prev) : newAd(); na.id = uid('a'); na.name = ''; delete na.art; delete na.angle; D.adSets[si].ads.push(na); sel = { t: 'ad', s: si, a: D.adSets[si].ads.length - 1 }; }
    else if (cmd === 'offerfix') { D.campaign.endDate = D.campaign.offerEnd + 'T23:59'; save(); rerender(); }
    else if (cmd === 'season') { var sz = A.seasons[+a[1]], put = function () { D.campaign.startDate = sz.s; D.campaign.endDate = sz.e; save(); rerender(); if (window.fxToast) fxToast(fmt(S.seaOk, sz.n), 'success'); };
      if ((D.campaign.startDate || D.campaign.endDate) && !A.seasons.some(function (q) { return q.s === D.campaign.startDate && q.e === D.campaign.endDate; }) && window.fxAsk) fxAsk(fmt(S.seaQ, sz.n)).then(function (y) { if (y) put(); }); else put(); return; }
    else if (cmd === 'autoname') { var t0 = D.adSets[0] ? D.adSets[0].targeting.countries : [], n0 = new Date(D.campaign.startDate || A.now || Date.now()), yy = n0.getFullYear() + '-' + ('0' + (n0.getMonth() + 1)).slice(-2);
      D.campaign.name = [A.platformLabel.replace(/\s*\(.*\)/, ''), gk() ? S.kinds[kindOf()][0] : (S.goals[D.campaign.goal] || [D.campaign.goal])[0], t0.slice(0, 3).join('+') + (t0.length > 3 ? '+' + (t0.length - 3) : ''), yy].filter(Boolean).join(' | ').slice(0, 200); save(); rerender(); return; }
    else if (cmd === 'adall') { var src = D.adSets[+a[1]].ads[+a[2]], cn = 0; // إعلان فارغ يُستبدل، والمكتوب يبقى ويُضاف بعده
      D.adSets.forEach(function (st2, i2) { if (i2 === +a[1]) return; var cp = clone(src); cp.id = uid('a'); delete cp.art; delete cp.angle;
        var same = st2.ads.some(function (q) { var x1 = clone(q), x2 = clone(cp); x1.id = x2.id = ''; return JSON.stringify(x1) === JSON.stringify(x2); }); if (same) return; cn++;
        var one = st2.ads.length === 1 ? st2.ads[0] : null, blank = one && !['headline', 'body', 'linkUrl', 'imageUrl', 'videoUrl', 'storyUrl', 'leadGenFormId', 'longHeadline', 'squareUrl', 'logoUrl', 'ytId'].some(function (k) { return one[k]; }) && !(one.assets || []).filter(Boolean).length && !(one.cards || []).some(function (q) { return q.imageUrl || q.headline || q.linkUrl; });
        if (blank) st2.ads = [cp]; else st2.ads.push(cp); });
      save(); rerender(); return window.fxToast ? fxToast(cn ? fmt(S.adAllOk, cn) : S.adAllNo, cn ? 'success' : 'info') : null; }
    else if (cmd === 'dup') { if (a[1] === 'adset') { var c2 = clone(D.adSets[+a[2]]); c2.id = uid('s'); c2.name = (c2.name || setName(+a[2])) + ' ' + S.copySuffix; c2.ads.forEach(function (q) { q.id = uid('a'); }); D.adSets.splice(+a[2] + 1, 0, c2); sel = { t: 'adset', s: +a[2] + 1, a: 0 }; } else { var c3 = clone(D.adSets[+a[2]].ads[+a[3]]); c3.id = uid('a'); c3.name = (c3.name || adName(+a[2], +a[3])) + ' ' + S.copySuffix; D.adSets[+a[2]].ads.splice(+a[3] + 1, 0, c3); sel = { t: 'ad', s: +a[2], a: +a[3] + 1 }; } }
    else if (cmd === 'del') { if (!fxRe(S.delQ)) return; if (a[1] === 'adset') { D.adSets.splice(+a[2], 1); sel = { t: 'campaign', s: 0, a: 0 }; } else { D.adSets[+a[2]].ads.splice(+a[3], 1); sel = { t: 'adset', s: +a[2], a: 0 }; } }
    else if (cmd === 'rm') { var key = a[1], i = +a[2]; if (/\.targeting\.geo$/.test(key)) { var tgt = getP(key.replace(/\.geo$/, '')); var all = tgt.regions.concat(tgt.cities); var it = all[i]; tgt.regions = tgt.regions.filter(function (q) { return q !== it; }); tgt.cities = tgt.cities.filter(function (q) { return q !== it; }); } else getP(key).splice(i, 1); }
    else if (cmd === 'grp') { var t2 = D.adSets[+a[1]].targeting; return addCountries(+a[1], GROUPS[a[2]]); }
    else if (cmd === 'addcard') { D.adSets[+a[1]].ads[+a[2]].cards.push({ imageUrl: '', linkUrl: '', headline: '', description: '' }); }
    else if (cmd === 'rmcard') { D.adSets[+a[1]].ads[+a[2]].cards.splice(+a[3], 1); }
    else if (cmd === 'addasset') { var aa = D.adSets[+a[1]].ads[+a[2]]; if (!(aa.assets || []).length) aa.assets = ['']; aa.assets.push(''); }
    else if (cmd === 'rmasset') { D.adSets[+a[1]].ads[+a[2]].assets.splice(+a[3], 1); }
    else if (cmd === 'addvar') { var ad2 = D.adSets[+a[1]].ads[+a[2]]; (ad2[a[3]] = ad2[a[3]] || []).push(''); }
    else if (cmd === 'rmvar') { D.adSets[+a[1]].ads[+a[2]][a[3]].splice(+a[4], 1); }
    else return;
    save(); rerender();
  });
  // ---- مكان صغير داخل دولة مختارة: المنصة ترفض الاثنين معًا، والقرار للمستخدم
  function choose(small, big, cb) { var d = document.createElement('dialog'); d.className = 'w-[min(460px,94vw)] p-5 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40'; d.setAttribute('aria-label', S.askT);
    var b = function (v, t, h) { return '<button value="' + v + '" class="block w-full text-start rounded-xl border border-ink-200 hover:border-brand-500 hover:bg-brand-50 p-4"><b class="block text-sm">' + esc(t) + '</b><span class="text-xs text-ink-500">' + esc(h) + '</span></button>'; };
    d.innerHTML = '<form method="dialog" class="space-y-3"><b class="block">' + esc(S.askT) + '</b><p class="text-sm text-ink-600">' + esc(fmt(S.askQ, small, big)) + '</p>' + b('small', fmt(S.askSmall, small), fmt(S.askSmallH, big)) + b('big', fmt(S.askBig, big), S.askBigH) + '<div class="flex justify-end"><button value="" class="btn-ghost">' + esc(S.cancel) + '</button></div></form>';
    document.body.appendChild(d); d.addEventListener('close', function () { var v = d.returnValue; d.remove(); cb(v); }); d.showModal(); }
  /** إضافة مكان (مدينة أو منطقة أو دبوس): إن كانت دولته مختارة نسأل أيهما يبقى */
  function askPlace(si, cc, name, add, no) { var t = D.adSets[si].targeting; if (!cc || t.countries.indexOf(cc) < 0) return add();
    choose(name, cname(cc), function (v) { if (v !== 'small') return no && no(); t.countries = t.countries.filter(function (c) { return c !== cc; }); add(); }); }
  function addCountries(si, list) { var t = D.adSets[si].targeting, inside = [].concat(t.regions || [], t.cities || [], t.pins || []).filter(function (g) { return list.indexOf(g.cc) >= 0 && t.countries.indexOf(g.cc) < 0; }), ccs = inside.map(function (g) { return g.cc; });
    var put = function (skip) { list.forEach(function (c) { if (t.countries.indexOf(c) < 0 && !(skip && ccs.indexOf(c) >= 0)) t.countries.push(c); }); save(); rerender(); };
    if (!inside.length) return put(); var uq = function (l) { return l.filter(function (x, i) { return l.indexOf(x) === i; }).join('، '); };
    choose(uq(inside.map(function (g) { return g.name.replace(/\s*\([A-Z]{2}\)$/, ''); })), uq(ccs.map(cname)), function (v) { if (!v) return; if (v === 'big') ['regions', 'cities', 'pins'].forEach(function (k) { t[k] = (t[k] || []).filter(function (g) { return ccs.indexOf(g.cc) < 0; }); }); put(v === 'small'); }); }
  /** LinkedIn لا يرسل رمز الدولة مع المكان («Cairo, Egypt»): نستنتجه من آخر الاسم حتى يعمل سؤال التداخل والخريطة */
  var enN = null; function ccOf(r) { if (r.cc || !/^(region|city)$/i.test(r.type || '')) return r; var l = String(r.name || '').split(',').pop().trim().toLowerCase();
    if (!enN) { enN = {}; try { var dn = new Intl.DisplayNames(['en'], { type: 'region' }); ISO.forEach(function (c) { enN[dn.of(c).toLowerCase()] = c; }); } catch (e) {} enN['türkiye'] = enN.turkey = 'TR'; }
    r.cc = enN[l] || ''; return r; }
  /** بعد اقتراح المساعد: مدينة ودولتها معًا مرفوضتان على المنصة، فنسأل مرة واحدة أيهما يبقى. الإلغاء يُبقي الدولة */
  function settle(list) { var hit = [], uq = function (l) { return l.filter(function (x, i) { return l.indexOf(x) === i; }); };
    list.forEach(function (si) { var t = (D.adSets[si] || {}).targeting; if (t) ['regions', 'cities', 'pins'].forEach(function (k) { (t[k] || []).forEach(function (g) { if (g.cc && t.countries.indexOf(g.cc) >= 0) hit.push([t, g]); }); }); });
    if (!hit.length) return; choose(uq(hit.map(function (h) { return h[1].name.replace(/\s*\([A-Z]{2}\)$/, ''); })).join('، '), uq(hit.map(function (h) { return cname(h[1].cc); })).join('، '), function (v) {
      hit.forEach(function (h) { if (v === 'small') h[0].countries = h[0].countries.filter(function (c) { return c !== h[1].cc; }); else ['regions', 'cities', 'pins'].forEach(function (k) { h[0][k] = (h[0][k] || []).filter(function (g) { return g !== h[1]; }); }); }); save(); rerender(); }); }
  /** رقم من 0 إلى حد أقصى في نافذة صغيرة (بدل prompt) */
  function askNum(q, max, cb) {
    var d = document.createElement('dialog'); d.className = 'w-[min(420px,94vw)] p-5 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40'; d.setAttribute('aria-label', q);
    d.innerHTML = '<form method="dialog" class="space-y-3"><label class="block"><span class="label">' + esc(q) + '</span><input class="input" type="number" min="0" max="' + max + '" value="0" dir="ltr"></label><div class="flex justify-end gap-2"><button value="" class="btn-ghost">' + esc(S.cancel) + '</button><button value="1" class="btn-primary">' + esc(S.ok) + '</button></div></form>';
    document.body.appendChild(d); d.addEventListener('close', function () { if (d.returnValue) cb(Math.max(0, Math.min(max, Math.round(+d.querySelector('input').value || 0)))); d.remove(); }); d.showModal(); d.querySelector('input').select();
  }
  function newAd() { return { assets: [], assetKind: 'image', storyUrl: '', catFmt: '', id: uid('a'), name: '', format: fmtsOf()[0] || 'image', headline: '', body: '', headlines: [], bodies: [], cta: C.ctas[0] || 'LEARN_MORE', linkUrl: '', imageUrl: '', videoUrl: '', thumbnailUrl: '', cards: [], leadGenFormId: '', whatsappPhoneNumber: '' }; }

  // ---- القوائم المنسدلة: دول (محلي)، مناطق/مدن واهتمامات (من المنصة، قراءة بس)
  var ddT, ddN = 0;
  root.addEventListener('input', function (e) {
    var el = e.target, dd = el.parentNode.querySelector('.ab-dd'); if (!dd) return;
    var q = el.value.trim().toLowerCase();
    if (el.classList.contains('ab-cty')) {
      var tg = D.adSets[+el.dataset.si].targeting, k = el.dataset.k, have = tg[k];
      var res = ISO.filter(function (c) { return have.indexOf(c) < 0 && (!q || cname(c).toLowerCase().indexOf(q) >= 0 || c.toLowerCase() === q); }).slice(0, 30);
      dd.innerHTML = res.map(function (c) { return '<button type="button" data-cpick="' + el.dataset.si + '|' + k + '|' + c + '" class="block w-full text-start px-3 py-2 text-sm hover:bg-ink-50">' + flag(c) + ' ' + esc(cname(c)) + ' <span class="text-ink-400 text-xs">' + c + '</span></button>'; }).join('') || '<p class="p-3 text-xs text-ink-500">' + esc(S.noRes) + '</p>';
      dd.classList.remove('hidden'); return;
    }
    if (el.classList.contains('ab-geo') || el.classList.contains('ab-int')) {
      var dim = el.classList.contains('ab-geo') ? 'geo' : (el.dataset.dim || 'interest');
      // جداول صغيرة (الأقدمية، الوظيفة، مجال العمل): حرف واحد كفاية
      clearTimeout(ddT); var my = ++ddN; if (q.length < (['seniority', 'jobFunction', 'workIndustry'].indexOf(dim) >= 0 ? 1 : 2)) { dd.classList.add('hidden'); return; }
      ddT = setTimeout(function () {
        dd.innerHTML = '<p class="p-3 text-xs text-ink-500">' + esc(S.searching) + '</p>'; dd.classList.remove('hidden');
        fetch(A.geoUrl + '&dim=' + encodeURIComponent(dim) + '&q=' + encodeURIComponent(el.value.trim()) + '&conn=' + encodeURIComponent(D.connId) + '&sug=1&acc=' + encodeURIComponent(D.adAccountId), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          if (my !== ddN) return; // رد بحث أقدم
          var list = (j.results || []).map(ccOf).filter(function (r) { return dim !== 'geo' || /^(country|region|city)$/i.test(r.type); }).slice(0, 25); // الأحياء والرموز البريدية تحتاج حقولًا أخرى
          el._res = list;
          dd.innerHTML = j.error ? '<p class="p-3 text-xs text-red-700">' + esc(j.error) + '</p>' : list.length ? (j.via ? '<p class="px-3 pt-2 text-xs text-ink-500">' + esc(fmt(S.viaT, j.via)) + '</p>' : '') + list.map(function (r, i) { return '<button type="button" data-rpick="' + i + '" class="block w-full text-start px-3 py-2 text-sm hover:bg-ink-50">' + esc(r.name) + ' <span class="text-ink-400 text-xs">' + esc([r.type, r.cc, r.path, r.size ? big(r.size) : ''].filter(Boolean).join(' · ')) + '</span></button>'; }).join('') : '<p class="p-3 text-xs text-ink-500">' + esc(S.noRes) + '</p>';
        }).catch(function () { if (my === ddN) dd.innerHTML = '<p class="p-3 text-xs text-red-700">' + esc(S.searchErr) + '</p>'; });
      }, 450);
    }
  });
  root.addEventListener('keydown', function (e) { var dd = e.target.matches && e.target.matches('.ab-cty,.ab-geo,.ab-int') && e.target.parentNode.querySelector('.ab-dd'); if (!dd || dd.classList.contains('hidden')) return;
    if (e.key === 'Escape') { dd.classList.add('hidden'); e.stopPropagation(); return; } var l = $$('button', dd), i = l.indexOf(dd.querySelector('.act')); if (!l.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (l[i]) l[i].classList.remove('act'); i = (i + (e.key === 'ArrowDown' ? 1 : i < 0 ? 0 : -1) + l.length) % l.length; l[i].classList.add('act'); l[i].scrollIntoView({ block: 'nearest' }); }
    else if (e.key === 'Enter') { e.preventDefault(); (l[i] || l[0]).click(); } });
  root.addEventListener('focusin', function (e) { if (e.target.classList.contains('ab-cty')) e.target.dispatchEvent(new Event('input', { bubbles: true })); });
  root.addEventListener('click', function (e) {
    var cp = e.target.closest('[data-cpick]'), rp = e.target.closest('[data-rpick]');
    var la = e.target.closest('[data-linkall]'); if (la) { var u0 = (getP(la.dataset.linkall).linkUrl || '').trim(); if (!/^https:\/\/./.test(u0)) return aiToast(S.iLink); var n0 = 0; D.adSets.forEach(function (x) { x.ads.forEach(function (y) { if (y.linkUrl !== u0) { y.linkUrl = u0; n0++; } }); }); save(); rerender(); fxToast(fmt(S.linkDone, n0), 'success'); return; }
    if (e.target.closest('[data-cases-all]')) { casesAll = !casesAll; rerender(); return; }
    var pb = e.target.closest('[data-preset]'), ib = e.target.closest('[data-icp]');
    if (pb) { var q = pb.dataset.preset.split('|'), pr = (S.presets || [])[+q[1]], t1 = D.adSets[+q[0]].targeting; if (!pr) return; icpNote[+q[0]] = ''; ['seniorities', 'jobFunctions'].forEach(function (k) { t1[k] = JSON.parse(JSON.stringify(pr[k])); }); t1.companySizes = pr.companySizes.slice(); save(); rerender(); return; }
    if (ib) { var si2 = +ib.dataset.icp, say = function (m, ok, link) { icpNote[si2] = '<p class="mt-2 rounded-xl border px-3 py-2 text-xs ' + (ok ? 'border-brand-200 bg-brand-50 text-brand-800' : 'border-amber-200 bg-amber-50 text-amber-900') + '">' + esc(m) + (link && S.icpUrl ? ' <a class="underline font-bold" target="_blank" rel="noopener" href="' + esc(S.icpUrl) + '">' + esc(S.icpOpen) + '</a>' : '') + '</p>'; };
      ib.disabled = true; ib.setAttribute('aria-busy', 'true'); fetch(A.url + '&ajax=icp', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        var t2 = (D.adSets[si2] || {}).targeting; if (!t2) return;
        var some = j.ok && (j.seniorities.length || j.jobFunctions.length || j.companySizes.length);
        if (!some) { say(fmt(j.ok ? S.icpBare : S.icpFew, j.n || 0), false, true); rerender(); return; }
        if (j.seniorities.length) t2.seniorities = j.seniorities; if (j.jobFunctions.length) t2.jobFunctions = j.jobFunctions; if (j.companySizes.length) t2.companySizes = j.companySizes;
        // الأماكن التي اختارها المستخدم لا تتغير؛ نقترح الدول عندما تكون الأماكن فارغة فقط
        if (![].concat(t2.countries || [], t2.regions || [], t2.cities || [], t2.pins || []).length) t2.countries = j.countries.slice();
        say(fmt(j.basis === 'all' ? S.icpAll : S.icpWon, j.n), true); save(); rerender();
      }).catch(function () { ib.disabled = false; ib.removeAttribute('aria-busy'); aiToast(S.searchErr); }); return; }
    if (cp) { var a = cp.dataset.cpick.split('|'); if (a[1] === 'countries') { addCountries(+a[0], [a[2]]); return; } var arr = D.adSets[+a[0]].targeting[a[1]]; if (arr.indexOf(a[2]) < 0) arr.push(a[2]); save(); rerender(); return; }
    if (rp) {
      var box = rp.closest('.relative'), el = box.querySelector('input'), r = (el._res || [])[+rp.dataset.rpick], tg = D.adSets[+el.dataset.si].targeting; if (!r) return;
      if (el.classList.contains('ab-geo')) { var item = { key: r.id, name: r.name + (r.cc ? ' (' + r.cc + ')' : ''), type: /city/i.test(r.type) ? 'city' : 'region', cc: r.cc }, gk = item.type === 'city' ? 'cities' : 'regions';
        if (/^country$/i.test(r.type) && r.cc) return addCountries(+el.dataset.si, [r.cc]);
        if ((tg[gk] = tg[gk] || []).some(function (x) { return x.key === item.key; })) return;
        askPlace(+el.dataset.si, r.cc, r.name, function () { tg[gk].push(item); save(); rerender(); if (gk === 'cities' && D.platform === 'meta') askNum(S.radiusQ, 80, function (v) { if (v > 0) { item.radius = v < 17 ? 17 : v; save(); rerender(); } }); }); return; }
      else { var k = el.dataset.k || 'interests'; if (!(tg[k] = tg[k] || []).some(function (x) { return x.id === r.id; })) tg[k].push({ id: r.id, name: r.name, size: r.size || null }); }
      save(); rerender(); return;
    }
    if (!e.target.closest('.relative')) $$('.ab-dd').forEach(function (d) { d.classList.add('hidden'); });
  });

  // ---- الجماهير المخصصة (قراءة بس)
  if (C.targeting.audience) fetch(A.url + '&ajax=audiences&id=' + A.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { window.__abAud = j.audiences || []; if (!locked) { var ch = 0, mp = {}; window.__abAud.forEach(function (a) { if (a.zid) mp[a.zid] = a.id; }); // معرّفات قديمة
      D.adSets.forEach(function (st) { var t = st.targeting; if (mp[t.audienceId]) { t.audienceId = mp[t.audienceId]; ch++; } (t.audienceExclude || []).forEach(function (x) { if (x && mp[x.id]) { x.id = mp[x.id]; ch++; } }); }); if (ch && !part()) save(); } window.__abAudErr = j.error || ''; if (sel.t === 'adset') rerender(); }).catch(function () { window.__abAudErr = S.searchErr; if (sel.t === 'adset') rerender(); });

  window.ABX = { gk: gk, kindOf: kindOf, campStep: campStep, bulk: bulk, fixFmt: fixFmt, D: D, A: A, S: S, C: C, save: save, rerender: rerender, issues: issues, sel: function () { return sel; }, go: function (t, s, a) { sel = { t: t, s: s || 0, a: a || 0 }; render(); }, esc: esc, fmt: fmt, money: money, clone: clone, uid: uid, newAd: newAd, spend: spend, span: span, cname: cname, flag: flag, locked: locked, askPlace: askPlace, settle: settle, ccOf: ccOf, fixFmt: fixFmt, addCountries: addCountries };
  render(); if (oldDates) { save(true); window.addEventListener('load', function () { if (window.fxToast) fxToast(S.oldDates, 'success'); }); }
})();
