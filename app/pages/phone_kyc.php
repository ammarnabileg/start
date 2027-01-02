<?php
/* بيانات الهوية (KYC) لأرقام الدول اللي محتاجاها - الفورم بيتبني من مواصفات زيرنيو لكل دولة،
   والملفات بتتبعت مع الطلب مباشرة. مفيش لينكات خارجية غير التحقق بالوش (Onfido) لو الدولة طالباه. */
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && PHP_SAPI === 'cli-server' && is_file($fxd . '/phone_kyc.json') ? json_decode((string)file_get_contents($fxd . '/phone_kyc.json'), true) : null;
if ($fx && is_file($fxd . '/gmb_fake_z.php')) $z = require $fxd . '/gmb_fake_z.php'; // اختبارات بس: بيسجّل الطلبات بدل ما يبعتها

header('Cache-Control: private, no-store'); // بيانات هوية: لا تُحفظ في ذاكرة المتصفح
$q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$sv = function (string $k) use ($q): string { return is_string($q[$k] ?? null) ? trim($q[$k]) : ''; };
$country = strtoupper($sv('country')); if (!preg_match('/^[A-Z]{2}$/', $country)) $country = '';
$numberType = $sv('numberType');
if (!in_array($numberType, ['local', 'mobile', 'national', 'toll_free'], true)) $numberType = '';
$areaCode = substr(preg_replace('/\D/', '', ph_digits($sv('areaCode'))), 0, 6);
$phoneNumber = ph_e164($sv('phoneNumber'));
$wantsSms = !empty($q['sms']);
$fix = preg_match('/^[A-Za-z0-9_-]{1,100}$/', $sv('fix')) ? $sv('fix') : '';
$preorder = !empty($q['preorder']);

// الصلاحية أولًا: قبل قراءة أي بيانات هوية أو طلبها
if (!can('phone.spend')) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { flash('error', t('شراء وإلغاء الأرقام بيكلف فلوس، فصاحب الشركة بس اللي يقدر يعمله.')); redirect(url('phone_numbers')); }
    render(t('بيانات الهوية للرقم'), 'phone_kyc', function () { ?>
      <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('lock', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('شراء وإلغاء الأرقام بيكلف فلوس، فصاحب الشركة بس اللي يقدر يعمله.')) ?></div><div class="ds-state-actions"><a class="btn-ghost" href="<?= e(url('phone_numbers')) ?>"><?= e(t('← رجوع للأرقام')) ?></a></div></div>
    <?php });
}
if ($country === '' && $fix === '' && $_SERVER['REQUEST_METHOD'] !== 'POST') { // فتح الصفحة مباشرة: شرح وخطوة تالية بدل رسالة خطأ
    $needFix = [];
    try { foreach ($z && !$fx ? (array)(ph_numbers($z)['numbers'] ?? []) : [] as $n) if (is_array($n) && (($n['status'] ?? '') === 'regulatory_declined' || ($n['regulatoryInfoStatus'] ?? '') === 'action_required') && !empty($n['_id'])) $needFix[] = $n; } catch (ZernioException $ex) { error_log('kyc numbers: ' . $ex->getMessage()); }
    render(t('بيانات الهوية للرقم'), 'phone_kyc', function () use ($needFix) { ?>
      <?php if ($needFix): ?><section class="card p-5 mb-4"><h2 class="font-bold text-ink-900"><?= e(t('أرقام تنتظر تصحيح البيانات')) ?></h2>
        <ul class="mt-3 divide-y divide-ink-100"><?php foreach ($needFix as $n): ?><li class="flex flex-wrap items-center justify-between gap-3 py-3"><span class="font-medium" dir="ltr"><?= e((string)($n['phoneNumber'] ?? '')) ?></span><a class="btn-primary" href="<?= e(url('phone_kyc', ['fix' => (string)$n['_id']])) ?>"><?= e(t('تصحيح البيانات')) ?></a></li><?php endforeach; ?></ul></section><?php endif; ?>
      <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('file', 'w-7 h-7') ?></div>
        <div class="ds-state-title"><?= e(t('ابدأ باختيار الرقم')) ?></div>
        <div class="ds-state-text"><?= e(t('تطلب بعض الدول بيانات هوية قبل تفعيل الرقم. اختر الدولة والرقم أولًا، ثم نعرض لك المستندات المطلوبة فقط.')) ?></div>
        <div class="ds-state-actions"><a class="<?= $needFix ? 'btn-ghost' : 'btn-primary' ?>" href="<?= e(url('phone_numbers', ['buy' => 1])) ?>"><?= e(t('اختيار رقم')) ?></a><a class="btn-ghost" href="<?= e(url('phone_numbers')) ?>"><?= e(t('← رجوع للأرقام')) ?></a></div></div>
    <?php });
    exit;
}
if ($country === '' && $fix === '') { flash('error', t('اختر الدولة والرقم أولًا.')); redirect(url('phone_numbers', ['buy' => 1])); }

