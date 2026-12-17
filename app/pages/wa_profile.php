<?php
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

$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/wa_profile.json') ? json_decode((string)file_get_contents($fxd . '/wa_profile.json'), true) : null;
if ($fx) { $accounts = $fx['accounts']; $acc = wa_pick_account($accounts); $apiError = null; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && $acc && wa_is_sandbox($accounts, $acc)) {
    flash('error', t('مينفعش تعدل على الرقم التجريبي.'));
    redirect(url('wa_profile', ['wa' => $acc]));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && $acc && !can('whatsapp.manage')) {
    flash('error', t('تعديل ملف واتساب لصاحب صلاحية إدارة واتساب فقط.'));
    redirect(url('wa_profile', ['wa' => $acc]));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z && $acc) {
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $about = trim((string)($_POST['about'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $sites = array_values(array_filter([trim((string)($_POST['web1'] ?? '')), trim((string)($_POST['web2'] ?? ''))], 'strlen'));
            $errors = [];
            if (mb_strlen($about) > 139) $errors[] = t('النبذة أطول من 139 حرف.');
            if (mb_strlen($desc) > 512) $errors[] = t('الوصف أطول من 512 حرف.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = t('الإيميل مش صحيح.');
            foreach ($sites as $s) if (!preg_match('~^https?://~i', $s)) $errors[] = t('الموقع لازم يبدأ بـ http:// أو https://');
            if ($errors) {
                flash('error', implode(' ', array_unique($errors)));
            } else {
                $payload = ['accountId' => $acc, 'about' => $about, 'address' => trim((string)($_POST['address'] ?? '')), 'description' => $desc, 'websites' => $sites];
                if ($email !== '') $payload['email'] = $email;
                $v = (string)($_POST['vertical'] ?? '');
                if ($v !== '') $payload['vertical'] = $v;
                wa_update_business_profile($z, $payload);
                log_activity('wa_profile.update', $acc);
                flash('success', t('تم حفظ بروفايل الواتساب.'));
            }
        } elseif ($action === 'register') {
            $pin = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
            if (strlen($pin) !== 6) {
                flash('error', t('الـ PIN لازم يكون 6 أرقام.'));
            } else {
                wa_register_number($z, $acc, $pin);
                log_activity('wa_profile.register', $acc);
                flash('success', t('الرقم اتسجل للإرسال. جرّب تبعت رسالة دلوقتي.'));
            }
        } elseif ($action === 'photo') {
            $u = trim((string)($_POST['photo_url'] ?? ''));
            if (!preg_match('~^https://~i', $u)) {
                flash('error', t('اكتب رابط https مباشر لصورة JPG أو PNG.'));
            } else {
                wa_profile_photo_url($z, $acc, $u);
                log_activity('wa_profile.photo', $acc);
                flash('success', t('تم تغيير صورة البروفايل.'));
            }
        }
    } catch (ZernioException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect(url('wa_profile', ['wa' => $acc]));
}

$profile = [];
$info = [];
$infoError = null;
if ($fx) {
    $profile = $fx['profile']; $info = $fx['info'];
} elseif ($z && $acc && !$apiError && !wa_is_sandbox($accounts, $acc)) {
    try {
        $profile = wa_business_profile($z, $acc);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
    try {
        $info = wa_number_info($z, $acc);
    } catch (ZernioException $ex) {
        $infoError = $ex->getMessage();
    }
}

render(t('بروفايل واتساب'), 'wa_profile', function () use ($z, $fx, $accounts, $acc, $apiError, $profile, $info, $infoError) {
    if (!$z && !$fx) { no_api_box(); return; }
    if (!$acc && !$apiError) { wa_no_account_box(); return; }
    wa_account_picker($accounts, $acc, 'wa_profile');
    $sandbox = wa_is_sandbox($accounts, $acc);
    if ($apiError) { error_box($apiError); }
    if ($sandbox) {
        $sbNum = '';
        foreach ($accounts as $a) if (($a['_id'] ?? '') === $acc) $sbNum = (string)($a['metadata']['phoneNumber'] ?? $a['username'] ?? '');
        $real = array_values(array_filter($accounts, function ($a) { return empty($a['metadata']['isSandbox']); }));
        ?>
        <div class="card p-8 text-center max-w-2xl mx-auto">
          <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center text-2xl mb-4"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M10 3v6L4 19a1 1 0 001 2h14a1 1 0 001-2l-6-10V3M7 15h10"/></svg></div>
          <h2 class="text-lg font-bold text-ink-900"><?= e(t('ده الرقم التجريبي (Sandbox)')) ?></h2>
          <?php if ($sbNum !== ''): ?><div class="text-sm text-ink-500 mt-1" dir="ltr"><?= e($sbNum) ?></div><?php endif; ?>
          <p class="text-sm text-ink-600 mt-3 leading-relaxed"><?= e(t('الرقم ده مشترك بين كل المستخدمين عشان تجرّب الرسايل بس. مالوش بروفايل بيزنس ولا جودة ولا حد رسايل خاص بيك، فمفيش حاجة تتعدل أو تتعرض هنا.')) ?></p>
          <div class="flex flex-wrap justify-center gap-2 mt-5">
            <?php if ($real): ?>
              <?php foreach ($real as $a): ?><a class="btn-primary" href="<?= e(url('wa_profile', ['wa' => $a['_id']])) ?>"><?= e(t('افتح بروفايل %s', wa_account_label($a))) ?></a><?php endforeach; ?>
            <?php else: ?>
              <a class="btn-primary" href="<?= e(url('accounts')) ?>"><?= e(t('اربط رقم واتساب حقيقي')) ?></a>
            <?php endif; ?>
          </div>
        </div>
        <?php
        return;
    }
    $ph = $info['phone'] ?? [];
    $waba = $info['waba'] ?? [];
    $q = strtoupper((string)($ph['quality_rating'] ?? 'UNKNOWN'));
    $qMap = ['GREEN' => [t('عالية'), '#147A4D', 3], 'YELLOW' => [t('متوسطة'), '#d97706', 2], 'RED' => [t('ضعيفة'), '#dc2626', 1]];
    [$qLabel, $qCol, $qLvl] = $qMap[$q] ?? [t('غير معروفة'), '#8C9992', 0];
    $tiers = ['TIER_250' => '250', 'TIER_1K' => '1,000', 'TIER_10K' => '10,000', 'TIER_100K' => '100,000', 'TIER_UNLIMITED' => '∞'];
    $tier = (string)($ph['messaging_limit_tier'] ?? '');
    $tierIdx = array_search($tier, array_keys($tiers), true);
    $canSend = (string)($ph['health_status']['can_send_message'] ?? '');
    $bv = strtolower((string)($waba['business_verification_status'] ?? ''));
    $verticals = ['' => t('- بدون تغيير -'), 'AUTO' => 'Automotive', 'BEAUTY' => 'Beauty, Spa & Salon', 'APPAREL' => 'Clothing & Apparel', 'EDU' => 'Education', 'ENTERTAIN' => 'Entertainment', 'EVENT_PLAN' => 'Event Planning', 'FINANCE' => 'Finance & Banking', 'GROCERY' => 'Food & Grocery', 'GOVT' => 'Public Service', 'HOTEL' => 'Hotel & Lodging', 'HEALTH' => 'Medical & Health', 'NONPROFIT' => 'Non-profit', 'PROF_SERVICES' => 'Professional Services', 'RETAIL' => 'Shopping & Retail', 'TRAVEL' => 'Travel & Transportation', 'RESTAURANT' => 'Restaurant', 'OTHER' => 'Other'];
    $name = (string)($ph['verified_name'] ?? ($profile['about'] ?? 'WhatsApp'));
    $w = (array)($profile['websites'] ?? []);
    $row = function (string $label, string $val, string $tone = '') {
        echo '<div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-sm text-ink-500">' . e($label) . '</dt><dd class="text-sm font-medium ' . ($tone ?: 'text-ink-900') . ' text-end">' . e($val) . '</dd></div>';
    };
    ?>
    <div class="grid xl:grid-cols-[320px_minmax(0,1fr)_300px] lg:grid-cols-[minmax(0,1fr)_300px] gap-6 items-start">

      <?php /* ---------- صحة الرقم ---------- */ ?>
      <div class="space-y-4 lg:order-last xl:order-none">
        <div class="card p-5">
          <div class="text-xs text-ink-500"><?= e(t('حالة الرقم')) ?></div>
          <?php if ($infoError): ?><div class="mt-2"><?php error_box($infoError); ?></div><?php else: ?>
          <div class="text-xl font-bold text-ink-900 mt-1" dir="ltr" style="text-align:start"><?= e($ph['display_phone_number'] ?? '') ?></div>
          <div class="flex flex-wrap items-center gap-1.5 mt-1 text-sm"><span class="text-ink-700"><?= e($ph['verified_name'] ?? '') ?></span>
            <?php if (!empty($ph['is_official_business_account'])): ?><span class="rounded-full bg-lime-50 text-lime-700 text-[11px] px-2 py-0.5">✓ <?= e(t('حساب رسمي')) ?></span><?php endif; ?>
            <?php if ($canSend === 'AVAILABLE'): ?><span class="rounded-full bg-lime-50 text-lime-700 text-[11px] px-2 py-0.5"><?= e(t('بيبعت عادي')) ?></span><?php elseif ($canSend): ?><span class="rounded-full bg-red-50 text-red-700 text-[11px] px-2 py-0.5"><?= e(t('الإرسال متوقف: %s', $canSend)) ?></span><?php endif; ?></div>

          <div class="mt-5">
            <div class="flex items-center justify-between text-sm mb-2"><span class="text-ink-500"><?= e(t('جودة الرقم')) ?></span><b style="color:<?= $qCol ?>"><?= e($qLabel) ?></b></div>
            <div class="grid grid-cols-3 gap-1"><?php foreach ([1 => '#dc2626', 2 => '#d97706', 3 => '#147A4D'] as $k => $c): ?><span class="h-2 rounded-full" style="background:<?= $k <= $qLvl ? $c : '#EEF3F0' ?>"></span><?php endforeach; ?></div>
            <p class="text-[11px] text-ink-500 mt-2"><?= e($q === 'GREEN' ? t('ممتاز. كمّل ابعت رسايل الناس طالباها.') : t('الجودة بتقل لما الناس تبلّك أو تبلغ عن رسايلك. ابعت للي طالبين بس، وخلّي فيه طريقة للإلغاء.')) ?></p>
          </div>

          <div class="mt-5">
            <div class="text-sm text-ink-500 mb-2"><?= e(t('حد المحادثات اليومي (عملاء جداد في 24 ساعة)')) ?></div>
            <div class="flex items-end gap-1" dir="ltr">
              <?php $i = 0; foreach ($tiers as $k => $l): $on = $tierIdx !== false && $i <= $tierIdx; $cur = $i === $tierIdx; ?>
                <div class="flex-1 text-center">
                  <div class="rounded-t-md mx-auto <?= $cur ? 'bg-brand-600' : ($on ? 'bg-brand-200' : 'bg-ink-100') ?>" style="height:<?= 10 + $i * 8 ?>px"></div>
                  <div class="text-[10px] mt-1 <?= $cur ? 'font-bold text-brand-700' : 'text-ink-400' ?>" dir="ltr"><?= e($l) ?></div>
                </div>
              <?php $i++; endforeach; ?>
            </div>
            <?php if ($tierIdx !== false && $tierIdx < 4): ?><p class="text-[11px] text-ink-500 mt-2"><?= e(t('Meta بترفع الحد لوحدها لما تستخدم نصه على الأقل خلال 7 أيام والجودة مش ضعيفة.')) ?></p><?php endif; ?>
          </div>

          <dl class="divide-y divide-ink-100 mt-4 border-t border-ink-100">
            <?php
            $row(t('حالة الاسم'), (string)($ph['name_status'] ?? '-'), ($ph['name_status'] ?? '') === 'APPROVED' ? 'text-lime-700' : '');
            $row(t('الحالة'), (string)($ph['status'] ?? '-'));
            $row(t('السرعة'), (string)($ph['throughput']['level'] ?? '-'));
            if ($waba) {
                $row(t('حساب البيزنس (WABA)'), (string)($waba['name'] ?? ''));
                $row(t('توثيق البيزنس'), $bv === 'verified' ? t('موثّق') : ($bv ? t('مش موثّق') : '-'), $bv === 'verified' ? 'text-lime-700' : 'text-amber-700');
            }
            ?>
          </dl>
          <?php if ($waba && $bv !== 'verified'): ?><p class="text-[11px] text-amber-700 mt-2"><?= e(t('توثيق البيزنس من Meta Business Manager بيفتح حدود أعلى وبيسمح تطلب العلامة الخضرا.')) ?></p><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!$apiError && !$sandbox): ?>
      <?php /* ---------- التعديل ---------- */ ?>
      <div class="space-y-4 min-w-0">
        <?php $notReg = !in_array(strtoupper((string)($ph['status'] ?? '')), ['CONNECTED', ''], true); ?>
        <details class="card overflow-hidden <?= $notReg ? 'border-red-200' : '' ?>" id="wp-reg" <?= $notReg ? 'open' : '' ?>>
          <summary class="cursor-pointer list-none px-5 py-4 flex items-center gap-3">
            <span class="w-9 h-9 rounded-xl <?= $notReg ? 'bg-red-50 text-red-600' : 'bg-ink-50 text-ink-500' ?> flex items-center justify-center"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 10a4 4 0 11-1.2-2.8L21 15v3h-3v-2h-2v-2h-2l-1.2-1.2A4 4 0 0114 10zM8.5 9.5h.01"/></svg></span>
            <span class="flex-1"><span class="block font-bold text-ink-900"><?= e(t('تسجيل الرقم للإرسال')) ?></span>
              <span class="block text-xs <?= $notReg ? 'text-red-700' : 'text-ink-500' ?>"><?= e($notReg ? t('الرقم مش متسجل للإرسال (الحالة: %s). الرسايل مش هتتبعت لحد ما تسجله.', (string)$ph['status']) : t('لو ظهرلك خطأ 133010 "Account not registered" وانت بتبعت، سجّل الرقم من هنا.')) ?></span></span>
          </summary>
          <form method="post" class="px-5 pb-5 space-y-3" data-confirm="<?= e(t('هنسجّل الرقم عند Meta بالـ PIN ده. نكمل؟')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="register"><input type="hidden" name="wa" value="<?= e($acc) ?>">
            <ul class="text-xs text-ink-600 space-y-1 list-disc ps-5">
              <li><?= e(t('لو الرقم عليه "التحقق بخطوتين" في WhatsApp Manager، اكتب نفس الـ PIN بتاعه.')) ?></li>
              <li><?= e(t('لو مفيش PIN، اختار أي 6 أرقام وهيبقوا هما الـ PIN بتاع الرقم. احفظهم في مكان أمان.')) ?></li>
              <li><?= e(t('لو الـ PIN غلط، Meta هترفض. ممكن تغيره من WhatsApp Manager ← الأرقام ← الإعدادات ← التحقق بخطوتين.')) ?></li>
            </ul>
            <div class="flex gap-2">
              <input name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required autocomplete="off" dir="ltr" class="input !mt-0 !w-40 tracking-[0.4em] text-center font-mono" placeholder="••••••">
              <button class="btn-primary"><?= e(t('سجّل الرقم')) ?></button>
            </div>
          </form>
        </details>
        <div class="card p-5" id="wp-score"></div>
        <form method="post" class="card p-5 space-y-4" id="wp-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <div class="flex items-center gap-2"><h2 class="font-bold text-ink-900 me-auto"><?= e(t('بروفايل البيزنس')) ?></h2><span id="wp-dirty" class="rounded-full bg-amber-100 text-amber-800 text-xs px-2.5 py-0.5" style="display:none"><?= e(t('فيه تعديلات مش محفوظة')) ?></span></div>
          <label class="block"><span class="label flex justify-between"><span><?= e(t('نبذة (About)')) ?></span><span class="wp-c text-[11px] text-ink-400" dir="ltr" data-for="about" data-max="139"></span></span><input name="about" maxlength="139" class="input" dir="auto" value="<?= e($profile['about'] ?? '') ?>" placeholder="<?= e(t('سطر قصير بيظهر تحت اسمك')) ?>"></label>
          <label class="block"><span class="label flex justify-between"><span><?= e(t('الوصف')) ?></span><span class="wp-c text-[11px] text-ink-400" dir="ltr" data-for="description" data-max="512"></span></span><textarea data-ai="wa_about" name="description" maxlength="512" rows="4" class="input" dir="auto"><?= e($profile['description'] ?? '') ?></textarea></label>
          <label class="block"><span class="label"><?= e(t('العنوان')) ?></span><input name="address" class="input" dir="auto" value="<?= e($profile['address'] ?? '') ?>"></label>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block"><span class="label"><?= e(t('الإيميل')) ?></span><input name="email" type="email" dir="ltr" class="input" value="<?= e($profile['email'] ?? '') ?>"></label>
            <label class="block"><span class="label"><?= e(t('المجال')) ?></span><select name="vertical" class="input">
              <?php $cur = (string)($profile['vertical'] ?? ''); foreach ($verticals as $k => $l): ?><option value="<?= e($k) ?>" <?= $k !== '' && $k === $cur ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select></label>
            <label class="block"><span class="label"><?= e(t('موقع 1')) ?></span><input name="web1" type="url" dir="ltr" class="input" value="<?= e($w[0] ?? '') ?>" placeholder="https://"></label>
            <label class="block"><span class="label"><?= e(t('موقع 2')) ?></span><input name="web2" type="url" dir="ltr" class="input" value="<?= e($w[1] ?? '') ?>" placeholder="https://"></label>
          </div>
          <div class="flex justify-end pt-2 border-t border-ink-100"><button class="btn-primary"><?= e(t('حفظ')) ?></button></div>
        </form>
        <form method="post" class="card p-5" id="wp-photo">
          <?= csrf_field() ?><input type="hidden" name="action" value="photo"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <h2 class="font-bold text-ink-900 mb-1"><?= e(t('تغيير صورة البروفايل')) ?></h2>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('مربعة، JPG أو PNG، يفضل 640×640. اختار من المكتبة أو حط رابط https.')) ?></p>
          <div class="flex items-start gap-3">
            <span id="wp-ph-prev" class="w-14 h-14 rounded-full bg-ink-100 overflow-hidden shrink-0"></span>
            <div class="flex-1 min-w-0 space-y-2">
              <input name="photo_url" id="wp-ph" type="url" dir="ltr" required data-media="image" class="input !mt-0 w-full" placeholder="https://">
              <button class="btn-primary"><?= e(t('تغيير الصورة')) ?></button>
            </div>
          </div>
          <p id="wp-ph-warn" class="text-[11px] text-amber-700 mt-2" style="display:none"></p>
        </form>
      </div>

      <?php /* ---------- المعاينة ---------- */ ?>
      <aside class="lg:sticky lg:top-4">
        <div class="text-xs text-ink-500 mb-2 text-center"><?= e(t('هيظهر للعميل كده')) ?></div>
        <div class="mx-auto w-[280px] rounded-[2.2rem] border-[10px] border-ink-900 bg-white overflow-hidden shadow-xl">
          <div class="bg-[#F0F5F2] h-6"></div>
          <div class="px-4 pb-5 text-center bg-white">
            <div id="pv-photo" class="w-24 h-24 rounded-full mx-auto -mt-1 bg-[#DFE7E3] overflow-hidden flex items-center justify-center text-3xl font-bold text-white"><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></div>
            <div class="mt-3 text-lg font-medium text-ink-900"><?= e($name) ?></div>
            <div class="text-xs text-ink-500" dir="ltr"><?= e($ph['display_phone_number'] ?? '') ?></div>
            <div id="pv-cat" class="text-[11px] text-ink-400 mt-1"></div>
          </div>
          <div class="bg-[#F0F5F2] p-2 space-y-2 text-start">
            <div class="bg-white rounded-lg p-3"><div id="pv-about" class="text-sm text-ink-900 whitespace-pre-line" dir="auto"></div><div class="text-[10px] text-ink-400 mt-1"><?= e(t('نبذة')) ?></div></div>
            <div class="bg-white rounded-lg p-3 space-y-2 text-[13px]" id="pv-info"></div>
          </div>
        </div>
        <p class="text-[11px] text-ink-400 mt-3 text-center"><?= e(t('معاينة تقريبية - شكل واتساب الحقيقي ممكن يختلف شوية.')) ?></p>
      </aside>
      <?php endif; ?>
    </div>
    <script>window.WPX = <?= json_encode(['verticals' => $verticals, 'cur' => (string)($profile['vertical'] ?? ''), 'photo' => (string)($profile['profilePictureUrl'] ?? ''), 's' => [
      'score' => t('اكتمال البروفايل'), 'hint' => t('البروفايل الكامل بيخلي العميل يثق ويرد أسرع.'),
      'c_photo' => t('صورة بروفايل'), 'c_about' => t('نبذة'), 'c_desc' => t('وصف أطول من 80 حرف'), 'c_addr' => t('العنوان'), 'c_email' => t('الإيميل'), 'c_web' => t('موقع إلكتروني'), 'c_cat' => t('المجال'),
      'leave' => t('فيه تعديلات مش محفوظة. تخرج؟'), 'sq' => t('الصورة مش مربعة (%s×%s) - واتساب هيقصها دايرة من النص.'), 'small' => t('الصورة صغيرة (%s×%s) - هتبان مش واضحة.'), 'bad' => t('مش قادرين نفتح الصورة من الرابط ده.'),
    ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-wa_profile.js?v=<?= asset_v('assets/ui-wa_profile.js') ?>"></script>
    <?php
});
