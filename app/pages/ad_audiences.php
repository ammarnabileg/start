<?php
/** الجماهير المخصصة: عرض، إنشاء (حسب المنصة)، حذف */
/** أحداث TikTok المقبولة لجمهور الزوار */
function aud_tt_events(): array
{
    return ['' => t('تصفح الصفحات'), 'PRODUCT DETAIL PAGE BROWSE' => t('شاهد منتج'), 'PIXEL ADD TO CART' => t('أضاف للسلة'), 'INITIATE CHECKOUT' => t('بدأ الدفع'), 'COMPLETE PAYMENT' => t('دفع'), 'PIXEL SUBMIT FORM' => t('أرسل نموذج'), 'CONTACT' => t('تواصل')];
}
/** أحداث Reddit المقبولة لجمهور الزوار */
function aud_rd_events(): array
{
    return ['' => t('تصفح الصفحات'), 'VIEW_CONTENT' => t('شاهد منتج'), 'SEARCH' => t('بحث في الموقع'), 'ADD_TO_CART' => t('أضاف للسلة'), 'PURCHASE' => t('دفع'), 'LEAD' => t('أرسل نموذج'), 'SIGN_UP' => t('أنشأ حسابًا')];
}
function aud_url_match(): array { return ['CONTAINS' => t('يحتوي على'), 'STARTS_WITH' => t('يبدأ بـ'), 'EXACT' => t('يطابق تمامًا'), 'ENDS_WITH' => t('ينتهي بـ')]; }
/** المنصات التي تنشئ بيكسل من هنا */
function aud_px_create(string $plat): bool { return ads_is_meta($plat) || in_array($plat, ['linkedinads', 'pinterestads', 'googleads', 'tiktokads', 'xads', 'twitterads'], true); }
/** أقل عدد مطابقة قبل أن تعلن المنصة على القائمة. 0 = تشترط حدًا لا نذكره برقم */
function aud_min_match(string $plat): int { return ['linkedinads' => 300, 'tiktokads' => 1000, 'redditads' => 1000][$plat] ?? 0; }
/** سبب عدم إتاحة حذف الجمهور. فارغ = يُحذف */
function aud_del_why(array $a, string $plat): string
{
    if (empty($a['id'])) return t('أُنشئ خارج هذه المنصة، فيُحذف من مدير الإعلانات.');
    if ($plat === 'googleads' && ($a['type'] ?? '') === 'lookalike') return t('لا تسمح Google بحذف الجمهور المشابه.');
    return '';
}
function aud_del_text(array $a, string $plat): string
{
    $n = (string)($a['name'] ?? ''); $ty = (string)($a['type'] ?? '');
    if ($ty === 'saved_targeting') return t('حذف الاستهداف المحفوظ «%s» من هنا؟ لا يتأثر أي إعلان على المنصة.', $n);
    if ($plat === 'pinterestads' || $ty === 'website_retargeting') return t('أرشفة الجمهور «%s» على المنصة؟ قد تتوقف الإعلانات التي تستهدفه.', $n);
    return t('حذف الجمهور «%s» من المنصة نهائيًا؟ قد تتوقف الإعلانات التي تستهدفه.', $n);
}
/** أقصى مدة يقبلها كل نوع على كل منصة */
function aud_max_days(string $plat, string $type): int
{
    if ($plat === 'redditads') return 90; // حد Reddit
    return $type === 'meta_engagement' ? 365 : (in_array($plat, ['googleads', 'pinterestads'], true) ? 540 : 180);
}
/** مدد الاحتفاظ التي تقبلها TikTok لجمهور الموقع */
function aud_tt_days(): array { return [7, 14, 30, 60, 90, 180]; }
/** جمهور التفاعل على LinkedIn: المصدر => [الاسم، الأفعال المقبولة] */
function aud_li_sources(): array
{
    return ['ORGANIZATION_PAGES' => [t('صفحة شركتك'), ['VIEW' => t('زاروا الصفحة'), 'CTA_CLICK' => t('ضغطوا زر الصفحة')]],
        'LEAD_GEN_FORMS' => [t('إعلانات نماذج العملاء'), ['VIEW_FORM' => t('فتحوا النموذج'), 'LEAD_FORM_SUBMIT' => t('أرسلوا النموذج')]],
        'VIDEO_ADS' => [t('إعلانات الفيديو'), ['FIRST_QUARTILE' => t('شاهدوا 25%'), 'MIDPOINT' => t('شاهدوا 50%'), 'THIRD_QUARTILE' => t('شاهدوا 75%'), 'FULL_COMPLETE' => t('شاهدوا الفيديو كاملًا')]]];
}
/** جمهور التفاعل على TikTok: المصدر => [الاسم، الأحداث، المدد المقبولة] */
function aud_tt_sources(): array
{
    return ['business_account' => [t('حسابك على TikTok'), ['BUSINESS ACCOUNT ENGAGEMENT' => t('تفاعلوا مع محتواك'), 'BUSINESS ACCOUNT PROFILE FOLLOW' => t('تابعوا الحساب'), 'BUSINESS ACCOUNT PROFILE VISIT' => t('زاروا الحساب'), 'BUSINESS ACCOUNT PLAY 6S' => t('شاهدوا 6 ثوانٍ'), 'BUSINESS ACCOUNT PLAY OVER' => t('شاهدوا الفيديو كاملًا')], [7, 14, 30]],
        'ads' => [t('إعلاناتك'), ['CLICK' => t('ضغطوا الإعلان'), 'IMPRESSION' => t('ظهر لهم الإعلان'), 'PLAY 6S' => t('شاهدوا 6 ثوانٍ'), 'PLAY OVER' => t('شاهدوا الفيديو كاملًا')], [7, 14, 30, 60, 90, 180]]];
}
/** حقول جمهور التفاعل التي تشترطها كل منصة: [الحقول، الخطأ أو null] */
function aud_eng_payload(string $type, array $in): array
{
    $g = function (string $k) use ($in) { return is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : ''; };
    $ids = array_slice(array_values(array_unique(preg_split('/[\s,;،؛]+/u', $g('eng_ids'), -1, PREG_SPLIT_NO_EMPTY))), 0, 50);
    if ($type === 'engagement') {
        $src = aud_li_sources()[$g('li_source')] ?? null; if (!$src || !isset($src[1][$g('li_trigger')])) return [[], t('اختر مصدر التفاعل ونوعه.')];
        $urn = $g('li_source') === 'ORGANIZATION_PAGES' ? 'urn:li:organization:' : 'urn:li:sponsoredCampaign:'; $o = [];
        foreach ($ids as $i) { $n = strpos($i, $urn) === 0 ? substr($i, strlen($urn)) : $i; if (!preg_match('/^\d{3,25}$/', $n)) return [[], t('الرقم «%s» غير صحيح. أدخل أرقامًا فقط.', mb_substr($i, 0, 60))]; $o[] = $urn . $n; }
        if (!$o) return [[], $g('li_source') === 'ORGANIZATION_PAGES' ? t('أدخل رقم صفحة الشركة.') : t('أدخل رقم حملة واحدة على الأقل.')];
        $lb = (int)$g('li_days'); return [['sourceType' => $g('li_source'), 'trigger' => $g('li_trigger'), 'lookbackDays' => in_array($lb, [30, 60, 90, 180, 365], true) ? $lb : 90, 'engagementSources' => $o], null];
    }
    if ($type === 'tiktok_engagement') {
        $src = aud_tt_sources()[$g('tt_source')] ?? null; if (!$src || !isset($src[1][$g('tt_event')])) return [[], t('اختر مصدر التفاعل ونوعه.')];
        if (!in_array((int)$g('tt_days'), $src[2], true)) return [[], t('المدد المتاحة لهذا المصدر: %s يومًا.', implode(lang() === 'ar' ? '، ' : ', ', $src[2]))];
        $p = ['source' => $g('tt_source'), 'event' => $g('tt_event'), 'retentionDays' => (int)$g('tt_days')];
        if ($p['source'] === 'ads') { if (!$ids || array_filter($ids, function ($i) { return !preg_match('/^\d{5,25}$/', $i); })) return [[], t('أدخل أرقام المجموعات الإعلانية، رقمًا في كل سطر.')]; $p['sourceIds'] = $ids; }
        return [$p, null];
    }
    $by = $g('pin_by'); if (!in_array($by, ['engagementDomains', 'campaignIds', 'pinIds'], true) || !$ids) return [[], t('أدخل نطاق موقعك أو رقمًا واحدًا على الأقل.')];
    foreach ($ids as &$i) { if ($by === 'engagementDomains') $i = preg_replace('~^(https?://)?(www\.)?([^/]+).*$~i', '$3', mb_strtolower($i)); if (!preg_match($by === 'engagementDomains' ? '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/' : '/^\d{5,25}$/', $i)) return [[], t('القيمة «%s» غير صحيحة.', mb_substr($i, 0, 60))]; } unset($i);
    return [[$by => array_values(array_unique($ids))], null];
}
const AUD_PIN_LOOK = ['US', 'CA', 'GB']; // Pinterest تنشئ المشابه في هذه الدول فقط
$err = null;
$z = zernio_or_null($err);
$sel = $_POST['t'] ?? $_GET['t'] ?? ''; $sel = is_string($sel) ? $sel : '';

