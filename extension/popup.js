const $ = id => document.getElementById(id);
const ar = (navigator.language || '').startsWith('ar'); const T = (a, e) => ar ? a : e; document.dir = ar ? 'rtl' : 'ltr';
const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const call = (tool, args) => new Promise(r => chrome.runtime.sendMessage({ tool, args }, x => r(x || { error: 'No response' })));
const open = p => chrome.runtime.sendMessage({ open: p });
function show(m, ok) { $('st').textContent = m; $('st').className = ok === true ? 'ok' : ok === false ? 'bad' : ''; }
$('hint').textContent = T('أنشئ رمزًا من المنصة (المساعد الخارجي) بصلاحية «قراءة وإعداد خطط»، ثم الصقه هنا.', 'Create a token in the platform (External assistant) with “read and prepare plans” access, then paste it here.');
$('lk').textContent = T('مفتاح الربط', 'Connection key'); $('ls').textContent = T('عنوان المنصة', 'Platform URL'); $('save').textContent = T('حفظ واختبار', 'Save & test');
$('credL').textContent = T('رصيد الكشف اليوم', 'Reveals left today'); $('openL').textContent = T('افتح المنصة', 'Open ungiz.com'); $('recL').textContent = T('آخر ما كشفته', 'Recently revealed'); $('editKey').textContent = T('تغيير مفتاح الربط', 'Change key');
$('mk').textContent = T('أنشئ مفتاحًا جديدًا', 'Create a new key'); $('mk').onclick = () => open('/index.php?p=connect_ai');
$('openApp').onclick = () => open('/index.php?p=dashboard'); $('editKey').onclick = () => { $('setup').hidden = false; $('dash').hidden = true; };
const NAV = [['mail', T('البريد', 'Mail')], ['vendors', T('الموردون', 'Vendors')], ['prospects', T('العملاء', 'Leads')], ['tenders', T('المنافسات', 'Tenders')], ['crm', T('الشركات المستهدفة', 'Targets')], ['compose', T('منشور جديد', 'New post')]];
const WA = document.createElement('button'); WA.className = 'pri'; WA.style.cssText = 'width:100%;margin-bottom:8px'; WA.textContent = T('إرسال رسائل واتساب', 'Send WhatsApp messages'); WA.onclick = () => { chrome.runtime.sendMessage({ wa: 'page' }, () => { void chrome.runtime.lastError; window.close(); }); }; $('nav').before(WA);
$('nav').innerHTML = NAV.map(n => '<button data-n="' + n[0] + '">' + esc(n[1]) + '</button>').join(''); $('nav').onclick = e => { const b = e.target.closest('[data-n]'); if (b) open('/index.php?p=' + b.dataset.n); };
const newer = (a, b) => { a = String(a).split('.'); b = String(b).split('.'); for (let i = 0; i < 3; i++) if ((+a[i] || 0) !== (+b[i] || 0)) return (+a[i] || 0) > (+b[i] || 0); return false; };
async function dash() {
  const [tb] = await chrome.tabs.query({ active: true, currentWindow: true }); let dom = ''; try { const u = new URL(tb.url); if (/^https?:$/.test(u.protocol) && !/linkedin\.com$/.test(u.hostname)) dom = u.hostname.replace(/^www\./, ''); } catch (e) {}
  const r = await call('ext_status', dom ? { domain: dom } : {}); if (r.error) { $('dot').className = 'dot'; return show('✗ ' + (r.error === 'BAD_TOKEN' ? T('المفتاح أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'This key was revoked or is invalid. Create a new one.') : r.error === 'NO_TOKEN' ? '' : r.error), false); }
  const d = r.data; $('setup').hidden = true; $('dash').hidden = false; $('dot').className = 'dot on'; if (d.ext && newer(d.ext, chrome.runtime.getManifest().version)) { $('upd').hidden = false; $('upd').textContent = T('يتوفر إصدار أحدث من الإضافة: ', 'A newer version is available: ') + d.ext; $('upd').onclick = () => open('/index.php?p=connect_ai#ext'); } $('ws').textContent = d.ws || ''; $('cred').textContent = d.reveals_left != null ? d.reveals_left + '/' + d.daily_limit : '-';
  $('recent').innerHTML = (d.recent || []).length ? d.recent.map(x => '<a data-o="/index.php?p=prospects&lead=' + x.id + '"><b>' + esc(x.name) + '</b><small>' + esc([x.email, x.phone].filter(Boolean).join(' · ') || x.company || '') + '</small></a>').join('') : '<p class="empty">' + T('لم تكشف أحدًا بعد. افتح حساب شخص على لينكدإن.', 'Nothing yet. Open a LinkedIn profile.') + '</p>';
  $('recent').onclick = e => { const a = e.target.closest('[data-o]'); if (a) open(a.dataset.o); };
  if (dom && d.company) { const c = d.company, b = (o, l, t) => '<button class="' + (o ? 'on' : '') + '" ' + (o ? 'data-u="' + esc(String(o.url || '').replace(/^https?:\/\/[^/]+/, '')) + '"' : 'data-t="' + t + '"') + '>' + (o ? '✓ ' : '+ ') + l + '</button>';
    $('site').hidden = false; $('site').innerHTML = '<b>' + esc(dom) + '</b><div class="row">' + b(c.target, T('مستهدفة', 'Target'), 'add_target_company') + b(c.vendor, T('مورد', 'Vendor'), 'save_vendor') + b(c.competitor, T('منافس', 'Competitor'), 'add_competitor') + '</div>';
    $('site').onclick = async e => { const u = e.target.closest('button[data-u]'); if (u) return open(u.dataset.u); const x = e.target.closest('button[data-t]'); if (!x || x.disabled) return; x.disabled = true; const nm = (tb.title || dom).split(/[|\-–—:]/)[0].trim();
      const a = x.dataset.t === 'add_target_company' ? { q: dom } : x.dataset.t === 'save_vendor' ? { name: nm, domain: dom } : { name: nm, url: 'https://' + dom };
      const q = await call(x.dataset.t, a); if (q.error) { x.disabled = false; return show('✗ ' + q.error, false); } x.className = 'on'; x.textContent = '✓ ' + x.textContent.slice(2); show('✓ ' + T('تمت الإضافة', 'Added'), true); }; }
}
chrome.storage.local.get(['token', 'server'], v => { $('token').value = v.token || ''; $('server').value = /^https?:\/\/(www\.)?shohad\.com/i.test(v.server || '') ? 'https://ungiz.com' : v.server || 'https://ungiz.com'; if (v.token && location.hash !== '#key') dash(); else $('token').focus(); });
$('save').addEventListener('click', async () => {
  const t = $('token').value.trim(), s = ($('server').value.trim() || 'https://ungiz.com').replace(/\/+$/, '');
  if (!t) return show(T('الصق مفتاح الربط أولًا.', 'Paste the key first.'), false);
  show(T('جارٍ الاختبار…', 'Testing…')); await chrome.storage.local.set({ token: t, server: s });
  const r = await call('ext_status', {}); if (r.error) return show('✗ ' + (r.error === 'BAD_TOKEN' ? T('المفتاح أُلغي أو غير صحيح. أنشئ مفتاحًا جديدًا.', 'This key was revoked or is invalid. Create a new one.') : r.error), false);
  show('✓ ' + T('متصل بـ ', 'Connected to ') + (r.data.ws || s), true); dash();
});
