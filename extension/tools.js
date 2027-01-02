// أدوات لينكدإن الذكية: تقييم الحساب، البطاقة المهنية، شرح المنشور، صاحب القرار، فرصة البيع، ورقة الاجتماع، المنافسات، النقاط المشتركة
(function () {
  const X = window.__apx; if (!X || X.tools) return; X.tools = 1;
  const { T, AR, esc, ask, toast, I, errText } = X, L = AR ? 'ar' : 'en';
  const $ = id => document.getElementById(id), lines = s => String(s || '').split('\n').map(x => x.trim()).filter(Boolean);
  const S = p => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
  const IC = { gauge: S('<path d="M12 14l4-4M4 18a9 9 0 1 1 16 0"/>'), id: S('<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="11" r="2.4"/><path d="M5.5 16.5a3.8 3.8 0 0 1 7 0M15 9h3M15 13h3"/>'), target: S('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>'), link: S('<circle cx="9" cy="12" r="6"/><circle cx="15" cy="12" r="6"/>'), doc: S('<path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6"/>'), crown: S('<path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5z"/>'), cup: S('<path d="M7 4h10v5a5 5 0 0 1-10 0zM7 6H4a3 3 0 0 0 3 4M17 6h3a3 3 0 0 1-3 4M12 14v4M8 21h8"/>'), dl: S('<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>'), print: S('<path d="M7 9V4h10v5M7 17H4v-7h16v7h-3M7 14h10v6H7z"/>'), back: S('<path d="M9 6l6 6-6 6"/>') };
  const store = (k, v) => new Promise(r => { try { v === undefined ? chrome.storage.local.get(k, x => r((x || {})[k])) : chrome.storage.local.set({ [k]: v }, () => r()); } catch (e) { r(); } });
  const slug = u => { const m = /\/in\/([^/?#]+)/i.exec(u || ''); try { return m ? decodeURIComponent(m[1]).toLowerCase() : ''; } catch (e) { return m ? m[1].toLowerCase() : ''; } };
  const wait = m => '<div class="ap-sk" style="height:92px"></div><div class="ap-sk"></div><p class="ap-hint" role="status">' + esc(m) + '</p>';
  const err = (e, again) => '<p class="ap-err">' + esc(errText(e)) + '</p>' + (e === 'NO_TOKEN' || e === 'BAD_TOKEN' ? '<div class="ap-actions"><button class="ap-btn" data-open="/index.php?p=connect_ai">' + T('أنشئ مفتاحًا', 'Create a key') + '</button><button class="ap-btn pri" data-setup>' + T('أدخل المفتاح', 'Enter key') + '</button></div>' : again ? '<button class="ap-btn full" data-ax="' + again + '">' + T('أعد المحاولة', 'Try again') + '</button>' : '');

  // ---- قراءة الصفحة المفتوحة ----
  const main = () => document.querySelector('main') || document.body;
  const pageText = n => { const m = main(); return lines(m.innerText).filter((x, i, a) => x !== a[i - 1]).join('\n').slice(0, n || 9000); };
  function section(anchor, re) { const a = $(anchor); if (a && a.closest('section')) return a.closest('section'); return [...main().querySelectorAll('section')].find(s => { const h = s.querySelector('h2'); return h && re.test(h.innerText.trim().split('\n')[0]); }) || null; }
  const SEC = { about: /^(About|نبذة|نبذة عني|حول)/i, experience: /^(Experience|الخبرة|الخبرات)/i, education: /^(Education|التعليم|الدراسة)/i, skills: /^(Skills|المهارات)/i, featured: /^(Featured|مميز|المميزات|محتوى مميز)/i, recommendations: /^(Recommendations|التوصيات)/i, content_collections: /^(Activity|النشاط|الأنشطة)/i };
  const secText = k => { const s = section(k, SEC[k]); return s ? lines(s.innerText).slice(1).filter((x, i, a) => x !== a[i - 1]).join('\n') : ''; };
  // حساب المستخدم نفسه: أزرار التعديل لا تظهر إلا لصاحبه
  let me = null; store('apMe').then(v => { me = v || null; });
  const isMine = () => !!main().querySelector('a[href*="/edit/"], a[href*="/add-edit/"], button[aria-label*="Edit intro" i], button[aria-label*="تعديل المقدمة"]') || !!(me && me.slug && me.slug === slug(location.href));
  X.isMine = isMine;
  function remember() { const t = pageText(6000); if (t.length > 200) { me = { slug: slug(location.href), name: X.pageName(), text: t, at: Date.now() }; store('apMe', me); } }

  // ---- 1) تقييم الحساب: قواعد واضحة تُحسب في المتصفح، بلا ذكاء اصطناعي ----
  function scoreMe() {
    const hl = X.pageHeadline(), ab = secText('about'), ex = secText('experience'), ed = secText('education'), sk = secText('skills'), top = pageText(1500), sl = slug(location.href);
    const skN = Math.max(+(/(\d+)\s*(?:skills|مهار)/i.exec(sk) || [])[1] || 0, sk ? 2 : 0), con = /500\+/.test(top);
    const img = main().querySelector('img[src*="profile-displayphoto"], img.pv-top-card-profile-picture__image--show, img[class*="profile-picture"]'), ban = main().querySelector('img[src*="profile-displaybackgroundimage"], .profile-background-image img, [class*="background-image"] img[src^="http"]');
    const f = (v, max, full, half) => v >= full ? max : v >= half ? Math.round(max / 2) : 0;
    const R = [
      [T('صورة شخصية', 'Profile photo'), img ? 10 : 0, 10, T('أضف صورة واضحة لوجهك بخلفية بسيطة.', 'Add a clear face photo on a simple background.')],
      [T('صورة الغلاف', 'Cover image'), ban ? 5 : 0, 5, T('أضف غلافًا يوضح ما تقدمه.', 'Add a cover that shows what you offer.')],
      [T('العنوان التعريفي', 'Headline'), f(hl.length, 15, 40, 15), 15, T('اكتب في العنوان من تساعد وكيف، لا المسمى وحده.', 'Say who you help and how, not only your job title.')],
      [T('النبذة', 'About'), f(ab.length, 20, 300, 80), 20, T('اكتب نبذة من 3 فقرات: مشكلة عملائك، ما تقدمه، وكيف يتواصلون معك.', 'Write 3 paragraphs: your clients’ problem, what you offer, how to reach you.')],
      [T('الخبرات', 'Experience'), f(ex.length, 15, 250, 20), 15, T('أضف نتائج بالأرقام تحت كل وظيفة.', 'Add results with numbers under each role.')],
      [T('التعليم', 'Education'), ed ? 5 : 0, 5, T('أضف تعليمك أو شهاداتك.', 'Add your education or certificates.')],
      [T('المهارات', 'Skills'), f(skN, 10, 5, 1), 10, T('أضف 5 مهارات على الأقل تخص مجالك.', 'Add at least 5 skills from your field.')],
      [T('محتوى مميز', 'Featured'), secText('featured') ? 5 : 0, 5, T('ثبّت أفضل منشور أو عمل لك في «مميز».', 'Pin your best post or work in Featured.')],
      [T('التوصيات', 'Recommendations'), secText('recommendations').length > 60 ? 5 : 0, 5, T('اطلب توصية من عميل أو زميل.', 'Ask a client or colleague for a recommendation.')],
      [T('شبكة العلاقات', 'Network'), con ? 5 : 0, 5, T('وسّع شبكتك إلى 500 جهة اتصال في مجالك.', 'Grow to 500 connections in your field.')],
      [T('رابط الحساب', 'Profile link'), sl && !/-[0-9a-f]{7,}$|\d{6,}$/.test(sl) ? 5 : 0, 5, T('خصّص رابط حسابك باسمك بلا أرقام.', 'Customise your profile link, without the numbers.')]
    ];
    return { n: R.reduce((s, r) => s + r[1], 0), rows: R, thin: !ab && !ex && !ed };
  }
  const word = n => n >= 85 ? T('حساب احترافي', 'Professional profile') : n >= 65 ? T('حساب قوي', 'Strong profile') : n >= 45 ? T('بداية جيدة', 'Good start') : T('فرصة كبيرة للتحسين', 'Room to grow');
  const ring = n => '<svg class="ap-ring" viewBox="0 0 120 120" role="img" aria-label="' + n + '/100"><circle cx="60" cy="60" r="52" fill="none" stroke="#dde5e0" stroke-width="10"/><circle cx="60" cy="60" r="52" fill="none" stroke="#0cd273" stroke-width="10" stroke-linecap="round" stroke-dasharray="' + (n * 3.267).toFixed(1) + ' 327" transform="rotate(-90 60 60)"/><text x="60" y="70" text-anchor="middle" font-size="32" font-weight="800" fill="#081510">' + n + '</text></svg>';

  // ---- كارت المشاركة: يُرسم داخل المتصفح ----
  function drawCard(d) {
    const W = 1080, c = document.createElement('canvas'), g = c.getContext('2d'); c.width = W; c.height = W; const F = '"Alexandria",system-ui,"Segoe UI",Tahoma,sans-serif', cx = W / 2;
    const font = (w, s) => { g.font = w + ' ' + s + 'px ' + F; }; g.direction = AR ? 'rtl' : 'ltr'; g.textAlign = 'center';
    g.fillStyle = '#081510'; g.fillRect(0, 0, W, W); const gr = g.createRadialGradient(cx, 340, 40, cx, 340, 620); gr.addColorStop(0, 'rgba(12,210,115,.34)'); gr.addColorStop(1, 'rgba(12,210,115,0)'); g.fillStyle = gr; g.fillRect(0, 0, W, W);
    const wrap = (t, max, n) => { const o = []; let l = ''; String(t).split(/\s+/).forEach(w => { const x = l ? l + ' ' + w : w; if (g.measureText(x).width > max && l) { o.push(l); l = w; } else l = x; }); if (l) o.push(l); if (o.length > n) { o.length = n; o[n - 1] += '…'; } return o; };
    const put = (t, y, max, n, lh) => { wrap(t, max, n).forEach(l => { g.fillText(l, cx, y); y += lh; }); return y; };
    font(600, 30); g.fillStyle = '#9fb3a9'; g.fillText(d.top, cx, 96);
    let y;
    if (d.score != null) {
      g.lineWidth = 34; g.lineCap = 'round'; g.strokeStyle = '#1c2b23'; g.beginPath(); g.arc(cx, 350, 180, 0, 7); g.stroke(); g.strokeStyle = '#0cd273'; g.beginPath(); g.arc(cx, 350, 180, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * Math.max(.01, d.score / 100)); g.stroke();
      g.fillStyle = '#fff'; font(800, 150); g.fillText(d.score, cx, 398); font(600, 34); g.fillStyle = '#9fb3a9'; g.fillText(T('من 100', 'out of 100'), cx, 456); y = 630;
    } else { g.fillStyle = '#0cd273'; g.beginPath(); g.arc(cx, 240, 90, 0, 7); g.fill(); g.fillStyle = '#06140d'; font(800, 92); g.fillText((d.name || 'A').trim().charAt(0).toUpperCase(), cx, 273); y = 420; }
    g.fillStyle = '#fff'; font(800, 58); y = put(d.name, y, 900, 1, 70); g.fillStyle = '#0cd273'; font(800, 52); y = put(d.big, y + 6, 900, 2, 64);
    g.fillStyle = '#d5e0da'; font(500, 34); y = put(d.line || '', y + 4, 860, 3, 50);
    if (d.chips && d.chips.length) { font(700, 28); let row = [], w = 0; const rows = [], gap = 18; d.chips.slice(0, 6).forEach(t => { const x = Math.min(g.measureText(t).width + 56, 900); if (w + x > 940 && row.length) { rows.push([row, w]); row = []; w = 0; } row.push([t, x]); w += x + gap; }); rows.push([row, w]); y += 8;
      rows.slice(0, 2).forEach(([r, w2]) => { let x = AR ? cx + (w2 - gap) / 2 : cx - (w2 - gap) / 2; r.forEach(([t, bw]) => { const lx = AR ? x - bw : x; g.fillStyle = '#16251d'; g.beginPath(); if (g.roundRect) g.roundRect(lx, y, bw, 62, 31); else g.rect(lx, y, bw, 62); g.fill(); g.fillStyle = '#fff'; g.fillText(t, lx + bw / 2, y + 41, bw - 30); x += AR ? -(bw + gap) : bw + gap; }); y += 80; }); }
    g.fillStyle = '#0cd273'; g.beginPath(); if (g.roundRect) g.roundRect(cx - 190, 1002, 44, 44, 12); else g.rect(cx - 190, 1002, 44, 44); g.fill(); g.fillStyle = g.strokeStyle = '#fff'; g.lineWidth = 5; g.lineJoin = 'round'; g.beginPath(); g.moveTo(cx - 168, 1016); g.lineTo(cx - 157, 1031); g.lineTo(cx - 179, 1031); g.closePath(); g.fill(); g.stroke(); g.direction = 'ltr'; g.textAlign = 'left'; g.fillStyle = '#9fb3a9'; font(600, 28); g.fillText('ungiz.com', cx - 130, 1034);
    return c;
  }
  let card = null, cardText = '';
  function cardBox(d, text) { card = drawCard(d); cardText = text; return '<div class="ap-card ap-share"><canvas id="ap-cv" role="img" aria-label="' + esc(d.name + ' · ' + d.big) + '"></canvas><button class="ap-btn pri full" data-ax="share">' + T('انسخ الكارت وافتح منشورًا جديدًا', 'Copy card & open a new post') + '</button><div class="ap-quick"><button class="ap-btn" data-ax="dl">' + IC.dl + T('تنزيل', 'Download') + '</button><button class="ap-btn" data-ax="cptext">' + I.copy + T('نسخ النص', 'Copy text') + '</button></div><p class="ap-hint">' + T('الصق الصورة في المنشور (Ctrl+V)، ثم انشره بنفسك.', 'Paste the image into the post (Ctrl+V), then publish it yourself.') + '</p></div>'; }
  const mount = () => { const v = $('ap-cv'); if (v && card) { v.width = card.width; v.height = card.height; v.getContext('2d').drawImage(card, 0, 0); } };
  const dl = () => { const a = document.createElement('a'); a.href = card.toDataURL('image/png'); a.download = 'ungiz-card.png'; a.click(); };
  async function share() {
    let ok = false; try { await navigator.clipboard.write([new ClipboardItem({ 'image/png': new Promise(r => card.toBlob(r, 'image/png')) })]); ok = true; } catch (e) { dl(); }
    toast(ok ? T('نُسخ الكارت. الصقه في المنشور.', 'Card copied. Paste it into the post.') : T('نُزّل الكارت. أضفه إلى المنشور.', 'Card downloaded. Add it to the post.'));
    window.open('https://www.linkedin.com/feed/?shareActive=true&text=' + encodeURIComponent(cardText), '_blank', 'noopener');
  }

  // ---- الواجهة ----
  const tile = (k, ic, t, d) => '<button class="ap-tile" data-ax="' + k + '"><span>' + ic + '</span><b>' + t + '</b><small>' + d + '</small></button>';
  const title = t => '<h4 class="ap-sec">' + t + '</h4>';
  X.after = async k => {
    const c = $('ap-c'); if (!c) return; let h = '', at = location.href;
    if (k === 'person') {
      if (isMine()) { remember(); h = title(T('حسابك', 'Your profile')) + '<div class="ap-tiles">' + tile('score', IC.gauge, T('قيّم حسابي', 'Score my profile'), T('درجة من 100 وكارت للمشاركة', 'A score out of 100 and a card')) + tile('card', IC.id, T('بطاقتي المهنية', 'My professional card'), T('شخصيتك من منشوراتك', 'Your style, from your posts')) + '</div><div id="ap-out"></div>'; }
      else h = title(T('قبل أن تتواصل', 'Before you reach out')) + '<div class="ap-tiles">' + tile('fit', IC.target, T('فرصة البيع', 'Sales fit'), T('درجة وسببها', 'A score and why')) + tile('common', IC.link, T('نقطة مشتركة', 'Common ground'), T('بداية طبيعية للكلام', 'A natural opener')) + tile('meeting', IC.doc, T('ورقة الاجتماع', 'Meeting brief'), T('صفحة واحدة جاهزة', 'One page, ready')) + '</div><div id="ap-out"></div>' + (me ? '' : '<button class="ap-link" data-ax="mine">' + T('هذا حسابي أنا', 'This is my own profile') + '</button>');
    } else if (k === 'company') h = title(T('من صاحب القرار؟', 'Who decides?')) + '<div id="ap-dec"><button class="ap-btn pri full" data-ax="dec">' + IC.crown + T('أظهر أهم 3 أشخاص', 'Show the top 3 people') + '</button></div>' + title(T('المنافسات والترسيات', 'Tenders and awards')) + '<div id="ap-aw">' + wait(T('جارٍ البحث في المنصة…', 'Searching the platform…')) + '</div>';
    else if (k === 'feed') h = (me && slug(at) === me.slug ? '<div class="ap-tiles">' + tile('card', IC.id, T('بطاقتي المهنية', 'My professional card'), T('شخصيتك من منشوراتك', 'Your style, from your posts')) + '</div>' : '') + '<p class="ap-note ok">' + T('اضغط «لماذا نجح؟» تحت أي منشور. إن لم يظهر الزر، ظلّل نص المنشور واختر ungiz.com من الزر الأيمن.', 'Press “Why it worked” under any post. If the button is missing, select the post text and choose ungiz.com from the right-click menu.') + '</p><div id="ap-out"></div>';
    if (!h) return; const b = document.createElement('div'); b.className = 'ap-x'; b.innerHTML = h; const hero = c.querySelector('.ap-hero');
    hero ? hero.after(b) : c.append(b);
    if (k === 'company') awards((await store('apCo') || {})[X.pageName()] || X.pageName());
  };
  const out = h => { const o = $('ap-out'); if (o) { o.innerHTML = h; mount(); } };
  let seq = 0; // آخر طلب فقط هو الذي يُعرض، وفي الصفحة نفسها
  async function run(kind, args, msg, show, box) { const n = ++seq, at = location.href, put = h => { if (n !== seq || at !== location.href) return; if (box) { const b = $(box); if (b) { b.innerHTML = h; mount(); } } else out(h); }; put(wait(msg)); const r = await ask('ext_insight', Object.assign({ kind, lang: L }, args)); put(r.error ? err(r.error, X.lock ? '' : kind) : show(r.data)); }
  const person = () => { const hl = X.pageHeadline(), m = /(?:\s(?:at|@)\s|\sلدى\s|\sفي\s)(.+?)(?:\s[-|·–]\s|$)/i.exec(hl); return { url: location.href, name: X.pageName(), title: hl, company: m ? m[1].trim() : '', text: pageText() }; };
  const mutual = () => (lines(main().innerText).find(x => /mutual connection|معارف مشترك|جهات اتصال مشترك|زملاء مشترك/i.test(x)) || '').slice(0, 160);

  async function awards(name) {
    const at = location.href, r = await ask('ext_company', { name, part: 'awards', lang: L }), b = $('ap-aw'); if (!b || at !== location.href) return;
    if (r.error) { b.innerHTML = err(r.error); return; } const t = r.data.tenders;
    if (!t) { b.innerHTML = '<p class="ap-note">' + T('قسم المنافسات متوقف في إعدادات شركتك.', 'The tenders section is off in your company settings.') + '</p>'; return; }
    const row = x => '<a class="ap-li" data-open="' + esc(x.url) + '"><span><b>' + esc(x.title) + '</b><small>' + esc([x.client, x.value, x.at].filter(Boolean).join(' · ')) + '</small></span>' + (x.win ? '<em class="ap-win">' + T('فازت', 'Won') + '</em>' : '') + I.ext + '</a>', grp = (n, l) => l.length ? '<p class="ap-hint"><b>' + n + '</b></p><div class="ap-list">' + l.map(row).join('') + '</div>' : '';
    const any = t.awards.length || t.bids.length || t.open.length;
    b.innerHTML = (any ? '<div class="ap-stats"><div><b>' + t.w + '</b><small>' + T('ترسية معلنة', 'Announced awards') + '</small></div><div><b>' + t.n + '</b><small>' + T('مشاركة في منافسات', 'Tender bids') + '</small></div></div>' + grp(T('أحدث الترسيات', 'Latest awards'), t.awards) + grp(T('أحدث المشاركات', 'Latest bids'), t.bids) + grp(T('منافسات مفتوحة تطرحها', 'Open tenders it issues'), t.open) : '<p class="ap-hint">' + T('لا نتائج باسم «', 'No results for “') + esc(name) + T('». المصادر الرسمية تكتب الاسم بالعربية غالبًا، فجرّب الاسم العربي.', '”. Official sources often use the Arabic name, so try that.') + '</p>') +
      (t.maybe.length ? '<p class="ap-hint">' + T('هل تقصد:', 'Did you mean:') + '</p><div class="ap-chips">' + t.maybe.map(m => '<button class="ap-chip" data-ax="aw" data-v="' + esc(m) + '">' + esc(m) + '</button>').join('') + '</div>' : '') +
      '<form class="ap-find" id="ap-awf"><input name="q" dir="auto" aria-label="' + T('اسم الشركة في المصادر الرسمية', 'Company name in official sources') + '" placeholder="' + T('ابحث باسم آخر للشركة', 'Search another company name') + '"><button class="ap-btn">' + T('بحث', 'Search') + '</button></form>';
  }
  async function useName(v) { const m = await store('apCo') || {}; m[X.pageName()] = v; const ks = Object.keys(m); if (ks.length > 200) delete m[ks[0]]; await store('apCo', m); $('ap-aw').innerHTML = wait(T('جارٍ البحث في المنصة…', 'Searching the platform…')); awards(v); }
  function seenPeople() { if (X.kind() !== 'cpeople') return []; const o = new Map(); main().querySelectorAll('a[href*="/in/"]').forEach(a => { const n = (a.innerText || '').split('\n')[0].trim(), u = a.href.split('?')[0]; if (n.length < 3 || o.has(u)) return; const card = a.closest('li') || a.parentElement.parentElement, l = lines(card.innerText).filter(x => x !== n && !/^·|1st|2nd|3rd|mutual|connect|message|follow|تواصل|متابعة|مراسلة/i.test(x)); o.set(u, { name: n, title: l[0] || '', url: u }); }); return [...o.values()].slice(0, 60); }
  async function deciders() {
    const at = location.href, b = $('ap-dec'); b.innerHTML = wait(T('جارٍ تحديد أصحاب القرار…', 'Finding the decision makers…'));
    const r = await ask('ext_company', { name: X.pageName(), domain: X.pageDomain(), part: 'people', seen: seenPeople(), lang: L }); if (at !== location.href || !$('ap-dec')) return;
    if (r.error) { b.innerHTML = err(r.error, 'dec'); return; } const d = r.data.deciders, src = { crm: T('من عملائك', 'In your leads'), page: T('من هذه الصفحة', 'On this page'), apollo: 'Apollo' };
    b.innerHTML = (d.people.length ? '<div class="ap-list">' + d.people.map((p, i) => '<div class="ap-dec"><span class="ap-num">' + (i + 1) + '</span><div><b>' + esc(p.name) + '</b><small>' + esc(p.title) + '</small><p>' + esc(p.why) + '</p><div class="ap-quick">' + (p.open ? '<a class="ap-btn" data-open="' + esc(p.open) + '">' + T('افتح العميل', 'Open lead') + '</a>' : '') + '<a class="ap-btn" target="_blank" rel="noopener" href="' + esc(/^https:\/\/([a-z]+\.)?linkedin\.com\/in\//.test(p.url) ? p.url : 'https://www.linkedin.com/search/results/people/?keywords=' + encodeURIComponent(p.name + ' ' + X.pageName())) + '">' + T('حسابه', 'Profile') + '</a></div></div><em>' + src[p.src] + '</em></div>').join('') + '</div>' : '<p class="ap-hint">' + T('لم يظهر صاحب قرار. افتح تبويب «الأشخاص» ثم أعد المحاولة.', 'No decision maker found. Open the People tab and try again.') + '</p><button class="ap-btn full" data-ax="dec">' + T('أعد المحاولة', 'Try again') + '</button>') + (d.note ? '<p class="ap-note">' + esc(d.note) + '</p>' : '');
  }

  // ---- المنشورات: زر تحت كل منشور ----
  const POST = 'div.feed-shared-update-v2, [data-urn^="urn:li:activity"], [data-id^="urn:li:activity"], [data-view-name="feed-full-update"]';
  const postText = p => { const t = p.querySelector('.update-components-text, .feed-shared-inline-show-more-text, [data-testid="expandable-text-box"], [data-view-name="feed-commentary"]'); return (t ? t.innerText : lines(p.innerText).slice(3).join('\n')).replace(/…?\s*(see more|more|عرض المزيد|المزيد)\s*$/i, '').trim().slice(0, 6000); };
  function posts() { return [...document.querySelectorAll(POST)].filter(p => !p.parentElement.closest(POST)); }
  setInterval(() => { if (document.hidden) return; posts().forEach(p => { if (p.querySelector(':scope > .ap-why') || postText(p).length < 60) return; const b = document.createElement('button'); b.type = 'button'; b.className = 'ap-why'; b.innerHTML = '<i>' + window.__ungizKit.MARK + '</i>' + T('لماذا نجح؟', 'Why it worked'); b.onclick = e => { e.stopPropagation(); e.preventDefault(); const s = p.querySelector('.social-details-social-counts, [class*="social-counts"]'), a = p.querySelector('.update-components-actor__title, [class*="actor__title"]'); explain(postText(p), s ? lines(s.innerText).join(' · ') : '', a ? lines(a.innerText)[0] : ''); }; p.append(b); }); }, 1500);
  function explain(text, stats, name) {
    X.lock = 1; X.open(); X.C('<button class="ap-link" data-ax="home">' + IC.back + T('رجوع', 'Back') + '</button>' + title(T('لماذا نجح هذا المنشور؟', 'Why did this post work?')) + (stats ? '<p class="ap-hint">' + esc(stats) + '</p>' : '') + '<div id="ap-out"></div>');
    run('post', { text, stats, name }, T('جارٍ تحليل المنشور…', 'Analysing the post…'), d => '<div class="ap-card"><b>' + esc(d.verdict) + '</b><ul class="ap-ul">' + d.reasons.map(x => '<li>' + esc(x) + '</li>').join('') + '</ul>' + (d.weak ? '<p class="ap-hint"><b>' + T('ما ينقصه: ', 'Missing: ') + '</b>' + esc(d.weak) + '</p>' : '') + '</div>' + (d.mine ? '<div class="ap-card ap-msg">' + title(T('نسختك بأسلوبك', 'Your version')) + '<textarea id="ap-mine" dir="auto" rows="11">' + esc(d.mine) + '</textarea><p class="ap-hint">' + T('راجع النص قبل النشر.', 'Review the text before you publish.') + '</p><div class="ap-quick"><button class="ap-btn" data-ax="cpmine">' + I.copy + T('نسخ', 'Copy') + '</button><button class="ap-btn pri" data-ax="post">' + T('افتح منشورًا جديدًا', 'Open a new post') + '</button></div></div>' : ''));
  }
  chrome.runtime.onMessage.addListener(m => { if (m && m.why) explain(m.why, '', ''); });

  let sheet = null;
  async function act(k, el) {
    if (k === 'score') { const s = scoreMe(), n = X.pageName(); if (s.thin) return out('<p class="ap-note">' + T('لم تُحمَّل أقسام حسابك بعد. مرّر الصفحة إلى آخرها ثم اضغط «قيّم حسابي» مرة أخرى.', 'Your sections have not loaded yet. Scroll to the end of the page, then score again.') + '</p>');
      const tips = s.rows.filter(r => r[1] < r[2]).sort((a, b) => (b[2] - b[1]) - (a[2] - a[1])), best = s.rows.filter(r => r[1] === r[2]).slice(0, 4).map(r => r[0]);
      return out('<div class="ap-card ap-score">' + ring(s.n) + '<b>' + word(s.n) + '</b><p class="ap-hint">' + T('درجة إرشادية من ungiz.com حسب ما يظهر في صفحتك، وليست من لينكدإن.', 'An ungiz.com guide score based on what your page shows. It is not from LinkedIn.') + '</p></div>' + (tips.length ? '<div class="ap-card">' + title(T('أهم ما يرفع درجتك', 'What raises your score most')) + '<ul class="ap-tips">' + tips.slice(0, 5).map(r => '<li><b>+' + (r[2] - r[1]) + '</b><span><strong>' + r[0] + '</strong>' + r[3] + '</span></li>').join('') + '</ul></div>' : '') + cardBox({ top: T('تقييم حسابي على لينكدإن', 'My LinkedIn profile score'), score: s.n, name: n, big: word(s.n), chips: best }, T('قيّمت حسابي على لينكدإن وحصلت على ' + s.n + ' من 100. كم درجتك؟', 'I scored my LinkedIn profile and got ' + s.n + ' out of 100. What is yours?'))); }
    if (k === 'card') { const t = [...new Set(posts().map(postText).filter(x => x.length > 40))].join('\n---\n').slice(0, 8500); if (X.kind() !== 'feed' || t.length < 300) { if (X.kind() === 'feed') return out('<p class="ap-note">' + T('لم تظهر منشورات كافية. مرّر الصفحة إلى أسفل ثم أعد المحاولة.', 'Not enough posts are visible. Scroll down and try again.') + '</p>'); toast(T('سنفتح منشوراتك. اضغط «بطاقتي المهنية» هناك.', 'Opening your posts. Press “My professional card” there.')); setTimeout(() => { location.href = 'https://www.linkedin.com/in/' + encodeURIComponent(slug(location.href)) + '/recent-activity/all/'; }, 1200); return; }
      const nm = (me && me.name) || ''; return run('card', { text: t, name: nm }, T('جارٍ قراءة منشوراتك…', 'Reading your posts…'), d => cardBox({ top: T('شخصيتي المهنية', 'My professional personality'), name: nm, big: d.type, line: d.line, chips: d.traits.concat(d.topics) }, d.type + '\n' + d.line) + '<p class="ap-hint">' + T('وصف خفيف من منشوراتك الظاهرة، وليس اختبارًا نفسيًا.', 'A light description from your visible posts, not a psychological test.') + '</p>'); }
    if (k === 'mine') { me = { slug: slug(location.href) }; remember(); return X.open(); }
    if (k === 'fit') { const key = 'fit:' + slug(location.href), c = await store('apFit') || {}, show = d => '<div class="ap-card ap-fit">' + ring(d.score) + '<div><b>' + esc(d.why) + '</b><p>' + esc(d.next) + '</p></div></div>'; const at = location.href;
      if (c[key] && Date.now() - c[key].at < 6048e5 && !el.dataset.again) { el.dataset.again = 1; return out(show(c[key].d) + '<p class="ap-hint">' + T('نتيجة محفوظة. اضغط «فرصة البيع» مرة أخرى لحسابها من جديد.', 'Saved result. Press “Sales fit” again to recalculate.') + '</p>'); }
      return run('fit', person(), T('جارٍ المقارنة بنشاط شركتك…', 'Comparing with your business…'), d => { if (at === location.href) { c[key] = { d, at: Date.now() }; const ks = Object.keys(c); if (ks.length > 300) delete c[ks[0]]; store('apFit', c); } return show(d); }); }
    if (k === 'common') { const mu = mutual(), top = mu ? '<div class="ap-li"><span><b>' + esc(mu) + '</b><small>' + T('معارف مشتركون', 'Mutual connections') + '</small></span></div>' : ''; if (!me || !me.text) return out((top ? '<div class="ap-list">' + top + '</div>' : '') + '<p class="ap-note">' + T('افتح حسابك على لينكدإن مرة واحدة حتى نقارن به. يُحفظ ملخصه في متصفحك فقط.', 'Open your own LinkedIn profile once so we can compare. Its summary is kept only in your browser.') + '</p><a class="ap-btn full" href="https://www.linkedin.com/in/me/">' + T('افتح حسابي', 'Open my profile') + '</a>');
      const KN = { school: T('تعليم', 'School'), work: T('عمل', 'Work'), city: T('مدينة', 'City'), skill: T('مهارة', 'Skill'), interest: T('اهتمام', 'Interest') };
      return run('common', Object.assign(person(), { me: me.text }), T('جارٍ المقارنة بحسابك…', 'Comparing with your profile…'), d => (top || d.items.length ? '<div class="ap-list">' + top + d.items.map(x => '<div class="ap-li"><span><b>' + esc(x.label || x.term) + '</b><small>' + esc(KN[x.kind] + ' · ' + x.term) + '</small></span></div>').join('') + '</div>' : '<p class="ap-hint">' + T('لا توجد نقطة مشتركة واضحة في الحسابين.', 'No clear common point in the two profiles.') + '</p>') + (d.opener ? '<div class="ap-card"><p class="ap-op" dir="auto">' + esc(d.opener) + '</p><button class="ap-btn full" data-copy="' + esc(d.opener) + '">' + I.copy + T('نسخ البداية', 'Copy opener') + '</button></div>' : '')); }
    if (k === 'meeting') { const p = person(); return run('meeting', p, T('جارٍ تجهيز ورقة الاجتماع…', 'Preparing the brief…'), d => { sheet = Object.assign({ name: p.name, title: p.title, url: location.href.split('?')[0], ar: AR, ws: X.status().ws || '', day: new Date().toLocaleDateString(AR ? 'ar-EG-u-nu-latn' : 'en-GB') }, d); const ul = (t, l) => l.length ? title(t) + '<ul class="ap-ul">' + l.map(x => '<li>' + esc(x) + '</li>').join('') + '</ul>' : '';
        return '<div class="ap-card">' + title(T('الهدف', 'Goal')) + '<b>' + esc(d.goal) + '</b><p>' + esc(d.who) + '</p>' + (d.company ? '<p>' + esc(d.company) + '</p>' : '') + ul(T('أسئلة تسألها', 'Questions to ask'), d.ask) + ul(T('ما يناسبه من خدماتك', 'What fits from your services'), d.offer) + (d.careful ? '<p class="ap-note">' + esc(d.careful) + '</p>' : '') + (d.lead ? '<p class="ap-hint">' + T('أُضيف تاريخه معك من المنصة.', 'Includes your history with them.') + '</p>' : '') + '</div><button class="ap-btn pri full" data-ax="print">' + IC.print + T('افتح صفحة للطباعة', 'Open the printable page') + '</button>'; }); }
    if (k === 'print') return chrome.runtime.sendMessage({ sheet });
    if (k === 'dec') return deciders();
    if (k === 'aw') return useName(el.dataset.v);
    if (k === 'share') return share(); if (k === 'dl') return dl(); if (k === 'cptext') return X.copy(cardText);
    if (k === 'cpmine') return X.copy($('ap-mine').value);
    if (k === 'post') { return X.copy($('ap-mine').value), window.open('https://www.linkedin.com/feed/?shareActive=true&text=' + encodeURIComponent($('ap-mine').value.slice(0, 2800)), '_blank', 'noopener'); }
    if (k === 'home') { X.lock = 0; seq++; return X.open(); }
  }
  document.addEventListener('click', e => { const b = e.target.closest && e.target.closest('#ap-panel [data-ax]'); if (b) act(b.dataset.ax, b); });
  document.addEventListener('submit', e => { if (e.target.id !== 'ap-awf') return; e.preventDefault(); const v = e.target.q.value.trim(); if (v.length > 1) useName(v); });
})();
