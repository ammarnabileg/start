<?php
/** جهات اتصال واتساب: الموافقة على الاستلام هي أساس كل إرسال جماعي */
$err = null;
$z = zernio_or_null($err);
$accounts = [];
$acc = null;
$apiError = null;
if ($z) {
    try {
        $accounts = wa_accounts($z);
        $acc = wa_pick_account($accounts);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}

$canEdit = can('whatsapp.manage');
$q = mb_substr(trim((string)(is_string($_GET['q'] ?? '') ? $_GET['q'] ?? '' : '')), 0, 100);
$tag = trim((string)(is_string($_GET['tag'] ?? '') ? $_GET['tag'] ?? '' : ''));
$sub = (string)($_GET['sub'] ?? '');
if (!in_array($sub, ['', 'true', 'false'], true)) $sub = '';
$skip = max(0, min(100000, (int)($_GET['skip'] ?? 0)));
$keep = array_filter(['wa' => count($accounts) > 1 ? $acc : null, 'q' => $q, 'tag' => $tag, 'sub' => $sub, 'skip' => $skip ?: null], function ($v) { return $v !== null && $v !== ''; });
$back = url('contacts', $keep);
$ctKey = 'wa_ct_form_' . (int)ws('id');

/** يقرأ ملف CSV بأي ترميز وفاصل شائع. يرجع [العناوين، الصفوف] */
function wa_csv_rows(string $raw): array
{
    if (strncmp($raw, "\xFF\xFE", 2) === 0) $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    elseif (strncmp($raw, "\xFE\xFF", 2) === 0) $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = (string)@iconv('Windows-1256', 'UTF-8//IGNORE', $raw); // حفظ Excel العربي القديم
    $line = strtok($raw, "\r\n") ?: ''; $sep = ',';
    foreach ([';', "\t"] as $s) if (substr_count($line, $s) > substr_count($line, $sep)) $sep = $s;
    $fh = fopen('php://temp', 'r+'); fwrite($fh, preg_replace('/\r\n?/', "\n", $raw)); rewind($fh);
    $alias = ['الاسم' => 'name', 'اسم' => 'name', 'full name' => 'name', 'الهاتف' => 'phone', 'الرقم' => 'phone', 'رقم الهاتف' => 'phone', 'الجوال' => 'phone', 'رقم الجوال' => 'phone', 'mobile' => 'phone', 'phone number' => 'phone', 'whatsapp' => 'phone',
        'البريد الإلكتروني' => 'email', 'البريد' => 'email', 'الإيميل' => 'email', 'e-mail' => 'email', 'الشركة' => 'company', 'الوسوم' => 'tags', 'وسوم' => 'tags', 'tag' => 'tags'];
    $head = null; $rows = [];
    while (($l = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
        if ($l === [null] || trim(implode('', array_map('strval', $l))) === '') continue;
        if ($head === null) { $head = array_map(function ($h) use ($alias) { $h = mb_strtolower(trim((string)$h)); return $alias[$h] ?? $h; }, $l); continue; }
        $r = []; foreach ($head as $i => $h) if (!isset($r[$h]) || $r[$h] === '') $r[$h] = trim((string)($l[$i] ?? ''));
        $rows[] = $r;
    }
    fclose($fh);
    return [$head ?? [], $rows];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? '');
    $id = (string)($_POST['id'] ?? '');
    $form = $back;
    if (!$canEdit) { flash('error', t('إضافة جهات الاتصال وتعديلها وحذفها يتطلب صلاحية إدارة واتساب.')); redirect($back); }
    if ($apiError) { flash('error', $apiError); redirect($back); }
    try {
        if ($action === 'save') {
            $form = url('contacts', $keep + ($id !== '' ? ['edit' => $id] : ['new' => 1]));
            $_SESSION[$ctKey] = ['id' => $id] + array_intersect_key($_POST, array_flip(['name', 'phone', 'email', 'company', 'tags', 'notes', 'isSubscribed']));
            $name = trim((string)($_POST['name'] ?? '')); $email = trim((string)($_POST['email'] ?? '')); $tags = wa_split_tags((string)($_POST['tags'] ?? ''));
            $want = !empty($_POST['isSubscribed']);
            if ($name === '') throw new ZernioException(t('اكتب الاسم.'), 422);
            if (mb_strlen($name) > 120) throw new ZernioException(t('الاسم أطول من %s حرفًا.', 120), 422);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ZernioException(t('البريد الإلكتروني غير صحيح.'), 422);
            if (count($tags) > 20 || array_filter($tags, function ($x) { return mb_strlen($x) > 40; })) throw new ZernioException(t('أقصى عدد 20 وسمًا، وكل وسم 40 حرفًا.'), 422);
            $data = ['name' => $name, 'email' => $email, 'company' => mb_substr(trim((string)($_POST['company'] ?? '')), 0, 120), 'tags' => $tags, 'isSubscribed' => $want, 'notes' => mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 2000)];
            if ($id !== '') {
                if (!wa_valid_id($id)) throw new ZernioException(t('جهة الاتصال غير موجودة.'), 404);
                $cur = wa_must_own(wa_fresh(function () use ($z, $id) { return wa_contact($z, $id); }), $accounts);
                $rev = (string)($_POST['rev'] ?? '');
                if ($rev !== '' && $rev !== wa_contact_rev($cur)) throw new ZernioException(t('عُدّلت جهة الاتصال من مكان آخر بعد أن فتحتها. راجع القيم الحالية ثم احفظ.'), 409);
                $ph = wa_contact_phone($cur); $wasOut = empty($cur['isSubscribed']) || wa_opted_out($ph);
                if ($want && $wasOut && empty($_POST['resub'])) throw new ZernioException(t('ألغى هذا الشخص الاشتراك. لإعادته أكّد أنه طلب ذلك بنفسه.'), 422);
                // نسجل الإلغاء أولًا: لو تعطل الحفظ يبقى الشخص مستبعدًا من الإرسال
                if (!$want) wa_optout_set($ph, true);
                wa_update_contact($z, $id, $data);
                if ($want && $wasOut) { wa_optout_set($ph, false); log_activity('contact.resubscribe', $name); }
                if (!$want && !$wasOut) wa_sched_now($z);
                log_activity('contact.update', $name);
                flash('success', t('حُفظت جهة الاتصال.'));
            } else {
                if (!wa_once_take()) throw new ZernioException(t('أُرسل هذا النموذج من قبل. راجع القائمة قبل الإضافة مرة أخرى.'), 409);
                if (!$acc) throw new ZernioException(t('رقم واتساب المختار لم يعد متاحًا. اختر الرقم مرة أخرى.'), 422);
                $phone = wa_phone((string)($_POST['phone'] ?? ''));
                if ($phone === '') throw new ZernioException(t('اكتب رقم واتساب صحيحًا بمفتاح الدولة، مثل %s.', cx_phone()), 422);
                if ($want && wa_opted_out($phone)) throw new ZernioException(t('ألغى صاحب هذا الرقم الاشتراك من قبل. أضفه بلا موافقة، ثم فعّلها من «تعديل» إن طلب ذلك بنفسه.'), 422);
                $data += ['profileId' => current_profile_id($z), 'accountId' => $acc, 'platform' => 'whatsapp', 'platformIdentifier' => ltrim($phone, '+'), 'displayIdentifier' => $phone];
                $r = wa_create_contact($z, $data);
                if (!$want) wa_optout_set($phone, true);
                log_activity('contact.create', $name);
                flash('success', t('أُضيفت جهة الاتصال.'));
                if (!empty($r['warning']) && is_string($r['warning'])) flash('error', $r['warning']);
            }
            unset($_SESSION[$ctKey]);
        } elseif ($action === 'delete') {
            if (!wa_valid_id($id)) throw new ZernioException(t('جهة الاتصال غير موجودة.'), 404);
            $cur = wa_must_own(wa_fresh(function () use ($z, $id) { return wa_contact($z, $id); }), $accounts);
            // حذف من ألغى الاشتراك لا يمحو رغبته: لو استُورد رقمه لاحقًا لن يُراسل
            if (empty($cur['isSubscribed']) || !empty($cur['isBlocked'])) wa_optout_set(wa_contact_phone($cur), true);
            wa_delete_contact($z, $id);
            log_activity('contact.delete', (string)($cur['name'] ?? $id));
            flash('success', t('حُذفت جهة الاتصال.'));
        } elseif ($action === 'import') {
            $f = $_FILES['csv'] ?? null;
            if (!wa_once_take()) throw new ZernioException(t('أُرسل هذا الملف من قبل. راجع القائمة قبل الاستيراد مرة أخرى.'), 409);
            if (!$acc) throw new ZernioException(t('رقم واتساب المختار لم يعد متاحًا. اختر الرقم مرة أخرى.'), 422);
            if (empty($_POST['consent'])) throw new ZernioException(t('أكّد أولًا أن كل من في الملف وافقوا على استلام رسائلك.'), 422);
            if (!$f || !is_string($f['tmp_name'] ?? null) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 2 * 1024 * 1024) throw new ZernioException(t('ارفع ملف CSV بحجم لا يتجاوز 2 ميجابايت.'), 422);
            $raw = (string)file_get_contents($f['tmp_name']);
            if (strncmp($raw, "PK\x03\x04", 4) === 0 || strncmp($raw, "\xD0\xCF\x11\xE0", 4) === 0) throw new ZernioException(t('هذا ملف Excel. احفظه بصيغة CSV UTF-8 ثم ارفعه.'), 422);
            [$head, $src] = wa_csv_rows($raw);
            if (!in_array('name', $head, true) || !in_array('phone', $head, true)) throw new ZernioException(t('السطر الأول يجب أن يحتوي على العمودين name وphone.'), 422);
            if (!$src) throw new ZernioException(t('لا توجد جهات اتصال في الملف.'), 422);
            if (count($src) > 1000) throw new ZernioException(t('في الملف %s سطر، والحد 1000 في المرة. قسّم الملف ثم أعد المحاولة؛ لم يُستورد شيء.', count($src)), 422);
            $extraTags = array_slice(wa_split_tags((string)($_POST['tags'] ?? '')), 0, 20);
            $gone = wa_fresh(function () use ($z) { return wa_contacts_all($z, ['isSubscribed' => 'false', 'platform' => 'whatsapp'], 10000); });
            if (!$gone['complete']) throw new ZernioException(t('تعذّرت قراءة كل من ألغوا الاشتراك، فلم يُستورد شيء. أعد المحاولة بعد قليل.'), 503);
            $outPh = []; foreach ($gone['rows'] as $c) $outPh[wa_digits(wa_contact_phone($c))] = 1;
            $outs = wa_optouts(); $rows = []; $noName = 0; $badLines = []; $optout = 0; $twice = 0; $badMail = 0;
            foreach ($src as $i => $r) {
                if (($r['name'] ?? '') === '') { $noName++; continue; }
                $ph = wa_phone((string)($r['phone'] ?? '')); if ($ph === '') { $badLines[] = $i + 2; continue; }
                $d = ltrim($ph, '+');
                if (isset($outPh[$d]) || wa_opted_out($d, $outs)) { $optout++; continue; }
                if (isset($rows[$d])) { $twice++; continue; }
                $c = ['name' => mb_substr($r['name'], 0, 120), 'platformIdentifier' => $d, 'displayIdentifier' => $ph];
                if (!empty($r['email'])) { if (filter_var($r['email'], FILTER_VALIDATE_EMAIL)) $c['email'] = $r['email']; else $badMail++; }
                if (!empty($r['company'])) $c['company'] = mb_substr($r['company'], 0, 120);
                $tg = array_values(array_unique(array_merge(wa_split_tags(str_replace(['؛', ';', '|'], ',', (string)($r['tags'] ?? ''))), $extraTags)));
                if ($tg) $c['tags'] = array_slice(array_map(function ($x) { return mb_substr($x, 0, 40); }, $tg), 0, 20);
                $rows[$d] = $c;
            }
            $notes = [];
            if ($badLines) $notes[] = t('%s رقم غير صحيح أو بلا مفتاح دولة (الأسطر: %s)', count($badLines), wa_join(array_slice($badLines, 0, 10)) . (count($badLines) > 10 ? '…' : ''));
            if ($noName) $notes[] = t('%s بلا اسم', $noName);
            if ($optout) $notes[] = t('%s ألغوا الاشتراك من قبل', $optout);
            if ($twice) $notes[] = t('%s مكرر داخل الملف', $twice);
            if (!$rows) throw new ZernioException(t('لم يُستورد أحد. السبب: %s.', wa_join($notes)), 422);
            $r = wa_bulk_contacts($z, ['profileId' => current_profile_id($z), 'accountId' => $acc, 'platform' => 'whatsapp', 'contacts' => array_values($rows)]);
            log_activity('contact.import', (string)(int)($r['created'] ?? count($rows)));
            flash('success', t('انتهى الاستيراد: أُضيف %s، وتُخطّي %s موجودون من قبل.', (int)($r['created'] ?? 0), (int)($r['skipped'] ?? 0)));
            if ($notes) flash('error', t('لم يُستورد: %s.', wa_join($notes)));
            if ($badMail) flash('error', t('%s بريد إلكتروني غير صحيح تُرك فارغًا.', $badMail));
            $er = array_filter(array_map(function ($x) { return is_scalar($x) ? (string)$x : (string)($x['error'] ?? $x['message'] ?? ''); }, (array)($r['errors'] ?? [])));
            if ($er) flash('error', implode(' · ', array_slice($er, 0, 5)));
        }
        $form = $back;
    } catch (ZernioException $ex) {
        flash('error', ads_unknown($ex) ? t('انقطع الاتصال قبل أن يصل التأكيد، وربما نُفّذ طلبك. راجع القائمة قبل أن تعيد المحاولة.') : $ex->getMessage());
        if ($action === 'import') $form = url('contacts', $keep + ['import' => 1]);
    }
    redirect($form);
}

