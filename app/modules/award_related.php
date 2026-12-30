<?php
/* صفحة تفاصيل الترسية: القوائم ذات الصلة (ترسيات الشركة نفسها، ترسيات الجهة نفسها، منافسات مفتوحة لدى الجهة، القطاع، الدولة).
 * المطابقة بمفتاح مطبَّع للاسم، لأن الاسم نفسه يُكتب بصيغ مختلفة: «شركة المعمر لأنظمة المعلومات (MIS)» و«إم آي إس (MIS)». */

/** مفاتيح مطابقة لاسم شركة أو جهة: الاسم، وما بين القوسين إن كان اسمًا بديلًا (لا ملاحظة ولا اسم بلد). */
function taws_keys(?string $name): array
{
    static $memo = [];
    $name = trim((string)$name); if ($name === '') return [];
    if (isset($memo[$name])) return $memo[$name];
    $parts = [[$name, false]];
    if (preg_match('/^(.*?)\s*[\(（]([^()（）]{2,})[\)）]\s*$/u', $name, $m) && trim($m[1]) !== '') $parts = [[$m[1], false], [$m[2], true]];
    $out = [];
    foreach ($parts as [$p, $alias]) {
        $p = mb_strtolower($p);
        $p = (string)preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $p);
        $p = strtr($p, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ی' => 'ي', 'ة' => 'ه', 'ک' => 'ك', 'ؤ' => 'و', 'ئ' => 'ي']);
        $p = (string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $p);
        if ($alias) {
            // ملاحظة تحريرية أو اسم بلد بين قوسين ليس اسمًا بديلًا
            $w = preg_split('/\s+/u', trim($p), -1, PREG_SPLIT_NO_EMPTY);
            if (count($w) > 4 || array_intersect($w, ['بحسب', 'حسب', 'وفق', 'ضمن', 'عبر', 'من', 'مملوكه', 'تابعه', 'التابعه', 'احدي', 'فرع', 'عقد', 'الحزمه', 'الحزمتان', 'اداره', 'اعمال', 'المشتري', 'المستشار', 'مدينه', 'مجموعه', 'مملكه', 'سلطنه', 'المملكه', 'سابقا', 'formerly', 'subsidiary', 'part', 'unit', 'reportedly'])) continue;
            if (preg_match('/^(?:السعوديه|الامارات|الامارات العربيه المتحده|قطر|الكويت|عمان|البحرين|مصر|الاردن|العراق|دبي|ابوظبي|ابو ظبي|الشارقه|الرياض|جده|الدوحه|مسقط|المنامه|الصين|المانيا|الهند|تركيا|كوريا|اليابان|فرنسا|ايطاليا|اسبانيا|بريطانيا|امريكا|saudi arabia|ksa|uae|united arab emirates|qatar|kuwait|oman|bahrain|egypt|jordan|iraq|dubai|abu dhabi|riyadh|jeddah|doha|muscat|manama|china|germany|india|turkey|korea|south korea|japan|france|italy|spain|uk|usa|us)$/u', trim($p))) continue;
        }
        $p = (string)preg_replace('/(?<![\p{L}\p{N}])(?:شركه|مؤسسه|تحالف|the|company|co|ltd|llc|inc|corp|corporation|plc|pjsc|jsc|wll)(?![\p{L}\p{N}])/u', ' ', $p);
        $p = (string)preg_replace('/^ال/u', '', trim((string)preg_replace('/\s+/u', ' ', $p)));
        if (mb_strlen($p) >= 3) $out[$p] = 1;
    }
    if (count($memo) > 20000) $memo = [];
    return $memo[$name] = array_keys($out);
}

/** هل المفتاحان للاسم نفسه؟ تطابق تام، أو أحدهما بداية الآخر بكلمتين كاملتين على الأقل («نسما وشركاهم» و«نسما وشركاهم للمقاولات»). */
function taws_same(array $a, array $b): bool
{
    foreach ($a as $x) foreach ($b as $y) {
        if ($x === $y) return true;
        [$s, $l] = mb_strlen($x) <= mb_strlen($y) ? [$x, $y] : [$y, $x];
        if (mb_strpos($s, ' ') !== false && mb_strlen($s) >= 8 && mb_substr($l, 0, mb_strlen($s) + 1) === $s . ' ') return true;
    }
    return false;
}

