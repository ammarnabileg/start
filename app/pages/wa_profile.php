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

$canEdit = can('whatsapp.manage');
$wpKey = 'wa_wp_form_' . (int)ws('id');
/** بصمة ما كان معروضًا: حفظ نسخة قديمة لا يمحو تعديل زميل */
function wa_profile_rev(array $p): string { return md5(json_encode([(string)($p['about'] ?? ''), (string)($p['description'] ?? ''), (string)($p['address'] ?? ''), (string)($p['email'] ?? ''), (string)($p['vertical'] ?? ''), array_values((array)($p['websites'] ?? []))])); }
function wa_verticals(): array
{
    return ['AUTO' => t('سيارات'), 'BEAUTY' => t('تجميل وعناية'), 'APPAREL' => t('ملابس وأزياء'), 'EDU' => t('تعليم'), 'ENTERTAIN' => t('ترفيه'), 'EVENT_PLAN' => t('تنظيم فعاليات'), 'FINANCE' => t('مالية ومصارف'), 'GROCERY' => t('أغذية وبقالة'), 'GOVT' => t('خدمات حكومية'), 'HOTEL' => t('فنادق وإقامة'),
        'HEALTH' => t('صحة وطب'), 'NONPROFIT' => t('منظمة غير ربحية'), 'PROF_SERVICES' => t('خدمات مهنية'), 'RETAIL' => t('تسوق وتجزئة'), 'TRAVEL' => t('سفر ونقل'), 'RESTAURANT' => t('مطاعم'), 'OTHER' => t('أخرى')];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? ''); $back = url('wa_profile', array_filter(['wa' => $acc]));
    if ($apiError || !$acc) { flash('error', $apiError ?: t('رقم واتساب المختار لم يعد متاحًا. اختر الرقم مرة أخرى.')); redirect($back); }
    if (wa_is_sandbox($accounts, $acc)) { flash('error', t('لا يمكن التعديل على الرقم التجريبي.')); redirect($back); }
    if (!$canEdit) { flash('error', t('تعديل ملف واتساب يتطلب صلاحية إدارة واتساب.')); redirect($back); }
    try {
        if ($action === 'save') {
            $f = []; foreach (['about', 'description', 'address', 'email', 'web1', 'web2', 'vertical'] as $k) $f[$k] = is_string($_POST[$k] ?? '') ? str_replace("\r\n", "\n", trim((string)($_POST[$k] ?? ''))) : '';
            $_SESSION[$wpKey] = ['acc' => $acc] + $f;
            $sites = array_values(array_unique(array_filter([$f['web1'], $f['web2']], 'strlen'))); $errors = [];
            if (mb_strlen($f['about']) > 139) $errors[] = t('النبذة أطول من %s حرفًا.', 139);
            if (strpos($f['about'], "\n") !== false) $errors[] = t('النبذة سطر واحد.');
            if (mb_strlen($f['description']) > 512) $errors[] = t('الوصف أطول من %s حرفًا.', 512);
            if (mb_strlen($f['address']) > 256) $errors[] = t('العنوان أطول من %s حرفًا.', 256);
            if ($f['email'] !== '' && (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || strlen($f['email']) > 128)) $errors[] = t('البريد الإلكتروني غير صحيح.');
            foreach ($sites as $s) if (!preg_match('~^https?://~i', $s) || !filter_var($s, FILTER_VALIDATE_URL) || strlen($s) > 256) { $errors[] = t('اكتب رابط الموقع كاملًا، ويبدأ بـ https://'); break; }
            if ($f['vertical'] !== '' && !isset(wa_verticals()[$f['vertical']])) $errors[] = t('اختر المجال من القائمة.');
            if ($errors) throw new ZernioException(implode(' ', $errors), 422);
            $cur = wa_fresh(function () use ($z, $acc) { return wa_business_profile($z, $acc); });
            if ((string)($_POST['rev'] ?? '') !== wa_profile_rev($cur)) { $_SESSION[$wpKey]['clash'] = 1; throw new ZernioException(t('عُدّل الملف من مكان آخر بعد أن فتحته. نصوصك محفوظة في النموذج؛ راجعها ثم احفظ.'), 409); }
            $payload = ['accountId' => $acc, 'about' => $f['about'], 'address' => $f['address'], 'description' => $f['description'], 'websites' => $sites];
            // حقل أُفرغ يُرسل فارغًا ليُمسح فعلًا، ولا نقول «حُفظ» وهو باقٍ
            if ($f['email'] !== '' || (string)($cur['email'] ?? '') !== '') $payload['email'] = $f['email'];
            if ($f['vertical'] !== '') $payload['vertical'] = $f['vertical'];
            wa_update_business_profile($z, $payload);
            unset($_SESSION[$wpKey]);
            log_activity('wa_profile.update', $acc);
            flash('success', t('حُفظ ملف واتساب. قد يستغرق ظهوره للعملاء دقائق.'));
        } elseif ($action === 'register') {
            $pin = strtr(trim((string)($_POST['pin'] ?? '')), array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
            if (!preg_match('/^\d{6}$/', $pin)) throw new ZernioException(t('رمز PIN ستة أرقام.'), 422);
            // محاولات كثيرة برمز خاطئ تقفل الرقم عند Meta
            $tk = 'wa_pin_' . (int)ws('id'); $n = 0;
            setting_json_edit($tk, function (array $m) use ($acc, &$n) { $l = array_values(array_filter((array)($m[$acc] ?? []), function ($t) { return (int)$t > time() - 3600; })); $n = count($l); if ($n < 5) $l[] = time(); $m[$acc] = $l; return $m; });
            if ($n >= 5) throw new ZernioException(t('خمس محاولات خلال ساعة. انتظر ساعة حتى لا تقفل Meta الرقم، وتأكد من الرمز في WhatsApp Manager.'), 429);
            wa_register_number($z, $acc, $pin);
            save_setting($tk, '{}');
            log_activity('wa_profile.register', $acc);
            flash('success', t('سُجّل الرقم للإرسال. جرّب إرسال رسالة إلى رقمك.'));
        } elseif ($action === 'photo') {
            $u = trim((string)($_POST['photo_url'] ?? '')); $h = strtolower((string)parse_url($u, PHP_URL_HOST));
            if (!preg_match('~^https://~i', $u) || !filter_var($u, FILTER_VALIDATE_URL) || strlen($u) > 2000 || strpos($h, '.') === false) throw new ZernioException(t('اختر صورة من المكتبة أو اكتب رابط https مباشرًا لصورة JPG أو PNG.'), 422);
            if (preg_match('/\.(webp|gif|svg|heic|avif|pdf|mp4)$/i', (string)parse_url($u, PHP_URL_PATH))) throw new ZernioException(t('واتساب يقبل JPG أو PNG فقط لصورة الملف.'), 422);
            wa_profile_photo_url($z, $acc, $u);
            log_activity('wa_profile.photo', $acc);
            flash('success', t('غُيّرت صورة الملف. قد يستغرق ظهورها دقائق.'));
        }
    } catch (ZernioException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect($back);
}

$profile = [];
$info = [];
$infoError = null; $profError = null;
$old = (array)($_SESSION[$wpKey] ?? []); unset($_SESSION[$wpKey]); if (($old['acc'] ?? '') !== $acc) $old = [];
if ($fx) {
    $profile = $fx['profile']; $info = $fx['info'];
} elseif ($z && $acc && !$apiError && !wa_is_sandbox($accounts, $acc)) {
    try {
        $profile = $canEdit ? wa_fresh(function () use ($z, $acc) { return wa_business_profile($z, $acc); }) : wa_business_profile($z, $acc);
    } catch (ZernioException $ex) {
        $profError = $ex->getMessage();
    }
    try {
        $info = wa_number_info($z, $acc);
    } catch (ZernioException $ex) {
        $infoError = $ex->getMessage();
    }
}

render(t('ملف واتساب للأعمال'), 'wa_profile', function () use ($z, $fx, $accounts, $acc, $apiError, $profile, $info, $infoError, $profError, $old, $canEdit) {
    if (!$z && !$fx) { no_api_box(); return; }
    if ($apiError) { wa_error_state($apiError, url('wa_profile')); return; }
    if (!$acc) { wa_no_account_box(); return; }
    wa_account_picker($accounts, $acc, 'wa_profile');
    $sandbox = wa_is_sandbox($accounts, $acc);
    if ($profError) { echo '<div class="mb-4">'; wa_error_state($profError, url('wa_profile', ['wa' => $acc])); echo '</div>'; }
    if ($sandbox) {
        $sbNum = '';
        foreach ($accounts as $a) if (($a['_id'] ?? '') === $acc) $sbNum = (string)($a['metadata']['phoneNumber'] ?? $a['username'] ?? '');
        $real = array_values(array_filter($accounts, function ($a) { return empty($a['metadata']['isSandbox']); }));
        ?>
        <div class="card p-8 text-center max-w-2xl mx-auto">
          <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center text-2xl mb-4"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M10 3v6L4 19a1 1 0 001 2h14a1 1 0 001-2l-6-10V3M7 15h10"/></svg></div>
          <h2 class="text-lg font-bold text-ink-900"><?= e(t('هذا هو الرقم التجريبي')) ?></h2>
          <?php if ($sbNum !== ''): ?><div class="text-sm text-ink-500 mt-1" dir="ltr"><?= e($sbNum) ?></div><?php endif; ?>
          <p class="text-sm text-ink-600 mt-3 leading-relaxed"><?= e(t('الرقم مشترك بين المستخدمين لتجربة الرسائل فقط، وليس له ملف أعمال أو حدود خاصة بك.')) ?></p>
          <div class="flex flex-wrap justify-center gap-2 mt-5">
            <?php if ($real): ?>
              <?php foreach ($real as $a): ?><a class="btn-primary" href="<?= e(url('wa_profile', ['wa' => $a['_id']])) ?>"><?= e(t('فتح ملف %s', wa_account_label($a))) ?></a><?php endforeach; ?>
            <?php else: ?>
              <?php if (can('accounts.view')): ?><a class="btn-primary" href="<?= e(url('accounts')) ?>"><?= e(t('ربط رقم واتساب')) ?></a><?php endif; ?>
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
    [$qLabel, $qCol, $qLvl] = $qMap[$q] ?? [t('غير معروفة'), 'rgb(var(--ink-600))', 0];
    $tier = (string)($ph['messaging_limit_tier'] ?? ''); $tiers = ['TIER_250' => '250'] + ($tier === 'TIER_1K' ? ['TIER_1K' => '1,000'] : ['TIER_2K' => '2,000']) + ['TIER_10K' => '10,000', 'TIER_100K' => '100,000', 'TIER_UNLIMITED' => '∞'];
    $tierIdx = array_search($tier, array_keys($tiers), true);
    $canSend = (string)($ph['health_status']['can_send_message'] ?? '');
    $bv = strtolower((string)($waba['business_verification_status'] ?? ''));
    $verticals = ['' => ($profile['vertical'] ?? '') === '' || $profile['vertical'] === 'UNDEFINED' ? t('- لم يُحدد -') : t('- بدون تغيير -')] + wa_verticals();
    $stl = ['CONNECTED' => t('متصل'), 'PENDING' => t('بانتظار التسجيل'), 'DISCONNECTED' => t('غير متصل'), 'FLAGGED' => t('مُنبَّه عليه بسبب الجودة'), 'RESTRICTED' => t('مقيّد'), 'BANNED' => t('محظور'), 'UNVERIFIED' => t('غير موثّق'), 'RATE_LIMITED' => t('بلغ حد الإرسال'), 'MIGRATED' => t('نُقل إلى حساب آخر'), 'DELETED' => t('محذوف'),
        'APPROVED' => t('مقبول'), 'AVAILABLE_WITHOUT_REVIEW' => t('متاح بلا مراجعة'), 'DECLINED' => t('مرفوض'), 'EXPIRED' => t('منتهٍ'), 'PENDING_REVIEW' => t('قيد المراجعة'), 'NONE' => t('غير محدد'), 'STANDARD' => t('عادية'), 'HIGH' => t('عالية'), 'LIMITED' => t('محدود'), 'BLOCKED' => t('متوقف'), 'NOT_APPLICABLE' => t('غير محدد')];
    $lab = function ($v) use ($stl) { $v = is_scalar($v) ? (string)$v : ''; return $v === '' ? '-' : ($stl[strtoupper($v)] ?? $v); };
    $val = function (string $k, string $d) use ($old) { return (string)($old[$k] ?? $d); };
    $acl = ''; foreach ($accounts as $a) if (($a['_id'] ?? '') === $acc) $acl = (string)($a['displayName'] ?? $a['username'] ?? '');
    $name = (string)($ph['verified_name'] ?? '') ?: ($acl ?: (string)ws('name'));
    $w = (array)($profile['websites'] ?? []);
    $row = function (string $label, string $val, string $tone = '') {
        if ($val === '' || $val === '-') return; // لا صفوف بشرطة فقط
        echo '<div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-sm text-ink-500">' . e($label) . '</dt><dd class="text-sm font-medium ' . ($tone ?: 'text-ink-900') . ' text-end">' . e($val) . '</dd></div>';
    };
    ?>
    <div class="grid xl:grid-cols-[320px_minmax(0,1fr)_300px] lg:grid-cols-[minmax(0,1fr)_300px] gap-6 items-start">

      <?php /* ---------- صحة الرقم ---------- */ ?>
      <div class="space-y-4 lg:order-last xl:order-none">
        <div class="card p-5">
          <div class="text-xs text-ink-500"><?= e(t('حالة الرقم')) ?></div>
          <?php if ($infoError): ?><div class="mt-2"><p class="text-sm text-red-700" role="alert"><?= e($infoError) ?></p><a class="btn-ghost mt-2" href="<?= e(url('wa_profile', ['wa' => $acc])) ?>"><?= e(t('إعادة المحاولة')) ?></a></div><?php else: ?>
          <div class="text-xl font-bold text-ink-900 mt-1" dir="ltr" style="text-align:start"><?= e($ph['display_phone_number'] ?? '') ?></div>
          <div class="flex flex-wrap items-center gap-1.5 mt-1 text-sm"><span class="text-ink-700"><?= e($ph['verified_name'] ?? '') ?></span>
            <?php if (!empty($ph['is_official_business_account'])): ?><span class="rounded-full bg-lime-50 text-lime-700 text-[11px] px-2 py-0.5">✓ <?= e(t('حساب رسمي')) ?></span><?php endif; ?>
            <?php if ($canSend === 'AVAILABLE'): ?><span class="rounded-full bg-lime-50 text-lime-700 text-[11px] px-2 py-0.5"><?= e(t('يرسل بشكل طبيعي')) ?></span><?php elseif ($canSend === 'LIMITED'): ?><span class="rounded-full bg-amber-50 text-amber-700 text-[11px] px-2 py-0.5"><?= e(t('الإرسال محدود')) ?></span><?php elseif ($canSend !== ''): ?><span class="rounded-full bg-red-50 text-red-700 text-[11px] px-2 py-0.5"><?= e(t('الإرسال متوقف')) ?></span><?php endif; ?></div>

          <div class="mt-5">
            <div class="flex items-center justify-between text-sm mb-2"><span class="text-ink-500"><?= e(t('جودة الرقم')) ?></span><b style="color:<?= $qCol ?>"><?= e($qLabel) ?></b></div>
            <div class="grid grid-cols-3 gap-1"><?php foreach ([1 => '#dc2626', 2 => '#d97706', 3 => '#147A4D'] as $k => $c): ?><span class="h-2 rounded-full" style="background:<?= $k <= $qLvl ? $c : 'rgb(var(--ink-100))' ?>"></span><?php endforeach; ?></div>
            <p class="text-[11px] text-ink-500 mt-2"><?= e($q === 'GREEN' ? t('الجودة ممتازة. استمر في مراسلة من وافقوا فقط.') : ($qLvl === 0 ? t('تظهر الجودة بعد أن يرسل الرقم رسائل كافية.') : t('تنخفض الجودة عندما يحظرك العملاء أو يبلّغون عنك. راسل من وافقوا فقط، وأضف طريقة لإلغاء الاشتراك.'))) ?></p>
          </div>

          <div class="mt-5">
            <div class="text-sm text-ink-500 mb-2"><?= e(t('حد المراسلة (عملاء تبدأ أنت محادثتهم في 24 ساعة)')) ?></div>
            <?php if ($tierIdx !== false): ?><div class="flex items-end gap-1" dir="ltr">
              <?php $i = 0; foreach ($tiers as $k => $l): $on = $tierIdx !== false && $i <= $tierIdx; $cur = $i === $tierIdx; ?>
                <div class="flex-1 text-center">
                  <div class="rounded-t-md mx-auto <?= $cur ? 'bg-brand-600' : ($on ? 'bg-brand-200' : 'bg-ink-100') ?>" style="height:<?= 10 + $i * 8 ?>px"></div>
                  <div class="text-[10px] mt-1 <?= $cur ? 'font-bold text-brand-700' : 'text-ink-500' ?>" dir="ltr"><?= e($l) ?></div>
                </div>
              <?php $i++; endforeach; ?>
            </div><?php endif; ?>
            <?php if ($tierIdx === false): ?><p class="text-[11px] text-ink-500 mt-2"><?= e($tier !== '' ? t('الحد الحالي: %s', $tier) : t('لم ترسل Meta الحد الحالي لهذا الرقم.')) ?></p><?php endif; ?>
            <?php if ($tierIdx !== false && $tierIdx < 4): ?><p class="text-[11px] text-ink-500 mt-2"><?= e(t('ترفع Meta الحد تلقائيًا إذا استخدمت نصفه خلال 7 أيام ولم تكن الجودة ضعيفة.')) ?></p><?php endif; ?>
          </div>

          <?php if (empty($ph['name_status']) && empty($ph['status']) && empty($ph['throughput']['level'])): ?><p class="text-xs text-ink-500 mt-4 pt-3 border-t border-ink-100"><?= e(t('لم ترسل Meta بعد حالة الاسم وسرعة الإرسال لهذا الرقم.')) ?></p><?php endif; ?>
          <?php ob_start();
            $row(t('حالة الاسم'), $lab($ph['name_status'] ?? ''), ($ph['name_status'] ?? '') === 'APPROVED' ? 'text-lime-700' : '');
            $row(t('الحالة'), $lab($ph['status'] ?? ''));
            $row(t('سرعة الإرسال'), $lab($ph['throughput']['level'] ?? ''));
            if ($waba) {
                $row(t('حساب الأعمال (WABA)'), (string)($waba['name'] ?? ''));
                $row(t('توثيق النشاط التجاري'), $bv === 'verified' ? t('موثّق') : ($bv ? t('غير موثّق') : '-'), $bv === 'verified' ? 'text-lime-700' : 'text-amber-700');
            }
            $rows = trim((string)ob_get_clean()); if ($rows !== '') echo '<dl class="divide-y divide-ink-100 mt-4 border-t border-ink-100">' . $rows . '</dl>'; ?>
          <?php if ($waba && $bv !== '' && $bv !== 'verified'): ?><p class="text-[11px] text-amber-700 mt-2"><?= e(t('التوثيق من Meta Business Manager يرفع حدود المراسلة ويتيح طلب علامة التوثيق.')) ?></p><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!$profError && !$sandbox): ?>
      <?php /* ---------- التعديل ---------- */ ?>
      <div class="space-y-4 min-w-0">
        <?php if (!$canEdit): ?><p class="card p-4 text-sm text-ink-600"><?= e(t('للعرض فقط. التعديل يتطلب صلاحية إدارة واتساب.')) ?></p><?php endif; ?>
        <?php $notReg = !$infoError && !in_array(strtoupper((string)($ph['status'] ?? '')), ['CONNECTED', '', 'FLAGGED', 'RESTRICTED', 'RATE_LIMITED', 'BANNED', 'MIGRATED', 'DELETED'], true); if ($canEdit): ?>
        <details class="card overflow-hidden <?= $notReg ? 'border-red-200' : '' ?>" id="wp-reg" <?= $notReg ? 'open' : '' ?>>
          <summary class="cursor-pointer list-none px-5 py-4 flex items-center gap-3">
            <span class="w-9 h-9 rounded-xl <?= $notReg ? 'bg-red-50 text-red-600' : 'bg-ink-50 text-ink-500' ?> flex items-center justify-center"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 10a4 4 0 11-1.2-2.8L21 15v3h-3v-2h-2v-2h-2l-1.2-1.2A4 4 0 0114 10zM8.5 9.5h.01"/></svg></span>
            <span class="flex-1"><span class="block font-bold text-ink-900"><?= e(t('تسجيل الرقم للإرسال')) ?></span>
              <span class="block text-xs <?= $notReg ? 'text-red-700' : 'text-ink-500' ?>"><?= e($notReg ? t('الرقم غير مسجّل للإرسال (الحالة: %s). لن تُرسل رسائل حتى تسجّله.', $lab($ph['status'])) : t('إذا ظهر الخطأ 133010 عند الإرسال، سجّل الرقم من هنا.')) ?></span></span>
          </summary>
          <form method="post" data-no-ajax class="px-5 pb-5 space-y-3" data-confirm="<?= e(t('تسجيل الرقم لدى Meta بهذا الرمز؟')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="register"><input type="hidden" name="wa" value="<?= e($acc) ?>">
            <ul class="text-xs text-ink-600 space-y-1 list-disc ps-5">
              <li><?= e(t('إن كان التحقق بخطوتين مفعّلًا في WhatsApp Manager، فاكتب رمز PIN نفسه.')) ?></li>
              <li><?= e(t('إن لم يكن هناك رمز، فاختر ستة أرقام تصبح رمز الرقم، واحفظها في مكان آمن.')) ?></li>
              <li><?= e(t('إن رفضت Meta الرمز، فغيّره من WhatsApp Manager: الأرقام، ثم الإعدادات، ثم التحقق بخطوتين.')) ?></li>
            </ul>
            <div class="flex gap-2">
              <input name="pin" type="password" aria-label="<?= e(t('رمز PIN من ستة أرقام')) ?>" inputmode="numeric" pattern="\d{6}" maxlength="6" required autocomplete="one-time-code" dir="ltr" class="input !mt-0 !w-40 tracking-[0.4em] text-center font-mono" placeholder="••••••">
              <button class="btn-primary"><?= e(t('تسجيل الرقم')) ?></button>
            </div>
          </form>
        </details><?php endif; ?>
        <div class="card p-5" id="wp-score"></div>
        <?php if (!empty($old['clash'])): $pw = array_values((array)($profile['websites'] ?? [])); $df = [];
          foreach (['about' => t('نبذة (About)'), 'description' => t('الوصف'), 'address' => t('عنوان النشاط'), 'email' => t('البريد الإلكتروني')] as $fk => $fl) if (trim((string)($old[$fk] ?? '')) !== trim((string)($profile[$fk] ?? ''))) $df[$fl] = trim((string)($profile[$fk] ?? ''));
          foreach (['web1' => t('الموقع الأول'), 'web2' => t('الموقع الثاني')] as $fk => $fl) if (trim((string)($old[$fk] ?? '')) !== trim((string)($pw[$fk === 'web1' ? 0 : 1] ?? ''))) $df[$fl] = trim((string)($pw[$fk === 'web1' ? 0 : 1] ?? ''));
          if ($df): ?><div class="card p-5" role="status"><h2 class="font-bold text-ink-900"><?= e(t('المحفوظ الآن على واتساب ويختلف عن نصك')) ?></h2><p class="text-sm text-ink-500 mt-1"><?= e(t('الحفظ يضع نصك مكانه. انسخ منه ما تريد إبقاءه.')) ?></p><dl class="mt-3 grid gap-3 text-sm"><?php foreach ($df as $fl => $fv): ?><div><dt class="font-semibold"><?= e($fl) ?></dt><dd class="text-ink-700 mt-0.5 break-words" dir="auto"><?= $fv !== '' ? nl2br(e($fv)) : e(t('فارغ')) ?></dd></div><?php endforeach; ?></dl></div><?php endif; endif; ?>
        <form method="post" data-no-ajax class="card p-5 space-y-4" id="wp-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="rev" value="<?= e(wa_profile_rev($profile)) ?>"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <fieldset class="space-y-4" <?= $canEdit ? '' : 'disabled' ?>><div class="flex items-center gap-2"><h2 class="font-bold text-ink-900 me-auto"><?= e(t('بيانات النشاط')) ?></h2><span id="wp-dirty" class="rounded-full bg-amber-100 text-amber-800 text-xs px-2.5 py-0.5" style="display:none"><?= e(t('تعديلات غير محفوظة')) ?></span></div>
          <label class="block"><span class="label flex justify-between"><span><?= e(t('نبذة (About)')) ?></span><span class="wp-c text-[11px] text-ink-500" dir="ltr" data-for="about" data-max="139"></span></span><input name="about" maxlength="139" class="input" dir="auto" value="<?= e($val('about', (string)($profile['about'] ?? ''))) ?>" placeholder="<?= e(t('سطر قصير يظهر تحت اسمك')) ?>"></label>
          <label class="block"><span class="label flex justify-between"><span><?= e(t('الوصف')) ?></span><span class="wp-c text-[11px] text-ink-500" dir="ltr" data-for="description" data-max="512"></span></span><textarea data-ai="wa_about" name="description" maxlength="512" rows="4" class="input" dir="auto"><?= e($val('description', (string)($profile['description'] ?? ''))) ?></textarea></label>
          <label class="block"><span class="label"><?= e(t('عنوان النشاط')) ?></span><input name="address" maxlength="256" class="input" dir="auto" value="<?= e($val('address', (string)($profile['address'] ?? ''))) ?>"></label>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block"><span class="label"><?= e(t('البريد الإلكتروني')) ?></span><input name="email" type="email" maxlength="128" dir="ltr" class="input" value="<?= e($val('email', (string)($profile['email'] ?? ''))) ?>"></label>
            <label class="block"><span class="label"><?= e(t('المجال')) ?></span><select name="vertical" class="input">
              <?php $cur = $val('vertical', (string)($profile['vertical'] ?? '')); if ($cur !== '' && $cur !== 'UNDEFINED' && !isset($verticals[$cur])) $cur = ''; foreach ($verticals as $k => $l): ?><option value="<?= e($k) ?>" <?= $k !== '' && $k === $cur ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select></label>
            <label class="block"><span class="label"><?= e(t('الموقع الأول')) ?></span><input name="web1" type="url" dir="ltr" class="input" value="<?= e($val('web1', (string)($w[0] ?? ''))) ?>" placeholder="https://"></label>
            <label class="block"><span class="label"><?= e(t('الموقع الثاني')) ?></span><input name="web2" type="url" dir="ltr" class="input" value="<?= e($val('web2', (string)($w[1] ?? ''))) ?>" placeholder="https://"></label>
          </div>
          <?php if ($canEdit): ?><div class="flex justify-end pt-2 border-t border-ink-100"><button class="btn-primary"><?= e(t('حفظ')) ?></button></div><?php endif; ?></fieldset>
        </form>
        <?php if ($canEdit): ?><form method="post" data-no-ajax class="card p-5" id="wp-photo">
          <?= csrf_field() ?><input type="hidden" name="action" value="photo"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <h2 class="font-bold text-ink-900 mb-1"><?= e(t('صورة الملف')) ?></h2>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('صورة مربعة JPG أو PNG، ويفضل 640×640. اخترها من المكتبة أو اكتب رابط https.')) ?></p>
          <div class="flex items-start gap-3">
            <span id="wp-ph-prev" class="w-14 h-14 rounded-full bg-ink-100 overflow-hidden shrink-0"></span>
            <div class="flex-1 min-w-0 space-y-2">
              <input name="photo_url" aria-label="<?= e(t('رابط الصورة')) ?>" id="wp-ph" type="url" dir="ltr" required data-media="image" class="input !mt-0 w-full" placeholder="https://">
              <button class="btn-primary"><?= e(t('تغيير الصورة')) ?></button>
            </div>
          </div>
          <p id="wp-ph-warn" class="text-[11px] text-amber-700 mt-2" role="status" style="display:none"></p>
        </form><?php endif; ?>
      </div>

      <?php /* ---------- المعاينة ---------- */ ?>
      <aside class="lg:sticky lg:top-4">
        <div class="text-xs text-ink-500 mb-2 text-center"><?= e(t('كما يظهر للعميل')) ?></div>
        <div class="mx-auto w-[280px] rounded-[2.2rem] border-[10px] border-ink-900 bg-white overflow-hidden shadow-xl">
          <div class="bg-[#F0F5F2] h-6"></div>
          <div class="px-4 pb-5 text-center bg-white">
            <div id="pv-photo" class="w-24 h-24 rounded-full mx-auto -mt-1 bg-[#DFE7E3] overflow-hidden flex items-center justify-center text-3xl font-bold" style="color:#4A5A52"><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></div>
            <div class="mt-3 text-lg font-medium text-ink-900"><?= e($name) ?></div>
            <div class="text-xs text-ink-500" dir="ltr"><?= e($ph['display_phone_number'] ?? '') ?></div>
            <div id="pv-cat" class="text-[11px] text-ink-500 mt-1"></div>
          </div>
          <div class="bg-[#F0F5F2] p-2 space-y-2 text-start">
            <div class="bg-white rounded-lg p-3"><div id="pv-about" class="text-sm text-ink-900 whitespace-pre-line" dir="auto"></div><div class="text-[10px] text-ink-500 mt-1"><?= e(t('نبذة')) ?></div></div>
            <div class="bg-white rounded-lg p-3 space-y-2 text-[13px]" id="pv-info"></div>
          </div>
        </div>
        <p class="text-[11px] text-ink-500 mt-3 text-center"><?= e(t('معاينة تقريبية، وقد يختلف شكل واتساب الفعلي قليلًا.')) ?></p>
      </aside>
      <?php endif; ?>
    </div>
    <script<?= csp_nz() ?>>window.WPX = <?= json_encode(['verticals' => $verticals, 'dirty' => (bool)$old, 'cur' => (string)($profile['vertical'] ?? ''), 'photo' => (string)($profile['profilePictureUrl'] ?? ''), 's' => [
      'score' => t('اكتمال الملف'), 'hint' => t('الملف المكتمل يزيد ثقة العميل.'),
      'c_photo' => t('صورة'), 'c_about' => t('نبذة'), 'c_desc' => t('وصف أطول من 80 حرف'), 'c_addr' => t('عنوان النشاط'), 'c_email' => t('البريد الإلكتروني'), 'c_web' => t('موقع إلكتروني'), 'c_cat' => t('المجال'),
      'pv_about' => t('تظهر نبذتك هنا'), 'pv_info' => t('أضف الوصف والعنوان وموقعك، فتظهر هنا كما يراها العميل.'), 'jump' => t('إضافة: %s'),
      'leave' => t('لديك تعديلات غير محفوظة. هل تغادر؟'), 'sq' => t('الصورة غير مربعة (%s×%s)، وسيقصها واتساب من المنتصف.'), 'small' => t('الصورة صغيرة (%s×%s) وقد تظهر غير واضحة.'), 'bad' => t('تعذّر فتح الصورة من هذا الرابط.'),
    ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-wa_profile.js?v=<?= asset_v('assets/ui-wa_profile.js') ?>"></script>
    <?php
});
