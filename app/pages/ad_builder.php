<?php
/** منشئ الحملات المتقدم: مشاريع → حملة → مجموعات → إعلانات */
$abJ = function (array $a, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
$err = null;
$z = zernio_or_null($err);
$wid = (int)ws('id');
$id = (int)($_GET['id'] ?? 0);
// صفحة واحدة للإعلانات: بدون مشروع ولا «حملة جديدة» → قائمة كل الحملات مع الفلاتر
if (!$id && ($_SERVER['REQUEST_METHOD'] !== 'POST' || in_array($_GET['view'] ?? '', ['approvals', 'plan'], true)) && empty($_GET['new']) && empty($_GET['ajax'])) { require __DIR__ . '/ads.php'; return; }
if (!can('ads.spend')) { if ($_SERVER['REQUEST_METHOD'] === 'POST' || !empty($_GET['ajax'])) $abJ(['ok' => false, 'error' => t('إنشاء الحملات يتطلب صلاحية إدارة الإنفاق الإعلاني.')], 403); flash('error', t('إنشاء الحملات يتطلب صلاحية إدارة الإنفاق الإعلاني.')); redirect(url('ad_builder')); }

// المشروع المطلوب موجود، ولحساب مسموح لهذا العضو: تحقق واحد لكل الطلبات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'new') {
    $abB = ab_get($wid, (int)($_POST['id'] ?? 0));
    if (!$abB || !ab_allowed($abB)) $abJ(['ok' => false, 'error' => t('المشروع مش موجود')], 404);
}

