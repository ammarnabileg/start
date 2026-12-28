<?php
/* مصادر إضافية لترسيات العقود (فوق GCC Tender News):
 *  - أخبار Google بالعربية والإنجليزية عن ترسية العقود في الخليج (RSS عام ومجاني)
 *  - ترسيات منصة اعتماد التي يجمعها الحصّاد المجاني في جدول tender_awards
 * كلها تُحفظ في gcc_awards بمصدر مختلف (src) فتظهر في صفحة ترسيات العقود نفسها. */

function taws_country(string $t): string
{
    // عربي: مطابقة نصية؛ لاتيني: كلمة كاملة حتى لا تُلتقط أجزاء كلمات أخرى
    static $map = [
        'SA' => ['السعودية|سعودي|الرياض|(?<![\p{L}])[بلو]?جدة(?![\p{L}])|الدمام|نيوم|مكة|المدينة المنورة|الجبيل|ينبع|تبوك|أرامكو|سابك|سدايا|القدية|الدرعية|روشن|إعمار المدينة الاقتصادية|الملك عبد ?الله الاقتصادية', 'Saudi|Riyadh|Jeddah|NEOM|KSA|Aramco|SABIC|Dammam|Jubail|Yanbu|Makkah|Madinah|Qiddiya|Diriyah|ROSHN|Tabuk'],
        'AE' => ['الإمارات|إماراتي|(?<![\p{L}])[بلو]?دبي(?![\p{L}])|أبوظبي|أبو ظبي|الشارقة|عجمان|رأس الخيمة|الفجيرة|أدنوك', 'UAE|Dubai|Abu Dhabi|Sharjah|Emirates|Emirati|Ajman|Ras Al Khaimah|Fujairah|ADNOC|DEWA|Emaar|Aldar|Masdar'],
        'QA' => ['قطر|الدوحة|كهرماء', 'Qatar|Qatari|Doha|Ashghal|Kahramaa|QatarEnergy'],
        'KW' => ['الكويت|كويتي', 'Kuwait|Kuwaiti|KNPC|KOC'],
        'OM' => ['عُمان|عمان|مسقط|صحار|الدقم|صلالة', 'Oman|Omani|Muscat|Sohar|Duqm|Salalah'],
        'BH' => ['البحرين|المنامة|بحريني|بابكو', 'Bahrain|Bahraini|Manama|Bapco'],
        'EG' => ['(?<![\p{L}])مصر(?![\p{L}])|المصري|القاهرة|الإسكندرية', 'Egypt|Egyptian|Cairo'],
        'IQ' => ['العراق|عراقي|بغداد|البصرة', 'Iraq|Iraqi|Baghdad|Basra'],
        'JO' => ['الأردن|أردني', 'Jordan|Jordanian'],
        'MA' => ['المغرب|مغربي', 'Morocco|Moroccan'], 'DZ' => ['الجزائر', 'Algeria|Algerian'], 'TN' => ['تونس', 'Tunisia|Tunisian'], 'LY' => ['ليبيا', 'Libya|Libyan'],
        'YE' => ['اليمن|حضرموت', 'Yemen|Yemeni'], 'LB' => ['لبنان', 'Lebanon|Lebanese'], 'SY' => ['سوريا|سورية', 'Syria|Syrian'], 'SD' => ['السودان', 'Sudan|Sudanese'],
    ];
    foreach ($map as $c => [$ar, $en]) if (preg_match('/' . $ar . '/u', $t) || preg_match('/\b(?:' . $en . ')\b/i', $t)) return $c;
    return '';
}

/** أسماء الدول العربية في العناوين: [عربي، لاتيني] */
function taws_names(): array
{
    return ['SA' => ['السعودية|المملكة العربية السعودية', 'Saudi Arabia|KSA'], 'AE' => ['الإمارات|الامارات', 'UAE|United Arab Emirates'], 'QA' => ['(?<!أنابيب |أنبوب |مواسير |خط |خطوط )قطر(?!\s*(?:\d|داخلي|خارجي|كبير|صغير|يبلغ|يصل))', 'Qatar'], 'KW' => ['الكويت', 'Kuwait'], 'OM' => ['عُمان|سلطنة عمان', 'Oman'], 'BH' => ['البحرين', 'Bahrain'], 'EG' => ['مصر', 'Egypt'], 'IQ' => ['العراق', 'Iraq'], 'JO' => ['الأردن|الاردن', 'Jordan'],
        'MA' => ['المغرب', 'Morocco'], 'DZ' => ['الجزائر', 'Algeria'], 'TN' => ['تونس', 'Tunisia'], 'LY' => ['ليبيا', 'Libya'], 'YE' => ['اليمن', 'Yemen'], 'LB' => ['لبنان', 'Lebanon(?!, [A-Z])'], 'SY' => ['سوريا|سورية', 'Syria'], 'SD' => ['السودان(?! الجنوبي)', '(?<!South )Sudan'], 'PS' => ['فلسطين', 'Palestine']];
}
/** مدن لا تلتبس، تُقبل بعد «في» و«in» */
function taws_cities(): array
{
    return ['SA' => ['الرياض|جدة|الدمام|نيوم|مكة|المدينة المنورة|الجبيل|ينبع|تبوك|رأس الخير|الدرعية|الظهران|الخبر', 'Riyadh|Jeddah|Dammam|NEOM|Jubail|Yanbu|Makkah|Madinah|Diriyah|Ras Al[- ]Khair|Tabuk|Dhahran'], 'AE' => ['دبي|أبوظبي|أبو ظبي|الشارقة|عجمان|رأس الخيمة|الفجيرة', 'Dubai|Abu Dhabi|Sharjah|Ajman|Ras Al Khaimah|Fujairah'], 'QA' => ['الدوحة|لوسيل', 'Doha|Lusail'], 'KW' => ['الأحمدي', 'Ahmadi'], 'OM' => ['مسقط|صحار|الدقم|صلالة', 'Muscat|Sohar|Duqm|Salalah'], 'BH' => ['المنامة', 'Manama'], 'EG' => ['القاهرة|الإسكندرية', 'Cairo'], 'IQ' => ['بغداد|البصرة', 'Baghdad|Basra'], 'JO' => ['العقبة', 'Aqaba'], 'MA' => ['الدار البيضاء|الرباط', 'Casablanca|Rabat'], 'LB' => ['بيروت', 'Beirut'], 'LY' => ['بنغازي', 'Benghazi'], 'YE' => ['حضرموت|عدن', 'Hadramout']];
}
/** «عمان» بلا تشكيل: السلطنة أو عاصمة الأردن. تحسمها العملة أو الجهة، وإلا '' */
function taws_amman(string $t): string
{
    if (!preg_match('/(?<!\p{L})[وفبل]{0,2}عمان(?!\p{L})/u', $t)) return '';
    if (preg_match('/أمانة عمان|دينار|الأردن|أردني/u', $t)) return 'JO';
    return preg_match('/سلطنة|مسقط|صحار|الدقم|صلالة|ريال|عماني|العماني/u', $t) ? 'OM' : '';
}
/** موقع العقد بنمط صريح: «في الكويت»، «in Oman»، «في دبي»، أو جهة لا تلتبس (KOC). '-' = بلد خارج المنطقة. '' = لا دليل، أو أكثر من دولة */
function taws_in_country(string $t): string
{
    $ci = $co = [];
    foreach (taws_cities() as $c => [$ar, $en]) if (preg_match('/(?<!\p{L})(?:في|بمدينة|في مدينة)\s+(?:' . $ar . ')(?!\p{L})/u', $t) || preg_match('/\bin (?:' . $en . ')\b/', $t)) $ci[] = $c;
    if (count($ci) === 1) return $ci[0];
    $n = taws_names(); $all = implode('|', array_merge(...array_values($n)));
    if (preg_match('/(?:(?<!\p{L})في|\bin)\s+(?:the )?(?:' . $all . ')(?:\s(?:and|&)\s|\sو\s?)(?:the )?(?:' . $all . ')/iu', $t)) return ''; // «في السعودية والإمارات»
    foreach ($n as $c => [$ar, $en]) if (preg_match('/(?<!\p{L})(?:في|داخل)\s+(?:' . $ar . ')(?!\p{L}|\p{Mn})/u', $t) || preg_match('/\bin (?:the )?(?:' . $en . ')\b/i', $t)) $co[] = $c;
    if (!$co && preg_match('/\b(?:KOC|KNPC)\b/', $t)) $co[] = 'KW';
    if ($co || $ci) return count($co) === 1 && !$ci ? $co[0] : '';
    $out = 'أوزبكستان|كازاخستان|أذربيجان|تركيا|الهند|باكستان|بنغلاديش|الصين|أمريكا|الولايات المتحدة|بريطانيا|ألمانيا|فرنسا|إيطاليا|إسبانيا|إثيوبيا|كينيا|نيجيريا|السنغال|جنوب أفريقيا|إندونيسيا|ماليزيا';
    $oe = 'Uzbekistan|Kazakhstan|Azerbaijan|Turkey|Turkiye|Türkiye|India|Pakistan|Bangladesh|China|(?:the )?US|(?:the )?USA|(?:the )?United States|(?:the )?UK|(?:the )?United Kingdom|Britain|Germany|France|Italy|Spain|Greece|Poland|Romania|Ethiopia|Kenya|Nigeria|Senegal|Ghana|Angola|Mozambique|Tanzania|Uganda|South Africa|Indonesia|Malaysia|Philippines|Vietnam|Singapore|Australia|Canada|Brazil|Argentina|Mexico|Japan|South Korea|Europe';
    return preg_match('/(?<!\p{L})في\s+(?:' . $out . ')(?!\p{L})/u', $t) || preg_match('/\bin (?:' . $oe . ')\b/u', $t) ? '-' : '';
}
/** لملء دولة فارغة فقط: النمط الصريح، ثم الدولة الوحيدة المذكورة بالاسم، ثم مدينة أو جهة معروفة */
function taws_title_country(string $t): string
{
    $c = taws_in_country($t); if ($c !== '') return $c === '-' ? '' : $c; $any = [];
    foreach (taws_names() as $c => [$ar, $en]) if (preg_match('/(?<!\p{L})(?:[وف]?[بل]?)(?:' . $ar . ')(?!\p{L}|\p{Mn})/u', $t) || preg_match('/\b(?:' . $en . ')\b/i', $t)) $any[] = $c;
    $am = taws_amman($t); if ($am !== '' && !in_array($am, $any, true)) $any[] = $am;
    if ($any) return count($any) === 1 ? $any[0] : '';
    $t = (string)preg_replace(['/(?<!\p{L})[وفبل]{0,2}عمان(?!\p{L})/u', '/(?<!\p{L})ب?قطر(?!\p{L})/u', '/Lebanon, [A-Z]\w+/'], ' ', $t); return taws_country($t);
}
/** خبر يجمع ترسيات كثيرة (سنة، دولة، «contracts worth…»): مبلغه إجمالي لا قيمة عقد */
function taws_agg(string $t): bool
{
    return (bool)preg_match('/في عام \d{4}|خلال عام|خلال \d{4}|جوائز مشاريع|مناقصات حكومية|المناقصات الحكومية|\d+ مناقصة|في اجتماعه|عقود المنطقة|الشرق الأوسط وشمال|إجمالي (?:ال)?(?:عقود|ترسيات|مشاريع)|ترفع عقود|government tenders|awards? \d+ tenders|project awards|contracts in \d{4}/iu', $t);
}

