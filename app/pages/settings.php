<?php
/** إعدادات الشركة المفتوحة حالياً (لصاحب الشركة). المفاتيح في صفحة Connectors. */
$w = current_workspace(); $wid = (int)$w['id'];
$cs = countries();
$allZ = timezone_identifiers_list();
$st0 = ws_settings_norm($w, (string)setting('country_' . $wid, ''), (string)setting('ws_lang_' . $wid, ''));
$stLang = $st0['lang']; $stHash = ws_settings_hash($st0);
$tzStored = (string)$w['timezone']; $tzBad = $tzStored !== '' && !in_array($tzStored, $allZ, true); // اسم قديم لا تعتمده المنصة: يُستعمل بدله توقيت افتراضي

if ($_SERVER['REQUEST_METHOD'] === 'POST' && strpos(in_str($_POST, 'action', 20), 'xl_') === 0) { // دخول الشركة من نظام آخر: للمالك وحده
    $xa = in_str($_POST, 'action', 20);
    $xe = !is_ws_owner() ? t('ليست لديك صلاحية.') : ($xa === 'xl_request' ? xl_owner_request($wid, (int)current_user()['id'], (int)in_str($_POST, 'system', 12), in_str($_POST, 'role', 20)) : xl_owner_act($wid, (int)current_user()['id'], $xa, (int)in_str($_POST, 'id', 12)));
    flash($xe ? 'error' : 'success', $xe ?: ($xa === 'xl_request' ? t('أُرسل الطلب. يبدأ الربط بعد موافقة إدارة المنصة.') : t('تم الحفظ.'))); redirect(url('settings') . '#stx-xl');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_str($_POST, 'action', 20) === 'mail_pull') {
    if (!can('settings.manage')) { flash('error', t('ليست لديك صلاحية.')); redirect(url('settings')); }
    $po = in_str($_POST, 'on', 1) === '1'; save_setting('mail_pull_' . $wid, $po ? '1' : '0'); log_activity('settings.update', 'mail pull: ' . ($po ? 'on' : 'off')); flash('success', $po ? t('فُعّل الربط بالسحب. يظهر زره في صفحة البريد لمن له الصلاحية.') : t('أُوقف الربط بالسحب.')); redirect(url('settings') . '#stx-pull');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_str($_POST, 'action', 20) === 'tfa_ws') { // للمالك وحده، وبعد أن يفعّله لنفسه: فلا يُغلق شركته على نفسه
    $tu = (int)current_user()['id']; $ton = in_str($_POST, 'on', 1) === '1'; $td = (int)in_str($_POST, 'days', 3);
    if (!is_ws_owner() || (defined('DEMO_MODE') && DEMO_MODE)) flash('error', t('ليست لديك صلاحية.'));
    elseif ($ton && !tfa_both($tu)) flash('error', t('فعّل التحقق بخطوتين في حسابك أولًا، ثم ألزم به فريقك.'));
    elseif ($ton && !in_array($td, TFA_GRACE, true)) flash('error', t('اختر مهلة من القائمة.'));
    else {
        save_setting('tfa_ws_' . $wid, $ton ? json_encode(['until' => time() + $td * 86400, 'by' => $tu, 'at' => time()]) : ''); log_activity('settings.update', 'team 2fa: ' . ($ton ? 'on, ' . $td . 'd' : 'off'));
        flash('success', $ton ? t('فُعّل الإلزام. يرى كل عضو لم يفعّل التحقق تنبيهًا بالموعد حتى تنتهي المهلة.') : t('أُوقف الإلزام. يبقى التحقق مفعّلًا عند من فعّله.'));
    }
    redirect(url('settings') . '#stx-tfa');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errs = [];
    $name = trim(preg_replace('/\s+/u', ' ', (string)($_POST['ws_name'] ?? '')));
    if ($name === '' || preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $name) === '') $errs[] = t('اسم الشركة مطلوب.');
    elseif (mb_strlen($name) > 120) $errs[] = t('اسم الشركة أطول من 120 حرفًا. اختصره ثم احفظ.');
    $tz = isset($_POST['timezone']) ? (string)$_POST['timezone'] : null; // حقل غائب = لا تغيير
    if ($tz !== null && !in_array($tz, $allZ, true) && $tz !== $tzStored) $errs[] = t('المنطقة الزمنية غير صحيحة.');
    $cc = strtoupper(trim((string)($_POST['country'] ?? '')));
    if ($cc !== '' && !isset($cs[$cc])) $errs[] = t('الدولة غير صحيحة.');
    $lg = (string)($_POST['ws_lang'] ?? '');
    // ما غيّره المستخدم وحده يعود إلى النموذج إن لم يُحفظ، فوق أحدث القيم
    $dirty = array_intersect(explode(',', in_str($_POST, 'dirty', 200)), ['ws_name', 'timezone', 'country', 'ws_lang', 'modules']);
    $keep = function () use ($wid, $dirty) { $o = []; foreach ($dirty as $k) $o[$k] = $k === 'modules' ? ['seen' => array_values(array_filter((array)($_POST['mods_seen'] ?? []), 'is_string')), 'on' => array_values(array_filter((array)($_POST['modules'] ?? []), 'is_string'))] : in_str($_POST, $k, 160); if ($o) $_SESSION['st_old'] = [$wid, $o]; };
    if ($errs) { $keep(); foreach ($errs as $m) flash('error', $m); redirect(url('settings')); }
    // الأقسام: لا يتغير إلا ما عُرض في النموذج، فلا يتوقف قسم أُضيف بعد فتح الصفحة ولا يتأثر طلب بلا قائمة الأقسام
    $seen = array_values(array_intersect((array)($_POST['mods_seen'] ?? []), array_keys(module_catalog()))); $on = (array)($_POST['modules'] ?? []);
    // المقارنة ببصمة النموذج تتم داخل قفل على أحدث القيم. طلب بلا بصمة يُرفض كأنه نموذج قديم
    $sr = ws_settings_apply($wid, function (array $s) use ($name, $tz, $cc, $lg, $seen, $on) {
        $s['name'] = $name; if ($tz !== null) $s['timezone'] = $tz;
        if ($cc !== '') $s['country'] = $cc; elseif (!empty($_POST['country_clear'])) $s['country'] = '';
        if (in_array($lg, ['ar', 'en'], true)) $s['lang'] = $lg;
        if ($seen) $s['off'] = array_values(array_unique(array_merge(array_diff($s['off'], $seen), array_diff($seen, $on))));
        return $s;
    }, (string)($_POST['base'] ?? ''));
    if (!$sr['ok']) {
        $keep(); flash('error', $sr['error'] === 'conflict' ? t('عُدّلت الإعدادات من نافذة أو مستخدم آخر بعد فتح الصفحة، فلم يُحفظ شيء. حدّث الصفحة لرؤية أحدث القيم، وتعديلاتك فوقها، ثم راجعها واحفظ.') : t('تعذر الحفظ. حاول مرة أخرى.'));
        redirect(url('settings'));
    }
    unset($_SESSION['st_old']);
    $msg = $sr['chg'] ? t('تم الحفظ.') : t('لا توجد تغييرات للحفظ.');
    if ($name !== $st0['name']) foreach (user_workspaces() as $ow) if ((int)$ow['id'] !== $wid && mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$ow['name']))) === mb_strtolower($name)) { $msg .= ' ' . t('تنبيه: لديك شركة أخرى بالاسم نفسه، وقد يصعب التمييز بينهما في القائمة.'); break; }
    flash('success', $msg);
    redirect(url('settings'));
}
// مناطق كل دولة (الدول ذات المناطق المتعددة تظهر كلها)
$czones = []; $zoneOf = [];
foreach ($cs as $cc => $c) {
    $l = []; try { $l = @DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $cc) ?: []; } catch (Throwable $e) {}
    if (!in_array($c['tz'], $l, true)) array_unshift($l, $c['tz']);
    $czones[$cc] = $l; foreach ($l as $z) if (!isset($zoneOf[$z])) $zoneOf[$z] = $cc;
}
// قائمة المناطق: مرتبة بفرق التوقيت، مع اسم الدولة
$now = new DateTime('now', new DateTimeZone('UTC')); $zrows = [];
foreach ($allZ as $z) { $o = (new DateTimeZone($z))->getOffset($now); $zrows[$z] = $o; }
$zones = $zrows;
$modDesc = [
    'tenders' => t('المنافسات الحكومية، ترسيات العقود، ومركز المؤشرات.'),
    'crm' => t('العملاء والصفقات، الشركات المستهدفة، الموردون، النماذج، وتقارير المبيعات. إيقافه يوقف المتابعة التلقائية للعملاء.') . ' ' . t('النماذج العامة وروابط الاستقبال تبقى تستقبل العملاء حتى لا يضيع أحد.'),
    'competitors' => t('متابعة المنافسين ورصد تغيّراتهم.'),
    'studio' => t('خطة المحتوى، مخزون المحتوى، والمصمم.'),
    'publishing' => t('إنشاء المنشورات، الجدولة، التقويم، والموافقات.'),
    'inbox' => t('رسائل وتعليقات حسابات التواصل.'),
    'automations' => t('الردود التلقائية على الرسائل والتعليقات.'),
    'whatsapp' => t('حملات واتساب، القوالب، وجهات الاتصال.'),
    'analytics' => t('التحليلات، التقارير، والأهداف.'),
    'ads' => t('الحملات الإعلانية وجمهورها وعملاؤها المحتملون.'),
    'gmb' => t('مراجعات وصور ومواقع Google Business.'),
    'phone' => t('أرقام الهاتف، المكالمات، والرسائل النصية.'),
    'knowledge' => t('ما يعرفه الذكاء الاصطناعي عن شركتك. تعتمد عليه الردود والمحتوى في بقية الأقسام.'),
    'media' => t('مكتبة الصور والفيديو. يعتمد عليها إنشاء المنشورات والمصمم.'),
];

