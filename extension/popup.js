const ar = (navigator.language || '').startsWith('ar'); const T = (a, e) => ar ? a : e; document.dir = ar ? 'rtl' : 'ltr';
hint.innerHTML = T('أنشئ مفتاح ربط من المنصة: «ربط الذكاء الاصطناعي» ← مفتاح جديد بصلاحية «قراءة وتعديل»، ثم الصقه هنا. وبعدها افتح أي حساب على لينكدإن.', 'Create a key in the platform (Connect AI → new key, read & write), paste it here, then open any LinkedIn profile.');
lk.textContent = T('مفتاح الربط', 'Connection key'); ls.textContent = T('عنوان المنصة', 'Platform URL'); save.textContent = T('حفظ واختبار', 'Save & test');
chrome.storage.local.get(['token', 'server'], v => { token.value = v.token || ''; server.value = v.server || 'https://shohad.com'; });
save.onclick = () => { const t = token.value.trim(), s = (server.value.trim() || 'https://shohad.com').replace(/\/+$/, '');
  chrome.storage.local.set({ token: t, server: s }, () => { st.textContent = T('جارٍ الاختبار…', 'Testing…'); st.className = '';
    chrome.runtime.sendMessage({ tool: 'get_settings', args: {} }, r => { if (r && !r.error) { st.textContent = '✓ ' + T('متصل بـ ', 'Connected to ') + ((r.data && (r.data.name || r.data.workspace)) || s); st.className = 'ok'; } else { st.textContent = '✗ ' + ((r && r.error) || 'Error'); st.className = 'bad'; } }); }); };
