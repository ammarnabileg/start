<?php
/**
 * الإعلانات المدفوعة: حسابات الإعلانات، الحملات، الجماهير، وفورمات الـ Leads.
 * كل الدوال بتاخد Zernio $z وبتنادي $z->request مباشرة.
 * كل ما قد يصرف مالًا (تشغيل حملة، تعديل ميزانية، إنشاء حملة) يتطلب صلاحية ads.spend وتأكيدًا صريحًا.
 */

/* ---------- حماية المال: المبالغ، والملكية، ومنع التكرار ---------- */

/** عدد خانات الكسور التي تقبلها منصات الإعلانات لهذه العملة */
/** منازل المبلغ المرسل للمنصة. الدينار بمنزلتين أيضًا: Meta تقبله بجزء من مئة (معامل 100 لـBHD وJOD) */
function ads_cur_decimals(string $cur): int
{
    return in_array(strtoupper($cur), ['JPY', 'KRW', 'VND', 'CLP', 'PYG', 'ISK', 'UGX', 'XAF', 'XOF', 'IDR', 'COP', 'HUF', 'TWD', 'CRC'], true) ? 0 : 2;
}

/** حد أعلى يمنع خطأ الكتابة (أصفار زائدة)، لا سياسة إنفاق */
function ads_budget_cap(string $cur): float
{
    if (in_array(strtoupper($cur), ['KWD', 'BHD', 'OMR', 'JOD'], true)) return 300000.0; // الدينار أعلى قيمة، فالسقف أقل
    return in_array(strtoupper($cur), ['JPY', 'KRW', 'VND', 'CLP', 'PYG', 'UGX', 'XAF', 'XOF', 'IDR', 'COP', 'HUF', 'IQD', 'LBP', 'SYP', 'NGN', 'PKR', 'INR'], true) ? 100000000.0 : 1000000.0;
}

/** قراءة مبلغ كما يكتبه الناس: أرقام عربية، و1,000 تعني ألفًا، و12,5 تعني اثني عشر ونصفًا. يعيد null مع سبب واضح إن لم يصح */
function ads_amount($raw, string $cur = '', ?string &$err = null, float $min = 0.0): ?float
{
    $err = null; $v = is_scalar($raw) ? trim((string)$raw) : '';
    $v = strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.', '٬' => ',', '،' => ',']);
    $v = (string)preg_replace('/[\s\x{00A0}\x{200E}\x{200F}]+/u', '', $v);
    if ($v === '') { $err = t('اكتب المبلغ.'); return null; }
    // الفاصل الأخير هو العشري حين يجتمع الاثنان: 1,250.50 و1.250,50 مبلغ واحد. وأي تجميع آخر (12,5.0) يُرفض بدل أن يُخمَّن
    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) $v = str_replace(',', '', $v);
    elseif (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $v) || preg_match('/^\d{1,3}(\.\d{3}){2,}$/', $v)) $v = strtr($v, ['.' => '', ',' => '.']);
    elseif (preg_match('/^\d+,\d+$/', $v)) $v = str_replace(',', '.', $v);
    if (!preg_match('/^\d+(\.\d+)?$/', $v)) { $err = t('المبلغ غير صحيح. اكتب رقمًا مثل 50 أو 1,250.'); return null; }
    $q = pow(10, ads_cur_decimals($cur)); $n = floor((float)$v * $q + 1e-6) / $q; // إلى الأسفل دائمًا: لا يُرسل للمنصة أكثر مما كُتب
    if ($n <= 0) { $err = t('اكتب مبلغًا أكبر من صفر.'); return null; }
    if ($min > 0 && $n < $min) { $err = t('أقل مبلغ تقبله المنصة هو %s.', ads_money($min, $cur)); return null; }
    if ($n > ads_budget_cap($cur)) { $err = t('المبلغ أكبر من الحد المسموح به هنا (%s). راجع عدد الأصفار.', ads_money(ads_budget_cap($cur), $cur)); return null; }
    return $n;
}

/** رسالة خطأ مفهومة. النتيجة المجهولة (انقطاع أو خطأ خادم) تُذكر صراحة حتى لا يعيد المستخدم الإرسال فيتكرر الصرف */
function ads_err(Throwable $ex, bool $write = false): string
{
    if ((class_exists('AiException', false) && $ex instanceof AiException) || get_class($ex) === 'RuntimeException') return $ex->getMessage(); // رسائلنا نحن
    if (!$ex instanceof ZernioException) { error_log('ads: ' . $ex->getMessage()); return t('حدثت مشكلة غير متوقعة. حاول مرة أخرى.'); }
    $st = (int)($ex->status ?? 0);
    if ($write && ads_unknown($ex)) return t('انقطع الاتصال قبل أن تؤكد المنصة النتيجة. راجع الحملة قبل أن تكرر الطلب، فقد يكون نُفّذ.');
    if ($st === 401) return t('انتهت صلاحية الربط. أعد ربط الحساب من التكاملات.');
    if ($st === 429) return t('الطلبات كثيرة الآن. انتظر دقيقة ثم حاول.');
    // عند الإنشاء: «حدّث الصفحة» لا تفيد، والسبب الحقيقي في رد المنصة
    if ($st === 404 && $write) { $m = trim((string)$ex->getMessage()); error_log('ads write 404: ' . $m); return t('لم تجد المنصة عنصرًا يحتاجه هذا الطلب، مثل الحساب أو الحملة أو النموذج. ردّها: %s', mb_substr($m, 0, 300)); }
    if ($st === 404) return t('لم نجد هذا العنصر في المنصة. ربما حُذف. حدّث الصفحة.');
    if (!$write && $st >= 500) { error_log('ads read ' . $st . ': ' . $ex->getMessage()); return t('المنصة لا تستجيب الآن. حاول بعد قليل.'); }
    return $ex->getMessage();
}

/** كل رموز الدول المقبولة في الاستهداف */
function ads_iso(): array
{
    return explode(' ', 'AD AE AF AG AI AL AM AO AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BW BY BZ CA CD CF CG CH CI CK CL CM CN CO CR CU CV CW CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IM IN IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TG TH TJ TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW');
}

/** اسم الدولة بلغة الواجهة */
function ads_country_name(string $c): string
{
    $x = countries()[$c] ?? null; if ($x) return (string)($x[lang() === 'ar' ? 'ar' : 'en'] ?? $c);
    if (class_exists('Locale')) { $n = Locale::getDisplayRegion('-' . $c, lang() === 'ar' ? 'ar' : 'en'); if ($n !== '') return $n; }
    return $c;
}

/** هل انتهى الطلب دون أن نعرف إن كانت المنصة نفّذته؟ */
function ads_unknown(Throwable $ex): bool
{
    $st = $ex instanceof ZernioException ? (int)($ex->status ?? 0) : -1;
    return $st === 0 || ($st >= 500 && $st !== 501) || $st === 408; // 501: المنصة لا تدعم الطلب، فلم يُنشأ شيء
}

/** تنفيذ إنشاء مدفوع مرة واحدة لكل رمز نموذج، حتى مع الضغط المزدوج أو نافذتين. يعيد [الحالة، البيانات]: ok | busy | done | unknown */
function ads_once(string $token, callable $fn): array
{
    $key = 'ads_once_' . (int)ws('id'); $state = 'new'; $old = [];
    if (!preg_match('/^[a-f0-9]{16,64}$/', $token)) return ['bad', []];
    setting_json_edit($key, function (array $m) use ($token, &$state, &$old) {
        foreach ($m as $k => $x) if ((int)($x['t'] ?? 0) < time() - 172800) unset($m[$k]);
        if (isset($m[$token])) { $old = $m[$token]; $state = (string)$old['s']; return $m; }
        $m[$token] = ['s' => 'busy', 't' => time()];
        return $m;
    });
    // طلب بدأ ولم يُسجّل له ختام بعد ثلاث دقائق: نتيجته مجهولة
    if ($state === 'busy') return [(int)($old['t'] ?? 0) < time() - 180 ? 'unknown' : 'busy', $old];
    if ($state !== 'new') return [$state, $old];
    $end = function (?array $v) use ($key, $token) { setting_json_edit($key, function (array $m) use ($token, $v) { if ($v === null) unset($m[$token]); else $m[$token] = $v + ['t' => time()]; return $m; }); };
    try { $r = (array)$fn(); }
    catch (Throwable $ex) { $end(ads_unknown($ex) || (int)($ex->status ?? 0) === 409 ? ['s' => 'unknown'] : null); throw $ex; }
    $end(['s' => 'done']);
    return ['ok', $r];
}

/** معرّفات حسابات الإعلانات المسموحة لهذا العضو. null = كل الحسابات */
function ads_allowed_ids(Zernio $z, ?array &$errs = null): ?array
{
    $errs = []; if (acc_allowed() === null) return null;
    static $memo = []; $w = (int)ws('id'); if (isset($memo[$w])) { [$ids, $errs] = $memo[$w]; return $ids; }
    $ids = [];
    foreach (ads_connections($z) as $c) { try { foreach (ads_ad_accounts($z, (string)$c['_id']) as $a) $ids[] = (string)($a['id'] ?? ''); } catch (ZernioException $e) { $errs[] = '«' . ($c['displayName'] ?? $c['username'] ?? ads_platform_label((string)($c['platform'] ?? ''))) . '»: ' . ads_err($e); } }
    $ids = array_values(array_unique($ids)); $memo[$w] = [$ids, $errs];
    return $ids;
}

/** قراءة مباشرة من المنصة قبل قرار مالي: لا نسخة محفوظة، ولا نسخة قديمة تُعاد بصمت عند العطل */
function ads_fresh(Zernio $z, callable $fn)
{
    $was = Zernio::$noCache; Zernio::$noCache = true; $z->freshen();
    try { return $fn(); } finally { Zernio::$noCache = $was; }
}

/** الحملة كما هي على المنصة الآن، بشكل ads_known. null = تعذّرت القراءة */
function ads_live(Zernio $z, string $cid, string $pf): ?array
{
    try {
        [$f, $t] = ads_date_range('7');
        $x = ads_fresh($z, function () use ($z, $cid, $pf, $f, $t) { return ads_campaign_tree($z, $cid, $f, $t, $pf ?: null); });
        if (!$x) return null;
        ads_remember([$x + ['platformCampaignId' => $cid]]); return ads_rec($x); // من الرد نفسه: الجلسة قد تكون مغلقة فتعيد القديم
    } catch (ZernioException $e) { return null; }
}

/** «الحملة» مبلغها الآن، لحملتي النقل. ما لم نستطع قراءته يُذكر أنه غير مؤكد */
function ads_transfer_now(Zernio $z, array $x, array $y): array
{
    $sum = 0.0; $sure = true; $txt = [];
    foreach ([$x, $y] as $c) {
        $l = ads_live($z, $c['id'], $c['pf']); if (!$l) $sure = false; else $sum += $l['b'];
        $txt[] = '«' . $c['n'] . '»: ' . ($l ? ads_budget_text(['amount' => $l['b'], 'type' => $l['bt']], $l['c']) : t('غير مؤكدة، تعذّرت قراءتها'));
    }
    return [t('الميزانية الآن: %s.', implode(t('، و'), $txt)), $sure ? $sum : null];
}

/**
 * نقل ميزانية بين حملتين: خفض مؤكد أولًا، ثم رفع. لا يزيد المجموع في أي حالة، وكل نتيجة غير النجاح تذكر الحملتين وميزانيتهما الآن.
 * $rows: صفّان [id, pf, a (المبلغ الجديد), t (النوع), k (آخر ما رآه العضو), n (الاسم)]. يرجع [نجح، الرسالة]
 */
