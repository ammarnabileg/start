<?php
/**
 * مركز المؤشرات: مؤشرات السوق محسوبة من بياناتنا نحن (جدول tenders + ترسيات gcc_awards المحرّرة).
 * قواعد الأمانة:
 *  - المنافسات لا تحمل قيمة تقديرية، فأي مبلغ في الصفحة مصدره عقد معلن فقط.
 *  - النمو يُحسب من منصة اعتماد وحدها، لأنها المصدر الوحيد الذي ينشر تاريخ الطرح بانتظام، ومن MI_SINCE فقط.
 *  - بقية المصادر لا تنشر تاريخ الطرح؛ نعدّ الجديد فيها من يوم رصدنا له ابتداءً من MI_SEEN_SINCE.
 */
const MI_SINCE = '2026-09-20';      // أول أسبوع كامل متصل من بيانات اعتماد
const MI_SEEN_SINCE = '2026-12-15'; // بداية الرصد المنتظم لبقية المصادر (ما قبله سحب أولي دفعة واحدة)
const MI_V = 6;                     // نسخة التصنيف: زيادتها تعيد البناء

function mi_sectors(): array
{
    return [
        'build' => [t('المقاولات والبنية التحتية'), 'building'], 'om' => [t('التشغيل والصيانة والنظافة'), 'gear'],
        'it' => [t('تقنية المعلومات والاتصالات'), 'layers'], 'health' => [t('الرعاية الصحية'), 'heart'],
        'energy' => [t('الطاقة والمياه'), 'zap'], 'oil' => [t('النفط والغاز'), 'fire'],
        'ind' => [t('المعدات وقطع الغيار'), 'plug'], 'trans' => [t('النقل والمركبات واللوجستيات'), 'route'],
        'sec' => [t('الأمن والسلامة'), 'lock'], 'edu' => [t('التعليم والتدريب'), 'bulb'],
        'cons' => [t('الاستشارات والخدمات المهنية'), 'users'], 'media' => [t('الإعلام والفعاليات والطباعة'), 'megaphone'],
        'food' => [t('الأغذية والزراعة والضيافة'), 'flask'], 'supply' => [t('التوريدات العامة والأثاث'), 'grid'],
        'other' => [t('غير مصنّف'), 'dots'],
    ];
}

