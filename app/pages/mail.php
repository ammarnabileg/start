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
    $act = (string)($_POST['action'] ?? ''); if (!in_array($act, ['send', 'note_add', 'note_del', 'lead_add', 'sig', 'skip', 'vc_add', 'cmp'], true)) $out(['error' => t('طلب غير صحيح.')]);
    $bk = (string)($_POST['box'] ?? ''); $bx = null; foreach ($boxes as $b) if ($b['k'] === $bk) $bx = $b;
    if (!$bx) $out(['error' => t('لم يعد هذا البريد متاحًا لك. حدّث الصفحة.')]);
    if ($act !== 'send') {
        try {
            if ($act === 'cmp') { session_write_close(); @set_time_limit(100); $ids = json_decode(is_string($_POST['ids'] ?? null) ? $_POST['ids'] : '', true); $out(['ok' => true] + mf_compare($bx['id'], $bx['em'], is_array($ids) ? $ids : [])); }
            if ($act === 'vc_add') $out(['ok' => true] + ms_vendor_add($_POST, $bx['em'], ($_POST['auto'] ?? '') === '1' && $bx['sh']));
            if ($act === 'skip') { if (!is_string($_POST['k'] ?? null)) throw new RuntimeException(t('طلب غير صحيح.')); mf_skip($bx['id'], $bx['em'], $_POST['k'], ($_POST['on'] ?? '') === '1'); $out(['ok' => true]); }
            if ($act === 'sig') { $h = $_POST['html'] ?? ''; if (!is_string($h) || strlen($h) > 20000) throw new RuntimeException(t('التوقيع طويل جدًا.')); $h = mi_html_out($h); if (trim(html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8'), " \n\r\t\u{a0}") === '') $h = ''; save_setting(mi_sig_key($uid, $bx['k']), $h); $out(['ok' => true, 'html' => $h]); }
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
        if ($aj === 'follow') { @set_time_limit(100); $q = mf_scan($box['id'], $box['em']); exit(json_encode($q, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); }
        if ($aj === 'people') exit(json_encode(['items' => mi_people($uid, (int)ws('id'), in_str($_GET, 'q', 60))], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $r = (string)($_GET['r'] ?? 'today'); if (!in_array($r, ['today', 'yesterday', 'week'], true)) $r = 'today';
        $o = $aj === 'open' ? mi_open($box['id'], $box['em'], (string)($_GET['id'] ?? '')) : mi_list($box['id'], $box['em'], $r, max(0, min(2000, (int)($_GET['skip'] ?? 0))));
    } catch (Throwable $e) { $o = ['error' => $e->getMessage()]; }
    exit(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$sigs = []; foreach ($boxes as $b) $sigs[$b['k']] = (string)setting(mi_sig_key($uid, $b['k']), '');
$T = ['nt' => $box && $box['sh'] ? t('ملاحظات الفريق') : t('ملاحظاتي'), 'nd' => $box && $box['sh'] ? t('يراها أعضاء الشركة فقط، ولا تصل إلى المرسل.') : t('لا يراها غيرك، ولا تصل إلى المرسل. تبقى محفوظة إن ألغيت ربط بريدك ثم أعدته.'), 'na' => t('إضافة ملاحظة'), 'np' => t('اكتب ملاحظة'), 'nx' => t('حذف الملاحظة'), 'nq' => t('هل تريد حذف هذه الملاحظة؟'), 'nn' => t('ملاحظات: %s'), 'lt' => t('ملف العميل'), 'lo' => t('فتح ملف العميل'), 'll' => t('هذا المرسل مسجّل لدى زميل آخر.'), 'ln' => t('هذا المرسل ليس في قائمة عملائك.'), 'la' => t('إضافة المرسل إلى العملاء'), 'ls' => t('راجع البيانات التي وجدناها في الرسالة، ثم احفظ.'), 'lv' => t('حفظ العميل'), 'lok' => t('أُضيف المرسل إلى العملاء.'), 'lm' => t('العميل مسجّل من قبل، وأكملنا بياناته الناقصة.'), 'lw' => t('المسؤول'), 'lx' => t('المتابعة القادمة'), 'ld' => t('الصفقات'), 'lh' => t('آخر ما حدث'), 'wa' => t('واتساب'), 'cancel' => t('إلغاء'), 'f' => ['name' => t('الاسم'), 'company' => t('الشركة'), 'title' => t('المسمى الوظيفي'), 'email' => t('البريد الإلكتروني'), 'phone' => t('الهاتف')], 'none' => t('لا رسائل في هذه الفترة.'), 'nosub' => t('(بلا عنوان)'), 'more' => t('عرض المزيد'), 'retry' => t('إعادة المحاولة'), 'count' => t('عدد الرسائل: %s'), 'unread' => t('غير مقروءة'), 'att' => t('مرفقات'), 'to' => t('المستلمون'), 'cc' => t('نسخة إلى'),
    'img' => t('أخفينا الصور الخارجية حتى لا يعرف المرسل أنك فتحت الرسالة.'), 'show' => t('عرض الصور'), 'outlook' => t('فتح في Outlook'), 'body' => t('نص الرسالة'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'kb' => t('ك.ب'), 'new' => t('رسالة جديدة'), 'reply' => t('رد'), 'all' => t('رد على الجميع'), 're' => t('رد على %s'), 'reall' => t('رد على جميع المستلمين'), 'send' => t('إرسال'), 'sending' => t('جارٍ الإرسال…'), 'sent' => t('أُرسلت الرسالة.'), 'big' => t('مجموع المرفقات أكبر من 3 ميجابايت. أزل بعضها ثم أعد الإرسال.'), 'drop' => t('لم تُرسل رسالتك بعد. هل تريد إغلاقها وفقد ما كتبته؟'), 'unsure' => t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة أُرسلت. راجع «العناصر المرسلة» في Outlook قبل أن تعيد الإرسال.'), 'csrf' => csrf_token(), 'ws' => (int)ws('id'), 'uid' => $uid,
    'fl' => t('نقرأ عناوين رسائل آخر سنة ومواعيدها الآن. قد يستغرق ذلك نصف دقيقة.'), 'fq' => t('عروض أسعار أرسلتها قبل 3 أيام أو أكثر ولم يرد عليها العميل. العملاء المسجلون أولًا.'), 'fv' => t('أشخاص كانوا يراسلونك باستمرار ثم توقفوا. الأكثر تواصلًا أولًا.'), 'fq0' => t('لا عروض أسعار تنتظر ردًا.'), 'fv0' => t('لم يتوقف أحد عن مراسلتك.'), 'fm1' => t('أشخاص طلبوا سعرًا أو خدمة في آخر سنة ولم نجد ردًا عليهم من هذا البريد. العملاء المسجلون أولًا.'), 'fm0' => t('لا طلبات بلا رد.'), 'fd1' => t('عقود واشتراكات ورد في رسائلها تاريخ انتهاء أو تجديد خلال 90 يومًا. الأقرب أولًا.'), 'fd0' => t('لم نجد تاريخ انتهاء أو تجديد خلال 90 يومًا.'), 'fr' => t('كتابة رد'), 'co1' => t('عروض أسعار وصلتك بمرفق خلال 90 يومًا. حدّد من 2 إلى 8 عروض ثم قارنها. الموردون المسجلون أولًا.'), 'co0' => t('لم تصلك عروض أسعار بمرفق خلال 90 يومًا.'), 'cb' => t('قارن العروض المحددة'), 'cs' => t('المحدد: %s'), 'cl' => t('نقرأ ملفات العروض الآن. قد يستغرق ذلك دقيقة.'), 'ch' => [t('المرسل'), t('الإجمالي'), t('مدة التوريد'), t('صلاحية العرض'), t('الملف')], 'clo' => t('الأرخص'), 'cfa' => t('الأسرع'), 'cno' => t('غير مذكور'), 'cmx' => t('العملات مختلفة أو غير واضحة، فلا نحدد الأرخص.'), 'cnt' => t('قرأنا الأرقام من الملفات آليًا ولم نحفظها. راجع الضريبة والكميات في الملف قبل القرار.'), 'cp' => t('تحديد عرض %s'), 'fw' => t('كتابة متابعة'), 'fo' => t('فتح الرسالة'), 'fs' => t('تجاهل'), 'fu' => t('تجاهلته.'), 'fun' => t('تراجع'), 'fc' => t('عميل: %s'), 'fm' => t('و%s آخرون'), 'fn' => t('العدد: %s'), 'f100' => t('نعرض أهم 100 فقط.'),
    'vt' => t('شركة المرسل'), 'vo' => t('فتح الموردين'), 'va' => t('إضافته إلى أشخاص الشركة'), 'vf' => t('إكمال بياناته من التوقيع'), 'vh' => t('هذه الشركة في قائمة الموردين، فلا يُضاف المرسل إلى العملاء.'), 'vk' => t('أُضيف المرسل إلى أشخاص الشركة.'), 'au' => t('جمهور إعلاني من عملاء هذا البريد (%s)'), 'auq' => t('سننقل عناوين من راسلتموهم وراسلوكم خلال سنة إلى نموذج جمهور جديد، دون الموردين. عدد العناوين: %s. لن يُرسل شيء إلى أي منصة إعلانية حتى تختار الحساب وتراجع القائمة وتؤكد حقك في استخدامها. هل تريد المتابعة؟'), 'auo' => t('فتح النموذج'), 'auu' => url('ad_audiences', ['from' => 'mail']), 'vka' => t('أُضيف المرسل إلى أشخاص الشركة من توقيعه. تأكد من الرقم قبل استخدامه.'), 'vk2' => t('هو من أشخاص الشركة المسجّلين.'), 'vs' => t('حفظ'), 'v0' => t('ليس من أشخاص الشركة المسجّلين.'),
    'qr' => t('يصل نص الرسالة الأصلية أسفل ردك.'), 'qf' => t('يصل نص الرسالة الأصلية ومرفقاتها مع رسالتك.'), 'fwd' => t('إعادة توجيه'), 'fwt' => t('إعادة توجيه: %s'), 'rmv' => t('إزالة %s'), 'badm' => t('هذا العنوان غير صحيح: %s'), 'noto' => t('اكتب عنوان المستلم.'), 'nosu' => t('اكتب عنوان الرسالة.'), 'nobo' => t('اكتب نص الرسالة.'), 'saved' => t('المسودة محفوظة على هذا الجهاز'), 'back' => t('استعدنا مسودتك.'), 'disc' => t('هل تريد حذف هذه المسودة؟'), 'fatt' => t('المرفقات لا تُحفظ مع المسودة. هل تريد إغلاق الرسالة؟'), 'noat' => t('ذكرت مرفقًا في الرسالة ولم ترفق ملفًا. هل تريد إرسالها كما هي؟'), 'wait' => t('ستُرسل الرسالة بعد %s ث'), 'sch' => t('جُدولت الرسالة. لإلغائها قبل موعدها، احذفها من «المسودات» في Outlook.'), 'schb' => t('جدولة'), 'lnk' => t('اكتب الرابط'), 'lka' => t('إضافة الرابط'), 'wt' => t('انتظر حتى تُرسل الرسالة السابقة، ثم أعد المحاولة.'), 'badl' => t('اكتب رابطًا يبدأ بـ https://') . "\u{200E}", 'ssv' => t('حُفظ التوقيع.'), 'used' => t('%s من 3 ميجابايت'), 'full' => t('تكبير النافذة'), 'small' => t('تصغير النافذة'), 'sig' => $sigs];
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
      <div class="mi-seg mi-s4" role="group" aria-label="<?= e(t('قوائم المتابعة')) ?>"><button type="button" data-f="quote" aria-pressed="false"><?= e(t('عروض بلا رد')) ?></button><button type="button" data-f="gone" aria-pressed="false"><?= e(t('عملاء توقفوا')) ?></button><button type="button" data-f="miss" aria-pressed="false"><?= e(t('فرص منسية')) ?></button><button type="button" data-f="due" aria-pressed="false"><?= e(t('تجديدات قريبة')) ?></button><button type="button" data-f="offer" aria-pressed="false"><?= e(t('عروض وصلتك')) ?></button></div>
      <?php if (count($boxes) > 1): ?><select class="input mi-box" aria-label="<?= e(t('صندوق البريد')) ?>" dir="ltr"><?php foreach ($boxes as $b): ?><option value="<?= e($b['k']) ?>"<?= $b === $box ? ' selected' : '' ?>><?= e($b['em'] . ' · ' . ($b['sh'] ? t('مشترك للشركة') : t('شخصي'))) ?></option><?php endforeach; ?></select><?php endif; ?>
      <span class="mi-n" role="status" aria-live="polite"></span>
    </div>
    <div class="card mi-list" aria-busy="true"></div>
    <dialog class="mi-dlg" aria-labelledby="mi-h"><header><h2 id="mi-h"></h2><button type="button" class="btn-ghost" data-x aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header><div class="mi-in"></div></dialog>
    <?php $tb = function (string $c, string $l, string $h) { ?><button type="button" data-cmd="<?= $c ?>" title="<?= e($l) ?>" aria-label="<?= e($l) ?>"><?= $h ?></button><?php }; $sv = function (string $d) { return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>'; };
    $ln = function (string $n, string $l, string $more = '', bool $hide = false) { ?><div class="mc-r" data-row="<?= $n ?>"<?= $hide ? ' hidden' : '' ?>><label for="mc-<?= $n ?>"><?= e(rtrim($l, ':')) ?></label><div class="mc-ch" data-chips="<?= $n ?>"><input id="mc-<?= $n ?>" dir="ltr" inputmode="email" autocomplete="off" autocapitalize="off" spellcheck="false" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="mc-sug"></div><?= $more ?></div><?php }; ?>
    <dialog class="mi-dlg mi-cmp" data-own-guard aria-labelledby="mi-ch"><form data-no-ajax novalidate>
      <header><h2 id="mi-ch"></h2><span class="mc-sv" role="status"></span><button type="button" class="btn-ghost mc-fs" data-fs aria-label="<?= e(t('تكبير النافذة')) ?>" title="<?= e(t('تكبير النافذة')) ?>"><?= $sv('M8 3H3v5M16 3h5v5M8 21H3v-5M16 21h5v-5') ?></button><button type="button" class="btn-ghost" data-cx aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header>
      <div class="mc-b">
        <div class="mc-r"><label for="mc-from"><?= e(rtrim(t('المرسل:'), ':')) ?></label><select id="mc-from" dir="ltr"<?= count($boxes) < 2 ? ' disabled' : '' ?>><?php foreach ($boxes as $b): ?><option value="<?= e($b['k']) ?>"<?= $b === $box ? ' selected' : '' ?>><?= e($b['em'] . (count($boxes) > 1 ? ' · ' . ($b['sh'] ? t('مشترك للشركة') : t('شخصي')) : '')) ?></option><?php endforeach; ?></select></div>
        <?php $ln('to', t('المستلم:'), '<span class="mc-x"><button type="button" data-add="cc">' . e(rtrim(t('نسخة إلى:'), ':')) . '</button><button type="button" data-add="bcc">' . e(rtrim(t('نسخة مخفية:'), ':')) . '</button></span>'); $ln('cc', t('نسخة إلى:'), '', true); $ln('bcc', t('نسخة مخفية:'), '', true); $ln('rto', t('الرد على:'), '', true); ?>
        <div class="mc-r" data-row="subject"><label for="mc-su"><?= e(rtrim(t('عنوان الرسالة:'), ':')) ?></label><input id="mc-su" name="subject" dir="auto" maxlength="250" autocomplete="off"></div>
        <div class="mc-tb" role="toolbar" aria-label="<?= e(t('تنسيق النص')) ?>"><?php $tb('bold', t('خط عريض'), '<b>B</b>'); $tb('italic', t('مائل'), '<i>I</i>'); $tb('underline', t('تحته خط'), '<u>U</u>'); $tb('strikeThrough', t('يتوسطه خط'), '<s>S</s>'); ?><label class="mc-co" title="<?= e(t('لون النص')) ?>"><span aria-hidden="true">A</span><input type="color" value="#078a4c" data-color aria-label="<?= e(t('لون النص')) ?>"></label><i></i><?php $tb('insertUnorderedList', t('قائمة نقطية'), $sv('M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01')); $tb('insertOrderedList', t('قائمة مرقمة'), $sv('M10 6h10M10 12h10M10 18h10M4 4v4M3 16h2.5L3 20h3')); $tb('formatBlock', t('اقتباس'), $sv('M5 5v14M10 8h10M10 12h10M10 16h6')); $tb('createLink', t('رابط'), ui_icon('link', 'w-[18px] h-[18px]')); ?><i></i><?php $tb('rtl', t('من اليمين إلى اليسار'), $sv('M20 6H9M20 11h-7M20 16H9M8 9l-4 3 4 3')); $tb('ltr', t('من اليسار إلى اليمين'), $sv('M4 6h11M4 11h7M4 16h11M16 9l4 3-4 3')); $tb('undo', t('تراجع'), ui_icon('undo', 'w-[18px] h-[18px]')); $tb('redo', t('إعادة'), ui_icon('redo', 'w-[18px] h-[18px]')); $tb('removeFormat', t('إزالة التنسيق'), $sv('M6 5h12M12 5l-2 14M4 20L20 4')); ?></div>
        <div class="mc-ed" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e(t('نص الرسالة')) ?>" dir="auto" data-ph="<?= e(t('اكتب رسالتك، أو اسحب الملفات إلى هنا')) ?>"></div>
        <p class="mc-q" hidden></p>
        <div class="mc-at" hidden><ul></ul><span></span></div>
        <fieldset class="mc-op" hidden><legend class="sr-only"><?= e(t('خيارات الرسالة')) ?></legend>
          <label class="mc-new"><span><?= e(t('موعد الإرسال')) ?></span><input type="datetime-local" class="input" data-at min="<?= e((new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i')) ?>"><small><?= e(t('بتوقيت %s. اتركه فارغًا للإرسال الآن.', site_timezone())) ?></small></label>
          <label><span><?= e(t('الأهمية')) ?></span><select class="input" data-imp><option value=""><?= e(t('أهمية عادية')) ?></option><option value="high"><?= e(t('أهمية عالية')) ?></option><option value="low"><?= e(t('أهمية منخفضة')) ?></option></select></label>
          <label class="mc-ck"><input type="checkbox" data-rr><span><?= e(t('اطلب إشعارًا عند قراءة الرسالة')) ?></span></label><label class="mc-ck"><input type="checkbox" data-dr><span><?= e(t('اطلب إشعارًا عند وصول الرسالة')) ?></span></label>
          <button type="button" class="btn-ghost mc-new" data-add="rto"><?= e(t('توجيه الردود إلى عنوان آخر')) ?></button></fieldset>
        <div class="mc-sg" hidden><b><?= e(t('توقيعك على هذا البريد')) ?></b><div class="mc-se" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e(t('التوقيع')) ?>" dir="auto"></div><div class="mi-ln"><button type="button" class="btn-primary" data-ss><?= e(t('حفظ التوقيع')) ?></button><button type="button" class="btn-ghost" data-sc><?= e(t('إلغاء')) ?></button></div></div>
      </div>
      <p class="mi-er" role="alert" hidden></p>
      <footer><button class="btn-primary" title="Ctrl + Enter"><?= e(t('إرسال')) ?></button><button type="button" class="btn-ghost" data-file><?= $sv('M21 11l-9 9a5.5 5.5 0 01-8-8l9-9a3.7 3.7 0 015.300 5.300l-9 9a1.900 1.900 0 01-2.700-2.700l8-8') ?><span><?= e(t('إرفاق')) ?></span></button><button type="button" class="btn-ghost" data-opt aria-expanded="false"><?= ui_icon('sliders', 'w-[18px] h-[18px]') ?><span><?= e(t('خيارات')) ?></span></button><button type="button" class="btn-ghost" data-sig aria-expanded="false"><?= ui_icon('pencil', 'w-[18px] h-[18px]') ?><span><?= e(t('التوقيع')) ?></span></button><button type="button" class="btn-ghost mc-tr" data-dis aria-label="<?= e(t('حذف المسودة')) ?>" title="<?= e(t('حذف المسودة')) ?>"><?= ui_icon('trash', 'w-[18px] h-[18px]') ?></button><input type="file" multiple hidden></footer>
      <ul class="mc-sug" id="mc-sug" role="listbox" aria-label="<?= e(t('اقتراحات المستلمين')) ?>" hidden></ul><div class="mc-dz" hidden><?= e(t('أفلت الملفات لإرفاقها')) ?></div>
    </form></dialog>
    <div class="mc-un" role="status" hidden><span></span><button type="button"><?= e(t('تراجع')) ?></button></div>
  </div>
  <script type="application/json" id="mi-t"><?= json_encode($T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="<?= e(base_url() . '/assets/mail-inbox.js?v=' . asset_v('assets/mail-inbox.js')) ?>" defer></script>
<?php }, ['hideTitle' => true]);
