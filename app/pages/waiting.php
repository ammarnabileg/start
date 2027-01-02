<?php
/** قائمة واحدة: كل رسالة وتعليق ينتظر ردنا، الأقدم أولًا */
$wid = (int)ws('id'); $err = null; $z = zernio_or_null($err); $dm = can('inbox.reply'); $cm = can('comments.reply');
if (isset($_GET['data']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $k = msg_in($_POST, 'key'); if (!preg_match('/^(dm|cm):[\w.:@=+\/-]{1,190}$/', $k)) $J(['error' => t('طلب غير صحيح.')], 400);
        if (!(strpos($k, 'dm:') === 0 ? $dm : $cm) || !acc_ok(msg_in($_POST, 'a'))) $J(['error' => t('ليست لديك صلاحية.')], 403);
        $ka = (mi_cache_get('wq.' . $wid, 7 * 86400) ?: [])['a'] ?? [];
        if (isset($ka[$k]) ? !acc_ok((string)$ka[$k]) || (string)$ka[$k] !== msg_in($_POST, 'a') : acc_allowed() !== null) $J(['error' => t('تغيّرت القائمة. حدّث الصفحة ثم أعد المحاولة.')], 403);
        $on = msg_in($_POST, 'on') === '1'; wq_skip($wid, $k, (int)msg_in($_POST, 'last'), $on); if ($on) log_activity('inbox.no_reply', $k); $J(['ok' => true]);
    }
    if (!$z) $J(['error' => $err ?: t('اربط حسابات التواصل أولًا.')], 422);
    session_write_close(); @set_time_limit(90); $r = wq_scan($wid, $z, $dm, $cm); $names = ws_members($wid);
    foreach ($r['items'] as &$i) { $i['ago'] = act_ago(gmdate('Y-m-d H:i:s', $i['at'])); $i['pfl'] = platform_label($i['pf']); $i['ico'] = platform_icon($i['pf'], 'w-4 h-4'); $i['who'] = $i['who'] !== '' ? $i['who'] : t('عميل'); $i['toN'] = $names[$i['to']] ?? ''; $i['old'] = $i['at'] < time() - 86400 ? 1 : 0; unset($i['pic']); } unset($i);
    $J($r);
}
render(t('بانتظار ردّنا'), 'waiting', function () use ($z, $dm, $cm) {
    if (!$z) { no_api_box(); return; } ?>
  <div id="wq" class="wq">
    <div class="ui-head"><p><?= e(t('كل رسالة وتعليق ينتظر ردّكم، والأطول انتظارًا أولًا. نفحص آخر 100 محادثة و30 منشورًا خلال %s يومًا.', wq_days())) ?></p></div>
    <div class="ui-kpis wq-k"><?php foreach (['n' => t('ينتظر الرد'), 'dm' => t('رسائل'), 'cm' => t('تعليقات'), 'old' => t('أكثر من 24 ساعة')] as $k => $l): if (($k === 'dm' && !$dm) || ($k === 'cm' && !$cm)) continue; ?><div class="ui-kpi"><b data-n="<?= $k ?>">…</b><span><?= e($l) ?></span></div><?php endforeach; ?></div>
    <div class="flex flex-wrap items-center gap-2 mb-3">
      <div class="wq-tabs" role="group" aria-label="<?= e(t('النوع')) ?>"><?php foreach (['' => t('الكل')] + ($dm ? ['dm' => t('رسائل')] : []) + ($cm ? ['cm' => t('تعليقات')] : []) + ['old' => t('أكثر من 24 ساعة')] as $k => $l): ?><button type="button" data-f="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>"><?= e($l) ?></button><?php endforeach; ?></div>
      <select id="wq-pf" class="input !w-auto !py-1.5 !mt-0 text-sm hidden" aria-label="<?= e(t('المنصة')) ?>"><option value=""><?= e(t('كل المنصات')) ?></option></select>
      <span id="wq-st" class="text-xs text-ink-500" role="status"></span>
      <button type="button" id="wq-re" class="btn-ghost !py-1.5 !text-xs ms-auto"><?= ui_icon('refresh', 'w-4 h-4') ?><?= e(t('تحديث')) ?></button>
    </div>
    <div id="wq-er" class="hidden bg-red-50 border border-red-200 text-red-800 rounded-xl p-3 text-sm mb-3" role="alert"></div>
    <div id="wq-l" class="wq-l" aria-busy="true"><?php for ($i = 0; $i < 5; $i++): ?><div class="wq-r"><span class="fx-sk w-9 h-9 rounded-full"></span><span class="flex-1 space-y-2"><span class="fx-sk block h-3 w-1/3 rounded"></span><span class="fx-sk block h-3 rounded"></span></span></div><?php endfor; ?></div>
  </div>
  <script<?= csp_nz() ?>>window.WQ = <?= json_encode(['csrf' => csrf_token(), 'dm' => t('رسالة'), 'cm' => t('تعليق'), 'on' => t('على: %s'), 'open' => t('ردّ الآن'), 'skip' => t('لا يحتاج ردًّا'), 'undo' => t('تراجع'), 'skipped' => t('أُزيل من القائمة. يعود إن كتب العميل من جديد.'), 'sug' => t('رد مقترح جاهز'),
      'late' => t('مرّت 24 ساعة: قد ترفض المنصة الرد الحر'), 'to' => t('مسندة إلى %s'), 'nt' => t('(بلا نص، مثل صورة أو ملصق)'), 'none' => t('لا شيء ينتظر الرد. أحسنتم.'), 'noneF' => t('لا نتائج بهذا الفلتر.'), 'load' => t('نفحص المحادثات والتعليقات...'), 'left' => t('بقي %s للفحص...'),
      'bad' => t('تعذّر فحص %s منها.'), 'plus' => t('قد توجد عناصر أقدم خارج هذا النطاق.'), 'err' => t('تعذّر التحميل. تحقق من اتصالك ثم اضغط «تحديث».')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
  <script src="assets/waiting.js?v=<?= asset_v('assets/waiting.js') ?>"></script>
<?php });
