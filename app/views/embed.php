<?php
/** شكل الصفحة جوه النافذة المنبثقة: من غير القائمة والشريط العلوي */
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head($title); ?>
</head>
<body class="min-h-screen">
<script<?= csp_nz() ?>>window.UIC = <?= json_encode(ui_icon_paths()) ?>; window.uic = function (n, c) { return '<svg class="' + (c || 'w-4 h-4') + ' shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' + (window.UIC[n] || window.UIC.chart) + '"/></svg>'; };</script>
<main class="px-5 py-5">
  <?php foreach (take_flashes() as $f):
    $cls = $f['type'] === 'error' ? 'bg-red-50 text-red-700 border-red-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'; ?>
    <div data-flash="<?= e($f['type']) ?>" class="mb-4 border rounded-xl px-4 py-3 text-sm <?= $cls ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<script src="assets/app.js?v=<?= asset_v('assets/app.js') ?>"></script>
<script<?= csp_nz() ?>>
// جوه إطار: أي رابط لصفحة تانية يفتح في الصفحة الأساسية مش جوه الإطار
(function () { if (window.top === window) return; var cur = pgOf();
  document.addEventListener('click', function (e) { var a = e.target.closest('a[href]'); if (!a || a.target) return; var h = a.getAttribute('href') || ''; if (h[0] === '#' || a.host !== location.host || a.hasAttribute('download')) return; var m = pgOf(a.href); if (m && m !== cur) a.target = '_top'; }, true); })();
</script>
<script src="assets/live.js?v=<?= asset_v('assets/live.js') ?>"></script>
</body>
</html>
