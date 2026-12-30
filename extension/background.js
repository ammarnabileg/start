// كل الطلبات إلى المنصة (MCP بتوكن المستخدم) + قائمة الزر الأيمن
const DEF = 'https://ungiz.com';
const tidy = p => String(p).replace(/^\/index\.php\?p=([a-z_]+)(&?)/, (x, n, a) => '/' + n + (a ? '?' : '')); // عناوين مختصرة بلا index.php
const AR = (chrome.i18n.getUILanguage() || '').startsWith('ar'), T = (a, e) => AR ? a : e;
async function cfg() { const v = await chrome.storage.local.get(['token', 'server']); return { token: v.token || '', server: (/^https?:\/\/(www\.)?shohad\.com/i.test(v.server || '') ? DEF : v.server || DEF).replace(/\/+$/, '') }; }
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
  try { return { data: JSON.parse(txt) }; } catch (e) { return { data: txt }; }
  } finally { clearInterval(alive); }
}
chrome.runtime.onMessage.addListener((m, s, send) => {
  if (m.setup) { chrome.tabs.create({ url: chrome.runtime.getURL('popup.html') + '#key' }); return; }
  if (m.sheet) { chrome.storage.local.set({ apSheet: m.sheet }).then(() => chrome.tabs.create({ url: chrome.runtime.getURL('sheet.html') })); return; }
  if (m.open) { cfg().then(c => chrome.tabs.create({ url: c.server + tidy(m.open) })); return; }
  call(m.tool, m.args || {}).then(send).catch(e => send({ error: String(e.message || e) })); return true;
});
chrome.runtime.onInstalled.addListener(async () => {
  await chrome.contextMenus.removeAll();
  chrome.contextMenus.create({ id: 'ask', title: T('ungiz.com: اسأل المساعد الذكي عن «%s»', 'ungiz.com: ask the assistant about “%s”'), contexts: ['selection'] });
  chrome.contextMenus.create({ id: 'site', title: T('ungiz.com: أضف هذا الموقع كشركة…', 'ungiz.com: add this site as a company…'), contexts: ['page'] });
  chrome.contextMenus.create({ id: 'why', title: T('ungiz.com: لماذا نجح هذا المنشور؟', 'ungiz.com: why did this post work?'), contexts: ['selection'], documentUrlPatterns: ['https://www.linkedin.com/*'] });
});
chrome.contextMenus.onClicked.addListener(async (info, tab) => {
  const c = await cfg();
  if (info.menuItemId === 'why' && tab) chrome.tabs.sendMessage(tab.id, { why: String(info.selectionText || '').slice(0, 6000) }).catch(() => {});
  if (info.menuItemId === 'ask') chrome.tabs.create({ url: c.server + '/dashboard?ask=' + encodeURIComponent(String(info.selectionText || '').slice(0, 1500)) });
  if (info.menuItemId === 'site') chrome.action.openPopup ? chrome.action.openPopup().catch(() => {}) : null;
});