/** قيمة العقد رقمًا (للمقارنة فقط): «941.35 مليون ريال» = 941350000 */
function taws_value_num(?string $v): float
{
    $v = strtr((string)$v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']); if (!preg_match('/(\d[\d,\.]*)/u', $v, $m)) return 0.0;
    $n = (float)str_replace(',', '', rtrim($m[1], '.,'));
    if (preg_match('/مليار|billion|(?<![a-z])bn\b/iu', $v)) $n *= 1e9; elseif (preg_match('/مليون|ملايين|million|(?<![a-z])mn?\b/iu', $v)) $n *= 1e6; elseif (preg_match('/ألف|الف|thousand/iu', $v)) $n *= 1e3;
    return $n;
}

/** قيمة العقد بالريال السعودي تقريبًا للترتيب والتصفية فقط. عملة لا نعرف سعرها الثابت = 0 (لا تُقارن) */
function taws_value_sar(?string $v, string $country = ''): float
{
    if (function_exists('mi_value') && ($x = mi_value($v, $country))) return round($x[0] * 3.75, 2); // حساب مركز المؤشرات نفسه: أول مبلغ بوحدته وعملته، لا رقم من مبلغ ووحدة من آخر
    if (preg_match('/مليار|مليون|ملايين|ملياري|billion|million|\(/iu', (string)$v)) return 0.0; // نص مركّب قرر الحساب أعلاه أنه ليس مبلغ عقد
    $n = taws_value_num($v); if ($n <= 0) return 0.0; $v = ' ' . (string)$v . ' ';
    static $m = ['/عماني|عُماني|omani|OMR|ر\.ع/iu' => 9.74, '/قطري|qatari|QAR|ر\.ق/iu' => 1.03, '/كويتي|kuwaiti|KWD|KD\b|د\.ك/iu' => 12.2, '/بحريني|bahraini|BHD|BD\b|د\.ب/iu' => 9.95,
        '/ريال سعودي|saudi|SAR|SR\b|ر\.س|﷼/iu' => 1.0, '/درهم(?! مغربي)|dirham|AED|Dhs?\b|د\.إ/iu' => 1.02, '/جنيه|دينار (?:أردني|اردني|عراقي|جزائري|تونسي|ليبي)|درهم مغربي|ليرة|روبية|يورو|استرليني|يوان|EUR|GBP|EGP|INR|MAD|IQD|€|£|₹/iu' => 0.0, '/دولار|dollar|USD|US\$|\$/iu' => 3.75];
    foreach ($m as $re => $r) if (preg_match($re, $v)) return $n * $r;
    $co = strtoupper($country); if (preg_match('/ريال|riyal|rial/iu', $v) && !in_array($co, ['QA', 'OM'], true)) return $n; // «ريال» في خبر عن الكويت أو الإمارات: سعودي لا عملة البلد
    if (preg_match('/دينار|dinar/iu', $v) && !in_array($co, ['KW', 'BH'], true)) return 0.0;
    $d = ['SA' => 1.0, 'AE' => 1.02, 'QA' => 1.03, 'KW' => 12.2, 'BH' => 9.95, 'OM' => 9.74][$co] ?? 0.0; // «ريال» أو «دينار» دون تحديد: عملة بلد العقد
    return $n * $d;
}

/** مفتاح الصفقة: الأخبار المختلفة عن الصفقة نفسها (الفائز نفسه والقيمة نفسها تقريبًا) تظهر مرة واحدة */
function taws_deal_key(array $r): string
{
    $n = ($r['src'] ?? '') === 'etimad' ? 0.0 : taws_value_num($r['value_text'] ?? '');
    if ($n > 0) { $e = (int)floor(log10($n)) - 2; return 'v' . (int)round($n / (10 ** $e)) . 'e' . $e; } // أول ثلاثة أرقام: 941.35 و941.3 و941 صفقة واحدة
    return 't' . mb_substr((string)preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string)($r['title'] ?? ''))), 0, 60);
}

/** القطاعات كمجموعة («الطاقة والمياه، النفط والغاز» قطاعان) */
function taws_sectors(?string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[،,]+/u', (string)$s) ?: []), 'strlen'));
}

