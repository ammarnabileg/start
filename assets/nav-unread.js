/* رقم غير المقروء بجانب البريد وTeams في القائمة */
(function () {
  var s = document.currentScript, U = s.dataset.u, K = 'navUn_' + s.dataset.k, B = document.querySelectorAll('[data-un]'); if (!B.length) return;
  var ar = document.documentElement.lang === 'ar', t0 = 0, busy = false, tm = 0, wn = 0;
  function rd(k) { try { return JSON.parse(localStorage.getItem(k)) || {}; } catch (e) { return {}; } }
  var last = null, pg = null;
  function draw(j) {
    last = j;
    var mute = rd('ta_' + s.dataset.k).mute || [], n = { mail: j.mail, ms_teams: j.teams ? j.teams.filter(function (i) { return mute.indexOf(i) < 0; }).length : 0 };
    B.forEach(function (b) { var v = n[b.dataset.un] || 0; b.hidden = !v; b.innerHTML = ''; b.title = ''; if (b.dataset.un === 'ms_teams' && j.teams === false) { b.hidden = false; b.textContent = '!'; b.title = ar ? 'تعذّرت قراءة محادثات Teams. افتح الصفحة لمعرفة السبب.' : 'Teams chats could not be read. Open the page to see why.'; return; } if (!v) return; var x = document.createElement('span'), y = document.createElement('span'); x.textContent = v > 99 ? '99+' : v; x.setAttribute('aria-hidden', 'true'); y.className = 'sr-only'; y.textContent = (ar ? '، غير المقروء: ' : ', unread: ') + v; b.append(x, y); });
  }
  // صفحة Teams تعرف العدد قبل غيرها، فيأخذه الرقم منها فورًا
  document.addEventListener('tm-unread', function (e) { pg = e.detail; var j = last || rd(K); if (JSON.stringify(j.teams) === JSON.stringify(e.detail) && last) return; j.teams = e.detail; if (j.mail === undefined) j.mail = null; try { if (j.at) localStorage.setItem(K, JSON.stringify(j)); } catch (x) {} draw(j); });
  // شخص طلب المستخدم انتظاره صار متاحًا في Teams
  function free(l) { (l || []).forEach(function (x) { var m = ar ? '\u2068' + x.n + '\u2069 متاح الآن في Teams.' : '\u2068' + x.n + '\u2069 is available now in Teams.'; if (window.fxToast) window.fxToast(m, 'success'); if (window.Notification && Notification.permission === 'granted') { try { var n = new Notification(m, { tag: 'aw' + x.id }); n.onclick = function () { window.focus(); n.close(); }; } catch (e) {} } document.dispatchEvent(new CustomEvent('tm-free', { detail: x.id })); }); }
  document.addEventListener('tm-watch', function (e) { wn = e.detail; if (e.detail < 0) { wn = 1; load(true); } });
  function load(now) { if (busy || (document.hidden && !wn)) return; busy = true; fetch(U + (now ? (U.indexOf('?') < 0 ? '?' : '&') + 'now=1' : ''), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.json(); }).then(function (j) { free(j.aw); delete j.aw; if (pg) j.teams = pg; wn = j.w || 0; j.at = t0 = Date.now(); try { if (now) localStorage.removeItem(K + '_d'); localStorage.setItem(K, JSON.stringify(j)); } catch (e) {} draw(j); }).catch(function () { t0 = Date.now(); }).then(function () { busy = false; }); }
  function soon() { try { localStorage.setItem(K + '_d', '1'); } catch (e) {} clearTimeout(tm); tm = setTimeout(function () { load(true); }, 6000); }
  var c = rd(K); if (c.at && Date.now() - c.at < 600000) { draw(c); t0 = c.at; wn = c.w || 0; } // آخر رقم معروف فورًا، ثم الجديد
  setTimeout(function () { var d = 0; try { d = localStorage.getItem(K + '_d'); } catch (e) {} if (d) load(true); else if (Date.now() - t0 > 45000) load(); }, 1500); // قرأ رسالة ثم غادر الصفحة قبل تحديث الرقم
  setInterval(function () { if (Date.now() - t0 > 40000) load(); }, 15000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - t0 > 20000) load(); });
  addEventListener('storage', function (e) { if (e.key === K && e.newValue) { c = rd(K); t0 = c.at || t0; wn = c.w || 0; draw(c); } }); // تبويب آخر حدّثه، فلا نكرر الطلب
  if (s.dataset.on) { var M = document.getElementById('main'); if (M) M.addEventListener('click', soon, true); } // داخل البريد أو Teams: القراءة تغيّر الرقم
})();
