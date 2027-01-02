<?php
$err = null;
$z = zernio_or_null($err);
$apiError = null;
$fxd = getenv('UI_FIXTURES');
$fx = $fxd && is_file($fxd . '/sms.json') ? json_decode((string)file_get_contents($fxd . '/sms.json'), true) : null;
$gate = function_exists('smsgate_conf') ? smsgate_conf() : null;
$gateFake = $fxd && is_file($fxd . '/smsgate_fake.php') ? require $fxd . '/smsgate_fake.php' : null; // اختبارات بس

$canSend = can('phone.spend');
$tplKey = 'sms_tpl_' . (int)ws('id');

// قوالب الرسائل: محفوظة للشركة كلها لا في متصفح واحد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['tpl_save', 'tpl_del'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$canSend) { http_response_code(403); exit(json_encode(['ok' => false, 'error' => t('إرسال الرسائل النصية يتطلب صلاحية الإنفاق على الأرقام.')], JSON_UNESCAPED_UNICODE)); }
    $n = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 30); $tx = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 1530); $del = (string)($_POST['id'] ?? '');
    if ($_POST['action'] === 'tpl_save' && ($n === '' || $tx === '')) { http_response_code(422); exit(json_encode(['ok' => false, 'error' => t('اكتب اسم القالب ونصه.')], JSON_UNESCAPED_UNICODE)); }
    $full = false; $dn = '';
    $list = setting_json_edit($tplKey, function ($L) use ($n, $tx, $del, &$full, &$dn) {
        $L = array_values(array_filter((array)$L, 'is_array'));
        if ($_POST['action'] === 'tpl_del') foreach ($L as $x) if (($x['id'] ?? '') === $del) $dn = (string)($x['n'] ?? '');
        if ($_POST['action'] === 'tpl_del') return array_values(array_filter($L, function ($x) use ($del) { return ($x['id'] ?? '') !== $del; }));
        foreach ($L as $x) if (($x['n'] ?? '') === $n && ($x['t'] ?? '') === $tx) return $L; // ضغطتان: القالب نفسه مرة واحدة
        if (count($L) >= 30) { $full = true; return $L; }
        array_unshift($L, ['id' => bin2hex(random_bytes(4)), 'n' => $n, 't' => $tx]); return $L;
    });
    if ($full) { http_response_code(422); exit(json_encode(['ok' => false, 'error' => t('بلغت الحد الأقصى: 30 قالبًا. احذف قالبًا لا تستخدمه أولًا.')], JSON_UNESCAPED_UNICODE)); }
    log_activity($_POST['action'] === 'tpl_del' ? 'sms.tpl_del' : 'sms.tpl_save', $_POST['action'] === 'tpl_del' ? $dn : $n);
    exit(json_encode(['ok' => true, 'list' => $list], JSON_UNESCAPED_UNICODE));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $from = (string)($_POST['from'] ?? '');
    $to = ph_e164((string)($_POST['to'] ?? ''));
    $text = trim(str_replace("\r\n", "\n", (string)($_POST['text'] ?? '')));
    $claim = null;
    if (!$canSend) { flash('error', t('إرسال الرسائل النصية يتطلب صلاحية الإنفاق على الأرقام.')); redirect(url('sms')); }
    $_SESSION['sms_draft'] = ['ws' => (int)ws('id'), 'to' => mb_substr((string)($_POST['to'] ?? ''), 0, 40), 'text' => mb_substr($text, 0, 1530), 'from' => mb_substr($from, 0, 20)];
    try {
        $parts = ph_sms_parts($text)['parts'];
        if ($to === '') {
            flash('error', function_exists('cx_phone') ? t('اكتب رقم المستلم بالصيغة الدولية، مثل %s.', cx_phone()) : t('اكتب رقم المستلم بالصيغة الدولية، مثلاً +14155550100.'));
        } elseif ($text === '') {
            flash('error', t('اكتب الرسالة الأول.'));
        } elseif ($parts > 10) {
            flash('error', t('الرسالة طويلة: الحد الأقصى 10 أجزاء. اختصر النص أو قسّمه.'));
        } elseif ($from === 'mine') {
            // من خط الشركة عن طريق هاتف أندرويد: لا يُحسب على الاشتراك
            if (!$gate) throw new SmsGateException(t('اربط رقمك الأول من تبويب "رقمي".'));
            smsgate_deliver($gate, $to, $text, !empty($_POST['opt_ok']), $gateFake);
            unset($_SESSION['sms_draft']);
            flash('success', t('الرسالة اتبعتت من رقمك. هتلاقيها في تبويب "رقمي".'));
        } elseif (!$z) {
            flash('error', t('لم يُنفّذ الطلب: خدمة الاتصال غير مربوطة بهذه الشركة.'));
        } else {
            $from = ph_e164($from); $row = null;
            foreach (ph_sms_numbers(ph_numbers($z)['numbers'] ?? []) as $n) if (ph_e164((string)($n['phoneNumber'] ?? '')) === $from && $from !== '') $row = $n;
            if (!$row) {
                flash('error', t('اختار رقم من أرقام الشركة اللي بتبعت SMS.'));
            } elseif ($from === $to) {
                flash('error', t('رقم المستلم هو نفسه رقم الإرسال.'));
            } elseif (empty($row['smsSendApproved']) && strpos($to, '+1') === 0) {
                flash('error', t('لا يمكن الإرسال إلى أرقام أمريكا وكندا من هذا الرقم قبل قبول تسجيله (10DLC).'));
            } elseif (empty($_POST['confirm'])) {
                flash('error', t('لازم تعلّم على مربع التأكيد إن الرسالة بتتحسب.'));
            } else {
                $st = ph_sms_stop($z, (int)ws('id'), $to); // طلب إيقاف وصل قبل لحظات، على أي من القناتين، يجب أن يُحترم
                if ($st === 'stop') { $_SESSION['sms_draft']['stop'] = 1; throw new SmsGateException(t('طلب صاحب هذا الرقم إيقاف الرسائل (STOP)، فلم تُرسل الرسالة ولم تُحتسب.')); }
                if ($st !== '') throw new SmsGateException(t('تعذّر التأكد من قائمة من طلبوا إيقاف الرسائل، فلم تُرسل الرسالة ولم تُحتسب. حاول بعد قليل.'));
                $sig = $from . '|' . $to . '|' . $text;
                if (!ph_claim('sms', $sig, 180)) throw new SmsGateException(t('أُرسلت الرسالة نفسها إلى هذا الرقم قبل لحظات. راجع المحادثة قبل تكرارها، فكل إرسال يُحتسب.'));
                if (!ph_quota('sms', 30, 60)) { ph_unclaim('sms', $sig); throw new SmsGateException(t('أرسلت رسائل كثيرة خلال دقيقة. انتظر قليلًا ثم تابع.')); }
                $claim = $sig;
                sess_free(function () use ($z, $from, $to, $text) { return ph_send_sms($z, $from, $to, $text); });
                unset($_SESSION['sms_draft']);
                log_activity('sms.send', $from . ' -> ' . $to . ' · ' . $parts . ' SMS');
                flash('success', t('الرسالة اتبعتت. الرد هيظهر في صندوق الرسائل.'));
            }
        }
    } catch (SmsGateException $ex) {
        if ($ex->ask) $_SESSION['sms_draft']['stop'] = $ex->ask; // الصفحة تعرض التأكيد الصريح في المحاولة التالية
        flash('error', $ex->getMessage());
    } catch (ZernioException $ex) {
        if ($claim !== null) { if (ph_unknown($ex)) log_activity('sms.unknown', $from . ' -> ' . $to); else ph_unclaim('sms', $claim); }
        flash('error', ph_err($ex, $claim !== null));
    } catch (Throwable $ex) {
        error_log('sms send: ' . $ex->getMessage());
        flash('error', t('حدث خطأ غير متوقع. راجع المحادثات قبل إعادة الإرسال.'));
    }
    redirect(url('sms'));
}

