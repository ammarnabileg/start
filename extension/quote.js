/* صفحة طباعة عرض السعر: تقرأ آخر عرض من الجهاز فقط */
chrome.storage.local.get('apQuote', v => {
  const q = v.apQuote, M = document.getElementById('q'), E = (t, x, c) => { const e = document.createElement(t); if (x != null) e.textContent = x; if (c) e.className = c; return e; }; if (!q) return;
  const T = (a, e) => q.ar ? a : e, n = x => x.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }), d = t => new Date(t).toLocaleDateString('en-GB'); document.documentElement.lang = q.ar ? 'ar' : 'en'; document.documentElement.dir = q.ar ? 'rtl' : 'ltr'; document.title = T('عرض سعر', 'Quote') + (q.cu ? ' ' + q.cu : '');
  const h = E('header'), a = E('div'), b = E('div'); a.append(E('h1', T('عرض سعر', 'Quote')), E('p', q.co)); b.append(E('p', T('التاريخ: ', 'Date: ') + d(q.at))); if (q.dy) b.append(E('p', T('صالح حتى: ', 'Valid until: ') + d(q.at + q.dy * 864e5))); if (q.cu) b.append(E('p', T('العميل: ', 'Customer: ') + q.cu)); h.append(a, b);
  const t = E('table'), r = (x, k) => { const w = E('tr'); x.forEach((y, i) => w.append(E(k, y, i ? 'n' : ''))); return w; }, th = E('thead'), tb = E('tbody'); th.append(r([T('البند', 'Item'), T('الكمية', 'Qty'), T('السعر', 'Price'), T('المجموع', 'Amount')], 'th')); q.it.forEach(x => tb.append(r([x[0], x[1].toLocaleString('en-US'), n(x[2]), n(x[1] * x[2])], 'td'))); t.append(th, tb);
  const l = E('dl'); [[T('المجموع', 'Subtotal'), n(q.s)], ...(q.v ? [[T('الضريبة ', 'VAT ') + q.vp + '%', n(q.v)]] : []), [T('الإجمالي', 'Total'), n(q.s + q.v) + ' ' + q.c, 't']].forEach(x => l.append(E('dt', x[0], x[2]), E('dd', x[1], x[2])));
  const p = E('button', T('طباعة أو حفظ PDF', 'Print or save as PDF')); p.onclick = () => print(); M.append(h, t, l, p);
});
