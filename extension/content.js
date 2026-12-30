// ungiz.com على لينكدإن: لوحة جانبية + زر داخل الصفحة + كشف بالجملة
(function () {
  if (window.__aipush) return; window.__aipush = 1;
  const AR = (document.documentElement.lang || navigator.language || '').toLowerCase().startsWith('ar');
  const T = (a, e) => AR ? a : e;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const ask = (tool, args) => new Promise(r => { try { chrome.runtime.sendMessage({ tool, args }, x => r(x || { error: 'No response' })); } catch (e) { r({ error: T('أعد تحميل الصفحة (حُدّثت الإضافة).', 'Reload the page (extension updated).') }); } });
  const K = window.__ungizKit;
  const openApp = path => chrome.runtime.sendMessage({ open: path });
  const I = {
    mail: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>',
    phone: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>',
    wa: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.5 14.4c-.3-.1-1.7-.8-2-.9s-.5-.1-.7.1-.8.9-.9 1.1-.3.2-.6.1a8 8 0 0 1-2.4-1.5 9 9 0 0 1-1.6-2c-.2-.3 0-.4.1-.6l.4-.5.3-.5v-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6a1.1 1.1 0 0 0-.8.4 3.4 3.4 0 0 0-1 2.5 5.9 5.9 0 0 0 1.2 3.1 13.5 13.5 0 0 0 5.2 4.6c.7.3 1.3.5 1.7.6a4.2 4.2 0 0 0 1.9.1 3.2 3.2 0 0 0 2.1-1.5 2.6 2.6 0 0 0 .2-1.5c-.1-.1-.3-.2-.6-.3zM12 21.8a9.9 9.9 0 0 1-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4A9.8 9.8 0 1 1 12 21.8zm8.4-18.2A11.8 11.8 0 0 0 1.6 17.7L0 24l6.4-1.7A11.8 11.8 0 0 0 23.9 12a11.7 11.7 0 0 0-3.5-8.4z"/></svg>',
    copy: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>',
    x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    spark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/></svg>',
    check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6 9 17l-5-5"/></svg>',
    ext: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 3h7v7M21 3l-9 9M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5"/></svg>'
  };
  let panel, tab, st = {}, lastUrl = '', held = null;
  const kind = () => { const p = location.pathname; if (/^\/in\/[^/]+\/?$/.test(p) || /^\/in\/[^/]+\/(overlay|details)?/.test(p) && !/\/recent-activity/.test(p)) return 'person'; if (/^\/company\/[^/]+\/people/.test(p)) return 'cpeople'; if (/^\/company\/[^/]+/.test(p)) return 'company'; if (/^\/search\/results\/people/.test(p)) return 'search'; if (/^\/(feed|posts)(\/|$)/.test(p) || /^\/in\/[^/]+\/recent-activity/.test(p)) return 'feed'; return ''; };
  const errText = e => e === 'NO_TOKEN' ? T('الإضافة غير مربوطة بحسابك بعد.', 'The extension is not connected to your account yet.') : e === 'BAD_TOKEN' ? T('مفتاح الربط أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'Your connection key was revoked or is invalid. Create a new one.') : e;
  // مشكلة المفتاح تُحل من هنا مباشرة: إنشاء مفتاح في المنصة، ثم لصقه في صفحة الإضافة (لا داخل لينكدإن)
  const errBox = e => '<p class="ap-err">' + esc(errText(e)) + '</p>' + (e === 'NO_TOKEN' || e === 'BAD_TOKEN' ? '<div class="ap-actions"><button class="ap-btn" data-open="/index.php?p=connect_ai">' + I.ext + T('أنشئ مفتاحًا', 'Create a key') + '</button><button class="ap-btn pri" data-setup>' + I.check + T('أدخل المفتاح', 'Enter key') + '</button></div>' : '');
  const toast = (m, bad) => { const t = document.createElement('div'); t.className = 'ap-toast' + (bad ? ' bad' : ''); t.textContent = m; document.body.appendChild(t); setTimeout(() => t.classList.add('in'), 10); setTimeout(() => { t.classList.remove('in'); setTimeout(() => t.remove(), 300); }, 2600); };
  const copy = v => { navigator.clipboard.writeText(v).then(() => toast(T('تم النسخ', 'Copied'))); };

  function ensure() {
    if (panel) return;
    tab = document.createElement('button'); tab.id = 'ap-tab'; tab.innerHTML = '<b>' + K.MARK + '</b>'; tab.title = T('ungiz.com · اسحبها لأي مكان', 'ungiz.com · drag to move'); document.body.appendChild(tab); dragTab(tab);
    panel = document.createElement('aside'); panel.id = 'ap-panel'; panel.setAttribute('dir', AR ? 'rtl' : 'ltr');
    panel.innerHTML = '<header class="ap-h"><span class="ap-logo">' + K.MARK + '</span><div class="ap-ht"><b>ungiz.com</b><small id="ap-ws"></small></div><span class="ap-cred" id="ap-cred"></span><button class="ap-ib" data-close>' + I.x + '</button></header><div class="ap-c" id="ap-c"></div>';
    document.body.appendChild(panel);
    panel.addEventListener('click', onClick); panel.addEventListener('submit', onSubmit);
  }
  function toggle(on) { ensure(); panel.classList.toggle('open', on); tab.classList.toggle('hide', on); if (on) render(); }
  const C = h => { document.getElementById('ap-c').innerHTML = h; };
  const skel = () => '<div class="ap-sk" style="height:88px"></div><div class="ap-sk"></div><div class="ap-sk"></div>';
  function head() { document.getElementById('ap-ws').textContent = st.ws || ''; const c = document.getElementById('ap-cred'); c.textContent = st.reveals_left != null ? T('رصيد اليوم ', 'Today ') + st.reveals_left + '/' + st.daily_limit : ''; c.hidden = st.reveals_left == null; }
  // تصميم لينكدإن يتغير: لكل معلومة أكثر من مصدر، وآخرها عنوان الصفحة ونصها
  const titleName = () => (document.title || '').replace(/^\(\d+\+?\)\s*/, '').split(/\s[|:]\s|:\s/)[0].trim();
  function pageName() { const h = document.querySelector('main h1, h1'), v = h ? h.innerText.trim() : ''; return v || (/^\/(in|company)\//.test(location.pathname) ? titleName().replace(/^LinkedIn$/i, '') : ''); }
  function pagePhoto() { const im = document.querySelector('main img.pv-top-card-profile-picture__image--show, main img.pv-top-card-profile-picture__image, main .pv-top-card__photo img, main img[class*="profile-picture"], main img.org-top-card-primary-content__logo, main img[class*="logo"]'); const im2 = im || document.querySelector('main img[src*="profile-displayphoto"], main img[src*="company-logo"]'); return im2 && im2.src && !/data:/.test(im2.src) ? im2.src : ''; }
  function pageHeadline() { const h = document.querySelector('main .text-body-medium.break-words, main .text-body-medium'); if (h) return h.innerText.trim(); const n = pageName(), m = document.querySelector('main'); if (!n || !m) return ''; const ls = m.innerText.split('\n').map(x => x.trim()).filter(Boolean), i = ls.findIndex(x => x.startsWith(n)); return i < 0 ? '' : ls.slice(i + 1, i + 6).find(x => x.length > 6 && !/^·|\b(1st|2nd|3rd)\b|^(he|she|they)\/|^\(/i.test(x)) || ''; }
  function pageDomain() { const a = [...document.querySelectorAll('main a[href^="http"]')].map(x => x.href).find(h => !/linkedin\.com|lnkd\.in|bing\.com|google\.|microsoft\./.test(h)); try { return a ? new URL(a).hostname.replace(/^www\./, '') : ''; } catch (e) { return ''; } }
  const avatar = (src, name) => src ? '<img class="ap-av" src="' + esc(src) + '" alt="">' : '<span class="ap-av">' + esc((name || '?').charAt(0)) + '</span>';

  const X = window.__apx = { T, AR, esc, ask, toast, copy, I, C, errText, avatar, kind, pageName, pageHeadline, pageDomain, open: () => toggle(true), held: () => held, status: () => st };
  const extra = k => { try { if (X.after) X.after(k); } catch (e) { console.warn('ungiz.com', e); } };
  async function render() {
    if (X.lock) return; const k = kind(); C(skel());
    if (k === 'person') return renderPerson();
    if (k === 'company' || k === 'cpeople') return renderCompany();
    if (k === 'search') { const r = await ask('ext_status', {}); if (r.error) return C(errBox(r.error)); st = r.data; head(); return C('<div class="ap-empty">' + I.check + '<b>' + T('الكشف بالجملة', 'Bulk reveal') + '</b><p>' + T('حدّد الأشخاص من مربعات الاختيار بجانب النتائج، ثم اضغط «اكشف المحدد» في الشريط السفلي.', 'Tick people in the results, then press “Reveal selected” in the bottom bar.') + '</p></div>' + recent()); }
    const r = await ask('ext_status', {}); if (r.error) return C(errBox(r.error)); st = r.data; head(); C('<div class="ap-empty">' + I.spark + '<b>' + T('افتح حساب شخص أو صفحة شركة', 'Open a profile or a company page') + '</b><p>' + T('وستظهر هنا بياناته وأدوات الكشف والإضافة.', 'Its data and tools will appear here.') + '</p></div>' + recent()); extra(k);
  }
  function recent() { if (!st.recent || !st.recent.length) return ''; return '<h4 class="ap-sec">' + T('آخر ما كشفته', 'Recently revealed') + '</h4><div class="ap-list">' + st.recent.map(r => '<a class="ap-li" data-open="/index.php?p=prospects&lead=' + r.id + '">' + avatar('', r.name) + '<span><b>' + esc(r.name) + '</b><small>' + esc([r.title, r.company].filter(Boolean).join(' · ')) + '</small></span>' + I.ext + '</a>').join('') + '</div>'; }

  async function renderPerson() {
    const name = pageName(), photo = pagePhoto(), hl = pageHeadline();
    const at = location.href, r = await ask('ext_status', { url: at }); if (at !== location.href || X.lock) return; if (r.error) return C(errBox(r.error)); st = r.data; head();
    let h = '<div class="ap-card ap-hero">' + avatar(photo, name) + '<div class="ap-hi"><b>' + esc(name || T('حساب لينكدإن', 'LinkedIn profile')) + '</b><small>' + esc(hl) + '</small>';
    const p = st.person;
    h += p ? (p.locked ? '<span class="ap-badge new">' + esc(p.stage || T('مسجّل لزميل آخر', 'Registered to a colleague')) + '</span>' : p.lead_id ? '<a class="ap-badge ok" data-open="/index.php?p=prospects&lead=' + p.lead_id + '">' + I.check + T('في عملائك · ', 'In your leads · ') + esc(p.stage || '') + '</a>' : '<a class="ap-badge ok" data-open="/index.php?p=vendors' + (p.vid ? '#v=' + (+p.vid) : '') + '">' + I.check + T('من أشخاص المورد ', 'Vendor contact · ') + esc(p.vendor) + '</a>') : '<span class="ap-badge new">' + T('جديد — غير موجود عندك', 'New — not in your workspace') + '</span>';
    h += '</div></div>';
    if (!st.apollo) h += '<p class="ap-note">' + T('اربط Apollo من «التكاملات» في المنصة لتفعيل الكشف.', 'Connect Apollo in Integrations to enable reveals.') + '</p>';
    h += '<div id="ap-res">' + (held ? resHtml(held) : '<div class="ap-actions"><button class="ap-btn" data-rev="0">' + I.mail + T('اكشف الإيميل', 'Reveal email') + '</button><button class="ap-btn pri" data-rev="1">' + I.phone + T('اكشف الإيميل والرقم', 'Reveal email + phone') + '</button></div>' + (p ? '<p class="ap-hint">' + T('هذا الشخص موجود عندك، فالكشف سيصرف رصيدًا إضافيًّا.', 'Already in your workspace: revealing uses extra credit.') + '</p>' : '')) + '</div>';
    if (p && p.lead_id && !p.locked) h += K.follow(p.lead_id);
    h += msgBox(name, hl);
    C(h); extra('person');
  }
  function resHtml(d) {
    const wa = String(d.phone || '').replace(/\D/g, '');
    const row = (ic, v, act) => '<div class="ap-field"><span class="ap-fi">' + ic + '</span><span class="ap-fv" dir="ltr">' + (v ? esc(v) : '<em>' + (act || T('غير متوفر', 'Not available')) + '</em>') + '</span>' + (v ? '<button class="ap-ib" data-copy="' + esc(v) + '" title="' + T('نسخ', 'Copy') + '">' + I.copy + '</button>' : '') + '</div>';
    let h = '<div class="ap-card"><h4 class="ap-sec">' + T('بيانات التواصل', 'Contact details') + '</h4>' + row(I.mail, d.email) + row(I.phone, d.phone, d.pending ? T('الرقم في الطريق…', 'Phone on its way…') : '') +
      '<div class="ap-quick">' + (wa.length >= 8 ? '<a class="ap-btn wa" target="_blank" href="https://wa.me/' + wa + '">' + I.wa + 'WhatsApp</a>' : '') + (d.email ? '<a class="ap-btn" href="mailto:' + esc(d.email) + '">' + I.mail + T('إيميل', 'Email') + '</a>' : '') + (d.phone ? '<a class="ap-btn" href="tel:' + esc(d.phone) + '">' + I.phone + T('اتصال', 'Call') + '</a>' : '') + '</div></div>';
    if (d.added) return h + '<a class="ap-btn pri full" data-open="' + esc(d.added) + '">' + I.check + T('أُضيف — افتح في المنصة', 'Added — open in ungiz.com') + '</a>';
    const pipes = Object.entries(st.pipelines || {}), stages = Object.entries(st.stages || {});
    h += '<form class="ap-card ap-form" id="ap-add"><h4 class="ap-sec">' + T('أضفه إلى', 'Add to') + '</h4>' +
      '<div class="ap-seg"><label><input type="radio" name="dest" value="lead" checked><span>' + T('عملائي', 'My leads') + '</span></label><label><input type="radio" name="dest" value="vendor"' + ((st.vendors || []).length ? '' : ' disabled') + '><span>' + T('أشخاص مورد', 'A vendor') + '</span></label></div>' +
      '<div class="ap-lead"><div class="ap-2">' + (pipes.length > 1 ? '<label>' + T('المسار', 'Pipeline') + '<select name="pipeline">' + pipes.map(([k, v]) => '<option value="' + esc(k) + '">' + esc(v) + '</option>').join('') + '</select></label>' : '') +
      '<label>' + T('المرحلة', 'Stage') + '<select name="stage">' + stages.map(([k, v]) => '<option value="' + esc(k) + '">' + esc(v) + '</option>').join('') + '</select></label></div>' +
      '<label>' + T('موعد المتابعة', 'Follow-up') + '<input type="datetime-local" name="next_at"></label><label>' + T('ملاحظة', 'Note') + '<textarea name="note" rows="2" placeholder="' + T('اختياري', 'Optional') + '"></textarea></label></div>' +
      '<div class="ap-vend" hidden><label>' + T('المورد', 'Vendor') + '<select name="vendor_id">' + (st.vendors || []).map(v => '<option value="' + v.id + '">' + esc(v.name) + '</option>').join('') + '</select></label></div>' +
      '<button class="ap-btn pri full">' + I.check + T('حفظ', 'Save') + '</button></form>';
    return h;
  }
  function msgBox(name, hl) {
    return '<details class="ap-card ap-msg"><summary>' + I.spark + T('اكتب رسالة أولى بالذكاء الاصطناعي', 'Write a first message with AI') + '</summary><div class="ap-seg sm"><label><input type="radio" name="ch" value="whatsapp" checked><span>WhatsApp</span></label><label><input type="radio" name="ch" value="email"><span>' + T('إيميل', 'Email') + '</span></label></div>' +
      '<button class="ap-btn full" data-msg data-n="' + esc(name) + '" data-t="' + esc(hl) + '">' + I.spark + T('اكتب الرسالة', 'Write it') + '</button><textarea id="ap-mtxt" rows="6" hidden></textarea><div class="ap-quick" id="ap-mact" hidden><button class="ap-btn" data-copymsg>' + I.copy + T('نسخ', 'Copy') + '</button><a class="ap-btn wa" id="ap-mwa" target="_blank">' + I.wa + T('أرسل واتساب', 'Send on WhatsApp') + '</a><a class="ap-btn" id="ap-mmail">' + I.mail + T('افتح الإيميل', 'Open email') + '</a></div></details>';
  }
  async function renderCompany() {
    const name = pageName(), dom = pageDomain(), logo = pagePhoto();
    const at = location.href, r = await ask('ext_status', { name, domain: dom }); if (at !== location.href || X.lock) return; if (r.error) return C(errBox(r.error)); st = r.data; head();
    const co = st.company || {};
    const chip = (o, lbl, tool) => o ? '<a class="ap-chip on" data-open="' + esc(o.url.replace(/^https?:\/\/[^/]+/, '')) + '">' + I.check + lbl + '</a>' : '<button class="ap-chip" data-co="' + tool + '">+ ' + lbl + '</button>';
    let h = '<div class="ap-card ap-hero">' + avatar(logo, name) + '<div class="ap-hi"><b>' + esc(name) + '</b><small dir="ltr">' + esc(dom || T('لم يُعثر على الموقع — افتح تبويب «نبذة»', 'Website not found — open the About tab')) + '</small></div></div>';
    h += '<div class="ap-stats"><div><b>' + (co.leads || 0) + '</b><small>' + T('أشخاص عندك منها', 'Your contacts there') + '</small></div><div><b>' + (co.last_contact ? esc(String(co.last_contact).slice(0, 10)) : '—') + '</b><small>' + T('آخر تواصل', 'Last contact') + '</small></div></div>';
    h += '<h4 class="ap-sec">' + T('في منصتك', 'In your workspace') + '</h4><div class="ap-chips">' + chip(co.target, T('شركة مستهدفة', 'Target'), 'add_target_company') + chip(co.vendor, T('مورد', 'Vendor'), 'save_vendor') + chip(co.competitor, T('منافس', 'Competitor'), 'add_competitor') + '</div>';
    h += '<p class="ap-hint">' + T('لكشف أشخاص الشركة افتح تبويب «الأشخاص» (People) وحدّدهم، أو افتح حساب أي شخص.', 'To reveal people, open the People tab and tick them, or open any profile.') + '</p>';
    C(h); extra('company');
  }
  async function onClick(e) {
    if (K.click(e, { ask, open: openApp, toast, err: errText })) return;
    const t = e.target.closest('button, a, [data-open]'); if (!t) return;
    if (t.matches('[data-close]')) { X.lock = 0; return toggle(false); }
    if (t.dataset.setup != null) { try { chrome.runtime.sendMessage({ setup: 1 }); } catch (x) { toast(T('أعد تحميل الصفحة (حُدّثت الإضافة).', 'Reload the page (extension updated).'), 1); } return; }
    if (t.dataset.open) { e.preventDefault(); return openApp(t.dataset.open); }
    if (t.dataset.copy) return copy(t.dataset.copy);
    if (t.dataset.rev != null) { const box = document.getElementById('ap-res'); box.innerHTML = '<div class="ap-sk" style="height:120px"></div><p class="ap-hint">' + T('جارٍ الكشف من Apollo…', 'Revealing from Apollo…') + '</p>';
      const r = await ask('linkedin_lookup', { url: location.href, with_phone: t.dataset.rev === '1' });
      if (r.error) { box.innerHTML = '<p class="ap-err">' + esc(errText(r.error)) + '</p>'; return; }
      held = r.data; box.innerHTML = resHtml(held); st.reveals_left = Math.max(0, (st.reveals_left || 1) - 1); head();
      if (t.dataset.rev === '1' && !held.phone) setTimeout(async () => { const p = await ask('linkedin_lookup', { url: location.href, peek: true }); if (p.data && p.data.phone && held && held.pid === p.data.pid) { held.phone = p.data.phone; held.pending = 0; const b = document.getElementById('ap-res'); if (b) b.innerHTML = resHtml(held); } }, 15000);
      return; }
    if (t.dataset.co) { const name = pageName(), dom = pageDomain(); if (t.dataset.co !== 'save_vendor' && !dom) return toast(T('لم أجد موقع الشركة. افتح تبويب «نبذة» ثم أعد المحاولة.', 'Website not found. Open About and retry.'), 1);
      t.disabled = true; const args = t.dataset.co === 'save_vendor' ? { name, domain: dom } : t.dataset.co === 'add_target_company' ? { q: dom } : { name, url: 'https://' + dom };
      const r = await ask(t.dataset.co, args); if (r.error) { t.disabled = false; return toast(errText(r.error), 1); } toast(T('تمت الإضافة ✓', 'Added ✓')); return renderCompany(); }
    if (t.hasAttribute('data-msg')) { const ch = (panel.querySelector('[name=ch]:checked') || {}).value || 'whatsapp'; t.disabled = true; t.innerHTML = I.spark + T('جارٍ الكتابة…', 'Writing…');
      const r = await ask('ext_message', { name: t.dataset.n, title: t.dataset.t, company: '', channel: ch, lang: AR ? 'ar' : 'en' }); t.disabled = false; t.innerHTML = I.spark + T('أعد الكتابة', 'Rewrite');
      if (r.error) return toast(errText(r.error), 1); const ta = document.getElementById('ap-mtxt'); ta.hidden = false; ta.value = String(r.data); document.getElementById('ap-mact').hidden = false; syncMsg(); return; }
    if (t.hasAttribute('data-copymsg')) return copy(document.getElementById('ap-mtxt').value);
  }
  function syncMsg() { const v = (document.getElementById('ap-mtxt') || {}).value || '', wa = held ? String(held.phone || '').replace(/\D/g, '') : '', em = held && held.email;
    const m = v.match(/^\s*(Subject|الموضوع)\s*:\s*(.+)\n+/i), sub = m ? m[2] : '', body = m ? v.slice(m[0].length) : v;
    const a = document.getElementById('ap-mwa'); if (a) { a.href = 'https://wa.me/' + (wa.length >= 8 ? wa : '') + '?text=' + encodeURIComponent(body); }
    const b = document.getElementById('ap-mmail'); if (b) b.href = 'mailto:' + (em || '') + '?subject=' + encodeURIComponent(sub) + '&body=' + encodeURIComponent(body); }
  document.addEventListener('input', e => { if (e.target.id === 'ap-mtxt') syncMsg(); });
  document.addEventListener('change', e => { if (e.target.name === 'dest' && panel) { const v = e.target.value === 'vendor'; panel.querySelector('.ap-lead').hidden = v; panel.querySelector('.ap-vend').hidden = !v; } });
  async function onSubmit(e) {
    if (e.target.id !== 'ap-add') return; e.preventDefault(); const f = e.target, b = f.querySelector('button'); if (!held) return;
    const vend = f.dest.value === 'vendor', a = { pid: held.pid };
    if (vend) a.vendor_id = +f.vendor_id.value; else { if (f.pipeline) a.pipeline = f.pipeline.value; a.stage = f.stage.value; if (f.next_at.value) a.next_at = f.next_at.value; if (f.note.value.trim()) a.note = f.note.value.trim(); }
    b.disabled = true; const r = await ask('linkedin_add', a); b.disabled = false;
    if (r.error) return toast(errText(r.error), 1);
    held.added = String(r.data.url || '').replace(/^https?:\/\/[^/]+/, ''); document.getElementById('ap-res').innerHTML = resHtml(held); toast(T('تم الحفظ ✓', 'Saved ✓'));
  }

  // الأيقونة العائمة: تُسحب لأي مكان في الشاشة، فتبقى دائرة حيث تُترك، أو تلتصق بأقرب حافة من الأربع إن اقتربت منها
  function dragTab(t) {
    const SNAP = 72, K = 'apTab'; let st = { e: 'right', o: .42 }, drag = null;
    const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
    function place() { const W = innerWidth, H = innerHeight; t.className = st.e ? 'ap-dock ap-dock-' + st.e : 'ap-free'; const w = t.offsetWidth, h = t.offsetHeight; let x, y;
      if (st.e === 'right' || st.e === 'left') { x = st.e === 'right' ? W - w : 0; y = clamp(st.o * H - h / 2, 8, H - h - 8); }
      else if (st.e === 'top' || st.e === 'bottom') { y = st.e === 'bottom' ? H - h : 0; x = clamp(st.o * W - w / 2, 8, W - w - 8); }
      else { x = clamp(st.x * W, 8, W - w - 8); y = clamp(st.y * H, 8, H - h - 8); }
      Object.assign(t.style, { left: x + 'px', top: y + 'px', right: 'auto', bottom: 'auto', insetInlineEnd: 'auto' }); }
    t.addEventListener('pointerdown', ev => { if (ev.button) return; const r = t.getBoundingClientRect(); drag = { sx: ev.clientX, sy: ev.clientY, dx: ev.clientX - r.left, dy: ev.clientY - r.top, moved: false }; t.setPointerCapture(ev.pointerId); });
    t.addEventListener('pointermove', ev => { if (!drag) return; if (!drag.moved && Math.hypot(ev.clientX - drag.sx, ev.clientY - drag.sy) < 6) return;
      if (!drag.moved) { drag.moved = true; t.className = 'ap-free ap-drag'; const r = t.getBoundingClientRect(); drag.dx = Math.min(drag.dx, r.width); drag.dy = Math.min(drag.dy, r.height); }
      const w = t.offsetWidth, h = t.offsetHeight; t.style.left = clamp(ev.clientX - drag.dx, 0, innerWidth - w) + 'px'; t.style.top = clamp(ev.clientY - drag.dy, 0, innerHeight - h) + 'px';
      const near = Math.min(ev.clientX, innerWidth - ev.clientX, ev.clientY, innerHeight - ev.clientY) < SNAP; t.classList.toggle('ap-near', near); });
    const end = ev => { if (!drag) return; const d = drag; drag = null; try { t.releasePointerCapture(ev.pointerId); } catch (er) {}
      if (!d.moved) { if (ev.type === 'pointerup') toggle(true); return; }
      const r = t.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2, W = innerWidth, H = innerHeight;
      const ds = { left: cx, right: W - cx, top: cy, bottom: H - cy }, e = Object.keys(ds).sort((a, b) => ds[a] - ds[b])[0];
      st = ds[e] < SNAP ? { e: e, o: (e === 'left' || e === 'right') ? cy / H : cx / W } : { e: '', x: r.left / W, y: r.top / H };
      place(); try { chrome.storage.local.set({ [K]: st }); } catch (er) {} };
    t.addEventListener('pointerup', end); t.addEventListener('pointercancel', end);
    t.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); toggle(true); } });
    addEventListener('resize', place); place();
    try { chrome.storage.local.get(K, v => { if (v && v[K]) { st = v[K]; place(); } }); } catch (er) {}
  }

  // زر داخل صفحة الحساب: في نفس صف أزرار Message / Follow / More، وبنفس ارتفاعها
  function inlineBtn() {
    if (kind() !== 'person' || document.getElementById('ap-inline')) return;
    const re = /^(Message|Connect|Follow|Following|Pending|More|مراسلة|رسالة|تواصل|متابعة|تتابع|المزيد)$/i;
    const btns = [...document.querySelectorAll('main button, main a')].filter(b => re.test((b.innerText || b.getAttribute('aria-label') || '').trim()) && b.offsetParent && b.getBoundingClientRect().height > 20);
    if (!btns.length) return; const top = btns[0].getBoundingClientRect().top;
    const same = btns.filter(b => Math.abs(b.getBoundingClientRect().top - top) < 60); // أزرار رأس الصفحة فقط
    let row = btns[0].parentElement; const need = Math.min(2, same.length);
    while (row && row !== document.body && same.filter(b => row.contains(b)).length < need) row = row.parentElement;
    if (!row || row === document.body) return;
    const b = document.createElement('button'); b.id = 'ap-inline'; b.type = 'button'; b.innerHTML = '<span class="ap-dot">' + K.MARK + '</span><span>' + T('كشف بـ ungiz.com', 'Reveal with ungiz.com') + '</span>'; b.onclick = () => toggle(true);
    const h = Math.round(btns[0].getBoundingClientRect().height); if (h >= 28 && h <= 48) b.style.height = h + 'px';
    row.appendChild(b);
  }

  // الكشف بالجملة في نتائج البحث وصفحة أشخاص الشركة
  let sel = new Map(), bar;
  function bulk() {
    const k = kind(); if (k !== 'search' && k !== 'cpeople') { if (bar) bar.hidden = true; return; }
    const links = [...document.querySelectorAll('main a[href*="/in/"]')].filter(a => !a.closest('.ap-pick-wrap') && /\/in\/[^/?#]+/.test(a.href) && (a.innerText || '').trim().length > 1);
    const seen = new Set(), fresh = [];
    links.forEach(a => { const u = a.href.split('?')[0].replace(/\/$/, ''); if (seen.has(u)) return; seen.add(u);
      const card = a.closest('li') || a.closest('[data-chameleon-result-urn]') || a.closest('.org-people-profile-card__profile-info') || a.parentElement; if (!card || card.querySelector('.ap-pick')) return;
      const nm = (a.innerText || '').split('\n')[0].trim(); const c = document.createElement('label'); c.className = 'ap-pick'; c.dataset.u = u; c.innerHTML = '<input type="checkbox"><span></span>';
      c.querySelector('input').onchange = ev => { ev.target.checked ? sel.set(u, nm) : sel.delete(u); drawBar(); };
      card.classList.add('ap-pick-wrap'); card.style.position = card.style.position || 'relative'; card.prepend(c); fresh.push(u); });
    if (fresh.length) ask('ext_status', { urls: fresh }).then(r => { if (!r.data || !r.data.people) return; Object.entries(r.data.people).forEach(([slug, v]) => { if (!v) return; document.querySelectorAll('.ap-pick').forEach(p => { if (p.dataset.u.toLowerCase().includes('/in/' + slug)) { p.classList.add('known'); p.title = T('موجود عندك', 'Already in your workspace'); } }); }); });
    drawBar();
  }
  function drawBar() {
    if (!bar) { bar = document.createElement('div'); bar.id = 'ap-bar'; document.body.appendChild(bar);
      bar.addEventListener('click', async e => { const b = e.target.closest('button'); if (!b) return; if (b.dataset.a === 'clear') { sel.clear(); document.querySelectorAll('.ap-pick input').forEach(i => i.checked = false); return drawBar(); } if (b.dataset.a === 'all') { document.querySelectorAll('.ap-pick:not(.known) input').forEach(i => { if (!i.checked) { i.checked = true; i.onchange({ target: i }); } }); return; } if (b.dataset.a) runBulk(b.dataset.a === 'both'); }); }
    bar.hidden = false; const n = sel.size;
    bar.innerHTML = '<span class="ap-logo sm">' + K.MARK + '</span><b>' + (n ? n + ' ' + T('محدد', 'selected') : T('حدّد أشخاصًا لكشفهم', 'Select people to reveal')) + '</b><button data-a="all">' + T('تحديد الكل', 'Select all') + '</button>' + (n ? '<button data-a="clear">' + T('إلغاء', 'Clear') + '</button><button class="pri" data-a="email">' + T('اكشف الإيميل وأضف', 'Reveal email & add') + '</button><button class="pri" data-a="both">' + T('اكشف الإيميل والرقم وأضف', 'Reveal email + phone & add') + '</button>' : '');
  }
  async function runBulk(phone) {
    const items = [...sel.entries()]; let ok = 0, bad = 0;
    for (let i = 0; i < items.length; i++) { bar.innerHTML = '<span class="ap-logo sm">' + K.MARK + '</span><b>' + T('جارٍ الكشف ', 'Revealing ') + (i + 1) + '/' + items.length + '…</b><span class="ap-prog"><i style="width:' + Math.round(i / items.length * 100) + '%"></i></span>';
      const r = await ask('linkedin_lookup', { url: items[i][0], with_phone: phone }); if (r.error) { bad++; if (/limit|حد/.test(r.error)) { toast(r.error, 1); break; } continue; }
      const a = await ask('linkedin_add', { pid: r.data.pid }); if (a.error) bad++; else { ok++; const p = document.querySelector('.ap-pick[data-u="' + CSS.escape(items[i][0]) + '"]'); if (p) { p.classList.add('known'); p.querySelector('input').checked = false; } } sel.delete(items[i][0]); }
    toast(T('أُضيف ', 'Added ') + ok + (bad ? T('، وتعذّر ', ', failed ') + bad : ''), !ok); drawBar();
  }

  function sync() {
    const k = kind(); if (location.href !== lastUrl) { lastUrl = location.href; held = null; X.lock = 0; if (panel && panel.classList.contains('open')) render(); }
    if (k) { ensure(); tab.hidden = false; } else if (tab) { tab.hidden = true; if (panel) panel.classList.remove('open'); }
    inlineBtn(); bulk();
  }
  setInterval(sync, 1000); sync();
})();
