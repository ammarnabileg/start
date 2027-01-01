/* منشور جديد: معاينة حية لكل منصة، حدود الحروف، اختيار حسابات أسرع، سحب وإفلات للوسائط، مواعيد سريعة، مسودة تلقائية، ملخص قبل النشر */
(function () {
  var P = window.CPX, form = document.getElementById('content') && document.getElementById('content').form; if (!P || !form) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { v ? localStorage.setItem(k, v) : localStorage.removeItem(k); } catch (e) {} } };
  var content = $('#content'), mi = $('#mediaInput'), accs = $$('.acc');
  var LIM = { twitter: 280, threads: 500, bluesky: 300, instagram: 2200, tiktok: 2200, linkedin: 3000, pinterest: 500, youtube: 5000, facebook: 63206, telegram: 4096, googlebusiness: 1500, reddit: 40000, snapchat: 250 };
  window.CP_LIM = LIM; // مصدر واحد لحدود الأحرف
  var FOLD = { facebook: 480, instagram: 125, linkedin: 210, twitter: 280, threads: 500, tiktok: 150 };
  // «الآن» بتوقيت الشركة (كما يفسّر الخادم الحقول) لا بتوقيت المتصفح
  var skew = 0; try { var sn = new Date(P.nowLocal); if (!isNaN(sn)) skew = sn.getTime() - Date.now(); } catch (e) {}
  function nowC() { return new Date(Date.now() + skew); }
  var sel = function () { return accs.filter(function (c) { return c.checked; }); };
  var textFor = function (c) { var t = form.querySelector('[name="opt[' + c.value + '][custom]"]'); return t && t.value.trim() ? t.value : content.value; };

  /* ---------- 1) حدود الحروف لكل منصة ---------- */
  var cc = $('#charCount'), meter = document.createElement('div'); meter.className = 'flex flex-wrap gap-1.5 mt-2'; meter.id = 'cp-limits';
  var ed = $('.cp-editor'); if (ed) ed.after(meter); else if (cc) cc.closest('.flex').after(meter);
  function limits() {
    var seen = {}; meter.innerHTML = '';
    sel().forEach(function (c) {
      var p = c.dataset.plat, lim = LIM[p]; if (!lim) return; var n = Array.from(textFor(c)).length, key = p + (textFor(c) === content.value ? '' : c.value);
      if (seen[key]) return; seen[key] = 1;
      var pct = Math.min(100, 100 * n / lim), bad = n > lim, warn = !bad && pct > 90;
      var b = document.createElement('span'); b.className = 'inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-[11px] tabular-nums ' + (bad ? 'border-red-300 bg-red-50 text-red-700' : warn ? 'border-amber-300 bg-amber-50 text-amber-800' : 'border-ink-200 bg-white text-ink-600');
      b.innerHTML = (P.icons[p] || '') + '<span>' + n + ' / ' + lim + '</span><span class="w-10 h-1 rounded-full bg-ink-100 overflow-hidden"><span class="block h-full rounded-full ' + (bad ? 'bg-red-500' : warn ? 'bg-amber-500' : 'bg-lime-500') + '" style="width:' + pct + '%"></span></span>';
      b.title = (P.plat[p] || p) + (bad ? ' - ' + P.tooLong.replace('%s', n - lim) : ''); meter.appendChild(b);
    });
    if (cc) { var hint = cc.parentNode; hint.classList.toggle('hidden', sel().length > 0); }
    // عدد الهاشتاجات
    var tags = (content.value.match(/#[\p{L}\p{N}_]+/gu) || []).length, ht = $('#cp-tags'); if (ht) ht.textContent = tags ? P.tags.replace('%s', tags) : '';
  }

  /* ---------- صف الحسابات فوق المحرر على الجوال: يعرف المستخدم المنصة وحدودها قبل الكتابة ---------- */
  (function () {
    var all = document.querySelectorAll('.cp-acc .acc'), host = content.closest('.card'); if (!all.length || !host) return;
    var row = document.createElement('div'); row.id = 'cp-arow'; row.className = 'lg:hidden'; row.setAttribute('role', 'group'); row.setAttribute('aria-label', P.rowT);
    host.before(row);
    function draw() {
      var on = [].filter.call(all, function (x) { return x.checked; }), rest = [].filter.call(all, function (x) { return !x.checked; }), foc = document.activeElement && row.contains(document.activeElement) ? document.activeElement.dataset.v : '';
      row.textContent = '';
      on.concat(rest).slice(0, Math.max(10, on.length)).forEach(function (x) {
        var b = document.createElement('button'), pic = x.parentNode.querySelector('.relative'); b.type = 'button'; b.className = 'cp-ab'; b.dataset.v = x.value; b.setAttribute('aria-pressed', x.checked); b.setAttribute('aria-label', x.dataset.name + ' · ' + (P.plat[x.dataset.plat] || x.dataset.plat));
        if (pic) b.appendChild(pic.cloneNode(true)); b.onclick = function () { x.checked = !x.checked; x.dispatchEvent(new Event('change', { bubbles: true })); }; row.appendChild(b); if (x.value === foc) b.focus({ preventScroll: true });
      });
      var m = document.createElement('button'); m.type = 'button'; m.className = 'cp-am'; m.textContent = P.rowAll.replace('%s', all.length); m.onclick = function () { var c = document.getElementById('cp-right'); if (c) c.scrollIntoView({ block: 'start', behavior: 'smooth' }); }; row.appendChild(m);
    }
    draw(); document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('acc')) draw(); });
  })();

  /* ---------- 2) أدوات النص: إيموجي + هاشتاج ---------- */
  var bar = document.createElement('div'); bar.className = 'flex flex-wrap items-center gap-1 border-t border-ink-100 px-2 py-1.5';
  bar.innerHTML = '<button type="button" data-tl="emoji" class="relative inline-flex items-center justify-center min-w-8 h-8 rounded-lg px-1.5 text-lg leading-none hover:bg-ink-100" title="' + esc(P.emoji) + '" aria-label="' + esc(P.emoji) + '">😊</button>'
    + '<span id="cp-tags" class="ms-auto text-[11px] text-ink-500"></span>' + (document.getElementById('cp-draft') ? '' : '<span id="cp-draft" class="text-[11px] text-ink-400"></span>');
  content.closest('label').after(bar);
  // قوائم منسدلة في شريط المحرر («الأدوات» و«الذكاء الاصطناعي»): العنصر نفسه بيتنقل جوه القائمة (مش نسخة) فكل حاجة بتفضل شغالة
  // اللوحة بعرض شريط المحرر عشان تفضل جوه الشاشة على الموبايل. فتح قائمة بيقفل التانية.
  bar.style.position = 'relative'; var drops = [];
  window.cpDrop = function (id, label, icon, content, before) {
    var dd = document.createElement('div'); dd.className = 'cp-dd';
    dd.innerHTML = '<button type="button" id="' + id + '-btn" aria-expanded="false" class="inline-flex items-center gap-1 rounded-lg px-2 h-8 text-xs font-medium text-ink-700 hover:bg-ink-100">' + icon + esc(label) + '<svg class="w-3 h-3 opacity-60" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></button>';
    var panel = document.createElement('div'); panel.id = id + '-pop'; panel.className = 'hidden absolute z-40 top-full mt-2 rounded-2xl border border-ink-200 bg-white p-3 shadow-2xl'; panel.style.left = '6px'; panel.style.right = '6px';
    content.style.display = 'flex'; content.style.flexWrap = 'wrap'; content.style.gap = '.4rem'; content.style.padding = '0'; content.querySelectorAll(':scope > *').forEach(function (x) { if (x.id === 'cp-auto' || x.querySelector('input, textarea, select')) { x.style.whiteSpace = 'normal'; x.style.flexBasis = '100%'; return; } x.style.whiteSpace = 'nowrap'; });
    panel.appendChild(content); dd.appendChild(panel); bar.insertBefore(dd, before || bar.querySelector('#cp-tags'));
    var btn = dd.querySelector('button');
    function show(on) { panel.classList.toggle('hidden', !on); btn.setAttribute('aria-expanded', on ? 'true' : 'false'); btn.classList.toggle('bg-ink-100', on); }
    btn.addEventListener('click', function (e) { e.stopPropagation(); var open = panel.classList.contains('hidden'); drops.forEach(function (f) { f(false); }); show(open); });
    drops.push(show);
    return { el: dd, show: show };
  };
  document.addEventListener('click', function (e) { if (document.body.contains(e.target) && !e.target.closest('.cp-dd')) drops.forEach(function (f) { f(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') drops.forEach(function (f) { f(false); }); });
  (function () {
    var tw = $('#cp-tools'); if (!tw) return;
    var lbl = tw.querySelector(':scope > .cp-sec'); if (lbl) lbl.remove();
    window.cpDrop('cp-tools', P.tools || 'Tools', '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z"/></svg>', tw);
  })();
  function insert(v) { var s = content.selectionStart, e = content.selectionEnd; content.value = content.value.slice(0, s) + v + content.value.slice(e); content.setSelectionRange(s + v.length, s + v.length); content.focus(); content.dispatchEvent(new Event('input', { bubbles: true })); }
  var pop = null;
  bar.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tl]'); if (!b) return; e.stopPropagation();
    if (b.dataset.tl === '#') insert((content.value && !/\s$/.test(content.value.slice(0, content.selectionStart)) ? ' ' : '') + '#');
    else if (b.dataset.tl === 'nl') insert('\n\n');
    else {
      if (pop) { pop.remove(); pop = null; return; }
      pop = document.createElement('div'); pop.className = 'absolute top-full mt-2 start-0 z-30 w-72 grid grid-cols-8 gap-1 rounded-2xl border border-ink-200 bg-white p-2 shadow-xl';
      '😊 😍 🔥 ✨ 🎉 💯 👏 🙌 ❤️ 💙 💚 ⭐ ✅ 👉 👇 📣 🎁 🛒 💳 🚚 📦 📍 ⏰ 📞 💬 📸 🎥 🌙 ☀️ 🏆 🚀 💡'.split(' ').forEach(function (x) { var q = document.createElement('button'); q.type = 'button'; q.className = 'h-7 rounded-lg hover:bg-ink-100 text-lg leading-none'; q.textContent = x; q.onclick = function (ev) { ev.stopPropagation(); insert(x); }; pop.appendChild(q); });
      b.appendChild(pop);
    }
  });
  document.addEventListener('click', function () { if (pop) { pop.remove(); pop = null; } });

  /* ---------- 3) الحسابات: بطاقات + اختيار حسب المنصة + بحث ---------- */
  var accBox = accs[0] && accs[0].closest('.space-y-2');
  if (accBox) {
    accs.forEach(function (c) { var l = c.closest('label'); l.classList.add('cp-acc'); });
    var plats = {}; accs.forEach(function (c) { plats[c.dataset.plat] = (plats[c.dataset.plat] || 0) + 1; });
    var chips = document.createElement('div'); chips.className = 'flex flex-wrap gap-1.5 mb-3';
    Object.keys(plats).forEach(function (p) {
      var b = document.createElement('button'); b.type = 'button'; b.dataset.pf = p; b.className = 'inline-flex items-center gap-1 rounded-full border border-ink-200 px-2 py-0.5 text-[11px] text-ink-600 hover:border-brand-300 transition';
      b.innerHTML = (P.icons[p] || '') + '<span>' + plats[p] + '</span>'; b.title = P.plat[p] || p;
      b.onclick = function () { var group = accs.filter(function (c) { return c.dataset.plat === p; }), on = group.some(function (c) { return !c.checked; }); group.forEach(function (c) { c.checked = on; c.dispatchEvent(new Event('change', { bubbles: true })); }); };
      chips.appendChild(b);
    });
    // زرار «اختار كل حسابات المنصة» مفيد بس لو منصة فيها أكتر من حساب؛ غير كده نسخة من كروت الحسابات نفسها
    if (Object.keys(plats).length > 1 && Object.keys(plats).some(function (k) { return plats[k] > 1; })) accBox.before(chips);
    if (accs.length > 6) { var s = document.createElement('input'); s.type = 'search'; s.className = 'input !mt-0 !h-9 !py-0 text-sm mb-2'; s.placeholder = P.searchAcc; s.setAttribute('aria-label', P.searchAcc); s.dir = 'auto'; accBox.before(s); s.oninput = function () { var v = s.value.trim().toLowerCase(); accs.forEach(function (c) { c.closest('label').style.display = !v || (c.dataset.name + ' ' + c.dataset.user + ' ' + (P.plat[c.dataset.plat] || '')).toLowerCase().indexOf(v) > -1 ? '' : 'none'; }); }; }
    var head = accBox.previousElementSibling && accBox.parentNode.querySelector('.font-bold'); var cnt = document.createElement('span'); cnt.className = 'ms-2 rounded-full bg-brand-600 text-[#fff] text-[10px] px-1.5 py-0.5 tabular-nums hidden'; if (head) head.appendChild(cnt);
    var paintChips = function () { var n = sel().length; cnt.textContent = n; cnt.classList.toggle('hidden', !n); $$('[data-pf]', chips).forEach(function (b) { var g = accs.filter(function (c) { return c.dataset.plat === b.dataset.pf; }), all = g.every(function (c) { return c.checked; }), some = g.some(function (c) { return c.checked; }); b.className = 'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] transition ' + (all ? 'border-brand-500 bg-brand-50 text-brand-700' : some ? 'border-brand-300 text-brand-700' : 'border-ink-200 text-ink-600 hover:border-brand-300'); }); };
  }

  /* ---------- 4) الوسائط: سحب وإفلات + حذف + معلومات ---------- */
  var files = [];
  // كاش روابط المعاينة: رابط واحد لكل ملف يتعاد استخدامه بدل ما نعمل createObjectURL جديد في كل رسم (كان بيسرّب الذاكرة ويتقّل الصفحة)
  var urlCache = new Map();
  function ou(f) { var u = urlCache.get(f); if (!u) { u = URL.createObjectURL(f); urlCache.set(f, u); } return u; }
  function ouClean(keep) { urlCache.forEach(function (u, f) { if (keep.indexOf(f) < 0) { try { URL.revokeObjectURL(u); } catch (e) {} urlCache['delete'](f); } }); }
  function setFiles(list) { files = list; filesDirty = true; ouClean(files); if (window.cpSaveDraft && !restoring) setTimeout(window.cpSaveDraft, 0); try { var dt = new DataTransfer(); files.forEach(function (f) { dt.items.add(f); }); mi.files = dt.files; } catch (e) {} drawMedia(); render(); if (window.cpAiSync) window.cpAiSync(); }
  function drawMedia() {
    var mp = $('#mediaPreview'); if (!mp) return; mp.innerHTML = '';
    files.forEach(function (f, i) {
      if (typeof isVid === 'function' && isVid(f)) return; // الفيديو ليه كارت رفعه الخاص، مايترسمش كتِايل عادي
      var box = document.createElement('div'); box.className = 'relative group w-24 h-24 rounded-xl overflow-hidden border border-ink-200 bg-ink-50';
      var inner = /^image\//.test(f.type) ? '<img src="' + ou(f) + '" alt="" class="w-full h-full object-cover">' : /^video\//.test(f.type) ? '<video src="' + ou(f) + '" class="w-full h-full object-cover" muted></video><span class="absolute top-1 start-1 rounded bg-ink-900/70 text-[#fff] text-[10px] px-1">▶</span>' : '<div class="p-2 text-[10px] break-all">' + esc(f.name) + '</div>';
      box.innerHTML = inner + '<span class="absolute bottom-0 inset-x-0 bg-ink-900/60 text-[#fff] text-[10px] px-1 py-0.5 tabular-nums">' + (f.size / 1048576).toFixed(1) + ' MB</span><button type="button" class="absolute top-1 end-1 w-6 h-6 rounded-full bg-ink-900/70 text-[#fff] text-xs opacity-0 group-hover:opacity-100 focus:opacity-100 transition" title="' + esc(P.remove) + '" aria-label="' + esc(P.remove) + '">✕</button>';
      if (window.matchMedia && matchMedia('(hover: none)').matches) box.querySelector('button').style.opacity = '1'; // شاشات اللمس بلا تحويم
      box.querySelector('button').onclick = function () { setFiles(files.filter(function (_, k) { return k !== i; })); };
      mp.appendChild(box);
    });
    mediaWarn();
  }
  // عدّ المرفقات من كل المصادر: الجهاز، الفيديو المرفوع مباشرة، المكتبة والمحفوظ، وصور الذكاء الاصطناعي
  function mediaCount() {
    var lib = $$('#libMedia > div'), rv = $$('#cpRemoteMedia input[name="keep_media[]"]').length, ai = $$('input[name="ai_media[]"]');
    var vids = files.filter(function (f) { return /^video\//.test(f.type); }).length + rv + lib.filter(function (w) { return $('video', w); }).length + ai.filter(function (i) { return /\.mp4$/i.test(i.value); }).length;
    return { vids: vids, all: files.length + rv + lib.length + ai.length };
  }
  function mediaWarn() {
    var mp = $('#mediaPreview'); if (!mp) return;
    var w = $('#cp-mwarn'); if (!w) { w = document.createElement('p'); w.id = 'cp-mwarn'; w.className = 'text-[11px] text-amber-700 mt-1'; w.setAttribute('role', 'status'); mp.after(w); }
    var msgs = [], c = mediaCount(), ps = sel().map(function (x) { return x.dataset.plat; }), md = $('.mode:checked');
    if (md && md.value === 'draft') { w.textContent = ''; return; }
    ['twitter', 'bluesky'].forEach(function (k) { if (ps.indexOf(k) > -1 && c.all > 4) msgs.push(k === 'twitter' ? P.xMax : P.bsMax); });
    if (ps.indexOf('youtube') > -1 && !c.vids) msgs.push(c.all ? P.needVideo : P.ytVid);
    if (ps.indexOf('instagram') > -1 && !c.all) msgs.push(P.igMedia);
    if (ps.indexOf('tiktok') > -1 && c.vids > 1) msgs.push(P.ttOne);
    else if (ps.indexOf('tiktok') > -1 && c.vids === 1 && c.all > 1) msgs.push(P.ttAlone);
    w.textContent = msgs.join(' · ');
  }
  /* الفيديو بيترفع مباشرة على تخزين خدمة النشر (زرنيو) من غير ما يعدّي على سيرفرنا - يتخطّى حد رفع PHP.
     الصور تفضل في المسار العادي (صغيرة/بتتصغّر). intake() بتفصل الاتنين. */
  function remoteBox() {
    var b = document.getElementById('cpRemoteMedia');
    if (!b) { b = document.createElement('div'); b.id = 'cpRemoteMedia'; b.className = 'flex flex-wrap gap-2 mt-2'; var mp = $('#mediaPreview'); if (mp && mp.parentNode) mp.parentNode.insertBefore(b, mp.nextSibling); else form.appendChild(b); }
    return b;
  }
  function csrf() { var i = form.querySelector('[name=_csrf]'); return i ? i.value : ''; }
  var vidKeys = {};
  function uploadVideo(file) {
    var vKey = file.name + '|' + file.size; vidKeys[vKey] = 1;
    window.cpVidPending = (window.cpVidPending || 0) + 1; // فيه فيديو بيترفع دلوقتي — نمنع النشر لحد ما يخلص
    var settled = false;
    function vSettle() { if (settled) return; settled = true; window.cpVidPending = Math.max(0, (window.cpVidPending || 1) - 1); if (window.cpSyncSend) window.cpSyncSend(); }
    var box = remoteBox();
    var card = document.createElement('div');
    card.className = 'relative w-40 rounded-xl border border-ink-200 bg-white overflow-hidden shadow-sm';
    card.innerHTML =
        '<div class="cp-vthumb relative w-full flex items-center justify-center" style="height:5.5rem;background:#081510;background-size:cover;background-position:center">'
      +   '<svg width="30" height="30" viewBox="0 0 24 24" fill="rgba(255,255,255,.9)"><path d="M8 5v14l11-7z"/></svg>'
      + '</div>'
      + '<div class="p-2 text-[11px]">'
      +   '<div class="truncate font-medium text-ink-800" dir="auto">' + esc(file.name) + '</div>'
      +   '<div class="text-ink-400 tabular-nums">' + (file.size / 1048576).toFixed(1) + ' MB</div>'
      +   '<div class="rounded-full bg-ink-200 mt-1.5 overflow-hidden" style="height:6px"><span class="cp-vbar block h-full bg-brand-600" style="width:0;transition:width .2s"></span></div>'
      +   '<div class="mt-1 text-ink-500 cp-rst tabular-nums break-words">' + esc(P.vidUploading) + '</div>'
      + '</div>'
      + '<button type="button" class="absolute top-1 end-1 w-6 h-6 rounded-full text-xs" style="background:rgba(8,21,16,.7);color:#fff;line-height:1" aria-label="' + esc(P.remove) + '">×</button>';
    box.appendChild(card);
    var bar = card.querySelector('.cp-vbar'), st = card.querySelector('.cp-rst'), xhr = null, aborted = false, t0 = Date.now();
    card.querySelector('button').onclick = function () { aborted = true; delete vidKeys[vKey]; vSettle(); if (xhr) try { xhr.abort(); } catch (e) {} card.remove(); mediaWarn(); if (window.cpAiSync) window.cpAiSync(); content.dispatchEvent(new Event('input', { bubbles: true })); };
    var cUrl = P.composeUrl || (location.pathname + location.search);
    // معاينة: نولّد صورة من الفيديو محليًا (فوري، من غير نت) ونحطها خلفية الكارت
    try {
      var tu = URL.createObjectURL(file), tv = document.createElement('video'); tv.muted = true; tv.preload = 'metadata'; tv.src = tu;
      tv.addEventListener('loadeddata', function () { try { tv.currentTime = Math.min(0.3, tv.duration || 0.1); } catch (e) {} });
      tv.addEventListener('seeked', function () { try { var c = document.createElement('canvas'); c.width = tv.videoWidth || 320; c.height = tv.videoHeight || 180; c.getContext('2d').drawImage(tv, 0, 0, c.width, c.height); var th = card.querySelector('.cp-vthumb'); if (th) th.style.backgroundImage = 'url(' + c.toDataURL('image/jpeg', 0.6) + ')'; } catch (e) {} try { URL.revokeObjectURL(tu); } catch (e) {} }, { once: true });
      tv.addEventListener('error', function () { try { URL.revokeObjectURL(tu); } catch (e) {} });
    } catch (e) {}
    function setProg(p, loaded) {
      bar.style.width = p + '%'; var s = p + '%';
      if (loaded) { var sec = (Date.now() - t0) / 1000; if (sec > 0.8) s += ' · ' + (loaded / sec / 1048576).toFixed(1) + ' MB/s'; }
      st.textContent = s;
    }
    function onDone(publicUrl) {
      var inp = document.createElement('input'); inp.type = 'hidden'; inp.name = 'keep_media[]';
      inp.value = JSON.stringify({ type: 'video', url: publicUrl }); card.appendChild(inp);
      vSettle();
      bar.style.width = '100%'; bar.classList.remove('bg-brand-600'); bar.style.background = '#0CD273'; st.textContent = P.vidDone;
      mediaWarn(); if (window.cpAiSync) window.cpAiSync(); content.dispatchEvent(new Event('input', { bubbles: true })); if (window.cpSaveDraft) setTimeout(window.cpSaveDraft, 0);
    }
    function onFail(msg) { vSettle(); if (aborted) return; card.dataset.failed = '1'; delete vidKeys[vKey]; /* بطاقة فاشلة تمنع النشر حتى تُزال */ st.textContent = '✕ ' + (msg && !/^(chunk|assemble|network|presign|PUT \d+)$/.test(String(msg)) ? String(msg).slice(0, 120) : P.vidFail); st.className = 'mt-1 text-rose-600 cp-rst break-words'; bar.style.background = '#f43f5e'; }
    // المسار (ب): رفع مجزّأ عبر سيرفرنا، بالتوازي (4 قطع مع بعض) عشان يبقى أسرع بكتير من واحدة ورا التانية.
    // كل قطعة في ملف باسم رقمها، والسيرفر بيجمّع بس لما كل القطع توصل، فالتوازي آمن. القطعة الأخيرة بتتبعت بعد الباقي عشان تشغّل التجميع.
    function chunked() {
      if (aborted) return; t0 = Date.now(); st.textContent = P.vidUploading;
      var CS = 2 * 1024 * 1024, total = Math.max(1, Math.ceil(file.size / CS));
      var id = (Date.now().toString(36) + Math.random().toString(36).slice(2, 10)).replace(/[^a-z0-9]/gi, '');
      var doneN = 0;
      function one(i, tries) {
        tries = tries || 0;
        var fd = new FormData(); fd.append('_csrf', csrf()); fd.append('action', 'chunk'); fd.append('uploadId', id);
        fd.append('index', i); fd.append('total', total); fd.append('filename', file.name); fd.append('mime', file.type || 'video/mp4');
        fd.append('chunk', file.slice(i * CS, Math.min(file.size, (i + 1) * CS)), 'c');
        return fetch(cUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
          .then(function (r) { return r.json(); })
          .then(function (d) { if (!d || !d.ok) { var er = new Error((d && d.error) || 'chunk'); er.fatal = !!(d && d.error); throw er; } doneN++; setProg(Math.round(doneN / total * 100), Math.min(file.size, doneN * CS)); return d; })
          // انقطاع عابر: نعيد القطعة نفسها مرتين قبل إفشال الرفع كله
          .catch(function (er) { if (er && er.fatal || aborted || tries >= 2) throw er; return new Promise(function (r) { setTimeout(r, 1500 * (tries + 1)); }).then(function () { return one(i, tries + 1); }); });
      }
      var last = total - 1;
      if (last === 0) { one(0).then(function (d) { (d.done && d.publicUrl) ? onDone(d.publicUrl) : onFail('assemble'); }).catch(function (e) { onFail(e && e.message); }); return; }
      var q = [], CONC = 4, active = 0, failed = false;
      for (var k = 0; k < last; k++) q.push(k);
      function pump() {
        if (aborted || failed) return;
        if (!q.length && active === 0) { one(last).then(function (d) { (d.done && d.publicUrl) ? onDone(d.publicUrl) : onFail('assemble'); }).catch(function (e) { onFail(e && e.message); }); return; }
        while (active < CONC && q.length) { active++; one(q.shift()).then(function () { active--; pump(); }).catch(function (e) { if (!failed) { failed = true; onFail(e && e.message); } }); }
      }
      pump();
    }
    // المسار (أ): رفع مباشر على التخزين. يفشل → ننتقل للمجزّأ تلقائيًا.
    var fd = new FormData(); fd.append('_csrf', csrf()); fd.append('action', 'presign'); fd.append('filename', file.name); fd.append('mime', file.type || 'video/mp4'); fd.append('size', file.size);
    fetch(cUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { var pe = new Error((d && d.error) || 'presign'); pe.final = !!(d && d.final); throw pe; }
        return new Promise(function (resolve, reject) {
          xhr = new XMLHttpRequest(); xhr.open('PUT', d.uploadUrl, true);
          xhr.setRequestHeader('Content-Type', d.mime || file.type || 'video/mp4');
          xhr.upload.onprogress = function (ev) { if (ev.lengthComputable) setProg(Math.round(ev.loaded / ev.total * 100), ev.loaded); };
          xhr.onload = function () { (xhr.status >= 200 && xhr.status < 300) ? resolve(d.publicUrl) : reject(new Error('PUT ' + xhr.status)); };
          xhr.onerror = function () { reject(new Error('network')); };
          xhr.send(file);
        });
      })
      .then(onDone)
      .catch(function (er) { if (er && er.final) onFail(er.message); else chunked(); }); // الرفع المباشر فشل → المجزّأ (إلا رفضًا نهائيًا للنوع أو الحجم)
  }
  // بعض المتصفحات بترجّع نوع (MIME) فاضي للفيديو، فبنكتشفه بالامتداد كمان عشان مايتصنّفش غلط كصورة
  function isVid(f) { return /^video\//i.test(f.type || '') || /\.(mp4|mov|m4v|webm|avi|mkv|3gp|3g2|ogv|mpe?g|ts|flv|wmv)$/i.test(f.name || ''); }
  // تفصل الإضافات: الفيديو → رفع مباشر، الصور → المسار العادي. وترجّع الصور بس.
  function intake(add) {
    var imgs = [];
    add.forEach(function (f) {
      if (!isVid(f)) { imgs.push(f); return; }
      var note = function (m) { if (window.fxToast) fxToast(m, 'error'); else alert(m); };
      if (vidKeys[f.name + '|' + f.size]) { note(P.vidDup); return; } // الفيديو نفسه لا يُرفع ولا يُنشر مرتين
      if (!/\.(mp4|mov|m4v|webm)$/i.test(f.name || '') && !/^video\/(mp4|quicktime|webm|x-m4v)$/i.test(f.type || '')) { note(P.vidType); return; }
      uploadVideo(f);
    });
    return imgs;
  }
  // إضافة من السحب أو اللصق: بلا تكرار، والصور الكبيرة تُصغَّر كما في الاختيار من الجهاز
  function addLocal(list, then) {
    list = list.filter(function (f) { return !files.some(function (o) { return o.name === f.name && o.size === f.size; }); });
    if (!list.length) return;
    var big = function (f) { return window.uiShrinkImage && /^image\/(jpeg|png|webp|bmp)$/i.test(f.type) && f.size >= 1.5 * 1048576; };
    Promise.all(list.map(function (f) { return big(f) ? Promise.resolve(window.uiShrinkImage(f, false)).catch(function () { return f; }) : f; })).then(function (out) { then ? then(out) : setFiles(files.concat(out)); });
  }
  if (mi) {
    mi.addEventListener('change', function () { var add = intake([].slice.call(mi.files)); /* الفيديو يُرفع مباشرة: يُخرَج من حقل الملفات دائمًا وإلا أُرسل ثانية مع النموذج ونُشر مرتين */ setFiles(files.concat(add.filter(function (f) { return !files.some(function (o) { return o.name === f.name && o.size === f.size; }); }))); }); // الاختيار يضيف على اللي اتسحب قبل كده
    var lab = mi.closest('label'); mi.classList.add('hidden');
    // المستطيل نصين: يمين رفع من الجهاز، شمال مكتبة الوسائط. الإفلات شغال على الاتنين
    var dz = document.createElement('div'); dz.className = 'cp-dz mt-1 grid grid-cols-2 rounded-2xl border-2 border-dashed border-ink-300 bg-ink-50 transition hover:border-brand-400';
    dz.innerHTML = '<div data-dz="up" class="flex flex-col items-center justify-center gap-1 px-2 py-4 sm:px-4 sm:py-5 text-center cursor-pointer transition hover:[&_b]:text-brand-700"><svg class="w-6 h-6 text-brand-600" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg><b class="text-xs sm:text-sm text-ink-900"></b><span class="hidden sm:block text-[11px] text-ink-500"></span></div>'
      + '<div data-dz="lib" class="flex flex-col items-center justify-center gap-1 px-2 py-4 sm:px-4 sm:py-5 text-center cursor-pointer transition hover:[&_b]:text-brand-700 relative before:absolute before:start-0 before:top-4 before:bottom-4 before:w-px before:bg-ink-200"><svg class="w-6 h-6 text-brand-600" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 6a1 1 0 011-1h5l2 2h9a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1z"/></svg><b class="text-xs sm:text-sm text-ink-900"></b><span class="hidden sm:block text-[11px] text-ink-500"></span></div>';
    var hu = dz.querySelector('[data-dz=up]'), hl = dz.querySelector('[data-dz=lib]');
    hu.querySelector('b').textContent = P.dropUp || P.drop; hu.querySelector('span').textContent = P.dropSub;
    hl.querySelector('b').textContent = P.dropLib || 'Library'; hl.querySelector('span').textContent = P.dropLibSub || '';
    lab.appendChild(dz);
    hu.onclick = function (e) { e.preventDefault(); mi.click(); };
    hl.onclick = function (e) { e.preventDefault(); var lp = document.getElementById('libPick'); if (lp) lp.click(); };
    var lpb = document.getElementById('libPick'); if (lpb) lpb.classList.add('hidden');
    // إفلات على نص المكتبة: يترفع للمكتبة ويتضاف للمنشور من هناك
    function toLibrary(list) { if (!window.MEDIA || !window.cpAddLib) { setFiles(files.concat(list)); return; }
      hl.classList.add('animate-pulse'); var fd = new FormData(); fd.append('_csrf', MEDIA.csrf); fd.append('action', 'upload'); list.forEach(function (f) { fd.append('files[]', f, f.name); });
      fetch(MEDIA.post, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); })
        .then(function (d) { (d.items || []).forEach(function (it) { window.cpAddLib(it); }); if (d.errors && d.errors.length) (window.aiToast || alert)(d.errors.join('\n')); })
        .catch(function () { (window.aiToast || alert)((window.T && T.liveFailed) || 'Error'); }).finally(function () { hl.classList.remove('animate-pulse'); }); }
    dz.addEventListener('dragover', function (e) { var h = e.target.closest('[data-dz]'); [hu, hl].forEach(function (x) { x.classList.toggle('bg-brand-100', x === h); }); });
    // السحب على الصفحة كلها (مش كارت النص بس): أي صورة/فيديو يتفلت في أي مكان بيتضاف لملفات المنشور
    // (إلا جوه نافذة مفتوحة زي مكتبة الوسائط، اللي ليها السحب بتاعها)
    var ov = document.createElement('div'); ov.className = 'cp-drop-ov'; ov.setAttribute('aria-hidden', 'true');
    ov.innerHTML = '<div><svg class="w-10 h-10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg><b></b></div>';
    ov.querySelector('b').textContent = P.dropPage || P.drop; document.body.appendChild(ov);
    var depth = 0, isFiles = function (e) { return e.dataTransfer && [].indexOf.call(e.dataTransfer.types || [], 'Files') > -1; }, inModal = function (e) { return e.target && e.target.closest && e.target.closest('dialog, [data-modal-frame], .mx-root, [data-no-page-drop]'); };
    var hide = function () { depth = 0; ov.classList.remove('on'); dz.classList.remove('border-brand-500', 'bg-brand-50'); };
    document.addEventListener('dragenter', function (e) { if (!isFiles(e) || inModal(e)) return; depth++; ov.classList.add('on'); dz.classList.add('border-brand-500', 'bg-brand-50'); });
    document.addEventListener('dragover', function (e) { if (!isFiles(e) || inModal(e)) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
    document.addEventListener('dragleave', function (e) { if (!isFiles(e)) return; if (--depth <= 0 || !e.relatedTarget) hide(); });
    document.addEventListener('drop', function (e) { if (!isFiles(e) || inModal(e)) { hide(); return; } e.preventDefault(); hide();
      var add = intake([].slice.call(e.dataTransfer.files).filter(function (f) { return /^(image|video)\//.test(f.type) || f.type === 'application/pdf' || isVid(f); }));
      [hu, hl].forEach(function (x) { x.classList.remove('bg-brand-100'); });
      if (add.length && e.target.closest && e.target.closest('[data-dz=lib]')) { toLibrary(add); return; }
      if (add.length) { addLocal(add); var mz = $('#mediaPreview'); if (mz && mz.scrollIntoView) mz.scrollIntoView({ behavior: 'smooth', block: 'center' }); } });
    window.addEventListener('blur', hide);
    content.addEventListener('paste', function (e) { var it = [].slice.call((e.clipboardData || {}).files || []).filter(function (f) { return /^image\//.test(f.type); }); if (it.length) { e.preventDefault(); addLocal(it); } });
  }

  /* ---------- 4ب) ترتيب الوسائط: قائمة واحدة للمعاينة والنشر ---------- */
  var ord = [], fIds = new Map(), fSeq = 0, ordSig = '', OT = P.ordT || {}, ordBox = $('#cp-order'), ordWant = P.order || [];
  function fKey(f) { if (!fIds.has(f)) fIds.set(f, 'F' + (++fSeq)); return fIds.get(f); }
  function mRaw() {
    var o = files.map(function (f, i) { return { k: fKey(f), t: 'f:' + i, u: /^(image|video)\//.test(f.type) ? ou(f) : '', v: /^video/.test(f.type), n: f.name }; });
    $$('#libMedia > div').forEach(function (w) { var m = $('img, video', w), l = $('input[name="lib_media[]"]', w), p = $('input[name="keep_media[]"]', w), t = ''; if (l) t = 'l:' + l.value; else if (p) try { t = 'k:' + JSON.parse(p.value).url; } catch (e) {} if (t) o.push({ k: t, t: t, u: m ? m.src : '', v: !!m && m.tagName === 'VIDEO', n: w.title || '' }); });
    $$('#cpRemoteMedia input[name="keep_media[]"]').forEach(function (i) { try { var x = JSON.parse(i.value).url; o.push({ k: 'k:' + x, t: 'k:' + x, u: x, v: true, n: '' }); } catch (e) {} });
    $$('input[name="ai_media[]"]').forEach(function (i) { var w = $$('.hf-img').filter(function (x) { return x.dataset.name === i.value; })[0], m = w && $('img, video', w); o.push({ k: 'a:' + i.value, t: 'a:' + i.value, u: m ? m.src : '', v: /\.mp4$/i.test(i.value), n: '' }); });
    return o;
  }
  // الموجود يبقى مكانه، والجديد يأتي في الآخر
  function mItems() {
    var raw = mRaw(), by = {}; raw.forEach(function (x) { by[x.k] = x; });
    if (ordWant.length) { var w = ordWant.map(function (t) { return (raw.filter(function (x) { return x.t === t; })[0] || {}).k; }); if (w.every(Boolean)) { ord = w; ordWant = []; } } // ترتيب محفوظ يعود بعد أن تكتمل ملفاته
    ord = ord.filter(function (k) { return by[k]; }); raw.forEach(function (x) { if (ord.indexOf(x.k) < 0) ord.push(x.k); });
    return ord.map(function (k) { return by[k]; });
  }
  function mMove(k, to) { var i = ord.indexOf(k); if (i < 0 || to < 0 || to >= ord.length || i === to) return; ordWant = []; ord.splice(to, 0, ord.splice(i, 1)[0]); ordSig = ''; drawOrder(); render(); if (window.cpSaveDraft && !restoring) window.cpSaveDraft(); $('[role=status]', ordBox).textContent = (OT.now || '').replace('%1$s', to + 1).replace('%2$s', ord.length); }
  function drawOrder() {
    if (!ordBox) return false; var it = mItems(), sig = it.map(function (x) { return x.k + '=' + x.t; }).join('|'); if (sig === ordSig) return false; ordSig = sig;
    var ol = $('ol', ordBox), rtl = document.documentElement.dir === 'rtl', AR = { p: 'M15 6l-6 6 6 6', n: 'M9 6l6 6-6 6' }; ol.innerHTML = ''; ordBox.classList.toggle('hidden', it.length < 2);
    it.forEach(function (x, i) {
      var li = document.createElement('li'); li.className = 'cp-ord'; li.draggable = true; li.dataset.k = x.k;
      li.innerHTML = '<div class="cp-ord-i"></div><b class="cp-ord-n tabular-nums"></b><div class="cp-ord-b"><button type="button" data-mv="-1"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="' + (rtl ? AR.n : AR.p) + '"/></svg></button><button type="button" data-mv="1"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="' + (rtl ? AR.p : AR.n) + '"/></svg></button></div><input type="hidden" name="media_order[]">';
      var im = $('.cp-ord-i', li); if (x.u) { var m = document.createElement(x.v ? 'video' : 'img'); if (x.v) { m.muted = true; m.preload = 'metadata'; } else m.alt = ''; m.draggable = false; m.src = x.u; im.appendChild(m); } else im.textContent = x.n || OT.doc || '';
      $('b', li).textContent = i + 1; $('input', li).value = x.t; var bs = $$('button', li); bs[0].disabled = i === 0; bs[1].disabled = i === it.length - 1; bs[0].setAttribute('aria-label', (OT.up || '').replace('%s', i + 1)); bs[1].setAttribute('aria-label', (OT.down || '').replace('%s', i + 1)); ol.appendChild(li);
    });
    return true;
  }
  if (ordBox) {
    var ordDrag = '';
    ordBox.addEventListener('click', function (e) { var b = e.target.closest('[data-mv]'); if (!b) return; var k = b.closest('li').dataset.k, d = +b.dataset.mv; mMove(k, ord.indexOf(k) + d);
      var li = $$('li', ordBox).filter(function (x) { return x.dataset.k === k; })[0], q = li && $('[data-mv="' + d + '"]', li); if (q && q.disabled) q = $('[data-mv="' + (-d) + '"]', li); if (q) q.focus(); });
    ordBox.addEventListener('dragstart', function (e) { var li = e.target.closest('li'); if (!li) return; ordDrag = li.dataset.k; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); li.classList.add('drag'); });
    ordBox.addEventListener('dragover', function (e) { if (!ordDrag) return; e.preventDefault(); $$('li', ordBox).forEach(function (x) { x.classList.toggle('over', x === e.target.closest('li') && x.dataset.k !== ordDrag); }); });
    ordBox.addEventListener('drop', function (e) { if (!ordDrag) return; e.preventDefault(); e.stopPropagation(); var li = e.target.closest('li'), k = ordDrag; ordDrag = ''; if (li) mMove(k, ord.indexOf(li.dataset.k)); });
    ordBox.addEventListener('dragend', function () { ordDrag = ''; $$('li', ordBox).forEach(function (x) { x.classList.remove('drag', 'over'); }); });
    var ordTm = null; if (window.MutationObserver) new MutationObserver(function () { clearTimeout(ordTm); ordTm = setTimeout(function () { if (drawOrder()) render(); }, 60); }).observe(form, { childList: true, subtree: true });
  }

  /* ---------- 5) معاينة حية لكل حساب ---------- */
  var right = accBox && accBox.closest('.card'), pv = document.createElement('div'); pv.className = 'card p-0 overflow-hidden'; pv.id = 'cp-pv';
  pv.innerHTML = '<div class="flex items-center gap-2 px-4 h-11 border-b border-ink-100"><b class="text-sm text-ink-900 flex-1"></b><div class="flex gap-1 overflow-x-auto" id="cp-tabs" style="scrollbar-width:none"></div></div><div class="p-4 bg-gradient-to-b from-ink-50 to-white"><div class="mx-auto max-w-[340px] rounded-[2.2rem] border-[10px] border-[#0B1912] ring-1 ring-ink-200 bg-ink-100 shadow-2xl overflow-hidden"><div class="h-5 flex justify-center bg-[#0B1912]"><span class="w-20 h-3.5 rounded-b-xl bg-[#0B1912]"></span></div><div id="cp-card" class="p-3 max-h-[60vh] overflow-y-auto" style="scrollbar-width:thin"></div></div></div>';
  pv.querySelector('b').textContent = P.preview;
  if ($('#cp-pvb')) $('#cp-pvb').onclick = function () { render(); pv.scrollIntoView({ behavior: 'smooth', block: 'start' }); };
  var rc = $('#cp-right'); if (rc) { pv.className += ' lg:sticky lg:top-4'; rc.appendChild(pv); } else content.closest('.card').after(pv);
  var tab = null;
  function fmt(t) { return esc(t).replace(/(#[\p{L}\p{N}_]+)/gu, '<span class="text-brand-600">$1</span>').replace(/(https?:\/\/[^\s<]+)/g, '<span class="text-brand-600 underline">$1</span>').replace(/(@[\w.]+)/g, '<span class="text-brand-600">$1</span>'); }
  function render() {
    var s = sel(), tabs = $('#cp-tabs'), card = $('#cp-card'); if (!card) return;
    pv.classList.toggle('cp-pv-empty', !s.length);
    if (!s.length) { tabs.innerHTML = ''; card.innerHTML = '<p class="text-xs text-ink-500 text-center py-6">' + esc(P.pickAcc) + '</p>'; return; }
    if (!tab || !s.some(function (c) { return c.value === tab; })) tab = s[0].value;
    tabs.innerHTML = '';
    s.forEach(function (c) { var b = document.createElement('button'); b.type = 'button'; b.className = 'shrink-0 w-7 h-7 rounded-lg flex items-center justify-center transition ' + (c.value === tab ? 'bg-brand-50 ring-2 ring-brand-500/30' : 'hover:bg-ink-100 opacity-60'); b.innerHTML = P.icons[c.dataset.plat] || ''; b.title = c.dataset.name + ' · ' + (P.plat[c.dataset.plat] || ''); b.onclick = function () { tab = c.value; render(); }; tabs.appendChild(b); });
    var c = s.filter(function (x) { return x.value === tab; })[0], p = c.dataset.plat, txt = textFor(c), kind = (($('input[name="cp_kind"]:checked') || {}).value) || 'post';
    var lim = LIM[p], over = lim && Array.from(txt).length > lim, fold = FOLD[p], long = fold && Array.from(txt).length > fold, shown = long ? Array.from(txt).slice(0, fold).join('') + '… ' : txt;
    var med = mItems().filter(function (x) { return x.u; }).slice(0, 4); // بترتيب النشر نفسه
    var nm = esc(c.dataset.name || ''), un = esc(c.dataset.user || c.dataset.name || '');
    var av = function (z) { return c.dataset.pic ? '<img src="' + esc(c.dataset.pic) + '" class="' + z + ' rounded-full object-cover shrink-0" referrerpolicy="no-referrer">' : '<span class="' + z + ' rounded-full bg-gradient-to-br from-brand-600 to-cyan-500 shrink-0"></span>'; };
    var mtag = function (m, cls) { return m.v ? '<video src="' + esc(m.u) + '" class="' + cls + ' object-cover bg-ink-900" muted playsinline></video>' : '<img src="' + esc(m.u) + '" class="' + cls + ' object-cover">'; };
    var grid = function () { return med.length ? '<div class="grid gap-0.5 ' + (med.length > 1 ? 'grid-cols-2' : '') + '">' + med.map(function (m) { return mtag(m, 'w-full ' + (med.length > 1 ? 'aspect-square' : 'max-h-80')); }).join('') + '</div>' : ''; };
    var body = function (cls, pre) { return txt.trim() ? '<p class="' + cls + ' whitespace-pre-wrap break-words" dir="auto">' + (pre || '') + fmt(shown) + (long ? '<span class="text-ink-500 font-medium">' + esc(P.more) + '</span>' : '') + '</p>' : '<p class="' + cls + ' text-ink-400 italic">' + esc(P.emptyText) + '</p>'; };
    var t = esc(when());
    var I = function (d) { return '<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' + d + '"/></svg>'; };
    var HEART = 'M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z', CMT = 'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z', SEND = 'M22 3L11 13M22 3l-7 18-4-8-8-4z', SAVE = 'M6 3h12v18l-6-4-6 4z', SHR = 'M4 12v7a1 1 0 001 1h14a1 1 0 001-1v-7M16 6l-4-4-4 4M12 2v13', RT = 'M17 2l4 4-4 4M3 11V9a4 4 0 014-4h14M7 22l-4-4 4-4M21 13v2a4 4 0 01-4 4H3';
    var act = function (list) { return list.map(function (x) { return '<span class="flex items-center gap-1">' + I(x[0]) + esc(x[1]) + '</span>'; }).join(''); };
    var html;
    if (kind !== 'post' && /instagram|facebook|tiktok|youtube/.test(p)) {
      var m0 = med[0];
      html = '<div class="relative mx-auto aspect-[9/16] w-full max-w-[300px] rounded-2xl overflow-hidden bg-gradient-to-br from-fuchsia-600 via-brand-600 to-cyan-500 text-white shadow-lg">' + (m0 ? mtag(m0, 'absolute inset-0 w-full h-full') : '') +
        '<div class="absolute inset-0 bg-gradient-to-b from-black/40 via-transparent to-black/70"></div>' +
        (kind === 'story' ? '<div class="absolute top-2 inset-x-2 flex gap-1">' + (med.length > 1 ? med : [1]).map(function (_, i) { return '<span class="h-0.5 flex-1 rounded-full ' + (i ? 'bg-white/40' : 'bg-white') + '"></span>'; }).join('') + '</div>' : '') +
        '<div class="absolute top-5 start-3 end-3 flex items-center gap-2">' + av('w-8 h-8 ring-2 ring-white') + '<b class="text-xs">' + un + '</b><span class="text-[10px] text-white/70">' + esc(kind === 'story' ? P.kStory : P.kReel) + '</span></div>' +
        (kind === 'reel' ? '<div class="absolute end-2 bottom-20 flex flex-col items-center gap-4">' + [HEART, CMT, SEND].map(I).join('') + '</div>' : '') +
        '<div class="absolute bottom-3 start-3 end-12 text-xs leading-5 line-clamp-4" dir="auto">' + (txt.trim() ? fmt(Array.from(txt).slice(0, 160).join('')) : '') + '</div>' +
        (!m0 ? '<div class="absolute inset-0 grid place-items-center text-xs text-white/85 px-6 text-center">' + esc(P.needMedia) + '</div>' : '') + '</div>';
    } else if (p === 'instagram') {
      html = '<div class="bg-white rounded-xl overflow-hidden border border-ink-200"><div class="flex items-center gap-2 px-3 py-2"><span class="p-[2px] rounded-full bg-gradient-to-tr from-amber-400 via-pink-500 to-purple-600">' + av('w-7 h-7 ring-2 ring-white') + '</span><b class="text-xs text-ink-900 flex-1">' + un + '</b><span class="text-ink-500">•••</span></div>' +
        (med.length ? mtag(med[0], 'w-full aspect-square') : '<div class="w-full aspect-square bg-ink-100 grid place-items-center text-xs text-ink-400 px-6 text-center">' + esc(P.igMedia) + '</div>') +
        '<div class="flex items-center gap-3 px-3 pt-2 text-ink-900">' + I(HEART) + I(CMT) + I(SEND) + '<span class="ms-auto">' + I(SAVE) + '</span></div>' + body('px-3 py-2 text-[13px] text-ink-900', '<bdi><b>' + un + '</b></bdi> ') + '<div class="px-3 pb-2 text-[10px] text-ink-400">' + t + '</div></div>';
    } else if (/twitter|threads|bluesky/.test(p)) {
      html = '<div class="bg-white rounded-xl border border-ink-200 p-3 flex gap-2.5">' + av('w-9 h-9') + '<div class="min-w-0 flex-1"><div class="flex items-center gap-1 text-[13px]"><b class="text-ink-900 truncate">' + nm + '</b><span class="text-ink-500 truncate" dir="ltr">@' + un + '</span></div>' +
        body('text-[14px] text-ink-900 mt-0.5') + (med.length ? '<div class="mt-2 rounded-2xl overflow-hidden border border-ink-200">' + grid() + '</div>' : '') + '<div class="flex justify-between mt-2 text-ink-500 max-w-[260px]">' + [CMT, RT, HEART, SHR].map(I).join('') + '</div></div></div>';
    } else if (p === 'linkedin') {
      html = '<div class="bg-white rounded-xl border border-ink-200"><div class="flex gap-2 p-3">' + av('w-11 h-11') + '<div class="min-w-0"><b class="text-[13px] text-ink-900 block truncate">' + nm + '</b><span class="text-[11px] text-ink-500 block">' + t + '</span></div></div>' + body('px-3 pb-2 text-[13px] text-ink-900') + grid() +
        '<div class="flex justify-around border-t border-ink-100 py-1.5 text-[11px] font-medium text-ink-600">' + act([[HEART, P.like], [CMT, P.comment], [RT, P.repost], [SEND, P.send]]) + '</div></div>';
    } else {
      html = '<div class="bg-white rounded-xl border border-ink-200"><div class="flex items-center gap-2.5 p-3">' + av('w-10 h-10') + '<div class="min-w-0 flex-1"><b class="block text-[13px] text-ink-900 truncate">' + nm + '</b><span class="text-[11px] text-ink-500">' + t + '</span></div><span class="text-ink-400">•••</span></div>' + body('px-3 pb-3 text-[14px] text-ink-900') + grid() +
        '<div class="flex justify-around border-t border-ink-100 mx-3 py-1.5 text-[12px] font-medium text-ink-600">' + act([[HEART, P.like], [CMT, P.comment], [SHR, P.share]]) + '</div></div>';
    }
    var custom = textFor(c) !== content.value ? '<p class="mt-2 text-[11px] text-brand-700">' + uic('pencil', 'w-4 h-4 inline-block align-[-3px]') + esc(P.customText) + '</p>' : '';
    card.innerHTML = '<div class="cp-pop">' + html + '</div>' + custom + (over ? '<p class="mt-2 text-[11px] text-red-600">' + esc(P.tooLong.replace('%s', Array.from(txt).length - lim)) + '</p>' : '');
  }

  /* ---------- 6) المواعيد: اختيار سريع + "بعد قد إيه" ---------- */
  var wi = $('#whenInput'), wb = $('#whenBox');
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function local(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  var DL = (document.documentElement.lang || 'ar').slice(0, 2) === 'ar' ? 'ar-u-nu-latn-ca-gregory' : 'en-GB';
  function full(d) { return d.toLocaleString(DL, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }); } // التاريخ كاملًا، فلا يلتبس ترتيب اليوم والشهر في خانة المتصفح
  function relT(d) { var m = Math.round((d - nowC()) / 60000), u = Math.abs(m) < 60 ? [m, 'minute'] : Math.abs(m) < 1440 ? [Math.round(m / 60), 'hour'] : [Math.round(m / 1440), 'day']; try { return new Intl.RelativeTimeFormat(DL).format(u[0], u[1]); } catch (e) { return ''; } }
  function isBlack(d) { var hm = pad(d.getHours()) + ':' + pad(d.getMinutes()); return (P.black || []).some(function (b) { var ds = (b.days || []).map(Number), on = ds.indexOf(d.getDay()) > -1; return b.from < b.to ? on && hm >= b.from && hm < b.to : b.from > b.to && ((on && hm >= b.from) || (ds.indexOf((d.getDay() + 6) % 7) > -1 && hm < b.to)); }); } // فترة تعبر منتصف الليل تخص يومها واليوم التالي
  window.cpBlack = isBlack;
  function xDates() { return $$('#cp-extra input').filter(function (i) { return i.value; }).map(function (i) { return new Date(i.value); }); }
  function txtHash(t) { t = String(t || '').replace(/\s+/g, ' ').trim(); if (!t) return ''; var h = 2166136261; for (var i = 0; i < t.length; i++) h = Math.imul(h ^ t.charCodeAt(i), 16777619) >>> 0; return h.toString(16); }
  var qInfo = null;
  function when() {
    var m = $('.mode:checked'); m = m ? m.value : 'schedule';
    if (m === 'queue' && qInfo && qInfo.next) return P.modes.queue + ': ' + full(new Date(qInfo.next));
    if (m !== 'schedule') return P.modes[m] || '';
    if (!wi || !wi.value) return '';
    var d = new Date(wi.value); if (isNaN(d)) return '';
    return full(d) + ' · ' + (d < nowC() ? P.past : relT(d));
  }
  if (wi && wb) {
    var q = document.createElement('div'); q.className = 'flex flex-wrap gap-1.5 mt-2';
    P.quick.forEach(function (o) { var b = document.createElement('button'); b.type = 'button'; b.className = 'rounded-full border border-ink-200 px-2.5 py-1 text-[11px] text-ink-700 hover:border-brand-400 hover:bg-brand-50 transition'; b.textContent = o[0];
      b.onclick = function () { var d = nowC(); if (o[1] === 'h1') d.setHours(d.getHours() + 1, 0, 0, 0); else if (o[1] === 'h3') d.setHours(d.getHours() + 3, 0, 0, 0); else { var a = o[1].split(':'); d.setDate(d.getDate() + (+a[0])); d.setHours(+a[1], 0, 0, 0); if (d < nowC()) d.setDate(d.getDate() + 1); } wi.value = local(d); wi.dispatchEvent(new Event('input', { bubbles: true })); wi.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { wi.classList.remove('ring-4', 'ring-brand-500/20'); }, 900); };
      q.appendChild(b); });
    wi.after(q);
    var rel = document.createElement('p'); rel.className = 'text-xs font-medium text-brand-700 mt-2'; q.after(rel);
    var paintRel = function () { rel.textContent = when(); var d = new Date(wi.value); rel.classList.toggle('!text-red-600', d < nowC()); };
    wi.addEventListener('input', paintRel); wi.addEventListener('change', paintRel); setInterval(paintRel, 30000); paintRel(); $$('.mode').forEach(function (r) { r.addEventListener('change', paintRel); });
  }
  // شرح الطريقة المختارة وحدها، وأقرب موعد في الطابور قبل الإضافة
  function hint() {
    var el = $('#cp-hint'), m = ($('.mode:checked') || {}).value || '', qh = $('#cp-qhelp'); if (!el) return;
    var t = (P.hint || {})[m] || '';
    if (m === 'queue' && qInfo) t = qInfo.has ? (qInfo.next ? P.qNext.replace('%s', full(new Date(qInfo.next))) + (isBlack(new Date(qInfo.next)) ? ' · ' + P.qBlack : '') : t) : P.qNone;
    if (P.appr && m !== 'draft') t = (t ? t + ' ' : '') + P.apprNote;
    el.textContent = t; el.classList.toggle('hidden', !t); el.classList.toggle('!text-amber-700', m === 'queue' && !!qInfo && (!qInfo.has || (qInfo.next && isBlack(new Date(qInfo.next)))));
    if (qh) qh.classList.toggle('hidden', m !== 'queue');
  }
  var qBox = $('#cp-qsel'), qSel = qBox && qBox.querySelector('select');
  function qList(l) { if (!qSel) return; var v = qSel.options.length > 1 ? qSel.value : qSel.dataset.v; qSel.textContent = ''; (l || []).forEach(function (q) { qSel.add(new Option(q.def ? P.qDef.replace('%s', q.n) : q.n, q.id)); }); if ((l || []).some(function (q) { return q.id === v; })) qSel.value = v; qBox.classList.toggle('hidden', (($('.mode:checked') || {}).value !== 'queue') || (l || []).length < 2); qSel.disabled = (l || []).length < 2; }
  if (qSel) { qSel.disabled = true; qSel.addEventListener('change', function () { qInfo = null; hint(); qLoad(); }); qSel.addEventListener('input', function () { qSel.dataset.v = qSel.value || qSel.dataset.v; }); }
  var modeTouched = false; $$('.mode').forEach(function (r) { r.addEventListener('change', function (e) { if (e.isTrusted) modeTouched = true; hint(); if (qInfo) qList(qInfo.qs); }); });
  var qN = 0; function qLoad() { var my = ++qN, want = qSel ? (qSel.disabled ? qSel.dataset.v : qSel.value) : ''; fetch(location.pathname + '?p=compose&ajax=queue' + (want ? '&q=' + encodeURIComponent(want) : '')).then(function (r) { return r.json(); }).then(function (r) {
    if (my !== qN || !r || !r.ok) return; qInfo = r; hint(); qList(r.qs);
    var cur = $('.mode:checked'), sc = $('.mode[value="schedule"]');
    if (!r.has && !modeTouched && !P.jump && !window.cpRestored && cur && cur.value === 'queue' && sc) { sc.checked = true; sc.dispatchEvent(new Event('change', { bubbles: true })); } // لا طابور مفعّل: الاختيار الافتراضي «جدولة»
    summary();
  }).catch(function () {}); }
  hint(); setTimeout(qLoad, 50);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && qInfo && !qInfo.has) qLoad(); });
  // أنماط النشر كبطاقات
  $$('.mode').forEach(function (r) { var l = r.closest('label'); l.classList.add('cp-mode'); r.classList.add('accent-brand-600'); });

  /* ---------- 7) ملخص قبل التنفيذ ---------- */
  var sb = $('#submitBtn'), sum = $('#cp-sum') || document.createElement('div');
  if (!$('#cp-sum')) { sum.className = 'rounded-xl bg-ink-50 border border-ink-200 p-3 text-xs text-ink-600 space-y-1'; if (sb) sb.parentNode.insertBefore(sum, sb.parentNode.firstChild); }
  function extras() { return $$('#cp-extra input').filter(function (i) { return i.value; }).length; }
  function steps(s, m, issues) {
    var okAcc = s.length > 0 || (m && m.value === 'draft'), okTxt = !!(content.value.trim() || files.length || $$('input[name="lib_media[]"],input[name="keep_media[]"],input[name="ai_media[]"]').length), okWhen = !(m && m.value === 'schedule' && wi && (!wi.value || new Date(wi.value) < nowC()));
    var st = { acc: okAcc, txt: okTxt && !issues.some(function (x) { return x !== P.past && x !== P.emptyText && x !== P.ytVid; }), when: okWhen && okAcc && okTxt };
    $$('#cp-steps .cp-st').forEach(function (b) {
      var ok = st[b.dataset.go];
      b.className = 'cp-st inline-flex items-center gap-1 rounded-full border px-2.5 py-1 transition ' + (ok ? 'border-lime-300 bg-lime-50 text-lime-800' : 'border-ink-200 text-ink-500 hover:border-brand-300');
      $('.cp-ic', b).textContent = ok ? '✓' : ({ acc: 1, txt: 2, when: 3 })[b.dataset.go];
    });
    var t = $('#cp-go-t'); if (t && m) { var n = 1 + (m.value === 'schedule' ? extras() : 0); t.textContent = P.appr && m.value !== 'draft' ? P.apprGo : m.value === 'schedule' && n > 1 ? P.goN.replace('%s', n) : (P.goT[m.value] || t.textContent); }
    return st.acc && st.txt && st.when;
  }
  $$('#cp-steps .cp-st').forEach(function (b) {
    b.onclick = function () { var el = b.dataset.go === 'acc' ? accBox : b.dataset.go === 'txt' ? content : (wi || $('.mode')); if (!el) return; el.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(function () { (b.dataset.go === 'txt' ? content : el).focus && (b.dataset.go === 'txt' ? content : el).focus({ preventScroll: true }); }, 350); var card = el.closest('.card'); if (card) { card.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { card.classList.remove('ring-4', 'ring-brand-500/20'); }, 1200); } };
  });
  // «اكتب نص المنشور» مايظهرش كخطأ أحمر أول ما الصفحة تفتح: بس بعد ما المستخدم يبدأ (يكتب، يختار حساب، أو يدوس تنفيذ)
  var touched = false; function touch() { if (!touched) { touched = true; summary(); } }
  document.addEventListener('change', function (e) { if (e.target.closest && e.target.closest('.acc')) touch(); }, true);
  if (form) form.addEventListener('submit', function () { touched = true; }, true);
  content.addEventListener('input', touch, { once: true });
  function summary() {
    var s = sel(), m = $('.mode:checked'), issues = [];
    s.forEach(function (c) { var l = LIM[c.dataset.plat]; if (l && Array.from(textFor(c)).length > l) issues.push((P.plat[c.dataset.plat] || '') + ': ' + P.tooLong.replace('%s', Array.from(textFor(c)).length - l)); });
    // الصور/الفيديو من 3 أماكن: رفع من الجهاز، المكتبة، أو صور الذكاء الاصطناعي
    var mc = mediaCount(), hasMedia = mc.all || $$('input[name="keep_media[]"]').length;
    var pub = m && m.value !== 'draft', empty = !content.value.trim() && !hasMedia, ytNo = pub && s.some(function (c) { return c.dataset.plat === 'youtube'; }) && !mc.vids && !$$('#libMedia [data-keep] video').length;
    // رسالة واحدة تناسب الحسابات المختارة: لا نطلب نصًا أو صورة ممن اختار منصة لا تقبلهما
    var needM = pub && s.some(function (c) { return ['instagram', 'tiktok', 'pinterest'].indexOf(c.dataset.plat) > -1; });
    if ((touched || s.length) && empty && !ytNo && !needM) issues.push(P.emptyText);
    if (m && m.value !== 'draft') {
      var need = []; s.forEach(function (c) { var pn = P.plat[c.dataset.plat] || c.dataset.plat; if (['instagram', 'tiktok', 'pinterest'].indexOf(c.dataset.plat) > -1 && need.indexOf(pn) < 0) need.push(pn); });
      if (need.length && !hasMedia && !ytNo) issues.push(P.needMediaFor.replace('%s', need.join('، '))); // رسالة تسمّي المنصة، لا رسالة الستوري
      if (ytNo) issues.push(hasMedia ? P.needVideo : P.ytVid);
    }
    if (m && m.value === 'schedule' && wi && new Date(wi.value) < nowC()) issues.push(P.past);
    if (m && m.value === 'schedule' && xDates().some(function (d) { return d < nowC(); })) issues.push(P.pastX);
    steps(s, m, issues);
    $$('#cp-extra .cp-x').forEach(function (r) { var i = $('input', r), l = $('.cp-x-l', r); if (!l) { l = document.createElement('span'); l.className = 'cp-x-l basis-full text-[11px]'; r.classList.add('flex-wrap'); r.appendChild(l); } var d = new Date(i.value), bad = i.value && (d < nowC() || isBlack(d)); l.textContent = i.value ? full(d) + (d < nowC() ? ' · ' + P.past : isBlack(d) ? ' · ' + P.cBlack : '') : ''; l.classList.toggle('text-red-600', !!bad); l.classList.toggle('text-ink-500', !bad); });
    var ex = m && m.value === 'schedule' ? extras() : 0;
    sum.innerHTML = '<div class="flex items-center gap-1 flex-wrap"><b class="text-ink-900">' + esc(m && m.value === 'draft' ? P.draftOf.replace('%s', s.length) : s.length ? P.onN.replace('%s', s.length) : P.pickAcc) + '</b>' + s.map(function (c) { return P.icons[c.dataset.plat] || ''; }).join('') + (m && m.value !== 'draft' ? '<span class="text-ink-400 mx-1">·</span><span>' + esc(when() || P.modes[m.value] || '') + '</span>' : '') + (ex ? '<span class="rounded-full bg-brand-50 text-brand-700 px-1.5 text-[10px]">' + esc(P.extraN.replace('%s', ex)) + '</span>' : '') + '</div>' + issues.map(function (x) { return '<div class="' + (!touched && empty ? 'text-ink-600' : 'text-red-600') + '">' + uic('alert', 'w-4 h-4 inline-block align-[-3px]') + '' + esc(x) + '</div>'; }).join('');
  }

  /* ---------- 8) مسودة تلقائية + Ctrl+Enter + تحذير الخروج ---------- */
  var DK = 'cp_draft_' + (P.ws || '') + (P.uid ? '_' + P.uid : '') + (P.edit ? '_e' + P.edit : ''), sending = false, tm = null;
  // صور المسودة: صور المكتبة بتتحفظ كبيانات، وملفات الجهاز في IndexedDB
  var idb = function (mode, fn) { try { var rq = indexedDB.open('cp_drafts', 1); rq.onupgradeneeded = function () { rq.result.createObjectStore('f'); }; rq.onsuccess = function () { var tx = rq.result.transaction('f', mode); fn(tx.objectStore('f')); }; } catch (e) {} };
  var putFiles = function (list) { idb('readwrite', function (st) { list.length ? st.put(list.map(function (f) { return { b: f, n: f.name, t: f.type }; }), DK) : st.delete(DK); }); };
  var getFiles = function (cb) { idb('readonly', function (st) { var g = st.get(DK); g.onsuccess = function () { cb((g.result || []).map(function (x) { try { return new File([x.b], x.n, { type: x.t }); } catch (e) { return null; } }).filter(Boolean)); }; }); };
  var libItems = function () { return [].slice.call(document.querySelectorAll('#libMedia > div')).map(function (w) { var i = w.querySelector('input[name="lib_media[]"]'), m = w.querySelector('img, video'); return i && +i.value > 0 ? { id: +i.value, url: m ? (m.getAttribute('src') || '').replace(/#t=.*$/, '') : '', thumb: m && m.tagName === 'IMG' ? m.getAttribute('src') : '', kind: m && m.tagName === 'VIDEO' ? 'video' : 'image', name: w.title || '', alt: w.dataset.alt || '', bank: w.dataset.bank ? 1 : 0 } : null; }).filter(Boolean); };
  // حقول النموذج الأخرى (طريقة النشر، الموعد، إعدادات كل حساب، نسخة B، التكرار) تُحفظ مع المسودة
  var SKIP = { '': 1, sent_at: 1, _csrf: 1, _pn: 1, content: 1, 'accounts[]': 1, 'media[]': 1, 'lib_media[]': 1, 'keep_media[]': 1, 'ai_media[]': 1, 'extra_when[]': 1, action: 1, edit_id: 1 };
  function fieldVals() { var out = []; [].slice.call(form.elements).forEach(function (el) { if (!el.name || SKIP[el.name] || /^(file|submit|button|hidden)$/.test(el.type)) return; if (el.type === 'checkbox' || el.type === 'radio') out.push([el.name, el.value, el.checked ? 1 : 0]); else if (el.value !== '') out.push([el.name, el.value]); }); return out; }
  function fieldSet(list) { (list || []).forEach(function (r) { [].slice.call(form.elements).forEach(function (el) { if (el.name !== r[0]) return; if (el.type === 'checkbox' || el.type === 'radio') { if (el.value === r[1]) { var was = el.checked; el.checked = !!r[2]; if (was !== el.checked) el.dispatchEvent(new Event('change', { bubbles: true })); } } else if (!/^(file|hidden)$/.test(el.type)) { el.value = r[1]; el.dispatchEvent(new Event('input', { bubbles: true })); } }); }); }
  var remoteVids = function () { return $$('#cpRemoteMedia input[name="keep_media[]"]').map(function (i) { return i.value; }); };
  // فيديو رُفع مباشرة من قبل: يعود ببطاقته ورابطه دون رفع جديد
  function restoreVid(json) { var o; try { o = JSON.parse(json); } catch (e) { return; } if (!o || !/^https:\/\//i.test(o.url || '') || $$('#cpRemoteMedia input[name="keep_media[]"]').some(function (i) { return i.value === json; })) return;
    var card = document.createElement('div'); card.className = 'relative w-40 rounded-xl border border-ink-200 bg-white overflow-hidden shadow-sm';
    card.innerHTML = '<video muted preload="metadata" class="w-full object-cover" style="height:5.5rem;background:#081510"></video><div class="p-2 text-[11px] text-ink-500"></div><button type="button" class="absolute top-1 end-1 w-6 h-6 rounded-full text-xs" style="background:rgba(8,21,16,.7);color:#fff;line-height:1">×</button>';
    card.querySelector('video').src = o.url + '#t=0.5'; card.querySelector('div').textContent = P.vidDone; card.querySelector('button').setAttribute('aria-label', P.remove);
    var inp = document.createElement('input'); inp.type = 'hidden'; inp.name = 'keep_media[]'; inp.value = json; card.appendChild(inp);
    card.querySelector('button').onclick = function () { card.remove(); mediaWarn(); render(); summary(); saveDraft(); };
    remoteBox().appendChild(card); }
  var filesDirty = true; // ملفات الصور تُكتب في IndexedDB عند تغيّرها فقط، لا مع كل حرف
  var bankOf = function () { var g = document.getElementById('cp-bank-tag'), i = g && g.querySelector('input'); return i && +i.value > 0 ? [+i.value, g.dataset.t || g.querySelector('span').textContent] : null; }; // المنشور المسحوب من المخزون
  function draftObj() { return { b: bankOf(), t: content.value, a: sel().map(function (c) { return c.value; }), m: libItems(), nf: files.length, f: fieldVals(), x: $$('#cp-extra input').map(function (i) { return i.value; }).filter(Boolean), k: P.edit ? [] : remoteVids(), o: mItems().map(function (x) { return x.t; }), at: Date.now() }; }
  function saveDraft() {
    clearTimeout(tm); tm = setTimeout(function () {
      var o = draftObj();
      if (!o.t.trim() && !o.m.length && !o.nf && !o.k.length) { store.set(DK, ''); putFiles([]); filesDirty = false; $('#cp-draft').textContent = ''; return; }
      store.set(DK, JSON.stringify(o)); if (filesDirty) { putFiles(files); filesDirty = false; } $('#cp-draft').textContent = '✎ ' + P.draftSaved;
    }, 500);
  }
  window.cpSaveDraft = saveDraft;
  var lmBox = document.getElementById('libMedia'); if (lmBox && window.MutationObserver) new MutationObserver(function () { if (!restoring) saveDraft(); }).observe(lmBox, { childList: true });
  var restoring = false;
  // المسودة تُحذف بعد نجاح النشر فقط (لو الجلسة انتهت أو النت فصل، النص يفضل محفوظ)
  if (/[?&]done=1/.test(location.search) && document.getElementById('cp-done')) { store.set(DK, ''); putFiles([]); } // بعد نجاح فعلي فقط، لا عند كل تحميل للرابط
  var saved = null; try { saved = JSON.parse(store.get(DK) || 'null'); } catch (e) {}
  // الصفحة عادت بخطأ قبل رفع الملفات (أو بعد «افحص بس»): صور الجهاز المختارة تعود من النسخة المحلية
  if (P.refill && saved && saved.nf && !files.length) getFiles(function (fs) { if (fs.length) { restoring = true; setFiles(files.concat(fs)); setTimeout(function () { restoring = false; }, 300); } });
  if (saved && (saved.t || (saved.m || []).length || saved.nf || (saved.k || []).length) && !content.value.trim() && Date.now() - saved.at < 7 * 864e5) {
    var bn = document.createElement('div'); bn.className = 'mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm';
    bn.innerHTML = '<span class="flex-1 text-amber-900"></span><button type="button" class="r btn-primary !py-1.5 !text-xs"></button><button type="button" class="x btn-ghost !py-1.5 !text-xs"></button>';
    var nM = (saved.m || []).length + (saved.nf || 0) + (saved.k || []).length; bn.querySelector('span').textContent = P.restore + ' «' + (saved.t || '').slice(0, 60) + ((saved.t || '').length > 60 ? '…' : '') + '»' + (nM ? ' + ' + nM + ' 🖼' : ''); bn.querySelector('.r').textContent = P.restoreBtn; bn.querySelector('.x').textContent = P.discard;
    form.before(bn);
    bn.querySelector('.r').onclick = function () { restoring = true; ordWant = files.length ? [] : saved.o || []; window.cpRestored = true; window.cpRestoring = true; setTimeout(function () { window.cpRestoring = false; }, 300); document.querySelectorAll('input.acc').forEach(function (c) { if (c.checked && (saved.a || []).indexOf(c.value) < 0) { c.checked = false; c.dispatchEvent(new Event('change', { bubbles: true })); } }); /* حسابات المسودة بس */ if (saved.b && window.cpBankSet) window.cpBankSet(saved.b[0], saved.b[1]); (saved.m || []).forEach(function (f) { if (window.cpAddLib) window.cpAddLib(f); }); if (saved.nf) getFiles(function (fs) { if (fs.length) setFiles(files.concat(fs)); }); setTimeout(function () { restoring = false; }, 300); content.value = saved.t || ''; accs.forEach(function (c) { if ((saved.a || []).indexOf(c.value) > -1 && !c.checked) { c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); } }); fieldSet(saved.f); (saved.x || []).forEach(function (v) { addExtra(v); }); (saved.k || []).forEach(restoreVid); content.dispatchEvent(new Event('input', { bubbles: true })); bn.remove(); content.focus(); };
    bn.querySelector('.x').onclick = function () { store.set(DK, ''); putFiles([]); bn.remove(); };
  }
  // النقص يظهر عند مكانه، وننتقل إليه، ويزول عند أول تعديل
  function errAt(el, msg) { var o = document.getElementById('cp-e1'); if (o) o.remove(); if (window.fxToast) fxToast(msg, 'error'); if (!el) return;
    o = document.createElement('p'); o.id = 'cp-e1'; o.className = 'cp-e1'; o.setAttribute('role', 'alert'); o.textContent = msg; if (el === accBox) el.before(o); else el.after(o);
    if (el === content) { el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', 'cp-e1'); } var f = el === accBox ? $('.acc', el) : el === content ? el : null; if (f) f.focus({ preventScroll: true }); o.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  function errOff() { var o = document.getElementById('cp-e1'); if (o) { o.remove(); content.removeAttribute('aria-invalid'); content.removeAttribute('aria-describedby'); } }
  form.addEventListener('input', errOff); form.addEventListener('change', errOff); if (lmBox && window.MutationObserver) new MutationObserver(errOff).observe(lmBox, { childList: true });
  var LK = 'cp_last_acc_' + (P.ws || '');
  form.addEventListener('submit', function (e) {
    var a = e.submitter, m = $('.mode:checked');
    var real = !a || a.value !== 'validate'; // "تنفيذ/نشر" مش "افحص بس"
    // الفيديو لسه بيترفع؟ منمنعش النشر — ده السبب اللي كان بيخلّي المنشور يتبعت من غير ميديا فيطلع خطأ ويحس إنه "بيحمل ومابينشرش"
    if (real && (window.cpVidPending || 0) > 0) { // يشمل المسودة: حفظها الآن يُسقط الفيديو بلا تنبيه
      e.preventDefault();
      var msg = P.vidWait;
      if (window.fxToast) fxToast(msg, 'error'); else alert(msg);
      return;
    }
    if (real && document.querySelector('#cpRemoteMedia [data-failed]')) { // فيديو فشل رفعه: لا يُنشر المنشور بدونه دون علم صاحبه
      e.preventDefault(); if (window.fxToast) fxToast(P.vidFailed, 'error'); else alert(P.vidFailed);
      return;
    }
    var live = real && (!m || m.value !== 'draft'), mcS = mediaCount(), hasM = mcS.all || $$('input[name="keep_media[]"]').length;
    var yt1 = sel().length && !sel().some(function (c) { return c.dataset.plat !== 'youtube'; });
    if (accs.length && (!m || m.value !== 'draft') && !sel().length) { e.preventDefault(); return errAt(accBox, P.errAcc); }
    if (!content.value.trim() && !hasM && !yt1 && (!live || !sel().some(function (c) { return ['instagram', 'tiktok', 'pinterest'].indexOf(c.dataset.plat) > -1; }))) { e.preventDefault(); return errAt(content, P.errTxt); }
    if (live && !(mcS.all || $$('input[name="keep_media[]"]').length)) { // نقص الوسائط يُقال هنا قبل إعادة تحميل الصفحة
      var nd = []; sel().forEach(function (c) { var pn = P.plat[c.dataset.plat] || c.dataset.plat; if (['instagram', 'tiktok', 'pinterest'].indexOf(c.dataset.plat) > -1 && nd.indexOf(pn) < 0) nd.push(pn); });
      if (nd.length) { e.preventDefault(); return errAt(document.getElementById('libMedia') || content, P.needMediaFor.replace('%s', nd.join('، '))); }
    }
    var ttc = live ? sel().filter(function (c) { return c.dataset.plat === 'tiktok'; }).map(function (c) { return document.querySelector('.panel[data-acc="' + c.value + '"] input[name$="[consent]"]'); }).filter(function (i) { return i && !i.checked; }) : [];
    // نافذة واحدة: تأكيد «الآن» بأسماء الحسابات، وإقرار تيك توك، وكل تنبيه يخص الموعد أو التكرار
    var mv = m ? m.value : 'schedule';
    if (live && mv === 'schedule' && ((wi && (!wi.value || new Date(wi.value) < nowC())) || xDates().some(function (d) { return d < nowC(); }))) {
      e.preventDefault(); var pm = wi && (!wi.value || new Date(wi.value) < nowC()) ? P.past : P.pastX; if (window.fxToast) fxToast(pm, 'error'); if (wi) { if (pm === P.pastX) { var dt = $('#cp-extra').closest('details'); if (dt) dt.open = true; } wi.scrollIntoView({ behavior: 'smooth', block: 'center' }); } return;
    }
    if (real && form.dataset.cpOk !== '1' && window.fxAsk) {
      var w = [], names = sel().map(function (c) { return '• ' + (c.dataset.name || c.dataset.user || '') + ' (' + (P.plat[c.dataset.plat] || c.dataset.plat) + ')'; });
      if (mv === 'now' && isBlack(nowC())) w.push(P.nBlack);
      if (mv === 'schedule' && wi && isBlack(new Date(wi.value))) w.push(P.cBlack + '.');
      if (mv === 'schedule' && wi && new Date(wi.value) - nowC() > 366 * 864e5) w.push(P.farW);
      if (mv === 'queue' && qInfo && qInfo.next && isBlack(new Date(qInfo.next))) w.push(P.qBlack);
      if (mv === 'schedule') { var xb = xDates().filter(isBlack).length; if (xb) w.push(P.xBlack.replace('%s', xb)); } else if (extras()) w.push(P.xLost.replace('%s', extras()));
      if (live && !P.edit) { var hh = txtHash(content.value), ids = sel().map(function (c) { return c.value; }), rc = hh ? (P.recent || []).filter(function (r) { return r.h === hh && r.a.some(function (x) { return ids.indexOf(x) > -1; }); }).pop() : null; if (rc) w.push(P.dupW.replace('%s', relT(new Date(nowC() - Math.max(1, rc.m) * 60000)))); }
      var ro = form.querySelector('[name="rec[on]"]'); if (live && ro && ro.checked && sel().some(function (c) { return /^(youtube|tiktok)$/.test(c.dataset.plat); })) w.push(P.recW);
      if (mv === 'now' || w.length || ttc.length) {
        e.preventDefault();
        var msg2 = (mv === 'now' ? [(P.appr ? P.confirmAppr : P.confirmNow) + '\n' + names.join('\n')] : []).concat(w.length ? [w.map(function (x) { return '⚠ ' + x; }).join('\n')] : [], ttc.length ? [P.ttAsk] : []).join('\n\n');
        fxAsk(msg2, { title: ttc.length && mv !== 'now' && !w.length ? P.ttAskT : P.askT, ok: ttc.length ? P.ttYes : P.appr ? P.apprGo : mv === 'now' ? P.goT.now : P.goOn, cancel: P.back }).then(function (ok) { if (!ok) return; ttc.forEach(function (i) { i.checked = true; }); form.dataset.cpOk = '1'; form.requestSubmit(a && a.form === form ? a : undefined); delete form.dataset.cpOk; /* لو أوقف المتصفح الإرسال لا تبقى الموافقة لمحاولة لاحقة */ });
        return;
      }
    }
    delete form.dataset.cpOk;
    if (real && form.elements.sent_at) form.elements.sent_at.value = local(nowC());
    if (a && a.value === 'validate') { sending = true; clearTimeout(tm); var o1 = draftObj(); if (o1.t.trim() || o1.m.length || o1.nf || o1.k.length) { store.set(DK, JSON.stringify(o1)); if (filesDirty) { putFiles(files); filesDirty = false; } } } // الفحص تنقّل عادي، والنسخة المحلية تُحدَّث ليعود ما اختير بعده
    if (real) {
      sending = true; clearTimeout(tm); var o2 = draftObj(); if (o2.t.trim() || o2.m.length || o2.nf || o2.k.length) { store.set(DK, JSON.stringify(o2)); if (filesDirty) { putFiles(files); filesDirty = false; } } store.set(LK, JSON.stringify(sel().map(function (c) { return c.value; })));
      // حالة واضحة أثناء النشر بدل سبينر ميت: نقفل الزرار ونعرض "جارٍ النشر…" (مش بنعطّل الحقول عشان متتشالش من الـ POST)
      var sb = document.getElementById('submitBtn'), gt = document.getElementById('cp-go-t');
      if (sb) { sb.setAttribute('aria-busy', '1'); sb.style.pointerEvents = 'none'; sb.style.opacity = '.75'; }
      if (gt) gt.textContent = (m && m.value === 'draft') ? P.saving : P.publishing;
    }
  });
  // الحسابات اللي استخدمتها آخر مرة بتتعلم لوحدها (لو الصفحة فاضية)
  (function () {
    if (sel().length) return;
    var last = null; try { last = JSON.parse(store.get(LK) || 'null'); } catch (e) {}
    if (!last || !last.length) return;
    var hit = accs.filter(function (c) { return last.indexOf(c.value) > -1; });
    if (!hit.length) return;
    hit.forEach(function (c) { c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); });
    var n = document.createElement('div'); n.className = 'flex items-center gap-2 text-[11px] text-ink-500 mb-2';
    n.innerHTML = '<span>✓ ' + esc(P.lastAcc) + '</span><button type="button" class="link ms-auto">' + esc(P.clearAcc) + '</button>';
    n.querySelector('button').onclick = function () { hit.forEach(function (c) { c.checked = false; c.dispatchEvent(new Event('change', { bubbles: true })); }); n.remove(); };
    if (accBox) accBox.before(n);
  })();
  // "منشور تاني بنفس الحسابات" بعد النجاح
  var again = $('#cp-again'); if (again) again.onclick = function () { $('#cp-done').remove(); content.value = ''; content.dispatchEvent(new Event('input', { bubbles: true })); content.focus(); history.replaceState(null, '', location.pathname + '?p=compose'); };

  /* ---------- بعد «الآن»: حالة كل منصة كما تردّ، لا «نُشر» قبل التأكد ---------- */
  (function () {
    var box = $('#cp-st-rows'); if (!box) return; var ttl = $('#cp-done .font-bold'), badge = $('#cp-done > div > span'), n = 0, fails = 0, t0 = ttl ? ttl.textContent : '';
    var nameOf = function (id) { var c = accs.filter(function (x) { return x.value === id; })[0]; return c ? c.dataset.name || '' : ''; };
    function draw(rows) {
      var k = function (s) { return s === 'published' ? 'published' : /^(failed|cancelled)$/.test(s) ? 'failed' : 'wait'; };
      box.innerHTML = rows.map(function (r) { var s = k(r.s), c = s === 'published' ? 'border-lime-300 bg-lime-50 text-lime-800' : s === 'failed' ? 'border-red-200 bg-red-50 text-red-700' : 'border-ink-200 bg-white text-ink-600', b = (P.icons[r.p] || '') + '<span>' + esc(nameOf(r.a) || P.plat[r.p] || r.p) + '</span><b>' + esc(P.stT[s]) + '</b>' + (s === 'failed' && r.e ? '<span class="basis-full">' + esc(r.e) + '</span>' : '');
        return r.u ? '<a target="_blank" rel="noopener" href="' + esc(r.u) + '" class="inline-flex flex-wrap items-center gap-1.5 rounded-xl border px-2.5 py-1 ' + c + '">' + b + '</a>' : '<span class="inline-flex flex-wrap items-center gap-1.5 rounded-xl border px-2.5 py-1 ' + c + '">' + b + '</span>'; }).join(''); if (window.MO) MO.light([].slice.call(box.querySelectorAll('.border-lime-300')));
      var ok = rows.filter(function (r) { return k(r.s) === 'published'; }).length, bad = rows.filter(function (r) { return k(r.s) === 'failed'; }).length, wait = rows.length - ok - bad;
      if (rows.length && !wait && ttl) { ttl.textContent = !bad ? P.stAll : ok ? P.stSome : P.stNone; if (bad && badge) { badge.textContent = '!'; badge.classList.remove('bg-lime-500'); badge.classList.add('bg-red-600'); } }
      return rows.length && !wait;
    }
    if (badge && P.stMode === 'now') badge.textContent = '…';
    function fin(d) { if (d && badge && badge.textContent === '…') badge.textContent = '✓'; return d; }
    if (P.rows && P.rows.length && fin(draw(P.rows))) return;
    (function poll() { setTimeout(function () { fetch(location.pathname + '?p=compose&ajax=state').then(function (r) { return r.json(); }).then(function (r) { if (!r.ok) throw 0; if (r.rows.length && fin(draw(r.rows))) return; again2(); }).catch(function () { fails++; again2(); }); }, n < 4 ? 3000 : 10000);
      function again2() { n++; if (n < 24 && fails < 4) return poll(); var p = document.createElement('p'); p.className = 'basis-full text-ink-600'; p.textContent = P.stSlow; box.appendChild(p); } })();
  })();
  (function () { var el = $('#cp-xrun'); if (!el) return; var bad = 0;
    (function poll() { setTimeout(function () { fetch(location.pathname + '?p=compose&ajax=xrun').then(function (r) { return r.json(); }).then(function (r) { var x = r.run; if (!x || x.id !== el.dataset.run) { bad = 5; throw 0; }
      el.textContent = (x.end ? P.xEnd : P.xProg).replace('%1$s', x.ok).replace('%2$s', x.n) + ((x.bad || []).length ? ' · ' + P.xBad + ' ' + x.bad.join('، ') : '');
      el.classList.toggle('!text-red-600', !!(x.bad || []).length); if (x.end) return; if (r.now - x.at > 150) { el.textContent = P.xStop; el.classList.add('!text-red-600'); return; } poll(); }).catch(function () { if (++bad < 5) return poll(); el.textContent = P.xCheck; }); }, 2000); })();
  })();

  /* ---------- مواعيد إضافية لنفس المنشور ---------- */
  var xbox = $('#cp-extra');
  function addExtra(v) {
    if (!xbox || $$('input', xbox).length >= 60) return;
    if (v && (v === (wi && wi.value) || $$('input', xbox).some(function (i) { return i.value === v; }))) return; // مفيش ميعاد مكرر
    var row = document.createElement('div'); row.className = 'cp-x flex items-center gap-1.5';
    row.innerHTML = '<input type="datetime-local" data-dp-now name="extra_when[]" class="input !mt-0 !h-9 text-sm" dir="ltr" aria-label="' + esc(P.whenL) + '"><button type="button" class="cp-x-del w-8 h-8 rounded-lg text-ink-400 hover:bg-red-50 hover:text-red-600" aria-label="' + esc(P.remove) + '">✕</button>';
    $('input', row).value = v || ''; xbox.appendChild(row); if (!v) $('input', row).focus(); summary();
  }
  if (xbox) {
    xbox.addEventListener('click', function (e) { var d = e.target.closest('.cp-x-del'); if (d) { d.closest('.cp-x').remove(); summary(); } });
    xbox.addEventListener('input', summary);
    $$('.cp-x-add').forEach(function (b) {
      b.onclick = function () {
        var base = wi && wi.value ? new Date(wi.value) : nowC(), last = $$('input', xbox).map(function (i) { return i.value ? new Date(i.value) : null; }).filter(Boolean).reduce(function (a, d) { return d > a ? d : a; }, base); // آخر ميعاد (مش آخر صف)
        var k = b.dataset.add, plus = function (d, days) { var x = new Date(d); x.setDate(x.getDate() + days); return local(x); };
        if (k === 'custom') addExtra(plus(last, 1));
        else if (k === 'd1') addExtra(plus(last, 1));
        else if (k === 'd7') addExtra(plus(last, 7));
        else if (k === 'w4') { for (var i = 1; i <= 4; i++) addExtra(plus(last, 7 * i)); } // بيكمّل بعد آخر ميعاد، فالضغطة التانية بتجيب الشهر اللي بعده
        b.classList.add('!border-brand-500', '!bg-brand-50'); setTimeout(function () { b.classList.remove('!border-brand-500', '!bg-brand-50'); }, 600);
      };
    });
    var rg = $('#cp-rep-go'), rgT = rg ? rg.textContent : '', rk = $('#cp-rep-k');
    if (rk) rk.addEventListener('change', function () { var d = rk.value === 'd'; $('#cp-rep-n').classList.toggle('hidden', !d); $('#cp-rep-u').classList.toggle('hidden', !d); });
    if (rg) rg.onclick = function () {
      var have = $$('input', xbox).filter(function (i) { return i.value; }).length;
      if (have && !rg.dataset.ok) { (window.fxAsk ? fxAsk(P.repQ) : Promise.resolve(confirm(P.repQ))).then(function (ok) { if (!ok) return; rg.dataset.ok = '1'; rg.onclick(); }); return; } // لا تُمسح مواعيد أُضيفت يدويًا دون سؤال
      delete rg.dataset.ok;
      var n = Math.max(1, Math.min(365, +$('#cp-rep-n').value || 1)), c = Math.max(1, Math.min(60, +$('#cp-rep-c').value || 1));
      var base = wi && wi.value ? new Date(wi.value) : nowC();
      xbox.innerHTML = ''; // التكرار بيبدل المواعيد الإضافية
      var kind = ($('#cp-rep-k') || {}).value || 'd';
      for (var i = 1; i < c; i++) {
        var x = new Date(base);
        if (kind === 'w') x.setDate(x.getDate() + 7 * i);
        else if (kind === 'm') { var dd = base.getDate(); x.setDate(1); x.setMonth(base.getMonth() + i); x.setDate(Math.min(dd, new Date(x.getFullYear(), x.getMonth() + 1, 0).getDate())); }
        else if (kind === 'mf') { x.setDate(1); x.setMonth(base.getMonth() + i); }
        else x.setDate(x.getDate() + n * i);
        addExtra(local(x));
      }
      summary(); rg.textContent = '✓'; setTimeout(function () { rg.textContent = rgT; }, 1200);
    };
  }
  (function () { var kb = document.querySelector('#submitBtn kbd'); if (kb && /Mac|iPhone|iPad/.test(navigator.platform || '')) kb.textContent = '⌘ ↵'; })();
  (function () { var fab = function () { return document.querySelector('button[data-cp-toggle].fixed.rounded-full'); }; content.addEventListener('focus', function () { var f = fab(); if (f && window.innerWidth < 1024) f.style.display = 'none'; }); content.addEventListener('blur', function () { setTimeout(function () { var f = fab(); if (f) f.style.display = ''; }, 200); }); })();
  window.addEventListener('beforeunload', function (e) { if (!sending && content.value.trim() && !store.get(DK)) { e.preventDefault(); e.returnValue = ''; } });
  document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && sb && (!e.target.closest || !e.target.closest('dialog,[role=dialog],.mk-dlg') && (!e.target.form || e.target.form === sb.form))) { /* الاختصار للفورم الأساسي بس */ e.preventDefault(); if (!sb.getAttribute('aria-busy')) sb.click(); } });

  /* ---------- تشغيل ---------- */
  function all() { limits(); render(); summary(); if (typeof paintChips === 'function') paintChips(); drawMediaWarn(); }
  function drawMediaWarn() { mediaWarn(); }
  var soonT; function paintSoon() { clearTimeout(soonT); soonT = setTimeout(function () { render(); summary(); }, 120); } // أثناء الكتابة: رسم واحد بعد توقف قصير
  form.addEventListener('input', function (e) { if (e.target === content || /\[custom\]/.test(e.target.name || '')) { limits(); paintSoon(); saveDraft(); } if (e.target === wi) { render(); summary(); } });
  form.addEventListener('change', function (e) { if (e.target.classList.contains('acc') || e.target.classList.contains('mode')) { all(); saveDraft(); } });
  setInterval(function () { render(); summary(); }, 30000);
  // المعاينة بتتحدث مع صور المكتبة والصور المتولدة كمان
  ['libMedia', 'hf-results'].forEach(function (id) { var el = document.getElementById(id); if (el) new MutationObserver(function () { render(); }).observe(el, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-on'] }); });
  all();
})();

/* منشور جديد: أزرار ذكاء اصطناعي ظاهرة، دايرة الحروف، الحسابات المختارة فوق النص، والخانة بتكبر مع الكتابة */
(function () {
  var ta = document.getElementById('content'), ed = document.querySelector('.cp-editor'); if (!ta || !ed) return;
  var P = window.CPX || {}, bar = ed.querySelector('.border-t');
  var LIM = window.CP_LIM || {};
  var ring = document.createElement('span'); ring.className = 'inline-flex items-center gap-1 text-[11px] tabular-nums text-ink-500'; ring.id = 'cp-ring';
  ring.innerHTML = '<svg viewBox="0 0 36 36" class="w-6 h-6 -rotate-90"><circle cx="18" cy="18" r="15" fill="none" stroke="currentColor" stroke-width="3" class="text-ink-100"/><circle cx="18" cy="18" r="15" fill="none" stroke-width="3" stroke-linecap="round" stroke-dasharray="94.25" stroke-dashoffset="94.25" class="cp-r" style="transition:stroke-dashoffset .3s,stroke .3s"/></svg><span class="cp-rn"></span>';
  if (bar) bar.appendChild(ring);
  function paintRing() {
    var acc = [].slice.call(document.querySelectorAll('.acc:checked')), lim = 0, pl = '';
    acc.forEach(function (c) { var l = LIM[c.dataset.plat]; if (l && (!lim || l < lim)) { lim = l; pl = c.dataset.plat; } });
    if (!lim) { ring.classList.add('hidden'); return; } ring.classList.remove('hidden');
    var n = Array.from(ta.value).length, left = lim - n, pct = Math.min(1, n / lim), c = ring.querySelector('.cp-r');
    c.setAttribute('stroke-dashoffset', String(94.25 * (1 - pct))); c.setAttribute('stroke', left < 0 ? '#dc2626' : pct > .9 ? '#d97706' : '#078248');
    ring.querySelector('.cp-rn').textContent = left < 50 ? left : ''; ring.title = ((P.plat && P.plat[pl]) || pl) + ': ' + n + ' / ' + lim;
  }
  var stack = document.getElementById('cp-stack');
  function q(v) { return String(v || '').replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function paintStack() { if (!stack) return; var acc = [].slice.call(document.querySelectorAll('.acc:checked'));
    stack.innerHTML = acc.slice(0, 6).map(function (c) { var pic = c.dataset.pic ? '<img src="' + q(c.dataset.pic) + '" referrerpolicy="no-referrer" class="w-full h-full object-cover">' : '<span class="w-full h-full grid place-items-center text-[10px] font-bold text-brand-700 bg-brand-50">' + q((c.dataset.name || '?').charAt(0)) + '</span>';
      return '<span class="relative w-7 h-7 rounded-full ring-2 ring-white overflow-hidden bg-white cp-pop" title="' + q(c.dataset.name) + '">' + pic + '</span>'; }).join('') + (acc.length > 6 ? '<span class="w-7 h-7 rounded-full ring-2 ring-white bg-ink-100 text-[10px] grid place-items-center text-ink-600">+' + (acc.length - 6) + '</span>' : ''); }
  function aiRow() { if (!(window.aiRun && window.aiItems) || document.getElementById('cp-aiq')) return;
    var keys = (ta.dataset.ai || 'improve,hook,shorten,hashtags,cta,translate_en').split(',').filter(function (k) { return window.aiItems[k]; });
    if (keys.length) { var row = document.createElement('div'); row.className = 'flex flex-wrap items-center gap-1.5 px-3 pb-2.5'; row.id = 'cp-aiq';
      row.innerHTML = '<span class="text-[11px] font-bold bg-gradient-to-l from-brand-600 to-fuchsia-600 bg-clip-text text-transparent">✦ AI</span>' + keys.map(function (k) { return '<button type="button" data-aiq="' + k + '" class="rounded-full border border-brand-200 bg-brand-50 px-2.5 py-1 text-[11px] font-medium text-brand-700 hover:shadow-sm hover:-translate-y-px transition disabled:opacity-60">' + q(window.aiItems[k]) + '</button>'; }).join('');
      row.addEventListener('click', function (e) { var b = e.target.closest('[data-aiq]'); if (!b) return; if (!ta.value.trim()) { ta.focus(); ta.classList.add('animate-pulse'); setTimeout(function () { ta.classList.remove('animate-pulse'); }, 700); return; } var pop = document.getElementById('cp-aiq-pop'); if (pop) { pop.classList.add('hidden'); var bt = document.getElementById('cp-aiq-btn'); if (bt) { bt.setAttribute('aria-expanded', 'false'); bt.classList.remove('bg-ink-100'); } } window.aiRun(ta, b.dataset.aiq, b); });
      var lb = row.querySelector(':scope > span'); if (window.cpDrop) { if (lb) lb.remove(); var tb = document.querySelector('#cp-tools-btn'); window.cpDrop('cp-aiq', (window.CPX && CPX.aiMenu) || 'AI', '<span class="text-[13px] leading-none bg-gradient-to-l from-brand-600 to-fuchsia-600 bg-clip-text text-transparent">✦</span>', row, tb ? tb.closest('.cp-dd').nextSibling : null); }
      else ed.appendChild(row); } }
  // قايمة «الذكاء الاصطناعي» في الشريط اتشالت: نجمة خانة النص بتعرض نفس الأوامر
  function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(520, Math.max(180, ta.scrollHeight + 2)) + 'px'; }
  ta.addEventListener('input', function () { paintRing(); grow(); });
  document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('acc')) { paintRing(); paintStack(); } });
  setTimeout(function () { paintRing(); paintStack(); grow(); }, 50);
})();

/* نوع المنشور: منشور / ستوري / ريلز → بيتطبق على إعدادات كل حساب مختار */
(function () {
  var box = document.getElementById('cp-kind'); if (!box) return; var P = window.CPX || {}, note = document.getElementById('cp-kind-note');
  // ريلز إنستجرام = فيديو عادي يظهر في الريلز وفي الصفحة الرئيسية؛ «تبويب الريلز فقط» يبقى اختيارًا صريحًا في إعدادات الحساب
  var MAP = { instagram: { post: '', story: 'story', reel: '' }, facebook: { post: '', story: 'story', reel: 'reel' } };
  function apply(only) {
    var k = (box.querySelector('input:checked') || {}).value || 'post', bad = [];
    document.querySelectorAll('.acc:checked').forEach(function (c) {
      var m = MAP[c.dataset.plat], s = document.querySelector('select[name="opt[' + c.value + '][type]"]');
      if (m && s) { if (!only || only === c) s.value = m[k]; } // تغيير الحسابات لا يكتب فوق ما اختير لحساب آخر
      else if (k !== 'post' && !(k === 'reel' && /tiktok|youtube/.test(c.dataset.plat))) { var n = (P.plat && P.plat[c.dataset.plat]) || c.dataset.plat; if (bad.indexOf(n) < 0) bad.push(n); }
    });
    note.textContent = bad.length ? (P.kNo || '').replace('%s', bad.join('، ')) : '';
    document.getElementById('content').dispatchEvent(new Event('input', { bubbles: true }));
  }
  box.addEventListener('change', function () { apply(); });
  document.addEventListener('change', function (e) { if (window.cpRestoring) return; if (e.target.classList && e.target.classList.contains('acc')) { var c = e.target; setTimeout(function () { apply(c.checked && ((box.querySelector('input:checked') || {}).value || 'post') !== 'post' ? c : {}); }, 0); } });
})();

/* الذكاء الاصطناعي مبني على نص المستخدم: النجمة تختفي لو الخانة فاضية (ونجمة الوسائط تظهر لو فيه نص أو صورة) */
(function () {
  var ta = document.getElementById('content'); if (!ta) return;
  function hasImg() { return [].some.call((document.getElementById('mediaInput') || {}).files || [], function (f) { return /^image\//.test(f.type); }) || !!document.querySelector('#libMedia img'); }
  window.cpAiSync = function () { sync(); };
  function sync() {
    var has = ta.value.trim() !== '', wrap = ta.parentNode, sp = wrap && wrap.querySelector('.ai-spark');
    if (sp) sp.classList.toggle('hidden', !has);
    var m = document.getElementById('mai'); if (m) m.classList.toggle('hidden', !has && !hasImg());
  }
  ta.addEventListener('input', sync); document.addEventListener('change', sync);
  var lm = document.getElementById('libMedia'); if (lm && window.MutationObserver) new MutationObserver(sync).observe(lm, { childList: true });
  sync(); setTimeout(sync, 300); window.addEventListener('load', sync);
})();

/* استلام نص طويل من الاستوديو أو «كرّره» */
(function () { if (!/[?&]handoff=1/.test(location.search)) return; var t = null; try { t = sessionStorage.getItem('cp_handoff'); sessionStorage.removeItem('cp_handoff'); } catch (e) {} if (!t) return;
  var ta = document.getElementById('content'); if (!ta) return; ta.value = t; ta.dispatchEvent(new Event('input', { bubbles: true })); })();

/* ?lib= (من المصمم أو المكتبة) بيتطبق مرة واحدة: بعدها نشيله من الرابط عشان الريفرش مايرجّعش الصورة اللي اتشالت */
(function () { if (!/[?&](lib|dup_text|dup_acc|handoff)=/.test(location.search)) return; try { var u = new URL(location.href); ['lib', 'dup_text', 'dup_acc', 'handoff'].forEach(function (k) { u.searchParams.delete(k); }); setTimeout(function () { history.replaceState(history.state, '', u.toString()); }, 800); } catch (e) {} })();