// ---- الذكاء الاصطناعي: بناء الحملة، جمهور مجموعة، نسخ إعلان، مراجعة الهيكل
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['ai_build', 'ai_plan', 'ai_ads', 'ai_audience', 'ai_copy', 'ai_review', 'ai_tr'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use')) { echo json_encode(['ok' => false, 'error' => t('مالكش صلاحية.')], JSON_UNESCAPED_UNICODE); exit; }
    if (!ai_connection()) { echo json_encode(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي أولًا من التكاملات.'), 'connect' => url('connectors')], JSON_UNESCAPED_UNICODE); exit; }
    $b = ab_get($wid, (int)($_POST['id'] ?? 0));
    if (!$b) { echo json_encode(['ok' => false, 'error' => t('المشروع مش موجود')]); exit; }
    $act = $_POST['action'] === 'ai_build' ? 'ai_plan' : $_POST['action']; $d = $b['data']; $p = (string)$d['platform']; $C = ab_caps($p);
    $in = json_decode((string)($_POST['input'] ?? '{}'), true) ?: [];
    $trA = $act === 'ai_tr' ? ($d['adSets'][(int)($in['set'] ?? 0) - 1]['ads'][(int)($in['ad'] ?? 0) - 1] ?? null) : null; if ($act === 'ai_tr') { if (!$trA || trim($trA['headline'] . $trA['body']) === '') $abJ(['ok' => false, 'error' => t('اكتب نص الإعلان أولًا.')]); $in['lang'] = ($in['lang'] ?? '') === 'en' ? 'en' : 'ar'; }
    $clip = function ($v, $n = 400) { return mb_substr(is_scalar($v) ? trim((string)$v) : json_encode($v, JSON_UNESCAPED_UNICODE), 0, $n); };
    $capTxt = 'المنصة: ' . ab_platform_label($p) . '. الأهداف المسموحة: ' . implode(', ', ($d['campaign']['goal'] ?? '') === 'catalog_sales' ? ['catalog_sales'] : array_diff($C['goals'], ['catalog_sales'])) . '. أزرار الإجراء المسموحة: ' . implode(', ', array_slice($C['ctas'], 0, 30))
        . '. أقصى طول للعنوان: ' . $C['maxHeadline'] . ($C['maxBody'] ? '. أقصى طول للنص: ' . $C['maxBody'] : '') . '. ميزانية على مستوى الحملة متاحة: ' . ($C['cbo'] ? 'نعم' : 'لا')
        . '. إعلانات أكثر من واحد في المجموعة: ' . ($C['maxAdsPerSet'] === 1 ? 'لا (إعلان واحد فقط)' : 'نعم') . '. استهداف الاهتمامات متاح: ' . ($C['targeting']['interests'] ? 'نعم' : 'لا')
        . '. العملة: ' . $d['currency'] . '. دولة الشركة: ' . ws_country() . '.';
    if (in_array(ab_kind($d), ['pmax', 'demand_gen'], true)) $capTxt .= ' نوع الحملة ' . ab_kind($d) . ': مجموعة إعلانية واحدة فقط وإعلان واحد فقط، 3 عناوين مختلفة أو أكثر حتى 30 حرفًا، ووصفان أو أكثر حتى 90 حرفًا أحدهما أقصر من 60 حرفًا.';
    // اللغة واللهجة اللي اختارها المستخدم (زي منشئ المحتوى)
    $dk = ['msa' => 'Modern Standard Arabic (Fus-ha)', 'saudi' => 'Saudi Arabic (light Najdi/Hijazi)', 'gulf' => 'Gulf Arabic', 'emirati' => 'Emirati Arabic', 'kuwaiti' => 'Kuwaiti Arabic', 'egyptian' => 'Egyptian Arabic', 'levantine' => 'Levantine Arabic', 'maghrebi' => 'simplified Maghrebi Arabic', 'white' => 'neutral "white" Arabic understood across the Arab world'];
    $langV = (string)($in['lang'] ?? 'ar');
    $dialectV = ($in['dialect'] ?? '') === 'other' ? mb_substr(trim((string)($in['dialectOther'] ?? '')), 0, 120) : ($dk[$in['dialect'] ?? ''] ?? '');
    $langMap = ['ar' => 'Write every ad entirely in Arabic (RTL).', 'en' => 'Write every ad entirely in English (LTR).',
        'ar_en' => 'Write each ad in Arabic as the primary language, with a short English secondary line where it helps.', 'en_ar' => 'Write each ad in English as the primary language, with a short Arabic secondary line where it helps.'];
    $langNote = ' اللغة واللهجة: ' . ($langMap[$langV] ?? $langMap['ar']) . ($dialectV !== '' && $langV !== 'en' ? ' Use this Arabic dialect/tone: ' . $dialectV . '.' : '') . ' التزم بها حرفيًا في كل العناوين والنصوص وأزرار الإجراء.';
    $rules = ' قواعد صارمة: استخدم معلومات الشركة المتاحة لك فقط ولا تخترع أسعارًا أو خصومات أو أرقامًا أو شهادات. تجنب العبارات التي ترفضها المنصات (الأفضل، الأرخص، مضمون 100%، مخاطبة صفات شخصية حساسة مثل "هل أنت...؟").' . $langNote . ' أعد JSON فقط بدون أي شرح خارجه.';
    $tgKeys = [];
    if ($C['targeting']['interests']) $tgKeys[] = '"interestQueries":["4 إلى 8 اهتمامات"]';
    if (!empty($C['targeting']['behaviors'])) $tgKeys[] = '"behaviorQueries":["0 إلى 3 سلوكيات، فقط إن كانت مناسبة"]';
    if (!empty($C['targeting']['work'])) $tgKeys[] = '"workQueries":["مسميات وظيفية، للجمهور المهني فقط، مثل Chief Information Security Officer"]';
    if (!empty($C['targeting']['b2b'])) array_push($tgKeys, '"industryQueries":["2 إلى 5 صناعات"]', '"seniorityQueries":["مثل Director، CXO"]', '"jobFunctionQueries":["مثل Information Technology"]', '"skillQueries":["مهارات"]', '"companySizes":["D"]');
    if ($C['targeting']['regions'] || $C['targeting']['cities']) $tgKeys[] = '"placeQueries":["مدن أو مناطق بالإنجليزية، فقط إن طُلب مكان أضيق من الدولة"]';
    $tgShape = $tgKeys ? ',' . implode(',', $tgKeys) : '';
    $tasks = [
        'ai_plan' => ['أنت ميديا باير بخبرة 35 سنة أدرت ميزانيات بالملايين لشركات كبيرة ومتوسطة في الخليج ومصر والعالم، وفي نفس الوقت بيّاع شاطر بيفهم نفسية المشتري وبيكتب Direct Response، وآرت دايركتور بيبني مفاهيم بصرية بتوقف الإسكرول. بتفكر بالأرقام: مرحلة التعلم، تكلفة النتيجة المتوقعة، تداخل الجماهير، وإجهاد الإعلان. المطلوب الآن: استراتيجية الحملة وهيكلها فقط (بدون كتابة الإعلانات نفسها). '
            . 'لكل مجموعة لازم تملأ الاستهداف بالكامل: countries بأكواد ISO2 فقط (SA وليس "السعودية")، وسن واقعي (ageMin/ageMax)، وجنس. وحسب المنصة (' . ab_platform_label($p) . ') املأ مصفوفات الاستهداف المناسبة بكلمات بحث إنجليزية دقيقة (مش جمل): '
            . ($C['targeting']['interests'] ? 'interestQueries (اهتمامات Meta). ' : '') . (!empty($C['targeting']['b2b']) ? 'للـ B2B على LinkedIn: industryQueries (صناعات) وseniorityQueries (مستويات وظيفية مثل Director، CXO) وjobFunctionQueries (وظائف مثل IT، Engineering) وskillQueries (مهارات). ' : '') . (!empty($C['targeting']['work']) ? 'workQueries (مسميات/جهات عمل). ' : '')
            . 'من 4 إلى 8 عناصر لكل مصفوفة مناسبة، وكل عنصر يكون الاسم الرسمي كما يظهر حرفيًا في أداة الاستهداف بالمنصة (مثل "Small business owners" و"Digital marketing" و"Information Technology and Services")، لا وصفًا عامًا ولا جملة. لا تترك الاستهداف فاضيًا. '
            . 'دقة الاستهداف لكل مجموعة إلزامية: كل مجموعة لها شريحة واحدة واضحة (من هو بالضبط: وظيفته/مجاله/اهتماماته/سنّه/مكانه) مشتقّة من ملف الشركة وعملائها الفعليين، ولا يتكرر أي عنصر استهداف بين مجموعتين، والسن يناسب الشريحة لا 18-65 افتراضيًا. '
            . (!empty($C['targeting']['b2b']) ? 'في LinkedIn: كل مجموعة تجمع jobFunctionQueries مع seniorityQueries (معيار الوظيفة + الأقدمية)، وأضف industryQueries من 2 إلى 5، وcompanySizes بحروف لينكدإن (A=1، B=2-10، C=11-50، D=51-200، E=201-500، F=501-1000، G=1001-5000، H=5001-10000، I=10000+) حسب حجم عملاء الشركة. لا تكدّس أكثر من 3 معايير حتى لا يضيق الجمهور. ' : '')
            . 'واكتب targetingWhy: سطر يشرح لماذا هذه الشريحة تحديدًا ستشتري. '
            . 'اعمل من 3 إلى 5 مجموعات إعلانية بجماهير مختلفة فعلًا وغير متداخلة: نوّع الأماكن (دول أو أسواق مختلفة لو منطقي للشركة)، والفئات (سن/نوع/اهتمامات/مسميات)، ومرحلة الوعي (بارد/دافئ). لكل مجموعة حدد شخصية المشتري وألمه ورغبته، ومن 3 إلى 7 مفاهيم إبداعية مختلفة الزاوية والشكل (صورة/فيديو/كاروسيل). وزّع الميزانية بنسب منطقية بحيث كل مجموعة تقدر تطلع من مرحلة التعلم، واذكر لو الميزانية مش كفاية. '
            . 'الشكل: {"campaign":{"name":"","goal":"","budgetLevel":"adset|campaign","dailyBudget":رقم,"why":"سطرين","kpis":"تكلفة النتيجة ونسبة النقر المتوقعة بالأرقام"},"adSets":[{"name":"","why":"","persona":"مين ده وبيوجعه إيه وعاوز إيه","stage":"cold|warm","budgetShare":نسبة,"targeting":{"countries":["ISO2"],"ageMin":18,"ageMax":65,"gender":"all|male|female","interestQueries":["English"],"industryQueries":["English"],"seniorityQueries":["English"],"jobFunctionQueries":["English"],"skillQueries":["English"],"workQueries":["English"],"companySizes":["D"],"behaviorQueries":["English"],"placeQueries":["مدن أو مناطق بالإنجليزية فقط إن طُلب مكان أضيق من الدولة"]},"targetingWhy":"","concepts":[{"angle":"","format":"image|video|carousel","hook":"فكرة أول ثانية/أول سطر"}]}],"tips":["نصيحة تنفيذية بالأرقام"]}', 3800],
        'ai_ads' => ['أنت ميديا باير بخبرة 35 سنة أدرت ميزانيات بالملايين لشركات كبيرة ومتوسطة في الخليج ومصر والعالم، وفي نفس الوقت بيّاع شاطر بيفهم نفسية المشتري وبيكتب Direct Response، وآرت دايركتور بيبني مفاهيم بصرية بتوقف الإسكرول. بتفكر بالأرقام: مرحلة التعلم، تكلفة النتيجة المتوقعة، تداخل الجماهير، وإجهاد الإعلان. المطلوب: اكتب الإعلانات الكاملة لمجموعة واحدة بناءً على مفاهيمها، إعلان لكل مفهوم. كبيّاع: هوك قوي في أول سطر، فائدة واضحة، اعتراض متوقع ورده، دعوة لإجراء محددة. كآرت دايركتور: لكل إعلان توجيه فني دقيق يقدر مصمم ينفذه أو أداة توليد صور تطلّعه. '
            . 'اكتب حقل prompt كآرت دايركتور محترف: فقرة إنجليزية واحدة متكاملة جاهزة للإنتاج بقيم محددة لا صفات مبهمة، بالترتيب: (1) فكرة الإعلان في جملة ونوع المفهوم؛ (2) الموضوع بالضبط: مين/إيه، السن والدور والملابس المناسبة للسوق، الوضعية والتعبير، أو المنتج وخامته وحالته؛ (3) البيئة الحقيقية المحددة (مش "مكتب" بل مثلًا "غرفة تحكم محطة ليلًا بشاشات SCADA")، الوقت والجو؛ (4) التكوين: التأطير (قاعدة الأثلاث)، ارتفاع الكاميرا، طبقات أمامية/خلفية، والمساحة الفاضية للعنوان كمنطقة أغمق طبيعية؛ (5) الكاميرا: العدسة بالمليمتر، فتحة العدسة، الزاوية؛ (6) الإضاءة: مفتاحية/ملء/حافة باتجاه ودرجة حرارة كلفن والجودة والظلال؛ (7) الألوان والمعالجة: ألوان الهوية كأكواد hex والتباين؛ (8) الواقعية: ملمس بشرة/قماش/معدن، عيوب طبيعية، لا بلاستيكية ولا AI؛ (9) المخرج: 4:5، 1080x1350، جودة حملة تجارية فوتوغرافية. وممنوع في الصورة: أي نص أو لوجو أو علامة مائية (العنوان واللوجو بيتحطوا بعدين)، وجوه AI مزيفة، أصابع زيادة، أيادي مشوهة، أيقونات عائمة، زحمة. اكتب prompt مختلف لكل إعلان حسب مفهومه. '
            . 'الشكل: {"ads":[{"name":"","angle":"","format":"image|video|carousel","headline":"","body":"","headlines":["بديلان"],"bodies":["بديل"],"cta":"","art":{"concept":"الفكرة البصرية","composition":"التكوين واللقطة","palette":"ألوان الهوية hex","overlay":"النص المقترح على التصميم (قصير)","prompt":"full professional production-ready English image-generation prompt, detailed, NO text/logo in image"},"cards":[{"headline":"","description":""}]}]}. cards فقط لو الشكل كاروسيل (3-5 كروت).', 4200],
        'ai_audience' => ['أنت خبير استهداف إعلانات. اقترح جمهورًا لهذه المجموعة الإعلانية تحديدًا يطابق اسمها وإعلاناتها وهدف الحملة وما تبيعه الشركة، ويختلف عن جماهير المجموعات الأخرى. '
            . 'كل كلمة استهداف بالإنجليزية وبالاسم الرسمي القصير كما يظهر في أداة الاستهداف بالمنصة، من كلمة إلى ثلاث، بلا وصف ولا جمل. تجنب الأسماء النادرة جدًا والاهتمامات العامة التي لا صلة لها بمن يشتري. إن كان الجمهور مهنيًا فالمسميات الوظيفية أهم من الاهتمامات. '
            . 'السن يناسب الشريحة ولا يضيق بلا سبب. احترم أماكن المجموعة الحالية إن وُجدت. ولا تذكر في why أن عنصرًا موجود في المنصة أو أرقام وصول. اكتب name وwhy بلغة الواجهة: ' . (lang() === 'ar' ? 'العربية الفصحى' : 'English') . '. '
            . 'الشكل: {"name":"اسم قصير للجمهور","why":"سطران","targeting":{"countries":["ISO2"],"ageMin":18,"ageMax":65,"gender":"all|male|female"' . $tgShape . '}}', 900],
        'ai_copy' => ['أنت كاتب إعلانات ممولة وخبير علم نفس البيع. اكتب 3 نسخ مختلفة الزاوية لهذا الإعلان تناسب جمهور مجموعته. الشكل: {"variants":[{"angle":"","headline":"","body":"","headlines":["بديلان"],"bodies":["بديل"],"cta":""}]}', 1400],
        'ai_tr' => ['أنت كاتب إعلانات ثنائي اللغة. أعد كتابة الإعلان الأصلي باللغة المطلوبة كما يكتبه كاتب محلي، لا ترجمة حرفية. احتفظ بالعرض نفسه والأرقام وأسماء العلامات والمنتجات والروابط كما هي، ولا تضف وعدًا أو معلومة غير موجودة. اكتب نسختين: الأولى قريبة من الأصل، والثانية أقصر. الشكل: {"variants":[{"angle":"وصف قصير للنسخة","headline":"","body":"","headlines":[],"bodies":[]}]}', 1400],
        'ai_review' => ['أنت ميديا باير كبير تراجع حملة قبل إطلاقها لعميل. انتقدها بصراحة: تداخل الجماهير، ميزانية غير كافية لعدد المجموعات (القاعدة: كل مجموعة تحتاج ميزانية تكفي 50 نتيجة في الأسبوع تقريبًا لتخرج من مرحلة التعلم)، جماهير ضيقة أو واسعة جدًا، تشابه الإعلانات داخل المجموعة، ضعف الهوك في أول سطر، زر إجراء لا يناسب الهدف، الهدف لا يناسب الغاية. '
            . 'الشكل: {"score":رقم من 100,"verdict":"سطر","findings":[{"level":"high|medium|low","where":"campaign|set:رقم|ad:رقم المجموعة.رقم الإعلان","msg":"المشكلة بالأرقام","fix":"التصحيح المقترح"}]}. رتب حسب الخطورة، ولا تتجاوز 10 ملاحظات.', 1500],
    ];
    [$sys, $max] = $tasks[$act];
    // طلب واحد لكل مشروع: ضغطتان لا تدفعان مرتين. والجلسة تُغلق حتى لا تتوقف باقي الصفحات أثناء الانتظار
    if (!ai_lock('adb' . (int)$b['id'], $wid)) $abJ(['ok' => false, 'error' => t('طلب آخر قيد التنفيذ على هذه الحملة. انتظر حتى ينتهي.')]);
    session_write_close(); @set_time_limit(300);
    // ملخص الحملة الحالية للسياق
    $sum = ['campaign' => ['name' => $d['campaign']['name'], 'goal' => $d['campaign']['goal'], 'budgetLevel' => $d['campaign']['budgetLevel'], 'budget' => $d['campaign']['budget']]];
    foreach ($d['adSets'] as $si => $st) {
        $sum['adSets'][] = ['n' => $si + 1, 'name' => $st['name'], 'budget' => $st['budget'], 'countries' => $st['targeting']['countries'], 'age' => [$st['targeting']['ageMin'], $st['targeting']['ageMax']], 'gender' => $st['targeting']['gender'],
            'interests' => array_map(function ($x) { return $x['name']; }, $st['targeting']['interests'] ?? []), 'cities' => array_map(function ($x) { return $x['name']; }, array_merge($st['targeting']['regions'] ?? [], $st['targeting']['cities'] ?? [])),
            'other' => array_filter(array_map(function ($k) use ($st) { return implode(', ', array_map(function ($x) { return is_array($x) ? (string)($x['name'] ?? '') : (string)$x; }, (array)($st['targeting'][$k] ?? []))); }, ['work' => 'workPositions', 'behaviors' => 'behaviors', 'industries' => 'industries', 'seniorities' => 'seniorities', 'functions' => 'jobFunctions', 'skills' => 'skills'])),
            'ads' => array_map(function ($a) { return ['headline' => mb_substr($a['headline'], 0, 120), 'body' => mb_substr($a['body'], 0, 300), 'cta' => $a['cta'], 'format' => $a['format'], 'hasMedia' => (bool)($a['imageUrl'] || $a['videoUrl'] || $a['cards'])]; }, $st['ads'])];
    }
    $user = "طلب المستخدم: " . $clip($in['brief'] ?? '', 1200) . (!empty($in['nSets']) ? "\nعدد المجموعات المطلوب: " . max(3, min(5, (int)$in['nSets'])) : '') . (!empty($in['nAds']) ? "\nعدد الإعلانات في كل مجموعة: " . max(3, min(7, (int)$in['nAds'])) : '') . (!empty($in['markets']) ? "\nالأسواق/الأماكن المطلوبة: " . $clip($in['markets'], 200) : '') . "\nالمنتج/الخدمة: " . $clip($in['product'] ?? '', 300) . "\nالميزانية اليومية المتاحة: " . $clip($in['budget'] ?? '', 30) . ' ' . $d['currency']
        . ($act === 'ai_ads' ? "\nالاستراتيجية: " . $clip($in['strategy'] ?? '', 1500) . "\nالمجموعة المطلوب كتابة إعلاناتها: " . $clip($in['setPlan'] ?? '', 2500) . (($vdna = ab_brand_visual()) !== '' ? "\nهوية الشركة البصرية (استخدم ألوانها وأسلوبها في حقل prompt): " . $vdna : '') : '')
        . (in_array($act, ['ai_plan', 'ai_audience'], true) && ($icp = ab_icp_targeting()) && !empty($icp['ok']) ? "\nعملاء الشركة الفعليون من الـ CRM (استند إليهم في الاستهداف): المسميات: " . $clip($icp['titles'] ?? '', 300) . ' | المجال: ' . $clip($icp['industry'] ?? '', 200) . ' | الدول: ' . implode(',', (array)($icp['countries'] ?? [])) . ' | أحجام الشركات: ' . implode(',', (array)($icp['companySizes'] ?? [])) : '')
        . ($trA ? "\nالإعلان الأصلي: " . json_encode(array_intersect_key($trA, array_flip(['headline', 'body', 'headlines', 'bodies'])), JSON_UNESCAPED_UNICODE) : '')
        . "\nالمجموعة المقصودة: " . $clip($in['set'] ?? '', 10) . "\nالإعلان المقصود: " . $clip($in['ad'] ?? '', 10) . "\nالحملة الحالية: " . json_encode($sum, JSON_UNESCAPED_UNICODE);
    // المستخدم ينتظر أمام النافذة: نموذج بديل إن تأخر الأول
    if (in_array($act, ['ai_audience', 'ai_copy', 'ai_review', 'ai_tr'], true)) { $GLOBALS['ai_race'] = 3; $GLOBALS['ai_race_t'] = 75; $GLOBALS['ai_race_gap'] = 10.0; $GLOBALS['ai_race_ok'] = function ($t) { return ab_json((string)$t) !== null; }; }
    try {
        $msgs = [['role' => 'system', 'content' => $sys . ' ' . $capTxt . $rules], ['role' => 'user', 'content' => $user]];
        // بناء الحملة طويل: نعرض ما يُكتب أولًا بأول بدل شاشة انتظار صامتة
        $live = in_array($act, ['ai_plan', 'ai_ads'], true) && !empty($_POST['stream']) ? new AbLive($act === 'ai_plan') : null;
        if ($live) { $live->start(); $GLOBALS['ai_live'] = function () use ($live) { $live->send(['s' => 'beat']); }; $GLOBALS['ai_first'] = 40; $GLOBALS['ai_timeout'] = 240; $GLOBALS['ai_deadline'] = microtime(true) + 285; if ($act === 'ai_plan') $live->send(['s' => 'ctx', 'kb' => trim(ai_kb($wid)) !== '', 'crm' => !empty($icp['ok']) ? $clip($icp['titles'] ?? '', 160) : '']); $live->send(['s' => 'think']); }
        $want = $act === 'ai_plan' ? max(3, min(5, (int)($in['nSets'] ?? 3))) : ($act === 'ai_ads' ? max(1, min(7, (int)($in['nAds'] ?? 3))) : 0);
        if ($live) $r = ['text' => json_encode(ab_live_build($live, $msgs, $max, $act === 'ai_plan', $want), JSON_UNESCAPED_UNICODE)]; else $r = ai_chat($msgs, $max, 'ads_builder');
        $j = ab_json((string)$r['text']); if ($live) $want = 1; // ما نقص بعد كل المحاولات لا يلغي ما اكتمل
        $got = $act === 'ai_plan' ? count((array)($j['adSets'] ?? [])) : ($act === 'ai_ads' ? count((array)($j['ads'] ?? [])) : $want);
        $partial = $j; if (is_array($j) && $got < $want) $j = null; // الرد اتقطع واتصلّح ناقص: نطلب نسخة كاملة أقصر
        if (!is_array($j)) { // محاولة تانية: نطلب JSON مختصر وصالح بس
            $msgs[] = ['role' => 'assistant', 'content' => mb_substr((string)$r['text'], 0, 1500)];
            $msgs[] = ['role' => 'user', 'content' => 'الرد اتقطع أو مش JSON صالح. أعد نفس المحتوى كـ JSON صالح فقط، أقصر في النصوص، بدون أي كلام خارجه.'];
            $r = ai_chat($msgs, $max, 'ads_builder'); $j2 = ab_json((string)$r['text']); if (is_array($j2)) $j = $j2;
        }
        if (!is_array($j) && is_array($partial)) $j = $partial; // أحسن من لا شيء
        if (!is_array($j)) throw new RuntimeException(t('الرد مكانش بالشكل المتوقع، جرّب تاني.'));
        // تطبيع الاستهداف: الموديل أحيانًا بيرجّع أسماء دول أو أعمار/جنس غير صالحة، فنصلّحها عشان تتطبّق فعلًا
        if ($act === 'ai_plan' && !empty($j['adSets']) && is_array($j['adSets'])) {
            foreach ($j['adSets'] as &$asRef) { if (!empty($asRef['targeting']) && is_array($asRef['targeting'])) $asRef['targeting'] = ab_normalize_targeting($asRef['targeting']); }
            unset($asRef);
        }
        if ($act === 'ai_audience' && !empty($j['targeting']) && is_array($j['targeting'])) $j['targeting'] = ab_normalize_targeting($j['targeting']);
        log_activity('ads.builder_ai', $act);
        if (!empty($live)) $live->send(['done' => 1, 'r' => $j]); else echo json_encode(['ok' => true, 'r' => $j], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        if (!empty($live)) $live->send(['error' => ads_err($ex)]); else echo json_encode(['ok' => false, 'error' => ads_err($ex)], JSON_UNESCAPED_UNICODE);
    }
    ai_unlock('adb' . (int)$b['id'], $wid);
    exit;
}

// ---- بدائل لعناصر استهداف لم توجد في المنصة: من الأسماء القريبة التي رجعت فعلًا، أو أسماء أشهر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_alt') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use') || !ai_connection()) $abJ(['ok' => false]);
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b || !ab_allowed($b)) $abJ(['ok' => false], 404);
    $in = array_intersect_key((array)json_decode((string)($_POST['input'] ?? ''), true), array_flip(['interestQueries', 'behaviorQueries', 'industryQueries', 'seniorityQueries', 'jobFunctionQueries', 'skillQueries', 'workQueries'])); if (!$in) $abJ(['ok' => false]);
    session_write_close();
    try { $r = ext_ai_json('You fix ad targeting terms for ' . ab_platform_label((string)$b['data']['platform']) . '. For each key, "missing" terms do not exist on the platform and "near" are real names the platform returned. Return the same keys, each an array of up to 4 short English names that keep the same buyer: copy a relevant "near" name exactly, or give a more common official name. Skip anything irrelevant. Empty array if nothing fits.', "Campaign: " . mb_substr((string)$b['data']['campaign']['name'], 0, 200) . "\n" . mb_substr(json_encode($in, JSON_UNESCAPED_UNICODE), 0, 4000), 500);
        $o = []; foreach ($in as $k => $_) $o[$k] = ext_list($r[$k] ?? [], 4, 80); $abJ(['ok' => true, 'r' => $o]);
    } catch (Throwable $ex) { $abJ(['ok' => false]); }
}

// ---- توليد صورة/كاروسيل للإعلان من البرومبت، مع ختم اللوجو (نفس منطق مخزون المحتوى)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['img_sizes', 'img_check', 'img_design'], true)) { // صورة الإعلان: محليًا، ولا يصل شيء إلى المنصة
    header('Content-Type: application/json; charset=utf-8'); $act = (string)$_POST['action']; $iu = is_string($_POST['url'] ?? null) ? trim($_POST['url']) : '';
    if (!ab_get($wid, (int)($_POST['id'] ?? 0))) $abJ(['ok' => false, 'error' => t('المشروع مش موجود')]);
    if ($iu === '') $abJ(['ok' => false, 'error' => t('أضف الصورة أولًا.')]);
    if ($act === 'img_check' && !can('ai.use')) $abJ(['ok' => false, 'error' => t('مالكش صلاحية.')]);
    if (!ai_lock('adimg' . (int)current_user()['id'], $wid, 1)) $abJ(['ok' => false, 'error' => t('تُجهَّز صورة أخرى الآن. انتظر لحظات.')]);
    @set_time_limit(120); session_write_close();
    try { $abJ(['ok' => true] + ($act === 'img_sizes' ? adi_sizes($wid, $iu) : ($act === 'img_check' ? ['r' => adi_check($wid, $iu)] : ['url' => url('designer', ['img' => 'index.php?p=media&file=' . adi_file($wid, $iu)[0]])]))); }
    catch (RuntimeException $e) { $abJ(['ok' => false, 'error' => $e->getMessage()]); } catch (Throwable $e) { error_log('ad image: ' . $e->getMessage()); $abJ(['ok' => false, 'error' => adi_strings()['err']]); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_image') {
    header('Content-Type: application/json; charset=utf-8');
    $J = $abJ;
    if (!can('ai.use')) $J(['ok' => false, 'error' => t('مالكش صلاحية.')]);
    if (!function_exists('img_provider') || img_provider() === '') $J(['ok' => false, 'error' => t('اربط OpenAI أو OpenRouter من التكاملات لتوليد الصور.'), 'connect' => url('connectors')]);
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b) $J(['ok' => false, 'error' => t('المشروع مش موجود')]);
    $prompt = trim((string)($_POST['prompt'] ?? '')); if ($prompt === '') $J(['ok' => false, 'error' => t('اكتب وصف الصورة.')]);
    $kind = ($_POST['kind'] ?? '') === 'carousel' ? 'carousel' : 'image';
    $n = $kind === 'carousel' ? max(2, min(5, (int)($_POST['n'] ?? 5))) : 1;
    $lopts = ab_logo_opts($b['data']); // إعدادات اللوجو المحفوظة على الحملة
    $rules = "\nFULL-BLEED: one complete edge-to-edge photographic image filling the whole 4:5 1080x1350 frame; no solid colour band or flat panel. Maximum commercial photographic quality, sharp and realistic, not AI-plastic. People must look like real photographed humans (natural skin, correct hands). Do NOT render any text, letters, headline, logo, brand name or watermark anywhere; keep the top area and the " . ((($lopts['logo_x'] ?? 86) < 40) ? 'top-left' : 'top-right') . " corner cleaner for the headline and logo added later.";
    if (!ai_lock('adi' . (int)$b['id'], $wid)) $J(['ok' => false, 'error' => t('صورة أخرى قيد التوليد لهذه الحملة. انتظر حتى تنتهي.')]);
    session_write_close(); @set_time_limit(300); $GLOBALS['ai_timeout'] = 280;
    try {
        $names = img_generate($prompt . $rules, '4:5', $n); $ms = function_exists('cpl_media_for_names') ? cpl_media_for_names($names) : [];
        if (!$ms) $J(['ok' => false, 'error' => t('لم تُحفظ الصورة الناتجة.')]);
        $z = zernio_or_null($ze); $urls = [];
        foreach ($ms as $mid) {
            $sid = function_exists('cpl_stamp_logo') ? cpl_stamp_logo([], (int)$mid, $lopts) : (int)$mid;
            $u = '';
            if ($z) { try { $u = media_public_url($z, $wid, $sid, 'ad', (string)$b['id']); } catch (Throwable $pe) { $u = ''; } }
            if ($u === '') $u = base_url() . '/' . url('media', ['file' => $sid]); // احتياطي للمعاينة؛ الرابط العام الحقيقي بيتعمل عند الإطلاق
            $urls[] = $u;
        }
        log_activity('ads.ai_image', $kind . ' x' . count($urls));
        $J(['ok' => true, 'urls' => $urls]);
    } catch (Throwable $ex) { $J(['ok' => false, 'error' => ads_err($ex)]); }
}
// ---- فيديو للإعلان: بدء (async) ثم متابعة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_video') {
    header('Content-Type: application/json; charset=utf-8');
    $J = $abJ;
    if (!can('ai.use')) $J(['ok' => false, 'error' => t('مالكش صلاحية.')]);
    if (!function_exists('vid_or_start')) $J(['ok' => false, 'error' => t('توليد الفيديو غير متاح.')]);
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b) $J(['ok' => false, 'error' => t('المشروع مش موجود')]);
    $prompt = trim((string)($_POST['prompt'] ?? '')); if ($prompt === '') $J(['ok' => false, 'error' => t('اكتب وصف الفيديو.')]);
    $asp = in_array($_POST['aspect'] ?? '', ['9:16', '1:1', '16:9'], true) ? $_POST['aspect'] : '9:16';
    if (!ai_lock('adv' . (int)$b['id'], $wid)) $J(['ok' => false, 'error' => t('طلب آخر قيد التنفيذ على هذه الحملة. انتظر حتى ينتهي.')]);
    try { $jobId = vid_or_start($prompt, $asp); $_SESSION['ab_vid_' . $wid] = array_slice(array_merge((array)($_SESSION['ab_vid_' . $wid] ?? []), [(string)$jobId]), -30); $J(['ok' => true, 'jobId' => $jobId]); }
    catch (Throwable $ex) { $J(['ok' => false, 'error' => ads_err($ex)]); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_video_poll') {
    header('Content-Type: application/json; charset=utf-8');
    $J = $abJ;
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b) $J(['ok' => false], 404);
    $jobId = trim((string)($_POST['jobId'] ?? '')); if ($jobId === '' || !function_exists('vid_or_poll') || !in_array($jobId, (array)($_SESSION['ab_vid_' . $wid] ?? []), true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')]);
    try {
        $r = vid_or_poll($jobId);
        if (($r['status'] ?? '') === 'failed') $J(['ok' => false, 'error' => (string)($r['error'] ?? t('فشل الفيديو.'))]);
        if (($r['status'] ?? '') !== 'completed') $J(['ok' => true, 'pending' => true]);
        $ms = function_exists('cpl_media_for_names') ? cpl_media_for_names((array)($r['names'] ?? [])) : [];
        if (!$ms) $J(['ok' => false, 'error' => t('اكتمل الفيديو لكن تعذّر حفظه.')]);
        $z = zernio_or_null($ze); $mid = (int)$ms[0]; $u = '';
        if ($z) { try { $u = media_public_url($z, $wid, $mid, 'ad', (string)$b['id']); } catch (Throwable $pe) { $u = ''; } }
        if ($u === '') $u = base_url() . '/' . url('media', ['file' => $mid]);
        log_activity('ads.ai_video', 'done');
        $J(['ok' => true, 'url' => $u]);
    } catch (Throwable $ex) { $J(['ok' => false, 'error' => ads_err($ex)]); }
}
// ---- حفظ إعدادات اللوجو على الحملة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ad_logo') {
    header('Content-Type: application/json; charset=utf-8');
    $J = $abJ;
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b) $J(['ok' => false], 404);
    $lo = ab_logo_opts((array)json_decode((string)($_POST['logo'] ?? '{}'), true), true);
    $d = $b['data']; $d['logo'] = $lo; $rv = ab_save($wid, (int)$b['id'], $d); if ($rv === '') $J(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل.')]);
    $lg = function_exists('kb_logo') ? kb_logo($wid) : null;
    $J(['ok' => true, 'rev' => $rv, 'logo' => $lo, 'logoUrl' => $lg ? url('media', ['file' => $lg['id']]) : null]);
}