function ads_transfer(Zernio $z, array $rows): array
{
    [$x, $y] = array_values($rows); $wid = (int)ws('id');
    if (!ai_lock('adtransfer', $wid, 20)) return [false, t('نقل آخر قيد التنفيذ الآن. انتظر لحظات ثم راجع الميزانيات.')];
    try {
        // الأساس هو ميزانية المنصة الآن، لا ما كان معروضًا في الصفحة
        foreach ([&$x, &$y] as &$c) { $c['l'] = ads_live($z, $c['id'], $c['pf']); if (!$c['l']) return [false, t('لم يُنفَّذ النقل ولم يتغيّر شيء: تعذّرت قراءة الميزانية الحالية لحملة «%s». حاول بعد قليل.', $c['n'])]; }
        unset($c); $lx = $x['l']; $ly = $y['l']; $cur = $lx['c']; $eq = function (float $a, float $b) { return abs($a - $b) < 0.005; };
        $now = t('الميزانية الآن: %s.', implode(t('، و'), array_map(function ($c) { return '«' . $c['n'] . '»: ' . ads_budget_text(['amount' => $c['l']['b'], 'type' => $c['l']['bt']], $c['l']['c']); }, [$x, $y])));
        $no = function (string $why) use ($now) { return [false, t('لم يُنفَّذ النقل ولم يتغيّر شيء: %s', $why) . ' ' . $now]; };
        if (!$lx['cbo'] || !$ly['cbo']) return $no(t('ميزانية إحدى الحملتين على مستوى المجموعات.'));
        if ($lx['c'] !== $ly['c']) return $no(t('عملة الحملتين مختلفة.'));
        if ($lx['bt'] !== $ly['bt'] || $x['t'] !== $lx['bt'] || $y['t'] !== $ly['bt']) return $no(t('إحدى الميزانيتين يومية والأخرى إجمالية.'));
        if ($eq($x['a'], $lx['b']) && $eq($y['a'], $ly['b'])) return [true, t('نُفّذ هذا النقل من قبل، ولم نكرره.') . ' ' . $now];
        if (!$eq($lx['b'], $x['k']['b']) || !$eq($ly['b'], $y['k']['b'])) return $no(t('تغيّرت الميزانية بعد أن فتحت الصفحة. حدّثها ثم أعد النقل.'));
        if (($x['a'] - $lx['b']) * ($y['a'] - $ly['b']) >= 0 || $x['a'] + $y['a'] > $lx['b'] + $ly['b'] + 0.011) return $no(t('النقل يخفض حملة ويرفع الأخرى دون أن يزيد المجموع.'));
        if ($x['a'] > $lx['b']) [$x, $y] = [$y, $x]; // $x تُخفض و$y تُرفع
        if (($ab = ada_block_move($wid, $x['l']['st'])) !== '') return $no($ab);
        $before = $lx['b'] + $ly['b'];
        $log = function (array $c, float $from, float $to) use ($cur) { ads_known_budget($c['id'], $to, $c['t']); log_activity('ads.budget', $c['n'] . ' (' . $c['id'] . '): ' . ads_money($from, $cur) . ' ' . $c['t'] . ' => ' . ads_money($to, $cur) . ' ' . $c['t']); };
        $end = function (string $m) use ($z, $x, $y, $before) { [$n, $s] = ads_transfer_now($z, $x, $y); return [false, $m . ' ' . $n . ($s !== null && $s > $before + 0.011 ? ' ' . t('المجموع أعلى مما كان قبل النقل. عدّله الآن.') : '')]; };
        try { ads_update_campaign_budget($z, $x['id'], $x['pf'], $x['a'], $x['t']); $log($x, $x['l']['b'], $x['a']); }
        catch (ZernioException $ex) {
            return $end(ads_unknown($ex) ? t('توقف النقل: انقطع الاتصال أثناء خفض «%s»، فلم نرفع «%s».', $x['n'], $y['n']) : t('لم يُنفَّذ النقل: رفضت المنصة خفض «%s»، فلم نرفع «%s». %s', $x['n'], $y['n'], ads_err($ex)));
        }
        try { ads_update_campaign_budget($z, $y['id'], $y['pf'], $y['a'], $y['t']); $log($y, $y['l']['b'], $y['a']); }
        catch (ZernioException $ex) {
            // نتيجة مجهولة: الرفع قد يكون نُفّذ، فإعادة الخفض كما كان قد تزيد المجموع
            if (ads_unknown($ex)) return $end(t('خُفضت «%s»، ثم انقطع الاتصال أثناء رفع «%s». لم نُعد الأولى حتى لا يزيد المجموع إن كان الرفع نُفّذ. راجعهما بعد دقائق.', $x['n'], $y['n']));
            $why = ads_err($ex);
            try { ads_update_campaign_budget($z, $x['id'], $x['pf'], $x['l']['b'], $x['t']); $log($x, $x['a'], $x['l']['b']); }
            catch (ZernioException $e2) { return $end(ads_unknown($e2) ? t('رفضت المنصة رفع «%s»: %s أعدنا ميزانية «%s» لكن انقطع الاتصال قبل التأكيد. راجعها.', $y['n'], $why, $x['n']) : t('رفضت المنصة رفع «%s»: %s ثم تعذّرت إعادة ميزانية «%s» كما كانت. أعدها بنفسك إن لزم.', $y['n'], $why, $x['n'])); }
            return $end(t('لم يُنفَّذ النقل: رفضت المنصة رفع «%s»، فأعدنا «%s» كما كانت. %s', $y['n'], $x['n'], $why));
        }
        return [true, t('تم النقل. ميزانية «%s» الآن %s، و«%s» %s.', $x['n'], ads_budget_text(['amount' => $x['a'], 'type' => $x['t']], $cur), $y['n'], ads_budget_text(['amount' => $y['a'], 'type' => $y['t']], $cur))];
    } finally { ai_unlock('adtransfer', $wid); }
}

/** الحملة كما نحتاجها عند التعديل: الحساب والعملة والميزانية */
function ads_rec(array $c): array
{
    $b = $c['campaignBudget'] ?? $c['budget'] ?? null;
    return ['a' => (string)($c['platformAdAccountId'] ?? ''), 'p' => (string)($c['platform'] ?? ''), 'c' => (string)($c['currency'] ?? ''), 'n' => mb_substr((string)($c['campaignName'] ?? ''), 0, 120),
        'st' => is_scalar($c['status'] ?? '') ? (string)($c['status'] ?? '') : '', 'b' => (float)($b['amount'] ?? 0), 'bt' => (string)($b['type'] ?? 'daily'), 'cbo' => !empty($c['campaignBudget']) || ($c['budgetLevel'] ?? '') === 'campaign'];
}

/** يحفظ في الجلسة الحملات التي ظهرت لهذا العضو في هذه الشركة (الحساب والعملة والميزانية)، للتحقق عند التعديل دون طلب إضافي لكل حملة */
function ads_remember(array $campaigns): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $k = 'ads_known_' . (int)ws('id'); $m = (array)($_SESSION[$k] ?? []);
    foreach ($campaigns as $c) {
        $id = (string)($c['platformCampaignId'] ?? ''); if ($id === '') continue;
        unset($m[$id]);
        $m[$id] = ads_rec($c);
    }
    $_SESSION[$k] = array_slice($m, -600, null, true);
}

/** الحملة إن كانت تخص هذه الشركة ومسموحة لهذا العضو، وإلا null */
function ads_known(Zernio $z, string $cid, string $platform): ?array
{
    if ($cid === '') return null;
    $k = 'ads_known_' . (int)ws('id'); $c = $_SESSION[$k][$cid] ?? null;
    if (!$c) {
        [$f, $t] = ads_date_range('90');
        $x = ads_campaign_tree($z, $cid, $f, $t, $platform ?: null); if (!$x) return null;
        ads_remember([$x + ['platformCampaignId' => $cid]]); $c = $_SESSION[$k][$cid] ?? null;
    }
    if (!$c || ($platform !== '' && $c['p'] !== '' && $c['p'] !== $platform)) return null;
    $al = ads_allowed_ids($z);
    return $al === null || in_array($c['a'], $al, true) ? $c : null;
}

/** يحدّث الميزانية المحفوظة بعد تعديل ناجح */
function ads_known_budget(string $cid, float $amount, string $type): void
{
    $k = 'ads_known_' . (int)ws('id');
    if (isset($_SESSION[$k][$cid])) { $_SESSION[$k][$cid]['b'] = $amount; $_SESSION[$k][$cid]['bt'] = $type; }
}

/** زيادة كبيرة (ثلاثة أضعاف فأكثر على النوع نفسه، أو تغيير النوع) تحتاج موافقة ثانية. يعيد نص التنبيه أو '' */
function ads_big_change(float $old, string $oldType, float $new, string $newType, string $cur): string
{
    if ($old <= 0) return '';
    if ($oldType !== $newType) return t('ستغيّر نوع الميزانية من %s إلى %s.', ads_budget_text(['amount' => $old, 'type' => $oldType], $cur), ads_budget_text(['amount' => $new, 'type' => $newType], $cur));
    return $new >= $old * 3 ? t('المبلغ الجديد (%s) يساوي %s أضعاف الميزانية الحالية (%s).', ads_money($new, $cur), rtrim(rtrim(number_format($new / $old, 1), '0'), '.'), ads_money($old, $cur)) : '';
}

/* ---------- المنصات ---------- */

/** منصات الحسابات (في /v1/accounts) اللي ممكن يبقى ليها حسابات إعلانات */
function ads_connection_platforms(): array
{
    return ['facebook', 'instagram', 'metaads', 'linkedin', 'linkedinads', 'tiktok', 'tiktokads', 'twitter', 'xads',
        'pinterest', 'pinterestads', 'googleads', 'redditads', 'microsoftads'];
}

/** منصات الربط اللي بيقبلها GET /v1/connect/{platform}/ads */
function ads_connect_platforms(): array
{
    return ['facebook' => 'Meta (Facebook / Instagram)', 'googleads' => 'Google Ads', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn',
        'pinterest' => 'Pinterest', 'twitter' => 'X', 'redditads' => 'Reddit', 'microsoftads' => 'Microsoft Ads'];
}

/** المنصات اللي بترجع في الحملات (فلتر platform) */
function ads_campaign_platforms(): array
{
    return ['facebook', 'instagram', 'google', 'tiktok', 'linkedin', 'pinterest', 'twitter', 'reddit', 'microsoft'];
}

function ads_platform_label(string $p): string
{
    $map = ['metaads' => 'Meta Ads', 'linkedinads' => 'LinkedIn Ads', 'tiktokads' => 'TikTok Ads', 'xads' => 'X Ads',
        'pinterestads' => 'Pinterest Ads', 'googleads' => 'Google Ads', 'google' => 'Google Ads', 'redditads' => 'Reddit Ads',
        'reddit' => 'Reddit', 'microsoftads' => 'Microsoft Ads', 'microsoft' => 'Microsoft Ads', 'openai' => 'ChatGPT Ads'];
    return $map[$p] ?? platform_label($p);
}

/** هل الحساب ده من عيلة Meta (فيسبوك/انستجرام/Meta Ads)؟ */
function ads_is_meta(string $platform): bool
{
    return in_array($platform, ['facebook', 'instagram', 'metaads'], true);
}

/* ---------- الحسابات ---------- */