/** المبلغ المكتوب في العنوان كما هو، إذا كان مبلغًا واحدًا بعملته. أكثر من مبلغ أو بلا عملة: '' */
function taws_title_value(string $t): string
{
    $n = '\d[\d,]*(?:[.٫]\d+)?'; $cu = '(?:ريال|درهم|دينار|دولار|جنيه|يورو|ليرة)\p{L}*\p{Mn}*(?:\s+(?:سعودي|إماراتي|اماراتي|قطري|عُماني|عماني|بحريني|كويتي|أمريكي|أردني|عراقي|تونسي|جزائري|ليبي|مغربي|مصري|إسترليني))?';
    $eu = '(?:billion|million|thousand|bln|mln|bn|mn|m|b|k)'; $ec = '(?:US\$|USD|SAR|AED|QAR|KWD|OMR|BHD|EUR|GBP|EGP|JOD|Dhs?|KD|BD|RO|QR|SR|[$€£])';
    $re = '/' . $n . '\s*(?:مليون|مليار|ملايين|مليارات|ألف|آلاف)\p{Mn}*\s*' . $cu . '|(?<![A-Za-z])' . $ec . '\s?' . $n . '\s*' . $eu . '?(?![A-Za-z\d.])|' . $n . '\s*' . $eu . '\s*' . '(?:(?:saudi|emirati|uae|qatari|omani|bahraini|kuwaiti|us)\s+)?(?:' . $ec . '|riyals?|rials?|dirhams?|dinars?|dollars?|euros?)(?![A-Za-z])/iu';
    if (taws_agg($t) || preg_match('/\bcontracts (?:worth|valued at|totall?ing)\b|(?<!\p{L})عقودا?ً? (?:بقيمة|قيمتها|تبلغ)/iu', $t) || preg_match_all($re, $t, $m) !== 1 || preg_match('/أرباح|إيرادات|رأس ?مال|قرض|تمويل|غرامة|أسهم|profit|revenue|loan|financing|capital|stake/iu', $t)) return '';
    return taws_value_txt(trim($m[0][0]), true);
}

/** المبلغ بلغة العرض بقواعد ثابتة: «$59.1M» و«59.1 مليون دولار». النص الذي لا يطابق صيغة مبلغ بسيطة يبقى كما هو */
function taws_value_txt(string $v, bool $ar): string
{
    $v = trim((string)preg_replace('/\p{Mn}+/u', '', $v)); if ($v === '' || (bool)preg_match('/[A-Za-z$€£]/', $v) !== $ar) return $v;
    $C = ['SAR' => 'ريال سعودي', 'SR' => 'ريال سعودي', 'AED' => 'درهم إماراتي', 'DH' => 'درهم إماراتي', 'DHS' => 'درهم إماراتي', 'QAR' => 'ريال قطري', 'QR' => 'ريال قطري', 'KWD' => 'دينار كويتي', 'KD' => 'دينار كويتي', 'OMR' => 'ريال عماني', 'RO' => 'ريال عماني', 'BHD' => 'دينار بحريني', 'BD' => 'دينار بحريني', 'USD' => 'دولار', 'US$' => 'دولار', '$' => 'دولار', 'EUR' => 'يورو', '€' => 'يورو', 'GBP' => 'جنيه إسترليني', '£' => 'جنيه إسترليني', 'EGP' => 'جنيه مصري', 'JOD' => 'دينار أردني'];
    if ($ar) {
        if (!preg_match('/^(US\$|[A-Z]{2,3}|[$€£])?\s?(\d[\d,]*(?:\.\d+)?)\s*([a-z]+)?\s*(US\$|[A-Z]{2,3}|[$€£])?$/iu', $v, $m)) return $v;
        $c = $C[strtoupper($m[1] ?: ($m[4] ?? ''))] ?? ''; $u = strtolower($m[3] ?? ''); if ($c === '') return $v;
        return $m[2] . ($u === '' ? '' : ($u[0] === 'b' ? ' مليار' : ($u[0] === 'm' ? ' مليون' : ' ألف'))) . ' ' . $c;
    }
    if (!preg_match('/^(\d[\d,٬]*(?:[.٫]\d+)?)\s*(مليون|مليار|ملايين|مليارات|ألف|آلاف)?\s*(ريال|درهم|دينار|دولار|جنيه|يورو)\S*(?:\s+(\S+))?$/u', $v, $m)) return $v;
    $u = $m[2]; $a = str_replace(['عُ', 'اما'], ['ع', 'إما'], $m[4] ?? ''); $k = $m[3] === 'دولار' ? 'USD' : ($m[3] === 'يورو' ? 'EUR' : (array_search($m[3] . ' ' . $a, $C, true) ?: ''));
    return ($k !== '' ? $k . ' ' : '') . $m[1] . ($u === '' ? '' : (mb_strpos($u, 'مليار') === 0 ? ' billion' : (mb_strpos($u, 'مل') === 0 ? ' million' : ' thousand'))) . ($k === '' ? ' ' . (['ريال' => 'riyals', 'درهم' => 'dirhams', 'دينار' => 'dinars', 'جنيه' => 'pounds'][$m[3]] ?? '') : '');
}

/** الدولة والقيمة بعد مراجعة العنوان. الدولة المحفوظة لا تتغير إلا بنمط صريح في العنوان أو بعملة لا تخصها؛ وورود الاسم وحده يملأ الفارغ فقط */
function taws_fix(string $t, string $co, string $val): array
{
    $co = strtoupper($co); $val = taws_blank($val); if ($val === '') $val = taws_title_value($t);
    if ($co === '') return [taws_title_country($t), $val];
    if (($c = taws_in_country($t)) !== '') return [$c === '-' ? '' : $c, $val];
    if (preg_match('/(ريال|درهم|دينار|جنيه)|\b(riyal|dirham|dinar)/iu', $val ?: $t, $m)) {
        $k = ['riyal' => 'ريال', 'dirham' => 'درهم', 'dinar' => 'دينار'][strtolower($m[2] ?? '')] ?? $m[1];
        $own = ['ريال' => ['SA', 'QA', 'OM', 'YE'], 'درهم' => ['AE', 'MA'], 'دينار' => ['KW', 'BH', 'JO', 'IQ', 'TN', 'DZ', 'LY'], 'جنيه' => ['EG', 'SD']][$k] ?? [];
        if ($own && !in_array($co, $own, true) && in_array($co, taws_region(), true) && taws_country($t) !== $co) { $c = taws_title_country($t); $co = in_array($c, $own, true) ? $c : ''; }
    }
    return [$co, $val];
}

