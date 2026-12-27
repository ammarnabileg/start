/* ساعة الشركة في المتصفح: المواعيد في صفحات النشر بتوقيت الشركة، لا بتوقيت جهاز المستخدم.
   WallClock.now(tz) يعيد Date تطابق حقولها المحلية (السنة والشهر والساعة…) ساعة الشركة الآن، فتُقارن بأي موعد مكتوب بتوقيتها. */
window.WallClock = (function () {
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function now(tz) {
    var d = new Date();
    try {
      var o = {};
      new Intl.DateTimeFormat('en-US', { timeZone: tz, hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric' }).formatToParts(d).forEach(function (p) { o[p.type] = +p.value; });
      return new Date(o.year, o.month - 1, o.day, o.hour % 24, o.minute, o.second);
    } catch (e) { return d; }
  }
  /** '2026-12-01 10:00' أو '2026-12-01T10:00' → Date، وتاريخ مستحيل (31 فبراير) → null */
  function parse(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(s || '').trim()); if (!m) return null;
    var d = new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5]);
    return d.getMonth() === m[2] - 1 && d.getDate() === +m[3] && +m[4] < 24 && +m[5] < 60 ? d : null;
  }
  function str(d, sep) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + (sep || 'T') + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  return { now: now, parse: parse, str: str };
})();