/** الحسابات المربوطة اللي ممكن تعمل إعلانات (فيسبوك، لينكدإن، Google Ads ...) */
function ads_connections(Zernio $z): array
{
    $r = $z->request('GET', '/v1/accounts', ['profileId' => zernio_profile()]);
    $out = [];
    foreach ($r['accounts'] ?? [] as $a) {
        if (in_array($a['platform'] ?? '', ads_connection_platforms(), true) && ($a['enabled'] ?? true) !== false) {
            $out[] = $a;
        }
    }
    return acc_filter($out); // العضو المقيّد بحسابات معيّنة لا يرى غيرها
}

/** حسابات الإعلانات اللي حساب مربوط يقدر يديرها (متخزنة في الجلسة 10 دقايق عشان السرعة) */
function ads_ad_accounts(Zernio $z, string $accountId, bool $fresh = false): array
{
    $key = 'ads_acc_' . (int)ws('id') . '_' . $accountId;
    $c = $_SESSION[$key] ?? null;
    if (!$fresh && is_array($c) && ($c['t'] ?? 0) > time() - 600) {
        return $c['d'];
    }
    try {
        $r = $z->request('GET', '/v1/ads/accounts', ['accountId' => $accountId]);
    } catch (ZernioException $e) {
        // حساب مربوط للنشر فقط بلا إضافة إعلانات (مثل X وتيك توك): وضع طبيعي، ليس فيه حسابات إعلانات، وليس خطأ يُعرض للمستخدم
        if ((int)($e->status ?? 0) !== 422 || !preg_match('/ads\b.{0,20}not connected|connect .{0,30}\bads\b.{0,10}first|ads need their own connection|connect \w+ ads \(/i', $e->getMessage())) throw $e;
        $r = ['accounts' => []];
    }
    $list = $r['accounts'] ?? [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION[$key] = ['t' => time(), 'd' => $list];
    }
    return $list;
}

/** تنبيه واحد لكل الحسابات التي تعذّرت قراءتها، ومعه زر إعادة الربط. كل سطر: «اسم الحساب: السبب» */
function ads_notes_html(array $errs): string
{
    $errs = array_values(array_unique(array_filter(array_map('strval', $errs), 'strlen'))); if (!$errs) return ''; $by = []; $exp = t('انتهت صلاحية ربط هذا الحساب. أعد ربطه من صفحة «الحسابات المرتبطة».'); $old = [];
    foreach ($errs as $x) if (substr($x, -strlen(': ' . $exp)) === ': ' . $exp) $old[] = '<bdi>' . e(substr($x, 0, -strlen(': ' . $exp))) . '</bdi>'; else $by[] = '<span>' . e($x) . '</span>';
    if ($old) array_unshift($by, '<span>' . e(t('انتهى الربط، فلا تصل أرقام هذه الحسابات:')) . ' ' . implode(e(t('، ')), $old) . '</span>');
    return '<div class="ads-nt" role="status">' . ui_icon('alert', 'w-4 h-4') . '<div>' . implode('', $by) . '</div>' . ($old && can('accounts.view') ? '<a class="btn-ghost" href="' . e(url('accounts')) . '">' . e(t('إعادة الربط')) . '</a>' : '') . '</div>';
}

/** هل حساب الإعلانات شغال؟ (Meta: accountStatus=1، لينكدإن: ACTIVE) */
function ads_account_usable(array $a): bool
{
    if (array_key_exists('selectable', $a)) {
        return (bool)$a['selectable'];
    }
    if (isset($a['accountStatus'])) {
        $s = $a['accountStatus']; if (is_numeric($s)) return in_array((int)$s, [1, 3, 9], true); // 3 رصيد غير مسدد و9 مهلة: ما زال يعمل
        return !is_string($s) || !preg_match('/DISABLE|SUSPEND|CANCEL|CLOSE|REJECT|DENY|LIMIT|FROZEN|PUNISH|PENDING|UNDER_REVIEW|WAIT|INACTIVE|DELETED|FAIL|UNAUDITED/i', $s); // Google وTikTok ترسلان كلمة مثل ENABLED لا رقمًا
    }
    if (isset($a['approvalStatus'])) return is_string($a['approvalStatus']) && in_array(strtoupper($a['approvalStatus']), ['ACCEPTED', 'APPROVED'], true); // قيمة لا نعرفها = غير صالح
    if (isset($a['status'])) {
        return strtoupper((string)$a['status']) === 'ACTIVE';
    }
    return true;
}

/** كل حسابات الإعلانات الشغالة (مع الحساب المربوط بتاعها) - للاختيار في الفورمات */
function ads_usable_accounts(Zernio $z, array $connections, bool $metaOnly = false, ?array &$errors = null): array
{
    // كل الحسابات غير المحفوظة في الجلسة تُجلب معًا بدل واحد بعد الآخر
    if (method_exists($z, 'prefetch')) { $pf = []; foreach ($connections as $c) if ((!$metaOnly || ads_is_meta($c['platform'] ?? '')) && (int)(($_SESSION['ads_acc_' . (int)ws('id') . '_' . $c['_id']] ?? [])['t'] ?? 0) <= time() - 600) $pf[] = ['/v1/ads/accounts', ['accountId' => $c['_id']]]; if (count($pf) > 1) try { $z->prefetch($pf); } catch (Throwable $e) {} }
    $out = []; $errors = [];
    foreach ($connections as $c) {
        if ($metaOnly && !ads_is_meta($c['platform'] ?? '')) continue;
        try {
            foreach (ads_ad_accounts($z, $c['_id']) as $a) {
                if (ads_account_usable($a)) {
                    $out[] = ['conn' => $c, 'acc' => $a];
                }
            }
        } catch (ZernioException $e) {
            $errors[] = ($c['displayName'] ?? $c['username'] ?? ads_platform_label((string)($c['platform'] ?? ''))) . ': ' . ads_err($e);
        }
    }
    return $out;
}

/** الحساب نفسه عبر أكثر من ربط: الربط يحدد الصفحة التي يظهر الإعلان باسمها، فنذكر اسمه بدل صفين متطابقين. '' إن لم يتكرر */
function ads_target_via(array $targets, array $t): string
{
    $k = function (array $x) { $p = (string)($x['conn']['platform'] ?? ''); return (ads_is_meta($p) ? 'meta' : $p) . '|' . (string)($x['acc']['id'] ?? ''); };
    $n = 0; foreach ($targets as $x) if ($k($x) === $k($t)) $n++;
    return $n > 1 ? t('عبر %s', trim(ads_platform_label((string)($t['conn']['platform'] ?? '')) . ' ' . (string)($t['conn']['displayName'] ?? $t['conn']['username'] ?? ''))) : '';
}

/** يطابق اختيار النموذج مع حساب إعلانات يملكه العضو فعلًا، ومنه تُؤخذ العملة لا من المتصفح */
function ads_target(array $targets, string $conn, string $acc): ?array
{
    foreach ($targets as $t) if ((string)($t['conn']['_id'] ?? '') === $conn && (string)($t['acc']['id'] ?? '') === $acc && $acc !== '') return $t;
    return null;
}

/** رابط ربط حساب إعلانات (Zernio بيرجع authUrl) */
function ads_connect_url(Zernio $z, string $platform, string $redirect, string $accountId = ''): array
{
    $q = ['profileId' => current_profile_id($z), 'redirect_url' => $redirect];
    if ($accountId !== '') $q['accountId'] = $accountId; // لازم لو فيه أكتر من حساب من نفس المنصة
    return $z->request('GET', '/v1/connect/' . rawurlencode($platform) . '/ads', $q);
}

/* ---------- الحملات ---------- */

/** فترات جاهزة للتاريخ → [from, to] بصيغة Y-m-d */
/** فترة مخصصة بشكل 2026-01-01_2026-01-31: لا تتجاوز اليوم ولا سنة كاملة. null = ليست فترة صحيحة */
function ads_custom_range(string $r): ?array
{
    if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)_(\d{4})-(\d\d)-(\d\d)$/', $r, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || !checkdate((int)$m[5], (int)$m[6], (int)$m[4])) return null;
    [$f, $t] = explode('_', $r); if ($f > $t) [$f, $t] = [$t, $f];
    $now = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); if ($f > $now) return null; if ($t > $now) $t = $now;
    $min = (new DateTime($t))->modify('-1 year')->format('Y-m-d'); if ($f < $min) $f = $min;
    return [$f, $t];
}
/** فرق عن الفترة السابقة. $dir: 1 الأعلى أفضل، -1 الأقل أفضل، 0 بلا حكم */
function ads_delta_html(float $now, float $was, int $dir): string
{
    if ($was <= 0) return $now > 0 ? '<em class="ads-dl">' . e(t('جديد')) . '</em>' : '';
    $p = (int)round(($now - $was) / $was * 100); $c = !$dir || !$p ? '' : (($p > 0) === ($dir > 0) ? ' up' : ' dn');
    return '<em class="ads-dl' . $c . '"><bdi dir="ltr">' . ($p > 0 ? '▲ ' : ($p < 0 ? '▼ ' : '')) . abs($p) . '%</bdi></em>';
}
/** تثبيت الحملات والتصفيات المحفوظة: لكل عضو داخل الشركة. لا يصل شيء إلى المنصة */
function ads_me(?array $save = null): array
{
    $k = 'ads_me_' . (int)ws('id') . '_' . (int)($_SESSION['uid'] ?? 0); if ($save !== null) { save_setting($k, json_encode($save, JSON_UNESCAPED_UNICODE)); return $save; }
    $v = json_decode((string)setting($k, ''), true); return ['pins' => array_values(array_filter((array)($v['pins'] ?? []), 'is_string')), 'views' => array_values(array_filter((array)($v['views'] ?? []), 'is_array'))];
}
function ads_range_ok(string $r): bool { return isset(ads_date_presets()[$r]) || ads_custom_range($r) !== null; }
/** اختيار فترة مخصصة: يعمل في صفحتي القائمة والتفاصيل. $keep = بقية معاملات الصفحة */
function ads_range_form(array $keep, string $range, string $from, string $to): string
{
    $on = ads_custom_range($range) !== null; $now = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); $h = '';
    foreach ($keep as $k => $v) if ($v !== '' && $v !== null) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return '<details class="ads-cr"><summary class="' . ($on ? 'on' : '') . '">' . ui_icon('calendar', 'w-4 h-4') . '<span>' . ($on ? '<bdi dir="ltr">' . e($from . ' - ' . $to) . '</bdi>' : e(t('فترة محددة'))) . '</span></summary><form method="get" onsubmit="var a=this.querySelectorAll(\'[type=date]\');this.r.value=a[0].value+\'_\'+a[1].value">' . $h
        . '<input type="hidden" name="r" value=""><label>' . e(t('من')) . '<input type="date" id="rng-f" class="input" data-dp="start" data-dp-past data-dp-to="#rng-t" required max="' . $now . '" value="' . e($from) . '"></label><label>' . e(t('إلى')) . '<input type="date" id="rng-t" class="input" data-dp="end" data-dp-past data-dp-from="#rng-f" required max="' . $now . '" value="' . e($to) . '"></label><button class="btn-primary">' . e(t('عرض')) . '</button></form></details><script>window.DPICK = ' . json_encode(['now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'), 'tz' => ab_tz_label()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script><script src="assets/date-pick.js?v=' . asset_v('assets/date-pick.js') . '"></script>';
}
/** مقارنة بفترة يختارها العضو بدل السابقة. بلا فترة: العودة إلى السابقة */
function ads_cmp_form(array $keep, string $cmp, string $from, string $to, string $reset): string
{
    $now = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); $h = '';
    foreach ($keep as $k => $v) if ($v !== '' && $v !== null) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return '<details class="ads-cr"><summary class="' . ($cmp !== '' ? 'on' : '') . '">' . ui_icon('calendar', 'w-4 h-4') . '<span>' . e($cmp !== '' ? t('تغيير المقارنة') : t('قارن بفترة أخرى')) . '</span></summary><form method="get" onsubmit="var a=this.querySelectorAll(\'[type=date]\');this.c.value=a[0].value+\'_\'+a[1].value">' . $h
        . '<input type="hidden" name="c" value=""><label>' . e(t('من')) . '<input type="date" id="cmp-f" class="input" data-dp="start" data-dp-past data-dp-to="#cmp-t" required max="' . $now . '" value="' . e($from) . '"></label><label>' . e(t('إلى')) . '<input type="date" id="cmp-t" class="input" data-dp="end" data-dp-past data-dp-from="#cmp-f" required max="' . $now . '" value="' . e($to) . '"></label><button class="btn-primary">' . e(t('قارن')) . '</button>'
        . ($cmp !== '' ? '<a class="btn-ghost" href="' . e($reset) . '">' . e(t('الفترة السابقة')) . '</a>' : '') . '</form></details><script>window.DPick && DPick.enhance()</script>';
}
function ads_date_presets(): array
{
    return ['today' => t('اليوم'), 'yesterday' => t('أمس'), '7' => t('آخر 7 أيام'), '30' => t('آخر 30 يومًا'), '90' => t('آخر 90 يومًا'), 'month' => t('هذا الشهر'), 'last_month' => t('الشهر الماضي')];
}