/** تصحيح الترسيات الإخبارية المحفوظة بالقاعدة نفسها. بلا $apply: يعيد ما سيتغيّر فقط */
function taws_fix_saved(bool $apply = false): array
{
    $o = []; $up = db()->prepare('UPDATE gcc_awards SET country = ?, value_text = ? WHERE id = ?');
    foreach (db()->query("SELECT id, src, country, title, value_text FROM gcc_awards WHERE src IN ('gcc', 'gnews') AND hidden = 0 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        [$c, $v] = taws_fix((string)$r['title'], (string)$r['country'], (string)$r['value_text']); $v0 = taws_blank($r['value_text']);
        if ($c === strtoupper((string)$r['country']) && $v === $v0) continue;
        $o[] = ['id' => (int)$r['id'], 'src' => $r['src'], 'c0' => $r['country'], 'c' => $c, 'v0' => $v0, 'v' => $v, 't' => $r['title']]; if ($apply) $up->execute([$c, mb_substr($v, 0, 300) ?: null, $r['id']]);
    }
    return $o;
}

/** الدول التي تغطيها صفحة الترسيات: الخليج وبقية الدول العربية */
function taws_region(): array { return ['SA', 'AE', 'QA', 'KW', 'OM', 'BH', 'EG', 'IQ', 'JO', 'MA', 'DZ', 'TN', 'LY', 'YE', 'LB', 'SY', 'SD', 'PS']; }

/** هل في النص ما يدل على أن الخبر من منطقتنا؟ */
function taws_regional(string $t): bool
{
    return taws_country($t) !== '' || (bool)preg_match('/الخليج|خليجي|الشرق الأوسط/u', $t) || (bool)preg_match('/\b(?:GCC|Gulf(?! of Mexico| Coast)|Middle East|MENA)\b/i', $t);
}

/** قيمة بمعنى «غير معروف» تُعامل كفراغ: حتى لا تظهر «Not specified» أو «لم يُعلن» في خانة الجهة أو الفائز أو القيمة */
function taws_blank(?string $v): string
{
    $v = trim((string)$v); if ($v === '') return '';
    $k = (string)preg_replace('/^[\s.،,:؛;!؟?"\'«»()\[\]]+|[\s.،,:؛;!؟?"\'«»()\[\]]+$/u', '', (string)preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $v)); // trim() يقص البايتات لا الحروف
    if ($k === '' || preg_match('/^[\W_]+$/u', $k)) return '';
    if (preg_match('/^(?:not (?:specified|available|disclosed|mentioned|stated|applicable|known|announced|provided|given|clear)|unspecified|undisclosed|unknown|n\/?a|none|null|nil|tbd|tba|غير (?:محدد|محددة|مذكور|مذكورة|معروف|معروفة|معلن|معلنة|متوفر|متوفرة|متاح|متاحة|واضح|واضحة)|لم (?:يعلن|تعلن|يذكر|تذكر|يحدد|تحدد|يكشف|تكشف)(?: عنه| عنها)?(?: في المصدر| بعد)?|لا يوجد|لا توجد|مجهول|مجهولة)$/iu', $k)) return '';
    return $v;
}

/** أسماء مصادر الترسيات كما تُعرض */
function taws_src_names(): array { return ['gcc' => t('أخبار المناقصات الخليجية'), 'gnews' => t('أخبار Google'), 'etimad' => t('منصة اعتماد'), 'bahrain' => t('مجلس المناقصات (البحرين)')]; }

/** هل العنوان خبر ترسية أو فوز بعقد فعلًا؟ مصفاة أولى بلا ذكاء اصطناعي: فعل ترسية أو فوز + اسم عقد، مع استبعاد «إرساء السلام» وجوائز التكريم وأميال الطيران. */
function taws_is_award(string $t): bool
{
    $t = trim((string)preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $t)); if ($t === '') return false;
    if (preg_match('/\p{Arabic}/u', $t)) {
        if (preg_match('/مذكرة تفاهم|مذكرات تفاهم|جائزة|جوائز|غرامة|تغريم|أميال|نقاط الولاء|تتجاوز الجدول الزمني|تتأخر عن|تتأجل|تأجل|تأجيل\s*(?:ال)?(?:ترسي|إرساء|منح|مناقص|عقد|طرح)|تستعد ل|يستعد ل|تعتزم|يعتزم|إلغاء|تلغي|يلغي|ألغت|ألغى|سحب ترسية|(?:مرحلة|قبل|موعد|انتظار|ترقب|يترقب|تترقب|قرب|تمهيدا ل|توقعات ب|تأخر|تعثر)\s*(?:ال|ل)?ترسي(?:ة|ات)/u', $t)) return false; // ومنها ما يسبق الترسية: «مرحلة الترسية»، «بانتظار ترسية»…
        $deal = '(?:عقدين|عقد|عقود|مشروعين|مشروعات|مشروع|مشاريع|مناقصات|مناقصة|منافسات|منافسة|حزمة|حزم|أعمال|طلبية|طلبيات|طلبات|طلب|أمر شراء|توريد)ا?'; $pre = '(?:بال|لل|وال|ال|ب|ل)?'; $money = '/\d[\d.,]*\s*(?:مليون|مليار|ألف|ملايين|مليارات)/u';
        // رسوّ السفن: السفينة فاعل الفعل، أو الفعل يليه ميناء أو رصيف
        $ship = '/(?:سفينة|السفينة|باخرة|الباخرة|ناقلة|الناقلة)\s+(?:\S+\s+){0,2}?(?:ترسي|يرسي|أرست|أرسى|ترسو|يرسو|رست|رسا)(?![\p{L}])|(?<![\p{L}])(?:ترسي|يرسي|أرست|أرسى|ترسو|يرسو|رست|رسا)\s+(?:في|ب|على)\s*(?:ال)?(?:ميناء|مرفأ|رصيف)/u'; // الألف الأخيرة: «عقودًا» بعد حذف التشكيل
        // «إرساء» المجازية (السلام، القواعد، المبادئ…) ليست ترسية: نقبلها فقط إن تلاها اسم عقد مباشرة وبلا دعوة أو مناشدة
        if (preg_match('/إرساء/u', $t)) return !preg_match('/يدعو|تدعو|دعا|دعت|يطالب|تطالب|صمود|السلام|الأمن|الاستقرار|دعائم|قواعد|مبادئ|أسس|ثقافة|قيم|العدالة|شراكة|علاقات/u', $t) && (bool)preg_match('/إرساء\s+(?:\S+\s+){0,2}?[«"]?' . $pre . $deal . '(?![\p{L}])/u', $t);
        if (preg_match('/(?<![\p{L}])(?:ال|ب|ل|لل|و)?ترسي(?:ة|ه|ات)(?![\p{L}])|خطاب ترسية/u', $t)) return true;
        // الفعل «ترسي/أرست» مع فاعل يكفي («ترسي الدفعة الثامنة من القمح»)، ما لم يكن مجازيًّا
        if (preg_match('/(?<![\p{L}])(?:ترسي|يرسي|أرست|أرسى)(?![\p{L}])/u', $t) && (preg_match('/(?<![\p{L}])' . $pre . $deal . '(?![\p{L}])|(?<![\p{L}])(?:ال)?(?:دفعة|استيراد|شراء|شحنة|شحنات)(?![\p{L}])|(?<![\p{L}])على\s+(?:شركة|تحالف|مجموعة)/u', $t) || preg_match($money, $t))
            && !preg_match('/(?<![\p{L}])(?:السلام|الاستقرار|دعائم|قواعد|مبادئ|مبدأ|أسس|ثقافة|قيم|العدالة|شراكة|علاقات|معايير|نهجا|نهج|مفهوم|مفاهيم|تقاليد)(?![\p{L}])/u', $t) && !preg_match($ship, $t)) return true;
        if (preg_match('/(?<![\p{L}])(?:رست|رسا|ترسو|يرسو)(?![\p{L}])/u', $t) && preg_match('/(?<![\p{L}])' . $pre . $deal . '(?![\p{L}])/u', $t) && !preg_match($ship, $t)) return true;
        if (preg_match('/(?<![\p{L}])(?:تسند|يسند|أسندت|أسند|إسناد)(?![\p{L}]).{0,60}?(?<![\p{L}])(?:إلى|لـ|لشركة|لتحالف)/u', $t) && preg_match($money, $t)) return true;
        if (preg_match('/(?<![\p{L}])(?:عقد|عقود|عقدين)ا?\s+جديد/u', $t) && preg_match($money, $t)) return true;
        if (preg_match('/(?<![\p{L}])(?:تفوز|يفوز|فازت|فاز|فوز|فوزها|فوزه|تظفر|يظفر|ظفرت|تحصد|تقتنص|تنال|تحصل على|يحصل على|حصلت على|حصل على|تمنح|يمنح|منحت|منح|تسند|يسند|أسندت|إسناد)(?![\p{L}])(?:\s+\S+){0,6}?\s+[«"]?' . $pre . $deal . '(?![\p{L}])/u', $t)) return true;
        // توقيع عقد: فقط مع قيمة مالية أو كلمة تدل على مشروع، حتى لا تدخل عقود اللاعبين والرعايات
        if (preg_match('/(?<![\p{L}])(?:توقع|يوقع|وقعت|وقع|توقيع|تبرم|يبرم|أبرمت|إبرام)(?![\p{L}])(?:\s+\S+){0,3}?\s+(?:ال)?(?:عقدين|عقد|عقود)ا?(?![\p{L}])/u', $t)
            && preg_match('/\d[\d.,]*\s*(?:مليون|مليار|ألف|ملايين)|مشروع|توريد|إنشاء|تنفيذ|تشغيل|صيانة|مقاولات|توسعة|بناء|تصميم/u', $t)) return true;
        return false;
    }
    if (preg_match('/\b(?:of the year|awards? (?:ceremony|night|gala|winners?|shortlist|finalists?|nominees?|nominations?|season|show)|winners? (?:announced|revealed|named)|prize|trophy|medal|award (?:miles|flights?|seats?|availability|space|redemptions?|tickets?|charts?|travel)|avios|qsuites?|mou|memorandum|fined?|lawsuit|sues?|court|tribunal|damages|compensation|player|striker|midfielder|goalkeeper|footballer|coach|transfer|peace deal|trade deal|ceasefire|hostage|nuclear deal|plea deal|record deal|book deal|delay(?:s|ed)?|postpone[sd]?|cancel(?:s|led|ed|lation)?|scrap(?:s|ped)?|set to award|to be awarded|expected to award|plans? to award)\b/i', $t)) return false;
    $deal = '(?:contracts?|subcontracts?|deals?|orders?|tenders?|packages?|EPC|LoA|letter of award|purchase order|framework agreement|mandate|projects?)';
    if (preg_match('/\b(?:wins?|won|secures?|secured|bags?|bagged|lands?|landed|clinch(?:es|ed)?|scoops?|nabs?|snags?|awarded|picks? up|receives?|received|gets)\b.{0,90}\b' . $deal . '\b/i', $t)) return true;
    if (preg_match('/\bawards?\b.{0,90}\b' . $deal . '\b|\b' . $deal . '\s+awards?\b|\b' . $deal . '\s+awarded\b/i', $t)) return true;
    if (preg_match('/\b(?:signs?|signed|inks?|inked)\b.{0,50}\b(?:contracts?|deal|agreement)\b/i', $t) && preg_match('/[$€£]\s?\d|\d[\d.,]*\s*(?:million|billion|bn|mn|m)\b|\b(?:SAR|AED|QAR|KWD|OMR|BHD|USD)\b|\b(?:EPC|construction|supply|build|project)\b/i', $t)) return true;
    return false;
}