$contacts = [];
$allTags = [];
$total = 0;
$hasMore = false;
$edit = null;
$limit = 50;
$editId = $canEdit && is_string($_GET['edit'] ?? null) && wa_valid_id($_GET['edit']) ? $_GET['edit'] : '';
if ($z && !$apiError && $acc) {
    try {
        $r = wa_contacts($z, ['accountId' => $acc, 'search' => $q !== '' ? $q : null, 'tag' => $tag !== '' ? $tag : null, 'isSubscribed' => $sub ?: null, 'limit' => $limit, 'skip' => $skip]);
        $contacts = array_values(array_filter($r['contacts'] ?? [], function ($c) use ($accounts) { return wa_owned($c, $accounts); }));
        $allTags = $r['filters']['tags'] ?? [];
        $total = (int)($r['pagination']['total'] ?? count($contacts));
        $hasMore = !empty($r['pagination']['hasMore']);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
    if ($editId !== '' && !$apiError) {
        try { $edit = wa_must_own(wa_fresh(function () use ($z, $editId) { return wa_contact($z, $editId); }), $accounts); }
        catch (ZernioException $ex) { flash('error', $ex->getMessage()); redirect($back); }
    }
}
$isNew = $canEdit && !empty($_GET['new']) && !$edit;
$old = ($edit || $isNew) ? (array)($_SESSION[$ctKey] ?? []) : [];
if ($old && (string)($old['id'] ?? '') !== ($edit ? $editId : '')) $old = [];
unset($_SESSION[$ctKey]);

render(t('جهات الاتصال'), 'contacts', function () use ($z, $accounts, $acc, $contacts, $allTags, $total, $hasMore, $skip, $limit, $q, $tag, $sub, $edit, $editId, $isNew, $old, $keep, $back, $canEdit, $apiError) {
    if (!$z) { no_api_box(); return; }
    if ($apiError) { wa_error_state($apiError, $back); return; }
    if (!$acc) { wa_no_account_box(); return; }
    wa_account_picker($accounts, $acc, 'contacts');
    $outs = wa_optouts(); $filtered = $q !== '' || $tag !== '' || $sub !== '' || $skip > 0;
    $tagLinks = function ($tags) use ($q, $sub, $keep) {
        $h = '';
        foreach ((array)$tags as $t) $h .= '<a href="' . e(url('contacts', array_filter(['wa' => $keep['wa'] ?? '', 'tag' => $t, 'q' => $q, 'sub' => $sub], 'strlen'))) . '" class="badge msgx-tag hover:bg-ink-200">' . e($t) . '</a> ';
        return $h;
    };
    $add = $canEdit ? '<a href="' . e(url('contacts', $keep + ['import' => 1])) . '" class="btn-ghost">' . e(t('استيراد CSV')) . '</a><a href="' . e(url('contacts', $keep + ['new' => 1])) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('جهة اتصال')) . '</a>' : '';
    ?>
    <div class="ui-head"><div><p><?= e(t('من وافقوا على استلام رسائلك في واتساب. من يلغي الاشتراك يُستبعد من كل إرسال جماعي.')) ?></p></div><?php pa_start(); ?><?= $add ?><?php pa_end(); ?></div>

    <?php if ($canEdit && !empty($_GET['import'])): ?>
    <form method="post" data-no-ajax enctype="multipart/form-data" class="card p-5 mb-4 space-y-3">
      <?= csrf_field() ?><?= wa_once_field() ?><input type="hidden" name="action" value="import"><input type="hidden" name="wa" value="<?= e((string)$acc) ?>">
      <div class="flex items-start justify-between gap-3"><h2 class="font-semibold"><?= e(t('استيراد جهات اتصال من ملف CSV')) ?></h2><a href="<?= e($back) ?>" class="btn-ghost"><?= e(t('إلغاء')) ?></a></div>
      <p class="text-sm text-ink-500"><?= e(t('السطر الأول أسماء الأعمدة: name وphone (مطلوبان)، ثم email وcompany وtags (بينها فاصلة منقوطة). الحد 1000 سطر في المرة. الرقم المحلي يُحسب على دولة شركتك (%s).', cx_name())) ?></p>
      <pre class="text-xs bg-ink-50 border border-ink-200 rounded-xl p-3 overflow-x-auto" dir="ltr">name,phone,email,company,tags
Ahmed Ali,<?= e(cx_phone()) ?>,ahmed@example.com,ACME,vip;<?= e(preg_replace('/[^a-z]+/', '', strtolower((string)countries()[ws_country()]['city_en']))) ?></pre>
      <div class="grid sm:grid-cols-2 gap-3">
        <label class="block"><span class="label"><?= e(t('الملف')) ?></span><input type="file" data-fx-file name="csv" accept=".csv,text/csv" required class="input"></label>
        <label class="block"><span class="label"><?= e(t('وسوم تُضاف إلى الجميع (اختياري)')) ?></span><input name="tags" maxlength="300" class="input" placeholder="<?= e(t('مثال: معرض 2026')) ?>"></label>
      </div>
      <label class="flex items-start gap-2 text-sm min-h-[44px]"><input type="checkbox" name="consent" value="1" required class="mt-1"><span><?= e(t('أؤكد أن كل من في الملف وافقوا على استلام رسائل واتساب من شركتي.')) ?></span></label>
      <button class="btn-primary"><?= e(t('استيراد')) ?></button>
    </form>
    <?php endif; ?>

    <?php if ($edit || $isNew): $c = $edit ?: []; $v = function ($k, $d = '') use ($c, $old) { return (string)($old[$k] ?? ($c[$k] ?? $d)); };
      $wasOut = $edit && (empty($c['isSubscribed']) || wa_opted_out(wa_contact_phone($c), $outs)); $on = $old ? !empty($old['isSubscribed']) : ($edit && !$wasOut); ?>
    <form method="post" data-no-ajax class="card p-5 mb-4 space-y-3" id="ct-form" data-guard>
      <?= csrf_field() ?><?= wa_once_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($editId) ?>"><input type="hidden" name="rev" value="<?= e($c ? wa_contact_rev($c) : '') ?>"><input type="hidden" name="wa" value="<?= e((string)$acc) ?>">
      <div class="flex items-start justify-between gap-3"><h2 class="font-semibold"><?= e($edit ? t('تعديل جهة اتصال') : t('جهة اتصال جديدة')) ?></h2><a href="<?= e($back) ?>" class="btn-ghost"><?= e(t('إلغاء')) ?></a></div>
      <div class="grid sm:grid-cols-2 gap-3">
        <label class="block"><span class="label"><?= e(t('الاسم')) ?></span><input name="name" required maxlength="120" class="input" dir="auto" value="<?= e($v('name')) ?>"></label>
        <?php if (!$edit): ?>
        <label class="block"><span class="label"><?= e(t('رقم واتساب بمفتاح الدولة')) ?></span><input name="phone" required data-phone="mobile" data-phone-req dir="ltr" class="input" value="<?= e($v('phone')) ?>" placeholder="<?= e(cx_phone()) ?>"></label>
        <?php else: ?>
        <label class="block"><span class="label"><?= e(t('الرقم (لا يتغير؛ أضف جهة جديدة لرقم آخر)')) ?></span><input readonly dir="ltr" class="input bg-ink-50" value="<?= e((string)($c['displayIdentifier'] ?? $c['platformIdentifier'] ?? '')) ?>"></label>
        <?php endif; ?>
        <label class="block"><span class="label"><?= e(t('البريد الإلكتروني')) ?></span><input name="email" type="email" dir="ltr" class="input" value="<?= e($v('email')) ?>"></label>
        <label class="block"><span class="label"><?= e(t('الشركة')) ?></span><input name="company" maxlength="120" class="input" dir="auto" value="<?= e($v('company')) ?>"></label>
        <label class="block"><span class="label"><?= e(t('الوسوم (بينها فاصلة)')) ?></span><input name="tags" class="input" dir="auto" value="<?= e((string)($old['tags'] ?? wa_join((array)($c['tags'] ?? [])))) ?>"></label>
        <label class="block"><span class="label"><?= e(t('ملاحظات')) ?></span><textarea name="notes" rows="2" maxlength="2000" class="input" dir="auto"><?= e($v('notes')) ?></textarea></label>
      </div>
      <label class="flex items-start gap-2 text-sm min-h-[36px]"><input type="checkbox" name="isSubscribed" value="1" class="mt-1" <?= $on ? 'checked' : '' ?>> <span><?= e(t('وافق على استلام رسائل واتساب من الشركة')) ?></span></label>
      <?php if ($wasOut): ?><label class="flex items-start gap-2 text-sm text-amber-700"><input type="checkbox" name="resub" value="1" class="mt-1"> <span><?= e(t('ألغى الاشتراك سابقًا، وأؤكد أنه طلب العودة بنفسه.')) ?></span></label><?php endif; ?>
      <button class="btn-primary"><?= e(t('حفظ')) ?></button>
    </form>
    <?php endif; ?>

    <form method="get" class="msgx-cf flex flex-wrap items-center gap-2 mb-4" role="search">
      <input type="hidden" name="p" value="contacts"><input type="hidden" name="wa" value="<?= e((string)$acc) ?>">
      <input type="search" name="q" id="ct-q" value="<?= e($q) ?>" class="input !mt-0 w-full sm:!w-64" aria-label="<?= e(t('بحث في جهات الاتصال')) ?>" placeholder="<?= e(t('بحث بالاسم أو البريد أو الشركة')) ?>">
      <select name="tag" class="input !mt-0 !w-auto" aria-label="<?= e(t('الوسم')) ?>">
        <option value=""><?= e(t('كل الوسوم')) ?></option>
        <?php foreach ($allTags as $t): ?><option value="<?= e($t) ?>" <?= (string)$t === $tag ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
      </select>
      <select name="sub" class="input !mt-0 !w-auto" aria-label="<?= e(t('الموافقة على الرسائل')) ?>">
        <option value=""><?= e(t('كل الحالات')) ?></option>
        <option value="true" <?= $sub === 'true' ? 'selected' : '' ?>><?= e(t('وافق على الرسائل')) ?></option>
        <option value="false" <?= $sub === 'false' ? 'selected' : '' ?>><?= e(t('ألغى الاشتراك')) ?></option>
      </select>
      <button class="btn-ghost"><?= e(t('بحث')) ?></button>
      <?php if ($filtered): ?><a class="link text-sm" href="<?= e(url('contacts')) ?>"><?= e(t('مسح التصفية')) ?></a><?php endif; ?>
    </form>

    <?php if (!$contacts): ?>
      <?php wa_state_box($filtered ? 'search' : 'users', $filtered ? t('لا توجد نتائج') : t('لا توجد جهات اتصال بعد'), $filtered ? t('غيّر البحث أو امسح التصفية.') : t('أضف أول جهة اتصال أو استورد قائمتك من ملف CSV.'), $filtered ? '<a class="btn-ghost" href="' . e(url('contacts')) . '">' . e(t('مسح التصفية')) . '</a>' : $add); ?>
    <?php else: ?>
    <div class="card overflow-x-auto">
      <table data-no-search class="t-stack w-full text-sm">
        <thead class="text-ink-500 text-xs border-b border-ink-200"><tr>
          <th scope="col" class="text-start p-3"><?= e(t('الاسم')) ?></th><th scope="col" class="text-start p-3"><?= e(t('الرقم')) ?></th>
          <th scope="col" class="text-start p-3"><?= e(t('الوسوم')) ?></th><th scope="col" class="text-start p-3"><?= e(t('الاشتراك')) ?></th>
          <th scope="col" class="text-start p-3"><?= e(t('آخر رسالة')) ?></th><?php if ($canEdit): ?><th scope="col" class="p-3"><span class="sr-only"><?= e(t('إجراءات')) ?></span></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($contacts as $c): $last = max((string)($c['lastMessageSentAt'] ?? ''), (string)($c['lastMessageReceivedAt'] ?? '')); $cid = wa_id($c); $nm = (string)($c['name'] ?? '') ?: t('بلا اسم'); ?>
          <tr class="border-b border-ink-100 last:border-0 hover:bg-ink-50 transition">
            <td class="p-3"><div class="flex items-center gap-2"><?= avatar($c['avatarUrl'] ?? null, $nm, 'w-8 h-8') ?><div class="min-w-0"><div class="font-medium truncate" dir="auto"><?= e($nm) ?></div><div class="text-xs text-ink-500 truncate"><?= e(implode(' · ', array_filter([(string)($c['email'] ?? ''), (string)($c['company'] ?? '')], 'strlen'))) ?></div></div></div></td>
            <td data-l="<?= e(t('الرقم')) ?>" class="p-3 text-xs whitespace-nowrap"><span dir="ltr"><?= e($c['displayIdentifier'] ?? $c['platformIdentifier'] ?? '') ?></span><?php if (!empty($c['platform']) && $c['platform'] !== 'whatsapp'): ?> <span class="text-ink-500"><?= e(platform_label((string)$c['platform'])) ?></span><?php endif; ?></td>
            <td data-l="<?= e(t('الوسوم')) ?>" class="p-3<?= empty($c['tags']) ? ' msgx-nophone' : '' ?>"><div><?= $tagLinks($c['tags'] ?? []) ?></div></td>
            <td data-l="<?= e(t('الاشتراك')) ?>" class="p-3"><?php if (!empty($c['isBlocked'])): ?><span class="badge badge-red"><?= e(t('محظور')) ?></span><?php elseif (wa_can_message($c, $outs)): ?><span class="badge badge-green"><?= e(t('مشترك')) ?></span><?php else: ?><span class="badge"><?= e(t('ألغى الاشتراك')) ?></span><?php endif; ?></td>
            <td data-l="<?= e(t('آخر رسالة')) ?>" class="p-3 text-xs text-ink-500 whitespace-nowrap<?= $last ? '' : ' msgx-nophone' ?>"><?= $last ? e(fmt_date($last, 'd/m/Y h:i A')) : '-' ?></td>
            <?php if ($canEdit): ?><td class="p-3 text-end whitespace-nowrap">
              <a class="msgx-rb btn-ghost !py-1 !px-2.5 !text-xs" href="<?= e(url('contacts', $keep + ['edit' => $cid])) ?>" aria-label="<?= e(t('تعديل %s', $nm)) ?>"><?= e(t('تعديل')) ?></a>
              <form method="post" data-no-ajax class="inline ms-1" data-confirm="<?= e(t('حذف «%s» نهائيًا من جهات الاتصال؟', $nm)) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="wa" value="<?= e((string)$acc) ?>"><input type="hidden" name="id" value="<?= e($cid) ?>"><button class="msgx-rb btn-danger-ghost !py-1 !px-2.5 !text-xs" aria-label="<?= e(t('حذف %s', $nm)) ?>"><?= e(t('حذف')) ?></button></form>
            </td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <script<?= csp_nz() ?>>document.addEventListener('keydown', function (e) { var f = document.getElementById('ct-q'); if (e.key === '/' && f && !e.target.isContentEditable && !/INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) { e.preventDefault(); f.focus(); } });</script>
    <?php if ($contacts || $skip): $nav = array_diff_key($keep, ['skip' => 1]); ?><div class="flex items-center justify-between mt-3 text-sm text-ink-500">
      <span class="tabular-nums"><?= e($contacts ? t('من %s إلى %s من أصل %s', $skip + 1, $skip + count($contacts), max($total, $skip + count($contacts))) : t('لا توجد نتائج')) ?></span>
      <div class="flex gap-3">
        <?php if ($skip > 0): ?><a class="btn-ghost" href="<?= e(url('contacts', $nav + array_filter(['skip' => max(0, $skip - $limit)]))) ?>"><?= e(t('السابق')) ?></a><?php endif; ?>
        <?php if ($hasMore): ?><a class="btn-ghost" href="<?= e(url('contacts', $nav + ['skip' => $skip + $limit])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?>
      </div>
    </div><?php endif; ?>
    <?php
});
