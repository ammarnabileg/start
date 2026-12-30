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
  window.__ungizKit = { MARK, company, coArgs, follow, click, domOf, rel };
})();
