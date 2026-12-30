// الصفحات التي يمنع كروم الإضافات فيها (ملفات PDF وصفحات المتصفح): تُفتح البطاقة في تبويب مستقل
chrome.storage.session.get('apText', v => { const d = (v || {}).apText; if (!d) return; chrome.storage.session.remove('apText'); window.__ungizText(d.k, d.t); });