/** يستخرج الشركة الفائزة والجهة من عنوان الخبر بأنماط شائعة (أفضل جهد). */
function taws_guess(string $t): array
{
    $w = ''; $c = '';
    if (preg_match('/(?:ترسية|إرساء|ترسي|يرسي|ترسيه)[^،.]*?(?:على|لـ|ل)\s*(?:شركة|تحالف|مجموعة)\s+([^،.\-–|]{3,60})/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/(?:شركة|مجموعة)\s+([^،.\-–|]{3,50})\s+(?:تفوز|تحصل|تظفر|توقع)/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/^([A-Z][\w&.\' -]{2,50}?)\s+(?:wins|awarded|secures|bags|lands|clinches)\b/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/awards?\s+.{0,80}?\s+(?:contract|deal|project)s?\s+to\s+([A-Z][\w&.\' -]{2,50})/u', $t, $m)) $w = trim($m[1]);
    if (preg_match('/^([^،:\-–|]{3,60}?)\s+(?:ترسي|يرسي|تُرسي|يُرسي)/u', $t, $m)) $c = trim($m[1]);
    elseif (preg_match('/^([A-Z][\w&.\' -]{2,50}?)\s+awards?\b/u', $t, $m)) $c = trim($m[1]);
    return ['winner' => mb_substr($w, 0, 120), 'client' => mb_substr($c, 0, 120)];
}

function taws_gnews_queries(): array
{
    return [
        ['q' => 'ترسية عقد مشروع when:7d', 'hl' => 'ar', 'gl' => 'SA', 'ceid' => 'SA:ar'],
        ['q' => 'ترسية مناقصة when:7d', 'hl' => 'ar', 'gl' => 'SA', 'ceid' => 'SA:ar'],
        ['q' => 'إرساء عقد الإمارات OR قطر OR الكويت OR عمان OR البحرين when:7d', 'hl' => 'ar', 'gl' => 'AE', 'ceid' => 'AE:ar'],
        ['q' => 'contract awarded Saudi OR UAE OR Qatar OR Kuwait OR Oman OR Bahrain when:7d', 'hl' => 'en', 'gl' => 'AE', 'ceid' => 'AE:en'],
        ['q' => '"wins contract" GCC OR Saudi OR Dubai when:7d', 'hl' => 'en', 'gl' => 'SA', 'ceid' => 'SA:en'],
    ];
}

/** أخبار Google (RSS). */
function taws_gnews_rows(): array
{
    $rows = []; $seen = [];
    foreach (taws_gnews_queries() as $i => $q) {
        if ($i) usleep(600000);
        $u = 'https://news.google.com/rss/search?' . http_build_query(['q' => $q['q'], 'hl' => $q['hl'], 'gl' => $q['gl'], 'ceid' => $q['ceid']]);
        $ch = function_exists('net_curl_init') ? net_curl_init($u) : curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (compatible; AwardsBot/1.0)']]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || !is_string($raw) || $raw === '') continue;
        $prev = libxml_use_internal_errors(true); $x = simplexml_load_string($raw); libxml_use_internal_errors($prev);
        if (!$x || !isset($x->channel->item)) continue;
        foreach ($x->channel->item as $it) {
            $title = trim(html_entity_decode((string)$it->title, ENT_QUOTES | ENT_HTML5, 'UTF-8')); $link = trim((string)$it->link);
            $srcName = trim((string)$it->source);
            if ($srcName !== '' && mb_substr($title, -mb_strlen(' - ' . $srcName)) === ' - ' . $srcName) $title = trim(mb_substr($title, 0, -mb_strlen(' - ' . $srcName)));
            if ($title === '' || $link === '') continue;
            // لازم يكون خبر ترسية فعلًا، ومن منطقتنا: الاستعلام الإنجليزي يعيد أخبارًا من أي بلد
            if (!taws_is_award($title)) continue;
            if ($q['hl'] === 'en' && !taws_regional($title . ' ' . $srcName)) continue;
            $k = mb_strtolower(preg_replace('/\W+/u', '', $title));
            if (isset($seen[$k])) continue; $seen[$k] = 1;
            $ts = strtotime((string)$it->pubDate) ?: time();
            $g = taws_guess($title);
            [$co, $val] = taws_fix($title, taws_title_country($title) ?: (taws_country($srcName) ?: $q['gl']), '');
            $rows[] = ['ext' => (int)sprintf('%u', crc32($k)), 'country' => $co, 'title' => $title, 'client' => $g['client'], 'winner' => $g['winner'],
                'sector' => $srcName !== '' ? $srcName : t('أخبار'), 'value' => $val, 'awarded' => date('Y-m-d H:i:s', $ts), 'published' => date('Y-m-d H:i:s', $ts), 'url' => $link];
        }
    }
    return $rows;
}

/** ترسيات اعتماد التي جمعها الحصّاد المجاني (منشورة علنًا على المنصة). */
function taws_etimad_rows(int $days = 120): array
{
    $rows = [];
    try {
        $st = db()->query("SELECT ref, tender_name, agency, activity, url, published_at, winner, award_sar, MAX(id) mid FROM tender_awards
            WHERE winner <> '' AND (published_at IS NULL OR published_at >= NOW() - INTERVAL " . max(7, $days) . " DAY) GROUP BY ref, winner, tender_name, agency, activity, url, published_at, award_sar ORDER BY mid DESC LIMIT 600");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = ['ext' => (int)sprintf('%u', crc32((string)$r['ref'] . '|' . mb_strtolower(trim((string)$r['winner'])))), 'country' => 'SA', 'title' => (string)$r['tender_name'],
                'client' => (string)$r['agency'], 'winner' => (string)$r['winner'], 'sector' => (string)$r['activity'],
                'value' => (float)$r['award_sar'] > 0 ? number_format((float)$r['award_sar']) . ' ' . t('ر.س') : '', 'awarded' => (string)($r['published_at'] ?? ''), 'published' => (string)($r['published_at'] ?? ''), 'url' => (string)$r['url']];
        }
    } catch (Throwable $e) {}
    return $rows;
}

