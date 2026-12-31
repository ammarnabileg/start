/* تحديث الإضافة بضغطة: ينزّل ملفها من ungiz.com ويضعه في مجلدها ثم يعيد تشغيلها. يختار المستخدم المجلد مرة واحدة ويحفظ المتصفح الإذن.
   لا يُكتب شيء قبل اكتمال التنزيل وفحصه والتأكد أن المجلد هو الذي يقرأ منه المتصفح. */
(function () {
  const AR = (navigator.language || '').toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, $ = i => document.getElementById(i), DEF = 'https://ungiz.com', now = chrome.runtime.getManifest().version, DIR = 'ungiz-extension/';
  document.documentElement.lang = AR ? 'ar' : 'en'; document.documentElement.dir = AR ? 'rtl' : 'ltr';
  const newer = (a, b) => { const x = String(a).split('.').map(Number), y = String(b).split('.').map(Number); for (let i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); return false; };
  const say = (t, bad) => { $('s').textContent = t; $('s').className = bad ? 'bad' : ''; }, no = t => Object.assign(Error(t), { u: 1 });
  const btn = (t, f, pri) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = t; if (pri) b.className = 'pri'; b.onclick = f; $('b').append(b); return b; };
  const base = () => new Promise(r => chrome.storage.local.get('server', v => { const s = String(v.server || DEF).replace(/\/+$/, ''); r(/^https?:\/\/(www\.)?shohad\.com/i.test(s) || !(/^https:\/\//i.test(s) || /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/.test(s)) ? DEF : s); }));
  /* حفظ مرجع المجلد (المتصفح يحتفظ به في قاعدة الإضافة على الجهاز) */
  const idb = (m, f) => new Promise((r, j) => { const q = indexedDB.open('ungiz-up', 1); q.onupgradeneeded = () => q.result.createObjectStore('h'); q.onerror = () => j(q.error); q.onsuccess = () => { let o; try { o = f(q.result.transaction('h', m).objectStore('h')); } catch (e) { return j(e); } o.onsuccess = () => r(o.result); o.onerror = () => j(o.error); }; });

  async function pack() {
    const r = await fetch(await base() + '/assets/ungiz-extension.zip', { cache: 'no-store' }); if (!r.ok) throw no(T('تعذّر تنزيل التحديث. حاول بعد قليل.', 'Could not download the update. Try again shortly.'));
    const buf = await r.arrayBuffer(), v = new DataView(buf), td = new TextDecoder(), F = {}; let e = buf.byteLength - 22; while (e >= 0 && v.getUint32(e, true) !== 0x06054b50) e--;
    const bad = no(T('ملف التحديث غير مكتمل. حاول مرة أخرى.', 'The update file is incomplete. Try again.')); if (e < 0 || buf.byteLength > 8e6) throw bad;
    let at = v.getUint32(e + 16, true);
    for (let n = v.getUint16(e + 10, true); n--;) {
      if (v.getUint32(at, true) !== 0x02014b50) throw bad; const m = v.getUint16(at + 10, true), z = v.getUint32(at + 20, true), u = v.getUint32(at + 24, true), l = v.getUint16(at + 28, true), o = v.getUint32(at + 42, true), nm = td.decode(new Uint8Array(buf, at + 46, l)); at += 46 + l + v.getUint16(at + 30, true) + v.getUint16(at + 32, true);
      if (nm.endsWith('/')) continue; const k = nm.startsWith(DIR) ? nm.slice(DIR.length) : ''; if (!/^(icons\/)?[a-z0-9][a-z0-9_-]*\.(js|json|html|css|png)$/i.test(k)) throw bad;
      const d = new Uint8Array(buf, o + 30 + v.getUint16(o + 26, true) + v.getUint16(o + 28, true), z), x = m === 0 ? d.slice() : new Uint8Array(await new Response(new Blob([d]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer()); if (x.byteLength !== u) throw bad; F[k] = x;
    }
    let mf; try { mf = JSON.parse(td.decode(F['manifest.json'])); } catch (x) { throw bad; } if (mf.name !== chrome.runtime.getManifest().name || !F['background.js'] || !/^\d+\.\d+\.\d+$/.test(mf.version)) throw bad; return { F, v: mf.version };
  }
  async function write(dir, k, data) { const p = k.split('/'); let d = dir; while (p.length > 1) d = await d.getDirectoryHandle(p.shift(), { create: true }); const w = await (await d.getFileHandle(p[0], { create: true })).createWritable(); await w.write(data); await w.close(); }
  /** هل هذا هو المجلد الذي حمّل المتصفح الإضافة منه؟ نكتب علامة ونقرؤها من الإضافة نفسها */
  async function mine(dir) {
    try { const m = JSON.parse(await (await (await dir.getFileHandle('manifest.json')).getFile()).text()); if (m.name !== chrome.runtime.getManifest().name) return false; } catch (e) { return false; }
    const c = 'c' + Math.random().toString(36).slice(2); await write(dir, 'update-check.txt', c); try { return (await (await fetch(chrome.runtime.getURL('update-check.txt'), { cache: 'no-store' })).text()).trim() === c; } catch (e) { return false; }
  }
  async function run(pick) {
    const bs = [...$('b').children]; bs.forEach(b => { b.disabled = true; });
    try {
      const { apWaCtl: c } = await chrome.storage.local.get('apWaCtl'); if (c && c.status === 'run') throw no(T('حملة واتساب تعمل الآن. أوقفها أو انتظر انتهاءها ثم حدّث.', 'A WhatsApp campaign is running. Pause it or let it finish, then update.'));
      let dir = pick ? null : await idb('readonly', s => s.get('dir')).catch(() => null);
      if (dir) { if (await dir.requestPermission({ mode: 'readwrite' }) !== 'granted') throw no(T('لم يُسمح بالكتابة في المجلد.', 'Writing to the folder was not allowed.')); } else dir = await window.showDirectoryPicker({ id: 'ungiz', mode: 'readwrite' });
      say(T('جارٍ التنزيل…', 'Downloading…')); const k = await pack(); if (!newer(k.v, now)) { say(T('لديك أحدث إصدار.', 'You have the latest version.')); return; }
      if (!await mine(dir)) { await idb('readwrite', s => s.delete('dir')).catch(() => {}); draw(true); throw no(T('ليس هذا مجلد الإضافة الذي يستخدمه المتصفح. اختر المجلد الذي حمّلتها منه.', 'This is not the folder your browser loads the extension from. Choose that folder.')); }
      await idb('readwrite', s => s.put(dir, 'dir')).catch(() => {});
      say(T('جارٍ التحديث…', 'Updating…')); const names = Object.keys(k.F).filter(x => x !== 'manifest.json'); for (const n of names) await write(dir, n, k.F[n]); await write(dir, 'manifest.json', k.F['manifest.json']);
      await chrome.storage.local.set({ apUpd: k.v }); chrome.runtime.reload();
    } catch (e) { say(e.name === 'AbortError' ? '' : e.u ? e.message : T('لم يكتمل التحديث. حاول مرة أخرى.', 'The update did not finish. Try again.'), !!e.message); } finally { [...$('b').children].forEach(b => { b.disabled = false; }); }
  }
  async function draw(ask) {
    $('b').textContent = ''; const has = !ask && await idb('readonly', s => s.get('dir')).catch(() => null), b = await base();
    $('h').textContent = T('تحديث الإضافة', 'Update the extension');
    if (!window.showDirectoryPicker) $('p').textContent = T('متصفحك لا يدعم التحديث بضغطة. نزّل الملف وضع محتواه مكان القديم.', 'Your browser does not support one-click updates. Download the file and replace the old contents.');
    else { $('p').textContent = has ? T('سينزّل الإصدار الجديد ويُعاد تشغيل الإضافة. يبقى مفتاح الربط وقوائمك كما هي.', 'The new version is downloaded and the extension restarts. Your key and lists stay as they are.') : T('اختر مجلد الإضافة الذي حمّلتها منه، مرة واحدة فقط. بعدها يصبح التحديث بضغطة. يبقى مفتاح الربط وقوائمك كما هي.', 'Choose the folder you loaded the extension from, just once. After that, updating takes one click. Your key and lists stay as they are.'); btn(has ? T('تحديث الآن', 'Update now') : T('اختيار المجلد والتحديث', 'Choose folder and update'), () => run(!has), 1); if (has) btn(T('اختيار مجلد آخر', 'Choose another folder'), () => run(true)); }
    $('f').innerHTML = ''; const a = document.createElement('a'); a.href = b + '/index.php?p=connect_ai#ext'; a.target = '_blank'; a.rel = 'noopener'; a.textContent = T('التحديث يدويًا', 'Update manually'); $('f').append(a, ' · ' + T('إصدارك: ', 'Your version: ') + now);
  }
  if (/[?&]ok=1/.test(location.search)) { $('h').textContent = T('حُدّثت الإضافة إلى ', 'Updated to ') + now; $('p').textContent = T('أعد تحميل صفحات واتساب ولينكدإن المفتوحة ليعمل فيها الإصدار الجديد.', 'Reload your open WhatsApp and LinkedIn pages to use the new version there.'); btn(T('إعادة تحميل واتساب', 'Reload WhatsApp'), async () => { const l = await chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }); for (const t of l) await chrome.tabs.reload(t.id); say(l.length ? T('أُعيد التحميل.', 'Reloaded.') : T('لا توجد صفحة واتساب مفتوحة.', 'No WhatsApp page is open.')); }, 1); } else draw();
})();
