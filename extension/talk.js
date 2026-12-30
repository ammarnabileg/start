// أدوات المحادثة المشتركة (واتساب وMessenger وإنستجرام وGmail): العميل ومرحلته وعرضه، وردود جاهزة، وملفات، ومهمة، وحفظ المحادثة
(function () {
  if (window.__ungizTalk) return;
  // o: ask, toast, set, open, T, L, esc, err, insert(text), read() => { key, name, phone, email, thread, group }
  window.__ungizTalk = o => {
    const { ask, toast, set, T, L, esc } = o; let lead = null, conv = null, reps = null, hits = [];
    const mapGet = k => new Promise(r => chrome.storage.local.get('apLeadMap', v => r(((v || {}).apLeadMap || {})[k] || 0)));
    const mapPut = (k, id) => new Promise(r => chrome.storage.local.get('apLeadMap', v => { const m = (v || {}).apLeadMap || {}; delete m[k]; m[k] = id; const ks = Object.keys(m); while (ks.length > 400) delete m[ks.shift()]; chrome.storage.local.set({ apLeadMap: m }, r); }));
    const keyOf = c => String(c.key || '').replace(/#.*$/, '');
    async function find(c) { conv = c; lead = null; reps = null; if (c.group) return { data: { lead: null } }; const id = await mapGet(keyOf(c)); let r = await ask('ext_lead', id ? { lead_id: id, lang: L } : { phone: c.phone || '', email: c.email || '', name: c.name || '', lang: L }); if (id && !r.error && !r.data.lead) r = await ask('ext_lead', { phone: c.phone || '', email: c.email || '', name: c.name || '', lang: L }); if (!r.error) lead = r.data.lead; return r; }
    const pad = n => String(n).padStart(2, '0'), loc = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    const morrow = () => { const d = new Date(Date.now() + 864e5); d.setHours(10, 0, 0, 0); return loc(d); };
    const row = (k, v) => v ? '<div class="ap-kv"><span>' + k + '</span><b dir="auto">' + v + '</b></div>' : '';
    const money = n => n ? Number(n).toLocaleString('en-US') : '';
    function card() {
      if (!lead) return '';
      const q = lead.quote, late = lead.next_at && new Date(lead.next_at.replace(' ', 'T')) < new Date();
      return '<div class="ap-card ap-lead"><label class="ap-lb">' + T('المرحلة', 'Stage') + '<select data-tk="stage">' + (lead.stages.some(s => s.k === lead.stage_k) ? '' : '<option selected disabled>' + esc(lead.stage) + '</option>') + lead.stages.map(s => '<option value="' + esc(s.k) + '"' + (s.k === lead.stage_k ? ' selected' : '') + '>' + esc(s.n) + '</option>').join('') + '</select></label>' +
        row(T('المتابعة القادمة', 'Next follow-up'), lead.next_at ? '<bdi class="' + (late ? 'ap-late' : '') + '">' + esc(lead.next_at) + '</bdi>' : '<span class="ap-mut">' + T('غير محددة', 'Not set') + '</span>') +
        row(T('آخر عرض', 'Last quote'), q ? esc(q.title) + (q.accepted ? ' · ' + T('قُبل', 'accepted') : q.opens ? ' · ' + T('فُتح ', 'opened ') + q.opens : ' · ' + T('لم يُفتح', 'not opened')) : lead.deals.length ? esc(lead.deals[0].title) + (lead.deals[0].value ? ' · ' + money(lead.deals[0].value) : '') : '<span class="ap-mut">' + T('لا يوجد', 'None') + '</span>') +
        (lead.tasks.length ? row(T('أقرب مهمة', 'Next task'), esc(lead.tasks[0].title)) : '') + '</div>';
    }
    // أزرار الأدوات، وتحتها مكان الأداة المفتوحة
    function tools(c) {
      const b = (k, l) => '<button type="button" class="ap-btn" data-tk="' + k + '" aria-expanded="false">' + l + '</button>';
      return '<div class="ap-tools">' + b('rep', T('ردود جاهزة', 'Quick replies')) + b('file', T('عرض أو ملف', 'Quote or file')) + b('task', T('حوّلها إلى مهمة', 'Make a task')) + (c.group ? '' : b('log', T('احفظ المحادثة', 'Save the chat'))) + '</div><div data-tkbox></div>' + (!lead && !c.group ? picker(c) : '');
    }
    function picker(c) {
      return '<details class="ap-card ap-msg" data-tkpick><summary>' + T('اربط المحادثة بعميل', 'Link this chat to a lead') + '</summary><div class="ap-form"><label>' + T('ابحث في عملائك', 'Search your leads') + '<input type="search" data-tkq maxlength="80" dir="auto" value="' + esc(c.name || '') + '"></label><button type="button" class="ap-btn full" data-tk="find">' + T('بحث', 'Search') + '</button><div data-tkhits class="ap-list"></div>' +
        (c.phone || c.email ? '' : '<h4 class="ap-sec ap-gap">' + T('أو أضفه عميلًا جديدًا', 'Or add as a new lead') + '</h4><label>' + T('الاسم', 'Name') + '<input data-tkn maxlength="120" dir="auto" value="' + esc(c.name || '') + '"></label><label>' + T('رقم الهاتف', 'Phone') + '<input data-tkp type="tel" dir="ltr" maxlength="30" placeholder="+9665XXXXXXXX"></label><label>' + T('الشركة', 'Company') + '<input data-tkc maxlength="160" dir="auto"></label><button type="button" class="ap-btn pri full" data-tk="add">' + T('أضف العميل', 'Add lead') + '</button>') + '</div></details>';
    }
    const first = () => String((lead && lead.name) || (conv && conv.name) || '').trim().split(/\s+/)[0] || '';
    const fill = t => String(t).replace(/[{[]\s*(name|first_name|الاسم|اسم العميل)\s*[}\]]/gi, () => first()).replace(/[{[]\s*(company|الشركة|اسم الشركة)\s*[}\]]/gi, () => (lead && lead.company) || '').replace(/ +([،,.!؟?])/g, '$1');
    const spot = root => root.querySelector('[data-tkbox]');
    function show(root, k, h) { const x = spot(root); x.dataset.k = k; root.querySelectorAll('.ap-tools [data-tk]').forEach(b => b.setAttribute('aria-expanded', String(b.dataset.tk === k))); set(x, h ? '<div class="ap-card ap-form">' + h + '</div>' : ''); return x; }
    const bad = e => '<p class="ap-err">' + esc(o.err(e)) + '</p>', sk = '<div class="ap-sk"></div>';
    const said = () => { const s = String(getSelection() || '').trim(); if (s && !(getSelection().anchorNode && getSelection().anchorNode.parentElement && getSelection().anchorNode.parentElement.closest('#ap-panel'))) return s; const t = ((o.read() || conv || {}).thread || []).filter(m => !m.me).pop(); return t ? t.text : ''; };
    function drawReps(root) { const q = (root.querySelector('[data-tkrq]') || {}).value || '', w = q.trim().toLowerCase(), li = reps.filter(r => !w || (r.k + ' ' + r.t).toLowerCase().includes(w)).slice(0, 30), x = root.querySelector('[data-tkrl]'); set(x, li.length ? li.map(r => '<button type="button" class="ap-li ap-ans" data-tk="use" data-i="' + r.id + '"><span><b dir="auto">' + esc(r.k) + '</b><small dir="auto">' + esc(fill(r.t)) + '</small></span></button>').join('') : '<p class="ap-hint">' + T('لا توجد ردود مطابقة. أضفها من صفحة «الرسائل».', 'No matching replies. Add them on the Inbox page.') + '</p>'); }
    async function files(root) { const x = root.querySelector('[data-tkfl]'); set(x, sk); const r = await ask('ext_files', { q: root.querySelector('[data-tkfq]').value, lang: L }); if (!x.isConnected) return; set(x, r.error ? bad(r.error) : r.data.items.length ? r.data.items.map(f => '<button type="button" class="ap-li" data-tk="link" data-i="' + (+f.id) + '"><span><b dir="auto">' + esc(f.name) + '</b><small>' + esc(f.size) + '</small></span></button>').join('') : '<p class="ap-hint">' + T('لا توجد ملفات مطابقة.', 'No matching files.') + '</p>'); }
    async function open(root, k) {
      const x = spot(root); if (x.dataset.k === k && x.childNodes.length) return show(root, '', '');
      if (k === 'rep') { show(root, k, sk); if (!reps) { const r = await ask('ext_replies', {}); if (x.dataset.k !== k) return; if (r.error) return show(root, k, bad(r.error)); reps = r.data.items; } show(root, k, '<label>' + T('ابحث في الردود', 'Search replies') + '<input type="search" data-tkrq maxlength="60" dir="auto"></label><div class="ap-list" data-tkrl></div>'); drawReps(root); }
      if (k === 'file') { show(root, k, (lead && lead.quote ? '<button type="button" class="ap-btn pri full" data-tk="quote">' + T('أدرج رابط عرض السعر', 'Insert the quote link') + '</button><p class="ap-hint">' + esc(lead.quote.title) + ' · ' + T('ينتهي ', 'expires ') + esc(lead.quote.until) + '</p>' : '<p class="ap-hint">' + (lead ? T('لا يوجد لهذا العميل رابط عرض سعر ساري. أنشئه من صفحة العميل.', 'This lead has no active quote link. Create one from the lead page.') : T('اربط المحادثة بعميل لتظهر عروضه.', 'Link this chat to a lead to see their quotes.')) + '</p>') + '<label>' + T('ملف من المكتبة', 'File from the library') + '<input type="search" data-tkfq maxlength="80" dir="auto"></label><p class="ap-hint">' + T('يُنشأ رابط تنزيل عام للملف، وينتهي بعد 7 أيام.', 'A public download link is created. It expires after 7 days.') + '</p><div class="ap-list" data-tkfl></div>'); files(root); }
      if (k === 'task') show(root, k, '<label>' + T('المهمة', 'Task') + '<textarea rows="2" maxlength="250" dir="auto" data-tkt>' + esc(said().replace(/\s+/g, ' ').slice(0, 250)) + '</textarea></label><label>' + T('الموعد', 'Due') + '<input type="datetime-local" data-tkd value="' + morrow() + '"></label><button type="button" class="ap-btn pri full" data-tk="tsave">' + T('أضف المهمة', 'Add task') + '</button>');
      if (k === 'log') { if (!lead) { const p = root.querySelector('[data-tkpick]'); if (p) { p.open = true; p.scrollIntoView({ block: 'nearest' }); } return toast(T('اربط المحادثة بعميل أولًا.', 'Link this chat to a lead first.'), 1); }
        const c = o.read() || conv, nm = c.name || lead.name; let t = (c.thread || []).map(m => (m.me ? T('أنا', 'Me') : nm) + ': ' + m.text).join('\n'); if (t.length > 1900) t = '…' + t.slice(-1900);
        show(root, k, '<label>' + T('راجع النص قبل حفظه', 'Review the text before saving') + '<textarea rows="7" maxlength="2000" dir="auto" data-tkl>' + esc(t) + '</textarea></label><p class="ap-hint">' + T('يُحفظ في سجل العميل، ويراه من يحق له رؤية هذا العميل.', 'Saved to the lead history, visible to anyone who can see this lead.') + '</p><button type="button" class="ap-btn pri full" data-tk="lsave">' + T('احفظ في سجل العميل', 'Save to lead history') + '</button>'); }
    }
    /* يعيد true إن كانت الضغطة لأداة من هنا */
    function click(e, root, again) {
      const b = e.target.closest('button[data-tk]'); if (!b) return false; const k = b.dataset.tk, busy = p => { b.disabled = true; return p.then(r => { b.disabled = false; if (r.error) { toast(o.err(r.error), 1); return null; } return r; }); };
      if (['rep', 'file', 'task', 'log'].includes(k)) open(root, k);
      else if (k === 'use') { const r = reps.find(x => String(x.id) === b.dataset.i); if (r) o.insert(fill(r.t)); }
      else if (k === 'quote') o.insert(lead.quote.url);
      else if (k === 'link') busy(ask('ext_file_link', { id: +b.dataset.i, lang: L })).then(r => { if (r) o.insert(r.data.url); });
      else if (k === 'tsave') { const t = root.querySelector('[data-tkt]').value.trim(), d = root.querySelector('[data-tkd]').value; if (!t || !d) return toast(T('اكتب المهمة وحدد موعدها.', 'Write the task and pick a time.'), 1), true; busy(ask('ext_task_add', { title: t, due: d, lead_id: lead ? lead.id : 0, lang: L })).then(r => { if (r) { show(root, '', ''); toast(T('أُضيفت المهمة', 'Task added')); } }); }
      else if (k === 'lsave') { const t = root.querySelector('[data-tkl]').value.trim(); if (!t) return true; busy(ask('crm_log_activity', { lead_id: lead.id, kind: 'note', body: t })).then(r => { if (r) { show(root, '', ''); toast(T('حُفظت في سجل العميل', 'Saved to the lead history')); } }); }
      else if (k === 'find') { const x = root.querySelector('[data-tkhits]'); set(x, sk); busy(ask('crm_list_leads', { q: root.querySelector('[data-tkq]').value.trim(), limit: 8 })).then(r => { if (!r || !x.isConnected) return set(x, ''); hits = Array.isArray(r.data) ? r.data : []; set(x, hits.length ? hits.map(l => '<button type="button" class="ap-li" data-tk="pick" data-i="' + (+l.id) + '"><span><b dir="auto">' + esc(l.name || l.company) + '</b><small dir="auto">' + esc([l.company, l.phone].filter(Boolean).join(' · ')) + '</small></span></button>').join('') : '<p class="ap-hint">' + T('لا يوجد عميل بهذا الاسم.', 'No lead with this name.') + '</p>'); }); }
      else if (k === 'pick') mapPut(keyOf(conv), +b.dataset.i).then(() => { toast(T('رُبطت المحادثة بالعميل', 'Chat linked to the lead')); again(); });
      else if (k === 'add') { const v = s => root.querySelector(s).value.trim(), a = { name: v('[data-tkn]'), phone: v('[data-tkp]'), company: v('[data-tkc]') }; if (!a.phone && !a.company) return toast(T('اكتب رقم الهاتف أو اسم الشركة.', 'Enter a phone number or a company.'), 1), true; busy(ask('crm_add_lead', a)).then(r => { if (r) mapPut(keyOf(conv), +r.data.id).then(() => { toast(T('أُضيف إلى عملائك', 'Added to your leads')); again(); }); }); }
      return true;
    }
    let tm = 0;
    function input(e, root) { if (e.target.matches('[data-tkrq]')) drawReps(root); else if (e.target.matches('[data-tkfq]')) { clearTimeout(tm); tm = setTimeout(() => files(root), 350); } }
    function change(e) {
      if (!e.target.matches('select[data-tk=stage]')) return; const s = e.target, v = s.value, was = lead.stage_k, id = lead.id; s.disabled = true;
      ask('crm_move_stage', { lead_id: id, stage: v }).then(r => { s.disabled = false; if (r.error) { s.value = was; return toast(o.err(r.error), 1); } if (lead && lead.id === id) lead.stage_k = v; toast(T('تغيّرت المرحلة', 'Stage changed')); });
    }
    return { find, card, tools, click, input, change, lead: () => lead };
  };
})();
