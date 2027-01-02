<?php
/* رقمي: رسايل SMS من الخط بتاعك عن طريق موبايل أندرويد (تطبيق SMS Gateway المفتوح المصدر) */
$wid = (int)ws('id');
$c = smsgate_conf();
$fxd = getenv('UI_FIXTURES');
$fake = $fxd && is_file($fxd . '/smsgate_fake.php') ? require $fxd . '/smsgate_fake.php' : null; // اختبارات بس
$owner = can('phone.spend');
$phone = smsgate_norm((string)($_GET['to'] ?? $_POST['to'] ?? ''));

/* ---------- ajax: تحديث المحادثة ---------- */
if (!empty($_GET['ajax']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$c) { http_response_code(409); exit(json_encode(['ok' => false, 'error' => t('لم يعد هذا الهاتف مربوطًا بالمنصة.')], JSON_UNESCAPED_UNICODE)); }
    $after = max(0, (int)($_GET['after'] ?? 0)); $unk = max(0, (int)($_GET['from'] ?? 0)); // أول رسالة ظاهرة: نحدّث حالة كل المعروض لا آخر 30 فقط
    $rows = [];
    if ($phone !== '') {
        $st = db()->prepare('SELECT id, direction, body, state, error, created_at FROM sms_gate_messages WHERE workspace_id = ? AND phone = ? AND id > ? ORDER BY id LIMIT 200');
        $st->execute([$wid, $phone, $after]); $rows = array_map(function ($m) { $m['time'] = fmt_date($m['created_at'], 'd/m H:i'); return $m; }, $st->fetchAll());
        // حالة الرسايل القديمة كمان (sent → delivered)
        $st = db()->prepare("SELECT id, state, error FROM sms_gate_messages WHERE workspace_id = ? AND phone = ? AND direction = 'out' AND id <= ? AND id >= ? ORDER BY id DESC LIMIT 300");
        $st->execute([$wid, $phone, $after, $unk]); $states = $st->fetchAll();
    }
    $st = db()->prepare("SELECT COUNT(*) FROM sms_gate_messages WHERE workspace_id = ? AND direction = 'in' AND seen = 0");
    $st->execute([$wid]);
    echo json_encode(['rows' => $rows, 'states' => $states ?? [], 'unread' => (int)$st->fetchColumn()], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- POST ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $ajax = !empty($_POST['ajax']);
    $out = ['ok' => false];
    try {
        if (!$c) throw new SmsGateException(t('لم يعد هذا الهاتف مربوطًا بالمنصة.'));
        if ($action === 'seen') { // تعليم المقروء بطلب صريح من صفحة مفتوحة أمام المستخدم
            if ($phone !== '') db()->prepare("UPDATE sms_gate_messages SET seen = 1 WHERE workspace_id = ? AND phone = ? AND direction = 'in' AND seen = 0")->execute([$wid, $phone]);
            $out = ['ok' => true];
        } elseif ($action === 'send') {
            if (!can('phone.spend')) throw new SmsGateException(t('إرسال الرسائل النصية يتطلب صلاحية الإنفاق على الأرقام.'));
            $out = ['ok' => true, 'id' => smsgate_deliver($c, $phone, str_replace("\r\n", "\n", (string)($_POST['text'] ?? '')), !empty($_POST['opt_ok']), $fake)];
        } elseif ($action === 'hooks') {
            if (!$owner) throw new SmsGateException(t('تشغيل الاستقبال يتطلب صلاحية الإنفاق على الأرقام.'));
            $n = $fake ? $fake('hooks') : smsgate_register_hooks($c);
            log_activity('sms_mine.hooks', (string)$n);
            $out = ['ok' => true];
            flash('success', t('الموبايل هيبعت الرسايل الجاية للمنصة. ابعت رسالة تجربة لرقمك من موبايل تاني.'));
        } else throw new SmsGateException(t('طلب غير صحيح.'));
    } catch (Throwable $ex) {
        if (!($ex instanceof SmsGateException)) error_log('sms_mine: ' . $ex->getMessage());
        $m = $ex instanceof SmsGateException ? $ex->getMessage() . ($ex->unknown && $action === 'send' ? ' ' . t('قد تكون الرسالة أُرسلت؛ راجع حالتها قبل تكرارها.') : '') : t('حدث خطأ غير متوقع. حاول مرة أخرى.');
        $out = ['ok' => false, 'error' => $m, 'ask' => $ex instanceof SmsGateException && $ex->ask > 0];
        if (!$ajax) flash('error', $m);
    }
    if ($ajax) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($out, JSON_UNESCAPED_UNICODE); exit; }
    redirect(url('sms_mine', array_filter(['to' => $phone])));
}

