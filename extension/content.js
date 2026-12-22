// زر عائم في صفحات لينكدإن: شخص (in/...) أو شركة (company/...)
(function () {
  const T = (a, e) => (document.documentElement.lang || navigator.language || '').startsWith('ar') ? a : e;
  let box, lastUrl = '';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ask = (tool, args) => new Promise(r => chrome.runtime.sendMessage({ tool, args }, r));
  function kind() { const p = location.pathname; if (/^\/in\/[^/]+/.test(p)) return 'person'; if (/^\/company\/[^/]+/.test(p)) return 'company'; return ''; }
  function panel(html) { box.querySelector('.ap-body').innerHTML = html; box.classList.add('open'); }
  function err(e) { panel('<p class="ap-err">' + esc(e === 'NO_TOKEN' ? T('افتح إضافة AIPush من شريط المتصفح وأدخل مفتاح الربط أولًا.', 'Open the AIPush extension and paste your connection key first.') : e) + '</p>'); }
  function person(d) {
    const wa = String(d.phone || '').replace(/\D/g, '');
    return '<div class="ap-p"><b>' + esc(d.name) + '</b><small>' + esc([d.title, d.company].filter(Boolean).join(' — ')) + '</small>' +
      '<div class="ap-row">📧 ' + (d.email ? '<a href="mailto:' + esc(d.email) + '">' + esc(d.email) + '</a>' : T('لا يوجد إيميل', 'No email')) + '</div>' +
      '<div class="ap-row">📱 ' + (d.phone ? '<a href="tel:' + esc(d.phone) + '" dir="ltr">' + esc(d.phone) + '</a>' + (wa.length >= 8 ? ' · <a target="_blank" href="https://wa.me/' + wa + '">WhatsApp</a>' : '') : (d.pending ? T('الرقم في الطريق…', 'Phone on its way…') : T('لا يوجد رقم', 'No phone'))) + '</div>' +
      '<button class="ap-btn" data-add="' + esc(d.pid) + '">' + T('أضفه إلى عملائي', 'Add to my leads') + '</button></div>';
  }
  async function reveal(withPhone) {
    panel('<p class="ap-load">' + T('جارٍ الكشف…', 'Revealing…') + '</p>');
    const r = await ask('linkedin_lookup', { url: location.href, with_phone: withPhone });
    if (r.error) return err(r.error);
    panel(person(r.data));
    if (withPhone && !r.data.phone) setTimeout(async () => { const p = await ask('linkedin_lookup', { url: location.href, peek: true }); if (p.data && p.data.phone) panel(person(p.data)); }, 15000);
  }
  async function addCompany(tool) {
    const name = (document.querySelector('h1') || {}).innerText || '';
    const site = [...document.querySelectorAll('a[href^="http"]')].map(a => a.href).find(h => !/linkedin\.com|lnkd\.in|bing\.com|google\./.test(h)) || '';
    const dom = site ? new URL(site).hostname.replace(/^www\./, '') : '';
    panel('<p class="ap-load">' + T('جارٍ الإضافة…', 'Adding…') + '</p>');
    if (tool !== 'save_vendor' && !dom) return err(T('لم أجد موقع الشركة في الصفحة. افتح تبويب «نبذة» (About) ثم حاول مجددًا.', 'Company website not found on the page. Open the About tab and try again.'));
    const args = tool === 'save_vendor' ? { name: name.trim(), domain: dom } : tool === 'add_target_company' ? { q: dom } : { name: name.trim(), url: 'https://' + dom };
    const r = await ask(tool, args); if (r.error) return err(r.error);
    panel('<p class="ap-ok">✓ ' + esc(T('تمت إضافة', 'Added') + ' ' + name.trim()) + (dom ? ' <small dir="ltr">' + esc(dom) + '</small>' : '') + '</p>');
  }
  function build() {
    box = document.createElement('div'); box.id = 'aipush-fab';
    box.innerHTML = '<button class="ap-fab" title="AIPush">AI</button><div class="ap-pop"><div class="ap-head"><b>AIPush</b><button class="ap-x">×</button></div><div class="ap-acts"></div><div class="ap-body"></div></div>';
    document.body.appendChild(box);
    box.querySelector('.ap-fab').onclick = () => box.classList.toggle('open');
    box.querySelector('.ap-x').onclick = () => box.classList.remove('open');
    box.addEventListener('click', async e => { const b = e.target.closest('[data-act],[data-add]'); if (!b) return;
      if (b.dataset.add) { b.disabled = true; const r = await ask('linkedin_add', { pid: b.dataset.add }); if (r.error) return err(r.error); b.outerHTML = '<a class="ap-btn" target="_blank" href="' + esc(r.data.url) + '">✓ ' + T('أُضيف — افتح بطاقته', 'Added — open card') + '</a>'; return; }
      const a = b.dataset.act; if (a === 'email') reveal(false); if (a === 'both') reveal(true); if (a === 'target') addCompany('add_target_company'); if (a === 'vendor') addCompany('save_vendor'); if (a === 'comp') addCompany('add_competitor'); });
  }
  function sync() {
    if (location.href === lastUrl) return; lastUrl = location.href; const k = kind();
    if (!k) { if (box) box.style.display = 'none'; return; }
    if (!box) build(); box.style.display = ''; box.classList.remove('open'); box.querySelector('.ap-body').innerHTML = '';
    box.querySelector('.ap-acts').innerHTML = k === 'person'
      ? '<button class="ap-btn" data-act="email">' + T('اكشف الإيميل', 'Reveal email') + '</button><button class="ap-btn pri" data-act="both">' + T('اكشف الإيميل والرقم', 'Reveal email + phone') + '</button>'
      : '<button class="ap-btn" data-act="target">' + T('أضف للشركات المستهدفة', 'Add to target companies') + '</button><button class="ap-btn" data-act="vendor">' + T('أضف كمورد', 'Add as vendor') + '</button><button class="ap-btn" data-act="comp">' + T('أضف كمنافس', 'Add as competitor') + '</button>';
  }
  setInterval(sync, 800); sync();
})();