/** منافسة من صفحة المنافسات عُرف من رست عليه: صف لكل شركة فائزة. المفتاح (الرقم المرجعي + الفائز) يمنع التكرار مهما أُعيد. */
function taws_from_tender(array $t): int
{
    $rows = array_filter(tb_rows((int)$t['id']), fn($b) => (int)$b['win'] === 1); if (!$rows) return 0;
    $w = []; foreach ($rows as $b) { $k = $b['ckey']; if (!isset($w[$k])) $w[$k] = ['n' => trim((string)$b['company']), 'v' => 0.0]; $w[$k]['v'] += (float)($b['awarded'] ?? $b['amount'] ?? 0); }
    $it = []; $ref = trim((string)$t['ref']) !== '' ? (string)$t['ref'] : 't' . (int)$t['id'];
    foreach ($w as $x) $it[] = ['ext' => (int)sprintf('%u', crc32($ref . '|' . mb_strtolower($x['n']))), 'country' => strtoupper((string)($t['country'] ?? 'SA')) ?: 'SA', 'title' => (string)$t['name'], 'client' => (string)$t['agency'], 'winner' => $x['n'], 'sector' => (string)$t['activity'],
        'value' => $x['v'] > 0 ? rtrim(rtrim(number_format($x['v'], 2), '0'), '.') . ' ريال' : '', 'awarded' => (string)$t['deadline'], 'published' => (string)($t['published_at'] ?? ''), 'url' => tnd_src_url($t)];
    $r = tnd_awards_ingest($it, 'etimad'); $d = json_encode(['facts' => [], 'scope' => '', 'story' => [], 'sources' => [], 'tid' => (int)$t['id']]);
    $u = db()->prepare("UPDATE gcc_awards SET detail = ? WHERE src = 'etimad' AND ext_id = ?"); foreach ($it as $x) $u->execute([$d, $x['ext']]);
    return (int)$r['new'];
}

/** صفحات الترسية المسجّلة لمنافسة من اعتماد: [[الفائز، الرابط]] (بالمفتاح نفسه الذي حُفظت به) */
function taws_of_tender(int $tid): array
{
    $q = db()->prepare("SELECT id, ref, src FROM tenders WHERE id = ?"); $q->execute([$tid]); $t = $q->fetch(PDO::FETCH_ASSOC); if (!$t) return [];
    $ref = trim((string)$t['ref']) !== '' ? (string)$t['ref'] : 't' . (int)$t['id']; $x = [];
    foreach (tb_rows($tid) as $b) if ((int)$b['win'] === 1) $x[(int)sprintf('%u', crc32($ref . '|' . mb_strtolower(trim((string)$b['company']))))] = 1; if (!$x) return [];
    $x = array_slice(array_keys($x), 0, 30); $s = db()->prepare("SELECT id, winner FROM gcc_awards WHERE src = 'etimad' AND ext_id IN (" . implode(',', array_fill(0, count($x), '?')) . ') ORDER BY id'); $s->execute($x);
    return array_map(fn($r) => [(string)$r['winner'], url('tender_awards', ['id' => (int)$r['id']])], $s->fetchAll(PDO::FETCH_ASSOC));
}

/** كل المنافسات المُرساة المعروف فائزها، ومنها ما سبق جمعه قبل هذه الميزة */
function taws_from_tenders(): int
{
    tb_db(); $n = 0; $at = (string)setting('taws_tenders_at', '2000-01-01 00:00:00');
    $st = db()->prepare('SELECT * FROM tenders WHERE bids_st = 2 AND bids_at >= ? ORDER BY bids_at LIMIT 3000'); $st->execute([date('Y-m-d H:i:s', strtotime($at) - 7200)]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) { try { $n += taws_from_tender($t); $at = max($at, (string)$t['bids_at']); } catch (Throwable $e) {} }
    save_setting('taws_tenders_at', $at); return $n;
}

/** سحب كل المصادر الإضافية. */
/** يحذف ما هو محفوظ من قبل حتى لا يُكتب فوق الترجمة والتعريب. */
function taws_only_new(array $rows, string $src): array
{
    if (!$rows) return [];
    try { $st = db()->prepare('SELECT ext_id FROM gcc_awards WHERE src = ?'); $st->execute([$src]); $have = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $e) { return $rows; }
    return array_values(array_filter($rows, function ($r) use ($have) { return !isset($have[(int)$r['ext']]); }));
}

/** يتحقق من ناتج التعريب قبل حفظه: لا قيم وهمية، ولا جهة تساوي الفائز، ولا ملخص غير عربي؛ ويخفي ما ليس ترسية أو ما هو خارج المنطقة.
 *  $orig العنوان الأصلي كما جاء من المصدر، و$cc0 الدولة المخمَّنة عند السحب. */
function taws_enrich_clean(array $a, string $orig, string $cc0): array
{
    $one = fn($v) => is_scalar($v) ? trim((string)preg_replace('/\s+/u', ' ', (string)$v)) : '';
    $title = $one($a['title'] ?? ''); if ($title === '' || !preg_match('/\p{Arabic}/u', $title)) $title = $orig; // نطلب عنوانًا عربيًّا: إن عاد غير ذلك نبقي الأصل
    $client = taws_blank($one($a['client'] ?? '')); $winner = taws_blank($one($a['winner'] ?? '')); $value = taws_blank($one($a['value'] ?? ''));
    if ($client !== '' && $winner !== '' && array_intersect(taws_keys($client), taws_keys($winner))) $client = ''; // الاسم نفسه في الحقلين: المعلِن هو الفائز غالبًا
    if ($value !== '' && !preg_match('/\d|مليون|مليار|ألف|million|billion/iu', $value)) $value = '';
    $sum = is_array($a['summary'] ?? null) ? implode("\n", array_map('strval', $a['summary'])) : (string)($a['summary'] ?? '');
    $story = array_values(array_filter(array_map('trim', preg_split('/\n+/u', $sum) ?: []), fn($p) => $p !== '' && preg_match('/\p{Arabic}/u', $p)));
    $cc = strtoupper(substr((string)preg_replace('/[^A-Za-z]/', '', $one($a['country'] ?? '')), 0, 2)); $cue = taws_country($orig);
    if ($cc === '' || (!in_array($cc, taws_region(), true) && $cue !== '')) $cc = $cue !== '' ? $cue : ($cc !== '' ? $cc : $cc0); // في العنوان ما يدل على دولة من منطقتنا: هي الأصدق
    if (($tc = taws_in_country($orig)) !== '') $cc = $tc === '-' ? '' : $tc; elseif ((string)$cc === '') $cc = taws_title_country($orig); if ($value === '') $value = taws_title_value($orig);
    $aw = $a['award'] ?? true; $isAward = !($aw === false || $aw === 0 || in_array(mb_strtolower($one($aw)), ['false', '0', 'no', 'لا'], true));
    $hidden = (!$isAward || ($cc !== '' && !in_array($cc, taws_region(), true))) ? 1 : 0;
    return ['title' => $title, 'country' => $cc, 'client' => $client, 'winner' => $winner, 'value' => $value, 'story' => $story, 'hidden' => $hidden];
}