/** قطاع المنافسة: من نشاطها الرسمي إن وُجد، وإلا من كلمات اسمها (عربي أو إنجليزي أو فرنسي) */
function mi_sector(string $name, string $act = '', string $agency = ''): string
{
    static $A = null, $N = null, $memo = [];
    if ($A === null) {
        // نشاطات اعتماد وتنافس وفرصة (بعد التوحيد)، الأخص أولًا
        $A = [
            'oil' => 'بترول|نفط|الغاز(?!.*مياه)|تعدين', 'health' => '(?<!ت)طبي|(?<!صرف ال)صحي(?!ه$)|صيدل|ادويه|صحه|نقاهه|مختبرات(?! الصناعيه)',
            'it' => 'تقنيه|اتصالات|حاسب|برمج|برامج|شبكات|انظمه وبرامج|اجهزه ذكيه|الاجهزه الذكيه',
            'energy' => 'امدادات الكهرباء|الطاقه|مياه|كهربايي(?!ه والصحيه)|الاجهزه الكهرباييه',
            'sec' => 'امن|امان|سلامه|حراسه|حريق|حمايه|مراقبه', 'trans' => 'نقل|سيارات|مركبات|وقود|موانئ|موانيء|موان|لوجست|تاجير السيارات|دراجات|سفر',
            'om' => 'تشغيل|صيانه|نظافه|غسيل|تدوير|نفايات|بيييه|البيييه|بيئ', 'build' => 'مقاول|انشاء|تشييد|مواد البناء|بنيه التحتيه|بنيه تحتيه|عقار|اراضي|هدم|تشطيب|مصاعد',
            'ind' => 'قطع الغيار|ادوات والالات|العدد|كيماوي|كيمياي|صناع|صنع|معدات|مستودعات|تعبيه',
            'cons' => 'استشار|ماليه|تامين|اداريه|قانون|ترجمه|توظيف|تقييم|جوده',
            'edu' => 'تعليم|تدريب', 'media' => 'نشر|طباعه|دعايه|اعلام|اعلان|معارض|موتمرات|فعاليات|تسويق|سياح|رياض',
            'food' => 'غذاي|مطاعم|تموين|ضيافه|زراع|مواشي|ايواء', 'supply' => 'اثاث|كماليات|ملابس|ملبوسات|منسوجات|مكتبي|قرطاس|اواني|هدايا|ورش|تاجير|تجاريه|خدمات',
        ];
        // أسماء المنافسات بلا نشاط: الأخص أولًا
        $N = [
            'cons' => ['consultan|consulting|advisory|feasibility|auditor|audit services|legal|terms of reference|individual contractor|recrut|recruitment|expert|supervision of|design (?:and|&) supervision|study|studies|survey|assessment|evaluation|insurance|translation|human resourc|staffing|manpower', 'استشار|دراسه|دراسات|اشراف|تدقيق|تامين طبي|توظيف|مراجعه حسابات'],
            'edu' => ['training|school (?:book|kit|curricul)|e-learning|scholarship|curriculum|workshop for|capacity build', 'تدريب|مناهج|تعليميه|دوره|دورات'],
            'health' => ['medical|physiother|medicine|surg|pharma|drug|vaccin|nurs|dent|periodon|catheter|reagent|elisa|endoscop|resuscitat|breathing|patient|clinic|implant|x-ray|ultrasound|syringe|laborator|lab |diagnos|hospital (?:bed|equipment|furniture)|ambulance|orthop|anesth|dialysis|tablets? \d|blood|antibod|steril|ventilator|health|nutrition', 'طبي|طبيه|ادويه|دواء|مستلزمات طب|جراح|اشعه|تحاليل|مختبر|صحي|علاج|اسنان|لقاح'],
            'it' => ['software|licen[sc]e|cyber|network|server|laptop|computer|macbook|ipad|tablet pc|tablets|printer|toner|ink |inks|data |database|cloud|digital|\bit\b|\bict\b|website|web ?portal|application|aws|\bsap\b|\berp\b|e-?services|telecom|fibre|fiber optic|wi-?fi|firewall|storage|\bai\b|artificial|programmer|platform|system support|radio|satellite|proxy|subscription|developer|outsourcing|space program|call cent', 'برنامج|برمج|حاسب|شبكه|شبكات|خوادم|رخص|سيبران|نظام الكتروني|منصه|تطبيق|بيانات|تقنيه|طابعات|احبار|اتصالات|رقمي'],
            'sec' => ['cctv|surveillance|camera|(?<!social )security|guard|fire ?fight|fire alarm|fire protect|fire suppress|weapon|ammunition|militar|defen[cs]e|safety|electronic lock|criminal|access control', 'كاميرات|مراقبه|امنيه|حراسه|حريق|سلامه|اطفاء|عسكري'],
            'oil' => ['\boil\b|\bgas\b|drill|wellhead|\bwells?\b|refiner|petrol|offshore|\brig\b|flowline|crude|\blng\b|(?<!water )(?<!seawater )(?<!transmission )pipeline|casing|tubing|flare|esp pump|downhole|chemical inject|gasplant', 'نفط|بترول|ابار|انابيب الغاز|حفر الابار|مصفاه'],
            'om' => ['maintenance|maintain|repair|cleaning|janitor|overhaul|refurbish|pest control|landscap|irrigation|waste|air[- ]?condition|\bac units?\b|chiller|hvac|facilit(?:y|ies) manag|operation of|operation and|servicing|upkeep|calibration|entretien', 'صيانه|تشغيل|نظافه|اصلاح|تكييف|مكافحه|تشجير|نفايات|مكيفات'],
            'energy' => ['transformer|substation|power|electri|generator|solar|photovolt|cable|switchgear|circuit breaker|water|sewage|sewer|wastewater|desalin|\bups\b|batter|lighting|energy|hydro|kv\b|kva|mva|\beau\b|(?:water|energy|electric|smart|prepaid) ?meter', 'كهرب|محولات|مولد|طاقه|شمسي|مياه|صرف صحي|تحليه|كابلات|اناره|عدادات|ابار مياه'],
            'build' => ['construct|building|renovat|road|bridge|civil work|infrastructure|rehabilit|demoli|tile|roof|concrete|asphalt|cement|excavat|paving|fence|fencing|painting|interior|fit-?out|shed|warehouse(?! stock)|villa|housing|mosque|tower|drainage|steel structure|works at|works for|works of|remaining works|aluminium|travaux|réhabilitation|construction|design and build|walkway|parking|playground|installation works|\bworks\b', 'انشاء|بناء|مباني|مبني|طرق|طريق|جسر|ترميم|تاهيل|مقاول|رصف|اسفلت|اعمال مدنيه|هدم|تشييد|خرسان|سور|مشروع تطوير'],
            'trans' => ['vehicle|\bcars?\b|truck|\bbus(?:es)?\b|transport|freight|shipping|pickup|aircraft|aviation|airport|marine|vessel|boat|\btug|logistic|tyre|tire|fuel|customs|courier|cargo|railway|mail service|forklift|crane|trailer|driver', 'مركبات|سيارات|سياره|نقل|شحن|حافلات|اطارات|وقود|طايرات|قوارب|رافعه|شاحن'],
            'food' => ['food|catering|cafeteria|canteen|meal|restaurant|agricultur|seeds?\b|fertili|fisher|fish|veterin|livestock|hospitality|hotel|poultry|palm|crop|vegetable|farm|animal|milk|tea and coffee|beverage', 'غذاي|تغذيه|اعاشه|ضيافه|زراع|بذور|اعلاف|اسماك|بيطري|وجبات|مقصف|نخيل|فندق'],
            'media' => ['print|event|exhibition|media|video|advert|marketing|conference|broadcast|publication|promot|branding|photograph|festival|campaign|forum|trophy|trophies|gifts?|sport|retreat|book fair|content|ceremony|grandstand|signage|design of|screens?', 'طباعه|فعالي|معرض|اعلام|اعلان|موتمر|مهرجان|تصوير|حمله|دعايه|هدايا|لوحات'],
            'ind' => ['spare|valve|pump|bearing|equipment|\btools?\b|machin|instrument|probe|elbow|pipe|fitting|gasket|filter|compressor|motor|seal|flange|bolt|\bnut\b|hose|sensor|actuator|control system|turbine|heat exchanger|welding|abrasive|chemical|lubric|grease|conveyor|cylinder|plate|rod|wire|steel|\bkit\b|assembly|\bea\b|part no|coupling|gauge|transmitter|boiler|resin|catalyst|roller', 'قطع غيار|معدات|مضخ|صمام|الات|ادوات|مواد كيم|عدد وادوات|ماكين|فلاتر'],
            'supply' => ['furniture|stationery|uniform|cloth|carpet|curtain|office|cushion|blanket|paper|bags?\b|shoes|footwear|household|toys|tent|supply|supplies|supplying|purchase|procurement|provision|material|lease|rent|general affairs|purchasing', 'اثاث|قرطاس|ملابس|زي |سجاد|ستاير|مكتبيه|توريد|شراء|تامين|تجهيز|استيجار|مواد'],
        ];
    }
    $k = $act . '|' . ($act === '' ? $name : ''); if (isset($memo[$k])) return $memo[$k];
    $act = trim($act); $r = '';
    if ($act !== '') {
        $n = tnd_norm($act);
        // حالات اسمها يخدع: الأدوات الكهربائية والصحية = مواد بناء، والبيئة تشغيل
        if (preg_match('/مواد البناء|عقار|بنيه التحتيه/u', $n)) $r = 'build';
        elseif (preg_match('/كيماوي|كيمياي/u', $n)) $r = 'ind';
        elseif (preg_match('/صيانه واصلاح (?:المركبات|الاجهزه)/u', $n)) $r = strpos($n, 'المركبات') !== false ? 'trans' : 'om';
        elseif (preg_match('/صنع (?:ال)?(اثاث|ملبوسات|منسوجات|ورق|منتجات الجلديه|خشب|منتجات الغذاييه|حواسيب|منتجات الحاسوبيه)/u', $n, $mk)) $r = ['منتجات الغذاييه' => 'food', 'حواسيب' => 'it', 'منتجات الحاسوبيه' => 'it'][$mk[1]] ?? 'supply';
        else foreach ($A as $s => $re) if (preg_match('/' . $re . '/u', $n)) { $r = $s; break; }
    }
    if ($r === '' || ($r === 'supply' && strpos((string)$act, 'الأخرى') !== false)) {
        $r0 = $r; $r = ''; $en = ' ' . mb_strtolower($name) . ' '; $ar = ' ' . tnd_norm($name) . ' ';
        $isAr = (bool)preg_match('/\p{Arabic}{3}/u', $name); $isEn = (bool)preg_match('/[a-z]{3}/i', $name);
        $goods = (bool)preg_match('/^\s*(?:supply|supplying|purchase|purchasing|procurement|provision) (?:of|and|&) (?!.*(?:consult|training service))/i', $en); // توريد سلعة ليس استشارة
        foreach ($N as $s => [$e, $a]) if (!($goods && $s === 'cons') && ($isEn && preg_match('/(?:^|[^a-z])(?:' . $e . ')/u', $en)) || ($isAr && preg_match('/ (?:[وبفلك]|ال|وال|بال|لل)?(?:' . $a . ')/u', $ar))) { $r = $s; break; }
        if ($r === 'supply' || $r === '') { // توريد عام: صاحب الجهة قد يحسمها (مستشفى حمد مثلًا)
            if (preg_match('/hospital|h\.?m\.?c\.?\b|hmc|medical corp|health|مستشف|صحه|الصحي/iu', $name . ' ' . $agency)) $r = 'health';
            elseif ($r === '') $r = $r0 !== '' ? $r0 : 'other';
        }
    }
    return $memo[$k] = $r;
}

