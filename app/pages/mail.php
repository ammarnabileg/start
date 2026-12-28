<?php
/** «بريدي»: وارد Microsoft لصاحب الحساب وحده */
$uid = (int)(current_user()['id'] ?? 0); $aj = (string)($_GET['ajax'] ?? '');
if (!empty($_SESSION['impersonator'])) {
    $m = t('البريد الشخصي لا يُفتح أثناء الدخول بحساب شخص آخر.');
    if ($aj !== '') { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['error' => $m], JSON_UNESCAPED_UNICODE)); }
    flash('error', $m); redirect(url('dashboard'));
}
header('Cache-Control: no-store, private');
$boxes = mi_boxes($uid); $em = (string)($_GET['box'] ?? ''); $box = $boxes[0] ?? null;
foreach ($boxes as $b) if ($em !== '' && uc_mail_key((string)$b['email']) === $em) $box = $b;

if ($aj !== '') {
    header('Content-Type: application/json; charset=utf-8'); session_write_close(); // Microsoft قد تتأخر، فلا نعطل بقية الصفحات
    try {
        if (!$box) throw new RuntimeException(t('اربط إيميلك من «حسابي» أولًا.'));
        $r = (string)($_GET['r'] ?? 'today'); if (!in_array($r, ['today', 'yesterday', 'week'], true)) $r = 'today';
        $o = $aj === 'open' ? mi_open($uid, (string)$box['email'], (string)($_GET['id'] ?? '')) : mi_list($uid, (string)$box['email'], $r, max(0, min(2000, (int)($_GET['skip'] ?? 0))));
    } catch (Throwable $e) { $o = ['error' => $e->getMessage()]; }
    exit(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$T = ['none' => t('لا رسائل في هذه الفترة.'), 'nosub' => t('(بلا عنوان)'), 'more' => t('عرض المزيد'), 'retry' => t('إعادة المحاولة'), 'count' => t('عدد الرسائل: %s'), 'unread' => t('غير مقروءة'), 'att' => t('مرفقات'), 'to' => t('المستلمون'), 'cc' => t('نسخة إلى'),
    'img' => t('أخفينا الصور الخارجية حتى لا يعرف المرسل أنك فتحت الرسالة.'), 'show' => t('عرض الصور'), 'outlook' => t('فتح في Outlook'), 'body' => t('نص الرسالة'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'kb' => t('ك.ب')];
render(t('بريدي'), 'mail', function () use ($boxes, $box, $T) { ?>
  <div class="ui-head">
    <div><h1><?= e(t('بريدي')) ?></h1><p><?php if ($box): ?><bdi dir="ltr"><?= e((string)$box['email']) ?></bdi> · <?php endif; ?><?= e(t('لا يراه غيرك. العرض للقراءة فقط، ولا نحفظ رسائلك.')) ?></p></div>
    <?php if ($box): ?><button type="button" class="btn-ghost" data-mi-re><?= e(t('تحديث')) ?></button><?php endif; ?>
  </div>
  <?php if (!$box): ?>
    <div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('mail', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('لعرض رسائلك هنا، اربط بريد Microsoft من «حسابي» واسمح بقراءة البريد.')) ?></div><a class="btn-primary mt-3" href="<?= e(url('account')) ?>#uc"><?= e(t('ربط البريد')) ?></a></div></div>
  <?php return; endif; ?>
  <div class="mi" id="mi" data-private data-u="<?= e(url('mail')) ?>" data-box="<?= e(uc_mail_key((string)$box['email'])) ?>">
    <div class="mi-bar">
      <div class="mi-seg" role="group" aria-label="<?= e(t('الفترة')) ?>"><?php foreach (['today' => t('اليوم'), 'yesterday' => t('أمس'), 'week' => t('آخر 7 أيام')] as $k => $l): ?><button type="button" data-r="<?= $k ?>" aria-pressed="<?= $k === 'today' ? 'true' : 'false' ?>"><?= e($l) ?></button><?php endforeach; ?></div>
      <?php if (count($boxes) > 1): ?><select class="input mi-box" aria-label="<?= e(t('صندوق البريد')) ?>" dir="ltr"><?php foreach ($boxes as $b): ?><option value="<?= e(uc_mail_key((string)$b['email'])) ?>"<?= $b === $box ? ' selected' : '' ?>><?= e((string)$b['email']) ?></option><?php endforeach; ?></select><?php endif; ?>
      <span class="mi-n" role="status" aria-live="polite"></span>
    </div>
    <div class="card mi-list" aria-busy="true"></div>
    <dialog class="mi-dlg" aria-labelledby="mi-h"><header><h2 id="mi-h"></h2><button type="button" class="btn-ghost" data-x aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header><div class="mi-in"></div></dialog>
  </div>
  <script type="application/json" id="mi-t"><?= json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="<?= e(base_url() . '/assets/mail-inbox.js?v=' . asset_v('assets/mail-inbox.js')) ?>" defer></script>
<?php }, ['hideTitle' => true]);
