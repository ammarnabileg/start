<?php
$err = null;
$z = zernio_or_null($err);
$apiError = null;

$wsCc = function_exists('ws_country') ? strtoupper((string)ws_country()) : '';
$phTypes = ['local', 'mobile', 'national', 'toll_free'];
$cleanCc = function ($v) { $v = strtoupper(trim((string)$v)); return preg_match('/^[A-Z]{2}$/', $v) ? $v : ''; };
$availKey = 'ph_avail_' . (int)ws('id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $back = url('phone_numbers');
    $claim = null;
    try {
        if (!can('phone.spend')) {
            flash('error', t('شراء وإلغاء الأرقام بيكلف فلوس، فصاحب الشركة بس اللي يقدر يعمله.'));
        } elseif (!$z) {
            flash('error', t('لم يُنفّذ الطلب: خدمة الاتصال غير مربوطة بهذه الشركة.'));
        } elseif ($action === 'buy') {
            $country = $cleanCc($_POST['country'] ?? '');
            $type = in_array((string)($_POST['numberType'] ?? ''), $phTypes, true) ? (string)$_POST['numberType'] : '';
            $number = ph_e164((string)($_POST['phoneNumber'] ?? ''));
            $wantsSms = !empty($_POST['wantsSms']);
            $back = url('phone_numbers', array_filter(['buy' => 1, 'country' => $country, 'numberType' => $type, 'sms' => $wantsSms ? 1 : null]));
            $av = $_SESSION[$availKey] ?? []; $hit = $av['n'][$number] ?? null; // نتيجة البحث التي عرضها الخادم نفسه
            if (empty($_POST['confirm'])) {
                flash('error', t('لازم تعلّم على مربع التأكيد إنك موافق على السعر.'));
            } elseif ($number === '' || $country === '') {
                flash('error', t('اختار رقم من النتايج.'));
            } elseif (!$hit || ($av['country'] ?? '') !== $country || ($av['type'] ?? '') !== $type || time() - (int)($av['at'] ?? 0) > 1800) {
                flash('error', t('انتهت صلاحية نتائج البحث أو تغيّرت. ابحث مرة أخرى ثم اختر الرقم.'));
            } elseif ($wantsSms && !$hit['sms']) {
                flash('error', t('هذا الرقم لا يرسل SMS. اختر رقمًا آخر أو ألغِ شرط SMS.'));
            } else {
                $offer = ph_offer(ph_countries($z), $country, $type);
                $cents = $hit['cents'] ?? ($offer['cents'] ?? null);
                if ($offer && $offer['kyc']) redirect(url('phone_kyc', array_filter(['country' => $country, 'numberType' => $type ?: null, 'phoneNumber' => $number, 'sms' => $wantsSms ? 1 : null])));
                if (!$offer || $cents === null) {
                    flash('error', t('لم نتمكن من معرفة السعر الحالي لهذا الرقم، فلم يُشترَ. أعد البحث بعد قليل.')); redirect($back);
                }
                if ((string)$cents !== (string)($_POST['price'] ?? '')) {
                    flash('error', t('تغيّر السعر إلى %s شهريًا. أعد البحث وراجعه قبل الشراء.', ph_money_cents($cents))); redirect($back);
                }
                foreach (ph_numbers_fresh($z) as $o) if (ph_e164((string)($o['phoneNumber'] ?? '')) === $number && ($o['status'] ?? '') !== 'released') { flash('success', t('الرقم ده اتشرى قبل كده ومش هيتحسب تاني.')); redirect(url('phone_numbers')); }
                if (!ph_claim('buy', $number, 900)) {
                    flash('error', t('يوجد طلب شراء لهذا الرقم قيد التنفيذ. حدّث قائمة أرقامك بعد دقائق قبل المحاولة مرة أخرى.')); redirect(url('phone_numbers'));
                }
                $claim = ['buy', $number];
                @set_time_limit(180);
                $body = [
                    'profileId' => current_profile_id($z), 'country' => $country, 'phoneNumber' => $number,
                    'connectWhatsapp' => false, 'wantsSms' => $wantsSms,
                    // معرّف ثابت لنفس الرقم ونفس البحث: إعادة الإرسال لا تُنشئ طلبًا مدفوعًا ثانيًا
                    'purchaseIntentId' => 'pn_' . substr(sha1((int)ws('id') . '|' . $number . '|' . (int)$av['at']), 0, 32),
                ];
                if ($type !== '') $body['numberType'] = $type;
                $r = ph_purchase($z, $body);
                $st = (string)($r['status'] ?? ''); $detail = $number . ' · ' . $country . ($type !== '' ? ' · ' . $type : '') . ' · ' . ph_money_cents($cents);
                if ($st === 'kyc_required') {
                    ph_unclaim('buy', $number);
                    flash('success', t('الدولة دي محتاجة بيانات هوية (KYC) قبل ما الرقم يتطلب. املاها هنا.'));
                    redirect(url('phone_kyc', array_filter(['country' => $country, 'numberType' => (string)($r['numberType'] ?? $type) ?: null, 'phoneNumber' => $number, 'sms' => $wantsSms ? 1 : null])));
                } elseif (!empty($r['checkoutUrl'])) {
                    log_activity('phone.checkout', $detail);
                    $lk = ph_https($r['checkoutUrl']);
                    if ($lk !== '') { $_SESSION['ph_link_' . (int)ws('id')] = ['u' => $lk, 'n' => $number, 'at' => time()]; flash('success', t('كمل الدفع من اللينك اللي تحت عشان الرقم يتفعل.')); }
                    else flash('error', t('طُلب الرقم، لكن رابط الدفع الذي وصل غير صالح. أكمل الدفع من حساب خدمة الاتصال.'));
                } elseif ($st === 'already_purchased') {
                    flash('success', t('الرقم ده اتشرى قبل كده ومش هيتحسب تاني.'));
                } else {
                    log_activity('phone.buy', $detail);
                    flash('success', t('الرقم %s اتشرى.', "\u{2066}" . (string)($r['phoneNumber']['phoneNumber'] ?? $number) . "\u{2069}"));
                }
                unset($_SESSION[$availKey]);
                $back = url('phone_numbers');
            }
        } elseif ($action === 'release') {
            $id = (string)($_POST['id'] ?? '');
            $own = ph_own_number($z, $id);
            if (empty($_POST['confirm'])) {
                flash('error', t('لازم تعلّم على مربع التأكيد قبل إلغاء الرقم.'));
            } elseif (!$own || in_array($own['status'] ?? '', ['releasing', 'released'], true)) {
                flash('error', t('الرقم مش موجود.'));
            } elseif (substr(preg_replace('/\D/', '', ph_digits((string)($_POST['last4'] ?? ''))), -4) !== substr(preg_replace('/\D/', '', (string)($own['phoneNumber'] ?? '')), -4)) {
                flash('error', t('لم يُلغَ الرقم: آخر أربعة أرقام كتبتها لا تطابقه.'));
            } elseif (!ph_claim('release', $id, 120)) {
                flash('error', t('طلب إلغاء هذا الرقم قيد التنفيذ بالفعل.'));
            } else {
                $claim = ['release', $id];
                ph_release($z, $id);
                log_activity('phone.release', (string)($own['phoneNumber'] ?? $id));
                flash('success', t('الرقم اتلغى.'));
            }
        } else {
            flash('error', t('طلب غير صحيح.'));
        }
    } catch (ZernioException $ex) {
        if ($claim && !ph_unknown($ex)) ph_unclaim($claim[0], $claim[1]); // رفض صريح: لم يُنفّذ شيء
        if ($claim && ph_unknown($ex)) log_activity('phone.unknown', $claim[0] . ' ' . $claim[1]);
        flash('error', ph_err($ex, $claim !== null));
    }
    redirect($back);
}

