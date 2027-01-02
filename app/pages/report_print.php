<?php
/** صفحة التقرير للطباعة / الحفظ PDF (A4، من غير القائمة الجانبية) */
$wid = (int)ws('id');
$kind = in_array($_GET['period'] ?? '', ['this_month', 'this_week', 'last_week', 'last_month', 'custom'], true) ? (string)$_GET['period'] : 'last_week';
if (!empty($_GET['period']) && $kind !== $_GET['period']) { flash('error', t('الفترة غير معروفة. اختر فترة التقرير من جديد.')); redirect(url('reports')); }
$from = is_string($_GET['from'] ?? null) ? $_GET['from'] : ''; $to = is_string($_GET['to'] ?? null) ? $_GET['to'] : '';
$per = rp_period($kind, rp_tz($wid), $from, $to);
// فترة مخصصة غير صالحة كانت تُستبدل بالأسبوع الماضي دون إخبار أحد
if ($kind === 'custom' && $per['kind'] !== 'custom') { flash('error', t('تواريخ الفترة المخصصة غير صحيحة. اخترها من جديد.')); redirect(url('reports')); }
$cut = $kind === 'custom' && min($from, $to) < $per['from']; // أطول من سنة: قُصّت
$acc = preg_replace('/[^a-zA-Z0-9_\-]/', '', is_string($_GET['a'] ?? null) ? $_GET['a'] : '');
$allowed = function_exists('acc_allowed') ? acc_allowed() : null;
if ($allowed !== null && !in_array($acc, $allowed, true)) { // عضو مقيّد: لا تقرير للشركة كلها ولا لحساب خارج حساباته
    if ($acc !== '' || count($allowed) !== 1) { flash('error', $acc !== '' ? t('هذا الحساب غير متاح لك.') : t('اختر أحد حساباتك لإنشاء التقرير.')); redirect(url('reports')); }
    $acc = $allowed[0];
}