// ---- نقل حملة لم تُطلق إلى حساب متاح بعد أن فُقد حسابها
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'relink') {
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); if (!$b || !ab_allowed($b) && ab_started($b)) redirect(url('ad_builder'));
    $bk = url('ad_builder', ['id' => (int)$b['id']]); [$cn, $ac] = array_pad(explode('|', is_string($_POST['target'] ?? null) ? $_POST['target'] : ''), 2, '');
    try { $tg = $z ? ads_target(ads_usable_accounts($z, ads_connections($z)), $cn, $ac) : null; } catch (Throwable $ex) { flash('error', ads_err($ex)); redirect($bk); }
    $d = $b['data']; if (!$tg || ab_platform_of((string)($tg['conn']['platform'] ?? '')) !== (string)$d['platform']) { flash('error', t('حساب الإعلانات غير متاح لك أو متوقف.')); redirect($bk); }
    if (($tc = (string)($tg['acc']['currency'] ?? '')) !== (string)$d['currency']) { flash('error', t('عملة هذا الحساب %s وعملة الحملة %s، فلا يمكن نقلها إليه بمبالغها. انسخ الحملة إلى هذا الحساب واكتب ميزانيتها بعملته.', $tc ?: '-', (string)$d['currency'] ?: '-')); redirect($bk); }
    $lost = []; if ((string)$d['adAccountId'] !== $ac) $d = ab_drop_account($d, (string)$d['connId'] !== $cn, $lost);
    $d['connId'] = $cn; $d['adAccountId'] = $ac; $d['accName'] = (string)($tg['acc']['name'] ?? $ac);
    $ok = ab_save($wid, (int)$b['id'], $d) !== ''; flash($ok ? 'success' : 'error', $ok ? t('انتقلت الحملة إلى الحساب المختار.') . ($lost ? ' ' . t('اختر من جديد ما كان يخص الحساب السابق: %s.', implode('، ', $lost)) : '') : t('الحملة اتطلقت، مينفعش تتعدل.')); redirect($bk);
}