/** يعرّب أخبار Google بالذكاء الاصطناعي: عنوان عربي، الدولة، الجهة، الفائز، القيمة، وملخص للخبر. */
function taws_enrich(int $max = 60, int $first = 0): int // $first: الخبر المفتوح الآن يُعالج قبل غيره
{
    if (!function_exists('tnd_ai_on') || !tnd_ai_on()) return 0; // مفتاح الذكاء الاصطناعي في صفحة المنافسات مغلق: لا نصرف من رصيد الشركة شيئًا
    $done = 0;
    tnd_awards_ensure();
    try { $rows = db()->query("SELECT id, title, sector, country FROM gcc_awards WHERE src = 'gnews' AND hidden = 0 AND (detail IS NULL OR detail = '') ORDER BY id = " . $first . " DESC, id DESC LIMIT " . (int)$max)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return 0; }
    foreach (array_chunk($rows, 15) as $chunk) {
        $list = [];
        foreach ($chunk as $r) $list[] = ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'source' => (string)$r['sector']];
        $prompt = "أنت محرر أخبار عقود ومناقصات في الخليج. لكل خبر في القائمة أعد كائن JSON فيه:\n"
            . "id (كما هو)، award (true إن كان الخبر عن ترسية عقد أو مشروع أو مناقصة أو فوز شركة بعقد فعلي؛ و false إن كان غير ذلك: جوائز تكريم، مذكرة تفاهم، تمويل أو قرض، دعوة أو تصريح سياسي، رياضة، تأجيل ترسية أو إلغاؤها، عروض سفر)، "
            . "title (عنوان عربي فصيح واضح؛ ترجمه إن كان بالإنجليزية)، country (رمز الدولة التي يُنفَّذ فيها العقد: SA أو AE أو QA أو KW أو OM أو BH، أو EG أو JO أو غيرها برمز ISO من حرفين؛ استنتجه من الجهة والمدن والسياق)، "
            . "client (الجهة المالكة للمشروع بالعربية)، winner (الشركة الفائزة بالعربية مع الاسم اللاتيني بين قوسين إن وُجد)، value (قيمة العقد مع العملة بالعربية)، "
            . "summary (فقرتان قصيرتان بالعربية الفصحى تشرحان الخبر من العنوان دون اختراع أرقام أو تفاصيل غير موجودة).\n"
            . "القواعد: اكتب كل القيم بالعربية. إن لم يُذكر الفائز أو الجهة أو القيمة في العنوان فاترك الحقل نصًّا فارغًا \"\"، ولا تكتب «غير محدد» ولا Not specified. الجهة المالكة غير الشركة الفائزة: لا تكرر الاسم نفسه في الحقلين.\n"
            . "أعد مصفوفة JSON فقط دون أي نص آخر.\n\n" . json_encode($list, JSON_UNESCAPED_UNICODE);
        try { $r = ai_chat([['role' => 'user', 'content' => $prompt]], 3500, 'tenders'); } catch (Throwable $e) { break; }
        $txt = (string)($r['text'] ?? '');
        if (!preg_match('/\[.*\]/su', $txt, $m)) continue;
        $arr = json_decode($m[0], true); if (!is_array($arr)) continue;
        $up = db()->prepare('UPDATE gcc_awards SET title = ?, country = ?, client = ?, winner = ?, value_text = ?, detail = ?, hidden = ? WHERE id = ? AND src = \'gnews\'');
        $byId = []; foreach ($chunk as $c) $byId[(int)$c['id']] = $c;
        foreach ($arr as $a) {
            if (!is_array($a)) continue;
            $id = (int)($a['id'] ?? 0); if (!isset($byId[$id])) continue;
            $o = $byId[$id]; $x = taws_enrich_clean($a, (string)$o['title'], (string)$o['country']);
            $det = ['facts' => [], 'scope' => '', 'story' => $x['story'], 'sources' => $o['sector'] ? [(string)$o['sector']] : []];
            $up->execute([mb_substr($x['title'], 0, 600), $x['country'], mb_substr($x['client'], 0, 400) ?: null, mb_substr($x['winner'], 0, 600) ?: null,
                mb_substr($x['value'], 0, 300) ?: null, json_encode($det, JSON_UNESCAPED_UNICODE), $x['hidden'], $id]);
            $done++;
        }
    }
    return $done;
}

function taws_pull_extra(): array
{
    $out = [];
    try { $out['gnews'] = tnd_awards_ingest(taws_only_new(taws_gnews_rows(), 'gnews'), 'gnews'); } catch (Throwable $e) { $out['gnews'] = ['error' => $e->getMessage()]; }
    try { $out['etimad'] = tnd_awards_ingest(taws_only_new(taws_etimad_rows(), 'etimad'), 'etimad'); $out['etimad']['new'] += taws_from_tenders(); } catch (Throwable $e) { $out['etimad'] = ['error' => $e->getMessage()]; }
    try { $b = taws_bh_tick(); if ($b) $out['bahrain'] = $b; } catch (Throwable $e) { $out['bahrain'] = ['error' => $e->getMessage()]; }
    $out['enriched'] = taws_enrich();
    save_setting('awards_extra_at', gmdate('c'));
    return $out;
}
/** يومي: مرة كل 6 ساعات على الأكثر. */
function taws_tick(): array
{
    $at = strtotime((string)setting('awards_extra_at', '')) ?: 0;
    if ($at > time() - 6 * 3600) { taws_enrich(30); $b = taws_bh_scan_finish(); return $b ? ['bahrain' => $b] : []; }
    return taws_pull_extra();
}

/* ---------- مجلس المناقصات البحريني: تقرير الترسيات الشهري الرسمي (PDF نصي) ---------- */

/** نص عربي مأخوذ من PDF بترتيبه المرئي: يُعاد إلى ترتيب القراءة وحروفه العادية */
function taws_bh_ar(string $s): string
{
    if (!preg_match('/[\x{0600}-\x{06FF}\x{FB50}-\x{FEFF}]/u', $s)) return $s;
    $s = strtr(implode('', array_reverse(preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY))), ['(' => ')', ')' => '(']);
    if (class_exists('Normalizer')) $s = (string)Normalizer::normalize($s, Normalizer::FORM_KC);
    $s = strtr($s, ['ی' => 'ي', 'ھ' => 'ه', 'ک' => 'ك', 'ـ' => '']);
    return preg_match('/^(?:\S{1,2} ){2,}\S{1,2}$/u', $s) ? str_replace(' ', '', $s) : $s; // حروف متباعدة: ع ر ا د
}

/** أسطر متقاربة من أعلى إلى أسفل كنص واحد. يتوقف عند أول فراغ كبير */
function taws_bh_text(array $k, float $gap = 11.5): string
{
    usort($k, fn($a, $b) => $b[1] <=> $a[1]); $ln = []; $y = null;
    foreach ($k as $t) { if ($y !== null && $y - $t[1] > $gap) break; if ($y === null || $y - $t[1] > 1.5) { $ln[] = []; $y = $t[1]; } if ($t[2] !== '.') $ln[count($ln) - 1][] = $t; }
    $o = [];
    foreach ($ln as $l) { $ar = (bool)array_filter($l, fn($t) => preg_match('/[\x{0600}-\x{06FF}\x{FB50}-\x{FEFF}]/u', $t[2])); usort($l, fn($a, $b) => $ar ? $b[0] <=> $a[0] : $a[0] <=> $b[0]); $o[] = implode(' ', array_map(fn($t) => taws_bh_ar($t[2]), $l)); }
    return trim((string)preg_replace(['/\s+/u', '/ ([.,،)])/u', '/\(\s+/u', '/\((\d+) \(/u', '/(^|\s)ا ل(?=\p{L})/u', '/(^|\s)(الإ|الأ|الا) (?=\p{L})/u'], [' ', '$1', '(', '($1)', '$1ال', '$1$2'], implode(' ', $o)), " .\t");
}

/** أسطر عربية كُتبت في الملف حرفًا حرفًا بلا موضع: نعرف مكانها من جيرانها في ترتيب الكتابة، ونعطيها موضعًا في خليتها */
function taws_bh_place(array $toks): array
{
    $o = []; $run = null; // [س، ص، نص] أو سطر بلا موضع: [null, null, نص]
    foreach ($toks as [$x, $y, $t]) {
        if ($y >= 1) { if ($run) { $o[] = [null, null, $run]; $run = null; } if (trim($t) !== '' && $y > 20) $o[] = [$x, $y, trim($t)]; continue; }
        if ($x == 0 && trim($t) === '') { if ($run) $o[] = [null, null, $run]; $run = []; continue; } $run[] = [$x, $t];
    }
    if ($run) $o[] = [null, null, $run]; $n = count($o); $out = [];
    foreach ($o as &$l) if ($l[0] === null) { usort($l[2], fn($a, $b) => $a[0] <=> $b[0]); $l[2] = trim((string)preg_replace('/\s+/u', ' ', implode('', array_map(fn($c) => $c[1], $l[2])))); } unset($l);
    $sec = '/^(?:الخدمات|والمزايدات|والاستثمار|المواد|والمعدات|المواد والمعدات|الإنشاءات|والاستشارات|الهندسية|النفط|الطيران)$/u'; $typ = '/^(?:مناقصة|ممارسة|مزايدة|تجديد|تمديد|أمر|تغييري|أمر تغييري)$/u'; $skip = '/^(?:عملات أخرى|دينار بحريني|العطاء الفائز|القطاع|الموضوع|النوع|رقم المناقصة|رقم|المناقصة|م المناقصة|#)$|^مجموع الترسيات|^المجموع|البحريني:|^بالدينار|^تقرير/u';
    $col = fn($t) => $t[0] === null ? '' : ($t[0] > 530 ? 'ser' : ($t[0] >= 460 ? 'no' : ($t[0] >= 405 ? 'typ' : ($t[0] >= 300 ? 'sub' : (preg_match('/^\d{1,2}$|^#$/', $t[2]) ? 'idx' : ($t[0] >= 250 ? 'sec' : ($t[0] >= 125 && !preg_match('/^[\d,]+\.\d+/', $t[2]) ? 'win' : 'amt')))))));
    for ($i = 0; $i < $n; $i++) {
        if ($o[$i][0] !== null) { $out[] = $o[$i]; continue; }
        $t = $o[$i][2]; $r = taws_bh_ar($t); if ($r === '' || preg_match($skip, $r) || preg_match($sec, $r)) continue;
        $k = 1; for ($j = $i + 1; $j < $n && ($o[$j][0] === null); $j++) if (!preg_match($sec, taws_bh_ar($o[$j][2])) && !preg_match($typ, taws_bh_ar($o[$j][2])) && !preg_match($skip, taws_bh_ar($o[$j][2]))) $k++;
        if ($j >= $n) continue; $nc = $col($o[$j]); $g = 8.7;
        $b = 1; for ($h = $i - 1; $h >= 0 && $o[$h][0] === null; $h--) { $q = taws_bh_ar($o[$h][2]); if (!preg_match($sec, $q) && !preg_match($typ, $q) && !preg_match($skip, $q)) $b++; } $pv = $h >= 0 ? $o[$h] : null; $pc = $pv ? $col($pv) : '';
        $sy = null; for ($h = $j; $h < $n; $h++) if ($o[$h][0] !== null && $col($o[$h]) === 'ser') { $sy = $o[$h][1]; break; }
        if ($o[$j][2] === '#') { $out[] = [440, $o[$j][1] + 16, $t]; continue; } // اسم الجهة فوق جدولها
        if (preg_match($typ, $r)) { if ($sy !== null) $out[] = [425, $sy - (str_starts_with($r, 'تغييري') ? $g : 0), $t]; continue; }
        if ($nc === 'sub') $out[] = [350, $o[$j][1] + $g * $k, $t];
        elseif ($nc === 'idx' || $nc === 'win') $out[] = [160, $nc === 'win' ? $o[$j][1] + $g * $k : ($pc === 'win' ? $pv[1] - $g * $b : $o[$j][1] - $g * ($b - 1)), $t];
        elseif (in_array($nc, ['typ', 'no', 'ser'], true) && $sy !== null) $out[] = [350, $pc === 'sub' ? $pv[1] - $g * $b : $sy - $g * ($b - 1), $t];
    }
    return $out;
}