/* ---------- المواصفات والسعر: من الخدمة، للعرض وللتحقق عند الإرسال ---------- */
$spec = null; $apiError = null; $num = null; $price = null; $priceKnown = false;
if ($fx) {
    $spec = $fx; $price = 400; $priceKnown = true; if ($fix) $num = ['phoneNumber' => $fix];
} elseif ($z) {
    try {
        if ($fix) {
            $num = ph_own_number($z, $fix);
            if (!$num || (($num['status'] ?? '') !== 'regulatory_declined' && ($num['regulatoryInfoStatus'] ?? '') !== 'action_required')) {
                flash('error', t('هذا الرقم لا ينتظر تصحيح بيانات الآن.')); redirect(url('phone_numbers'));
            }
            $spec = ph_remediation($z, $fix);
        } else {
            $offer = ph_offer(ph_countries($z), $country, $numberType);
            if (!$offer) { flash('error', t('هذه الدولة أو هذا النوع غير متاح للشراء الآن.')); redirect(url('phone_numbers', ['buy' => 1])); }
            $spec = ph_kyc_spec($z, $country, $numberType);
            if ($numberType === '' && !empty($spec['numberType'])) $offer = ph_offer(ph_countries($z), $country, (string)$spec['numberType']) ?? $offer;
            $price = $offer['cents']; $priceKnown = $price !== null;
        }
    } catch (ZernioException $ex) { $apiError = ph_err($ex); }
}
$fields = array_values(array_filter((array)($spec['fields'] ?? $spec['requirements'] ?? []), 'is_array'));
$ridOf = function (array $f): string { return preg_replace('/[^A-Za-z0-9_-]/', '', (string)($f['requirementId'] ?? $f['id'] ?? '')); };
$labelOf = function (array $f) use ($ridOf): string { return (string)($f['label'] ?? $ridOf($f)); };
$reusable = array_values(array_filter((array)($spec['reusable']['options'] ?? []), function ($o) { return is_array($o) && ($o['id'] ?? '') !== ''; }));
$old = [];