$numbers = [];
$smsNumbers = [];
$convs = [];
$imsg = [];
$regs = [];
$optOuts = [];
$rcs = [];
$partial = [];
$failed = [];
if ($fx) {
    foreach (['numbers', 'convs', 'imsg', 'regs', 'optOuts', 'rcs'] as $k) $$k = $fx[$k] ?? [];
    $smsNumbers = ph_sms_numbers($numbers);
} elseif ($z) {
    try {
        if (method_exists($z, 'prefetch')) $z->prefetch(array_merge([['/v1/phone-numbers', ['profileId' => zernio_profile()]], ['/v1/sms/registrations'], ['/v1/sms/opt-outs', ['limit' => 500]], ['/v1/rcs/agents']], array_map(function ($p) { return ['/v1/inbox/conversations', ['profileId' => zernio_profile(), 'platform' => $p, 'limit' => 30]]; }, ['sms', 'imessage'])));
        $numbers = ph_numbers($z)['numbers'] ?? [];
        $smsNumbers = ph_sms_numbers($numbers);
    } catch (ZernioException $ex) {
        $apiError = ph_err($ex);
    }
    if (!$apiError) {
        // كل جزء لوحده: لو واحد فشل الباقي يظهر
        foreach ([
            'convs' => function () use ($z) { return ph_conversations($z, 'sms'); },
            'imsg' => function () use ($z) { return ph_conversations($z, 'imessage'); },
            'regs' => function () use ($z) { return ph_registrations($z); },
            'optOuts' => function () use ($z) { return ph_opt_outs($z, 500)['optOuts'] ?? []; },
            'rcs' => function () use ($z) { return ph_rcs_agents($z); },
        ] as $k => $fn) {
            try {
                $$k = $fn();
            } catch (ZernioException $ex) {
                $partial[] = ph_err($ex); $failed[$k] = 1;
            }
        }
    }
}

