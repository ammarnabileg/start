<?php
// أُلغيت كصفحة مستقلة (مكررة مع منشئ الحملات). يبقى فقط «ترويج منشور» القادم من صفحة المنشورات.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && empty($_GET['ajax']) && !array_filter(array_intersect_key($_GET, array_flip(['boost_post', 'draft', 'step', 'dup', 'edit'])))) redirect(url('ad_builder')); // edit: رجوع للتعديل أو بعد خطأ، والقيم محفوظة
/**
 * إنشاء حملة بسيطة على Meta (فيسبوك/انستجرام):
 *  - ترويج منشور موجود (POST /v1/ads/boost)
 *  - أو إعلان جديد بصورة ورابط (POST /v1/ads/create)
 * خطوتين: الفورم ← مراجعة ← إنشاء. الحملة بتتعمل "متوقفة" افتراضياً.
 */
$err = null;
$z = zernio_or_null($err);

// الذكاء الاصطناعي: نسخ إعلان / اقتراح جمهور - JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['ai_copy', 'ai_audience'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use')) exit(json_encode(['ok' => false, 'error' => t('ليس لديك صلاحية استخدام الذكاء الاصطناعي.')], JSON_UNESCAPED_UNICODE));
    if (!ai_connection()) exit(json_encode(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي أولًا من التكاملات.')], JSON_UNESCAPED_UNICODE));
    $act = $_POST['action'];
    $focus = mb_substr(trim((string)($_POST['focus'] ?? '')), 0, 300);
    $goal = mb_substr((string)($_POST['goal'] ?? ''), 0, 40);
    $ctx = 'الهدف: ' . $goal . ($focus !== '' ? "\nالمنتج/الخدمة أو العرض: " . $focus : '') . "\nدولة الشركة: " . ws_country();
    if ($act === 'ai_copy') {
        $sys = 'أنت كاتب إعلانات ممولة محترف لفيسبوك وانستجرام وخبير في علم نفس البيع. اعتمد على معلومات الشركة المتاحة لك فقط، ولا تخترع أسعارًا أو خصومات أو أرقامًا غير موجودة. '
            . 'اكتب 3 نسخ مختلفة الزاوية (1: الألم والحل، 2: الفائدة المباشرة، 3: الدليل الاجتماعي أو الندرة الحقيقية فقط إن وُجدت). '
            . 'تجنب العبارات التي ترفضها Meta: الادعاءات المطلقة (الأفضل، الأرخص، مضمون 100%)، ومخاطبة صفات شخصية حساسة (هل أنت سمين؟ هل أنت مديون؟). '
            . 'العنوان حتى 40 حرفًا، والنص حتى 300 حرف. اكتب بلغة ولهجة جمهور الشركة. '
            . 'أعد JSON فقط بهذا الشكل بدون أي شرح: {"variants":[{"angle":"...","headline":"...","body":"...","cta":"LEARN_MORE|SHOP_NOW|SIGN_UP|CONTACT_US|BOOK_TRAVEL|GET_QUOTE|SUBSCRIBE"}]}';
    } else {
        $sys = 'أنت خبير استهداف إعلانات Meta. اقترح جمهورًا واقعيًا للحملة اعتمادًا على معلومات الشركة وجمهورها. '
            . 'أعد JSON فقط بدون شرح: {"countries":["رموز ISO من حرفين"],"age_min":18,"age_max":65,"gender":"all|male|female","interests":["4 إلى 6 كلمات بحث عن اهتمامات بالإنجليزية كما تسميها Meta"],"why":"سطر أو سطرين بالعربية يشرحان الاختيار"}. '
            . 'لا تضيق الجمهور أكثر من اللازم، ولا تحدد الجنس إلا لو المنتج موجه لجنس واحد بوضوح.';
    }
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys . ai_country_note()], ['role' => 'user', 'content' => $ctx]], 900, 'ads_copy');
        $txt = (string)$r['text'];
        if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true);
        if (!is_array($j)) throw new RuntimeException(t('الرد مكانش بالشكل المتوقع، جرّب تاني.'));
        echo json_encode(['ok' => true] + $j, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        echo json_encode(['ok' => false, 'error' => ads_err($ex)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// بحث الاستهداف (اهتمامات/أماكن) - بيرجع JSON للـ JS
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    // كل أبعاد البحث اللي Zernio بيدعمها (كان مسموح geo وinterest بس، فخانة «المسمى الوظيفي» ماكانتش بتلاقي حاجة)
    $dims = ['geo', 'interest', 'behavior', 'workPosition', 'workEmployer', 'workIndustry', 'industry', 'jobFunction', 'seniority', 'skill'];
    $dim = in_array((string)($_GET['dim'] ?? ''), $dims, true) ? (string)$_GET['dim'] : 'interest';
    $wholeTable = in_array($dim, ['jobFunction', 'seniority', 'workIndustry'], true); // جداول صغيرة: حرف واحد كفاية
    $q = trim((string)($_GET['q'] ?? ''));
    $out = []; $conn = is_string($_GET['conn'] ?? null) ? $_GET['conn'] : '';
    if (!$z || ($conn !== '' && !acc_ok($conn))) exit(json_encode(['error' => $err ?: t('هذا الحساب غير متاح لك.')], JSON_UNESCAPED_UNICODE));
    session_write_close(); // البحث المتوازي لا ينتظر بعضه
    if (in_array($_GET['dim'] ?? '', ['forms', 'pixels'], true)) { // قوائم الحساب: قراءة فقط
        try {
            $ac = is_string($_GET['acc'] ?? null) ? $_GET['acc'] : ''; // الربط يجب أن يكون من حسابات هذه الشركة نفسها، لا أي رقم يُرسل
            if (!array_filter(ads_connections($z), function ($a) use ($conn) { return $conn !== '' && (string)($a['_id'] ?? '') === $conn; })) exit(json_encode(['error' => t('هذا الحساب غير متاح لك.')], JSON_UNESCAPED_UNICODE));
            foreach ($_GET['dim'] === 'forms' ? (array)(ads_lead_forms($z, $conn)['forms'] ?? []) : ads_pixels($z, $conn, $ac) as $r) { $i = (string)($r['id'] ?? $r['pixelId'] ?? ''); if ($i !== '') $out[] = ['id' => $i, 'name' => (string)($r['name'] ?? $i)]; }
            exit(json_encode(['results' => $out], JSON_UNESCAPED_UNICODE));
        } catch (Throwable $ex) { exit(json_encode(['error' => ads_err($ex)], JSON_UNESCAPED_UNICODE)); }
    }
    if (mb_strlen($q) >= ($wholeTable ? 1 : 2) && $conn !== '') {
        try {
            if (!array_filter(ads_connections($z), function ($a) use ($conn) { return $conn !== '' && (string)($a['_id'] ?? '') === $conn; })) exit(json_encode(['error' => t('هذا الحساب غير متاح لك.')], JSON_UNESCAPED_UNICODE));
            $sq = mb_substr($q, 0, 100); $ac = (string)($_GET['acc'] ?? '') ?: null; $pf = (string)($_GET['pf'] ?? 'meta'); $via = []; $seen = [];
            $add = function (array $rows) use (&$out, &$seen) { foreach ($rows as $r) { $i = (string)($r['id'] ?? ''); if ($i === '' || isset($seen[$i])) continue; $seen[$i] = 1;
                $out[] = ['id' => $i, 'name' => (string)$r['name'], 'type' => (string)($r['type'] ?? ''), 'size' => $r['audienceSize'] ?? null, 'path' => implode(' › ', (array)($r['path'] ?? [])), 'cc' => (string)($r['countryCode'] ?? '')]; } };
            $add(ads_targeting_search($z, $conn, $sq, $dim, $ac, $pf === 'meta'));
            // لا نتيجة: نبحث بالاسم الرسمي عند المنصة. للكتابة اليدوية فقط (sug)
            if (!$out && $dim !== 'geo' && !empty($_GET['sug'])) foreach (ads_targeting_terms($sq, $dim) as $tm) { $n0 = count($out); $add(ads_targeting_search($z, $conn, $tm, $dim, $ac, $pf === 'meta')); if (count($out) > $n0) $via[] = $tm; }
        } catch (Throwable $ex) {
            echo json_encode(['error' => (int)($ex->status ?? 0) === 404 ? t('حساب الإعلانات غير متاح، فتعذّر البحث. حدّث الصفحة.') : ads_err($ex)], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    echo json_encode(['results' => $out, 'via' => implode('، ', $via ?? [])], JSON_UNESCAPED_UNICODE);
    exit;
}

$goals = [
    'engagement' => t('تفاعل (لايكات وتعليقات)'),
    'traffic' => t('زيارات للموقع'),
    'awareness' => t('انتشار ووصول'),
    'video_views' => t('مشاهدات فيديو'),
    'messages' => t('محادثات'),
    'lead_generation' => t('جمع بيانات عملاء'),
    'conversions' => t('مبيعات أو تسجيلات في الموقع'),
];
$ctas = ['LEARN_MORE' => t('اعرف أكتر'), 'SHOP_NOW' => t('اشتري دلوقتي'), 'SIGN_UP' => t('سجل'), 'CONTACT_US' => t('كلمنا'),
    'BOOK_TRAVEL' => t('احجز'), 'GET_QUOTE' => t('اطلب عرض سعر'), 'SUBSCRIBE' => t('اشترك')];

/** المحادثات ونماذج العملاء تفتح داخل المنصة، فلا تحتاج رابطًا */
function adc_needs_link(array $f): bool { return !in_array($f['goal'], ['messages', 'lead_generation'], true); }
/** يقرأ النموذج ويرجع [بيانات, أخطاء]. $targets: الحسابات المتاحة فعلًا للعضو؛ العملة منها لا من المتصفح. null = بلا تحقق (المسودات) */
function adc_read_form(array $in, array $goals, array $ctas, ?array $targets = null): array
{
    $in = array_filter($in, function ($v) { return $v === null || is_scalar($v); });
    $f = [
        'target' => (string)($in['target'] ?? ''),
        'mode' => ($in['mode'] ?? '') === 'new' ? 'new' : 'boost',
        'name' => trim((string)($in['name'] ?? '')),
        'goal' => (string)($in['goal'] ?? 'engagement'),
        'post' => trim((string)($in['post'] ?? '')),
        'post_manual' => trim((string)($in['post_manual'] ?? '')),
        'headline' => trim((string)($in['headline'] ?? '')),
        'body' => trim((string)($in['body'] ?? '')),
        'link' => trim((string)($in['link'] ?? '')),
        'cta' => (string)($in['cta'] ?? 'LEARN_MORE'),
        'image_url' => trim((string)($in['image_url'] ?? '')),
        'media' => ($in['media'] ?? '') === 'video' ? 'video' : 'image', 'video_url' => trim((string)($in['video_url'] ?? '')),
        'dest' => in_array($in['dest'] ?? '', ['messenger', 'instagram_direct'], true) ? $in['dest'] : 'whatsapp', 'wa_number' => mb_substr(trim((string)($in['wa_number'] ?? '')), 0, 20),
        'lead_form' => mb_substr(trim((string)($in['lead_form'] ?? '')), 0, 60), 'pixel' => mb_substr(trim((string)($in['pixel'] ?? '')), 0, 60), 'event' => isset(ab_strings()['events'][$in['event'] ?? '']) ? $in['event'] : 'LEAD',
        'beneficiary' => mb_substr(trim((string)($in['beneficiary'] ?? '')), 0, 200),
        'budget' => mb_substr(trim((string)($in['budget'] ?? '')), 0, 30),
        'budget_type' => ($in['budget_type'] ?? '') === 'lifetime' ? 'lifetime' : 'daily',
        'start' => (string)($in['start'] ?? ''),
        'end' => (string)($in['end'] ?? ''),
        'countries' => implode(',', array_values(array_unique(array_filter(preg_split('/[\s,،;]+/u', strtoupper((string)($in['countries'] ?? ''))), function ($c) { return preg_match('/^[A-Z]{2}$/', $c); })))),
        'age_min' => max(18, min(65, (int)($in['age_min'] ?? 18))),
        'age_max' => max(18, min(65, (int)($in['age_max'] ?? 65))),
        'gender' => in_array($in['gender'] ?? '', ['male', 'female'], true) ? $in['gender'] : 'all',
        'interests' => (string)($in['interests'] ?? '[]'),
        'launch' => ($in['launch'] ?? '') === 'active' ? 'active' : 'paused',
    ];
    $errors = [];
    foreach (['_tok', '_unk', '_draft'] as $k) if (!empty($in[$k])) $f[$k] = (string)$in[$k];
    $parts = array_pad(explode('|', $f['target']), 3, ''); $cur = preg_match('/^[A-Z]{3}$/', $parts[2]) ? $parts[2] : '';
    if ($targets !== null) {
        $tg = ads_target($targets, $parts[0], $parts[1]);
        if (!$tg) $errors[] = t('حساب الإعلانات المختار غير متاح لك أو متوقف. اختر حسابًا آخر.');
        else { $cur = (string)($tg['acc']['currency'] ?? ''); $f['target'] = $parts[0] . '|' . $parts[1] . '|' . $cur; }
    }
    $f['name'] = mb_substr($f['name'], 0, 200);
    if (mb_strlen($f['headline']) > 100) $errors[] = t('العنوان أطول من %s حرف.', 100);
    if (mb_strlen($f['body']) > 5000) $errors[] = t('نص الإعلان أطول من %s حرف.', 5000);
    if (strlen($f['link']) > 2000 || strlen($f['image_url']) > 2000) $errors[] = t('الرابط أطول من المسموح.');
    if ($f['post_manual'] !== '' && !preg_match('/^\d{5,30}(_\d{5,30})?$/', $f['post_manual'])) $errors[] = t('رقم المنشور أرقام فقط، مثل 1141994492327369_123456789.');
    if ($f['name'] === '') $errors[] = t('اكتب اسم للحملة.');
    if (!isset($goals[$f['goal']])) $errors[] = t('اختار هدف الحملة.');
    if ($f['mode'] === 'new' && $f['goal'] === 'video_views' && $f['media'] !== 'video') $errors[] = t('هدف المشاهدات يحتاج إلى فيديو.');
    if ($f['mode'] === 'boost' && in_array($f['goal'], ['lead_generation', 'conversions'], true)) $errors[] = t('هذا الهدف متاح للإعلان الجديد فقط.');
    if ($f['goal'] === 'messages' && $f['dest'] === 'whatsapp' && $f['wa_number'] !== '' && ab_phone($f['wa_number']) === '') $errors[] = ab_strings()['iWaNum'];
    if ($f['goal'] === 'lead_generation' && !preg_match('/^\d{5,30}$/', $f['lead_form'])) $errors[] = t('اختر نموذج جمع البيانات.');
    if ($f['goal'] === 'conversions' && !preg_match('/^\d{5,30}$/', $f['pixel'])) $errors[] = ab_strings()['iPixel'];
    $min = max(1.0, isset($tg['conn']) ? ads_budget_min(ab_platform_of((string)($tg['conn']['platform'] ?? '')), $cur) : 0.0); if ($f['budget_type'] === 'lifetime') $min *= max(1, adc_days(array_map(function ($x) { return is_string($x) && adc_iso($x) ? $x : ''; }, ['start' => $f['start'], 'end' => $f['end']]))); // الإجمالية توزّع على الأيام
    $amt = ads_amount($f['budget'], $cur, $aErr, $min); if ($amt === null) $errors[] = t('الميزانية: %s', $aErr); else $f['budget'] = $amt;
    if ($f['mode'] === 'boost' && $f['post'] === '' && $f['post_manual'] === '') $errors[] = t('اختار المنشور اللي عايز تروّجه.');
    if ($f['mode'] === 'new') {
        if ($f['headline'] === '' || $f['body'] === '') $errors[] = t('اكتب العنوان ونص الإعلان.');
        if (adc_needs_link($f) && (!filter_var($f['link'], FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $f['link']))) $errors[] = t('اكتب رابط صحيح يبدأ بـ https://');
        if (!isset($ctas[$f['cta']])) $f['cta'] = 'LEARN_MORE';
    }
    $countries = array_values(array_filter(explode(',', $f['countries']), function ($c) { return $c !== ''; }));
    if (!$countries) $errors[] = t('اختر دولة واحدة على الأقل.');
    if ($badC = array_diff($countries, ads_iso())) $errors[] = t('رمز دولة غير معروف: %s', implode('، ', $badC));
    $f['country_list'] = $countries;
    if ($f['beneficiary'] === '' && ab_eu(['countries' => $countries])) $errors[] = t('اكتب اسم الجهة المعلنة. يلزم للإعلان في الاتحاد الأوروبي.');
    if ($f['age_min'] > $f['age_max']) $errors[] = t('السن الأصغر لازم يكون أقل من الأكبر.');
    $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    foreach (['start', 'end'] as $dk) if ($f[$dk] !== '' && !(($dd = DateTime::createFromFormat('!Y-m-d', $f[$dk])) && $dd->format('Y-m-d') === $f[$dk])) { $errors[] = t('صيغة التاريخ غير صحيحة.'); $f[$dk] = ''; }
    if ($f['start'] !== '' && $f['start'] < $today) $errors[] = t('تاريخ البداية لازم يكون النهارده أو بعده.');
    if ($f['budget_type'] === 'lifetime' && $f['end'] === '') $errors[] = t('الميزانية الإجمالية محتاجة تاريخ نهاية.');
    if ($f['end'] !== '' && $f['end'] <= ($f['start'] ?: $today)) $errors[] = t('تاريخ النهاية لازم يكون بعد البداية.');
    $ints = json_decode($f['interests'], true);
    $f['interest_list'] = [];
    foreach (is_array($ints) ? $ints : [] as $i) {
        if (count($f['interest_list']) >= 25) break;
        if (!empty($i['id']) && !empty($i['name']) && preg_match('/^\d{1,32}$/', (string)$i['id'])) $f['interest_list'][] = ['id' => (string)$i['id'], 'name' => mb_substr((string)$i['name'], 0, 100)];
    }
    $f['interests'] = json_encode($f['interest_list'], JSON_UNESCAPED_UNICODE);
    if ($f['launch'] === 'active' && !can('ads.spend')) $errors[] = t('تشغيل الحملة فوراً لصاحب صلاحية الإنفاق فقط. اختر «متوقفة».');
    return [$f, $errors];
}

/** يحول التاريخ (يوم) لـ ISO بتوقيت الشركة */
function adc_iso(string $date, bool $end = false): ?string
{
    if ($date === '') return null;
    try {
        $d = new DateTime($date . ($end ? ' 23:59:00' : ' 00:00:00'), new DateTimeZone(site_timezone()));
        if (!$end && $d < new DateTime('now', new DateTimeZone(site_timezone()))) {
            return null; // النهارده: يبدأ فوراً
        }
        return $d->format(DATE_ATOM);
    } catch (Throwable $t) {
        return null;
    }
}

/** يبني الطلب اللي هيتبعت لـ Zernio */
function adc_payload(array $f): array
{
    [$connId, $adAccId, $cur] = array_pad(explode('|', $f['target']), 3, '');
    $targeting = ['countries' => $f['country_list'], 'ageMin' => $f['age_min'], 'ageMax' => $f['age_max'], 'gender' => $f['gender']];
    if ($f['interest_list']) $targeting['interests'] = $f['interest_list'];
    $p = [
        'accountId' => $connId, 'adAccountId' => $adAccId, 'name' => $f['name'], 'goal' => $f['goal'],
        'budgetAmount' => $f['budget'], 'budgetType' => $f['budget_type'],
        'status' => $f['launch'] === 'active' ? 'ACTIVE' : 'PAUSED',
    ];
    if ($cur !== '') $p['currency'] = $cur;
    if ($s = adc_iso($f['start'])) $p['startDate'] = $s;
    if ($e = adc_iso($f['end'], true)) $p['endDate'] = $e;
    if ($f['mode'] === 'boost') {
        $p['platformPostId'] = $f['post_manual'] !== '' ? $f['post_manual'] : $f['post'];
        $p['targeting'] = $targeting;
    } else {
        $p += ['headline' => $f['headline'], 'body' => $f['body'], 'linkUrl' => $f['link'], 'callToAction' => $f['cta']];
        if ($f['media'] === 'video') $p['video'] = array_filter(['url' => $f['video_url'], 'thumbnailUrl' => $f['image_url']]); else $p['imageUrl'] = $f['image_url'];
        if ($f['link'] === '') unset($p['linkUrl']);
        if ($f['goal'] === 'lead_generation') $p['leadGenFormId'] = $f['lead_form'];
        if ($f['goal'] === 'conversions') $p['goal'] = ab_goal('conversions', $f['event'], 'meta');
        if ($f['goal'] === 'conversions') $p['promotedObject'] = ['pixelId' => $f['pixel'], 'customEventType' => $f['event']];
        $p['targeting'] = $targeting;
    }
    if ($f['goal'] === 'messages') { unset($p['goal'], $p['linkUrl'], $p['callToAction']); $p += ab_chat_fields(['dest' => $f['dest'], 'waNumber' => $f['wa_number']]); }
    if ($f['beneficiary'] !== '' && ab_eu(['countries' => $f['country_list']])) $p += ['dsaBeneficiary' => $f['beneficiary'], 'dsaPayor' => $f['beneficiary']];
    return $p;
}

/** عدد أيام الحملة شاملًا يومي البداية والنهاية. 0 = بلا نهاية */
function adc_days(array $f): int
{
    if (($f['end'] ?? '') === '') return 0;
    $s = ($f['start'] ?? '') ?: (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    return max(1, (int)(new DateTime($s))->diff(new DateTime($f['end']))->days + 1);
}

$sk = 'adc_form_' . (int)ws('id');
$form = ($_SERVER['REQUEST_METHOD'] !== 'POST' && (!empty($_GET['draft']) || !empty($_GET['dup']))) ? null : ($_SESSION[$sk] ?? null); // رابط مسودة أو نسخة بيفتح هو
if (!empty($_GET['boost_post'])) { $form = ['mode' => 'boost', 'post' => mb_substr(is_string($_GET['boost_post']) ? $_GET['boost_post'] : '', 0, 80), 'boost_acc' => is_string($_GET['boost_acc'] ?? null) ? $_GET['boost_acc'] : '', 'goal' => 'engagement']; unset($_SESSION[$sk]); }
if (!$form && !empty($_GET['dup'])) {
    $form = ['name' => mb_substr(t('نسخة من %s', (string)($_GET['dup_name'] ?? '')), 0, 200), 'dup_acc' => (string)($_GET['dup_acc'] ?? ''), 'dup_cur' => preg_match('/^[A-Z]{3}$/', is_string($_GET['dup_cur'] ?? null) ? $_GET['dup_cur'] : '') ? $_GET['dup_cur'] : '',
        'budget' => (float)($_GET['dup_budget'] ?? 0) ?: '', 'budget_type' => ($_GET['dup_bt'] ?? '') === 'lifetime' ? 'lifetime' : 'daily'];
}
$step = 'form';

// المسودات: محفوظة على مستوى الشركة (آخر 20)
$draftKey = 'adc_drafts_' . (int)ws('id');
/** مسودة حساب لا يصل إليه العضو لا يراها ولا يفتحها ولا يحذفها. مسودة بلا حساب بعد: لصاحبها */
function adc_draft_ok(array $d): bool
{
    if (acc_allowed() === null) return true;
    $c = explode('|', (string)($d['form']['target'] ?? ''))[0]; return $c !== '' ? acc_ok($c) : (int)($d['uid'] ?? 0) === (int)(current_user()['id'] ?? 0);
}
$drafts = array_values(array_filter(json_decode((string)setting($draftKey, '[]'), true) ?: [], 'adc_draft_ok'));
if (!$form && !empty($_GET['draft'])) {
    foreach ($drafts as $d) if ($d['id'] === $_GET['draft']) { $form = $d['form']; $form['_draft'] = $d['id']; $form['launch'] = 'paused'; } // المسودة تُفتح متوقفة دائمًا
    if (!$form) { flash('error', t('هذه المسودة غير موجودة. ربما حذفها أحد زملائك.')); redirect(url('ad_builder')); }
}
/** يرفع صورة الإعلان إن أُرفقت. يرجع رسالة خطأ أو null */
function adc_image(Zernio $z, array &$f): ?string
{
    if ($f['mode'] !== 'new') return null;
    if ($f['media'] === 'video') {
        $vd = media_lib_file('video') ?: ($_FILES['video'] ?? null);
        if (is_array($vd) && in_array((int)($vd['error'] ?? 0), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return t('الفيديو أكبر من الحجم المسموح. ارفعه إلى المكتبة أو ضع رابطه.');
        if (media_is_file($vd)) {
            $vm = (string)(mime_content_type($vd['tmp_name']) ?: ''); if (!in_array($vm, ['video/mp4', 'video/quicktime'], true)) return t('الفيديو يجب أن يكون MP4 أو MOV.');
            try {
                $f['video_url'] = !empty($vd['lib']) ? media_public_url($z, (int)ws('id'), (int)$vd['lib_id'], 'ad', (string)($f['name'] ?? '')) : $z->uploadFile($vd['tmp_name'], basename((string)$vd['name']), $vm);
                if (empty($vd['lib'])) media_capture($vd['tmp_name'], (string)$vd['name'], t('الإعلانات'));
            } catch (Throwable $ex) { return ads_err($ex); }
        }
    }
    $img = media_lib_file('image') ?: ($_FILES['image'] ?? null);
    if (is_array($img) && in_array((int)($img['error'] ?? 0), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return t('الصورة أكبر من الحجم المسموح.');
    if (!media_is_file($img)) return null;
    $mime = (string)(mime_content_type($img['tmp_name']) ?: '');
    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) return t('الصورة لازم تكون JPG أو PNG.');
    if ((int)@filesize($img['tmp_name']) > 30 * 1048576) return t('الصورة أكبر من الحجم المسموح.');
    $wh = @getimagesize($img['tmp_name']); if (!$wh || $wh[0] < 400 || $wh[1] < 400) return t('الصورة صغيرة. أقل مقاس مقبول 400×400 بكسل.');
    try {
        $f['image_url'] = !empty($img['lib']) ? media_public_url($z, (int)ws('id'), (int)$img['lib_id'], 'ad', (string)($f['name'] ?? '')) : $z->uploadFile($img['tmp_name'], basename((string)$img['name']), $mime);
        if (empty($img['lib'])) media_capture($img['tmp_name'], (string)$img['name'], t('الإعلانات'));
    } catch (Throwable $ex) { return ads_err($ex); }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['draft_save', 'draft_delete'], true)) {
    $did = preg_replace('/[^a-f0-9]/', '', is_string($_POST['draft_id'] ?? null) ? $_POST['draft_id'] : ''); $uid = (int)(current_user()['id'] ?? 0);
    if ($_POST['action'] === 'draft_save') {
        [$f] = adc_read_form($_POST, $goals, $ctas); $iErr = $z ? sess_free(function () use ($z, &$f) { return adc_image($z, $f); }) : null; $f['launch'] = 'paused';
        $id = $did && !array_filter(json_decode((string)setting($draftKey, '[]'), true) ?: [], function ($d) use ($did) { return ($d['id'] ?? '') === $did && !adc_draft_ok($d); }) ? $did : bin2hex(random_bytes(6));
        $row = ['id' => $id, 'name' => $f['name'] !== '' ? $f['name'] : t('مسودة بدون اسم'), 'saved' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d H:i'), 'by' => (string)(current_user()['name'] ?? ''), 'uid' => $uid, 'form' => $f];
        setting_json_edit($draftKey, function (array $all) use ($id, $row) { // قفل: زميلان يحفظان معًا لا يمحو أحدهما الآخر
            $all = array_values(array_filter($all, function ($d) use ($id, &$row) { if (($d['id'] ?? '') !== $id) return true; $row['uid'] = $d['uid'] ?? $row['uid']; return false; }));
            array_unshift($all, $row); return array_slice($all, 0, 20);
        });
        unset($_SESSION[$sk]);
        flash('success', t('حُفظت المسودة. نحتفظ بآخر 20 مسودة.')); if ($iErr) flash('error', $iErr);
        redirect(url('ad_create', ['draft' => $id]));
    }
    $res = 'none';
    setting_json_edit($draftKey, function (array $all) use ($did, $uid, &$res) {
        foreach ($all as $k => $d) if (($d['id'] ?? '') === $did && $did !== '' && adc_draft_ok($d)) {
            if (!empty($d['uid']) && (int)$d['uid'] !== $uid && !can('team.manage')) { $res = 'no'; continue; }
            unset($all[$k]); $res = 'ok';
        }
        return array_values($all);
    });
    if ($res === 'ok') { log_activity('ads.draft_delete', $did); flash('success', t('حُذفت المسودة.')); }
    else flash('error', $res === 'no' ? t('هذه مسودة زميل آخر. يحذفها صاحبها أو مدير الفريق.') : t('هذه المسودة غير موجودة. ربما حذفها أحد زملائك.'));
    redirect(url('ad_create', ['edit' => 1]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? ''); $toReview = url('ad_create', ['step' => 'review']); $toEdit = url('ad_create', ['edit' => 1]);
    if ($action === 'reset') { unset($_SESSION[$sk]); redirect($toEdit); }
    if (!$z) { flash('error', $err ?: t('خدمة الربط غير متاحة الآن.')); redirect($toEdit); }
    if (!can('ads.spend')) { flash('error', t('إنشاء الحملات يتطلب صلاحية إدارة الإنفاق الإعلاني.')); redirect(url('ad_builder')); }
    try { $okTargets = ads_usable_accounts($z, ads_connections($z), true); }
    catch (Throwable $ex) {
        if ($action === 'review') $_SESSION[$sk] = adc_read_form($_POST, $goals, $ctas)[0] + array_intersect_key((array)$form, ['_tok' => 1, '_unk' => 1, '_idem' => 1]);
        flash('error', ads_err($ex)); redirect($action === 'review' ? $toEdit : $toReview);
    }
    if ($action === 'review') {
        unset($_POST['_tok'], $_POST['_unk'], $_POST['_idem']);
        [$f, $errors] = adc_read_form($_POST, $goals, $ctas, $okTargets);
        if (!$errors && ($m = sess_free(function () use ($z, &$f) { return adc_image($z, $f); }))) $errors[] = $m; // الرفع قد يطول: بقية الصفحات تفتح أثناءه
        if (!$errors && $f['mode'] === 'new' && $f['media'] === 'video' && (!filter_var($f['video_url'], FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $f['video_url']))) $errors[] = t('ارفع فيديو للإعلان أو ضع رابطًا يبدأ بـ https://');
        if (!$errors && $f['mode'] === 'new' && ($f['media'] === 'image' || $f['image_url'] !== '') && (!filter_var($f['image_url'], FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $f['image_url']))) $errors[] = t('ارفع صورة للإعلان أو ضع رابط صورة يبدأ بـ https://');
        // رمز لمرة واحدة لكل مراجعة. إن كانت نتيجة الإرسال السابق مجهولة يبقى الرمز نفسه حتى لا تُنشأ الحملة مرتين
        if (!empty($form['_unk'])) { $f['_unk'] = 1; $f['_tok'] = $form['_tok'] ?? ''; $f['_idem'] = $form['_idem'] ?? ''; } else { $f['_tok'] = bin2hex(random_bytes(16)); $f['_idem'] = bin2hex(random_bytes(12)); }
        $_SESSION[$sk] = $f;
        foreach ($errors as $m) flash('error', $m);
        redirect($errors ? $toEdit : $toReview);
    }
    if ($action === 'recheck' && $form && !empty($form['_unk'])) { // أكّد المستخدم أنه راجع الحملات ولم يجدها
        unset($form['_unk']); $form['_tok'] = bin2hex(random_bytes(16)); $_SESSION[$sk] = $form;
        log_activity('ads.create_retry', (string)($form['name'] ?? '')); redirect($toReview);
    }
    if ($action === 'submit') {
        if (!$form) { flash('error', t('أُرسلت هذه الحملة بالفعل أو انتهت الجلسة. راجع القائمة قبل إعادة الإنشاء.')); redirect(url('ad_builder', ['refresh' => 1])); }
        $tok = (string)($form['_tok'] ?? '');
        if ($tok === '' || !hash_equals($tok, is_string($_POST['tok'] ?? null) ? $_POST['tok'] : '')) { flash('error', t('تغيّرت بيانات الحملة في نافذة أخرى. راجعها ثم أنشئها.')); redirect($toReview); }
        [$f, $errors] = adc_read_form($form, $goals, $ctas, $okTargets);
        if ($errors) { foreach ($errors as $m) flash('error', $m); redirect($toEdit); }
        if ($f['launch'] === 'active' && empty($_POST['confirm_spend'])) { flash('error', t('ضع علامة على خانة التأكيد، فالحملة ستبدأ الصرف فورًا.')); redirect($toReview); }
        if ($f['launch'] === 'active' && ($ab = ada_block_run((int)ws('id'))) !== '') { flash('error', $ab . ' ' . t('اختر إنشاءها متوقفة.')); redirect($toEdit); }
        try {
            $payload = adc_payload($f);
            // مفتاح يبقى نفسه بعد «راجعتُ ولم أجدها»: إن كانت الأولى أُنشئت فعلًا أعادت المنصة نتيجتها ولم تنشئ ثانية. تعديل البيانات يعطي مفتاحًا آخر
            $ik = (string)($form['_idem'] ?? ''); $ik = $ik === '' ? '' : 'adc-' . sha1($ik . json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE));
            [$st, $r] = sess_free(function () use ($z, $f, $payload, $ik, $tok) { return ads_once($tok, function () use ($z, $f, $payload, $ik) { Zernio::$idem = $ik; return $f['goal'] === 'messages' ? ads_messaging($z, $payload) : ($f['mode'] === 'boost' ? ads_boost($z, $payload) : ads_create($z, $payload)); }); });
            if ($st === 'busy') { flash('error', t('الطلب قيد التنفيذ الآن. انتظر لحظات ثم راجع القائمة.')); redirect($toReview); }
            if ($st === 'done') { unset($_SESSION[$sk]); flash('success', t('أُنشئت هذه الحملة من قبل، ولم نكررها.')); redirect(url('ad_builder', ['refresh' => 1])); }
            if ($st !== 'ok') { $_SESSION[$sk]['_unk'] = 1; redirect($toReview); }
            log_activity('ads.create', $f['name'] . ' (' . $payload['status'] . ', ' . $f['budget'] . ' ' . ($payload['currency'] ?? '') . ' ' . $f['budget_type'] . ', ' . $payload['adAccountId'] . ')');
            unset($_SESSION[$sk]);
            flash('success', $f['launch'] === 'active' ? t('تم إنشاء الحملة وتشغيلها.') : t('أُنشئت الحملة وهي متوقفة. راجعها ثم شغّلها عندما تكون جاهزًا.'));
            foreach ((array)($r['warnings'] ?? []) as $w) flash('error', is_scalar($w) ? (string)$w : (string)($w['message'] ?? ''));
            $cid = (string)($r['ad']['platformCampaignId'] ?? $r['platformCampaignId'] ?? '');
            redirect($cid !== '' ? url('ad_campaign', ['id' => $cid, 'pf' => (string)($r['ad']['platform'] ?? '')]) : url('ad_builder', ['refresh' => 1]));
        } catch (Throwable $ex) {
            if (ads_unknown($ex) || (int)($ex->status ?? 0) === 409) $_SESSION[$sk]['_unk'] = 1; /* 409: الطلب الأول ما زال قيد التنفيذ */ else flash('error', ads_err($ex, true));
            redirect($toReview);
        }
    }
    redirect($toEdit);
}

if (($_GET['step'] ?? '') === 'review' && !$form) redirect(url('ad_builder'));
if (($_GET['step'] ?? '') === 'review' && $form) {
    $step = 'review';
}

$targets = []; $accErrs = [];
$posts = [];
$apiError = null;
$fxT = getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/ad_targets.json' : '';
if ($fxT && is_file($fxT)) { $fx = json_decode((string)file_get_contents($fxT), true) ?: []; $targets = $fx['targets'] ?? []; $posts = $fx['posts'] ?? []; } // اختبارات بس
elseif ($z) {
    try {
        $connections = ads_connections($z);
        $targets = ads_usable_accounts($z, $connections, true, $accErrs);
        if ($step === 'form') {
            $r = $z->posts(['status' => 'published', 'limit' => 50, 'profileId' => zernio_profile()]);
            foreach ($r['posts'] ?? [] as $p) {
                foreach ($p['platforms'] ?? [] as $pl) {
                    $acc = $pl['accountId'] ?? '';
                    $accId = is_array($acc) ? (string)($acc['_id'] ?? '') : (string)$acc;
                    if (!acc_ok($accId)) continue;
                    if (!empty($pl['platformPostId']) && in_array($pl['platform'] ?? '', ['facebook', 'instagram'], true)) {
                        $posts[] = ['conn' => $accId, 'id' => (string)$pl['platformPostId'], 'platform' => $pl['platform'], 'video' => (int)(bool)array_filter((array)($p['mediaItems'] ?? []), function ($m) { return ($m['type'] ?? '') === 'video'; }),
                            'text' => mb_substr(trim((string)($p['content'] ?? '')), 0, 80), 'date' => $p['publishedAt'] ?? $p['scheduledFor'] ?? $p['createdAt'] ?? null];
                    }
                }
            }
        }
    } catch (ZernioException $ex) {
        $apiError = ads_err($ex);
    }
}

$kbProducts = [];
$kbAll = kb_get((int)ws('id'));
$pos = [];
foreach ((array)($kbAll['pos_offers']['rows'] ?? []) as $r) if (trim((string)($r['offer'] ?? '')) !== '') $pos[mb_strtolower(trim($r['offer']))] = $r;
foreach ((array)($kbAll['services']['rows'] ?? []) as $r) {
    $n = trim((string)($r['name'] ?? '')); if ($n === '') continue;
    $pp = $pos[mb_strtolower($n)] ?? [];
    $kbProducts[] = ['name' => $n, 'price' => (string)($r['price'] ?? ''), 'details' => (string)($r['details'] ?? ''), 'audience' => (string)($pp['audience'] ?? ''), 'problem' => (string)($pp['problem'] ?? ''), 'pod' => (string)($pp['pod'] ?? '')];
}
$kbSite = (string)($kbAll['contact']['website'] ?? $kbAll['company']['website'] ?? '');
render(t('منشئ الحملات'), 'ad_create', function () use ($z, $apiError, $accErrs, $targets, $posts, $form, $step, $goals, $ctas, $drafts, $kbProducts, $kbSite) {
    if (!$z) { no_api_box(); return; }
    ab_mode_switch('ad_create');
    $f = $form ?? [];
    if (!empty($f['post']) && !in_array($f['post'], array_column($posts, 'id'), true)) { $f['post_manual'] = $f['post']; $f['post'] = ''; }
    $v = function ($k, $d = '') use ($f) { return $f[$k] ?? $d; };
    ?>
    <div class="<?= $step === 'review' ? 'max-w-3xl' : '' ?> space-y-5">
      <a href="<?= e(url('ad_builder')) ?>" class="link text-sm"><?= e(is_rtl() ? '→' : '←') ?> <?= e(t('رجوع للحملات')) ?></a>
      <?php if ($apiError) error_box($apiError); echo ads_notes_html($accErrs); ?>
      <?php if (!$targets && !$apiError): ?>
        <?php ads_empty_state(); ?>
        <p class="text-sm text-ink-500"><?= e(t('إنشاء الحملات من هنا متاح حالياً لحسابات Meta (فيسبوك وانستجرام) اللي حالتها شغالة.')) ?></p>
      <?php elseif ($step === 'review'):
        $payload = adc_payload($f);
        $tgt = null;
        foreach ($targets as $t) if ($t['conn']['_id'] . '|' . $t['acc']['id'] === implode('|', array_slice(explode('|', (string)($f['target'] ?? '')), 0, 2))) $tgt = $t;
        $cur = (string)($tgt['acc']['currency'] ?? $payload['currency'] ?? '');
        $money = ads_money($f['budget'], $cur ?: null);
        ?>
        <section class="card p-5 space-y-4">
          <h2 class="text-lg font-bold text-ink-900"><?= e(t('مراجعة قبل الإنشاء')) ?></h2>
          <div class="rounded-xl bg-brand-50 border border-brand-200 p-4">
            <div class="text-sm text-ink-600"><?= e(t('الميزانية')) ?></div>
            <div class="text-2xl font-bold text-ink-900"><?= e($f['budget_type'] === 'lifetime' ? t('%s إجمالي', $money) : t('%s يومياً', $money)) ?></div>
            <?php $days = adc_days($f); $total = $f['budget_type'] === 'daily' ? $f['budget'] * ($days ?: 30) : $f['budget']; ?>
            <div class="text-xs text-ink-600 mt-1"><?= e($f['budget_type'] === 'lifetime' ? ($days ? t('أي نحو %s يوميًا على مدى %s يوم.', ads_money($f['budget'] / $days, $cur ?: null), $days) : '')
              : ($days ? t('أي %s على الأكثر خلال %s يوم.', ads_money($total, $cur ?: null), $days) : t('أي نحو %s في 30 يومًا إن بقيت تعمل بلا تاريخ نهاية.', ads_money($total, $cur ?: null)))) ?></div>
          </div>
          <?php $refB = (float)($_SESSION['ads_budget_ref_' . (int)ws('id')][$cur] ?? 0); $dayB = $f['budget_type'] === 'daily' ? $f['budget'] : ($days ? $f['budget'] / $days : 0);
          if ($refB > 0 && $dayB >= $refB * 3): ?><p class="text-sm font-semibold text-red-700 bg-red-50 border border-red-200 rounded-xl p-3" role="alert"><?= e(t('انتبه: الصرف اليومي هنا %s ضعف المعتاد في حملاتك (%s). تأكد من عدد الأصفار.', round($dayB / $refB, 1), ads_money($refB, $cur))) ?></p><?php endif; ?>
          <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-ink-500"><?= e(t('اسم الحملة')) ?></dt><dd class="font-medium text-ink-900"><?= e($f['name']) ?></dd></div>
            <div><dt class="text-ink-500"><?= e(t('حساب الإعلانات')) ?></dt><dd class="font-medium text-ink-900"><?= e($tgt ? (($tgt['acc']['name'] ?? '') . ' (' . $tgt['acc']['id'] . ')') : $payload['adAccountId']) ?></dd></div>
            <div><dt class="text-ink-500"><?= e(t('النوع')) ?></dt><dd class="font-medium text-ink-900"><?= e($f['mode'] === 'boost' ? t('ترويج منشور موجود') : ($f['media'] === 'video' ? t('إعلان جديد بفيديو') : t('إعلان جديد بصورة'))) ?></dd></div>
            <div><dt class="text-ink-500"><?= e(t('الهدف')) ?></dt><dd class="font-medium text-ink-900"><?= e($goals[$f['goal']] ?? $f['goal']) ?></dd></div>
            <div><dt class="text-ink-500"><?= e(t('المدة')) ?></dt><dd class="font-medium text-ink-900"><?= e(t('من %s إلى %s', $f['start'] ?: t('لحظة التشغيل'), $f['end'] ?: t('أن توقفها'))) ?></dd></div>
            <div><dt class="text-ink-500"><?= e(t('الجمهور')) ?></dt><dd class="font-medium text-ink-900"><?= e(t('%s · سن %s-%s · %s', implode('، ', array_map('ads_country_name', $f['country_list'])), $f['age_min'], $f['age_max'], ['all' => t('الكل'), 'male' => t('رجالة'), 'female' => t('ستات')][$f['gender']])) ?></dd></div>
            <?php $SB = ab_strings(); $ex = ['messages' => [$SB['dest'], ($SB['dests'][$f['dest']] ?? '') . ($f['dest'] === 'whatsapp' && $f['wa_number'] !== '' ? ' ' . $f['wa_number'] : '')], 'lead_generation' => [t('نموذج جمع البيانات'), $f['lead_form']], 'conversions' => [$SB['pixel'], $f['pixel'] . ' · ' . ($SB['events'][$f['event']] ?? '')]][$f['goal']] ?? null; if ($ex): ?><div><dt class="text-ink-500"><?= e($ex[0]) ?></dt><dd class="font-medium text-ink-900"><?= e($ex[1]) ?></dd></div><?php endif; ?>
            <?php if ($f['interest_list']): ?><div class="sm:col-span-2"><dt class="text-ink-500"><?= e(t('الاهتمامات')) ?></dt><dd class="font-medium text-ink-900"><?= e(implode('، ', array_column($f['interest_list'], 'name'))) ?></dd></div><?php endif; ?>
            <?php if ($f['mode'] === 'boost'): ?>
              <div class="sm:col-span-2"><dt class="text-ink-500"><?= e(t('المنشور')) ?></dt><dd class="font-medium text-ink-900"><span dir="ltr"><?= e($payload['platformPostId']) ?></span></dd></div>
            <?php else: ?>
              <div class="sm:col-span-2 flex gap-3">
                <?php if ($f['media'] === 'video'): ?><video src="<?= e($f['video_url']) ?>" controls preload="metadata" class="w-40 rounded-lg bg-ink-100"></video><?php else: ?><img src="<?= e($f['image_url']) ?>" alt="<?= e(t('صورة الإعلان')) ?>" class="w-24 h-24 rounded-lg object-cover bg-ink-100" referrerpolicy="no-referrer"><?php endif; ?>
                <div><div class="font-semibold text-ink-900"><?= e($f['headline']) ?></div><p class="text-ink-700 whitespace-pre-line"><?= e($f['body']) ?></p>
                  <div class="text-xs text-ink-500 mt-1"><?= e($f['goal'] === 'messages' ? $SB['chatCta'] : ($ctas[$f['cta']] ?? '')) ?><?php if ($f['link'] !== '' && adc_needs_link($f)): ?> · <span dir="ltr"><?= e($f['link']) ?></span><?php endif; ?></div></div>
              </div>
            <?php endif; ?>
            <div class="sm:col-span-2"><dt class="text-ink-500"><?= e(t('بعد الإنشاء')) ?></dt>
              <dd class="font-medium <?= $f['launch'] === 'active' ? 'text-red-700' : 'text-ink-900' ?>"><?= e($f['launch'] === 'active' ? t('هتشتغل فوراً وتبدأ تصرف') : t('هتتعمل متوقفة - مفيش أي صرف لحد ما تشغلها')) ?></dd></div>
          </dl>
          <?php if (!empty($f['_unk'])): ?>
          <div class="rounded-xl border border-amber-300 bg-amber-50 text-amber-900 p-4 space-y-3" role="alert">
            <p class="text-sm font-semibold"><?= e(t('انقطع الاتصال قبل أن تؤكد المنصة إنشاء الحملة، وقد تكون أُنشئت.')) ?></p>
            <p class="text-sm"><?= e(t('افتح قائمة الحملات وابحث عن «%s». إن وجدتها فلا تعد الإنشاء، حتى لا تدفع مرتين.', $f['name'])) ?></p>
            <div class="flex flex-wrap gap-2"><a class="btn-primary" target="_blank" rel="noopener" href="<?= e(url('ad_builder', ['refresh' => 1])) ?>"><?= e(t('افتح قائمة الحملات')) ?></a>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="recheck"><button class="btn-ghost"><?= e(t('راجعتها ولم أجد الحملة: اسمح بالإنشاء')) ?></button></form></div>
          </div>
          <?php elseif (!$tgt): ?>
          <p class="text-sm text-red-700" role="alert"><?= e(t('حساب الإعلانات المختار غير متاح الآن. ارجع للتعديل واختر حسابًا آخر.')) ?> <a class="link" href="<?= e(url('ad_create', ['edit' => 1])) ?>"><?= e(t('رجوع للتعديل')) ?></a></p>
          <?php else: ?>
          <form method="post" class="space-y-3" onsubmit="var b=this.querySelector('.btn-primary');setTimeout(function(){b.disabled=true},0)">
            <?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="tok" value="<?= e((string)($f['_tok'] ?? '')) ?>">
            <?php if ($f['launch'] === 'active'): ?>
              <?= ads_spend_confirm(t('موافق إن الحملة دي هتشتغل فوراً وتصرف لحد %s.', $f['budget_type'] === 'lifetime' ? t('%s إجمالي', $money) : t('%s يومياً', $money))) ?>
            <?php endif; ?>
            <div class="flex flex-wrap gap-2">
              <button class="btn-primary"><?= e($f['launch'] === 'active' ? t('إنشاء وتشغيل') : t('إنشاء الحملة (متوقفة)')) ?></button>
              <a href="<?= e(url('ad_create', ['edit' => 1])) ?>" class="btn-ghost"><?= e(t('رجوع للتعديل')) ?></a>
            </div>
          </form>
          <?php endif; ?>
        </section>
      <?php else: ?>
        <form method="post" enctype="multipart/form-data" class="space-y-5" id="adcForm">
          <?= csrf_field() ?><input type="hidden" name="action" value="review">
          <section class="card p-5 space-y-4">
            <h2 class="font-bold text-ink-900"><?= e(t('1. الحساب والهدف')) ?></h2>
            <div>
              <label class="label" for="adcTarget"><?= e(t('حساب الإعلانات')) ?></label>
              <select name="target" class="input" id="adcTarget" required>
                <?php foreach ($targets as $t): $val = $t['conn']['_id'] . '|' . $t['acc']['id'] . '|' . ($t['acc']['currency'] ?? ''); ?>
                  <option value="<?= e($val) ?>" data-name="<?= e($t['acc']['name'] ?? $t['acc']['id']) ?>" data-conn="<?= e($t['conn']['_id']) ?>" data-acc="<?= e($t['acc']['id']) ?>" data-min="<?= e((string)max(1, ads_budget_min(ab_platform_of((string)($t['conn']['platform'] ?? '')), (string)($t['acc']['currency'] ?? '')))) ?>" <?= implode('|', array_slice(explode('|', (string)$v('target')), 0, 2)) === $t['conn']['_id'] . '|' . $t['acc']['id'] || ($v('boost_acc') !== '' && $v('boost_acc') === (string)$t['conn']['_id']) || ($v('dup_acc') !== '' && preg_replace('/^act_/', '', (string)$v('dup_acc')) === preg_replace('/^act_/', '', (string)$t['acc']['id'])) ? 'selected' : '' ?>><?= e(($t['acc']['name'] ?? $t['acc']['id']) . ' · ' . ($t['acc']['currency'] ?? '') . ' - ' . (ads_target_via($targets, $t) ?: ($t['conn']['displayName'] ?? ''))) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="label" for="adc-f2"><?= e(t('اسم الحملة')) ?></label>
              <input id="adc-f2" name="name" class="input" required maxlength="200" value="<?= e($v('name')) ?>" placeholder="<?= e(t('مثلاً: عرض نوفمبر')) ?>">
            </div>
            <div>
              <label class="label" for="adc-f3"><?= e(t('الهدف')) ?></label>
              <select id="adc-f3" name="goal" class="input">
                <?php foreach ($goals as $k => $g): ?><option value="<?= e($k) ?>" <?= $v('goal', 'engagement') === $k ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
              </select>
            </div>
            <?php $SB = ab_strings(); ?>
            <div data-goal="messages" class="grid sm:grid-cols-2 gap-3">
              <div><label class="label" for="adc-g1"><?= e($SB['dest']) ?></label><select id="adc-g1" name="dest" class="input"><?php foreach ($SB['dests'] as $k => $g): ?><option value="<?= e($k) ?>" <?= $v('dest', 'whatsapp') === $k ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
              <div data-dest="whatsapp"><label class="label" for="adc-g2"><?= e($SB['waNum']) ?></label><input id="adc-g2" name="wa_number" inputmode="tel" maxlength="20" class="input" dir="ltr" value="<?= e($v('wa_number')) ?>" placeholder="+966501234567"><p class="text-xs text-ink-500 mt-1"><?= e($SB['waNumH']) ?></p></div>
            </div>
            <div data-goal="lead_generation"><label class="label" for="adc-g3"><?= e(t('نموذج جمع البيانات')) ?></label><input id="adc-g3" name="lead_form" data-list="forms" data-pick="<?= e($SB['formPick']) ?>" data-empty="<?= e($SB['formEmpty']) ?>" class="input" dir="ltr" inputmode="numeric" maxlength="30" value="<?= e($v('lead_form')) ?>"><p class="text-xs text-ink-500 mt-1"></p></div>
            <div data-goal="conversions" class="grid sm:grid-cols-2 gap-3">
              <div><label class="label" for="adc-g4"><?= e($SB['pixel']) ?></label><input id="adc-g4" name="pixel" data-list="pixels" data-pick="<?= e($SB['pixelNone']) ?>" data-empty="<?= e($SB['pixelEmpty']) ?>" class="input" dir="ltr" inputmode="numeric" maxlength="30" value="<?= e($v('pixel')) ?>"><p class="text-xs text-ink-500 mt-1"></p></div>
              <div><label class="label" for="adc-g5"><?= e($SB['event']) ?></label><select id="adc-g5" name="event" class="input"><?php foreach ($SB['events'] as $k => $g): ?><option value="<?= e($k) ?>" <?= $v('event', 'LEAD') === $k ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
            </div>
          </section>

          <section class="card p-5 space-y-4">
            <h2 class="font-bold text-ink-900"><?= e(t('2. الإعلان')) ?></h2>
            <div class="flex flex-wrap gap-4 text-sm">
              <label class="flex items-center gap-2"><input type="radio" name="mode" value="boost" <?= $v('mode', 'boost') === 'boost' ? 'checked' : '' ?>> <?= e(t('ترويج منشور موجود')) ?></label>
              <label class="flex items-center gap-2"><input type="radio" name="mode" value="new" <?= $v('mode') === 'new' ? 'checked' : '' ?>> <?= e(t('إعلان جديد بصورة أو فيديو')) ?></label>
            </div>
            <div data-mode="boost" class="space-y-3">
              <div>
                <label class="label" for="adcPost"><?= e(t('اختر من منشوراتك السابقة')) ?></label>
                <select name="post" class="input" id="adcPost">
                  <option value=""><?= e($posts ? t('- اختار -') : t('مفيش منشورات منشورة على فيسبوك/انستجرام')) ?></option>
                  <?php foreach ($posts as $p): ?>
                    <option value="<?= e($p['id']) ?>" data-conn="<?= e($p['conn']) ?>" data-video="<?= (int)($p['video'] ?? 0) ?>" data-pf="<?= e($p['platform']) ?>" <?= $v('post') === $p['id'] ? 'selected' : '' ?>><?= e(fmt_date($p['date'], 'd/m') . ' · ' . platform_label($p['platform']) . ' · ' . ($p['text'] ?: t('(بدون نص)'))) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if (count($posts) >= 50): ?><p class="text-xs text-ink-500 mt-1"><?= e(t('تظهر آخر 50 منشورًا فقط. للأقدم اكتب رقم المنشور.')) ?></p><?php endif; ?>
              </div>
              <div>
                <label class="label" for="adc-f5"><?= e(t('أو اكتب رقم المنشور على المنصة')) ?></label>
                <input id="adc-f5" name="post_manual" pattern="\d{5,30}(_\d{5,30})?" title="<?= e(t('رقم المنشور أرقام فقط، مثل 1141994492327369_123456789.')) ?>" class="input" dir="ltr" value="<?= e($v('post_manual')) ?>" placeholder="1141994492327369_123456789">
                <p class="text-xs text-ink-500 mt-1"><?= e(t('لمنشور فيسبوك: رقم الصفحة_رقم المنشور. لانستجرام: رقم الميديا.')) ?></p>
              </div>
            </div>
            <div data-mode="new" class="space-y-3">
              <div><label class="label" for="adc-f6"><?= e(t('العنوان')) ?></label><input id="adc-f6" name="headline" class="input" maxlength="100" value="<?= e($v('headline')) ?>"></div>
              <div><label class="label" for="adc-f7"><?= e(t('نص الإعلان')) ?></label><textarea id="adc-f7" data-ai="ad_copy,improve,shorten" name="body" rows="3" maxlength="5000" class="input"><?= e($v('body')) ?></textarea></div>
              <div class="grid sm:grid-cols-2 gap-3" data-link>
                <div><label class="label" for="adc-f8"><?= e(t('الرابط')) ?></label><input id="adc-f8" name="link" type="url" class="input" dir="ltr" value="<?= e($v('link')) ?>" placeholder="https://"></div>
                <div><label class="label" for="adc-f9"><?= e(t('زرار الإعلان')) ?></label>
                  <select id="adc-f9" name="cta" class="input"><?php foreach ($ctas as $k => $c): ?><option value="<?= e($k) ?>" <?= $v('cta') === $k ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
              </div>
              <div><label class="label" for="adc-m1"><?= e(t('نوع الوسائط')) ?></label><select id="adc-m1" name="media" class="input"><option value="image"><?= e(t('صورة')) ?></option><option value="video" <?= $v('media') === 'video' ? 'selected' : '' ?>><?= e(t('فيديو')) ?></option></select></div>
              <div class="grid sm:grid-cols-2 gap-3" data-media-box="video">
                <div><label class="label" for="adc-v1"><?= e(t('ملف الفيديو (MP4 أو MOV)')) ?></label><input id="adc-v1" data-fx-file type="file" name="video" accept="video/mp4,video/quicktime" class="input"></div>
                <div><label class="label" for="adc-v2"><?= e(t('أو رابط الفيديو')) ?></label><input id="adc-v2" name="video_url" type="url" data-media="video" class="input" dir="ltr" value="<?= e($v('video_url')) ?>" placeholder="https://"></div>
              </div>
              <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="label" for="adc-f10"><?= e(t('صورة الإعلان (JPG/PNG)')) ?></label><input id="adc-f10" data-fx-file type="file" name="image" accept="image/jpeg,image/png" class="input"></div>
                <div><label class="label" for="adc-f11"><?= e(t('أو رابط صورة')) ?></label><input id="adc-f11" name="image_url" type="url" data-media="image" class="input" dir="ltr" value="<?= e($v('image_url')) ?>" placeholder="https://"></div>
              </div>
            </div>
          </section>

          <section class="card p-5 space-y-4">
            <h2 class="font-bold text-ink-900"><?= e(t('3. الميزانية والمدة')) ?></h2>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><label class="label" for="adc-f12"><?= e(t('المبلغ')) ?></label><input id="adc-f12" name="budget" type="text" inputmode="decimal" dir="ltr" maxlength="20" required class="input text-start" aria-describedby="adc-bn" data-cur="<?= e((string)$v('dup_cur')) ?>" value="<?= e((string)$v('budget', '')) ?>"><p id="adc-bn" class="text-xs text-ink-600 mt-1" role="status"></p></div>
              <div><label class="label" for="adc-f13"><?= e(t('نوع الميزانية')) ?></label>
                <select id="adc-f13" name="budget_type" class="input">
                  <option value="daily" <?= $v('budget_type', 'daily') === 'daily' ? 'selected' : '' ?>><?= e(t('يومية')) ?></option>
                  <option value="lifetime" <?= $v('budget_type') === 'lifetime' ? 'selected' : '' ?>><?= e(t('إجمالية للحملة كلها')) ?></option>
                </select></div>
            </div>
            <details class="group rounded-xl border border-ink-200"<?= $v('start') || $v('end') ? ' open' : '' ?>>
              <summary class="flex items-center gap-2 cursor-pointer select-none px-3 py-2 text-sm text-ink-600 hover:text-ink-900"><?= ui_icon('chevron-left', 'w-4 h-4 transition group-open:-rotate-90') ?><?= e(t('تواريخ البدء والانتهاء (اختياري)')) ?></summary>
              <div class="grid sm:grid-cols-2 gap-3 px-3 pb-3">
                <div><label class="label" for="adc-f14"><?= e(t('تبدأ')) ?></label><input id="adc-f14" data-dp="start" data-dp-to="#adc-f15" name="start" type="date" min="<?= e((new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d')) ?>" class="input" value="<?= e($v('start')) ?>"></div>
                <div><label class="label" for="adc-f15"><?= e(t('تنتهي (إلزامي مع الميزانية الإجمالية)')) ?></label><input id="adc-f15" data-dp="end" data-dp-from="#adc-f14" name="end" type="date" min="<?= e((new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d')) ?>" class="input" value="<?= e($v('end')) ?>"></div>
              </div>
            </details>
            <p class="text-xs text-ink-500"><?= e(t('العملة هي عملة حساب الإعلانات اللي اخترته.')) ?></p>
          </section>

          <section class="card p-5 space-y-4">
            <h2 class="font-bold text-ink-900"><?= e(t('4. الجمهور')) ?></h2>
            <div>
              <label class="label" for="adcCountries"><?= e(t('الدول')) ?></label>
              <input name="countries" id="adcCountries" class="input" dir="ltr" value="<?= e($v('countries', ws_country())) ?>" placeholder="EG, SA, AE">
            </div>
            <div id="adcEu"><label class="label" for="adc-eu"><?= e($SB['beneficiary']) ?></label><input id="adc-eu" name="beneficiary" maxlength="200" class="input" value="<?= e($v('beneficiary')) ?>"><p class="text-xs text-ink-500 mt-1"><?= e($SB['beneficiaryH']) ?></p></div>
            <div class="grid grid-cols-3 gap-3">
              <div><label class="label" for="adc-f17"><?= e(t('من سن')) ?></label><input id="adc-f17" name="age_min" type="number" min="18" max="65" class="input" value="<?= e($v('age_min', '18')) ?>"></div>
              <div><label class="label" for="adc-f18"><?= e(t('لحد سن')) ?></label><input id="adc-f18" name="age_max" type="number" min="18" max="65" class="input" value="<?= e($v('age_max', '65')) ?>"></div>
              <div><label class="label" for="adc-f19"><?= e(t('النوع')) ?></label>
                <select id="adc-f19" name="gender" class="input">
                  <?php foreach (['all' => t('الكل'), 'male' => t('رجالة'), 'female' => t('ستات')] as $k => $g): ?><option value="<?= e($k) ?>" <?= $v('gender', 'all') === $k ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
                </select></div>
            </div>
            <details class="group rounded-xl border border-ink-200"<?= $v('interests', '[]') !== '[]' ? ' open' : '' ?>>
              <summary class="flex items-center gap-2 cursor-pointer select-none px-3 py-2 text-sm text-ink-600 hover:text-ink-900"><?= ui_icon('chevron-left', 'w-4 h-4 transition group-open:-rotate-90') ?><?= e(t('استهداف اهتمامات معيّنة (اختياري)')) ?></summary>
              <div class="px-3 pb-3">
                <input type="hidden" name="interests" id="adcInterests" value="<?= e($v('interests', '[]')) ?>">
                <div id="adcChips" class="flex flex-wrap gap-2 mb-1.5"></div>
                <input id="adcSearch" class="input" aria-label="<?= e(t('ابحث عن اهتمام')) ?>" aria-controls="adcResults" autocomplete="off" placeholder="<?= e(t('اكتب اهتمام وابحث، مثلاً: كرة القدم')) ?>">
                <div id="adcResults" aria-live="polite" class="mt-1 rounded-xl border border-ink-200 divide-y divide-ink-100 hidden max-h-60 overflow-y-auto bg-white"></div>
              </div>
            </details>
          </section>

          <section class="card p-5 space-y-3">
            <h2 class="font-bold text-ink-900"><?= e(t('5. بعد الإنشاء')) ?></h2>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="launch" value="paused" <?= $v('launch', 'paused') === 'paused' ? 'checked' : '' ?>> <?= e(t('اعملها متوقفة (مُستحسن) - أراجعها وأشغلها بعدين')) ?></label>
            <?php if (can('ads.spend')): ?>
              <label class="flex items-center gap-2 text-sm"><input type="radio" name="launch" value="active" <?= $v('launch') === 'active' ? 'checked' : '' ?>> <?= e(t('شغّلها فوراً (هتبدأ تصرف)')) ?></label>
            <?php endif; ?>
          </section>

          <div class="flex gap-2">
            <button class="btn-primary"><?= e(t('مراجعة')) ?></button>
            <?php if ($form): ?><button form="adcReset" class="btn-ghost"><?= e(t('ابدأ من الأول')) ?></button><?php endif; ?>
          </div>
        </form>
        <form method="post" id="adcReset"><?= csrf_field() ?><input type="hidden" name="action" value="reset"></form>
        <script>window.ADC = <?= json_encode(['today' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'), 'fx' => ['problem' => t('المشكلة: %s'), 'audience' => t('الجمهور: %s'), 'pod' => t('الاختلاف: %s')], 'dec' => 2,
          'preview' => t('معاينة الإعلان'), 'sponsored' => t('مُموَّل'), 'like' => t('إعجاب'), 'comment' => t('تعليق'), 'share' => t('مشاركة'),
          'ctas' => $ctas, 'noText' => t('نص الإعلان هيظهر هنا'), 'noHead' => t('العنوان'), 'boostHint' => t('هيتروّج المنشور ده زي ما هو'), 'pickPost' => t('اختار منشور عشان تشوف المعاينة'),
          'budget' => t('الميزانية'), 'perDay' => t('%s في اليوم'), 'total' => t('%s إجمالي'), 'days' => t('%s يوم'), 'estimate' => t('تقريبًا %s لو اشتغلت %s'), 'openEnd' => t('من غير تاريخ نهاية: بنحسب على 30 يوم'),
          'summary' => t('الملخص'), 'acc' => t('الحساب'), 'audience' => t('الجمهور'), 'age' => t('سن %s-%s'), 'launchPaused' => t('هتتعمل متوقفة، مفيش صرف'), 'launchActive' => t('هتشتغل فورًا وتبدأ تصرف'),
          'myCountry' => ws_country(), 'nearby' => ['EG' => ['SA', 'AE', 'KW'], 'SA' => ['AE', 'KW', 'QA', 'BH'], 'AE' => ['SA', 'QA', 'OM'], 'KW' => ['SA', 'AE', 'BH'], 'QA' => ['SA', 'AE', 'BH'], 'BH' => ['SA', 'KW', 'AE'], 'OM' => ['AE', 'SA'], 'JO' => ['SA', 'AE', 'PS'], 'MA' => ['DZ', 'TN', 'FR']][ws_country()] ?? ['SA', 'AE', 'EG'],
          'cSearch' => t('ابحث عن دولة...'), 'noBudget' => t('أدخل المبلغ لترى التقدير.'), 'cNames' => array_map(function ($c) { return lang() === 'ar' ? $c['ar'] : $c['en']; }, countries()), 'flags' => array_map(function ($c) { return $c['flag']; }, countries()),
          'csrf' => csrf_token(), 'goalsMap' => $goals,
          'products' => $kbProducts, 'site' => $kbSite, 'kbUrl' => url('knowledge'), 'draftId' => (string)$v('_draft'),
          'drafts' => array_map(function ($d) { return ['id' => $d['id'], 'name' => $d['name'], 'saved' => $d['saved'], 'by' => $d['by'], 'url' => url('ad_create', ['draft' => $d['id']])]; }, $drafts),
          'cpm' => $_SESSION['ads_cpm_ref_' . (int)ws('id')] ?? new stdClass(),
          'p' => ['pick' => t('اختار منتج أو خدمة من قاعدة المعرفة'), 'none' => t('مفيش منتجات في قاعدة المعرفة لسه'), 'add' => t('ضيفها من هنا'),
            'fmt' => [t('فيد فيسبوك'), t('ستوري'), t('انستجرام')], 'tpl' => t('ابدأ من قالب'),
            'tpls' => [['engagement', 'boost', t('تفاعل على منشور'), t('روّج منشور نجح لوحده عشان يوصل لناس أكتر')], ['traffic', 'new', t('زيارات للموقع'), t('إعلان بصورة ورابط يودّي على صفحة المنتج')], ['awareness', 'new', t('انتشار في منطقتك'), t('أكبر وصول بأقل تكلفة لناس في دولتك')], ['video_views', 'boost', t('مشاهدات فيديو'), t('روّج فيديو منشور عندك')]],
            'reach' => t('الظهور المتوقع'), 'reachTxt' => t('حوالي %s - %s ظهور'), 'reachBase' => t('محسوب من تكلفة الألف ظهور في حملاتك (%s). تقدير تقريبي، مش وعد.'), 'reachNone' => t('مفيش أرقام من حملاتك بالعملة دي عشان نقدّر الوصول'),
            'minD' => t('أقل ميزانية يومية: %s'), 'curCh' => t('أفرغنا المبلغ لأنه كان بعملة %s، وعملة هذا الحساب %s. اكتبه بعملة الحساب.'),
            'save' => t('احفظ كمسودة'), 'drafts' => t('المسودات'), 'del' => t('امسح'), 'delQ' => t('تمسح المسودة دي؟'), 'by' => t('%s · %s')],
          'ai' => ['copyBtn' => t('اكتب 3 نسخ بالذكاء الاصطناعي'), 'audBtn' => t('اقترح الجمهور بالذكاء الاصطناعي'), 'focus' => t('بتعلن عن إيه؟ (اختياري: منتج أو خدمة أو عرض)'),
            'wait' => t('بيكتب...'), 'waitAud' => t('بيختار الجمهور...'), 'use' => t('استخدم النسخة دي'), 'err' => t('ما قدرناش نكمل'), 'applied' => t('اتطبق الجمهور المقترح'),
            'noInt' => t('ما لقيناش الاهتمام "%s" على المنصة'), 'needAcc' => t('اختار حساب الإعلانات الأول'), 'overwriteQ' => t('لديك استهداف محدد (دول أو اهتمامات)، وسيستبدله الاقتراح الذكي. هل تريد المتابعة؟')],
          'chk' => ['title' => t('فحص قبل المراجعة'), 'ok' => t('كله تمام'), 'go' => t('كمّل للمراجعة'), 'fix' => t('ارجع أصلّح'),
            'words' => ['الأفضل', 'الأرخص', 'أرخص', 'مضمون', '100%', 'مجاني تمامًا', 'اضغط هنا', 'best', 'cheapest', 'guaranteed', 'click here', 'free money'],
            'wordHit' => t('فيه كلمة ممكن تخلي المنصة ترفض الإعلان: "%s"'), 'personal' => t('النص بيخاطب صفة شخصية ("هل أنت...")، وده ممنوع في سياسة Meta'),
            'longBody' => t('النص طويل (%s حرف)، اللي بيبان قبل "عرض المزيد" حوالي 125 حرف بس'), 'longHead' => t('العنوان طويل (%s حرف)، ممكن يتقص بعد 40'),
            'noVid' => t('لا يوجد فيديو للإعلان.'), 'vidGoal' => t('هدف المشاهدات يحتاج إلى فيديو.'), 'noForm' => t('اختر نموذج جمع البيانات.'), 'noPixel' => ab_strings()['iPixel'], 'waNum' => ab_strings()['iWaNum'], 'eu' => t('اكتب اسم الجهة المعلنة. يلزم للإعلان في الاتحاد الأوروبي.'), 'noImg' => t('مفيش صورة، الإعلان الجديد لازم يبقى له صورة'), 'noLink' => t('مفيش رابط، هدف الزيارات محتاج رابط'), 'badLink' => t('الرابط لازم يبدأ بـ https://'),
            'caps' => t('حروف كبيرة كتير، بتبان كأنها صراخ'), 'emoji' => t('إيموجي كتير (%s)، قللهم'), 'narrow' => t('الجمهور ضيق جدًا (سن %s-%s)، ممكن الإعلان ما يوصلش'),
            'noPost' => t('ما اخترتش منشور للترويج'), 'notVid' => t('هدف المشاهدات يحتاج منشور فيديو، والمنشور المختار ليس فيديو'), 'noAmt' => t('اكتب ميزانية صحيحة، مثل 50 أو 1,250'), 'noEnd' => t('الميزانية الإجمالية محتاجة تاريخ نهاية.'), 'noCountry' => t('اختر دولة واحدة على الأقل.'), 'endBefore' => t('تاريخ النهاية لازم يكون بعد البداية.'), 'warn' => t('تنبيه'), 'block' => t('لازم يتصلح')],
          'leave' => t('فيه تعديلات مش محفوظة. تخرج من غير مراجعة؟'), 'ref' => $_SESSION['ads_budget_ref_' . (int)ws('id')] ?? new stdClass(), 'overWarn' => t('تحذير: ده %s ضعف الميزانية اليومية المعتادة في حملاتك (%s). اتأكد من المبلغ.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <script src="assets/ui-ad_create.js?v=<?= asset_v('assets/ui-ad_create.js') ?>"></script>
        <script>window.ADCU = <?= json_encode(['steps' => [t('الحساب والهدف'), t('الإعلان'), t('الميزانية والجمهور'), t('الإطلاق')], 'next' => t('التالي'), 'back' => t('السابق'), 'chat' => ab_strings()['chatCta'], 'newOnly' => t('هذا الهدف يحتاج إلى إعلان جديد، فاخترناه لك.'), 'eu' => explode(' ', 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'), 'd1' => t('من أنهي حساب هتدفع، وعاوز الناس تعمل إيه.'), 'd2' => t('روّج منشور نجح، أو اعمل إعلان جديد بصورة ورابط.'), 'd3' => t('هتصرف كام وإمتى.'), 'd4' => t('مين اللي هيشوف الإعلان.'), 'd5' => t('تبدأ تصرف فورًا ولا تراجعها الأول.'),
          'boostD' => t('أسرع طريقة: المنشور بتفاعله اللي عليه بيوصل لناس أكتر.'), 'newD' => t('صورة وعنوان وزرار بيودّي على موقعك أو واتساب.'), 'pausedD' => t('مفيش أي صرف لحد ما تشغّلها بنفسك. مُستحسن.'), 'activeD' => t('هتبدأ تصرف أول ما تتراجع من المنصة.'),
          'noPosts' => t('مفيش منشورات منشورة على الحساب ده. اكتب رقم المنشور تحت أو اعمل إعلان جديد.'), 'age' => t('السن'), 'cur' => t('العملة'), 'less' => t('أقل'), 'more' => t('أكثر'), 'from' => t('من سن'), 'to' => t('لحد سن'), 'lab' => ['target' => t('حساب الإعلانات'), 'goal' => t('الهدف'), 'mode' => t('نوع الإعلان'), 'launch' => t('بعد الإنشاء'), 'post' => t('المنشور'), 'budget_type' => t('نوع الميزانية'), 'gender' => t('النوع')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <script>window.DPICK = <?= json_encode(['now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'), 'tz' => ab_tz_label()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/date-pick.js?v=<?= asset_v('assets/date-pick.js') ?>"></script>
        <script src="assets/ad-create-ui.js?v=<?= asset_v('assets/ad-create-ui.js') ?>"></script>
        <script>
        (function () {
          var form = document.getElementById('adcForm');
          function mode() { var m = form.querySelector('input[name=mode]:checked'); return m ? m.value : 'boost'; }
          function syncMode() { form.querySelectorAll('[data-mode]').forEach(function (el) { el.style.display = el.dataset.mode === mode() ? '' : 'none'; }); }
          form.querySelectorAll('input[name=mode]').forEach(function (r) { r.addEventListener('change', syncMode); }); syncMode();
          var target = document.getElementById('adcTarget'), postSel = document.getElementById('adcPost');
          function syncPosts() {
            var conn = target.selectedOptions[0] ? target.selectedOptions[0].dataset.conn : '';
            Array.prototype.forEach.call(postSel.options, function (o) { if (o.dataset.conn) { o.hidden = o.dataset.conn !== conn; if (o.hidden && o.selected) postSel.value = ''; } }); // منشور من حساب آخر لا يبقى مختارًا
          }
          target.addEventListener('change', syncPosts); syncPosts();
          var hidden = document.getElementById('adcInterests'), chips = document.getElementById('adcChips');
          var list = []; try { list = JSON.parse(hidden.value) || []; } catch (e) { list = []; }
          function draw() {
            hidden.value = JSON.stringify(list); chips.innerHTML = '';
            list.forEach(function (it, i) {
              var b = document.createElement('button'); b.type = 'button'; b.className = 'badge'; b.textContent = it.name + ' ×'; b.setAttribute('aria-label', <?= json_encode(t('حذف «%s»'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%s', it.name));
              b.onclick = function () { list.splice(i, 1); draw(); }; chips.appendChild(b);
            });
          }
          draw();
          window.adcAddInterest = function (it) { if (!list.some(function (x) { return x.id === it.id; })) { list.push({ id: it.id, name: it.name }); draw(); } };
          var box = document.getElementById('adcResults'), inp = document.getElementById('adcSearch'), timer, seq = 0;
          function msg(m) { box.innerHTML = ''; box.classList.remove('hidden'); var p = document.createElement('div'); p.className = 'p-2 text-sm text-ink-500'; p.textContent = m; box.appendChild(p); }
          inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
          inp.addEventListener('input', function () {
            clearTimeout(timer); var my = ++seq;
            var q = inp.value.trim(); if (q.length < 2) { box.classList.add('hidden'); return; }
            timer = setTimeout(function () {
              var o = target.selectedOptions[0]; if (!o) return;
              fetch('index.php?p=ad_create&ajax=1&dim=interest&q=' + encodeURIComponent(q) + '&conn=' + encodeURIComponent(o.dataset.conn) + '&acc=' + encodeURIComponent(o.dataset.acc))
                .then(function (r) { return r.json(); }).then(function (d) {
                  if (my !== seq) return; // رد أقدم من آخر كتابة
                  box.innerHTML = ''; box.classList.remove('hidden');
                  if (d.error || !(d.results || []).length) { msg(d.error || <?= json_encode(t('مفيش نتايج'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>); return; }
                  d.results.forEach(function (r) {
                    var b = document.createElement('button'); b.type = 'button'; b.className = 'block w-full text-start p-2 text-sm hover:bg-ink-50';
                    b.textContent = r.name + (r.size ? ' · ' + Number(r.size).toLocaleString() : '') + (r.path ? ' - ' + r.path : '');
                    b.onclick = function () { if (!list.some(function (x) { return x.id === r.id; })) list.push({ id: r.id, name: r.name }); draw(); box.classList.add('hidden'); inp.value = ''; };
                    box.appendChild(b);
                  });
                }).catch(function () { if (my === seq) msg(<?= json_encode(t('تعذّر البحث. تحقق من الاتصال وحاول مرة أخرى.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>); });
            }, 350);
          });
        })();
        </script>
      <?php endif; ?>
    </div>
    <?php
}, ['full' => true]);