$old = (array)($_SESSION['st_old'] ?? []); $old = $_SERVER['REQUEST_METHOD'] === 'GET' && ($old[0] ?? 0) === $wid ? (array)$old[1] : [];
if ($old && empty($_SERVER['HTTP_X_FX'])) unset($_SESSION['st_old']);
render(t('الإعدادات العامة'), 'settings', function () use ($old, $w, $zones, $cs, $czones, $zoneOf, $stHash, $stLang, $modDesc, $tzBad, $tzStored) {
    $cur = site_timezone();
    if (!isset($zones[$cur])) $zones[$cur] = (new DateTimeZone($cur))->getOffset(new DateTime('now', new DateTimeZone('UTC')));
    uksort($zones, function ($a, $b) use ($zones) { return $zones[$a] <=> $zones[$b] ?: strcmp($a, $b); });
    $zName = function (string $z) use ($cs, $czones, $zoneOf) { $zk = $zoneOf[$z] ?? ''; if ($zk !== '' && count($czones[$zk]) === 1) return (string)$cs[$zk][lang() === 'ar' ? 'ar' : 'en']; if (!class_exists('IntlTimeZone')) return ''; try { $n = (string)IntlTimeZone::createTimeZone($z)->getDisplayName(false, IntlTimeZone::DISPLAY_GENERIC_LOCATION, lang() === 'ar' ? 'ar' : 'en'); return $n !== '' && stripos($n, 'GMT') === false ? $n : ''; } catch (Throwable $e) { return ''; } };
    $others = []; foreach (user_workspaces() as $ow) if ((int)$ow['id'] !== (int)$w['id']) $others[] = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$ow['name'])));
    $cur_c0 = ws_country();
    $logo = function_exists('kb_logo') && can('posts.view') ? kb_logo((int)$w['id']) : null; // ملف الشعار يُخدَم من مكتبة الوسائط (posts.view)
    $kbOk = module_enabled('knowledge') && can('ai.use');
    $offLbl = function (int $o) { return 'UTC' . ($o < 0 ? '-' : '+') . sprintf('%02d:%02d', intdiv(abs($o), 3600), intdiv(abs($o) % 3600, 60)); };
    ?>
    <div class="stx-wrap"><nav class="stx-nav" id="stx-nav">
      <a href="#stx-id" class="on"><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('هوية الشركة')) ?></a>
      <a href="#stx-geo"><?= ui_icon('globe', 'w-4 h-4') ?><?= e(t('الدولة والتوقيت')) ?></a>
      <a href="#stx-mod"><?= ui_icon('grid', 'w-4 h-4') ?><?= e(t('الأقسام')) ?></a>
      <a href="#stx-pull"><?= ui_icon('mail', 'w-4 h-4') ?><?= e(t('الربط بالسحب')) ?></a>
      <?php if (is_ws_owner()): ?><?php if (!(defined('DEMO_MODE') && DEMO_MODE)): ?><a href="#stx-tfa"><?= ui_icon('lock', 'w-4 h-4') ?><?= e(t('التحقق بخطوتين')) ?></a><?php endif; ?><a href="#stx-xl"><?= ui_icon('link', 'w-4 h-4') ?><?= e(t('الدخول من نظام آخر')) ?></a><a href="#stx-own"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('إدارة الشركة')) ?></a><?php endif; ?>
    </nav>
    <form method="post" id="st-form" data-fx-reload class="stx-main space-y-5 pb-24">
      <?= csrf_field() ?>
      <input type="hidden" name="base" value="<?= e($stHash) ?>"><input type="hidden" name="country_clear" value=""><input type="hidden" name="dirty" value="">
      <section class="card p-6 stx-sec" id="stx-id">
        <h2 class="font-bold text-ink-900 mb-1"><?= e(t('هوية الشركة')) ?></h2>
        <p class="text-xs text-ink-500 mb-4"><?= e(t('يظهر الاسم للفريق في القائمة وفي التقارير.')) ?></p>
        <div class="flex items-center gap-4">
          <span id="st-av" class="w-14 h-14 rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-white text-xl font-bold flex items-center justify-center shrink-0 overflow-hidden"><?php if ($logo): ?><img src="index.php?p=media&amp;file=<?= (int)$logo['id'] ?>" alt="<?= e(t('شعار الشركة')) ?>" class="w-full h-full object-contain bg-white"><?php else: ?><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?><?php endif; ?></span>
          <label class="block flex-1"><span class="label"><?= e(t('اسم الشركة')) ?></span>
            <input name="ws_name" value="<?= e($w['name']) ?>" required maxlength="120" class="input"><span id="st-dup" role="status" class="text-xs text-amber-700" hidden><?= e(t('لديك شركة أخرى بالاسم نفسه.')) ?></span></label>
        </div>
        <p class="text-xs text-ink-500 mt-2"><?= e($logo ? t('الشعار مأخوذ من قاعدة المعرفة.') : t('لا شعار بعد؛ يظهر الحرف الأول من الاسم.')) ?><?php if ($kbOk): ?> <a class="link" href="<?= e(url('knowledge')) ?>#company"><?= e($logo ? t('تغيير الشعار') : t('أضف شعار الشركة')) ?></a><?php endif; ?></p>
        <label class="block mt-4 max-w-sm"><span class="label"><?= e(t('لغة الشركة الافتراضية')) ?></span>
          <select name="ws_lang" class="input">
            <?php if ($stLang === ''): ?><option value="" selected><?= e(t('لم تُحدد (تُؤخذ من أول استخدام)')) ?></option><?php endif; ?>
            <option value="ar" <?= $stLang === 'ar' ? 'selected' : '' ?>>العربية</option><option value="en" <?= $stLang === 'en' ? 'selected' : '' ?>>English</option>
          </select>
          <span class="text-xs text-ink-400"><?= e(t('تُستخدم في النماذج العامة والمهام التلقائية. تبديل لغة واجهتك لا يغيّرها.')) ?></span></label>
      </section>
      <section class="card p-6 stx-sec" id="stx-geo">
        <h2 class="font-bold text-ink-900 mb-1"><?= e(t('الدولة والتوقيت')) ?></h2><p class="text-xs text-ink-500 mb-4"><?= e(t('تُبنى عليها العملة وصيغة الأرقام والإجازات ولهجة الذكاء الاصطناعي ومواعيد الجدولة.')) ?></p>
      <?php $cur_c = ws_country(); ?>
      <div id="cty" class="space-y-3">
        <div class="flex items-end justify-between gap-3">
          <div><span class="label" id="cty-lbl"><?= e(t('دولة الشركة')) ?></span></div>
          <span id="cty-unset" class="shrink-0 rounded-full bg-amber-100 text-amber-800 text-[11px] px-2 py-0.5" <?= ws_country_set() ? 'hidden' : '' ?>><?= e(t('لم تُحدد بعد')) ?></span>
          <button type="button" id="cty-clear" class="text-xs link shrink-0" <?= ws_country_set() ? '' : 'hidden' ?>><?= e(t('إزالة التحديد')) ?></button>
        </div>
        <input type="hidden" name="country" value="<?= e(ws_country_set() ? $cur_c : '') ?>">
        <noscript><input type="hidden" name="country_clear" value="1"><select name="country" class="input" aria-label="<?= e(t('دولة الشركة')) ?>"><option value=""><?= e(t('لم تُحدد بعد')) ?></option><?php foreach ($cs as $nk => $nc): ?><option value="<?= e($nk) ?>" <?= ws_country_set() && $nk === $cur_c ? 'selected' : '' ?>><?= e(lang() === 'ar' ? $nc['ar'] : $nc['en']) ?></option><?php endforeach; ?></select><style>#cty-dd,#cty-prev{display:none}</style></noscript>
        <?php $curRow = $cs[$cur_c] ?? null; $nm = function ($c) { return lang() === 'ar' ? $c['ar'] : $c['en']; }; ?>
        <div class="relative" id="cty-dd">
          <button type="button" id="cty-btn" class="input !mt-0 flex items-center gap-3 text-start" aria-labelledby="cty-lbl cty-bname" aria-haspopup="listbox" aria-controls="cty-pop" aria-expanded="false">
            <span id="cty-bflag" class="text-xl leading-none"><?= $curRow && ws_country_set() ? $curRow['flag'] : '' ?><?= $curRow && ws_country_set() ? '' : ui_icon('globe', 'w-5 h-5') ?></span>
            <span id="cty-bname" class="flex-1 truncate font-medium text-ink-900"><?= e($curRow && ws_country_set() ? $nm($curRow) : t('اختر الدولة')) ?></span>
            <span id="cty-bcur" class="text-xs text-ink-400" dir="ltr"><?= e($curRow && ws_country_set() ? $curRow['cur'] : '') ?></span>
            <svg class="w-4 h-4 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 9l-7 7-7-7"/></svg>
          </button>
          <div id="cty-pop" class="absolute inset-x-0 top-full mt-2 z-40 rounded-2xl border border-ink-200 bg-white shadow-xl p-2" style="display:none">
            <input type="search" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="cty-list" id="cty-q" class="input !mt-0 mb-2 text-sm" aria-label="<?= e(t('ابحث عن دولة')) ?>" placeholder="<?= e(t('ابحث عن دولة بالعربي أو الإنجليزي أو الكود…')) ?>" autocomplete="off">
            <div id="cty-list" tabindex="-1" class="max-h-80 overflow-y-auto" role="listbox" aria-labelledby="cty-lbl">
              <div id="cty-items"></div>
              <p id="cty-none" role="status" class="p-4 text-center text-sm text-ink-500" style="display:none"><?= e(t('لا توجد دولة بهذا الاسم.')) ?></p>
            </div>
          </div>
        </div>
        <div id="cty-prev" class="rounded-2xl bg-brand-50 border border-brand-100 p-4 text-sm"></div>
      </div>
      <?= js_shared('CTY', array_map(function ($c) { return ['code' => $c['cur'], 'rg' => $c['region'], 'dial' => $c['dial'], 'q' => mb_strtolower($c['ar'] . ' ' . $c['en'] . ' ' . $c['cur'] . ' ' . $c['dial']), 'name' => lang() === 'ar' ? $c['ar'] : $c['en'], 'flag' => $c['flag'], 'tz' => $c['tz'], 'cur' => (lang() === 'ar' ? $c['cur_ar'] : $c['cur_en']) === $c['cur'] ? $c['cur'] : $c['cur'] . ' · ' . (lang() === 'ar' ? $c['cur_ar'] : $c['cur_en']), 'phone' => $c['area_en'] === '' ? $c['dial'] . ' …' : $c['phone'], 'city' => implode(lang() === 'ar' ? '، ' : ', ', array_filter(lang() === 'ar' ? [$c['city_ar'], $c['area_ar']] : [$c['city_en'], $c['area_en']])), 'pay' => lang() === 'ar' ? $c['pay_ar'] : $c['pay_en'], 'wk' => $c['weekend'], 'dia' => lang() === 'ar' ? $c['dialect_ar'] : $c['dialect_en']]; }, $cs)) ?>
      <script<?= csp_nz() ?>>
      (function () {
        var C = window.CTY; // بيانات الدول ملف محفوظ في المتصفح
        var L = <?= json_encode(['cur' => t('العملة'), 'phone' => t('صيغة رقم الهاتف'), 'city' => t('مثال للمدينة'), 'pay' => t('طرق الدفع الشائعة'), 'wk' => t('الإجازة الأسبوعية'), 'dia' => t('اللهجة المحلية'), 'tz' => t('المنطقة الزمنية'), 'title' => t('كده هتبان الأمثلة'), 'tzSet' => t('غُيّرت المنطقة الزمنية إلى %s لتوافق الدولة.'), 'infer' => t('غير محددة: تُستنتج من المنطقة الزمنية'), 'pick' => t('اختر الدولة'), 'days' => ['sat' => t('السبت'), 'sun' => t('الأحد'), 'mon' => t('الاثنين'), 'tue' => t('الثلاثاء'), 'wed' => t('الأربعاء'), 'thu' => t('الخميس'), 'fri' => t('الجمعة')]], JSON_UNESCAPED_UNICODE) ?>;
        var RG = <?= json_encode(country_regions(), JSON_UNESCAPED_UNICODE) ?>, ZM = <?= json_encode(array_filter($czones, function ($l) { return count($l) > 1; })) ?>, DEF = <?= json_encode($cur_c) ?>, LG = <?= json_encode(lang()) ?>;
        var box = document.getElementById('cty'), hid = box.querySelector('[name=country]'), prev = document.getElementById('cty-prev'), items = document.getElementById('cty-items');
        var clr = document.querySelector('[name=country_clear]'), clrBtn = document.getElementById('cty-clear'), tzSel = function () { return document.querySelector('select[name=timezone]'); };
        var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
        // القائمة تُبنى في المتصفح من البيانات نفسها (صفحة أخف)، مرتبة أبجديًّا بحسب اللغة
        (function () { var h = ''; Object.keys(RG).forEach(function (rk) { var ks = Object.keys(C).filter(function (k) { return C[k].rg === rk; }); if (!ks.length) return;
          ks.sort(function (a, b) { return C[a].name.localeCompare(C[b].name, LG); });
          h += '<div class="cty-grp" role="group" aria-label="' + esc(RG[rk]) + '"><div class="cty-gh" aria-hidden="true">' + esc(RG[rk]) + '</div>' + ks.map(function (k) { var c = C[k]; return '<button type="button" role="option" tabindex="-1" id="cty-o-' + k + '" aria-selected="false" data-cc="' + k + '" data-q="' + esc(c.q + ' ' + k.toLowerCase()) + '" class="cty"><span class="text-lg leading-none">' + c.flag + '</span><span class="flex-1 truncate">' + esc(c.name) + '</span><span class="cty-d" dir="ltr">' + esc(c.dial) + ' · ' + esc(c.code) + '</span></button>'; }).join('') + '</div>'; });
          items.innerHTML = h; })();
        function infer() { var z = tzSel() ? tzSel().value : '', k = Object.keys(C).filter(function (x) { return C[x].tz === z; })[0]; return k || DEF; }
        function show(cc) {
          var set = !!hid.value; if (!cc) cc = infer(); var c = C[cc]; if (!c) return;
          var row = function (k, v, ltr) { return v ? '<div class="flex gap-3 py-1"><span class="w-32 shrink-0 text-ink-500 text-xs pt-0.5">' + L[k] + '</span><span class="text-ink-900"' + (ltr ? ' dir="ltr"' : '') + '>' + esc(v) + '</span></div>' : ''; };
          prev.innerHTML = '<div class="flex flex-wrap items-center gap-2 mb-2"><span class="text-2xl">' + c.flag + '</span><b class="text-ink-900">' + esc(c.name) + '</b><span class="text-xs ' + (set ? 'text-ink-500' : 'text-amber-700 font-semibold') + '">· ' + (set ? L.title : L.infer) + '</span></div>'
            + row('cur', c.cur) + row('phone', c.phone, true) + row('city', c.city) + row('pay', c.pay) + row('wk', c.wk.map(function (d) { return L.days[d]; }).join(' + ')) + row('dia', c.dia) + row('tz', tzSel() ? tzSel().value : c.tz, true);
        }
        function paintBtn() { var c = C[hid.value];
          document.getElementById('cty-bflag').innerHTML = c ? '' : uic('globe', 'w-5 h-5'); if (c) document.getElementById('cty-bflag').textContent = c.flag; document.getElementById('cty-bname').textContent = c ? c.name : L.pick; document.getElementById('cty-bcur').textContent = c ? c.code : '';
          box.querySelectorAll('.cty').forEach(function (x) { var on = x.dataset.cc === hid.value; x.classList.toggle('on', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); });
          clrBtn.hidden = !hid.value; var un = document.getElementById('cty-unset'); if (un) un.hidden = !!hid.value; show(hid.value); }
        window.stCountry = function (cc) { hid.value = cc || ''; clr.value = cc ? '' : '1'; paintBtn(); };
        var pop = document.getElementById('cty-pop'), btn = document.getElementById('cty-btn'), q = document.getElementById('cty-q'), list = document.getElementById('cty-list'), act = -1;
        var vis = function () { return [].filter.call(box.querySelectorAll('.cty'), function (b) { return b.style.display !== 'none'; }); };
        function openDD(on) {
          pop.style.display = on ? '' : 'none'; btn.setAttribute('aria-expanded', on);
          if (on) { var r = btn.getBoundingClientRect(), room = innerHeight - r.bottom - 90, above = r.top - 150, up = room < 200 && above > room; // تفتح لأعلى عند ضيق المكان، فلا تتحرك الصفحة
            pop.style.top = up ? 'auto' : ''; pop.style.bottom = up ? '100%' : ''; pop.style.marginTop = up ? '0' : ''; pop.style.marginBottom = up ? '.5rem' : ''; if (up) room = above;
            list.style.maxHeight = Math.max(160, Math.min(320, room)) + 'px';
            q.value = ''; filt(); q.focus({ preventScroll: true }); var cur = box.querySelector('.cty[data-cc="' + hid.value + '"]'); if (cur) list.scrollTop = cur.offsetTop - list.clientHeight / 2; }
        }
        function hi(i) { var v = vis(); act = Math.max(0, Math.min(i, v.length - 1)); v.forEach(function (b, k) { b.classList.toggle('hi', k === act); }); if (v[act]) { v[act].scrollIntoView({ block: 'nearest' }); q.setAttribute('aria-activedescendant', v[act].id); } }
        function pick(b) {
          var cc = b.dataset.cc, c = C[cc]; hid.value = cc; clr.value = '';
          var tz = tzSel(), mine = ZM[cc] || [c.tz];
          // المنطقة التي اخترتها تبقى إن كانت من مناطق الدولة الجديدة
          if (tz && c.tz && mine.indexOf(tz.value) < 0) { if (![].some.call(tz.options, function (o) { return o.value === c.tz; })) tz.add(new Option(c.tz, c.tz)); tz.value = c.tz; tz.dispatchEvent(new Event('change', { bubbles: true })); tz.classList.add('ring-4', 'ring-brand-500/20'); setTimeout(function () { tz.classList.remove('ring-4', 'ring-brand-500/20'); }, 1200); if (window.fxToast) fxToast(L.tzSet.replace('%s', c.tz), 'info'); }
          paintBtn(); openDD(false); btn.focus();
          hid.dispatchEvent(new Event('change', { bubbles: true }));
        }
        function filt() {
          var s = q.value.trim().toLowerCase(), n = 0; act = -1; q.removeAttribute('aria-activedescendant');
          box.querySelectorAll('.cty').forEach(function (b) { var ok = !s || b.dataset.q.indexOf(s) > -1; b.style.display = ok ? '' : 'none'; b.classList.remove('hi'); if (ok) n++; });
          box.querySelectorAll('.cty-grp').forEach(function (g) { g.style.display = [].some.call(g.querySelectorAll('.cty'), function (b) { return b.style.display !== 'none'; }) ? '' : 'none'; });
          document.getElementById('cty-none').style.display = n ? 'none' : '';
          if (s && n) hi(0);
        }
        btn.addEventListener('click', function (e) { e.stopPropagation(); openDD(pop.style.display === 'none'); });
        box.addEventListener('click', function (e) { var b = e.target.closest('.cty'); if (b) pick(b); });
        clrBtn.addEventListener('click', function () { window.stCountry(''); hid.dispatchEvent(new Event('change', { bubbles: true })); });
        q.addEventListener('input', filt);
        q.addEventListener('keydown', function (e) {
          if (e.key === 'ArrowDown') { e.preventDefault(); hi(act + 1); }
          else if (e.key === 'ArrowUp') { e.preventDefault(); hi(act - 1); }
          else if (e.key === 'Enter') { e.preventDefault(); var v = vis()[act < 0 ? 0 : act]; if (v) pick(v); }
          else if (e.key === 'Escape') { openDD(false); btn.focus(); }
        });
        btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown' || (e.key.length === 1 && /\S/.test(e.key))) { openDD(true); if (e.key.length === 1) { q.value = e.key; filt(); } e.preventDefault(); } });
        document.addEventListener('click', function (e) { if (!document.getElementById('cty-dd').contains(e.target)) openDD(false); });
        document.getElementById('cty-dd').addEventListener('focusout', function (e) { if (e.relatedTarget && !this.contains(e.relatedTarget)) openDD(false); }); // الخروج بـTab يغلق القائمة
        var boot = function () { var tz = tzSel(); if (tz) tz.addEventListener('change', function () { show(hid.value); }); paintBtn(); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else setTimeout(boot, 0);
      })();
      </script>
      <div class="grid sm:grid-cols-[minmax(0,1fr)_auto] gap-4 items-end mt-5 pt-5 border-t border-ink-100">
        <div class="block"><label class="label" for="st-tz"><?= e(t('المنطقة الزمنية')) ?></label>
          <span class="tzq"><input type="search" id="tz-q" class="input" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="tz-list" aria-label="<?= e(t('ابحث عن منطقة زمنية')) ?>" placeholder="<?= e(t('ابحث باسم المدينة أو الدولة أو الفارق، مثل ‎+3')) ?>"><span id="tz-list" role="listbox" aria-label="<?= e(t('نتائج البحث')) ?>" hidden></span></span>
          <select name="timezone" id="st-tz" class="input">
            <?php if ($tzBad): ?><option value="<?= e($tzStored) ?>" data-eff="<?= e($cur) ?>" selected><?= e(t('%s (غير معتمدة، والمستخدم فعليًّا %s)', $tzStored, $cur)) ?></option><?php endif; ?>
            <?php $zg = []; foreach ($zones as $z => $zo) { $zc = $cs[$zoneOf[$z] ?? ''] ?? null; $zn = $zName($z);
              $zl[$z] = '(' . $offLbl($zo) . ') ' . ($zn !== '' ? $zn . ' · ' . $z : $z . ($zc ? ' · ' . (lang() === 'ar' ? $zc['ar'] : $zc['en']) : ''));
              $zg[] = [$z, $zl[$z], $zc ? $zc['ar'] . ' ' . $zc['en'] . ' ' . ($zc['city_ar'] ?? '') : '', $zoneOf[$z] ?? '', in_array($zc['region'] ?? '', ['gulf', 'nile', 'levant', 'maghreb', 'arab'], true) ? 1 : 0]; } ?>
            <?php if (!$tzBad): ?><option value="<?= e($cur) ?>" selected><?= e($zl[$cur]) ?></option><?php endif; ?>
          </select>
          <?= js_shared('TZL', ['l' => $zg]) /* القائمة في ملف محفوظ مشترك بين الشركات */ ?>
          <script<?= csp_nz() ?>>(function () {
            var s = document.getElementById('st-tz'), me = <?= json_encode($tzBad ? '' : $cur) ?>, cc = <?= json_encode($cur_c0) ?>, G = <?= json_encode([t('توقيت دولتك'), t('الدول العربية'), t('بقية العالم')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, g = [[], [], []];
            if (!window.TZL) return; TZL.l.forEach(function (z) { g[z[3] && z[3] === cc ? 0 : (z[4] ? 1 : 2)].push(z); });
            if (me) s.remove(s.options.length - 1); // يعود في مكانه من القائمة
            g.forEach(function (l, i) { if (!l.length) return; var o = document.createElement('optgroup'); o.label = G[i]; l.forEach(function (z) { var x = new Option(z[1], z[0], z[0] === me, z[0] === me); x.dataset.k = z[2]; o.appendChild(x); }); s.appendChild(o); });
          })();</script>
          <span class="text-xs text-ink-400"><?= e(t('تظهر مواعيد الجدولة والتواريخ بهذا التوقيت. بعد تغييرها راجع مواعيد المنشورات المجدولة.')) ?></span><?php if ($tzBad): ?><span class="block text-xs text-amber-700 mt-1"><?= e(t('المنطقة المحفوظة لا تعتمدها المنصة. اختر منطقة من القائمة ثم احفظ.')) ?></span><?php endif; ?></div>
        <div class="rounded-2xl bg-ink-900 text-white px-5 py-3 text-center min-w-[10rem]">
          <div class="text-[11px] opacity-70"><?= e(t('الساعة الآن لديكم')) ?></div>
          <div id="st-clock" class="text-2xl font-bold tabular-nums" dir="ltr">--:--</div>
          <div id="st-date" class="text-[11px] opacity-70"></div>
        </div>
      </div>
      <script<?= csp_nz() ?>>
      (function () { // البحث لا يمس القائمة نفسها: لا تتغير المنطقة إلا باختيار نتيجة
        var q = document.getElementById('tz-q'), box = document.getElementById('tz-list'), s = document.querySelector('select[name=timezone]'), at = -1, NONE = <?= json_encode(t('لا توجد منطقة بهذا الاسم.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        if (!q || !s) return;
        var nz = function (x) { return x.toLowerCase().replace(/[\u064b-\u0652\u0640\u200e\u200f]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/_/g, ' ').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).trim(); };
        var all = [].map.call(s.querySelectorAll('optgroup option'), function (o) { return { v: o.value, t: o.textContent.trim(), k: nz(o.textContent + ' ' + (o.dataset.k || '')), off: (o.textContent.match(/UTC([+-])0?(\d+):(\d\d)/) || []) }; });
        function close() { box.hidden = true; at = -1; q.setAttribute('aria-expanded', 'false'); q.removeAttribute('aria-activedescendant'); }
        function pick(v) { s.value = v; s.dispatchEvent(new Event('change', { bubbles: true })); s.dispatchEvent(new Event('input', { bubbles: true })); q.value = ''; close(); s.focus(); }
        function mark(i) { var b = box.querySelectorAll('button'); if (!b.length) return; at = (i + b.length) % b.length; [].forEach.call(b, function (x, j) { x.setAttribute('aria-selected', j === at ? 'true' : 'false'); }); b[at].scrollIntoView({ block: 'nearest' }); q.setAttribute('aria-activedescendant', b[at].id); }
        function draw() {
          var w = nz(q.value); if (!w) return close();
          var m = w.match(/^(?:utc|gmt)?\s*([+-])\s*0?(\d{1,2})(?::(\d\d))?$/), ws = w.split(/\s+/);
          var r = all.filter(function (o) { return m ? o.off[1] === m[1] && +o.off[2] === +m[2] && (m[3] ? o.off[3] === m[3] : true) : ws.every(function (x) { return o.k.indexOf(x) > -1; }); }).slice(0, 30);
          box.textContent = '';
          r.forEach(function (o, i) { var b = document.createElement('button'); b.type = 'button'; b.id = 'tz-o' + i; b.tabIndex = -1; b.setAttribute('role', 'option'); b.setAttribute('aria-selected', 'false'); b.textContent = o.t; b.onmousedown = function (e) { e.preventDefault(); }; b.onclick = function (e) { e.preventDefault(); pick(o.v); }; box.appendChild(b); });
          if (!r.length) { var p = document.createElement('p'); p.textContent = NONE; box.appendChild(p); }
          box.hidden = false; at = -1; q.setAttribute('aria-expanded', 'true');
        }
        q.addEventListener('input', function (e) { e.stopPropagation(); draw(); }); q.addEventListener('change', function (e) { e.stopPropagation(); }); // نص البحث ليس تغييرًا في الإعدادات
        q.addEventListener('focus', draw); q.addEventListener('blur', function () { setTimeout(function () { if (document.activeElement !== q) close(); }, 120); });
        q.addEventListener('keydown', function (e) {
          if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(at + (e.key === 'ArrowDown' ? 1 : (at < 0 ? 0 : -1))); }
          else if (e.key === 'Enter') { e.preventDefault(); var b = box.querySelectorAll('button'); if (!box.hidden && b.length) b[at < 0 ? 0 : at].click(); }
          else if (e.key === 'Escape') { if (!box.hidden) { e.preventDefault(); e.stopPropagation(); } close(); }
        });
      })();
      </script>
      </section>
      <section class="card p-6 stx-sec" id="stx-mod">
        <div class="flex flex-wrap items-center gap-2 mb-1"><h2 class="font-bold text-ink-900 me-auto"><?= e(t('الأقسام')) ?></h2>
          <span id="st-mn" class="text-xs text-ink-500"></span>
          <button type="button" id="st-all" class="text-xs link st-sm"><?= e(t('تفعيل الكل')) ?></button></div>
        <p class="text-xs text-ink-500 mb-4"><?= e(t('أوقف الأقسام التي لا تستخدمها هذه الشركة لتبقى القائمة أبسط للفريق، ولن تُحذف أي بيانات.')) ?> <?= e(t('القسم المتوقف تختفي صفحاته وتتوقف مهامه التلقائية، ولا يستطيع المساعد الذكي استخدامه.')) ?></p>
        <div class="grid sm:grid-cols-2 gap-2">
          <?php foreach (module_catalog() as $mk => $ml): ?>
            <label class="st-mod flex items-start gap-3 rounded-xl border border-ink-200 px-3 py-3 cursor-pointer hover:bg-ink-50 has-[:checked]:border-brand-200 has-[:checked]:bg-brand-50/40 transition">
              <input type="hidden" name="mods_seen[]" value="<?= e($mk) ?>"><input type="checkbox" name="modules[]" value="<?= e($mk) ?>" data-nm="<?= e($ml) ?>" <?= module_enabled($mk) ? 'checked' : '' ?> class="peer sr-only">
              <span class="relative w-10 h-6 shrink-0 rounded-full bg-ink-200 peer-checked:bg-brand-600 transition-colors after:content-[''] after:absolute after:top-1 after:start-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:start-5"></span>
              <span class="flex-1 min-w-0"><span class="block text-sm font-medium text-ink-800"><?= e($ml) ?></span><?php if (!empty($modDesc[$mk])): ?><span class="block text-xs text-ink-500 mt-0.5"><?= e($modDesc[$mk]) ?></span><?php endif; ?></span>
              <span class="text-[11px] text-ink-400 peer-checked:hidden"><?= e(t('متوقف')) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </section>
      <?php if (is_ws_owner()): ?><section class="card p-6 stx-sec" id="stx-own">
        <h2 class="font-bold text-ink-900 mb-1"><?= e(t('إدارة الشركة')) ?></h2>
        <p class="text-xs text-ink-500 mb-4"><?= e(t('إجراءات للمالك فقط، وكل منها يطلب تأكيدًا في صفحته.')) ?></p>
        <div class="grid sm:grid-cols-2 gap-2">
          <a href="<?= e(url('team')) ?>#transfer" class="st-own"><b><?= e(t('نقل ملكية الشركة')) ?></b><span><?= e(t('اجعل عضوًا آخر مالكًا للشركة من صفحة الفريق.')) ?></span></a>
          <a href="<?= e(url('workspaces')) ?>" class="st-own st-own-d"><b><?= e(t('حذف الشركة')) ?></b><span><?= e(t('تُغلق الشركة ويفقد كل الفريق الوصول إليها، وتبقى بياناتها محفوظة لدى المنصة. تُنفَّذ من صفحة الشركات.')) ?></span></a>
        </div>
      </section><?php endif; ?>
      <div id="st-bar" class="fixed bottom-5 inset-x-0 z-50 flex justify-center pointer-events-none transition-all" style="opacity:0;transform:translateY(1rem);visibility:hidden">
        <div class="pointer-events-auto flex items-center gap-3 rounded-full bg-ink-900 text-white shadow-2xl ps-5 pe-2 py-2 text-sm">
          <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span><span><?= e(t('توجد تعديلات غير محفوظة')) ?></span>
          <button type="button" id="st-undo" class="rounded-full bg-white/10 hover:bg-white/20 px-3 py-1"><?= e(t('تراجع')) ?></button>
          <button class="rounded-full bg-brand-500 hover:bg-brand-400 px-4 py-1 font-medium"><?= e(t('حفظ')) ?></button>
        </div>
      </div>
      <noscript><button class="btn-primary"><?= e(t('حفظ')) ?></button></noscript>
    </form>
    <?php $po = mpl_on((int)ws('id')); ?><section class="card p-6 stx-sec stx-xl" id="stx-pull"><form method="post" class="flex flex-wrap items-center gap-4"><?= csrf_field() ?><input type="hidden" name="action" value="mail_pull"><input type="hidden" name="on" value="<?= $po ? '0' : '1' ?>">
      <div class="flex-1 min-w-[240px]"><h2 class="font-bold text-ink-900 mb-1"><?= e(t('الربط بالسحب')) ?> <span class="text-xs font-medium <?= $po ? 'text-brand-700' : 'text-ink-500' ?>">(<?= e($po ? t('مفعّل') : t('متوقف')) ?>)</span></h2><p class="text-xs text-ink-600 leading-6"><?= e(t('زر في صفحة البريد يجمع أشخاص الموردين والشركات المستهدفة من الرسائل، ثم يعرضهم للمراجعة قبل الإضافة. لا يقرأ أحد بريد زميله.')) ?><?php if (can('team.manage')): ?> <a class="link" href="<?= e(url('team')) ?>"><?= e(t('حدّد من يستخدمه من أدوار الفريق')) ?></a><?php endif; ?></p></div>
      <button class="<?= $po ? 'btn-ghost' : 'btn-primary' ?>"><?= e($po ? t('إيقاف') : t('تفعيل')) ?></button></form></section>
    <?php if (is_ws_owner() && !(defined('DEMO_MODE') && DEMO_MODE)): $tw = tfa_ws((int)ws('id')); $tmiss = tfa_missing((int)ws('id')); $tall = count(ws_members((int)ws('id'))); ?>
    <section class="card p-6 stx-sec stx-xl" id="stx-tfa"><form method="post" class="space-y-3" data-confirm="<?= e($tw ? t('إيقاف إلزام الفريق بالتحقق بخطوتين؟') : t('إلزام كل الفريق بالتحقق بخطوتين؟ بعد المهلة لا تُفتح الشركة لمن لم يفعّله.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="tfa_ws"><input type="hidden" name="on" value="<?= $tw ? '0' : '1' ?>">
      <div><h2 class="font-bold text-ink-900 mb-1"><?= e(t('إلزام الفريق بالتحقق بخطوتين')) ?> <span class="text-xs font-medium <?= $tw ? 'text-brand-700' : 'text-ink-500' ?>">(<?= e($tw ? t('مفعّل') : t('متوقف')) ?>)</span></h2>
        <p class="text-xs text-ink-600 leading-6"><?= e($tw ? (time() >= (int)$tw['until'] ? t('انتهت المهلة. لا تُفتح الشركة إلا لمن فعّل التحقق بخطوتين.') : t('تنتهي المهلة في %s، وبعدها لا تُفتح الشركة لمن لم يفعّله.', "\u{2066}" . fmt_date(gmdate('Y-m-d H:i:s', (int)$tw['until']) . 'Z', 'd/m/Y h:i A') . "\u{2069}")) : t('يدخل كل عضو بكلمة المرور ورمز من هاتفه معًا، فلا تكفي كلمة مرور مسروقة للوصول إلى رسائل عملائك.')) ?></p></div>
      <p class="text-sm text-ink-700"><?= e(t('فعّله من الفريق: %s من %s', $tall - count($tmiss), $tall)) ?></p>
      <?php if ($tmiss): ?><p class="text-xs text-ink-600 leading-6"><?= e(t('لم يفعّله بعد:')) ?> <?php foreach (array_slice($tmiss, 0, 12) as $tn): ?><bdi class="inline-block rounded-full bg-ink-100 text-ink-700 px-2.5 py-0.5 me-1 mb-1"><?= e($tn) ?></bdi><?php endforeach; ?><?= count($tmiss) > 12 ? e(t('و%s غيرهم', count($tmiss) - 12)) : '' ?></p><?php endif; ?>
      <div class="flex flex-wrap items-end gap-3"><?php if (!$tw && tfa_both((int)current_user()['id'])): ?><label class="block"><span class="label"><?= e(t('المهلة قبل التطبيق')) ?></span><select name="days" class="input"><?php foreach (TFA_GRACE as $td): ?><option value="<?= $td ?>" <?= $td === 7 ? 'selected' : '' ?>><?= e($td <= 10 ? t('%s أيام', $td) : t('%s يومًا', $td)) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <?php if (!$tw && !tfa_both((int)current_user()['id'])): ?><a class="btn-primary" href="<?= e(url('account')) ?>#acx-2fa"><?= e(t('فعّله في حسابك أولًا')) ?></a><?php else: ?><button class="<?= $tw ? 'btn-ghost' : 'btn-primary' ?>"><?= e($tw ? t('إيقاف الإلزام') : t('إلزام الفريق')) ?></button><?php endif; ?></div></form></section><?php endif; ?>
    <?php if (is_ws_owner()) require __DIR__ . '/../views/xl_settings.php'; ?>
    </div>
    <script<?= csp_nz() ?>>
    (function () {
      var nav = document.getElementById('stx-nav'), L = [].slice.call(nav.querySelectorAll('a'));
      L.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); var t = document.querySelector(a.getAttribute('href')); t && window.scrollTo({ top: t.getBoundingClientRect().top + scrollY - 90, behavior: 'smooth' }); history.replaceState(null, '', a.getAttribute('href')); }); });
      var io = new IntersectionObserver(function (es) { es.forEach(function (x) { if (x.isIntersecting) L.forEach(function (a) { a.classList.toggle('on', a.getAttribute('href') === '#' + x.target.id); }); }); }, { rootMargin: '-30% 0px -60% 0px' });
      document.querySelectorAll('.stx-sec').forEach(function (s) { io.observe(s); });
    })();
    </script>
    <script<?= csp_nz() ?>>
    (function () {
      var f = document.getElementById('st-form'), bar = document.getElementById('st-bar'), init = new FormData(f), sending = false, pass = false, c0 = f.querySelector('[name=country]').value, tz0 = f.querySelector('select[name=timezone]').value;
      var ASK = <?= json_encode(['off' => t('سيتوقف: %s. تختفي صفحاته من القائمة وتتوقف مهامه التلقائية، ولا تُحذف أي بيانات.'), 'on' => t('ستُفعَّل: %s. تظهر صفحاتها للفريق وتعمل مهامها التلقائية.'), 'tz' => t('ستصبح المنطقة الزمنية %s. تُعرض المواعيد بها، فراجع مواعيد المنشورات المجدولة بعد الحفظ.'), 'go' => t('هل تريد الحفظ؟')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var ser = function (fd) { var a = []; fd.forEach(function (v, k) { if (k !== '_csrf' && k !== 'country_clear' && k !== 'base' && k !== 'dirty') a.push(k + '=' + v); }); return a.sort().join('&'); };
      var base = ser(init), mn = document.getElementById('st-mn'), mods = f.querySelectorAll('input[name="modules[]"]');
      var OTH = <?= json_encode($others, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, sent = '', sw = 0, LIST = <?= json_encode(lang() === 'ar' ? '، ' : ', ', JSON_UNESCAPED_UNICODE) ?>, LBL = <?= json_encode(t('%s من %s مفعّلة'), JSON_UNESCAPED_UNICODE) ?>, LEAVE = <?= json_encode(t('توجد تعديلات غير محفوظة. هل تريد الخروج؟'), JSON_UNESCAPED_UNICODE) ?>;
      function dirty() { return ser(new FormData(f)) !== base; }
      function paint() {
        var d = dirty(); bar.style.opacity = d ? '1' : '0'; bar.style.transform = d ? 'none' : 'translateY(1rem)'; bar.style.pointerEvents = d ? '' : 'none'; bar.style.visibility = d ? 'visible' : 'hidden';
        var on = [].filter.call(mods, function (i) { return i.checked; }).length; mn.textContent = LBL.replace('%s', on).replace('%s', mods.length);
        var n = f.querySelector('[name=ws_name]').value.trim(); var av = document.getElementById('st-av'); if (!av.querySelector('img')) av.textContent = (Array.from(n)[0] || '?').toUpperCase(); document.getElementById('st-dup').hidden = OTH.indexOf(n.replace(/\s+/g, ' ').toLowerCase()) < 0;
      }
      f.addEventListener('input', paint); f.addEventListener('change', paint); f.addEventListener('click', function () { setTimeout(function () { paint(); tick(); }, 0); });
      document.getElementById('st-all').onclick = function () { mods.forEach(function (i) { i.checked = true; }); paint(); };
      document.getElementById('st-undo').onclick = function () { f.reset(); f.querySelector('select[name=timezone]').value = tz0; window.stCountry(c0); f.querySelector('[name=country_clear]').value = ''; paint(); tick(); };
      f.addEventListener('submit', function (e) {
        var offs = [].filter.call(mods, function (i) { return i.defaultChecked && !i.checked; }).map(function (i) { return i.dataset.nm; });
        var ons = [].filter.call(mods, function (i) { return !i.defaultChecked && i.checked; }).map(function (i) { return i.dataset.nm; }), tzn = f.querySelector('select[name=timezone]').value, ask = [];
        if (offs.length) ask.push(ASK.off.replace('%s', function () { return offs.join(LIST); }));
        if (ons.length > 1) ask.push(ASK.on.replace('%s', function () { return ons.join(LIST); }));
        if (tzn !== tz0) ask.push(ASK.tz.replace('%s', function () { return tzn; }));
        if (ask.length && !pass && window.fxAsk) { e.preventDefault(); e.stopImmediatePropagation(); fxAsk(ask.concat(ASK.go).join(' '), { danger: !!offs.length, ok: <?= json_encode(t('حفظ'), JSON_UNESCAPED_UNICODE) ?> }).then(function (ok) { if (!ok) return; pass = true; f.requestSubmit ? f.requestSubmit() : f.submit(); }); return; }
        var F = { ws_name: 'ws_name', timezone: 'timezone', country: 'country', ws_lang: 'ws_lang', modules: 'modules[]' }, nw = new FormData(f); f.elements.dirty.value = Object.keys(F).filter(function (k) { return nw.getAll(F[k]).join() !== init.getAll(F[k]).join(); }).join(',');
        pass = false; sent = ser(new FormData(f)); sending = true; clearTimeout(sw);
        // fx-forms يضع data-fx-busy طوال الطلب ويزيله عند انتهائه؛ النجاح يعيد تحميل الصفحة خلال نصف ثانية، وغير ذلك يعني أن الحفظ لم يتم
        if (window.MutationObserver && !f.__mo) { f.__mo = new MutationObserver(function () { clearTimeout(sw); if (!f.hasAttribute('data-fx-busy')) sw = setTimeout(function () { sending = false; }, 2000); }); f.__mo.observe(f, { attributes: true, attributeFilter: ['data-fx-busy'] }); }
      }, true); // لو الحفظ فشل والصفحة ماتنقلتش: التحذير يرجع
      window.addEventListener('beforeunload', function (e) { if (dirty() && !(sending && ser(new FormData(f)) === sent)) { e.preventDefault(); e.returnValue = LEAVE; return LEAVE; } });
      // ساعة حية بالمنطقة الزمنية المختارة
      var tz = f.querySelector('select[name=timezone]'), ck = document.getElementById('st-clock'), dt = document.getElementById('st-date');
      function tick() {
        try {
          var now = new Date(), o = { timeZone: tz.options[tz.selectedIndex].dataset.eff || tz.value };
          ck.textContent = now.toLocaleTimeString('en-GB', Object.assign({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }, o));
          dt.textContent = now.toLocaleDateString(<?= lang() === 'ar' ? "'ar-' + (f.querySelector('[name=country]').value || " . json_encode($cur_c0) . ") + '-u-ca-gregory-nu-latn'" : "'en-GB'" ?>, Object.assign({ weekday: 'long', day: 'numeric', month: 'long' }, o));
        } catch (e) { ck.textContent = '--:--'; dt.textContent = ''; }
      }
      tz.addEventListener('change', tick); setInterval(tick, 1000);
      // محاولة لم تُحفظ: تعود كتعديلات غير محفوظة فوق القيم الحالية
      var OLD = <?= json_encode($old ?: null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
      if (OLD) { if (OLD.ws_name != null) f.elements.ws_name.value = OLD.ws_name; if (OLD.ws_lang && f.querySelector('[name=ws_lang] option[value="' + (OLD.ws_lang === 'en' ? 'en' : 'ar') + '"]')) f.elements.ws_lang.value = OLD.ws_lang === 'en' ? 'en' : 'ar'; if (OLD.country != null) window.stCountry(OLD.country); if (OLD.timezone && [].some.call(tz.options, function (o) { return o.value === OLD.timezone; })) tz.value = OLD.timezone; if (OLD.modules) mods.forEach(function (i) { if (OLD.modules.seen.indexOf(i.value) > -1) i.checked = OLD.modules.on.indexOf(i.value) > -1; }); }
      tick(); paint();
    })();
    </script>
    <?php
});