// تحميل قايمة الإلغاء CSV
if (!empty($_GET['csv'])) {
    if (!$canSend) { flash('error', t('تنزيل هذه القائمة يتطلب صلاحية الإنفاق على الأرقام.')); redirect(url('sms')); }
    if ((!$z && !$fx) || $apiError || !empty($failed['optOuts'])) { flash('error', t('تعذّر تحميل القائمة الآن. حاول مرة أخرى بعد قليل.')); redirect(url('sms')); }
    if ($z && !$fx) { // القائمة كاملة أو لا ملف: ملف ناقص يُستعمل قائمة حظر أخطر من عدم وجوده
        $nc = Zernio::$noCache; Zernio::$noCache = true;
        try { $optOuts = ph_opt_outs($z, 5000)['optOuts'] ?? null; if (Zernio::$lastStale) $optOuts = null; } catch (ZernioException $ex) { $optOuts = null; } finally { Zernio::$noCache = $nc; }
        if (!is_array($optOuts)) { flash('error', t('تعذّر تحميل القائمة الآن. حاول مرة أخرى بعد قليل.')); redirect(url('sms')); }
        if (count($optOuts) >= 5000) { flash('error', t('القائمة أكبر من 5000 رقم، فلم يُنزَّل ملف ناقص. نزّلها من حساب خدمة الأرقام.')); redirect(url('sms')); }
    }
    foreach ($gate ? smsgate_opt_list((int)ws('id')) : [] as $ph => $at) $optOuts[] = ['phoneNumber' => (string)$ph, 'optedOutAt' => $at, 'keyword' => 'STOP', 'from' => t('رقمي')];
    log_activity('sms.optouts_export', (string)count($optOuts));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sms-opt-outs.csv"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); // لتظهر الحروف العربية صحيحة في Excel
    fputcsv($out, csv_safe(['phone_number', 'opted_out_at', 'keyword', 'our_number']));
    foreach ($optOuts as $o) {
        fputcsv($out, csv_safe([$o['phoneNumber'] ?? '', $o['optedOutAt'] ?? '', $o['keyword'] ?? '', $o['from'] ?? '']));
    }
    exit;
}

$mineThreads = $gate ? smsgate_threads((int)ws('id'), 50) : [];
$gateOpt = $gate && $canSend ? array_map('strval', array_keys(smsgate_opt_list((int)ws('id')))) : [];
$draft = (array)($_SESSION['sms_draft'] ?? []); if ((int)($draft['ws'] ?? 0) !== (int)ws('id')) $draft = [];
if (!$draft && isset($_GET['from'])) $draft = ['to' => '', 'text' => '', 'from' => ph_e164((string)$_GET['from'])];
$convs = array_values(array_filter((array)$convs, function ($c) { return !function_exists('acc_ok') || empty($c['accountId']) || acc_ok((string)$c['accountId']); }));
$imsg = array_values(array_filter((array)$imsg, function ($c) { return !function_exists('acc_ok') || empty($c['accountId']) || acc_ok((string)$c['accountId']); }));
if (isset($_GET['to']) && ($draft['text'] ?? '') === '') $draft = ['to' => mb_substr(preg_replace('/[^\d+ ]/', '', ph_digits((string)$_GET['to'])), 0, 30), 'text' => '', 'from' => ph_e164((string)($_GET['from'] ?? ''))]; // جاي من بطاقة العميل
unset($_SESSION['sms_draft']);

