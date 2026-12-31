/* شاشة مقسومة: سحب الخط، وعنوان كل نصف، وفتح نصف وحده */
(function () {
  var B = document.body, bar = document.getElementById('sp-bar'), P = [].slice.call(document.querySelectorAll('.sp-p')), rtl = document.documentElement.dir === 'rtl', K = 'spW';
  if (window.top !== window) { location.replace(B.dataset.a); return; }
  function set(v, keep) { v = Math.max(30, Math.min(70, v)); B.style.setProperty('--w', v + '%'); bar.setAttribute('aria-valuenow', Math.round(v)); if (keep) try { localStorage.setItem(K, v); } catch (e) {} }
  try { set(+localStorage.getItem(K) || 50); } catch (e) {}
  bar.addEventListener('pointerdown', function (e) { e.preventDefault(); bar.focus(); bar.setPointerCapture(e.pointerId); B.classList.add('drag'); bar.classList.add('on'); });
  bar.addEventListener('pointermove', function (e) { if (B.classList.contains('drag')) set((rtl ? innerWidth - e.clientX : e.clientX) / innerWidth * 100); });
  ['pointerup', 'pointercancel'].forEach(function (k) { bar.addEventListener(k, function () { B.classList.remove('drag'); bar.classList.remove('on'); set(+bar.getAttribute('aria-valuenow'), 1); }); });
  bar.addEventListener('dblclick', function () { set(50, 1); });
  bar.addEventListener('keydown', function (e) { var d = { ArrowLeft: -5, ArrowRight: 5 }[e.key]; if (e.key === 'Home') set(30, 1); else if (e.key === 'End') set(70, 1); else if (d) set(+bar.getAttribute('aria-valuenow') + (rtl ? -d : d), 1); else return; e.preventDefault(); });
  function here(i) { var f = P[i].querySelector('iframe'); try { var l = f.contentWindow.location; return l.pathname + l.search + l.hash; } catch (e) { return f.getAttribute('src'); } }
  P.forEach(function (p, i) { var f = p.querySelector('iframe'); f.addEventListener('load', function () { var d; try { d = f.contentDocument; if (/[?&]p=split\b|\/split\b/.test(here(i))) return; p.querySelector('b').textContent = (d.title || '').split(/ [·|] /)[0]; } catch (e) { return; }
    /* تبديل الشركة أو الخروج يخص الصفحة كلها لا نصفها */
    d.addEventListener('submit', function (e) { var a = e.target.getAttribute('action') || ''; if (/\b(logout|switch)\b/.test(a)) e.target.target = '_top'; }, true);
    history.replaceState(null, '', location.pathname + location.search.replace(/([?&])(a|b)=[^&]*/g, '').replace(/^&/, '?') + (/[?&]p=/.test(location.search) ? '&' : '?') + 'a=' + encodeURIComponent(here(0)) + '&b=' + encodeURIComponent(here(1))); }); });
  B.addEventListener('click', function (e) { var b = e.target.closest('[data-only]'); if (b) location.href = here(+b.dataset.only); });
})();