/** قطاع الترسية من تصنيف المصدر */
function mi_award_sector(string $s): string
{
    $s = trim(explode('،', $s)[0]);
    $m = ['النفط والغاز' => 'oil', 'العقارات والسياحة' => 'build', 'البنية التحتية' => 'build', 'الطاقة والمياه' => 'energy', 'الطاقة المتجددة' => 'energy', 'النقل' => 'trans', 'التقنية' => 'it', 'الرعاية الصحية' => 'health', 'الصناعة' => 'ind'];
    return $m[$s] ?? 'other';
}

/** سعر الدولار مقابل الوحدة (ربط رسمي؛ الدينار الكويتي واليورو والفرنك تقريبية) */
function mi_rates(): array { return ['SAR' => 1 / 3.75, 'AED' => 1 / 3.6725, 'QAR' => 1 / 3.64, 'OMR' => 2.6008, 'BHD' => 2.6596, 'KWD' => 3.25, 'USD' => 1.0, 'EUR' => 1.16, 'CHF' => 1.24]; }

/**
 * قيمة العقد بالدولار من نص المصدر الحر. ترجع [usd, multi, est] أو null إذا لم تكن قيمة عقد (غير معلنة، استثمار، نطاق…).
 * multi = مجموع عدة عقود (لا يدخل في أكبر عقد ولا في الوسيط). est = تقدير صحفي أو سقف اتفاقية إطارية.
 */
function mi_value(?string $txt, string $co = ''): ?array
{
    $s = trim((string)$txt); if ($s === '') return null;
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']);
    if (preg_match('/لم يُ?علن|غير معلن|ليست? قيمة عقد|استثمار|تكلفة تقديرية|نطاق|تصنيف|الحجم التراكمي|تراكمي|مناقصة|شمال أفريقيا/u', $s)) return null;
    $cur = '(ريالا?ً?|ريالات|درهما?ً?|دراهم|دينارا?ً?|دنانير|دولارا?ً?|دولارات|يورو|فرنك)\s*(سعودي|إماراتي|قطري|عُ?ماني|بحريني|كويتي|أمريكي|سويسري)?';
    $unit = '(مليارات?|مليارا?ً?|ملياري|ملايين|مليونا?ً?|مليوني|ألفا?ً?|آلاف)';
    if (preg_match('/([\d][\d,]*(?:\.\d+)?)\s*' . $unit . '?\s*' . $cur . '/u', $s, $m)) { $n = (float)str_replace(',', '', $m[1]); $u = $m[2]; $c = $m[3]; $a = $m[4] ?? ''; }
    elseif (preg_match('/(?<![\p{L}\d])' . $unit . '\s*' . $cur . '/u', $s, $m)) { $u = $m[1]; $n = in_array($u, ['ملياري', 'مليوني'], true) ? 2.0 : 1.0; $c = $m[2]; $a = $m[3] ?? ''; }
    else return null;
    $mul = strpos($u, 'مليار') === 0 ? 1e9 : (preg_match('/^(مليون|ملايين)/u', $u) ? 1e6 : (preg_match('/^(ألف|آلاف)/u', $u) ? 1e3 : 1));
    $byAdj = ['سعودي' => 'SAR', 'إماراتي' => 'AED', 'قطري' => 'QAR', 'عماني' => 'OMR', 'عُماني' => 'OMR', 'بحريني' => 'BHD', 'كويتي' => 'KWD', 'أمريكي' => 'USD', 'سويسري' => 'CHF'];
    if (strpos($c, 'دولار') === 0) $k = 'USD'; elseif ($c === 'يورو') $k = 'EUR'; elseif ($c === 'فرنك') $k = 'CHF';
    elseif ($a !== '' && isset($byAdj[$a])) $k = $byAdj[$a];
    elseif (strpos($c, 'در') === 0) $k = 'AED'; elseif (strpos($c, 'د') === 0) $k = $co === 'BH' ? 'BHD' : 'KWD';
    else $k = ['QA' => 'QAR', 'OM' => 'OMR'][$co] ?? 'SAR';
    $usd = $n * $mul * mi_rates()[$k]; if ($usd < 10000) return null; // رقم ليس مبلغ عقد
    return [$usd, (bool)preg_match('/لمجموع|إجمالي|للعقدين|لعقدين|العقدين|عقود|عقدا?ً?ن|للحزم|حزم|لثلاث|الثلاث|الاتفاقيات|لاتفاقيتين|مجتمعة|معاً|لمشروعين|ثلاثة مشاريع/u', $s), (bool)preg_match('/تقدير|تقريبي|بحسب|قيمة المشروع|تكلفة المشروع|حد أعلى|حد أقصى|سقف|حتى /u', $s)];
}

/** اسم موحّد للجهات والشركات: نفس الجهة تُكتب بعدة صيغ */
function mi_org(string $s): array
{
    $s = strtr($s, ['ی' => 'ي', 'ک' => 'ك', 'ھ' => 'ه']); $s = trim(mb_scrub(html_entity_decode($s, ENT_QUOTES), 'UTF-8')); if ($s === '' || preg_match('/لم يُ?علن|^غير /u', $s)) return ['', ''];
    static $al = ['المعمر|إم آي إس|\bMIS\b' => 'المعمر لأنظمة المعلومات (MIS)', 'ا?أرامكو|الزيت العربية' => 'أرامكو السعودية', 'أشغال|هيئة الأشغال العامة' => 'هيئة الأشغال العامة (أشغال)', 'نفط الكويت' => 'شركة نفط الكويت', 'البترول الوطنية الكويتية' => 'شركة البترول الوطنية الكويتية', 'مؤسسة البترول الكويتية' => 'مؤسسة البترول الكويتية', 'سدايا|للبيانات والذكاء' => 'سدايا', 'كهرماء' => 'كهرماء', 'أدنوك للحفر' => 'أدنوك للحفر', 'أدنوك البرية' => 'أدنوك البرية',
        'نسما' => 'نسما وشركاهم', 'الحفر العربية' => 'الحفر العربية', 'الأشغال الميسرة' => 'الأشغال الميسرة', 'دار المعدات' => 'دار المعدات الطبية والعلمية', 'المجموعة المشتركة' => 'المجموعة المشتركة للمقاولات', 'إنشاءات الخصوصية' => 'إنشاءات الخصوصية', 'لارسن آند توبرو|إل آند تي' => 'لارسن آند توبرو', 'سينومي' => 'سينومي سنترز', 'نخيل' => 'نخيل', 'مِ?راس' => 'مِراس', 'الدرعية' => 'شركة الدرعية', 'تنمية نفط عُ?مان' => 'تنمية نفط عُمان', 'تكنيب' => 'تكنيب إنرجيز', '«?أنابيب»?\)|أنابيب السعودية|العربية للأنابيب' => 'الشركة العربية للأنابيب', 'أنابيب الشرق' => 'أنابيب الشرق المتكاملة', 'اليمامة للصناعات|اليمامة للحديد' => 'اليمامة للصناعات الحديدية', 'النقل والاتصالات وتقنية المعلومات.*عُ?مان' => 'وزارة النقل والاتصالات (عُمان)', 'الهيئة الملكية لمدينة الرياض' => 'الهيئة الملكية لمدينة الرياض', 'السعودية للطاقة|السعودية للكهرباء' => 'السعودية للطاقة'];
    foreach ($al as $re => $n) if (preg_match('/' . $re . '/u', $s)) return [tnd_key($n), $n];
    $d = preg_replace(['/^\d{6,}\s*(?=\p{L})|\s*[؛].*$/u', '/،\s*(التابعة|المطوّر|بحسب|إحدى|المشتري|عبر|قطر|بالتعاون|يضم|مع).*$/u', '/\s*[(（][^)）]*[)）]/u', '/\s*[–—].*$/u', '/[«»"“”]/u', '/\s+ذ\.م\.م\.?/u'], ['', '', '', '', '', ''], $s);
    $d = trim(preg_replace('/^[\s.،-]+|[\s.،-]+$/u', '', preg_replace('/\s+/u', ' ', $d))); if ($d === '') $d = $s;
    $k = tnd_key(preg_replace('/^(شركة|مجموعة|مؤسسة)\s+/u', '', $d));
    return [$k === '' ? tnd_key($s) : $k, mb_strimwidth($d, 0, 90, '…')];
}