$data = ['numbers' => [], 'connected' => [], 'imessage' => [], 'sandbox' => null];
$countries = [];
$results = null;
$showBuy = !empty($_GET['buy']);
$country = $cleanCc($_GET['country'] ?? '');
$numberType = (string)($_GET['numberType'] ?? '');
if (!in_array($numberType, $phTypes, true)) $numberType = '';
$areaCode = substr(preg_replace('/\D/', '', ph_digits((string)($_GET['areaCode'] ?? ''))), 0, 6);
$smsOnly = !empty($_GET['sms']);
$linkKey = 'ph_link_' . (int)ws('id');
if (!empty($_SESSION[$linkKey]) && time() - (int)$_SESSION[$linkKey]['at'] > 86400) unset($_SESSION[$linkKey]);
$link = can('phone.spend') ? ($_SESSION[$linkKey] ?? null) : null; // يبقى ظاهرًا حتى يتفعّل الرقم، لا لزيارة واحدة
$searchError = null;
if ($z) {
    try {
        $data = ph_numbers($z) + $data;
        if ($link) foreach ((array)($data['numbers'] ?? []) as $n) if (is_array($n) && ($n['status'] ?? '') === 'active' && ph_e164((string)($n['phoneNumber'] ?? '')) === ph_e164((string)$link['n'])) { unset($_SESSION[$linkKey]); $link = null; break; } // تفعّل الرقم: لا حاجة لرابط الدفع
        if ($showBuy) {
            $countries = array_values(array_filter(ph_countries($z), function ($c) { return is_array($c) && preg_match('/^[A-Z]{2}$/', (string)($c['code'] ?? '')); }));
            $codes = array_column($countries, 'code');
            if (!in_array($country, $codes, true)) $country = in_array($wsCc, $codes, true) ? $wsCc : (in_array('US', $codes, true) ? 'US' : (string)($codes[0] ?? ''));
            if (!empty($_GET['search']) && $country !== '') {
                try {
                    $results = ph_available($z, ['country' => $country, 'numberType' => $numberType, 'areaCode' => $areaCode, 'sms' => $smsOnly ? 'true' : null, 'limit' => 20]);
                } catch (ZernioException $ex) {
                    $searchError = ph_err($ex);
                }
            }
        }
    } catch (ZernioException $ex) {
        $apiError = ph_err($ex);
    }
}
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && PHP_SAPI === 'cli-server' && is_file($fxd . '/phone_numbers.json') ? json_decode((string)file_get_contents($fxd . '/phone_numbers.json'), true) : null;
if ($fx) {
    $apiError = null;
    $data = $fx['data'] + $data;
    if ($showBuy) $countries = $fx['countries'];
    if ($showBuy && !empty($_GET['search'])) $results = $fx['available'];
}
// السعر الشهري للدولة/النوع المختار
$offer = $showBuy ? ph_offer($countries, $country, $numberType) : null;
if ($showBuy && $numberType !== '' && !$offer) { $numberType = ''; $offer = ph_offer($countries, $country, ''); $results = null; }
$price = $offer['cents'] ?? null;
// نحفظ ما عرضناه: الشراء لا يقبل إلا رقمًا من هذه النتائج وبسعره
$list = null;
if (is_array($results)) {
    $list = []; $keep = [];
    foreach ((array)($results['numbers'] ?? []) as $n) {
        $num = ph_e164((string)($n['phoneNumber'] ?? '')); if ($num === '') continue;
        $feat = array_values(array_intersect(['voice', 'sms', 'mms'], array_map(function ($f) { return strtolower(is_array($f) ? (string)($f['name'] ?? '') : (string)$f); }, (array)($n['features'] ?? []))));
        $c = is_numeric($n['monthlyCents'] ?? null) ? (int)$n['monthlyCents'] : $price;
        $list[] = ['num' => $num, 'feat' => $feat, 'cents' => $c, 'loc' => (string)($n['locality'] ?? ''), 'best' => !empty($n['bestEffort'])];
        $keep[$num] = ['cents' => $c, 'sms' => in_array('sms', $feat, true)];
    }
    $_SESSION[$availKey] = ['at' => time(), 'country' => $country, 'type' => $numberType, 'n' => $keep];
}

