<?php
/**
 * مركز المؤشرات: مؤشرات السوق محسوبة من بياناتنا نحن (جدول tenders + ترسيات gcc_awards المحرّرة).
 * قواعد الأمانة:
 *  - المنافسات لا تحمل قيمة تقديرية، فأي مبلغ في الصفحة مصدره عقد معلن فقط.
 *  - الصورة العامة لكل الدول العربية معًا، ولا يتقدم فيها مصدر على غيره. ما يخص مصدرًا بعينه يظهر داخل صفحة دولته فقط.
 *  - كل مؤشر يظهر بحسب ما تدعمه بيانات النطاق المختار لا بحسب اسم الدولة: سوق تنشر مصادره تاريخ الطرح يُقاس بتاريخ الطرح،
 *    وسوق لا تنشره يُعدّ الجديد فيه من يوم رصدنا له ابتداءً من MI_SEEN_SINCE.
 *  - النمو مقارنة فترتين متماثلتين من المصادر نفسها فقط: بتاريخ الطرح من MI_SINCE، وبيوم الرصد من MI_REG_SINCE.
 */
const MI_SINCE = '2026-09-20';      // أول أسبوع كامل متصل من المنافسات المؤرخة بتاريخ طرحها
const MI_SEEN_SINCE = '2026-12-15'; // بداية الرصد المنتظم لبقية المصادر (ما قبله سحب أولي دفعة واحدة)
const MI_REG_SINCE = '2026-12-24';  // بداية السحب المنتظم كل ساعة: قبله كان السحب متقطعًا فلا تصح مقارنة فترتين
const MI_V = 22;                     // نسخة التصنيف: زيادتها تعيد البناء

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
        // أسماء المنافسات بلا نشاط: الأخص أولًا. تُضاف إليها في آخر القوائم كلمات لا تلتبس
        $N = [
            'cons' => ['consultan|consulting|advisory|feasibility|auditor|audit services|legal|terms of reference|individual contractor|recrut|recruitment|expert|supervision of|design (?:and|&) supervision|study|studies|survey|assessment|evaluation|insurance|translation|human resourc|staffing|manpower|quality control|quality assurance|strategy|roster|preparation of|business continuity|change management|audit technique|certification|inspection services|budget|public financial|helpdesk|contr[ôo]le|\bguide\b|implementation and consolidation|\blops\b|r&d', 'استشار|دراسه|دراسات|اشراف|تدقيق|تامين طبي|توظيف|مراجعه حسابات'],
            'edu' => ['training|school (?:book|kit|curricul)|e-learning|scholarship|curriculum|workshop for|capacity build|library|p[ée]dagogi|play kits?', 'تدريب|مناهج|تعليميه|دوره|دورات'],
            'health' => ['medical|physiother|medicine|surg|pharma|drug|vaccin|nurs|dent|periodon|catheter|reagent|elisa|endoscop|resuscitat|breathing|patient|clinic|implant|x-ray|ultrasound|syringe|laborator|lab |diagnos|hospital (?:bed|equipment|furniture)|ambulance|orthop|anesth|dialysis|tablets? \d|blood|antibod|steril|ventilator|health|nutrition|biopsy|needle|\biv\b admin|infusion|vascular|gowns?\b|face masks?|disinfect|electrotherap|autoclave|consumables|hygiene kit|chemo', 'طبي|طبيه|ادويه|دواء|مستلزمات طب|جراح|اشعه|تحاليل|مختبر|صحي|علاج|اسنان|لقاح'],
            'it' => ['software|licen[sc]e|cyber|network|server|laptop|computer|macbook|ipad|tablet pc|tablets|printer|toner|ink |inks|data |database|cloud|digital|\bit\b|\bict\b|website|web ?portal|application|aws|\bsap\b|\berp\b|e-?services|telecom|fibre|fiber optic|wi-?fi|firewall|storage|\bai\b|artificial|programmer|platform|system support|radio|satellite|proxy|subscription|developer|outsourcing|space program|call cent|manageengine|\bpam\b|privileged access|\bsoc\b|\bsiem\b|device as a service|\bdaas\b|cryptograph|\bvapt\b|disaster recovery|correspondence management|\becms\b|operating system|ip telephon|telephone|\bgps\b|entry portal|equipements? informati|logiciel', 'برنامج|برمج|حاسب|شبكه|شبكات|خوادم|رخص|سيبران|نظام الكتروني|منصه|تطبيق|بيانات|تقنيه|طابعات|احبار|اتصالات|رقمي'],
            'sec' => ['cctv|surveillance|camera|(?<!social )security|guard|fire ?fight|fire alarm|fire protect|fire suppress|weapon|ammunition|militar|defen[cs]e|safety|electronic lock|criminal|access control', 'كاميرات|مراقبه|امنيه|حراسه|حريق|سلامه|اطفاء|عسكري|باتريوت|دفاع جوي'],
            'oil' => ['\boil\b|\bgas\b|drill|wellhead|\bwells?\b|refiner|petrol|offshore|\brig\b|flowline|crude|\blng\b|(?<!water )(?<!seawater )(?<!transmission )pipeline|casing|tubing|flare|esp pump|downhole|chemical inject|gasplant', 'نفط|بترول|ابار|انابيب الغاز|حفر الابار|مصفاه'],
            'om' => ['maintenance|maintain|repair|cleaning|janitor|overhaul|refurbish|pest control|landscap|irrigation|waste|air[- ]?condition|\bac units?\b|chiller|hvac|facilit(?:y|ies) manag|operation of|operation and|servicing|upkeep|calibration|entretien|hygiene services|pest[- ]control|coating|refurbis|inspection of|integrity inspection|annual mainten|comprehensive annual|\bpm of|refilling|refill|removal|afforestation|upgradation|nettoyage', 'صيانه|تشغيل|نظافه|اصلاح|تكييف|مكافحه|تشجير|نفايات|مكيفات'],
            'energy' => ['transformer|substation|power|electri|generator|solar|photovolt|cable|switchgear|circuit breaker|water|sewage|sewer|wastewater|desalin|\bups\b|batter|lighting|energy|hydro|kv\b|kva|mva|\beau\b|(?:water|energy|electric|smart|prepaid) ?meter|street ?light|falaj|hydraulic infra|desal\b|\bpv\b|\bgt \d|decarboni|cooling solution', 'كهرب|محولات|مولد|طاقه|شمسي|مياه|صرف صحي|تحليه|كابلات|اناره|عدادات|ابار مياه'],
            'build' => ['construct|building|renovat|road|bridge|civil work|infrastructure|rehabilit|demoli|tile|roof|concrete|asphalt|cement|excavat|paving|fence|fencing|painting|interior|fit-?out|shed|warehouse(?! stock)|villa|housing|mosque|tower|drainage|steel structure|works at|works for|works of|remaining works|aluminium|travaux|réhabilitation|construction|design and build|walkway|parking|playground|installation works|\bworks\b|reconstruction|highway|debris|entrance|modifications (?:&|and) additions|island connection|canop|epc contractor|\btravail\b|b[âa]timent', 'انشاء|بناء|مباني|مبني|طرق|طريق|جسر|ترميم|تاهيل|مقاول|رصف|اسفلت|اعمال مدنيه|هدم|تشييد|خرسان|سور|مشروع تطوير|استكمال|انشايي|عقاري|سكني|مجتمع سكني|مجتمعها|فيلا|ابراج|تطوير عقار|وحده لوجستيه|لوجستيه في حي|انشايي|عقاري|سكني|فيلا|ابراج|لوجستيه|بحريه|فنادق'],
            'trans' => ['vehicle|\bcars?\b|truck|\bbus(?:es)?\b|transport|freight|shipping|pickup|aircraft|aviation|airport|marine|vessel|boat|\btug|logistic|tyre|tire|fuel|customs|courier|cargo|railway|mail service|forklift|crane|trailer|driver|v[ée]hicule|moving\b', 'مركبات|سيارات|سياره|نقل|شحن|حافلات|اطارات|وقود|طايرات|قوارب|رافعه|شاحن'],
            'food' => ['food|catering|cafeteria|canteen|meal|restaurant|agricultur|seeds?\b|fertili|fisher|fish|veterin|livestock|hospitality|hotel|poultry|palm|crop|vegetable|farm|animal|milk|tea and coffee|beverage', 'غذاي|تغذيه|اعاشه|ضيافه|زراع|بذور|اعلاف|اسماك|بيطري|وجبات|مقصف|نخيل|فندق'],
            'media' => ['print|event|exhibition|media|video|advert|marketing|conference|broadcast|publication|promot|branding|photograph|festival|campaign|forum|trophy|trophies|gifts?|sport|retreat|book fair|content|ceremony|grandstand|signage|design of|screens?|illustration|awareness|gathering|competition|creative agency|spectator|bowling|cultural|\bcup\b', 'طباعه|فعالي|معرض|اعلام|اعلان|موتمر|مهرجان|تصوير|حمله|دعايه|هدايا|لوحات|احتفالي|مسابق'],
            'ind' => ['spare|valve|pump|bearing|equipment|\btools?\b|machin|instrument|probe|elbow|pipe|fitting|gasket|filter|compressor|motor|seal|flange|bolt|\bnut\b|hose|sensor|actuator|control system|turbine|heat exchanger|welding|abrasive|chemical|lubric|grease|conveyor|cylinder|plate|rod|wire|steel|\bkit\b|assembly|\bea\b|part no|coupling|gauge|transmitter|boiler|resin|catalyst|roller|thermocoupl|relay|electrode|elctrd|hydraulic|manifold|flame|\bfans?\b|blade|tanks?\b|agitator|reactor|hook|\bbush|switch|desiccant|dryer|crankcase|capacitor|heater|carbon|demulsifier|pressuri[sz]ation|varnish|nitrogen|\bn2\b|fabricat|manufactur|float|guillotine|analy[sz]er|insulation|\bswl\b', 'قطع غيار|معدات|مضخ|صمام|الات|ادوات|مواد كيم|عدد وادوات|ماكين|فلاتر'],
            'supply' => ['furniture|stationery|uniform|cloth|carpet|curtain|office|cushion|blanket|paper|bags?\b|shoes|footwear|household|toys|tent|supply|supplies|supplying|purchase|procurement|provision|material|lease|rent|general affairs|purchasing|winter jacket|jacket|pedal bins?|\bsale\b|sale of|sale and|miscellaneous items|suppliers and service|logs\b|replenishment|bird net', 'اثاث|قرطاس|ملابس|زي |سجاد|ستاير|مكتبيه|توريد|شراء|تامين|تجهيز|استيجار|مواد|مزايده|استغلال موقع|بيع'],
        ];
    }
    $k = $act . '|' . ($act === '' || strpos($act, 'الأخرى') !== false ? $name . '|' . $agency : ''); if (isset($memo[$k])) return $memo[$k];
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
            elseif ($r === '' && $agency !== '' && preg_match('/electric|\bwater\b|كهرباء|كهرماء|تحليه|تحلية/iu', $agency)) $r = 'energy'; // طلب مقتضب من جهة كهرباء ومياه
            elseif ($r === '') $r = $r0 !== '' ? $r0 : 'other';
        }
    }
    return $memo[$k] = $r;
}

/** قطاع الترسية من تصنيف المصدر */
function mi_award_sector(string $s, string $title = '', string $client = ''): string
{
    $s = trim(explode('،', $s)[0]);
    $m = ['النفط والغاز' => 'oil', 'العقارات والسياحة' => 'build', 'البنية التحتية' => 'build', 'الطاقة والمياه' => 'energy', 'الطاقة المتجددة' => 'energy', 'النقل' => 'trans', 'التقنية' => 'it', 'الرعاية الصحية' => 'health', 'الصناعة' => 'ind'];
    return $m[$s] ?? mi_sector($title, '', $client);
}