/** اسم جامع إعلانات وليس جهة مشترية */
function mi_is_feed(string $src, string $ag): bool { return $ag === '' || (bool)preg_match('/^f_(ct|tc|bd|cs)_/', $src) || (bool)preg_match('/^(BidDetail|[A-Za-z]+Tenders?|Tender[A-Za-z]+)$/', $ag); }

function mi_db(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS mi_cache (k VARCHAR(80) PRIMARY KEY, v MEDIUMBLOB NOT NULL, at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function mi_cache_get(string $k, int $ttl)
{
    try { mi_db(); $s = db()->prepare('SELECT v, at FROM mi_cache WHERE k = ?'); $s->execute([$k]); $r = $s->fetch(); if (!$r || (int)$r['at'] < time() - $ttl) return null; $x = @gzuncompress($r['v']); return $x === false ? null : json_decode($x, true); } catch (Throwable $e) { return null; }
}
function mi_cache_put(string $k, $v): void
{
    try { mi_db(); db()->prepare('REPLACE INTO mi_cache (k, v, at) VALUES (?, ?, ?)')->execute([$k, gzcompress(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 6), time()]); } catch (Throwable $e) {}
}
/** بصمة البيانات: تتغير مع كل سحب جديد، فلا نعرض أرقامًا قديمة */
/**
 * سحب كل مصادر المنافسات والترسيات. يستدعيه المهمة اليومية (app/market_daily.php) وفتح الصفحة إذا فات موعدها.
 * لا علاقة له بالتشغيل الدوري العام للمنصة: لا ردود تلقائية ولا تنبيهات ولا نشر.
 */
function mi_refresh(): array
{
    $out = []; $last = strtotime((string)setting('tenders_etimad_at', '') . ' UTC') ?: 0;
    $step = function (string $k, callable $fn) use (&$out) { @set_time_limit(600); try { $r = $fn(); $out[] = $k . ': ' . (is_array($r) ? implode(' | ', array_map('strval', $r)) : (string)$r); } catch (Throwable $e) { $out[] = $k . ': error ' . mb_substr($e->getMessage(), 0, 160); } };
    // السحب المعتاد يغطي يومين. إذا انقطع أكثر من ذلك نسحب نافذة الشهر كاملة حتى لا يبقى فراغ
    $step('etimad', function () use ($last) {
        if (!tnd_etimad_on()) return 'off';
        if ($last >= time() - 2 * 86400) return tnd_etimad_tick();
        $r = tnd_etimad_backfill(4, 110); if ($r['rows'] > 0 && empty($r['error'])) tnd_pull_stamp('etimad');
        return 'backfill rows ' . $r['rows'] . ' new ' . $r['new'] . ($r['error'] ? ' error ' . $r['error'] : '');
    });
    $step('sources', 'tnd_sources_tick');
    if (function_exists('tndf_tick')) $step('feeds', function () { return tndf_tick(21600, 100); });
    return $out;
}

function mi_stamp(): string { return substr(md5(MI_V . '|' . setting('tenders_pulled_at', '') . '|' . setting('tenders_last_ingest', '') . '|' . setting('awards_pulled_at', '')), 0, 12); }

/** رقم اليوم (أيام منذ 1970) من توقيت */
function mi_day(int $ts): int { return (int)floor(strtotime(date('Y-m-d', $ts) . ' 00:00:00 UTC') / 86400); }
function mi_dstr(int $dn): string { return gmdate('Y-m-d', $dn * 86400); }

/** الصفوف المضغوطة لكل المنافسات والترسيات، مبنية مرة لكل دفعة بيانات */
function mi_rows(): array
{
    static $R = null; if ($R !== null) return $R;
    $st = mi_stamp(); $c = mi_cache_get('rows', 21600);
    if ($c && ($c['st'] ?? '') === $st) return $R = $c;
    $lock = false; try { $lock = (int)db()->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_mi'), " . ($c ? 0 : 20) . ")")->fetchColumn() === 1; } catch (Throwable $e) {}
    if (!$lock && $c) return $R = $c; // طلب آخر يبنيها الآن: اعرض السابقة
    if (!$c) { $c2 = mi_cache_get('rows', 21600); if ($c2 && ($c2['st'] ?? '') === $st) { if ($lock) try { db()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_mi'))"); } catch (Throwable $e) {} return $R = $c2; } }
    try {
        $ag = []; $agN = []; $rows = []; $seen = []; $src = []; $seenDay = mi_day(strtotime(MI_SEEN_SINCE)); $now = time(); $last = 0;
        $q = db()->query("SELECT id, src, country, name, agency, type, activity, booklet, published_at, deadline, first_seen, last_seen, region FROM tenders ORDER BY (src LIKE 'f\\_%') ASC, (src = 'gcc') ASC, id ASC");
        while ($t = $q->fetch(PDO::FETCH_ASSOC)) {
            $s = (string)$t['src']; $co = strtoupper((string)$t['country']); if ($co === '' || preg_match('/do not bid|\btest \d{3,}|^[\d\s-]*test\b\s*-/i', (string)$t['name'])) continue; // إعلانات تجريبية
            $sg = strpos($s, 'f_') === 0 ? 'feeds' : $s; if (!isset($src[$sg])) $src[$sg] = ['n' => 0, 'open' => 0, 'pub' => 0, 'co' => [], 'last' => ''];
            $dl = $t['deadline'] ? strtotime($t['deadline']) : 0; $open = $dl > $now;
            // نفس الإعلان في أكثر من مصدر: نعدّه مرة واحدة (المصدر الرسمي أولًا)
            $key = $co . '|' . mb_substr(tnd_key((string)$t['name']), 0, 90); $dup = isset($seen[$key]) && $seen[$key] !== $s; if (!isset($seen[$key])) $seen[$key] = $s;
            $src[$sg]['n']++; $src[$sg]['co'][$co] = 1; if ($open) $src[$sg]['open']++; if ($t['published_at']) $src[$sg]['pub']++; if ((string)$t['last_seen'] > $src[$sg]['last']) $src[$sg]['last'] = (string)$t['last_seen'];
            if ($dup) continue;
            $d = 0; if ($t['published_at']) $d = mi_day(strtotime($t['published_at'])); else { $f = mi_day(strtotime($t['first_seen'])); if ($f >= $seenDay) $d = $f; }
            if ($s === 'etimad' && $d > $last) $last = $d;
            $ai = -1; $a = trim((string)$t['agency']); if (!mi_is_feed($s, $a)) { [$k, $n] = mi_org($a); if ($k !== '') { if (!isset($ag[$k])) { $ag[$k] = count($agN); $agN[] = $n; } $ai = $ag[$k]; } }
            $ty = (string)$t['type']; $kind = strpos($ty, 'شراء مباشر') !== false ? 1 : ($ty === '' ? 0 : 2);
            $rows[] = [(int)$t['id'], $co, mi_sector((string)$t['name'], (string)$t['activity'], $a), $d, $dl, $ai, trim((string)$t['region']), $t['booklet'] !== null ? (float)$t['booklet'] : 0, $kind, $s === 'etimad' ? 1 : 0];
        }
        foreach ($src as &$x) $x['co'] = array_keys($x['co']); unset($x);
        $aw = []; $gn = 0;
        tnd_awards_ensure();
        foreach (db()->query("SELECT id, src, country, title, client, winner, sector, value_text, COALESCE(awarded_at, published_at) d, last_seen FROM gcc_awards WHERE hidden = 0 ORDER BY (src = 'gcc') DESC, id")->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if ($a['src'] !== 'gcc') { if ($a['src'] === 'gnews') $gn++; continue; } // الأخبار العامة مكررة وبلا تصنيف: خارج الحساب
            $co = strtoupper((string)$a['country']); $v = mi_value($a['value_text'], $co); $d = $a['d'] ? mi_day(strtotime($a['d'])) : 0;
            if ($v) foreach ($aw as $o) if ($o[1] === $co && $o[4] && abs($o[4] / $v[0] - 1) < .005 && abs($o[3] - $d) < 45) continue 2; // نفس العقد نُشر مرتين
            $c1 = mi_org((string)$a['client']); $w1 = mi_org((string)$a['winner']);
            $aw[] = [(int)$a['id'], $co, mi_award_sector((string)$a['sector']), $d, $v ? round($v[0]) : 0, $v && $v[1] ? 1 : 0, $v && $v[2] ? 1 : 0, $c1[0], $c1[1], $w1[0], $w1[1], (string)$a['title'], (string)$a['value_text']];
        }
        $R = ['st' => $st, 'at' => $now, 'last' => $last, 'rows' => $rows, 'ag' => $agN, 'aw' => $aw, 'src' => $src, 'gn' => $gn];
        mi_cache_put('rows', $R);
    } finally { if ($lock) try { db()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_mi'))"); } catch (Throwable $e) {} }
    return $R;
}

function mi_periods(): array { return ['7' => t('آخر 7 أيام'), '30' => t('آخر 30 يومًا'), '90' => t('آخر 90 يومًا'), 'q' => t('الربع الحالي'), 'all' => t('كل الفترة المرصودة')]; }

/** ينظّف مرشحات الصفحة من الرابط */
function mi_filters(array $in): array
{
    $co = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($in['co'] ?? ''))); $sec = preg_replace('/[^a-z]/', '', (string)($in['sec'] ?? '')); $per = (string)($in['per'] ?? '30');
    return ['co' => strlen($co) === 2 ? $co : '', 'sec' => isset(mi_sectors()[$sec]) ? $sec : '', 'per' => isset(mi_periods()[$per]) ? $per : '30', 'cur' => ($in['cur'] ?? '') === 'usd' ? 'usd' : 'sar'];
}

/** كل المؤشرات لمرشحات معينة */
function mi_data(array $f): array
{
    $R = mi_rows(); $now = time(); $co = $f['co']; $sec = $f['sec']; $today = mi_day($now);
    // الفترة تنتهي عند آخر يوم مكتمل، حتى لا يبدو اليوم الناقص هبوطًا
    $to = min($today - 1, $R['last'] ?: $today - 1); $since = (int)floor(strtotime(MI_SINCE . ' UTC') / 86400); $seenS = (int)floor(strtotime(MI_SEEN_SINCE . ' UTC') / 86400);
    if ($f['per'] === 'q') { $y = (int)gmdate('Y', $to * 86400); $m = (int)gmdate('n', $to * 86400); $from = (int)floor(gmmktime(0, 0, 0, intdiv($m - 1, 3) * 3 + 1, 1, $y) / 86400); }
    elseif ($f['per'] === 'all') $from = $since; else $from = $to - (int)$f['per'] + 1;
    $from = max($from, $since); $len = $to - $from + 1; $pTo = $from - 1; $pFrom = $from - $len; $cmp = $pFrom >= $since;
    $eti = $co === '' || $co === 'SA'; // قاعدة «الجديد»: اعتماد للسعودية ولكل الأسواق، والرصد اليومي لغيرها
    $newFrom = $eti ? $from : max($from, $seenS); $newOk = $eti || $from >= $seenS;

    $D = ['f' => $f, 'at' => $R['at'], 'from' => $from, 'to' => $to, 'pFrom' => $pFrom, 'pTo' => $pTo, 'cmp' => $cmp && $eti, 'len' => $len, 'eti' => $eti, 'newOk' => $newOk, 'newFrom' => $newFrom,
        'open' => 0, 'c3' => 0, 'c7' => 0, 'new' => 0, 'prev' => 0, 'days' => [], 'co' => [], 'sec' => [], 'buy' => [], 'rg' => [], 'dl' => array_fill(0, 5, 0), 'dir' => [0, 0], 'wd' => array_fill(0, 7, 0), 'lead' => null, 'bk' => [], 'src' => $R['src'], 'gn' => $R['gn'], 'total' => count($R['rows'])];
    foreach (array_keys(mi_sectors()) as $k) $D['sec'][$k] = ['open' => 0, 'new' => 0, 'cur' => 0, 'prev' => 0, 'val' => 0, 'vn' => 0, 'co' => []];
    $lead = []; $wkFrom = $to - 55; // آخر 8 أسابيع كاملة لنمط أيام الطرح
    foreach ($R['rows'] as [$id, $c, $s, $d, $dl, $ai, $rg, $bk, $kind, $e]) {
        $inC = $co === '' || $c === $co; $inS = $sec === '' || $s === $sec; if (!$inC && !$inS) continue;
        $open = $dl > $now; $left = $open ? ($dl - $now) / 86400 : 0; $base = $eti ? $e === 1 : $d > 0; $in = $d >= $newFrom && $d <= $to; $pre = $d >= $pFrom && $d <= $pTo;
        if ($inS) { // جدول الدول يتبع القطاع المختار لا الدولة
            if (!isset($D['co'][$c])) $D['co'][$c] = ['open' => 0, 'c7' => 0, 'new' => 0, 'val' => 0, 'vn' => 0];
            if ($open) { $D['co'][$c]['open']++; if ($left <= 7) $D['co'][$c]['c7']++; }
            if ($d >= $from && $d <= $to && ($c === 'SA' ? $e : 1)) $D['co'][$c]['new']++;
        }
        if (!$inC) continue;
        if ($open) { $D['sec'][$s]['open']++; $D['sec'][$s]['co'][$c] = ($D['sec'][$s]['co'][$c] ?? 0) + 1; }
        if ($base && $in) $D['sec'][$s]['new']++; if ($e && $d >= $from && $d <= $to) $D['sec'][$s]['cur']++; if ($e && $pre) $D['sec'][$s]['prev']++;
        if (!$inS) continue;
        if ($open) {
            $D['open']++; if ($left <= 7) $D['c7']++; if ($left <= 3) $D['c3']++; $D['dl'][$left <= 3 ? 0 : ($left <= 7 ? 1 : ($left <= 14 ? 2 : ($left <= 30 ? 3 : 4)))]++;
            if ($c === 'SA' && $rg !== '') $D['rg'][$rg] = ($D['rg'][$rg] ?? 0) + 1; if ($bk > 0) $D['bk'][$id] = $bk;
        }
        if ($ai >= 0 && ($open || $in)) { if (!isset($D['buy'][$ai])) $D['buy'][$ai] = ['n' => $R['ag'][$ai], 'co' => $c, 'open' => 0, 'new' => 0, 's' => []]; if ($open) { $D['buy'][$ai]['open']++; } if ($in) $D['buy'][$ai]['new']++; $D['buy'][$ai]['s'][$s] = ($D['buy'][$ai]['s'][$s] ?? 0) + 1; }
        if ($base && $in) { $D['new']++; $D['days'][$d] = ($D['days'][$d] ?? 0) + 1; if ($e && $kind) $D['dir'][$kind - 1]++; if ($e && $dl) { $x = $dl / 86400 - $d; if ($x > 0 && $x < 200) $lead[] = $x; } }
        if ($e && $pre) $D['prev']++;
        if ($e && $d >= $wkFrom && $d <= $to) $D['wd'][($d + 4) % 7]++;
    }
    if ($lead) { sort($lead); $D['lead'] = (int)round($lead[count($lead) >> 1]); }
    arsort($D['rg']); arsort($D['bk']); $D['bk'] = array_slice($D['bk'], 0, 14, true); uasort($D['co'], function ($a, $b) { return [$b['open'], $b['val']] <=> [$a['open'], $a['val']]; });
    uasort($D['buy'], function ($a, $b) { return [$b['open'], $b['new']] <=> [$a['open'], $a['new']]; }); $D['buyN'] = count(array_filter($D['buy'], function ($b) { return $b['open'] > 0; })); $D['buy'] = array_slice(array_values($D['buy']), 0, 10);

    // العقود المعلنة
    $D += ['val' => 0.0, 'vn' => 0, 'an' => 0, 'med' => null, 'max' => null, 'aw' => [], 'cl' => [], 'win' => [], 'vdays' => []]; $single = [];
    foreach ($R['aw'] as $a) {
        [$id, $c, $s, $d, $usd, $multi, $est, $ck, $cn, $wk, $wn, $title, $vt] = $a; if ($d < $from || $d > $today) continue;
        $inC = $co === '' || $c === $co; $inS = $sec === '' || $s === $sec;
        if ($inS && $usd) { if (!isset($D['co'][$c])) $D['co'][$c] = ['open' => 0, 'c7' => 0, 'new' => 0, 'val' => 0, 'vn' => 0]; $D['co'][$c]['val'] += $usd; $D['co'][$c]['vn']++; }
        if ($inC && $usd) { $D['sec'][$s]['val'] += $usd; $D['sec'][$s]['vn']++; }
        if (!$inC || !$inS) continue;
        $D['an']++; if ($usd) { $D['val'] += $usd; $D['vn']++; $D['vdays'][min($d, $to)] = ($D['vdays'][min($d, $to)] ?? 0) + $usd; if (!$multi) $single[] = $usd; }
        $row = ['id' => $id, 'co' => $c, 'sec' => $s, 'd' => $d, 'usd' => $usd, 'multi' => $multi, 'est' => $est, 'cl' => $cn, 'win' => $wn, 't' => $title, 'vt' => $vt]; $D['aw'][] = $row;
        if ($usd && !$multi && (!$D['max'] || $usd > $D['max']['usd'])) $D['max'] = $row;
        if ($ck !== '' && $usd) { $D['cl'][$ck] = $D['cl'][$ck] ?? ['n' => $cn, 'co' => $c, 'v' => 0, 'c' => 0]; $D['cl'][$ck]['v'] += $usd; $D['cl'][$ck]['c']++; }
        if ($wk !== '' && isset($D['win'][$wk]) && $usd > ($D['win'][$wk]['top'] ?? 0)) { $D['win'][$wk]['co'] = $c; $D['win'][$wk]['top'] = $usd; }
        if ($wk !== '') { $D['win'][$wk] = $D['win'][$wk] ?? ['n' => $wn, 'co' => $c, 'v' => 0, 'c' => 0, 'top' => $usd]; $D['win'][$wk]['v'] += $usd; $D['win'][$wk]['c']++; }
    }
    if (count($single) >= 3) { sort($single); $D['med'] = $single[count($single) >> 1]; }
    $by = function ($a, $b) { return [$b['v'], $b['c']] <=> [$a['v'], $a['c']]; }; uasort($D['cl'], $by); uasort($D['win'], $by); $D['cl'] = array_slice(array_values($D['cl']), 0, 8); $D['win'] = array_slice(array_values($D['win']), 0, 8);
    usort($D['aw'], function ($a, $b) { return $b['usd'] <=> $a['usd']; });

    // نمو القطاعات والزخم
    $best = null; $act = null;
    foreach ($D['sec'] as $k => &$s) {
        arsort($s['co']); $s['top'] = $s['co'] ? (string)array_key_first($s['co']) : ''; unset($s['co']);
        $s['g'] = $D['cmp'] && $s['prev'] >= 15 ? round(($s['cur'] / $s['prev'] - 1) * 100) : null; $s['m'] = $s['g'] === null ? '' : ($s['g'] >= 10 ? 'up' : ($s['g'] <= -10 ? 'down' : 'flat'));
        if ($k !== 'other') { if ($s['open'] && ($act === null || $s['open'] > $D['sec'][$act]['open'])) $act = $k; if ($s['g'] !== null && ($best === null || $s['g'] > $D['sec'][$best]['g'])) $best = $k; }
    } unset($s);
    $D['act'] = $act; $D['best'] = $best; $D['g'] = $D['cmp'] && $D['prev'] >= 15 ? round(($D['new'] / $D['prev'] - 1) * 100) : null;
    $D['secs'] = count(array_filter($D['sec'], function ($s, $k) { return $k !== 'other' && $s['open'] > 0; }, ARRAY_FILTER_USE_BOTH)); $D['cos'] = count(array_filter($D['co'], function ($c) { return $c['open'] > 0; }));

    // أعمدة الرسم: يومي حتى 31 يومًا، وأسبوعي (من الأحد) لما زاد
    $D['wk'] = $len > 31; $D['ser'] = []; $a0 = $newFrom; for ($d = $a0; $d <= $to; $d++) { $k = $D['wk'] ? $d - (($d + 4) % 7) : $d; if (!isset($D['ser'][$k])) $D['ser'][$k] = ['d' => max($k, $a0), 'e' => $d, 'n' => 0]; $D['ser'][$k]['e'] = $d; $D['ser'][$k]['n'] += $D['days'][$d] ?? 0; }
    $D['ser'] = array_values($D['ser']); $D['vser'] = []; for ($d = $from; $d <= $to; $d++) { $k = $D['wk'] ? $d - (($d + 4) % 7) : $d; if (!isset($D['vser'][$k])) $D['vser'][$k] = ['d' => max($k, $from), 'e' => $d, 'n' => 0]; $D['vser'][$k]['e'] = $d; $D['vser'][$k]['n'] += $D['vdays'][$d] ?? 0; } $D['vser'] = array_values($D['vser']);
    unset($D['days'], $D['vdays']);
    return $D;
}

/** منافسات مفتوحة تطابق كلمات الشركة (محفوظة ساعة) */
function mi_match(): array
{
    $cfg = tnd_cfg(); $k = 'm' . (int)ws('id') . '.' . substr(md5(json_encode([$cfg['words'], $cfg['not'], $cfg['min_days'], $cfg['co']]) . mi_stamp()), 0, 10);
    $c = mi_cache_get($k, 3600); if ($c !== null) return $c;
    $o = ['words' => count($cfg['words']), 'n' => 0, 'sec' => [], 'co' => [], 'ids' => []];
    if ($cfg['words']) foreach (tnd_list(false, 1000) as $t) { if (!$t['hits']) continue; $o['n']++; $s = mi_sector((string)$t['name'], (string)$t['activity'], (string)$t['agency']); $o['sec'][$s] = ($o['sec'][$s] ?? 0) + 1; $c1 = strtoupper((string)$t['country']); $o['co'][$c1] = ($o['co'][$c1] ?? 0) + 1; $o['ids'][] = [(int)$t['id'], $s, $c1]; }
    arsort($o['sec']); arsort($o['co']); try { db()->prepare("DELETE FROM mi_cache WHERE k LIKE ? AND k <> 'rows'")->execute(['m' . (int)ws('id') . '.%']); } catch (Throwable $e) {}
    mi_cache_put($k, $o); return $o;
}

/** صفوف منافسات بأرقامها، بنفس ترتيب الأرقام */
function mi_tenders(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return [];
    $by = []; foreach (db()->query('SELECT id, src, id_str, ref, name, agency, activity, booklet, deadline, country, region, url FROM tenders WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_ASSOC) as $r) $by[(int)$r['id']] = $r;
    return array_values(array_filter(array_map(function ($i) use ($by) { return $by[$i] ?? null; }, $ids)));
}

/** مبلغ مختصر بعملة العرض */
function mi_money(float $usd, string $cur = 'sar'): string
{
    $v = $cur === 'usd' ? $usd : $usd * 3.75; if ($v <= 0) return '—';
    [$n, $u] = $v >= 1e9 ? [$v / 1e9, 'b'] : ($v >= 1e6 ? [$v / 1e6, 'm'] : [$v / 1e3, 'k']); $n = $n >= 100 ? number_format($n) : rtrim(rtrim(number_format($n, $u === 'b' ? 2 : 1), '0'), '.');
    if (lang() === 'en') return ($cur === 'usd' ? '$' : 'SAR ') . $n . strtoupper($u);
    return $n . ' ' . ['b' => 'مليار', 'm' => 'مليون', 'k' => 'ألف'][$u] . ' ' . ($cur === 'usd' ? 'دولار' : 'ريال');
}
function mi_date(int $dn, bool $y = false): string
{
    $m = lang() === 'en' ? ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] : ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    return gmdate('j', $dn * 86400) . ' ' . $m[(int)gmdate('n', $dn * 86400) - 1] . ($y ? ' ' . gmdate('Y', $dn * 86400) : '');
}

/** عدد مع معدوده بصيغة العدد العربية الصحيحة ($gen للجر: قبل يومين) */
function mi_n(int $n, string $u, bool $gen = false): string
{
    if (lang() === 'en') { $w = ['day' => 'day', 'hour' => 'hour', 'min' => 'minute'][$u]; return number_format($n) . ' ' . $w . ($n === 1 ? '' : 's'); }
    [$one, $two, $pl, $acc] = ['day' => ['يوم واحد', 'يوم', 'أيام', 'يومًا'], 'hour' => ['ساعة واحدة', 'ساعت', 'ساعات', 'ساعة'], 'min' => ['دقيقة واحدة', 'دقيقت', 'دقائق', 'دقيقة']][$u];
    if ($n === 1) return $one; if ($n === 2) return $two . ($gen ? 'ين' : 'ان'); $m = $n % 100;
    return number_format($n) . ' ' . ($m >= 3 && $m <= 10 ? $pl : ($m > 10 ? $acc : explode(' ', $one)[0]));
}

/** جمل الملخص المكتوبة من الأرقام مباشرة (بلا ذكاء اصطناعي) */
function mi_insights(array $D): array
{
    $S = mi_sectors(); $o = []; $n = 'number_format';
    if ($D['g'] !== null) $o[] = [$D['g'] >= 0 ? 'trend_up' : 'trend_down', $D['g'] >= 0
        ? t('المنافسات الجديدة في اعتماد من %s إلى %s: %s، بزيادة %s عن الفترة المماثلة قبلها.', mi_date($D['from']), mi_date($D['to']), $n($D['new']), abs($D['g']) . '%')
        : t('المنافسات الجديدة في اعتماد من %s إلى %s: %s، بانخفاض %s عن الفترة المماثلة قبلها.', mi_date($D['from']), mi_date($D['to']), $n($D['new']), abs($D['g']) . '%')];
    elseif ($D['new'] && $D['newOk']) $o[] = ['file', t('المنافسات الجديدة التي رصدناها من %s إلى %s: %s.', mi_date($D['newFrom']), mi_date($D['to']), $n($D['new']))];
    if ($D['f']['sec'] === '' && $D['best'] !== null) { $g = $D['sec'][$D['best']]['g']; $o[] = ['fire', $g > 0 ? t('أسرع القطاعات نموًا: %s بزيادة %s.', $S[$D['best']][0], $g . '%') : t('أقل القطاعات تراجعًا: %s بنسبة %s.', $S[$D['best']][0], abs($g) . '%')]; }
    if ($D['open']) $o[] = ['timer', t('تُغلق خلال 7 أيام %s من المنافسات المفتوحة، وعددها %s.', $n($D['c7']), $n($D['open']))];
    if ($D['max']) $o[] = ['trophy', $D['max']['win'] === '' || (lang() === 'en' && preg_match('/\p{Arabic}/u', $D['max']['win'])) ? t('أكبر عقد منفرد معلن: %s في %s، قطاع %s.', mi_money($D['max']['usd'], $D['f']['cur']), tnd_country_name($D['max']['co'], false), $S[$D['max']['sec']][0]) : t('أكبر عقد منفرد معلن: %s، فازت به %s.', mi_money($D['max']['usd'], $D['f']['cur']), $D['max']['win'])];
    return $o;
}

/** التقارير الجاهزة: كل تقرير مرشحات ثابتة فوق نفس الحساب */
function mi_reports(): array
{
    $y = gmdate('Y'); $q = intdiv((int)gmdate('n') - 1, 3) + 1;
    return [
        'quarter' => [t('مؤشر المشتريات الخليجية: الربع %s من %s', lang() === 'en' ? $q : ['الأول', 'الثاني', 'الثالث', 'الرابع'][$q - 1], $y), t('الحجم والقيمة المعلنة، وترتيب القطاعات والجهات والدول.'), t('فصلي'), ['per' => 'q'], 'chart'],
        'health' => [t('اتجاهات مشتريات الرعاية الصحية'), t('أكثر الجهات الصحية طرحًا، والفرص المفتوحة، والعقود المعلنة.'), t('قطاعي'), ['sec' => 'health', 'per' => '90'], 'heart'],
        'build' => [t('آفاق المقاولات والبنية التحتية'), t('مسار المشاريع الكبرى، والطلب المفتوح، وتركّز قيمة العقود.'), t('قطاعي'), ['sec' => 'build', 'per' => '90'], 'building'],
        'it' => [t('الإنفاق الحكومي على التقنية والتحول الرقمي'), t('الحوسبة السحابية والأمن السيبراني والأنظمة والاتصالات.'), t('قطاعي'), ['sec' => 'it', 'per' => '90'], 'layers'],
        'energy' => [t('مشاريع الطاقة والمياه'), t('المحطات والشبكات والتحلية: المفتوح منها وما أُرسي.'), t('قطاعي'), ['sec' => 'energy', 'per' => '90'], 'zap'],
        'oil' => [t('عقود النفط والغاز'), t('أكبر المشترين والفائزين في الخليج.'), t('قطاعي'), ['sec' => 'oil', 'per' => '90'], 'fire'],
        'om' => [t('سوق التشغيل والصيانة'), t('الأكثر طرحًا في الجهات الحكومية، ومتى تُغلق منافساته.'), t('قطاعي'), ['sec' => 'om', 'per' => '90'], 'gear'],
        'sa' => [t('السوق السعودية: مناطق وجهات وقطاعات'), t('توزيع المنافسات على المناطق، ومتوسط المهلة، ونمط أيام الطرح.'), t('دولة'), ['co' => 'SA', 'per' => '30'], 'globe'],
    ];
}

/** ملخص نصي للمساعد (أداة MCP) من نفس أرقام الصفحة */
function mi_summary(array $in): array
{
    $D = mi_data(mi_filters($in + ['cur' => 'sar'])); $S = mi_sectors(); $C = function ($c) { return $c === '' ? '' : tnd_country_name($c, false); }; $v = function ($usd) { return round($usd * 3.75); };
    $r = ['period' => mi_dstr($D['from']) . ' → ' . mi_dstr($D['to']), 'open_tenders_now' => $D['open'], 'closing_within_3_days' => $D['c3'], 'closing_within_7_days' => $D['c7'],
        'new_tenders_in_period' => $D['newOk'] ? $D['new'] : null, 'growth_vs_previous_period_pct' => $D['g'], 'announced_contracts' => $D['an'], 'announced_value_sar' => $v($D['val']), 'contracts_with_value' => $D['vn'],
        'median_contract_sar' => $D['med'] ? $v($D['med']) : null, 'median_days_to_deadline_etimad' => $D['eti'] ? $D['lead'] : null,
        'largest_contract' => $D['max'] ? ['title' => $D['max']['t'], 'client' => $D['max']['cl'], 'winner' => $D['max']['win'], 'value_sar' => $v($D['max']['usd']), 'country' => $C($D['max']['co'])] : null,
        'insights' => array_column(mi_insights($D), 1), 'countries' => [], 'sectors' => [], 'top_tendering_agencies' => [], 'top_awarding_clients' => [], 'top_winners' => [], 'saudi_regions_open' => array_slice($D['rg'], 0, 13, true), 'largest_contracts' => []];
    foreach (array_slice($D['co'], 0, 12, true) as $k => $c) $r['countries'][] = ['country' => $C($k), 'open' => $c['open'], 'closing_7_days' => $c['c7'], 'contracts_value_sar' => $v($c['val'])];
    foreach ($D['sec'] as $k => $s) if ($s['open'] || $s['val']) $r['sectors'][] = ['sector' => $S[$k][0], 'key' => $k, 'open' => $s['open'], 'new' => $D['newOk'] ? $s['new'] : null, 'growth_pct' => $s['g'], 'contracts_value_sar' => $v($s['val'])];
    foreach (array_slice($D['buy'], 0, 10) as $b) $r['top_tendering_agencies'][] = ['agency' => $b['n'], 'country' => $C($b['co']), 'open' => $b['open'], 'new' => $b['new']];
    foreach (['cl' => 'top_awarding_clients', 'win' => 'top_winners'] as $k => $o) foreach (array_slice($D[$k], 0, 8) as $x) if ($x['v'] > 0) $r[$o][] = ['name' => $x['n'], 'country' => $C($x['co']), 'value_sar' => $v($x['v']), 'contracts' => $x['c']];
    foreach (array_slice($D['aw'], 0, 8) as $a) if ($a['usd'] > 0) $r['largest_contracts'][] = ['title' => $a['t'], 'client' => $a['cl'], 'winner' => $a['win'], 'value_sar' => $v($a['usd']), 'country' => $C($a['co']), 'date' => $a['d'] ? mi_dstr($a['d']) : ''];
    $r['notes'] = 'Values come only from announced contracts (tenders do not publish an estimated value). Growth is measured on Etimad only because other sources do not publish the release date. Page: ' . base_url() . '/' . url('market_index', array_filter(['co' => $D['f']['co'], 'sec' => $D['f']['sec']]));
    return $r;
}
