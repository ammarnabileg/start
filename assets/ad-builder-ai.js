/* منشئ الحملات - الذكاء الاصطناعي (بناء الحملة كاملة، جمهور مجموعة، نسخ إعلان، مراجعة ميديا باير)
   + معاينة الإعلان + تقدير الوصول من المنصة. مفيش حاجة بتتطبق غير لما تضغط "طبّق". */
(function () {
  var X = window.ABX; if (!X) return; var A = X.A, S = X.S, C = X.C, D = X.D, esc = X.esc, fmt = X.fmt, I = S.ai || {};
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  function post(f) { var ac = new AbortController(), tm = setTimeout(function () { ac.abort(); }, 240000), fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('id', A.id); Object.keys(f).forEach(function (k) { fd.append(k, typeof f[k] === 'object' ? JSON.stringify(f[k]) : f[k]); }); return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin', signal: ac.signal }).then(function (r) { return r.json(); }).finally(function () { clearTimeout(tm); }); }
  function ai(action, input) { return Promise.resolve(X.save(true)).then(function () { return post({ action: action, input: input || {} }); }).catch(function () { return { ok: false, error: I.netErr }; }); } // ينتظر الحفظ فعلًا بدل مهلة ثابتة
  function dialog(title, html, wide) {
    var d = document.createElement('dialog'); d.className = (wide ? 'w-[min(900px,96vw)]' : 'w-[min(520px,94vw)]') + ' p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-ink-900/40';
    d.setAttribute('aria-label', title); d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm">✦ ' + esc(title) + '</b><button type="button" class="x p-1.5 rounded-lg text-ink-400 hover:bg-ink-100" aria-label="' + esc((A.ai2 || {}).x) + '">✕</button></div><div class="bd p-5 max-h-[75vh] overflow-y-auto">' + html + '</div>';
    var shut = function () { if (d._busy && window.fxOk) return fxOk((A.ai2 || {}).stop, function () { d._busy = false; d.close(); }, { danger: false }); d.close(); }; d.querySelector('.x').onclick = shut; d.addEventListener('cancel', function (e) { if (d._busy) { e.preventDefault(); shut(); } }); d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal(); return d;
  }
  var wait = function (el, t) { el.innerHTML = '<div class="flex items-center gap-3 text-sm text-ink-600 py-6 justify-center"><span class="inline-block w-4 h-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>' + esc(t) + '</div>'; };
  var clampAge = function (v, d) { v = +v; return v >= 13 && v <= 65 ? Math.round(v) : d; };
  // بحث بُعد استهداف في المنصة (أول نتيجة لكل كلمة) - قراءة بس
  // كل كلمة تُبحث في المنصة، ولا يُقبل إلا اسم يطابقها فعلًا. خطأ المنصة يُعرض كما هو ولا يُحسب «غير موجود»
  var GEN = /^(and|of|the|in|for|industry|industries|services?|company|companies|sector|field)$/;
  function toks(v) { return String(v || '').toLowerCase().replace(/\(.*?\)/g, ' ').replace(/[^\p{L}\p{N}+#]+/gu, ' ').trim().split(' ').filter(Boolean).map(function (w) { return w.length > 4 && /[^s]s$/.test(w) ? w.slice(0, -1) : w; }); }
  function score(q, name) { var a = toks(q), b = toks(name), as = a.join(' '), bs = b.join(' '); if (!as || !bs) return 0; if (as === bs) return 100;
    var ka = a.filter(function (w) { return !GEN.test(w); }), kb = b.filter(function (w) { return !GEN.test(w); }); if (!ka.length) ka = a; if (!kb.length) kb = b; if (ka.join(' ') === kb.join(' ')) return 90;
    if (ka.every(function (w) { return kb.indexOf(w) >= 0; })) return 70 - Math.min(20, (kb.length - ka.length) * 5);
    if (kb.length > 1 && kb.every(function (w) { return ka.indexOf(w) >= 0; })) return 50;
    return 0; }
  function look(q, dim) { return fetch(A.geoUrl + '&dim=' + dim + '&q=' + encodeURIComponent(q) + '&conn=' + encodeURIComponent(D.connId) + '&acc=' + encodeURIComponent(D.adAccountId), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.error) throw new Error(j.error); return (j.results || []).map(X.ccOf); }, function () { throw new Error(I.netErr); }); }
  function best(q, rs) { return rs.map(function (x) { return { x: x, s: score(q, x.name) + (x.size ? Math.min(8, Math.log10(+x.size || 1)) : 0) - (x.size && +x.size < 1000 ? 30 : 0) }; }).filter(function (o) { return score(q, o.x.name) > 0; }).sort(function (a, b) { return b.s - a.s; })[0]; }
  function resolveDim(queries, dim) { var res = { ok: [], miss: [], err: '', near: [] };
    return Promise.all((queries || []).slice(0, 8).map(function (q) { q = String(q).trim(); var short = toks(q).filter(function (w) { return !GEN.test(w); }).join(' ');
      return look(q, dim).then(function (rs) { var b = best(q, rs); if (b || !short || short === toks(q).join(' ')) return [b, rs]; return look(short, dim).then(function (r2) { return [best(q, r2), rs.concat(r2)]; }); })
        .then(function (o) { if (o[0]) res.ok.push({ id: o[0].x.id, name: o[0].x.name, size: o[0].x.size || null, cc: o[0].x.cc, type: o[0].x.type }); else { res.miss.push(q); o[1].slice(0, 5).forEach(function (x) { res.near.push(x.name); }); } }, function (e) { res.err = e.message || I.netErr; }); }))
      .then(function () { var seen = {}; res.ok = res.ok.filter(function (x) { if (seen[x.id]) return false; return seen[x.id] = 1; }); return res; }); }
  // كل أبعاد الاستهداف المدعومة في المنصة: من مصفوفات الـ AI للحقول الفعلية
  var T = C.targeting, DIMAP = [['interestQueries', 'interest', 'interests', T.interests], ['behaviorQueries', 'behavior', 'behaviors', T.behaviors], ['industryQueries', 'industry', 'industries', T.b2b], ['seniorityQueries', 'seniority', 'seniorities', T.b2b], ['jobFunctionQueries', 'jobFunction', 'jobFunctions', T.b2b], ['skillQueries', 'skill', 'skills', T.b2b], ['workQueries', 'workPosition', 'workPositions', T.work], ['placeQueries', 'geo', 'places', T.regions || T.cities]].filter(function (d) { return d[3]; });
  // يرجع {f: الحقول المطابقة، miss: ما لم يوجد، err: خطأ المنصة}. ما لم يوجد نطلب له بديلًا مرة واحدة
  function resolveTargeting(t, noAlt) {
    var out = { f: {}, miss: [], err: '' }, retry = {};
    return Promise.all(DIMAP.filter(function (d) { return (t[d[0]] || []).length; }).map(function (d) { return resolveDim(t[d[0]], d[1]).then(function (r) { if (r.ok.length) out.f[d[2]] = r.ok; if (r.err) out.err = r.err; if (r.miss.length) { out.miss = out.miss.concat(r.miss); if (d[2] !== 'places') retry[d[0]] = { missing: r.miss, near: r.near.slice(0, 15) }; } }); })).then(function () {
      if (noAlt || out.err || !Object.keys(retry).length) return out;
      return post({ action: 'ai_alt', input: retry }).then(function (j) { if (!j.ok) return out; return resolveTargeting(j.r || {}, true).then(function (o2) { Object.keys(o2.f).forEach(function (k) { var h = out.f[k] = out.f[k] || []; o2.f[k].forEach(function (x) { if (h.length < 8 && !h.some(function (y) { return y.id === x.id; })) h.push(x); }); }); return out; }); }).catch(function () { return out; }); });
  }
  function putFields(tg, f) { Object.keys(f).forEach(function (k) { if (k !== 'places') tg[k] = f[k].map(function (x) { return { id: x.id, name: x.name, size: x.size }; }); });
    (f.places || []).forEach(function (x) { var city = /city/i.test(x.type), k = city ? 'cities' : 'regions'; if (!/^(city|region)$/i.test(x.type) || !T[k]) return; if (!(tg[k] = tg[k] || []).some(function (y) { return y.key === x.id; })) tg[k].push({ key: x.id, name: x.name + (x.cc ? ' (' + x.cc + ')' : ''), type: city ? 'city' : 'region', cc: x.cc }); }); } // التداخل بين المدينة ودولتها يُسأل عنه المستخدم في X.settle
  function fieldsHtml(f) { return Object.keys(f).map(function (k) { return f[k].map(function (x) { return '<span class="inline-flex items-center gap-1 rounded-full bg-brand-50 text-brand-800 px-2.5 py-1 text-xs" dir="auto">✓ ' + esc(x.name) + (x.size ? ' <span class="opacity-60">' + esc((+x.size).toLocaleString('en-US')) + '</span>' : '') + '</span>'; }).join(' '); }).join(' '); }
  function toTargeting(t, base, keepPlaces) {
    var o = X.clone(base || D.adSets[0].targeting); DIMAP.forEach(function (d) { if (d[2] !== 'places') o[d[2]] = []; }); // لا يختلط الاقتراح الجديد باستهداف قديم
    var cc = (t.countries || []).map(function (c) { return String(c).toUpperCase(); }).filter(function (c) { return /^[A-Z]{2}$/.test(c); });
    var had = (o.regions || []).concat(o.cities || [], o.pins || []); if (cc.length && !(keepPlaces && had.length)) { o.countries = cc; o.regions = []; o.cities = []; o.pins = []; }
    o.ageMin = clampAge(t.ageMin, 18); o.ageMax = clampAge(t.ageMax, 65); if (o.ageMax < o.ageMin) o.ageMax = 65;
    o.gender = ['all', 'male', 'female'].indexOf(t.gender) >= 0 ? t.gender : 'all'; o.interests = [];
    if (C.targeting.b2b) { var cs = (t.companySizes || []).map(function (c) { return String(c).toUpperCase(); }).filter(function (c) { return /^[A-I]$/.test(c); }); if (cs.length) o.companySizes = cs; }
    return o;
  }
  function cut(v, n) { v = String(v || '').trim(); if (!n || v.length <= n) return v; var c = v.slice(0, n), k = c.lastIndexOf(' '); return (k > n * .5 ? c.slice(0, k) : c).trim(); } // لا نقطع وسط الكلمة
  function toAd(a) {
    var ad = X.newAd(); ad.name = String(a.name || a.angle || '').slice(0, 200);
    ad.headline = String(a.headline || '').slice(0, 9999); ad.headline = cut(ad.headline, C.maxHeadline || 255); ad.body = cut(a.body, C.maxBody);
    if (C.multiText) { ad.headlines = (a.headlines || []).map(String).filter(Boolean).slice(0, 4).map(function (h) { return cut(h, C.maxHeadline || 255); }); ad.bodies = (a.bodies || []).map(function (b) { return cut(b, C.maxBody); }).filter(Boolean).slice(0, 4); }
    if (C.ctas.indexOf(a.cta) >= 0) ad.cta = a.cta; if (A.site) ad.linkUrl = A.site; // رابط موقع الشركة بداية، ويظهر في الحقل للتعديل
    return ad;
  }

  // ---- (1) ابني الحملة كلها - على مرحلتين: الاستراتيجية والمجموعات، وبعدين إعلانات كل مجموعة بتوجيه فني
  var P2 = A.ai2 || {};
  function toAd2(a) { var ad = toAd(a); if (ad.format !== 'catalog' && ['image', 'video', 'carousel'].indexOf(a.format) >= 0 && C.formats.indexOf(a.format) >= 0) ad.format = a.format;
    if (ad.format === 'carousel') ad.cards = (a.cards || []).slice(0, 5).map(function (c) { return { imageUrl: '', linkUrl: '', headline: String(c.headline || '').slice(0, 80), description: String(c.description || '').slice(0, 120) }; });
    if (ad.format === 'carousel' && ad.cards.length < 2) ad.cards = [0, 1, 2].map(function () { return { imageUrl: '', linkUrl: '', headline: '', description: '' }; });
    if (a.art && typeof a.art === 'object') ad.art = { concept: String(a.art.concept || ''), composition: String(a.art.composition || ''), palette: String(a.art.palette || ''), overlay: String(a.art.overlay || ''), prompt: String(a.art.prompt || '') };
    ad.angle = String(a.angle || ''); return ad; }
  function buildDialog() {
    var prods = A.kbProducts || [], maxAds = C.maxAdsPerSet === 1 ? 1 : Math.min(7, C.maxAdsPerSet || 7);
    var d = dialog(I.build, '<div class="ai-in space-y-4 text-sm"><p class="text-ink-600">' + esc(P2.intro) + '</p>'
      + '<label class="block"><span class="label">' + esc(I.brief) + '</span><textarea class="input br" rows="3" placeholder="' + esc(P2.briefPh) + '"></textarea></label>'
      + '<div class="grid gap-3 sm:grid-cols-3"><label class="block"><span class="label">' + esc(I.product) + '</span>' + (prods.length ? '<select class="input pr"><option value="">' + esc(I.anyProduct) + '</option>' + prods.map(function (p) { return '<option>' + esc(p) + '</option>'; }).join('') + '</select>' : '<input class="input pr" placeholder="' + esc(I.productPh) + '">') + '</label>'
      + '<label class="block"><span class="label">' + esc(fmt(I.dailyBudget, D.currency)) + '</span><input class="input bu" type="text" inputmode="decimal" maxlength="20" dir="ltr"></label>'
      + '<label class="block"><span class="label">' + esc(P2.markets) + '</span><input class="input mk" placeholder="' + esc(P2.marketsPh) + '"></label></div>'
      + '<div class="grid gap-3 sm:grid-cols-2"><div><span class="label">' + esc(P2.nSets) + '</span><div class="abx-seg ns">' + ['3', '4', '5'].map(function (n) { return '<button type="button" data-v="' + n + '" aria-pressed="' + (n === '4') + '" class="' + (n === '4' ? 'on' : '') + '">' + n + '</button>'; }).join('') + '</div></div>'
      + '<div><span class="label">' + esc(P2.nAds) + ' <b class="na-v">' + Math.min(4, maxAds) + '</b></span><input type="range" class="na w-full accent-brand-600" min="' + Math.min(3, maxAds) + '" max="' + maxAds + '" value="' + Math.min(4, maxAds) + '"' + (maxAds === 1 ? ' disabled' : '') + '></div></div>'
      + '<div class="grid gap-3 sm:grid-cols-2"><label class="block"><span class="label">' + esc(P2.lang) + '</span><select class="input lang">' + Object.keys(P2.langs).map(function (k) { return '<option value="' + k + '">' + esc(P2.langs[k]) + '</option>'; }).join('') + '</select></label>'
      + '<label class="block di-wrap"><span class="label">' + esc(P2.dialect) + '</span><select class="input di">' + Object.keys(P2.dialects).map(function (k) { return '<option value="' + k + '">' + esc(P2.dialects[k]) + '</option>'; }).join('') + '</select><input class="input dio mt-2 hidden" placeholder="' + esc(P2.dialectOtherPh) + '"></label></div>'
      + '<p class="text-[11px] text-ink-500">' + esc(P2.note) + '</p><div class="flex justify-end"><button type="button" class="btn-primary go">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + esc(I.buildGo) + '</button></div></div><div class="out"></div>', true);
    $('.ns', d).onclick = function (e) { var b2 = e.target.closest('[data-v]'); if (!b2) return; $$('.ns button', d).forEach(function (x) { x.classList.toggle('on', x === b2); x.setAttribute('aria-pressed', x === b2); }); };
    $('.na', d).oninput = function () { $('.na-v', d).textContent = this.value; };
    function diSync() { var en = $('.lang', d).value === 'en'; $('.di-wrap', d).classList.toggle('hidden', en); $('.dio', d).classList.toggle('hidden', en || $('.di', d).value !== 'other'); }
    $('.lang', d).onchange = diSync; $('.di', d).onchange = diSync; diSync();
    $('.go', d).onclick = function () {
      var brief = $('.br', d).value.trim(); if (brief.length < 5) { $('.br', d).focus(); aiToast(P2.briefShort); return; }
      var inp = { brief: brief, product: $('.pr', d).value, budget: $('.bu', d).value, markets: $('.mk', d).value, nSets: +$('.ns .on', d).dataset.v, nAds: +$('.na', d).value, lang: $('.lang', d).value, dialect: $('.di', d).value, dialectOther: $('.dio', d).value };
      $('.ai-in', d).classList.add('hidden'); runBuild(d, inp);
    };
  }
  // طلب يصل رده أولًا بأول: on(حدث) لكل جزء، والنتيجة النهائية بشكل ai() نفسه
  function aiS(action, input, on) { return Promise.resolve(X.save(true)).then(function () {
    var ac = new AbortController(), tm, idle = function () { clearTimeout(tm); tm = setTimeout(function () { ac.abort(); }, 130000); }, fd = new FormData(); idle();
    fd.append('_csrf', A.csrf); fd.append('id', A.id); fd.append('action', action); fd.append('stream', '1'); fd.append('input', JSON.stringify(input || {}));
    return fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin', signal: ac.signal }).then(function (r) {
      if (!r.body || (r.headers.get('Content-Type') || '').indexOf('event-stream') < 0) return r.json();
      var rd = r.body.getReader(), dec = new TextDecoder(), buf = '', end = null;
      return (function step() { return rd.read().then(function (x) { idle(); if (x.done) return end || { ok: false, error: I.netErr };
        buf += dec.decode(x.value, { stream: true }); var i; while ((i = buf.indexOf('\n\n')) >= 0) { var l = buf.slice(0, i); buf = buf.slice(i + 2); if (l.indexOf('data: ') !== 0) continue; var e; try { e = JSON.parse(l.slice(6)); } catch (er) { continue; }
          if (e.done) end = { ok: true, r: e.r }; else if (e.error) end = { ok: false, error: e.error }; else try { on(e); } catch (er2) {} }
        return step(); }); })();
    }).finally(function () { clearTimeout(tm); });
  }).catch(function () { return { ok: false, error: I.netErr }; }); }
  // لوحة «ماذا يحدث الآن»: خطوات فعلية، والوقت، والسطر الذي يُكتب
  var LV = P2.lv || {};
  function liveBox(d) { var L = d._lv; if (L) return L; var out = $('.out', d), el = document.createElement('div'); el.className = 'ai-live';
    el.innerHTML = '<ol>' + ['ctx', 'think', 'camp', 'sets', 'ads'].map(function (k) { return '<li data-k="' + k + '"><i></i><div><b>' + esc(LV[k]) + '</b> <small></small></div></li>'; }).join('') + '</ol><p class="ai-now" hidden><b></b><span dir="auto"></span></p><p class="ai-hint" role="status"></p>';
    $('.ai-pg', d).appendChild(el); var t0 = Date.now(), last = Date.now();
    L = d._lv = { el: el, order: ['ctx', 'think', 'camp', 'sets', 'ads'], cur: '', miss: 0,
      go: function (k, note) { var n = L.order.indexOf(k), c = L.order.indexOf(L.cur); if (n >= c) { L.cur = k; $$('li', el).forEach(function (li, i) { li.className = i < n ? 'ok' : i === n ? 'on' : ''; }); } if (note != null) L.note(k, note); },
      note: function (k, t) { var sm = $('[data-k="' + k + '"] small', el); sm.textContent = t; sm.title = t; },
      now: function (w) { last = Date.now(); var p = $('.ai-now', el), lb = w && LV.k[w[0]]; if (!lb || !w[1]) { if (++L.miss > 2) p.hidden = true; return; } L.miss = 0; p.hidden = false; $('b', p).textContent = LV.now + ' · ' + lb + ': '; $('span', p).textContent = w[1]; },
      beat: function () { last = Date.now(); }, hint: function (t) { $('.ai-hint', el).textContent = t; },
      end: function (ok) { clearInterval(L.tm); $('.ai-now', el).hidden = true; L.hint(''); if (ok) $$('li', el).forEach(function (li) { li.className = 'ok'; }); } };
    L.tm = setInterval(function () { if (!d.isConnected) return clearInterval(L.tm); var s = Math.floor((Date.now() - t0) / 1000), q = Date.now() - last; $('.ai-pn', d).textContent = fmt(LV.el, Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2)); if (L.cur === 'think') L.hint(q > 75000 ? LV.slow : LV.thinkH); else if (q > 45000) L.hint(LV.slow); else if ($('.ai-hint', el).textContent === LV.slow) L.hint(''); }, 1000);
    L.hint(LV.thinkH); return L; }
  // شريط التقدّم فوق المحتوى والأزرار تحته، خارج منطقة التمرير: لا يغطي أي منهما النص
  function unrun(d) { ['.ai-pg', '.ai-foot'].forEach(function (s) { var x = $(s, d); if (x) x.remove(); }); d.classList.remove('ai-run'); $('.out', d).innerHTML = ''; }
  function pct(d, v) { v = Math.max(d._pc || 0, Math.min(100, v)); d._pc = v; $('.ai-bar i', d).style.width = v + '%'; }
  function stage(d, step, total, txt) { var pg = $('.ai-pg', d);
    if (!pg) { d.classList.add('ai-run'); $('.bd', d).insertAdjacentHTML('beforebegin', '<div class="ai-pg"><div class="flex items-center gap-2 text-sm"><span class="ai-spin"></span><b class="ai-pt"></b><span class="ms-auto text-xs text-ink-500 tabular-nums ai-pn"></span></div><div class="ai-bar"><i></i></div></div>'); pg = $('.ai-pg', d); }
    $('.ai-pt', pg).textContent = txt; pct(d, step / total * 100); pg.classList.toggle('done', step >= total); }
  function runBuild(d, inp) {
    var out = $('.out', d); if (d._lv) clearInterval(d._lv.tm); d._lv = null; d._pc = 0; unrun(d); stage(d, 0, 1, P2.planning);
    var L = liveBox(d), units = inp.nSets + 1, drawn = ''; L.go('ctx'); out.innerHTML = '<div class="ai-wait"><div class="ai-sk"></div><div class="ai-sk"></div><div class="ai-sk"></div></div>';
    aiS('ai_plan', inp, function (e) { if (e.s === 'beat') return; L.beat();
      if (e.s === 'ctx') { L.go('ctx', (e.kb ? LV.kbY : LV.kbN) + ' · ' + (e.crm ? fmt(LV.crmY, e.crm) : LV.crmN)); pct(d, 2); return; }
      if (e.s === 'think') { L.go('think'); pct(d, 4); return; }
      if (e.s === 'write') { L.hint(''); L.go('camp'); return; }
      if (e.s === 'resume') { L.hint(LV.retry); return; }
      if (!e.p) return; L.now(e.now); var ps = (e.p.adSets || []).filter(function (x) { return x && x.name; }).slice(0, 5);
      if (e.p.campaign && e.p.campaign.name) L.note('camp', e.p.campaign.name); if (ps.length) L.go('sets', fmt(LV.of, ps.length, inp.nSets));
      pct(d, (ps.length ? 25 + 75 * Math.min(1, (ps.length - .5) / inp.nSets) : 12) / units);
      var key = JSON.stringify([e.p.campaign, ps]); if (key === drawn || !(e.p.campaign || {}).name) return; drawn = key; var o = $('.ai-plan, .ai-wait', out); if (o) o.remove(); out.insertAdjacentHTML('beforeend', planHtml({ campaign: e.p.campaign }, ps, inp, true));
    }).then(function (j) {
      if (!d.isConnected) return; var pv = $('.ai-plan, .ai-wait', out); if (pv) pv.remove(); if (!j.ok || !((j.r || {}).adSets || []).length) L.end();
      if (!j.ok) { unrun(d); out.innerHTML = '<p class="text-sm text-red-700" role="alert">' + esc(j.error) + '</p><button type="button" class="btn-ghost mt-2 back">' + esc(I.again) + '</button>'; $('.back', d).onclick = function () { out.innerHTML = ''; $('.ai-in', d).classList.remove('hidden'); }; return; }
      var plan = j.r || {}, sets = (plan.adSets || []).slice(0, 5); if (!sets.length) { unrun(d); $('.ai-in', d).classList.remove('hidden'); out.innerHTML = '<p class="text-sm text-red-700">' + esc(P2.empty) + '</p>'; return; }
      var total = sets.length + 1; stage(d, 1, total, fmt(P2.writing, 1, sets.length)); L.note('camp', (plan.campaign || {}).name || ''); L.note('sets', fmt(LV.of, sets.length, sets.length)); L.hint('');
      out.insertAdjacentHTML('beforeend', planHtml(plan, sets, inp));
      var strategy = JSON.stringify({ campaign: plan.campaign, sets: sets.map(function (s) { return { name: s.name, persona: s.persona, stage: s.stage }; }) });
      d._busy = true; (function next(i) {
        if (!d.open) return; // أُغلقت النافذة: لا نطلب إعلانات لن يراها أحد
        if (i >= sets.length) { d._busy = false; stage(d, total, total, P2.ready); L.note('ads', fmt(LV.of, sets.length, sets.length)); L.end(true); finish(d, plan, sets, inp); return; }
        stage(d, i + 1, total, fmt(P2.writing, i + 1, sets.length)); var box = $('[data-set="' + i + '"] .ai-ads', d); box.innerHTML = '<div class="ai-sk"></div><div class="ai-sk"></div>';
        L.go('ads', fmt(LV.of, i + 1, sets.length)); aiS('ai_ads', { brief: inp.brief, product: inp.product, strategy: strategy, setPlan: JSON.stringify(sets[i]), nAds: inp.nAds, lang: inp.lang, dialect: inp.dialect, dialectOther: inp.dialectOther }, function (e) { if (e.s === 'beat') return; L.beat(); if (e.s === 'resume') { L.hint(LV.retry); return; } if (!e.p) return; L.hint(''); L.now(e.now); var as = (e.p.ads || []).filter(function (x) { return x && (x.headline || x.body); }).slice(0, inp.nAds || 7); pct(d, (i + 1 + Math.min(.95, as.length / (inp.nAds || 3))) / total * 100); if (as.length) { var h = adsHtml(as) + (as.length < inp.nAds ? '<div class="ai-sk"></div>' : ''); if (box._h !== h) { box._h = h; box.innerHTML = h; } } }).then(function (k) {
          if (!d.isConnected) return;
          if (!k.ok || !(k.r && (k.r.ads || []).length)) { box.innerHTML = '<p class="text-xs text-red-700">' + esc((k && k.error) || P2.empty) + ' <button type="button" class="underline" data-retry="' + i + '">' + esc(I.again) + '</button></p>'; sets[i]._ads = []; }
          else { sets[i]._ads = k.r.ads.slice(0, inp.nAds || 7); box.innerHTML = adsHtml(sets[i]._ads); }
          next(i + 1); });
      })(0);
      out.onclick = function (e) { var r = e.target.closest('[data-retry]'); if (!r) return; var i = +r.dataset.retry, box = r.closest('.ai-ads'); box.innerHTML = '<div class="ai-sk"></div>';
        ai('ai_ads', { brief: inp.brief, product: inp.product, strategy: strategy, setPlan: JSON.stringify(sets[i]), nAds: inp.nAds, lang: inp.lang, dialect: inp.dialect, dialectOther: inp.dialectOther }).then(function (k) { if (k.ok && k.r && (k.r.ads || []).length) { sets[i]._ads = k.r.ads.slice(0, inp.nAds || 7); box.innerHTML = adsHtml(sets[i]._ads); if (!d._busy) finish(d, plan, sets, inp); } else box.innerHTML = '<p class="text-xs text-red-700">' + esc((k && k.error) || P2.empty) + '</p>'; }); };
    });
  }
  function planHtml(plan, sets, inp, live) { var c = plan.campaign || {}, goal = C.goals.indexOf(c.goal) >= 0 ? c.goal : D.campaign.goal, daily = abAmt(inp.budget, D.currency) || abAmt(c.dailyBudget, D.currency), share = sets.reduce(function (n, s) { return n + (+s.budgetShare || 0); }, 0) || 100;
    return '<div class="ai-plan space-y-3 mt-3"><div class="ai-hero"><b>' + esc(c.name || D.campaign.name) + '</b><span>' + esc((S.goals[goal] || [goal])[0]) + ' · ' + esc(c.budgetLevel === 'campaign' && C.cbo ? S.cbo : S.abo) + (daily ? ' · ' + esc(X.money(daily, D.currency)) + '/' + esc(I.day) : '') + '</span>' + (c.why ? '<p>' + esc(c.why) + '</p>' : '') + (c.kpis ? '<p class="ai-kpi">🎯 ' + esc(c.kpis) + '</p>' : '') + '</div>'
      + sets.map(function (s, i) { var t = s.targeting || {}, amt = daily && !live ? Math.round(daily * (+s.budgetShare || 100 / sets.length) / share * 100) / 100 : 0;
        return '<div class="ai-set" data-set="' + i + '"><div class="flex flex-wrap items-center gap-2"><span class="ai-n">' + (i + 1) + '</span><b class="text-ink-900">' + esc(s.name || fmt(S.setN, i + 1)) + '</b>' + (s.stage ? '<span class="ai-tag ' + (s.stage === 'warm' ? 'w' : '') + '">' + esc(s.stage === 'warm' ? P2.warm : P2.cold) + '</span>' : '') + (amt ? '<span class="ms-auto text-xs font-bold text-ink-700" dir="ltr">' + esc(X.money(amt, D.currency)) + '/' + esc(I.day) + '</span>' : '') + '</div>'
          + (s.persona ? '<p class="ai-per">👤 ' + esc(s.persona) + '</p>' : '') + (s.targetingWhy ? '<p class="text-[11px] text-brand-700 mt-1">🎯 ' + esc(s.targetingWhy) + '</p>' : '') + '<p class="text-[11px] text-ink-500 mt-1">' + esc([(t.countries || []).map(function (c2) { return X.flag(c2) + ' ' + X.cname(c2); }).join('، '), (t.ageMin || 18) + '-' + (t.ageMax || 65), t.gender && t.gender !== 'all' ? S['g' + t.gender.charAt(0).toUpperCase() + t.gender.slice(1)] : '', (t.interestQueries || []).join(', ')].filter(Boolean).join(' · ')) + '</p>'
          + '<div class="ai-ads mt-2"></div></div>'; }).join('')
      + (live && sets.length < inp.nSets ? '<div class="ai-sk"></div>' : '') + ((plan.tips || []).length ? '<div class="rounded-xl bg-amber-50 p-3 text-xs text-amber-900 dark:bg-[#2a1d05] dark:text-[#fcd34d]"><b>' + esc(I.tips) + '</b><ul class="list-disc ps-5 mt-1 space-y-0.5">' + plan.tips.slice(0, 6).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : '') + '</div>'; }
  function adsHtml(ads) { return '<div class="grid gap-2 md:grid-cols-2">' + ads.map(function (a) { var art = a.art || {};
    return '<div class="ai-ad"><div class="flex items-center gap-2"><span class="ai-fmt">' + esc((S.formats || {})[a.format] || a.format || '') + '</span><span class="text-[11px] font-semibold text-brand-700 truncate">' + esc(a.angle || '') + '</span></div><b class="block text-sm text-ink-900 mt-1" dir="auto">' + esc(a.headline || '') + '</b><p class="text-xs text-ink-700 mt-0.5 whitespace-pre-line line-clamp-4" dir="auto">' + esc(a.body || '') + '</p>'
      + (art.concept ? '<p class="ai-art">🎨 ' + esc(art.concept) + (art.overlay ? ' · <b>"' + esc(art.overlay) + '"</b>' : '') + '</p>' : '') + '</div>'; }).join('') + '</div>'; }
  function finish(d, plan, sets, inp) { var foot = $('.ai-foot', d); if (!foot) { foot = document.createElement('div'); foot.className = 'ai-foot'; $('.bd', d).after(foot); } var c = plan.campaign || {}, goal = C.goals.indexOf(c.goal) >= 0 ? c.goal : D.campaign.goal, daily = abAmt(inp.budget, D.currency) || abAmt(c.dailyBudget, D.currency), cbo = C.cbo && c.budgetLevel === 'campaign', share = sets.reduce(function (n, s) { return n + (+s.budgetShare || 0); }, 0) || 100;
    var nAds = sets.reduce(function (n, s) { return n + (s._ads || []).length; }, 0);
    foot.innerHTML = '<p class="text-[11px] text-ink-500">' + esc(fmt(P2.summary, sets.length, nAds)) + ' · ' + esc(I.applyNote) + '</p><div class="ai-acts"><button type="button" class="btn-ghost again">' + esc(I.again) + '</button><button type="button" class="btn-primary apply">' + esc(I.apply) + '</button></div>';
    $('.again', d).onclick = function () { unrun(d); $('.ai-in', d).classList.remove('hidden'); };
    $('.apply', d).onclick = function () {
      if (D.adSets.some(function (s) { return s.ads.some(function (a) { return a.body; }); }) && !(window.fxRe ? fxRe : confirm)(I.replaceQ)) return;
      var btn = this; btn.disabled = true; btn.textContent = I.resolving;
      Promise.all(sets.map(function (s) { return resolveTargeting(s.targeting || {}); })).then(function (rr) { var er = rr.map(function (x) { return x.err; }).filter(Boolean)[0], tgs = rr.map(function (x) { return x.f; }), missN = rr.reduce(function (n, x) { return n + x.miss.length; }, 0);
        if (er) { btn.disabled = false; btn.textContent = I.apply; var w = $('.ai-err', d); if (!w) { foot.insertAdjacentHTML('afterbegin', '<p class="ai-err text-sm text-red-700 mb-2" role="alert"></p>'); w = $('.ai-err', d); } w.textContent = fmt(P2.platErr, er); return; }
        var used = {}; tgs.forEach(function (tg) { Object.keys(tg || {}).forEach(function (f) { if (f === 'places' || f === 'seniorities' || f === 'jobFunctions' || f === 'companySizes') return; var kept = tg[f].filter(function (x) { return !used[f + ':' + x.id]; }); if (kept.length) tg[f] = kept; tg[f].forEach(function (x) { used[f + ':' + x.id] = 1; }); }); });
        if (c.name) D.campaign.name = String(c.name).slice(0, 200); D.campaign.goal = goal;
        D.campaign.budgetLevel = cbo ? 'campaign' : 'adset'; if (cbo && daily) D.campaign.budget = { amount: daily, type: 'daily' };
        var base = D.adSets[0] ? X.clone(D.adSets[0].targeting) : null; if (base) { base.audienceId = ''; base.audienceExclude = []; } D.adSets.splice(0, D.adSets.length);
        sets.forEach(function (s, i) { var amt = daily ? Math.round(daily * (+s.budgetShare || 100 / sets.length) / share * 100) / 100 : '';
          var st = { id: X.uid('s'), name: String(s.name || '').slice(0, 200), budget: { amount: cbo ? '' : amt, type: 'daily' }, targeting: toTargeting(s.targeting || {}, base), ads: [] };
          putFields(st.targeting, tgs[i] || {});
          (s._ads || []).slice(0, C.maxAdsPerSet === 1 ? 1 : 7).forEach(function (a) { st.ads.push(toAd2(a)); }); if (!st.ads.length) st.ads.push(X.newAd());
          D.adSets.push(st); });
        X.fixFmt(); d.close(); X.save(true); X.go('campaign'); fxToast(I.applied, 'success'); X.settle(D.adSets.map(function (x, i) { return i; })); if (missN) aiToast(fmt(P2.miss, missN)); }).catch(function () { btn.disabled = false; btn.textContent = I.apply; aiToast(I.netErr); });
    }; }

  // ---- (2) جمهور لمجموعة: نطابق الاقتراح مع المنصة قبل عرضه، فلا يُطبَّق إلا ما وُجد فعلًا
  function audienceFor(si) { if (A.lost) return aiToast(S.lost);
    var st = D.adSets[si], d = dialog(fmt(I.audFor, st.name || fmt(S.setN, si + 1)), '<div class="out"></div>'), out = $('.out', d);
    function fail(msg, go) { out.innerHTML = '<p class="text-sm text-red-700" role="alert">' + esc(msg) + '</p><div class="flex justify-end mt-3"><button type="button" class="btn-ghost re">' + esc(P2.retry) + '</button></div>'; $('.re', d).onclick = go; }
    function ask() { wait(out, I.thinking); ai('ai_audience', { set: si + 1 }).then(function (j) { if (!d.open) return; if (!j.ok) return fail(j.error || I.netErr, ask); check(j.r || {}); }); }
    function check(r) { var t = r.targeting || {}; wait(out, P2.matching);
      resolveTargeting(t).then(function (m) { if (!d.open) return; if (m.err) return fail(fmt(P2.platErr, m.err), function () { check(r); });
        var tg = toTargeting(t, st.targeting, true), any = Object.keys(m.f).some(function (k) { return k !== 'places'; }), kept = (st.targeting.regions || []).concat(st.targeting.cities || [], st.targeting.pins || []).length; if (kept) delete m.f.places; putFields(tg, m.f);
        var where = tg.countries.map(function (c) { return X.flag(c) + ' ' + X.cname(c); }).concat((tg.regions || []).concat(tg.cities || [], tg.pins || []).map(function (x) { return x.name; })).join('، ');
        out.innerHTML = '<div class="space-y-3 text-sm"><b class="text-ink-900">' + esc(r.name || '') + '</b><p class="text-ink-600">' + esc(r.why || '') + '</p>'
          + '<p class="text-xs text-ink-600">' + esc([where, tg.ageMin + '-' + tg.ageMax, tg.gender !== 'all' ? S['g' + tg.gender.charAt(0).toUpperCase() + tg.gender.slice(1)] : S.gAll].filter(Boolean).join(' · ')) + '</p>'
          + (any ? '<div><b class="block text-xs text-ink-700 mb-1.5">' + esc(P2.found) + '</b><div class="flex flex-wrap gap-1.5">' + fieldsHtml(m.f) + '</div></div>' : '<p class="text-xs text-amber-800 bg-amber-50 rounded-xl p-3">' + esc(DIMAP.length > 1 ? P2.noneFound : P2.geoOnly) + '</p>')
          + (m.miss.length ? '<p class="text-xs text-ink-500" dir="auto">' + esc(fmt(P2.dropped, m.miss.join('، '))) + '</p>' : '') + (C.reach ? '<p class="rch text-xs text-ink-600" role="status"></p>' : '')
          + '<div class="flex justify-end gap-2"><button type="button" class="btn-ghost re">' + esc(P2.other) + '</button><button type="button" class="btn-primary apply">' + esc(I.applyAud) + '</button></div></div>';
        $('.re', d).onclick = ask;
        if (C.reach) { var rc = $('.rch', d); rc.textContent = I.reachT + ': ' + I.estimating; post({ action: 'reach', si: si, targeting: tg }).then(function (j) { var f = function (n) { return n == null ? '?' : (+n).toLocaleString('en-US'); }; rc.innerHTML = esc(I.reachT) + ': ' + (j.ok && j.available ? '<b dir="ltr">' + esc(f(j.lower) + ' - ' + f(j.upper)) + '</b> ' + esc(I.people) : esc(j.error || I.reachNA)); }).catch(function () { rc.textContent = I.reachT + ': ' + I.reachErr; }); }
        $('.apply', d).onclick = function () { var now = D.adSets.indexOf(st); if (now < 0) { d.close(); return; } st.targeting = tg; if (!st.name && r.name) st.name = String(r.name).slice(0, 200); d.close(); X.save(true); X.go('adset', now); fxToast(P2.audDone, 'success'); };
      }); }
    ask();
  }

  // ---- (3) نسخ لإعلان
  function copyFor(si, ai2, tr) {
    var a0 = D.adSets[si].ads[ai2], to = tr ? (/[\u0621-\u064A]/.test(a0.headline + a0.body) ? 'en' : 'ar') : ''; if (tr && !String(a0.headline + a0.body).trim()) return aiToast(I.noBody);
    var d = dialog(tr ? (to === 'en' ? I.trEn : I.trAr) : I.copyT, '<div class="out"></div>', true); wait($('.out', d), tr ? I.trWait : I.writing);
    ai(tr ? 'ai_tr' : 'ai_copy', { set: si + 1, ad: ai2 + 1, lang: to || undefined }).then(function (j) {
      var out = $('.out', d); if (!j.ok) { out.innerHTML = '<p class="text-sm text-red-700">' + esc(j.error) + '</p>'; return; }
      var vs = ((j.r || {}).variants || []).slice(0, 3); if (!vs.length) { out.innerHTML = '<p class="text-sm text-red-700">' + esc(P2.empty) + '</p>'; return; }
      out.innerHTML = '<div class="grid gap-3 md:grid-cols-3">' + vs.map(function (v, i) {
        return '<div class="rounded-xl border border-ink-200 p-3 flex flex-col text-sm"><span class="text-[11px] font-semibold text-brand-700">' + esc(v.angle || '') + '</span><b class="text-ink-900 mt-1">' + esc(v.headline || '') + '</b><p class="text-ink-700 mt-1 whitespace-pre-line flex-1">' + esc(v.body || '') + '</p>'
          + '<div class="flex gap-2 mt-3"><button type="button" data-use="' + i + '" class="btn-primary text-xs flex-1">' + esc(I.useThis) + '</button>' + (C.maxAdsPerSet === 1 ? '' : '<button type="button" data-new="' + i + '" class="btn-ghost text-xs">' + esc(I.asNew) + '</button>') + '</div></div>';
      }).join('') + '</div>';
      out.onclick = function (e) {
        var u = e.target.closest('[data-use]'), n = e.target.closest('[data-new]'); if (!u && !n) return;
        var v = vs[+(u || n).dataset[u ? 'use' : 'new']], ad = toAd(v), st = D.adSets[si]; if (tr) { ad.cta = st.ads[ai2].cta; ad.name = cut((st.ads[ai2].name || '') + ' ' + to.toUpperCase(), 200).trim(); }
        if (u) { var cur = st.ads[ai2]; ['headline', 'body', 'headlines', 'bodies', 'cta'].forEach(function (k) { cur[k] = ad[k]; }); if (!cur.linkUrl) cur.linkUrl = ad.linkUrl; if (!cur.name) cur.name = ad.name; d.close(); X.save(true); X.go('ad', si, ai2); }
        else { var base = st.ads[ai2]; ['format', 'imageUrl', 'videoUrl', 'thumbnailUrl', 'linkUrl', 'cards', 'leadGenFormId'].forEach(function (k) { ad[k] = X.clone(base[k]); }); st.ads.splice(ai2 + 1, 0, ad); d.close(); X.save(true); X.go('ad', si, ai2 + 1); }
      };
    });
  }

  // ---- (4) مراجعة ميديا باير
  function review() {
    var d = dialog(I.reviewT, '<div class="out"></div>', true); wait($('.out', d), I.reviewing);
    ai('ai_review', {}).then(function (j) {
      var out = $('.out', d); if (!j.ok) { out.innerHTML = '<p class="text-sm text-red-700">' + esc(j.error) + '</p>'; return; }
      var r = j.r || {}, sc = Math.max(0, Math.min(100, +r.score || 0)), tone = sc >= 75 ? 'text-lime-700' : sc >= 50 ? 'text-amber-700' : 'text-red-700';
      var lv = { high: ['bg-red-50 text-red-800', I.high], medium: ['bg-amber-50 text-amber-900', I.medium], low: ['bg-ink-50 text-ink-700', I.low] };
      out.innerHTML = '<div class="flex items-center gap-4 mb-4"><div class="text-4xl font-bold tabular-nums ' + tone + '">' + sc + '</div><p class="text-sm text-ink-700">' + esc(r.verdict || '') + '</p></div>'
        + '<ul class="space-y-2">' + (r.findings || []).slice(0, 10).map(function (f) {
          var l = lv[f.level] || lv.low, w = String(f.where || ''), m = w.match(/set:(\d+)/), m2 = w.match(/ad:(\d+)\.(\d+)/), go = m2 ? 'ad|' + (m2[1] - 1) + '|' + (m2[2] - 1) : m ? 'adset|' + (m[1] - 1) + '|' : 'campaign||';
          return '<li class="rounded-xl p-3 text-sm ' + l[0] + '"><div class="flex items-start gap-2"><b class="shrink-0">' + esc(l[1]) + '</b><div class="flex-1"><p>' + esc(f.msg || '') + '</p>' + (f.fix ? '<p class="text-xs mt-1 opacity-80">↳ ' + esc(f.fix) + '</p>' : '') + '</div><button type="button" data-jump="' + go + '" class="text-xs underline shrink-0">' + esc(I.goThere) + '</button></div></li>';
        }).join('') + '</ul>';
      out.onclick = function (e) { var b = e.target.closest('[data-jump]'); if (!b) return; var g = b.dataset.jump.split('|'); d.close(); if (g[0] === 'campaign' || D.adSets[+g[1]] && (g[0] !== 'ad' || D.adSets[+g[1]].ads[+g[2]])) X.go(g[0], +g[1] || 0, +g[2] || 0); };
    });
  }

  // ---- (6) تقدير الوصول (بضغطة، عشان ما نستهلكش حدود المنصة)
  function reachBox() {
    var box = document.getElementById('ab-reach'), s = X.sel(); if (!box || s.t !== 'adset') return;
    if (!C.reach) { box.innerHTML = '<p class="text-xs text-ink-500 px-1">' + esc(I.noReach) + '</p>'; return; }
    box.innerHTML = '<section class="card p-4 flex flex-wrap items-center gap-3"><b class="text-sm text-ink-900 me-auto">' + esc(I.reachT) + '</b><span role="status" class="rv text-sm text-ink-700"></span><button type="button" class="btn-ghost text-sm rb">' + esc(I.reachBtn) + '</button></section>';
    $('.rb', box).onclick = function () {
      var b = this, rv = $('.rv', box); b.disabled = true; rv.className = 'rv text-sm text-ink-700'; rv.textContent = I.estimating;
      post({ action: 'reach', si: s.s, targeting: D.adSets[s.s].targeting }).then(function (j) {
        b.disabled = false;
        if (!j.ok) { rv.textContent = j.error || I.reachErr; rv.className = 'rv text-sm text-red-700'; return; }
        if (!j.available) { rv.textContent = I.reachNA; return; }
        var f = function (n) { return n == null ? '?' : (+n).toLocaleString('en-US'); };
        rv.innerHTML = '<b dir="ltr">' + esc(f(j.lower) + ' - ' + f(j.upper)) + '</b> ' + esc(I.people) + (j.daily ? ' <span class="text-xs text-ink-500">· ' + esc(fmt(I.dailyReach, f(j.daily))) + '</span>' : '') + (j.ready === false ? ' <span class="text-xs text-amber-700">' + esc(I.notReady) + '</span>' : '');
      }).catch(function () { b.disabled = false; rv.textContent = I.netErr; rv.className = 'rv text-sm text-red-700'; });
    };
  }

  // ---- ربط الأزرار بكل رسم
  document.addEventListener('ab:render', function (e) {
    var tools = document.getElementById('ab-tools');
    if (tools && !X.locked && !tools.dataset.on) { tools.dataset.on = '1'; tools.innerHTML = '<button type="button" id="ab-ai-build" class="btn-primary text-sm">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(I.build) + '</button><button type="button" id="ab-ai-review" class="btn-ghost text-sm">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(I.reviewT) + '</button><a id="ab-brief" class="btn-ghost text-sm" href="' + esc(A.brief) + '">' + uic('file', 'w-4 h-4 inline-block align-[-3px]') + esc(I.briefBtn) + '</a>'; document.getElementById('ab-brief').onclick = function (ev) { ev.preventDefault(); Promise.resolve(X.save(true)).then(function (ok) { if (ok === false) return aiToast(I.netErr); location.href = A.brief; }); }; }
    if (e.detail && e.detail.soft) return;
    reachBox();
    var s = X.sel(), head = $('#ab-editor section .flex.items-center'); if (!head || X.locked) return;
    if (s.t === 'adset') head.insertAdjacentHTML('beforeend', '<button type="button" id="ab-ai-aud" class="btn-ghost text-xs">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(I.audBtn) + '</button>');
    if (s.t === 'ad') head.insertAdjacentHTML('beforeend', '<button type="button" id="ab-ai-copy" class="btn-ghost text-xs">' + uic('spark', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(I.copyBtn) + '</button><button type="button" id="ab-ai-tr" class="btn-ghost text-xs">' + uic('globe', 'w-4 h-4 inline-block align-[-3px]') + esc(I.trBtn) + '</button>');
  });
  document.addEventListener('click', function (e) {
    var t = e.target.closest('#ab-ai-build, #ab-ai-review, #ab-ai-aud, #ab-ai-copy, #ab-ai-tr'); if (!t) return; var s = X.sel(); if (t.id === 'ab-ai-tr') return copyFor(s.s, s.a, true);
    if (t.id === 'ab-ai-build') buildDialog(); else if (t.id === 'ab-ai-review') review(); else if (t.id === 'ab-ai-aud') audienceFor(s.s); else copyFor(s.s, s.a);
  });
  X.rerender();
})();
