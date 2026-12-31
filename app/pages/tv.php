<?php
/** شاشة العرض للمكتب: شرائح تتبدل وحدها وتتحدث كل خمس دقائق */
$pageTitle = t('شاشة العرض'); header('Cache-Control: no-store'); if (!module_enabled('crm') || !can('crm.view')) redirect(url('dashboard'));
?><!doctype html><html lang="<?= e(lang()) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>" class="dark"><head><?php page_head($pageTitle); ?>
<link rel="stylesheet" href="assets/home-sales.css?v=<?= asset_v('assets/home-sales.css') ?>"></head>
<body class="tv" id="tv"><header><h1><?= e(ws('name')) ?></h1><time id="tv-t" dir="ltr"></time><button type="button" class="btn-ghost" id="tv-p" aria-pressed="false" data-on="<?= e(t('إيقاف التبديل')) ?>" data-off="<?= e(t('تشغيل التبديل')) ?>"><?= e(t('إيقاف التبديل')) ?></button><button type="button" class="btn-ghost" id="tv-f"><?= e(t('ملء الشاشة')) ?></button><a class="btn-ghost" href="<?= e(url('dashboard')) ?>"><?= e(t('خروج')) ?></a></header>
<main id="main">
  <section class="tv-s" aria-label="<?= e(t('أرقام الأسبوع')) ?>"><h2><?= e(t('هذا الأسبوع')) ?></h2><div class="tv-k"></div></section>
  <section class="tv-s" aria-label="<?= e(t('أهداف الشهر')) ?>" data-need="goals"><h2><?= e(t('أهداف الشهر')) ?></h2><div class="tv-g"></div></section>
  <section class="tv-s hs" aria-label="<?= e(t('المبيعات والتوقع')) ?>"><h2><?= e(t('عملاء جدد كل أسبوع')) ?></h2><div class="hs-cr"></div><div class="hs-c" dir="ltr"></div><p class="hs-f"></p></section>
  <section class="tv-s hs" aria-label="<?= e(t('خريطة العملاء والفرص')) ?>" data-need="pts"><h2><?= e(t('خريطة العملاء والفرص')) ?></h2><div class="hs-m"></div><p class="hs-mt"></p></section>
</main><nav class="tv-d" aria-label="<?= e(t('الشرائح')) ?>"></nav><p id="tv-e" role="status"></p>
<script type="application/json" id="hs-c"><?= hs_conf() ?></script><script src="assets/home-sales.js?v=<?= asset_v('assets/home-sales.js') ?>"></script></body></html>
<?php exit;