/** سعر الدولار مقابل الوحدة. ربط رسمي لعملات الخليج والأردن، وبقية العملات تقريبية. عملة بلا سعر مستقر (اليمن والسودان وسوريا ولبنان) لا نحوّلها */
function mi_rates(): array
{
    return ['SAR' => 1 / 3.75, 'AED' => 1 / 3.6725, 'QAR' => 1 / 3.64, 'OMR' => 2.6008, 'BHD' => 2.6596, 'KWD' => 3.25, 'JOD' => 1.4104, 'USD' => 1.0, 'EUR' => 1.16, 'GBP' => 1.33, 'CHF' => 1.24,
        'EGP' => 0.021, 'MAD' => 0.108, 'TND' => 0.34, 'DZD' => 0.0077, 'LYD' => 0.18, 'IQD' => 0.00076];
}
/** عملة الدولة الرسمية */
function mi_country_cur(string $co): string
{
    return ['SA' => 'SAR', 'AE' => 'AED', 'QA' => 'QAR', 'OM' => 'OMR', 'BH' => 'BHD', 'KW' => 'KWD', 'JO' => 'JOD', 'EG' => 'EGP', 'MA' => 'MAD', 'TN' => 'TND', 'DZ' => 'DZD', 'LY' => 'LYD', 'IQ' => 'IQD', 'YE' => 'YER', 'SD' => 'SDG', 'SY' => 'SYP', 'LB' => 'LBP'][$co] ?? '';
}
/** المركز للأسواق العربية: ما سواها لا يدخل في أي رقم */
function mi_arab(string $co): bool { return mi_country_cur($co) !== '' || in_array($co, ['PS', 'DJ', 'MR', 'SO', 'KM'], true); }
/** رمز العملة من اسمها وصفتها، ثم من الدولة. ترجع '' إذا لم تُعرف العملة: لا نخمّن */
function mi_currency(string $c, string $adj, string $co): string
{
    $c = mb_strtolower($c); $adj = preg_replace('/^ال|[\x{064B}-\x{0652}]/u', '', mb_strtolower($adj));
    if (preg_match('/^(دولار|usd|dollar|us\$|\$)/u', $c)) return 'USD'; if (preg_match('/^(يورو|eur|€)/u', $c)) return 'EUR'; if (preg_match('/^(sterling|gbp|pound|£)/u', $c) && ($adj === '' || $adj === 'sterling')) return 'GBP';
    if (preg_match('/^(sar|aed|qar|omr|bhd|kwd|jod|egp|mad|tnd|dzd|lyd|iqd|chf)$/', $c)) return strtoupper($c); if ($c === 'ro' || $c === 'r.o.') return 'OMR'; if ($c === 'sr') return 'SAR'; if ($c === 'dh' || $c === 'dhs') return $co === 'MA' ? 'MAD' : 'AED'; if ($c === 'bd') return 'BHD'; if ($c === 'kd') return 'KWD'; if ($c === 'qr') return 'QAR';
    $by = ['ريال' => ['سعودي' => 'SAR', 'قطري' => 'QAR', 'عماني' => 'OMR', 'يمني' => 'YER'], 'درهم' => ['إماراتي' => 'AED', 'اماراتي' => 'AED', 'مغربي' => 'MAD'], 'دينار' => ['كويتي' => 'KWD', 'بحريني' => 'BHD', 'أردني' => 'JOD', 'اردني' => 'JOD', 'عراقي' => 'IQD', 'تونسي' => 'TND', 'جزائري' => 'DZD', 'ليبي' => 'LYD'], 'جنيه' => ['مصري' => 'EGP', 'سوداني' => 'SDG', 'إسترليني' => 'GBP', 'استرليني' => 'GBP'], 'ليرة' => [], 'فرنك' => ['سويسري' => 'CHF']];
    $own = ['ريال' => ['SAR', 'QAR', 'OMR', 'YER'], 'درهم' => ['AED', 'MAD'], 'دينار' => ['KWD', 'BHD', 'JOD', 'IQD', 'TND', 'DZD', 'LYD'], 'جنيه' => ['EGP', 'SDG'], 'ليرة' => ['SYP', 'LBP'], 'فرنك' => []];
    $k = preg_match('/^(?:ريال|riyal|rial)/u', $c) ? 'ريال' : (preg_match('/^(?:در|dirham)/u', $c) ? 'درهم' : (preg_match('/^(?:دين|دنان|dinar)/u', $c) ? 'دينار' : (preg_match('/^(?:جني|pound)/u', $c) ? 'جنيه' : (preg_match('/^لير/u', $c) ? 'ليرة' : (preg_match('/^فرنك/u', $c) ? 'فرنك' : '')))));
    if ($k === '') return ''; if ($adj !== '') return $by[$k][$adj] ?? '';
    $own1 = mi_country_cur($co); return in_array($own1, $own[$k], true) ? $own1 : '';
}

/**
 * قيمة العقد بالدولار من نص المصدر الحر. ترجع [usd, multi, est, cond] أو null إذا لم تكن قيمة عقد (غير معلنة، استثمار، نطاق، عملة مجهولة…).
 * multi = مجموع عدة عقود. est = تقدير صحفي أو سقف اتفاقية إطارية. cond = ترسية مشروطة. الثلاثة لا تدخل في أكبر عقد ولا في الوسيط.
 */
function mi_value(?string $txt, string $co = '', string $title = ''): ?array
{
    $s = trim((string)$txt); if ($s === '') return null;
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',', 'ًا' => 'اً']); $s = preg_replace('/[\x{064C}-\x{0650}\x{0652}\x{0640}]/u', '', $s);
    if (preg_match('/لم يعل[نّ]|غير معلن|ليست? قيمة عقد|استثمار|تكلفة تقديرية|نطاق|تصنيف|الحجم التراكمي|تراكمي|مناقصة|شمال أفريقيا/u', $s)) return null;
    $adjs = '(?:\s*(سعودي|إماراتي|اماراتي|قطري|عماني|بحريني|كويتي|أمريكي|سويسري|أردني|اردني|عراقي|تونسي|جزائري|ليبي|مغربي|مصري|سوداني|إسترليني|استرليني|يمني|سوري|لبناني)[ةاً]*)?';
    $cur = '(ريالا?ً?|ريالات|درهما?ً?|دراهم|دينارا?ً?|دنانير|دولارا?ً?|دولارات|يورو|فرنكا?ً?|جنيها?ً?|جنيهات|ليرة|ليرات)' . $adjs;
    $unit = '(مليارات|ملياري|مليارا?ً?|ملايين|مليوني|مليونا?ً?|آلاف|ألفي|ألفا?ً?)'; $n = 0.0; $u = ''; $c = ''; $a = '';
    $num = function (string $x) { return preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $x) || strpos($x, ',') === false ? (float)str_replace(',', '', $x) : (float)str_replace(',', '.', $x); };
    if (preg_match('/([\d][\d,]*(?:\.\d+)?)\s*(?:' . $unit . '(?!\p{L}))?\s*' . $cur . '/u', $s, $m)) { $n = $num(rtrim($m[1], ',')); $u = $m[2]; $c = $m[3]; $a = $m[4] ?? ''; }
    elseif (preg_match('/(?<![\p{L}\d])' . $unit . '\s*' . $cur . '/u', $s, $m)) { $u = $m[1]; $n = in_array($u, ['ملياري', 'مليارا', 'مليوني', 'مليونا', 'ألفي', 'ألفا'], true) ? 2.0 : 1.0; $c = $m[2]; $a = $m[3] ?? ''; } // «مليارا ريال» مثنى، و«مليارًا» بالتنوين مفرد
    else {
        $eu = '(billion|million|thousand|bn|mn|m|b|k)'; $ec = '(sar|aed|qar|omr|bhd|kwd|jod|egp|mad|tnd|dzd|lyd|iqd|usd|eur|gbp|chf|us\$|\$|€|£|riyals?|rials?|dirhams?|dinars?|dollars?|euros?|pounds?|ro|sr|dhs?|bd|kd|qr)'; $adjE = '(?:(saudi|emirati|uae|qatari|omani|bahraini|kuwaiti|us|jordanian|iraqi|tunisian|algerian|libyan|moroccan|egyptian|yemeni)\s+)?';
        if (preg_match('/([\d][\d,]*(?:\.\d+)?)\s*' . $eu . '?\s*' . $adjE . $ec . '(?![a-z])/iu', $s, $m)) { $n = $num(rtrim($m[1], ',')); $u = $m[2]; $a = $m[3]; $c = $m[4]; }
        elseif (preg_match('/(?<![a-z])' . $ec . '\s*([\d][\d,]*(?:\.\d+)?)\s*' . $eu . '?(?![a-z])/iu', $s, $m)) { $c = $m[1]; $n = $num(rtrim($m[2], ',')); $u = $m[3] ?? ''; }
        else return null;
        $a = ['saudi' => 'سعودي', 'emirati' => 'إماراتي', 'uae' => 'إماراتي', 'qatari' => 'قطري', 'omani' => 'عماني', 'bahraini' => 'بحريني', 'kuwaiti' => 'كويتي', 'jordanian' => 'أردني', 'iraqi' => 'عراقي', 'tunisian' => 'تونسي', 'algerian' => 'جزائري', 'libyan' => 'ليبي', 'moroccan' => 'مغربي', 'egyptian' => 'مصري', 'yemeni' => 'يمني'][strtolower($a)] ?? '';
    }
    $ul = mb_strtolower($u); $mul = preg_match('/^(مليار|b)/u', $ul) ? 1e9 : (preg_match('/^(مليون|ملايين|m)/u', $ul) ? 1e6 : (preg_match('/^(ألف|آلاف|thou|k)/u', $ul) ? 1e3 : 1));
    $rate = mi_rates()[mi_currency($c, $a, $co)] ?? 0; if (!$rate) return null;
    $usd = $n * $mul * $rate; if ($usd < 10000) return null; // رقم ليس مبلغ عقد
    $x = $s . ' ' . $title;
    return [$usd,
        (bool)preg_match('/لمجموع|إجمالي|العقدين|لعقدين|عقدا?ً?ن|حزم|لثلاث|الثلاث|الاتفاقيات|لاتفاقيتين|مجتمعة|معا/u', $s) || (bool)preg_match('/(?<!\p{L})(?:[وبفل]?ال|[وبفل])?(?:عقود(?:ا|ًا)?|عقدين|عقدان|مشاريع|مشروعين|مناقصات|اتفاقيات)(?!\p{L})|\b(?:contracts|projects|tenders|deals)\b/iu', $x),
        (bool)preg_match('/تقدير|تقريبي|قيمة المشروع|تكلفة المشروع|حد أعلى|حد أقصى|سقف|حتى |إطاري|تصل قيمت|up to|estimated|framework/iu', $x), (bool)preg_match('/مشروط|conditional/iu', $x)];
}