// ---- تقدير الوصول من المنصة (تقدير بس، مفيش إنشاء)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'past') { // تكلفة النتائج السابقة للمحاكي
    if (!$z) $abJ(['ok' => false, 'error' => $err ?: t('تعذّر الاتصال بالمنصة.')]);
    session_write_close(); try { $abJ(['ok' => true, 'g' => (object)ab_past_costs($z, $abB['data'])]); } catch (ZernioException $e) { $abJ(['ok' => false, 'error' => ads_err($e)]); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'links') { // فحص صفحات الهبوط قبل الإطلاق
    $lkW = (int)ws('id'); session_write_close(); // لا نحجز بقية الصفحات أثناء الفحص
    if (!ai_lock('ab_links', $lkW)) $abJ(['ok' => false, 'error' => t('هناك فحص جارٍ الآن. انتظر انتهاءه.')]);
    @set_time_limit(90); $abJ(['ok' => true] + ab_check_links($abB['data']));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reach') {
    header('Content-Type: application/json; charset=utf-8');
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); $si = (int)($_POST['si'] ?? 0);
    if (!$b || !$z || empty($b['data']['adSets'][$si]) || !ab_caps((string)$b['data']['platform'])['reach']) { echo json_encode(['ok' => false]); exit; }
    $tg = json_decode((string)($_POST['targeting'] ?? ''), true) ?: $b['data']['adSets'][$si]['targeting']; session_write_close(); // طلب المنصة لا يحجز بقية صفحات العضو
    try {
        $r = $z->request('POST', '/v1/ads/targeting/reach-estimate', [], ['accountId' => $b['data']['connId'], 'adAccountId' => $b['data']['adAccountId'], 'spec' => ab_targeting($tg, (string)$b['data']['platform'])]);
        echo json_encode(['ok' => true, 'available' => (bool)($r['available'] ?? false), 'lower' => $r['lower'] ?? null, 'upper' => $r['upper'] ?? null, 'daily' => $r['daily'] ?? null, 'ready' => $r['estimateReady'] ?? true]);
    } catch (Throwable $ex) { echo json_encode(['ok' => false, 'error' => ads_err($ex)], JSON_UNESCAPED_UNICODE); }
    exit;
}

// ---- الإطلاق خطوة بخطوة + الفحص على المنصة (validateOnly)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['launch_step', 'validate', 'reset_inflight'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $b = ab_get($wid, (int)($_POST['id'] ?? 0));
    if (!$b || !$z) { echo json_encode(['ok' => false, 'error' => t('المشروع مش موجود')]); exit; }
    if (!can('ads.spend')) { echo json_encode(['ok' => false, 'error' => t('الإطلاق لصاحب صلاحية الصرف بس.')]); exit; }
    $d = $b['data']; $plan = ab_plan($d); $C = ab_caps((string)$d['platform']);
    if ($_POST['action'] === 'reset_inflight') {
        $pr = $b['progress'] ?: []; $stuck = $b['state'] === 'failed' || time() - (int)($pr['at'] ?? 0) > 180; // توقف الخادم في منتصف الخطوة لا يقفل المشروع إلى الأبد
        if (($pr['inflight'] ?? null) === null || !$stuck) $abJ(['ok' => false, 'error' => t('لا توجد خطوة معلّقة لإعادة المحاولة.')]);
        $pr['inflight'] = null; ab_set_progress($wid, (int)$b['id'], 'failed', $pr); log_activity('ads.builder_retry', (string)$b['id']); $abJ(['ok' => true]);
    }
    if ($_POST['action'] === 'validate') {
        if (!$C['validate'] && !in_array(ab_kind($d), ['pmax', 'demand_gen'], true)) { echo json_encode(['ok' => false, 'error' => t('المنصة دي مفيهاش فحص من غير إنشاء.')]); exit; }
        if (ab_started($b)) $abJ(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل.')]);
        if ($er = ab_errors($d)) $abJ(['ok' => false, 'error' => implode("\n", array_slice($er, 0, 5))]);
        session_write_close(); $res = []; try { $d = ab_fix_audiences($z, $d); } catch (Throwable $ex) { $abJ(['ok' => false, 'error' => ads_err($ex)]); }
        foreach ($plan as $i => $step) {
            // الفحص يقبل إعلانًا واحدًا في كل طلب، فنفحص إعلانات المجموعة واحدًا واحدًا
            $out = ['i' => $i, 'ok' => true]; $ads = !isset($step['si']) ? [null] : (isset($step['ai']) ? [$step['ai']] : array_keys($d['adSets'][$step['si']]['ads']));
            foreach ($ads as $ai) try {
                $x = $d; $s1 = $step;
                if ($ai !== null) {
                    $set = $d['adSets'][$step['si']]; $ad = $set['ads'][$ai]; if ($d['platform'] === 'meta' && !ab_can_check($ad)) { $out['skip'] = true; continue; }
                    $set['ads'] = [$ad]; $set['split'] = true; $x['adSets'][$step['si']] = ab_public_media($set, $z, $wid, (int)$b['id']); $s1 = ['k' => 'set', 'si' => $step['si'], 'ai' => 0];
                }
                $z->request('POST', $step['k'] === 'campaign' ? '/v1/ads/campaigns' : ab_create_path($d), [], ab_payload($x, $s1, [], true));
            } catch (Throwable $ex) { $out = ['i' => $i, 'ok' => false, 'error' => ads_err($ex)]; break; }
            $res[] = $out;
        }
        log_activity('ads.builder_validate', (string)$b['id']);
        echo json_encode(['ok' => true, 'results' => $res], JSON_UNESCAPED_UNICODE); exit;
    }
    // launch_step
    if (empty($_POST['confirm_spend'])) { echo json_encode(['ok' => false, 'error' => t('لازم تعلّم على خانة التأكيد الأول.')]); exit; }
    session_write_close(); $abJ(ab_launch_next($z, $wid, (int)$b['id'])); // الخطوة قد تستغرق دقيقتين: لا تُحجز بها بقية الصفحات
}

// ---- «اقترح من عملائي»: استهداف لينكدإن من ملف عملاء الـ CRM
if (($_GET['ajax'] ?? '') === 'icp') { header('Content-Type: application/json; charset=utf-8'); echo json_encode(ab_icp_targeting(true), JSON_UNESCAPED_UNICODE); exit; }
// ---- الجماهير المخصصة (قراءة بس)
// النماذج والـ Pixel من الحساب نفسه: قراءة فقط
// مجموعات منتجات الكتالوج: قراءة فقط، وميتا قد ترفضها لعدم وجود صلاحية الكتالوج فيبقى الإدخال اليدوي
if (($_GET['ajax'] ?? '') === 'psets' && $z) {
    header('Content-Type: application/json; charset=utf-8'); $b = ab_get($wid, (int)($_GET['id'] ?? 0)); $out = []; $er = ''; session_write_close();
    if ($b && ab_allowed($b) && $b['data']['platform'] === 'meta') try {
        $cn = (string)$b['data']['connId'];
        foreach (array_slice((array)($z->request('GET', '/v1/ads/catalogs', ['accountId' => $cn, 'adAccountId' => (string)$b['data']['adAccountId']])['catalogs'] ?? []), 0, 10) as $ct)
            foreach ((array)($z->request('GET', '/v1/ads/catalogs/' . rawurlencode((string)$ct['id']) . '/product-sets', ['accountId' => $cn])['productSets'] ?? []) as $x)
                $out[] = ['id' => (string)$x['id'], 'name' => ($ct['name'] ?? '') . ' › ' . ($x['name'] ?? $x['id']) . (isset($x['productCount']) ? ' (' . (int)$x['productCount'] . ')' : '')];
    } catch (Throwable $e) { $er = ads_err($e); }
    echo json_encode(['items' => $out, 'error' => $er], JSON_UNESCAPED_UNICODE); exit;
}
if (in_array($_GET['ajax'] ?? '', ['forms', 'pixels'], true) && $z) {
    header('Content-Type: application/json; charset=utf-8'); $b = ab_get($wid, (int)($_GET['id'] ?? 0)); $out = []; $er = ''; session_write_close();
    if ($b && ab_allowed($b)) try {
        $cn = (string)$b['data']['connId']; $ac = (string)$b['data']['adAccountId'];
        foreach ($_GET['ajax'] === 'forms' ? (array)(ads_lead_forms($z, $cn, $b['data']['platform'] === 'linkedin' ? $ac : null)['forms'] ?? []) : ads_pixels($z, $cn, $ac) as $x) { $i = (string)($x['id'] ?? $x['pixelId'] ?? ''); if ($i !== '') $out[] = ['id' => $i, 'name' => (string)($x['name'] ?? $i)]; }
    } catch (Throwable $e) { $er = ads_err($e); }
    echo json_encode(['items' => $out, 'error' => $er], JSON_UNESCAPED_UNICODE); exit;
}
if (($_GET['ajax'] ?? '') === 'audiences' && $z) {
    header('Content-Type: application/json; charset=utf-8');
    $b = ab_get($wid, (int)($_GET['id'] ?? 0)); $out = []; $aErr = '';
    if ($b && ab_allowed($b)) { try { $out = ab_audiences($z, $b['data']); } catch (Throwable $e) { $aErr = (int)($e->status ?? 0) === 404 ? t('حساب الإعلانات غير متاح. حدّث الصفحة.') : ads_err($e); } }
    echo json_encode(['audiences' => $out, 'error' => $aErr], JSON_UNESCAPED_UNICODE); exit;
}

