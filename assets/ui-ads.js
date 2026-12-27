/* الإعلانات: بحث فوري في الصفحة، تمييز أعلى وأضعف نسبة نقر، اختصارات. الترتيب من الخادم ليشمل كل الصفحات */
(function () {
  var A = window.ADX; if (!A) return;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var rows = $$('.ads-row');

  // بحث واحد في كل الحملات: يرسل إلى الخادم بعد توقف الكتابة، ويعود المؤشر إلى مكانه
  var q = $('#ads-q'), qt = 0, was = q ? q.value.trim() : '';
  if (q) {
    var go = function () { var v = q.value.trim(); if (v === was) return; was = v; try { sessionStorage.setItem('ads_qf', '1'); } catch (e) {} q.form.classList.add('busy'); q.form.requestSubmit ? q.form.requestSubmit() : q.form.submit(); };
    q.addEventListener('input', function (e) { clearTimeout(qt); if (e.isComposing) return; var v = q.value.trim(); if (v.length === 1) return; qt = setTimeout(go, 700); });
    q.addEventListener('search', function () { clearTimeout(qt); go(); });
    try { if (sessionStorage.getItem('ads_qf')) { sessionStorage.removeItem('ads_qf'); q.focus({ preventScroll: true }); q.setSelectionRange(q.value.length, q.value.length); q.form.scrollIntoView({ block: 'center' }); } } catch (e) {}
  }

  // العودة إلى الصفحة بعد ربع ساعة: نحدّث الأرقام بهدوء، إلا إن كان العضو في منتصف عمل
  var up = document.getElementById('ads-upd'), t0 = Date.now(), hid = 0;
  document.addEventListener('visibilitychange', function () { if (document.hidden) { hid = Date.now(); return; }
    var a = document.activeElement; if (!up || !hid || Date.now() - t0 < 9e5 || Date.now() - hid < 6e4 || document.querySelector('dialog[open], .ads-drawer, .ads-sel:checked, details.ads-cr[open]') || (a && /INPUT|TEXTAREA|SELECT/.test(a.tagName))) return; location.reload(); });
  // بعد التحديث اليدوي: لا يبقى أمر التحديث في الرابط، وإلا أعاد كل فتح للصفحة جلب الأرقام
  if (/[?&]refresh=/.test(location.search)) { var ru = new URL(location.href); ru.searchParams.delete('refresh'); history.replaceState(null, '', ru.href); }
  var up = $('#ads-upd'); if (up && window.ADX2) { var ago = function () { var m = Math.floor((Date.now() / 1000 - up.dataset.at) / 60); up.firstElementChild.textContent = m < 1 ? ADX2.s.updNow : ADX2.s.updAgo.replace('%s', m); }; ago(); setInterval(ago, 30000); }

  // أعلى وأضعف نسبة ضغط (بين الحملات اللي ليها ظهور)
  // الخادم يحددهما من كل الحملات لا من هذه الصفحة، وداخل المنصة الواحدة، ولا فائز عند التعادل
  rows.forEach(function (r) { var s = $('.ads-ctr', r), h = s && JSON.parse(r.dataset.x || '{}').hl; if (h === 'hi') { s.classList.add('bg-lime-100', 'text-lime-700', 'font-semibold'); s.title = A.best; } else if (h === 'lo') { s.classList.add('bg-red-50', 'text-red-600'); s.title = A.low; } });

  // ظل لشريط الفلاتر وهو ثابت
  var bar = $('#ads-bar'); if (bar) { var sh = function () { bar.firstElementChild.classList.toggle('shadow-lg', scrollY > 120); }; addEventListener('scroll', sh, { passive: true }); }

  // اختصارات
  function help() {
    var d = document.createElement('dialog'); d.className = 'w-[min(420px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40';
    d.innerHTML = '<div class="flex items-center px-5 h-12 border-b border-ink-200"><b class="flex-1 text-sm text-ink-900"></b><button type="button" class="x p-1.5 rounded-lg text-ink-500 hover:bg-ink-100" aria-label="' + esc(A.close || 'Esc') + '">✕</button></div><div class="p-4 grid gap-1.5 text-sm"></div>';
    d.querySelector('b').textContent = A.keysTitle; d.setAttribute('aria-label', A.keysTitle);
    A.keys.forEach(function (k) { var r = document.createElement('div'); r.className = 'flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-ink-50'; r.innerHTML = '<span class="text-ink-700"></span><kbd class="min-w-[1.6rem] text-center rounded-md border border-ink-300 border-b-2 bg-ink-50 px-1.5 py-0.5 text-[11px] font-mono text-ink-700">' + esc(k[0]) + '</kbd>'; r.querySelector('span').textContent = k[1]; d.querySelector('.grid').appendChild(r); });
    d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal();
  }
  var hb = $('#ads-help'); if (hb) hb.onclick = help;
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.ctrlKey || e.metaKey || e.altKey || document.querySelector('dialog[open]')) return;
    if ((e.key === '/' || e.code === 'Slash' && !e.shiftKey) && q) { e.preventDefault(); q.focus(); }
    else if (e.code === 'KeyN' && A.create) location.href = A.create;
    else if (e.key === '?' || e.key === '؟') { e.preventDefault(); help(); }
  });
})();
