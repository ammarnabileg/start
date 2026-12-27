/* حملة سريعة: شكل حديث فوق نفس الفورم - الحساب والهدف ونوع الإعلان والإطلاق كروت، المنشورات كروت بصرية،
   الميزانية بأزرار +/−، السن بشريط، النوع أزرار. كل اختيار بيغيّر الحقل الأصلي ويطلق change عشان المعاينة والملخص يتحدثوا. */
(function () {
  var form = document.getElementById('adcForm'), U = window.ADCU; if (!form || !U || form.dataset.adq) return; form.dataset.adq = '1';
  var syncs = [], LB = U.lab || {}; form.addEventListener('input', function () { syncs.forEach(function (s) { s(); }); }); // القالب والاقتراح الذكي يغيّران الحقل: الكارت يتبعه
  function mark(box, cls, v) { box.querySelectorAll('[data-v]').forEach(function (x) { var on = x.dataset.v === v; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); }); }
  function grp(box, l) { box.setAttribute('role', 'group'); if (l) box.setAttribute('aria-label', l); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-5 h-5') : ''; }
  function fire(el) { el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
  // الأقسام
  var SEC = [['target', '#078A4C', U.d1], ['megaphone', '#078A4C', U.d2], ['wallet', '#147A4D', U.d3], ['users', '#078A4C', U.d4], ['play', '#d97706', U.d5]];
  [].forEach.call(form.querySelectorAll(':scope > section.card'), function (s, i) { var h = s.querySelector('h2'), m = SEC[i]; if (!h || !m) return; s.classList.add('abx-card'); s.style.setProperty('--c', m[1]);
    var head = document.createElement('div'); head.className = 'flex items-center gap-3'; head.innerHTML = '<span class="abx-ic">' + ic(m[0]) + '</span><div><h2 class="font-bold text-ink-900">' + esc(h.textContent.replace(/^\d+\.\s*/, '')) + '</h2><small class="text-xs text-ink-500">' + esc(m[2]) + '</small></div><span class="adq-n">' + (i + 1) + '</span>'; h.replaceWith(head); });
  // قايمة → كروت
  function cards(sel, opts) { if (!sel) return; var box = document.createElement('div'); box.className = 'adq-cards ' + (opts.cls || '');
    box.innerHTML = [].map.call(sel.options, function (o) { if (!o.value) return ''; var m = (opts.map || {})[o.value] || [];
      return '<button type="button" data-v="' + esc(o.value) + '" class="adq-card' + (o.value === sel.value ? ' on' : '') + '">' + (m[0] ? '<span class="adq-ci" style="--c:' + (m[1] || '#078A4C') + '">' + ic(m[0]) + '</span>' : '') + '<b>' + esc(opts.label ? opts.label(o) : o.text) + '</b>' + (m[2] || opts.sub ? '<small>' + esc(m[2] || opts.sub(o)) + '</small>' : '') + '</button>'; }).join('');
    sel.classList.add('abx-hide'); sel.tabIndex = -1; sel.after(box); grp(box, LB[sel.name]); var sy = function () { mark(box, 0, sel.value); }; syncs.push(sy); sy();
    box.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; sel.value = b.dataset.v; fire(sel); }); return box; }
  function radios(name, map) { var rs = [].slice.call(form.querySelectorAll('input[name="' + name + '"]')); if (!rs.length) return; var wrap = rs[0].closest('section'), host = rs[0].closest('label').parentNode, box = document.createElement('div'); box.className = 'adq-cards two';
    box.innerHTML = rs.map(function (r) { var m = map[r.value] || []; return '<button type="button" data-v="' + esc(r.value) + '" class="adq-card big' + (r.checked ? ' on' : '') + (m[3] ? ' ' + m[3] : '') + '"><span class="adq-ci" style="--c:' + (m[1] || '#078A4C') + '">' + ic(m[0] || 'dots') + '</span><b>' + esc(r.closest('label').textContent.trim()) + '</b><small>' + esc(m[2] || '') + '</small></button>'; }).join('');
    rs[0].closest('label').before(box); rs.forEach(function (r) { r.closest('label').classList.add('abx-hide'); r.tabIndex = -1; r.addEventListener('change', function () { sy(); }); }); grp(box, LB[name]); var sy = function () { var c = rs.filter(function (x) { return x.checked; })[0]; mark(box, 0, c ? c.value : ''); }; syncs.push(sy); sy();
    box.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; var r = rs.filter(function (x) { return x.value === b.dataset.v; })[0]; r.checked = true; fire(r); }); }
  // الحساب
  cards(form.querySelector('#adcTarget'), { cls: 'acc', label: function (o) { return o.dataset.name || o.text; }, sub: function (o) { var c = o.value.split('|')[2]; return (c ? U.cur + ' ' + c + ' · ' : '') + (o.dataset.acc || ''); } });
  // الهدف
  var GM = { engagement: ['heart', '#078A4C'], traffic: ['pointer', '#078A4C'], awareness: ['eye', '#078A4C'], reach: ['eye', '#078A4C'], video_views: ['play', '#ea580c'], video: ['play', '#ea580c'], leads: ['users', '#147A4D'], lead_generation: ['users', '#147A4D'], messages: ['chat', '#078A4C'], conversions: ['target', '#147A4D'], sales: ['wallet', '#147A4D'], app_installs: ['grid', '#5C6862'] };
  cards(form.querySelector('select[name=goal]'), { cls: 'goal', map: GM });
  // نوع الإعلان والإطلاق
  radios('mode', { boost: ['up', '#078A4C', U.boostD], 'new': ['image', '#078A4C', U.newD] });
  radios('launch', { paused: ['pause', '#147A4D', U.pausedD], active: ['play', '#dc2626', U.activeD, 'danger'] });
  // المنشورات ككروت
  var ps = form.querySelector('#adcPost'), tg = form.querySelector('#adcTarget');
  if (ps) { var pg = document.createElement('div'); pg.className = 'adq-posts'; ps.closest('div').after(pg); ps.classList.add('abx-hide'); ps.tabIndex = -1; grp(pg, LB.post); syncs.push(function () { mark(pg, 0, ps.value); });
    var paintPosts = function () { var conn = tg ? ((tg.selectedOptions[0] || {}).dataset || {}).conn : '', os = [].filter.call(ps.options, function (o) { return o.value && (!o.dataset.conn || o.dataset.conn === conn); });
      pg.innerHTML = os.length ? os.map(function (o) { var t = o.text.split(' · '), pf = o.dataset.pf === 'instagram' ? 'insta' : 'fb'; return '<button type="button" data-v="' + esc(o.value) + '" class="adq-post' + (o.value === ps.value ? ' on' : '') + '"><span class="adq-pf ' + (/insta/.test(pf) ? 'ig' : 'fb') + '">' + (/insta/.test(pf) ? 'IG' : 'f') + '</span><p dir="auto">' + esc(t.slice(2).join(' · ') || '-') + '</p><small>' + esc(t[0] || '') + '</small></button>'; }).join('')
        : '<p class="text-xs text-ink-400">' + esc(U.noPosts) + '</p>'; };
    pg.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; ps.value = b.dataset.v; fire(ps); });
    if (tg) tg.addEventListener('change', paintPosts); paintPosts(); }
  // الميزانية
  var bu = form.querySelector('input[name=budget]');
  if (bu) { var w = document.createElement('div'); w.className = 'abx-step'; bu.parentNode.insertBefore(w, bu); w.innerHTML = '<button type="button" data-d="-1" aria-label="' + esc(U.less) + '">−</button>'; w.appendChild(bu); w.insertAdjacentHTML('beforeend', '<button type="button" data-d="1" aria-label="' + esc(U.more) + '">+</button>');
    var q = document.createElement('div'); q.className = 'abx-quick'; w.after(q);
    // المبالغ السريعة بحسب العملة: من المعتاد في حملاتك إن وُجد، وإلا بمقياس تقريبي للعملة (100 جنيه ليست 100 دينار)
    var K = { EGP: 50, SDG: 1000, IQD: 1000, LBP: 50000, SYP: 10000, YER: 500, JPY: 100, INR: 50, PKR: 200, TRY: 20, DZD: 100, SAR: 4, AED: 4, QAR: 4, MAD: 10 };
    var paintQ = function () { var c = ((tg && tg.value) || '').split('|')[2] || '', ref = +(((window.ADC || {}).ref || {})[c] || 0), u = ref > 0 ? ref / 10 : K[c] || 1, rd = function (n) { var p = Math.pow(10, Math.max(0, Math.floor(Math.log10(n)) - 1)); return Math.max(1, Math.round(n / p) * p); };
      q.innerHTML = [5, 10, 20, 50].map(function (x) { return rd(x * u); }).map(function (x) { return '<button type="button" data-a="' + x + '">' + x.toLocaleString('en-US') + '</button>'; }).join(''); };
    paintQ(); if (tg) tg.addEventListener('change', paintQ);
    w.addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (!b) return; var v = adcAmt(bu.value), s = Math.max(1, Math.pow(10, Math.floor(Math.log10(Math.max(1, v))) - 1)); bu.value = Math.max(1, Math.round((v + s * +b.dataset.d) * 100) / 100); fire(bu); });
    q.addEventListener('click', function (e) { var b = e.target.closest('[data-a]'); if (b) { bu.value = b.dataset.a; fire(bu); } }); }
  // قوايم قصيرة → أزرار
  ['budget_type', 'gender'].forEach(function (n) { var s = form.querySelector('select[name=' + n + ']'); if (!s) return; var g = document.createElement('div'); g.className = 'abx-seg';
    g.innerHTML = [].map.call(s.options, function (o) { return '<button type="button" data-v="' + esc(o.value) + '" class="' + (o.value === s.value ? 'on' : '') + '">' + esc(o.text) + '</button>'; }).join(''); s.classList.add('abx-hide'); s.tabIndex = -1; s.after(g); grp(g, LB[n]); var sy = function () { mark(g, 0, s.value); }; syncs.push(sy); sy();
    g.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; s.value = b.dataset.v; fire(s); }); });
  // السن
  var mn = form.querySelector('input[name=age_min]'), mx = form.querySelector('input[name=age_max]');
  if (mn && mx) { var lo = 18, hi = 65, box = document.createElement('div'); box.className = 'abx-age col-span-full';
    box.innerHTML = '<div class="flex items-center justify-between mb-1"><span class="label !mb-0">' + esc(U.age) + '</span><b data-al></b></div><div class="abx-rg"><i></i><input type="range" min="18" max="65" data-r="min" aria-label="' + esc(U.from) + '"><input type="range" min="18" max="65" data-r="max" aria-label="' + esc(U.to) + '"></div><div class="abx-quick">' + [[18, 24], [25, 34], [35, 44], [45, 65], [18, 65]].map(function (r) { return '<button type="button" data-ag="' + r[0] + '-' + r[1] + '">' + r[0] + '-' + r[1] + '</button>'; }).join('') + '</div>';
    var l1 = mn.closest('div'), l2 = mx.closest('div'); l1.parentNode.insertBefore(box, l1); l1.classList.add('abx-hide'); l2.classList.add('abx-hide');
    var r1 = box.querySelector('[data-r=min]'), r2 = box.querySelector('[data-r=max]');
    var paint = function () { var a = +mn.value || lo, b = +mx.value || hi; r1.value = a; r2.value = b; box.querySelector('[data-al]').textContent = a + ' - ' + b + (b >= hi ? '+' : ''); var bar = box.querySelector('i'); bar.style.insetInlineStart = (a - lo) / (hi - lo) * 100 + '%'; bar.style.insetInlineEnd = (hi - b) / (hi - lo) * 100 + '%'; };
    var set = function (a, b) { mn.value = a; mx.value = b; fire(mn); fire(mx); paint(); }; syncs.push(function () { paint(); });
    r1.addEventListener('input', function () { set(Math.min(+r1.value, +r2.value - 1), +r2.value); }); r2.addEventListener('input', function () { set(+r1.value, Math.max(+r2.value, +r1.value + 1)); });
    box.addEventListener('click', function (e) { var b = e.target.closest('[data-ag]'); if (b) { var g = b.dataset.ag.split('-'); set(+g[0], +g[1]); } }); paint(); }
})();