function ads_date_range(string $preset): array
{
    $tz = new DateTimeZone(site_timezone());
    $today = new DateTime('now', $tz);
    if ($c = ads_custom_range($preset)) return $c;
    switch ($preset) {
        case 'today': return [$today->format('Y-m-d'), $today->format('Y-m-d')];
        case 'yesterday': $y = (clone $today)->modify('-1 day')->format('Y-m-d'); return [$y, $y];
        case 'month':
            return [$today->format('Y-m-01'), $today->format('Y-m-d')];
        case 'last_month':
            $f = (clone $today)->modify('first day of last month');
            $l = (clone $today)->modify('last day of last month');
            return [$f->format('Y-m-d'), $l->format('Y-m-d')];
        default:
            $days = in_array($preset, ['7', '30', '90'], true) ? (int)$preset : 30;
            $f = (clone $today)->modify('-' . ($days - 1) . ' days');
            return [$f->format('Y-m-d'), $today->format('Y-m-d')];
    }
}

function ads_campaigns(Zernio $z, array $filters): array
{
    $r = $z->request('GET', '/v1/ads/campaigns', $filters + ['profileId' => zernio_profile()]);
    if (is_array($r['campaigns'] ?? null)) { $r['_n'] = count($r['campaigns']); $r['campaigns'] = ads_unique($r['campaigns']); if (!in_array(strtolower((string)($filters['status'] ?? '')), ['cancelled', 'canceled', 'deleted'], true)) $r['campaigns'] = array_values(array_filter($r['campaigns'], 'ads_shown')); }
    return $r;
}

/** حملة محذوفة لم تُنفق ولم تظهر لأحد في الفترة المختارة: يبقيها المزوّد في القائمة بحالة «ملغاة»، ولا معنى لعرضها. ما له أرقام يبقى حتى تصحّ الإجماليات */
function ads_shown($c): bool
{
    if (!is_array($c) || !in_array(strtolower((string)($c['status'] ?? '')), ['cancelled', 'canceled', 'deleted'], true)) return true;
    $m = (array)($c['metrics'] ?? []); return (float)($m['spend'] ?? 0) > 0 || (int)($m['impressions'] ?? 0) > 0;
}

/** حساب إعلانات مربوط عبر اتصالين يعيد حملاته مرتين: تُحسب كل حملة مرة واحدة.
 *  حملة ميتا نفسها قد تصل باسم فيسبوك ومرة باسم إنستجرام: تُعد مكررة فقط إن تطابقت أرقامها، فلا يضيع إنفاق حقيقي مقسوم بين المنصتين */
function ads_unique(array $list): array
{
    $seen = []; $out = [];
    foreach ($list as $c) {
        $id = is_array($c) ? (string)($c['platformCampaignId'] ?? '') : '';
        if ($id === '') { $out[] = $c; continue; }
        $p = (string)($c['platform'] ?? ''); $m = (array)($c['metrics'] ?? []); $fam = in_array($p, ['facebook', 'instagram', 'meta', 'metaads'], true);
        $sig = round((float)($m['spend'] ?? 0), 2) . '/' . (int)($m['impressions'] ?? 0) . '/' . (int)($m['clicks'] ?? 0);
        if (isset($seen[$p . '|' . $id]) || $fam && isset($seen['meta|' . $id . '|' . $sig])) continue;
        $seen[$p . '|' . $id] = 1; if ($fam) $seen['meta|' . $id . '|' . $sig] = 1;
        $out[] = $c;
    }
    return $out;
}

/** كل الحملات في الفترة لا صفحة واحدة، حتى تكون الإجماليات صحيحة. $more = يوجد أكثر مما جُلب */
function ads_campaigns_all(Zernio $z, array $filters, ?bool &$more = null, int $maxPages = 6): array
{
    $out = []; $more = false;
    for ($p = 1; $p <= $maxPages; $p++) {
        $r = ads_campaigns($z, ['page' => $p, 'limit' => 100] + $filters); $list = (array)($r['campaigns'] ?? []);
        $out = array_merge($out, $list);
        $pages = (int)($r['pagination']['pages'] ?? 0); $more = $pages ? $p < $pages : (int)($r['_n'] ?? count($list)) >= 100;
        if (!(int)($r['_n'] ?? count($list)) || !$more) { $more = false; break; } // العدد قبل إخفاء الملغاة: صفحة كلها ملغاة لا توقف الجلب
    }
    return ads_unique($out);
}

/** الفترة السابقة بالطول نفسه. الشهر الجاري يُقارن بالأيام نفسها من الشهر الماضي، والشهر الماضي بالذي قبله */
function ads_prev_range(string $preset): array
{
    [$f, $t] = ads_date_range($preset); $df = new DateTime($f); $dt = new DateTime($t);
    if ($preset === 'month' || $preset === 'last_month') {
        $pf = (clone $df)->modify('first day of last month'); $last = (int)$pf->format('t');
        $d = $preset === 'last_month' ? $last : min($last, (int)$dt->format('j'));
        return [$pf->format('Y-m-d'), $pf->format('Y-m-') . str_pad((string)$d, 2, '0', STR_PAD_LEFT)];
    }
    $n = (int)$df->diff($dt)->days;
    return [(clone $df)->modify('-' . ($n + 1) . ' days')->format('Y-m-d'), (clone $df)->modify('-1 day')->format('Y-m-d')];
}

/** نص الفترة للعرض */
/** عدد الإعلانات بصيغة عربية سليمة */
function ads_count(int $n, string $kind = 'ad'): string
{
    $w = $kind === 'camp' ? [t('حملة واحدة'), t('حملتان'), t('%s حملات'), t('%s حملة')] : [t('إعلان واحد'), t('إعلانان'), t('%s إعلانات'), t('%s إعلانًا')];
    if ($n === 1) return $w[0]; if ($n === 2) return $w[1];
    $r = $n % 100; return sprintf($r >= 3 && $r <= 10 ? $w[2] : ($n === 0 || $r < 3 ? ($kind === 'camp' ? t('%s حملة') : t('%s إعلان')) : $w[3]), number_format($n));
}
function ads_period_text(string $f, string $t): string
{
    $f = day_txt($f); $t = day_txt($t); return $f === $t ? $f : t('من %s إلى %s', $f, $t);
}

/** حملة واحدة بمجموعاتها وإعلاناتها، ومعاها أرقام يوم بيوم */
function ads_campaign_tree(Zernio $z, string $campaignId, string $from, string $to, ?string $platform = null, bool $prev = false): ?array
{
    $r = $z->request('GET', '/v1/ads/tree', [
        'campaignId' => $campaignId, 'platform' => $platform, 'fromDate' => $from, 'toDate' => $to,
        'timeIncrement' => 1, 'dailyLevel' => 'campaign', 'limit' => 1, 'profileId' => zernio_profile(), 'compare' => $prev ? 'previous' : null,
    ]);
    foreach ($r['campaigns'] ?? [] as $c) {
        if ((string)($c['platformCampaignId'] ?? '') === $campaignId) {
            return $c + ['_prevRange' => (array)($r['previousRange'] ?? [])];
        }
    }
    return null; // لا نعرض حملة أخرى مكان المطلوبة
}

function ads_set_campaign_status(Zernio $z, string $campaignId, string $platform, string $status): array
{
    return $z->request('PUT', '/v1/ads/campaigns/' . rawurlencode($campaignId) . '/status', [], ['status' => $status, 'platform' => $platform]);
}

/** مشروع حملة جديد. الطلب نفسه من العضو نفسه خلال 10 ثوانٍ (ضغطتان) يعيد المشروع الأول ولا ينشئ ثانيًا */
function ab_create_once(int $wid, array $data, string $name): int
{
    $u = (int)(current_user()['id'] ?? 0); $nm = mb_substr($name, 0, 200); $lk = ai_lock('abnew' . $u, $wid, 10);
    $flat = function (string $js): string { return (string)preg_replace('/"id":"[sa][0-9a-f]{6}"/', '""', $js); }; // معرّفات المجموعات والإعلانات عشوائية
    try {
        $st = db()->prepare('SELECT id, data FROM ad_builds WHERE workspace_id = ? AND created_by = ? AND name = ? AND created_at > NOW() - INTERVAL 10 SECOND ORDER BY id DESC LIMIT 5'); $st->execute([$wid, $u, $nm]);
        $me = $flat((string)json_encode($data, JSON_UNESCAPED_UNICODE)); foreach ($st->fetchAll() as $r) if ($flat((string)$r['data']) === $me) return (int)$r['id'];
        return ab_create($wid, $data, $name);
    } finally { if ($lk) ai_unlock('abnew' . $u, $wid); }
}

/** تغيير حالة عدة حملات معًا: [مفتاح => [رقم الحملة، المنصة]]، ويعيد لكل مفتاح null عند النجاح أو الخطأ */
function ads_set_status_many(Zernio $z, array $list, string $status): array
{
    $rq = []; foreach ($list as $k => [$id, $pf]) $rq[$k] = ['PUT', '/v1/ads/campaigns/' . rawurlencode($id) . '/status', ['status' => $status, 'platform' => $pf]];
    return array_map(function ($x) { return $x instanceof ZernioException ? $x : null; }, $z->writeMany($rq));
}
/** حسابات توقيتها غير توقيت الشركة: [اسم الحساب => توقيته]. أيام المنصة تُحسب بتوقيت الحساب، فيختلف رقم «اليوم» عن مدير الإعلانات */
function ads_other_zones(array $accounts, string $tz): array
{
    $o = []; $of = function (string $z): ?int { try { return (new DateTime('now', new DateTimeZone($z)))->getOffset(); } catch (Throwable $e) { return null; } }; $me = $of($tz);
    foreach ($accounts as $a) { $z = trim((string)($a['timezoneName'] ?? $a['timezone'] ?? $a['timeZone'] ?? '')); if ($z !== '' && ($x = $of($z)) !== null && $x !== $me) $o[(string)($a['name'] ?? $a['id'] ?? '')] = $z; }
    return $o;
}

