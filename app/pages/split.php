<?php
/** صفحتان جنبًا إلى جنب، وبينهما خط يُسحب. الصفحة الضيقة تعرض الأولى وحدها */
$a = split_path($_GET['a'] ?? ''); $b = split_path($_GET['b'] ?? ''); if ($a === '' || $b === '') redirect($a !== '' ? $a : ($b !== '' ? $b : url('dashboard')));
$pageTitle = t('شاشة مقسومة'); header('Cache-Control: no-store');
?><!doctype html><html lang="<?= e(lang()) ?>" dir="<?= lang() === 'ar' ? 'rtl' : 'ltr' ?>"<?= theme() === 'dark' ? ' class="dark"' : '' ?>><head><?php page_head($pageTitle); ?>
<link rel="stylesheet" href="assets/split.css?v=<?= asset_v('assets/split.css') ?>"></head>
<body class="sp" data-a="<?= e($a) ?>" data-b="<?= e($b) ?>">
<h1 class="sr-only"><?= e($pageTitle) ?></h1>
<?php foreach ([$a, $b] as $i => $u): if ($i): ?>
<div id="sp-bar" role="separator" aria-orientation="vertical" tabindex="0" aria-valuemin="30" aria-valuemax="70" aria-valuenow="50" aria-label="<?= e(t('عرض الصفحة الأولى')) ?>"><i></i></div>
<?php endif; ?>
<section class="sp-p"><header><b></b><button type="button" class="tb" data-only="<?= $i ?>" title="<?= e(t('عرض هذه الصفحة وحدها')) ?>" aria-label="<?= e(t('عرض هذه الصفحة وحدها')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3H3v5M16 3h5v5M8 21H3v-5M16 21h5v-5"/></svg></button><button type="button" class="tb" data-only="<?= 1 - $i ?>" title="<?= e(t('إغلاق هذه الصفحة')) ?>" aria-label="<?= e(t('إغلاق هذه الصفحة')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></header>
<iframe src="<?= e($u) ?>" title="<?= e(t($i ? 'الصفحة الثانية' : 'الصفحة الأولى')) ?>"></iframe></section>
<?php endforeach; ?>
<script src="assets/split.js?v=<?= asset_v('assets/split.js') ?>"></script></body></html>
<?php exit;
