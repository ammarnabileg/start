/* بطاقة إضافة المتصفح: تقرأ الإصدار الذي تضعه الإضافة على الصفحة وتختار الزر المناسب */
(function () {
  var b = document.getElementById('xc-b'), c = b && b.closest('.xc'), H = document.documentElement; if (!c) return;
  var W = JSON.parse(b.dataset.w), v = b.dataset.v, pill = c.querySelector('.xc-v'), t = b.querySelector('span'), ua = navigator.userAgent;
  var pc = /Chrome\//.test(ua) && !/Android|Mobile/.test(ua);
  function newer(x, y) { x = x.split('.').map(Number); y = y.split('.').map(Number); for (var i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); return false; }
  function draw() {
    var m = H.dataset.ungizExt || '', st = m ? (newer(v, m) ? 'up' : 'ok') : !pc ? 'pc' : +b.dataset.old ? 'up' : 'get'; c.dataset.st = st; c.hidden = false;
    pill.textContent = st === 'pc' ? W.pc : st === 'ok' ? W.v.replace('%s', m) : st === 'up' ? m ? W.from.replace('%1$s', m).replace('%2$s', v) : W.new.replace('%s', v) : W.v.replace('%s', v);
    t.textContent = W[st] || ''; if (st === 'ok') { b.tabIndex = -1; b.setAttribute('aria-disabled', 'true'); } else { b.removeAttribute('tabindex'); b.removeAttribute('aria-disabled'); }
  }
  draw(); addEventListener('ungiz-ext', draw); // تثبيت الإضافة أو تحديثها والصفحة مفتوحة
  b.addEventListener('click', function (e) {
    var st = c.dataset.st; if (st === 'ok') return e.preventDefault();
    if (st === 'up' && H.dataset.ungizExt) { e.preventDefault(); dispatchEvent(new CustomEvent('ungiz-ext-update')); return; } // نافذة التحديث داخل الإضافة
    var d = document.getElementById(st === 'up' ? 'xc-up' : 'xc-get'); if (d) { document.body.append(d); setTimeout(function () { d.showModal(); }, 150); } // خارج القسم: الأقسام المؤجلة الرسم تخفي نوافذها
  });
  document.querySelectorAll('.xc-cp').forEach(function (k) { k.addEventListener('click', function () { var s = k.querySelector('bdi'), o = k.dataset.copy; navigator.clipboard.writeText(o).then(function () { s.textContent = k.dataset.ok; setTimeout(function () { s.textContent = o; }, 1600); }, function () { getSelection().selectAllChildren(s); }); }); });
  document.querySelectorAll('.xc-d').forEach(function (d) { d.addEventListener('click', function (e) { var r = d.getBoundingClientRect(); if (e.target === d && (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)) d.close(); }); });
  if ('IntersectionObserver' in window) { var o = new IntersectionObserver(function (l) { if (l[0].isIntersecting) { o.disconnect(); c.classList.add('go'); setTimeout(function () { c.classList.remove('go'); }, 9000); } }, { threshold: .6 }); o.observe(c); }
})();