/** اسم موحّد للجهات والشركات: نفس الجهة تُكتب بعدة صيغ */
function mi_org(string $s, string $co = '', bool $award = false): array
{
    $s = strtr($s, ['ی' => 'ي', 'ک' => 'ك', 'ھ' => 'ه']); $s = trim(mb_scrub(html_entity_decode($s, ENT_QUOTES), 'UTF-8')); if ($s === '' || preg_match('/لم يُ?علن|^غير /u', $s)) return ['', ''];
    // مجلس المناقصات والحكومة ككل ليسا جهة مشترية: يرسيان عقود غيرهما
    if ($award && preg_match('/^(?:ال)?(?:مجلس|إدارة|لجنة|هيئة|جهاز|الجهاز|اللجنة|الأمانة العامة لمجلس)\s?(?:ال)?(?:مركزي(?:ة)?\s)?(?:ل|ال)?مناقصات|^(?:ال)?حكومة|^سلطنة|^(?:عُ?مان|Oman|قطر|الكويت|البحرين|السعودية|الإمارات)$|Tender Board|^Government/u', $s)) return ['', ''];
    if ($co === 'QA' && preg_match('/هيئة الأشغال العامة|^«?أشغال|Public Works Authority|Ashghal/iu', $s)) return ['qa ashghal', 'هيئة الأشغال العامة (أشغال)'];
    static $al = ['المعمر|[إا]م [آأا]ي [إا]س|إم إيه إس|\bMIS\b' => 'المعمر لأنظمة المعلومات (MIS)', 'ا?أرامكو|الزيت العربية|(?i:saudi aramco|^aramco\b)' => 'أرامكو السعودية', 'نفط الكويت|(?i:kuwait oil company)' => 'شركة نفط الكويت', 'البترول الوطنية الكويتية' => 'شركة البترول الوطنية الكويتية', 'مؤسسة البترول الكويتية' => 'مؤسسة البترول الكويتية', 'سدايا|للبيانات والذكاء' => 'سدايا', 'كهرماء' => 'كهرماء', 'أدنوك للحفر|(?i:adnoc drilling)' => 'أدنوك للحفر', 'أدنوك البرية|(?i:adnoc onshore)' => 'أدنوك البرية', '(?i:adnoc offshore)|أدنوك البحرية' => 'أدنوك البحرية', '(?i:adnoc gas)|أدنوك للغاز' => 'أدنوك للغاز',
        '(?i:\bexpo (?:city|2020)\b)|مدينة إكسبو' => 'مدينة إكسبو دبي', '(?i:\bNESR\b|national energy services reunited)|نيسر' => 'نيسر (NESR)', '(?i:al[ -]?khorayef)|الخري?ّ?ف' => 'الخريف', '(?i:\bKCPC\b|kuwait company for process plant)|الكويت لبناء المعامل|كي سي بي سي' => 'شركة الكويت لبناء المعامل (KCPC)',
        'نسما' => 'نسما وشركاهم', 'الحفر العربية' => 'الحفر العربية', 'الأشغال الميسرة' => 'الأشغال الميسرة', 'دار المعدات' => 'دار المعدات الطبية والعلمية', 'المجموعة المشتركة|(?i:combined group)' => 'المجموعة المشتركة للمقاولات', 'إنشاءات الخصوصية' => 'إنشاءات الخصوصية', 'لارسن آند توبرو|إل آند تي|(?i:larsen (?:&|and) toubro)|\bL&T\b' => 'لارسن آند توبرو', 'سينومي' => 'سينومي سنترز', 'نخيل' => 'نخيل', '(?<!\p{L})مي?ِ?راس(?!\p{L})|(?i:\bmeraas\b)' => 'مِراس', 'الدرعية' => 'شركة الدرعية', 'تنمية نفط عُ?مان' => 'تنمية نفط عُمان', 'تكنيب|(?i:technip)' => 'تكنيب إنرجيز', '«?أنابيب»?\)|أنابيب السعودية|العربية للأنابيب' => 'الشركة العربية للأنابيب', 'أنابيب الشرق' => 'أنابيب الشرق المتكاملة', 'اليمامة للصناعات|اليمامة للحديد' => 'اليمامة للصناعات الحديدية', 'النقل والاتصالات وتقنية المعلومات.*عُ?مان' => 'وزارة النقل والاتصالات (عُمان)', 'الهيئة الملكية لمدينة الرياض' => 'الهيئة الملكية لمدينة الرياض', 'السعودية للطاقة|السعودية للكهرباء' => 'السعودية للطاقة'];
    // الوزارات والهيئات تتشابه أسماؤها بين الدول: المفتاح يحمل الدولة
    $gov = $co !== '' && preg_match('/وزارة|هيئة|أمانة|بلدية|جامعة|مستشفى|مجلس|ديوان|بنك|Ministry|Authority|Municipality|Universit|Hospital|Council|Department|Agency/iu', $s) ? strtolower($co) . ' ' : '';
    $s = preg_replace(['/^(?:ال)?(?:تحالف|ائتلاف|اتحاد)\s+(?:بقيادة|تقوده|يقوده|يضم|مرتبط ب|تشارك فيه|من)\s*/u', '/^(?:وحدة|شركة)\s+تابعة\s+ل(?=\p{L})/u'], ['تحالف ', ''], $s);
    foreach ($al as $re => $n) if (preg_match('/' . $re . '/u', $s)) return [$gov . tnd_key($n), $n];
    $d = preg_replace(['/^\d{6,}\s*(?=\p{L})|\s*[؛].*$/u', '/،\s*(التابعة|المطوّر|بحسب|إحدى|المشتري|عبر|قطر|بالتعاون|يضم|مع).*$/u', '/\s*[(（][^)）]*[)）]/u', '/\s*[–—].*$/u', '/[«»"“”]/u', '/\s+ذ\.م\.م\.?/u', '/(?<=\p{L})\s+(?:و?يضم|بالتعاون|بالشراكة)\s.*$/u'], ['', '', '', '', '', '', ''], $s);
    $d = trim(preg_replace('/^[\s.،-]+|[\s.،-]+$/u', '', preg_replace('/\s+/u', ' ', $d))); if ($d === '') $d = $s;
    $k = tnd_key(preg_replace('/^(شركة|مجموعة|مؤسسة)\s+/u', '', $d));
    return [$gov . ($k === '' ? tnd_key($s) : $k), mb_strimwidth($d, 0, 90, '…')];
}

/** كلمات تميّز العقد: بلا كلمات الأخبار المتكررة ولا الأرقام */
function mi_tokens(string $s): array
{
    static $stop = null; if ($stop === null) $stop = array_flip(explode(' ', 'تعلن اعلن اعلان ترسيه ترسي تفوز فوز يفوز فازت مشروع مشاريع مشروعين عقد عقدا عقود عقدين قيمه مليون ملايين مليار مليارات ريال ريالات دولار دولارا درهم دينار سعوديه سعودي امارات اماراتي اماراتيه قطر قطري كويت كويتي عمان عماني بحرين مصر رياض دبي جده شركه مجموعه مع من الى على في عن بعد قبل خلال عام لمده سنوات سنه اشهر توقع توقيع يوقع تمنح يمنح منح تحصل تحصد تسند جديد جديده اكبر اول ثاني ثالث رئيسي رئيسيه تنفيذ انشاء لتنفيذ اعمال ضمن بحسب امريكي نحو تقارب تتجاوز لم تعلن معلن خاص تابع تابعه يضم بقياده تحالف خدمات توريد لتوريد تفاصيل قدرها اجمالي اجماليه مجال قطاع هذا هذه التي الذي the and for with from contract contracts award awards awarded wins win signs sign saudi million billion sar aed usd riyal dirham worth project projects group company main its over new gulf uae qatar oman kuwait bahrain dubai riyadh value combined exceeding services مشروط مشروطه خطاب مرحله منطقه عبر غير متعدد'));
    $s = preg_replace(['/المعمر|[إا]م [آأا]ي [إا]س|إم إيه إس|\bMIS\b/u', '/[إا]يرث/u', '/\bAl[ -]?Moammar\b/iu', '/\bBin ?ladin\b/iu', '/\bDammam\b/iu', '/\bAramco\b/iu', '/\bRoyal Development\b|الملكية للتطوير/iu'], ['معمرميس', 'إرث', 'معمرميس', 'لادن', 'دمام', 'أرامكو', 'رويال تطوير'], $s); // أسماء تُكتب بعدة صيغ
    $o = []; foreach (explode(' ', tnd_key($s)) as $w) { $w = preg_replace('/^(?:[وبفك]|لل)(?=\p{Arabic}{4})/u', '', $w); $w = preg_replace('/^ال(?=\p{L}{3})/u', '', $w); if (mb_strlen($w) < 3 || preg_match('/\d/', $w) || isset($stop[$w])) continue; $o[$w] = 1; }
    return $o;
}
/** بصمة الخبر للمقارنة: كلمات الجهة والفائز والموضوع، والمبلغ المذكور، والمرحلة أو الحزمة */
function mi_deal_sig(array $x): array
{
    $ti = (string)($x['ti'] ?? ''); $w = mi_tokens((string)($x['wn'] ?? '')); $c = mi_tokens((string)($x['cn'] ?? '')); $t = $ti !== '' ? mi_tokens($ti) : (array)($x['tk'] ?? []); $ph = [];
    if (preg_match_all('/(المرحلة|الحزمة|حزمة|المنطقة|phase|package)\s+(?:رقم\s+)?([\p{L}\d]+)/iu', $ti, $m, PREG_SET_ORDER)) foreach ($m as $y) if (preg_match('/^(?:ال)?(?:أول|اول|ثاني|ثالث|رابع|خامس|سادس|سابع|ثامن|تاسع|عاشر)|^\d|^[A-Z]\d*$/iu', $y[2])) $ph[preg_replace('/^ال/u', '', mb_strtolower($y[1]))] = tnd_key($y[2]);
    $w = mi_name_core($w); $c = mi_name_core($c);
    $u = (float)$x['usd']; if (!$u && $ti !== '' && ($v = mi_value($ti, (string)$x['co'], $ti))) $u = (float)$v[0];
    return ['w' => $w, 'c' => $c, 't' => $t, 'u' => $u, 'ph' => $ph, 'd' => $x['d'], 'co' => $x['co'], 'ar' => (bool)preg_match('/\p{Arabic}/u', $ti), 'al' => (bool)preg_match('/تحالف|ائتلاف|اتحاد|consortium/iu', $ti . ' ' . ($x['wn'] ?? '')), 'agg' => !empty($x['agg']), 'one' => !empty($x['one'])];
}
/** اسم الجهة أو الشركة بلا الكلمات العامة التي تتكرر بين شركات مختلفة */
function mi_name_core(array $n): array
{
    static $g = null; if ($g === null) $g = array_flip(explode(' ', 'عربيه عربي سعوديه سعودي وطنيه دوليه عالميه قطريه كويتيه عمانيه عمان كويت اماراتيه بحرينيه متحده عامه هيئه وزاره موسسه امانه محافظه بلديه حكوميه جهات مقاولات مقاولون هندسه هندسيه استشارات تجاره تجاريه خدمات لخدمات صناعه صناعات صناعيه تقنيه لتقنيه تطوير ادارات اداره لاداره مرافق صيانه تشغيل نظافه مياه طاقه كهرباء نفط غاز نقل لنقل انشاءات عامه قابضه محدوده وشركاه وشركاهم اولاده مشترك مشتركه المشروع الشرق الاوسط اوسط شرق العامه limited ltd llc co company arabia arabian national international general contracting engineering trading energy petroleum holding construction real estate industries'));
    $k = array_diff_key($n, $g); return $k ?: $n;
}
/** مبلغ غير مستدير (أكثر من رقمين معنويين) بالدولار وبعملة الدولة: تطابقه بين خبرين ليس مصادفة */
function mi_odd_amount(float $u, string $co): bool
{
    if ($u <= 0) return false;
    foreach ([1, ['SA' => 3.75, 'AE' => 3.6725, 'QA' => 3.64, 'OM' => .3845, 'BH' => .376, 'KW' => .307][$co] ?? 1] as $k) { $m = $u * $k; $p = 10 ** (floor(log10($m)) - 1); if (abs($m / $p - round($m / $p)) * $p < .0015 * $m) return false; }
    return true;
}
/** هيكل الاسم بلا حروف العلة، موحّدًا بين العربية والإنجليزية: «الخريف» وAlkhorayef كلاهما krf */
function mi_skel(string $w): string
{
    static $m = ['ب' => 'b', 'ت' => 't', 'ث' => 't', 'ج' => 'g', 'ح' => 'h', 'خ' => 'k', 'د' => 'd', 'ذ' => 'd', 'ر' => 'r', 'ز' => 's', 'س' => 's', 'ش' => 's', 'ص' => 's', 'ض' => 'd', 'ط' => 't', 'ظ' => 'd', 'غ' => 'g', 'ف' => 'f', 'ق' => 'k', 'ك' => 'k', 'ل' => 'l', 'م' => 'm', 'ن' => 'n', 'ه' => 'h', 'ة' => ''];
    $w = mb_strtolower($w); if (preg_match('/\p{Arabic}/u', $w)) $w = strtr($w, $m);
    else $w = strtr(preg_replace('/^al(?=[a-z]{4})/', '', $w), ['kh' => 'k', 'gh' => 'g', 'sh' => 's', 'ch' => 's', 'th' => 't', 'dh' => 'd', 'ph' => 'f', 'c' => 'k', 'q' => 'k', 'z' => 's', 'j' => 'g', 'v' => 'f', 'p' => 'b', 'x' => 'ks']);
    return (string)preg_replace(['/[^bdfghklmnrst]/', '/(.)\\1+/'], ['', '$1'], $w);
}
/** اسم بالعربية واسم بالإنجليزية لهما الهيكل نفسه */
function mi_skel_hit(array $a, array $b): bool
{
    $f = fn(array $n) => array_filter(array_map(fn($w) => mi_skel((string)$w), array_keys($n)), fn($x) => strlen($x) >= 3); return (bool)array_intersect($f($a), $f($b));
}
/** الخبر نفسه بالعربية والإنجليزية: كلمات الموضوع لا تتطابق أبدًا، فالدليل هو المبلغ واسم أحد الطرفين والأيام القريبة */
function mi_same_xlang(array $a, array $b): bool
{
    if ($a['ar'] === $b['ar'] || !$a['u'] || !$b['u'] || abs($a['u'] / $b['u'] - 1) >= .012 || abs($a['d'] - $b['d']) > 14) return false;
    return mi_name_hit($a['w'], $b['w'] + $b['t']) || mi_name_hit($b['w'], $a['t']) || mi_name_hit($a['c'], $b['c']) || mi_skel_hit($a['w'], $b['w'] + $b['t']) || mi_skel_hit($b['w'], $a['t']) || mi_skel_hit($a['c'], $b['c']);
}
/** خبران عن تحالف واحد بمبلغ ضخم غير مستدير: تختلف أسماء الأطراف، ويبقى المبلغ */
function mi_same_big(array $a, array $b): bool
{
    return $a['u'] >= 5e8 && $b['u'] && abs($a['u'] / $b['u'] - 1) < .003 && abs($a['d'] - $b['d']) <= 7 && mi_odd_amount($a['u'], $a['co']) && ($a['al'] || $b['al'] || $a['ar'] !== $b['ar'] || array_intersect_key($a['t'], $b['t']));
}
/** اسمان مشتركان في كلمة، مع التسامح في حرف واحد (برينسا وبراينسا) */
function mi_name_hit(array $a, array $b): bool
{
    if (array_intersect_key($a, $b)) return true;
    foreach ($a as $x => $_) foreach ($b as $y => $_2) { $x = (string)$x; $y = (string)$y; $l = min(mb_strlen($x), mb_strlen($y)); if ($l >= 5 && abs(mb_strlen($x) - mb_strlen($y)) <= 1 && mb_substr($x, 0, 2) === mb_substr($y, 0, 2)) { similar_text($x, $y, $pc); if ($pc >= 88) return true; } }
    return false;
}
/** اسمان معروفان بالحروف نفسها ولا يجمعهما شيء: جهتان مختلفتان. الاسم العربي والإنجليزي لا يُقارنان */
function mi_name_clash(array $a, array $b, array $other): bool
{
    if (!$a || !$b) return false; $ar = function (array $n) { return (bool)preg_match('/\p{Arabic}/u', implode(' ', array_keys($n))); };
    return $ar($a) === $ar($b) && !mi_name_hit($a, $b) && !mi_name_hit($a, $other) && !mi_name_hit($b, $other);
}
/** هل الخبران عن عقدين مختلفين حتمًا؟ */
function mi_deal_conflict(array $a, array $b): bool
{
    if ($a['co'] !== $b['co'] || $a['agg'] !== $b['agg'] || ($a['one'] && $b['one'])) return true; // مصدر ينشر كل ترسية مرة واحدة: خبران منه عقدان
    if ($a['u'] && $b['u'] && abs($a['u'] / $b['u'] - 1) >= .03) return true;
    foreach ($a['ph'] as $k => $v) if (isset($b['ph'][$k]) && $b['ph'][$k] !== $v) return true;
    if (mi_same_big($a, $b)) return false; // مبلغ ضخم غير مستدير: أسماء أطراف التحالف تختلف بين الأخبار
    // المصدر قد يكتب المُرسي في خانة الفائز، لذلك نقارن الفائز بجهة الخبر الآخر أيضًا
    return !($a['al'] && $b['al']) && mi_name_clash($a['w'], $b['w'], array_intersect_key($a['w'] + $a['c'], $b['w'] + $b['c']));
}
/** هل الخبران عن العقد نفسه؟ المبلغ والجهة لا يكفيان: لا بد من موضوع مشترك أو خبرين في الأيام نفسها */
function mi_same_deal(array $a, array $b): bool
{
    $days = abs($a['d'] - $b['d']); if ($days > ($a['u'] && $b['u'] ? 45 : 14) || mi_deal_conflict($a, $b)) return false;
    $n = $a['w'] + $a['c'] + $b['w'] + $b['c']; $all = array_intersect_key($a['t'], $b['t']); $sc = count(array_diff_key($all, $n)); // كلمات الموضوع دون أسماء الأطراف
    $win = ($a['w'] && $b['w'] && mi_name_hit($a['w'], $b['w'])) || mi_name_hit($a['w'], $b['t']) || mi_name_hit($b['w'], $a['t']);
    $cl = ($a['c'] && $b['c'] && mi_name_hit($a['c'], $b['c'])) || mi_name_hit($a['c'], $b['t']) || mi_name_hit($b['c'], $a['t']);
    $cc = mi_name_clash($a['c'], $b['c'], []); // جهتان معلومتان لا يجمعهما اسم
    if (mi_same_big($a, $b) || mi_same_xlang($a, $b)) return true;
    if ($cc && !($win && $sc >= 1 && $a['u'] && $b['u'])) return false;
    // الطرفان معلومان في الخبرين، وكل خبر يذكر موضوعًا باللغة نفسها بلا كلمة مشتركة: عقدان مختلفان. الخبر المختصر أو المكتوب بلغة أخرى لا يُحكم عليه بهذا
    if (!$sc && $a['w'] && $a['c'] && $b['w'] && $b['c'] && $a['ar'] === $b['ar'] && count(array_diff_key($a['t'], $n)) >= 2 && count(array_diff_key($b['t'], $n)) >= 2) return false;
    if ($a['u'] && $b['u']) {
        $r = abs($a['u'] / $b['u'] - 1); $min = $r < .012 ? 1 : 2;
        if ($win && $cl) return $sc >= $min || $days <= 3; if ($win || $cl) return $sc >= $min || ($days <= 3 && count($all) >= 2);
        return $r < .012 && $days <= 7 && $sc >= 2;
    }
    return ($win && $cl && $sc >= 1) || (($win || $cl) && $sc >= 2) || (count($all) >= 3 && count($all) >= .6 * min(count($a['t']), count($b['t'])));
}

