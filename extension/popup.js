const $ = id => document.getElementById(id);
const ar = (navigator.language || '').startsWith('ar'); const T = (a, e) => ar ? a : e; document.dir = ar ? 'rtl' : 'ltr';
function show(msg, ok) { $('st').textContent = msg; $('st').className = ok === true ? 'ok' : ok === false ? 'bad' : ''; }
$('hint').textContent = T('أنشئ مفتاح ربط من المنصة: «المساعد الخارجي» ← مفتاح جديد بصلاحية «قراءة وتعديل»، ثم الصقه هنا. وبعدها افتح أي حساب على لينكدإن.', 'Create a key in the platform (External assistant → new key, read & write), paste it here, then open any LinkedIn profile.');
$('lk').textContent = T('مفتاح الربط', 'Connection key'); $('ls').textContent = T('عنوان المنصة', 'Platform URL'); $('save').textContent = T('حفظ واختبار', 'Save & test');
chrome.storage.local.get(['token', 'server', 'ws'], v => { $('token').value = v.token || ''; $('server').value = v.server || 'https://shohad.com'; if (v.token && v.ws) show('✓ ' + T('متصل بـ ', 'Connected to ') + v.ws, true); });
$('save').addEventListener('click', async () => {
  const t = $('token').value.trim(), s = ($('server').value.trim() || 'https://shohad.com').replace(/\/+$/, '');
  if (!t) return show(T('الصق مفتاح الربط أولًا.', 'Paste the connection key first.'), false);
  show(T('جارٍ الاختبار…', 'Testing…'));
  try {
    await chrome.storage.local.set({ token: t, server: s });
    const ctl = new AbortController(); const tm = setTimeout(() => ctl.abort(), 20000);
    const r = await fetch(s + '/index.php?p=mcp', { method: 'POST', signal: ctl.signal, headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + t },
      body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name: 'get_settings', arguments: {} } }) });
    clearTimeout(tm);
    const raw = await r.text(); let j = {}; try { j = JSON.parse(raw); } catch (e) {}
    if (j.error) return show('✗ ' + (r.status === 401 ? T('المفتاح غير صحيح.', 'Invalid key.') : j.error.message), false);
    const txt = ((j.result || {}).content || [{}])[0].text || ''; let d = {}; try { d = JSON.parse(txt); } catch (e) {}
    if (!j.result || j.result.isError) return show('✗ ' + (txt || ('HTTP ' + r.status)), false);
    await chrome.storage.local.set({ ws: d.name || s }); show('✓ ' + T('متصل بـ ', 'Connected to ') + (d.name || s), true);
  } catch (e) { show('✗ ' + T('تعذّر الاتصال بالمنصة: ', 'Could not reach the platform: ') + (e.name === 'AbortError' ? T('انتهت المهلة', 'timeout') : e.message), false); }
});