/* ---------- الإرسال ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // عند الخطأ نعيد عرض الصفحة في الطلب نفسه: لا نحفظ بيانات الهوية في جلسة العضو
    $str = function ($v): string { return is_string($v) ? trim($v) : ''; };
    $old = ['values' => array_map($str, (array)($_POST['values'] ?? [])), 'address' => array_map(function ($a) use ($str) { return array_map($str, (array)$a); }, (array)($_POST['address'] ?? [])), 'first' => $str($_POST['first'] ?? ''), 'last' => $str($_POST['last'] ?? ''), 'aud' => $str($_POST['aud'] ?? ''), 'reuse' => $str($_POST['reuse'] ?? '')];
    $claim = null;
    try {
        if (!$z) throw new SmsGateException(t('لم يُنفّذ الطلب: خدمة الاتصال غير مربوطة بهذه الشركة.'));
        if ($apiError) throw new SmsGateException($apiError);
        if (empty($_POST['confirm'])) throw new SmsGateException($fix ? t('أكّد أن البيانات صحيحة ومطابقة للمستندات.') : t('لازم تعلّم على مربع التأكيد إنك موافق على السعر.'));
        if (!$fix) {
            if (!$priceKnown) throw new SmsGateException(t('لم نتمكن من معرفة السعر الحالي لهذا الرقم، فلم يُطلب. حاول مرة أخرى بعد قليل.'));
            if ((string)$price !== $str($_POST['price'] ?? '')) throw new SmsGateException(t('تغيّر السعر إلى %s شهريًا. حدّث الصفحة وراجعه قبل الإرسال.', ph_money_cents($price)));
        }
        $body = [];
        if ($old['reuse'] !== '' && !$fix) {
            if (!in_array($old['reuse'], array_map(function ($o) { return (string)$o['id']; }, $reusable), true)) throw new SmsGateException(t('البيانات المحفوظة التي اخترتها لم تعد متاحة. اختر غيرها أو أدخل بيانات جديدة.'));
            $body = ['reuse' => true, 'reuseOptionId' => $old['reuse']];
        } else {
            $values = []; $address = []; $docs = []; $sum = 0; $miss = [];
            foreach ($fields as $f) {
                $rid = $ridOf($f); $kind = (string)($f['kind'] ?? 'text'); $lb = $labelOf($f); $req = ($f['required'] ?? true) !== false;
                if (($f['audience'] ?? '') === 'business' && $old['aud'] === 'person') continue;
                if ($kind === 'action') { if ($req && ($old['first'] === '' || $old['last'] === '')) $miss[] = $lb; continue; }
                if ($rid === '') continue;
                if ($kind === 'text' || $kind === 'date') {
                    $v = mb_substr($old['values'][$rid] ?? '', 0, 4000);
                    if ($v === '') { if ($req) $miss[] = $lb; continue; }
                    if ($kind === 'date') {
                        $v = ph_digits($v); $p = explode('-', $v);
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int)$p[1], (int)$p[2], (int)$p[0])) throw new SmsGateException(t('التاريخ في «%s» غير صحيح.', $lb));
                    }
                    $values[$rid] = $v;
                } elseif ($kind === 'address') {
                    $a = array_map(function ($x) { return mb_substr($x, 0, 200); }, array_intersect_key($old['address'][$rid] ?? [], array_flip(['street_address', 'extended_address', 'locality', 'administrative_area', 'postal_code', 'country_code'])));
                    $a['country_code'] = strtoupper($a['country_code'] ?? '');
                    $local = ($f['addressMatch'] ?? '') !== 'worldwide' ? strtoupper((string)($f['localTo'] ?? $country)) : '';
                    $given = array_filter(array_diff_key($a, ['country_code' => 1]), 'strlen');
                    if (!$given && !$req) continue;
                    if (($a['street_address'] ?? '') === '' || ($a['locality'] ?? '') === '' || ($a['postal_code'] ?? '') === '') { $miss[] = $lb; continue; }
                    if ($local !== '') $a['country_code'] = $local; // الحقل مقفل في الصفحة، والخادم لا يثق بما وصل منه
                    if (!preg_match('/^[A-Z]{2}$/', $a['country_code'])) throw new SmsGateException(t('اكتب رمز الدولة من حرفين في «%s».', $lb));
                    $address[$rid] = array_filter($a, 'strlen');
                } elseif ($kind === 'file') {
                    $raw = null; foreach (array_keys((array)($_FILES['docs']['name'] ?? [])) as $k) if (preg_replace('/[^A-Za-z0-9_-]/', '', (string)$k) === $rid) $raw = $k;
                    $er = $raw === null || is_array($_FILES['docs']['error'][$raw]) ? UPLOAD_ERR_NO_FILE : $_FILES['docs']['error'][$raw];
                    if ($er === UPLOAD_ERR_NO_FILE) { if ($req) $miss[] = $lb; continue; }
                    $tmp = (string)$_FILES['docs']['tmp_name'][$raw];
                    if ($er === UPLOAD_ERR_INI_SIZE || $er === UPLOAD_ERR_FORM_SIZE) throw new SmsGateException(t('الملف "%s" أكبر من 10 ميجا.', $lb));
                    if ($er !== UPLOAD_ERR_OK || !is_uploaded_file($tmp) || ($sz = (int)filesize($tmp)) < 100) throw new SmsGateException(t('الملف "%s" ماترفعش. جرّب تاني.', $lb));
                    if ($sz > 10 * 1048576) throw new SmsGateException(t('الملف "%s" أكبر من 10 ميجا.', $lb));
                    if (($sum += $sz) > 30 * 1048576) throw new SmsGateException(t('مجموع الملفات أكبر من 30 ميجا. صغّر حجم بعضها.'));
                    $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][function_exists('mime_content_type') ? (string)mime_content_type($tmp) : ''] ?? '';
                    if ($ext === '') throw new SmsGateException(t('الملف "%s" لازم يكون PDF أو صورة (JPG/PNG/WebP).', $lb));
                    $docs[] = [$rid, 'document-' . substr($rid, 0, 40) . '.' . $ext, $tmp]; // لا نرسل اسم الملف الأصلي: قد يحمل بيانات شخصية
                }
            }
            if ($miss) throw new SmsGateException(t('أكمل الحقول الناقصة: %s', implode('، ', array_slice($miss, 0, 5)) . (count($miss) > 5 ? '…' : '')));
            if ($values) $body['values'] = $values;
            if ($address) $body['address'] = $address;
            if ($docs) {
                @ini_set('memory_limit', '512M');
                foreach ($docs as $d) $body['documents'][] = ['requirementId' => $d[0], 'filename' => $d[1], 'base64' => base64_encode((string)file_get_contents($d[2]))];
            }
            if ($old['first'] !== '') $body['endUserFirstName'] = mb_substr($old['first'], 0, 100);
            if ($old['last'] !== '') $body['endUserLastName'] = mb_substr($old['last'], 0, 100);
            if ($fix && !$body) throw new SmsGateException(t('املا البيانات المطلوبة الأول.'));
        }
        @set_time_limit(180);
        $sig = $fix ?: $country . '|' . $numberType . '|' . $areaCode . '|' . $phoneNumber;
        if (!ph_claim('kyc', $sig, 600)) throw new SmsGateException(t('أُرسل طلب لهذا الرقم قبل قليل. راجع حالته في صفحة الأرقام قبل إرسال طلب جديد يُحتسب عليك.'));
        $claim = $sig;
        if ($fix) {
            ph_remediate_submit($z, $fix, $body);
            log_activity('phone.kyc_fix', (string)($num['phoneNumber'] ?? $fix));
            flash('success', t('التصحيحات اتبعتت للمراجعة. الرقم بيتفعل عادة خلال 1-3 أيام عمل بعد القبول.'));
        } else {
            // معرّف ثابت للمحتوى نفسه: إعادة الإرسال بعد انقطاع لا تنشئ طلبًا مدفوعًا ثانيًا
            $sid = 'kyc_' . substr(hash('sha256', (int)ws('id') . '|' . $sig . '|' . json_encode($body)), 0, 40);
            $body += ['profileId' => current_profile_id($z), 'country' => $country, 'quantity' => 1, 'wantsSms' => $wantsSms, 'submissionId' => $sid];
            if ($numberType !== '') $body['numberType'] = $numberType;
            if ($areaCode !== '') $body['areaCode'] = $areaCode;
            if ($phoneNumber !== '') $body['phoneNumber'] = $phoneNumber;
            if ($preorder) $body['preOrder'] = true;
            $r = ph_kyc_submit($z, $body);
            log_activity('phone.kyc_submit', implode(' · ', array_filter([$country, $numberType, $phoneNumber, ph_money_cents($price), !empty($r['preOrder']) ? 'preorder' : ''])));
            $st = (string)($r['status'] ?? '');
            flash('success', $st === 'kyc_already_submitted' ? t('البيانات دي اتبعتت قبل كده ولسه تحت المراجعة.') : (!empty($r['preOrder']) ? t('الرقم اتطلب مسبقًا وهيتوفر خلال أسابيع.') : t('بيانات الهوية اتبعتت والرقم اتطلب. المراجعة بتاخد عادة 1-3 أيام عمل، وهتلاقي حالته في صفحة الأرقام.')));
        }
        redirect(url('phone_numbers'));
    } catch (SmsGateException $ex) {
        flash('error', $ex->getMessage());
    } catch (ZernioException $ex) {
        if ($claim !== null) { if (ph_unknown($ex)) log_activity('phone.unknown', 'kyc ' . $claim); else ph_unclaim('kyc', $claim); }
        $m = $ex->getMessage();
        if ($ex->status === 409 && stripos($m, 'pre_order') !== false) flash('error', t('لا توجد أرقام متاحة الآن في هذه المنطقة. فعّل «اطلبه مسبقًا» ثم أرسل مرة أخرى.'));
        else {
            // رفض البيانات: ملاحظة المزود تحدد الحقل، فنعرضها بلا البادئة التقنية
            $note = in_array((int)$ex->status, [400, 422], true) ? trim(preg_replace('/^[^:]{0,60}\(\d+\):\s*/u', '', $m)) : '';
            flash('error', ph_err($ex, $claim !== null) . ($note !== '' && $note[0] !== '{' && $note[0] !== '[' ? ' ' . t('ملاحظة المزود: %s', mb_substr($note, 0, 200)) : ''));
        }
    } catch (Throwable $ex) {
        if ($claim !== null) log_activity('phone.unknown', 'kyc ' . $claim);
        error_log('kyc: ' . get_class($ex) . ' line ' . $ex->getLine()); // بلا نص الرسالة: قد تحمل بيانات هوية
        flash('error', t('حدث خطأ غير متوقع. راجع صفحة الأرقام قبل إعادة الإرسال.'));
    }
}