/** دمج الأخبار المكررة. كل خبر يُقارن بالأخبار الأصلية في المجموعة لا بكلماتها المتراكمة: يكفي أن يطابق واحدًا منها، بشرط ألا يناقض أيًّا منها */
function mi_merge_deals(array $aw): array
{
    $gs = []; foreach ($aw as $x) $gs[] = ['x' => $x + ['ids' => [(int)$x['id']]], 'm' => [mi_deal_sig($x)]];
    $fit = function (array $a, array $b): bool { $ok = false; foreach ($a as $p) foreach ($b as $q) { if (mi_deal_conflict($p, $q)) return false; $ok = $ok || mi_same_deal($p, $q); } return $ok; };
    do {
        $ch = false; $out = [];
        foreach ($gs as $g) {
            foreach ($out as &$o) if ($fit($o['m'], $g['m'])) {
                $x = $g['x']; $y = &$o['x']; $y['ids'] = array_merge($y['ids'], $x['ids']); if (!$y['usd'] && $x['usd']) foreach (['usd', 'multi', 'est', 'vt', 'id', 'ti'] as $k) $y[$k] = $x[$k]; // العنوان من الخبر الذي ذكر القيمة
                foreach ([['ck', 'cn'], ['wk', 'wn']] as [$k, $n]) if ($y[$k] === '' && $x[$k] !== '') { $y[$k] = $x[$k]; $y[$n] = $x[$n]; }
                $y['cond'] |= $x['cond']; $y['multi'] |= $x['multi']; if ($y['sec'] === 'other') $y['sec'] = $x['sec']; unset($y); $o['m'] = array_merge($o['m'], $g['m']); $ch = true; unset($o); continue 2;
            }
            unset($o); $out[] = $g;
        }
        $gs = $out;
    } while ($ch);
    return array_column($gs, 'x');
}

/** اسم جامع إعلانات وليس جهة مشترية */
function mi_is_feed(string $src, string $ag): bool { return $ag === '' || (bool)preg_match('/^f_(ct|tc|bd|cs)_/', $src) || (bool)preg_match('/^(BidDetail|[A-Za-z]+Tenders?|Tender[A-Za-z]+)$/', $ag); }

function mi_db(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    if (setting('mi_cache_t', '') === '1') return; // الجدول موجود: لا أمر إنشاء مع كل فتح للصفحة
    db()->exec("CREATE TABLE IF NOT EXISTS mi_cache (k VARCHAR(80) PRIMARY KEY, v MEDIUMBLOB NOT NULL, at INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"); save_setting('mi_cache_t', '1');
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
    $step('index', function () { return 'rows ' . count(mi_rows(true)['rows']); }); // المؤشرات تُبنى هنا، لا مع أول زائر
    return $out;
}

function mi_stamp(): string { return substr(md5(MI_V . '|' . setting('tenders_pulled_at', '') . '|' . setting('tenders_last_ingest', '') . '|' . setting('awards_pulled_at', '')), 0, 12); }

/** بصمة الأرقام المعروضة فعلًا الآن، لا التي ما زالت تُبنى */
function mi_shown(): string { return (string)(mi_cache_get('rows_st', 30 * 86400)['st'] ?? ''); }
/** الدول التي لها منافسة مفتوحة أو عقد معلن: لقائمة الأسواق */
function mi_cos(): array
{
    $R = mi_rows(); $now = time(); $n = []; foreach ($R['rows'] as $r) if ($r[4] > $now) $n[$r[1]] = ($n[$r[1]] ?? 0) + 1; foreach ($R['aw'] as $a) if ($a[4] && $a[1] !== '') $n[$a[1]] = $n[$a[1]] ?? 0; arsort($n); return array_keys($n);
}
/** رقم اليوم (أيام منذ 1970) من توقيت */
function mi_day(int $ts): int { return (int)floor(strtotime(date('Y-m-d', $ts) . ' 00:00:00 UTC') / 86400); }
function mi_dstr(int $dn): string { return gmdate('Y-m-d', $dn * 86400); }