$tPage = max(1, min(20, (int)($_GET['more'] ?? 1)));
$threads = $c ? smsgate_threads($wid, $tPage * 200 + 1) : [];
$hasMore = count($threads) > $tPage * 200; if ($hasMore) array_pop($threads);
$opted = $c && $phone !== '' && smsgate_opted_out($wid, $phone);
$hookOn = $c && (string)($c['_settings']['hook_token'] ?? '') !== '';
$msgs = $c && $phone !== '' ? smsgate_thread($wid, $phone) : [];
$device = null; $devErr = null;
if ($c && !$phone) {
    try { $d = $fake ? $fake('devices') : smsgate_request($c, 'GET', '/devices'); $device = is_array($d) && $d ? $d[0] : null; }
    catch (Throwable $ex) { $devErr = $ex instanceof SmsGateException ? $ex->getMessage() : t('تعذّر معرفة حالة الهاتف الآن.'); }
}

render(t('رقمي'), 'sms_mine', function () use ($c, $owner, $threads, $msgs, $phone, $device, $devErr, $hasMore, $tPage, $opted, $hookOn) {
    if (!$c): ?>
      <div class="ui-head"><div><h2><?= e(t('ابعت واستقبل SMS من رقمك نفسه')) ?></h2>
            <p><?= e(t('أي خط، أي شبكة (فودافون، أورنج، اتصالات، WE…)، عن طريق موبايل أندرويد قديم عليه الخط. الرسايل بتتحسب من باقة الخط نفسه.')) ?></p></div></div>
      <div class="card overflow-hidden">
        <ol class="p-6 grid md:grid-cols-2 gap-4">
          <?php foreach ([
              [t('نزّل التطبيق على الموبايل اللي فيه الخط'), t('تطبيق SMS Gateway for Android (مفتوح المصدر، مجاني). من صفحة الإصدارات على GitHub نزّل ملف الـ APK وثبّته.'), 'https://github.com/capcom6/android-sms-gateway/releases', t('صفحة التحميل ↗')],
              [t('فعّل السحابة جوه التطبيق'), t('افتح التطبيق ← Settings ← Cloud server ← Sign Up. هيديك اسم مستخدم وكلمة سر.'), 'https://docs.sms-gate.app/getting-started/public-cloud-server/', t('الشرح ↗')],
              [t('حط البيانات هنا في المنصة'), t('من صفحة التكاملات اختار "رقمي من موبايل أندرويد" وحط اسم المستخدم وكلمة السر. المنصة هتجرب الاتصال قبل الحفظ.'), url('connectors'), t('افتح التكاملات'), can('accounts.manage')],
              [t('ارجع هنا وشغّل الاستقبال'), t('بعد الحفظ هيظهر زرار يخلي الموبايل يبعت أي رسالة جاية للمنصة.'), '', ''],
          ] as $i => $s): ?>
            <li class="rounded-xl border border-ink-200 p-4 flex gap-3">
              <span class="w-8 h-8 shrink-0 rounded-full bg-lime-600 text-white font-bold flex items-center justify-center"><?= $i + 1 ?></span>
              <div><div class="font-medium text-ink-900"><?= e($s[0]) ?></div><p class="text-sm text-ink-600 mt-1"><?= e($s[1]) ?></p>
                <?php if ($s[2] && ($s[4] ?? true)): ?><a class="link text-sm mt-2 inline-flex items-center min-h-[32px]" href="<?= e($s[2]) ?>" <?= strpos($s[2], 'http') === 0 ? 'target="_blank" rel="noopener noreferrer"' : '' ?>><?= e($s[3]) ?></a><?php endif; ?></div>
            </li>
          <?php endforeach; ?>
        </ol>
        <div class="px-6 pb-6 text-xs text-ink-500 space-y-1">
          <p>• <?= e(t('الموبايل لازم يفضل شغال ومتوصل بالنت والشاحن. لو اتقفل، الرسايل بتستنى لحد ما يرجع.')) ?></p>
          <p>• <?= e(t('ده للرسايل بس. المكالمات من رقمك مش مدعومة بالطريقة دي.')) ?></p>
          <p>• <?= e(t('ماتستخدموش في رسايل جماعية كتير: شركات الاتصالات بتوقف الخطوط اللي بتبعت سبام، والمنصة حاطة حد أقصى 20 رسالة في الدقيقة.')) ?></p>
        </div>
      </div>
    <?php return; endif;
    $https = strpos(base_url(), 'https://') === 0;
    ?>
    <div class="ui-head"><div><p><?= e(t('رسائل خط الشركة من هاتف أندرويد المربوط، مع الردود الواردة وحالة كل رسالة.')) ?></p></div></div>
    <div class="grid lg:grid-cols-[300px_minmax(0,1fr)] gap-4 items-start">
      <aside class="card overflow-hidden<?= $phone !== '' ? ' hidden lg:block' : '' ?>">
        <div class="p-3 border-b border-ink-100 space-y-2">
          <?php if ($owner): ?><form method="get" class="flex gap-2"><input type="hidden" name="p" value="sms_mine">
            <div class="flex-1 min-w-0"><input name="to" data-phone="any" required class="input !mt-0 !py-1.5 text-sm" dir="ltr" placeholder="<?= e(t('رقم جديد…')) ?>" aria-label="<?= e(t('رقم جديد…')) ?>"></div><button class="btn-primary !py-1.5 !px-3 self-start" aria-label="<?= e(t('ابدأ محادثة')) ?>"><?= ui_icon('plus', 'w-4 h-4') ?></button></form><?php endif; ?>
          <input type="search" id="sm-q" class="input !mt-0 !py-1.5 text-sm" placeholder="<?= e(t('دوّر في المحادثات…')) ?>" aria-label="<?= e(t('دوّر في المحادثات…')) ?>">
        </div>
        <div id="sm-threads" class="max-h-[70vh] overflow-y-auto">
          <?php if (!$threads): ?><div class="ds-state m-3"><div class="ds-state-ico"><?= ui_icon('chat', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('مفيش رسايل لسه.')) ?></div></div><?php endif; ?>
          <p id="sm-qnone" class="hidden p-4 text-center text-sm text-ink-500" role="status"><?= e(t('مفيش محادثات مطابقة.')) ?></p>
          <?php foreach ($threads as $t): $on = $t['phone'] === $phone; ?>
            <a href="<?= e(url('sms_mine', ['to' => $t['phone']])) ?>"<?= $on ? ' aria-current="true"' : '' ?> data-q="<?= e(mb_strtolower($t['phone'] . ' ' . $t['body'])) ?>" class="sm-th flex gap-3 px-3 py-2.5 border-b border-ink-100 hover:bg-ink-50 <?= $on ? 'bg-brand-50' : '' ?>">
              <span class="w-9 h-9 shrink-0 rounded-full bg-ink-100 text-ink-600 flex items-center justify-center text-xs"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 7 9-7"/></svg></span>
              <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2"><span class="font-medium text-sm text-ink-900 truncate" dir="ltr" style="unicode-bidi:isolate"><?= e($t['phone']) ?></span>
                  <span class="ms-auto text-[11px] text-ink-500"><?= e(fmt_date($t['created_at'], 'd/m H:i')) ?></span></span>
                <span class="flex items-center gap-1"><span class="text-xs text-ink-500 truncate flex-1" dir="auto"><?= $t['direction'] === 'out' ? e(t('أنت: ')) : '' ?><?= e($t['body']) ?></span>
                  <?php if ((int)$t['unread']): ?><span class="rounded-full bg-lime-600 text-white text-[11px] px-1.5"><?= (int)$t['unread'] ?></span><?php endif; ?></span>
              </span>
            </a>
          <?php endforeach; ?>
          <?php if ($hasMore): ?><a class="block p-3 text-center text-sm link" href="<?= e(url('sms_mine', array_filter(['to' => $phone, 'more' => $tPage + 1]))) ?>"><?= e(t('عرض محادثات أقدم')) ?></a><?php endif; ?>
        </div>
      </aside>

      <section class="min-w-0">
        <?php if ($phone === ''): ?>
          <div class="card p-6 space-y-4">
            <div class="flex items-center gap-3">
              <span class="w-12 h-12 rounded-2xl bg-lime-600 text-white flex items-center justify-center text-xs font-bold" aria-hidden="true">SIM</span>
              <div class="flex-1"><div class="font-bold text-ink-900"><?= e(t('الموبايل')) ?></div>
                <div class="text-sm <?= $devErr ? 'text-red-600' : 'text-ink-500' ?>"><?= e($devErr ?: ($device ? trim(($device['name'] ?? '') . ' · ' . t('آخر ظهور: %s', fmt_date($device['lastSeen'] ?? null, 'd/m H:i'))) : t('مفيش موبايل متسجل على الحساب ده لسه.'))) ?></div></div>
            </div>
            <?php if ($owner): ?>
              <div class="rounded-xl border border-ink-200 p-4">
                <div class="font-medium text-ink-900"><?= e(t('استقبال الرسايل في المنصة')) ?><?php if ($hookOn): ?> <span class="badge badge-green"><?= e(t('سُجّل من قبل')) ?></span><?php endif; ?></div>
                <p class="text-sm text-ink-600 mt-1"><?= e(t('دوس هنا مرة واحدة عشان الموبايل يبعت أي SMS جاية لرقمك للمنصة، ويبلغها بحالة الرسايل اللي بتتبعت.')) ?></p>
                <?php if (!$https): ?><p class="text-xs text-amber-700 mt-2"><?= e(t('تنبيه: رابط المنصة مش https، وسحابة التطبيق مش بتقبل غير https. الاستقبال هيشتغل بعد ما الموقع يبقى عليه شهادة SSL.')) ?></p><?php endif; ?>
                <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="hooks"><button class="btn-primary disabled:opacity-50" <?= $https ? '' : 'disabled' ?>><?= e($hookOn ? t('إعادة تسجيل الاستقبال') : t('شغّل الاستقبال')) ?></button></form>
              </div>
            <?php endif; ?>
            <p class="text-sm text-ink-500"><?= e($owner ? t('اختار محادثة من الجنب أو اكتب رقم جديد عشان تبعت.') : t('اختر محادثة من القائمة لقراءتها.')) ?></p>
          </div>
        <?php else: ?>
          <div class="card flex flex-col h-[70vh]">
            <div class="flex items-center gap-3 px-4 py-3 border-b border-ink-100">
              <a class="lg:hidden btn-ghost !px-2" href="<?= e(url('sms_mine')) ?>" aria-label="<?= e(t('كل المحادثات')) ?>"><svg class="w-4 h-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
              <span class="font-bold text-ink-900" dir="ltr" style="unicode-bidi:isolate"><?= e($phone) ?></span>
              <?php if ($opted): ?><span class="badge bg-amber-100 text-amber-800"><?= e(t('طلب إيقاف الرسائل')) ?></span><?php endif; ?>
              <span id="sm-live" role="status" class="text-[11px] text-ink-500 ms-auto"></span>
            </div>
            <div id="sm-msgs" role="log" aria-live="polite" tabindex="0" aria-label="<?= e(t('الرسائل')) ?>" class="flex-1 overflow-y-auto p-4 space-y-2 bg-ink-50"></div>
            <?php if (!preg_match('/^\+\d{7,15}$/', (string)$phone)): ?><div class="border-t border-ink-100 p-3 text-xs text-ink-500"><?= e(t('هذا مرسل باسم، ولا يمكن الرد عليه.')) ?></div><?php elseif (!$owner): ?><div class="border-t border-ink-100 p-3 text-xs text-ink-500"><?= e(t('يمكنك متابعة المحادثات. الإرسال متاح لمن لديه صلاحية الإنفاق على الأرقام.')) ?></div><?php else: ?>
            <form id="sm-form" class="border-t border-ink-100 p-3 flex items-end gap-2">
              <div class="flex-1 min-w-0">
                <textarea id="sm-text" data-ai="polish_reply,sms_short,translate_ctx" rows="2" maxlength="1530" class="input !mt-0 resize-none" dir="auto" aria-label="<?= e(t('الرسالة')) ?>" placeholder="<?= e(t('اكتب رسالتك… (Ctrl+Enter للإرسال)')) ?>"></textarea>
                <div id="sm-count" class="text-[11px] text-ink-500 mt-1"></div>
              </div>
              <button class="btn-primary" id="sm-send"><?= e(t('ابعت')) ?></button>
            </form><?php endif; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>
    <script<?= csp_nz() ?>>window.SMX = <?= json_encode(['csrf' => csrf_token(), 'url' => url('sms_mine'), 'to' => $phone, 'opted' => $opted, 'can' => $owner, 'msgs' => array_map(function ($m) { return ['id' => (int)$m['id'], 'direction' => $m['direction'], 'body' => $m['body'], 'state' => $m['state'], 'error' => $m['error'], 'created_at' => $m['created_at'], 'time' => fmt_date($m['created_at'], 'd/m H:i')]; }, $msgs), 's' => [
      'pending' => t('في الطابور'), 'processed' => t('وصل للموبايل'), 'sent' => t('اتبعتت'), 'delivered' => t('اتسلمت'), 'failed' => t('فشلت'), 'received' => '', 'unknown' => t('النتيجة غير مؤكدة'), 'retry' => t('أعد الإرسال'), 'retryQ' => t('إعادة إرسال هذه الرسالة إلى %s؟'), 'optQ' => t('طلب صاحب هذا الرقم إيقاف الرسائل (STOP). هل تريد إرسال هذه الرسالة رغم ذلك؟'), 'sendQ' => t('الرسالة من %s أجزاء، وكل جزء يُخصم من باقة الخط. هل تريد إرسالها؟'),
      'off' => t('توقف التحديث التلقائي. تأكد من الاتصال بالإنترنت.'), 'gone' => t('انتهت الجلسة. حدّث الصفحة وسجّل الدخول من جديد.'), 'long' => t('الرسالة طويلة: الحد الأقصى 10 أجزاء. اختصر النص أو قسّمه.'),
      'seg' => t('%s حرف · %s رسالة'), 'unicode' => t('عربي: 70 حرف للرسالة'), 'live' => t('بيتحدث تلقائي'), 'err' => t('ما اتبعتتش'),
    ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-sms_mine.js?v=<?= asset_v('assets/ui-sms_mine.js') ?>"></script>
    <?php
});
