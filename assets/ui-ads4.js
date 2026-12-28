/* الحملات: شرح المصطلحات على رؤوس الأعمدة بأرقامك (حساب ثابت) */
(function () {
  var Z = window.ADS2, C = window.ADX2; if (!Z || !C) return; var S = C.s, D = Z.D, esc = Z.esc, fmt = Z.fmt, money = Z.money, num = Z.num;
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };

  // ---- (41) شرح المصطلحات على رؤوس الأعمدة
  var G = S.gl || {}, gI = 0, gC = 0, gR = 0; Object.keys(Z.avg).forEach(function (k) { gI += Z.avg[k].i; gC += Z.avg[k].c; }); Object.keys(C.tot || {}).forEach(function (k) { gR += +C.tot[k].r || 0; });
  var cpcTxt = Object.keys(Z.avg).filter(Boolean).map(function (c) { return c + ' ' + money(Z.avg[c].cpc, c); }).join('، ');
  var tips = { 7: fmt(G.ctr, (gI ? (gC / gI * 100).toFixed(2) : 0) + '%'), 8: fmt(G.cpc, '', cpcTxt || '-'), 5: G.imp, 9: fmt(G.res, num(gR)) };
  var heads = $$('#ads-table thead th');
  heads.forEach(function (th, i) {
    var tip = tips[i] || (th.textContent.indexOf(S.cpm) >= 0 ? G.cpm : th.textContent.indexOf(S.cpr) >= 0 ? G.cpr : null); if (!tip) return;
    var b = document.createElement('button'); b.type = 'button'; b.className = 'ads-gl ms-1 inline-grid place-items-center w-4 h-4 rounded-full bg-ink-200 text-ink-600 text-[10px] font-bold align-middle'; b.textContent = 'i';
    b.setAttribute('aria-label', tip); b.title = tip;
    b.addEventListener('click', function (e) { e.stopPropagation(); var old = $('.ads-glpop'); if (old) { old.remove(); if (old._b === b) return; }
      var p = document.createElement('div'); p.className = 'ads-glpop absolute z-40 mt-2 w-72 card p-3 text-xs font-normal text-ink-700 leading-6 text-start whitespace-normal'; p.textContent = tip; p._b = b;
      th.style.position = 'relative'; th.appendChild(p); });
    th.appendChild(b);
  });
  document.addEventListener('click', function () { var o = $('.ads-glpop'); if (o) o.remove(); });

})();