/**
 * صفوف التقرير من مواقع نصوصه: $pages = لكل صفحة قائمة [س، ص، نص].
 * التمديد والتجديد وأوامر التغيير ليست ترسيات جديدة فلا تُؤخذ، وما لا يُقرأ بوضوح يُترك فارغًا ولا يُخمَّن.
 */
function taws_bh_rows(array $pages): array
{
    $rows = []; $cli = ''; $cur = null; $tail = '';
    foreach ($pages as $toks) {
        $lost = 0; foreach ($toks as $t) if ($t[1] < 1 && preg_match('/\p{Arabic}/u', $t[2])) $lost++;
        $toks = taws_bh_place($toks); $ev = [];
        foreach ($toks as $t) {
            if ($t[0] > 530 && $t[2] === '#') $ev[] = [$t[1], 'h']; elseif ($t[0] > 530 && preg_match('/^\d{1,3}$/', $t[2])) $ev[] = [$t[1], 't']; elseif ($t[0] > 232 && $t[0] < 268 && preg_match('/^\d{1,2}$/', $t[2])) $ev[] = [$t[1], 'w'];
        }
        usort($ev, fn($a, $b) => $b[0] <=> $a[0]); $n = count($ev); $low = $n ? $ev[$n - 1][0] : 999;
        foreach ($ev as $i => [$y, $k]) {
            $end = 20; for ($j = $i + 1; $j < $n; $j++) if ($ev[$j][1] === $k || $ev[$j][1] === 'h') { $end = $ev[$j][0] + 5; break; }
            $box = fn(float $x1, float $x2) => array_values(array_filter($toks, fn($t) => $t[0] >= $x1 && $t[0] < $x2 && $t[1] <= $y + 1 && $t[1] > $end));
            if ($k === 'h') {
                $c = array_values(array_filter($toks, fn($t) => $t[0] > 300 && $t[1] > $y + 10 && $t[1] < $y + 21 && $t[0] < 530));
                if ($c) $cli = taws_bh_text($c); elseif ($tail !== '') $cli = $tail; $cur = null; $tail = '';
            } elseif ($k === 't') {
                $tt = taws_bh_text($box(300, 402)); $ty = taws_bh_text($box(405, 460)); $no = str_replace(' ', '', taws_bh_text($box(460, 530)));
                $cur = ['no' => $no, 'title' => $tt, 'type' => $ty, 'client' => $cli, 'sector' => $lost ? '' : taws_bh_text($box(250, 300))];
            } elseif ($cur) {
                $am = null; $usd = false; foreach ($toks as $t) if ($t[0] < 156 && abs($t[1] - $y) < 5) { if ($t[2] === 'USD') $usd = true; elseif (preg_match('/^([\d,]+\.\d{1,3})(\*?)$/', $t[2], $m) && (!$am || $m[2])) $am = [(float)str_replace(',', '', $m[1]), $m[2]]; }
                $nm = taws_bh_text(array_values(array_filter($box(125, 232), fn($t) => !preg_match('/^[\d,]+\.\d{1,3}\*?$/', $t[2]))));
                if (mb_strlen($nm) < 3 || $cur['no'] === '' || $cur['client'] === '') continue;
                $rows[] = ['client' => taws_bh_client($cur['client'])] + $cur + ['winner' => $nm, 'bhd' => $am && (!$usd || $am[1]) ? $am[0] : 0.0];
            }
        }
        $b = array_values(array_filter($toks, fn($t) => $t[0] > 380 && $t[0] < 530 && $t[1] < 80 && $t[1] < $low - 10 && preg_match('/\p{Arabic}/u', $t[2]))); // اسم الجهة في آخر الصفحة وجدولها في التالية
        $tail = $b && count(array_unique(array_map(fn($t) => (int)round($t[1]), $b))) === 1 ? taws_bh_text($b) : '';
    }
    return $rows;
}

/** اسم الجهة كما تكتبه بقية التقارير: بلا كلمات من رأس الجدول، وبالحروف التي سقطت في بعض الملفات */
function taws_bh_client(string $c): string
{
    $c = trim((string)preg_replace(['/^(?:الفائز|م المناقصة)\s+/u', '/\s+(?:فائز|ع|رقم ال ?مناقصة)$/u', '/(^|\s)(ال|و) (?=\p{L}{3})/u'], ['', '', '$1$2'], $c));
    return ['ران الخليج' => 'طيران الخليج', 'هيئة المعل الإلكترونية' => 'هيئة المعلومات والحكومة الإلكترونية', 'وزارة التنمية الاج' => 'وزارة التنمية الاجتماعية', 'مجلس التنمية الأقتصادية' => 'مجلس التنمية الاقتصادية',
        'وزارة العدل والشئون والأوقاف' => 'وزارة العدل والشئون الإسلامية والأوقاف', 'بابكو للاستكشاف والانتاج' => 'بابكو للاستكشاف والإنتاج'][$c] ?? $c;
}

/** تقارير الأشهر من صفحة المجلس: [رابط الملف => آخر يوم في شهره] */
function taws_bh_reports(string $html): array
{
    $mo = array_flip(['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december']); $o = [];
    if (preg_match_all('#class="product-name">([^<]+)</td>.*?href="(/MediaHandler/[^"]+\.pdf)"#is', $html, $m, PREG_SET_ORDER)) foreach ($m as $x)
        if (preg_match('/([a-z]+)\s+(20\d\d)\s*$/i', trim(html_entity_decode($x[1])), $d) && isset($mo[strtolower($d[1])])) $o[html_entity_decode($x[2])] = date('Y-m-t', mktime(12, 0, 0, $mo[strtolower($d[1])] + 1, 1, (int)$d[2]));
    return $o;
}