/** حسابات الإعلانات المتاحة لهذا العضو، بلا تكرار: إضافة الإعلانات تُقدَّم على حساب النشر لأن البيكسل والجماهير لا يقبلان غيرها */
function aud_targets(Zernio $z, ?array &$errs = null): array
{
    $fxT = getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/ad_targets.json' : ''; // للاختبار فقط
    $errs = []; $all = $fxT && is_file($fxT) ? (json_decode((string)file_get_contents($fxT), true)['targets'] ?? []) : ads_usable_accounts($z, ads_connections($z), false, $errs);
    $by = [];
    foreach ($all as $t) { $k = (string)$t['acc']['id']; if (!isset($by[$k]) || (!aud_ads_conn($by[$k]) && aud_ads_conn($t))) $by[$k] = $t; }
    return array_values($by);
}
/** يصلح لاستهدافه في حملة الآن */
function aud_can_target(array $a): bool { return ($a['type'] ?? '') !== 'saved_targeting' && in_array($a['status'] ?? '', ['', 'ready', 'populating'], true) && (string)($a['id'] ?? $a['platformAudienceId'] ?? '') !== ''; }
/** يصلح مصدرًا للجمهور المشابه */
function aud_is_seed(array $a): bool { return !in_array($a['type'] ?? '', ['saved_targeting', 'lookalike'], true) && !in_array($a['status'] ?? '', ['too_small', 'error', 'expired'], true); }
function aud_ads_conn(array $t): bool { return (bool)preg_match('/ads$/', (string)($t['conn']['platform'] ?? '')); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $isCode = in_array($action, ['pixel_code', 'pixel_check', 'companies', 'people', 'camps'], true);
    $J = function (array $a) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
    $goTo = url('ad_audiences', array_filter(array_intersect_key($_GET, ['t' => 1, 'aq' => 1, 'at' => 1, 'as' => 1]), 'is_string')); if ($sel !== (string)($_GET['t'] ?? '')) $goTo = url('ad_audiences', ['t' => $sel]); // يبقى البحث والترتيب وموضع الصفحة بعد الحفظ
    try {
        if (!$z) throw new RuntimeException($err ?: t('خدمة الربط غير متاحة الآن.'));
        $tgt = null; foreach (aud_targets($z) as $t0) if ($t0['conn']['_id'] . '|' . $t0['acc']['id'] === $sel) $tgt = $t0; // حساب يملكه العضو فعلًا، لا ما يرسله المتصفح
        if (!$tgt) throw new RuntimeException(t('اختر حساب إعلانات متاحًا لك.'));
        $connId = (string)$tgt['conn']['_id']; $adAccId = (string)$tgt['acc']['id']; $plat = (string)($tgt['conn']['platform'] ?? '');
        // طلبات المنصة هنا قد تستغرق دقائق: تُغلق الجلسة أثناءها فلا تتوقف بقية صفحات العضو
        $auds = function () use ($z, $connId, $adAccId) { return sess_free(function () use ($z, $connId, $adAccId) { return ads_audiences($z, $connId, $adAccId); }); };
        $once = function (callable $fn) { return sess_free(function () use ($fn) { return ads_once((string)($_POST['once'] ?? ''), $fn); }); };
        $send = function (string $id, array $rows, int &$sent) use ($z) { return sess_free(function () use ($z, $id, $rows, &$sent) { return aud_send_users($z, $id, $rows, $sent); }); };
        // رفع توقف في منتصفه وقد طلب العضو التحديث اليومي: يُفعَّل بما وصل فعلًا، فيكمل الباقي في موعده. ما يُضاف للرسالة، أو فارغ
        $syncPart = function (string $aid, string $nm, array $rows, int $sent) use ($connId, $adAccId, $plat): string {
            if ($aid === '' || empty($_POST['from_crm']) || empty($_POST['sync'])) return '';
            try { $crm = []; foreach (aud_people_crm($_POST, $plat) as $r) $crm[aud_sync_h($r)] = 1; aud_sync_on($connId, $adAccId, $plat, $aid, $nm, aud_sync_seg($_POST), array_filter(array_slice(array_values($rows), 0, $sent), function ($r) use ($crm) { return isset($crm[aud_sync_h($r)]); })); return ' ' . t('فُعّل التحديث اليومي، وسيكمل إرسال الباقي في موعده.'); }
            catch (Throwable $e) { error_log('aud sync: ' . $e->getMessage()); return ' ' . t('لم يُفعّل التحديث اليومي. فعّله بإضافة العملاء إلى الجمهور مرة أخرى.'); }
        };
        if ($action === 'companies') {
            if (!can('ads.spend')) throw new RuntimeException(t('إدارة الجماهير والبيكسل تتطلب صلاحية إدارة الإنفاق الإعلاني.'));
            $co = aud_company_from((string)($_POST['co_source'] ?? ''), (int)($_POST['co_months'] ?? 12), (string)($_POST['co_country'] ?? ''), mb_substr(trim((string)($_POST['co_q'] ?? '')), 0, 80));
            $J(['ok' => true, 'n' => count($co), 'dom' => count(array_filter($co, function ($r) { return isset($r['domain']) || isset($r['linkedinPageUrl']); })), 'names' => array_map(function ($r) { return $r['name'] ?? $r['domain'] ?? $r['linkedinPageUrl']; }, array_slice($co, 0, 8))]);
        }
        if ($action === 'camps') { // حملات الحساب للاختيار منها
            if (!can('ads.spend')) throw new RuntimeException(t('إنشاء الجماهير يحتاج صلاحية الإعلانات. اطلبها من صاحب الشركة.'));
            $J(['ok' => true, 'list' => $plat === 'linkedinads' && !empty($_POST['pages']) ? array_map(function ($k, $v) { return [(string)$k, $v]; }, array_keys($pg = aud_li_pages($z)), $pg) : aud_camp_options($z, $plat, $adAccId)]);
        }
        if ($action === 'pixel_check') {
            foreach (ads_pixels($z, $connId, $adAccId) as $px) if ((string)($px['id'] ?? '') === (string)($_POST['tag'] ?? '')) { $lf = (string)($px['lastFiredTime'] ?? $px['lastFired'] ?? ''); $J(['ok' => true, 'fired' => $lf !== '', 'text' => $lf !== '' ? aud_px_last($lf) : t('لم تصل أي زيارة بعد. افتح موقعك في نافذة جديدة ثم أعد التحقق بعد دقائق.')]); }
            throw new RuntimeException(t('هذا الجمهور ليس ضمن الحساب المختار. حدّث الصفحة.'));
        }
        if ($action === 'people') { // عدد الشريحة قبل الرفع
            if (!can('ads.spend') || !can('crm.manage')) throw new RuntimeException(t('استخدام بيانات عملاء الشركة يتطلب صلاحية إدارة العملاء.'));
            $J(['ok' => true, 'n' => count(aud_people_crm($_POST, $plat))]);
        }
        if ($isCode) {
            $tag = (string)($_POST['tag'] ?? ''); if ($tag === '') throw new RuntimeException(t('اختر البيكسل.'));
            $tg = ads_pixel($z, $connId, $tag, $adAccId); $code = (string)($tg['code'] ?? '');
            $J($code !== '' ? ['ok' => true, 'code' => $code] : ['ok' => false, 'error' => t('لم ترسل المنصة كود تركيب لهذا البيكسل. انسخه من مدير الإعلانات.')]);
        }
        if (!can('ads.spend')) throw new RuntimeException(t('إدارة الجماهير والبيكسل تتطلب صلاحية إدارة الإنفاق الإعلاني.'));
        if ($action === 'pixel_create') {
            $pname = mb_substr(trim((string)($_POST['pixel_name'] ?? '')), 0, 100);
            if (!aud_px_create($plat)) throw new RuntimeException(t('لا تتيح هذه المنصة إنشاء بيكسل من هنا. أنشئه من مدير الإعلانات ثم حدّث الصفحة.'));
            if (mb_strlen($pname) < 3) throw new RuntimeException(t('اكتب اسمًا للبيكسل من ثلاثة أحرف على الأقل.'));
            // المنصة لا تمنع تكرار الاسم، والبيكسل لا يُحذف: نتحقق قبل الإنشاء، والرمز يمنع الضغط المزدوج
            if (array_filter(ads_pixels($z, $connId, $adAccId), function ($x) use ($pname) { return mb_strtolower(trim((string)($x['name'] ?? ''))) === mb_strtolower($pname); })) throw new RuntimeException(t('يوجد بيكسل بالاسم نفسه على هذا الحساب.'));
            [$s0] = $once(function () use ($z, $connId, $adAccId, $pname) { return ads_pixel_create($z, $connId, $adAccId, $pname); });
            if ($s0 === 'ok') { log_activity('ads.pixel_create', $pname); flash('success', t('تم إنشاء البيكسل. انسخ كود التركيب وضعه في موقعك.')); }
            else flash('error', $s0 === 'unknown' ? t('لم نتأكد من نتيجة الإنشاء السابق. راجع القائمة قبل المحاولة مرة أخرى.') : ($s0 === 'bad' ? t('انتهت صلاحية هذا النموذج ولم يُرسل شيء. حدّث الصفحة ثم أعد الإرسال.') : t('أُرسل هذا الطلب من قبل. راجع القائمة.')));
        } elseif ($action === 'delete') {
            $id = (string)($_POST['audience_id'] ?? ''); $hit = null;
            foreach ($auds() as $a) if ($id !== '' && (string)($a['id'] ?? '') === $id) $hit = $a; // ضمن هذا الحساب فقط
            if (!$hit) throw new RuntimeException(t('هذا الجمهور ليس ضمن الحساب المختار. حدّث الصفحة.'));
            if (($why = aud_del_why($hit, $plat)) !== '') throw new RuntimeException($why);
            sess_free(function () use ($z, $id) { ads_delete_audience($z, $id); }); try { aud_sync_off($id); } catch (Throwable $e) {}
            log_activity('ads.audience_delete', ($hit['name'] ?? '') . ' (' . $id . ')');
            flash('success', t('حُذف الجمهور «%s».', (string)($hit['name'] ?? $id)));
        } elseif ($action === 'delete_many') {
            $ids = array_values(array_unique(array_filter((array)($_POST['ids'] ?? []), 'is_string'))); if (!$ids || count($ids) > 20) throw new RuntimeException(t('اختر من جمهور واحد إلى 20 جمهورًا.'));
            $hits = []; foreach ($auds() as $a) if (in_array((string)($a['id'] ?? ''), $ids, true) && aud_del_why($a, $plat) === '') $hits[(string)$a['id']] = $a;
            if (count($hits) !== count($ids)) throw new RuntimeException(t('بعض الجماهير المختارة لا يمكن حذفها أو لم تعد موجودة، فلم نحذف شيئًا. حدّث الصفحة واختر من جديد.'));
            $okN = []; $bad = []; @set_time_limit(180);
            $left = $hits; sess_free(function () use ($z, $hits, &$left, &$okN, &$bad) { foreach ($hits as $id => $a) { unset($left[$id]); try { ads_delete_audience($z, (string)$id); $okN[] = (string)($a['name'] ?? $id); try { aud_sync_off((string)$id); } catch (Throwable $e) {} log_activity('ads.audience_delete', ($a['name'] ?? '') . ' (' . $id . ')'); } catch (ZernioException $ex) { $bad[] = '«' . ($a['name'] ?? $id) . '»: ' . ads_err($ex); if (count($bad) >= 3) break; } } });
            if ($okN) flash('success', t('حُذف %s من %s.', count($okN), count($hits)));
            if ($bad) flash('error', t('تعذّر حذف:') . ' ' . implode(' ', $bad) . ($left ? ' ' . t('توقفنا بعد ثلاثة أخطاء، فلم نحاول حذف: %s.', implode(lang() === 'ar' ? '، ' : ', ', array_map(function ($a) { return '«' . ($a['name'] ?? $a['id'] ?? '') . '»'; }, $left))) : ''));
        } elseif ($action === 'add_people') {
            $id = (string)($_POST['audience_id'] ?? ''); $hit = null; foreach ($auds() as $a) if ($id !== '' && (string)($a['id'] ?? '') === $id && ($a['type'] ?? '') === 'customer_list') $hit = $a;
            if (!$hit) throw new RuntimeException(t('هذا الجمهور ليس ضمن الحساب المختار. حدّث الصفحة.'));
            [$rows, $dropL, $unN0, $capd] = aud_people_collect($_POST, $_FILES, $plat); $sent = 0; @set_time_limit(120);
            try { $badN = $send($id, $rows, $sent); }
            catch (ZernioException $ex) { throw new RuntimeException(t('أُضيف %s من %s فقط: %s يمكنك تكرار الإضافة بأمان، فالمكرر لا يُحسب مرتين.', ads_num($sent), ads_num(count($rows)), ads_err($ex)) . $syncPart($id, (string)($hit['name'] ?? ''), $rows, $sent)); }
            log_activity('ads.audience_add', ($hit['name'] ?? '') . ' (' . $sent . ')');
            if (!empty($_POST['from_crm']) && !empty($_POST['sync'])) aud_sync_on($connId, $adAccId, $plat, $id, (string)($hit['name'] ?? ''), aud_sync_seg($_POST), aud_people_crm($_POST, $plat));
            flash('success', t('أُرسلت %s جهة اتصال إلى «%s». قد تستغرق المطابقة 48 ساعة.', ads_num($sent), (string)($hit['name'] ?? '')) . aud_people_notes($dropL, $unN0, $capd, $badN));
        } elseif ($action === 'set_companies') { // LinkedIn تستبدل القائمة كاملة ولا تضيف إليها
            $id = (string)($_POST['audience_id'] ?? ''); $hit = null; foreach ($auds() as $a) if ($id !== '' && (string)($a['id'] ?? '') === $id && ($a['type'] ?? '') === 'company_list') $hit = $a;
            if (!$hit) throw new RuntimeException(t('هذا الجمهور ليس ضمن الحساب المختار. حدّث الصفحة.'));
            $co = aud_company_form($_POST); sess_free(function () use ($z, $id, $co) { $z->request('POST', '/v1/ads/audiences/' . rawurlencode($id) . '/companies', [], ['companies' => $co]); });
            if (!empty($_POST['co_sync']) && !empty($_POST['co_source'])) aud_sync_on($connId, $adAccId, $plat, $id, (string)($hit['name'] ?? ''), aud_sync_co($_POST, $co), []); else aud_sync_off($id); // قائمة يدوية جديدة لا يمحوها تحديث قديم
            log_activity('ads.audience_companies', ($hit['name'] ?? '') . ' (' . count($co) . ')');
            flash('success', t('استُبدلت شركات «%s» بـ%s شركة. تستغرق المطابقة حتى 24 ساعة.', (string)($hit['name'] ?? ''), ads_num(count($co))));
        } elseif ($action === 'sync_off') {
            aud_sync_off((string)($_POST['audience_id'] ?? '')); log_activity('ads.audience_sync_off', (string)($_POST['audience_id'] ?? '')); flash('success', t('توقف التحديث. من في القائمة على المنصة باقٍ كما هو.'));
        } elseif ($action === 'erase') {
            if (!can('crm.manage')) throw new RuntimeException(t('استخدام بيانات عملاء الشركة يتطلب صلاحية إدارة العملاء.'));
            $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); $ph = trim((string)($_POST['phone'] ?? '')); $who = [];
            if ($em !== '') { if (!filter_var($em, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('البريد الإلكتروني غير صحيح.')); $who['email'] = $em; }
            if ($ph !== '') { if (($p1 = aud_phone($ph)) === '') throw new RuntimeException(t('رقم الجوال غير صحيح.')); $who['phone'] = $p1; }
            if (!$who) throw new RuntimeException(t('أدخل البريد أو الجوال.'));
            @set_time_limit(180);
            // حتى لا يعود مع التحديث اليومي أو الرفع القادم
            $mk = 0; $st = db()->prepare("SELECT id, email, phone, country FROM crm_leads WHERE workspace_id = ? AND unsub = 0 AND (LOWER(TRIM(email)) = ? OR (? <> '' AND RIGHT(REPLACE(REPLACE(phone, ' ', ''), '-', ''), 7) = ?))"); $st->execute([(int)ws('id'), $em !== '' ? $em : '-', $who['phone'] ?? '', substr($who['phone'] ?? '', -7)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l0) if (($em !== '' && mb_strtolower(trim((string)$l0['email'])) === $em) || (isset($who['phone']) && aud_phone((string)$l0['phone'], (string)$l0['country']) === $who['phone'])) { db()->prepare('UPDATE crm_leads SET unsub = 1 WHERE id = ? AND workspace_id = ?')->execute([(int)$l0['id'], (int)ws('id')]); $mk++; }
            [$okN, $badL] = (function () use ($z, $who) { $tg = aud_targets($z); return sess_free(function () use ($z, $tg, $who) { return aud_erase($z, $tg, $who); }); })(); log_activity('ads.audience_erase', $okN . ' / ' . ($okN + count($badL)));
            if ($badL) throw new RuntimeException(t('أُرسل طلب الإزالة إلى %s قائمة، وتعذّر في: %s. أعد المحاولة لاحقًا.', $okN, implode(lang() === 'ar' ? '، ' : ', ', array_slice($badL, 0, 5))));
            flash('success', $okN ? t('أُرسل طلب الإزالة إلى %s قائمة. إن لم يكن الشخص فيها فلا يتغير شيء.', $okN) . ($mk ? ' ' . t('ووُضع في بيانات العملاء كملغي الاشتراك.') : '') : t('لا توجد قوائم عملاء مرفوعة في حساباتك.') . ($mk ? ' ' . t('ووُضع في بيانات العملاء كملغي الاشتراك.') : ''));
        } elseif ($action === 'unsub_purge') {
            if (!can('crm.manage')) throw new RuntimeException(t('استخدام بيانات عملاء الشركة يتطلب صلاحية إدارة العملاء.'));
            $id = (string)($_POST['audience_id'] ?? ''); $hit = null; foreach ($auds() as $a) if ($id !== '' && (string)($a['id'] ?? '') === $id && ($a['type'] ?? '') === 'customer_list') $hit = $a;
            if (!$hit) throw new RuntimeException(t('هذا الجمهور ليس ضمن الحساب المختار. حدّث الصفحة.'));
            $us = aud_unsub_rows($plat); if (!$us) throw new RuntimeException(t('لا يوجد من ألغى الاشتراك.'));
            @set_time_limit(120); sess_free(function () use ($z, $us, $id) { foreach (array_chunk($us, 10000) as $ch) $z->request('DELETE', '/v1/ads/audiences/' . rawurlencode($id) . '/users', [], ['users' => $ch]); }); // تكراره آمن: من ليس في القائمة يُتجاهل
            log_activity('ads.audience_unsub', ($hit['name'] ?? '') . ' (' . count($us) . ')');
            flash('success', t('طلبنا من المنصة إزالة %s ممن ألغوا الاشتراك من «%s». قد يستغرق ذلك بعض الوقت، ومن ليس في القائمة يُتجاهل.', ads_num(count($us)), (string)($hit['name'] ?? '')));
        } elseif ($action === 'create') {
            // القيم تُحفظ حتى لا تضيع إن رُفض الطلب
            $_SESSION['aud_old'] = ['w' => (int)ws('id'), 't' => $sel] + array_map(function ($v) { return mb_substr((string)$v, 0, 20000); }, array_filter(array_intersect_key($_POST, array_flip(['name', 'type', 'days', 'pixel_id', 'event', 'url_contains', 'crm_stage', 'crm_src', 'crm_new', 'crm_idle', 'source', 'source_id', 'source_audience', 'country', 'ratio', 'size', 'li_source', 'li_trigger', 'li_days', 'tt_source', 'tt_event', 'tt_days', 'pin_by', 'eng_ids', 'companies', 'co_source', 'co_months', 'co_country', 'co_q', 'match_type', 'urls', 'three', 'three_only'])), 'is_scalar'));
            $type = (string)($_POST['type'] ?? ''); $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 200); $isM = ads_is_meta($plat);
            $days = (int)($_POST['days'] ?? 30); $maxD = aud_max_days($plat, $type);
            $p = ['accountId' => $connId, 'adAccountId' => $adAccId, 'name' => $name, 'type' => $type]; $lookLeft = [];
            $bad = null; $rows = []; $dropL = []; $unN0 = 0; $capd = false;
            if (!aud_ads_conn($tgt) && !$isM) $bad = t('هذا الحساب مربوط للنشر فقط. اربط إضافة الإعلانات أولًا.');
            elseif (mb_strlen($name) < 3) $bad = t('اكتب اسمًا للجمهور من ثلاثة أحرف على الأقل.');
            elseif (!in_array($type, aud_types_for($plat), true)) $bad = t('هذه المنصة لا تدعم هذا النوع من الجماهير.');
            elseif (in_array($type, ['website', 'meta_engagement'], true) && ($days < 1 || $days > $maxD)) $bad = t('عدد الأيام يجب أن يكون بين 1 و%s.', $maxD);
            elseif ($type === 'website') {
                $p['retentionDays'] = $days;
                if ($plat !== 'googleads') {
                    $p['pixelId'] = trim((string)($_POST['pixel_id'] ?? ''));
                    if (!in_array($p['pixelId'], array_map(function ($x) { return (string)($x['id'] ?? ''); }, ads_pixels($z, $connId, $adAccId)), true)) $bad = t('اختر بيكسل من هذا الحساب.');
                }
                if ($plat === 'tiktokads') {
                    if (!in_array($days, aud_tt_days(), true)) $bad = t('المدد المتاحة على TikTok: %s يومًا. اختر واحدة منها.', implode('، ', aud_tt_days())); // لا نغيّر ما اختاره بصمت
                    $ev = (string)($_POST['event'] ?? ''); if ($ev !== '') { if (isset(aud_tt_events()[$ev])) $p['event'] = $ev; else $bad = t('اختر حدثًا من القائمة.'); }
                }
                if ($plat === 'redditads') { $ev = (string)($_POST['event'] ?? ''); if ($ev !== '') { if (isset(aud_rd_events()[$ev])) $p['event'] = $ev; else $bad = t('اختر حدثًا من القائمة.'); } }
                $u = mb_substr(trim((string)($_POST['url_contains'] ?? '')), 0, 300);
                if ($u !== '' && !in_array($plat, ['pinterestads', 'redditads'], true)) $p['urlContains'] = $u;
            } elseif ($type === 'company_list') {
                $co = aud_company_form($_POST);
                $p['companies'] = $co;
            } elseif ($type === 'website_retargeting') {
                $mt = (string)($_POST['match_type'] ?? 'CONTAINS'); if (!isset(aud_url_match()[$mt])) $mt = 'CONTAINS';
                foreach (array_slice(array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['urls'] ?? ''))), 'strlen'))), 0, 50) as $x) {
                    if (in_array($mt, ['EXACT', 'STARTS_WITH'], true) && !preg_match('~^https?://[^/\s]+\.[^/\s]+~i', $x)) { $bad = t('اكتب الرابط كاملًا مع https في «%s».', mb_substr($x, 0, 60)); break; }
                    if (preg_match('/\s/u', $x) || strlen($x) > 1000) { $bad = t('القيمة «%s» غير صحيحة.', mb_substr($x, 0, 60)); break; }
                    $p['matchRules'][] = ['matchType' => $mt, 'matchValue' => $x];
                }
                if (!$bad && empty($p['matchRules'])) $bad = t('أدخل رابطًا واحدًا على الأقل من موقعك.');
            } elseif ($type === 'customer_list') {
                [$rows, $dropL, $unN0, $capd] = aud_people_collect($_POST, $_FILES, $plat);
            } elseif ($type === 'meta_engagement') {
                $p['engagementSource'] = ($_POST['source'] ?? '') === 'instagram' ? 'instagram' : 'page';
                $p['sourceId'] = trim((string)($_POST['source_id'] ?? ''));
                $p['retentionDays'] = $days;
                if (!preg_match('/^\d{5,25}$/', $p['sourceId'])) $bad = t('رقم الصفحة أو الحساب أرقام فقط، وتجده في إعدادات الصفحة.');
            } elseif (in_array($type, ['engagement', 'tiktok_engagement', 'pinterest_engagement'], true)) {
                [$ep, $bad] = aud_eng_payload($type, $_POST); $p += $ep;
            } elseif ($type === 'lookalike') {
                $p['sourceAudienceId'] = trim((string)($_POST['source_audience'] ?? '')); $p['country'] = strtoupper(trim((string)($_POST['country'] ?? '')));
                if (in_array($plat, ['tiktokads', 'googleads'], true)) $p['size'] = in_array($_POST['size'] ?? '', ['narrow', 'balanced', 'broad'], true) ? $_POST['size'] : 'narrow';
                else $p['ratio'] = max(1, min($plat === 'pinterestads' ? 10 : 20, (int)($_POST['ratio'] ?? 1))) / 100;
                $src = array_filter($auds(), function ($a) use ($p) { return $p['sourceAudienceId'] !== '' && aud_is_seed($a) && (string)($a['id'] ?? $a['platformAudienceId'] ?? '') === $p['sourceAudienceId']; });
                if (!$src) $bad = t('اختر جمهورًا أصليًا من هذا الحساب.');
                elseif ($plat === 'pinterestads' && !in_array($p['country'], AUD_PIN_LOOK, true)) $bad = t('تنشئ Pinterest الجمهور المشابه في الولايات المتحدة وكندا وبريطانيا فقط.');
                elseif (!in_array($p['country'], ads_iso(), true)) $bad = t('اختر الدولة من القائمة.');
            }
            // بعد انقطاع قد يكون الجمهور أُنشئ: الاسم نفسه يمنع نسخة ثانية ورفع القائمة مرتين
            $three = $type === 'lookalike' && isset($p['ratio']) && !empty($_POST['three']) ? (array_values(array_intersect([1, 3, 5], array_map('intval', explode(',', is_string($_POST['three_only'] ?? null) ? $_POST['three_only'] : '')))) ?: [1, 3, 5]) : []; // ثلاثة أحجام للمقارنة
            $names = $three ? array_map(function ($k) use ($name) { return mb_substr($name, 0, 190) . ' ' . $k . '%'; }, $three) : [$name];
            if (!$bad && array_filter($auds(), function ($a) use ($names) { return in_array(mb_strtolower(trim((string)($a['name'] ?? ''))), array_map('mb_strtolower', $names), true); })) $bad = t('يوجد جمهور بالاسم نفسه على هذا الحساب. راجعه في القائمة أو اختر اسمًا آخر.');
            if ($bad) throw new RuntimeException($bad);
            [$s0, $res] = $once(function () use ($z, $p, $three, $names) {
                if (!$three) return ads_create_audience($z, $p);
                $ok = []; foreach ($three as $i => $k) {
                    try { $res = ads_create_audience($z, ['name' => $names[$i], 'ratio' => $k / 100] + $p); $ok[] = $k . '%'; }
                    catch (Throwable $ex) { if (!$ok) throw $ex; return $res + ['_ok' => $ok, '_err' => ads_unknown($ex) ? t('انقطع الاتصال ولم نتأكد من الباقي. راجع القائمة قبل المحاولة مرة أخرى.') : ads_err($ex)]; }
                }
                return $res + ['_ok' => $ok];
            });
            if ($s0 !== 'ok') throw new RuntimeException($s0 === 'unknown' ? t('لم نتأكد من نتيجة الإنشاء السابق. راجع القائمة قبل المحاولة مرة أخرى.') : ($s0 === 'bad' ? t('انتهت صلاحية هذا النموذج ولم يُرسل شيء. حدّث الصفحة ثم أعد الإرسال.') : t('أُرسل هذا الطلب من قبل. راجع القائمة.')));
            $_SESSION['aud_hl'] = [(string)($res['audience']['id'] ?? $res['audience']['_id'] ?? ''), time()];
            log_activity('ads.audience_create', $type . ': ' . $name . ($rows ? ' (' . count($rows) . ')' : ''));
            if (!empty($p['companies']) && !empty($_POST['co_sync']) && !empty($_POST['co_source']) && ($aid0 = (string)($res['audience']['id'] ?? $res['audience']['_id'] ?? '')) !== '') aud_sync_on($connId, $adAccId, $plat, $aid0, $name, aud_sync_co($_POST, $p['companies']), []);
            if (!empty($p['companies'])) flash('success', t('أُنشئ الجمهور وأُرسلت %s شركة. تستغرق المطابقة حتى 48 ساعة.', ads_num(count($p['companies']))) . (count($p['companies']) < 1000 ? ' ' . t('تنصح LinkedIn بألف شركة أو أكثر، فقد لا يكفي العدد لعرض الإعلان.') : ''));
            elseif ($three) { if (empty($res['_err'])) flash('success', t('أُنشئت الجماهير المشابهة: %s. عند جاهزيتها اخترها معًا من «المزيد» وأنشئ حملة تقارن بينها.', implode(lang() === 'ar' ? '، ' : ', ', $res['_ok']))); else { $lookLeft = array_values(array_filter($three, function ($k) use ($res) { return !in_array($k . '%', $res['_ok'], true); })); flash('error', t('أُنشئ %s فقط. %s', implode(lang() === 'ar' ? '، ' : ', ', $res['_ok']), $res['_err']) . ' ' . t('أبقينا النموذج كما هو لإنشاء الناقص وحده: %s.', implode(lang() === 'ar' ? '، ' : ', ', array_map(function ($k) { return $k . '%'; }, $lookLeft)))); } }
            elseif (!$rows) flash('success', t('أُنشئ الجمهور. قد يستغرق امتلاؤه بعض الوقت.'));
            else {
                $aid = (string)($res['audience']['id'] ?? $res['audience']['_id'] ?? ''); $sent = 0;
                if ($aid === '') throw new RuntimeException(t('أُنشئ الجمهور، لكن المنصة لم تُعد رقمه فلم تُرفع القائمة. حدّث الصفحة وراجعه.'));
                try { $badN = $send($aid, $rows, $sent); }
                catch (ZernioException $ex) {
                    if ($sent === 0 && !ads_unknown($ex)) { // لا نترك جمهورًا فارغًا
                        try { sess_free(function () use ($z, $aid) { ads_delete_audience($z, $aid); }); throw new RuntimeException(t('تعذّر رفع القائمة فحُذف الجمهور الفارغ: %s', ads_err($ex))); } catch (ZernioException $e2) {}
                    }
                    if (ads_unknown($ex)) throw new RuntimeException(t('أُنشئ الجمهور ووصل %s من %s جهة اتصال، ثم انقطع الاتصال ولم نتأكد من الباقي. راجع حجم الجمهور خلال 48 ساعة، ولا تنشئه مرة أخرى قبل ذلك.', ads_num($sent), ads_num(count($rows))) . $syncPart($aid, $name, $rows, $sent));
                    throw new RuntimeException(t('أُنشئ الجمهور ورُفع %s من %s جهة اتصال فقط: %s', ads_num($sent), ads_num(count($rows)), ads_err($ex)) . $syncPart($aid, $name, $rows, $sent));
                }
                flash('success', t('أُنشئ الجمهور وأُرسلت %s جهة اتصال للمطابقة. قد تستغرق المطابقة 48 ساعة، والعدد النهائي يكون أقل عادة.', ads_num($sent)) . aud_people_notes($dropL, $unN0, $capd, $badN) . (($mn = aud_min_match($plat)) && count($rows) < $mn ? ' ' . t('القائمة أقل من %s، وهو الحد الأدنى للإعلان عليها.', ads_num($mn)) : ''));
            }
            if ($rows && !empty($_POST['from_crm']) && !empty($_POST['sync'])) aud_sync_on($connId, $adAccId, $plat, $aid, $name, aud_sync_seg($_POST), aud_people_crm($_POST, $plat));
            if ($lookLeft) $_SESSION['aud_old'] = ['three_only' => implode(',', $lookLeft), 'three' => '1'] + (array)($_SESSION['aud_old'] ?? []); else unset($_SESSION['aud_old']); // الناقص وحده يبقى في النموذج
        } else throw new RuntimeException(t('طلب غير صحيح.'));
    } catch (Throwable $ex) {
        $m = !$isCode && $ex instanceof ZernioException && ads_unknown($ex) ? t('انقطع الاتصال قبل أن تؤكد المنصة النتيجة. راجع القائمة أدناه قبل أن تكرر الطلب، فقد يكون نُفّذ.') : ads_err($ex);
        if ($isCode) $J(['ok' => false, 'error' => $m]);
        flash('error', $m);
    }
    redirect($goTo);
}

