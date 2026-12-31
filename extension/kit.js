// أدوات مشتركة بين أجزاء الإضافة: الشعار، وروابط المنصة، وبطاقة الشركة، وتسجيل المتابعة
(function () {
  if (window.__ungizKit) return;
  const AR = (document.documentElement.lang || navigator.language || '').toLowerCase().startsWith('ar') || (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const MARK = '<svg class="ap-mark" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 9.6 24.6 21.4H7.4z" fill="#fff" stroke="#fff" stroke-width="4" stroke-linejoin="round"/></svg>';
  const rel = u => String(u || '').replace(/^https?:\/\/[^/]+/, '');
  const FREE = /^(gmail|googlemail|outlook|hotmail|live|msn|yahoo|ymail|icloud|me|aol|proton|protonmail|gmx|zoho|mail)\./i;
  const domOf = e => { const d = String(e || '').split('@')[1] || ''; return !d || FREE.test(d) ? '' : d.toLowerCase(); };
  // شركة: ما هي عندنا الآن، وأزرار إضافتها لما ليست فيه
  function company(dom, co) {
    if (!dom || !co) return ''; const c = (o, l, t) => o ? '<a class="ap-chip on" href="#" data-kg="' + esc(rel(o.url)) + '">✓ ' + l + '</a>' : '<button type="button" class="ap-chip" data-kc="' + t + '">+ ' + l + '</button>';
    return '<div class="ap-card" data-kd="' + esc(dom) + '"><h4 class="ap-sec">' + T('شركته', 'Their company') + ' · <bdi dir="ltr">' + esc(dom) + '</bdi></h4><div class="ap-chips">' + c(co.target, T('مستهدفة', 'Target'), 'add_target_company') + c(co.vendor, T('مورد', 'Vendor'), 'save_vendor') + c(co.competitor, T('منافس', 'Competitor'), 'add_competitor') + '</div></div>';
  }
  const coArgs = (tool, dom, name) => { const n = name || dom.split('.')[0].replace(/^./, c => c.toUpperCase()); return tool === 'add_target_company' ? { q: dom } : tool === 'save_vendor' ? { name: n, domain: dom } : { name: n, url: 'https://' + dom }; };
  // عميل مسجّل: ملاحظة وموعد متابعة من مكانك
  function follow(id) {
    return '<details class="ap-card ap-msg" data-kf="' + (+id) + '"><summary>' + T('سجّل ملاحظة أو موعد متابعة', 'Log a note or follow-up') + '</summary><div class="ap-form"><label>' + T('ملاحظة', 'Note') + '<textarea rows="2" maxlength="2000" dir="auto" data-kn></textarea></label><label>' + T('موعد المتابعة', 'Follow-up') + '<input type="datetime-local" data-ka></label><button type="button" class="ap-btn pri full" data-ks>' + T('حفظ', 'Save') + '</button></div></details>';
  }
  /* ضغطات البطاقات المشتركة: يعيد true إن كانت الضغطة لها */
  function click(e, o) {
    const b = e.target.closest('[data-kg],[data-kc],[data-ks]'); if (!b) return false; e.preventDefault();
    if (b.dataset.kg) { o.open(b.dataset.kg); return true; }
    if (b.dataset.kc) { const d = b.closest('[data-kd]').dataset.kd; b.disabled = true; o.ask(b.dataset.kc, coArgs(b.dataset.kc, d)).then(r => { if (r.error) { b.disabled = false; return o.toast(o.err(r.error), 1); } b.className = 'ap-chip on'; b.textContent = '✓ ' + b.textContent.slice(2); o.toast(T('تمت الإضافة', 'Added')); if (o.done) o.done(); }); return true; }
    const f = b.closest('[data-kf]'), n = f.querySelector('[data-kn]').value.trim(), a = f.querySelector('[data-ka]').value; if (!n && !a) { o.toast(T('اكتب ملاحظة أو اختر موعدًا.', 'Write a note or pick a time.'), 1); return true; }
    b.disabled = true; o.ask('crm_log_activity', Object.assign({ lead_id: +f.dataset.kf, kind: 'note', body: n || T('موعد متابعة', 'Follow-up') }, a ? { next_at: a } : {})).then(r => { b.disabled = false; if (r.error) return o.toast(o.err(r.error), 1); f.open = false; f.querySelector('[data-kn]').value = ''; f.querySelector('[data-ka]').value = ''; o.toast(T('حُفظ في سجل العميل', 'Saved to the lead history')); }); return true;
  }
  // مساحة العرض دون شريط التمرير
  const vw = () => document.documentElement.clientWidth || innerWidth, vh = () => innerHeight, clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const keep = (k, v) => { try { chrome.storage.local.set({ [k]: v }); } catch (er) {} };
  const recall = (k, fn) => { try { chrome.storage.local.get(k, v => { if (v && v[k]) fn(v[k]); }); chrome.storage.onChanged.addListener((c, a) => { if (a === 'local' && c[k] && c[k].newValue) fn(c[k].newValue); }); } catch (er) {} };
  let side = 'right', sideFn = null, zone = null;
  function dropZone(on) {
    if (on && !zone) { zone = document.createElement('div'); zone.id = 'ap-drop'; zone.setAttribute('dir', AR ? 'rtl' : 'ltr'); const x = document.createElement('b'), s = document.createElement('span'); x.textContent = '×'; s.textContent = T('إخفاء حتى تحديث الصفحة', 'Hide until you reload'); zone.append(x, s); document.body.append(zone); zone.offsetWidth; }
    if (zone) zone.classList.toggle('on', !!on); if (!on && zone) zone.classList.remove('hot');
  }
  /* الأيقونة العائمة: تُترك في أي نقطة، وتنزلق مع سرعة اليد، وتلتصق بالحافة إن لامستها. الأسهم تحركها من لوحة المفاتيح */
  function drag(t, tap) {
    const SNAP = 30, KEY = 'apTab'; let st = { e: 'right', o: .42 }, d = null, moved = false, raf = 0, dead = false;
    const cls = (add) => { t.classList.remove('ap-dock', 'ap-dock-left', 'ap-dock-right', 'ap-dock-top', 'ap-dock-bottom', 'ap-free', 'ap-near', 'ap-drag'); t.classList.add(...add); };
    const at = (x, y) => Object.assign(t.style, { left: x + 'px', top: y + 'px', right: 'auto', bottom: 'auto', insetInlineEnd: 'auto' });
    function place(fly) { const W = vw(), H = vh(); t.classList.toggle('ap-fly', !!fly); cls(st.e ? ['ap-dock', 'ap-dock-' + st.e] : ['ap-free']); const w = t.offsetWidth, h = t.offsetHeight; let x, y;
      if (st.e === 'right' || st.e === 'left') { x = st.e === 'right' ? W - w : 0; y = clamp(st.o * H - h / 2, 0, H - h); }
      else if (st.e) { y = st.e === 'bottom' ? H - h : 0; x = clamp(st.o * W - w / 2, 0, W - w); }
      else { x = clamp(st.x * W, 0, W - w); y = clamp(st.y * H, 0, H - h); }
      at(x, y); side = x + w / 2 < W / 2 ? 'left' : 'right'; if (sideFn) sideFn(); }
    function settle(x, y) { const W = vw(), H = vh(), w = t.offsetWidth, h = t.offsetHeight; x = clamp(x, 0, W - w); y = clamp(y, 0, H - h);
      const g = { left: x, right: W - w - x, top: y, bottom: H - h - y }, e = Object.keys(g).sort((a, b) => g[a] - g[b])[0];
      st = g[e] < SNAP ? { e: e, o: e === 'left' || e === 'right' ? (y + h / 2) / H : (x + w / 2) / W } : { e: '', x: x / W, y: y / H }; place(true); keep(KEY, st); }
    const stop = () => { cancelAnimationFrame(raf); raf = 0; dropZone(false); document.documentElement.classList.remove('ap-moving'); removeEventListener('keydown', esc1, true); };
    const esc1 = ev => { if (ev.key !== 'Escape' || !d) return; ev.preventDefault(); ev.stopPropagation(); d = null; moved = true; stop(); place(true); };
    const hot = () => { if (!zone || !d) return false; const r = zone.getBoundingClientRect(); return d.px > r.left - 24 && d.px < r.right + 24 && d.py > r.top - 24; };
    function step() { raf = 0; if (!d) return; const w = t.offsetWidth, h = t.offsetHeight, x = clamp(d.px - d.dx, 0, vw() - w), y = clamp(d.py - d.dy, 0, vh() - h); at(x, y);
      t.classList.toggle('ap-near', Math.min(x, y, vw() - w - x, vh() - h - y) < SNAP); const z = hot(); if (zone) zone.classList.toggle('hot', z); t.classList.toggle('ap-out', z); }
    t.addEventListener('dragstart', ev => ev.preventDefault());
    t.addEventListener('pointerdown', ev => { if (ev.button || !ev.isPrimary) return; const r = t.getBoundingClientRect(); moved = false; d = { sx: ev.clientX, sy: ev.clientY, px: ev.clientX, py: ev.clientY, dx: ev.clientX - r.left, dy: ev.clientY - r.top, on: false, v: [] }; try { t.setPointerCapture(ev.pointerId); } catch (er) {} });
    t.addEventListener('pointermove', ev => { if (!d) return; d.px = ev.clientX; d.py = ev.clientY; if (!d.on) { if (Math.hypot(d.px - d.sx, d.py - d.sy) < 5) return;
        d.on = true; t.classList.remove('ap-fly'); cls(['ap-free', 'ap-drag']); d.dx = Math.min(d.dx, t.offsetWidth); d.dy = Math.min(d.dy, t.offsetHeight); dropZone(true); document.documentElement.classList.add('ap-moving'); addEventListener('keydown', esc1, true); }
      d.v.push([ev.timeStamp, d.px, d.py]); while (d.v.length > 2 && ev.timeStamp - d.v[0][0] > 90) d.v.shift(); if (!raf) raf = requestAnimationFrame(step); });
    const end = ev => { if (!d) return; if (!d.on) { d = null; return; } moved = true; step(); const out = ev.type === 'pointerup' && hot(), x = parseFloat(t.style.left), y = parseFloat(t.style.top), a = d.v[0], b = d.v[d.v.length - 1], ms = b && a ? b[0] - a[0] : 0, still = b ? ev.timeStamp - b[0] > 70 : true; d = null; stop(); t.classList.remove('ap-out');
      if (out) { dead = true; t.classList.add('ap-gone'); return; }
      const k = ms > 10 && !still ? 130 / ms : 0; settle(x + (k ? (b[1] - a[1]) * k : 0), y + (k ? (b[2] - a[2]) * k : 0)); };
    t.addEventListener('pointerup', end); t.addEventListener('pointercancel', end);
    t.addEventListener('click', ev => { if (moved) { moved = false; ev.preventDefault(); return; } tap(); });
    t.addEventListener('keydown', ev => { moved = false; const q = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[ev.key]; if (!q) return; ev.preventDefault(); ev.stopPropagation(); const n = ev.shiftKey ? 120 : 40, r = t.getBoundingClientRect(); settle(r.left + q[0] * n, r.top + q[1] * n); });
    addEventListener('resize', () => { if (t.isConnected && !d) place(); }); place();
    recall(KEY, v => { if (d || dead || JSON.stringify(v) === JSON.stringify(st)) return; st = v; place(); });
  }
  /* اللوحة: تُفتح في جهة الأيقونة، وتُسحب من رأسها إلى أي مكان، وتلتصق بأي من الجانبين، ويتغير حجمها */
  function dock(p) {
    const KEY = 'apPanel', h = p.querySelector('.ap-h'); let st = { m: 'auto', w: 380, h: 620, x: .5, y: .08 }, d = null, raf = 0; if (!h) return;
    const rs = document.createElement('i'); rs.className = 'ap-rs'; rs.setAttribute('aria-hidden', 'true'); p.append(rs); h.title = T('اسحب لتحريك اللوحة، وانقر مرتين لإعادتها إلى الجانب', 'Drag to move, double-click to dock');
    const mode = () => vw() < 560 ? (side === 'left' ? 'left' : 'right') : st.m === 'auto' ? side : st.m;
    function place(fly) { const m = mode(), W = vw(), H = vh(), w = clamp(st.w, 300, Math.max(300, Math.min(680, W * .94))); p.classList.toggle('ap-fly', !!fly); p.classList.remove('ap-pl', 'ap-pr', 'ap-pf'); p.classList.add(m === 'free' ? 'ap-pf' : m === 'left' ? 'ap-pl' : 'ap-pr'); p.style.width = Math.min(w, W * .94) + 'px';
      if (m === 'free') { const hh = clamp(st.h, 320, Math.max(320, H - 16)); Object.assign(p.style, { height: hh + 'px', left: clamp(st.x * W, 0, Math.max(0, W - w)) + 'px', top: clamp(st.y * H, 0, Math.max(0, H - hh)) + 'px' }); } else Object.assign(p.style, { height: '', left: '', top: '' }); }
    const near = () => d.px < 24 ? 'left' : d.px > vw() - 24 ? 'right' : '';
    function step() { raf = 0; if (!d) return; if (d.rs) { const m = d.m; st.w = clamp(m === 'left' ? d.w + d.px - d.sx : m === 'right' ? d.w - d.px + d.sx : d.w + d.px - d.sx, 300, 680); if (m === 'free') st.h = clamp(d.h + d.py - d.sy, 320, vh() - 16); place(); return; }
      const W = vw(), H = vh(); p.style.left = clamp(d.px - d.dx, 0, Math.max(0, W - p.offsetWidth)) + 'px'; p.style.top = clamp(d.py - d.dy, 0, Math.max(0, H - 56)) + 'px'; const n = near(); p.classList.toggle('ap-sl', n === 'left'); p.classList.toggle('ap-sr', n === 'right'); }
    const down = (el, size) => { el.addEventListener('pointerdown', ev => { if (ev.button || !ev.isPrimary || ev.target.closest('button,a,input,select') || (!size && vw() < 560)) return; const r = p.getBoundingClientRect(); d = { rs: size, m: mode(), sx: ev.clientX, sy: ev.clientY, px: ev.clientX, py: ev.clientY, dx: ev.clientX - r.left, dy: ev.clientY - r.top, w: r.width, h: r.height, on: false }; el.setPointerCapture(ev.pointerId); });
      el.addEventListener('pointermove', ev => { if (!d) return; d.px = ev.clientX; d.py = ev.clientY; if (!d.on) { if (Math.hypot(d.px - d.sx, d.py - d.sy) < 5) return; d.on = true; document.documentElement.classList.add('ap-moving'); p.classList.remove('ap-fly'); p.classList.add('ap-mv');
            if (!size && d.m !== 'free') { p.classList.remove('ap-pl', 'ap-pr'); p.classList.add('ap-pf'); p.style.height = clamp(st.h, 320, vh() - 16) + 'px'; } } if (!raf) raf = requestAnimationFrame(step); });
      const up = () => { if (!d) return; const g = d; if (g.on) step(); cancelAnimationFrame(raf); raf = 0; const n = g.on && !size ? near() : ''; d = null; document.documentElement.classList.remove('ap-moving'); p.classList.remove('ap-mv', 'ap-sl', 'ap-sr'); if (!g.on) return;
        if (!size) { if (n) st.m = n; else { st.m = 'free'; st.x = parseFloat(p.style.left) / vw(); st.y = parseFloat(p.style.top) / vh(); } } place(!size); keep(KEY, st); };
      el.addEventListener('pointerup', up); el.addEventListener('pointercancel', up); };
    down(h, false); down(rs, true);
    h.addEventListener('dblclick', ev => { if (ev.target.closest('button,a')) return; st.m = 'auto'; place(true); keep(KEY, st); });
    sideFn = () => { if (p.isConnected && !d && !p.classList.contains('open')) place(); }; addEventListener('resize', () => { if (p.isConnected && !d) place(); }); place();
    recall(KEY, v => { if (d) return; st = Object.assign(st, v); place(); });
  }
  window.__ungizKit = { drag, dock, MARK, company, coArgs, follow, click, domOf, rel };
})();