/** المنصات التي تنسخ الحملة بمجموعاتها وإعلاناتها. Google تنسخ Performance Max وحدها ولا تصلنا نوع الحملة، فلا نعرضه لها */
function ads_can_copy(string $platform): bool { return in_array($platform, ['facebook', 'instagram', 'tiktok', 'linkedin'], true); }
/** نسخ حملة كاملة، والنسخة متوقفة دائمًا. يعيد رقم النسخة أو '' إن لم تذكره المنصة */
function ads_copy_campaign(Zernio $z, string $campaignId, string $platform, string $suffix, string $idem): string
{
    Zernio::$idem = $idem; // إن أُعيد الطلب بالمفتاح نفسه أعاد المزود نتيجة النسخة الأولى
    $r = $z->request('POST', '/v1/ads/campaigns/' . rawurlencode($campaignId) . '/duplicate', [], ['platform' => $platform, 'deepCopy' => true, 'statusOption' => 'PAUSED', 'renameStrategy' => 'ONLY_TOP_LEVEL_RENAME', 'renameSuffix' => $suffix]);
    return (string)($r['copiedCampaignId'] ?? '');
}

function ads_set_adset_status(Zernio $z, string $adSetId, string $platform, string $status): array
{
    return $z->request('PUT', '/v1/ads/ad-sets/' . rawurlencode($adSetId) . '/status', [], ['status' => $status, 'platform' => $platform]);
}

function ads_set_ad_status(Zernio $z, string $adId, string $status): array
{
    return $z->request('PUT', '/v1/ads/' . rawurlencode($adId) . '/status', [], ['status' => $status]);
}

function ads_update_campaign_budget(Zernio $z, string $campaignId, string $platform, float $amount, string $type): array
{
    return $z->request('PUT', '/v1/ads/campaigns/' . rawurlencode($campaignId), [], ['platform' => $platform, 'budget' => ['amount' => $amount, 'type' => $type]]);
}

function ads_update_adset_budget(Zernio $z, string $adSetId, string $platform, float $amount, string $type): array
{
    return $z->request('PUT', '/v1/ads/ad-sets/' . rawurlencode($adSetId), [], ['platform' => $platform, 'budget' => ['amount' => $amount, 'type' => $type]]);
}

/* ---------- إنشاء ---------- */

function ads_boost(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/boost', [], $payload);
}

function ads_create(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/create', [], $payload);
}

/** إعلان يفتح محادثة واتساب أو ماسنجر أو إنستجرام */
function ads_messaging(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/messaging', [], $payload);
}

/** بحث في خيارات الاستهداف (اهتمامات، أماكن) */
function ads_targeting_search(Zernio $z, string $accountId, string $q, string $dimension = 'interest', ?string $adAccountId = null, bool $meta = true): array
{
    $query = ['accountId' => $accountId, 'q' => $q, 'dimension' => $dimension, 'adAccountId' => $adAccountId, 'limit' => 15];
    if ($dimension === 'geo') {
        $query['geoType'] = 'all'; $query['limit'] = 50;
    }
    if (preg_match('/\p{Arabic}/u', $q)) $query['locale'] = 'ar_AR'; // «القاهرة» لا تُطابق أسماء Meta الإنجليزية بلا هذا
    $r = $z->request('GET', '/v1/ads/targeting/search', $query)['results'] ?? [];
    // Meta: نحفظ الدول والمناطق والمدن فقط: الرموز البريدية والأحياء وغيرها لها حقول أخرى عند المنصة
    if ($dimension === 'geo' && $meta) $r = array_slice(array_values(array_filter($r, function ($x) { return !preg_match('/zip|metro|market|place|neighbo|subcity|group|postal/i', (string)($x['type'] ?? '')); })), 0, 15);
    return $r;
}

/** أسماء LinkedIn الرسمية لأشهر الكلمات: المنصة لا تعرف العربية، ولا الأسماء الشائعة مثل automotive */
function ads_term_map(string $dim): array
{
    if ($dim === 'industry' || $dim === 'workIndustry') return ['سيارات|automotive|cars|vehicles' => 'motor vehicle', 'نفط|بترول|غاز|petroleum' => 'oil', 'بنوك|مصارف|banks' => 'banking', 'عقارات|property' => 'real estate', 'مقاولات|بناء|تشييد|انشاءات|contracting' => 'construction', 'تعليم|مدارس|schools' => 'education', 'جامعات|universities' => 'higher education',
        'صحه|مستشفيات|رعايه صحيه|healthcare' => 'hospitals', 'عيادات|اطباء|clinics|doctors' => 'medical', 'اغذيه|طعام|مشروبات' => 'food', 'مطاعم' => 'restaurants', 'تجزئه|متاجر|محلات|shops' => 'retail', 'جمله|موزعون' => 'wholesale', 'اتصالات|telecom' => 'telecommunications', 'برمجيات|برامج|saas' => 'software', 'تقنيه معلومات|تكنولوجيا المعلومات|تقنيه|tech|it' => 'IT services', 'امن سيبراني|امن معلومات|cybersecurity|cyber security' => 'network security',
        'امن|حراسه' => 'security', 'طاقه|كهرباء|energy' => 'electric power', 'مياه' => 'water', 'مرافق' => 'utilities', 'نقل|لوجستيات|شحن|logistics' => 'transportation', 'سياحه|سفر|tourism' => 'travel', 'فنادق|ضيافه|hotels' => 'hospitality', 'حكومه|جهات حكوميه' => 'government', 'تامين' => 'insurance', 'محاماه|قانون|lawyers' => 'legal', 'تسويق|marketing' => 'advertising', 'اعلانات|دعايه' => 'advertising', 'استشارات' => 'consulting',
        'طيران|airlines' => 'aviation', 'زراعه|agriculture' => 'farming', 'كيماويات|كيميائيات' => 'chemical', 'ادويه|صيدله|pharma' => 'pharmaceutical', 'ملابس|ازياء|fashion' => 'apparel', 'تصنيع|مصانع|صناعه|factories' => 'manufacturing', 'تعدين|مناجم' => 'mining', 'خدمات ماليه|استثمار' => 'financial services', 'اثاث' => 'furniture', 'الات|معدات' => 'machinery', 'توظيف' => 'staffing', 'محاسبه' => 'accounting', 'رياضه' => 'sports', 'اعلام' => 'media', 'بلاستيك' => 'plastics', 'معادن|حديد' => 'metal'];
    if ($dim === 'jobFunction') return ['مبيعات' => 'sales', 'تسويق' => 'marketing', 'هندسه' => 'engineering', 'تقنيه معلومات|تكنولوجيا المعلومات|تقنيه|it' => 'information technology', 'موارد بشريه|hr' => 'human resources', 'ماليه' => 'finance', 'محاسبه' => 'accounting', 'مشتريات|procurement' => 'purchasing', 'عمليات|تشغيل' => 'operations', 'قانون|شؤون قانونيه' => 'legal', 'جوده' => 'quality', 'ادارة مشاريع|مشاريع|project management' => 'program', 'خدمة عملاء|دعم' => 'support', 'تطوير الاعمال' => 'business development', 'تعليم' => 'education', 'صحه' => 'healthcare', 'اعلام' => 'media', 'بحوث|ابحاث' => 'research', 'منتجات' => 'product', 'اداره' => 'administrative', 'رياده اعمال' => 'entrepreneurship', 'استشارات' => 'consulting', 'عقارات' => 'real estate'];
    if ($dim === 'seniority') return ['مدير|مدراء|مديرون' => 'manager', 'مدير اداره|مدير عام|head' => 'director', 'رئيس تنفيذي|تنفيذي|ceo|c-level|chief' => 'cxo', 'نائب رئيس|vice president' => 'vp', 'مالك|صاحب|اصحاب|founder' => 'owner', 'شريك' => 'partner', 'خبير|كبير' => 'senior', 'مبتدئ|موظف' => 'entry', 'متدرب' => 'training'];
    if ($dim === 'skill') return ['مبيعات' => 'sales', 'تسويق' => 'marketing', 'امن سيبراني|امن معلومات' => 'cybersecurity', 'قياده' => 'leadership', 'اداره مشاريع|ادارة مشاريع' => 'project management', 'محاسبه' => 'accounting', 'مشتريات' => 'procurement', 'هندسه' => 'engineering', 'برمجه' => 'programming', 'تصميم' => 'design', 'موارد بشريه' => 'human resources', 'تفاوض' => 'negotiation', 'تحليل بيانات' => 'data analysis'];
    return [];
}
function ads_term_norm(string $t): string
{
    $t = str_replace(['أ', 'إ', 'آ', 'ى', 'ة', 'ـ'], ['ا', 'ا', 'ا', 'ي', 'ه', ''], mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $t))));
    return trim((string)preg_replace('/(^|\s)ال(?=\p{Arabic}{3,})/u', '$1', $t));
}
/** كلمات بديلة بالاسم الرسمي: القاموس فورًا، ثم الذكاء الاصطناعي لما لا يعرفه (تُحفظ فلا تُدفع مرتين) */
function ads_targeting_terms(string $q, string $dim, bool $ai = true): array
{
    $n = ads_term_norm($q); if (mb_strlen($n) < 2) return []; $hit = [];
    foreach (ads_term_map($dim) as $ks => $v) foreach (explode('|', $ks) as $k) { $k = ads_term_norm($k); if ($k === $n) $hit[$v] = 3; elseif (mb_strlen($n) >= 3 && mb_strpos($k, $n) === 0) $hit[$v] = max($hit[$v] ?? 0, 2); elseif (mb_strlen($k) >= 4 && mb_strpos(' ' . $n, ' ' . $k) !== false) $hit[$v] = max($hit[$v] ?? 0, 1); }
    if ($hit) { arsort($hit); return array_slice(array_keys($hit), 0, 2); }
    if (!$ai || mb_strlen($n) < 4 || !can('ai.use') || !ai_connection()) return [];
    $key = 'adterm_' . md5($dim . '|' . $n); $c = json_decode((string)setting($key, ''), true); if (is_array($c)) return $c;
    if (throttle_count('adterm', (string)ws('id'), 60) >= 60) return []; throttle_hit('adterm', (string)ws('id'));
    try { $r = ext_ai_json('A user searches an ad platform targeting list (dimension: ' . $dim . ') that only matches words inside official English names, e.g. LinkedIn "Motor Vehicle Manufacturing", "Hospitals and Health Care", "IT Services and IT Consulting". Give up to 3 short English search words or phrases (1-2 words each) that appear inside the official names for what the user means. Shape: {"terms":["..."]}. Empty array if it is not a real term.', mb_substr($q, 0, 80), 120); }
    catch (Throwable $e) { return []; }
    $t = array_values(array_filter(ext_list($r['terms'] ?? [], 2, 40), function ($x) { return !preg_match('/\p{Arabic}/u', $x); })); save_setting($key, json_encode($t, JSON_UNESCAPED_UNICODE)); return $t;
}

/* ---------- الجماهير ---------- */

/* ---------- البيكسل (Tracking tags): Meta Pixel، TikTok Pixel، LinkedIn Insight Tag، Google tag... ----------
 * Zernio: GET/POST /v1/accounts/{accountId}/tracking-tags (accountId = اتصال الإعلانات). مفيش حذف لأي بيكسل على أي منصة. */
function ads_pixels(Zernio $z, string $accountId, string $adAccountId): array
{
    $r = $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags', ['adAccountId' => $adAccountId]);
    return array_values((array)($r['tags'] ?? $r['trackingTags'] ?? $r['data'] ?? []));
}