$targets = [];
$audiences = [];
$needAds = false; $audCut = false;
$pixels = []; $pixelErr = null;
$apiError = null;
$current = null; $accErrs = [];
if ($z) {
    try {
        $targets = aud_targets($z, $accErrs);
        foreach ($targets as $t) {
            if ($t['conn']['_id'] . '|' . $t['acc']['id'] === $sel) $current = $t;
        }
        if (!$current && $sel !== '') { [, $selAcc] = array_pad(explode('|', $sel), 2, ''); foreach ($targets as $t) if ((string)$t['acc']['id'] === $selAcc) $current = $t; }
        if (!$current && $sel === '' && in_array($_GET['co'] ?? '', ['awards', 'agencies', 'competitors'], true)) foreach ($targets as $t) if (strpos((string)($t['conn']['platform'] ?? ''), 'linkedin') === 0 && (!$current || (!aud_ads_conn($current) && aud_ads_conn($t)))) $current = $t; // قوائم الشركات على LinkedIn وحده
        if (!$current && $targets) {
            $current = $targets[0];
            $sel = $current['conn']['_id'] . '|' . $current['acc']['id'];
        }
        $needAds = $current && !aud_ads_conn($current) && !ads_is_meta((string)($current['conn']['platform'] ?? ''));
        if ($current) $sel = $current['conn']['_id'] . '|' . $current['acc']['id'];
        if ($current && !$needAds && method_exists($z, 'prefetch')) try { $z->prefetch([['/v1/accounts/' . rawurlencode((string)$current['conn']['_id']) . '/tracking-tags', ['adAccountId' => (string)$current['acc']['id']]], ['/v1/ads/audiences', ['accountId' => (string)$current['conn']['_id'], 'adAccountId' => (string)$current['acc']['id']]]]); } catch (Throwable $e) {} // معًا بدل واحد بعد الآخر
        if ($current && !$needAds) { try { $pixels = ads_pixels($z, $current['conn']['_id'], (string)$current['acc']['id']); } catch (ZernioException $ex) { $pixelErr = ads_err($ex); } }
        $fx = getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/ad_audiences.json' : '';
        if ($fx && is_file($fx)) {
            $audiences = json_decode((string)file_get_contents($fx), true) ?: [];
        } elseif ($current && !$needAds) {
            $audiences = ads_audiences($z, $current['conn']['_id'], (string)$current['acc']['id'], $audCut);
        }
    } catch (ZernioException $ex) {
        $apiError = ads_err($ex);
    }
}