/** الصفوف المضغوطة لكل المنافسات والترسيات، مبنية مرة لكل دفعة بيانات */
function mi_rows(bool $force = false): array
{
    static $R = null; if ($R !== null && !$force) return $R;
    $st = mi_stamp(); $c = mi_cache_get('rows', 3 * 86400); $fresh = $c && ($c['st'] ?? '') === $st && (int)($c['at'] ?? 0) > time() - 21600;
    if ($fresh) return $R = $c;
    // بيانات أحدث وصلت: نعرض السابقة فورًا، ونبني الجديدة بعد إرسال الصفحة، فلا ينتظر أول زائر
    if ($c && !$force && PHP_SAPI !== 'cli') { static $later = false; if (!$later) { $later = true; register_shutdown_function(function () { response_finish(); @set_time_limit(120); try { mi_rows(true); } catch (Throwable $e) {} }); } return $R = $c; }
    $lock = false; try { $lock = (int)db()->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_mi'), " . ($c ? 0 : 20) . ")")->fetchColumn() === 1; } catch (Throwable $e) {}
    if (!$lock && $c) return $R = $c; // طلب آخر يبنيها الآن: اعرض السابقة
    if (!$c) { $c2 = mi_cache_get('rows', 3 * 86400); if ($c2 && ($c2['st'] ?? '') === $st) { if ($lock) try { db()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_mi'))"); } catch (Throwable $e) {} return $R = $c2; } }
    try {
        $offic = []; if (function_exists('tndf_list')) foreach (tndf_list() as $fk => $ff) if (($ff['type'] ?? '') === 'table' && empty($ff['cut'])) $offic[$fk] = 1; // البوابات الرسمية تظهر باسمها، وبقية المصادر العامة مجمّعة
        $MG = tnd_merge(); $ag = []; $agN = []; $rows = []; $src = []; $cs = []; $seenDay = mi_day(strtotime(MI_SEEN_SINCE)); $now = time(); $today = mi_day($now); $last = 0;
        $q = db()->query("SELECT id, src, country, name, agency, type, activity, booklet, published_at, deadline, first_seen, last_seen, region FROM tenders ORDER BY (src LIKE 'f\\_%') ASC, (src = 'gcc') ASC, id ASC");
        while ($t = $q->fetch(PDO::FETCH_ASSOC)) {
            $s = (string)$t['src']; $co = strtoupper((string)$t['country']); if (!mi_arab($co) || preg_match('/do not bid|\btest \d{3,}|^[\d\s-]*test\b\s*-/i', (string)$t['name'])) continue; // إعلانات تجريبية
            $sg = isset($offic[$s]) ? $s : (strpos($s, 'f_') === 0 ? 'feeds' : $s); if (!isset($src[$sg])) $src[$sg] = ['n' => 0, 'open' => 0, 'pub' => 0, 'co' => [], 'last' => ''];
            if (!isset($cs[$co][$sg])) $cs[$co][$sg] = ['n' => 0, 'open' => 0, 'pub' => 0, 'last' => ''];
            if (!$t['deadline'] && isset($MG['dl'][$t['id']])) $t['deadline'] = $MG['dl'][$t['id']]; $dl = $t['deadline'] ? strtotime($t['deadline']) : 0; $open = $dl > $now;
            // نفس الإعلان في أكثر من مصدر: نعدّه مرة واحدة (المصدر الرسمي أولًا)
            $dup = isset($MG['to'][$t['id']]);
            $src[$sg]['n']++; $src[$sg]['co'][$co] = 1; if ($open) $src[$sg]['open']++; if ($t['published_at']) $src[$sg]['pub']++; if ((string)$t['last_seen'] > $src[$sg]['last']) $src[$sg]['last'] = (string)$t['last_seen'];
            $cs[$co][$sg]['n']++; if ($open) $cs[$co][$sg]['open']++; if ($t['published_at']) $cs[$co][$sg]['pub']++; if ((string)$t['last_seen'] > $cs[$co][$sg]['last']) $cs[$co][$sg]['last'] = (string)$t['last_seen'];
            if ($dup) continue;
            // تاريخ المنافسة: تاريخ طرحها المعلن إن وُجد، وإلا يوم رصدنا لها بعد بداية الرصد
            $p = $t['published_at'] ? 1 : 0; $d = 0; if ($p) $d = mi_day(strtotime($t['published_at'])); else { $f = mi_day(strtotime($t['first_seen'])); if ($f >= $seenDay) $d = $f; }
            if ($d > $last && $d <= $today) $last = $d;
            $ai = -1; $a = trim((string)$t['agency']); if (!mi_is_feed($s, $a)) { [$k, $n] = mi_org($a, $co); if ($k !== '') { if (!isset($ag[$k])) { $ag[$k] = count($agN); $agN[] = $n; } $ai = $ag[$k]; } }
            $ty = (string)$t['type']; $kind = strpos($ty, 'شراء مباشر') !== false ? 1 : ($ty === '' ? 0 : 2);
            $rows[] = [(int)$t['id'], $co, mi_sector((string)$t['name'], (string)$t['activity'], $a), $d, $dl, $ai, trim((string)$t['region']), $t['booklet'] !== null ? (float)$t['booklet'] : 0, $kind, $p];
        }
        foreach ($src as &$x) $x['co'] = array_keys($x['co']); unset($x);
        $aw = []; $off = []; $gn = 0;
        tnd_awards_ensure();
        foreach (db()->query("SELECT id, src, country, title, client, winner, sector, value_text, COALESCE(awarded_at, published_at) d, last_seen FROM gcc_awards WHERE hidden = 0 ORDER BY (src = 'gcc') DESC, id")->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $co = strtoupper((string)$a['country']); if ($co !== '' && !mi_arab($co)) continue; $d = $a['d'] ? mi_day(strtotime($a['d'])) : 0; $c1 = mi_org((string)$a['client'], $co, true); $w1 = mi_org((string)$a['winner'], $co, true);
            if ($a['src'] !== 'gcc' && $a['src'] !== 'gnews') { // ترسية رسمية من بوابة حكومية: مشتريات صغيرة في أغلبها، تُعرض داخل دولتها منفصلة ولا تدخل قيمة العقود المعلنة
                if ($co === '') continue; $n = (float)str_replace(',', '', (string)preg_replace('/[^\d.,]/u', '', strtr((string)$a['value_text'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ','])));
                $off[$co][] = [(int)$a['id'], $d, round($n * (mi_rates()[mi_country_cur($co)] ?? 0), 2), $c1[0], $c1[1], $w1[0], $w1[1], mi_sector((string)$a['title'], (string)$a['sector'], (string)$a['client'])];
                continue;
            }
            $news = $a['src'] === 'gnews'; if ($news) $gn++;
            // خبر يجمع عقود سوق أو سنة كاملة ليس عقدًا واحدًا: يبقى في العدّ بلا قيمة
            $ti = (string)$a['title'];
            $agg = taws_agg($ti); $v = $agg ? null : mi_value($a['value_text'], $co, $ti);
            $cl = (string)$a['client']; $wi = (string)$a['winner'];
            $x = ['id' => (int)$a['id'], 'one' => $a['src'] === 'gcc', 'agg' => $agg, 'co' => $co, 'sec' => $news ? mi_sector($ti, '', $cl) : mi_award_sector((string)$a['sector'], $ti, $cl), 'd' => $d, 'usd' => $v ? round($v[0]) : 0, 'multi' => $v && $v[1] ? 1 : 0, 'est' => $v && $v[2] ? 1 : 0, 'cond' => $v ? (int)$v[3] : (int)preg_match('/مشروط|conditional/iu', $ti), 'ck' => $c1[0], 'cn' => $c1[1], 'wk' => $w1[0], 'wn' => $w1[1], 'ti' => $ti, 'vt' => (string)$a['value_text'], 'tk' => mi_tokens($ti . ' ' . $cl . ' ' . $wi . ' ' . $w1[1] . ' ' . $c1[1]), 'wt' => $w1[0] === '' ? [] : mi_tokens($wi . ' ' . $w1[1])];
            $aw[] = $x;
        }
        $aw = mi_merge_deals($aw); $dup = []; foreach ($aw as $o) foreach ($o['ids'] as $i) if ($i !== (int)$o['id']) $dup[$i] = (int)$o['id'];
        $aw = array_map(function ($o) { return [$o['id'], $o['co'], $o['sec'], $o['d'], $o['usd'], $o['multi'], $o['est'], $o['ck'], $o['cn'], $o['wk'], $o['wn'], $o['ti'], $o['vt'], $o['cond']]; }, $aw);
        $R = ['st' => $st, 'at' => $now, 'last' => $last, 'rows' => $rows, 'ag' => $agN, 'aw' => $aw, 'off' => $off, 'src' => $src, 'cs' => $cs, 'gn' => $gn];
        mi_cache_put('aw_dup', ['d' => (object)$dup]); mi_cache_put('rows', $R); mi_cache_put('rows_st', ['st' => $st]);
    } finally { if ($lock) try { db()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_mi'))"); } catch (Throwable $e) {} }
    return $R;
}

/** أخبار الصفقة الواحدة: [رقم الخبر المكرر => رقم الخبر الأصلي]، بالدمج نفسه الذي يعدّ به مركز المؤشرات */
function mi_award_dup(): array
{
    static $D = null; if ($D !== null && PHP_SAPI !== 'cli') return $D;
    $c = mi_cache_get('aw_dup', 30 * 86400); if ($c === null) { mi_rows(true); $c = mi_cache_get('aw_dup', 86400); }
    return $D = array_map('intval', (array)($c['d'] ?? []));
}

/** الوسيط: متوسط القيمتين الوسطيين إذا كان العدد زوجيًا */
function mi_median(array $a): float { sort($a); $n = count($a); return $n ? ($n % 2 ? (float)$a[$n >> 1] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2) : 0.0; }

function mi_periods(): array { return ['7' => t('آخر 7 أيام'), '30' => t('آخر 30 يومًا'), '90' => t('آخر 90 يومًا'), 'q' => t('الربع الحالي'), 'all' => t('كل الفترة المرصودة'), 'c' => t('فترة أخرى…')]; }

/** عملات العرض: [الاسم، الاسم القصير بالعربية، مضاعف الدولار]. كلها مربوطة رسميًّا بالدولار ما عدا الكويتي */
function mi_curs(): array
{
    $r = mi_rates(); $o = []; foreach (['sar' => [t('ريال سعودي'), 'ريال'], 'usd' => [t('دولار أمريكي'), 'دولار'], 'aed' => [t('درهم إماراتي'), 'درهم'], 'qar' => [t('ريال قطري'), 'ريال قطري'], 'omr' => [t('ريال عُماني'), 'ريال عُماني'], 'bhd' => [t('دينار بحريني'), 'دينار بحريني'], 'kwd' => [t('دينار كويتي'), 'دينار كويتي']] as $k => $x) $o[$k] = [$x[0], $x[1], 1 / $r[strtoupper($k)]];
    return $o;
}
/** اسم عملة الدولة كما تُكتب بعد المبلغ */
function mi_cur_label(string $co): string
{
    return ['SA' => t('ريال'), 'AE' => t('درهم إماراتي'), 'QA' => t('ريال قطري'), 'OM' => t('ريال عُماني'), 'BH' => t('دينار بحريني'), 'KW' => t('دينار كويتي'), 'JO' => t('دينار أردني'), 'EG' => t('جنيه مصري'), 'MA' => t('درهم مغربي'), 'TN' => t('دينار تونسي'), 'DZ' => t('دينار جزائري'), 'LY' => t('دينار ليبي'), 'IQ' => t('دينار عراقي'), 'YE' => t('ريال يمني'), 'SD' => t('جنيه سوداني'), 'SY' => t('ليرة سورية'), 'LB' => t('ليرة لبنانية')][$co] ?? '';
}
/** أسماء عربية لجهات تنشر اسمها بالإنجليزية فقط */
function mi_org_ar_map(): array { return ['dubai electricity and water authority' => 'هيئة كهرباء ومياه دبي', 'saudi irrigation organization' => 'المؤسسة العامة للري', 'national agency for persons with disabilities' => 'الوكالة الوطنية للأشخاص ذوي الإعاقة', 'ministry of municipalities and h' => 'وزارة البلديات والإسكان', 'al-ahsa development authority' => 'هيئة تطوير الأحساء', 'samra electric power' => 'شركة السمرا لتوليد الكهرباء', 'irbid district electricity' => 'شركة كهرباء محافظة إربد', 'jordan valley authority' => 'سلطة وادي الأردن', 'egyptair holding' => 'الشركة القابضة لمصر للطيران', 'bapco refining' => 'بابكو للتكرير', 'saudi press agency' => 'وكالة الأنباء السعودية', 'hamad medical corporation' => 'مؤسسة حمد الطبية', 'general electricity company' => 'الشركة العامة للكهرباء', 'yemen mobile' => 'يمن موبايل', 'kuwait petroleum corporation' => 'مؤسسة البترول الكويتية', 'qatar foundation' => 'مؤسسة قطر', 'ministry of sports and youth' => 'وزارة الرياضة والشباب', 'saudi fund for development' => 'الصندوق السعودي للتنمية', 'al ain city municipality' => 'بلدية مدينة العين', 'emirates research and development council' => 'مجلس الإمارات للبحث والتطوير', 'ministry of health and community protection' => 'وزارة الصحة ووقاية المجتمع', 'ministry of finance' => 'وزارة المالية', 'ministry of health' => 'وزارة الصحة', 'ministry of national defense' => 'وزارة الدفاع الوطني', 'ministry of transport communications' => 'وزارة النقل والاتصالات وتقنية المعلومات', 'food and agriculture organization' => 'منظمة الأغذية والزراعة', 'united nations development programme' => 'برنامج الأمم المتحدة الإنمائي', 'undp' => 'برنامج الأمم المتحدة الإنمائي', 'united nations office for project' => 'مكتب الأمم المتحدة لخدمات المشاريع', 'united nations childrens' => 'منظمة اليونيسف', 'international organization for migration' => 'المنظمة الدولية للهجرة', 'save the children' => 'منظمة إنقاذ الطفل', 'oman properties' => 'أومان بروبرتيز', 'federal government of somalia' => 'الحكومة الاتحادية الصومالية']; }
function mi_org_ar(string $n): string
{
    $m = mi_org_ar_map();
    if (preg_match('/\p{Arabic}/u', $n)) return $n; $k = trim(preg_replace('/^entity name\s*:\s*/', '', mb_strtolower($n)));
    foreach ($m as $e => $a) if (strpos($k, $e) === 0) return $a; return $n;
}

/** المنافسات أو العقود التي يتكوّن منها رقم في الصفحة: يفتحها الرابط بالعدد نفسه. ترجع [أرقام الصفوف، وصف المرشح] أو null */
function mi_ix_tenders(array $in): ?array
{
    if (($in['ix'] ?? '') !== '1') return null; $f = mi_filters($in); $R = mi_rows(); $now = time(); $ag = (string)($in['ag'] ?? ''); $rg = (string)($in['ixrg'] ?? ''); $dl = (string)($in['dl'] ?? ''); $S = mi_sectors(); $ids = [];
    if (($in['fit'] ?? '') === '1') { foreach (mi_match()['ids'] ?? [] as [$i, $s, $c]) if (($f['co'] === '' || $f['co'] === $c) && ($f['sec'] === '' || $f['sec'] === $s)) $ids[] = $i;
        return [$ids, implode(' · ', array_filter([t('تناسب شركتك'), $f['co'] ? tnd_country_name($f['co'], false) : '', $f['sec'] ? $S[$f['sec']][0] : '']))]; }
    $rng = ['0' => [0, 3, t('خلال 3 أيام')], '1' => [3, 7, t('4 إلى 7 أيام')], '2' => [7, 14, t('8 إلى 14 يومًا')], '3' => [14, 30, t('15 إلى 30 يومًا')], '4' => [30, 1e6, t('أكثر من 30 يومًا')], 'w' => [0, 7, t('تُغلق خلال 7 أيام')]][$dl] ?? null;
    foreach ($R['rows'] as $r) {
        if ($r[4] <= $now || ($f['co'] !== '' && $r[1] !== $f['co']) || ($f['sec'] !== '' && $r[2] !== $f['sec']) || ($rg !== '' && $r[6] !== $rg)) continue;
        if ($ag !== '' && ($r[5] < 0 || $R['ag'][$r[5]] !== $ag)) continue; $l = ($r[4] - $now) / 86400; if ($rng && ($l > $rng[1] || ($rng[0] && $l <= $rng[0]))) continue; $ids[] = $r[0];
    }
    $lb = array_filter([$f['co'] ? tnd_country_name($f['co'], false) : '', $f['sec'] ? $S[$f['sec']][0] : '', $ag !== '' ? mi_name($ag) : '', $rg !== '' ? t($rg) : '', $rng ? $rng[2] : '']);
    return [$ids, implode(' · ', $lb) ?: t('كل المنافسات المفتوحة')];
}
function mi_ix_awards(array $in): ?array
{
    if (($in['ix'] ?? '') !== '1') return null; $f = mi_filters($in); $D = mi_data($f); $S = mi_sectors(); $cl = (string)($in['cl'] ?? ''); $wn = (string)($in['win'] ?? ''); $nm = '';
    if (!empty($in['off'])) $ids = $D['off']['ids'] ?? []; else { $ids = []; foreach ($D['aw'] as $a) { if (($cl !== '' && $a['ck'] !== $cl) || ($wn !== '' && $a['wk'] !== $wn)) continue; $ids[] = $a['id']; if ($nm === '') $nm = $cl !== '' ? $a['cl'] : ($wn !== '' ? $a['win'] : ''); } }
    $lb = array_filter([$f['co'] ? tnd_country_name($f['co'], false) : '', $f['sec'] ? $S[$f['sec']][0] : '', $nm !== '' ? mi_name($nm) : '', mi_date($D['from']) . ' – ' . mi_date($D['to'], true)]);
    return [$ids, implode(' · ', $lb)];
}
/** اسم جهة أو شركة بلغة العرض إن توفرت ترجمته */
function mi_name(string $n): string { return mi_show($n, lang() === 'en' && preg_match('/\p{Arabic}/u', $n) ? tnl_get([$n]) : []); }
/** الاسم كما يُعرض: ترجمته المحفوظة، أو الاسم الرسمي المعروف، والتحالف بعلامة + بين أطرافه */
function mi_show(string $n, array $tr = []): string
{
    if (lang() !== 'en') $o = mi_org_ar($n); else { static $en = null; if ($en === null) { $en = []; foreach (mi_org_ar_map() as $e => $a) $en[$a] = $en[$a] ?? ucwords($e); } $o = $tr[$n] ?? ($en[$n] ?? $n); }
    return (string)preg_replace('/(?<=[A-Za-z.)])\s+و\s*(?=[A-Z])/u', ' + ', $o);
}

/** ينظّف مرشحات الصفحة من الرابط */
function mi_filters(array $in): array
{
    $co = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($in['co'] ?? ''))); $sec = preg_replace('/[^a-z]/', '', (string)($in['sec'] ?? '')); $per = (string)($in['per'] ?? '30');
    $a = in_date($in, 'from'); $b = in_date($in, 'to'); $rg = $a && $b ? [min($a, $b), max($a, $b)] : null;
    return ['co' => mi_arab($co) ? $co : '', 'sec' => isset(mi_sectors()[$sec]) ? $sec : '', 'per' => isset(mi_periods()[$per]) && ($per !== 'c' || $rg) ? $per : '30', 'from' => $per === 'c' && $rg ? $rg[0] : '', 'to' => $per === 'c' && $rg ? $rg[1] : '', 'cur' => isset(mi_curs()[(string)($in['cur'] ?? '')]) ? (string)$in['cur'] : 'sar'];
}

/** كل المؤشرات لمرشحات معينة */
function mi_data(array $f): array
{
    $R = mi_rows(); $now = time(); $co = $f['co']; $sec = $f['sec']; $today = mi_day($now);
    // ما تدعمه بيانات السوق المختار: هل تنشر مصادره تاريخ الطرح واسم الجهة؟ (يُقاس على المنافسات المفتوحة)
    $po = 0; $pp = 0; $pa = 0; $lastP = 0; foreach ($R['rows'] as $r) { if ($co !== '' && $r[1] !== $co) continue; if ($r[9] && $r[3] > $lastP && $r[3] <= $today) $lastP = $r[3]; if ($r[4] <= $now) continue; $po++; $pp += $r[9]; if ($r[5] >= 0) $pa++; }
    $pub = $po >= 20 && $pp >= $po * .8;
    // الفترة تنتهي عند آخر يوم مكتمل وصلت بياناته لهذا السوق، حتى لا يبدو اليوم الناقص هبوطًا
    $to = min($today - 1, ($pub ? $lastP : $R['last']) ?: $today - 1); $day = function (string $c) { return (int)floor(strtotime($c . ' UTC') / 86400); }; $since = $day(MI_SINCE); $seenS = $day(MI_SEEN_SINCE); $regS = $day(MI_REG_SINCE);
    if ($f['per'] === 'q') { $y = (int)gmdate('Y', $to * 86400); $m = (int)gmdate('n', $to * 86400); $from = (int)floor(gmmktime(0, 0, 0, intdiv($m - 1, 3) * 3 + 1, 1, $y) / 86400); }
    elseif ($f['per'] === 'all') $from = $since;
    elseif ($f['per'] === 'c' && ($f['from'] ?? '') !== '') { $from = min($to, max($since, $day($f['from']))); $to = max($from, min($to, $day($f['to']))); }
    else $from = $to - (int)$f['per'] + 1;
    $from = max($from, $since); $len = $to - $from + 1; $pTo = $from - 1; $pFrom = $from - $len;
    // «الجديد»: بتاريخ الطرح على كامل الفترة إن كان السوق ينشره، وإلا بيوم الرصد من بداية الرصد اليومي. والمقارنة لا تصح إلا بين فترتين متماثلتين من المصادر نفسها
    $newFrom = $pub ? $from : max($from, $seenS); $newOk = $newFrom <= $to; $cmp = $pub ? $pFrom >= $since : $pFrom >= $regS; $cmn = max($from, $seenS);

    $D = ['f' => $f, 'at' => $R['at'], 'from' => $from, 'to' => $to, 'pFrom' => $pFrom, 'pTo' => $pTo, 'cmp' => $cmp, 'len' => $len, 'pub' => $pub, 'pubShare' => $po ? $pp / $po : 0, 'agShare' => $po ? $pa / $po : 0, 'newOk' => $newOk, 'newFrom' => $newFrom, 'cmn' => $cmn,
        'open' => 0, 'nodl' => 0, 'c3' => 0, 'c7' => 0, 'new' => 0, 'prev' => 0, 'days' => [], 'co' => [], 'sec' => [], 'buy' => [], 'rg' => [], 'dl' => array_fill(0, 5, 0), 'dir' => [0, 0], 'wd' => array_fill(0, 7, 0), 'lead' => null, 'bk' => [], 'soon' => [], 'src' => $R['src'], 'cs' => $co !== '' ? ($R['cs'][$co] ?? []) : [], 'gn' => $R['gn'], 'total' => count($R['rows'])];
    foreach (array_keys(mi_sectors()) as $k) $D['sec'][$k] = ['open' => 0, 'new' => 0, 'prev' => 0, 'val' => 0, 'vn' => 0, 'co' => []];
    $lead = []; $soon = []; $wkFrom = $to - 55; $coZ = ['open' => 0, 'c7' => 0, 'new' => 0, 'val' => 0, 'vn' => 0]; // آخر 8 أسابيع كاملة لنمط أيام الطرح
    foreach ($R['rows'] as [$id, $c, $s, $d, $dl, $ai, $rg, $bk, $kind, $p]) {
        $inC = $co === '' || $c === $co; $inS = $sec === '' || $s === $sec; if (!$inC && !$inS) continue;
        $open = $dl > $now; $left = $open ? ($dl - $now) / 86400 : 0; $base = $pub ? $p === 1 : $d > 0; $in = $d >= $newFrom && $d <= $to; $pre = $d >= $pFrom && $d <= $pTo;
        if ($inS) { // جدول الدول يتبع القطاع المختار لا الدولة، ونافذة «الجديد» فيه واحدة لكل الدول حتى تصح المقارنة بينها
            if (!isset($D['co'][$c])) $D['co'][$c] = $coZ;
            if ($open) { $D['co'][$c]['open']++; if ($left <= 7) $D['co'][$c]['c7']++; }
            if ($d >= $cmn && $d <= $to) $D['co'][$c]['new']++;
        }
        if (!$inC) continue;
        if ($open) { $D['sec'][$s]['open']++; $D['sec'][$s]['co'][$c] = ($D['sec'][$s]['co'][$c] ?? 0) + 1; }
        if ($base && $in) $D['sec'][$s]['new']++; if ($base && $pre) $D['sec'][$s]['prev']++;
        if (!$inS) continue;
        if (!$dl) $D['nodl']++;
        if ($open) {
            $D['open']++; if ($left <= 7) { $D['c7']++; $soon[] = [$dl, $id, $c]; } if ($left <= 3) $D['c3']++; $D['dl'][$left <= 3 ? 0 : ($left <= 7 ? 1 : ($left <= 14 ? 2 : ($left <= 30 ? 3 : 4)))]++;
            if ($co !== '' && $rg !== '') $D['rg'][$rg] = ($D['rg'][$rg] ?? 0) + 1; if ($bk > 0) $D['bk'][$id] = $bk;
        }
        if ($ai >= 0 && ($open || ($base && $in))) { if (!isset($D['buy'][$ai])) $D['buy'][$ai] = ['n' => $R['ag'][$ai], 'co' => $c, 'open' => 0, 'new' => 0, 's' => []]; if ($open) { $D['buy'][$ai]['open']++; } if ($base && $in) $D['buy'][$ai]['new']++; $D['buy'][$ai]['s'][$s] = ($D['buy'][$ai]['s'][$s] ?? 0) + 1; }
        if ($base && $in) { $D['new']++; $D['days'][$d] = ($D['days'][$d] ?? 0) + 1; if ($kind) $D['dir'][$kind - 1]++; if ($p && $dl) { $x = $dl / 86400 - $d; if ($x > 0 && $x < 200) $lead[] = $x; } }
        if ($base && $pre) $D['prev']++;
        if ($p && $d >= $wkFrom && $d <= $to) $D['wd'][($d + 4) % 7]++;
    }
    if ($lead) { $D['lead'] = (int)round(mi_median($lead)); }
    arsort($D['rg']); arsort($D['bk']); $D['bk'] = array_slice($D['bk'], 0, 14, true); unset($D['co']['']); uasort($D['co'], function ($a, $b) { return [$b['open'], $b['val']] <=> [$a['open'], $a['val']]; });
    uasort($D['buy'], function ($a, $b) { return [$b['open'], $b['new']] <=> [$a['open'], $a['new']]; }); $D['buyN'] = count(array_filter($D['buy'], function ($b) { return $b['open'] > 0; }));
    $D['buyAll'] = array_values($D['buy']);
    // في الصورة العامة: أبرز جهتين في كل سوق، حتى لا يملأ القائمة سوق واحد ينشر أسماء جهاته أكثر من غيره
    if ($co === '') { $per = []; $D['buy'] = array_filter($D['buy'], function ($b) use (&$per) { $per[$b['co']] = ($per[$b['co']] ?? 0) + 1; return $per[$b['co']] <= 2 && $b['open'] > 0; }); }
    $D['buy'] = array_slice(array_values($D['buy']), 0, 10);
    // الأقرب إغلاقًا: في الصورة العامة منافستان لكل سوق على الأكثر
    usort($soon, function ($a, $b) { return $a[0] <=> $b[0]; }); $per = []; foreach ($soon as [$dl, $id, $c]) { if ($co === '' && ($per[$c] = ($per[$c] ?? 0) + 1) > 2) continue; $D['soon'][] = $id; if (count($D['soon']) >= 12) break; }

    // العقود المعلنة في الأخبار
    $D += ['val' => 0.0, 'vn' => 0, 'an' => 0, 'med' => null, 'max' => null, 'aw' => [], 'cl' => [], 'win' => [], 'vdays' => []]; $single = [];
    foreach ($R['aw'] as $a) {
        [$id, $c, $s, $d, $usd, $multi, $est, $ck, $cn, $wk, $wn, $title, $vt, $cond] = $a; if ($d < $from || $d > $to) continue; $one = $usd && !$multi && !$est && !$cond;
        $inC = $co === '' || $c === $co; $inS = $sec === '' || $s === $sec;
        if ($inS && $usd && $c !== '') { if (!isset($D['co'][$c])) $D['co'][$c] = $coZ; $D['co'][$c]['val'] += $usd; $D['co'][$c]['vn']++; }
        if ($inC && $usd) { $D['sec'][$s]['val'] += $usd; $D['sec'][$s]['vn']++; }
        if (!$inC || !$inS) continue;
        $D['an']++; if ($usd) { $D['val'] += $usd; $D['vn']++; $D['vdays'][$d] = ($D['vdays'][$d] ?? 0) + $usd; if ($one) $single[] = $usd; }
        $row = ['id' => $id, 'co' => $c, 'sec' => $s, 'd' => $d, 'usd' => $usd, 'multi' => $multi, 'est' => $est, 'cond' => $cond, 'ck' => $ck, 'wk' => $wk, 'cl' => $cn, 'win' => $wn, 't' => $title, 'vt' => $vt]; $D['aw'][] = $row;
        if ($one && (!$D['max'] || $usd > $D['max']['usd'])) $D['max'] = $row;
        if ($ck !== '' && $usd) { $D['cl'][$ck] = $D['cl'][$ck] ?? ['n' => $cn, 'co' => $c, 'v' => 0, 'c' => 0]; $D['cl'][$ck]['v'] += $usd; $D['cl'][$ck]['c']++; }
        if ($wk !== '' && isset($D['win'][$wk]) && $usd > ($D['win'][$wk]['top'] ?? 0)) { $D['win'][$wk]['co'] = $c; $D['win'][$wk]['top'] = $usd; }
        if ($wk !== '') { $D['win'][$wk] = $D['win'][$wk] ?? ['n' => $wn, 'co' => $c, 'v' => 0, 'c' => 0, 'top' => $usd]; $D['win'][$wk]['v'] += $usd; $D['win'][$wk]['c']++; }
    }
    if (count($single) >= 3) { $D['med'] = mi_median($single); }
    $by = function ($a, $b) { return [$b['v'], $b['c']] <=> [$a['v'], $a['c']]; }; uasort($D['cl'], $by); uasort($D['win'], $by); foreach (['cl', 'win'] as $g) { foreach ($D[$g] as $k => $x) $D[$g][$k]['k'] = (string)$k; $D[$g . 'All'] = array_values($D[$g]); } $D['cl'] = array_slice(array_values($D['cl']), 0, 8); $D['win'] = array_slice(array_values($D['win']), 0, 8);
    usort($D['aw'], function ($a, $b) { return $b['usd'] <=> $a['usd']; });

    // الترسيات الرسمية من بوابة الدولة المختارة: عدّ وترتيب، منفصلة عن عقود الأخبار لأنها مشتريات صغيرة في أغلبها
    $D['off'] = null;
    if ($co !== '' && !empty($R['off'][$co])) {
        $o = ['n' => 0, 'val' => 0.0, 'vn' => 0, 'med' => null, 'win' => [], 'cl' => [], 'last' => 0, 'ids' => []]; $vals = [];
        foreach ($R['off'][$co] as [$id, $d, $usd, $ck, $cn, $wk, $wn, $s]) {
            if ($d < $from || $d > $to || ($sec !== '' && $s !== $sec)) continue; $o['n']++; $o['ids'][] = $id; if ($usd > 0) { $o['val'] += $usd; $o['vn']++; $vals[] = $usd; } if ($d > $o['last']) $o['last'] = $d;
            foreach ([['win', $wk, $wn], ['cl', $ck, $cn]] as [$g, $k, $n]) if ($k !== '') { $o[$g][$k] = $o[$g][$k] ?? ['n' => $n, 'c' => 0, 'v' => 0]; $o[$g][$k]['c']++; $o[$g][$k]['v'] += $usd; }
        }
        if ($o['n']) { if (count($vals) >= 3) { $o['med'] = mi_median($vals); } $by2 = function ($a, $b) { return [$b['c'], $b['v']] <=> [$a['c'], $a['v']]; }; foreach (['win', 'cl'] as $g) { uasort($o[$g], $by2); $o[$g . 'N'] = count($o[$g]); $o[$g] = array_slice(array_values($o[$g]), 0, 5); } $D['off'] = $o; }
    }

    // نمو القطاعات والزخم
    $best = null; $act = null;
    foreach ($D['sec'] as $k => &$s) {
        arsort($s['co']); $s['top'] = $s['co'] ? (string)array_key_first($s['co']) : ''; unset($s['co']);
        $s['g'] = $cmp && $s['prev'] >= 15 ? round(($s['new'] / $s['prev'] - 1) * 100) : null; $s['m'] = $s['g'] === null ? '' : ($s['g'] >= 10 ? 'up' : ($s['g'] <= -10 ? 'down' : 'flat'));
        if ($k !== 'other') { if ($s['open'] && ($act === null || $s['open'] > $D['sec'][$act]['open'])) $act = $k; if ($s['g'] !== null && ($best === null || $s['g'] > $D['sec'][$best]['g'])) $best = $k; }
    } unset($s);
    $D['act'] = $act; $D['best'] = $best; $D['g'] = $cmp && $D['prev'] >= 15 ? round(($D['new'] / $D['prev'] - 1) * 100) : null;
    $D['secs'] = count(array_filter($D['sec'], function ($s, $k) { return $k !== 'other' && $s['open'] > 0; }, ARRAY_FILTER_USE_BOTH)); $D['cos'] = count(array_filter($D['co'], function ($c) { return $c['open'] > 0; }));

    // أعمدة الرسم: يومي حتى 31 يومًا، وأسبوعي (من الأحد) لما زاد. ما يُعدّ بيوم الرصد أسبوعي دائمًا لأن السحب لا يقع كل يوم بالقدر نفسه
    $D['wk'] = $len > 31 || (!$pub && $len > 7); $D['ser'] = []; $a0 = $newFrom; for ($d = $a0; $d <= $to; $d++) { $k = $D['wk'] ? $d - (($d + 4) % 7) : $d; if (!isset($D['ser'][$k])) $D['ser'][$k] = ['d' => max($k, $a0), 'e' => $d, 'n' => 0]; $D['ser'][$k]['e'] = $d; $D['ser'][$k]['n'] += $D['days'][$d] ?? 0; }
    foreach ($D['ser'] as &$x) $x['p'] = $D['wk'] && $x['e'] - $x['d'] < 6; unset($x); $D['ser'] = array_values($D['ser']); $D['serOk'] = $pub || count($D['ser']) >= 3; // أقل من ثلاثة أعمدة بيوم الرصد لا يصنع اتجاهًا
    $D['vser'] = []; for ($d = $from; $d <= $to; $d++) { $k = $D['wk'] ? $d - (($d + 4) % 7) : $d; if (!isset($D['vser'][$k])) $D['vser'][$k] = ['d' => max($k, $from), 'e' => $d, 'n' => 0]; $D['vser'][$k]['e'] = $d; $D['vser'][$k]['n'] += $D['vdays'][$d] ?? 0; } foreach ($D['vser'] as &$x) $x['p'] = $D['wk'] && $x['e'] - $x['d'] < 6; unset($x); $D['vser'] = array_values($D['vser']);
    unset($D['days'], $D['vdays']);
    return $D;
}

/** منافسات مفتوحة تطابق كلمات الشركة (محفوظة ساعة) */
function mi_match(): array
{
    // التعريف نفسه في صفحة المنافسات: تطابق الكلمات، غير مخفية، وموعدها لم ينتهِ (أو لم يُعلن)
    static $M = []; $wid = (int)ws('id'); $cfg = tnd_cfg(); $mk = $wid . '|' . md5(json_encode($cfg)); if (isset($M[$mk]) && $M[$mk][0] === time()) return $M[$mk][1]; // تطلبها الرئيسية ثلاث مرات في الطلب نفسه
    $hd = 0; try { $h = db()->prepare("SELECT COUNT(*) FROM tender_marks WHERE workspace_id = ? AND status = 'hidden'"); $h->execute([$wid]); $hd = (int)$h->fetchColumn(); } catch (Throwable $e) {}
    $k = 'm' . $wid . '.' . substr(md5(json_encode([$cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen'], $hd]) . mi_stamp()), 0, 10); $c = mi_cache_get($k, 3600);
    if ($c === null) { $c = [];
        if ($cfg['words']) foreach (tnd_list(true, TND_MAX) as $t) { $ts = $t['deadline'] ? strtotime($t['deadline']) : 0; if (!$t['hits'] || $t['mark'] === 'hidden' || ($ts && $ts <= time())) continue; $c[] = [(int)$t['id'], mi_sector((string)$t['name'], (string)$t['activity'], (string)$t['agency']), strtoupper((string)$t['country']), $ts]; }
        try { db()->prepare("DELETE FROM mi_cache WHERE k LIKE ? AND k <> 'rows'")->execute(['m' . $wid . '.%']); } catch (Throwable $e) {} mi_cache_put($k, $c); }
    $o = ['words' => count($cfg['words']), 'n' => 0, 'sec' => [], 'co' => [], 'ids' => []];
    foreach ($c as $r) { if ($r[3] && $r[3] <= time()) continue; $o['n']++; $o['sec'][$r[1]] = ($o['sec'][$r[1]] ?? 0) + 1; $o['co'][$r[2]] = ($o['co'][$r[2]] ?? 0) + 1; $o['ids'][] = array_slice($r, 0, 3); }
    arsort($o['sec']); arsort($o['co']); $M[$mk] = [time(), $o]; return $o;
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
    $c = mi_curs()[$cur] ?? mi_curs()['sar']; $v = $usd * $c[2]; if ($v <= 0) return '—'; $en = lang() === 'en'; $cn = $en ? ($cur === 'usd' ? '$' : strtoupper($cur) . ' ') : $c[1];
    if ($v < 1000) { $n = number_format($v, $v < 10 ? 1 : 0); return $en ? $cn . $n : $n . ' ' . $cn; }
    [$n, $u] = $v >= 999.5e6 ? [$v / 1e9, 'b'] : ($v >= 999.5e3 ? [$v / 1e6, 'm'] : [$v / 1e3, 'k']); $r = round($n, $n >= 100 ? 0 : ($u === 'b' ? 2 : 1)); $n = $n >= 100 ? number_format($n) : rtrim(rtrim(number_format($n, $u === 'b' ? 2 : 1), '0'), '.');
    if ($en) return $cn . $n . strtoupper($u);
    $pl = $r >= 3 && $r <= 10 && $r == floor($r); // «5 ملايين» لا «5 مليون»
    return $n . ' ' . ($pl ? ['b' => 'مليارات', 'm' => 'ملايين', 'k' => 'آلاف'] : ['b' => 'مليار', 'm' => 'مليون', 'k' => 'ألف'])[$u] . ' ' . $cn;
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
    $S = mi_sectors(); $o = []; $n = 'number_format'; $co = $D['f']['co'];
    if ($co === '' && $D['open'] && $D['cos'] > 1) { // الصورة العامة: حجم السوق وتوزّعه على الدول
        $top = []; foreach ($D['co'] as $k => $c) { if (!$c['open']) continue; $pc = $c['open'] / $D['open'] * 100; $top[] = tnd_country_name($k, false) . ' ' . ($pc < 1 ? '<1' : round($pc)) . '%'; if (count($top) === 3) break; }
        $o[] = ['globe', t('عدد المنافسات المفتوحة الآن: %s، في أسواق عددها %s. أكبرها: %s.', $n($D['open']), $n($D['cos']), implode(lang() === 'en' ? ', ' : '، ', $top))];
    }
    // ما لا تقوله البطاقات: التركّز والاستعجال ومصدر القيمة
    if ($D['g'] !== null && $D['g'] != 0) $o[] = $D['g'] > 0
        ? ['trend_up', t('المنافسات الجديدة من %s إلى %s: %s، بزيادة %s عن الفترة المماثلة قبلها.', mi_date($D['from']), mi_date($D['to']), $n($D['new']), $D['g'] . '%')]
        : ['trend_down', t('المنافسات الجديدة من %s إلى %s: %s، بانخفاض %s عن الفترة المماثلة قبلها.', mi_date($D['from']), mi_date($D['to']), $n($D['new']), abs($D['g']) . '%')];
    elseif ($D['g'] !== null) $o[] = ['chevron-right', t('المنافسات الجديدة من %s إلى %s: %s، دون تغيّر عن الفترة المماثلة قبلها.', mi_date($D['from']), mi_date($D['to']), $n($D['new']))];
    if ($D['f']['sec'] === '' && $D['open'] >= 20) { $s3 = []; foreach ($D['sec'] as $k => $s) if ($k !== 'other' && $s['open']) $s3[$k] = $s['open']; arsort($s3); $s3 = array_slice($s3, 0, 3, true); if (count($s3) === 3) $o[] = ['layers', t('أكبر ثلاثة قطاعات (%s) تضم %s من المنافسات المفتوحة.', implode(lang() === 'en' ? ', ' : '، ', array_map(function ($k) use ($S) { return $S[$k][0]; }, array_keys($s3))), round(array_sum($s3) / $D['open'] * 100) . '%')]; }
    if ($co === '') { $b = null; foreach ($D['co'] as $k => $c) if ($c['open'] >= 20 && ($b === null || $c['c7'] / $c['open'] > $b[1])) $b = [$k, $c['c7'] / $c['open']]; if ($b && $b[1] > 0) $o[] = ['timer', t('أكثر الأسواق استعجالًا: %s، إذ يُغلق %s من منافساته خلال 7 أيام.', tnd_country_name($b[0], false), round($b[1] * 100) . '%')]; }
    elseif ($D['open'] >= 5) $o[] = ['timer', t('يُغلق خلال 7 أيام %s من المنافسات المفتوحة.', round($D['c7'] / $D['open'] * 100) . '%')];
    if ($D['vn'] >= 5) { $v3 = array_sum(array_column(array_slice($D['aw'], 0, 3), 'usd')); $o[] = ['trophy', t('أكبر ثلاثة إعلانات ترسية تمثل %s من القيمة المعلنة في الفترة.', round($v3 / $D['val'] * 100) . '%')]; }
    return array_slice($o, 0, 4);
}

/** أسماء المصادر كما تُعرض */
function mi_src_names(): array
{
    return ['etimad' => t('اعتماد'), 'tanafos' => t('تنافُس'), 'forsah' => t('فُرصة'), 'bahrain' => t('مجلس المناقصات (البحرين)'), 'uae' => t('الإمارات (Tenders Arabia)'), 'qatar' => t('قطر (Tenders Arabia)'), 'kuwait' => t('الكويت (Tenders Arabia)'), 'oman' => t('عُمان (Tenders Arabia)'), 'gcc' => t('أخبار المناقصات الخليجية'), 'feeds' => t('مصادر عامة متفرقة'),
        'f_ashghal' => t('هيئة الأشغال العامة «أشغال» (قطر)'), 'f_kuniv' => t('جامعة الكويت'), 'f_dewa' => t('هيئة كهرباء ومياه دبي'), 'f_uaemof' => t('المشتريات الحكومية الاتحادية (الإمارات)'), 'f_iqsrc' => t('شركة مصافي الجنوب (العراق)')];
}

/** التقارير الجاهزة: كل تقرير مرشحات ثابتة فوق نفس الحساب */
function mi_reports(): array
{
    $dy = time() - 86400; $y = gmdate('Y', $dy); $q = intdiv((int)gmdate('n', $dy) - 1, 3) + 1; // آخر يوم مكتمل، كما تحسب الصفحة
    $r = [
        'quarter' => [t('مؤشر المشتريات العربية: الربع %s من %s', lang() === 'en' ? $q : ['الأول', 'الثاني', 'الثالث', 'الرابع'][$q - 1], $y), t('الحجم والقيمة المعلنة، وترتيب القطاعات والجهات والدول، حتى آخر يوم مكتمل.'), t('فصلي'), ['per' => 'q'], 'chart'],
        'health' => [t('اتجاهات مشتريات الرعاية الصحية'), t('أكثر الجهات الصحية طرحًا، والفرص المفتوحة، والعقود المعلنة.'), t('قطاعي'), ['sec' => 'health', 'per' => '90'], 'heart'],
        'build' => [t('آفاق المقاولات والبنية التحتية'), t('مسار المشاريع الكبرى، والطلب المفتوح، وتركّز قيمة العقود.'), t('قطاعي'), ['sec' => 'build', 'per' => '90'], 'building'],
        'it' => [t('الإنفاق الحكومي على التقنية والتحول الرقمي'), t('الحوسبة السحابية والأمن السيبراني والأنظمة والاتصالات.'), t('قطاعي'), ['sec' => 'it', 'per' => '90'], 'layers'],
        'energy' => [t('مشاريع الطاقة والمياه'), t('المحطات والشبكات والتحلية: المفتوح منها وما أُرسي.'), t('قطاعي'), ['sec' => 'energy', 'per' => '90'], 'zap'],
        'oil' => [t('عقود النفط والغاز'), t('أكبر المشترين والفائزين في المنطقة.'), t('قطاعي'), ['sec' => 'oil', 'per' => '90'], 'fire'],
        'om' => [t('سوق التشغيل والصيانة'), t('الأكثر طرحًا في الجهات الحكومية، ومتى تُغلق منافساته.'), t('قطاعي'), ['sec' => 'om', 'per' => '90'], 'gear'],
    ];
    // تقرير لكل سوق فيه منافسات مفتوحة الآن
    $n = []; $now = time(); foreach (mi_rows()['rows'] as $x) if ($x[4] > $now) $n[$x[1]] = ($n[$x[1]] ?? 0) + 1; arsort($n);
    foreach (array_keys($n) as $c) $r[$c === 'SA' ? 'sa' : 'c' . strtolower($c)] = [t('سوق %s: القطاعات والجهات والعقود', tnd_country_name($c, false)), t('المنافسات المفتوحة ومواعيد إغلاقها، وأنشط القطاعات، والعقود المعلنة.'), t('دولة'), ['co' => $c, 'per' => '30'], 'globe'];
    return $r;
}

/** ملخص نصي للمساعد (أداة MCP) من نفس أرقام الصفحة */
function mi_summary(array $in): array
{
    $D = mi_data(mi_filters($in + ['cur' => 'sar'])); $S = mi_sectors(); $C = function ($c) { return $c === '' ? '' : tnd_country_name($c, false); }; $v = function ($usd) { return round($usd * 3.75); };
    $r = ['period' => mi_dstr($D['from']) . ' → ' . mi_dstr($D['to']), 'open_tenders_now' => $D['open'], 'closing_within_3_days' => $D['c3'], 'closing_within_7_days' => $D['c7'],
        'new_tenders_in_period' => $D['newOk'] ? $D['new'] : null, 'growth_vs_previous_period_pct' => $D['g'], 'announced_contracts' => $D['an'], 'announced_value_sar' => $v($D['val']), 'contracts_with_value' => $D['vn'],
        'median_contract_sar' => $D['med'] ? $v($D['med']) : null, 'median_days_from_release_to_deadline' => $D['pub'] ? $D['lead'] : null,
        'largest_contract' => $D['max'] ? ['title' => $D['max']['t'], 'client' => $D['max']['cl'], 'winner' => $D['max']['win'], 'value_sar' => $v($D['max']['usd']), 'country' => $C($D['max']['co'])] : null,
        'insights' => array_column(mi_insights($D), 1), 'countries' => [], 'sectors' => [], 'top_tendering_agencies' => [], 'top_awarding_clients' => [], 'top_winners' => [], 'regions_open' => array_slice($D['rg'], 0, 13, true), 'largest_contracts' => []];
    foreach (array_slice($D['co'], 0, 12, true) as $k => $c) $r['countries'][] = ['country' => $C($k), 'open' => $c['open'], 'closing_7_days' => $c['c7'], 'contracts_value_sar' => $v($c['val'])];
    foreach ($D['sec'] as $k => $s) if ($s['open'] || $s['val']) $r['sectors'][] = ['sector' => $S[$k][0], 'key' => $k, 'open' => $s['open'], 'new' => $D['newOk'] ? $s['new'] : null, 'growth_pct' => $s['g'], 'contracts_value_sar' => $v($s['val'])];
    foreach (array_slice($D['buy'], 0, 10) as $b) $r['top_tendering_agencies'][] = ['agency' => $b['n'], 'country' => $C($b['co']), 'open' => $b['open'], 'new' => $b['new']];
    foreach (['cl' => 'top_awarding_clients', 'win' => 'top_winners'] as $k => $o) foreach (array_slice($D[$k], 0, 8) as $x) if ($x['v'] > 0) $r[$o][] = ['name' => $x['n'], 'country' => $C($x['co']), 'value_sar' => $v($x['v']), 'contracts' => $x['c']];
    foreach (array_slice($D['aw'], 0, 8) as $a) if ($a['usd'] > 0) $r['largest_contracts'][] = ['title' => $a['t'], 'client' => $a['cl'], 'winner' => $a['win'], 'value_sar' => $v($a['usd']), 'country' => $C($a['co']), 'date' => $a['d'] ? mi_dstr($a['d']) : ''];
    if ($D['cs']) { $nm = mi_src_names(); foreach ($D['cs'] as $k => $x) $r['market_sources'][] = ['source' => $nm[$k] ?? $k, 'tenders' => $x['n'], 'open' => $x['open'], 'publishes_release_date' => $x['pub'] > $x['n'] * .9, 'last_pull' => $x['last']]; }
    if ($D['off']) $r['official_portal_awards'] = ['count' => $D['off']['n'], 'total_value_sar' => $v($D['off']['val']), 'median_value_sar' => $D['off']['med'] ? $v($D['off']['med']) : null, 'top_winners_by_count' => array_map(function ($x) { return ['name' => $x['n'], 'awards' => $x['c']]; }, $D['off']['win']), 'note' => 'Official portal awards are mostly small purchases; they are not part of announced_value_sar.'];
    $r['new_tenders_basis'] = $D['pub'] ? 'release date published by the sources' : 'day we first monitored the tender, since ' . mi_dstr($D['newFrom']);
    $r['notes'] = 'Covers all Arab markets monitored by the platform; pass a country to get that market only. Values come only from announced contracts (tenders do not publish an estimated value). Growth compares two equal periods from the same sources only, so it is null where that is not yet possible. Page: ' . base_url() . '/' . url('market_index', array_filter(['co' => $D['f']['co'], 'sec' => $D['f']['sec']]));
    return $r;
}
