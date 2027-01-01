/* تحديث الإضافة في خطوتين: تنزيل الإصدار من ungiz.com، ثم وضعه في مجلد الإضافة بسحبه أو اختياره. الملف نفسه يعمل داخل الإضافة وفي صفحة الموقع (assets/ext-up.js نسخة منه).
   لا يُكتب شيء قبل اكتمال التنزيل وفحصه والتأكد أن المجلد مجلد الإضافة. */
(function () {
  const IN = !!(window.chrome && chrome.runtime && chrome.runtime.getManifest), NAME = 'ungiz.com'; if (!document.getElementById('h')) return;
  const AR = (IN ? navigator.language || '' : document.documentElement.lang).toLowerCase().startsWith('ar'), T = (a, e) => AR ? a : e, $ = i => document.getElementById(i), DEF = 'https://ungiz.com', ver = () => IN ? chrome.runtime.getManifest().version : document.documentElement.dataset.ungizExt || '', DIR = 'ungiz-extension/';
  if (IN) document.documentElement.lang = AR ? 'ar' : 'en'; if (IN) document.documentElement.dir = AR ? 'rtl' : 'ltr';
  const newer = (a, b) => { const x = String(a).split('.').map(Number), y = String(b).split('.').map(Number); for (let i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); return false; };
  const say = (t, bad) => { $('s').textContent = t; $('s').className = bad ? 'bad' : ''; }, no = t => Object.assign(Error(t), { u: 1 });
  const btn = (t, f, pri) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = t; if (pri) b.className = 'pri'; b.onclick = f; $('b').append(b); return b; };
  const base = () => !IN ? Promise.resolve(location.origin) : new Promise(r => chrome.storage.local.get('server', v => { const s = String(v.server || DEF).replace(/\/+$/, ''); r(/^https?:\/\/(www\.)?shohad\.com/i.test(s) || !(/^https:\/\//i.test(s) || /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/.test(s)) ? DEF : s); }));
  /* حفظ مرجع المجلد (المتصفح يحتفظ به في قاعدة الإضافة على الجهاز) */
  const idb = (m, f) => new Promise((r, j) => { const q = indexedDB.open('ungiz-up', 1); q.onupgradeneeded = () => q.result.createObjectStore('h'); q.onerror = () => j(q.error); q.onsuccess = () => { let o; try { o = f(q.result.transaction('h', m).objectStore('h')); } catch (e) { return j(e); } o.onsuccess = () => r(o.result); o.onerror = () => j(o.error); }; });

  async function pack() {
    const r = await fetch(await base() + '/assets/ungiz-extension.zip', { cache: 'no-store' }); if (!r.ok) throw no(T('تعذّر تنزيل التحديث. حاول بعد قليل.', 'Could not download the update. Try again shortly.'));
    const size = +r.headers.get('content-length') || 0, rd = r.body.getReader(), got = []; let n0 = 0; for (;;) { const { done, value } = await rd.read(); if (done) break; got.push(value); n0 += value.length; if (n0 > 8e6) break; bar(size ? Math.min(99, Math.round(n0 / size * 100)) : 60); }
    const buf = await new Blob(got).arrayBuffer(), v = new DataView(buf), td = new TextDecoder(), F = {}; let e = buf.byteLength - 22; while (e >= 0 && v.getUint32(e, true) !== 0x06054b50) e--;
    const bad = no(T('ملف التحديث غير مكتمل. حاول مرة أخرى.', 'The update file is incomplete. Try again.')); if (e < 0 || buf.byteLength > 8e6) throw bad;
    let at = v.getUint32(e + 16, true);
    for (let n = v.getUint16(e + 10, true); n--;) {
      if (v.getUint32(at, true) !== 0x02014b50) throw bad; const m = v.getUint16(at + 10, true), z = v.getUint32(at + 20, true), u = v.getUint32(at + 24, true), l = v.getUint16(at + 28, true), o = v.getUint32(at + 42, true), nm = td.decode(new Uint8Array(buf, at + 46, l)); at += 46 + l + v.getUint16(at + 30, true) + v.getUint16(at + 32, true);
      if (nm.endsWith('/')) continue; const k = nm.startsWith(DIR) ? nm.slice(DIR.length) : ''; if (!/^(icons\/)?[a-z0-9][a-z0-9_-]*\.(js|json|html|css|png)$/i.test(k)) throw bad;
      const d = new Uint8Array(buf, o + 30 + v.getUint16(o + 26, true) + v.getUint16(o + 28, true), z), x = m === 0 ? d.slice() : new Uint8Array(await new Response(new Blob([d]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).arrayBuffer()); if (x.byteLength !== u) throw bad; F[k] = x;
    }
    let mf; try { mf = JSON.parse(td.decode(F['manifest.json'])); } catch (x) { throw bad; } if (mf.name !== (IN ? chrome.runtime.getManifest().name : mf.name) || !F['background.js'] || !/^\d+\.\d+\.\d+$/.test(mf.version)) throw bad; return { F, v: mf.version };
  }
  async function write(dir, k, data) { const p = k.split('/'); let d = dir; while (p.length > 1) d = await d.getDirectoryHandle(p.shift(), { create: true }); const w = await (await d.getFileHandle(p[0], { create: true })).createWritable(); await w.write(data); await w.close(); }
  /** مجلد إضافتنا؟ داخل الإضافة نكتب علامة ونقرؤها منها، فنتأكد أنه المجلد الذي حمّلها المتصفح منه */
  async function mine(dir) {
    try { const m = JSON.parse(await (await (await dir.getFileHandle('manifest.json')).getFile()).text()); if (m.name !== (IN ? chrome.runtime.getManifest().name : mfName)) return false; } catch (e) { return false; }
    if (!IN) return true; const c = 'c' + Math.random().toString(36).slice(2); await write(dir, 'update-check.txt', c); try { return (await (await fetch(chrome.runtime.getURL('update-check.txt'), { cache: 'no-store' })).text()).trim() === c; } catch (e) { return false; }
  }
  /** سحب المجلد الأب خطأ شائع بعد فك الضغط: نقبله إن كان مجلد الإضافة بداخله مباشرة */
  async function find(dir) { if (await mine(dir)) return dir; try { const d = await dir.getDirectoryHandle('ungiz-extension'); if (await mine(d)) return d; } catch (e) {} return null; }
  let K = null, mfName = NAME, busy = false, wait = null, saved = null;
  const bar = n => { const b = $('bar'); b.hidden = false; b.setAttribute('aria-valuenow', n); b.firstElementChild.style.width = n + '%'; };
  const lock = on => { busy = on; $('dl').disabled = on; $('dz').disabled = on || !K; if ($('go')) $('go').disabled = on; };
  async function down() {
    if (busy) return false; lock(true); say('');
    try { bar(4); const k = await pack(); bar(100); mfName = JSON.parse(new TextDecoder().decode(k.F['manifest.json'])).name;
      if (ver() && !newer(k.v, ver())) { $('bar').hidden = true; $('t1').textContent = T('لديك أحدث إصدار', 'You have the latest version'); $('dl').textContent = T('تحقق مرة أخرى', 'Check again'); $('dl').className = ''; $('s2').hidden = true; if ($('go')) $('go').hidden = true; $('p').textContent = T('لا يلزمك شيء الآن.', 'Nothing to do right now.'); return false; }
      $('s2').hidden = false;
      K = k; $('s1').classList.add('ok'); $('t1').textContent = T('الإصدار ' + k.v + ' جاهز', 'Version ' + k.v + ' is ready'); $('dl').hidden = true; $('s2').classList.remove('off'); return true;
    } catch (e) { $('bar').hidden = true; say(e.u ? e.message : T('تعذّر التنزيل. تحقق من الإنترنت ثم حاول مرة أخرى.', 'The download failed. Check your connection and try again.'), true); return false; } finally { lock(false); if (K) ($('go') || $('dz')).focus(); }
  }
  async function put(dir) {
    if (busy || !K) return; lock(true); say(''); let wrote = false;
    try {
      if (IN) { const { apWaCtl: c } = await chrome.storage.local.get('apWaCtl'); if (c && c.status === 'run') throw no(T('حملة واتساب تعمل الآن. أوقفها أو انتظر انتهاءها ثم حدّث.', 'A WhatsApp campaign is running. Pause it or let it finish, then update.')); }
      let ok = 'prompt'; try { ok = await dir.requestPermission({ mode: 'readwrite' }); } catch (e) { wait = dir; $('z1').textContent = T('اضغط هنا للسماح بالكتابة في «' + dir.name + '»', 'Click here to allow writing to "' + dir.name + '"'); say(''); return; } // الإفلات لا يكفي أحيانًا لطلب الإذن
      if (ok !== 'granted') throw no(T('لم يُسمح بالكتابة في المجلد. أعد المحاولة ووافق.', 'Writing to the folder was not allowed. Try again and allow it.'));
      const d = await find(dir); if (!d) { if (IN) await idb('readwrite', s => s.delete('dir')).catch(() => {}); throw no(IN ? T('ليس هذا مجلد الإضافة الذي يستخدمه المتصفح. اضغط «أين المجلد؟» لتعرف مكانه.', 'This is not the folder your browser uses. Press "Where is the folder?" to find it.') : T('ليس هذا مجلد الإضافة. اختر المجلد الذي بداخله manifest.json.', 'This is not the extension folder. Choose the one that contains manifest.json.')); }
      if (IN) await idb('readwrite', s => s.put(d, 'dir')).catch(() => {});
      wrote = true; const names = Object.keys(K.F).filter(x => x !== 'manifest.json'); let n = 0; for (const x of names) { await write(d, x, K.F[x]); $('z1').textContent = T('جارٍ الرفع… ', 'Uploading… ') + Math.round(++n / (names.length + 1) * 100) + '%'; } await write(d, 'manifest.json', K.F['manifest.json']);
      $('s2').classList.add('ok'); $('z1').textContent = T('اكتمل الرفع', 'Upload complete'); $('z2').textContent = '';
      if (IN) { await chrome.storage.local.set({ apUpd: K.v }); return chrome.runtime.reload(); }
      $('s3').hidden = false; $('s3').focus(); say('');
    } catch (e) { $('z1').textContent = Z1; say(e.u ? e.message : wrote ? T('لم يكتمل الرفع. أعد المحاولة بالمجلد نفسه.', 'The upload did not finish. Try again with the same folder.') : T('تعذّر فتح المجلد. حاول مرة أخرى.', 'Could not open the folder. Try again.'), true); } finally { lock(false); if ($('s2').classList.contains('ok')) $('dz').disabled = true; }
  }
  const Z1 = T('اسحب مجلد الإضافة وأفلته هنا', 'Drag the extension folder and drop it here');
  async function pick() { if (busy || !K) return; if (wait) { const w = wait; wait = null; return put(w); } say(T('فُتحت نافذة اختيار المجلد. إن لم تظهر فابحث عنها خلف المتصفح.', 'The folder dialog is open. If you cannot see it, look behind the browser.')); try { put(await window.showDirectoryPicker({ id: 'ungiz', mode: 'readwrite' })); } catch (e) { say(e.name === 'AbortError' ? T('لم يكتمل اختيار المجلد. اختره ثم وافق على طلب Chrome، أو اسحبه إلى المربع.', 'No folder was chosen. Choose it and accept the Chrome prompt, or drag it into the box.') : T('تعذّر فتح المجلد. حاول مرة أخرى.', 'Could not open the folder. Try again.') + ' (' + e.name + ')', true); } }
  async function draw() {
    const can = !!window.showDirectoryPicker, E = (t, o, ...c) => { const x = Object.assign(document.createElement(t), o); x.append(...c); return x; }; saved = IN ? await idb('readonly', s => s.get('dir')).catch(() => null) : null;
    $('h').textContent = T('تحديث الإضافة', 'Update the extension'); $('p').textContent = can ? T('خطوتان فقط. يبقى مفتاح الربط وقوائمك كما هي.', 'Two steps only. Your key and lists stay as they are.') : T('متصفحك لا يدعم التحديث من هذه الصفحة. نزّل الملف وضع محتواه مكان القديم.', 'Your browser cannot update from this page. Download the file and replace the old contents.');
    $('b').textContent = ''; const b = await base();
    if (can) {
      const num = (n, t, id) => E('div', { className: 'up-t' }, E('i', { textContent: n }), E('b', { id, textContent: t }));
      const br = E('div', { id: 'bar', className: 'up-bar', hidden: true }, E('span', {})); br.setAttribute('role', 'progressbar'); br.setAttribute('aria-label', T('التنزيل', 'Download')); br.setAttribute('aria-valuemin', 0); br.setAttribute('aria-valuemax', 100);
      const dl = E('button', { type: 'button', id: 'dl', className: 'pri', textContent: T('تنزيل من ungiz.com', 'Download from ungiz.com'), onclick: down }), dz = E('button', { type: 'button', id: 'dz', className: 'up-dz', disabled: true, onclick: pick }, E('b', { id: 'z1', textContent: Z1 }), E('span', { id: 'z2', textContent: T('أو اضغط لاختياره. تظهر المجلدات دون ملفاتها في نافذة الاختيار، وهذا طبيعي.', 'Or click to choose it. The dialog lists folders without their files, which is normal.') }));
      $('b').append(E('section', { id: 's1' }, num('1', T('التنزيل', 'Download'), 't1'), br, dl, E('a', { className: 'up-l', href: b + '/assets/ungiz-extension.zip', download: '', textContent: T('رابط تحميل الملف', 'Download the file') })), E('section', { id: 's2', className: 'off' }, num('2', T('الرفع إلى الإضافة', 'Upload to the extension'), 't2'), dz));
      if (saved) { const go = E('button', { type: 'button', id: 'go', className: 'pri', textContent: T('تحديث الآن', 'Update now'), onclick: async () => { const d = saved; if (!K) { let ok = false; try { ok = await d.requestPermission({ mode: 'readwrite' }) === 'granted'; } catch (e) {} if (!ok) return say(T('لم يُسمح بالكتابة في المجلد. أعد المحاولة ووافق.', 'Writing to the folder was not allowed. Try again and allow it.'), true); if (!await down()) return; } go.hidden = true; put(d); } }); $('b').prepend(go); dl.className = ''; $('p').textContent = T('المجلد محفوظ. اضغط «تحديث الآن»، أو نفّذ الخطوتين إن نقلت المجلد.', 'Your folder is saved. Press "Update now", or use the two steps if you moved it.'); }
      if (IN) $('s2').append(E('button', { type: 'button', className: 'up-w', textContent: T('أين المجلد؟', 'Where is the folder?'), onclick: () => { chrome.tabs.create({ url: 'chrome://extensions/?id=' + chrome.runtime.id }); say(T('فُتحت صفحة الإضافة. اضغط المسار بجانب «Loaded from» ليظهر المجلد، ثم اسحبه إلى هنا.', 'The extension page is open. Click the path next to "Loaded from" to show the folder, then drag it here.')); } }));
      else { $('s2').append(E('p', { className: 'up-n', textContent: T('مكان المجلد: افتح chrome://extensions ثم «Details» تحت ungiz.com، واضغط المسار بجانب «Loaded from».', 'To find it: open chrome://extensions, press "Details" under ungiz.com, then click the path next to "Loaded from".') })); const s3 = E('section', { id: 's3', hidden: true, tabIndex: -1 }, num('3', T('إعادة التشغيل', 'Restart'), 't3'), E('p', { className: 'up-n', textContent: T('افتح chrome://extensions واضغط زر إعادة التحميل الدائري على بطاقة ungiz.com. من الإصدار 3.11.0 تتم هذه الخطوة وحدها.', 'Open chrome://extensions and press the round reload button on the ungiz.com card. From version 3.11.0 this happens by itself.') })); $('b').append(s3); }
      const over = e => { if (![...(e.dataTransfer || {}).types || []].includes('Files')) return; e.preventDefault(); e.dataTransfer.dropEffect = K && !busy ? 'copy' : 'none'; dz.classList.toggle('on', !!K && !busy); };
      const zone = IN ? document : $('b'); zone.addEventListener('dragover', over); zone.addEventListener('dragleave', e => { if (!e.relatedTarget || !zone.contains(e.relatedTarget)) dz.classList.remove('on'); });
      zone.addEventListener('drop', async e => { const it = [...e.dataTransfer.items].find(x => x.kind === 'file'); if (!it) return; e.preventDefault(); dz.classList.remove('on'); if (busy) return; if (!K) return say(T('نزّل الإصدار الجديد أولًا.', 'Download the new version first.'), true);
        let h = null; try { h = await it.getAsFileSystemHandle(); } catch (x) {} if (!h || h.kind !== 'directory') return say(T('اسحب المجلد نفسه، لا ملفًا من داخله ولا ملفًا مضغوطًا.', 'Drag the folder itself, not a file inside it or a zip.'), true); wait = null; put(h); });
    }
    if (!$('f')) return; $('f').textContent = ''; const a = E('a', { href: IN ? b + '/index.php?p=connect_ai#ext' : b + '/assets/ungiz-extension.zip', textContent: IN ? T('التحديث يدويًا', 'Update manually') : T('تنزيل الملف المضغوط', 'Download the zip file') }); if (IN) { a.target = '_blank'; a.rel = 'noopener'; } $('f').append(a); const vn = E('span', {}), sv = () => { vn.textContent = ver() ? ' · ' + T('إصدارك: ', 'Your version: ') + ver() : ''; }; $('f').append(vn); sv(); if (!IN) addEventListener('ungiz-ext', sv);
  }
  /** عند فتح الصفحة: ينزل الإصدار وحده، ثم يُرفع وحده إن كان المجلد محفوظًا وإذنه ساريًا. بلا إذن ساري يشترط Chrome ضغطة */
  async function auto() {
    if (!IN || !window.showDirectoryPicker || !await down() || !saved) return;
    let ok = ''; try { ok = await saved.queryPermission({ mode: 'readwrite' }); } catch (e) {}
    if (ok === 'granted') { $('go').hidden = true; return put(saved); }
    $('p').textContent = T('الإصدار جاهز. اضغط «تحديث الآن» ووافق. إن اخترت «السماح في كل زيارة»، يكتمل التحديث التالي وحده.', 'The version is ready. Press "Update now" and allow it. If you choose "Allow on every visit", the next update finishes by itself.');
  }
  if (IN && /[?&]ok=1/.test(location.search)) { $('h').textContent = T('حُدّثت الإضافة إلى ', 'Updated to ') + ver(); $('p').textContent = T('أعد تحميل صفحات واتساب ولينكدإن المفتوحة ليعمل فيها الإصدار الجديد.', 'Reload your open WhatsApp and LinkedIn pages to use the new version there.'); btn(T('إعادة تحميل واتساب', 'Reload WhatsApp'), async () => { const l = await chrome.tabs.query({ url: 'https://web.whatsapp.com/*' }); for (const t of l) await chrome.tabs.reload(t.id); say(l.length ? T('أُعيد التحميل.', 'Reloaded.') : T('لا توجد صفحة واتساب مفتوحة.', 'No WhatsApp page is open.')); }, 1); } else draw().then(auto);
})();