function ads_pixel(Zernio $z, string $accountId, string $tagId, string $adAccountId): array
{
    $r = $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags/' . rawurlencode($tagId), ['adAccountId' => $adAccountId]);
    return (array)($r['tag'] ?? $r);
}

function ads_pixel_create(Zernio $z, string $accountId, string $adAccountId, string $name): array
{
    $r = $z->request('POST', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags', [], ['adAccountId' => $adAccountId, 'name' => $name]);
    return (array)($r['tag'] ?? $r);
}

function ads_audiences(Zernio $z, string $accountId, string $adAccountId, ?bool &$cut = null): array
{
    $r = $z->request('GET', '/v1/ads/audiences', ['accountId' => $accountId, 'adAccountId' => $adAccountId]); $cut = !empty($r['truncated']); // Meta تعيد أول 1000 فقط
    if (!empty($r['audiences'])) ads_names_put(array_map(function ($x) use ($accountId) { return ['platformCampaignId' => 'aud:' . ($x['id'] ?? $x['platformAudienceId'] ?? ''), 'campaignName' => $x['name'] ?? '', 'platform' => $x['platform'] ?? '', 'accountId' => $accountId]; }, $r['audiences']));
    return $r['audiences'] ?? [];
}

/** أسماء الحملات والجماهير التي عُرضت آخر مرة، ليجدها البحث السريع بلا طلب إلى المنصة. لكل شركة وحدها */
function ads_names(): array
{
    $v = mi_cache_get('adn.' . (int)ws('id'), 90 * 86400); /* خارج جدول الإعدادات: ذاك يُقرأ كاملًا في كل طلب */ return is_array($v) ? $v : [];
}
function ads_names_put(array $camps): void
{
    if (getenv('UI_FIXTURES') === false && !zernio_profile()) return;
    $v = $old = ads_names(); $day = (int)floor(time() / 86400);
    foreach ($camps as $c) { $id = (string)($c['platformCampaignId'] ?? ''); $n = trim((string)($c['campaignName'] ?? '')); if ($id === '' || $id === 'aud:' || $n === '') continue; $ac = $c['accountId'] ?? ''; unset($v[$id]); $v[$id] = [mb_substr($n, 0, 120), (string)($c['platform'] ?? ''), (string)(is_array($ac) ? ($ac['_id'] ?? '') : $ac), $day]; }
    foreach ($v as $k => $x) if ((int)($x[3] ?? 0) < $day - 90) unset($v[$k]); // لم تظهر منذ 90 يومًا
    $v = array_slice($v, -600, null, true); if ($v == $old) return;
    mi_cache_put('adn.' . (int)ws('id'), $v);
}

function ads_create_audience(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/audiences', [], $payload);
}

function ads_delete_audience(Zernio $z, string $id): void
{
    $z->request('DELETE', '/v1/ads/audiences/' . rawurlencode($id));
}

/* ---------- Lead Gen ---------- */

function ads_lead_forms(Zernio $z, string $accountId, ?string $adAccountId = null): array
{
    return $z->request('GET', '/v1/ads/lead-forms', ['accountId' => $accountId, 'adAccountId' => $adAccountId, 'limit' => 100]);
}

function ads_leads(Zernio $z, array $filters): array
{
    return $z->request('GET', '/v1/ads/leads', $filters);
}

/* ---------- عرض ---------- */

function ads_money($v, ?string $cur = null): string
{
    $n = (float)$v;
    $d = ads_cur_decimals((string)$cur);
    $s = number_format($n, $d === 0 || $n == floor($n) && abs($n) >= 1000 ? 0 : (vendors_dec3((string)$cur) ? 3 : 2)); // الكسور تبقى ظاهرة في المبالغ الكبيرة
    return $cur ? $s . ' ' . $cur : $s;
}

function ads_num($v): string
{
    return number_format((float)$v);
}

/** شارة حالة الحملة/الإعلان */
function ads_status_badge(string $s): string
{
    // شارات الحالة الموحّدة (ds.css .st-*): أخضر=شغّال · كهرماني=متوقف · أزرق=مراجعة · أحمر=مشكلة · رمادي=منتهية
    $map = [
        'active' => [t('نشطة'), 'st-active'],
        'paused' => [t('متوقفة'), 'st-pending'],
        'pending_review' => [t('قيد المراجعة'), 'st-done'],
        'rejected' => [t('مرفوضة'), 'st-failed'],
        'completed' => [t('منتهية'), 'st-muted'],
        'cancelled' => [t('ملغاة'), 'st-muted'],
        'error' => [t('بها خطأ'), 'st-failed'],
    ];
    $map += ['draft' => [t('مسودة'), 'st-muted'], 'archived' => [t('مؤرشفة'), 'st-muted'], 'deleted' => [t('محذوفة'), 'st-muted'], 'disapproved' => $map['rejected'], 'in_review' => $map['pending_review'], 'with_issues' => $map['error']];
    $m = $map[strtolower($s)] ?? [t('حالة غير معروفة'), 'st-muted'];
    return '<span class="st ' . $m[1] . '">' . e($m[0]) . '</span>';
}

/** نوع الرقم الذي تعيده ads_results: 'conversions' أو 'engagement'. لا يُجمع النوعان في رقم واحد */
function ads_result_kind(array $m): string
{
    return (float)($m['conversions'] ?? 0) > 0 ? 'conversions' : ((float)($m['engagement'] ?? 0) > 0 ? 'engagement' : 'conversions');
}

/** النتائج: التحويلات إن وُجدت، وإلا التفاعل */
function ads_results(array $m): float
{
    return (float)($m['conversions'] ?? 0) ?: (float)($m['engagement'] ?? 0);
}

/** نص الميزانية */
function ads_budget_text(?array $b, ?string $cur = null): string
{
    if (!$b || !isset($b['amount'])) {
        return '-';
    }
    return ($b['type'] ?? 'daily') === 'lifetime'
        ? t('%s إجمالي', ads_money($b['amount'], $cur))
        : t('%s يوميًا', ads_money($b['amount'], $cur));
}

/** حالة «لا يوجد حساب إعلانات» مع زر الربط لمن يملك الصلاحية */
function ads_empty_state(?array $connections = null): void
{
    ?>
    <div class="card p-6 space-y-4">
      <div class="ui-head !mb-0">
        <span class="w-11 h-11 rounded-xl grid place-items-center bg-brand-50 text-brand-700 shrink-0" aria-hidden="true"><?= ui_icon('megaphone', 'w-6 h-6') ?></span>
        <div class="min-w-0 flex-1"><h2><?= e(t('اربط حساب إعلاناتك وابدأ أول حملة')) ?></h2>
        <p><?= e(t('اختر المنصة، فتُفتح صفحتها للموافقة، ثم تعود إلى هنا تلقائيًا وتظهر حساباتك وحملاتك.')) ?></p></div>
      </div>
      <?php ads_connect_buttons($connections); ?>
      <p class="text-xs text-ink-500"><?= e(t('إن كان حسابك على لينكدإن أو فيسبوك مربوطًا للنشر وله صلاحية على حساب إعلانات، فستظهر حساباته الإعلانية هنا دون ربط جديد، بشرط أن يكون حساب الإعلانات نشطًا.')) ?></p>
    </div>
    <?php
}

function ads_connect_buttons(?array $connections = null): void
{
    if (!can('ads.spend')) {
        echo '<p class="text-sm text-ink-600">' . e(t('ربط حساب الإعلانات يتطلب صلاحية إدارة الإنفاق الإعلاني. اطلبها من مدير الشركة.')) . '</p>';
        return;
    }
    $failed = false;
    if ($connections === null) { $connections = []; try { if ($zz = zernio_or_null()) $connections = ads_connections($zz); } catch (Throwable $e) { $failed = true; } }
    $fam = ['facebook' => ['facebook', 'instagram', 'metaads'], 'linkedin' => ['linkedin', 'linkedinads'], 'tiktok' => ['tiktok', 'tiktokads'], 'twitter' => ['twitter', 'xads'], 'pinterest' => ['pinterest', 'pinterestads']];
    ?>
    <form method="post" action="<?= e(url('ads')) ?>" class="adx-form space-y-4" data-no-ajax>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="connect">
      <?php if ($failed): ?><p class="text-sm text-amber-800" role="alert"><?= e(t('تعذّر جلب الحسابات المربوطة. حدّث الصفحة قبل الربط إن كان لديك أكثر من حساب على المنصة نفسها.')) ?></p><?php endif; ?>
      <fieldset class="adx-plats"><legend class="sr-only"><?= e(t('منصة الإعلانات')) ?></legend>
        <?php $i = 0; foreach (ads_connect_platforms() as $k => $v): ?>
          <label class="adx-pl"><input type="radio" name="platform" value="<?= e($k) ?>" class="sr-only" <?= $i++ === 0 ? 'checked' : '' ?>><?= platform_icon($k === 'googleads' ? 'google' : ($k === 'redditads' ? 'reddit' : ($k === 'microsoftads' ? 'bing' : $k)), 'w-6 h-6') ?><span><?= e($v) ?></span></label>
        <?php endforeach; ?>
      </fieldset>
      <?php foreach ($fam as $k => $ps): $L = array_values(array_filter($connections, function ($a) use ($ps) { return in_array($a['platform'] ?? '', $ps, true); })); if (count($L) < 2) continue; // أكثر من حساب على المنصة: المستخدم يختار، لا نختار عنه ?>
        <label class="block max-w-md hidden" data-soc="<?= e($k) ?>"><span class="label"><?= e(t('اربط الإعلانات من خلال حساب')) ?></span><select class="input" name="account_id" disabled><?php foreach ($L as $a): ?><option value="<?= e((string)$a['_id']) ?>"><?= e(($a['displayName'] ?? $a['username'] ?? $a['_id']) . ' · ' . ads_platform_label((string)$a['platform'])) ?></option><?php endforeach; ?></select></label>
      <?php endforeach; ?>
      <button class="btn-primary adx-go"><?= e(t('ربط حساب إعلانات')) ?></button>
      <script>(function(){var f=document.currentScript.closest('form');var up=function(){var p=(f.querySelector('[name=platform]:checked')||{}).value;f.querySelectorAll('[data-soc]').forEach(function(l){var on=l.dataset.soc===p;l.classList.toggle('hidden',!on);l.querySelector('select').disabled=!on;});};
      f.addEventListener('change',function(e){if(e.target.name==='platform')up();});up();})();</script>
    </form>
    <?php
}

/** صندوق التأكيد قبل أي حاجة بتصرف فلوس */
function ads_spend_confirm(string $text): string
{
    return '<label class="flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3">'
        . '<input type="checkbox" name="confirm_spend" value="1" required class="mt-0.5">'
        . '<span>' . e($text) . '</span></label>';
}

/** رسم أعمدة صغير بالـ SVG - $points: [['label'=>..., 'value'=>...], ...] و $fmt بيكتب الرقم */
function ads_bar_chart(array $points, string $title, callable $fmt): string
{
    if (!$points) {
        return '<p class="text-sm text-ink-500">' . e(t('لا توجد أرقام في هذه الفترة.')) . '</p>';
    }
    $max = max(array_map(function ($p) { return (float)$p['value']; }, $points)) ?: 1;
    $n = count($points);
    $w = 600; $h = 140; $gap = 2;
    $bw = max(1, ($w - $gap * $n) / $n);
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . ($h + 4) . '" class="w-full h-36" preserveAspectRatio="none" role="img" aria-label="' . e($title) . '">';
    foreach ($points as $i => $p) {
        $bh = max(1, ((float)$p['value'] / $max) * $h);
        $x = $i * ($bw + $gap);
        $svg .= '<rect x="' . round($x, 2) . '" y="' . round($h - $bh, 2) . '" width="' . round($bw, 2) . '" height="' . round($bh, 2) . '" rx="2" class="fill-brand-500"><title>' . e($p['label'] . ': ' . $fmt($p['value'])) . '</title></rect>';
    }
    $svg .= '</svg>';
    $first = $points[0]['label'];
    $last = $points[$n - 1]['label'];
    $cfg = ['labels' => array_map(function ($p) { return (string)$p['label']; }, $points), 'values' => array_map(function ($p) { return (float)$p['value']; }, $points),
        'texts' => array_map(function ($p) use ($fmt) { return (string)$fmt($p['value']); }, $points)];
    $svg = '<div data-echart="bar" data-cfg="' . e(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '" class="h-36">' . $svg . '</div>';
    return '<div><div class="text-xs text-ink-500 mb-1">' . e($title) . ' · ' . e(t('الأعلى: %s', $fmt($max))) . '</div>' . $svg
        . '<div class="flex justify-between text-[11px] text-ink-400 mt-1" dir="ltr"><span>' . e($first) . '</span><span>' . e($last) . '</span></div></div>';
}

/** رابط "روّج المنشور ده" لصفحة حملة جديدة (فيسبوك/انستجرام بس، ولصاحب صلاحية الصرف) - null لو مش متاح */
function ads_boost_url(string $platform, string $accountId, string $platformPostId): ?string
{
    if ($platformPostId === '' || !in_array($platform, ['facebook', 'instagram'], true)) return null;
    if (!function_exists('can') || !can('ads.spend') || !module_enabled('ads')) return null;
    return url('ad_create', ['boost_post' => $platformPostId, 'boost_acc' => $accountId]);
}

/* ---------- قراءة أداء الحملات (كل الحملات المطابقة، لا الصفحة المعروضة) ---------- */

/** فيسبوك وإنستجرام منصة إعلان واحدة. غيرها يُقارن بنفسه فقط */
function ads_family(string $pf): string { return in_array($pf, ['facebook', 'instagram'], true) ? 'meta' : $pf; }

/** ما الذي تُقاس به الحملة: aware وعي ومشاهدات، traffic زيارات، result نتائج، '' غير معروف */
function ads_goal_class(array $c): string
{
    $og = $c['optimizationGoal'] ?? ''; $og = strtoupper(is_array($og) ? implode(' ', array_filter($og, 'is_string')) : (string)$og);
    $ob = strtoupper((string)($c['platformObjective'] ?? '') . ' ' . (string)($c['goal'] ?? ''));
    foreach ([$ob, $og] as $i => $s) {
        if (trim($s) === '') continue;
        if (preg_match('/SALES|LEAD|CONVERSION|PURCHASE|APP_|INSTALL|MESSAG|CATALOG|VALUE/', $s)) return 'result';
        if (preg_match('/AWARENESS|REACH|VIDEO|THRUPLAY|IMPRESSION|RECALL/', $s)) return 'aware';
        if (preg_match('/TRAFFIC|VISIT|CLICK|LANDING/', $s)) return 'traffic';
        if (strpos($s, 'ENGAGEMENT') !== false) return $i === 0 && preg_match('/VIDEO|THRUPLAY/', $og) ? 'aware' : 'result';
    }
    return '';
}

/** إنفاق الفترة هو إنفاق الحملة كله فقط إن بدأت داخل الفترة، وإلا فنسبة «من الميزانية الإجمالية» خاطئة */
function ads_whole_life(array $c, string $from): bool
{
    $d = (string)($c['createdTime'] ?? $c['earliestAd'] ?? ''); $ts = $d !== '' ? strtotime($d) : false;
    return $ts !== false && gmdate('Y-m-d', $ts) >= $from;
}

/** لكل حملة: درجة، وملاحظات، ومتوسط منصتها، وهل هي أعلى أو أقل نسبة نقر بين حملات منصتها */
function ads_read(array $all): array
{
    $key = function ($c) { return (string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? ''); };
    $F = []; $M = [];
    foreach ($all as $c) {
        $m = $c['metrics'] ?? []; $f = ads_family((string)($c['platform'] ?? '')); $cur = (string)($c['currency'] ?? ''); $g = ads_goal_class($c);
        $i = (float)($m['impressions'] ?? 0); $k = (float)($m['clicks'] ?? 0); $s = (float)($m['spend'] ?? 0);
        $x = $F[$f] ?? ['i' => 0.0, 'c' => 0.0, 'n' => 0]; if ($i > 0 && $g !== 'aware') { $x['i'] += $i; $x['c'] += $k; $x['n']++; } $F[$f] = $x; // نسبة نقر حملات الوعي منخفضة بطبيعتها
        $y = $M[$f . '|' . $cur] ?? ['s' => 0.0, 'c' => 0.0, 'n' => 0, 'as' => 0.0, 'ai' => 0.0, 'an' => 0];
        if ($g === 'aware') { if ($i > 0) { $y['as'] += $s; $y['ai'] += $i; $y['an']++; } } elseif ($k > 0) { $y['s'] += $s; $y['c'] += $k; $y['n']++; }
        $M[$f . '|' . $cur] = $y;
    }
    $R = []; $ct = [];
    foreach ($all as $c) {
        $m = $c['metrics'] ?? []; $f = ads_family((string)($c['platform'] ?? '')); $cur = (string)($c['currency'] ?? ''); $g = ads_goal_class($c); $st = strtolower((string)($c['status'] ?? ''));
        $i = (float)($m['impressions'] ?? 0); $k = (float)($m['clicks'] ?? 0); $s = (float)($m['spend'] ?? 0); $r = ads_results($m); $x = $F[$f]; $y = $M[$f . '|' . $cur];
        // المتوسط لبقية حملات المنصة من دون الحملة نفسها، وإلا اقترب من الحملة الأكبر فأخفى ملاحظتها
        if ($g !== 'aware') { if ($i > 0) { $x['i'] -= $i; $x['c'] -= $k; } if ($k > 0) { $y['s'] -= $s; $y['c'] -= $k; } } elseif ($i > 0) { $y['as'] -= $s; $y['ai'] -= $i; }
        $ctr = $i > 0 ? $k / $i * 100 : 0.0; $cpc = $k > 0 ? $s / $k : 0.0; $actr = $x['i'] > 0 ? $x['c'] / $x['i'] * 100 : 0.0; $acpc = $y['c'] > 0 ? $y['s'] / $y['c'] : 0.0;
        $cpm = $i > 0 ? $s / $i * 1000 : 0.0; $acpm = $y['ai'] > 0 ? $y['as'] / $y['ai'] * 1000 : 0.0; $iss = [];
        if ($st === 'rejected') $iss[] = [1, t('مرفوضة من المنصة'), t('افتح الحملة واقرأ سبب الرفض، ثم عدّل الإعلان وأعد إرساله.')]; elseif ($st === 'error') $iss[] = [1, t('بها خطأ'), t('افتح الحملة وراجع سبب الخطأ في مدير الإعلانات.')]; elseif ($st === 'pending_review') $iss[] = [0, t('ما زالت قيد المراجعة')];
        if ($g !== 'aware') {
            if ($i >= 1000 && $x['n'] > 1 && $actr > 0 && $ctr < $actr * 0.6) $iss[] = [0, t('نسبة النقر %s أقل من متوسط حملات %s (%s)', number_format($ctr, 2) . '%', ads_family_label($f), number_format($actr, 2) . '%'), t('جرّب صورة أو عنوانًا مختلفًا.')];
            if ($k >= 20 && $y['n'] > 1 && $acpc > 0 && $cpc > $acpc * 1.5) $iss[] = [0, t('تكلفة النقرة %s أعلى من متوسط حملات %s بنسبة %s', ads_money($cpc, $cur ?: null), ads_family_label($f), round(($cpc / $acpc - 1) * 100) . '%'), t('راجع الجمهور والإعلان الأضعف داخلها.')];
            // حملة الزيارات نتيجتها النقرة نفسها، والهدف المجهول لا نحكم عليه إلا إن لم يأتِ بنقرة ولا نتيجة
            if ($s > 0 && $i >= 1000 && !$r && ($g === 'result' || !$k) && $st !== 'rejected') $iss[] = [1, t('أنفقت %s من غير أي نتيجة', ads_money($s, $cur ?: null)), t('راجع صفحة الهبوط وتتبع النتائج، وأوقفها إن كان التتبع سليمًا.')];
        }
        $sc = null;
        if (in_array($st, ['rejected', 'error'], true)) $sc = 0;
        elseif ($i >= 500) {
            $sc = 60.0;
            if ($g === 'aware') { if ($y['an'] > 1 && $acpm > 0 && $cpm > 0) $sc += max(-30, min(30, (1 - $cpm / $acpm) * 40)); }
            else {
                if ($x['n'] > 1 && $actr > 0) $sc += max(-25, min(20, ($ctr / $actr - 1) * 40));
                if ($y['n'] > 1 && $acpc > 0 && $cpc > 0) $sc += max(-20, min(15, (1 - $cpc / $acpc) * 30));
                if ($r > 0) $sc += 10; elseif ($g === 'result') $sc -= 20;
            }
            $sc = (int)round(max(0, min(100, $sc)));
        }
        $R[$key($c)] = ['g' => $g, 'score' => $sc, 'iss' => $iss, 'ctr' => round($actr, 2), 'cpc' => round($acpc, 2), 'hl' => ''];
        if ($i >= 1000 && $ctr > 0 && $g !== 'aware') $ct[$f][$key($c)] = round($ctr, 4);
    }
    foreach ($ct as $l) if (count($l) > 1) { // تعادل على القمة أو القاع: لا فائز
        $hi = array_keys($l, max($l)); $lo = array_keys($l, min($l)); if (max($l) <= min($l)) continue;
        if (count($hi) === 1) $R[$hi[0]]['hl'] = 'hi'; if (count($lo) === 1) $R[$lo[0]]['hl'] = 'lo';
    }
    return $R;
}
/** تنبيهات المتابعة فوق ads_read: ميزانية تقترب من النهاية، ونشطة بلا ظهور، وإنفاق غير معتاد، وتراجع النقر */
function ads_watch(array $R, array $all, array $prev, string $from, string $to): array
{
    $days = 1 + (int)(new DateTime($from))->diff(new DateTime($to))->days;
    foreach ($all as $c) {
        $k = (string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? ''); if (!isset($R[$k]) || strtolower((string)($c['status'] ?? '')) !== 'active') continue;
        $m = $c['metrics'] ?? []; $p = $prev[(string)($c['platformCampaignId'] ?? '')] ?? null; $cur = (string)($c['currency'] ?? '') ?: null;
        $s = (float)($m['spend'] ?? 0); $i = (float)($m['impressions'] ?? 0); $b = $c['campaignBudget'] ?? null; $first = strtotime((string)($c['earliestAd'] ?? ''));
        if ($i <= 0 && $days > 1 && $to >= date('Y-m-d', time() - 2 * 86400) && $first && $first < strtotime($to) - 86400) /* الحالة حالة اليوم، فلا نحكم بها على فترة ماضية */ $R[$k]['iss'][] = [1, t('نشطة لكنها لم تظهر لأحد في هذه الفترة. راجع موعد البداية والميزانية والجمهور وحالة الدفع.')];
        if ($b && ($b['type'] ?? '') === 'lifetime' && ($a = (float)($b['amount'] ?? 0)) > 0 && $s >= $a * 0.85) $R[$k]['iss'][] = [1, ads_whole_life($c, $from) ? t('أنفقت %s من ميزانيتها الكلية، وستتوقف عند نفادها.', min(100, (int)floor($s / $a * 100)) . '%') : t('أنفقت %s على الأقل من ميزانيتها الكلية، وستتوقف عند نفادها.', min(100, (int)floor($s / $a * 100)) . '%'), t('قرّر الآن: تمددها أم تتركها تنتهي.')];
        if (!$p || $days < 7) continue;
        $ps = (float)($p['spend'] ?? 0); $pi = (float)($p['impressions'] ?? 0); $pc = (float)($p['ctr'] ?? 0); $ct = (float)($m['ctr'] ?? 0);
        if ($first && $first > strtotime($from . ' -' . $days . ' days')) continue; // لم تعمل الفترة السابقة كاملة، فالمقارنة غير عادلة
        if ($ps > 0 && $s > $ps * 1.5) $R[$k]['iss'][] = [0, t('زاد إنفاقها %s عن الفترة السابقة (%s مقابل %s).', round(($s / $ps - 1) * 100) . '%', ads_money($s, $cur), ads_money($ps, $cur)), t('تأكد أن الزيادة مقصودة، وقارنها بعدد النتائج.')];
        if (($R[$k]['g'] ?? '') !== 'aware' && $i >= 1000 && $pi >= 1000 && $pc > 0 && $ct < $pc * 0.7) $R[$k]['iss'][] = [0, t('انخفضت نسبة النقر من %s إلى %s. ربما ملّ الجمهور الإعلان، فجرّب صورة أو نصًا جديدًا.', number_format($pc, 2) . '%', number_format($ct, 2) . '%')];
    }
    return $R;
}

/** ما غيّره الفريق في حملة من هذه المنصة. الاسم قد يحتوي أي نص، فنطابق المعرف بين قوسين */
function ads_changes(array $ids, int $n = 30): array
{
    $ids = array_slice(array_values(array_unique(array_filter($ids, function ($x) { return is_string($x) && preg_match('/^[\w.:\-]{2,80}$/', $x); }))), 0, 200); if (!$ids) return [];
    $st = db()->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action LIKE 'ads.%' AND a.created_at > DATE_SUB(NOW(), INTERVAL 180 DAY) AND a.details REGEXP ? ORDER BY a.id DESC LIMIT 200");
    $st->execute([(int)ws('id'), '[(](' . str_replace('.', '[.]', implode('|', $ids)) . ')[)]']); $o = [];
    foreach ($st->fetchAll() as $r) {
        $d = (string)$r['details']; $hit = false; foreach ($ids as $x) if (strpos($d, '(' . $x . ')') !== false) { $hit = true; break; } if (!$hit) continue;
        $a = substr((string)$r['action'], 4); $v = preg_match('/\): (.+)$/u', $d, $q) ? strtr($q[1], ['daily' => t('يوميًا'), 'lifetime' => t('إجمالي'), '=>' => lang() === 'ar' ? '←' : '→']) : '';
        $w = ['budget' => t('تعديل الميزانية'), 'budget_shift' => t('تعديل الميزانية'), 'campaign_active' => t('تشغيل الحملة'), 'campaign_copy' => t('نسخ الحملة'), 'campaign_copy_unknown' => t('نسخ لم تؤكده المنصة'), 'campaign_paused' => t('إيقاف الحملة'), 'adset_active' => t('تشغيل مجموعة'), 'adset_paused' => t('إيقاف مجموعة'), 'ad_active' => t('تشغيل إعلان'), 'ad_paused' => t('إيقاف إعلان')][$a] ?? ''; if ($w === '') continue;
        $o[] = ['w' => $w, 'n' => strpos($a, 'campaign_') === 0 ? '' : trim((string)preg_replace('/ \([\w.:\-]+\)(?:: .*)?$/u', '', preg_replace('~^.*? / ~u', '', $d))), 'v' => $v, 'by' => (string)($r['name'] ?? ''), 'at' => (string)$r['created_at']]; if (count($o) >= $n) break;
    }
    return $o;
}

function ads_family_label(string $f): string { return $f === 'meta' ? 'Meta' : ads_platform_label($f); }

/** أنواع ميزانية الحملة التي يمكن التحويل إليها من نوعها الحالي. فارغة: المنصة لا تسمح بتعديلها من خارجها */
function ads_budget_types(string $pf, string $now): array
{
    $now = $now === 'lifetime' ? 'lifetime' : 'daily';
    if (ads_family($pf) === 'meta') return ['daily', 'lifetime'];
    if ($pf === 'google') return $now === 'daily' ? ['daily'] : [];
    if ($pf === 'openai') return $now === 'lifetime' ? ['daily', 'lifetime'] : ['daily'];
    return in_array($pf, ['reddit', 'pinterest', 'amazon'], true) ? [$now] : [];
}

/** أقل ميزانية معروفة لنا: بالدولار للمنصات، و1 بأي عملة في OpenAI. صفر: لا نعرفها، والمنصة تقرر */
function ads_budget_min(string $pf, string $cur): float
{
    if ($pf === 'openai') return 1.0;
    return $cur === 'USD' && function_exists('ab_caps') ? (float)(ab_caps(ads_family($pf))['minDaily'] ?? 0) : 0.0;
}

/** ملخص الجمهور كما وصل من المنصة: حقولنا الموحدة أو حقول Meta الخام. فارغ إن لم تُذكر */
function ads_aud_text($t): string
{
    if (!is_array($t) || !$t) return '';
    $g = (array)($t['geo_locations'] ?? []); $o = [];
    $nm = function ($l): array { return array_values(array_filter(array_map(function ($x) { return is_array($x) ? (string)($x['name'] ?? $x['key'] ?? $x['id'] ?? '') : (string)$x; }, (array)$l), 'strlen')); };
    $cut = function (array $l, int $n = 3): string { return implode(lang() === 'ar' ? '، ' : ', ', array_slice($l, 0, $n)) . (count($l) > $n ? ' +' . (count($l) - $n) : ''); };
    $loc = array_merge(array_map('country_name', array_map('strtoupper', array_filter((array)($t['countries'] ?? $g['countries'] ?? []), 'is_string'))), $nm($t['regions'] ?? $g['regions'] ?? []), $nm($t['cities'] ?? $g['cities'] ?? []));
    if ($loc) $o[] = $cut($loc);
    $mn = (int)($t['ageMin'] ?? $t['age_min'] ?? 0); $mx = (int)($t['ageMax'] ?? $t['age_max'] ?? 0);
    if ($mn && $mx) $o[] = t('من %s إلى %s سنة', $mn, $mx >= 65 ? '65+' : $mx); elseif ($mn) $o[] = t('من %s سنة', $mn);
    $s = $t['gender'] ?? $t['genders'] ?? ''; $s = is_array($s) ? (count($s) === 1 ? (string)reset($s) : '') : (string)$s;
    if (in_array(strtolower($s), ['1', 'male'], true)) $o[] = t('رجال'); elseif (in_array(strtolower($s), ['2', 'female'], true)) $o[] = t('نساء');
    $in = $nm($t['interests'] ?? []); foreach ((array)($t['flexible_spec'] ?? []) as $f) if (is_array($f)) $in = array_merge($in, $nm($f['interests'] ?? [])); if ($in) $o[] = t('مهتمون بـ %s', $cut($in));
    if (!empty($t['audienceId']) || !empty($t['custom_audiences'])) $o[] = t('جمهور مخصص');
    return implode(' · ', $o);
}

/** شرح عربي مختصر لسبب رفض المنصة حسب كلماته. فارغ إن لم نعرفه */
function ads_reject_help(string $why): string
{
    $w = mb_strtolower($why);
    // كلمات كاملة وعبارات محددة. الأصناف المقيدة والصحة أولًا، وصفحة الهبوط آخر الاحتمالات
    foreach ([
        'personal attributes?|personal_attributes?' => t('يخاطب النص صفة شخصية في القارئ، مثل دينه أو صحته أو وضعه المالي. تحدث عن خدمتك بدلًا منها.'),
        'alcohol|tobacco|vap(?:e|ing)|drugs?|weapons?|gambling|adult (?:content|product|website)|nudity|sexual(?:ly)?' => t('المنتج أو الصورة من الأصناف المقيدة على هذه المنصة. راجع سياستها قبل إعادة المحاولة.'),
        'before[- ]and[- ]after|weight[- ]loss|personal health|health (?:claim|condition|product)s?|medical|prescription' => t('للإعلانات الصحية قيود: لا صور قبل وبعد، ولا وعد بنتيجة علاجية.'),
        'crypto(?:currency)?|financial (?:product|service)s?|loans?|investments?' => t('الإعلانات المالية تحتاج ترخيصًا أو موافقة مسبقة من المنصة.'),
        'housing|employment|special ad categor(?:y|ies)|credit (?:opportunit(?:y|ies)|ad|offer)s?' => t('الإعلان عن سكن أو توظيف أو تمويل، وله فئة خاصة يجب اختيارها عند إنشاء الحملة.'),
        'trademarks?|copyright(?:ed)?|intellectual property|third[- ]party (?:content|infringement|rights)' => t('في الإعلان علامة أو صورة أو موسيقى مملوكة لغيرك. استبدلها أو أرفق ما يثبت حقك فيها.'),
        'misleading|deceptive|false (?:claim|information|promise)s?|unrealistic|sensational' => t('ترى المنصة في الإعلان وعدًا مبالغًا فيه. خفف الأرقام والوعود واذكر ما تستطيع إثباته.'),
        'payment method|payments? (?:failed|declined)|billing|unpaid|account (?:is )?(?:disabled|restricted)' => t('حساب الإعلانات أو الدفع، لا الإعلان نفسه. راجعه في مدير الإعلانات.'),
        'grammar|punctuation|capitali[sz]ation|symbols?' => t('المشكلة في كتابة النص: رموز أو أحرف كبيرة أو علامات زائدة. اكتبه بصيغة عادية.'),
        'landing page|destination url|non[- ]functional|broken link|(?:page|url|link) (?:is )?(?:not working|not accessible|does not work|doesn\'t work)' => t('المشكلة في صفحة الهبوط: لا تفتح، أو لا تطابق الإعلان. افتح الرابط من جوالك وتأكد منه ثم أعد الإرسال.'),
    ] as $re => $m) if (preg_match('/\b(?:' . $re . ')\b/u', $w)) return $m;
    return '';
}

/** رابط الحملة في مدير الإعلانات الأصلي. فارغ إن لم نعرف رابطًا ثابتًا للمنصة */
function ads_manager_url(string $pf, string $acc, string $cid): string
{
    $n = preg_replace('/\D/', '', $acc); $c = preg_replace('/\D/', '', $cid);
    switch (ads_family($pf)) {
        case 'meta': return $n && $c ? 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act=' . $n . '&selected_campaign_ids=' . $c : '';
        case 'linkedin': return $n ? 'https://www.linkedin.com/campaignmanager/accounts/' . $n . '/campaign-groups' : '';
        case 'tiktok': return $n ? 'https://ads.tiktok.com/i18n/perf/campaign?aadvid=' . $n : '';
        case 'google': return 'https://ads.google.com/aw/campaigns';
        case 'x': case 'twitter': return 'https://ads.x.com/';
        case 'pinterest': return 'https://ads.pinterest.com/';
        case 'reddit': return 'https://ads.reddit.com/';
        case 'microsoft': return 'https://ads.microsoft.com/';
    }
    return '';
}