$view = in_array($_GET['view'] ?? '', ['exec', 'cmp'], true) ? (string)$_GET['view'] : '';
if ($view === 'cmp') { // حسابان، أو فترتان للحساب نفسه
    $names = ['' => t('كل الحسابات')]; foreach (rp_accounts($wid) as $a) $names[(string)($a['_id'] ?? '')] = rp_acc_name($a) . ' · ' . platform_label((string)($a['platform'] ?? ''));
    $side = function (string $s, string $da) use ($names, $allowed, $wid): ?array {
        $g = function (string $k) use ($s): string { return is_string($_GET[$k . $s] ?? null) ? $_GET[$k . $s] : ''; };
        $a = $s === '' ? $da : $g('a'); $p = rp_period('custom', rp_tz($wid), $g('from'), $g('to'));
        if ($p['kind'] !== 'custom' || !isset($names[$a]) || ($allowed !== null && !in_array($a, $allowed, true))) return null;
        return ['acc' => $a, 'from' => $p['from'], 'to' => $p['to'], 'name' => $names[$a]];
    };
    $A = $side('', $acc); $B = $side('2', '');
    if (!$A || !$B) { flash('error', t('اختر حسابين متاحين لك وتواريخ صحيحة للطرفين.')); redirect(url('reports')); }
    if ($A === $B) { flash('error', t('الطرفان متطابقان. غيّر الحساب أو الفترة في أحدهما.')); redirect(url('reports')); }
    $R = ['ws' => rp_ws_name($wid), 'cur' => ['errors' => []]]; $body = rpx_compare($wid, $A, $B);
} else {
$R = rp_build($wid, $per, $acc);
if ($acc !== '') {
    foreach (rp_accounts($wid) as $a) {
        if ((string)($a['_id'] ?? '') === $acc) $R['accName'] = rp_acc_name($a) . ' · ' . platform_label((string)($a['platform'] ?? ''));
    }
}
$body = $view === 'exec' ? rpx_exec($wid, $R) : rp_render($R, false);
}
// مرة لكل تقرير في الجلسة: تحديث الصفحة كان يملأ سجل النشاط
$lk = ($view !== '' ? $view . ' ' : '') . $per['from'] . ' ' . $per['to'] . ($acc !== '' ? ' ' . $acc : '');
if (empty($_SESSION['rp_seen'][$wid . '|' . $lk])) { $_SESSION['rp_seen'] = array_slice((array)($_SESSION['rp_seen'] ?? []), -20, null, true) + [$wid . '|' . $lk => 1]; log_activity('reports.view', $lk); }
$empty = !empty($R['cur']['errors']['all']);
?><!doctype html>
<?= html_open() ?>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script src="assets/acts.js?v=<?= asset_v('assets/acts.js') ?>"></script>
<title><?= e($R['ws'] . ' - ' . t('تقرير الأداء') . (!empty($R['accName']) ? ' - ' . $R['accName'] : '') . ' ' . $per['from'] . ' ' . $per['to']) ?></title>
<style>
  :root { --bg: #DDE5E0; --bar: #ffffff; --bar-text: #081510; --bar-border: #CCD7D0; }
  html.dark { --bg: #0A2015; --bar: #103322; --bar-text: #F2FBF6; --bar-border: #2B5E45; }
  body { margin: 0; background: var(--bg); }
  .bar { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 10px 16px; background: var(--bar); color: var(--bar-text); border-bottom: 1px solid var(--bar-border); font-family: system-ui, sans-serif; font-size: 14px; }
  .bar a { color: inherit; }
  .bar button { background: #078248; color: #fff; border: 0; border-radius: 10px; padding: 8px 16px; font-weight: 600; cursor: pointer; font-size: 14px; }
  .bar button.ghost { background: transparent; color: inherit; border: 1px solid var(--bar-border); }
  .bar .secs { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 12px; opacity: .85; flex: 1; justify-content: center; }
  .bar .secs label { cursor: pointer; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; min-height: 28px; }
  .bar :focus-visible, #rp-note :focus-visible { outline: 2px solid #078248; outline-offset: 2px; }
  .bar .acts { display: flex; flex-wrap: wrap; gap: 8px; }
  .bar .warn { flex-basis: 100%; font-size: 12px; color: #92400e; background: #fffbeb; border-radius: 8px; padding: 6px 10px; }
  [contenteditable][data-ph]:empty:before { content: attr(data-ph); color: #5F6D66; }
  @media print { #rp-note.is-empty { display: none; } }
  .sheet { background: #fff; width: 210mm; max-width: 100%; min-height: 297mm; margin: 20px auto; padding: 14mm; box-sizing: border-box; box-shadow: 0 4px 24px rgba(8,21,16, .15); }
  @media (max-width: 800px) { .sheet { padding: 12px; margin: 0; min-height: 0; overflow-x: auto; } }
  @page { size: A4; margin: 12mm; }
  @media print {
    body { background: #fff; }
    .bar { display: none; }
    .sheet { box-shadow: none; margin: 0; padding: 0; width: auto; min-height: 0; }
    tr, td { page-break-inside: avoid; }
    h2 { page-break-after: avoid; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style>
</head>
<body>
  <div class="bar">
    <a href="<?= e(url('reports')) ?>"><?= is_rtl() ? '→' : '←' ?> <?= e(t('رجوع للتقارير')) ?></a>
    <span id="rp-secs" class="secs"></span>
    <?php if ($cut): ?><span class="warn"><?= e(t('أقصى فترة للتقرير سنة واحدة، فبدأ من %s.', date('d/m/Y', strtotime($per['from'])))) ?></span><?php endif; ?>
    <?php if (!$empty): ?><span class="acts">
      <button type="button" class="ghost" id="rp-note-btn"><?= e(t('+ ملاحظة للمدير')) ?></button>
      <button type="button" class="ghost" id="rp-copy"><?= e(t('انسخ الملخص')) ?></button>
      <button type="button" data-ux="print"><?= e(t('طباعة / حفظ PDF')) ?></button>
    </span><?php endif; ?>
  </div>
  <h1 style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap;margin:0"><?= e($R['ws'] . ' - ' . t('تقرير الأداء')) ?></h1>
  <main class="sheet"><?= $body ?></main>
  <script<?= csp_nz() ?>>
  (function () {
    var T = <?= json_encode(['note' => t('ملاحظات'), 'ph' => t('اكتب هنا ملخصك أو توصياتك… بتتطبع مع التقرير'), 'copied' => t('اتنسخ'), 'hide' => t('اخفي/اظهر الأقسام قبل الطباعة:'), 'copy' => t('انسخ النص يدويًا:'), 'fail' => t('تعذّر حفظ الملاحظة على هذا المتصفح.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var sheet = document.querySelector('.sheet'), root = sheet.firstElementChild && sheet.children.length === 1 ? sheet.firstElementChild : sheet;
    // نجمع كل عنوان قسم مع اللي بعده لحد العنوان اللي بعده
    var heads = [].filter.call(root.children, function (el) { return el.hasAttribute('data-sec'); });
    var bar = document.getElementById('rp-secs'), key = 'rp_hide_' + <?= (int)$wid ?>, hidden = {};
    try { hidden = JSON.parse(localStorage.getItem(key) || '{}'); } catch (e) {}
    if (heads.length) bar.appendChild(document.createTextNode(T.hide + ' '));
    heads.forEach(function (h) {
      var sec = document.createElement('section'); h.parentNode.insertBefore(sec, h);
      var n = h; while (n && (n === h || heads.indexOf(n) < 0)) { var nx = n.nextElementSibling; sec.appendChild(n); n = nx; }
      var id = h.getAttribute('data-sec'), name = h.textContent.trim(), lab = document.createElement('label'), cb = document.createElement('input');
      cb.type = 'checkbox'; cb.checked = !hidden[id]; sec.style.display = cb.checked ? '' : 'none';
      cb.onchange = function () { sec.style.display = cb.checked ? '' : 'none'; hidden[id] = !cb.checked; try { localStorage.setItem(key, JSON.stringify(hidden)); } catch (e) {} };
      lab.appendChild(cb); lab.appendChild(document.createTextNode(' ' + name)); bar.appendChild(lab);
    });
    // ملاحظة بتتطبع تحت عنوان التقرير
    var nk = 'rp_note_' + <?= (int)$wid ?> + '_' + <?= json_encode($per['from'] . '_' . $per['to'] . ($acc !== '' ? '_' . $acc : '')) ?>;
    function addNote(txt) {
      var box = document.getElementById('rp-note'); if (box) return box;
      box = document.createElement('div'); box.id = 'rp-note';
      box.innerHTML = '<div style="font-size:13px;font-weight:700;color:#081510;margin-bottom:6px">' + T.note + '</div><div contenteditable="true" role="textbox" aria-multiline="true" style="min-height:48px;font-size:13px;line-height:1.7;color:#2C3A33;outline:none;white-space:pre-wrap" data-ph="' + T.ph + '"></div>';
      box.style.cssText = 'border:1px solid #CCD7D0;border-radius:12px;padding:12px 14px;margin:0 0 16px;background:#F6F8F6';
      var first = root.firstElementChild; root.insertBefore(box, first ? first.nextElementSibling : null);
      var ed = box.lastElementChild; ed.textContent = txt || ''; ed.setAttribute('aria-label', T.note);
      var mark = function () { box.classList.toggle('is-empty', !ed.innerText.trim()); }; mark(); // ملاحظة فارغة لا تُطبع كصندوق فارغ
      ed.addEventListener('paste', function (e) { e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text')); });
      ed.addEventListener('input', function () { mark(); try { if (ed.innerText.trim()) localStorage.setItem(nk, ed.innerText); else localStorage.removeItem(nk); ed.title = ''; } catch (e) { ed.title = T.fail; } });
      return box;
    }
    var saved = ''; try { saved = localStorage.getItem(nk) || ''; } catch (e) {}
    if (saved) addNote(saved);
    if (!document.getElementById('rp-note-btn')) return;
    document.getElementById('rp-note-btn').onclick = function () { addNote('').lastElementChild.focus(); };
    document.getElementById('rp-copy').onclick = function () {
      // الخانات الظاهرة فقط، دون صفوف الجداول، ومعها الفترة والملاحظة
      var cards = [].filter.call(root.querySelectorAll('td[style*="border-radius:10px"]'), function (td) { return td.offsetParent; }).map(function (td) { return td.innerText.replace(/\s*\n\s*/g, ' ').trim(); }).filter(Boolean);
      var hd = root.querySelector('tr'), nt = root.querySelector('#rp-note [contenteditable]');
      var txt = (hd ? hd.innerText.trim() + '\n' : '') + (nt && nt.innerText.trim() ? nt.innerText.trim() + '\n' : '') + cards.map(function (c) { return '• ' + c; }).join('\n');
      (navigator.clipboard ? navigator.clipboard.writeText(txt) : Promise.reject()).then(function () { var b = document.getElementById('rp-copy'), o = b.textContent; b.textContent = T.copied; setTimeout(function () { b.textContent = o; }, 1500); }, function () { // متصفح بلا حافظة: ننسخ بالطريقة القديمة، وإن فشلت نعرض النص محددًا
        var a = document.createElement('textarea'); a.value = txt; a.setAttribute('aria-label', T.copy); a.style.cssText = 'width:100%;min-height:120px;font-size:13px;margin:0 0 12px'; root.parentNode.insertBefore(a, root); a.focus(); a.select(); if (document.execCommand('copy')) { a.remove(); document.getElementById('rp-copy').textContent = T.copied; } });
    };
  })();
  </script>
</body>
</html>
<?php exit;