render(t('أرقام التليفون'), 'phone_numbers', function () use ($z, $apiError, $data, $countries, $list, $offer, $showBuy, $country, $numberType, $areaCode, $smsOnly, $price, $link, $searchError, $fx) {
    if (!$z && !$fx) { no_api_box(); return; }
    if ($apiError) { ph_error_state($apiError); return; }
    $owner = can('phone.spend');
    $numbers = array_values(array_filter($data['numbers'] ?? [], function ($n) { return ($n['status'] ?? '') !== 'released'; }));
    $flag = 'country_flag';
    $types = ['local' => t('محلي'), 'mobile' => t('موبايل'), 'national' => t('قومي'), 'toll_free' => t('مجاني للمتصل')];
    $cname = function (string $cc) { return function_exists('country_name') ? (country_name($cc) ?: $cc) : $cc; };
    // ملخص
    $active = 0; $monthly = 0; $unk = 0; $voice = 0; $sms = 0; $todo = 0;
    foreach ($numbers as $n) {
        $isOn = ($n['status'] ?? '') === 'active';
        if ($isOn) $active++;
        // نحسب ما يُدفع عنه فعلًا: الشغال والموقوف مؤقتًا، لا ما ينتظر الدفع أو المراجعة أو الإلغاء
        if (in_array($n['status'] ?? '', ['active', 'suspended'], true)) { if (is_numeric($n['monthlyCents'] ?? null)) $monthly += (int)$n['monthlyCents']; else $unk++; }
        if ($isOn && !empty($n['pstnVoiceEnabled'])) $voice++;
        if ($isOn && !empty($n['smsSendApproved'])) $sms++;
        if (ph_needs_action($n)) $todo++;
    }
    $tile = function (string $label, string $value, string $sub = '', string $tone = '') {
        echo '<div class="ui-kpi"><b' . ($tone === 'warn' ? ' class="!text-amber-700"' : '') . '><bdi dir="ltr">' . e($value) . '</bdi></b><span class="block">' . e($label) . '</span>' . ($sub !== '' ? '<span class="block">' . e($sub) . '</span>' : '') . '</div>';
    };
    ?>
    <?php if ($link): $lu = $link['u']; ?>
      <div class="rounded-2xl border border-brand-200 bg-brand-50 p-4 mb-5 flex flex-wrap items-center gap-3 text-sm">
        <span class="font-medium text-brand-900 flex-1"><?= e(t('فاضل خطوة: كملها من اللينك عشان الرقم يتفعل.')) ?> <bdi dir="ltr"><?= e($link['n']) ?></bdi></span>
        <a class="btn-primary" href="<?= e($lu) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('افتح الخطوة الجاية ←')) ?></a>
      </div>
    <?php endif; ?>

    <div class="ui-head"><div><p><?= e(t('الأرقام اللي الشركة بتستخدمها في المكالمات والـ SMS وواتساب.')) ?></p></div><?php pa_start(); ?><div class="flex flex-wrap gap-2">
      <a class="btn-ghost" href="<?= e(url('calls')) ?>"><?= e(t('المكالمات')) ?></a>
      <a class="btn-ghost" href="<?= e(url('sms')) ?>"><?= e(t('رسايل SMS')) ?></a>
      <?php if (!$showBuy && $owner && $numbers): ?><a class="btn-primary" href="<?= e(url('phone_numbers', ['buy' => 1])) ?>"><?= e(t('+ اشتري رقم')) ?></a><?php endif; ?>
    </div><?php pa_end(); ?></div>

    <?php if ($numbers): ?>
    <div class="ui-kpis">
      <?php
      $tile(t('أرقام شغالة'), $active . ' / ' . count($numbers));
      $tile(t('التكلفة الشهرية'), ph_money_cents($monthly), $unk ? t('دون احتساب %s بلا سعر معروف', $unk) : t('%s في السنة', ph_money_cents($monthly * 12)));
      $tile(t('جاهز للمكالمات / SMS'), $voice . ' / ' . $sms);
      $tile(t('محتاج منك إجراء'), (string)$todo, $todo ? t('شوف الكروت المعلّمة') : t('كله تمام'), $todo ? 'warn' : '');
      ?>
    </div>
    <?php endif; ?>

    <?php /* ================= شراء رقم ================= */ ?>
    <?php if ($showBuy):
      $ctyJs = [];
      foreach ($countries as $c) { $o0 = ph_offer([$c], (string)$c['code'], ''); $ctyJs[$c['code']] = ['name' => $cname((string)$c['code']), 'cents' => $o0['cents'], 'kyc' => $o0['kyc'], 'types' => ph_types($c)]; }
      $needKyc = !empty($offer['kyc']);
    ?>
      <div id="ph-buy" class="card mb-8 overflow-hidden">
        <div class="flex items-center gap-3 px-5 py-4 border-b border-ink-100">
          <div class="flex-1"><h2 class="font-bold text-ink-900"><?= e(t('دور على رقم جديد')) ?></h2><p class="text-xs text-ink-500"><?= e(t('اختار الدولة والنوع، دوّر، وبعدين اختار الرقم اللي يعجبك')) ?></p></div>
          <a class="w-11 h-11 rounded-full hover:bg-ink-100 flex items-center justify-center text-ink-500" href="<?= e(url('phone_numbers')) ?>" title="<?= e(t('اقفل')) ?>" aria-label="<?= e(t('اقفل')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></a>
        </div>
        <form method="get" id="ph-search" class="p-5 grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-6">
          <input type="hidden" name="p" value="phone_numbers"><input type="hidden" name="buy" value="1"><input type="hidden" name="search" value="1">
          <div>
            <div class="label flex items-center gap-2"><span class="w-5 h-5 rounded-full bg-brand-600 text-white text-[11px] flex items-center justify-center">1</span><?= e(t('الدولة')) ?></div>
            <input type="search" id="ph-cq" class="input !py-1.5 mb-2" placeholder="<?= e(t('دوّر على دولة...')) ?>" aria-label="<?= e(t('دوّر على دولة...')) ?>" autocomplete="off">
            <div id="ph-clist" role="radiogroup" aria-label="<?= e(t('الدولة')) ?>" class="max-h-64 overflow-y-auto rounded-xl border border-ink-200 divide-y divide-ink-100">
              <?php foreach ($countries as $c): $cc = (string)$c['code']; ?>
                <label class="ph-c flex items-center gap-3 px-3 py-2 cursor-pointer hover:bg-ink-50 has-[:checked]:bg-brand-50" data-q="<?= e(mb_strtolower(($c['name'] ?? '') . ' ' . $cc . ' ' . $cname($cc))) ?>">
                  <input type="radio" name="country" value="<?= e($cc) ?>" class="accent-brand-600" <?= $cc === $country ? 'checked' : '' ?>>
                  <span class="text-xl leading-none"><?= $flag($cc) ?></span>
                  <span class="flex-1 min-w-0"><span class="block text-sm font-medium text-ink-900 truncate"><?= e($cname($cc)) ?></span>
                    <?php if (!empty($c['needsKyc'])): ?><span class="text-[11px] text-amber-700"><?= e(t('محتاجة بيانات هوية (KYC)')) ?></span><?php endif; ?></span>
                  <span class="text-xs text-ink-600 whitespace-nowrap"><?= e(t('من %s/شهر', "\u{2066}" . ph_money_cents($c['monthlyCents'] ?? null) . "\u{2069}")) ?></span>
                </label>
              <?php endforeach; ?>
              <p id="ph-cnone" class="p-4 text-sm text-ink-500 hidden" role="status"><?= e(t('لا توجد دولة بهذا الاسم.')) ?></p>
              <?php if (!$countries): ?><p class="p-4 text-sm text-ink-500"><?= e(t('مفيش دول متاحة دلوقتي.')) ?></p><?php endif; ?>
            </div>
          </div>
          <div class="space-y-5">
            <div>
              <div class="label flex items-center gap-2"><span class="w-5 h-5 rounded-full bg-brand-600 text-white text-[11px] flex items-center justify-center">2</span><?= e(t('النوع')) ?></div>
              <div id="ph-types" role="radiogroup" aria-label="<?= e(t('النوع')) ?>" class="flex flex-wrap gap-2" data-cur="<?= e($numberType) ?>"></div>
              <p id="ph-tnote" class="text-xs mt-2"></p>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <label class="block"><span class="label"><?= e(t('كود المنطقة (اختياري)')) ?></span><input name="areaCode" value="<?= e($areaCode) ?>" class="input" inputmode="numeric" dir="ltr" placeholder="415"></label>
              <label class="flex items-center gap-3 cursor-pointer self-end pb-2">
                <input type="checkbox" name="sms" value="1" class="peer sr-only" <?= $smsOnly ? 'checked' : '' ?>>
                <span class="relative w-10 h-6 shrink-0 rounded-full bg-ink-200 peer-checked:bg-brand-600 transition-colors after:content-[''] after:absolute after:top-1 after:start-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:start-5"></span>
                <span class="text-sm"><?= e(t('لازم يبعت SMS')) ?></span>
              </label>
            </div>
            <button class="btn-primary w-full"><?= e(t('دور على أرقام')) ?></button>
          </div>
        </form>

        <?php if ($searchError): ?><div class="px-5 pb-5" role="alert"><?php error_box($searchError); ?></div><?php endif; ?>

        <?php if (is_array($list)): ?>
          <div id="ph-results" class="border-t border-ink-100 p-5">
          <p id="ph-stale" class="hidden mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status"><?= e(t('غيّرت شروط البحث. اضغط «ابحث عن أرقام» لتحديث النتائج قبل الشراء.')) ?></p>
          <?php if (!$list): ?>
            <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('search', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('مفيش أرقام متاحة بالمواصفات دي. جرب من غير كود المنطقة أو نوع تاني.')) ?></div></div>
          <?php else: ?>
            <form method="post" id="ph-buyform" data-fx-reload class="grid lg:grid-cols-[minmax(0,1fr)_300px] gap-6 items-start">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="buy"><input type="hidden" name="country" value="<?= e($country) ?>">
              <input type="hidden" name="numberType" value="<?= e($numberType) ?>"><input type="hidden" name="wantsSms" value="<?= $smsOnly ? 1 : '' ?>">
              <input type="hidden" name="price" id="ph-price" value="">
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-3">
                  <span class="label flex items-center gap-2 !mb-0 me-auto"><span class="w-5 h-5 rounded-full bg-brand-600 text-white text-[11px] flex items-center justify-center">3</span><?= e(t('%s رقم متاح', count($list))) ?></span>
                  <input type="search" id="ph-nq" class="input !mt-0 !py-1.5 !w-44 text-sm" dir="ltr" inputmode="numeric" placeholder="<?= e(t('فيه أرقام زي 777')) ?>" aria-label="<?= e(t('فيه أرقام زي 777')) ?>">
                  <label class="text-xs flex items-center gap-1.5 cursor-pointer"><input type="checkbox" id="ph-nice"> <?= e(t('المميزة بس')) ?></label>
                </div>
                <div id="ph-res" class="grid sm:grid-cols-2 xl:grid-cols-3 gap-2 max-h-[28rem] overflow-y-auto p-0.5">
                  <?php foreach ($list as $n): $num = $n['num']; $feat = $n['feat']; ?>
                    <label class="ph-n cursor-pointer" data-num="<?= e(preg_replace('/\D/', '', $num)) ?>">
                      <input type="radio" name="phoneNumber" value="<?= e($num) ?>" data-cents="<?= e((string)$n['cents']) ?>" data-money="<?= e(ph_money_cents($n['cents'])) ?>" data-year="<?= e(ph_money_cents($n['cents'] === null ? null : $n['cents'] * 12)) ?>" class="peer sr-only" <?= $owner ? '' : 'disabled' ?>>
                      <span class="block rounded-xl border border-ink-200 p-3 hover:border-brand-400 peer-checked:border-brand-600 peer-checked:ring-2 peer-checked:ring-brand-200 peer-checked:bg-brand-50 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 transition">
                        <span class="flex items-center gap-2"><span class="ph-dig font-bold text-ink-900 tracking-wide" dir="ltr" style="unicode-bidi:isolate"><?= e($num) ?></span><span class="ph-badge ms-auto"></span></span>
                        <span class="block text-xs text-ink-500 mt-1"><?= e(implode(' · ', array_filter([$n['loc'], $n['cents'] !== $price && $n['cents'] !== null ? t('%s/شهر', ph_money_cents($n['cents'])) : '']))) ?></span>
                        <span class="flex gap-1 mt-2"><?php foreach (['voice' => t('مكالمات'), 'sms' => 'SMS', 'mms' => 'MMS'] as $k => $l): $has = in_array($k, $feat, true); ?><span class="rounded-full px-2 py-0.5 text-[11px] <?= $has ? 'bg-lime-50 text-lime-800' : 'bg-ink-50 text-ink-500' ?>"><?= e($has ? $l : t('بلا %s', $l)) ?></span><?php endforeach; ?></span>
                        <?php if ($n['best']): ?><span class="block text-[11px] text-amber-700 mt-1"><?= e(t('قريب من طلبك بس مش مطابق')) ?></span><?php endif; ?>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <p id="ph-none" class="text-sm text-ink-500 text-center py-6" role="status" style="display:none"><?= e(t('مفيش رقم بالشكل ده في النتايج.')) ?></p>
              </div>
              <aside class="lg:sticky lg:top-4 rounded-2xl border border-ink-200 p-5 space-y-4">
                <?php if (!$owner): ?>
                  <p class="text-sm text-amber-700"><?= e(t('دي الأرقام المتاحة. الشراء لصاحب الشركة بس.')) ?></p>
                <?php else: ?>
                  <div><div class="text-xs text-ink-500"><?= e(t('الرقم المختار')) ?></div><div id="ph-sel" class="text-xl font-bold text-ink-900 mt-1" dir="ltr" style="text-align:start"></div>
                    <div class="text-xs text-ink-500 mt-0.5"><?= $flag($country) ?> <?= e(($ctyJs[$country]['name'] ?? $country) . ($numberType !== '' ? ' · ' . ($types[$numberType] ?? $numberType) : '')) ?></div></div>
                  <div class="rounded-xl bg-ink-50 p-3 text-sm space-y-1">
                    <div class="flex justify-between"><span class="text-ink-600"><?= e(t('في الشهر')) ?></span><b dir="ltr" id="ph-m"><?= e(ph_money_cents($price)) ?></b></div>
                    <div class="flex justify-between"><span class="text-ink-600"><?= e(t('أول سنة')) ?></span><b dir="ltr" id="ph-y"><?= e(ph_money_cents($price === null ? null : $price * 12)) ?></b></div>
                    <p class="text-[11px] text-ink-500"><?= e(t('السعر بالدولار الأمريكي، ولا يشمل تكلفة المكالمات والرسائل.')) ?></p>
                  </div>
                  <?php if ($needKyc): ?><p class="text-xs text-amber-700"><?= e(t('الدولة دي محتاجة بيانات هوية (KYC) قبل ما الرقم يشتغل.')) ?></p><?php endif; ?>
                  <?php if (($offer['sms'] ?? null) === false): ?><p class="text-xs text-ink-500"><?= e(t('النوع ده مش بيبعت SMS.')) ?></p><?php endif; ?>
                  <label class="flex items-start gap-2 text-sm rounded-xl bg-amber-50 border border-amber-200 p-3 text-amber-900 cursor-pointer"><input type="checkbox" name="confirm" value="1" id="ph-ok" required class="mt-1">
                    <span id="ph-oktxt"><?= e(t('فاهم إن الرقم هيتحسب عليه %s كل شهر على فاتورة الاشتراك لحد ما ألغيه.', ph_money_cents($price))) ?></span></label>
                  <?php if ($needKyc): $kb = url('phone_kyc', array_filter(['country' => $country, 'numberType' => $numberType ?: null, 'sms' => $smsOnly ? 1 : null])); ?>
                    <a id="ph-kyc-go" class="btn-primary w-full text-center block" data-base="<?= e($kb) ?>" href="<?= e($kb) ?>"><?= e(t('املا بيانات الهوية للرقم ده ←')) ?></a>
                    <p class="text-[11px] text-ink-500"><?= e(t('الأرقام في الدولة دي بتتطلب مع بيانات الهوية في خطوة واحدة.')) ?></p>
                  <?php else: ?>
                  <button id="ph-buybtn" class="btn-primary w-full disabled:opacity-50" disabled><?= e(t('اشتري الرقم المختار')) ?></button>
                  <?php endif; ?>
                <?php endif; ?>
              </aside>
            </form>
          <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
      <script<?= csp_nz() ?>>window.PHB = <?= json_encode(['countries' => $ctyJs, 'types' => $types, 's' => [
        'okTxt' => t('فاهم إن الرقم هيتحسب عليه %s كل شهر على فاتورة الاشتراك لحد ما ألغيه.'), 'noPrice' => t('السعر غير معروف الآن، لذلك لا يمكن الشراء.'),
        'perMonth' => t('%s/شهر'), 'noSms' => t('النوع ده مش بيبعت SMS'), 'kyc' => t('محتاج بيانات هوية (KYC)'), 'def' => t('الافتراضي'),
        'nice' => t('مميز'), 'confirm' => t('متأكد إنك عايز تشتري الرقم %s؟ هيتحسب عليه %s كل شهر.'), 'pick' => t('اختار رقم'),
      ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <?php endif; ?>

    <?php if (!$numbers && !$showBuy): ?>
      <?php ph_empty_numbers(); ?>
    <?php endif; ?>

    <?php /* ================= الأرقام ================= */ ?>
    <?php if ($numbers): ?>
      <?php if (count($numbers) > 3): ?><input type="search" id="ph-filter" class="input !mt-0 mb-4 sm:!w-72" placeholder="<?= e(t('دوّر في أرقامك...')) ?>" aria-label="<?= e(t('دوّر في أرقامك...')) ?>"><p id="ph-fnone" class="hidden text-sm text-ink-500 mb-4" role="status"><?= e(t('لا يوجد رقم يطابق بحثك.')) ?></p><?php endif; ?>
      <div class="grid lg:grid-cols-2 gap-4 items-start">
      <?php foreach ($numbers as $n):
        $step = ph_next_step($n); $st = (string)($n['status'] ?? ''); $num = (string)($n['phoneNumber'] ?? '');
        $smsState = $st === 'active' && !empty($n['smsSendApproved']) ? 'on' : (!empty($n['smsCapable']) || !empty($n['smsRequested']) ? 'wait' : 'off');
        $stage = in_array($st, ['active'], true) ? 3 : (in_array($st, ['pending_regulatory', 'verifying', 'regulatory_declined', 'suspended', 'releasing'], true) ? 2 : 1); $act = ph_needs_action($n);
      ?>
        <div class="ph-card card p-5 <?= $act ? 'ring-1 ring-amber-200' : '' ?>" data-q="<?= e(preg_replace('/\D/', '', $num) . ' ' . mb_strtolower(($n['country'] ?? '') . ' ' . $cname((string)($n['country'] ?? '')) . ' ' . ($n['numberType'] ?? '') . ' ' . ($types[$n['numberType'] ?? ''] ?? ''))) ?>">
          <div class="flex flex-wrap items-start gap-3">
            <span class="w-12 h-12 shrink-0 rounded-2xl bg-ink-50 flex items-center justify-center text-2xl"><?= $flag((string)($n['country'] ?? '')) ?></span>
            <div class="min-w-0" style="flex:1 1 12rem">
              <div class="flex items-center gap-2">
                <span class="font-bold text-lg text-ink-900 whitespace-nowrap" dir="ltr" style="unicode-bidi:isolate"><?= e($num) ?></span>
                <button type="button" class="ph-copy w-9 h-9 rounded-lg text-ink-500 hover:bg-ink-100 hover:text-ink-700 shrink-0" data-v="<?= e($num) ?>" title="<?= e(t('انسخ')) ?>" aria-label="<?= e(t('نسخ الرقم %s', $num)) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg></button>
              </div>
              <div class="text-xs text-ink-500 mt-0.5"><?= e(implode(' · ', array_filter([$types[$n['numberType'] ?? ''] ?? ($n['numberType'] ?? ''), isset($n['monthlyCents']) ? t('%s/شهر', ph_money_cents($n['monthlyCents'])) : '', !empty($n['createdAt']) ? t('مشترك من %s', fmt_date($n['createdAt'], 'd/m/Y')) : '']))) ?></div>
            </div>
            <?= ph_status_badge($st) ?>
          </div>

          <?php if (!in_array($st, ['active', 'suspended', 'releasing'], true)): ?>
          <div class="flex items-center gap-2 mt-4 text-[11px]">
            <?php foreach ([1 => t('اتطلب'), 2 => t('مراجعة'), 3 => t('شغال')] as $k => $l): $bad = $st === 'regulatory_declined' && $k === 2; ?>
              <span class="flex items-center gap-1.5 <?= $k <= $stage ? ($bad ? 'text-red-700' : 'text-brand-700 font-medium') : 'text-ink-400' ?>"><span class="w-5 h-5 rounded-full flex items-center justify-center <?= $k < $stage ? 'bg-brand-600 text-white' : ($k === $stage ? ($bad ? 'bg-red-600 text-white' : 'ring-2 ring-brand-600') : 'bg-ink-100') ?>"><?= $k < $stage ? '✓' : $k ?></span><?= e($l) ?></span>
              <?php if ($k < 3): ?><span class="flex-1 h-0.5 <?= $k < $stage ? 'bg-brand-600' : 'bg-ink-100' ?>"></span><?php endif; ?>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

          <div class="grid grid-cols-3 gap-2 mt-4">
            <?php
            $cap = function (string $label, string $state, string $txt, ?string $href) {
                $cls = ['on' => 'border-lime-200 bg-lime-50 text-lime-800', 'wait' => 'border-amber-200 bg-amber-50 text-amber-800', 'off' => 'border-ink-200 bg-ink-50 text-ink-500'][$state];
                $tag = $href ? 'a href="' . e($href) . '"' : 'div';
                echo '<' . $tag . ' class="rounded-xl border ' . $cls . ' px-3 py-2 ' . ($href ? 'hover:shadow-sm transition' : '') . '"><div class="text-[11px] opacity-80">' . e($label) . '</div><div class="text-sm font-medium">' . e($txt) . '</div></' . ($href ? 'a' : 'div') . '>';
            };
            $cap(t('مكالمات'), $st === 'active' && !empty($n['pstnVoiceEnabled']) ? 'on' : 'off', $st === 'active' && !empty($n['pstnVoiceEnabled']) ? t('شغالة') : t('مقفولة'), $st === 'active' && !empty($n['pstnVoiceEnabled']) ? url('calls') : null);
            $cap('SMS', $smsState, ['on' => t('شغال'), 'wait' => t('مستني تسجيل'), 'off' => t('مش متاح')][$smsState], $smsState === 'on' ? url('sms') : null);
            $cap(t('واتساب'), !empty($n['socialAccountId']) ? 'on' : 'off', !empty($n['socialAccountId']) ? t('مربوط') : t('مش مربوط'), !empty($n['socialAccountId']) ? (can('inbox.reply') ? url('inbox') : null) : (can('accounts.manage') ? url('accounts') : null));
            ?>
          </div>
          <?php if ($st === 'active'): $pe = ph_e164((string)($n['phoneNumber'] ?? '')); ?>
          <div class="flex flex-wrap gap-2 mt-3">
            <?php if (!empty($n['pstnVoiceEnabled']) && $owner): ?><a class="inline-flex items-center gap-1.5 rounded-xl bg-lime-600 hover:bg-lime-700 text-white text-sm font-medium px-3 py-2" href="<?= e(url('calls', ['dial' => 1, 'from' => $pe])) ?>"><?= ui_icon('phone', 'w-4 h-4') ?> <?= e(t('اتصل من هذا الرقم')) ?></a><?php endif; ?>
            <?php if ($smsState === 'on' && $owner): ?><a class="inline-flex items-center gap-1.5 rounded-xl border border-ink-200 hover:bg-ink-50 text-sm font-medium px-3 py-2" href="<?= e(url('sms', ['from' => $pe])) ?>"><?= ui_icon('chat', 'w-4 h-4') ?> <?= e(t('أرسل SMS')) ?></a><?php endif; ?>
            <a class="inline-flex items-center gap-1.5 rounded-xl border border-ink-200 hover:bg-ink-50 text-sm font-medium px-3 py-2" href="<?= e(url('calls', ['q' => $pe])) ?>"><?= ui_icon('clock', 'w-4 h-4') ?> <?= e(t('سجل مكالماته')) ?></a>
            <?php if ($owner): ?><a class="inline-flex items-center gap-1.5 rounded-xl border border-ink-200 hover:bg-ink-50 text-sm font-medium px-3 py-2" href="<?= e(url('calls', ['settings' => 1])) ?>#n-<?= e((string)($n['_id'] ?? '')) ?>"><?= ui_icon('gear', 'w-4 h-4') ?> <?= e(t('التحويل والبريد الصوتي')) ?></a><?php endif; ?>
          </div>
          <?php endif; ?>

          <?php if ($owner && !empty($n['regulatoryDeclineReason'])): ?><p class="text-sm text-red-700 mt-3"><?= e(t('سبب الرفض: %s', $n['regulatoryDeclineReason'])) ?></p><?php endif; ?>
          <?php if ($owner && !empty($n['regulatoryReviewComment'])): ?><p class="text-sm text-ink-700 mt-3"><?= e(t('تعليق المراجع: %s', $n['regulatoryReviewComment'])) ?></p><?php endif; ?>
          <?php if ($step): ?>
            <div class="mt-3 rounded-xl border p-3 text-sm flex flex-wrap items-center gap-2 <?= $act ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-ink-50 border-ink-200 text-ink-700' ?>">
              <span class="flex-1 min-w-[12rem]"><?= e($step) ?></span>
              <?php $vu = $owner ? ph_https($n['verifyUrl'] ?? $n['onfidoVerificationUrl'] ?? '') : ''; if ($vu !== ''): ?><a class="btn-primary !py-1 text-xs" href="<?= e($vu) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('لينك تأكيد الهوية')) ?></a><?php endif; ?>
              <?php if ($owner && ($st === 'regulatory_declined' || ($n['regulatoryInfoStatus'] ?? '') === 'action_required')): ?><a class="btn-primary !py-1 text-xs" href="<?= e(url('phone_kyc', ['fix' => $n['_id'] ?? ''])) ?>"><?= e(t('صحح البيانات من هنا')) ?></a><?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($owner && !in_array($st, ['releasing', 'released'], true)): ?>
            <details class="mt-4 pt-3 border-t border-ink-100 text-sm group">
              <summary class="cursor-pointer list-none text-xs text-ink-500 min-h-[36px] hover:text-red-700 inline-flex items-center gap-1"><?= e(t('إلغاء الرقم')) ?> <span class="group-open:rotate-180 transition-transform">⌄</span></summary>
              <form method="post" data-fx-reload class="mt-3 p-3 rounded-xl bg-red-50 border border-red-200" data-confirm="<?= e(t('إلغاء الرقم %s نهائي ولا يمكن استرجاعه. هل تريد المتابعة؟', $num)) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="release"><input type="hidden" name="id" value="<?= e($n['_id'] ?? '') ?>">
                <label class="flex items-start gap-2 text-red-800"><input type="checkbox" name="confirm" value="1" required class="mt-1">
                  <span><?= e(t('فاهم إن الرقم هيروح نهائياً، وأي واتساب أو مكالمات أو رسايل عليه هتقف.')) ?></span></label>
                <label class="block mt-2 text-red-800"><span class="block text-xs mb-1"><?= e(t('للتأكيد، اكتب آخر أربعة أرقام من %s', "\u{2066}" . $num . "\u{2069}")) ?></span><input name="last4" class="input !w-32" dir="ltr" inputmode="numeric" maxlength="4" autocomplete="off" required></label>
                <button class="btn-danger mt-3"><?= e(t('ألغي الرقم نهائياً')) ?></button>
              </form>
            </details>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($data['connected']) || !empty($data['imessage'])): ?>
    <div class="grid lg:grid-cols-2 gap-4 mt-8">
      <?php if (!empty($data['connected'])): ?>
        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-1"><?= e(t('أرقام واتساب الخاصة بيك (مربوطة من بره)')) ?></h2>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('مش بتتحاسب عليه هنا')) ?></p>
          <?php foreach ($data['connected'] as $c): $v = (string)($c['phoneNumber'] ?? $c['displayPhoneNumber'] ?? ''); ?>
            <div class="flex items-center gap-2 py-2 border-t border-ink-100 text-sm"><span class="text-lime-600" aria-hidden="true">●</span><span dir="ltr" style="unicode-bidi:isolate" class="font-medium"><?= e($v) ?></span><button type="button" class="ph-copy ms-auto w-9 h-9 rounded-lg text-ink-500 hover:bg-ink-100" data-v="<?= e($v) ?>" aria-label="<?= e(t('نسخ الرقم %s', $v)) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg></button></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (!empty($data['imessage'])): ?>
        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-3"><?= e(t('أرقام iMessage')) ?></h2>
          <?php foreach ($data['imessage'] as $c): ?>
            <div class="flex items-center gap-2 py-2 border-t border-ink-100 text-sm"><span dir="ltr" style="unicode-bidi:isolate"><?= e($c['phoneNumber'] ?? $c['handle'] ?? t('رقم غير معروف')) ?></span><span class="ms-auto"><?= ph_reg_status_badge((string)($c['status'] ?? '')) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($data['sandbox']['phoneNumber'])): ?>
      <p class="text-xs text-ink-500 mt-6"><?= e(t('الرقم التجريبي لواتساب: %s (للتجربة بس، مش رقمك).', "\u{2066}" . $data['sandbox']['phoneNumber'] . "\u{2069}")) ?></p>
    <?php endif; ?>
    <script<?= csp_nz() ?>>window.PHX = <?= json_encode(['copied' => t('اتنسخ'), 'copyFail' => t('تعذّر النسخ. حدّد الرقم وانسخه يدويًا.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-phone_numbers.js?v=<?= asset_v('assets/ui-phone_numbers.js') ?>"></script>
    <?php
});
