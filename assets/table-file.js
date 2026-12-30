/* قراءة جدول من ملف CSV أو Excel في المتصفح: tableFile(file, {csrf, xlsx, xls}) → [{name, rows}] والصفوف نصوص مقصوصة */
window.tableFile = function (f, o) {
  function clean(l) { return l.map(function (x) { return { name: x.name, rows: x.rows.map(function (r) { return r.map(function (v) { return v == null ? '' : (typeof v === 'number' && Number.isInteger(v) ? v.toFixed(0) : String(v)).trim(); }); }).filter(function (r) { return r.join(''); }) }; }); }
  function csv(t) {
    t = t.replace(/^\ufeff/, ''); var h = t.split('\n')[0], sep = [',', ';', '\t'].sort(function (a, b) { return h.split(b).length - h.split(a).length; })[0], out = [], row = [], cell = '', q = false;
    for (var i = 0; i < t.length; i++) { var c = t[i];
      if (q) { if (c !== '"') cell += c; else if (t[i + 1] === '"') { cell += '"'; i++; } else q = false; }
      else if (c === '"') q = true; else if (c === sep) { row.push(cell); cell = ''; }
      else if (c === '\n' || c === '\r') { if (c === '\r' && t[i + 1] === '\n') i++; row.push(cell); cell = ''; out.push(row); row = []; } else cell += c; }
    row.push(cell); out.push(row); return out;
  }
  function said(m) { var e = new Error('server'); e.said = m; return e; }
  if (/\.xlsx$/i.test(f.name)) { var d = new FormData(); d.append('_csrf', o.csrf); d.append('action', 'parse_xlsx'); d.append('file', f);
    return fetch(o.xlsx, { method: 'POST', body: d, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw said(j.error); return clean(j.sheets || []); }); }
  if (/\.xls$/i.test(f.name)) return (window.XLSX ? Promise.resolve() : new Promise(function (ok, no) { var s = document.createElement('script'); s.src = o.xls; s.onload = ok; s.onerror = no; document.head.appendChild(s); })).then(function () { return f.arrayBuffer(); }).then(function (b) { var w = XLSX.read(new Uint8Array(b), { type: 'array' }); return clean(w.SheetNames.slice(0, 30).map(function (n) { return { name: n, rows: XLSX.utils.sheet_to_json(w.Sheets[n], { header: 1, raw: true, defval: '', blankrows: false }) }; })); });
  if (!/\.(csv|tsv|txt)$/i.test(f.name)) return Promise.reject(new Error('type'));
  // Excel العربي يحفظ CSV بترميز ويندوز
  return f.arrayBuffer().then(function (b) { var u = new Uint8Array(b), t; try { t = new TextDecoder(u[0] === 255 && u[1] === 254 ? 'utf-16le' : 'utf-8', { fatal: true }).decode(u); } catch (e) { t = new TextDecoder('windows-1256').decode(u); } return clean([{ name: f.name, rows: csv(t) }]); });
};