render(t('الجماهير'), 'ad_audiences', function () use ($z, $apiError, $targets, $current, $sel, $audiences, $pixels, $pixelErr, $needAds, $accErrs, $audCut) {
    if (!$z) { no_api_box(); return; }
    $types = ['customer_list' => t('قائمة عملاء'), 'website' => t('زوار الموقع'), 'lookalike' => t('جمهور مشابه'),
        'meta_engagement' => t('اتفاعلوا مع الصفحة'), 'engagement' => t('تفاعل'), 'saved_targeting' => t('استهداف محفوظ'),
        'company_list' => t('قائمة شركات'), 'website_retargeting' => t('زوار الموقع'), 'tiktok_engagement' => t('تفاعل'), 'pinterest_engagement' => t('تفاعل'), 'reddit_engagement' => t('تفاعل'), 'third_party' => t('جمهور جاهز من Reddit'), 'in_market' => t('جمهور جاهز من Reddit')];
    $hl = (int)($_SESSION['aud_hl'][1] ?? 0) > time() - 60 ? (string)$_SESSION['aud_hl'][0] : ''; // جمهور أُنشئ الآن: نميّزه دقيقة، لأن الصفحة تُحمّل مرتين بعد الحفظ
    $old = $_SESSION['aud_old'] ?? null; unset($_SESSION['aud_old']); if (!is_array($old) || ($old['w'] ?? 0) !== (int)ws('id') || ($old['t'] ?? '') !== $sel) $old = null;
    $isMeta = $current && ads_is_meta($current['conn']['platform'] ?? '');
    $plat = (string)($current['conn']['platform'] ?? ''); $allowed = aud_types_for($plat); $coSrc = is_string($_GET['co'] ?? null) && $_GET['co'] !== 'crm' ? (string)(aud_company_sources()[$_GET['co']] ?? '') : ''; // جاء من صفحة الترسيات: نفتح النموذج جاهزًا
    if (($_GET['from'] ?? '') === 'mail' && !$old && can('ads.spend') && $current && !$needAds && in_array('customer_list', $allowed, true)) $old = ['w' => (int)ws('id'), 't' => $sel, 'type' => 'customer_list', 'name' => t('عملاء البريد المشترك')]; // العناوين تصل من صفحة البريد عبر المتصفح، ولا تُحفظ هنا
    if ($coSrc !== '' && !$old && can('ads.spend') && $current && !$needAds && in_array('company_list', $allowed, true)) $old = ['w' => (int)ws('id'), 't' => $sel, 'type' => 'company_list', 'co_source' => (string)$_GET['co'], 'co_months' => '12', 'name' => $coSrc]; elseif ($coSrc !== '' && $old === null && can('ads.spend')) $coNo = true;
    $crmN = 0; if (can('crm.manage') && can('ads.spend') && !$needAds) { [$sw, $sp] = aud_seg([], $plat); $st = db()->prepare("SELECT 1 FROM crm_leads WHERE $sw LIMIT 1"); $st->execute($sp); $crmN = (int)$st->fetchColumn(); } // وجود عملاء فقط؛ العدد يُحسب عند اختيارهم
    $use = $audiences ? aud_usage() : []; $syn = $audiences ? aud_syncs() : []; $grow = $audiences ? aud_sizes($sel, $audiences) : [];
    $unN = 0; if (can('crm.manage') && can('ads.spend') && array_filter($audiences, function ($a) { return ($a['type'] ?? '') === 'customer_list'; })) $unN = count(aud_unsub_rows($plat));
    ?>
    <div class="space-y-5">
      <?php if (!empty($coNo)): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e(t('استهداف موظفي شركات محددة متاح على LinkedIn Ads فقط. اربط حساب LinkedIn Ads أو اختره من الأعلى.')) ?></p><?php endif; ?>

      <?php if ($apiError) error_box($apiError); ?>
      <?php foreach ($accErrs as $ae): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e($ae) ?></p><?php endforeach; ?>
      <?php if (!$targets && !$apiError): ads_empty_state(); elseif ($targets): ?>
<?php $curT = null; foreach ($targets as $t0) if ($t0['conn']['_id'] . '|' . $t0['acc']['id'] === $sel) $curT = $t0; $byPf = []; foreach ($targets as $t0) $byPf[(string)($t0['conn']['platform'] ?? '')][] = $t0;
        $nReady = 0; $maxA = 0; foreach ($audiences as $a0) { if (($a0['status'] ?? '') === 'ready') { $nReady++; if (($a0['type'] ?? '') !== 'saved_targeting') $maxA = max($maxA, (float)($a0['size'] ?? 0)); } } ?>
      <div class="ui-head">
        <button type="button" class="af-btn on !h-11" aria-haspopup="dialog" onclick="document.getElementById('aud-acc').showModal()"><span class="af-ics"><span><?= platform_icon((string)($curT['conn']['platform'] ?? ''), 'w-4 h-4') ?></span></span><span class="truncate"><?= e($curT ? ($curT['acc']['name'] ?? $curT['acc']['id']) : t('حساب الإعلانات')) ?></span><?= ui_icon('chevron-down', 'w-3.5 h-3.5 opacity-60') ?></button>
        <?php if (can('ads.spend') && !$needAds): ?><button type="button" class="btn-primary !h-11" onclick="audOpen()"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('جمهور جديد')) ?></button><?php endif; ?>
      </div>
      <dialog id="aud-acc" data-wait-t="<?= e(t('جارٍ فتح الحساب...')) ?>" class="af-dlg" aria-label="<?= e(t('حساب الإعلانات')) ?>" onclick="if(event.target===this)this.close()">
        <form method="get" class="af-form"><input type="hidden" name="p" value="ad_audiences">
          <header class="af-head"><div><b><?= e(t('حساب الإعلانات')) ?></b><small><?= e(t('اختر الحساب الذي تدير جماهيره')) ?></small></div><button type="button" class="af-x" aria-label="<?= e(t('إغلاق')) ?>" onclick="this.closest('dialog').close()">✕</button></header>
          <div class="af-body">
            <?php foreach ($byPf as $pfk => $ts): ?>
              <section class="af-grp">
                <div class="af-pf"><span class="af-pfi"><?= platform_icon($pfk, 'w-5 h-5') ?></span><b><?= e(ads_platform_label($pfk)) ?></b><em><?= e(t('%s حساب', count($ts))) ?></em></div>
                <?php foreach ($ts as $t0): $val = $t0['conn']['_id'] . '|' . $t0['acc']['id']; ?>
                  <label class="af-acc"><input type="radio" name="t" value="<?= e($val) ?>" <?= $val === $sel ? 'checked' : '' ?> ><span class="min-w-0"><b class="truncate"><?= e($t0['acc']['name'] ?? $t0['acc']['id']) ?></b><small dir="ltr"><?= e($t0['acc']['id'] . (!empty($t0['acc']['currency']) ? ' · ' . $t0['acc']['currency'] : '')) ?></small></span></label>
                <?php endforeach; ?>
              </section>
            <?php endforeach; ?>
          </div>
          <footer class="af-foot"><button class="btn-primary ms-auto"><?= e(t('عرض الجماهير')) ?></button></footer>
        </form>
      </dialog>
      <?php if (!$needAds && ($audiences || $apiError)): ?>
      <div class="ui-kpis">
        <div class="ui-kpi"><span><?= e(t('الجماهير')) ?></span><b><?= $apiError ? '-' : count($audiences) ?></b></div>
        <div class="ui-kpi"><span><?= e(t('جاهز للإعلان')) ?></span><b><?= $apiError ? '-' : $nReady ?></b></div>
        <div class="ui-kpi"><span><?= e(t('أكبر جمهور')) ?></span><b dir="ltr" class="text-start"><?= $apiError || !$maxA ? '-' : e(ads_num($maxA)) ?></b><span><?= e(t('لا نجمع الأحجام لأن الجماهير تتداخل')) ?></span></div>
        <div class="ui-kpi"><span><?= e(t('البيكسل')) ?></span><b><?= $pixelErr || $apiError ? '-' : count($pixels) ?></b></div>
      </div>
      <?php endif; ?>

      <?php if ($needAds): ?>
      <section class="card p-6 text-center">
        <h2 class="font-bold text-ink-900"><?= e(t('هذا الحساب مربوط للنشر فقط')) ?></h2>
        <p class="text-sm text-ink-600 mt-2 max-w-xl mx-auto"><?= e(t('البيكسل والجماهير المخصصة تحتاج ربط إضافة الإعلانات للمنصة نفسها (مثل LinkedIn Ads)، وليس حساب النشر. اربطها مرة واحدة من هنا ثم ارجع لهذه الصفحة.')) ?></p>
        <div class="mt-4 text-start"><?php ads_connect_buttons(); ?></div>
      </section>
      <?php else: ?>
      <?php ob_start(); ?>
      <!-- البيكسل: تتبع زوار موقعك (أساس جمهور «زوار الموقع» وقياس التحويلات) -->
      <details class="card p-5 aud-px" id="px-card" data-t="<?= e($sel) ?>"<?= !$pixels && !$pixelErr && !$apiError && !$audiences ? ' open' : '' ?>>
        <summary class="flex flex-wrap items-center justify-between gap-2 cursor-pointer list-none">
          <h2 class="font-bold text-ink-900"><?= e(t('البيكسل')) ?> <span class="text-xs font-normal text-ink-500"><?= e(array_intersect(['website', 'website_retargeting'], $allowed) ? t('يتتبع زوار موقعك عشان تعمل لهم جمهور وتقيس نتايج إعلاناتك') : t('يقيس نتائج إعلاناتك على موقعك')) ?></span></h2>
        </summary>
        <?php if (can('ads.spend') && !$pixelErr && aud_px_create($plat)): ?><button type="button" class="btn-ghost !text-sm mt-3" data-px-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('إنشاء Pixel جديد')) ?></button><?php endif; ?>
        <?php if ($pixelErr): ?><p class="text-xs text-amber-700"><?= e(t('تعذّر جلب البيكسلات: %s', $pixelErr)) ?></p><?php endif; ?>
        <?php if (!$pixels && !$pixelErr): ?><p class="text-sm text-ink-500"><?= e(aud_px_create($plat) ? t('لا يوجد Pixel على حساب الإعلانات ده. أنشئ واحدًا من هنا وركّب كوده في موقعك.') : t('لا يوجد بيكسل على هذا الحساب. أنشئه من مدير الإعلانات ثم حدّث الصفحة.')) ?></p><?php endif; ?>
        <div class="divide-y divide-ink-100">
          <?php foreach ($pixels as $px): $pid = (string)($px['id'] ?? ''); $st = (string)($px['status'] ?? ''); $lf = (string)($px['lastFiredTime'] ?? $px['lastFired'] ?? ''); ?>
            <div class="py-2.5 flex flex-wrap items-center gap-3" data-px="<?= e($pid) ?>">
              <span class="w-2 h-2 rounded-full <?= $st === 'active' ? 'bg-lime-500' : 'bg-ink-300' ?>" title="<?= e($st === 'active' ? t('نشط') : t('غير نشط')) ?>"></span>
              <div class="min-w-0 flex-1"><b class="text-sm text-ink-900" dir="auto"><?= e((string)($px['name'] ?? $pid)) ?></b>
                <button type="button" class="block font-mono text-xs text-ink-600 hover:text-brand-700" dir="ltr" data-px-id title="<?= e(t('انسخ الـ ID')) ?>" aria-label="<?= e(t('انسخ الـ ID')) ?>: <?= e($pid) ?>"><?= e($pid) ?></button></div>
              <span class="text-xs text-ink-600"><?= e($st === 'active' ? t('نشط') : t('غير نشط')) ?></span>
              <span data-px-last class="text-xs <?= $lf !== '' ? 'text-ink-600' : 'text-amber-700' ?>"><?= $lf !== '' ? e(aud_px_last($lf)) : e(t('لم يسجّل أي زيارة بعد')) ?></span>
              <button type="button" class="btn-ghost !text-xs" data-px-check="<?= e($pid) ?>"><?= e(t('تحقق الآن')) ?></button>
              <button type="button" class="btn-ghost !text-xs" data-px-code="<?= e($pid) ?>"><?= e(t('كود التركيب')) ?></button>
            </div>
          <?php endforeach; ?>
        </div>
        <div id="px-codebox" class="hidden mt-3"><textarea readonly rows="7" aria-label="<?= e(t('كود التركيب')) ?>" class="input font-mono text-[11px]" dir="ltr" id="px-code"></textarea>
          <div class="flex items-center gap-2 mt-2"><button type="button" class="btn-primary !text-xs" id="px-copy"><?= e(t('انسخ الكود')) ?></button></div>
          <h3 class="label mt-4"><?= e(t('أين تضعه؟')) ?></h3>
          <div class="divide-y divide-ink-100 rounded-xl border border-ink-200 text-sm">
            <?php foreach (['WordPress' => t('ثبّت إضافة WPCode، ثم افتح Code Snippets ثم Header & Footer، والصق الكود في خانة Header واحفظ.'), 'Shopify' => t('افتح Online Store ثم Themes، واختر Edit code من قائمة القالب، وافتح theme.liquid والصق الكود قبل </head>.'), 'Google Tag Manager' => t('أنشئ Tag جديدًا من نوع Custom HTML، والصق الكود، واختر المشغّل All Pages، ثم اضغط Submit.'), t('سلة أو زد') => t('ابحث في إعدادات المتجر عن قسم التتبع أو الأكواد المخصصة، وضع الكود في رأس الصفحة. إن طلب المتجر رقم الـ Pixel فقط فانسخه من الأعلى.'), t('موقع مبرمج') => t('أرسل الكود إلى المبرمج ليضعه داخل <head> في كل الصفحات.')] as $k => $v): ?>
            <details class="px-3 py-2"><summary class="cursor-pointer font-medium text-ink-900" dir="auto"><?= e($k) ?></summary><p class="text-ink-600 mt-1"><?= e($v) ?></p></details><?php endforeach; ?>
          </div></div>
        <?php if (can('ads.spend') && aud_px_create($plat)): ?>
        <form method="post" data-fx-reload id="px-newform" class="hidden mt-3 flex flex-wrap items-end gap-2" data-confirm="<?= e(t('البيكسل لا يمكن حذفه بعد إنشائه على أي منصة. تريد المتابعة؟')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="pixel_create"><input type="hidden" name="once" value="<?= bin2hex(random_bytes(12)) ?>"><input type="hidden" name="t" value="<?= e($sel) ?>">
          <div class="flex-1 min-w-[12rem]"><label class="label" for="px-name"><?= e(t('اسم البيكسل')) ?></label><input id="px-name" name="pixel_name" class="input" required minlength="3" maxlength="100" value="<?= e(ws('name') . ' - ' . t('الموقع')) ?>"></div>
          <button class="btn-primary"><?= e(t('إنشاء')) ?></button>
        </form>
        <?php endif; ?>
      </details>

      <?php $pxH = ob_get_clean(); ?>
      <?php if (can('ads.spend') && can('crm.manage')): ?>
      <dialog id="aud-erase" class="af-dlg" aria-labelledby="aud-er-t" onclick="if(event.target===this)this.close()"><form method="post" class="af-form" data-fx-reload>
        <?= csrf_field() ?><input type="hidden" name="action" value="erase"><input type="hidden" name="t" value="<?= e($sel) ?>">
        <header class="af-head"><div><b id="aud-er-t"><?= e(t('إزالة شخص من كل القوائم')) ?></b><small><?= e(t('لمن طلب عدم استخدام بياناته')) ?></small></div><button type="button" class="af-x" aria-label="<?= e(t('إغلاق')) ?>" onclick="this.closest('dialog').close()">✕</button></header>
        <div class="af-body space-y-3">
          <div><label class="label" for="aud-e1"><?= e(t('البريد الإلكتروني')) ?></label><input id="aud-e1" name="email" type="email" class="input" dir="ltr" autocomplete="off"></div>
          <div><label class="label" for="aud-e2"><?= e(t('الجوال')) ?></label><input id="aud-e2" name="phone" type="tel" class="input" dir="ltr" autocomplete="off"></div>
          <p class="text-xs text-ink-600"><?= e(t('نطلب إزالته من قوائم العملاء في كل حسابات الإعلانات المربوطة، ونضعه في بيانات العملاء كملغي الاشتراك فلا يُرسل مرة أخرى. لا يُحذف من بيانات العملاء.')) ?></p>
        </div><footer class="af-foot"><button class="btn-primary ms-auto"><?= e(t('إزالة')) ?></button></footer></form></dialog>
      <?php endif; ?>
      <div class="aud-wrap">
      <section class="card overflow-hidden">
        <div class="p-4 border-b border-ink-200 flex flex-wrap items-center gap-2">
          <h2 class="font-bold text-ink-900 me-auto"><?= e(t('الجماهير المخصصة')) ?> <span class="text-ink-500 font-normal text-sm">(<span id="aud-count"><?= count($audiences) ?></span>)</span></h2>
          <?php if ($audiences): ?>
          <input id="aud-q" type="search" class="input !py-1.5 w-52 text-sm" placeholder="<?= e(t('ابحث في الجماهير...')) ?>" aria-label="<?= e(t('ابحث في الجماهير...')) ?>">
          <details class="aud-more"><summary class="btn-ghost text-sm"><?= e(t('المزيد')) ?></summary><div>
            <?php if (can('ads.spend') && count($audiences) > 1): ?><button type="button" id="aud-multi"><?= e(t('اختيار أكثر من جمهور')) ?></button><?php endif; ?>
            <button type="button" id="aud-csv"><?= e(t('تصدير القائمة')) ?></button>
            <?php if (can('ads.spend') && can('crm.manage')): ?><button type="button" aria-haspopup="dialog" onclick="document.getElementById('aud-erase').showModal()"><?= e(t('إزالة شخص من كل القوائم')) ?></button><?php endif; ?>
            <button type="button" id="aud-help" class="aud-kb"><?= e(t('اختصارات لوحة المفاتيح')) ?></button>
          </div></details>
          <div id="aud-chips" class="w-full flex flex-wrap gap-1.5"></div>
          <?php endif; ?>
        </div>
        <?php if (!$audiences): ?>
          <?php $st0 = $apiError || !can('ads.spend') ? [] : array_intersect_key(['meta_engagement' => ['heart', t('من تفاعلوا معك'), t('تابعوك أو تفاعلوا مع منشوراتك وإعلاناتك')], 'engagement' => ['heart', t('من تفاعلوا معك'), t('تابعوك أو تفاعلوا مع منشوراتك وإعلاناتك')], 'tiktok_engagement' => ['heart', t('من تفاعلوا معك'), t('تابعوك أو تفاعلوا مع منشوراتك وإعلاناتك')], 'pinterest_engagement' => ['heart', t('من تفاعلوا معك'), t('تابعوك أو تفاعلوا مع منشوراتك وإعلاناتك')],
              'customer_list' => ['users', t('عملاؤك'), t('من عملائك المحفوظين أو من ملف')], 'company_list' => ['building', t('موظفو شركات تختارها'), t('من عملائك أو منافسيك أو الفائزين بالمنافسات')], 'website' => ['globe', t('زوار موقعك'), $pixels ? t('من فتحوا صفحات موقعك') : t('يحتاج تركيب البيكسل أولًا')], 'website_retargeting' => ['globe', t('زوار موقعك'), $pixels ? t('من فتحوا صفحات موقعك') : t('يحتاج تركيب البيكسل أولًا')]], array_flip($allowed)); ?>
          <div class="ds-state<?= $st0 ? ' aud-start' : ' m-4' ?>"><div class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($apiError ? t('تعذّر جلب الجماهير') : t('لا توجد جماهير على هذا الحساب')) ?></div><div class="ds-state-text"><?= e($apiError ? t('أعد المحاولة بعد قليل.') : ($st0 ? t('ابدأ بمن يعرفونك، فهم الأقرب إلى الشراء. من أين تبدأ؟') . (in_array('lookalike', $allowed, true) ? ' ' . t('بعدها تنشئ جمهورًا يشبههم.') : '') : '')) ?></div>
            <?php if ($st0): ?><div class="aud-st"><?php foreach ($st0 as $k0 => [$i0, $n0, $d0]): ?><button type="button" data-start="<?= e($k0) ?>"><?= ui_icon($i0, 'w-5 h-5') ?><span><b><?= e($n0) ?></b><small><?= e($d0) ?></small></span></button><?php endforeach; ?></div><?php endif; ?>
          </div>
        <?php else: ?>
          <?php if ($audCut): ?><p class="px-4 py-2.5 text-sm bg-amber-50 text-amber-900" role="status"><?= e(t('تعرض Meta أول 1000 جمهور فقط، وفي هذا الحساب أكثر. البحث هنا لا يشمل الباقي.')) ?></p><?php endif; ?>
          <div class="divide-y divide-ink-100">
            <?php $maxSize = max(array_map(function ($a) { return (float)($a['size'] ?? 0); }, $audiences ?: [['size' => 0]])) ?: 1; $audOk = !empty(ab_caps(ab_platform_of($plat))['targeting']['audience']); foreach ($audiences as $a): $ty = (string)($a['type'] ?? ''); $stt = (string)($a['status'] ?? ''); $dw = aud_del_why($a, $plat); ?>
              <div class="aud-row p-4 flex flex-wrap items-center gap-3<?= $hl !== '' && $hl === (string)($a['id'] ?? '') ? ' aud-hl' : '' ?>" data-type="<?= e($ty) ?>" data-id="<?= e((string)($a['id'] ?? $a['platformAudienceId'] ?? '')) ?>" data-tl="<?= e($types[$ty] ?? t('نوع آخر')) ?>" data-q="<?= e(mb_strtolower(($a['name'] ?? '') . ' ' . ($types[$ty] ?? $ty))) ?>">
                <div class="flex-1 min-w-0">
                  <div class="font-medium text-ink-900 flex flex-wrap items-center gap-2"><?= e($a['name'] ?? '') ?>
                    <?php if ($stt !== ''): $sc = ['ready' => 'st-active', 'populating' => 'st-pending', 'too_small' => 'st-failed'][$stt] ?? 'st-muted'; ?>
                      <span class="st <?= $sc ?>"><?= e(['ready' => t('جاهز'), 'populating' => t('بيتجهّز'), 'too_small' => t('صغير جدًا للإعلان'), 'error' => t('به خطأ'), 'expired' => t('منتهٍ')][$stt] ?? t('حالة غير معروفة')) ?></span>
                    <?php endif; ?></div>
                  <?php if ((float)($a['size'] ?? 0) > 0): ?><div class="mt-2 h-1.5 rounded-full bg-ink-100 overflow-hidden max-w-xs" title="<?= e($plat === 'redditads' ? t('%s شخص على الأقل', ads_num($a['size'])) : t('حوالي %s شخص', ads_num($a['size']))) ?>"><div class="aud-bar h-full bg-brand-500 rounded-full" style="width:0" data-w="<?= e(max(2, round(log10(max(1, $a['size'])) / log10(max(10, $maxSize)) * 100))) ?>"></div></div><?php endif; ?>
                  <div class="text-xs text-ink-500 mt-0.5"><?= e($types[$ty] ?? t('نوع آخر')) ?>
                    <?php if ((float)($a['size'] ?? 0) > 0): ?> · <?= e($plat === 'redditads' ? t('%s شخص على الأقل', ads_num($a['size'])) : t('حوالي %s شخص', ads_num($a['size']))) ?><?php endif; ?><?php if (($gw = $grow[(string)($a['platformAudienceId'] ?? $a['id'] ?? '')] ?? null) && abs($gw[0]) >= 5): ?> · <span class="<?= $gw[0] < -20 ? 'text-amber-800' : 'text-ink-600' ?>"><?= e($gw[0] > 0 ? t('زاد %s خلال %s يوم', $gw[0] . '%', $gw[1]) : t('نقص %s خلال %s يوم', abs($gw[0]) . '%', $gw[1])) ?></span><?php endif; ?></div>
                  <?php if (!empty($a['summary'])): ?><div class="text-xs text-ink-600 mt-0.5" dir="auto"><?= e(mb_substr((string)$a['summary'], 0, 200)) ?></div><?php endif; ?>
                  <?php $hp = ['too_small' => t('العدد أقل من الحد الأدنى للمنصة. أضف أشخاصًا أكثر أو زد عدد الأيام.'), 'error' => t('رفضته المنصة. احذفه وأنشئه من جديد، أو راجعه في مدير الإعلانات.'), 'expired' => t('لم يُستخدم منذ مدة فأوقفته المنصة. أنشئه من جديد إن احتجت إليه.'), 'populating' => t('تجمع المنصة الأشخاص الآن. قد يستغرق ذلك 48 ساعة.')][$stt] ?? ''; if ($hp !== ''): ?><div class="text-xs <?= $stt === 'populating' ? 'text-ink-600' : 'text-amber-800' ?> mt-1"><?= e($hp) ?></div><?php endif; ?>
                  <?php if ($sy = $syn[(string)($a['id'] ?? '')] ?? null): ?><div class="text-xs mt-1 <?= $sy['state'] ? 'text-brand-700' : 'text-amber-800' ?>"><?= e($sy['state'] ? (strpos((string)$sy['seg'], '"co_source"') !== false ? t('تُحدّث أسبوعيًا: %s', aud_sync_label((array)json_decode((string)$sy['seg'], true))) : t('تُحدّث يوميًا: %s', aud_sync_label((array)json_decode((string)$sy['seg'], true)))) . ' · ' . ($sy['last_add'] || $sy['last_rem'] ? t('آخر تحديث %s، أُضيف %s وأُزيل %s', fmt_date($sy['last_at'], 'd/m H:i'), ads_num($sy['last_add']), ads_num($sy['last_rem'])) : t('آخر تحديث %s', fmt_date($sy['last_at'], 'd/m H:i'))) : ($sy['last_err'] ?: t('توقف التحديث.'))) ?><?php if ($sy['state'] && $sy['last_err']): ?> <span class="text-amber-800"><?= e(t('تعذّر آخر تحديث وسنعيد المحاولة: %s', $sy['last_err'])) ?></span><?php endif; ?>
                    <?php if (can('ads.spend')): ?><form method="post" class="inline" data-fx-reload data-confirm="<?= e(t('إيقاف تحديث هذه القائمة؟ من فيها الآن يبقى.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="sync_off"><input type="hidden" name="t" value="<?= e($sel) ?>"><input type="hidden" name="audience_id" value="<?= e((string)$a['id']) ?>"><button class="link"><?= e(t('إيقاف التحديث')) ?></button></form><?php endif; ?></div><?php endif; ?>
                  <?php $ub = ($use[(string)($a['platformAudienceId'] ?? '')] ?? []) + ($use[(string)($a['id'] ?? '')] ?? []); if ($ub): ?><div class="text-xs text-ink-600 mt-1"><?= e(t('في حملاتك:')) ?> <?php $ui = 0; foreach ($ub as $bid => $u): if (++$ui > 3) break; ?><?= $ui > 1 ? (lang() === 'ar' ? '، ' : ', ') : '' ?><a class="link" href="<?= e(url('ad_builder', ['id' => $bid])) ?>"><?= e($u[0] !== '' ? $u[0] : '#' . $bid) ?></a><?= $u[1] ? ' (' . e(t('مستبعد')) . ')' : '' ?><?= $u[2] ? '' : ' (' . e(t('مسودة')) . ')' ?><?php endforeach; ?><?= count($ub) > 3 ? ' +' . (count($ub) - 3) : '' ?></div><?php endif; ?>
                  <?php if (can('ads.spend') && $dw !== ''): ?><div class="text-xs text-ink-500 mt-1"><?= e($dw) ?></div><?php endif; ?>
                </div>
                <?php if (can('ads.spend') && $audOk && aud_can_target($a)): ?>
                  <form method="post" data-no-ajax action="<?= e(url('ad_builder', ['new' => 1])) ?>" data-aud-camp>
                    <?= csrf_field() ?><input type="hidden" name="action" value="new"><input type="hidden" name="target" value="<?= e($sel) ?>"><input type="hidden" name="name" value="<?= e(mb_substr((string)($a['name'] ?? ''), 0, 200)) ?>"><input type="hidden" name="aud" value="<?= e((string)($a['id'] ?? $a['platformAudienceId'])) ?>">
                    <button class="aud-act"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('حملة له')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if (can('ads.spend') && $ty === 'customer_list' && !empty($a['id'])): ?><button type="button" class="aud-act" data-aud-add><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('إضافة أشخاص')) ?></button><?php endif; ?>
                <?php if (can('ads.spend') && $ty === 'company_list' && !empty($a['id'])): ?><button type="button" class="aud-act" data-aud-add="co"><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('تغيير الشركات')) ?></button><?php endif; ?>
                <?php if ($unN && $ty === 'customer_list' && !empty($a['id'])): ?>
                  <form method="post" data-aud-unsub data-confirm="<?= e(t('إزالة %s ممن ألغوا الاشتراك من «%s» على المنصة؟', ads_num($unN), (string)($a['name'] ?? ''))) ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="unsub_purge"><input type="hidden" name="t" value="<?= e($sel) ?>"><input type="hidden" name="audience_id" value="<?= e($a['id']) ?>">
                    <button class="aud-act"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('إزالة من ألغى الاشتراك')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if (can('ads.spend') && $dw === ''): ?>
                  <form method="post" data-fx-reload data-aud-del data-confirm="<?= e(aud_del_text($a, $plat) . ($ub ? ' ' . t('تستخدمه %s من حملاتك هنا.', count($ub)) : '')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="t" value="<?= e($sel) ?>"><input type="hidden" name="audience_id" value="<?= e($a['id']) ?>">
                    <button class="btn-danger-ghost !py-1.5 !px-3 !text-sm" aria-label="<?= e(t('حذف «%s»', (string)($a['name'] ?? ''))) ?>"><?= e(t('حذف')) ?></button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
            <?php if (can('ads.spend')): ?><div id="aud-bar" class="aud-selbar" hidden role="region" aria-label="<?= e(t('الجماهير المختارة')) ?>"><b role="status"></b>
              <form method="post" data-no-ajax action="<?= e(url('ad_builder', ['new' => 1])) ?>" data-k="camp"><?= csrf_field() ?><input type="hidden" name="action" value="new"><input type="hidden" name="target" value="<?= e($sel) ?>"><input type="hidden" name="name" value="<?= e(t('مقارنة جماهير')) ?>"><span></span><button class="btn-primary text-sm"><?= e(t('حملة تقارن بينها')) ?></button></form>
              <form method="post" data-fx-reload data-confirm="" data-k="del"><?= csrf_field() ?><input type="hidden" name="action" value="delete_many"><input type="hidden" name="t" value="<?= e($sel) ?>"><span></span><button class="btn-danger-ghost !text-sm"><?= e(t('حذف')) ?></button></form>
              <button type="button" class="btn-ghost text-sm" data-off><?= e(t('إلغاء الاختيار')) ?></button><small></small></div><?php endif; ?>
            <p id="aud-empty" class="ds-empty" hidden><?= e(t('مفيش جماهير مطابقة')) ?></p>
          </div>
        <?php endif; ?>
      </section>

      <?php if (can('ads.spend')): ?>
      <dialog id="aud-dlg" class="af-dlg aud-dlg" aria-label="<?= e(t('جمهور جديد')) ?>" ><section id="aud-new" class="af-form">
        <header class="af-head"><div><b><?= e(t('جمهور جديد')) ?></b><small><?= e(t('اختر النوع واملأ البيانات، وتُنشأ على المنصة مباشرة')) ?></small></div><button type="button" class="af-x" aria-label="<?= e(t('إغلاق')) ?>" onclick="this.closest('dialog').close()">✕</button></header><div class="af-body">
        <form method="post" class="space-y-3" id="audForm" enctype="multipart/form-data" data-fx-reload>
          <?php $jt = function (string $x) { return json_encode($x, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); }; $ov = function (string $k, string $d = '') use ($old) { return (string)($old[$k] ?? $d); }; ?>
          <?= csrf_field() ?><input type="hidden" name="audience_id" value=""><input type="hidden" name="action" value="create"><input type="hidden" name="once" value="<?= bin2hex(random_bytes(12)) ?>"><input type="hidden" name="t" value="<?= e($sel) ?>">
          <div class="space-y-3" data-aud-id>
            <div><label class="label" for="aud-f1"><?= e(t('الاسم')) ?></label><input id="aud-f1" name="name" class="input" required minlength="3" maxlength="200"></div>
            <div><label class="label" for="audType"><?= e(t('النوع')) ?></label>
              <select name="type" class="input" id="audType">
                <?php $lbl = ['meta_engagement' => t('ناس اتفاعلوا مع صفحتك / انستجرام'), 'engagement' => t('ناس اتفاعلوا مع صفحتك وإعلاناتك على لينكدإن'), 'tiktok_engagement' => t('ناس اتفاعلوا مع حسابك على تيك توك'), 'pinterest_engagement' => t('ناس اتفاعلوا مع حسابك على بنترست'),
                  'customer_list' => t('قائمة عملائك (من المحفوظين أو ملف أو لصق)'), 'website' => $plat === 'googleads' ? t('زوار موقعك (Google tag)') : t('زوار موقعك (محتاج Pixel)'), 'lookalike' => t('جمهور مشابه لجمهور عندك'),
                  'company_list' => t('شركات محددة (بالاسم أو النطاق)'), 'website_retargeting' => t('زوار موقعك (Insight Tag)')];
                foreach ($allowed as $ty0): if ($ty0 === 'lookalike' && !array_filter($audiences, 'aud_is_seed')) continue; ?><option value="<?= e($ty0) ?>"><?= e($lbl[$ty0]) ?></option><?php endforeach; ?>
              </select></div>
          </div>
          <div data-aud="meta_engagement" class="grid sm:grid-cols-2 gap-3">
            <div><label class="label" for="aud-f3"><?= e(t('المصدر')) ?></label>
              <select id="aud-f3" name="source" class="input"><option value="page"><?= e(t('صفحة فيسبوك')) ?></option><option value="instagram"><?= e(t('حساب انستجرام')) ?></option></select></div>
            <div><label class="label" for="aud-f4"><?= e(t('رقم الصفحة / الحساب')) ?></label><input id="aud-f4" name="source_id" class="input" dir="ltr" value="<?= e($current['conn']['metadata']['selectedPageId'] ?? '') ?>"></div>
          </div>
          <div data-aud="customer_list" class="space-y-2">
            <div class="rounded-xl border border-ink-200 p-3">
              <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="from_crm" value="1" <?= $crmN && can('crm.manage') ? '' : 'disabled' ?>><span class="flex-1 font-medium"><?= e(t('عملاء الشركة المحفوظون')) ?></span><b class="text-brand-700 tabular-nums" id="aud-seg-n" role="status"></b></label>
              <?php if (!can('crm.manage')): ?><p class="text-xs text-amber-800 mt-1"><?= e(t('إضافة عملاء الشركة تتطلب صلاحية إدارة العملاء.')) ?></p><?php elseif (!$crmN): ?><p class="text-xs text-ink-600 mt-1"><?= e(aud_phone_ok($plat) ? t('لا يوجد عملاء محفوظون لهم بريد أو جوال.') : t('لا يوجد عملاء محفوظون لهم بريد. هذه المنصة تطابق بالبريد وحده.')) ?></p>
              <?php else: $selS = function (string $id, string $nm, string $lb, array $op) use ($ov) { ?><div><label class="label" for="<?= $id ?>"><?= e($lb) ?></label><select id="<?= $id ?>" name="<?= $nm ?>" class="input"><option value=""><?= e(t('الكل')) ?></option><?php foreach ($op as $k => $v): ?><option value="<?= e((string)$k) ?>" <?= $ov($nm) === (string)$k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div><?php }; $dd = []; foreach ([30, 90, 180, 365] as $k) $dd[$k] = t('%s يوم', $k); ?>
              <div class="grid grid-cols-2 gap-3 mt-3" id="aud-seg" hidden><?php $selS('aud-s1', 'crm_stage', t('المرحلة'), crm_stages()); $selS('aud-s2', 'crm_src', t('المصدر'), crm_sources()); $selS('aud-s3', 'crm_new', t('أُضيفوا خلال آخر'), $dd); $selS('aud-s4', 'crm_idle', t('بلا تواصل منذ'), $dd); ?>
                <label class="col-span-2 flex items-start gap-2 text-sm cursor-pointer"><input type="checkbox" name="sync" value="1" class="mt-0.5"><span><b class="font-medium"><?= e(t('حدّث القائمة يوميًا بهذه الشريحة')) ?></b><small class="block text-xs text-ink-600"><?= e(t('نضيف من يدخلها ونزيل من يخرج منها أو يلغي الاشتراك. تشمل عملاءك الجدد لاحقًا، ويمكنك إيقافها في أي وقت.')) ?></small></span></label></div><?php endif; ?>
            </div>
            <div><label class="label" for="aud-file"><?= e(t('ملف CSV أو Excel')) ?></label><input id="aud-file" data-fx-file type="file" name="list_file" accept=".csv,.txt,.xlsx" class="input !py-2 text-sm"><p class="text-xs text-ink-500 mt-1"><?= e(aud_phone_ok($plat) ? t('سمِّ العمودين «البريد» و«الجوال». نقرأ هذين العمودين فقط ولا نحفظ الملف.') : t('سمِّ عمود البريد «البريد». نقرأ هذا العمود فقط ولا نحفظ الملف.')) ?></p></div>
            <div><label class="label" for="aud-f5"><?= e(t('أو الصق إيميلات (واحد في كل سطر)')) ?><?= aud_phone_ok($plat) ? ' ' . e(t('أو أرقام موبايل بكود الدولة')) : '' ?></label>
              <textarea id="aud-f5" name="list" rows="4" class="input font-mono text-xs" dir="ltr" placeholder="name@company.com"></textarea>
              <p class="text-[11px] text-ink-500 mt-1"><span id="aud-lc">0</span> <?= e(t('صالح')) ?> · <?= e(t('تُشفَّر البيانات قبل إرسالها إلى المنصة.') . ' ' . (aud_min_match($plat) ? t('تشترط المنصة %s مطابقة على الأقل للإعلان على القائمة.', ads_num(aud_min_match($plat))) : t('تشترط كل منصة حدًا أدنى من المطابقات، فاجمع قائمة كبيرة قدر الإمكان.'))) ?></p></div>
            <label class="flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3"><input type="checkbox" name="consent" value="1" class="mt-0.5"><span><?= e(t('أؤكد أن لدي الحق في استخدام بيانات هؤلاء الأشخاص في الإعلانات. من ألغى الاشتراك لا يُرسَل.')) ?></span></label>
          </div>
          <?php
            $sel2 = function (string $id, string $nm, array $src, string $cur) { ?><select id="<?= e($id) ?>" name="<?= e($nm) ?>" class="input" data-eng-ev><?php foreach ($src as $sk => $sv) foreach ($sv[1] as $k => $v): ?><option value="<?= e($k) ?>" data-src="<?= e($sk) ?>" <?= $cur === (string)$k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?php };
            if ($plat === 'linkedinads'): ?>
          <div data-aud="engagement" data-eng="li" class="grid sm:grid-cols-2 gap-3">
            <div><label class="label" for="aud-l1"><?= e(t('تفاعلوا مع')) ?></label><select id="aud-l1" name="li_source" class="input" data-eng-src><?php foreach (aud_li_sources() as $k => $v): ?><option value="<?= e($k) ?>" <?= $ov('li_source') === $k ? 'selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-l2"><?= e(t('ماذا فعلوا')) ?></label><?php $sel2('aud-l2', 'li_trigger', aud_li_sources(), $ov('li_trigger')); ?></div>
            <div><label class="label" for="aud-l3"><?= e(t('خلال آخر')) ?></label><select id="aud-l3" name="li_days" class="input"><?php foreach ([30, 60, 90, 180, 365] as $k): ?><option value="<?= $k ?>" <?= (int)$ov('li_days', '90') === $k ? 'selected' : '' ?>><?= e(t('%s يوم', $k)) ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-l4" data-eng-idl data-page="<?= e(t('رقم صفحة الشركة')) ?>" data-ads="<?= e(t('أرقام الحملات (رقم في كل سطر)')) ?>"><?= e(t('رقم صفحة الشركة')) ?></label><textarea id="aud-l4" name="eng_ids" rows="2" class="input font-mono text-xs" dir="ltr" placeholder="12345678"><?= e($ov('eng_ids')) ?></textarea><button type="button" class="link text-xs mt-1" data-pick data-pages="<?= e(t('اختر من صفحاتك')) ?>" data-camps="<?= e(t('اختر من حملاتك')) ?>"><?= e(t('اختر من حملاتك')) ?></button><div data-pick-box hidden></div><p class="text-[11px] text-ink-500 mt-1" data-pick-not><?= e(t('تجده في رابط إدارة الصفحة أو في مدير الحملات على LinkedIn.')) ?></p></div>
          </div>
          <div data-aud="company_list" class="space-y-3" id="aud-co">
            <?php if ($cSrc = aud_company_sources()): ?>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><label class="label" for="aud-c1"><?= e(t('شركات من بياناتك')) ?></label><select id="aud-c1" name="co_source" class="input"><option value=""><?= e(t('بدون')) ?></option><?php foreach ($cSrc as $k => $v): ?><option value="<?= e($k) ?>" <?= $ov('co_source') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
              <div data-co-aw><label class="label" for="aud-c2"><?= e(t('خلال آخر')) ?></label><select id="aud-c2" name="co_months" class="input"><?php foreach ([3, 6, 12, 24] as $k): ?><option value="<?= $k ?>" <?= (int)$ov('co_months', '12') === $k ? 'selected' : '' ?>><?= e($k < 12 ? t('%s أشهر', $k) : t('%s شهرًا', $k)) ?></option><?php endforeach; ?></select></div>
              <div data-co-aw><label class="label" for="aud-c3"><?= e(t('الدولة')) ?></label><select id="aud-c3" name="co_country" class="input"><option value=""><?= e(t('كل الدول')) ?></option><?php foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM', 'EG'] as $k): ?><option value="<?= $k ?>" <?= $ov('co_country') === $k ? 'selected' : '' ?>><?= e(ads_country_name($k)) ?></option><?php endforeach; ?></select></div>
              <div data-co-aw><label class="label" for="aud-c4"><?= e(t('كلمة في المنافسة (اختياري)')) ?></label><input id="aud-c4" name="co_q" class="input" maxlength="80" value="<?= e($ov('co_q')) ?>"></div>
            </div>
            <p class="text-sm rounded-xl bg-ink-50 border border-ink-200 px-3 py-2 text-ink-700" id="aud-co-n" role="status" hidden></p>
            <?php if (can('crm.manage')): ?><label class="flex items-start gap-2 text-sm cursor-pointer" id="aud-co-sy" hidden><input type="checkbox" name="co_sync" value="1" class="mt-0.5"><span><b class="font-medium"><?= e(t('حدّث القائمة أسبوعيًا من هذا المصدر')) ?></b><small class="block text-xs text-ink-600"><?= e(t('نرسل القائمة كاملة كل أسبوع إن تغيرت، ومعها ما لصقته هنا. يمكنك إيقافها في أي وقت.')) ?></small></span></label><?php endif; ?>
            <?php endif; ?>
            <div><label class="label" for="aud-c5"><?= e(t('أو الصق شركات (شركة في كل سطر)')) ?></label><textarea id="aud-c5" name="companies" rows="4" class="input text-sm" dir="auto" placeholder="company.com"><?= e($ov('companies')) ?></textarea>
              <p class="text-[11px] text-ink-500 mt-1"><?= e(t('اسم الشركة أو نطاق موقعها أو رابط صفحتها على LinkedIn. النطاق والرابط أدق من الاسم.')) ?></p></div>
          </div>
          <div data-aud="website_retargeting" class="grid sm:grid-cols-2 gap-3">
            <div><label class="label" for="aud-w1"><?= e(t('رابط الصفحة')) ?></label><select id="aud-w1" name="match_type" class="input"><?php foreach (aud_url_match() as $k => $v): ?><option value="<?= e($k) ?>" <?= $ov('match_type') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-w2"><?= e(t('الروابط (رابط في كل سطر)')) ?></label><textarea id="aud-w2" name="urls" rows="2" class="input font-mono text-xs" dir="ltr" placeholder="/products"><?= e($ov('urls')) ?></textarea></div>
          </div>
          <?php elseif ($plat === 'tiktokads'): ?>
          <div data-aud="tiktok_engagement" data-eng="tt" class="grid sm:grid-cols-2 gap-3">
            <div><label class="label" for="aud-t1"><?= e(t('تفاعلوا مع')) ?></label><select id="aud-t1" name="tt_source" class="input" data-eng-src><?php foreach (aud_tt_sources() as $k => $v): ?><option value="<?= e($k) ?>" data-days="<?= e(implode(',', $v[2])) ?>" <?= $ov('tt_source') === $k ? 'selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-t2"><?= e(t('ماذا فعلوا')) ?></label><?php $sel2('aud-t2', 'tt_event', aud_tt_sources(), $ov('tt_event')); ?></div>
            <div><label class="label" for="aud-t3"><?= e(t('خلال آخر')) ?></label><select id="aud-t3" name="tt_days" class="input" data-eng-days><?php foreach ([7, 14, 30, 60, 90, 180] as $k): ?><option value="<?= $k ?>" <?= (int)$ov('tt_days', '30') === $k ? 'selected' : '' ?>><?= e(t('%s يوم', $k)) ?></option><?php endforeach; ?></select></div>
            <div data-eng-ids="ads"><label class="label" for="aud-t4"><?= e(t('أرقام المجموعات الإعلانية (رقم في كل سطر)')) ?></label><textarea id="aud-t4" name="eng_ids" rows="2" class="input font-mono text-xs" dir="ltr"><?= e($ov('eng_ids')) ?></textarea><button type="button" class="link text-xs mt-1" data-pick><?= e(t('اختر من حملاتك')) ?></button><div data-pick-box hidden></div></div>
          </div>
          <?php elseif ($plat === 'pinterestads'): ?>
          <div data-aud="pinterest_engagement" class="grid sm:grid-cols-2 gap-3">
            <div><label class="label" for="aud-n1"><?= e(t('تفاعلوا مع')) ?></label><select id="aud-n1" name="pin_by" class="input"><?php foreach (['engagementDomains' => t('منشورات من موقعك'), 'campaignIds' => t('حملات محددة'), 'pinIds' => t('منشورات محددة')] as $k => $v): ?><option value="<?= e($k) ?>" <?= $ov('pin_by') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-n2"><?= e(t('النطاق أو الأرقام (واحد في كل سطر)')) ?></label><textarea id="aud-n2" name="eng_ids" rows="2" class="input font-mono text-xs" dir="ltr" placeholder="example.com"><?= e($ov('eng_ids')) ?></textarea><button type="button" class="link text-xs mt-1" data-pick><?= e(t('اختر من حملاتك')) ?></button><div data-pick-box hidden></div><p class="text-[11px] text-ink-500 mt-1" data-pick-not><?= e(t('يجب أن يكون النطاق موثّقًا في حسابك على Pinterest.')) ?></p></div>
          </div>
          <?php endif; ?>
          <div data-aud="website" class="grid sm:grid-cols-2 gap-3">
            <?php if ($plat !== 'googleads'): ?><div><label class="label" for="aud-f6"><?= e(t('البيكسل')) ?></label>
              <?php if ($pixels): ?><select id="aud-f6" name="pixel_id" class="input"><?php foreach ($pixels as $px): ?><option value="<?= e((string)($px['id'] ?? '')) ?>"><?= e((string)($px['name'] ?? '') . ' · ' . ($px['id'] ?? '')) ?></option><?php endforeach; ?></select>
              <?php else: ?><p class="text-xs text-amber-700 rounded-lg bg-amber-50 p-2"><?= e(t('لا يوجد Pixel على الحساب ده.')) ?> <?php if (aud_px_create($plat)): ?><button type="button" class="link" data-px-new><?= e(t('أنشئ واحدًا')) ?></button><?php else: ?><?= e(t('أنشئه من مدير الإعلانات ثم حدّث الصفحة.')) ?><?php endif; ?></p><?php endif; ?></div><?php endif; ?>
            <?php if (in_array($plat, ['tiktokads', 'redditads'], true)): ?><div><label class="label" for="aud-f7"><?= e(t('الحدث')) ?></label><select id="aud-f7" name="event" class="input"><?php foreach ($plat === 'redditads' ? aud_rd_events() : aud_tt_events() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div><?php endif; ?>
            <?php if (!in_array($plat, ['pinterestads', 'redditads'], true)): ?><div><label class="label" for="aud-f8"><?= e(t('الرابط بيحتوي على (اختياري)')) ?></label><input id="aud-f8" name="url_contains" class="input" dir="ltr" placeholder="/products"></div><?php endif; ?>
          </div>
          <div data-aud="meta_engagement website">
            <label class="label" for="aud-f9"><?= e(t('آخر كام يوم')) ?></label><?php if ($plat === 'tiktokads'): ?><select id="aud-f9" name="days" class="input !w-auto"><?php foreach (aud_tt_days() as $k): ?><option value="<?= $k ?>" <?= (int)$ov('days', '30') === $k ? 'selected' : '' ?>><?= e(t('%s يوم', $k)) ?></option><?php endforeach; ?></select><?php else: ?><input id="aud-f9" name="days" type="number" min="1" max="<?= aud_max_days($plat, $allowed[0] ?? '') ?>" value="30" class="input !w-32"><?php endif; ?>
          </div>
          <div data-aud="lookalike" class="grid sm:grid-cols-3 gap-3">
            <div><label class="label" for="aud-f10"><?= e(t('الجمهور الأصلي')) ?></label>
              <select id="aud-f10" name="source_audience" class="input"><?php foreach ($audiences as $a): if (empty($a['id'] ?? $a['platformAudienceId'] ?? null) || !aud_is_seed($a)) continue; ?><option value="<?= e($a['id'] ?? $a['platformAudienceId']) ?>"><?= e($a['name'] ?? '') ?></option><?php endforeach; ?></select></div>
            <div><label class="label" for="aud-cc"><?= e(t('الدولة')) ?></label><select id="aud-cc" name="country" class="input"><?php $ccs = []; foreach ($plat === 'pinterestads' ? AUD_PIN_LOOK : ads_iso() as $cc) $ccs[$cc] = ads_country_name($cc); asort($ccs); foreach ($ccs as $cc => $cn): ?><option value="<?= e($cc) ?>" <?= $cc === ws_country() ? 'selected' : '' ?>><?= e($cn) ?></option><?php endforeach; ?></select></div>
            <?php if (in_array($plat, ['tiktokads', 'googleads'], true)): ?><div><label class="label" for="aud-f12"><?= e(t('الحجم')) ?></label><select id="aud-f12" name="size" class="input"><option value="narrow"><?= e(t('ضيق (أدق)')) ?></option><option value="balanced"><?= e(t('متوازن')) ?></option><option value="broad"><?= e(t('واسع')) ?></option></select></div>
            <?php else: ?><div><label class="label" for="aud-f13"><?= e(t('الحجم %')) ?></label><input id="aud-f13" name="ratio" type="number" min="1" max="<?= $plat === 'pinterestads' ? 10 : 20 ?>" value="1" class="input"></div>
            <label class="col-span-full flex items-start gap-2 text-sm cursor-pointer"><?php $tOnly = array_values(array_intersect(['1', '3', '5'], explode(',', (string)($old['three_only'] ?? '')))); if ($tOnly): ?><input type="hidden" name="three_only" value="<?= e(implode(',', $tOnly)) ?>"><?php endif; ?><input type="checkbox" name="three" value="1" class="mt-0.5"<?= !empty($old['three']) ? ' checked' : '' ?>><span><b class="font-medium"><?= e($tOnly ? t('أنشئ الأحجام الناقصة وحدها: %s', implode(lang() === 'ar' ? '، ' : ', ', array_map(function ($k) { return $k . '%'; }, $tOnly))) : t('أنشئ 3 أحجام للمقارنة: 1% و3% و5%')) ?></b><small class="block text-xs text-ink-600"><?= e(t('ثلاثة جماهير منفصلة من الأصل نفسه. الأوسع يشمل الأضيق، فقد يظهر الإعلان للشخص نفسه في أكثر من مجموعة.')) ?></small></span></label><?php endif; ?>
          </div>
          <p class="text-xs text-ink-500"><?= e(t('الجمهور بيتعمل على المنصة نفسها، ومش بيصرف فلوس لوحده.')) ?></p>
          <button class="btn-primary aud-go"><?= e(t('إنشاء الجمهور')) ?></button>
        </form>
        <script>
        (function () {
          var s = document.getElementById('audType');
          function sync() { document.querySelectorAll('#audForm [data-aud]').forEach(function (el) { el.style.display = el.dataset.aud.split(' ').indexOf(s.value) >= 0 ? '' : 'none'; }); }
          s.addEventListener('change', sync); sync();
          var dl = document.getElementById('aud-dlg'), fm = document.getElementById('audForm'), dirty = false; fm.addEventListener('input', function (e) { if (e.isTrusted) dirty = true; });
          var leave = function () { if (!dirty) return dl.close(); fxAsk(<?= $jt(t('إغلاق النافذة؟ سيُفقد ما كتبته.')) ?>, { danger: true, ok: <?= $jt(t('إغلاق')) ?> }).then(function (y) { if (y) { dirty = false; fm.reset(); dl.close(); } }); };
          dl.addEventListener('mousedown', function (e) { if (e.target === dl) leave(); }); dl.addEventListener('cancel', function (e) { if (e.target === dl && dirty) { e.preventDefault(); leave(); } });
          // حساب إنستجرام رقمه غير رقم صفحة فيسبوك
          var so = fm.elements.source, si = fm.elements.source_id, sv = {}; if (so && si) { sv[so.value] = si.value; var pv = so.value; so.addEventListener('change', function () { sv[pv] = si.value; pv = so.value; si.value = sv[pv] || ''; }); }
          // مصدر التفاعل يحدد الأفعال والمدد والحقول المقبولة
          document.querySelectorAll('#audForm [data-eng]').forEach(function (g) {
            var src = g.querySelector('[data-eng-src]'), ev = g.querySelector('[data-eng-ev]'), all = [].slice.call(ev.options), dy = g.querySelector('[data-eng-days]'), dall = dy ? [].slice.call(dy.options) : [];
            function keep(sel, list) { var v = sel.value; sel.replaceChildren.apply(sel, list); if (list.some(function (o) { return o.value === v; })) sel.value = v; else sel.selectedIndex = sel === dy ? list.length - 1 : 0; }
            function go() { keep(ev, all.filter(function (o) { return o.dataset.src === src.value; })); if (dy) { var ok = src.selectedOptions[0].dataset.days.split(','); keep(dy, dall.filter(function (o) { return ok.indexOf(o.value) >= 0; })); }
              g.querySelectorAll('[data-eng-ids]').forEach(function (x) { x.style.display = x.dataset.engIds === src.value ? '' : 'none'; }); var l = g.querySelector('[data-eng-idl]'); if (l) l.textContent = src.value === 'ORGANIZATION_PAGES' ? l.dataset.page : l.dataset.ads; }
            src.addEventListener('change', go); go();
          });
          // عدد الشركات المتاحة في المصدر قبل الإنشاء
          var cb = document.getElementById('aud-co'), cs = cb && cb.querySelector('[name=co_source]'), cn = document.getElementById('aud-co-n'), seq = 0, tm;
          if (cs) { var cf = cs.form, count = function () { var aw = cs.value === 'awards' || cs.value === 'agencies'; cb.querySelectorAll('[data-co-aw]').forEach(function (x) { x.style.display = aw ? '' : 'none'; });
              var sy0 = document.getElementById('aud-co-sy'); if (sy0) { sy0.hidden = !cs.value; if (!cs.value) sy0.querySelector('input').checked = false; } var my = ++seq; if (!cs.value) { cn.hidden = true; return; } cn.hidden = false; cn.textContent = <?= $jt(t('جارٍ حساب الشركات…')) ?>; var fd = new FormData(); ['t', '_csrf', 'co_source', 'co_months', 'co_country', 'co_q'].forEach(function (k) { if (cf.elements[k]) fd.append(k, cf.elements[k].value); }); fd.append('action', 'companies');
              fetch(location.pathname + '?p=ad_audiences', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (my !== seq) return;
                cn.textContent = !d.ok ? d.error : !d.n ? <?= $jt(t('لا توجد شركات بهذه الشروط.')) ?> : <?= $jt(t('الشركات: %s، منها %s بنطاق أو رابط.')) ?>.replace('%s', d.n.toLocaleString('en-US')).replace('%s', d.dom.toLocaleString('en-US')) + ' ' + d.names.join(<?= $jt(lang() === 'ar' ? '، ' : ', ') ?>) + (d.n > d.names.length ? '…' : ''); }).catch(function () { if (my === seq) cn.textContent = <?= $jt(t('تعذّر حساب العدد. يمكنك المتابعة.')) ?>; }); };
            cb.addEventListener('change', function (e) { if (/^co_/.test(e.target.name)) count(); }); cf.elements.co_q.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(count, 500); }); count(); }
          // عدد الشريحة المختارة من عملاء الشركة
          var sg = document.getElementById('aud-seg'), fc = document.querySelector('#audForm [name=from_crm]'), sn = document.getElementById('aud-seg-n'), sq = 0;
          if (sg && fc) { var segN = function () { var my = ++sq, f2 = fc.form, fd = new FormData(); ['t', '_csrf', 'crm_stage', 'crm_src', 'crm_new', 'crm_idle'].forEach(function (k) { fd.append(k, f2.elements[k].value); }); fd.append('action', 'people'); sn.textContent = '…';
              fetch(location.pathname + '?p=ad_audiences', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (my === sq) sn.textContent = d.ok ? d.n.toLocaleString('en-US') : '-'; }).catch(function () { if (my === sq) sn.textContent = '-'; }); };
            fc.addEventListener('change', function () { sg.hidden = !fc.checked; if (fc.checked) segN(); else { sq++; sn.textContent = ''; } }); sg.addEventListener('change', segN); }
          // إضافة أشخاص إلى جمهور موجود: النموذج نفسه بلا اسم ولا نوع
          window.audAdd = function (id, name, co) { var f2 = document.getElementById('audForm'), d2 = document.getElementById('aud-dlg'); s.value = co ? 'company_list' : 'customer_list'; s.dispatchEvent(new Event('change', { bubbles: true })); f2.elements.action.value = co ? 'set_companies' : 'add_people'; if (co) f2.dataset.confirm = <?= $jt(t('استبدال شركات «%s» كلها بالقائمة الجديدة؟')) ?>.replace('%s', name); f2.elements.audience_id.value = id; f2.elements.name.value = name; d2.classList.add('aud-adding'); d2.querySelector('.af-head b').textContent = (co ? <?= $jt(t('تغيير شركات «%s»')) ?> : <?= $jt(t('إضافة أشخاص إلى «%s»')) ?>).replace('%s', name); d2.querySelector('.af-head small').textContent = co ? <?= $jt(t('تحل القائمة الجديدة محل القديمة كاملة، فأدخل كل الشركات')) ?> : <?= $jt(t('من هو موجود في القائمة لا يُضاف مرتين')) ?>; f2.querySelector('button.btn-primary').textContent = co ? <?= $jt(t('استبدال')) ?> : <?= $jt(t('إضافة')) ?>;
            d2.addEventListener('close', function () { f2.reset(); delete f2.dataset.confirm; f2.elements.action.value = 'create'; f2.elements.audience_id.value = ''; d2.classList.remove('aud-adding'); d2.querySelector('.af-head b').textContent = <?= $jt(t('جمهور جديد')) ?>; d2.querySelector('.af-head small').textContent = <?= $jt(t('اختر النوع واملأ البيانات، وتُنشأ على المنصة مباشرة')) ?>; f2.querySelector('button.btn-primary').textContent = <?= $jt(t('إنشاء الجمهور')) ?>; if (sg) sg.hidden = true; s.dispatchEvent(new Event('change', { bubbles: true })); }, { once: true }); d2.showModal(); };
          var audSplit = function (t) { var o = []; t.split(/[\r\n\t,;،؛]+/).forEach(function (x) { var w = x.replace(/[\u00A0\u200E\u200F\u202A-\u202E\u2066-\u2069]/g, ' ').split(/\s+/).filter(Boolean), num = [];
            w.forEach(function (v) { if (v.indexOf('@') > -1) o.push(v); else if (/^[+(]?[\d٠-٩][\d٠-٩\-().]*$/.test(v)) num.push(v); }); var n = num.join('').replace(/[^\d٠-٩]/g, '').length; if (n >= 8 && n <= 15) o.push(num.join('')); else if (n > 15) o = o.concat(num); }); return o; };
          var ta = document.querySelector('#audForm textarea[name=list]'), lc = document.getElementById('aud-lc');
          if (ta) ta.addEventListener('input', function () { lc.textContent = new Set(audSplit(ta.value.toLowerCase()).filter(function (x) { return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(x)<?= aud_phone_ok($plat) ? ' || /^\+?[\d٠-٩]{8,15}$/.test(x.replace(/[\-().]/g, \'\'))' : '' ?>; })).size; });
        })();
        </script>
      </div></section></dialog>
      <?php else: ?><section class="card p-5 text-sm text-ink-600" id="aud-new"><?= e(t('إنشاء الجماهير يحتاج صلاحية الإعلانات. اطلبها من صاحب الشركة.')) ?></section><?php endif; ?>
      </div>
      <?= $pxH ?>
      <script>window.audOpen = function () { var d = document.getElementById('aud-dlg'); if (d && !d.open) d.showModal(); var f = document.querySelector('#audForm [name=name]'); if (f) f.focus(); };</script>
      <script>window.AUDX = <?= json_encode(['all' => t('الكل'), 'more' => t('عرض %s أخرى'), 'close' => t('إغلاق'), 'keys' => t('اختصارات لوحة المفاتيح'), 'kSearch' => t('البحث في الجماهير'), 'kNew' => t('جمهور جديد'),
        'hints' => ['company_list' => t('يظهر إعلانك لموظفي هذه الشركات. أضف المسمى الوظيفي في الحملة لتصل إلى صاحب القرار.'), 'website_retargeting' => t('يحتاج تركيب Insight Tag في موقعك، ويبدأ الامتلاء بعد أول زيارة.'), 'meta_engagement' => t('الأنسب للبداية: ناس عرفوك فعلًا، وغالبًا بيتحولوا أسرع.'), 'website' => t('محتاج Pixel متركّب على موقعك، وإلا الجمهور هيفضل فاضي.'), 'lookalike' => t('ابدأ بـ 1% لأدق تشابه، وكبّر الحجم لو عاوز وصول أكبر.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
      <script src="assets/ui-ad_audiences.js?v=<?= asset_v('assets/ui-ad_audiences.js') ?>"></script>
      <script>(function () { if (new URLSearchParams(location.search).get('from') !== 'mail') return; try { var v = sessionStorage.getItem('mail_aud') || '', w = <?= json_encode((int)ws('id') . '|') ?>, x = document.getElementById('aud-f5'); if (x && v.indexOf(w) === 0 && !x.value) { x.value = v.slice(w.length); x.dispatchEvent(new Event('input', { bubbles: true })); } sessionStorage.removeItem('mail_aud'); } catch (e) {} })();</script>
      <script>window.AUDU = <?= json_encode(['old' => $old, 'copyErr' => t('تعذّر النسخ. انسخ الرقم يدويًا: %s'), 'sortL' => t('ترتيب الجماهير'), 'daysL' => t('عدد الأيام'), 'ratioL' => t('نسبة التشابه'), 'maxDays' => aud_max_days($plat, $allowed[0] ?? ''), 'maxBy' => ['website' => aud_max_days($plat, 'website'), 'meta_engagement' => 365], 'maxRatio' => $plat === 'pinterestads' ? 10 : 20, 'rTip4' => t('11-20%: أوسع وصول وأقل دقة.'), 'list' => array_map(function ($a) { return ['id' => (string)($a['id'] ?? $a['platformAudienceId'] ?? ''), 'name' => (string)($a['name'] ?? ''), 'type' => (string)($a['type'] ?? ''), 'size' => (float)($a['size'] ?? 0), 'status' => (string)($a['status'] ?? '')]; }, $audiences),
        'canLook' => $audiences && in_array('lookalike', $allowed, true), 'isMeta' => (bool)$isMeta, 'warmType' => array_values(array_intersect(['meta_engagement', 'engagement', 'tiktok_engagement', 'pinterest_engagement', 'customer_list', 'website'], $allowed))[0] ?? 'customer_list', 'builder' => url('ad_builder'), 'people' => t('حوالي %s شخص'),
        'fSmall' => t('صغير جدًا'), 'fNiche' => t('متخصص'), 'fGood' => t('حجم ممتاز'), 'fBroad' => t('واسع'), 'makeLook' => t('مشابه منه'), 'copyId' => t('انسخ الـ ID'), 'copied' => t('اتنسخ ✓'), 'del' => t('حذف'), 'lookName' => t('مشابه 1% - %s'),
        'csv' => [t('الاسم'), t('النوع'), t('الحالة'), t('الحجم'), t('رقم الجمهور')], 'csvN' => t('الجماهير'), 'pLoad' => t('جارٍ جلب الحملات…'), 'pNone' => t('لا توجد حملات على هذا الحساب بعد.'), 'pErr' => t('تعذّر جلب الحملات. اكتب الأرقام يدويًا.'), 'pQ' => t('ابحث في الحملات'), 'more' => t('عرض %s أخرى'), 'chk' => t('جارٍ التحقق…'), 'chkErr' => t('تعذّر التحقق. حاول مرة أخرى.'), 'sug' => ['customer_list' => t('عملاء الشركة'), 'website' => t('زوار الموقع'), 'website_retargeting' => t('زوار الموقع'), 'company_list' => t('شركات مستهدفة'), 'meta_engagement' => t('متفاعلون'), 'engagement' => t('متفاعلون'), 'tiktok_engagement' => t('متفاعلون'), 'pinterest_engagement' => t('متفاعلون'), 'lookalike' => t('جمهور مشابه')], 'sugD' => fmt_date(date('Y-m-d H:i:s'), 'm/Y'),
        'sortDef' => t('الترتيب الأصلي'), 'sortSize' => t('الأكبر الأول'), 'sortName' => t('بالاسم'),
        'ladT' => t('سلّم الجماهير'), 'ladD' => t('ابدأ بالناس اللي عرفوك، اعمل منهم مشابه، وبعدين وسّع.'), 'tWarm' => t('دافي'), 'tWarmD' => t('تفاعلوا أو زاروا أو عملاء'), 'tLook' => t('مشابه'), 'tLookD' => t('ناس شبه الدافيين'), 'tBroad' => t('واسع'), 'tBroadD' => t('استهداف محفوظ واهتمامات'),
        'lookOk' => in_array('lookalike', $allowed, true), 'nWarmC' => t('الخطوة الأولى: أنشئ جمهورًا من عملائك المحفوظين.'), 'pNoneP' => t('لا توجد صفحات شركة يديرها الحساب المربوط. اكتب الرقم بنفسك.'), 'pErrP' => t('تعذّر جلب الصفحات. اكتب الرقم بنفسك أو حاول بعد قليل.'), 'mCamp' => $audOk ?? false, 'mPick' => t('اختيار «%s»'), 'mN' => t('اخترت %s'), 'mNone' => t('اختر من القائمة'), 'mDelQ' => t('حذف %s من المنصة نهائيًا؟ قد تتوقف الإعلانات التي تستهدفها: %s'), 'mCampNo' => t('للمقارنة اختر من 2 إلى 5 جماهير جاهزة.'), 'mDelNo' => t('بينها جمهور لا يُحذف من هنا.'), 'mDelMax' => t('الحذف 20 جمهورًا في المرة.'), 'nWide' => t('لديك جمهور من يعرفونك. الجمهور المشابه غير متاح لهذه المنصة من هنا، فوسّع نطاقك بالاهتمامات والوظائف من منشئ الحملات.'), 'nHave' => t('%s جمهور'), 'none' => t('لسه مفيش'), 'nWarm' => t('أول خطوة: اعمل جمهور من الناس اللي اتفاعلوا معاك آخر 90 يوم.'), 'nLook' => t('الخطوة الجاية: اعمل جمهور مشابه 1% من «%s» عشان توصل لناس جديدة شبههم.'), 'nScale' => t('عندك دافي ومشابه. الواسع بيتعمل بالاهتمامات جوه منشئ الحملات: اعمل مجموعة لكل درجة عشان تقارن.'),
        'doIt' => t('جهّزهولي'), 'toBuilder' => t('افتح منشئ الحملات'), 'warmName' => t('متفاعلين آخر 90 يوم'), 'dN' => t('%s يوم'), 'precise' => t('أدق'), 'wide' => t('أوسع'),
        'rTip1' => t('1-2%: أقرب ناس لجمهورك، الأفضل للمبيعات.'), 'rTip2' => t('3-5%: توازن بين الدقة والحجم.'), 'rTip3' => t('6-10%: وصول أكبر بدقة أقل، مناسب للانتشار.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
      <script src="assets/ad-aud-ui.js?v=<?= asset_v('assets/ad-aud-ui.js') ?>"></script>
      <?php endif; ?>
      <?php endif; ?>
    </div>
<script>
// على مستوى الصفحة كلها: بيفضل شغال بعد ما live.js يبدّل المحتوى (من غير إعادة تحميل)
(function () {
  if (window.__pxBound) return; window.__pxBound = true;
  document.addEventListener('click', function (e) {
    var nb = e.target.closest('[data-px-new]'); if (nb && !nb.closest('#px-card')) { var ad = document.getElementById('aud-dlg'), pc = document.getElementById('px-card'); if (ad && ad.open) ad.close(); pc.open = true; pc.scrollIntoView({ behavior: 'smooth' }); }
    if (nb) { var nf = document.getElementById('px-newform'); if (nf) { nf.classList.toggle('hidden'); var i = nf.querySelector('input[name=pixel_name]'); if (i) i.focus(); } return; }
    var cp = e.target.closest('#px-copy');
    if (cp) { var t0 = document.getElementById('px-code'); t0.select(); if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t0.value).catch(function () { document.execCommand('copy'); }); else document.execCommand('copy'); if (!cp.dataset.orig) cp.dataset.orig = cp.textContent; cp.textContent = '✓'; clearTimeout(cp._t); cp._t = setTimeout(function () { cp.textContent = cp.dataset.orig; }, 1500); return; }
    var b = e.target.closest('#px-card [data-px-code]'); if (!b) return;
    var fd = new FormData(); fd.append('action', 'pixel_code'); fd.append('tag', b.dataset.pxCode);
    fd.append('t', document.getElementById('px-card').dataset.t || '');
    var tk = document.querySelector('input[name=_csrf]'); if (tk) fd.append('_csrf', tk.value);
    b.disabled = true;
    fetch(location.pathname + '?p=ad_audiences', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      b.disabled = false; if (!d.ok) { aiToast(d.error); return; }
      var ta = document.getElementById('px-code'), box = document.getElementById('px-codebox'); ta.value = d.code || ''; box.classList.remove('hidden'); ta.focus(); ta.select();
    }).catch(function () { b.disabled = false; aiToast(<?= json_encode(t('تعذّر جلب كود التركيب. حاول مرة أخرى.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>); });
  });
})();
</script>
    <?php
}, ['full' => true]);