render(t('رسايل SMS'), 'sms', function () use ($z, $fx, $gate, $apiError, $numbers, $smsNumbers, $convs, $imsg, $regs, $optOuts, $rcs, $partial, $failed, $draft, $mineThreads, $tplKey, $gateOpt) {
    if (!$z && !$fx && !$gate) { no_api_box(); return; }
    if ($apiError && !$gate) { ph_error_state($apiError); return; }
    if ($apiError) $partial[] = $apiError; // خط الموبايل شغال من غير Zernio
    foreach (array_unique($partial) as $p) { echo '<div class="mb-3" role="alert">'; error_box($p); echo '</div>'; }
    if (!$numbers && !$gate) { ph_empty_numbers('sms'); return; }
    $owner = can('phone.spend');
    $approved = count(array_filter($smsNumbers, function ($n) { return !empty($n['smsSendApproved']); }));
    $unread = array_sum(array_map(function ($t) { return (int)$t['unread']; }, $mineThreads));
    // كل المحادثات في قايمة واحدة
    $all = [];
    $inboxOk = can('inbox.reply');
    foreach (array_merge($convs, $imsg) as $c) $all[] = ['ch' => ($c['platform'] ?? '') === 'imessage' ? 'imessage' : 'sms', 'name' => (string)($c['participantName'] ?? $c['participantUsername'] ?? ''), 'last' => (string)($c['lastMessage'] ?? ''), 'at' => (int)strtotime((string)($c['updatedTime'] ?? '')), 'href' => $inboxOk ? url('inbox', ['c' => $c['id'] ?? '', 'a' => $c['accountId'] ?? '']) : '', 'unread' => 0];
    foreach ($mineThreads as $t) $all[] = ['ch' => 'mine', 'name' => (string)$t['phone'], 'last' => ($t['direction'] === 'out' ? t('أنت: ') : '') . $t['body'], 'at' => (int)strtotime((string)$t['created_at']), 'href' => url('sms_mine', ['to' => $t['phone']]), 'unread' => (int)$t['unread']];
    usort($all, function ($a, $b) { return $b['at'] <=> $a['at']; });
    $more = count($convs) >= 30 || count($imsg) >= 30 || count($mineThreads) >= 50;
    $chLabel = ['sms' => 'SMS', 'imessage' => 'iMessage', 'mine' => t('رقمي')];
    $chCls = ['sms' => 'bg-brand-50 text-brand-700', 'imessage' => 'bg-cyan-50 text-cyan-700', 'mine' => 'bg-lime-50 text-lime-700'];
    $tile = function (string $label, string $value, string $sub = '', string $tone = '') {
        echo '<div class="ui-kpi"><b' . ($tone === 'warn' ? ' class="!text-amber-700"' : '') . '><bdi dir="ltr">' . e($value) . '</bdi></b><span class="block">' . e($label) . '</span>' . ($sub !== '' ? '<span class="block">' . e($sub) . '</span>' : '') . '</div>';
    };
    $regPending = count(array_filter($regs, function ($r) { return in_array($r['status'] ?? '', ['pending', 'requested', 'changes_requested', 'rejected'], true) || !empty($r['awaitingOtp']); }));
    ?>
    <div class="ui-head"><div><p><?= e(t('إرسال الرسائل النصية ومتابعة الردود وطلبات الإيقاف في مكان واحد.')) ?></p></div></div>
    <div class="ui-kpis">
      <?php
      $tile(t('أرقام بتبعت SMS'), $approved . ' / ' . count($smsNumbers), $gate ? t('+ رقمك من الموبايل') : '');
      $tile(t('المحادثات'), count($all) . ($more ? '+' : ''), $unread ? t('%s رسالة جديدة على رقمك', $unread) : ($more ? t('أحدث المحادثات فقط') : ''));
      $tile(t('لغوا الاشتراك'), !empty($failed['optOuts']) ? '-' : count($optOuts) . (count($optOuts) >= 500 ? '+' : ''), t('مش هيوصلهم رسايل'));
      $tile(t('تسجيلات محتاجة متابعة'), !empty($failed['regs']) ? '-' : (string)$regPending, !empty($failed['regs']) ? t('تعذّر التحميل') : ($regPending ? t('شوف قسم التسجيل') : t('كله تمام')), $regPending ? 'warn' : '');
      ?>
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] xl:grid-cols-[420px_minmax(0,1fr)] gap-6 items-start">
      <div class="space-y-6 min-w-0">
        <?php /* ---------- الإرسال ---------- */ ?>
        <div class="card p-5" id="sms-compose">
          <h2 class="font-bold text-ink-900 mb-4"><?= e(t('ابعت SMS جديدة')) ?></h2>
          <?php if (!$owner): ?>
            <p class="text-sm text-ink-600"><?= e(t('يمكنك متابعة المحادثات. الإرسال متاح لمن لديه صلاحية الإنفاق على الأرقام.')) ?></p>
          <?php elseif (!$smsNumbers && !$gate): ?>
            <p class="text-sm text-amber-700"><?= e(t('مفيش رقم من أرقام الشركة شغال عليه SMS. فعّل الـ SMS على رقم من لوحة التكامل أو اشتري رقم بيبعت SMS.')) ?></p>
            <a class="link text-sm" href="<?= e(url('sms_mine')) ?>"><?= e(t('أو ابعت من رقمك نفسه ←')) ?></a>
          <?php else: ?>
            <form method="post" id="sms-form" data-fx-reload data-guard class="space-y-4">
              <?= csrf_field() ?>
              <div>
                <span class="label" id="sms-fl"><?= e(t('من رقم')) ?></span>
                <div class="grid gap-2" role="radiogroup" aria-labelledby="sms-fl">
                  <?php $mineNums = array_map(function ($n) { return ph_e164((string)$n['phoneNumber']); }, $smsNumbers); $pick = ($draft['from'] ?? '') === 'mine' && $gate ? 'mine' : (in_array(ph_e164((string)($draft['from'] ?? '')), $mineNums, true) ? ph_e164((string)$draft['from']) : ($mineNums[0] ?? 'mine'));
                  foreach ($smsNumbers as $n): $v = (string)$n['phoneNumber']; $chk = $pick === ph_e164($v); ?>
                    <label class="cursor-pointer"><input type="radio" name="from" value="<?= e($v) ?>" data-kind="paid" class="peer sr-only" <?= $chk ? 'checked' : '' ?>>
                      <span class="flex items-center gap-3 rounded-xl border border-ink-200 px-3 py-2 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:ring-2 peer-checked:ring-brand-200 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 transition">
                        <span class="text-lg"><?= country_flag((string)($n['country'] ?? '')) ?></span>
                        <span class="flex-1 min-w-0"><span class="block font-medium text-ink-900 text-sm" dir="ltr" style="text-align:start"><?= e($v) ?></span>
                          <span class="block text-[11px] <?= empty($n['smsSendApproved']) ? 'text-amber-700' : 'text-ink-500' ?>"><?= e(empty($n['smsSendApproved']) ? t('مستني تسجيل') : t('رقم الشركة · بيتحسب على الاشتراك')) ?></span></span>
                      </span></label>
                  <?php endforeach; ?>
                  <?php if ($gate): ?>
                    <label class="cursor-pointer"><input type="radio" name="from" value="mine" data-kind="mine" class="peer sr-only" <?= $pick === 'mine' ? 'checked' : '' ?>>
                      <span class="flex items-center gap-3 rounded-xl border border-ink-200 px-3 py-2 peer-checked:border-lime-600 peer-checked:bg-lime-50 peer-checked:ring-2 peer-checked:ring-lime-200 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 transition">
                        <span class="w-7 h-7 rounded-lg bg-lime-700 text-white text-[11px] font-bold flex items-center justify-center">SIM</span>
                        <span class="flex-1 min-w-0"><span class="block font-medium text-ink-900 text-sm"><?= e(t('رقمي (من الموبايل)')) ?></span><span class="block text-[11px] text-ink-500"><?= e(t('من باقة الخط نفسه · مش بيتحسب على الاشتراك')) ?></span></span>
                      </span></label>
                  <?php endif; ?>
                </div>
              </div>
              <label class="block"><span class="label"><?= e(t('إلى رقم')) ?></span>
                <input name="to" id="sms-to" required data-phone="mobile" data-phone-req class="input" dir="ltr" value="<?= e($draft['to'] ?? '') ?>"></label>
              <p id="sms-opt" role="status" class="text-xs text-amber-700 -mt-2" style="display:none"></p><input type="hidden" name="opt_ok" id="sms-optok" value="">
              <div>
                <div class="flex items-center gap-2 mb-1"><label for="smsText" class="label !mb-0 me-auto"><?= e(t('الرسالة')) ?></label><div id="sms-tpl" class="flex flex-wrap gap-1"></div></div>
                <textarea data-ai="sms_short,improve,translate_en,translate_ar" name="text" id="smsText" required maxlength="1530" rows="4" class="input" dir="auto"><?= e($draft['text'] ?? '') ?></textarea>
                <div class="flex flex-wrap items-center gap-2 mt-1.5">
                  <div class="flex gap-0.5" id="sms-segs" aria-hidden="true"></div>
                  <span id="smsCount" class="text-xs text-ink-500" aria-live="polite"></span>
                  <button type="button" id="sms-stop" class="ms-auto text-xs link"><?= e(t('+ جملة الإلغاء')) ?></button>
                  <button type="button" id="sms-save" class="text-xs link"><?= e(t('احفظ كقالب')) ?></button>
                </div>
                <p id="sms-uni" class="text-[11px] text-amber-700 mt-1" style="display:none"></p>
              </div>
              <div class="rounded-2xl bg-ink-50 p-4">
                <div class="text-[11px] text-ink-500 mb-2"><?= e(t('معاينة على موبايل المستلم')) ?></div>
                <div class="max-w-[260px] rounded-2xl rounded-ss-sm bg-white border border-ink-200 px-3.5 py-2 text-sm text-ink-900 whitespace-pre-wrap break-words min-h-[2.5rem]" id="sms-prev" dir="auto"></div>
              </div>
              <label id="sms-paid" class="flex items-start gap-2 text-sm p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900"><input type="checkbox" name="confirm" value="1" class="mt-1">
                <span><?= e(t('فاهم إن الرسالة بتتحسب، وإن المستلم وافق يستقبل رسايل مننا.')) ?></span></label>
              <button class="btn-primary w-full" id="sms-go"><?= e(t('ابعت')) ?></button>
            </form>
          <?php endif; ?>
        </div>

        <?php /* ---------- التسجيل ---------- */ ?>
        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-1"><?= e(t('تسجيل الـ SMS عند شركات المحمول (10DLC)')) ?></h2>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('عشان تبعت لأرقام أمريكية لازم الشركة والحملة يتسجلوا الأول. التسجيل بيتعمل من لوحة التكامل لأنه محتاج ورق ومراجعة.')) ?></p>
          <?php if (!$regs): ?><p class="text-sm text-ink-500"><?= e(!empty($failed['regs']) ? t('تعذّر التحميل') : t('مفيش تسجيلات لسه. لو هتبعت لأمريكا، ابدأ التسجيل من لوحة التكامل.')) ?></p><?php endif; ?>
          <?php foreach ($regs as $r):
            $s = (string)($r['status'] ?? '');
            $stage = $s === 'approved' ? 3 : (in_array($s, ['pending', 'requested', 'changes_requested', 'rejected'], true) ? 2 : 1);
            $bad = in_array($s, ['rejected', 'changes_requested'], true);
            $msg = '';
            if (!empty($r['awaitingOtp'])) $msg = t('صاحب النشاط لازم يدخل كود التأكيد اللي وصله على الموبايل.');
            elseif ($s === 'changes_requested') $msg = t('المراجع طالب تعديلات: %s', (string)($r['adminReviewNote'] ?? ''));
            elseif ($s === 'rejected') $msg = t('اترفض: %s. تقدر تعمل طعن أو تعدل من لوحة التكامل.', (string)($r['declineReason'] ?? ''));
            elseif ($s === 'pending' || $s === 'requested') $msg = t('تحت المراجعة، بتاخد عادة من أيام لأسبوعين.');
            $rt = ['brand' => t('تسجيل الشركة'), 'campaign' => t('تسجيل الحملة'), '10dlc' => t('تسجيل 10DLC'), 'toll_free' => t('تسجيل رقم مجاني للمتصل')];
          ?>
            <div class="rounded-xl border <?= $bad ? 'border-amber-200' : 'border-ink-200' ?> p-3 mt-3 text-sm">
              <div class="flex items-center justify-between gap-2"><span class="font-medium text-ink-900"><?= e($r['displayName'] ?? $rt[strtolower((string)($r['registrationType'] ?? ''))] ?? t('تسجيل SMS')) ?></span><?= ph_reg_status_badge($s) ?></div>
              <div class="text-xs text-ink-500 mt-1" dir="ltr" style="text-align:start"><?= e(implode(', ', (array)($r['phoneNumbers'] ?? []))) ?></div>
              <div class="flex items-center gap-2 mt-3 text-[11px]">
                <?php foreach ([1 => t('اتقدم'), 2 => t('مراجعة'), 3 => t('مقبول')] as $k => $l): ?>
                  <span class="flex items-center gap-1 <?= $k <= $stage ? ($bad && $k === 2 ? 'text-amber-700 font-medium' : 'text-brand-700 font-medium') : 'text-ink-400' ?>"><span class="w-5 h-5 rounded-full text-[11px] flex items-center justify-center <?= $k < $stage ? 'bg-brand-600 text-white' : ($k === $stage ? ($bad ? 'bg-amber-500 text-white' : 'ring-2 ring-brand-600') : 'bg-ink-100') ?>"><?= $k < $stage ? '✓' : $k ?></span><?= e($l) ?></span>
                  <?php if ($k < 3): ?><span class="flex-1 h-0.5 <?= $k < $stage ? 'bg-brand-600' : 'bg-ink-100' ?>"></span><?php endif; ?>
                <?php endforeach; ?>
              </div>
              <?php if ($msg): ?><p class="text-xs text-amber-700 mt-2"><?= e($msg) ?></p><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="space-y-6 min-w-0">
        <?php /* ---------- المحادثات ---------- */ ?>
        <div class="card overflow-hidden">
          <div class="p-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
            <h2 class="font-bold text-ink-900 me-auto"><?= e(t('المحادثات')) ?></h2>
            <div id="cv-chips" class="flex gap-1 text-xs">
              <?php foreach (['' => t('الكل'), 'sms' => 'SMS', 'imessage' => 'iMessage', 'mine' => t('رقمي')] as $k => $l): if ($k === 'mine' && !$gate) continue; ?>
                <button type="button" data-ch="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>" class="rounded-full px-3 min-h-[36px] <?= $k === '' ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100' ?>"><?= e($l) ?></button>
              <?php endforeach; ?>
            </div>
            <input type="search" id="cv-q" class="input !mt-0 !py-1.5 text-sm w-full" placeholder="<?= e(t('دوّر بالاسم أو الرقم أو الكلام…')) ?>" aria-label="<?= e(t('دوّر بالاسم أو الرقم أو الكلام…')) ?>">
          </div>
          <div id="cv-list" class="max-h-[34rem] overflow-y-auto">
            <?php if (!$all): ?><div class="ds-state m-4"><div class="ds-state-ico"><?= ui_icon('chat', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(!empty($failed['convs']) ? t('تعذّر تحميل المحادثات الآن. حدّث الصفحة بعد قليل.') : t('مفيش محادثات لسه. الرسايل اللي بتبعتها والردود هتظهر هنا وفي صندوق الرسائل.')) ?></div></div><?php endif; ?>
            <?php foreach ($all as $c): $tg = $c['href'] !== '' ? 'a' : 'div'; if ($c['name'] === '') $c['name'] = t('رقم غير معروف'); ?>
              <<?= $tg ?><?= $tg === 'a' ? ' href="' . e($c['href']) . '"' : '' ?> data-ch="<?= e($c['ch']) ?>" data-q="<?= e(mb_strtolower($c['name'] . ' ' . $c['last'])) ?>" class="cv flex items-center gap-3 px-4 py-3 border-b border-ink-100 last:border-0 hover:bg-ink-50">
                <span class="w-10 h-10 shrink-0 rounded-full bg-ink-100 text-ink-600 flex items-center justify-center font-bold"><?= e(mb_strtoupper(mb_substr(ltrim($c['name'], '+') ?: '?', 0, 1))) ?></span>
                <span class="min-w-0 flex-1">
                  <span class="flex items-center gap-2"><span class="font-medium text-ink-900 truncate" dir="auto"><?= e($c['name']) ?></span>
                    <span class="rounded-full text-[11px] px-1.5 py-0.5 <?= $chCls[$c['ch']] ?>"><?= e($chLabel[$c['ch']]) ?></span>
                    <span class="ms-auto text-[11px] text-ink-500 whitespace-nowrap"><?= e($c['at'] ? fmt_date(date('c', $c['at']), 'd/m H:i') : '') ?></span></span>
                  <span class="flex items-center gap-2"><span class="text-sm text-ink-500 truncate flex-1" dir="auto"><?= e($c['last']) ?></span>
                    <?php if ($c['unread']): ?><span class="rounded-full bg-lime-700 text-white text-[11px] px-1.5"><?= $c['unread'] ?></span><?php endif; ?></span>
                </span>
              </<?= $tg ?>>
            <?php endforeach; ?>
            <p id="cv-none" role="status" class="p-6 text-sm text-ink-500 text-center" style="display:none"><?= e(t('مفيش محادثات مطابقة.')) ?></p>
          </div>
          <div class="p-3 border-t border-ink-100 flex gap-3 text-sm"><?php if ($inboxOk): ?><a class="link" href="<?= e(url('inbox')) ?>"><?= e(t('افتح صندوق الرسائل')) ?></a><?php endif; ?><?php if ($gate): ?><a class="link" href="<?= e(url('sms_mine')) ?>"><?= e(t('محادثات رقمي')) ?></a><?php endif; ?></div>
        </div>

        <?php /* ---------- لغوا الاشتراك ---------- */ ?>
        <div class="card p-5">
          <div class="flex items-center gap-2 mb-1"><h2 class="font-bold text-ink-900 me-auto"><?= e(t('الناس اللي لغت الاشتراك')) ?></h2>
            <?php if ($optOuts && $owner): ?><a class="btn-ghost !py-1 text-xs" href="<?= e(url('sms', ['csv' => 1])) ?>"><?= e(t('نزّل القايمة (CSV)')) ?></a><?php endif; ?></div>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('أي حد يرد بكلمة STOP بيتشال من الإرسال تلقائياً، ولو حاولت تبعتله الرسالة هترفض. بيرجع بس لو رد بكلمة START.')) ?></p>
          <?php if (!$optOuts): ?><p class="text-sm text-ink-500"><?= e(!empty($failed['optOuts']) ? t('تعذّر تحميل القائمة الآن. حاول مرة أخرى بعد قليل.') : t('محدش لغى الاشتراك.')) ?></p><?php elseif (!$owner): ?><p class="text-sm text-ink-500"><?= e(t('الأرقام نفسها ظاهرة لمن يرسل الرسائل فقط.')) ?></p><?php else: ?>
            <?php if (count($optOuts) >= 500): ?><p class="text-xs text-amber-700 mb-2"><?= e(t('المعروض أحدث 500 رقم فقط.')) ?></p><?php endif; ?>
            <?php if (count($optOuts) > 6): ?><input type="search" id="oo-q" class="input !mt-0 !py-1.5 text-sm mb-2" dir="ltr" placeholder="+1…" aria-label="<?= e(t('ابحث برقم')) ?>"><?php endif; ?>
            <div class="max-h-60 overflow-y-auto divide-y divide-ink-100" id="oo-list">
              <?php foreach ($optOuts as $o): ?>
                <div class="oo text-sm flex justify-between gap-2 py-1.5" data-q="<?= e(preg_replace('/\D/', '', (string)($o['phoneNumber'] ?? ''))) ?>">
                  <span dir="ltr" style="unicode-bidi:isolate"><?= e($o['phoneNumber'] ?? '') ?></span>
                  <span class="text-xs text-ink-500"><span class="rounded bg-ink-100 px-1.5 py-0.5 me-1"><?= e($o['keyword'] ?? '') ?></span><?= e(fmt_date($o['optedOutAt'] ?? null, 'd/m/Y')) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-2"><?= e(t('رسايل RCS (رسايل غنية على أندرويد)')) ?></h2>
          <?php if (!$rcs): ?>
            <p class="text-sm text-ink-500"><?= e(!empty($failed['rcs']) ? t('تعذّر التحميل') : t('مفيش حساب RCS. ده محتاج طلب وموافقة من جوجل وشركات المحمول، وبيتعمل من لوحة التكامل.')) ?></p>
          <?php else: foreach ($rcs as $a): ?>
            <div class="text-sm flex justify-between gap-2 py-1"><span><?= e($a['displayName'] ?? $a['name'] ?? t('حساب RCS')) ?></span><?= ph_reg_status_badge((string)($a['status'] ?? $a['launchStatus'] ?? '')) ?></div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
    <script<?= csp_nz() ?>>window.SMSX = <?= json_encode(['ws' => (int)ws('id'), 'url' => url('sms'), 'csrf' => csrf_token(), 'tpl' => $owner ? array_values((array)(json_decode((string)setting($tplKey, '[]'), true) ?: [])) : [], 'opt' => !$owner ? [] : array_values(array_filter(array_map(function ($o) { return preg_replace('/\D/', '', (string)($o['phoneNumber'] ?? '')); }, array_merge($optOuts, array_map(function ($p) { return ['phoneNumber' => $p]; }, array_merge($gateOpt, !empty($draft['stop']) ? [ph_e164((string)$draft['to'])] : [])))))), 's' => [
      'count' => t('%s حرف · %s رسالة'), 'uni' => t('فيه حروف عربي أو رموز، فالرسالة الواحدة 70 حرف بس بدل 160.'), 'stop' => t('للإلغاء ابعت STOP'),
      'saved' => t('اتحفظ القالب'), 'tplName' => t('اسم القالب؟'), 'del' => t('امسح'), 'delAsk' => t('حذف القالب «%s» من قوالب الشركة؟'), 'err' => t('تعذّر الحفظ. حاول مرة أخرى.'), 'long' => t('الرسالة طويلة: الحد الأقصى 10 أجزاء. اختصر النص أو قسّمه.'), 'paidQ' => t('ستُرسل الرسالة إلى %s وتُحتسب %s جزء SMS. هل تريد المتابعة؟'), 'mineQ' => t('ستُرسل الرسالة إلى %s من خطك (%s جزء SMS). هل تريد المتابعة؟'), 'blocked' => t('طلب صاحب هذا الرقم إيقاف الرسائل (STOP)، ولا يمكن مراسلته من أرقام الشركة.'), 'many' => t('الرسالة هتتقسم على %s رسايل وكل واحدة بتتحسب.'),
      'optMine' => (int)($draft['stop'] ?? 0) === 2 ? t('تعذّر التأكد من قائمة من طلبوا إيقاف الرسائل لهذا الرقم.') : t('تنبيه: الرقم ده لغى الاشتراك (STOP) قبل كده. هيتبعت عادي من خطك.'), 'optConfirm' => (int)($draft['stop'] ?? 0) === 2 ? t('تعذّر التأكد من قائمة من طلبوا إيقاف الرسائل لهذا الرقم.') : t('الرقم ده لغى الاشتراك قبل كده.'),
    ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-sms.js?v=<?= asset_v('assets/ui-sms.js') ?>"></script>
    <?php
});
