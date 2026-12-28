<?php
/** البريد: وارد Microsoft الشخصي لصاحبه وحده، والمشترك لأعضاء الشركة */
$uid = (int)(current_user()['id'] ?? 0); $aj = (string)($_GET['ajax'] ?? '');
if (!empty($_SESSION['impersonator'])) {
    $m = t('البريد الشخصي لا يُفتح أثناء الدخول بحساب شخص آخر.');
    if ($aj !== '') { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['error' => $m], JSON_UNESCAPED_UNICODE)); }
    flash('error', $m); redirect(url('dashboard'));
}
header('Cache-Control: no-store, private');
$boxes = mi_all($uid, (int)ws('id')); $em = (string)($_GET['box'] ?? ''); $box = $boxes[0] ?? null;
foreach ($boxes as $b) if ($em !== '' && $b['k'] === $em) $box = $b;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8'); $out = function (array $a) { exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
    $act = (string)($_POST['action'] ?? ''); if (!in_array($act, ['send', 'note_add', 'note_del', 'lead_add'], true)) $out(['error' => t('طلب غير صحيح.')]);
    $bk = (string)($_POST['box'] ?? ''); $bx = null; foreach ($boxes as $b) if ($b['k'] === $bk) $bx = $b;
    if (!$bx) $out(['error' => t('لم يعد هذا البريد متاحًا لك. حدّث الصفحة.')]);
    if ($act !== 'send') {
        try {
            if ($act === 'lead_add') { $l = ms_lead_add($_POST); $out(['ok' => true, 'lead' => ms_lead((string)$l['email']), 'merged' => !empty($l['merged'])]); }
            foreach (['ck', 'body', 'id'] as $k) if (isset($_POST[$k]) && !is_string($_POST[$k])) throw new RuntimeException(t('طلب غير صحيح.')); $ck = (string)($_POST['ck'] ?? ''); if (!preg_match('/^[a-f0-9]{40}$/', $ck)) throw new RuntimeException(t('طلب غير صحيح.'));
            if ($act === 'note_add') ms_note_add((int)ws('id'), $bx['id'], $ck, (string)($_POST['body'] ?? '')); else ms_note_del((int)ws('id'), $bx['id'], (int)($_POST['id'] ?? 0));
            $out(['ok' => true, 'notes' => ms_notes((int)ws('id'), $bx['id'], $ck)]);
        } catch (PDOException $e) { error_log('mail_side: ' . $e->getMessage()); $out(['error' => t('تعذّر الحفظ. حاول مرة أخرى.')]); } catch (RuntimeException $e) { $out(['error' => $e->getMessage()]); }
    }
    $fl = []; foreach ((array)($_FILES['att']['tmp_name'] ?? []) as $i => $tmp) {
        if ((int)$_FILES['att']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ((int)$_FILES['att']['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) $out(['error' => t('لم يكتمل رفع مرفق. حاول مرة أخرى.')]);
        $fl[] = ['tmp' => $tmp, 'size' => (int)$_FILES['att']['size'][$i], 'name' => mb_substr(basename((string)$_FILES['att']['name'][$i]), 0, 200)];
    }
    $nc = (string)($_POST['nonce'] ?? ''); if (!preg_match('/^[a-z0-9]{12,40}$/', $nc)) $out(['error' => t('طلب غير صحيح.')]);
    if (isset($_SESSION['mi_sent'][$nc])) $out($_SESSION['mi_sent'][$nc] === 1 ? ['ok' => true] : ['error' => t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة أُرسلت. راجع «العناصر المرسلة» في Outlook قبل أن تعيد الإرسال.'), 'maybe' => true]); // الضغطة نفسها وصلت مرتين: لا تُرسل ثانية
    $lg = array_filter((array)($_SESSION['mi_log'] ?? []), function ($x) { return $x > time() - 3600; }); if (count($lg) >= 60) $out(['error' => t('أرسلت رسائل كثيرة خلال ساعة. انتظر قليلًا ثم حاول مرة أخرى.')]);
    $_SESSION['mi_sent'] = array_slice((array)($_SESSION['mi_sent'] ?? []), -30, null, true) + [$nc => 2]; /* 2 = لم تتأكد بعد */ $_SESSION['mi_log'] = array_merge(array_values($lg), [time()]);
    @set_time_limit(90); ignore_user_abort(true);
    try { mi_send($bx['id'], $bx['em'], $_POST, $fl); }
    catch (Throwable $e) { if ($e->getCode() !== 1) unset($_SESSION['mi_sent'][$nc]); $out(['error' => $e->getMessage(), 'maybe' => $e->getCode() === 1]); }
    $_SESSION['mi_sent'][$nc] = 1; log_activity('mail.send', $bx['em']); $out(['ok' => true]);
}

if ($aj !== '') {
    header('Content-Type: application/json; charset=utf-8'); session_write_close(); // Microsoft قد تتأخر، فلا نعطل بقية الصفحات
    try {
        if ($em !== '' && (!$box || $box['k'] !== $em)) throw new RuntimeException(t('لم يعد هذا البريد متاحًا لك. حدّث الصفحة.')); // لا نعرض صندوقًا آخر مكانه
        if (!$box) throw new RuntimeException(t('اربط إيميلك من «حسابي» أولًا.'));
        $r = (string)($_GET['r'] ?? 'today'); if (!in_array($r, ['today', 'yesterday', 'week'], true)) $r = 'today';
        $o = $aj === 'open' ? mi_open($box['id'], $box['em'], (string)($_GET['id'] ?? '')) : mi_list($box['id'], $box['em'], $r, max(0, min(2000, (int)($_GET['skip'] ?? 0))));
    } catch (Throwable $e) { $o = ['error' => $e->getMessage()]; }
    exit(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$T = ['nt' => $box && $box['sh'] ? t('ملاحظات الفريق') : t('ملاحظاتي'), 'nd' => $box && $box['sh'] ? t('يراها أعضاء الشركة فقط، ولا تصل إلى المرسل.') : t('لا يراها غيرك، ولا تصل إلى المرسل. تبقى محفوظة إن ألغيت ربط بريدك ثم أعدته.'), 'na' => t('إضافة ملاحظة'), 'np' => t('اكتب ملاحظة'), 'nx' => t('حذف الملاحظة'), 'nq' => t('هل تريد حذف هذه الملاحظة؟'), 'nn' => t('ملاحظات: %s'), 'lt' => t('ملف العميل'), 'lo' => t('فتح ملف العميل'), 'll' => t('هذا المرسل مسجّل لدى زميل آخر.'), 'ln' => t('هذا المرسل ليس في قائمة عملائك.'), 'la' => t('إضافة المرسل إلى العملاء'), 'ls' => t('راجع البيانات التي وجدناها في الرسالة، ثم احفظ.'), 'lv' => t('حفظ العميل'), 'lok' => t('أُضيف المرسل إلى العملاء.'), 'lm' => t('العميل مسجّل من قبل، وأكملنا بياناته الناقصة.'), 'lw' => t('المسؤول'), 'lx' => t('المتابعة القادمة'), 'ld' => t('الصفقات'), 'lh' => t('آخر ما حدث'), 'wa' => t('واتساب'), 'cancel' => t('إلغاء'), 'f' => ['name' => t('الاسم'), 'company' => t('الشركة'), 'title' => t('المسمى الوظيفي'), 'email' => t('البريد الإلكتروني'), 'phone' => t('الهاتف')], 'none' => t('لا رسائل في هذه الفترة.'), 'nosub' => t('(بلا عنوان)'), 'more' => t('عرض المزيد'), 'retry' => t('إعادة المحاولة'), 'count' => t('عدد الرسائل: %s'), 'unread' => t('غير مقروءة'), 'att' => t('مرفقات'), 'to' => t('المستلمون'), 'cc' => t('نسخة إلى'),
    'img' => t('أخفينا الصور الخارجية حتى لا يعرف المرسل أنك فتحت الرسالة.'), 'show' => t('عرض الصور'), 'outlook' => t('فتح في Outlook'), 'body' => t('نص الرسالة'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'kb' => t('ك.ب'), 'new' => t('رسالة جديدة'), 'reply' => t('رد'), 'all' => t('رد على الجميع'), 're' => t('رد على %s'), 'reall' => t('رد على جميع المستلمين'), 'send' => t('إرسال'), 'sending' => t('جارٍ الإرسال…'), 'sent' => t('أُرسلت الرسالة.'), 'big' => t('مجموع المرفقات أكبر من 3 ميجابايت. أزل بعضها ثم أعد الإرسال.'), 'drop' => t('لم تُرسل رسالتك بعد. هل تريد إغلاقها وفقد ما كتبته؟'), 'unsure' => t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة أُرسلت. راجع «العناصر المرسلة» في Outlook قبل أن تعيد الإرسال.'), 'csrf' => csrf_token(), 'ws' => (int)ws('id')];
render(t('البريد'), 'mail', function () use ($boxes, $box, $T) { ?>
  <div class="ui-head">
    <div><h1><?= e(t('البريد')) ?></h1><p><?php if ($box): ?><bdi dir="ltr"><?= e($box['em']) ?></bdi> · <?php endif; ?><?= e($box && $box['sh'] ? t('بريد مشترك يقرؤه كل أعضاء الشركة ويرسلون منه. لا نحفظ رسائله في المنصة.') : t('لا يراه غيرك، ولا نحفظ رسائلك في المنصة.')) ?></p></div>
    <?php if ($box): ?><div class="flex gap-2"><button type="button" class="btn-ghost" data-mi-re><?= e(t('تحديث')) ?></button><button type="button" class="btn-primary" data-mi-new><?= e(t('رسالة جديدة')) ?></button></div><?php endif; ?>
  </div>
  <?php if (!$box): ?>
    <div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('mail', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('لعرض رسائلك هنا، اربط بريد Microsoft من «حسابي» واسمح بقراءة البريد.')) ?></div><a class="btn-primary mt-3" href="<?= e(url('account')) ?>#uc"><?= e(t('ربط البريد')) ?></a></div></div>
  <?php return; endif; ?>
  <div class="mi" id="mi" data-private data-u="<?= e(url('mail')) ?>" data-box="<?= e($box['k']) ?>">
    <div class="mi-bar">
      <div class="mi-seg" role="group" aria-label="<?= e(t('الفترة')) ?>"><?php foreach (['today' => t('اليوم'), 'yesterday' => t('أمس'), 'week' => t('آخر 7 أيام')] as $k => $l): ?><button type="button" data-r="<?= $k ?>" aria-pressed="<?= $k === 'today' ? 'true' : 'false' ?>"><?= e($l) ?></button><?php endforeach; ?></div>
      <?php if (count($boxes) > 1): ?><select class="input mi-box" aria-label="<?= e(t('صندوق البريد')) ?>" dir="ltr"><?php foreach ($boxes as $b): ?><option value="<?= e($b['k']) ?>"<?= $b === $box ? ' selected' : '' ?>><?= e($b['em'] . ' · ' . ($b['sh'] ? t('مشترك للشركة') : t('شخصي'))) ?></option><?php endforeach; ?></select><?php endif; ?>
      <span class="mi-n" role="status" aria-live="polite"></span>
    </div>
    <div class="card mi-list" aria-busy="true"></div>
    <dialog class="mi-dlg" aria-labelledby="mi-h"><header><h2 id="mi-h"></h2><button type="button" class="btn-ghost" data-x aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header><div class="mi-in"></div></dialog>
    <dialog class="mi-dlg mi-cmp" data-own-guard aria-labelledby="mi-ch"><form data-no-ajax novalidate><header><h2 id="mi-ch"></h2><button type="button" class="btn-ghost" data-cx aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header><div class="mi-in">
      <p class="mi-from"><?= e(t('الإرسال من')) ?>: <bdi dir="ltr"><?= e($box['em']) ?></bdi></p>
      <div class="mi-new"><label class="block"><span class="label"><?= e(t('المستلمون')) ?></span><input class="input" name="to" dir="ltr" inputmode="email" autocomplete="off" placeholder="name@company.com"></label>
      <label class="block"><span class="label"><?= e(t('نسخة إلى (اختياري)')) ?></span><input class="input" name="cc" dir="ltr" inputmode="email" autocomplete="off"></label>
      <label class="block"><span class="label"><?= e(t('عنوان الرسالة')) ?></span><input class="input" name="subject" dir="auto" maxlength="250" autocomplete="off"></label></div>
      <label class="block"><span class="label"><?= e(t('نص الرسالة')) ?></span><textarea class="input" name="body" rows="9" dir="auto" maxlength="50000"></textarea></label>
      <label class="block"><span class="label"><?= e(t('المرفقات (حتى 3 ميجابايت)')) ?></span><input type="file" name="att[]" multiple class="input"></label>
      <p class="mi-er" role="alert" hidden></p><button class="btn-primary"><?= e(t('إرسال')) ?></button>
    </div></form></dialog>
  </div>
  <script type="application/json" id="mi-t"><?= json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="<?= e(base_url() . '/assets/mail-inbox.js?v=' . asset_v('assets/mail-inbox.js')) ?>" defer></script>
<?php }, ['hideTitle' => true]);