// ---- AJAX (JSON)
// ---- ميزانية نسخة (قبل الإطلاق بس): كل الميزانيات بنفس النسبة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'copy_budget') {
    header('Content-Type: application/json; charset=utf-8');
    $b = ab_get($wid, (int)($_POST['id'] ?? 0)); $amt = $b ? ads_amount($_POST['amount'] ?? '', (string)($b['data']['currency'] ?? ''), $aErr, 1) : null;
    if (!$b || empty($b['data']['cloneOf'])) { echo json_encode(['ok' => false, 'error' => t('المشروع مش موجود')]); exit; }
    if (!can('ads.spend')) { echo json_encode(['ok' => false, 'error' => t('الإطلاق لصاحب صلاحية الصرف بس.')]); exit; }
    if (ab_started($b)) { echo json_encode(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل.')]); exit; }
    if ($amt === null) $abJ(['ok' => false, 'error' => $aErr]);
    $nd = ab_scale_budget($b['data'], $amt); if (ab_save($wid, (int)$b['id'], $nd) === '') $abJ(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل.')]);
    log_activity('ads.builder_copy_budget', $b['id'] . ' ' . ab_total_budget($b['data']) . ' → ' . $amt . ' ' . ($b['data']['currency'] ?? ''));
    $abJ(['ok' => true, 'budget' => ab_total_budget($nd)]);
}

// ---- نفس الحملة على أكتر من حساب إعلانات: نسخة مستقلة لكل حساب (كل واحدة ليها إطلاقها وسجلها)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clone_to') {
    header('Content-Type: application/json; charset=utf-8');
    $b = ab_get($wid, (int)($_POST['id'] ?? 0));
    if (!$b || !$z) { echo json_encode(['ok' => false, 'error' => t('المشروع مش موجود')]); exit; }
    if (!can('ads.spend')) { echo json_encode(['ok' => false, 'error' => t('الإطلاق لصاحب صلاحية الصرف بس.')]); exit; }
    $want = array_slice(array_values(array_filter(array_map('strval', (array)($_POST['targets'] ?? [])))), 0, 20);
    if (!$want) { echo json_encode(['ok' => false, 'error' => t('اختار حساب واحد على الأقل.')]); exit; }
    $src = $b['data']; $self = $src['connId'] . '|' . $src['adAccountId']; $made = []; if (!empty($src['cloneOf'])) $abJ(['ok' => false, 'error' => t('هذه نسخة. انسخ من الحملة الأصلية.')]);
    session_write_close(); if (!ai_lock('adc' . (int)$b['id'], $wid, 5)) $abJ(['ok' => false, 'error' => t('طلب آخر قيد التنفيذ على هذه الحملة. انتظر حتى ينتهي.')]); // ضغطتان لا تصنعان نسختين
    $have = ab_copies($wid, (int)$b['id']); $skipped = [];
    try { $all = ads_usable_accounts($z, ads_connections($z)); } catch (Throwable $ex) { $abJ(['ok' => false, 'error' => ads_err($ex)]); }
    foreach ($all as $t) {
        $key = $t['conn']['_id'] . '|' . $t['acc']['id'];
        if ($key === $self || !in_array($key, $want, true) || ab_platform_of((string)($t['conn']['platform'] ?? '')) !== (string)$src['platform']) continue;
        if (isset($have[(string)$t['acc']['id']])) { $skipped[] = (string)($t['acc']['name'] ?? $t['acc']['id']); continue; } // فيه نسخة بالفعل: نسختين = إطلاق مرتين وصرف مضاعف
        $d = $src; $d['connId'] = (string)$t['conn']['_id']; $d['adAccountId'] = (string)$t['acc']['id'];
        $d['cloneOf'] = (int)$b['id'];
        $d['currency'] = (string)($t['acc']['currency'] ?? $d['currency']); $d['accName'] = (string)($t['acc']['name'] ?? $t['acc']['id']);
        if ($d['currency'] !== (string)$src['currency']) $d = ab_blank_budget($d); // الرقم نفسه بعملة أخرى مبلغ مختلف: يُكتب من جديد
        // الجماهير المخصصة ونماذج العملاء المحتملين خاصة بالحساب الأصلي: مالهاش وجود في الحساب التاني
        $d = ab_drop_account($d, (string)$src['connId'] !== $d['connId'], $lost); $stripped = (bool)$lost;
        $d['campaign']['name'] = mb_substr($src['campaign']['name'] ?: $b['name'], 0, 80) . ' - ' . $d['accName'];
        $nid = ab_create($wid, $d, $d['campaign']['name']);
        $made[] = ['id' => $nid, 'name' => $d['campaign']['name'], 'acc' => $d['accName'], 'cur' => $d['currency'], 'curDiff' => $d['currency'] !== (string)$src['currency'], 'stripped' => $stripped, 'lost' => implode('، ', $lost), 'url' => url('ad_builder', ['id' => $nid]), 'budget' => ab_total_budget($d) ?: '', 'state' => 'draft'];
    }
    if (!$made) { echo json_encode(['ok' => false, 'error' => $skipped ? t('فيه نسخة بالفعل على: %s', implode('، ', $skipped)) : t('مفيش حسابات صالحة على نفس المنصة.')], JSON_UNESCAPED_UNICODE); exit; }
    log_activity('ads.builder_clone', $b['id'] . ' → ' . count($made));
    echo json_encode(['ok' => true, 'made' => $made, 'skipped' => $skipped], JSON_UNESCAPED_UNICODE); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['save', 'delete', 'duplicate'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $act = $_POST['action'];
    $b = ab_get($wid, (int)($_POST['id'] ?? 0));
    if (!$b) { echo json_encode(['ok' => false, 'error' => t('المشروع مش موجود')]); exit; }
    if ($act === 'save') {
        $part = ab_started($b) && $b['state'] === 'failed' && ($b['progress']['inflight'] ?? null) === null;
        if (ab_started($b) && !$part) $abJ(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل من هنا')]);
        $data = strlen((string)($_POST['data'] ?? '')) <= 2000000 ? json_decode((string)($_POST['data'] ?? ''), true) : null;
        if (!is_array($data) || !is_array($data['campaign'] ?? null) || !is_array($data['adSets'] ?? null)) $abJ(['ok' => false, 'error' => t('بيانات غير صالحة')]);
        if (($_POST['rev'] ?? '') !== '' && $_POST['rev'] !== $b['rev']) $abJ(['ok' => false, 'conflict' => true, 'error' => ab_strings()['conflict']]);
        $nd = ab_clean($data, $b['data']); if ($part && ($nd = ab_merge_partial($nd, $b['data'], (array)$b['progress']['done'])) === null) $abJ(['ok' => false, 'error' => ab_strings()['partOnly']]);
        $rv = ab_save($wid, (int)$b['id'], $nd, $part); // الحساب والعملة من المحفوظ دائمًا
        if ($rv === '') $abJ(['ok' => false, 'error' => t('الحملة اتطلقت، مينفعش تتعدل من هنا')]);
        $abJ(['ok' => true, 'rev' => $rv, 'at' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('H:i')]);
    }
    if ($act === 'delete') {
        if (ab_started($b)) { echo json_encode(['ok' => false, 'error' => t('الحملة بدأ إطلاقها على المنصة. لا يمكن حذف المشروع حتى لا يضيع سجل ما تم إنشاؤه.')], JSON_UNESCAPED_UNICODE); exit; }
        db()->prepare("DELETE FROM ad_builds WHERE workspace_id = ? AND id = ?")->execute([$wid, $b['id']]);
        log_activity('ads.builder_delete', $b['id'] . ' ' . $b['name']);
        echo json_encode(['ok' => true]); exit;
    }
    $d = $b['data']; unset($d['cloneOf']); $d['campaign']['startDate'] = $d['campaign']['endDate'] = ''; // النسخة لا ترث مواعيد قديمة
    $d['campaign']['name'] = mb_substr(t('نسخة من %s', $b['name']), 0, 200);
    echo json_encode(['ok' => true, 'id' => ab_create_once($wid, $d, $d['campaign']['name'])]); exit;
}

// ---- مشروع جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'new') {
    $bk = url('ad_builder', ['new' => 1]); if (!$z) { flash('error', $err ?: t('خدمة الربط غير متاحة الآن.')); redirect($bk); }
    [$connId, $accId] = array_pad(explode('|', is_string($_POST['target'] ?? null) ? $_POST['target'] : ''), 2, '');
    try { $tg = ads_target(ads_usable_accounts($z, ads_connections($z)), $connId, $accId); } catch (Throwable $ex) { flash('error', ads_err($ex)); redirect($bk); }
    if (!$tg) { flash('error', t('حساب الإعلانات المختار غير متاح لك أو متوقف. اختر حسابًا آخر.')); redirect($bk); }
    // المنصة والعملة والاسم من الحساب نفسه لا من النموذج
    $data = ab_default_data(ab_platform_of((string)($tg['conn']['platform'] ?? '')), $connId, $accId, (string)($tg['acc']['currency'] ?? ''), (string)($tg['acc']['name'] ?? $accId));
    $data['campaign']['name'] = mb_substr(trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : ''), 0, 200) ?: t('حملة جديدة %s', (new DateTime('now', new DateTimeZone(site_timezone())))->format('d/m'));
    $goal = (string)($_POST['goal'] ?? ''); if (in_array($goal, ab_caps($data['platform'])['goals'], true)) $data['campaign']['goal'] = $goal;
    if (is_string($_POST['aud'] ?? null) && $_POST['aud'] !== '') { // من صفحة الجماهير: تُستهدف في المجموعة الأولى، بشرط أن تكون من الحساب نفسه
        $hit = null; try { foreach (ab_audiences($z, $data) as $a) if ((string)($a['zid'] ?? '') === $_POST['aud'] || (string)($a['id'] ?? '') === $_POST['aud']) $hit = $a; } catch (Throwable $ex) {}
        if (!$hit || empty(ab_caps($data['platform'])['targeting']['audience'])) { flash('error', t('هذا الجمهور لا يصلح لحملة الآن. راجع حالته في صفحة الجماهير.')); redirect(url('ad_audiences', ['t' => $connId . '|' . $accId])); }
        $data['adSets'][0]['targeting']['audienceId'] = (string)$hit['id'];
        if (($hit['type'] ?? '') === 'company_list') { // قائمة شركات: كل موظفيها جمهور واسع، فنبدأ بأصحاب القرار ويستطيع المستخدم تغييرهم
            $data['adSets'][0]['targeting']['seniorities'] = array_map(function ($i) { return ['id' => 'urn:li:seniority:' . $i, 'name' => ab_li_seniority()[$i]]; }, ['6', '7', '8', '9', '10']);
            $aCo = true;
        }
    } elseif (is_array($_POST['auds'] ?? null) && $_POST['auds']) { // عدة جماهير: مجموعة إعلانية لكل جمهور لتقارن بينها
        $want = array_values(array_unique(array_filter($_POST['auds'], 'is_string'))); $hits = []; try { foreach (ab_audiences($z, $data) as $a) if (in_array((string)($a['zid'] ?? ''), $want, true) || in_array((string)($a['id'] ?? ''), $want, true)) $hits[] = $a; } catch (Throwable $ex) {}
        if (count($want) < 2 || count($want) > 5 || count($hits) !== count($want) || empty(ab_caps($data['platform'])['targeting']['audience'])) { flash('error', count($want) > 5 ? t('اختر 5 جماهير على الأكثر لحملة واحدة.') : t('أحد الجماهير المختارة لا يصلح لحملة الآن. راجع حالتها.')); redirect(url('ad_audiences', ['t' => $connId . '|' . $accId])); }
        $b0 = $data['adSets'][0]; $data['adSets'] = [];
        foreach ($hits as $a) { $s1 = $b0; $s1['id'] = 's' . bin2hex(random_bytes(3)); $s1['name'] = mb_substr((string)($a['name'] ?? ''), 0, 200); $s1['targeting']['audienceId'] = (string)$a['id']; foreach ($s1['ads'] as &$d1) $d1['id'] = 'a' . bin2hex(random_bytes(3)); unset($d1);
            if (($a['type'] ?? '') === 'company_list') { $s1['targeting']['seniorities'] = array_map(function ($i) { return ['id' => 'urn:li:seniority:' . $i, 'name' => ab_li_seniority()[$i]]; }, ['6', '7', '8', '9', '10']); $aCo = true; }
            $data['adSets'][] = $s1; }
        $mNote = t('أنشأنا مجموعة إعلانية لكل جمهور. جهّز الإعلان في الأولى، ثم انسخه إلى الباقي بزر «استخدمه في كل المجموعات».');
    }
    if (empty($_POST['aud']) && empty($_POST['auds']) && is_string($_POST['tpl'] ?? null) && isset(abp_templates()[$_POST['tpl']])) { $data = abp_apply($data, $_POST['tpl']); $mNote = t('أضفنا نصوص القالب. أكمل ما بين القوسين [ ] بمعلومات شركتك قبل الإطلاق.'); }
    $nid = ab_create_once($wid, $data, $data['campaign']['name']);
    $aNote = trim(($mNote ?? '') . ' ' . (!empty($aCo) ? t('حددنا أصحاب القرار في شركات القائمة: مدير إدارة فأعلى. غيّر المستويات من خطوة الجمهور إن أردت.') : '')); if ($aNote !== '') flash('info', $aNote);
    redirect(url('ad_builder', array_filter(['id' => $nid, 'ai' => !empty($_POST['ai']) ? 1 : null])));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') $abJ(['ok' => false, 'error' => t('طلب غير معروف.')], 400); // لا نعيد الصفحة كاملة لطلب برمجي لا نعرفه

$targets = []; $accErrs = [];
$apiError = null;
if ($z && (!$id || can('ads.spend'))) {
    try { $targets = ads_usable_accounts($z, ads_connections($z), false, $accErrs); } catch (Throwable $ex) { $apiError = ads_err($ex); }
}
$build = $id ? ab_get($wid, $id) : null;
if ($id && (!$build || !ab_allowed($build))) { flash('error', t('المشروع مش موجود')); redirect(url('ad_builder')); }
if ($build && !empty($_GET['brief'])) { abp_brief($build); return; } // موجز للطباعة والاعتماد
$list = $id ? [] : ab_list($wid);

$abLink = $build && $targets ? ab_relink($wid, $build, $targets) : '';
if ($build && $abLink === '' && $z && !$apiError) { try { if (!in_array((string)$build['data']['connId'], array_map(function ($c) { return (string)($c['_id'] ?? ''); }, ads_connections($z)), true)) $abLink = 'lost'; } catch (Throwable $ex) {} }
render(t('منشئ الحملات'), 'ad_builder', function () use ($z, $apiError, $accErrs, $targets, $build, $list, $abLink) {
    if (!$z) { no_api_box(); return; }
    if (!empty($build['id'])) echo '<i hidden data-last="' . e((string)($build['name'] ?? '') ?: t('حملة بلا اسم')) . '" data-last-u="' . e(url('ad_builder', ['id' => (int)$build['id']])) . '" data-last-g="camp"></i>';
    if (!$build): ?>
    <div class="space-y-5">
      <?php ab_mode_switch('ad_builder'); if ($apiError) error_box($apiError); echo ads_notes_html($accErrs); ?>
      <?php $gl = ab_strings()['goals'] ?? []; $goalIc = ['traffic' => 'pointer', 'engagement' => 'heart', 'awareness' => 'eye', 'video_views' => 'film', 'lead_generation' => 'users', 'conversions' => 'money', 'app_promotion' => 'zap', 'page_likes' => 'star', 'messages' => 'chat', 'catalog_sales' => 'tag']; ?>
      <section class="card p-5">
        <div class="ui-head"><div><h2><?= e(t('حملة جديدة')) ?></h2>
          <p><?= e(t('ابني حملة فيها أكتر من مجموعة إعلانية، وفي كل مجموعة أكتر من إعلان. بيتحفظ لوحده، ومش بيتطلق غير بعد مراجعتك وموافقتك.')) ?></p></div></div>
        <?php if (!$targets): ?><p class="text-sm text-ink-600"><?= e(t('مفيش حسابات إعلانات شغالة.')) ?> <a class="link" href="<?= e(url('connectors')) ?>"><?= e(t('اربط حساب')) ?></a></p>
        <?php else: ?>
        <form method="post" id="ab-new" data-aimsg="<?= e(t('الذكاء الاصطناعي يقرأ ملف شركتك…')) ?>" data-ai1="<?= e(t('يحلّل الجمهور')) ?>" data-ai2="<?= e(t('يكتب النصوص')) ?>" data-ai3="<?= e(t('يبني الإعلانات')) ?>" class="space-y-5" data-wizard>
          <?= csrf_field() ?><input type="hidden" name="action" value="new">
          <div data-wz-step="1"><b class="flex items-center gap-2 text-sm text-ink-900 mb-2"><span class="ab-n">1</span><?= e(t('حساب الإعلانات')) ?></b>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
            <?php foreach ($targets as $i => $t): $pf = ab_platform_of((string)($t['conn']['platform'] ?? '')); ?>
              <label class="cp-acc !flex-row !items-center !text-start gap-3"><input type="radio" name="target" class="sr-only" data-pf="<?= e($pf) ?>" <?= $i ? '' : 'checked' ?> required value="<?= e($t['conn']['_id'] . '|' . $t['acc']['id']) ?>">
                <span class="w-10 h-10 rounded-xl bg-ink-50 grid place-items-center shrink-0"><?= platform_icon((string)($t['conn']['platform'] ?? ''), 'w-6 h-6') ?></span>
                <span class="min-w-0 flex-1"><b class="block text-sm text-ink-900 truncate"><?= e($t['acc']['name'] ?? $t['acc']['id']) ?></b><span class="text-[11px] text-ink-500"><?= e(ab_platform_label($pf)) ?> · <span dir="ltr"><?= e(utrim(($t['acc']['currency'] ?? '') . ' · ' . $t['acc']['id'], ' ·')) ?></span></span><?php if (($via = ads_target_via($targets, $t)) !== ''): ?><span class="block text-[11px] text-ink-700"><?= e($via) ?></span><?php endif; ?><?php if (($t['acc']['billingStatus'] ?? '') === 'missing'): ?><span class="block text-xs text-amber-800 mt-1"><?= e(adw_state($t['acc'])[2]) ?></span><?php endif; ?></span>
                <span class="cp-ok !static" aria-hidden="true">✓</span></label>
            <?php endforeach; ?></div></div>
          <div data-wz-step="2"><b class="flex items-center gap-2 text-sm text-ink-900 mb-2"><span class="ab-n">2</span><?= e(t('هدف الحملة')) ?></b>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2" id="ab-goals">
            <?php foreach ($gl as $k => [$l, $sub]): ?>
              <label class="cp-mode !items-start !text-start !px-3 !py-3" data-goal="<?= e($k) ?>"><input type="radio" name="goal" value="<?= e($k) ?>" class="sr-only" <?= $k === 'traffic' ? 'checked' : '' ?>>
                <span class="flex items-center gap-2 text-sm font-semibold"><?= ui_icon($goalIc[$k] ?? 'target', 'w-4 h-4') ?><?= e($l) ?></span><span class="text-[11px] font-normal text-ink-500"><?= e($sub) ?></span></label>
            <?php endforeach; ?></div></div>
          <div data-wz-step="3"><b class="flex items-center gap-2 text-sm text-ink-900 mb-2"><span class="ab-n">3</span><?= e(t('اسم الحملة')) ?></b>
            <div class="flex flex-wrap items-center gap-3"><input name="name" class="input !mt-0 flex-1 min-w-[240px]" maxlength="200" placeholder="<?= e(t('مثلاً: عرض نوفمبر')) ?>" aria-label="<?= e(t('اسم الحملة')) ?>">
              <select name="tpl" class="input !mt-0 !w-auto min-w-[200px]" aria-label="<?= e(t('قالب حسب النشاط')) ?>"><option value=""><?= e(t('بلا قالب')) ?></option><?php foreach (abp_templates() as $k => $tp): ?><option value="<?= e($k) ?>"><?= e(t('قالب: %s', $tp[0])) ?></option><?php endforeach; ?></select>
              <label class="ab-aitg"><input type="checkbox" name="ai" value="1"><span class="ab-aitg-ic"><?= ui_icon('spark', 'w-5 h-5') ?><i></i><i></i><i></i></span><span class="ab-aitg-tx"><b><?= e(t('ابنيها بالذكاء الاصطناعي من ملف الشركة')) ?></b><small><?= e(t('جمهور ونصوص وإعلانات جاهزة في دقيقة')) ?></small></span><span class="ab-aitg-sw"><i></i></span></label>
              <button class="btn-primary !px-6"><?= e(t('ابدأ')) ?></button></div></div>
        </form>
        <script<?= csp_nz() ?>>window.AB_GOALS = <?= json_encode(array_combine(array_map(function ($t) { return ab_platform_of((string)($t['conn']['platform'] ?? '')); }, $targets), array_map(function ($t) { return ab_caps(ab_platform_of((string)($t['conn']['platform'] ?? '')))['goals']; }, $targets))) ?>;
          (function () { var f = document.getElementById('ab-new'); if (!f) return; var lk = function (v) { f.querySelectorAll('[type=submit],button:not([type])').forEach(function (b) { b.disabled = v; }); }; f.addEventListener('submit', function (e) { setTimeout(function () { if (!e.defaultPrevented) lk(true); }, 0); }); addEventListener('pageshow', function (e) { if (e.persisted) lk(false); });
          function sync() { var pf = (f.querySelector('[name=target]:checked') || {}).dataset; var ok = (window.AB_GOALS[pf && pf.pf] || []);
              f.querySelectorAll('[data-goal]').forEach(function (l) { var on = ok.indexOf(l.dataset.goal) > -1; l.hidden = !on; if (!on) l.querySelector('input').checked = false; });
              if (!f.querySelector('[name=goal]:checked')) { var first = f.querySelector('[data-goal]:not([hidden]) input'); if (first) first.checked = true; } }
            f.addEventListener('change', function (e) { if (e.target.name === 'target') sync(); }); sync();
            f.addEventListener('submit', function (e) { if (f.dataset.sent) { e.preventDefault(); return; } f.dataset.sent = '1'; f.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
              if (!f.ai || !f.ai.checked) return; var o = document.createElement('div'), D = f.dataset; o.className = 'ab-aiov'; o.setAttribute('role', 'status'); o.innerHTML = '<div class=ab-aiov-core><span></span><span></span><span></span><b>✦</b></div><p></p><div class=ab-aiov-steps><i></i><i></i><i></i></div>';
              o.querySelector('p').textContent = D.aimsg; [D.ai1, D.ai2, D.ai3].forEach(function (x, i) { o.querySelectorAll('.ab-aiov-steps i')[i].textContent = x; }); document.body.appendChild(o); });
            window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); }); })();</script>
        <style>
          #ab-new[data-wizard].wz-on{max-width:880px;margin-inline:auto}
          .wz-top{display:flex;align-items:center;gap:10px;margin-bottom:18px}
          .wz-dots{display:flex;gap:6px;flex:1}
          .wz-dots i{flex:1;height:4px;border-radius:99px;background:rgb(var(--ink-200));transition:background .25s}
          .wz-dots i.on{background:rgb(var(--brand-500))}
          .wz-cnt{font-size:12px;color:rgb(var(--ink-500));font-weight:600;white-space:nowrap}
          .wz-on [data-wz-step]{display:none;animation:wzIn .25s ease}
          .wz-on [data-wz-step].cur{display:block}
          .wz-on [data-wz-step]>b{font-size:20px!important;margin-bottom:6px!important}
          .wz-on [data-wz-step]>b .ab-n{display:none}
          .wz-hint{font-size:13px;color:rgb(var(--ink-500));margin:0 0 16px}
          .wz-nav{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:20px;padding-top:16px;border-top:1px solid rgb(var(--ink-200))}
          .wz-sum{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}
          .wz-sum button{min-height:32px;font-size:12px;border:1px solid rgb(var(--ink-200));border-radius:99px;padding:3px 10px;color:rgb(var(--ink-700));cursor:pointer}
          .wz-sum button b{color:rgb(var(--ink-900))}
          @keyframes wzIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
        </style>
        <script<?= csp_nz() ?>>
        (function () { var f = document.getElementById('ab-new'); if (!f) return; var st = [].slice.call(f.querySelectorAll('[data-wz-step]')); if (st.length < 2) return;
          var rtl = document.documentElement.dir === 'rtl', ptr = 0; f.addEventListener('pointerdown', function () { ptr = Date.now(); });
          var ar = document.documentElement.lang === 'ar', T = ar ? { of: 'الخطوة %1 من %2', next: 'التالي', back: 'رجوع', hints: ['اختر الحساب الذي ستُنفق منه على الإعلانات.', 'ما أهم نتيجة تريدها من الحملة؟ سنضبط كل شيء على أساسها.', 'سمِّ الحملة، ودع الذكاء الاصطناعي يبنيها لك إن أردت.'] }
                                                                : { of: 'Step %1 of %2', next: 'Next', back: 'Back', hints: ['Choose the ad account that will pay for the ads.', 'What result matters most? Everything is tuned around it.', 'Name the campaign, and let AI build it for you if you like.'] };
          f.classList.add('wz-on'); var cur = 0;
          var top = document.createElement('div'); top.className = 'wz-top'; top.innerHTML = '<div class="wz-dots">' + st.map(function () { return '<i></i>'; }).join('') + '</div><span class="wz-cnt"></span>'; f.insertBefore(top, st[0]);
          var sum = document.createElement('div'); sum.className = 'wz-sum'; f.insertBefore(sum, st[0]);
          st.forEach(function (s, i) { var h = document.createElement('p'); h.className = 'wz-hint'; h.textContent = T.hints[i] || ''; s.querySelector('b').after(h); });
          var nav = document.createElement('div'); nav.className = 'wz-nav'; nav.innerHTML = '<button type="button" class="btn-ghost" data-wz-back>' + T.back + '</button><button type="button" class="btn-primary !px-6" data-wz-next>' + T.next + '</button>'; f.appendChild(nav);
          var back = nav.querySelector('[data-wz-back]'), next = nav.querySelector('[data-wz-next]');
          function label(i) { var c = st[i].querySelector('input[type=radio]:checked'); if (!c) return ''; var l = c.closest('label'); var b = l && (l.querySelector('b') || l.querySelector('.font-semibold')); return b ? b.textContent.trim() : ''; }
          function show(i) { cur = Math.max(0, Math.min(st.length - 1, i)); st.forEach(function (s, k) { s.classList.toggle('cur', k === cur); });
            [].forEach.call(top.querySelectorAll('i'), function (d, k) { d.classList.toggle('on', k <= cur); }); top.querySelector('.wz-cnt').textContent = T.of.replace('%1', cur + 1).replace('%2', st.length);
            back.style.visibility = cur ? '' : 'hidden'; next.style.display = cur === st.length - 1 ? 'none' : '';
            sum.innerHTML = ''; for (var k = 0; k < cur; k++) { var t = label(k); if (t) { var sp = document.createElement('button'); sp.type = 'button'; sp.dataset.go = k; sp.innerHTML = '<b></b>'; sp.querySelector('b').textContent = t; sum.appendChild(sp); } }
            var fi = st[cur].querySelector('input[name=name]'); if (fi) setTimeout(function () { fi.focus(); }, 60); }
          back.addEventListener('click', function () { show(cur - 1); }); next.addEventListener('click', function () { show(cur + 1); });
          sum.addEventListener('click', function (e) { var s = e.target.closest('[data-go]'); if (s) show(+s.dataset.go); });
          // اختيار كارت = انتقال تلقائي للخطوة اللي بعدها
          f.addEventListener('change', function (e) { if (e.target.type !== 'radio' || Date.now() - ptr > 800) return; /* أسهم لوحة المفاتيح تتنقل بين الاختيارات ولا تقفز */ var i = st.indexOf(e.target.closest('[data-wz-step]')); if (i === cur && i < st.length - 1) setTimeout(function () { show(i + 1); }, 220); });
          f.addEventListener('keydown', function (e) { if (e.key === 'Enter' && cur < st.length - 1 && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); show(cur + 1); } });
          show(st[0].querySelectorAll('input[type=radio]').length === 1 ? 1 : 0);
        })();
        </script>
        <?php endif; ?>
      </section>
      <section>
        <div class="flex items-center gap-2 mb-3"><h2 class="text-lg font-bold text-ink-900"><?= e(t('مشاريعك')) ?></h2><span class="text-xs text-ink-500"><?= count($list) >= 100 ? e(t('آخر 100 مشروع')) : count($list) ?></span></div>
        <?php if (!$list): ?><div class="card p-4"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('megaphone', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('لا توجد مشاريع')) ?></div><div class="ds-state-text"><?= e(t('كل حملة تبدؤها تُحفظ هنا تلقائيًا حتى تطلقها.')) ?></div></div></div><?php else: ?>
        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
          <?php $stl = ['draft' => [t('مسودة'), 'bg-ink-100 text-ink-700'], 'launching' => [t('بيتطلق'), 'bg-amber-50 text-amber-800'], 'failed' => [t('اتطلق جزئيًا'), 'bg-red-50 text-red-700'], 'launched' => [t('اتطلقت'), 'bg-lime-100 text-lime-800']];
          foreach ($list as $r): $s = $stl[$r['state']] ?? [$r['state'], 'bg-ink-100']; if ($r['state'] === 'failed' && !$r['started']) $s = [t('فشل الإطلاق: لم يُنشأ شيء'), 'bg-red-50 text-red-700']; ?>
            <div class="ab-proj card p-4 flex flex-col gap-3 hover:shadow-md hover:border-brand-300 transition" data-id="<?= (int)$r['id'] ?>">
              <div class="flex items-start gap-3"><span class="w-10 h-10 rounded-xl bg-ink-50 grid place-items-center shrink-0"><?= platform_icon($r['platform'] === 'meta' ? 'facebook' : (string)$r['platform'], 'w-5 h-5') ?></span>
                <a href="<?= e(url('ad_builder', ['id' => $r['id']])) ?>" class="min-w-0 flex-1"><b class="block text-ink-900 truncate hover:underline"><?= e($r['name']) ?></b><span class="text-[11px] text-ink-500"><?= e(ab_platform_label(ab_platform_of((string)$r['platform']))) ?> · <?= e(fmt_date($r['updated_at'], 'd/m h:i A')) ?></span></a>
                <span class="mk-pill <?= $s[1] ?>"><?= e($s[0]) ?></span></div>
              <div class="flex items-center gap-2 pt-2 border-t border-ink-100"><a href="<?= e(url('ad_builder', ['id' => $r['id']])) ?>" class="btn-primary !py-1 !text-xs"><?= e(t('افتح')) ?></a>
                <button type="button" data-ab="duplicate" class="btn-ghost !py-1 !text-xs"><?= ui_icon('copy', 'w-3.5 h-3.5') ?><?= e(t('نسخ')) ?></button>
                <?php if (!$r['started'] && $r['state'] !== 'launched'): ?><button type="button" data-ab="delete" class="ms-auto p-1.5 rounded-lg text-ink-500 hover:text-red-600 hover:bg-red-50" title="<?= e(t('امسح')) ?>" aria-label="<?= e(t('حذف «%s»', $r['name'])) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button><?php endif; ?></div>
            </div>
          <?php endforeach; ?>
        </div><?php endif; ?>
      </section>
      <script<?= csp_nz() ?>>
      document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ab]'); if (!b) return; var row = b.closest('.ab-proj');
        var bad = function (m) { b.disabled = false; aiToast(m || <?= json_encode(t('تعذّر تنفيذ الطلب. تحقق من الاتصال وحاول مرة أخرى.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>); };
        (b.dataset.ab === 'delete' ? fxAsk(<?= json_encode(t('حذف هذا المشروع؟ لا يمكن التراجع.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, { danger: true }) : Promise.resolve(true)).then(function (ok) { if (!ok) return; b.disabled = true;
          var fd = new FormData(); fd.append('_csrf', <?= json_encode(csrf_token()) ?>); fd.append('action', b.dataset.ab); fd.append('id', row.dataset.id);
          return fetch(<?= json_encode(url('ad_builder')) ?>, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) return bad(j.error); if (j.id) location.href = <?= json_encode(url('ad_builder')) ?> + '&id=' + j.id; else row.remove(); });
        }).catch(function () { bad(); });
      });
      </script>
    </div>
    <?php return; endif;
    // ---- المنشئ
    $d = ab_show_media($build['data'], (int)ws('id'));
    ?>
    <?php
    $others = array_values(array_filter($targets, function ($t) use ($d) { return ab_platform_of((string)($t['conn']['platform'] ?? '')) === (string)$d['platform'] && ($t['conn']['_id'] . '|' . $t['acc']['id']) !== ($d['connId'] . '|' . $d['adAccountId']); }));
    if ($abLink === 'lost' && !ab_started($build)): $same = array_values(array_filter($targets, function ($t) use ($d) { return ab_platform_of((string)($t['conn']['platform'] ?? '')) === (string)$d['platform'] && (string)($t['acc']['currency'] ?? '') === (string)$d['currency']; })); ?>
      <div class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert"><b class="block"><?= e(t('حساب الإعلانات المحفوظ في هذه الحملة لم يعد متاحًا')) ?></b>
        <p class="mt-1"><?= e($same ? t('لذلك لا يعمل البحث عن المدن والاهتمامات. اختر حسابًا متاحًا لإكمال الحملة عليه، أو أعد ربط الحساب.') : t('لذلك لا يعمل البحث عن المدن والاهتمامات ولا الإطلاق. اربط الحساب من جديد وستعود الحملة إليه تلقائيًا، وكل ما كتبته محفوظ.')) ?></p>
        <?php if ($same): ?><form method="post" action="<?= e(url('ad_builder')) ?>" class="mt-3 flex flex-wrap gap-2" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="relink"><input type="hidden" name="id" value="<?= (int)$build['id'] ?>">
          <select name="target" class="input flex-1 min-w-[220px]" aria-label="<?= e(t('حساب الإعلانات')) ?>"><?php foreach ($same as $x): ?><option value="<?= e($x['conn']['_id'] . '|' . $x['acc']['id']) ?>"><?= e(($x['acc']['name'] ?? $x['acc']['id']) . ' · ' . $x['acc']['id'] . (($v = ads_target_via($targets, $x)) !== '' ? ' · ' . $v : '')) ?></option><?php endforeach; ?></select>
          <button class="btn-primary"><?= e(t('استخدم هذا الحساب')) ?></button></form><?php endif; ?>
        <a class="<?= $same ? 'link inline-block' : 'btn-primary inline-flex' ?> mt-3" href="<?= e(url('connectors')) ?>"><?= e($same ? t('إدارة الحسابات المربوطة') : t('اربط %s', ab_platform_label((string)$d['platform']))) ?></a></div>
    <?php endif;
    // النسخة نفسها مابتتنسخش (كانت هتعرض الحساب الأصلي وتعمل عليه حملة مكررة): بنوري رابط للأصل بس
    if (!empty($d['cloneOf'])) { $others = []; ?><p class="mb-3 text-xs text-ink-500"><?= ui_icon('layers', 'w-3.5 h-3.5 inline') ?> <?= e(t('دي نسخة من حملة على حساب تاني.')) ?> <a class="link" href="<?= e(url('ad_builder', ['id' => (int)$d['cloneOf']])) ?>"><?= e(t('افتح الحملة الأصلية')) ?></a></p><?php }
    $copies = $others && can('ads.spend') ? ab_copies((int)ws('id'), (int)$build['id']) : [];
    $copyRows = [];
    foreach ($copies as $cacc => $cp) { $cb = ab_get((int)ws('id'), $cp['id']); if (!$cb) continue; $copyRows[] = ['id' => $cp['id'], 'name' => $cp['name'], 'acc' => (string)($cb['data']['accName'] ?? $cacc), 'cur' => (string)($cb['data']['currency'] ?? ''), 'curDiff' => ($cb['data']['currency'] ?? '') !== ($d['currency'] ?? ''), 'stripped' => false, 'url' => url('ad_builder', ['id' => $cp['id']]), 'budget' => ab_total_budget($cb['data']) ?: '', 'state' => $cp['state'], 'locked' => $cb['state'] === 'launched', 'partial' => ab_started($cb)]; }
    if ($others && can('ads.spend') && (in_array($build['state'], ['draft', 'failed'], true) && empty($build['progress']['done']) || $copyRows)): ?>
    <details class="card mb-4" id="ab-multi" <?= $copyRows ? 'open' : '' ?>>
      <summary class="flex flex-wrap items-center gap-2 px-5 py-3 cursor-pointer list-none"><?= ui_icon('layers', 'w-4 h-4 text-brand-600') ?><b class="text-sm text-ink-900"><?= e(t('نفس الحملة على حسابات تانية')) ?></b><span class="text-xs text-ink-500"><?= e(t('%s حساب على نفس المنصة', count($others))) ?></span></summary>
      <div class="px-5 pb-5 space-y-3">
        <p class="text-xs text-ink-500"><?= e(t('بنعمل نسخة مستقلة من الحملة لكل حساب تختاره (بنفس الإعدادات والإعلانات)، وتقدر تطلقهم كلهم مرة واحدة. الجماهير المخصصة ونماذج العملاء المحتملين خاصة بكل حساب، فبتتشال من النسخ.')) ?></p>
        <div class="grid sm:grid-cols-2 gap-2">
          <?php foreach ($others as $t): $k = $t['conn']['_id'] . '|' . $t['acc']['id']; $cur = (string)($t['acc']['currency'] ?? ''); ?>
            <?php $hasCopy = isset($copies[(string)$t['acc']['id']]); ?><label class="flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm <?= $hasCopy ? 'opacity-60' : 'cursor-pointer' ?> has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50"><input type="checkbox" value="<?= e($k) ?>" class="ab-mt" <?= $hasCopy ? 'disabled' : '' ?>><?php if ($hasCopy): ?><a class="text-[11px] link" href="<?= e(url('ad_builder', ['id' => $copies[(string)$t['acc']['id']]['id']])) ?>"><?= e(t('نسخة موجودة')) ?></a><?php endif; ?><span class="min-w-0 flex-1 truncate"><?= e((string)($t['acc']['name'] ?? $t['acc']['id'])) ?></span><span class="text-[11px] <?= $cur !== (string)$d['currency'] ? 'text-amber-700' : 'text-ink-400' ?>" dir="ltr"><?= e($cur) ?></span></label>
          <?php endforeach; ?>
        </div>
        <p class="text-[11px] text-amber-700"><?= e(t('الحسابات بالعملة نفسها تأخذ الميزانية كما هي. والحسابات بعملة أخرى تبقى ميزانيتها فارغة حتى تكتبها.')) ?></p>
        <button type="button" class="btn-primary !text-sm" id="ab-mt-go"><?= e(t('اعمل النسخ')) ?></button>
        <div id="ab-mt-out" class="hidden space-y-2"></div>
        <script<?= csp_nz() ?>>window.AB_MT_EXIST = <?= json_encode($copyRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
      </div>
    </details>
    <?php endif; ?>
    <div id="ab-app" class="min-h-[60vh]" data-id="<?= (int)$build['id'] ?>"><div class="card p-8 text-center text-sm text-ink-500"><?= e(t('بيحمّل...')) ?></div></div>
    <script<?= csp_nz() ?>>window.AB = <?= json_encode(['mt' => ['partial' => t('توقفت في المنتصف: ستُستكمل'), 'badBudget' => t('ميزانية إحدى النسخ لم تُحفظ. صحّحها أولًا.'), 'pick' => t('اختار حساب واحد على الأقل.'), 'cur' => t('العملة %s: راجع الميزانية'), 'stripped' => t('اتشال الجمهور المخصص/النموذج'), 'ready' => t('جاهزة'), 'open' => t('افتح'), 'confirm' => t('أوافق على إنشاء %s حملات متوقفة على حساباتها، بميزانيات: %s'), 'unknown' => t('لم يصل الرد: راجع الحملات قبل الإعادة'), 'net' => t('تعذّر الاتصال. حاول مرة أخرى.'), 'noBudget' => t('اكتب ميزانية كل نسخة أولًا.'), 'launchAll' => t('أطلق الكل'), 'launching' => t('بيتطلق…'), 'launched' => t('اتطلقت'), 'failed' => t('فشل الإطلاق'), 'done' => t('خلصت كلها ✓'), 'doneErr' => t('خلصت، و%s فشلت: افتحها وصلّحها'), 'budget' => t('الميزانية'), 'saved' => t('اتحفظت'), 'skipped' => t('فيه نسخة بالفعل على: %s'), 'existing' => t('النسخ الموجودة'), 'launchedAlready' => t('اتطلقت قبل كده')], 
        'id' => (int)$build['id'], 'state' => $build['state'], 'progress' => $build['progress'], 'data' => $d, 'rev' => $build['rev'], 'now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'),
        'seasons' => ab_seasons(), 'caps' => ab_caps($d['platform']), 'plan' => ab_plan($d), 'campUrl' => url('ad_campaign', ['id' => '__ID__'] + ($d['platform'] === 'meta' ? [] : ['pf' => $d['platform'] === 'x' ? 'twitter' : $d['platform']])), 'campaignsUrl' => url('ad_builder', ['refresh' => 1]), 'platformLabel' => ab_platform_label($d['platform']),
        'brief' => url('ad_builder', ['id' => (int)$build['id'], 'brief' => 1]), 'csrf' => csrf_token(), 'url' => url('ad_builder'), 'listUrl' => url('ad_builder'),
        'logoUrl' => ($abLg = function_exists('kb_logo') ? kb_logo((int)ws('id')) : null) ? url('media', ['file' => $abLg['id']]) : '', 'logoOpts' => ab_logo_opts($d),
        'imgProvider' => function_exists('img_provider') ? img_provider() : '',
        'geoUrl' => url('ad_create', ['ajax' => 1, 'pf' => (string)$d['platform']]), 'site' => ab_site(), 'lost' => $abLink === 'lost' && !ab_started($build), 'map' => ['js' => 'assets/leaflet/leaflet.js?v=' . asset_v('assets/leaflet/leaflet.js'), 'css' => 'assets/leaflet/leaflet.css?v=' . asset_v('assets/leaflet/leaflet.css'), 'geo' => 'assets/leaflet/countries.json?v=' . asset_v('assets/leaflet/countries.json'),
            'search' => t('ابحث عن حي أو شارع أو معلم...'), 'searchView' => t('ابحث عن مكان على الخريطة...'), 'find' => t('بحث'), 'finding' => t('جارٍ البحث...'), 'none' => t('لا نتائج لهذا البحث.'), 'err' => t('تعذّر البحث الآن. أعد المحاولة بعد قليل.'), 'add' => t('أضف دبوسًا'), 'cancel' => t('إلغاء'), 'zoomed' => t('قرّب الخريطة أقل لاختيار دولة كاملة، أو أضف دبوسًا لهذا المكان.'), 'tap' => t('اضغط على المكان المطلوب في الخريطة.'), 'click' => t('اضغط على دولة لإضافتها أو إزالتها.'), 'tiles' => t('تعذّر تحميل تفاصيل الخريطة. الدول والدبابيس تعمل كالمعتاد.'), 'fail' => t('تعذّر تحميل الخريطة. حدّث الصفحة.'), 'pin' => t('دبوس %s'), 'km' => t('%s كم'), 'radius' => t('نصف القطر'), 'name' => t('اسم المكان'), 'show' => t('اعرض على الخريطة'), 'max' => t('الحد الأقصى 50 دبوسًا.')], 'myCountry' => ws_country(), 'lang' => lang(),
        'canSpend' => can('ads.spend'), 'kbProducts' => array_values(array_filter(array_map(function ($r) { return trim((string)($r['name'] ?? '')); }, (array)(kb_get((int)ws('id'))['services']['rows'] ?? [])))),
        's' => ab_strings(),
        'cases' => array_values(array_filter((array)require __DIR__ . '/../data/ad_cases.php', function ($x) use ($d) { return $x['p'] === $d['platform']; })),
        'ai2' => ['intro' => t('اكتب المطلوب وهيشتغل كميديا باير وبيّاع وآرت دايركتور: استراتيجية، من 3 لـ 5 مجموعات بجماهير وأماكن مختلفة، وفي كل مجموعة من 3 لـ 7 إعلانات بزوايا وتصميمات مختلفة. هتراجع كل حاجة قبل ما تطبّق.'),
          'briefPh' => t('مثلًا: عاوزين عملاء شركات للأمن السيبراني في السعودية والإمارات، الخدمة: فحص اختراق وحماية'), 'markets' => t('الأسواق (اختياري)'), 'marketsPh' => t('السعودية، الإمارات، مصر'), 'nSets' => t('عدد المجموعات'), 'nAds' => t('الإعلانات في كل مجموعة'),
          'lang' => t('اللغة'), 'langs' => ['ar' => t('عربي'), 'en' => 'English', 'ar_en' => t('عربي + إنجليزي'), 'en_ar' => t('إنجليزي + عربي')],
          'dialect' => t('اللهجة'), 'dialects' => ['msa' => t('الفصحى'), 'saudi' => t('سعودية'), 'gulf' => t('خليجية'), 'emirati' => t('إماراتية'), 'kuwaiti' => t('كويتية'), 'egyptian' => t('مصرية'), 'levantine' => t('شامية'), 'maghrebi' => t('مغاربية'), 'white' => t('بيضاء'), 'other' => t('أخرى')], 'dialectOtherPh' => t('اكتب اللهجة أو الأسلوب'),
          'note' => t('الصور والفيديوهات مش بتتعمل هنا: كل إعلان بييجي معاه توجيه فني ووصف صورة جاهز تستخدمه في المصمم أو توليد الصور.'), 'planning' => t('بيحلل السوق ويبني الاستراتيجية والمجموعات…'), 'lv' => ['ctx' => t('قراءة ملف الشركة والعملاء'), 'kbY' => t('قرأ ملف الشركة'), 'kbN' => t('ملف الشركة فارغ، فسيعتمد على وصفك فقط'), 'crmY' => t('عملاؤك الفعليون: %s'), 'crmN' => t('لا يوجد عملاء كافون في CRM للاستناد إليهم'),
            'think' => t('التفكير في السوق والجمهور'), 'thinkH' => t('يقرأ النموذج طلبك قبل أن يبدأ الكتابة. قد يستغرق هذا دقيقة.'), 'camp' => t('الهدف والميزانية'), 'sets' => t('المجموعات والجماهير'), 'ads' => t('كتابة الإعلانات'), 'el' => t('مضى %s'), 'now' => t('يكتب الآن'), 'retry' => t('توقف النموذج، ويكمل نموذج آخر من حيث وصل…'), 'slow' => t('النموذج أبطأ من المعتاد. ما زلنا ننتظر رده.'), 'of' => t('%s من %s'),
            'k' => ['name' => t('الاسم'), 'why' => t('السبب'), 'kpis' => t('النتائج المتوقعة'), 'persona' => t('وصف المشتري'), 'targetingWhy' => t('سبب اختيار الجمهور'), 'angle' => t('زاوية الإعلان'), 'hook' => t('الجملة الأولى'), 'headline' => t('العنوان'), 'body' => t('نص الإعلان'), 'concept' => t('الفكرة البصرية'), 'composition' => t('التكوين'), 'palette' => t('الألوان'), 'overlay' => t('النص على التصميم'), 'prompt' => t('وصف الصورة')]], 'writing' => t('بيكتب إعلانات المجموعة %s من %s…'),
          'ready' => t('جاهز للمراجعة'), 'empty' => t('الرد رجع فاضي. جرّب تاني.'), 'warm' => t('دافي'), 'cold' => t('بارد'), 'summary' => t('المجموعات: %s · الإعلانات: %s'),
          'artT' => t('التوجيه الفني'), 'concept' => t('الفكرة'), 'composition' => t('التكوين'), 'palette' => t('الألوان'), 'overlay' => t('النص على التصميم'), 'prompt' => t('وصف الصورة لأداة التوليد'), 'copy' => t('نسخ'), 'copied' => t('اتنسخ ✓'), 'design' => t('صمّمه في المصمم'), 'designUrl' => url('designer'), 'miss' => t('استُبعد %s من العناصر المقترحة لأنها غير موجودة في المنصة.'), 'platErr' => t('رفضت منصة الإعلانات البحث: %s'), 'matching' => t('جارٍ مطابقة الاقتراح مع المنصة...'), 'retry' => t('أعد المحاولة'), 'other' => t('اقتراح آخر'), 'found' => t('موجود في المنصة وسيُطبَّق'), 'dropped' => t('استُبعد لعدم وجوده في المنصة: %s'),
          'noneFound' => t('لم نجد أيًا من العناصر المقترحة في المنصة. سيُطبَّق المكان والسن والنوع فقط، أو اطلب اقتراحًا آخر.'), 'geoOnly' => t('هذه المنصة تستهدف بالمكان والسن والنوع فقط.'), 'audDone' => t('طُبِّق الجمهور.'), 'briefShort' => t('اكتب الهدف والتفاصيل أولًا.'), 'noPrompt' => t('اكتب وصف الصورة أولًا.'), 'timeout' => t('طال الانتظار. قد يكتمل الفيديو لاحقًا في مكتبة الوسائط.'), 'stop' => t('إغلاق النافذة يوقف كتابة باقي الإعلانات. تغلقها؟'), 'posL' => t('مكان اللوجو %s'), 'x' => t('إغلاق'),
          'gen' => t('ولّد الصورة'), 'genCar' => t('ولّد الكاروسيل (%s صور)'), 'genVidBtn' => t('ولّد الفيديو'), 'genning' => t('جارٍ التوليد… قد يأخذ دقيقة'), 'genVidWait' => t('جارٍ توليد الفيديو… قد يأخذ عدة دقائق، سيبها مفتوحة'), 'genErr' => t('فشل التوليد: %s'), 'genVid' => t('توليد الفيديو من التكاملات (OpenRouter)'), 'regen' => t('أعد التوليد'), 'promptEdit' => t('وصف الصورة (قابل للتعديل)'),
          'logoT' => t('اللوجو على الصورة'), 'logoOn' => t('ركّب اللوجو'), 'logoPos' => t('المكان'), 'logoSize' => t('الحجم'), 'logoOp' => t('الشفافية'), 'logoTint' => t('اللون'), 'logoPlate' => t('خلفية اللوجو'), 'saved' => t('اتحفظ'), 'noLogoKb' => t('لا يوجد لوجو في ملف الشركة.'),
          'tOrig' => t('الأصلي'), 'tWhite' => t('أبيض'), 'tBlack' => t('أسود'), 'pNone' => t('بدون'), 'pLight' => t('فاتحة'), 'pDark' => t('داكنة')],
        'ux' => ['dCampaign' => t('الاسم بيظهر ليك بس، مش للعملاء.'), 'dGoal' => t('المنصة بتحسّن العرض على حسب الهدف ده.'), 'dBudget' => t('هتدفع كام وإزاي المنصة تصرفها.'), 'dSchedule' => t('إمتى تبدأ وتخلص، والفئات اللي ليها قواعد خاصة.'),
          'dAdset' => t('كل مجموعة = جمهور وميزانية. اعمل أكتر من واحدة عشان تقارن.'), 'dLoc' => t('الدول والمدن اللي الإعلان هيظهر فيها.'), 'dPeople' => t('السن والنوع والاهتمامات.'), 'dPlace' => t('الإعلان هيظهر فين جوه المنصة.'),
          'dAd' => t('اسم الإعلان وشكله.'), 'dMedia' => t('الصورة أو الفيديو أول حاجة الناس بتشوفها.'), 'dCopy' => t('أول سطر هو اللي بيوقف الناس. خليه قصير وواضح.'), 'dCta' => t('الزرار ورايح على فين.'), 'age' => t('السن'), 'month' => t('≈ %s في الشهر'), 'less' => t('أقل'), 'more' => t('أكثر'), 'from' => t('من سن'), 'to' => t('لحد سن')],
        'px' => ['s1' => t('الحملة'), 's2' => t('الجمهور والميزانية'), 's3' => t('الإعلانات'), 's4' => t('المراجعة والإطلاق'), 'stepN' => t('خطوة %s'), 'nSets' => t('%s مجموعة'), 'nAds' => t('%s إعلان'), 'nErr' => t('%s محتاج تصحيح'), 'review' => t('جاهز للإطلاق؟'),
          'next' => t('التالي: %s'), 'live' => t('معاينة حية'), 'story' => t('ستوري'), 'feed' => t('الفيد'), 'sponsored' => t('ممول'), 'promoted' => t('مُروَّج'), 'seeMore' => t('عرض المزيد'), 'noHead' => t('العنوان هيظهر هنا'),
          'noImg' => t('ضيف صورة'), 'noVideo' => t('ضيف فيديو'), 'like' => t('أعجبني'), 'comment' => t('تعليق'), 'share' => t('مشاركة'), 'variant' => t('نسخة %s من %s'), 'looksGood' => t('الإعلان شكله كامل'),
          'cutBody' => t('النص أطول من %s حرف، هيتقص ويظهر "عرض المزيد".'), 'cutHead' => t('العنوان أطول من %s حرف وممكن يتقص.'), 'noLink' => t('مفيش رابط للزرار.'), 'steps' => t('خطوات الحملة'), 'prev' => t('السابق'), 'nextV' => t('التالي')],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ad-builder.js?v=<?= asset_v('assets/ad-builder.js') ?>"></script>
    <script src="assets/ad-builder-launch.js?v=<?= asset_v('assets/ad-builder-launch.js') ?>"></script>
    <script src="assets/ad-builder-ai.js?v=<?= asset_v('assets/ad-builder-ai.js') ?>"></script>
    <link rel="stylesheet" href="assets/phone3d.css?v=<?= asset_v('assets/phone3d.css') ?>"><script src="assets/phone3d.js?v=<?= asset_v('assets/phone3d.js') ?>" data-root="ab-app"></script>
    <script src="assets/ad-builder-pro.js?v=<?= asset_v('assets/ad-builder-pro.js') ?>"></script>
    <script<?= csp_nz() ?>>window.DPICK = <?= json_encode(['now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'), 'tz' => ab_tz_label()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/date-pick.js?v=<?= asset_v('assets/date-pick.js') ?>"></script>
    <script src="assets/ad-builder-ui.js?v=<?= asset_v('assets/ad-builder-ui.js') ?>"></script>
    <script src="assets/ad-map.js?v=<?= asset_v('assets/ad-map.js') ?>"></script>
    <?php if (!empty($_GET['ai'])): ?><script<?= csp_nz() ?>>(function (n) { var t = setInterval(function () { var b = document.getElementById('ab-ai-build'); if (b) { clearInterval(t); b.click(); } else if (++n > 40) clearInterval(t); }, 150); })(0);</script><?php endif; ?>
    <?php
}, ['full' => true]);
