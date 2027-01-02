/* مخزون المحتوى: فلترة، تحديد، إرفاق وسائط، نسخ برومبتات، نشر/طابور/جدولة فردية أو موزعة */
(function () {
  var C = window.CB; if (!C || !document.getElementById('cb-list')) return; var T = C.t, items = C.items, sel = {};
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmt(s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%s/g, function () { return a.shift(); }); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function copyText(v) { return new Promise(function (res, rej) { var fb = function () { try { var ta = document.createElement('textarea'); ta.value = v; ta.style.cssText = 'position:fixed;opacity:0'; (document.querySelector('dialog[open]') || document.body).appendChild(ta); ta.select(); var ok = document.execCommand('copy'); ta.remove(); ok ? res() : rej(); } catch (e) { rej(); } };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(v).then(res, fb); else fb(); }).catch(function () { toast(T.copyFail, 'error'); return new Promise(function () {}); }); }
  var seq = 0, k3 = 0, k4 = 0;
  function kpi() { var e1 = document.getElementById('cb-k1'), e2 = document.getElementById('cb-k2'), e3 = document.getElementById('cb-k3'), e4 = document.getElementById('cb-k4'); if (!e1) return;
    if (!kpi.b) kpi.b = [+e3.textContent || 0, +e4.textContent || 0]; reg(); e1.textContent = C.n; e2.textContent = noMedia(); e3.textContent = kpi.b[0] + k3; e4.textContent = kpi.b[1] + k4;
    var eo = $('#cb-type option[value=err]'); if (eo) { eo.hidden = !C.bad && $('#cb-type').value !== 'err'; eo.textContent = fmt(T.badN, C.bad || 0); }
    $$('[data-kf]').forEach(function (b) { if (b.tagName === 'BUTTON') b.setAttribute('aria-pressed', $('#cb-type').value === b.dataset.kf && (b.dataset.kf !== '' || !filtered())); }); }
  function filtered() { return !!(fv('cb-q') || fv('cb-plan') || fv('cb-type')); }
  function name(i) { return (i.topic || {}).title || i.headline || String(i.linkedin || '').replace(/\s+/g, ' ').slice(0, 50) || T.noT; }
  function post(d, file) { var fd = new FormData(); fd.append('_csrf', C.csrf); for (var k in d) fd.append(k, d[k]); if (file) fd.append('file', file); return fetch(C.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  var keep = {}; function byId(id) { return items.find(function (x) { return x.id === id; }) || keep[id]; } // المحدد يبقى محددًا ولو أخفاه البحث
  function ask(m) { var p = fxAsk(m), dl = $$('dialog[open]').pop(), t = dl && dl.querySelector('p'); if (t) t.style.whiteSpace = 'pre-line'; return p; } // النافذة تطوي الأسطر، والقوائم تحتاجها
  var list = $('#cb-list'), bar = $('#cb-bar'), opt = $('#cb-opt');
  function wide(on) { bar.classList.toggle('open', on); if (opt) opt.setAttribute('aria-expanded', on); } // على الجوال: الحسابات وبقية الإجراءات تُفتح عند الحاجة
  if (opt) opt.onclick = function () { wide(!bar.classList.contains('open')); };
  function live(i) { return (i.media || []).filter(function (m) { return m.kind !== 'gone'; }); } // بلا الملفات المحذوفة
  // البحث والتصفية والترتيب من الخادم: المحمّل هنا هو نتيجة العرض الحالي
  var total = C.total, seen = {}, gN = 0, busy = false;
  function reg() { items.forEach(function (x) { if (!(x.id in seen)) seen[x.id] = [x, live(x).length ? 0 : 1]; }); }
  function gone1(id) { var s = seen[id]; if (s) { C.nom -= s[1]; delete seen[id]; total--; } else if (keep[id] && !live(keep[id]).length) C.nom--; C.n--; }
  function noMedia() { return C.nom + Object.keys(seen).reduce(function (n, k) { var s = seen[k]; return n + (live(s[0]).length ? 0 : 1) - s[1]; }, 0); }
  function fv(id) { var e = $('#' + id); return e ? e.value.trim() : ''; }
  function vis() { return items; }
  function pull(add) { var my = ++gN; busy = true; list.setAttribute('aria-busy', 'true'); var mb = $('#cb-more'); if (mb) mb.disabled = true;
    return fetch(C.url + (C.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=list&off=' + (add ? items.length : 0) + '&plan=' + encodeURIComponent(fv('cb-plan')) + '&q=' + encodeURIComponent(fv('cb-q')) + '&ty=' + encodeURIComponent(fv('cb-type')) + '&so=' + encodeURIComponent(fv('cb-sort')), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (my !== gN) return; if (!j.ok) throw 0;
      var old = {}; items.forEach(function (x) { old[x.id] = 1; }); items = add ? items.concat(j.items.filter(function (x) { return !old[x.id]; })) : j.items; total = j.total; C.n = j.n; C.nom = j.nom; C.bad = j.bad; seen = {}; fin(); paint(); }).catch(function () { if (my !== gN) return; fin(); paint(); toast(T.loadBad, 'error'); }); }
  function fin() { busy = false; list.removeAttribute('aria-busy'); }
  function dsg(i) { return C.designer + '&title=' + encodeURIComponent(String(i.headline || (i.topic || {}).title || '').slice(0, 110)) + '&text=' + encodeURIComponent(String(i.x || i.linkedin || '').replace(/\s+/g, ' ').slice(0, 150)) + '&idesc=' + encodeURIComponent(String(i.image_prompt || '').slice(0, 1200)); }
  function mediaBlock(i, can) { // عمود الوسائط فقط (مغلق بذاته)
    can = can && C.canEdit; var ttl = (i.topic || {}).title || i.headline || '';
    return '<div class="shrink-0 w-24">' + ((i.media || []).length ? '<div class="flex flex-wrap gap-1">' + i.media.map(function (m, k) { return '<div class="relative">' + (m.kind === 'gone' ? '<span class="cb-thumb w-[46px] h-14 rounded-lg border border-dashed border-ink-300 grid place-items-center text-center text-[10px] text-ink-500">' + esc(T.gone) + '</span>' : m.kind === 'video' ? '<video muted playsinline preload="metadata" src="' + esc(m.url) + '#t=0.1" class="cb-thumb w-[46px] h-14 object-cover rounded-lg border border-ink-200 bg-black" aria-label="' + esc(T.tVid + ' ' + (k + 1) + ': ' + ttl) + '"></video>' : '<img src="' + esc(m.thumb) + '" class="cb-thumb w-[46px] h-14 object-cover rounded-lg border border-ink-200" alt="' + esc((m.kind === 'video' ? T.tVid : T.tImg) + ' ' + (k + 1) + ': ' + ttl) + '">' + (m.kind === 'video' ? '<span aria-hidden="true" style="position:absolute;inset:0;display:grid;place-items:center;color:#fff;text-shadow:0 1px 4px #000;pointer-events:none">▶</span>' : '')) + (can ? '<button type="button" data-rmid="' + m.id + '" class="absolute rounded-full cb-rm leading-none place-items-center shadow" style="width:24px;height:24px;top:-8px;inset-inline-end:-8px;font-size:14px" title="' + esc(T.remove) + '" aria-label="' + esc(T.remove + ' ' + (k + 1)) + '">×</button>' : '') + '</div>'; }).join('') + '</div>' : '<div class="w-24 h-28 rounded-xl border border-dashed border-ink-300 grid place-items-center text-[11px] text-ink-400 text-center p-1">' + esc(i.headline || '') + '</div>')
      + (can ? '<label class="cb-fl relative block text-center text-xs link mt-1 cursor-pointer"><input type="file" accept="image/*,video/*" multiple class="sr-only cb-file" aria-label="' + esc(fmt(T.atOne, name(i))) + '">' + esc((i.media || []).length ? T.moreM : T.attach) + '</label>' : '') + (can && C.designer && !(i.media || []).length ? '<a data-dsg class="block text-center text-xs link mt-1" href="' + esc(dsg(i)) + '">' + esc(T.design) + '</a>' : '') + '</div>';
  }
  function footer(i) {
    var cp = '<svg fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M8 8h11v12H8zM5 16V4h11"/></svg>';
    var btns = [['linkedin', T.li], ['x', T.x], ['image_prompt', T.img], ['video_prompt', T.vid], ['carousel', T.car]].filter(function (f) { return (i.lite && (i.has || {})[f[0]]) || (f[0] === 'carousel' ? (i.carousel || []).length : i[f[0]]); })
      .map(function (f) { return '<button type="button" class="cb-chip" data-copy="' + f[0] + '">' + cp + '<span>' + esc(f[1]) + '</span></button>'; }).join('');
    if (C.cmp && C.canPub && i.status === 'approved') btns += '<a class="cb-chip" href="' + esc(C.cmp.replace('__ID__', i.id)) + '"><span>' + esc(T.inCmp) + '</span></a>';
    if (C.plan && isCar(i) && !live(i).length) btns += '<a class="cb-chip" href="' + esc(C.plan.replace('__ID__', i.plan_id)) + '"><span>' + esc(T.carGen) + '</span></a>';
    return btns ? '<footer class="flex flex-wrap gap-1.5 mt-auto pt-2 border-t border-ink-100">' + btns + '</footer>' : '';
  }
  function kindOf(i) { var m = live(i); return ((i.has || {}).carousel || (i.carousel || []).length) ? T.car : m.some(function (x) { return x.kind === 'video'; }) ? T.tVid : m.length ? T.tImg : T.tText; }
  function card(i) {
    var t = i.topic || {}, can = i.status !== 'published';
    var st = i.status === 'scheduled' ? fmt(T.s_scheduled, String(i.scheduled_at || '').slice(0, 16).replace(/^(\d+)-(\d+)-(\d+)[T ]/, '$3/$2/$1 ')) : T['s_' + i.status];
    var pen = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg>';
    var head = '<header class="flex items-start gap-2">' + (can ? '<input type="checkbox" class="cb-sel mt-1" aria-label="' + esc(fmt(T.selOne, name(i))) + '"' + (sel[i.id] ? ' checked' : '') + '>' : '')
      + '<button type="button" class="cb-view min-w-0 flex-1 text-start" title="' + esc(t.title || T.viewBtn) + '"><b class="block truncate cb-ttl">' + esc(t.title || '') + '</b><span class="cb-meta">' + (C.plans[i.plan_id] ? '<i dir="auto">' + esc(C.plans[i.plan_id]) + '</i>' : '') + '<span>' + esc([kindOf(i), String(i.updated_at || '').slice(0, 10).split('-').reverse().join('/')].filter(Boolean).join(' · ')) + '</span></span></button>'
      + (i.status === 'approved' ? ((i.qc || []).length ? '<button type="button" class="badge badge-amber cb-view" title="' + esc(i.qc.join(' · ')) + '">' + esc(fmt(T.qc, i.qc.length)) + '</button>' : '') : '<span class="badge ' + (i.status === 'published' ? 'badge-green' : 'badge-amber') + '">' + esc(st) + '</span>')
      + (can && C.canEdit ? '<button type="button" class="cb-editbtn shrink-0 text-ink-400 hover:text-brand-600 p-1 -m-1 rounded-lg" title="' + esc(T.editBtn) + '" aria-label="' + esc(T.editBtn) + '">' + pen + '</button>' : '') + '</header>';
    var err = i.pub_error ? '<p class="cb-err"><span>' + esc(i.pub_error) + '</span><button type="button" data-clrerr title="' + esc(T.hide) + '" aria-label="' + esc(T.hide) + '">×</button></p>' : '';
    return '<article class="cb-card card p-3 flex flex-col gap-2 min-w-0" data-id="' + i.id + '">' + head
      + '<div class="flex gap-3">' + mediaBlock(i, can) + '<p tabindex="0" role="button" class="cb-view cb-tx cursor-pointer text-sm text-ink-700 whitespace-pre-wrap break-words line-clamp-6 min-w-0" dir="auto">' + esc(String(i.linkedin || i.headline || '').replace(/\n\s*\n/g, '\n')) + '</p></div>'
      + err + footer(i) + '</article>';
  }
  // نافذة منبثقة واحدة: عرض (قراءة منسّقة) + تعديل. تفتح على العرض، وزرار «تعديل» بيحوّلها.
  function xLen(s) { var n = 0; s = String(s).replace(/https?:\/\/\S+/gi, function () { n += 23; return ''; }); Array.from(s).forEach(function (c) { var o = c.codePointAt(0); n += (o <= 4351 || (o >= 8192 && o <= 8205) || (o >= 8208 && o <= 8223) || (o >= 8242 && o <= 8247)) ? 1 : 2; }); return n; } // مثل cpl_x_len في السيرفر
  // البطاقة تحمل بداية النص؛ الكامل يُطلب عند الحاجة مرة واحدة
  function full(it) { if (!it || !it.lite) return Promise.resolve(it); return it._p || (it._p = post({ action: 'one', id: it.id }).then(function (j) { it._p = null; if (!j.ok) throw new Error(j.error || T.err); for (var k in j.item) it[k] = j.item[k]; it.lite = 0; return it; }, function () { it._p = null; throw new Error(T.offline); })); }
  function openPost(it, edit) { full(it).then(function () { openFull(it, edit); }).catch(function (e) { toast(e.message || T.err, 'error'); }); }
  function openFull(it, edit) {
    if (!it) return; edit = !!edit && it.status !== 'published' && !!C.canEdit;
    var cp = '<svg fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M8 8h11v12H8zM5 16V4h11"/></svg>';
    var carBlk = function () { return (it.carousel || []).length ? '<div><div class="text-xs text-ink-500 mb-1">' + esc(T.car) + '</div>' + it.carousel.map(function (s, k) { return '<div class="text-xs text-ink-600 border-s-2 border-ink-200 ps-2 mb-1"><b>' + (k + 1) + '. ' + esc(s.role || '') + ':</b> ' + esc(s.title || '') + (s.body ? '<br>' + esc(s.body) : '') + '</div>'; }).join('') + (it.fmt === 'carousel' && live(it).length > 1 && it.plan_id ? '<a class="cb-chip" href="' + esc(location.pathname + '?p=content_plan&plan=' + it.plan_id + '&export=pdf&item=' + it.id) + '" download>' + esc(T.pdf) + '</a>' : '') + '</div>' : ''; };
    var carEdit = function () { return (it.carousel || []).length ? '<div class="space-y-2"><div class="text-xs text-ink-500">' + esc(T.car) + '</div>' + it.carousel.map(function (s, k) { return '<div class="rounded-xl border border-ink-200 p-2 space-y-1" data-car="' + k + '"><div class="text-[11px] text-ink-400">' + (k + 1) + '. ' + esc(s.role || '') + '</div><input data-carf="title" value="' + esc(s.title || '') + '" maxlength="300" dir="auto" class="input !mt-0 !py-1 text-sm w-full" placeholder="' + esc(T.hl) + '"><textarea data-carf="body" rows="2" maxlength="2000" dir="auto" class="input !mt-0 text-sm w-full">' + esc(s.body || '') + '</textarea></div>'; }).join('') + '</div>' : ''; };
    var mediaView = function () { return (it.media || []).length ? '<div class="flex flex-wrap gap-2">' + it.media.map(function (m, mk) { return '<div class="grid gap-1 justify-items-center">' + (m.kind === 'gone' ? '<span class="w-20 h-24 rounded-xl border border-dashed border-ink-300 grid place-items-center text-center text-xs text-ink-500">' + esc(T.gone) + '</span>' : m.kind === 'video' ? '<video controls preload="metadata" src="' + esc(m.url) + '" class="w-48 max-h-64 rounded-xl border border-ink-200 bg-black"></video>' : '<a href="' + esc(m.url) + '" target="_blank" rel="noopener" title="' + esc(T.openFull) + '"><img src="' + esc(m.thumb) + '" class="w-20 h-24 object-cover rounded-xl border border-ink-200" alt="' + esc(T.openFull) + '"></a>') + (C.canEdit && it.media.length > 1 && it.status === 'approved' ? '<span class="flex gap-1">' + [[-1, T.mUp, C.rtl ? '→' : '←'], [1, T.mDn, C.rtl ? '←' : '→']].map(function (o) { return '<button type="button" class="btn-ghost !px-2 !py-1 text-xs" data-mv="' + mk + ',' + o[0] + '" aria-label="' + esc(fmt(o[1], mk + 1)) + '" title="' + esc(fmt(o[1], mk + 1)) + '"' + (it.media[mk + o[0]] ? '' : ' disabled') + '>' + o[2] + '</button>'; }).join('') + '</span>' : '') + '</div>'; }).join('') + '</div>' : ''; };
    var d = document.createElement('dialog');
    d.className = 'cb-dlg w-[min(640px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl';
    document.body.appendChild(d);
    d.setAttribute('aria-label', (it.topic || {}).title || T.viewBtn); d.dataset.ownGuard = '1'; var dirty = false; d.addEventListener('input', function () { if (edit) dirty = true; });
    var shut = function () { try { d.close(); } catch (e) {} d.remove(); };
    var close = function () { if (edit && dirty) return ask(T.discard).then(function (y) { if (y) shut(); }); shut(); };
    function editBody() {
      var fld = function (key, label, rows, max) { return '<label class="block"><span class="text-xs text-ink-500">' + esc(label) + '</span><textarea data-field="' + key + '" rows="' + rows + '" maxlength="' + max + '" dir="auto" class="input !mt-1 text-sm w-full">' + esc(it[key] || '') + '</textarea>' + (key === 'x' ? '<span class="cb-xc text-xs text-ink-500" dir="ltr"></span>' : '') + '</label>'; };
      return fld('headline', T.hl, 1, 120) + fld('linkedin', T.li, 8, 6000) + fld('x', T.x, 3, 600) + '<label class="block"><span class="text-xs text-ink-500">' + esc(T.ig) + '</span><textarea data-ig rows="5" maxlength="2200" dir="auto" class="input !mt-1 text-sm w-full">' + esc((it.topic || {}).ig || '') + '</textarea><span class="text-xs text-ink-500">' + esc(T.igHint) + '</span></label>' + fld('image_prompt', T.img, 3, 8000) + fld('video_prompt', T.vid, 3, 8000) + carEdit();
    }
    function viewBody() {
      var row = function (label, val) { return val ? '<div><div class="text-xs text-ink-500 mb-0.5">' + esc(label) + '</div><p class="text-sm text-ink-800 whitespace-pre-wrap break-words leading-relaxed" dir="auto">' + esc(val) + '</p></div>' : ''; };
      var chips = [['linkedin', T.li], ['x', T.x], ['image_prompt', T.img], ['video_prompt', T.vid], ['carousel', T.car]].filter(function (f) { return f[0] === 'carousel' ? (it.carousel || []).length : it[f[0]]; })
        .map(function (f) { return '<button type="button" class="cb-chip" data-dcopy="' + f[0] + '">' + cp + '<span>' + esc(f[1]) + '</span></button>'; }).join('');
      return ((it.qc || []).length ? '<div class="cb-err"><span><b>' + esc(T.qcT) + ':</b> ' + esc(it.qc.join(' · ')) + '</span></div>' : '') + mediaView() + row(T.hl, it.headline) + row(T.li, it.linkedin) + row(T.x, it.x) + row(T.ig, (it.topic || {}).ig) + row(T.img, it.image_prompt) + row(T.vid, it.video_prompt) + carBlk()
        + (chips ? '<div class="flex flex-wrap gap-1.5 pt-2 border-t border-ink-100">' + chips + '</div>' : '');
    }
    function foot() {
      if (edit) return '<span class="cb-msg text-xs text-lime-600 flex-1"></span><button type="button" class="btn-ghost cb-cancel">' + esc(T.cancel) + '</button><button type="button" class="btn-primary cb-save" title="' + esc(T.saveKey) + '" aria-keyshortcuts="Control+Enter Meta+Enter">' + esc(T.save2) + '</button>';
      return '<span class="flex-1"></span>' + (it.status !== 'published' && C.canEdit ? '<button type="button" class="btn-ghost cb-toedit">' + esc(T.editBtn) + '</button>' : '') + '<button type="button" class="btn-primary cb-x">' + esc(T.close) + '</button>';
    }
    function render() {
      dirty = false; d.innerHTML = '<div class="flex flex-col max-h-[88vh]">'
        + '<div class="flex items-center gap-2 px-5 py-3.5 border-b border-ink-100"><b class="truncate flex-1">' + esc((it.topic || {}).title || (edit ? T.editBtn : '')) + '</b><button type="button" class="cb-x text-ink-400 hover:text-ink-700 w-8 h-8 rounded-lg grid place-items-center text-xl leading-none" aria-label="' + esc(T.close) + '">×</button></div>'
        + '<div class="p-5 space-y-3 overflow-y-auto">' + (edit ? editBody() : viewBody()) + '</div>'
        + '<div class="flex items-center gap-2 px-5 py-3.5 border-t border-ink-100">' + foot() + '</div></div>';
      var xt = $('textarea[data-field=x]', d), xc = $('.cb-xc', d); if (xt && xc) { var cn = function () { var n = xLen(xt.value); xc.textContent = n + ' / 280' + (n > 280 ? ' · ' + T.xOver : ''); xc.style.color = n > 280 ? '#dc2626' : ''; }; xt.addEventListener('input', cn); cn(); }
      $$('.cb-x', d).forEach(function (b) { b.onclick = close; });
      var ce = $('.cb-cancel', d); if (ce) ce.onclick = close;
      var te = $('.cb-toedit', d); if (te) te.onclick = function () { edit = true; render(); var f0 = $('textarea', d); if (f0) f0.focus(); };
      var sv = $('.cb-save', d); if (sv) sv.onclick = function () {
        var data = { action: 'edit', id: it.id, rev: it.rev || '' }, changed = false, newCar = null;
        $$('textarea[data-field]', d).forEach(function (ta) { var k = ta.dataset.field; if ((it[k] || '') !== ta.value) { data[k] = ta.value; changed = true; } });
        var igT = $('textarea[data-ig]', d), ig0 = (it.topic || {}).ig || ''; if (igT && igT.value !== ig0) { data.ig = igT.value; data.ig0 = ig0; changed = true; }
        var cars = $$('[data-car]', d);
        if (cars.length) {
          newCar = (it.carousel || []).map(function (s, k) { var box = cars[k]; if (!box) return s; var ti = $('[data-carf=title]', box), bo = $('[data-carf=body]', box); var o = {}; for (var kk in s) o[kk] = s[kk]; if (ti) o.title = ti.value; if (bo) o.body = bo.value; return o; });
          if (JSON.stringify(newCar) !== JSON.stringify(it.carousel || [])) { data.carousel = JSON.stringify(newCar); changed = true; }
        }
        if (!changed) { edit = false; render(); return; }
        (ig0 && data.linkedin !== undefined && data.ig === undefined ? ask(T.igOld) : Promise.resolve(true)).then(function (y) { if (!y) { if (igT) igT.focus(); return; } sv.disabled = true;
        post(data).then(function (j) { sv.disabled = false; if (j && j.ok) { for (var k in (j.item || {})) it[k] = j.item[k]; toast(T.saved); paint(); edit = false; render(); } else toast((j && j.error) || T.err, 'error'); }).catch(function () { sv.disabled = false; toast(T.offline, 'error'); }); });
      };
      $$('[data-mv]', d).forEach(function (b) { b.onclick = function () { var q = b.dataset.mv.split(',').map(Number), a = it.media.map(function (m) { return m.id; }), x = a[q[0]]; a[q[0]] = a[q[0] + q[1]]; a[q[0] + q[1]] = x; $$('[data-mv]', d).forEach(function (y) { y.disabled = true; });
        post({ action: 'media', id: it.id, order: JSON.stringify(a) }).then(function (j) { if (!j.ok) { toast(j.error || T.err, 'error'); return render(); } it.media = j.media; paint(); render(); var nb = $('[data-mv="' + (q[0] + q[1]) + ',' + q[1] + '"]', d); if (nb && nb.disabled) nb = $('[data-mv="' + (q[0] + q[1]) + ',' + (-q[1]) + '"]', d); if (nb) nb.focus(); }).catch(function () { toast(T.offline, 'error'); render(); }); }; });
      $$('[data-dcopy]', d).forEach(function (b) { b.onclick = function () { var f = b.dataset.dcopy, v = f === 'carousel' ? it.carousel.map(function (s, k) { return (k + 1) + '. ' + s.role + ': ' + s.title + '\n' + s.body; }).join('\n\n') : it[f]; copyText(v || '').then(function () { toast(T.copied); var sp = b.querySelector('span'), o = sp ? sp.textContent : null; b.classList.add('copied'); if (sp) sp.textContent = T.copied; setTimeout(function () { b.classList.remove('copied'); if (sp && o != null) sp.textContent = o; }, 1400); }); }; });
    }
    d.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { var sb = $('.cb-save', d); if (sb && !sb.disabled) { e.preventDefault(); sb.click(); } } });
    d.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
    d.addEventListener('click', function (e) { if ((e.target === d && !(function (r) { return e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom; })(d.getBoundingClientRect()))) close(); });
    render(); d.showModal(); if (edit) { var f0 = $('textarea', d); if (f0) f0.focus(); }
  }
  function paint() { if (!items.length && total > 0 && !busy) return pull(); var v = vis(); /* خلت الصفحة وبقي غيرها في الخادم */
    var filt = filtered();
    list.innerHTML = v.length ? v.map(card).join('') + (total > v.length ? '<p class="col-span-full text-center"><button type="button" id="cb-more" class="btn-ghost">' + esc(fmt(T.more, total - v.length)) + '</button></p>' : '') : '<p class="text-sm text-ink-500 p-6 col-span-full text-center">' + esc(T.empty) + (filt ? ' <button type="button" id="cb-clear" class="link">' + esc(T.clear) + '</button>' : '') + '</p>';
    var cn = document.getElementById('cb-cnt'); if (cn) cn.textContent = fmt(T.cnt, total); kpi(); bars(); }
  function ids() { return Object.keys(sel).sort(function (a, b) { return sel[a] - sel[b]; }).map(Number); }
  function hid() { var v = {}; items.forEach(function (x) { v[x.id] = 1; }); return ids().filter(function (k) { return !v[k]; }).length; }
  function bars() { var n = ids().length, hn = hid(); ids().forEach(function (k) { var o = byId(k); if (o) keep[k] = o; }); bar.classList.toggle('hidden', !n); document.body.classList.toggle('cb-has-bar', !!n); if (!n) wide(false); else qLoad(); $('#cb-n').textContent = hn ? fmt(T.selHid, n, hn) : fmt(T.sel, n); $('#cb-go').textContent = fmt(T.confirm, n); if (!n) $('#cb-sch').classList.add('hidden'); clearTimeout(pvTm); pvTm = setTimeout(prevT, 300); var ab = document.getElementById('cb-all'); if (ab) { var tot = total, v = vis(); ab.textContent = (v.length && v.every(function (x) { return sel[x.id]; })) ? T.clearSel : tot > v.length ? fmt(T.allShown, v.length) : T.all; } }
  if (/^#q=/.test(location.hash) && $('#cb-q')) { try { $('#cb-q').value = decodeURIComponent(location.hash.slice(3)); } catch (e) {} setTimeout(function () { pull(); }, 0); } // قادم من البحث السريع
  ['cb-plan', 'cb-q', 'cb-type', 'cb-sort'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener(id === 'cb-q' ? 'input' : 'change', function () { clearTimeout(pull.t); pull.t = setTimeout(function () { pull(); }, id === 'cb-q' ? 300 : 0); }); });
  $$('button[data-kf]').forEach(function (b) { b.addEventListener('click', function () { if (!b.dataset.kf) ['cb-q', 'cb-plan'].forEach(function (k) { var el = document.getElementById(k); if (el) el.value = ''; }); $('#cb-type').value = $('#cb-type').value === b.dataset.kf ? '' : b.dataset.kf; pull(); }); });
  $('#cb-selx').onclick = function () { sel = {}; paint(); };
  if (!C.canBack) $$('[data-do=back]', bar).forEach(function (b) { b.style.display = 'none'; });
  if (!C.canEdit) { var bl = $('#cb-bulk'); if (bl) bl.closest('label').style.display = 'none'; }
  if (!C.canPub) $$('[data-do=now],[data-do=queue],[data-do=sched]', bar).forEach(function (b) { b.style.display = 'none'; });
  ['pointerover', 'focusin'].forEach(function (ev) { list.addEventListener(ev, function (e) { var b = e.target.closest('[data-copy]'), a = b && b.closest('article'), it = a && items.find(function (x) { return x.id === +a.dataset.id; }); if (it) full(it).catch(function () {}); }); }); // النسخ يحتاج النص جاهزًا لحظة الضغط
  list.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('p.cb-view')) { e.preventDefault(); e.target.click(); } });
  // تحديد الكل: بيحدّد/يلغي كل العناصر الظاهرة (حسب الفلتر الحالي) القابلة للتعديل
  var allBtn = document.getElementById('cb-all');
  if (allBtn) allBtn.onclick = function () {
    var v = vis(); // المعروض على الشاشة فقط: لا نحدد ما لا يراه المستخدم
    var allSel = v.length && v.every(function (x) { return sel[x.id]; });
    v.forEach(function (x) { if (allSel) delete sel[x.id]; else if (!sel[x.id]) sel[x.id] = ++seq; });
    paint();
  };
  list.addEventListener('change', function (e) {
    var art = e.target.closest('article'); if (!art) return; var id = +art.dataset.id, it = items.find(function (x) { return x.id === id; });
    if (e.target.classList.contains('cb-sel')) { if (e.target.checked) sel[id] = ++seq; else delete sel[id]; return bars(); }
    if (e.target.classList.contains('cb-file') && e.target.files.length) { var fl = [].slice.call(e.target.files); upSeq(fl.map(function (f) { return [it, f]; })); }
  });
  list.addEventListener('click', function (e) {
    var art = e.target.closest('article'); var id = art ? +art.dataset.id : 0, it = items.find(function (x) { return x.id === id; }), b;
    if ((b = e.target.closest('[data-copy]')) && it && it.lite) { full(it).then(function () { b.click(); }).catch(function (x) { toast(x.message || T.err, 'error'); }); return; }
    if ((b = e.target.closest('[data-dsg]')) && it && it.lite && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); full(it).then(function () { location.href = dsg(it); }).catch(function (x) { toast(x.message || T.err, 'error'); }); return; }
    if ((b = e.target.closest('[data-copy]'))) { var f = b.dataset.copy, v = f === 'carousel' ? it.carousel.map(function (s, k) { return (k + 1) + '. ' + s.role + ': ' + s.title + '\n' + s.body + (s.visual ? '\n[' + s.visual + (s.layout ? ' | ' + s.layout : '') + ']' : ''); }).join('\n\n') : it[f]; var bb = b; copyText(v || '').then(function () { toast(T.copied); var sp = bb.querySelector('span'), o = sp ? sp.textContent : null; bb.classList.add('copied'); if (sp) sp.textContent = T.copied; setTimeout(function () { bb.classList.remove('copied'); if (sp && o != null) sp.textContent = o; }, 1400); }); return; }
    if (e.target.closest('#cb-more')) { pull(true); return; }
    if (e.target.closest('#cb-clear')) { ['cb-q', 'cb-plan', 'cb-type'].forEach(function (k) { var el = document.getElementById(k); if (el) el.value = ''; }); pull(); return; }
    if (!art) return;
    if (e.target.closest('[data-clrerr]')) { b = e.target.closest('[data-clrerr]'); b.disabled = true; post({ action: 'clrerr', id: id }).then(function (j) { b.disabled = false; if (!j.ok) return toast(j.error || T.err, 'error'); it.pub_error = null; C.bad--; if ($('#cb-type').value === 'err') return pull(); paint(); }).catch(function () { b.disabled = false; toast(T.offline, 'error'); }); return; }
    if ((b = e.target.closest('[data-rmid]')) && it.media.length) { e.preventDefault(); var rid = +b.dataset.rmid; ask(T.rmAsk).then(function (y) { if (!y) return; post({ action: 'media', id: id, remove: rid }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); it.media = j.media; it.media_id = (j.media[0] || {}).id || null; paint(); }).catch(function () { toast(T.offline, 'error'); }); }); return; }
    if (e.target.closest('.cb-editbtn')) { openPost(it, true); return; } // تعديل في بوب اب
    if (e.target.closest('.cb-view')) { openPost(it, false); return; } // عرض في بوب اب
  });
  // رفع متتابع (واحد ورا التاني): لو النت فصل في النص، اللي اترفع بيفضل محفوظ
  var upX = null, upOff = false;
  // الملف الكبير على قطع: واحدة بعد أخرى، والأخيرة تجمعها. الانقطاع العابر يعيد القطعة وحدها
  function postUp(d, file, onp) {
    if (file.size <= C.maxUp) return postOne(Object.assign({}, d), file, onp, 'file');
    var CS = C.chunk, tot = Math.ceil(file.size / CS), id = (Date.now().toString(36) + Math.random().toString(36).slice(2, 12)).replace(/[^a-z0-9]/gi, ''), i = 0, sent = 0;
    if (file.size > 1073741824 || tot > 600) return Promise.resolve({ ok: false, error: T.upBig });
    function one(k, tr) { var b = file.slice(k * CS, Math.min(file.size, (k + 1) * CS)); return postOne(Object.assign({}, d, { uploadId: id, index: k, total: tot, filename: file.name }), b, function (f) { onp(Math.min(1, (sent + f * b.size) / file.size)); }, 'chunk').then(function (j) { if (!j.ok) throw { j: j }; sent += b.size; return j; }).catch(function (e) { if (upOff || (e && e.j) || tr >= 2) throw e; return new Promise(function (r) { setTimeout(r, 1500 * (tr + 1)); }).then(function () { return one(k, tr + 1); }); }); }
    return (function go() { return one(i, 0).then(function (j) { return ++i < tot ? go() : j; }); })().catch(function (e) { if (e && e.j) return e.j; throw e; });
  }
  function postOne(d, file, onp, fld) { return new Promise(function (res, rej) { var fd = new FormData(); fd.append('_csrf', C.csrf); for (var k in d) fd.append(k, d[k]); fd.append(fld, file); var x = new XMLHttpRequest(); upX = x; x.open('POST', C.url); x.withCredentials = true;
    x.upload.onprogress = function (e) { if (e.lengthComputable) onp(e.loaded / e.total); }; x.onload = function () { try { res(JSON.parse(x.responseText)); } catch (e) { rej(e); } }; x.onerror = x.onabort = function () { rej(new Error('net')); }; x.send(fd); }); }
  function upBox(txt, pct) { var b = document.getElementById('cb-up'); if (txt == null) { if (b) b.remove(); return; } if (!b) { b = document.createElement('div'); b.id = 'cb-up'; b.setAttribute('role', 'status'); b.style.background = '#14231C'; b.innerHTML = '<span></span><button type="button" style="float:inline-end;text-decoration:underline;color:#fff">' + esc(T.cancel) + '</button><i><u></u></i>'; b.querySelector('button').onclick = function () { upOff = true; if (upX) upX.abort(); }; document.body.appendChild(b); } b.firstChild.textContent = txt; b.querySelector('u').style.width = Math.round(pct * 100) + '%'; }
  function upSeq(pairs) { upOff = false; var n = 0, tot = pairs.length, k = 0; (function next() { var pr = pairs.shift(); if (!pr) { upBox(null); paint(); if (n) toast(fmt(T.bulkDone, n)); return; } k++; var lab = T.uploading + ' ' + k + ' / ' + tot; upBox(lab, 0);
    postUp({ action: 'media', id: pr[0].id }, pr[1], function (f) { upBox(lab + ' · ' + Math.round(f * 100) + '%', f); }).then(function (j) { if (!j.ok) { toast(j.error || T.err, 'error'); return next(); } n++; pr[0].media = j.media; pr[0].media_id = (j.media[0] || {}).id || null; paint(); next(); }).catch(function () { upBox(null); paint(); if (upOff) return toast(fmt(T.upStop, n), 'info'); toast(fmt(T.upCut, n, pairs.length + 1), 'error'); }); })(); }
  document.getElementById('cb-bulk').addEventListener('change', function () { var fs = [].slice.call(this.files), sl = ids().map(byId).filter(Boolean); this.value = ''; if (!fs.length) return;
    if (!sl.length) { toast(T.bulkNone, 'error'); return; }
    var go = function () { upSeq(fs.slice(0, sl.length).map(function (f, k) { return [sl[k], f]; })); };
    var mp = fs.slice(0, sl.length).map(function (f, k) { return (k + 1) + '. ' + f.name.slice(0, 28) + (C.rtl ? ' ← ' : ' → ') + String((sl[k].topic || {}).title || sl[k].headline || sl[k].id).slice(0, 40); });
    ask((fs.length > sl.length ? fmt(T.bulkExtra, fs.length, sl.length) + '\n\n' : '') + T.bulkMap + '\n' + mp.slice(0, 8).join('\n') + (mp.length > 8 ? '\n…' : '')).then(function (ok) { if (ok) go(); }); });
  function accs() { return $$('.cb-acc:checked').map(function (x) { return x.value; }); }
  // إعدادات تيك توك ويوتيوب وبنترست تظهر مع اختيار حسابها
  function pos() { return $$('[data-po]', bar).filter(function (d) { return accs().indexOf(d.dataset.po) > -1; }); }
  function poShow() { var on = pos(); $$('[data-po]', bar).forEach(function (d) { d.classList.toggle('hidden', on.indexOf(d) < 0); });
    on.forEach(function (d) { if (d.dataset.pf !== 'pinterest' || d.dataset.ok) return; d.dataset.ok = 1; post({ action: 'boards', acc: d.dataset.po }).then(function (j) { if (!j.ok) throw 0; var s = $('select', d); j.boards.forEach(function (x) { var o = document.createElement('option'); o.value = x.id; o.textContent = x.name; s.appendChild(o); }); }).catch(function () { delete d.dataset.ok; }); }); }
  function poVals() { var o = {}; pos().forEach(function (d) { var v = {}; $$('[data-k]', d).forEach(function (el) { if (el.type === 'checkbox') { if (el.checked) v[el.dataset.k] = 1; } else if (el.value) v[el.dataset.k] = el.value; }); o[d.dataset.po] = v; }); return o; }
  function poBad() { var v = poVals(), d = pos().find(function (x) { return x.dataset.pf === 'tiktok' && (!v[x.dataset.po].privacy || !v[x.dataset.po].consent); }); if (!d) return false; var p = !v[d.dataset.po].privacy; wide(true); toast(p ? T.ttP : T.ttC, 'error'); $('[data-k=' + (p ? 'privacy' : 'consent') + ']', d).focus(); return true; }
  $$('.cb-acc').forEach(function (x) { x.addEventListener('change', poShow); }); poShow();
  function isBlack(s) { var d = new Date(s.slice(0, 16)).getDay(), hm = s.slice(11, 16); return (C.black || []).some(function (b) { var ds = (b.days || []).map(Number), on = ds.indexOf(d) > -1; return b.from < b.to ? on && hm >= b.from && hm < b.to : b.from > b.to && ((on && hm >= b.from) || (ds.indexOf((d + 6) % 7) > -1 && hm < b.to)); }); }
  // الطوابير المتاحة تُقرأ مرة عند أول تحديد. طابور واحد: لا سؤال
  var qs = null, qBox = $('#cb-qsel'), qSel = qBox && $('select', qBox);
  function qLoad() { if (qs || !C.qurl || !qSel) return Promise.resolve(); if (qLoad.p) return qLoad.p; return qLoad.p = fetch(C.qurl, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) { qLoad.p = null; return; } qs = j.qs || []; qSel.textContent = ''; qs.forEach(function (q) { qSel.add(new Option(q.def ? fmt(T.qDef, q.n) : q.n, q.id)); }); qBox.classList.toggle('hidden', qs.length < 2); }).catch(function () { qLoad.p = null; }); }
  function qNow() { return (qs || []).find(function (q) { return q.id === qSel.value; }); }
  function run(type, times) {
    var a = accs(), list2 = ids(); if (!a.length) return toast(T.noAcc, 'error');
    $$('button', bar).forEach(function (b) { b.disabled = true; });
    var all = { ok: true, results: [] }, tm = times || [], tot = list2.length;
    // ثلاث دفعات معًا على الأكثر، وكل دفعة خمسة. الطابور دفعة بعد أخرى ليبقى الترتيب. انقطاع دفعة: ما أُرسل محفوظ، ونتيجتها وحدها مجهولة، ولا تبدأ دفعة بعدها
    var at = 0, sent = 0, stop = false, leave = function (e) { e.preventDefault(); e.returnValue = ''; }; window.addEventListener('beforeunload', leave);
    function part() { if (stop || at >= tot) return Promise.resolve(); var k = at, one = list2.slice(k, k + 5); at += 5;
      return post({ action: 'publish', type: type, ids: JSON.stringify(one), accounts: JSON.stringify(a), opt: JSON.stringify(poVals()), queue: type === 'queue' && qs && qs.length > 1 ? qSel.value : '', times: JSON.stringify(tm.slice(k, k + 5)) }).then(function (j) { sent += one.length; if (!j.ok) { stop = true; all.err = j.error; return; } all.results = all.results.concat(j.results || []); if (tot > 5) toast(sent + ' / ' + tot, 'info'); return part(); }, function () { stop = true; all.net = (all.net || 0) + one.length; all.maybe = (all.maybe || []).concat(one); }); }
    return Promise.all(type === 'queue' ? [part()] : [part(), part(), part()]).then(function () { return all; }).then(function (j) {
      window.removeEventListener('beforeunload', leave); if (j.err && !j.results.length && !j.net) j = { ok: false, error: j.err };
      $$('button', bar).forEach(function (b) { b.disabled = false; });
      if (!j.ok) return toast(j.error || T.err, 'error');
      var ok = 0, bad = 0, gone = {}, warn = [], why = []; j.results.forEach(function (r) { var it = byId(r.id); if (!it) return; if (!r.ok && r.error && why.indexOf(r.error) < 0) why.push(r.error);
        // نجح: اتجدول/اتحط في الطابور/اتنشر ⇒ يسيب المخزون ويبقى منشور عادي
        C.bad += (!r.ok && !r.gone ? 1 : 0) - (it.pub_error ? 1 : 0); if (r.ok) { ok++; gone[r.id] = 1; delete sel[r.id]; if (r.warn) warn.push(r.warn); } else { bad++; it.pub_error = r.error; if (r.gone) { gone[r.id] = 1; delete sel[r.id]; } } });
      (j.maybe || []).forEach(function (id) { delete sel[id]; });
      Object.keys(gone).forEach(gone1); items = items.filter(function (x) { return !gone[x.id]; });
      var pend = (j.results || []).filter(function (r) { return r.ok && r.status === 'publishing'; }).length; if (type === 'now') { k4 += ok - pend; k3 += pend; } else k3 += ok;
      if (j.net) toast(fmt(T.netMid, ok, j.net), 'error'); else if (pend && !bad) toast(fmt(T.wait, pend), 'info'); else toast(fmt(T.done, ok, bad) + (why.length === 1 ? '. ' + why[0] : ''), bad ? 'error' : 'success'); if (pend && window.cbWatch) window.cbWatch(); if (warn.length) toast(warn[0], 'error'); if (j.err) toast(fmt(T.partFail, tot - j.results.length) + ' ' + j.err, 'error'); paint();
      if (ok && C.posts && !document.getElementById('cb-went')) { var lst = document.getElementById('cb-list'), w = document.createElement('p'); w.id = 'cb-went'; w.className = 'cb-went'; w.innerHTML = '<a class="link font-semibold" href="' + esc(C.posts) + '">' + esc(C.postsT) + (C.rtl ? ' ←' : ' →') + '</a>'; if (lst) lst.parentNode.insertBefore(w, lst); }
    }).catch(function () { window.removeEventListener('beforeunload', leave); $$('button', bar).forEach(function (b) { b.disabled = false; }); toast(T.offline, 'error'); });
  }
  function longNote(q) { var n = ids().length; return n > 20 ? fmt(T.long, Math.max(1, Math.ceil(n * 4 / (q ? 1 : 3) / 60))) + '\n\n' : ''; } // نحو 4 ثوانٍ للمنشور، ثلاث دفعات معًا
  function isCar(i) { return (i.has || {}).carousel || (i.carousel || []).length; }
  function picks(f) { return ids().map(byId).filter(function (i) { return i && f(i); }); }
  function names(l) { return l.slice(0, 3).map(function (i) { return '«' + name(i).slice(0, 40) + '»'; }).join(C.rtl ? '، ' : ', ') + (l.length > 3 ? ' +' + (l.length - 3) : ''); }
  // كل ما يستحق التنبيه قبل الإرسال
  function warns() { var h = hid(), car = picks(function (i) { return isCar(i) && !live(i).length; }), no = picks(function (i) { return !isCar(i) && !live(i).length; }), m4 = $$('.cb-acc:checked').some(function (x) { return ['twitter', 'x', 'bluesky'].indexOf(x.dataset.pf) > -1; }) ? picks(function (i) { return live(i).length > 4; }) : [];
    return [h ? fmt(T.hidAsk, h) : '', car.length ? fmt(T.carNo, names(car)) : '', no.length ? T.noImg : '', m4.length ? fmt(T.max4, names(m4)) : '']; }
  function accNames() { return $$('.cb-acc:checked').map(function (x) { var l = x.closest('label'), ti = l.querySelector('svg title, [aria-label]'), n = l.lastChild.textContent.trim(), pf = ti ? (ti.tagName.toLowerCase() === 'title' ? ti.textContent : ti.getAttribute('aria-label')) : ''; return n + (pf ? ' (' + pf + ')' : ''); }).join(C.rtl ? '، ' : ', '); }
  bar.addEventListener('click', function (e) {
    var b = e.target.closest('[data-do]'); if (!b) return; var d = b.dataset.do;
    if (d === 'back') return ask((hid() ? fmt(T.hidAsk, hid()) + '\n\n' : '') + fmt(T.backAsk, ids().length)).then(function (y) { if (!y) return; var sent = ids(); return post({ action: 'back', ids: JSON.stringify(sent) }).then(function (j) { if (!j.ok) return toast(j.error || T.err, 'error'); var g = {}; (j.ids || []).forEach(function (x) { g[x] = 1; var bi = byId(x); if (bi && bi.pub_error) C.bad--; gone1(x); }); items = items.filter(function (x) { return !g[x.id]; }); sent.forEach(function (x) { delete sel[x]; }); toast(fmt(T.done, (j.ids || []).length, sent.length - (j.ids || []).length), (j.ids || []).length ? 'success' : 'error'); paint(); }).catch(function () { toast(T.offline, 'error'); }); });
    if (!C.conn && (d === 'now' || d === 'queue' || d === 'sched')) return toast(C.noConn, 'error');
    if (d === 'sched') { var h = $('#cb-sch').classList.toggle('hidden'); if (!h) { wide(true); prevT(); } return; }
    if (!accs().length) { wide(true); return toast(T.noAcc, 'error'); }
    if (poBad()) return;
    var pre = [longNote(d === 'queue').trim()].concat(warns()).filter(Boolean).join('\n\n'); if (pre) pre += '\n\n';
    if (d === 'now') return ask(pre + fmt(T.askNow, ids().length, accNames())).then(function (ok) { if (ok) run('now'); });
    if (d === 'queue') return qLoad().then(function () { var q = qNow(); return ask(pre + (q && q.blk ? fmt(T.qBlk, q.n, q.blk) + '\n\n' : '') + fmt(T.askQueue, ids().length, accNames()) + (q && qs.length > 1 ? '\n' + fmt(T.qTo, q.n) : '')); }).then(function (ok) { if (ok) run('queue'); });
  });
  $$('[name=cbm]').forEach(function (r) { r.addEventListener('change', function () { $$('.cb-spread').forEach(function (x) { x.classList.toggle('hidden', mode() !== 'spread'); }); $$('.cb-fillh').forEach(function (x) { x.classList.toggle('hidden', mode() !== 'fill'); }); $('#cb-prev').textContent = ''; prevT(); }); });
  function mode() { return ($$('[name=cbm]').find(function (r) { return r.checked; }) || {}).value; }
  function times() {
    var s = $('#cb-start').value; if (!s) { var el = $('#cb-start'); if (el) el.focus(); return Promise.reject(new Error(T.needStart || T.err)); }
    if (new Date(s) - Date.now() > 366 * 864e5) return Promise.reject(new Error(T.far));
    if (mode() === 'one') return Promise.resolve(ids().map(function () { return s.slice(0, 16) + ':00'; }));
    return post({ action: 'spread', mode: mode(), ids: JSON.stringify(ids()), start: s, every: (+$('#cb-every').value || 1) * (+$('#cb-unit').value), from: $('#cb-from').value, to: $('#cb-to').value })
      .then(function (j) { if (!j.ok) throw new Error(j.error); busyD = j.busy; return j.times; });
  }
  var pvN = 0, busyD = null, shown = '', pvTm = 0;
  // شهر بشهر: ما هو مجدول من قبل وما سيُضاف، قبل التأكيد
  function month(ts) { var by = {}, ms = [], ar = C.rtl ? 'ar-u-nu-latn' : 'en'; ts.forEach(function (x) { var d = x.slice(0, 10), m = x.slice(0, 7); (by[d] = by[d] || []).push(x.slice(11, 16)); if (ms.indexOf(m) < 0) ms.push(m); });
    var cut = ts.filter(function (x) { return ms.indexOf(x.slice(0, 7)) > 2; }), dn = function (d) { return new Date(d + 'T12:00Z').toLocaleDateString(ar, { day: 'numeric', month: 'long', timeZone: 'UTC' }); };
    return '<p class="cb-lg"><span><i class="n"></i>' + esc(T.pvNew) + '</span>' + (busyD ? '<span><i></i>' + esc(T.pvOld) + '</span>' : '<b>' + esc(T.pvNo) + '</b>') + '</p><div class="cb-ms">' + ms.slice(0, 3).map(function (m) { var f = new Date(m + '-01T12:00Z'), n = new Date(Date.UTC(f.getUTCFullYear(), f.getUTCMonth() + 1, 0)).getUTCDate(), h = '';
      for (var i = 0; i < 7; i++) h += '<small>' + esc(new Date(Date.UTC(2027, 0, 3 + (i + T.ws) % 7, 12)).toLocaleDateString(ar, { weekday: 'short', timeZone: 'UTC' })) + '</small>'; for (i = (f.getUTCDay() - T.ws + 7) % 7; i > 0; i--) h += '<span></span>';
      for (i = 1; i <= n; i++) { var d = m + '-' + (i < 10 ? '0' : '') + i, a = by[d] || [], b = (busyD || {})[d] || []; h += '<span class="d' + (a.length ? ' n' : b.length ? ' o' : '') + '"' + (a.length || b.length ? ' title="' + esc([a.length ? (T.pvNew + ': ' + a.join(' ')) : '', b.length ? (T.pvOld + ': ' + b.map(function (x) { return x[0] + ' ' + x[1]; }).join(' · ')) : ''].filter(Boolean).join('\n')) + '"' : '') + '><b>' + i + '</b>' + (a.length ? '<em dir="ltr">' + (a.length > 1 ? '+' + a.length : a[0]) + '</em>' : '') + (b.length ? '<i>' + b.length + '</i>' : '') + '</span>'; }
      return '<section><h4>' + esc(f.toLocaleDateString(ar, { month: 'long', year: 'numeric', timeZone: 'UTC' })) + '</h4><div class="cb-mg">' + h + '</div></section>'; }).join('') + '</div>' + (cut.length ? '<p>' + esc(fmt(T.pvMore, cut.length, dn(cut[cut.length - 1].slice(0, 10)))) + '</p>' : '')
      + '<details class="mt-2"' + (ts.length < 11 ? ' open' : '') + '><summary class="cursor-pointer font-semibold">' + esc(T.tmList) + '</summary><ol class="mt-1 space-y-1">' + ids().map(function (k, n) { var x = ts[n] || ''; return '<li class="flex flex-wrap gap-2"><bdi dir="ltr" class="tabular-nums">' + esc(x.slice(0, 10).split('-').reverse().join('/') + ' ' + x.slice(11, 16)) + '</bdi><span dir="auto" class="min-w-0 truncate">' + esc(byId(k) ? name(byId(k)) : '') + '</span></li>'; }).join('') + '</ol></details>'; }
  function prevT() { var my = ++pvN; if (mode() === 'one' || !$('#cb-start').value || !ids().length || $('#cb-sch').classList.contains('hidden')) return;
    times().then(function (ts) { if (my !== pvN) return; shown = ts.join(); $('#cb-prev').innerHTML = month(ts); }).catch(function (e) { if (my === pvN) { shown = ''; $('#cb-prev').textContent = e.message; } }); }
  ['cb-start', 'cb-every', 'cb-unit', 'cb-from', 'cb-to'].forEach(function (id) { $('#' + id).addEventListener('change', prevT); });
  $('#cb-go').addEventListener('click', function () { if (!accs().length) return toast(T.noAcc, 'error'); if (poBad()) return; times().then(function (ts) { if (mode() !== 'one' && shown !== ts.join()) { pvN++; shown = ts.join(); $('#cb-prev').innerHTML = month(ts); return toast(T.pvChg, 'error'); } return post({ action: 'clash', times: JSON.stringify(ts), accounts: JSON.stringify(accs()) }).then(function (j) { return j.hit || []; }, function () { return []; }).then(function (hit) { var pre = [longNote().trim()].concat(warns(), [hit.length ? T.clash + '\n' + hit.map(function (h) { return h.t + ' · ' + h.x; }).join('\n') : '', mode() === 'one' && ids().length > 1 ? T.sameTime : '', mode() === 'one' && ts[0] && isBlack(ts[0]) ? T.black : '']).filter(Boolean).join('\n\n'); return (pre ? ask(pre) : Promise.resolve(true)).then(function (ok) { if (ok) return run('schedule', ts); }); }); }).catch(function (e) { toast(e.message || T.err, 'error'); }); });
  // الموعد الافتراضي محسوب بتوقيت مساحة العمل (CB.tz) لأن السيرفر بيفسّر الموعد بنفس التوقيت
  (function () { var el = $('#cb-start'); if (!el) return; var v;
    var nx = new Date(Math.ceil((Date.now() + 3600e3) / 9e5) * 9e5); // بعد ساعة على الأقل، ثم أقرب ربع ساعة
    try { var p = new Intl.DateTimeFormat('en-CA', { timeZone: CB.tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(nx).reduce(function (o, x) { o[x.type] = x.value; return o; }, {});
      v = p.year + '-' + p.month + '-' + p.day + 'T' + (p.hour === '24' ? '00' : p.hour) + ':' + p.minute; }
    catch (e) { v = new Date(nx - nx.getTimezoneOffset() * 6e4).toISOString().slice(0, 16); }
    el.value = v; try { var q = new Intl.DateTimeFormat('en-CA', { timeZone: CB.tz, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(new Date()).reduce(function (o, x) { o[x.type] = x.value; return o; }, {}); el.min = q.year + '-' + q.month + '-' + q.day + 'T' + (q.hour === '24' ? '00' : q.hour) + ':' + q.minute; } catch (e) {} })();
  paint();
})();
