/* منشئ الحملات: شكل الفورمات - أيقونة لكل قسم، عدادات حروف حية، ميزانية بأزرار +/−، شريط عمر بمقبضين،
   القوايم القصيرة بقت أزرار، صورة مصغرة للرابط، ونص بيكبر لوحده. كل تعديل بيعدي على نفس مسار الحفظ (input/change). */
(function () {
  var X = window.ABX, A = window.AB, root = document.getElementById('ab-app'); if (!X || !A || !root || !A.ux) return;
  var S = X.S, U = A.ux, esc = X.esc, fmt = X.fmt;
  function ic(n, c) { return window.uic ? uic(n, c || 'w-5 h-5') : ''; }
  function fire(el) { el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
  var CARDS = [[S.campaign, 'flag', '#078248', U.dCampaign], [S.goal, 'target', '#078248', U.dGoal], [S.budgetBid, 'wallet', '#147A4D', U.dBudget], [S.schedule, 'calendar', '#d97706', U.dSchedule],
    [S.adset, 'layers', '#078248', U.dAdset], [S.locations, 'globe', '#078248', U.dLoc], [S.people, 'users', '#078248', U.dPeople], [S.placementsT, 'grid', '#078248', U.dPlace],
    [S.ad, 'megaphone', '#078248', U.dAd], [S.media, 'image', '#078248', U.dMedia], [S.copy, 'type', '#d97706', U.dCopy], [S.ctaT, 'pointer', '#147A4D', U.dCta]];
  var LIM = { '.body': 125, '.description': 30, '.headline': 40 };

  function enhance() { var ed = document.getElementById('ab-editor'); if (!ed) return;
    // أقسام بأيقونة ولون ووصف
    ed.querySelectorAll(':scope > section.card').forEach(function (sec, i) { if (sec.dataset.ux) return; sec.dataset.ux = 1; var h = sec.querySelector('h3'); if (!h) return;
      var m = CARDS.filter(function (c) { return c[0] && h.textContent.trim() === c[0]; })[0] || ['', 'dots', '#5C6862', ''];
      sec.classList.add('abx-card'); sec.style.setProperty('--c', m[2]); sec.style.animationDelay = i * 50 + 'ms';
      h.insertAdjacentHTML('beforebegin', '<span class="abx-ic">' + ic(m[1]) + '</span>'); if (m[3]) h.insertAdjacentHTML('afterend', '<small class="abx-sub">' + esc(m[3]) + '</small>');
      h.parentNode.classList.add('abx-head'); });
    // عدادات الحروف
    ed.querySelectorAll('input[data-p], textarea[data-p]').forEach(function (el) { if (el.dataset.cnt || /number|url|date|datetime/.test(el.type)) return;
      var p = el.dataset.p, max = +el.getAttribute('maxlength') || 0, soft = 0; Object.keys(LIM).forEach(function (k) { if (p.slice(-k.length) === k) soft = k === '.body' && X.C.maxBody ? Math.min(LIM[k], X.C.maxBody) : LIM[k]; });
      if (!soft) return; el.dataset.cnt = 1; var lim = max ? Math.min(soft, max) : soft, c = document.createElement('span'); c.className = 'abx-cnt'; c.dir = 'ltr'; el.parentNode.insertBefore(c, el.nextSibling);
      var up = function () { var n = el.value.length; c.textContent = n + ' / ' + lim; c.classList.toggle('warn', n > lim * .85 && n <= lim); c.classList.toggle('over', n > lim); }; el.addEventListener('input', up); up(); });
    // نص بيكبر لوحده
    ed.querySelectorAll('textarea[data-p]').forEach(function (t) { var fit = function () { t.style.height = 'auto'; t.style.height = Math.min(420, t.scrollHeight + 2) + 'px'; }; t.addEventListener('input', fit); fit(); });
    // الميزانية: أزرار +/− ونِسب سريعة
    ed.querySelectorAll('input[data-p$=".amount"]').forEach(function (el) { if (el.dataset.st) return; el.dataset.st = 1; var w = document.createElement('div'); w.className = 'abx-step'; el.parentNode.insertBefore(w, el); var al = el.closest('label'); if (al && al.querySelector('.label')) el.setAttribute('aria-label', al.querySelector('.label').textContent);
      w.innerHTML = '<button type="button" data-d="-1" aria-label="' + esc(U.less) + '">−</button>'; w.appendChild(el); w.insertAdjacentHTML('beforeend', '<span>' + esc(X.D.currency || '') + '</span><button type="button" data-d="1" aria-label="' + esc(U.more) + '">+</button>');
      var q = document.createElement('div'); q.className = 'abx-quick'; q.innerHTML = [-25, 10, 25, 50].map(function (x) { return '<button type="button" data-pc="' + x + '">' + (x > 0 ? '+' : '') + x + '%</button>'; }).join('') + '<em data-mo></em>'; w.after(q);
      var mo = function () { var v = abAmt(el.value), daily = !/lifetime/.test((ed.querySelector('select[data-p$="budget.type"]') || {}).value || 'daily'); q.querySelector('[data-mo]').textContent = v && daily ? (X.D.campaign.endDate ? fmt(S.forDays, X.span()) + ': ' + X.money(v * X.span(), X.D.currency) : fmt(U.month, X.money(v * 30, X.D.currency))) : ''; };
      w.addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (!b) return; var v = abAmt(el.value), s = Math.max(1, Math.pow(10, Math.floor(Math.log10(Math.max(1, v))) - 1)); el.value = Math.max(1, Math.round((v + s * +b.dataset.d) * 100) / 100); fire(el); mo(); });
      q.addEventListener('click', function (e) { var b = e.target.closest('[data-pc]'); if (!b || !(abAmt(el.value) > 0)) return; el.value = Math.max(1, Math.round(abAmt(el.value) * (1 + +b.dataset.pc / 100) * 100) / 100); fire(el); mo(); });
      el.addEventListener('input', mo); mo(); });
    // العمر: شريط بمقبضين
    var mn = ed.querySelector('input[data-p$="targeting.ageMin"]'), mx = ed.querySelector('input[data-p$="targeting.ageMax"]');
    if (mn && mx && !mn.dataset.rg) { mn.dataset.rg = 1; var lo = Math.min(+mn.min || 18, +mn.value || 18), hi = +mn.max || 65, box = document.createElement('div'); box.className = 'abx-age';
      box.innerHTML = '<div class="flex items-center justify-between mb-1"><span class="label !mb-0">' + esc(U.age) + '</span><b data-al></b></div><div class="abx-rg"><i></i><input type="range" min="' + lo + '" max="' + hi + '" data-r="min" aria-label="' + esc(U.from) + '"><input type="range" min="' + lo + '" max="' + hi + '" data-r="max" aria-label="' + esc(U.to) + '"></div>' +
        '<div class="abx-quick">' + [[18, 24], [25, 34], [35, 44], [45, 65], [18, 65]].map(function (r) { return '<button type="button" data-ag="' + r[0] + '-' + r[1] + '">' + r[0] + '-' + r[1] + (r[1] === 65 ? '+' : '') + '</button>'; }).join('') + '</div>';
      var l1 = mn.closest('label'), l2 = mx.closest('label'); box.classList.add('col-span-full'); l1.parentNode.insertBefore(box, l1); l1.classList.add('abx-hide'); l2.classList.add('abx-hide');
      var r1 = box.querySelector('[data-r=min]'), r2 = box.querySelector('[data-r=max]');
      var paint = function () { var a = +mn.value || lo, b = +mx.value || hi; r1.value = a; r2.value = b; box.querySelector('[data-al]').textContent = a + ' - ' + b + (b >= hi ? '+' : ''); var bar = box.querySelector('i');
        bar.style.insetInlineStart = (a - lo) / (hi - lo) * 100 + '%'; bar.style.insetInlineEnd = (hi - b) / (hi - lo) * 100 + '%'; };
      var set = function (a, b) { mn.value = a; mx.value = b; fire(mn); fire(mx); paint(); };
      r1.addEventListener('input', function () { var a = Math.min(+r1.value, +r2.value - 1); set(a, +r2.value); }); r2.addEventListener('input', function () { var b = Math.max(+r2.value, +r1.value + 1); set(+r1.value, b); });
      box.addEventListener('click', function (e) { var b = e.target.closest('[data-ag]'); if (b) { var g = b.dataset.ag.split('-'); set(+g[0], +g[1]); } }); paint(); }
    // القوايم القصيرة → أزرار
    ed.querySelectorAll('select[data-p]').forEach(function (s) { if (s.dataset.seg || s.options.length < 2 || s.options.length > 4 || [].some.call(s.options, function (o) { return o.text.length > 22; }) || s.disabled) return; s.dataset.seg = 1;
      var g = document.createElement('div'); g.className = 'abx-seg'; g.innerHTML = [].map.call(s.options, function (o) { return '<button type="button" data-v="' + esc(o.value) + '" aria-pressed="' + (o.value === s.value) + '" class="' + (o.value === s.value ? 'on' : '') + '">' + esc(o.text) + '</button>'; }).join('');
      s.classList.add('abx-hide'); s.tabIndex = -1; g.setAttribute('role', 'group'); var lb = s.closest('label'); if (lb && lb.querySelector('.label')) g.setAttribute('aria-label', lb.querySelector('.label').textContent); s.after(g); g.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b || b.classList.contains('on')) return; s.value = b.dataset.v; g.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); fire(s); }); });
    // صورة مصغرة لرابط الصورة
    ed.querySelectorAll('input[data-p$="imageUrl"], input[data-p$="thumbnailUrl"]').forEach(function (el) { if (el.dataset.th) return; el.dataset.th = 1; var t = document.createElement('span'); t.className = 'abx-th'; var w = document.createElement('div'); w.className = 'abx-thw'; el.parentNode.insertBefore(w, el); w.appendChild(t); w.appendChild(el);
      var up = function () { var u = el.value.trim(); t.innerHTML = /^https?:\/\//.test(u) ? '<img src="' + esc(u) + '" alt="" onerror="if(!this.parentNode)return;this.parentNode.classList.add(\'bad\');this.parentNode.title=\'' + esc(S.imgBad) + '\';this.remove()">' : ic('image', 'w-5 h-5'); t.classList.remove('bad'); }; el.addEventListener('change', up); el.addEventListener('input', function () { clearTimeout(el._t); el._t = setTimeout(up, 500); }); up(); });
    if (X.locked) ed.querySelectorAll('.abx-step button, .abx-quick button, .abx-seg button, .abx-age input').forEach(function (b) { b.disabled = true; });
  }
  // التوجيه الفني للإعلان + توليد الصورة/الكاروسيل + اللوجو
  function artCard() { var ed = document.getElementById('ab-editor'), s = X.sel(), P2 = A.ai2 || {}; if (!ed || s.t !== 'ad' || ed.querySelector('.abx-art')) return;
    var ad = X.D.adSets[s.s] && X.D.adSets[s.s].ads[s.a]; if (!ad) return; if (!ad.art) ad.art = { concept: '', composition: '', palette: '', overlay: '', prompt: '' }; var a = ad.art;
    if (ad.format === 'catalog') return; var isCar = ad.format === 'carousel', isVid = ad.format === 'video';
    var sec = document.createElement('section'); sec.className = 'card p-5 abx-art';
    var meta = [['concept', P2.concept], ['composition', P2.composition], ['palette', P2.palette], ['overlay', P2.overlay]].filter(function (k) { return a[k[0]]; }).map(function (k) { return '<div class="rounded-xl bg-ink-50 p-3"><dt class="text-[11px] text-ink-500">' + esc(k[1]) + '</dt><dd class="text-ink-900 mt-0.5" dir="auto">' + esc(a[k[0]]) + '</dd></div>'; }).join('');
    var pth = 'adSets.' + s.s + '.ads.' + s.a + '.art.prompt';
    var genBtn = '<button type="button" class="btn-primary !py-1.5 !text-xs abx-gen" data-kind="' + (isVid ? 'video' : isCar ? 'carousel' : 'image') + '">' + ic('spark', 'w-3.5 h-3.5') + esc(isVid ? P2.genVidBtn : isCar ? fmt(P2.genCar, (ad.cards || []).length || 5) : P2.gen) + '</button>';
    sec.innerHTML = '<div class="flex items-center gap-2 mb-3"><span class="abx-ic" style="--c:#078248">' + ic('image') + '</span><b class="text-ink-900 me-auto">' + esc(P2.artT) + '</b>' + (ad.angle ? '<span class="text-xs font-semibold text-brand-700">' + esc(ad.angle) + '</span>' : '') + '</div>'
      + (meta ? '<dl class="grid gap-2 sm:grid-cols-2 text-sm mb-3">' + meta + '</dl>' : '')
      + '<label class="block"><span class="text-[11px] text-ink-500">' + esc(P2.promptEdit) + '</span><textarea class="input !mt-1 text-xs font-mono" rows="4" dir="ltr" data-p="' + pth + '">' + esc(a.prompt || '') + '</textarea></label>'
      + '<div class="flex flex-wrap items-center gap-2 mt-2">' + genBtn
      + '<button type="button" class="btn-ghost !py-1.5 !text-xs" data-cp>' + ic('copy', 'w-3.5 h-3.5') + esc(P2.copy) + '</button>'
      + '<button type="button" class="btn-ghost !py-1.5 !text-xs abx-logo">' + ic('image', 'w-3.5 h-3.5') + esc(P2.logoT) + '</button>'
      + '<span class="abx-gstat text-[11px] text-ink-500"></span></div>'
      + '<div class="abx-logo-panel hidden mt-3 rounded-xl border border-ink-200 p-3"></div>'
      + '<div class="abx-prev flex flex-wrap gap-2 mt-3"></div>';
    var first = [].filter.call(ed.querySelectorAll(':scope > section.card'), function (x) { var h = x.querySelector('h3'); return h && h.textContent.trim() === S.media; })[0]; if (first) first.after(sec); else ed.prepend(sec);
    paintPrev(sec, ad, isCar);
    sec.addEventListener('click', function (e) {
      var cp = e.target.closest('[data-cp]'); if (cp) { var ta = sec.querySelector('[data-p$=".art.prompt"]'), okc = function () { cp.lastChild.textContent = P2.copied; setTimeout(function () { cp.lastChild.textContent = P2.copy; }, 1500); }, old = function () { ta.select(); if (document.execCommand('copy')) okc(); }; if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(ta.value).then(okc, old); else old(); return; }
      var g = e.target.closest('.abx-gen'); if (g) return genImg(sec, ad, g);
      var lg = e.target.closest('.abx-logo'); if (lg) { var pn = sec.querySelector('.abx-logo-panel'); pn.classList.toggle('hidden'); if (!pn.dataset.on) { pn.dataset.on = '1'; logoPanel(pn); } return; }
    });
  }
  function paintPrev(sec, ad, isCar) { var box = sec.querySelector('.abx-prev'); if (!box) return;
    if (ad.format === 'video') { box.innerHTML = ad.videoUrl ? '<video src="' + esc(ad.videoUrl) + '" controls class="w-40 rounded-lg border border-ink-200"></video>' : ''; return; }
    var urls = isCar ? (ad.cards || []).map(function (c) { return c.imageUrl; }).filter(Boolean) : (ad.imageUrl ? [ad.imageUrl] : []);
    box.innerHTML = urls.map(function (u) { return '<a href="' + esc(u) + '" target="_blank" rel="noopener"><img src="' + esc(u) + '" class="w-24 h-28 object-cover rounded-lg border border-ink-200" alt="" onerror="this.closest(\'a\').remove()"></a>'; }).join('');
  }
  // الإعلان بمعرّفه: قد يُحذف أو يتغير ترتيبه أثناء التوليد، فلا تذهب الصورة لإعلان آخر
  function byId(id) { var r = null; X.D.adSets.forEach(function (s) { s.ads.forEach(function (a) { if (a.id === id) r = a; }); }); return r; }
  function genImg(sec, ad, btn) { var s = X.sel(), P2 = A.ai2 || {}, stat = sec.querySelector('.abx-gstat');
    var prompt = ((sec.querySelector('[data-p$=".art.prompt"]') || {}).value || '').trim(); if (!prompt) { stat.textContent = P2.noPrompt; return; }
    var kind = btn.dataset.kind;
    if (kind === 'video') return genVideo(sec, ad, btn, prompt);
    if (A.imgProvider === '') { stat.textContent = fmt(P2.genErr, 'OpenAI / OpenRouter'); return; }
    btn.disabled = true; stat.textContent = P2.genning;
    var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('action', 'ai_image'); fd.append('id', A.id); fd.append('prompt', prompt); fd.append('kind', kind); if (kind === 'carousel') fd.append('n', (ad.cards || []).length || 5);
    fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      btn.disabled = false; if (!j.ok) { stat.textContent = fmt(P2.genErr, j.error || ''); return; } stat.textContent = '';
      var adObj = byId(ad.id); if (!adObj) return;
      if (kind === 'carousel') { if (!adObj.cards) adObj.cards = []; (j.urls || []).forEach(function (u, k) { if (!adObj.cards[k]) adObj.cards[k] = { imageUrl: '', linkUrl: '', headline: '', description: '' }; adObj.cards[k].imageUrl = u; }); }
      else if (adObj.format === 'flex') { adObj.assetKind = 'image'; adObj.assets = (adObj.assets || []).filter(function (u) { return /^https:/.test(u) && !/\.mp4/.test(u); }).concat(j.urls || []).slice(0, 10); }
      else { if (adObj.format === 'placement' && adObj.assetKind === 'video') { adObj.assetKind = 'image'; adObj.storyUrl = ''; } adObj.imageUrl = (j.urls || [])[0] || ''; }
      X.save(); X.rerender(); if (window.MO) (j.urls || []).forEach(function (u) { [].forEach.call(document.images, function (i) { if (i.src === u) MO.clear(i); }); });
    }).catch(function () { btn.disabled = false; stat.textContent = fmt(P2.genErr, ''); });
  }
  /* مقاسات الصورة وفحصها وفتحها في المصمم */
  document.addEventListener('click', function (e) { var t = e.target.closest('[data-adi-do]'); if (!t) return; var L = X.S.adi, row = t.closest('[data-adi]'), k = row.dataset.adi.split('|'), ad = X.D.adSets[+k[0]].ads[+k[1]], act = t.dataset.adiDo, out = row.nextElementSibling, w = t.textContent, src = ad.imageUrl, win = null;
    if (act === 'img_design' && src) win = window.open('', '_blank'); t.disabled = true; t.textContent = L.wait; out.innerHTML = '';
    var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('action', act); fd.append('id', A.id); fd.append('url', src || '');
    fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok) { if (win) win.close(); out.innerHTML = '<p>' + esc(j.error || L.err) + '</p>'; return; }
      if (act === 'img_design') { if (win) { win.opener = null; win.location = j.url; } else location.href = j.url; out.innerHTML = '<p>' + esc(L.designN) + '</p>'; return; }
      if (act === 'img_check') { var r = j.r; out.innerHTML = '<div class="add-v"><b>' + esc(!r.text ? L.noText : r.ok ? L.ok : L.bad) + '</b>' + (r.text ? '<p dir="auto">' + esc(r.text) + '</p>' : '') + (r.issues.length ? '<ul class="list-disc ps-5">' + r.issues.map(function (x) { return '<li dir="auto">' + esc(x) + '</li>'; }).join('') + '</ul>' : (r.good ? '<p dir="auto">' + esc(r.good) + '</p>' : '')) + '</div>'; return; }
      var o = byId(ad.id); if (!o || o.imageUrl !== src || o.format !== 'image') return; o.format = 'placement'; o.assetKind = 'image'; o.imageUrl = j.feed; o.storyUrl = j.story; X.save(); X.rerender(); window.aiToast(L.sized + (j.small ? ' ' + L.small : ''));
    }).catch(function () { if (win) win.close(); out.innerHTML = '<p>' + esc(L.err) + '</p>'; }).then(function () { t.disabled = false; t.textContent = w; }); });
  function genVideo(sec, ad, btn, prompt) { var s = X.sel(), P2 = A.ai2 || {}, stat = sec.querySelector('.abx-gstat');
    btn.disabled = true; stat.textContent = P2.genVidWait;
    var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('action', 'ai_video'); fd.append('id', A.id); fd.append('prompt', prompt);
    fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.ok || !j.jobId) { btn.disabled = false; stat.textContent = fmt(P2.genErr, (j && j.error) || ''); return; }
      var tries = 0; var poll = function () { tries++;
        var f2 = new FormData(); f2.append('_csrf', A.csrf); f2.append('action', 'ai_video_poll'); f2.append('id', A.id); f2.append('jobId', j.jobId);
        fetch(A.url, { method: 'POST', body: f2, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (k) {
          if (!k.ok) { btn.disabled = false; stat.textContent = fmt(P2.genErr, k.error || ''); return; }
          if (k.pending) { if (tries < 80) return setTimeout(poll, 6000); btn.disabled = false; stat.textContent = P2.timeout; return; }
          btn.disabled = false; stat.textContent = ''; var va = byId(ad.id); if (!va) return; va.videoUrl = k.url || ''; X.save(); X.rerender();
        }).catch(function () { if (tries < 80) return setTimeout(poll, 8000); btn.disabled = false; stat.textContent = fmt(P2.genErr, ''); });
      }; setTimeout(poll, 6000);
    }).catch(function () { btn.disabled = false; stat.textContent = fmt(P2.genErr, ''); });
  }
  function logoPanel(pn) { var P2 = A.ai2 || {}, o = A.logoOpts || {};
    if (!A.logoUrl) { pn.innerHTML = '<p class="text-xs text-ink-500">' + esc(P2.noLogoKb) + '</p>'; return; }
    var presets = [[86, 9], [50, 9], [14, 9], [86, 91], [50, 91], [14, 91]];
    pn.innerHTML = '<div class="grid gap-3 sm:grid-cols-2 text-sm">'
      + '<label class="flex items-center gap-2"><input type="checkbox" class="lg-on"' + (o.logo_on ? ' checked' : '') + '>' + esc(P2.logoOn) + '</label><span></span>'
      + '<div><span class="text-[11px] text-ink-500">' + esc(P2.logoPos) + '</span><div class="grid grid-cols-3 gap-1 w-32 mt-1" dir="ltr">' + presets.map(function (p, i) { return '<button type="button" aria-label="' + esc(fmt(P2.posL, i + 1)) + '" class="lg-pos h-7 rounded border ' + (o.logo_x === p[0] && o.logo_y === p[1] ? 'border-brand-500 bg-brand-50' : 'border-ink-200') + '" data-xy="' + p[0] + ',' + p[1] + '"></button>'; }).join('') + '</div></div>'
      + '<div><label class="block"><span class="text-[11px] text-ink-500">' + esc(P2.logoSize) + '</span><input type="range" min="8" max="45" value="' + (o.logo_w || 18) + '" class="w-full accent-brand-600 lg-w"></label><label class="block mt-1"><span class="text-[11px] text-ink-500">' + esc(P2.logoOp) + '</span><input type="range" min="30" max="100" value="' + (o.logo_op || 100) + '" class="w-full accent-brand-600 lg-op"></label></div>'
      + '<div><span class="text-[11px] text-ink-500">' + esc(P2.logoTint) + '</span><select class="input !mt-1 !py-1 lg-tint">' + [['orig', P2.tOrig], ['white', P2.tWhite], ['black', P2.tBlack]].map(function (x) { return '<option value="' + x[0] + '"' + (o.logo_tint === x[0] ? ' selected' : '') + '>' + esc(x[1]) + '</option>'; }).join('') + '</select>'
      + '<span class="text-[11px] text-ink-500 block mt-1">' + esc(P2.logoPlate) + '</span><select class="input !mt-1 !py-1 lg-plate">' + [['none', P2.pNone], ['light', P2.pLight], ['dark', P2.pDark]].map(function (x) { return '<option value="' + x[0] + '"' + (o.logo_plate === x[0] ? ' selected' : '') + '>' + esc(x[1]) + '</option>'; }).join('') + '</select></div>'
      + '<span class="lg-stat text-[11px] text-lime-600 self-end"></span></div>';
    var save = function () {
      var xy = (pn.querySelector('.lg-pos.on') || {}).dataset; var cur = pn.querySelector('[data-xy].sel');
      var lo = { logo_on: pn.querySelector('.lg-on').checked ? 1 : 0, logo_x: +(pn._xy ? pn._xy[0] : (o.logo_x || 86)), logo_y: +(pn._xy ? pn._xy[1] : (o.logo_y || 9)), logo_w: +pn.querySelector('.lg-w').value, logo_op: +pn.querySelector('.lg-op').value, logo_tint: pn.querySelector('.lg-tint').value, logo_plate: pn.querySelector('.lg-plate').value };
      var fd = new FormData(); fd.append('_csrf', A.csrf); fd.append('action', 'ad_logo'); fd.append('id', A.id); fd.append('logo', JSON.stringify(lo));
      fetch(A.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return aiToast(j.error || ''); if (j.ok) { A.rev = j.rev || A.rev; A.logoOpts = j.logo; var st = pn.querySelector('.lg-stat'); if (st) { st.textContent = '✓ ' + P2.saved; setTimeout(function () { st.textContent = ''; }, 1500); } } });
    };
    pn.addEventListener('click', function (e) { var p = e.target.closest('.lg-pos'); if (!p) return; pn.querySelectorAll('.lg-pos').forEach(function (b) { b.classList.remove('on', 'border-brand-500', 'bg-brand-50'); }); p.classList.add('on', 'border-brand-500', 'bg-brand-50'); pn._xy = p.dataset.xy.split(','); save(); });
    pn.addEventListener('change', save);
  }
  document.addEventListener('ab:render', function (e) { if (!(e.detail && e.detail.soft)) { enhance(); artCard(); } });
  enhance();
})();
