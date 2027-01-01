// كل الطلبات إلى المنصة (MCP بتوكن المستخدم) + قائمة الزر الأيمن
const DEF = 'https://ungiz.com';
const tidy = p => String(p).replace(/^\/index\.php\?p=([a-z_]+)(&?)/, (x, n, a) => '/' + n + (a ? '?' : '')); // عناوين مختصرة بلا index.php
const AR = (chrome.i18n.getUILanguage() || '').startsWith('ar'), T = (a, e) => AR ? a : e;
async function cfg() { const v = await chrome.storage.local.get(['token', 'server']); return { token: v.token || '', server: (/^https?:\/\/(www\.)?shohad\.com/i.test(v.server || '') ? DEF : v.server || DEF).replace(/\/+$/, '') }; }
/** علامة على أيقونة الإضافة عند وجود إصدار أحدث، من الرد الذي يصل أصلًا بلا طلب إضافي */
function mark(v) { const a = String(v).split('.').map(Number), b = chrome.runtime.getManifest().version.split('.').map(Number), i = [0, 1, 2].find(n => (a[n] || 0) !== (b[n] || 0)), on = i !== undefined && a[i] > (b[i] || 0); chrome.action.setBadgeText({ text: on ? '1' : '' }); if (on) chrome.action.setBadgeBackgroundColor({ color: '#0cd273' }); }
chrome.runtime.onInstalled.addListener(async () => { const { apUpd: v } = await chrome.storage.local.get('apUpd'); if (!v) return; await chrome.storage.local.remove('apUpd'); if (v === chrome.runtime.getManifest().version) chrome.tabs.create({ url: 'update.html?ok=1' }); });
/* تثبيت أو تحديث: صفحات ungiz.com المفتوحة تعرف الإصدار الجديد بلا إعادة تحميل. وزر «تحديث» فيها يفتح نافذة التحديث */
chrome.runtime.onInstalled.addListener(async () => { for (const t of await chrome.tabs.query({ url: DEF + '/*' })) chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['site.js'] }).catch(() => {}); });
async function call(name, args) {
  const { token, server } = await cfg(); if (!token) return { error: 'NO_TOKEN' };
  const alive = setInterval(() => chrome.runtime.getPlatformInfo(() => {}), 20000); // الرد الذكي قد يتأخر: لا يتوقف العامل قبله
  try {
  const r = await fetch(server + '/index.php?p=mcp', { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + token },
    body: JSON.stringify({ jsonrpc: '2.0', id: Date.now(), method: 'tools/call', params: { name, arguments: args } }) });
  const raw = await r.text(); let j = {}; try { j = JSON.parse(raw); } catch (e) { return { error: 'HTTP ' + r.status }; }
  if (j.error) return { error: r.status === 401 ? 'BAD_TOKEN' : (j.error.message || 'Error') };
  const res = j.result || {}, txt = ((res.content || [])[0] || {}).text || '';
  if (res.isError) return { error: txt || 'Error' };
  try { const d = JSON.parse(txt); if (name === 'ext_status' && d && d.ext) mark(d.ext); return { data: d }; } catch (e) { return { data: txt }; }
  } finally { clearInterval(alive); }
}
/* إرسال واتساب: يبدأ من ضغطة المستخدم في تبويب واحد محدد، ويتوقف إن أُغلق التبويب أو المتصفح أو حُدّثت الإضافة */
async function waCtl(p) { const { apWaCtl: c } = await chrome.storage.local.get('apWaCtl'); if (c) await chrome.storage.local.set({ apWaCtl: Object.assign({}, c, p) }); return !!c; }
async function waHalt(why, tab) { const { apWaCtl: c } = await chrome.storage.local.get('apWaCtl'); if (c && c.status === 'run' && (!tab || c.tab === tab)) await waCtl({ status: 'pause', why }); }
/** نافذة الإرسال تفتح داخل تبويب واتساب نفسه. يُنشأ تبويب واتساب فقط إن لم يكن مفتوحًا */
async function waWin(from) {
  const l = await chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }), t = l.find(x => x.id === from) || l.find(x => x.active) || l[0];
  if (!t) { await chrome.storage.local.set({ apWaWin: Date.now() }); await chrome.tabs.create({ url: 'https://web.whatsapp.com/' }); return; }
  if (t.id !== from) { await chrome.tabs.update(t.id, { active: true }); await chrome.windows.update(t.windowId, { focused: true }); }
  try { await chrome.tabs.sendMessage(t.id, { waWin: 1 }); } catch (e) { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['wa-win.js'] }); await chrome.tabs.sendMessage(t.id, { waWin: 1 }); } // تبويب مفتوح من قبل تحديث الإضافة
}
async function waStart(from) {
  const { apWa: r, apWaCtl: c } = await chrome.storage.local.get(['apWa', 'apWaCtl']); if (!r || !c || c.id !== r.id) return { error: 'none' };
  if (r.start > Date.now()) { await waCtl({ status: 'run', why: '' }); await waLater(); if (!from) return { ok: 1 }; }
  const l = await chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }); let t = l.find(x => x.id === (from || c.tab)) || l[0]; const old = !!t; if (!t) t = await chrome.tabs.create({ url: 'https://web.whatsapp.com/', active: true });
  await waCtl({ status: 'run', why: '', tab: t.id }); if (old) { await chrome.tabs.update(t.id, { active: true }); try { await chrome.tabs.sendMessage(t.id, { waPing: 1 }); } catch (e) { await chrome.tabs.reload(t.id); } } return { ok: 1 };
}
// حملة مجدولة لم يحن وقتها تبقى كما هي، ويفتح المنبه واتساب في موعدها ما دام المتصفح مفتوحًا
async function waLater() { const { apWa: r, apWaCtl: c } = await chrome.storage.local.get(['apWa', 'apWaCtl']); if (!r || !c || c.id !== r.id || c.status !== 'run' || !(r.start > Date.now())) return false; chrome.alarms.create('wa', { when: r.start }); return true; }
chrome.alarms.onAlarm.addListener(async a => { if (a.name !== 'wa') return; const { apWaCtl: c } = await chrome.storage.local.get('apWaCtl'); if (c && c.status === 'run') waStart(); });
chrome.runtime.onStartup.addListener(async () => { if (!await waLater()) waHalt('closed'); }); chrome.tabs.onRemoved.addListener(async id => { if (!await waLater()) waHalt('closed', id); }); chrome.runtime.onInstalled.addListener(() => waHalt('closed'));
chrome.runtime.onMessage.addListener((m, s, send) => {
  if (m && m.upd) { chrome.tabs.create(Object.assign({ url: 'update.html' }, s.tab ? { index: s.tab.index + 1 } : {})); return; }
  if (m.wa) { const own = s.id === chrome.runtime.id, tab = s.tab && /^https:\/\/web\.whatsapp\.com\//.test(s.url || '') ? s.tab.id : 0; if (!own) return; const inWa = s.tab && /^https:\/\/web\.whatsapp\.com\//.test(s.tab.url || '') ? s.tab.id : 0; // النافذة داخل واتساب
    if (m.wa === 'tab') { send({ tab }); return; } if (m.wa === 'page') { waWin(tab).then(() => send({ ok: 1 })).catch(() => send({ error: 'tab' })); return true; }
    if (m.wa === 'pull' || m.wa === 'group') { chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }).then(l => l[0] ? chrome.tabs.sendMessage((l.find(x => x.active) || l[0]).id, m.wa === 'group' ? { waGroup: 1 } : { waPull: 1 }) : { error: 'tab' }).then(x => send(x || { error: 'tab' })).catch(() => send({ error: 'tab' })); return true; }
    if (m.wa === 'scan') { chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }).then(l => l[0] ? chrome.tabs.sendMessage(l[0].id, { waScan: 1 }) : { error: 'tab' }).then(send).catch(() => send({ error: 'tab' })); return true; }
    (m.wa === 'start' ? waStart(tab || inWa) : m.wa === 'pause' ? waCtl({ status: 'pause', why: '' }) : waCtl({ status: 'stop', why: '' })).then(x => send(x && x.error ? x : { ok: 1 })).catch(e => send({ error: String(e.message || e) })); return true; }
  if (m.setup) { chrome.tabs.create({ url: chrome.runtime.getURL('popup.html') + '#key' }); return; }
  if (m.sheet) { chrome.storage.local.set({ apSheet: m.sheet }).then(() => chrome.tabs.create({ url: chrome.runtime.getURL('sheet.html') })); return; }
  if (m.open) { cfg().then(c => chrome.tabs.create({ url: c.server + tidy(m.open) })); return; }
  call(m.tool, m.args || {}).then(send).catch(e => send({ error: String(e.message || e) })); return true;
});
// أدوات النص المحدد: [المعرّف، الاسم، المجموعة]
const TX = [['sum', T('تلخيص', 'Summarise')], ['explain', T('شرح', 'Explain')], ['rephrase', T('إعادة صياغة', 'Rephrase')], ['improve', T('تصحيح وتحسين', 'Fix and improve')], ['g_tone', T('تغيير النبرة', 'Change tone')], ['tone_pro', T('مهنية', 'Professional'), 'g_tone'], ['tone_friendly', T('ودودة', 'Friendly'), 'g_tone'], ['tone_confident', T('واثقة', 'Confident'), 'g_tone'], ['tone_persuasive', T('مقنعة', 'Persuasive'), 'g_tone'], ['tone_simple', T('بسيطة', 'Casual'), 'g_tone'], ['g_len', T('تغيير الطول', 'Change length')], ['shorter', T('أقصر', 'Shorter'), 'g_len'], ['longer', T('أطول', 'Longer'), 'g_len'], ['g_new', T('كتابة من النص', 'Write from this')], ['tagline', T('شعارات', 'Taglines'), 'g_new'], ['post_short', T('منشور قصير', 'Short post'), 'g_new'], ['post_long', T('منشور طويل', 'Long post'), 'g_new']];
async function textTool(k, info, tab) {
  const t = String(info.selectionText || ''), go = async f => { const target = { tabId: tab.id, frameIds: [f] }; await chrome.scripting.executeScript({ target, files: ['ai-select.js'] }); await chrome.scripting.executeScript({ target, func: (a, b) => { window.__ungizText(a, b); }, args: [k, t] }); };
  try { await go(info.frameId || 0); } catch (e) { try { if (!info.frameId) throw e; await go(0); } catch (x) { await chrome.storage.session.set({ apText: { k, t } }); chrome.tabs.create({ url: chrome.runtime.getURL('text.html') }); } }
}
chrome.runtime.onInstalled.addListener(async () => {
  await chrome.contextMenus.removeAll();
  chrome.contextMenus.create({ id: 'ask', title: T('اسأل المساعد الذكي عن «%s»', 'Ask the assistant about “%s”'), contexts: ['selection'] });
  TX.forEach(([id, title, g]) => chrome.contextMenus.create({ id: 't:' + id, title, contexts: ['selection'], ...(g ? { parentId: 't:' + g } : {}) }));
  chrome.contextMenus.create({ id: 'site', title: T('ungiz.com: أضف هذا الموقع كشركة…', 'ungiz.com: add this site as a company…'), contexts: ['page'] });
  chrome.contextMenus.create({ id: 'why', title: T('لماذا نجح هذا المنشور؟', 'Why did this post work?'), contexts: ['selection'], documentUrlPatterns: ['https://www.linkedin.com/*'] });
});
chrome.contextMenus.onClicked.addListener(async (info, tab) => {
  if (String(info.menuItemId).startsWith('t:')) { if (tab) textTool(info.menuItemId.slice(2), info, tab); return; } // أول سطر: إذن الصفحة مرتبط بالضغطة
  const c = await cfg();
  if (info.menuItemId === 'why' && tab) chrome.tabs.sendMessage(tab.id, { why: String(info.selectionText || '').slice(0, 6000) }).catch(() => {});
  if (info.menuItemId === 'ask') chrome.tabs.create({ url: c.server + '/dashboard?ask=' + encodeURIComponent(String(info.selectionText || '').slice(0, 1500)) });
  if (info.menuItemId === 'site') chrome.action.openPopup ? chrome.action.openPopup().catch(() => {}) : null;
});
