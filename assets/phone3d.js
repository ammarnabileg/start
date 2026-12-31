/* هاتف المعاينة يميل مع الماوس أو السحب. لا يعمل مع «تقليل الحركة»، ولا يغيّر محتوى المعاينة */
(function () {
  if (matchMedia('(prefers-reduced-motion:reduce)').matches) return; var root = document.getElementById(document.currentScript.dataset.root) || document, raf = 0, x = 0, y = 0;
  function el(e) { return e.target.closest && e.target.closest('.p3w'); }
  function put(w) { raf = 0; w.style.setProperty('--ry', (x * 26).toFixed(1) + 'deg'); w.style.setProperty('--rx', (-y * 12).toFixed(1) + 'deg'); w.style.setProperty('--gx', (x * 60).toFixed(0) + '%'); }
  root.addEventListener('pointermove', function (e) { var w = el(e); if (!w) return; var r = w.getBoundingClientRect(); x = Math.max(-1, Math.min(1, (e.clientX - r.left) / r.width * 2 - 1)); y = Math.max(-1, Math.min(1, (e.clientY - r.top) / r.height * 2 - 1)); w.classList.add('on'); if (!raf) raf = requestAnimationFrame(function () { put(w); }); }, { passive: true });
  root.addEventListener('pointerout', function (e) { var w = el(e); if (!w || w.contains(e.relatedTarget)) return; w.classList.remove('on'); x = y = 0; put(w); });
})();