/** القوائم ذات الصلة بترسية واحدة. تُمرَّر الترسية كما هي في القاعدة (قبل الترجمة). */
function taws_related(array $aw, int $cap = 12): array
{
    tnd_awards_ensure();
    $id = (int)$aw['id']; $src = (string)($aw['src'] ?? 'gcc'); $co = strtoupper(trim((string)($aw['country'] ?? '')));
    try { $all = db()->query("SELECT id, src, country, title, client, winner, sector, value_text, awarded_at, published_at FROM gcc_awards WHERE hidden = 0 ORDER BY COALESCE(awarded_at, published_at) DESC, id DESC LIMIT 8000")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return []; }
    $wk = taws_keys(taws_blank($aw['winner'] ?? '')); $ck = taws_keys(taws_blank($aw['client'] ?? '')); $me = taws_deal_key($aw); $secs = $src === 'gnews' ? [] : taws_sectors($aw['sector'] ?? '');
    $key = fn(array $r, string $f) => taws_keys(taws_blank($r[$f] ?? ''));
    $D = []; $dk = function (array $r) use (&$D) { $i = (int)$r['id']; return $D[$i] ?? ($D[$i] = taws_deal_key($r)); };
    $used = [$id => 1]; $groups = []; $dup = mi_award_dup(); $lead = $dup[$id] ?? $id; $same = [];
    foreach ($all as $r) { $rid = (int)$r['id']; if ($rid !== $id && ($dup[$rid] ?? $rid) === $lead) { $same[] = $r; $used[$rid] = 1; } } // أخبار أخرى عن الصفقة نفسها: قائمة مستقلة
    if ($same) $groups[] = ['k' => 'same', 'items' => array_slice($same, 0, 40), 'n' => count($same)];
    foreach ($dup as $i => $l) $used[$i] = 1; // وما عداها يظهر مرة واحدة بخبره الأصلي
    // خبر آخر عن الصفقة نفسها (العنوان نفسه، أو القيمة نفسها مع الفائز نفسه أو الجهة نفسها) ليس «ترسية أخرى»
    foreach ($all as $r) { $rid = (int)$r['id']; if ($rid === $id || $dk($r) !== $me) continue; if ($me[0] === 't' || ($wk && taws_same($wk, $key($r, 'winner'))) || ($ck && taws_same($ck, $key($r, 'client')))) $used[$rid] = 1; }
    // $claim: كل ما يطابق يُحجز لهذه القائمة حتى لا يتكرر في قائمة لاحقة، ولو لم يُعرض
    $pick = function (callable $test, bool $claim, int $max) use (&$used, $all, $dk) {
        $out = []; $seen = []; $n = 0;
        foreach ($all as $r) { $rid = (int)$r['id']; if (isset($used[$rid]) || !$test($r)) continue; if ($claim) $used[$rid] = 1; $k = $dk($r); if (isset($seen[$k])) continue; $seen[$k] = 1; $n++; if (count($out) < $max) { $out[] = $r; $used[$rid] = 1; } }
        return [$out, $n];
    };
    if ($wk) { [$it, $n] = $pick(fn($r) => taws_same($wk, $key($r, 'winner')), true, $cap); if ($it) $groups[] = ['k' => 'winner', 'items' => $it, 'n' => $n]; }
    if ($ck) { [$it, $n] = $pick(fn($r) => taws_same($ck, $key($r, 'client')), true, $cap); if ($it) $groups[] = ['k' => 'client', 'items' => $it, 'n' => $n]; }
    if ($secs) { [$it, $n] = $pick(fn($r) => $r['src'] !== 'gnews' && array_intersect($secs, taws_sectors($r['sector'])), false, 6); if ($it) $groups[] = ['k' => 'sector', 'items' => $it, 'n' => $n, 'label' => $secs[0]]; }
    $it = []; if ($co !== '') [$it, $n] = $pick(fn($r) => strtoupper((string)$r['country']) === $co, false, 6);
    if ($it) $groups[] = ['k' => 'country', 'items' => $it, 'n' => $n, 'co' => $co];
    else { [$it, $n] = $pick(fn($r) => true, false, 6); if ($it) $groups[] = ['k' => 'country', 'items' => $it, 'n' => $n, 'co' => '']; }
    return $groups;
}

/** منافسات مفتوحة الآن لدى الجهة نفسها، وإن قلّت فمنافسات مفتوحة في النشاط نفسه (لترسيات اعتماد). */
function taws_related_tenders(array $aw, int $cap = 8): array
{
    $out = []; $ck = taws_keys(taws_blank($aw['client'] ?? '')); $tid = (int)($aw['detail_arr']['tid'] ?? 0); $act = ($aw['src'] ?? '') === 'etimad' ? trim((string)($aw['sector'] ?? '')) : '';
    if (!$ck && $act === '') return $out;
    try {
        if (function_exists('tb_db')) tb_db();
        $st = db()->prepare('SELECT t.id, t.name, t.agency, t.branch, t.activity, t.deadline, t.country, m.status mark FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE ' . TND_ONE . ' AND t.deadline > NOW() ORDER BY t.deadline LIMIT 9000');
        $st->execute([(int)ws('id')]); $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return $out; }
    $a = []; $b = []; $seen = [];
    foreach ($rows as $t) {
        if ((int)$t['id'] === $tid || $t['mark'] === 'hidden') continue;
        $nk = mb_substr((string)preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string)$t['name'])), 0, 80) . '|' . $t['agency']; if (isset($seen[$nk])) continue;
        if ($ck && (taws_same($ck, taws_keys((string)$t['agency'])) || taws_same($ck, taws_keys((string)$t['branch'])))) { $seen[$nk] = 1; $a[] = $t; }
        elseif ($act !== '' && trim((string)$t['activity']) === $act) { $seen[$nk] = 1; $b[] = $t; }
    }
    if ($a) $out[] = ['k' => 'tenders', 'items' => array_slice($a, 0, $cap), 'n' => count($a)];
    if ($b && count($a) < 3) $out[] = ['k' => 'tenders_act', 'items' => array_slice($b, 0, 5), 'n' => count($b), 'label' => $act];
    return $out;
}
