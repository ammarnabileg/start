// كل الطلبات إلى المنصة تمر من هنا (MCP بتوكن المستخدم)
const DEF = 'https://shohad.com';
async function call(name, args) {
  const { token, server } = await chrome.storage.local.get(['token', 'server']);
  if (!token) return { error: 'NO_TOKEN' };
  const r = await fetch((server || DEF) + '/index.php?p=mcp', { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + token },
    body: JSON.stringify({ jsonrpc: '2.0', id: Date.now(), method: 'tools/call', params: { name, arguments: args } }) });
  const j = await r.json().catch(() => ({}));
  if (j.error) return { error: j.error.message || 'Error' };
  const res = j.result || {}, txt = ((res.content || [])[0] || {}).text || '';
  if (res.isError) return { error: txt || 'Error' };
  try { return { data: JSON.parse(txt) }; } catch (e) { return { data: txt }; }
}
chrome.runtime.onMessage.addListener((m, s, send) => { call(m.tool, m.args || {}).then(send).catch(e => send({ error: String(e.message || e) })); return true; });