render($fix ? t('تصحيح بيانات الرقم') : t('بيانات الهوية للرقم'), 'phone_kyc', function () use ($z, $fx, $spec, $apiError, $country, $numberType, $areaCode, $phoneNumber, $wantsSms, $fix, $preorder, $old, $price, $num, $fields, $reusable) {
    $countryPrice = $price;
    if (!$z && !$fx) { no_api_box(); return; }
    echo '<a class="link text-sm" href="' . e(url('phone_numbers')) . '">' . e(t('← رجوع للأرقام')) . '</a><div class="h-3"></div>';
    if ($apiError) { ph_error_state($apiError); return; }
    $hasBiz = (bool)array_filter($fields, function ($f) { return ($f['audience'] ?? '') === 'business'; });
    $cc = strtoupper($country ?: (string)($num['country'] ?? ''));
    $flag = $cc !== '' ? country_flag($cc) : '';
    $typeName = ['local' => t('محلي'), 'mobile' => t('موبايل'), 'national' => t('قومي'), 'toll_free' => t('مجاني للمتصل')];
    $kindLabel = ['text' => t('نص'), 'date' => t('تاريخ'), 'address' => t('عنوان'), 'file' => t('ملف'), 'action' => t('تحقق بالوش')];
    ?>
    <?php if (!empty($spec['pendingReview'])): ?>
      <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 mb-5 text-sm text-amber-900"><?= e(t('فيه بيانات للدولة دي لسه تحت المراجعة. لو بعت تاني هيتعمل طلب جديد.')) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="kyc" class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start">
      <?= csrf_field() ?>
      <?php if (!$fix): ?><input type="hidden" name="price" value="<?= e((string)$countryPrice) ?>"><?php endif; ?>
      <?php foreach (['country' => $fix ? '' : $country, 'numberType' => $numberType, 'areaCode' => $areaCode, 'phoneNumber' => $phoneNumber, 'sms' => $wantsSms ? '1' : '', 'fix' => $fix] as $k => $v): if ($v === '') continue; ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endforeach; ?>

      <div class="min-w-0 space-y-4">
        <div class="ui-head">
          <div class="min-w-0">
            <h2><?= e($fix ? t('صحح البيانات اللي المراجعة رفضتها') : t('بيانات الهوية المطلوبة')) ?></h2>
            <p><?= e($fix ? t('دي الحاجات اللي اتعلّم عليها بس. الطلب نفسه مش هيتحسب تاني.') : t('الدولة دي بتطلب تعرف مين صاحب الرقم قبل ما يتفعل. البيانات بتروح لمزود الأرقام مباشرة.')) ?></p>
          </div>
          <div id="kyc-prog" role="status" class="text-sm font-bold text-ink-900 whitespace-nowrap"></div>
        </div>

        <?php if ($reusable && !$fix): ?>
          <div class="card p-5">
            <div class="font-bold text-ink-900 mb-1"><?= e(t('استخدم بيانات اتقبلت قبل كده')) ?></div>
            <p class="text-xs text-ink-500 mb-3"><?= e(t('لو اخترت واحدة منهم مش محتاج تملا الفورم تاني.')) ?></p>
            <div class="space-y-2">
              <label class="flex items-center gap-2 text-sm"><input type="radio" name="reuse" value="" <?= ($old['reuse'] ?? '') === '' ? 'checked' : '' ?>> <?= e(t('لا، هملا بيانات جديدة')) ?></label>
              <?php foreach ($reusable as $o): ?><label class="flex items-center gap-2 text-sm"><input type="radio" name="reuse" value="<?= e((string)$o['id']) ?>" <?= ($old['reuse'] ?? '') === (string)$o['id'] ? 'checked' : '' ?>> <span dir="auto"><?= e((string)($o['label'] ?? $o['name'] ?? t('بيانات مقبولة سابقًا'))) ?></span></label><?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($hasBiz): ?>
          <div class="card p-5" id="kyc-aud">
            <div class="font-bold text-ink-900 mb-3"><?= e(t('الرقم هيتسجل باسم مين؟')) ?></div>
            <div class="grid grid-cols-2 gap-2">
              <?php foreach (['business' => [t('شركة'), t('سجل تجاري وموقع الشركة')], 'person' => [t('شخص'), t('بطاقة أو باسبور')]] as $k => $l): ?>
                <label class="cursor-pointer"><input type="radio" name="aud" value="<?= $k ?>" class="peer sr-only" <?= (($old['aud'] ?? '') ?: 'business') === $k ? 'checked' : '' ?>>
                  <span class="block rounded-xl border border-ink-200 p-3 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:ring-2 peer-checked:ring-brand-200 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 transition"><span class="block font-medium text-ink-900"><?= e($l[0]) ?></span><span class="block text-xs text-ink-500"><?= e($l[1]) ?></span></span></label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div id="kyc-fields" class="space-y-4">
        <?php if (!$fields): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('check', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('مفيش بيانات مطلوبة. تقدر تكمل على طول.')) ?></div></div><?php endif; ?>
        <?php foreach ($fields as $i => $f):
          $rid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($f['requirementId'] ?? $f['id'] ?? ''));
          $kind = (string)($f['kind'] ?? 'text');
          $status = (string)($f['status'] ?? '');
          if ($rid === '' && $kind !== 'action') continue;
          $req = ($f['required'] ?? true) !== false; $fid = 'kf-' . $i; $lab = (string)($f['label'] ?? $rid);
        ?>
          <div class="kyc-f card p-5" data-kind="<?= e($kind) ?>" data-aud="<?= e((string)($f['audience'] ?? '')) ?>" data-req="<?= $req ? 1 : 0 ?>" role="group" aria-labelledby="<?= $fid ?>-l">
            <div class="flex items-start gap-3 mb-3">
              <span class="kyc-n w-7 h-7 shrink-0 rounded-full bg-ink-100 text-ink-600 text-xs font-bold flex items-center justify-center"><?= $i + 1 ?></span>
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2"><?= in_array($kind, ['text', 'date', 'file'], true) ? '<label for="' . $fid . '"' : '<span' ?> id="<?= $fid ?>-l" class="kyc-l font-medium text-ink-900" dir="auto"><?= e($lab) ?><?= in_array($kind, ['text', 'date', 'file'], true) ? '</label>' : '</span>' ?>
                  <?php if (!$req): ?><span class="text-xs text-ink-500"><?= e(t('اختياري')) ?></span><?php endif; ?>
                  <span class="rounded-full bg-ink-50 text-ink-500 text-[11px] px-2 py-0.5"><?= e($kindLabel[$kind] ?? t('نص')) ?></span>
                  <?php if (($f['audience'] ?? '') === 'business'): ?><span class="rounded-full bg-brand-50 text-brand-700 text-[11px] px-2 py-0.5"><?= e(t('للشركات بس')) ?></span><?php endif; ?>
                  <?php if ($status === 'declined'): ?><span class="rounded-full bg-red-50 text-red-700 text-[11px] px-2 py-0.5"><?= e(t('مرفوض')) ?></span><?php endif; ?>
                  <?php if (!empty($f['recencyMonths'])): ?><span class="rounded-full bg-amber-50 text-amber-700 text-[11px] px-2 py-0.5"><?= e(t('مش أقدم من %s شهور', (int)$f['recencyMonths'])) ?></span><?php endif; ?>
                </div>
                <?php if (!empty($f['reason'])): ?><p class="text-xs text-red-700 mt-1" dir="auto"><?= e((string)$f['reason']) ?></p><?php endif; ?>
                <?php if (!empty($f['description']) || !empty($f['example'])): ?>
                  <details class="mt-1 text-xs text-ink-600">
                    <summary class="cursor-pointer text-brand-700"><?= e(t('المطلوب بالظبط ومثال')) ?></summary>
                    <?php if (!empty($f['description'])): ?><p class="mt-2 leading-relaxed" dir="auto"><?= e((string)$f['description']) ?></p><?php endif; ?>
                    <?php if (!empty($f['example'])): ?><p class="mt-2 rounded-lg bg-ink-50 p-2 leading-relaxed" dir="auto"><b><?= e(t('مثال:')) ?></b> <?= e((string)$f['example']) ?></p><?php endif; ?>
                  </details>
                <?php endif; ?>
              </div>
            </div>
            <?php if ($kind === 'text'): $v = (string)($old['values'][$rid] ?? ''); $long = mb_strlen((string)($f['description'] ?? '')) > 400 || stripos((string)($f['label'] ?? ''), 'description') !== false; ?>
              <?php if ($long): ?><textarea id="<?= $fid ?>" maxlength="4000" name="values[<?= e($rid) ?>]" rows="3" class="kyc-in input" dir="auto"><?= e($v) ?></textarea>
              <?php else: ?><input id="<?= $fid ?>" maxlength="4000" name="values[<?= e($rid) ?>]" class="kyc-in input" dir="auto" value="<?= e($v) ?>" <?= stripos((string)($f['label'] ?? ''), 'url') !== false ? 'type="url" placeholder="https://"' : '' ?>><?php endif; ?>
            <?php elseif ($kind === 'date'): ?>
              <input type="date" id="<?= $fid ?>" name="values[<?= e($rid) ?>]" class="kyc-in input sm:!w-56" value="<?= e((string)($old['values'][$rid] ?? '')) ?>">
            <?php elseif ($kind === 'address'): $a = (array)($old['address'][$rid] ?? []); $local = ($f['addressMatch'] ?? '') !== 'worldwide' ? strtoupper((string)($f['localTo'] ?? $cc)) : ''; ?>
              <div class="grid sm:grid-cols-2 gap-3">
                <label class="block sm:col-span-2"><span class="label"><?= e(t('الشارع ورقم المبنى')) ?></span><input name="address[<?= e($rid) ?>][street_address]" class="kyc-in input" dir="auto" value="<?= e((string)($a['street_address'] ?? '')) ?>" autocomplete="street-address"></label>
                <label class="block"><span class="label"><?= e(t('المدينة')) ?></span><input name="address[<?= e($rid) ?>][locality]" class="kyc-in input" dir="auto" value="<?= e((string)($a['locality'] ?? '')) ?>" autocomplete="address-level2"></label>
                <label class="block"><span class="label"><?= e(t('المحافظة / الولاية (لو موجودة)')) ?></span><input name="address[<?= e($rid) ?>][administrative_area]" maxlength="200" class="input" dir="auto" value="<?= e((string)($a['administrative_area'] ?? '')) ?>" autocomplete="address-level1"></label>
                <label class="block"><span class="label"><?= e(t('الرقم البريدي')) ?></span><input name="address[<?= e($rid) ?>][postal_code]" class="kyc-in input" dir="ltr" value="<?= e((string)($a['postal_code'] ?? '')) ?>" autocomplete="postal-code"></label>
                <label class="block"><span class="label"><?= e(t('الدولة (كود من حرفين)')) ?></span><input name="address[<?= e($rid) ?>][country_code]" class="kyc-in input uppercase" dir="ltr" maxlength="2" value="<?= e((string)($local ?: ($a['country_code'] ?? ''))) ?>" <?= $local ? 'readonly' : '' ?> placeholder="<?= e(function_exists('ws_country') ? ws_country() : 'SA') ?>"></label>
              </div>
              <?php if ($local): ?><p class="text-[11px] text-amber-700 mt-2"><?= e(t('العنوان لازم يكون جوه %s.', function_exists('country_name') ? country_name($local) : $local)) ?></p><?php endif; ?>
              <p class="text-[11px] text-ink-500 mt-1"><?= e(t('اكتب العنوان بالإنجليزي زي ما هو مكتوب في المستندات.')) ?></p>
            <?php elseif ($kind === 'file'): ?>
              <div class="kyc-drop relative flex items-center gap-3 rounded-xl border-2 border-dashed border-ink-200 hover:border-brand-400 p-4 cursor-pointer transition">
                <span class="w-10 h-10 shrink-0 rounded-lg bg-brand-50 text-brand-600 flex items-center justify-center"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20V8M7 13l5-5 5 5M4 4h16"/></svg></span>
                <span class="min-w-0 flex-1"><span class="kyc-fn block text-sm font-medium text-ink-800 truncate"><?= e(t('اختار ملف أو اسحبه هنا')) ?></span><span id="<?= $fid ?>-d" class="kyc-fs block text-xs text-ink-500"><?= e(t('PDF أو صورة · لحد 10 ميجا · البطاقة: الوشين في ملف واحد')) ?></span></span>
                <input type="file" id="<?= $fid ?>" data-no-shrink name="docs[<?= e($rid) ?>]" accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="<?= $fid ?>-d" class="kyc-in absolute inset-0 w-full h-full opacity-0 cursor-pointer">
              </div>
              <button type="button" class="kyc-rm hidden mt-2 text-xs text-red-700 min-h-[32px]"><?= e(t('إزالة الملف')) ?></button>
            <?php elseif ($kind === 'action'): ?>
              <div class="grid sm:grid-cols-2 gap-3">
                <label class="block"><span class="label"><?= e(t('الاسم الأول (زي البطاقة)')) ?></span><input name="first" class="kyc-in input" dir="auto" value="<?= e((string)($old['first'] ?? '')) ?>"></label>
                <label class="block"><span class="label"><?= e(t('اسم العيلة')) ?></span><input name="last" class="kyc-in input" dir="auto" value="<?= e((string)($old['last'] ?? '')) ?>"></label>
              </div>
              <p class="text-xs text-ink-500 mt-2"><?= e(t('بعد ما الطلب يتبعت، هيظهر لك في صفحة الأرقام لينك تحقق بالوش والبطاقة من الموبايل (دقيقتين).')) ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
      </div>

      <aside class="lg:sticky lg:top-4 card p-5 space-y-4">
        <div>
          <div class="text-xs text-ink-500"><?= e($fix ? t('الرقم') : t('الطلب')) ?></div>
          <div class="text-lg font-bold text-ink-900 mt-1" dir="ltr" style="text-align:start"><?= e($fix ? (string)($num['phoneNumber'] ?? '') : ($phoneNumber ?: $flag . ' ' . (function_exists('country_name') ? country_name($cc) : $cc))) ?></div>
          <div class="text-xs text-ink-500"><?= e(implode(' · ', array_filter([$typeName[$spec['numberType'] ?? $numberType] ?? '', $areaCode ? t('كود %s', $areaCode) : '', $wantsSms ? 'SMS' : '']))) ?></div>
        </div>
        <div>
          <div class="flex justify-between text-xs text-ink-500 mb-1"><span><?= e(t('اكتمال البيانات')) ?></span><span id="kyc-pct"></span></div>
          <div class="h-2 rounded-full bg-ink-100 overflow-hidden" role="progressbar" id="kyc-pb" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e(t('اكتمال البيانات')) ?>"><div id="kyc-bar" class="h-full bg-brand-600 transition-all" style="width:0"></div></div>
          <ul id="kyc-miss" class="mt-2 text-xs text-ink-600 space-y-0.5"></ul>
        </div>
        <?php if (!$fix && $countryPrice !== null): ?>
          <div class="rounded-xl bg-ink-50 p-3 text-sm flex justify-between"><span class="text-ink-600"><?= e(t('في الشهر')) ?></span><b dir="ltr"><?= e(ph_money_cents($countryPrice)) ?></b></div>
        <?php elseif (!$fix): ?><p class="rounded-xl bg-red-50 border border-red-200 p-3 text-sm text-red-800" role="alert"><?= e(t('تعذّرت معرفة السعر الآن، لذلك لا يمكن إرسال الطلب. حدّث الصفحة بعد قليل.')) ?></p>
        <?php endif; ?>
        <?php if (!$fix): ?><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="preorder" value="1" class="mt-1" <?= $preorder ? 'checked' : '' ?>> <span><?= e(t('إن لم يتوفر رقم الآن، اطلبه مسبقًا (يتوفر خلال 2-4 أسابيع)')) ?></span></label><?php endif; ?>
        <?php if ($fix): ?>
          <label class="flex items-start gap-2 text-sm rounded-xl bg-ink-50 border border-ink-200 p-3 cursor-pointer"><input type="checkbox" name="confirm" value="1" id="kyc-ok" class="mt-1"><span><?= e(t('البيانات صحيحة ومطابقة للمستندات.')) ?></span></label>
        <?php else: ?>
          <label class="flex items-start gap-2 text-sm rounded-xl bg-amber-50 border border-amber-200 p-3 text-amber-900 cursor-pointer"><input type="checkbox" name="confirm" value="1" id="kyc-ok" class="mt-1">
            <span><?= e($countryPrice !== null ? t('فاهم إن الرقم هيتحسب عليه %s كل شهر بعد ما يتفعل، والبيانات صحيحة ومطابقة للمستندات.', ph_money_cents($countryPrice)) : t('البيانات صحيحة ومطابقة للمستندات، وفاهم إن الرقم بيتحسب بعد ما يتفعل.')) ?></span></label>
        <?php endif; ?>
        <button id="kyc-go" class="btn-primary w-full disabled:opacity-50"><?= e($fix ? t('ابعت التصحيحات') : t('ابعت البيانات واطلب الرقم')) ?></button>
        <p class="text-xs text-ink-500"><?= e(t('تُرسل البيانات والمستندات إلى مزود الأرقام مباشرة، ولا تُحفظ نسخة منها في المنصة.')) ?></p>
        <p class="text-xs text-ink-500"><?= e(t('الأسماء والشروح جاية من مزود الأرقام بالإنجليزي زي ما هي عشان مايتغيرش معناها.')) ?></p>
      </aside>
    </form>
    <script<?= csp_nz() ?>>window.KYX = <?= json_encode(['fix' => (bool)$fix, 'price' => $fix || $countryPrice !== null, 's' => ['sum' => t('مجموع الملفات أكبر من 30 ميجا. صغّر حجم بعضها.'), 'more' => t('و%s أخرى'), 'empty' => t('الملف فارغ'),'step' => t('%s من %s'), 'pick' => t('اختار ملف أو اسحبه هنا'), 'big' => t('أكبر من 10 ميجا'), 'type' => t('لازم PDF أو صورة'), 'left' => t('ناقص:'), 'confirm' => t('ستُرسل بيانات الهوية ويُطلب الرقم، ويُحتسب %s شهريًا بعد تفعيله. هل تريد المتابعة؟', ph_money_cents($countryPrice)), 'confirmFix' => t('هتبعت التصحيحات للمراجعة. متأكد؟'), 'sending' => t('بيتبعت...')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-phone_kyc.js?v=<?= asset_v('assets/ui-phone_kyc.js') ?>"></script>
    <?php
});
