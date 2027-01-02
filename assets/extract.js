/*
 * استخراج النص في المتصفح، من غير ذكاء اصطناعي ومن غير برامج على السيرفر:
 * - PDF: مكتبة PDF.js (Mozilla). الصفحات الممسوحة (صور) بتتقرا بـ OCR.
 * - الصور: Tesseract.js (OCR) بالعربي والإنجليزي.
 * window.extractText(file, onProgress) => Promise<{text, method, pages}>
 */
(function () {
  // المكتبات على خادمنا: لا يُحمَّل أي سكربت من موقع آخر. الإصدارات في app/vendor/versions.json
  var me = document.currentScript, LIB = new URL('vendor/', me && me.src ? me.src : new URL('assets/extract.js', document.baseURI)).href, PDFJS = LIB + 'pdfjs-4.10.38/', TESS = LIB + 'tesseract-7.0.0/';
  var pdfjsP = null, tessP = null, worker = null;

  function loadPdf() {
    if (!pdfjsP) pdfjsP = import(PDFJS + 'pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js'; return m; });
    pdfjsP.catch(function () { pdfjsP = null; }); // انقطاع الشبكة لا يعطّل القراءة حتى تحديث الصفحة
    return pdfjsP;
  }
  function loadTess() {
    if (!tessP) tessP = new Promise(function (ok, bad) { if (window.Tesseract) return ok(window.Tesseract); var s = document.createElement('script'); s.src = TESS + 'tesseract.min.js'; s.onload = function () { ok(window.Tesseract); }; s.onerror = bad; document.head.appendChild(s); });
    return tessP;
  }
  // الفحص نفسه الذي تستعمله المكتبة: تعليمات SIMD أسرع، والمتصفح القديم يأخذ النسخة العادية
  function simd() { try { return WebAssembly.validate(new Uint8Array([0, 97, 115, 109, 1, 0, 0, 0, 1, 5, 1, 96, 0, 1, 123, 3, 2, 1, 0, 10, 10, 1, 8, 0, 65, 0, 253, 15, 253, 98, 11])); } catch (e) { return false; } }
  function ocrWorker(onProgress) {
    if (worker) return worker;
    worker = loadTess().then(function (T) {
      return T.createWorker(['ara', 'eng'], 1, { workerPath: TESS + 'worker.min.js', workerBlobURL: false, corePath: TESS + (simd() ? 'tesseract-core-simd-lstm.wasm.js' : 'tesseract-core-lstm.wasm.js'), langPath: TESS.slice(0, -1), logger: function (m) { if (m.status === 'recognizing text' && onProgress) onProgress(m.progress); } });
    });
    worker.catch(function () { worker = tessP = null; }); // انقطاع الشبكة لا يعطّل القراءة حتى تحديث الصفحة
    return worker;
  }
  // OCR: نسيب السطور اللي Tesseract واثق منها بس (اللوجوهات والرسومات بتطلع حروف عشوائية)
  function ocrText(r) {
    var d = r && r.data || {}, out = [];
    (d.blocks || []).forEach(function (b) { (b.paragraphs || []).forEach(function (p) { (p.lines || []).forEach(function (l) {
      var t = (l.text || '').trim(), letters = (t.match(/[A-Za-z\u0600-\u06ff]/g) || []).length;
      if (l.confidence >= 55 && letters >= 3 && letters >= t.replace(/\s/g, '').length * 0.5) out.push(t);
    }); }); });
    return d.blocks ? out.join('\n') : (d.text || '');
  }
  function clean(t) {
    // NFKC: اشكال الحروف العربية المرسومة (ــ) للحروف العادية
    if (t.normalize) t = t.normalize('NFKC');
    return t.replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/[ \t]+/g, ' ').replace(/ *\n */g, '\n').replace(/\n{3,}/g, '\n\n').trim();
  }
  // صفحة PDF لنص: بنجمع الكلام سطر سطر حسب مكانه، والسطر العربي من اليمين للشمال
  function pageText(content) {
    var lines = [];
    content.items.forEach(function (it) {
      if (!it.str) return;
      var y = Math.round(it.transform[5]), x = it.transform[4], ln = null;
      for (var i = 0; i < lines.length; i++) if (Math.abs(lines[i].y - y) <= 3) { ln = lines[i]; break; }
      if (!ln) { ln = { y: y, items: [] }; lines.push(ln); }
      ln.items.push({ x: x, w: it.width || 0, s: it.str, rtl: it.dir === 'rtl' || /[\u0600-\u06ff]/.test(it.str) });
    });
    lines.sort(function (a, b) { return b.y - a.y; });
    return lines.map(function (ln) {
      var rtl = ln.items.filter(function (i) { return i.rtl; }).length > ln.items.length / 2;
      ln.items.sort(function (a, b) { return rtl ? b.x - a.x : a.x - b.x; });
      var out = '', prev = null;
      ln.items.forEach(function (i) {
        if (prev) { var gap = rtl ? prev.x - (i.x + i.w) : i.x - (prev.x + prev.w); if (gap > 2 && !/\s$/.test(out) && !/^\s/.test(i.s)) out += ' '; }
        out += i.s; prev = i;
      });
      return out;
    }).join('\n');
  }

  window.extractKit = { loadPdf: loadPdf, ocrWorker: ocrWorker, ocrText: ocrText, clean: clean, pageText: pageText }; // للقارئ الكبير (kb-big.js)
  window.extractText = function (file, onProgress) {
    var prog = function (p, label) { if (onProgress) onProgress(Math.max(0, Math.min(1, p)), label || ''); };
    var name = (file.name || '').toLowerCase();
    if (/^image\//.test(file.type) || /\.(png|jpe?g|webp|bmp)$/.test(name)) {
      prog(0, 'ocr');
      return ocrWorker(function (p) { prog(p, 'ocr'); }).then(function (w) { return w.recognize(file, {}, { blocks: true }); })
        .then(function (r) { return { text: clean(ocrText(r)), method: 'ocr', pages: 1 }; });
    }
    if (file.type === 'application/pdf' || /\.pdf$/.test(name)) {
      return Promise.all([loadPdf(), file.arrayBuffer()]).then(function (a) {
        return a[0].getDocument({ data: a[1] }).promise;
      }).then(function (doc) {
        var n = Math.min(doc.numPages, 200), parts = [], ocrPages = 0;
        return (function next(i) {
          if (i > n) return { text: clean(parts.join('\n\n')), method: ocrPages ? (ocrPages === n ? 'ocr' : 'pdfjs+ocr') : 'pdfjs', pages: n };
          return doc.getPage(i).then(function (page) {
            return page.getTextContent().then(function (c) {
              var t = pageText(c);
              prog((i - 1) / n, 'pdf');
              if (t.replace(/\s/g, '').length >= 25 || ocrPages >= 30) { parts.push(t); return next(i + 1); }
              // صفحة ممسوحة: نرسمها ونقراها بـ OCR (حد أقصى 30 صفحة)
              var vp = page.getViewport({ scale: 2 }), cv = document.createElement('canvas');
              cv.width = vp.width; cv.height = vp.height;
              return page.render({ canvasContext: cv.getContext('2d'), viewport: vp }).promise
                .then(function () { return ocrWorker(function (p) { prog((i - 1 + p) / n, 'ocr'); }); })
                .then(function (w) { return w.recognize(cv, {}, { blocks: true }); })
                .then(function (r) { ocrPages++; parts.push(ocrText(r)); return next(i + 1); });
            });
          });
        })(1);
      });
    }
    return Promise.resolve(null);
  };
})();
