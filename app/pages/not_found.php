<?php
/** صفحة غير موجودة: رسالة واضحة، بلا تحويل ولا عرض صفحة أخرى مكانها */
http_response_code(404);
if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false && stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'html') === false) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => t('الصفحة غير موجودة')], JSON_UNESCAPED_UNICODE)); }
if (!current_user()) auth_page(t('الصفحة غير موجودة'), function () { echo '<p class="text-center text-sm text-ink-600 mb-4">' . e(t('الرابط غير صحيح، أو حُذفت الصفحة.')) . '</p><a class="btn-primary w-full" href="' . e(url('home')) . '">' . e(t('الصفحة الرئيسية')) . '</a>'; });
render(t('الصفحة غير موجودة'), 'not_found', function () { ?>
  <h1 class="sr-only"><?= e(t('الصفحة غير موجودة')) ?></h1>
  <div class="card"><?= ui_empty(t('الصفحة غير موجودة'), t('الرابط غير صحيح، أو حُذفت الصفحة.'), 'search', '<a class="btn-primary" href="' . e(url('dashboard')) . '">' . e(t('الرئيسية')) . '</a>') ?></div>
<?php }, ['hideTitle' => true]);
