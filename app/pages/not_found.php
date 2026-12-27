<?php
/** صفحة غير موجودة: رسالة واضحة، بلا تحويل ولا عرض صفحة أخرى مكانها */
http_response_code(404);
render(t('الصفحة غير موجودة'), 'not_found', function () { ?>
  <h1 class="sr-only"><?= e(t('الصفحة غير موجودة')) ?></h1>
  <div class="card"><?= ui_empty(t('الصفحة غير موجودة'), t('الرابط غير صحيح، أو حُذفت الصفحة.'), 'search', '<a class="btn-primary" href="' . e(url('dashboard')) . '">' . e(t('الرئيسية')) . '</a>') ?></div>
<?php }, ['hideTitle' => true]);
