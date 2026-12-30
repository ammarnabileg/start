/* أدوات جمع العملاء: QR، النسخ، صفحات الهبوط، روابط واتساب، بطاقة العمل، جدول جوجل */
(function () {
  var C = window.CAP || {}, HX = window.HubX || {}, $ = function (s, r) { return (r || document).querySelector(s); };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function note(m, k) { if (window.fxToast) fxToast(m, k || 'error'); }
  function post(d) { var fd = d instanceof FormData ? d : new FormData(); if (d !== fd) Object.keys(d).forEach(function (k) { fd.append(k, d[k]); }); fd.set('_csrf', C.csrf); fd.set('ajax', '1');
    return fetch(C.self, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': C.csrf } }).then(function (r) { return r.text(); }).then(function (t) { var i = t.indexOf('{'); if (i < 0) throw new Error('bad'); return JSON.parse(t.slice(i)); }); }
  /** زر واحد يعمل مرة واحدة، والخطأ يظهر برسالته */
  function run(btn, d, ok, bad) { if (btn.disabled) return; btn.disabled = true; btn.setAttribute('aria-busy', 'true'); var end = function () { btn.disabled = false; btn.removeAttribute('aria-busy'); };
    (window.cardAsk && d.get && d.get('action') === 'card_save' ? cardAsk(post, d) : post(d)).then(function (j) { if (!j.ok) { end(); if (j.cancel || (bad && bad(j) === true)) return; return note(j.error || C.err); } if (ok(j) !== true) end(); }, function () { end(); note(C.err); }); }
  function again(id, m, k) { HX.dirty = false; try { sessionStorage.setItem('capMsg', m || ''); sessionStorage.setItem('capKind', k || 'success'); } catch (e) {} history.replaceState(null, '', '#' + id); location.reload(); return true; }
  try { var sm = sessionStorage.getItem('capMsg'); if (sm) { sessionStorage.removeItem('capMsg'); var sk = sessionStorage.getItem('capKind') || 'success'; setTimeout(function () { note(sm, sk); }, 200); } } catch (e) {}
  function linkRow(u) { return '<div class="flex flex-wrap items-center gap-2 rounded-xl border border-lime-200 bg-lime-50 p-2 text-xs"><code class="flex-1 min-w-0 truncate" dir="ltr">' + esc(u) + '</code><button type="button" class="btn-ghost !py-1 !text-xs" data-copy="' + esc(u) + '">' + esc(C.copy) + '</button><button type="button" class="btn-ghost !py-1 !text-xs" data-qr="' + esc(u) + '" data-qrn="">QR</button></div>'; }
  var dlg = $('#qr-dlg'), f = $('#lp-form');
  function lpShow(x) { f.reset(); var el = f.elements; ['title', 'slug', 'sub', 'body', 'img', 'wa', 'cta', 'form', 'color'].forEach(function (k) { if (el[k]) el[k].value = (x && x[k]) || (k === 'color' ? '#078248' : ''); });
    if (el.form.selectedIndex < 0) el.form.value = ''; el.on.checked = x ? !!+x.on : true; el.old.value = x ? x.slug : ''; el.rid.value = x ? '' : Array.from(crypto.getRandomValues(new Uint8Array(10)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); el.rev.value = (x && x.rev) || ''; $('[data-lp-slug]').hidden = !x; f.classList.remove('hidden'); f.dispatchEvent(new Event('lp:fill')); f.scrollIntoView({ block: 'nearest' }); el.title.focus(); HX.dirty = false; }
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-copy]'); if (c) return window.capClip(c.dataset.copy);
    if (e.target.closest('[data-qr-close]') || e.target === dlg) return dlg.close();
    var q = e.target.closest('[data-qr]');
    if (q) {
      if (!window.qrcode) return note(C.err); var url;
      try { var qr = window.qrcode(0, 'M'); qr.addData(q.dataset.qr); qr.make(); url = qr.createDataURL(10, 40); } catch (x) { return note(C.qrErr); } // هامش 4 خلايا كما يشترط المعيار
      var im = new Image(); $('#qr-img').src = url; $('#qr-dl').href = url; $('#qr-dl').download = ((q.dataset.qrn || 'qr').replace(/[^\w؀-ۿ-]+/g, '_') || 'qr') + '.png';
      im.onload = function () { var cv = document.createElement('canvas'); cv.width = im.width; cv.height = im.height; cv.getContext('2d').drawImage(im, 0, 0); $('#qr-dl').href = cv.toDataURL('image/png'); }; im.src = url;
      $('#qr-n').textContent = q.dataset.qrn || q.dataset.qr; dlg.showModal(); return;
    }
    if (!f) return;
    if (e.target.closest('[data-lp-cancel]')) { var hide = function () { HX.dirty = false; f.classList.add('hidden'); }; return HX.dirty && window.fxAsk ? fxAsk(C.leave, {}).then(function (ok) { if (ok) hide(); }) : hide(); }
    var nw = e.target.closest('[data-lp-new]'), ed = e.target.closest('[data-lp-edit]'); if (!nw && !ed) return; var go = function () { lpShow(ed ? JSON.parse(ed.dataset.lpEdit) : null); };
    if (HX.dirty && !f.classList.contains('hidden') && window.fxAsk) fxAsk(C.leave, {}).then(function (ok) { if (ok) go(); }); else go();
  });
  if (f) f.addEventListener('submit', function (e) { e.preventDefault(); run(e.submitter || f.querySelector('button.btn-primary'), new FormData(f), function (j) { return again('lp', j.msg); }, function (j) { if (!j.rev || !window.fxAsk) return false; // زميل حفظ قبله: الاستبدال بقرار صريح
    fxAsk(j.error + ' ' + C.over, { ok: C.overY, danger: true }).then(function (y) { if (y) { f.elements.rev.value = j.rev; f.requestSubmit(); } }); return true; }); });
  /* روابط واتساب: تعديل الاسم والأرشفة لمدير العملاء */
  var ws = $('#wa'), wo = ws && $('[data-wa-old]', ws);
  function waOld(on) { ws.classList.toggle('wa-old', on); wo.setAttribute('aria-expanded', on); wo.textContent = on ? C.waHide : C.waShow; ws.dispatchEvent(new Event('wa:paint')); }
  if (wo) wo.addEventListener('click', function () { waOld(!ws.classList.contains('wa-old')); });
  if (ws) ws.addEventListener('click', function (e) { var b = e.target.closest('[data-wa-name],[data-wa-arch]'); if (!b) return; var r = b.closest('.cap-row'), nm = $('[data-wn]', r);
    if (b.hasAttribute('data-wa-name')) return fxAsk(C.waName, { ok: C.save, input: nm.textContent.trim() }).then(function (v) { if (v === null || v === false || v === undefined) return; v = String(v).trim(); if (v === nm.textContent.trim()) return;
      run(b, { action: 'wa_edit', code: r.dataset.code, label: v }, function (j) { nm.textContent = j.label; r.dataset.q = (j.label + ' ' + r.dataset.code).toLowerCase(); var q = $('[data-qr]', r); if (q) q.dataset.qrn = j.label; note(C.saved0, 'success'); }); });
    var ar = r.dataset.arch ? 0 : 1, go = function () { run(b, { action: 'wa_edit', code: r.dataset.code, arch: ar }, function () { return again('wa', C.saved0); }); };
    if (ar) fxAsk(C.waArchQ, { ok: C.arch }).then(function (y) { if (y) go(); }); else go(); });
  var wf = $('#wa-form');
  if (wf) wf.addEventListener('submit', function (e) { e.preventDefault(); run($('#wa-go'), { action: 'wa_make', phone: $('#wa-ph').value, msg: $('#wa-msg').value, label: $('#wa-lb').value }, function (j) { $('#wa-out').innerHTML = (j.dup ? '<p class="text-xs text-ink-500 mb-1">' + esc(C.dup) + '</p>' : '') + linkRow(j.short);
    if (j.dup) return; var sec = $('#wa'), old = sec.querySelector('.cap-row'), box = old ? old.parentNode : sec.querySelector('[data-wa-list]'), em = sec.querySelector('.ds-state'); // الرابط الجديد يظهر في القائمة فورًا، لا بعد تحديث الصفحة
    if (!box) { box = document.createElement('div'); box.className = 'mt-3 divide-y divide-ink-100 text-sm'; box.setAttribute('data-wa-list', ''); sec.appendChild(box); } if (em) em.remove();
    var nm = $('#wa-lb').value.trim() || j.short, r = document.createElement('div'); r.className = 'cap-row flex flex-wrap items-center gap-2 py-2'; r.innerHTML = '<span class="flex-1 min-w-[140px] truncate" dir="auto">' + esc(nm) + '</span><span class="text-xs text-ink-500">' + esc(String(C.hits).replace('%s', '0')) + '</span><button type="button" class="btn-ghost !py-1 !text-xs" data-copy="' + esc(j.short) + '">' + esc(C.copy) + '</button><button type="button" class="btn-ghost !py-1 !text-xs" data-qr="' + esc(j.short) + '" data-qrn="' + esc(nm) + '">QR</button>';
    box.insertBefore(r, box.firstChild); $('#wa-lb').value = ''; }); });

  /* بطاقة العمل: آخر صورة فقط هي التي تملأ النموذج */
  var cf = $('#card-f'), form = $('#card-form'), st = $('#card-st'), seq = 0;
  if (cf) cf.addEventListener('change', function () { var file = cf.files[0]; if (!file || !window.extractText) return; cf.value = '';
    if (file.type && file.type.indexOf('image/') !== 0) { st.textContent = C.img; return; } if (file.size > 15 * 1048576) { st.textContent = C.big; return; }
    var me = ++seq, el = form.elements; st.textContent = C.reading;
    var manual = function (m) { form.reset(); form.classList.remove('hidden'); st.textContent = m; el.name.focus(); };
    window.extractText(file, function (p) { if (me === seq && p) st.textContent = C.reading + ' ' + Math.round(p * 100) + '%'; }).then(function (r) { if (me !== seq) return; var text = (r && r.text || '').trim(); if (!text) return manual(C.none);
      return post({ action: 'card_parse', text: text }).then(function (j) { if (me !== seq) return; if (!j.ok) throw new Error(j.error); form.reset(); ['name', 'phone', 'email', 'company', 'title', 'site'].forEach(function (k) { el[k].value = j[k] || ''; }); form.classList.remove('hidden'); st.textContent = C.review; el.name.focus(); });
    }).catch(function () { if (me === seq) manual(C.none); }); });
  if (form) { form.addEventListener('submit', function (e) { e.preventDefault(); var d = new FormData(form); d.set('action', 'card_save');
      run(form.querySelector('button.btn-primary'), d, function (j) { st.innerHTML = esc(j.merged ? C.merged : C.saved) + ' <a class="link" href="' + esc(j.url) + '">' + esc(C.open) + '</a>'; form.reset(); form.classList.add('hidden'); }); });
    $('[data-card-cancel]').addEventListener('click', function () { seq++; form.reset(); form.classList.add('hidden'); st.textContent = ''; }); }

  /* جدول جوجل */
  var sf = $('[data-sheet]');
  if (sf) { var orig = sf.elements.url.value, linked = sf.hasAttribute('data-linked');
    // الجدول نفسه برابط بصيغة أخرى لا يُسحب من جديد
    var key = function (u) { var m = /\/d\/(e\/)?([\w-]+)/.exec(u), g = /[?&#]gid=(\d+)/.exec(u); return (m ? (m[1] || '') + m[2] : u) + '#' + (g ? +g[1] : 0); };
    sf.addEventListener('input', function () { $('[data-skip]', sf).hidden = linked && key(sf.elements.url.value.trim()) === key(orig); });
    sf.addEventListener('submit', function (e) { e.preventDefault(); var b = sf.querySelector('button.btn-primary'); if (!sf.elements.url.value.trim()) { sf.elements.url.focus(); return; } note(C.pull, 'success'); pull(b, new FormData(sf)); });
    // جدول كبير: كل طلب دفعة، والتالي يبدأ وحده حتى ينتهي الجدول
    var pull = function (b, d, got) { got = got || 0; if (got && !(d instanceof FormData)) d.got = got; run(b, d, function (j) { if (j.left > 0) { note(String(C.left).replace('%s', j.left.toLocaleString('en-US')), 'success'); setTimeout(function () { pull(b, { action: 'sheet_run' }, got + (+j.n || 0)); }, 0); return; } return again('sheet', j.msg); }, function (j) { return j.map ? again('sheet', j.error, 'error') : false; }); };
    var mf = $('[data-sheet-map] form'); if (mf) mf.addEventListener('submit', function (e) { e.preventDefault(); pull(mf.querySelector('button.btn-primary'), new FormData(mf)); });
    var rn = $('[data-sheet-run]', sf), off = $('[data-sheet-off]', sf);
    if (rn) rn.addEventListener('click', function () { note(C.pull, 'success'); pull(rn, { action: 'sheet_run' }); });
    if (off) off.addEventListener('click', function () { fxAsk(C.offQ, { danger: true }).then(function (ok) { if (ok) pull(off, { action: 'sheet_save', url: '' }); }); }); }

  /* صفحة الهبوط من خدمة في ملف الشركة */
  var K = window.LPKB, sel = $('#lp-from'); if (!K || !sel) return;
  sel.addEventListener('change', function () { var s = K.svc[+sel.value]; if (sel.value === '' || !s) return; var el = f.elements;
    var fill = function () { var set = function (n, v, m) { if (v) el[n].value = String(v).slice(0, m); };
      set('title', s.name, 140); set('sub', [s.price ? K.price.replace('%s', function () { return s.price; }) : '', K.tagline].filter(Boolean).join(' · '), 240);
      set('body', [s.details, K.about, K.delivery, K.area ? K.area2.replace('%s', function () { return K.area; }) : ''].filter(Boolean).join('\n\n'), 3000); set('wa', K.wa, 20); set('cta', K.cta, 60); f.dispatchEvent(new Event('lp:fill')); };
    if ((el.title.value || el.body.value) && window.fxAsk) fxAsk(K.over, {}).then(function (ok) { if (ok) fill(); else sel.value = ''; }); else fill(); });
})();
