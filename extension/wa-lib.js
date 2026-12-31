// أداة إرسال واتساب: قراءة الجداول وكتابتها ودمج المتغيرات. بلا مكتبات خارجية وبلا أي طلب شبكة
(function () {
  const td = new TextDecoder(), te = new TextEncoder();
  /* ---- CSV ---- */
  function text(buf) {
    const b = new Uint8Array(buf); if (b[0] === 255 && b[1] === 254) return new TextDecoder('utf-16le').decode(b); if (b[0] === 254 && b[1] === 255) return new TextDecoder('utf-16be').decode(b);
    try { return new TextDecoder('utf-8', { fatal: true }).decode(b); } catch (e) { return new TextDecoder('windows-1256').decode(b); }
  }
  function csv(s) {
    s = s.replace(/^\uFEFF/, ''); const l1 = s.split(/\r?\n/, 1)[0], sep = [',', ';', '\t'].sort((a, b) => l1.split(b).length - l1.split(a).length)[0], out = []; let row = [], c = '', q = false;
    for (let i = 0; i < s.length; i++) { const ch = s[i];
      if (q) { if (ch === '"') { if (s[i + 1] === '"') { c += '"'; i++; } else q = false; } else c += ch; }
      else if (ch === '"' && !c.trim()) { q = true; c = ''; } else if (ch === sep) { row.push(c); c = ''; } else if (ch === '\n' || ch === '\r') { if (ch === '\r' && s[i + 1] === '\n') i++; row.push(c); out.push(row); row = []; c = ''; } else c += ch; }
    if (c || row.length) { row.push(c); out.push(row); } return out;
  }
  /* ---- XLSX: ملف zip فيه XML ---- */
  async function unzip(buf) {
    const v = new DataView(buf), n = buf.byteLength, F = {}; let e = n - 22; while (e >= 0 && v.getUint32(e, true) !== 0x06054b50) e--; if (e < 0) throw Error('zip');
    let p = v.getUint32(e + 16, true); for (let k = v.getUint16(e + 10, true); k--;) { if (v.getUint32(p, true) !== 0x02014b50) throw Error('zip'); const nl = v.getUint16(p + 28, true), o = v.getUint32(p + 42, true); F[td.decode(new Uint8Array(buf, p + 46, nl))] = { m: v.getUint16(p + 10, true), z: v.getUint32(p + 20, true), u: v.getUint32(p + 24, true), o }; p += 46 + nl + v.getUint16(p + 30, true) + v.getUint16(p + 32, true); }
    return async name => { const f = F[name]; if (!f) return ''; if (f.u > 8e7) throw Error('big'); const st = f.o + 30 + v.getUint16(f.o + 26, true) + v.getUint16(f.o + 28, true), d = new Uint8Array(buf, st, f.z); return f.m === 0 ? td.decode(d) : new Response(new Blob([d]).stream().pipeThrough(new DecompressionStream('deflate-raw'))).text(); };
  }
  const xml = s => new DOMParser().parseFromString(s, 'text/xml'), all = (n, t) => [...n.getElementsByTagNameNS('*', t)];
  const col = r => { let n = 0; for (const c of r.replace(/\d/g, '')) n = n * 26 + c.charCodeAt(0) - 64; return n - 1; };
  const num = s => { const n = Number(s); return s !== '' && Number.isSafeInteger(n) ? String(n) : s; }; // 9.66501234567E11 يعود رقمًا كاملًا
  async function xlsx(buf) {
    const rd = await unzip(buf), sh = all(xml(await rd('xl/workbook.xml')), 'sheet')[0]; if (!sh) throw Error('sheet'); const id = sh.getAttribute('r:id') || sh.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    const rel = all(xml(await rd('xl/_rels/workbook.xml.rels')), 'Relationship').find(r => r.getAttribute('Id') === id), tg = rel ? rel.getAttribute('Target') : 'worksheets/sheet1.xml', path = tg[0] === '/' ? tg.slice(1) : 'xl/' + tg;
    const ss = await rd('xl/sharedStrings.xml'), S = ss ? all(xml(ss), 'si').map(si => all(si, 't').filter(t => t.parentNode.localName !== 'rPh').map(t => t.textContent).join('')) : [];
    return all(xml(await rd(path)), 'row').map(r => { const o = []; all(r, 'c').forEach((c, i) => { const t = c.getAttribute('t'), x = all(c, 'v')[0], raw = x ? x.textContent : ''; o[c.getAttribute('r') ? col(c.getAttribute('r')) : i] = t === 's' ? S[+raw] || '' : t === 'inlineStr' ? all(c, 't').map(y => y.textContent).join('') : t === 'str' ? raw : num(raw); }); return Array.from(o, y => y || ''); });
  }
  async function read(file) {
    if (file.size > 1e7) throw Error('big'); const buf = await file.arrayBuffer(), b = new Uint8Array(buf); if (b[0] === 0xD0 && b[1] === 0xCF) throw Error('xls');
    const r = b[0] === 0x50 && b[1] === 0x4B ? await xlsx(buf) : csv(text(buf)); return r.map(x => x.map(c => String(c).trim())).filter(x => x.some(Boolean));
  }
  /* ---- كتابة XLSX للتقرير: كل خلية نص، فلا يتغير الرقم ولا تعمل أي معادلة ---- */
  const CT = new Uint32Array(256).map((_, i) => { for (let k = 0; k < 8; k++) i = i & 1 ? 0xEDB88320 ^ (i >>> 1) : i >>> 1; return i >>> 0; }), crc = d => { let c = ~0; for (const x of d) c = CT[(c ^ x) & 255] ^ (c >>> 8); return ~c >>> 0; };
  function zip(files) {
    const P = [], C = []; let off = 0, cs = 0; for (const [n, t] of files) { const nb = te.encode(n), d = te.encode(t), h = new DataView(new ArrayBuffer(30)), c = new DataView(new ArrayBuffer(46)), k = crc(d);
      h.setUint32(0, 0x04034b50, true); h.setUint16(4, 20, true); h.setUint16(6, 0x800, true); h.setUint16(12, 33, true); h.setUint32(14, k, true); h.setUint32(18, d.length, true); h.setUint32(22, d.length, true); h.setUint16(26, nb.length, true);
      c.setUint32(0, 0x02014b50, true); c.setUint16(4, 20, true); c.setUint16(6, 20, true); c.setUint16(8, 0x800, true); c.setUint16(14, 33, true); c.setUint32(16, k, true); c.setUint32(20, d.length, true); c.setUint32(24, d.length, true); c.setUint16(28, nb.length, true); c.setUint32(42, off, true);
      P.push(h.buffer, nb, d); C.push(c.buffer, nb); off += 30 + nb.length + d.length; cs += 46 + nb.length; }
    const e = new DataView(new ArrayBuffer(22)); e.setUint32(0, 0x06054b50, true); e.setUint16(8, files.length, true); e.setUint16(10, files.length, true); e.setUint32(12, cs, true); e.setUint32(16, off, true); return new Blob([...P, ...C, e.buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
  }
  const ex = s => String(s == null ? '' : s).replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g, '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function book(rows, rtl) {
    const H = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>', M = 'http://schemas.openxmlformats.org/', R = M + 'officeDocument/2006/relationships';
    return zip([['[Content_Types].xml', H + '<Types xmlns="' + M + 'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>'],
      ['_rels/.rels', H + '<Relationships xmlns="' + M + 'package/2006/relationships"><Relationship Id="rId1" Type="' + R + '/officeDocument" Target="xl/workbook.xml"/></Relationships>'],
      ['xl/workbook.xml', H + '<workbook xmlns="' + M + 'spreadsheetml/2006/main" xmlns:r="' + R + '"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>'],
      ['xl/_rels/workbook.xml.rels', H + '<Relationships xmlns="' + M + 'package/2006/relationships"><Relationship Id="rId1" Type="' + R + '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>'],
      ['xl/worksheets/sheet1.xml', H + '<worksheet xmlns="' + M + 'spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"' + (rtl ? ' rightToLeft="1"' : '') + '/></sheetViews><cols><col min="1" max="6" width="24" customWidth="1"/></cols><sheetData>' + rows.map(r => '<row>' + r.map(c => '<c t="inlineStr"><is><t xml:space="preserve">' + ex(c) + '</t></is></c>').join('') + '</row>').join('') + '</sheetData></worksheet>']]);
  }
  /* ---- المتغيرات: {الاسم} أو {الاسم|عميلنا العزيز} ---- */
  const VAR = /\{([^{}|\n]{1,60})(?:\|([^{}\n]{0,120}))?\}/g, key = s => String(s).trim().toLowerCase();
  function fill(t, vars) { const miss = [], m = {}; Object.keys(vars || {}).forEach(k => { m[key(k)] = vars[k]; }); const out = t.replace(VAR, (x, k, d) => { const v = String(m[key(k)] || '').trim(); if (v) return v; if (d != null && d.trim()) return d.trim(); miss.push(k.trim()); return x; }); return { text: out.trim(), miss }; }
  const digits = s => String(s || '').replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632).replace(/[۰-۹]/g, d => d.charCodeAt(0) - 1776);
  window.ungizWa = { read, csv, book, fill, digits };
})();