/** مرة في اليوم: كل تقرير جديد من آخر 12 شهرًا، ثلاثة في الجولة. التقرير المقروء لا يُعاد سحبه */
/** حفظ ترسيات تقرير واحد وتسجيل أنه قُرئ. $scan: قُرئ من صور ممسوحة، فيُذكر ذلك في صفحة الترسية */
function taws_bh_save(array $rows, string $u, bool $scan = false): int
{
    foreach ($rows as &$x) $x['value'] = $x['v'] > 0 ? rtrim(rtrim(number_format($x['v'], 3), '0'), '.') . ' دينار بحريني' : ''; unset($x); $n = 0;
    if ($rows) { $n = (int)tnd_awards_ingest(array_values($rows), 'bahrain')['new']; $up = db()->prepare("UPDATE gcc_awards SET detail = ? WHERE src = 'bahrain' AND ext_id = ?"); foreach ($rows as $x) $up->execute([json_encode(['facts' => $scan ? [['طريقة القراءة', 'قراءة آلية من تقرير ممسوح ضوئيًّا. راجع التقرير الرسمي قبل الاعتماد عليها.']] : [], 'scope' => '', 'story' => [], 'sources' => [], 'ref' => $x['no']], JSON_UNESCAPED_UNICODE), $x['ext']]); }
    $done = json_decode((string)setting('taws_bh_done', '[]'), true) ?: []; $done[$u] = count($rows); save_setting('taws_bh_done', json_encode($done, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); return $n;
}

/** صفوف القراءة الضوئية الموثوقة فقط: النوع مقروء، والجهة معروفة، ومجموع مبالغ الجهة يطابق المطبوع. يعيد [المقبول، عدد المحجوز] */
function taws_bh_scan_rows(array $in, string $day, string $url): array
{
    $rows = []; $held = 0;
    foreach ($in as $x) {
        $ty = (string)($x['type'] ?? ''); if ($ty !== '' && !preg_match('/مناقص|ممارس/u', $ty)) continue; // تجديد أو تمديد أو مزايدة
        $no = trim((string)$x['no']); $v = round((float)$x['bhd'], 3);
        if ($ty === '' || empty($x['client_known']) || empty($x['ok']) || !empty($x['odd']) || $v <= 0 || !preg_match('/\d{2}/', $no) || strlen($no) < 5 || strlen($no) > 26 || mb_strlen((string)$x['title']) < 8 || !preg_match('/\p{L}{3}/u', (string)$x['winner'])) { $held++; continue; }
        foreach ($rows as $q) if ($q['no'] === $no && $q['client'] === $x['client'] && $q['winner'] !== $x['winner']) { similar_text(mb_strtolower($q['winner']), mb_strtolower($x['winner']), $pc); if ($pc >= 95) { $x['winner'] = $q['winner']; break; } } // الفائز نفسه بحرف قُرئ خطأ
        $e = (int)sprintf('%u', crc32($day . '|' . $no . '|' . $x['client'] . '|' . mb_strtolower($x['winner']))); if (isset($rows[$e])) { $rows[$e]['v'] += $v; continue; }
        $rows[$e] = ['ext' => $e, 'v' => $v, 'country' => 'BH', 'title' => $x['title'], 'client' => $x['client'], 'winner' => $x['winner'], 'sector' => '', 'awarded' => $day, 'published' => $day, 'url' => $url, 'no' => $no];
    }
    return [$rows, $held];
}

function taws_bh_scan_note(string $day, string $url, int $n, int $held, bool $fail = false): void
{
    if ($fail) error_log('bahrain scan failed: ' . $day);
    save_setting('taws_bh_scan_last', json_encode(['day' => $day, 'url' => $url, 'n' => $n, 'held' => $held, 'fail' => $fail ? 1 : 0, 'at' => time()], JSON_UNESCAPED_SLASHES));
}
function taws_bh_scan_dir(): string { return UPLOADS_DIR . '/cache/bh_scan'; }
/** يبدأ قراءة تقرير مصوّر في الخلفية (نحو دقيقتين)، وتُحفظ النتيجة في التشغيل التالي. false إن لم تكن الأدوات مثبتة */
function taws_bh_scan_start(string $pdf, string $u, string $day, string $url, int $try = 1): bool
{
    if (!function_exists('shell_exec') || in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return false;
    if (count(array_filter(explode("\n", (string)@shell_exec('which python3 tesseract pdfimages setsid 2>/dev/null')))) < 4) return false;
    $d = taws_bh_scan_dir(); if (!is_dir($d) && !@mkdir($d, 0750, true)) return false; foreach (glob($d . '/*') ?: [] as $f) if (strncmp(basename($f), 'done-', 5)) @unlink($f);
    $k = ['clients' => [], 'winners' => []]; foreach (['client' => 'clients', 'winner' => 'winners'] as $c => $n) $k[$n] = db()->query("SELECT DISTINCT $c FROM gcc_awards WHERE src = 'bahrain' AND hidden = 0 AND $c <> '' AND (detail IS NULL OR detail NOT LIKE '%طريقة القراءة%') LIMIT 5000")->fetchAll(PDO::FETCH_COLUMN);
    if (!file_put_contents("$d/r.pdf", $pdf) || !file_put_contents("$d/known.json", json_encode($k, JSON_UNESCAPED_UNICODE))) return false;
    save_setting('taws_bh_scan', json_encode(['u' => $u, 'day' => $day, 'url' => $url, 'at' => time(), 'try' => $try], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @shell_exec('cd ' . escapeshellarg($d) . ' && TMPDIR=' . escapeshellarg($d) . ' setsid nohup nice -n 15 timeout 1500 python3 -I ' . escapeshellarg(dirname(__DIR__) . '/tools/bh_scan.py') . ' r.pdf known.json out.json > log.txt 2>&1 < /dev/null &'); return true;
}
/** يحفظ نتيجة القراءة إن انتهت. يعيد null إن لم تكن هناك قراءة جارية */
function taws_bh_scan_finish(): ?array
{
    $p = json_decode((string)setting('taws_bh_scan', ''), true); if (!$p) return null; $d = taws_bh_scan_dir(); $o = is_file("$d/out.json") ? json_decode((string)file_get_contents("$d/out.json"), true) : null; $fail = false;
    if (!$o) {
        if ($p['at'] > time() - 1800) return ['new' => 0, 'files' => 0, 'left' => 1]; // ما زالت تعمل
        error_log('bahrain scan: ' . mb_substr((string)@file_get_contents("$d/log.txt"), -300)); $pdf = $p['try'] < 2 ? (string)@file_get_contents("$d/r.pdf") : '';
        if ($pdf !== '' && taws_bh_scan_start($pdf, $p['u'], $p['day'], $p['url'], 2)) return ['new' => 0, 'files' => 0, 'left' => 1];
        $fail = true; $o = ['rows' => []];
    }
    [$rows, $held] = taws_bh_scan_rows((array)$o['rows'], $p['day'], $p['url']); $n = taws_bh_save($rows, $p['u'], true);
    taws_bh_scan_note($p['day'], $p['url'], count($rows), $held, $fail || !$o['rows']); save_setting('taws_bh_scan', '');
    if ($o['rows']) @rename("$d/out.json", "$d/done-" . $p['day'] . '.json'); // يبقى ما لم يُقبل للمراجعة
    foreach (glob($d . '/*') ?: [] as $f) if (is_file($f) && strncmp(basename($f), 'done-', 5)) @unlink($f); return ['new' => $n, 'files' => 1, 'left' => 0];
}

function taws_bh_tick(int $max = 3, bool $now = false): array
{
    $sc = taws_bh_scan_finish(); if ($sc) return $sc;
    if (!$now && strtotime((string)setting('taws_bh_at', '2000-01-01')) > time() - 20 * 3600) return [];
    save_setting('taws_bh_at', gmdate('Y-m-d H:i:s')); $h = 'https://www.tenderboard.gov.bh'; $r = ['new' => 0, 'files' => 0, 'left' => 0];
    $l = taws_bh_reports((string)(tdx_multi(['l' => $h . '/Tenders/AwardedTenders/'], 25)['l'] ?? '')); $done = json_decode((string)setting('taws_bh_done', '[]'), true) ?: [];
    $l = array_filter($l, fn($d, $u) => $d >= date('Y-m-d', strtotime('-12 months')) && !isset($done[$u]), ARRAY_FILTER_USE_BOTH); arsort($l);
    foreach (array_slice($l, 0, $max, true) as $u => $day) {
        $url = $h . str_replace(' ', '%20', $u); $b = tdx_multi(['f' => $url], 40)['f'] ?? null; if (!$b || strncmp($b, '%PDF', 4)) continue; // تعذّر الآن: نعود إليه غدًا
        $rows = []; $r['files']++;
        if (strlen($b) < 4e6 && is_file(__DIR__ . '/../vendor/autoload.php')) try { // الأكبر من ذلك صفحات ممسوحة ضوئيًّا بلا نص
            require_once __DIR__ . '/../vendor/autoload.php'; $pg = [];
            foreach ((new \Smalot\PdfParser\Parser())->parseContent($b)->getPages() as $p) { $k = []; foreach ($p->getDataTm() as $x) $k[] = [(float)$x[0][4], (float)$x[0][5], (string)$x[1]]; $pg[] = $k; }
            foreach (taws_bh_rows($pg) as $x) {
                if (!preg_match('/مناقصة|ممارسة/u', $x['type'])) continue; $e = (int)sprintf('%u', crc32($day . '|' . $x['no'] . '|' . $x['client'] . '|' . mb_strtolower($x['winner'])));
                if (isset($rows[$e])) { $rows[$e]['v'] += $x['bhd']; continue; }
                $rows[$e] = ['ext' => $e, 'v' => $x['bhd'], 'country' => 'BH', 'title' => $x['title'] !== '' ? $x['title'] : 'منافسة رقم ' . $x['no'], 'client' => $x['client'], 'winner' => $x['winner'], 'sector' => $x['sector'], 'awarded' => $day, 'published' => $day, 'url' => $url, 'no' => $x['no']];
            }
        } catch (Throwable $e) { error_log('bahrain awards: ' . $e->getMessage()); $rows = []; }
        if (!$rows) { // بلا نص: صفحات مصوّرة
            if (taws_bh_scan_start($b, $u, $day, $url)) { $r['left'] = 1; return $r; }
            taws_bh_scan_note($day, $url, 0, 0, true); continue; // لا يُسجَّل مقروءًا، فتُعاد المحاولة غدًا
        }
        $r['new'] += taws_bh_save($rows, $u);
    }
    $r['left'] = max(0, count($l) - $r['files']); return $r;
}
