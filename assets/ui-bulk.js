/* الرفع بالجملة: ملف أو لصق من Excel أو كتابة أو ذكاء اصطناعي → جدول يُصحَّح → أدوات وتحديد وتراجع →
   فحص أو إنشاء على دفعات من 25 سطرًا. لا يُرسل شيء إلا بزر «ابدأ»، والعمل محفوظ في المتصفح حتى يُرفع. الأوقات كلها بتوقيت الشركة. */
(function () {
  var X = window.BKX; if (!X) return;
  var S = X.s, CHUNK = 25, LIM = X.lim || {};
  var nowC = {}; // حساب الوقت بمنطقة زمنية مكلف، ويتكرر لكل سطر: قيمة واحدة لكل ثانية
  function now(tz) { var z = tz || X.tz, c = nowC[z], t = Date.now(); if (!c || t - c.t > 1000) c = nowC[z] = { t: t, d: window.WallClock ? WallClock.now(z) : new Date() }; return new Date(c.d); }
  function say(m) { if (window.fxToast) fxToast(m, 'error'); }
  function ask(m, o) { return window.fxAsk ? fxAsk(m, o || { danger: false }) : Promise.resolve(false); }
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function f(str) { var a = [].slice.call(arguments, 1), i = 0; return String(str).replace(/%s/g, function () { return a[i++]; }); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function jget(u, o) { return fetch(u, Object.assign({ credentials: 'same-origin' }, o || {})).then(function (r) { return r.text().then(function (t) { var j = null; try { j = JSON.parse(t); } catch (e) {} return j || { ok: false, error: r.status >= 500 || r.status === 408 || r.status === 429 ? S.net : S.sess }; }); }); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fmt(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  function digits(s) { return String(s).replace(/[٠-٩]/g, function (c) { return c.charCodeAt(0) - 0x660; }).replace(/[۰-۹]/g, function (c) { return c.charCodeAt(0) - 0x6F0; }); }
  var loc = X.lang === 'ar' ? 'ar-EG' : 'en';

  var form = $('#bk-form'), file = $('#bk-file'), drop = $('#bk-drop'), wrap = $('#bk-grid-wrap'), grid = $('#bk-grid'), send = $('#bk-send'), resBox = $('#bk-res');
  var head = [], rows = [], ignored = {}, srvErr = {}, sel = {}, fname = 'posts.csv', dirty = false, filter = '', q = '', notes = [], undo = [];
  var lib = {}; // id → {name, desc, kind} من مكتبة الوسائط
  var ACC = {}; (X.accounts || []).forEach(function (a) { ACC[a.id] = a; });
  function accList(v) { return String(v || '').split('|').map(function (x) { return x.trim(); }).filter(Boolean); }
  function icon(pf) { var d = X.icons[pf]; return d ? '<svg viewBox="0 0 24 24" class="w-3 h-3" fill="' + esc(d[0]) + '" aria-hidden="true"><path d="' + esc(d[1]) + '"/></svg>' : ''; }
  function plName(p) { return (X.plNames || {})[p] || p; }
  function colName(h) { var m = /^(custom_content|schedule_time)_([a-z]+)$/.exec(h), C = X.cols || {}; return m ? C[m[1] === 'custom_content' ? 'post_content' : 'schedule_time'] + ' (' + plName(m[2]) + ')' : (C[h] || h); }
  function libUrl(id, thumb) { return (thumb ? X.media.thumb : X.media.file).replace('__ID__', id); }
  function mediaList(v) { return String(v || '').split('|').map(function (x) { return x.trim(); }).filter(Boolean); }

  /* ---------- قراءة الملف ---------- */
  function sniff(line) {
    var c = { ',': 0, ';': 0, '\t': 0 }, inq = false;
    for (var i = 0; i < line.length; i++) { var ch = line[i]; if (ch === '"') inq = !inq; else if (!inq && ch in c) c[ch]++; }
    return c['\t'] >= c[','] && c['\t'] >= c[';'] && c['\t'] ? '\t' : (c[';'] > c[','] ? ';' : ',');
  }
  function parse(txt) {
    txt = txt.replace(/^﻿/, '');
    var sep = sniff(txt.split(/\r?\n/)[0] || '');
    var out = [], row = [], cell = '', inq = false;
    for (var i = 0; i < txt.length; i++) {
      var c = txt[i];
      if (inq) { if (c === '"') { if (txt[i + 1] === '"') { cell += '"'; i++; } else inq = false; } else cell += c; }
      else if (c === '"' && cell === '') inq = true;
      else if (c === sep) { row.push(cell); cell = ''; }
      else if (c === '\n' || c === '\r') { if (c === '\r' && txt[i + 1] === '\n') i++; row.push(cell); cell = ''; if (row.some(function (x) { return x.trim() !== ''; })) out.push(row); row = []; }
      else cell += c;
    }
    row.push(cell); if (row.some(function (x) { return x.trim() !== ''; })) out.push(row);
    return out;
  }
  function toCsv(h, rs) {
    var qv = function (v) { v = String(v == null ? '' : v); return /[",\n\r]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    return [h].concat(rs).map(function (r) { return r.map(qv).join(','); }).join('\r\n') + '\r\n';
  }

  // #25: ملف اتسحب على التقويم → يتحط هنا لوحده
  setTimeout(function () { try { var dp = sessionStorage.getItem('bk-drop'); if (!dp) return; sessionStorage.removeItem('bk-drop'); var o = JSON.parse(dp), bin = atob(o.data.split(',')[1]), u = new Uint8Array(bin.length); for (var i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
    var inp = document.getElementById('bk-file'); if (!inp) return; var dt = new DataTransfer(); dt.items.add(new File([u], o.name, { type: o.type || 'text/csv' })); inp.files = dt.files; inp.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {} }, 300);
  /* ---------- فهم الأعمدة ---------- */
  var KNOWN = ['post_content', 'platforms', 'accounts', 'schedule_time', 'tz', 'media_urls', 'title', 'use_queue', 'publish_now', 'is_draft'];
  var ALIAS = {
    post_content: ['post_content', 'content', 'text', 'caption', 'post', 'message', 'body', 'النص', 'نص', 'المحتوى', 'المنشور', 'نص المنشور', 'الكابشن', 'الكلام', 'البوست'],
    accounts: ['accounts', 'account', 'account_ids', 'الحسابات', 'الحساب', 'حساب', 'حسابات', 'الصفحات', 'الصفحة'],
    platforms: ['platforms', 'platform', 'channels', 'channel', 'network', 'المنصات', 'المنصة', 'منصة', 'منصات', 'القنوات', 'السوشيال'],
    schedule_time: ['schedule_time', 'schedule', 'datetime', 'date_time', 'publish_at', 'scheduled_at', 'publish_time', 'الميعاد', 'الموعد', 'ميعاد النشر', 'موعد النشر', 'وقت النشر', 'التاريخ والوقت', 'التاريخ و الوقت'],
    __date: ['date', 'day', 'التاريخ', 'اليوم', 'تاريخ النشر'],
    __time: ['time', 'hour', 'الوقت', 'الساعة', 'ساعة النشر'],
    media_urls: ['media_urls', 'media_url', 'media', 'image', 'images', 'image_url', 'photo', 'photos', 'video', 'الصورة', 'صورة', 'الصور', 'الوسائط', 'رابط الصورة', 'الفيديو', 'فيديو', 'الميديا'],
    tz: ['tz', 'timezone', 'time_zone', 'المنطقة الزمنية', 'التوقيت'],
    title: ['title', 'العنوان', 'عنوان'],
    use_queue: ['use_queue', 'queue', 'الطابور'],
    publish_now: ['publish_now', 'now', 'انشر فورا', 'فوري'],
    is_draft: ['is_draft', 'draft', 'مسودة'],
  };
  function norm(h) { return String(h).trim().toLowerCase().replace(/[ـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/\s+/g, ' '); }
  var aliasMap = {};
  Object.keys(ALIAS).forEach(function (k) { ALIAS[k].forEach(function (a) { aliasMap[norm(a)] = k; }); });
  function mapHeader(h) {
    var n = norm(h);
    if (/^(custom_content|schedule_time)_[a-z]+$/.test(n)) return n;
    if (n === 'profiles' || n === 'profile' || n === 'البروفايل') return '__drop';
    return aliasMap[n] || aliasMap[n.replace(/_/g, ' ')] || null;
  }

  /* ---------- تصليح القيم ---------- */
  var PL = { 'fb': 'facebook', 'face': 'facebook', 'فيسبوك': 'facebook', 'فيس بوك': 'facebook', 'فيس': 'facebook', 'ig': 'instagram', 'insta': 'instagram', 'انستجرام': 'instagram', 'انستقرام': 'instagram', 'انستا': 'instagram', 'انستغرام': 'instagram',
    'x': 'twitter', 'تويتر': 'twitter', 'اكس': 'twitter', 'twitter/x': 'twitter', 'لينكدان': 'linkedin', 'لينكد ان': 'linkedin', 'li': 'linkedin', 'تيك توك': 'tiktok', 'تيكتوك': 'tiktok', 'tt': 'tiktok',
    'يوتيوب': 'youtube', 'yt': 'youtube', 'ثريدز': 'threads', 'بنترست': 'pinterest', 'جوجل': 'googlebusiness', 'google': 'googlebusiness', 'gmb': 'googlebusiness', 'google business': 'googlebusiness' };
  function fixPlatforms(v) {
    var raw = String(v || '').trim(); if (!raw) return raw;
    if (/^(all|الكل|كل المنصات)$/i.test(raw) && X.connected.length) return X.connected.join('|');
    return raw.split(/\s*(?:\||,|،|\+|\/| و |;)\s*/).map(function (p) { p = norm(p); return PL[p] || PL[p.replace(/\s/g, '')] || p; }).filter(Boolean).filter(function (p, i, a) { return a.indexOf(p) === i; }).join('|');
  }
  /* حسابات: معرّف أو اسم أو @مستخدم أو «منصة:اسم». الاسم المشترك بين حسابين لا يُختار له أحدهما بصمت */
  function resolveAcc(t) {
    var n = norm(t), pf = '', m = /^([^:]+):(.+)$/.exec(n); if (ACC[t]) return t;
    if (m) { var p0 = m[1].trim(); p0 = PL[p0] || PL[p0.replace(/\s/g, '')] || p0; if (X.platforms.indexOf(p0) > -1) { pf = p0; n = m[2].trim(); } }
    n = n.replace(/^@/, '');
    var hit = (X.accounts || []).filter(function (a) { return (!pf || a.pf === pf) && [norm(a.name), norm(a.user)].indexOf(n) > -1; });
    if (hit.length === 1) return hit[0].id; if (hit.length > 1) return '؟' + t; return t;
  }
  function fixAccounts(v) {
    var raw = String(v || '').trim(); if (!raw) return '';
    if (/^(all|الكل|كل الحسابات)$/i.test(raw)) return (X.accounts || []).map(function (a) { return a.id; }).join('|');
    return raw.split(/\s*(?:\||,|،|;)\s*/).filter(Boolean).map(function (t) { return resolveAcc(t.trim()); }).filter(function (x, i, a) { return a.indexOf(x) === i; }).join('|');
  }
  /* عمود المنصات القديم يتحول إلى حسابات محددة: ما يظهر في الجدول هو ما يُنشر عليه */
  function platToAcc() {
    var pi = col('platforms'); if (pi < 0) return 0;
    var ai = ensure('accounts'), n = 0;
    rows.forEach(function (r) {
      var ps = fixPlatforms(r[pi]).split('|').filter(Boolean); if (!ps.length || String(r[ai] || '').trim()) return; n++;
      var out = []; ps.forEach(function (p) { var l = (X.accounts || []).filter(function (a) { return a.pf === p; }); if (l.length) l.forEach(function (a) { out.push(a.id); }); else out.push('✗' + p); });
      r[ai] = out.join('|');
    });
    head.splice(pi, 1); rows.forEach(function (r) { r.splice(pi, 1); });
    if (n) notes.push(S.plConv); return n;
  }
  var lastNoTime = 0;
  function fixDate(v) {
    var s = digits(String(v || '')).trim(); if (!s) return s;
    var m;
    if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(s)) return s;
    if (/^\d{5}(\.\d+)?$/.test(s)) { var n = parseFloat(s); var d0 = new Date(Date.UTC(1899, 11, 30) + Math.round(n * 86400000)); return d0.getUTCFullYear() + '-' + pad(d0.getUTCMonth() + 1) + '-' + pad(d0.getUTCDate()) + ' ' + pad(d0.getUTCHours()) + ':' + pad(d0.getUTCMinutes()); }
    var pm = /(pm|م|مساء|مساءً)\s*$/i.test(s), am = /(am|ص|صباحا|صباحًا|صباح)\s*$/i.test(s);
    s = s.replace(/\s*(am|pm|ص|م|صباحا|صباحًا|صباح|مساء|مساءً)\s*$/i, '');
    var Y, M, D, h = null, mi = 0;
    if ((m = s.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T]+(\d{1,2})(?::(\d{2}))?(?::\d{2})?)?/))) { Y = +m[1]; M = +m[2]; D = +m[3]; if (m[4] != null) { h = +m[4]; mi = +(m[5] || 0); } }
    else if ((m = s.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})(?:[ T]+(\d{1,2})(?::(\d{2}))?(?::\d{2})?)?/))) {
      var a = +m[1], b = +m[2]; Y = +m[3]; if (Y < 100) Y += 2000;
      if (b > 12 && a <= 12) { M = a; D = b; } else { D = a; M = b; } // اليوم الأول (زي مصر والسعودية) إلا لو مستحيل
      if (m[4] != null) { h = +m[4]; mi = +(m[5] || 0); }
    } else return v;
    if (h === null) { h = 10; mi = 0; lastNoTime++; }
    if (pm && h < 12) h += 12; if (am && h === 12) h = 0;
    if (M < 1 || M > 12 || D < 1 || D > new Date(Y, M, 0).getDate() || h > 23 || mi > 59) return v;
    return Y + '-' + pad(M) + '-' + pad(D) + ' ' + pad(h) + ':' + pad(mi);
  }
  function truthy(v) { return /^(true|1|yes|y|نعم|اه|أيوه|ايوه|ايوة|✓)$/i.test(String(v || '').trim()); }

  /* ---------- تراجع + حفظ في المتصفح ---------- */
  function snap() { undo.push(JSON.stringify([head, rows, ignored, srvErr])); if (undo.length > 40) undo.shift(); $('#bk-undo').disabled = false; }
  function doUndo() { if (!undo.length) return; var s = JSON.parse(undo.pop()); head = s[0]; rows = s[1]; ignored = s[2]; srvErr = s[3]; sel = {}; dirty = true; $('#bk-undo').disabled = !undo.length; renderMap(); render(); }
  var DK = 'bk-draft-' + X.ws + '-' + (X.uid || 0), saveT = null; // لكل مستخدم مسودته على الجهاز المشترك
  try { var oldD = localStorage.getItem('bk-draft-' + X.ws); if (oldD) { if (!localStorage.getItem(DK)) localStorage.setItem(DK, oldD); localStorage.removeItem('bk-draft-' + X.ws); } } catch (e) {}
  var runDone = null;
  function save() { clearTimeout(saveT); saveT = setTimeout(function () { try { var keep = runDone ? rows.filter(function (_, i) { return !runDone[i]; }) : rows; if (!keep.length) localStorage.removeItem(DK); else localStorage.setItem(DK, JSON.stringify({ head: head, rows: keep, ignored: ignored, fname: fname, lib: lib, t: Date.now() })); } catch (e) {} }, 400); }
  function clearDraft() { try { localStorage.removeItem(DK); } catch (e) {} }
  (function () {
    var d = null; try { d = JSON.parse(localStorage.getItem(DK) || 'null'); } catch (e) {}
    if (!d || !d.rows || !d.rows.length) return;
    $('#bk-draft').classList.remove('hidden');
    $('#bk-draft-t').textContent = f(S.saved, d.rows.length, d.fname, new Date(d.t).toLocaleString(loc, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }));
    $('#bk-draft-go').onclick = function () { head = d.head; rows = d.rows; ignored = d.ignored || {}; fname = d.fname; lib = d.lib || {}; notes = []; dirty = true; platToAcc(); show(); };
    $('#bk-draft-x').onclick = function () { ask(f(S.draftDel, d.rows.length), { danger: true }).then(function (ok) { if (ok) { clearDraft(); $('#bk-draft').classList.add('hidden'); } }); };
  })();

  /* ---------- تحميل ---------- */
  function load(all, name) {
    ferr(''); if (all.length < 2) { file.value = ''; return ferr(S.norows); }
    var raw = (all.shift() || []).map(function (h, i) { return h.trim() || '#' + (i + 1); });
    notes = []; ignored = {}; srvErr = {}; sel = {}; undo = []; lastNoTime = 0;
    var mapped = raw.map(mapHeader), shown = [];
    var di = mapped.indexOf('__date'), ti = mapped.indexOf('__time');
    if (di > -1 && mapped.indexOf('schedule_time') < 0) {
      all.forEach(function (r) { r[di] = (r[di] || '').trim() + (ti > -1 && (r[ti] || '').trim() ? ' ' + r[ti].trim() : ''); });
      mapped[di] = 'schedule_time'; if (ti > -1) { mapped[ti] = '__drop'; notes.push(S.merged); }
    } else if (ti > -1) mapped[ti] = null;
    var keep = [];
    head = [];
    mapped.forEach(function (k, i) {
      if (k === '__drop') { if (/profile/i.test(raw[i])) notes.push(S.dropped); return; }
      if (k && head.indexOf(k) > -1) k = null;
      if (k && k !== norm(raw[i])) shown.push(raw[i] + (X.rtl ? ' ← ' : ' → ') + colName(k));
      keep.push(i); head.push(k || raw[i]); if (!k) ignored[raw[i]] = true;
    });
    rows = all.map(function (r) { return keep.map(function (i) { return r[i] == null ? '' : r[i]; }); });
    if (shown.length) notes.unshift(f(S.mapped, shown.join(' · ')));
    var ai0 = col('accounts');
    if (ai0 > -1) rows.forEach(function (r) { r[ai0] = fixAccounts(r[ai0]); });
    platToAcc();
    var si = col('schedule_time'), nd = 0;
    rows.forEach(function (r) {
      if (si > -1 && r[si]) { var b = fixDate(r[si]); if (b !== r[si]) { r[si] = b; nd++; } }
      head.forEach(function (h, i) { if (/^schedule_time_/.test(h) && r[i]) r[i] = fixDate(r[i]); });
      ['use_queue', 'publish_now', 'is_draft'].forEach(function (k) { var i = col(k); if (i > -1 && r[i] && truthy(r[i]) && r[i] !== 'true') r[i] = 'true'; });
    });
    if (nd) notes.push(f(S.fixdates, nd)); if (lastNoTime) notes.push(f(S.notime, lastNoTime));
    fname = name || fname; dirty = false;
    show();
  }
  function col(n) { return head.indexOf(n); }
  function show() {
    $('#bk-start').style.display = head.length ? 'none' : '';
    wrap.style.display = head.length ? '' : 'none';
    send.style.display = head.length ? '' : 'none';
    step(head.length ? 2 : 1);
    $('#bk-fname').textContent = fname;
    $('#bk-undo').disabled = !undo.length;
    renderMap(); render();
  }
  function step(n) {
    $$('#bk-steps .bk-step').forEach(function (li) {
      var s = +li.dataset.s, on = s === n, done = s < n, dot = $('.bk-dot', li);
      li.className = 'bk-step flex items-center gap-2 ' + (on ? 'text-brand-700 font-semibold' : done ? 'text-lime-700' : 'text-ink-500');
      dot.className = 'bk-dot w-7 h-7 rounded-full grid place-items-center text-xs font-bold border ' + (on ? 'border-brand-600 bg-brand-600 text-white' : done ? 'border-lime-600 bg-lime-600 text-white' : 'border-ink-200 bg-white');
      dot.textContent = done ? '✓' : s;
      if (on) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
    });
  }
  function renderMap() {
    var box = $('#bk-map'), unk = head.filter(function (h) { return ignored[h]; });
    $('#bk-notes').innerHTML = notes.map(function (n) { return '<div class="text-xs rounded-lg bg-lime-50 border border-lime-200 text-lime-800 px-2.5 py-1.5">✓ ' + esc(n) + '</div>'; }).join('');
    if (!unk.length) { box.classList.add('hidden'); return; }
    box.classList.remove('hidden');
    var opts = '<option value="">' + esc(S.ignore) + '</option>' + KNOWN.filter(function (k) { return col(k) < 0; }).map(function (k) { return '<option value="' + k + '">' + esc(colName(k)) + '</option>'; }).join('');
    box.innerHTML = '<div class="text-xs font-semibold text-amber-900 mb-2">' + esc(S.unknown) + '</div><div class="flex flex-wrap gap-2">' +
      unk.map(function (h) { return '<label class="inline-flex items-center gap-1.5 text-xs bg-white rounded-lg border border-amber-200 px-2 py-1"><b dir="auto">' + esc(h) + '</b> → <select class="bk-mapsel input !h-7 !py-0 text-xs !w-auto" data-h="' + esc(h) + '">' + opts + '</select></label>'; }).join('') + '</div>';
  }
  $('#bk-map').addEventListener('change', function (e) {
    var s = e.target.closest('.bk-mapsel'); if (!s || !s.value) return;
    var i = head.indexOf(s.dataset.h); if (i < 0) return;
    snap(); delete ignored[s.dataset.h]; head[i] = s.value;
    if (s.value === 'accounts') rows.forEach(function (r) { r[i] = fixAccounts(r[i]); });
    if (s.value === 'platforms') platToAcc();
    if (s.value === 'schedule_time') rows.forEach(function (r) { if (r[i]) r[i] = fixDate(r[i]); });
    dirty = true; renderMap(); render();
  });

  /* ---------- الفحص المحلي ---------- */
  var dupMap = {}, running = false;
  /* {city} أو {price} في النص تُستبدل بقيمة العمود الذي يحمل الاسم نفسه */
  function subst(r, tx, miss) {
    var vars = {}; head.forEach(function (h, i) { vars[String(h).toLowerCase().trim()] = r[i] == null ? '' : String(r[i]); });
    return String(tx || '').replace(/\{([^{}\n]{1,40})\}/g, function (m0, k0) { var kk = k0.toLowerCase().trim(); if (Object.prototype.hasOwnProperty.call(vars, kk)) return vars[kk]; if (miss) miss.push(m0); return m0; });
  }
  function tzOk(z) { try { new Intl.DateTimeFormat('en', { timeZone: z }); return true; } catch (e) { return false; } }
  function timeErr(v, z) { var d = WallClock.parse(v); return !d ? S.date : d <= now(z) ? S.past : ''; }
  function rowPls(r) { return accList(r[col('accounts')]).filter(function (a) { return ACC[a]; }).map(function (a) { return ACC[a].pf; }).filter(function (x, i, a) { return a.indexOf(x) === i; }); }
  // الأوقات الممنوعة بتوقيت الشركة، وموعد السطر قد يكون بمنطقة أخرى. فترة تعبر منتصف الليل تتبع يوم بدايتها
  function black(v, z) {
    if (!(X.black || []).length) return false; var d = window.WallClock && WallClock.parse(v); if (!d) return false; d = new Date(d.getTime() + Math.round((now() - now(z)) / 9e5) * 9e5);
    var w = d.getDay(), hm = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); return X.black.some(function (b) { var on = b.days.map(Number), t = on.indexOf(w) > -1; return b.from < b.to ? t && hm >= b.from && hm < b.to : b.from > b.to && ((t && hm >= b.from) || (on.indexOf((w + 6) % 7) > -1 && hm < b.to)); });
  }
  function check(r) {
    var errs = {}, get = function (n) { var i = col(n); return i < 0 ? '' : String(r[i] || '').trim(); };
    if (!get('post_content') && !get('media_urls')) errs.post_content = S.req;
    var al = accList(get('accounts')), amb = al.filter(function (a) { return a.charAt(0) === '؟'; }), np = al.filter(function (a) { return a.charAt(0) === '✗'; }), badA = al.filter(function (a) { return !ACC[a] && amb.indexOf(a) < 0 && np.indexOf(a) < 0; });
    if (!al.length) errs.accounts = S.accPick; else if (amb.length) errs.accounts = f(S.amb, amb.join(', ').replace(/؟/g, '')); else if (np.length) errs.accounts = f(S.plNone, np.map(function (a) { return plName(a.slice(1)); }).join(', ')); else if (badA.length) errs.accounts = f(S.accBad, badA.join(', '));
    var pls = rowPls(r), st = get('schedule_time'), z = get('tz'), fl = ['use_queue', 'publish_now', 'is_draft'].filter(function (k) { return truthy(get(k)); });
    if (z && !tzOk(z)) { errs.tz = S.tzBad; z = ''; }
    if (fl.length > 1) errs[fl[1]] = S.conf;
    else if (fl[0] === 'publish_now' && st) errs.publish_now = S.confT;
    else if (!fl.length) { if (!st) errs.schedule_time = S.when; else { var te = timeErr(st, z); if (te) errs.schedule_time = te; } }
    head.forEach(function (h) { if (/^schedule_time_/.test(h) && get(h)) { var e2 = timeErr(get(h), z); if (e2) errs[h] = e2; } });
    // حد الحروف لكل منصة على النص بعد استبدال المتغيرات، والنسخة الخاصة بالمنصة إن وُجدت
    pls.some(function (p) { var k = get('custom_content_' + p) ? 'custom_content_' + p : 'post_content', txt = subst(r, get(k)), lim = LIM[p]; if (p === 'twitter') txt = txt.replace(/https?:\/\/\S+/g, 'xxxxxxxxxxxxxxxxxxxxxxx'); if (lim && Array.from(txt).length > lim) { errs[k] = f(S.lim, plName(p), lim); return true; } return false; });
    var mu = get('media_urls'); if (mu && mu.split('|').some(function (u) { return u.trim() && !/^(https?:\/\/|lib:\d+$)/i.test(u.trim()); })) errs.media_urls = S.url;
    return errs;
  }
  function missVars(r) { var m = []; subst(r, r[col('post_content')], m); return m; }
  function textKey(r) { var i = col('post_content'); return i < 0 ? '' : String(r[i] || '').trim().replace(/\s+/g, ' ').toLowerCase(); }

  /* ---------- الجدول ---------- */
  function visible(E) {
    var out = [];
    rows.forEach(function (r, ri) {
      var isBad = Object.keys(E ? E[ri] : check(r)).length > 0 || !!srvErr[ri];
      if (filter === 'bad' && !isBad) return; if (filter === 'srv' && !srvErr[ri]) return;
      if (q && String(r[col('post_content')] || '').toLowerCase().indexOf(q) < 0) return;
      out.push(ri);
    });
    return out;
  }
  function render() {
    if (!head.length) return;
    dupMap = {}; rows.forEach(function (r) { var k = textKey(r); if (k) dupMap[k] = (dupMap[k] || 0) + 1; });
    var missing = ['post_content'].filter(function (n) { return col(n) < 0; });
    if (col('accounts') < 0) missing.push('accounts'); missing = missing.map(colName);
    var okN = 0, badN = 0, srvN = 0, dupN = 0, body = '', E = rows.map(check), vis = visible(E);
    rows.forEach(function (r, ri) {
      var e = E[ri], se = srvErr[ri], isBad = Object.keys(e).length > 0 || !!se, dup = dupMap[textKey(r)] > 1;
      if (isBad) badN++; else okN++; if (se) srvN++; if (dup) dupN++;
    });
    vis.slice(0, 600).forEach(function (ri) {
      var r = rows[ri], e = E[ri], se = srvErr[ri], isBad = Object.keys(e).length > 0 || !!se, dup = dupMap[textKey(r)] > 1;
      body += '<tr class="border-t border-ink-100 ' + (sel[ri] ? 'bg-brand-50/70' : isBad ? 'bg-red-50/40' : '') + '" data-r="' + ri + '">'
        + '<td class="px-1.5 py-1 align-top sticky left-0 z-[1] border-e border-ink-100 ' + (sel[ri] ? 'bg-brand-50' : isBad ? 'bg-red-50' : 'bg-white') + '"><label class="flex items-center gap-1 text-ink-500 min-h-[32px] pe-1"><input type="checkbox" class="bk-sel"' + (sel[ri] ? 'checked' : '') + ' aria-label="' + (ri + 1) + '">' + (ri + 1) + '</label></td>'
        + head.map(function (h, ci) {
          var tzc = col('tz'), er = e[h], ig = ignored[h], mv = h === 'post_content' && !er ? missVars(r) : [], warn = mv.length ? f(S.vars, mv.join(' ')) : (h === 'post_content' && dup && !er ? S.dup : /^schedule_time/.test(h) && !er && r[ci] && black(r[ci], tzc < 0 ? '' : String(r[tzc] || '').trim()) ? S.black : '');
          var extra = '';
          if (h === 'accounts') {
            extra = '<div class="flex flex-wrap gap-1 px-1 pb-1">' + accList(r[ci]).map(function (a) { var o = ACC[a]; return '<span class="inline-flex items-center gap-1 rounded-md bg-brand-50 text-brand-800 text-[10px] px-1.5 py-0.5">' + (o ? (icon(o.pf) + esc(o.name || o.user)) : uic('alert', 'w-3.5 h-3.5 inline-block align-[-2px]') + ' ' + esc(a.replace(/^[؟✗]/, ''))) + '</span>'; }).join('') + '</div>';
          }
          if (/^schedule_time/.test(h) && !er) { var tm = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/.exec(String(r[ci] || '').trim());
            if (tm) extra = '<div class="px-1.5 pb-1 text-[10px] text-ink-600 whitespace-nowrap">' + esc(new Date(+tm[1], tm[2] - 1, +tm[3], +tm[4], +tm[5]).toLocaleString(loc, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true })) + '</div>'; }
          if (h === 'media_urls') {
            var ms = mediaList(r[ci]);
            extra = '<div class="flex flex-wrap items-center gap-1 px-1 pb-1">' + ms.slice(0, 4).map(function (u) {
              var m = /^lib:(\d+)$/.exec(u), src = m ? libUrl(m[1], true) : (/^https?:\/\//i.test(u) && !/\.(mp4|mov|webm)(\?|$)/i.test(u) ? u : '');
              return src ? '<img src="' + esc(src) + '" alt="" loading="lazy" class="w-9 h-9 rounded object-cover bg-ink-100 border border-ink-200" onerror="this.replaceWith(Object.assign(document.createElement(\'span\'),{className:\'w-9 h-9 rounded bg-ink-100 grid place-items-center text-[10px]\',innerHTML:uic(\'film\',\'w-4 h-4\')}))">' : '<span class="w-9 h-9 rounded bg-ink-100 grid place-items-center text-ink-500">' + uic('film', 'w-4 h-4') + '</span>';
            }).join('') + (ms.length > 4 ? '<span class="text-[10px] text-ink-500">+' + (ms.length - 4) + '</span>' : '') +
              '<button type="button" data-lib="' + ri + '" class="h-9 px-2 rounded border border-dashed border-sky-300 text-sky-700 text-[11px] hover:bg-sky-50" title="' + esc(S.pickrow) + '" aria-label="' + esc(S.pickrow + ' ' + (ri + 1)) + '">' + uic('image', 'w-4 h-4 inline-block align-[-3px]') + ' +</button></div>';
          }
          return '<td class="px-1 py-0.5 align-top ' + (ig ? 'opacity-40' : '') + '"><div contenteditable="true" role="textbox"' + (h === 'post_content' ? ' aria-multiline="true"' : '') + (er ? ' aria-invalid="true"' : '') + ' aria-label="' + esc(colName(h) + ' ' + (ri + 1) + (er ? ': ' + er : '')) + '" dir="auto" data-c="' + ci + '" class="min-w-[6rem] max-w-[18rem] max-h-20 overflow-auto rounded px-1.5 py-1 outline-none focus:ring-2 focus:ring-brand-300 ' + ((h === 'media_urls' || h === 'accounts') && r[ci] ? 'text-[10px] text-ink-400 ' : '') + (er ? 'ring-1 ring-red-300 bg-red-50' : warn ? 'ring-1 ring-amber-300 bg-amber-50' : 'hover:bg-ink-50') + '" title="' + esc(er || warn) + '">' + esc(h === 'accounts' ? String(r[ci] || '').replace(/[؟✗]/g, '') : r[ci]) + '</div>' + extra + (er ? '<div class="text-[10px] text-red-600 px-1" dir="auto">' + esc(er) + '</div>' : warn ? '<div class="text-[10px] text-amber-700 px-1" dir="auto">' + esc(warn) + '</div>' : '') + '</td>';
        }).join('')
        + '<td class="px-1 py-1 align-top text-[10px] text-red-700 ' + (se ? 'min-w-[12rem] max-w-[16rem]' : '') + '" dir="auto">' + (se ? esc(f(S.srv, se.join(' · '))) : '') + '</td>'
        + '<td class="px-1 align-top whitespace-nowrap"><button type="button" data-pv="' + ri + '" class="w-8 h-8 inline-grid place-items-center rounded text-ink-500 hover:bg-brand-50 hover:text-brand-700" title="' + esc(S.pv) + '" aria-label="' + esc(S.pv + ' ' + (ri + 1)) + '">' + uic('eye', 'w-4 h-4') + '</button><button type="button" data-del="' + ri + '" class="w-8 h-8 inline-grid place-items-center rounded text-ink-500 hover:bg-red-50 hover:text-red-600" title="' + esc(S.del) + '" aria-label="' + esc(S.del + ' ' + (ri + 1)) + '">' + uic('x', 'w-4 h-4') + '</button></td></tr>';
    });
    var allSel = vis.length && vis.every(function (i) { return sel[i]; });
    grid.innerHTML = '<thead class="sticky top-0 bg-ink-50 z-[1]"><tr><th class="px-1.5 py-1.5 text-start text-ink-400 sticky left-0 z-[2] bg-ink-50"><input type="checkbox" id="bk-selall" ' + (allSel ? 'checked' : '') + ' aria-label="' + esc(f(S.sel, vis.length)) + '"></th>' + head.map(function (h) { return '<th scope="col" title="' + esc(h) + '" dir="auto" class="px-2 py-1.5 text-start text-[11px] whitespace-nowrap ' + (ignored[h] ? 'text-ink-400 line-through' : 'text-ink-600') + '">' + esc(colName(h)) + '</th>'; }).join('') + '<th></th><th></th></tr></thead><tbody>' + (body || '<tr><td colspan="' + (head.length + 3) + '" class="px-3 py-8 text-center text-sm text-ink-500" dir="auto">' + esc(rows.length ? S.nomatch : S.empty) + '</td></tr>') + '</tbody>';
    $('#bk-sum').innerHTML = '<span class="text-ink-700">' + esc(f(S.rows, rows.length)) + '</span> · <span class="text-lime-700">' + esc(f(S.ok, okN)) + '</span>' + (badN ? ' · <span class="text-red-600 font-medium">' + esc(f(S.bad, badN)) + '</span>' : '')
      + (dupN ? ' · <span class="text-amber-700">' + esc(f(S.dups, dupN)) + '</span>' : '')
      + (missing.length ? ' · <span class="text-red-600 font-medium">' + esc(f(S.need, missing.join(', '))) + '</span>' : '') + (rows.length > 5000 ? ' · <span class="text-red-600">' + esc(S.max) + '</span>' : '') + (dirty ? ' <span class="text-amber-700">' + esc(S.edited) + '</span>' : '');
    $('#bk-filter [data-f=srv]').classList.toggle('hidden', !srvN);
    if (vis.length > 600) $('#bk-sum').innerHTML += '<div class="text-xs text-ink-500">' + esc(f(S.first600, vis.length)) + '</div>';
    var tk = $('#bk-tt'); if (tk) tk.classList.toggle('hidden', !rows.some(function (r) { return rowPls(r).indexOf('tiktok') > -1; }));
    goHint();
    $('#bk-go').disabled = !rows.length || missing.length > 0 || rows.length > 5000 || running;
    selBar(); days(); save();
  }
  function goHint() {
    var batches;
    var nSel = Object.keys(sel).filter(function (k) { return sel[k]; }).length, nGo = nSel || rows.length; batches = Math.max(1, Math.ceil(nGo / CHUNK));
    $('#bk-go-hint').textContent = rows.length ? (nSel ? S.selOnly + ' ' : '') + f(mode() === 'create' ? S.goCreate : S.goCheck, nGo, batches) : S.empty;
  }
  function selBar() { goHint();
    var n = Object.keys(sel).length;
    $('#bk-selbar').classList.toggle('hidden', !n);
    $('#bk-seln').textContent = f(S.sel, n); $('#bk-selc').textContent = n;
  }
  function days() {
    var si = col('schedule_time'), box = $('#bk-days'), per = {}, qn = 0, nn = 0, dn = 0;
    rows.forEach(function (r) {
      if (truthy(r[col('use_queue')])) qn++; else if (truthy(r[col('publish_now')])) nn++; else if (truthy(r[col('is_draft')])) dn++;
      var v = si > -1 ? String(r[si] || '') : ''; if (/^\d{4}-\d{2}-\d{2}/.test(v)) { var k = v.slice(0, 10); per[k] = (per[k] || 0) + 1; }
    });
    var keys = Object.keys(per).sort();
    if (!keys.length && !qn && !nn && !dn) { box.classList.add('hidden'); return; }
    box.classList.remove('hidden');
    var max = Math.max.apply(null, keys.map(function (k) { return per[k]; }).concat([1]));
    var bars = keys.slice(0, 60).map(function (k) {
      var d = new Date(k + 'T00:00'), n = per[k], hgt = Math.max(8, Math.round(n / max * 48));
      return '<div class="flex flex-col items-center gap-0.5 shrink-0 w-7" title="' + esc(k + ': ' + n) + '"><span class="text-[9px] text-ink-500">' + n + '</span><div class="w-4 rounded-t ' + (n > 6 ? 'bg-amber-500' : 'bg-brand-500') + '" style="height:' + hgt + 'px"></div><span class="text-[9px] text-ink-400 leading-none">' + d.getDate() + '</span><span class="text-[8px] text-ink-400 leading-none">' + esc(d.toLocaleDateString(loc, { month: 'short' })) + '</span></div>';
    }).join('');
    var extra = [qn ? f(S.queue, qn) : '', nn ? f(S.now, nn) : '', dn ? f(S.draft, dn) : ''].filter(Boolean).join(' · ');
    box.innerHTML = '<div class="rounded-xl border border-ink-200 p-3"><div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-ink-700 mb-2">' + uic('calendar', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(S.days) + (extra ? '<span class="font-normal text-ink-500 ms-auto">' + esc(extra) + '</span>' : '') + '</div>' +
      (bars ? '<div class="flex items-end gap-1 overflow-x-auto pb-1" dir="ltr">' + bars + '</div>' : '') + '</div>';
  }
  // الوضع بيتقري من آخر اختيار فعلي للمستخدم (مش من أول نسخة في الصفحة؛ النافذة ممكن تتحمّل مرتين فوق صفحة المنشورات)
  var curMode = 'check';
  // المتصفح بيرجّع اختيار الراديو بعد الريفرش من غير حدث change: نقرأ أي نسخة مختارة على "إنشاء"
  function mode() { if (curMode === 'check') { var c = $$('input[name=mode][value=create]').some(function (x) { return x.checked; }); if (c) curMode = 'create'; } return curMode; }
  document.addEventListener('change', function (e) { var r = e.target; if (r && r.name === 'mode' && r.type === 'radio' && r.checked) { curMode = r.value === 'create' ? 'create' : 'check';
    $$('input[name=mode]').forEach(function (x) { x.checked = x.value === curMode; }); try { goHint(); } catch (e2) {} } }, true);

  /* ---------- مصادر الإدخال ---------- */
  function ferr(m) { var b = $('#bk-ferr'); b.textContent = m || ''; b.classList.toggle('hidden', !m); }
  function readFile(fl) {
    ferr(''); if (fl.size > 5 * 1048576) { file.value = ''; return ferr(S.big); }
    var rd = new FileReader();
    rd.onerror = function () { file.value = ''; ferr(S.noread); };
    rd.onload = function () {
      var u = new Uint8Array(rd.result), txt, old = false;
      if ((u[0] === 0x50 && u[1] === 0x4B) || (u[0] === 0xD0 && u[1] === 0xCF)) { file.value = ''; return ferr(S.xlsx); } // xlsx أو xls
      try {
        if ((u[0] === 0xFF && u[1] === 0xFE) || (u[0] === 0xFE && u[1] === 0xFF)) txt = new TextDecoder(u[0] === 0xFF ? 'utf-16le' : 'utf-16be').decode(u); // «نص Unicode» من Excel
        else try { txt = new TextDecoder('utf-8', { fatal: true }).decode(u); } catch (e) { txt = new TextDecoder('windows-1256').decode(u); old = true; }
      } catch (e2) { return ferr(S.noread); }
      load(parse(txt), fl.name); if (old && head.length) { notes.push(S.legacy); renderMap(); }
    };
    rd.readAsArrayBuffer(fl);
  }
  file.addEventListener('change', function () { if (file.files[0]) readFile(file.files[0]); });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('border-brand-500', 'bg-brand-50'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('border-brand-500', 'bg-brand-50'); }); });
  drop.addEventListener('drop', function (e) { var fl = e.dataTransfer.files[0]; if (fl) readFile(fl); });
  $('#bk-paste-btn').onclick = function () { $('#bk-paste').classList.remove('hidden'); $('#bk-paste-txt').focus(); };
  $('#bk-paste-x').onclick = function () { $('#bk-paste').classList.add('hidden'); };
  $('#bk-paste-go').onclick = function () { var t = $('#bk-paste-txt').value; if (!t.trim()) return; load(parse(t), 'pasted.csv'); dirty = true; render(); };
  document.addEventListener('paste', function (e) {
    if (head.length || e.target.closest('input,textarea,[contenteditable]')) return;
    var t = (e.clipboardData || window.clipboardData).getData('text'); if (!t || t.indexOf('\n') < 0) return;
    e.preventDefault(); load(parse(t), 'pasted.csv'); dirty = true; render();
  });
  function blank() {
    var d = now(); d.setDate(d.getDate() + 1); d.setHours(10, 0, 0, 0); ferr('');
    head = ['post_content', 'accounts', 'schedule_time', 'media_urls']; ignored = {}; srvErr = {}; sel = {}; notes = []; undo = [];
    rows = []; fname = 'posts.csv'; dirty = true;
    return d;
  }
  $('#bk-new').onclick = function () {
    var d = blank(); rows = [['', defaultAcc(), fmt(d), '']];
    show(); var c = $('[contenteditable]', grid); if (c) c.focus();
  };
  $('#bk-reset').onclick = function () { (rows.length ? ask(S.reset, { danger: true }) : Promise.resolve(true)).then(function (ok) { if (!ok) return; head = []; rows = []; srvErr = {}; sel = {}; undo = []; file.value = ''; resBox.innerHTML = ''; clearTimeout(saveT); clearDraft(); $('#bk-draft').classList.add('hidden'); show(); }); };
  $('#bk-add').onclick = function () { snap(); var last = rows[rows.length - 1] || []; rows.push(head.map(function (h, i) { return h === 'post_content' || h === 'media_urls' || /^custom_content_/.test(h) ? '' : (last[i] || ''); })); dirty = true; render(); var t = grid.querySelector('tbody tr:last-child [contenteditable]'); if (t) t.focus(); };
  $('#bk-dl').onclick = function () { var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + toCsv(head, rows)], { type: 'text/csv' })); a.download = fname.replace(/\.(csv|txt|tsv)$/i, '') + '-edited.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000); };
  $('#bk-undo').onclick = doUndo;
  document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey && head.length && !e.target.closest('input,textarea,[contenteditable]')) { e.preventDefault(); doUndo(); } });
  $$('#bk-filter .chip').forEach(function (b) { b.onclick = function () { $$('#bk-filter .chip').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); filter = b.dataset.f; render(); }; });
  var qT; $('#bk-q').addEventListener('input', function () { var v = this.value.trim().toLowerCase(); clearTimeout(qT); qT = setTimeout(function () { q = v; render(); }, 200); });
  $$('input[name=mode]', form).forEach(function (r) { r.addEventListener('change', render); });
  var editSnap = false;
  grid.addEventListener('focusin', function (e) { if (e.target.closest('[contenteditable]')) editSnap = false; });
  grid.addEventListener('input', function (e) { var c = e.target.closest('[contenteditable]'); if (!c) return; if (!editSnap) { snap(); editSnap = true; } var r = +c.closest('tr').dataset.r; rows[r][+c.dataset.c] = c.innerText.replace(/\n$/, ''); delete srvErr[r]; dirty = true; save(); });
  grid.addEventListener('focusout', function (e) {
    var c = e.target.closest('[contenteditable]'); if (!c) return;
    var r = +c.closest('tr').dataset.r, ci = +c.dataset.c;
    if (!rows[r]) return;
    if (/^schedule_time/.test(head[ci]) && rows[r][ci]) rows[r][ci] = fixDate(rows[r][ci]);
    if (head[ci] === 'accounts') rows[r][ci] = fixAccounts(rows[r][ci]);
    setTimeout(function () { if (!grid.contains(document.activeElement)) render(); }, 0);
  });
  function removeRows(set) {
    var nr = [], ns = {}, map = {};
    rows.forEach(function (r, i) { if (!set[i]) { map[i] = nr.length; nr.push(r); } });
    Object.keys(srvErr).forEach(function (i) { if (map[i] != null) ns[map[i]] = srvErr[i]; });
    rows = nr; srvErr = ns; sel = {};
    return map;
  }
  grid.addEventListener('click', function (e) {
    var b = e.target.closest('[data-del]'); if (b) { snap(); var o = {}; o[+b.dataset.del] = 1; removeRows(o); dirty = true; render(); return; }
    var p = e.target.closest('[data-pv]'); if (p) { preview(+p.dataset.pv); return; }
    var lb = e.target.closest('[data-lib]'); if (lb) { openLib(+lb.dataset.lib); return; }
  });
  grid.addEventListener('change', function (e) {
    if (e.target.id === 'bk-selall') { var on = e.target.checked; visible().forEach(function (i) { if (on) sel[i] = 1; else delete sel[i]; }); render(); return; }
    var c = e.target.closest('.bk-sel'); if (!c) return;
    var ri = +c.closest('tr').dataset.r; if (c.checked) sel[ri] = 1; else delete sel[ri];
    var td = c.closest('td'); td.classList.toggle('bg-brand-50', c.checked); td.classList.toggle('bg-white', !c.checked); c.closest('tr').classList.toggle('bg-brand-50/70', c.checked); selBar();
  });
  $('#bk-sel-x').onclick = function () { sel = {}; render(); };
  $('#bk-sel-del').onclick = function () { snap(); removeRows(sel); dirty = true; render(); };
  $('#bk-sel-dup').onclick = function () { snap(); var add = Object.keys(sel).map(Number).sort(function (a, b) { return a - b; }).map(function (i) { return rows[i].slice(); }); rows = rows.concat(add); sel = {}; dirty = true; render(); };

  /* ---------- الأدوات السريعة ---------- */
  function ensure(k) { var i = col(k); if (i > -1) return i; head.push(k); rows.forEach(function (r) { r.push(''); }); return head.length - 1; }
  function flash(btn, msg) { var o = btn.textContent; btn.textContent = msg; setTimeout(function () { btn.textContent = o; }, 1600); }
  function scope() { var s = $('input[name=bk-scope]:checked'); return s ? s.value : 'all'; }
  function targets(ci) {
    var sc = scope(), out = [];
    if (sc === 'sel' && !Object.keys(sel).length) { say(S.nosel); return null; }
    rows.forEach(function (r, i) { if (sc === 'sel' && !sel[i]) return; if (sc === 'empty' && String(r[ci] || '').trim()) return; out.push(i); });
    return out;
  }
  var accApply = $('#bk-acc-apply');
  if (accApply) {
    $('#bk-acc-all').onclick = function () { var bx = $$('#bk-acc-pick input'), on = bx.some(function (x) { return !x.checked; }); bx.forEach(function (x) { x.checked = on; }); };
    accApply.onclick = function () {
      var v = $$('#bk-acc-pick input:checked').map(function (x) { return x.value; }); if (!v.length) return say(S.accPick);
      var t = targets(col('accounts')); if (!t) return; snap(); var ai = ensure('accounts');
      // المنصة بتتاخد من الحساب نفسه على السيرفر، فمش بنعمل عمود platforms خالص
      t.forEach(function (ri) { rows[ri][ai] = v.join('|'); });
      dirty = true; render(); flash(this, f(S.applied, t.length));
    };
  }
  var spStart = $('#bk-sp-start'), spMode = 'gap';
  (function () { var d = now(); d.setDate(d.getDate() + 1); d.setHours(10, 0, 0, 0); spStart.value = fmt(d).replace(' ', 'T'); })();
  var bestTxt = (X.best || []).map(function (b) { var d = new Date(2024, 0, 7 + b.dow); return d.toLocaleDateString(loc, { weekday: 'short' }) + ' ' + pad(b.hour) + ':00'; }).join(X.rtl ? '، ' : ', ');
  $$('.bk-spm').forEach(function (b) {
    b.onclick = function () {
      if (b.disabled) return; spMode = b.dataset.m;
      $$('.bk-spm').forEach(function (x) { var on = x === b; x.setAttribute('aria-pressed', on); x.classList.toggle('bg-ink-900', on); x.classList.toggle('text-white', on); x.classList.toggle('text-ink-600', !on); });
      $$('.bk-gap').forEach(function (x) { x.classList.toggle('hidden', spMode !== 'gap'); });
      $$('.bk-q').forEach(function (x) { x.classList.toggle('hidden', spMode !== 'queue'); });
      spStart.closest('.flex').classList.toggle('hidden', spMode === 'queue');
      $('#bk-sp-days').classList.toggle('hidden', spMode === 'queue');
      $('#bk-best-txt').classList.toggle('hidden', spMode !== 'best'); $('#bk-best-txt').textContent = f(S.bestt, bestTxt);
    };
  });
  var spRnd = false;
  $$('.bk-rnd').forEach(function (b) { b.onclick = function () { spRnd = b.dataset.r === '1';
    $$('.bk-rnd').forEach(function (x) { var on = x === b; x.setAttribute('aria-pressed', on); x.classList.toggle('bg-ink-900', on); x.classList.toggle('text-white', on); x.classList.toggle('text-ink-600', !on); });
    $$('.bk-rnd-on').forEach(function (x) { x.classList.toggle('hidden', !spRnd); }); spPv(); }; });
  function spPv() { var pv = $('#bk-sp-pv'); if (!pv) return; if (spMode !== 'gap' || !spStart.value) { pv.textContent = ''; return; }
    var sl = slotsFrom(new Date(spStart.value), 4);
    pv.textContent = sl.length ? f(S.eg, sl.map(function (d) { return d.toLocaleString(loc, { weekday: 'short', day: 'numeric', month: 'numeric', hour: '2-digit', minute: '2-digit' }); }).join(X.rtl ? '  ←  ' : '  →  ') + ' …') : ''; }
  ['#bk-sp-start', '#bk-sp-n', '#bk-sp-n2', '#bk-sp-u', '#bk-sp-from', '#bk-sp-to'].forEach(function (q) { var el = $(q); if (el) { el.addEventListener('input', spPv); el.addEventListener('change', spPv); } });
  $$('#bk-sp-days input').forEach(function (x) { x.addEventListener('change', spPv); });
  $$('.bk-spm').forEach(function (b) { b.addEventListener('click', function () { setTimeout(spPv, 0); }); });
  setTimeout(spPv, 0);
  function slotsFrom(start, count) {
    var allowed = $$('#bk-sp-days input:checked').map(function (x) { return +x.value; }), out = [], t = new Date(start);
    if (!allowed.length) return out;
    if (spMode === 'best') {
      var best = (X.best || []).slice().sort(function (a, b) { return a.hour - b.hour; });
      for (var d = 0; d < 730 && out.length < count; d++) {
        var day = new Date(start); day.setHours(0, 0, 0, 0); day.setDate(day.getDate() + d);
        if (allowed.indexOf(day.getDay()) < 0) continue;
        best.forEach(function (b) { if (b.dow !== day.getDay() || out.length >= count) return; var c = new Date(day); c.setHours(b.hour, 0, 0, 0); if (c >= start) out.push(c); });
      }
      return out;
    }
    var n = Math.max(1, +$('#bk-sp-n').value || 1), n2 = Math.max(n, +$('#bk-sp-n2').value || n), unit = $('#bk-sp-u').value, from = +$('#bk-sp-from').value, to = +$('#bk-sp-to').value;
    if (to <= from) to = 24;
    var ok = function (x) { return allowed.indexOf(x.getDay()) > -1 && x.getHours() >= from && x.getHours() < to; };
    var fit = function (x) { for (var g = 0; g < 800 && !ok(x); g++) { if (x.getHours() < from) x.setHours(from, 0, 0, 0); else { x.setDate(x.getDate() + 1); x.setHours(from, 0, 0, 0); } } return x; };
    var mins = { m: 1, h: 60, d: 1440, w: 10080 }[unit] || 1440;
    while (out.length < count) { fit(t); out.push(new Date(t)); var g = spRnd ? n + Math.random() * (n2 - n) : n; t = new Date(t.getTime() + Math.max(1, Math.round(g * mins)) * 60000); }
    return out;
  }
  $('#bk-sp-apply').onclick = function () {
    var btn = this;
    if (spMode === 'queue') {
      var qt = targets(col('schedule_time')); if (!qt) return;
      qt = qt.filter(function (ri) { var r = rows[ri]; return !(truthy(r[col('publish_now')]) || truthy(r[col('is_draft')])); });
      if (!qt.length) return;
      btn.disabled = true; var o = btn.textContent; btn.textContent = S.qWait;
      jget(X.qslots + '&queue=' + encodeURIComponent($('#bk-q-sel').value) + '&count=' + qt.length).then(function (j) {
        btn.disabled = false; btn.textContent = o;
        if (!j.ok) return say(j.error);
        if (j.times.length < qt.length) return say(f(S.nofit, qt.length));
        snap(); var qi = ensure('schedule_time'), ui = col('use_queue');
        qt.forEach(function (ri, k) { rows[ri][qi] = j.times[k]; if (ui > -1) rows[ri][ui] = ''; });
        notes = notes.concat([f(S.qDone, qt.length, j.name)]); dirty = true; renderMap(); render(); flash(btn, f(S.applied, qt.length));
      }).catch(function () { btn.disabled = false; btn.textContent = o; say(S.net); });
      return;
    }
    if (!spStart.value) return say(S.spstart);
    var t = targets(col('schedule_time')); if (!t) return;
    t = t.filter(function (ri) { var r = rows[ri]; return !(truthy(r[col('use_queue')]) || truthy(r[col('publish_now')]) || truthy(r[col('is_draft')])); });
    var sl = slotsFrom(new Date(spStart.value), t.length);
    if (sl.length < t.length) return say(f(S.nofit, t.length));
    snap(); var i = ensure('schedule_time');
    t.forEach(function (ri, k) { rows[ri][i] = fmt(sl[k]); });
    dirty = true; render(); flash(this, f(S.applied, t.length));
  };

  /* ---------- تنويع الصياغة ---------- */
  (function () {
    if (!$('#bk-vary-box')) return;
    function sym() { return $('#bk-v-set').value.replace(/\s+/g, '') || '.-'; }
    function sfx(used) {
      var P = sym(), a = Math.max(1, +$('#bk-v-min').value || 4), b = Math.max(a, +$('#bk-v-max').value || a), x = '';
      for (var t = 0; t < 60; t++) { x = ''; var n = a + Math.floor(Math.random() * (b - a + 1)); for (var q = 0; q < n; q++) x += P.charAt(Math.floor(Math.random() * P.length)); if (!used || !used[x]) break; }
      if (used) used[x] = 1; return x;
    }
    function rx(z) { return z.replace(/[-\/\\^$*+?.()|[\]{}]/g, '\\$&'); }
    function strip(tx) { var c = '[' + rx(sym()) + ']{1,30}'; return String(tx || '').replace(new RegExp('\\s+' + c + '\\s*$'), '').replace(new RegExp('^' + c + ' '), ''); }
    function add(tx, x) { tx = strip(tx).replace(/\s+$/, ''); var p = $('#bk-v-pos').value; return p === 'start' ? x + ' ' + tx : (p === 'tail' ? tx + ' ' + x : tx + '\n\n' + x); }
    function pv() {
      var ci = col('post_content'), ex = ci > -1 && rows[0] ? String(rows[0][ci] || '') : S.ptext;
      ex = strip(ex); if (ex.length > 90) ex = ex.slice(0, 90) + '…'; $('#bk-v-pv').textContent = add(ex, sfx());
    }
    ['#bk-v-set', '#bk-v-min', '#bk-v-max', '#bk-v-pos'].forEach(function (q) { $(q).addEventListener('input', pv); $(q).addEventListener('change', pv); });
    $('#bk-v-shuf').onclick = pv; setTimeout(pv, 0);
    function run(fn, btn) {
      var ci = col('post_content'); if (ci < 0) return say(S.nocol);
      snap(); var t = targets(ci); if (!t) return undo.pop(); var used = {};
      t.forEach(function (ri) { rows[ri][ci] = fn(rows[ri][ci], used); }); dirty = true; render(); flash(btn, f(S.applied, t.length)); pv();
    }
    $('#bk-v-apply').onclick = function () { run(function (tx, u) { return tx ? add(tx, sfx(u)) : tx; }, this); };
    $('#bk-v-undo').onclick = function () { run(function (tx) { return strip(tx); }, this); };
  })();

  /* ---------- الذكاء الاصطناعي ---------- */
  var ai = $('#bk-ai');
  var backTo = null;
  function openM(m) { if (m.classList.contains('hidden')) backTo = document.activeElement; m.classList.remove('hidden'); m.setAttribute('aria-hidden', 'false'); var b = $('[data-close]:not(.absolute)', m); if (b) b.focus(); }
  function closeM(m) { m.classList.add('hidden'); m.setAttribute('aria-hidden', 'true'); if (backTo && document.contains(backTo)) backTo.focus(); backTo = null; }
  document.addEventListener('keydown', function (e) { // التنقل يبقى داخل النافذة المفتوحة
    if (e.key !== 'Tab') return; var m = [ai, $('#bk-pv'), $('#bk-lib'), $('#bk-cap')].filter(function (x) { return x && !x.classList.contains('hidden'); })[0]; if (!m) return;
    var l = $$('button,input,select,textarea,a[href]', m).filter(function (x) { return !x.disabled && x.offsetParent; }); if (!l.length) return;
    if (e.shiftKey && document.activeElement === l[0]) { e.preventDefault(); l[l.length - 1].focus(); } else if (!e.shiftKey && document.activeElement === l[l.length - 1]) { e.preventDefault(); l[0].focus(); }
  });
  $$('#bk-ai [data-close], #bk-pv [data-close], #bk-lib [data-close], #bk-cap [data-close]').forEach(function (x) { x.onclick = function () { closeM(x.closest('.fixed')); }; });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') [ai, $('#bk-pv'), $('#bk-lib'), $('#bk-cap')].forEach(function (m) { if (m && !m.classList.contains('hidden')) closeM(m); }); });
  function openAi() { $('#bk-ai-msg').textContent = ''; openM(ai); $('#bk-ai-topic').focus(); }
  if ($('#bk-ai-btn')) $('#bk-ai-btn').onclick = openAi;
  if ($('#bk-ai-add')) $('#bk-ai-add').onclick = openAi;
  if ($('#bk-ai-go')) $('#bk-ai-go').onclick = function () {
    var topic = $('#bk-ai-topic').value.trim(), msg = $('#bk-ai-msg'), btn = this;
    if (!topic) { msg.className = 'text-xs text-red-600'; msg.textContent = S.aitopic; return; }
    btn.disabled = true; msg.className = 'text-xs text-violet-700 animate-pulse'; msg.textContent = S.aiwait;
    var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', 'gen'); fd.append('topic', topic);
    fd.append('count', ($('input[name=bk-ai-n]:checked') || {}).value || 10); fd.append('tone', $('#bk-ai-tone').value); fd.append('lang', $('#bk-ai-lang').value);
    if ($('#bk-ai-emoji').checked) fd.append('emoji', '1'); if ($('#bk-ai-tags').checked) fd.append('tags', '1');
    jget(X.url, { method: 'POST', body: fd }).then(function (j) {
      btn.disabled = false;
      if (!j.ok) { msg.className = 'text-xs text-red-600'; msg.textContent = j.error; return; }
      var start = null;
      if (!head.length) { start = blank(); fname = 'ai-posts.csv'; } else snap();
      var ci = ensure('post_content'), pi = ensure('accounts'), plv = defaultAcc();
      var base = rows.length;
      j.posts.forEach(function (p) { var r = head.map(function () { return ''; }); r[ci] = p; r[pi] = plv; rows.push(r); });
      sel = {}; for (var k = base; k < rows.length; k++) sel[k] = 1; // المنشورات الجديدة متحددة عشان توزّع مواعيدها على طول
      var sc = $('input[name=bk-scope][value=sel]'); if (sc) sc.checked = true;
      notes = notes.concat([f(S.aidone, j.posts.length)]); dirty = true;
      closeM(ai); show(); $('#bk-tools').open = true; $('#bk-tools').scrollIntoView({ behavior: 'smooth', block: 'center' });
    }).catch(function () { btn.disabled = false; msg.className = 'text-xs text-red-600'; msg.textContent = S.net; });
  };

  /* ---------- مكتبة الوسائط ---------- */
  var L = { row: null, kind: 'image', folder: '', q: '', off: 0, items: [], pick: [], last: -1, foldersLoaded: false };
  var libBox = $('#bk-lib'), libGrid = $('#bk-lib-grid');
  function openLib(row) {
    L.row = row == null ? null : row; L.pick = [];
    if (row != null) { mediaList(rows[row][col('media_urls')]).forEach(function (u) { var m = /^lib:(\d+)$/.exec(u); if (m) L.pick.push(+m[1]); }); }
    $$('#bk-lib-acts [data-a]').forEach(function (b) { var a = b.dataset.a; b.classList.toggle('hidden', row != null ? a !== 'row' : (a === 'row' || (!head.length && a !== 'new'))); });
    openM(libBox); loadLib(true);
  }
  function loadLib(reset) {
    if (reset) { L.off = 0; L.items = []; libGrid.innerHTML = '<div class="col-span-full text-center text-xs text-ink-400 py-10 animate-pulse">…</div>'; }
    var qs = L.folder !== '' ? '&loc=folder&f=' + encodeURIComponent(L.folder) : '&loc=' + L.kind;
    jget(X.media.list + qs + '&q=' + encodeURIComponent(L.q) + '&offset=' + L.off + '&limit=80').then(function (j) {
      if (!j.ok) { libGrid.textContent = ''; $('#bk-lib-msg').textContent = j.error || S.net; return; }
      if (j.folders && !L.foldersLoaded) { L.foldersLoaded = true; var fs = $('#bk-lib-folder'); Object.keys(j.folders).forEach(function (f) { if (f === '') return; var o = document.createElement('option'); o.value = f; o.textContent = f + ' (' + j.folders[f] + ')'; fs.appendChild(o); }); }
      var add = (j.items || []).filter(function (it) { return L.folder === '' || it.kind === L.kind; });
      L.items = L.items.concat(add); L.off += (j.items || []).length;
      L.items.forEach(function (it) { lib[it.id] = { name: it.name, desc: it.desc || '', kind: it.kind }; });
      drawLib(); $('#bk-lib-more').classList.toggle('hidden', L.off >= (j.total || 0));
    }).catch(function () { if (reset) libGrid.textContent = ''; $('#bk-lib-msg').textContent = S.net; });
  }
  function drawLib() {
    $('#bk-lib-empty').classList.toggle('hidden', L.items.length > 0);
    libGrid.innerHTML = L.items.map(function (it, i) {
      var k = L.pick.indexOf(it.id), on = k > -1;
      return '<button type="button" class="bk-li relative aspect-square rounded-xl overflow-hidden border-2 ' + (on ? 'border-sky-500 ring-2 ring-sky-200' : 'border-transparent hover:border-ink-300') + ' bg-ink-100" data-i="' + i + '" title="' + esc(it.name + (it.desc ? ' - ' + it.desc : '')) + '" aria-pressed="' + on + '">' +
        (it.kind === 'image' ? '<img src="' + esc(it.thumb) + '" alt="" loading="lazy" class="w-full h-full object-cover">' : '<span class="absolute inset-0 grid place-items-center text-2xl">' + uic('film', 'w-4 h-4 inline-block align-[-3px]') + '</span>') +
        (on ? '<span class="absolute top-1 start-1 w-6 h-6 rounded-full bg-sky-600 text-white text-[11px] font-bold grid place-items-center">' + (k + 1) + '</span>' : '') +
        '<span class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/60 to-transparent text-white text-[10px] px-1.5 py-1 truncate text-start">' + esc(it.name) + '</span></button>';
    }).join('');
    $('#bk-lib-n').textContent = L.pick.length;
  }
  libGrid.addEventListener('click', function (e) {
    var b = e.target.closest('.bk-li'); if (!b) return;
    var i = +b.dataset.i, id = L.items[i].id;
    if (e.shiftKey && L.last > -1) { var a = Math.min(L.last, i), z = Math.max(L.last, i); for (var k = a; k <= z; k++) if (L.pick.indexOf(L.items[k].id) < 0) L.pick.push(L.items[k].id); }
    else { var p = L.pick.indexOf(id); if (p > -1) L.pick.splice(p, 1); else L.pick.push(id); }
    L.last = i; drawLib();
  });
  $$('#bk-lib-kind button').forEach(function (b) { b.onclick = function () { L.kind = b.dataset.k; $$('#bk-lib-kind button').forEach(function (x) { var on = x === b; x.setAttribute('aria-pressed', on); x.classList.toggle('bg-ink-900', on); x.classList.toggle('text-white', on); x.classList.toggle('text-ink-600', !on); }); loadLib(true); }; });
  $('#bk-lib-folder').onchange = function () { L.folder = this.value; loadLib(true); };
  var lqT; $('#bk-lib-q').addEventListener('input', function () { var v = this.value.trim(); clearTimeout(lqT); lqT = setTimeout(function () { L.q = v; loadLib(true); }, 300); });
  $('#bk-lib-more button').onclick = function () { loadLib(false); };
  $('#bk-lib-all').onclick = function () { var all = L.items.every(function (it) { return L.pick.indexOf(it.id) > -1; }); L.pick = all ? [] : L.items.map(function (it) { return it.id; }); drawLib(); };
  function upload(files) {
    files = Array.prototype.slice.call(files || []).filter(function (f) { return /^(image|video)\//.test(f.type); }); if (!files.length || !X.media.canUp) return;
    var msg = $('#bk-lib-msg'), done = 0, bad = [], newIds = [], i = 0;
    msg.textContent = f(S.libup, files.length);
    (function nextUp() {
      if (i >= files.length) { msg.textContent = f(S.libdone, done) + (bad.length ? ' · ' + bad.join(' · ') : ''); L.pick = L.pick.concat(newIds.filter(function (x) { return L.pick.indexOf(x) < 0; })); loadLib(true); return; }
      var part = files.slice(i, i + 5); i += 5; // 5 في المرة
      var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('action', 'upload'); fd.append('folder', L.folder || '');
      part.forEach(function (fl) { fd.append('files[]', fl); });
      jget(X.media.post, { method: 'POST', body: fd }).then(function (j) {
        (j.items || []).forEach(function (it) { newIds.push(it.id); lib[it.id] = { name: it.name, desc: it.desc || '', kind: it.kind }; done++; });
        if (j.errors && j.errors.length) bad = bad.concat(j.errors); else if (j.ok === false) bad.push(j.error || S.net);
        msg.textContent = f(S.libup, files.length - done) ; nextUp();
      }).catch(function () { bad.push(S.net); nextUp(); });
    })();
  }
  if ($('#bk-lib-up')) $('#bk-lib-up').onchange = function () { upload(this.files); this.value = ''; };
  var dz = $('#bk-lib-dz'), dzBox = $('#bk-lib-drop');
  dzBox.addEventListener('dragover', function (e) { if (!X.media.canUp) return; e.preventDefault(); dz.classList.remove('hidden'); });
  dzBox.addEventListener('dragleave', function (e) { if (!dzBox.contains(e.relatedTarget)) dz.classList.add('hidden'); });
  dzBox.addEventListener('drop', function (e) { e.preventDefault(); dz.classList.add('hidden'); upload(e.dataTransfer.files); });
  // الحسابات المختارة في الأدوات، أو الحساب الوحيد. غير ذلك يبقى فارغًا: لا نختار حسابات نيابة عن المستخدم
  function defaultAcc() { return $$('#bk-acc-pick input:checked').map(function (x) { return x.value; }).join('|') || ((X.accounts || []).length === 1 ? X.accounts[0].id : ''); }
  $('#bk-lib-acts').addEventListener('click', function (e) {
    var b = e.target.closest('[data-a]'); if (!b) return;
    if (!L.pick.length) return say(S.libpick);
    var a = b.dataset.a, toks = L.pick.map(function (id) { return 'lib:' + id; });
    if (a === 'row') { snap(); var ci = ensure('media_urls'); rows[L.row][ci] = toks.join('|'); }
    else if (a === 'new') {
      if (!head.length) { blank(); fname = 'media-posts.csv'; } else snap();
      var c1 = ensure('post_content'), c2 = ensure('accounts'), c3 = ensure('media_urls'), pl = defaultAcc(), base = rows.length;
      toks.forEach(function (t) { var r = head.map(function () { return ''; }); r[c2] = pl; r[c3] = t; rows.push(r); });
      sel = {}; for (var k = base; k < rows.length; k++) sel[k] = 1;
      var sc = $('input[name=bk-scope][value=sel]'); if (sc) sc.checked = true;
      notes = notes.concat([f(S.libnew, toks.length)]);
    } else {
      var t = targets(col('media_urls')); if (!t) return; snap(); var ci2 = ensure('media_urls');
      if (a === 'spread') { t.forEach(function (ri, k) { rows[ri][ci2] = toks[k % toks.length]; }); notes = notes.concat([f(S.libspread, t.length)].concat(toks.length < t.length ? [S.libcycle] : [])); }
      else { t.forEach(function (ri) { rows[ri][ci2] = toks.join('|'); }); notes = notes.concat([f(S.libsame, t.length)]); }
    }
    dirty = true; closeM(libBox); show();
    if (a === 'new') { $('#bk-tools').open = true; $('#bk-tools').scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  });
  window.bkAddCards = function (items, withText) { // بطاقات نصية: كل صورة في منشور
    if (!items.length) return;
    if (!head.length) { blank(); fname = 'text-cards.csv'; } else snap();
    var c1 = ensure('post_content'), c2 = ensure('accounts'), c3 = ensure('media_urls'), pl = defaultAcc(), base = rows.length;
    items.forEach(function (it) { lib[it.id] = { name: it.name || '', desc: '', kind: 'image' }; var r = head.map(function () { return ''; }); r[c1] = withText ? it.text : ''; r[c2] = pl; r[c3] = 'lib:' + it.id; rows.push(r); });
    sel = {}; for (var k = base; k < rows.length; k++) sel[k] = 1;
    var sc = $('input[name=bk-scope][value=sel]'); if (sc) sc.checked = true;
    notes = notes.concat([f(S.libnew, items.length)]);
    dirty = true; show(); $('#bk-tools').open = true; $('#bk-tools').scrollIntoView({ behavior: 'smooth', block: 'center' });
  };
  $('#bk-lib-start').onclick = function () { openLib(null); };
  $('#bk-lib-add').onclick = function () { openLib(null); };

  /* ---------- نص لكل سطر فاضي (ذكاء اصطناعي على دفعات) ---------- */
  var cap = $('#bk-cap');
  function emptyRows() { var ci = col('post_content'); return rows.map(function (r, i) { return i; }).filter(function (i) { return ci < 0 || !String(rows[i][ci] || '').trim(); }); }
  function hintFor(r) {
    var parts = [], mi = col('media_urls');
    mediaList(mi > -1 ? r[mi] : '').forEach(function (u) { var m = /^lib:(\d+)$/.exec(u); if (m && lib[m[1]]) parts.push(lib[m[1]].desc || lib[m[1]].name.replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ')); });
    ['title', 'tags'].forEach(function (k) { var i = col(k); if (i > -1 && r[i]) parts.push(r[i]); });
    return parts.join(' - ') || '-';
  }
  function imgOf(r) {
    var mi = col('media_urls'), out = {};
    mediaList(mi > -1 ? r[mi] : '').some(function (u) {
      var m = /^lib:(\d+)$/.exec(u);
      if (m && (!lib[m[1]] || lib[m[1]].kind !== 'video')) { out.lib = +m[1]; return true; }
      if (/^https:\/\/\S+\.(jpe?g|png|webp|gif)(\?\S*)?$/i.test(u)) { out.url = u; return true; }
      return false;
    });
    return out;
  }
  if ($('#bk-cap-btn')) $('#bk-cap-btn').onclick = function () {
    var er = emptyRows(), n = er.length, withImg = er.filter(function (i) { var o = imgOf(rows[i]); return o.lib || o.url; }).length;
    $('#bk-cap-info').textContent = n ? f(S.capinfo, n) : S.capnone; $('#bk-cap-go').disabled = !n;
    $('#bk-cap-vis').checked = withImg > 0; $('#bk-cap-vis').disabled = !withImg;
    $('#bk-cap-vis-t').textContent = withImg ? f(S.visinfo, withImg) : S.visnone;
    $('#bk-cap-vis-l').classList.toggle('opacity-60', !withImg);
    $('#bk-cap-msg').textContent = ''; $('#bk-cap-prog').classList.add('hidden'); openM(cap);
  };
  if ($('#bk-cap-go')) $('#bk-cap-go').onclick = function () {
    var idx = emptyRows(), btn = this, msg = $('#bk-cap-msg'), bar = $('#bk-cap-bar'), done = 0, k = 0, vis = $('#bk-cap-vis').checked && !$('#bk-cap-vis').disabled, per = vis ? 5 : 20, saw = 0;
    if (!idx.length) return;
    snap(); var ci = ensure('post_content'); btn.disabled = true; $('#bk-cap-prog').classList.remove('hidden');
    (function next() {
      if (k >= idx.length) { btn.disabled = false; msg.className = 'text-xs text-lime-700'; var dm = f(S.capdone, done) + (saw ? ' · ' + f(S.saw, saw) : ''); msg.textContent = dm; notes = notes.concat([dm]); dirty = true; renderMap(); render(); setTimeout(function () { closeM(cap); }, 700); return; }
      var part = idx.slice(k, k + per);
      msg.className = 'text-xs text-violet-700 animate-pulse'; msg.textContent = f(S.capwait, Math.min(k + part.length, idx.length), idx.length);
      var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('ajax', 'caption'); fd.append('lang', $('#bk-cap-lang').value); fd.append('brief', $('#bk-cap-brief').value);
      if (vis) fd.append('vision', '1');
      fd.append('items', JSON.stringify(part.map(function (ri) { var o = vis ? imgOf(rows[ri]) : {}; return { i: ri, hint: hintFor(rows[ri]), lib: o.lib || 0, url: o.url || '' }; })));
      jget(X.url, { method: 'POST', body: fd }).then(function (j) {
        if (!j.ok) throw new Error(j.error || 'error');
        saw += +j.saw || 0;
        j.posts.forEach(function (p) { if (rows[p.i] && !String(rows[p.i][ci] || '').trim()) { rows[p.i][ci] = p.text; done++; } });
        k += part.length; bar.style.width = Math.round(k / idx.length * 100) + '%'; render(); next();
      }).catch(function (err) { btn.disabled = false; msg.className = 'text-xs text-red-600'; msg.textContent = err instanceof TypeError ? S.net : err.message; render(); });
    })();
  };

  /* ---------- المعاينة ---------- */
  var pvi = 0;
  function preview(ri) {
    pvi = ri; var r = rows[ri]; if (!r) return;
    var get = function (n) { var i = col(n); return i < 0 ? '' : String(r[i] || '').trim(); };
    var pls = rowPls(r), media = mediaList(get('media_urls'))[0] || '';
    var lm = /^lib:(\d+)$/.exec(media); if (lm) media = (lib[lm[1]] && lib[lm[1]].kind === 'video') ? libUrl(lm[1]) + '#.mp4' : libUrl(lm[1]);
    var when = truthy(get('publish_now')) ? S.nowL : truthy(get('use_queue')) ? S.queueL : truthy(get('is_draft')) ? S.draftL : get('schedule_time');
    var ic = function (p) { var d = X.icons[p]; return d ? '<svg viewBox="0 0 24 24" class="w-4 h-4" fill="' + esc(d[0]) + '" aria-hidden="true"><path d="' + esc(d[1]) + '"/></svg>' : ''; };
    var txt = subst(r, (pls[0] && get('custom_content_' + pls[0])) || get('post_content'));
    $('#bk-pv-body').innerHTML = '<div class="p-4 flex items-center gap-3"><div class="w-10 h-10 rounded-full bg-gradient-to-br from-brand-500 to-cyan-500 text-white grid place-items-center font-bold">' + esc((X.brand || '?').charAt(0)) + '</div><div class="min-w-0"><div class="font-semibold text-ink-900 truncate">' + esc(X.brand) + '</div><div class="text-xs text-ink-500" dir="auto">' + esc(when || '-') + '</div></div><div class="ms-auto flex gap-1">' + pls.map(ic).join('') + '</div></div>' +
      '<div class="px-4 pb-3 text-sm text-ink-900 whitespace-pre-wrap break-words max-h-72 overflow-auto" dir="auto">' + esc(txt).replace(/(#[\p{L}\p{N}_]+)/gu, '<span class="text-brand-700">$1</span>') + '</div>' +
      (media ? (/\.(mp4|mov|webm)(\?|$)/i.test(media) ? '<video src="' + esc(media) + '" class="w-full max-h-72 bg-black" controls></video>' : '<img src="' + esc(media) + '" alt="" class="w-full max-h-72 object-cover bg-ink-100" onerror="this.style.display=\'none\'">') : '');
    $('#bk-pv-n').textContent = f(S.pvof, ri + 1, rows.length);
    openM($('#bk-pv'));
  }
  $('#bk-pv-prev').onclick = function () { if (pvi > 0) preview(pvi - 1); };
  $('#bk-pv-next').onclick = function () { if (pvi < rows.length - 1) preview(pvi + 1); };

  /* ---------- الرفع على دفعات ---------- */
  window.addEventListener('beforeunload', function (e) { if (running) { e.preventDefault(); e.returnValue = ''; } });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (running) return;
    if (!rows.length) return say(S.pick);
    var m = mode(), pick = Object.keys(sel).filter(function (k) { return sel[k]; }), part = rows.filter(function (r, i) { return !pick.length || sel[i]; });
    if (m !== 'create') return run(m);
    if (part.some(function (r) { return rowPls(r).indexOf('tiktok') > -1 && !truthy(r[col('is_draft')]); }) && !$('#bk-tt-ok').checked) { $('#bk-tt').scrollIntoView({ block: 'center' }); return say(S.ttneed); }
    var acc = {}, nowN = 0; part.forEach(function (r) { accList(r[col('accounts')]).forEach(function (a) { if (ACC[a]) acc[a] = 1; }); if (truthy(r[col('publish_now')])) nowN++; });
    var nm = Object.keys(acc).map(function (a) { return (ACC[a].name || ACC[a].user) + ' (' + plName(ACC[a].pf) + ')'; }), more = nm.length - 6;
    ask((X.approval ? f(S.confirmAp, part.length) : f(S.confirm, part.length, nowN)) + '\n' + f(S.confirmOn, nm.slice(0, 6).join(X.rtl ? '، ' : ', ') + (more > 0 ? ' +' + more : '')), { danger: false }).then(function (ok) { if (ok && !running) run(m); });
  });
  function run(m) {
    var sendCols = []; head.forEach(function (h, i) { if (!ignored[h] && (KNOWN.indexOf(h) > -1 || /^(custom_content|schedule_time)_[a-z]+$/.test(h))) sendCols.push(i); });
    var ci = col('post_content'), only = Object.keys(sel).filter(function (k) { return sel[k]; }).map(Number).filter(function (i) { return i < rows.length; }).sort(function (a, b) { return a - b; }); // إن حُددت أسطر تُرسل وحدها
    function split(l) { var c = []; for (var o = 0; o < l.length; o += CHUNK) c.push(l.slice(o, o + CHUNK)); return c; }
    var chunks = split(only.length ? only : rows.map(function (_, i) { return i; }));
    var agg = { total: 0, valid: 0, invalid: 0, groups: {} }, okRows = [], rtry = {}, k = 0, tries = 0, okN = 0, badN = 0;
    var paused = false, stopped = false, busy = false, done = false, timer = null; // طلب واحد ومؤقت واحد في أي لحظة
    var go = $('#bk-go'), bar = $('#bk-prog-bar'), pt = $('#bk-prog-t'), pauseBtn = $('#bk-pause'), stopBtn = $('#bk-stop'), feed = $('#bk-feed'), fok = $('#bk-fok'), fbad = $('#bk-fbad');
    srvErr = {}; running = true; wrap.inert = true; // تعديل الجدول أثناء الرفع يخلط أرقام الأسطر
    go.disabled = true; $$('input[name=mode]', form).forEach(function (x) { x.disabled = true; }); $('#bk-prog').classList.remove('hidden'); resBox.innerHTML = ''; step(3);
    feed.innerHTML = ''; feed.classList.remove('hidden'); fok.textContent = '0'; fbad.textContent = '0';
    pauseBtn.disabled = false; stopBtn.disabled = false; pauseBtn.textContent = S.pause;
    pauseBtn.onclick = function () { if (stopped || done) return; paused = !paused; pauseBtn.textContent = paused ? S.resume : S.pause; if (paused) { clearTimeout(timer); timer = null; pt.textContent = S.paused; tell(S.paused); } else if (!busy) next(); };
    stopBtn.onclick = function () { if (stopped || done) return; stopped = true; stopBtn.disabled = true; clearTimeout(timer); if (!busy) finish(f(S.userstop, k)); }; // الدفعة الجارية تُكمل ثم نقف
    function tell(tx) { $('#bk-prog-say').textContent = tx; } // العدّاد يتغير كل ثانية، فلا يقرأه قارئ الشاشة
    function pct(n) { bar.style.width = n + '%'; $('#bk-prog-p').textContent = n + '%'; $('#bk-prog-pb').setAttribute('aria-valuenow', n); }
    function wait(sec, label) { (function tick() { if (stopped || paused) return; pt.textContent = label(sec); if (sec-- <= 0) return next(); timer = setTimeout(tick, 1000); })(); }
    function feedRow(gi, ok, reason) {
      var li = document.createElement('li'), txt = ci > -1 && rows[gi] ? String(rows[gi][ci] || '').replace(/\s+/g, ' ').trim().slice(0, 70) : '';
      li.className = 'flex items-start gap-1.5 ' + (ok ? 'text-lime-700' : 'text-red-600');
      li.innerHTML = '<span class="shrink-0">' + (ok ? '✓' : '✗') + '</span><b class="shrink-0">#' + (gi + 1) + '</b><span class="text-ink-500 truncate flex-1" dir="auto">' + esc(txt) + '</span>' + (reason ? '<span class="' + (ok ? 'text-ink-500' : '') + '">' + esc(reason) + '</span>' : '');
      feed.insertBefore(li, feed.firstChild); while (feed.childNodes.length > 250) feed.removeChild(feed.lastChild);
    }
    function bad(gi, errs) { agg.total++; agg.invalid++; badN++; errs.forEach(function (er) { (agg.groups[er] = agg.groups[er] || []).push(gi); }); srvErr[gi] = errs; feedRow(gi, false, errs[0]); }
    function next() {
      timer = null; if (done || busy) return;
      if (stopped) return finish(f(S.userstop, k));
      if (paused) { pt.textContent = S.paused; return; }
      if (k >= chunks.length) return finish();
      var cur = chunks[k], pc = Math.round(k / chunks.length * 100);
      pt.textContent = '[' + (m === 'create' ? S.modeC : S.modeK) + '] ' + f(S.batch, k + 1, chunks.length); tell(pt.textContent); pct(pc);
      var fd = new FormData(); fd.append('_csrf', X.csrf); fd.append('mode', m); fd.append('ajax', 'direct'); if ($('#bk-tt-ok').checked) fd.append('tt_ok', '1');
      fd.append('rows', JSON.stringify(cur.map(function (ri) { var o = {}; sendCols.forEach(function (i) { var h = head[i]; o[h] = h === 'post_content' || /^custom_content_/.test(h) || h === 'title' ? subst(rows[ri], rows[ri][i]) : rows[ri][i]; }); return o; })));
      busy = true;
      fetch(X.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
        return r.text().then(function (t) { var j = null; try { j = JSON.parse(t); } catch (e) {} if (j) return j; var er = new Error(r.status >= 500 || r.status === 408 || r.status === 429 ? S.net : S.sess); er.stop = er.message === S.sess; throw er; });
      }, function () { throw new Error(S.net); }).then(function (j) {
        if (!j.ok) { var er = new Error(j.error || S.net); er.stop = !j.ratelimited; throw er; } // خطأ صلاحية أو بيانات: الإعادة لن تفيد
        busy = false; tries = 0; k++; var later = [];
        ((j.data || {}).results || []).forEach(function (row) {
          var gi = cur[(+row.rowIndex || 1) - 1]; if (gi == null) return;
          if (row.ok) { okRows.push(gi); agg.total++; agg.valid++; okN++; feedRow(gi, true, m !== 'create' ? S.okCheck : row.skipped ? S.skip : row.approval ? S.okAp : S.okNew); return; }
          var errs = (row.errors || []).length ? row.errors : [S.rejected];
          if (row.retry && m === 'create') { if ((rtry[gi] = (rtry[gi] || 0) + 1) <= 6) { later.push(gi); return; } errs = [S.giveup].concat(errs); }
          bad(gi, errs);
        });
        fok.textContent = okN; fbad.textContent = badN;
        // ما أُنشئ يُزال من المسودة المحفوظة فورًا: تحديث الصفحة لا يعيده
        if (m === 'create' && okRows.length) { runDone = runDone || {}; okRows.forEach(function (i) { runDone[i] = 1; }); clearTimeout(saveT);
          try { var left = rows.filter(function (_, i) { return !runDone[i]; }); if (!left.length) localStorage.removeItem(DK); else localStorage.setItem(DK, JSON.stringify({ head: head, rows: left, ignored: ignored, fname: fname, lib: lib, t: Date.now() })); } catch (e) {} }
        if (later.length) { [].splice.apply(chunks, [k, 0].concat(split(later))); return stopped ? finish(f(S.userstop, k)) : wait(65, function (s) { return f(S.busy, s, later.length); }); }
        if (k >= chunks.length || stopped) return next();
        wait(m === 'create' ? 15 : 2, function (s) { return f(S.rest, k + 1, chunks.length, s); });
      }).catch(function (err) {
        busy = false;
        if (stopped) return finish(f(S.userstop, k));
        if (!err.stop && tries < 5) { tries++; return wait(60, function (s) { return f(S.retry, s, k + 1, chunks.length); }); } // آمن: الخادم يحجز كل سطر قبل إنشائه
        finish(f(S.stopped, k + 1, err.message));
      });
      if (paused) pt.textContent = S.paused;
    }
    function finish(stopMsg) {
      if (done) return; done = true; running = false; wrap.inert = false; clearTimeout(timer);
      if (stopMsg) $('#bk-prog-p').textContent = ''; else pct(100); pt.textContent = stopMsg || S.done; tell(pt.textContent);
      $$('input[name=mode]', form).forEach(function (x) { x.disabled = false; }); pauseBtn.disabled = true; stopBtn.disabled = true;
      var createdN = 0;
      if (m === 'create' && okRows.length) {
        var del = {}; okRows.forEach(function (i) { del[i] = 1; }); createdN = okRows.length; removeRows(del);
        undo = []; $('#bk-undo').disabled = true; dirty = true;
      }
      runDone = null; if (!rows.length) clearDraft();
      results(m, agg, createdN, stopMsg);
      if (m !== 'create' && okRows.length) {
        var okIdx = okRows.slice(), bx = document.createElement('div');
        bx.className = 'rounded-xl bg-lime-50 border border-lime-200 p-3 text-sm flex flex-wrap items-center gap-2 mb-3';
        bx.innerHTML = '<span class="text-lime-800">' + esc(f(S.passed, okIdx.length)) + '</span><button type="button" class="btn-primary !py-1.5 text-sm ms-auto">' + esc(S.mkNow) + '</button>';
        var list = okIdx.map(function (i) { return rows[i]; }); // السطور نفسها، لا أرقامها: قد يتغير ترتيبها بعد الفحص
        bx.querySelector('button').onclick = function () {
          sel = {}; rows.forEach(function (r, i) { if (list.indexOf(r) > -1) sel[i] = 1; }); if (!Object.keys(sel).length) return bx.remove();
          curMode = 'create'; $$('input[name=mode]').forEach(function (x) { x.checked = x.value === 'create'; });
          render(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
        };
        resBox.insertBefore(bx, resBox.firstChild);
      }
      render(); resBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    next();
  }
  function results(m, a, createdN, stopMsg) {
    var g = Object.keys(a.groups).sort(function (x, y) { return a.groups[y].length - a.groups[x].length; });
    var tile = function (lbl, n, cls) { return '<div class="rounded-xl border p-3 ' + cls + '"><div class="text-xs text-ink-500">' + esc(lbl) + '</div><div class="text-xl font-bold">' + n + '</div></div>'; };
    var h = '<div class="card p-5 space-y-4"><h2 class="font-bold text-ink-900">' + esc(m === 'create' ? S.resC : S.res) + ' · <span class="text-sm text-ink-500" dir="ltr">' + esc(fname) + '</span></h2>';
    if (stopMsg) h += '<div class="rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm p-3">' + esc(stopMsg) + '</div>';
    h += '<div class="grid grid-cols-3 gap-2">' + tile(S.tot, a.total, 'border-ink-200 text-ink-900') + tile(S.okL, a.valid, 'border-lime-200 bg-lime-50/60 text-lime-700') + tile(S.badL, a.invalid, a.invalid ? 'border-red-200 bg-red-50/60 text-red-600' : 'border-ink-200 text-ink-900') + '</div>';
    if (createdN) h += '<div class="rounded-xl bg-lime-50 border border-lime-200 p-3 text-sm text-lime-800 flex flex-wrap items-center gap-2">' + uic('check', 'w-4 h-4') + ' ' + esc(f(S.created, createdN)) + '<a class="link ms-auto" href="' + esc(X.approval ? X.approvals : X.cal) + '">' + esc(X.approval ? S.openap : S.opencal) + '</a></div>';
    if (!g.length && !stopMsg && m === 'check' && a.total) h += '<div class="rounded-xl bg-lime-50 border border-lime-200 p-3 text-sm text-lime-800">' + esc(S.allok) + '</div>';
    if (g.length) {
      h += '<div><h3 class="font-semibold text-ink-900 mb-2">' + esc(S.probs) + '</h3><div class="space-y-2">';
      g.forEach(function (code) {
        var ex = [code, ''], n = a.groups[code].length;
        h += '<div class="rounded-xl border border-red-200 bg-red-50/40 p-3"><div class="flex flex-wrap items-center gap-2"><span class="font-medium text-red-800">' + esc(ex[0]) + '</span><span class="ms-auto text-xs rounded-full bg-red-100 text-red-700 px-2 py-0.5">' + esc(f(S.nrows, n)) + '</span></div>' +
          (ex[1] ? '<div class="text-sm text-ink-700 mt-1">✅ ' + esc(ex[1]) + '</div>' : '') + '<button type="button" class="bk-showsrv link text-xs mt-1.5">' + esc(S.show) + ' ↑</button></div>';
      });
      h += '</div></div>';
      if (Object.keys(srvErr).length) h += '<div class="text-xs text-ink-500">' + esc(f(S.left, Object.keys(srvErr).length)) + '</div>';
    }
    resBox.innerHTML = h + '</div>';
    $$('.bk-showsrv', resBox).forEach(function (b) { b.onclick = function () { var c = $('#bk-filter [data-f=srv]'); c.classList.remove('hidden'); c.click(); wrap.scrollIntoView({ behavior: 'smooth' }); }; });
  }
})();
