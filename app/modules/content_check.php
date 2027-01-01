<?php
/**
 * فحوص نصوص خطة المحتوى وتنظيفها. كلها حسابية: لا تستدعي الذكاء الاصطناعي ولا تستهلك رصيدًا
 */

/** أرقام عربية وفارسية إلى لاتينية، وفواصل الآلاف تُحذف */
function cck_digits(string $s): string
{
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.', '٪' => '%']);
    return (string)preg_replace('/(?<=\d)[,٬](?=\d{3}(?!\d))/u', '', $s);
}

/** الأرقام التي تُعد ادعاءً: نسبة، مبلغ، عدد. ترجع [[النص كما كُتب, القيمة, هل هي نسبة]] */
function cck_claims(string $s, bool $all = false): array
{
    $s = cck_digits($s);
    $s = (string)preg_replace(['~https?://\S+|www\.\S+~iu', '/\S+@\S+/u', '/#\S+/u', '/\+\d[\d\s()-]{7,}\d/u', '/\b0\d{8,}\b/u', '~\b24\s*/\s*7\b~u', '/(?<![A-Za-z\d])[248][kK]\b/u', '/\b(?:ISO|IEC|IP|H\.|RFC|NIST|PCI|TLS|USB|Wi-?Fi|Windows|Office|Microsoft|CAT|Cat)[\s-]*\d[\d.:\/-]*/iu'], ' ', $s);
    $mul = ['ألف' => 1e3, 'الف' => 1e3, 'آلاف' => 1e3, 'k' => 1e3, 'thousand' => 1e3, 'مليون' => 1e6, 'ملايين' => 1e6, 'm' => 1e6, 'million' => 1e6, 'مليار' => 1e9, 'billion' => 1e9]; $o = [];
    $cur = 'ريال|ريالات|دولار|درهم|دينار|جنيه|SAR|USD|AED|KWD|EGP|\$|سنة|سنوات|عام|أعوام|عام[اً]+|years?|عميل|عملاء|شركة|شركات|مشروع|مشاريع|clients?|customers?|projects?|ضعف|أضعاف|دقيقة|دقائق|ثانية|ثوان|ساعة|ساعات|minutes?|seconds?|hours?|أداة|أدوات|tools?';
    if (preg_match_all('/(?<![A-Za-z\d.])(\d+(?:\.\d+)?)\s*(%|بالمئة|بالمائة|في المئة|في المائة|percent|ألف|الف|آلاف|مليون|ملايين|مليار|thousand|million|billion|[kKmM](?![\p{L}]))?\s*(\+)?\s*(' . $cur . ')?(?![\p{L}\d])/u', $s, $mm, PREG_SET_ORDER)) foreach ($mm as $m) {
        $u = mb_strtolower($m[2] ?? ''); $pct = in_array($u, ['%', 'بالمئة', 'بالمائة', 'في المئة', 'في المائة', 'percent'], true); $v = (float)$m[1] * ($mul[$u] ?? 1); $c = trim($m[4] ?? '');
        if (!$all) {
            if (!$pct && !isset($mul[$u]) && $c === '') { if ($v < 10) continue; if ($v >= 2024 && $v <= 2040 && floor($v) == $v && strlen($m[1]) === 4) continue; } // ترقيم، أو سنة حالية أو قادمة
            if (!$pct && $v < 3 && !isset($mul[$u])) continue;
        }
        $o[] = [trim($m[0]), $v, $pct];
    }
    $w = ['مليونا' => 2e6, 'مليوني' => 2e6, 'مليونين' => 2e6, 'مليونان' => 2e6, 'نصف مليون' => 5e5, 'ألفا' => 2e3, 'ألفي' => 2e3];
    if (preg_match_all('/(?<!\p{L})و?(مليونا|مليوني|مليونين|مليونان|نصف مليون|ألفا|ألفي)\s+(ريال|دولار|درهم|دينار|جنيه)/u', $s, $mm, PREG_SET_ORDER)) foreach ($mm as $m) $o[] = [trim($m[1] . ' ' . $m[2]), $w[$m[1]], false];
    return $o;
}

/** كل ما كتبته الشركة بنفسها في قاعدة معرفتها (دون الملخص الذي يكتبه الذكاء الاصطناعي) */
function cck_source(int $wid): string
{
    static $c = []; if (isset($c[$wid])) return $c[$wid];
    $t = []; $walk = function ($v) use (&$walk, &$t) { if (is_array($v)) foreach ($v as $x) $walk($x); elseif (is_scalar($v) && trim((string)$v) !== '') $t[] = trim((string)$v); };
    try { $walk(kb_get($wid)); $q = db()->prepare("SELECT LEFT(content, 300000) FROM kb_files WHERE workspace_id = ? AND enabled = 1 AND method <> 'auto_brief' ORDER BY id DESC LIMIT 40"); $q->execute([$wid]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) $t[] = (string)$x; } catch (Throwable $e) {}
    return $c[$wid] = implode("\n", $t);
}

/** فهرس الأرقام الموثقة: القيمة => مقتطف من المصدر. يُحفظ حتى تتغير قاعدة المعرفة */
function cck_index(int $wid): array
{
    static $c = []; if (isset($c[$wid])) return $c[$wid];
    $h = 'v1' . (function_exists('cpl_brief_hash') ? cpl_brief_hash($wid) : ''); $k = 'cck_ix_' . $wid; $s = json_decode((string)setting($k, ''), true);
    if (is_array($s) && ($s['h'] ?? '') === $h) return $c[$wid] = (array)$s['x'];
    return $c[$wid] = (function () use ($wid, $h, $k) {
        $x = cck_map(cck_source($wid)); if (count($x) > 1500) $x = array_slice($x, 0, 1500, true);
        save_setting($k, json_encode(['h' => $h, 'x' => $x], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); return $x; })();
}
function cck_key(float $v, bool $pct): string { return ($pct ? 'p' : 'n') . rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'); }
function cck_map(string $src): array
{
    $x = []; foreach (preg_split('/\R/u', $src) as $ln) { $ln = trim($ln); if ($ln === '' || !preg_match('/[\d٠-٩]|مليون|ألف/u', $ln)) continue;
        foreach (cck_claims($ln, true) as [$raw, $v, $pct]) { $ky = cck_key($v, $pct); if (isset($x[$ky])) continue; $p = mb_strpos(cck_digits($ln), $raw); $x[$ky] = trim(mb_substr($ln, max(0, (int)$p - 50), 130)); } }
    return $x;
}

/** رقم دولي انقلبت علامته: 966500000000+ يصير +966500000000، مع علامة اتجاه حتى لا ينقلب في النص العربي */
function cck_phones(string $s): string
{
    $s = (string)preg_replace('/(?<![\d+])(\d{9,15})\+(?!\d)/u', '+$1', $s);
    return (string)preg_replace('/(?<=[\p{Arabic}،]\s|[\p{Arabic}،]\s\()\+(?=\d{9,15}(?!\d))/u', "\u{200E}+", $s);
}
/** أرقام هاتف في المنشور لم ترد في ملف الشركة ولا في إعدادات الخطة */
function cck_phone_bad(string $txt, string $src): array
{
    $d = function ($s) { return (string)preg_replace('/(?<=\d)[\s().-]+(?=\d)/u', '', cck_digits($s)); }; $src = $d($src); $o = [];
    if (preg_match_all('/(?<!\d)\+?(\d{9,15})(?!\d)/u', $d($txt), $m)) foreach ($m[1] as $n) if (strpos($src, substr($n, -8)) === false) $o[$n] = $n;
    return array_values($o);
}

/** أرقام المنشور ومصدر كل رقم: [[الرقم, موثق؟, المقتطف]] */
function cck_facts(array $it, array $p, int $wid): array
{
    $car = ''; foreach ((array)($it['carousel'] ?? []) as $s) $car .= "\n" . ($s['title'] ?? '') . "\n" . ($s['body'] ?? '');
    $txt = ($it['linkedin'] ?? '') . "\n" . ($it['x'] ?? '') . "\n" . ($it['headline'] ?? '') . $car . "\n" . ($it['topic']['ig'] ?? ''); $cl = array_values(array_filter(cck_claims($txt), function ($c) { return $c[1] < 1e8 || $c[1] != floor($c[1]) || strlen((string)preg_replace('/\D/', '', cck_digits((string)$c[0]))) < 9; }));
    $ob = json_decode((string)($p['opts'] ?? ''), true) ?: []; $ph = preg_match('/\d[\d\s().-]{7,}\d/u', cck_digits($txt)) ? cck_phone_bad($txt, cck_source($wid) . "\n" . ($p['goal'] ?? '') . "\n" . ($ob['about'] ?? '') . "\n" . ($ob['cta'] ?? '')) : []; if (!$cl && !$ph) return [];
    static $own = []; $pid = (int)($p['id'] ?? 0); if (!isset($own[$pid])) { $o = json_decode((string)($p['opts'] ?? ''), true) ?: []; $own[$pid] = cck_map(($p['goal'] ?? '') . "\n" . ($o['about'] ?? '') . "\n" . ($o['audience'] ?? '') . "\n" . ($o['cta'] ?? '')); }
    $ix = cck_index($wid) + $own[$pid]; $o = [];
    foreach ($cl as [$raw, $v, $pct]) { $ky = cck_key($v, $pct); if (isset($o[$ky])) continue; $o[$ky] = [$raw, isset($ix[$ky]), (string)($ix[$ky] ?? '')]; }
    foreach ($ph as $n) $o['t' . $n] = [$n, false, ''];
    return array_values(array_slice($o, 0, 20));
}

const CCK_STORY = '/أحد عملائنا|إحدى عميلاتنا|عميل لدينا|عند عملائنا|قال لنا عميل|عملاؤنا (?:وفّروا|وفروا|حققوا|خفّضوا|خفضوا)|دراسة حالة|one of our (?:clients|customers)|a recent (?:client|customer)|our clients (?:saved|cut|achieved)|case study/iu';
/** قصة عميل أو نتيجة لم تُذكر في قاعدة المعرفة */
function cck_story(array $it, int $wid): bool
{
    $car = ''; foreach ((array)($it['carousel'] ?? []) as $s) $car .= "\n" . ($s['title'] ?? '') . "\n" . ($s['body'] ?? '');
    if (!preg_match(CCK_STORY, ($it['linkedin'] ?? '') . "\n" . ($it['x'] ?? '') . "\n" . ($it['topic']['ig'] ?? '') . $car)) return false;
    return !preg_match('/دراسة حالة|قصة نجاح|قصص نجاح|case stud|success stor|testimonial|شهادات العملاء/iu', cck_source($wid));
}

/** نص بلا وسوم ولا روابط، ثم عدد الحروف العربية واللاتينية */
function cck_letters(string $s): array
{
    $s = (string)preg_replace(['~https?://\S+~u', '/#\S+/u', '/\S+@\S+/u'], ' ', $s);
    return [preg_match_all('/[\x{0621}-\x{064A}]/u', $s), preg_match_all('/[A-Za-z]/', $s)];
}
/** هل النص بلغته المطلوبة؟ '' سليم، أو سبب واضح */
function cck_lang(string $s, string $mode, string $label): string
{
    [$a, $l] = cck_letters($s); $n = $a + $l; if ($n < 6 || $mode === 'none') return '';
    if (in_array($mode, ['ar_en', 'en_ar', 'both'], true)) { if ($a < $n * 0.12) return t('%s: النص العربي غير موجود', $label); if ($l < $n * 0.12) return t('%s: النص الإنجليزي غير موجود', $label); return ''; }
    if ($mode === 'en') return $a > $n * 0.05 ? t('%s: فيه نص عربي والمطلوب إنجليزي فقط', $label) : '';
    return $a < $n * 0.45 ? t('%s: أغلبه إنجليزي والمطلوب عربي', $label) : '';
}

/** كلمات لهجة غير المطلوبة في النص */
function cck_dialect(string $s, string $d): array
{
    $W = ['egy' => ['مش', 'عشان', 'علشان', 'إزاي', 'ازاي', 'دلوقتي', 'كده', 'كدا', 'بتاع', 'بتاعك', 'بتاعتك', 'عايز', 'عاوز', 'احنا', 'إحنا', 'ليه'],
        'gulf' => ['وش', 'شلون', 'وايد', 'الحين', 'أبغى', 'ابغى', 'تبغى', 'تبي', 'حنا', 'مب'], 'lev' => ['هلأ', 'شو', 'كتير', 'هيك', 'بدك', 'بدنا', 'منيح', 'لسا'], 'any' => ['اللي', 'ليش', 'مو', 'راح']];
    $x = ['Modern Standard Arabic' => ['egy', 'gulf', 'lev', 'any'], 'Saudi Arabic (light Najdi/Hijazi)' => ['egy', 'lev'], 'Gulf Arabic' => ['egy', 'lev'], 'Emirati Arabic' => ['egy', 'lev'], 'Kuwaiti Arabic' => ['egy', 'lev'], 'Egyptian Arabic' => ['gulf', 'lev'], 'Levantine Arabic' => ['egy', 'gulf']][$d] ?? []; $o = [];
    foreach ($x as $g) foreach ($W[$g] as $w) { if ($w === 'راح') continue; if (preg_match('/(?<!\p{L})[وف]?' . $w . '(?!\p{L})/u', $s)) $o[$w] = 1; }
    return array_keys($o);
}

/** اسم الشركة بالعربية كما اعتمدته، وتصحيح كتاباته الخاطئة (حرف مد زائد) */
function cck_name(int $wid): string { return trim((string)setting('cpl_arname_' . $wid, '')); }
function cck_name_fix(string $s, string $name): string
{
    $w = (string)(preg_split('/\s+/u', trim($name))[0] ?? ''); $ch = preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY); if (count($ch) < 3 || !preg_match('/^[\x{0621}-\x{064A}]+$/u', $w)) return $s;
    $v = []; for ($i = 1; $i < count($ch); $i++) foreach (['ا', 'و', 'ي'] as $m) { $x = implode('', array_slice($ch, 0, $i)) . $m . implode('', array_slice($ch, $i)); if ($x !== $w && $x !== 'و' . $w) $v[$x] = 1; }
    if (!$v) return $s; return (string)preg_replace('/(?<!\p{L})([وف]?[بلك]?)(?:' . implode('|', array_keys($v)) . ')(?!\p{L})/u', '${1}' . $w, $s);
}

/** ترتيب النص الطويل: بلا فواصل مرسومة، وفقرات قصيرة، والوسوم في سطر أخير */
function cck_tidy(string $s, string $name = ''): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s); $s = (string)preg_replace('/^[ \t]*(?:[-_=*~•\x{2013}\x{2014}][ \t]*){2,}$/mu', '', $s); if ($name !== '') $s = cck_name_fix($s, $name);
    if (strpos(trim($s), "\n") === false && mb_strlen($s) > 320) {
        $tags = ''; if (preg_match('/(?:\s*#\S+)+\s*$/u', $s, $m)) { $tags = trim($m[0]); $s = mb_substr($s, 0, mb_strlen($s) - mb_strlen($m[0])); }
        $b = preg_split('/(?<=[.!?؟])\s+/u', trim($s)); $g = []; $c = ''; foreach ($b as $i => $x) { $c = trim($c . ' ' . $x); if ($i === 0 || mb_strlen($c) > 170) { $g[] = $c; $c = ''; } } if ($c !== '') $g[] = $c; $s = implode("\n\n", $g) . ($tags !== '' ? "\n\n" . $tags : '');
    }
    return trim((string)preg_replace(['/[ \t]+\n/u', '/\n{3,}/u'], ["\n", "\n\n"], $s));
}

/** النص القصير: جزء لكل لغة إن كان بلغتين، وكل جزء يصلح منشورًا وحده */
function cck_x_parts(string $x): array
{
    $x = trim($x); if ($x === '') return []; $ps = preg_split('/\n\s*\n|\n/u', $x); $o = []; $last = '';
    foreach ($ps as $p) { $p = trim($p); if ($p === '') continue; [$a, $l] = cck_letters($p); $k = $a + $l < 4 ? $last : ($a >= $l ? 'ar' : 'en'); if ($k === '') $k = 'ar'; if ($k !== $last) { $o[] = $p; $last = $k; } else $o[count($o) - 1] .= "\n" . $p; }
    return count($o) === 2 ? $o : [$x];
}
/** يقصّر الزائد فقط: الوسوم الزائدة، ثم جمل من الوسط. الافتتاحية والدعوة الأخيرة تبقيان */
function cck_x_short(string $s, int $max = 280): string
{
    $s = trim($s); if (cpl_x_len($s) <= $max) return $s; $n = preg_match_all('/#\S+/u', $s);
    while ($n > 1 && cpl_x_len($s) > $max) { $s = trim((string)preg_replace('/\s*#\S+(?!.*#\S)/us', '', $s, 1)); $n--; }
    while (cpl_x_len($s) > $max) { $b = preg_split('/(?<=[.!?؟])\s+/u', $s); if (count($b) < 3) break; $best = 1; for ($i = 1; $i < count($b) - 1; $i++) if (mb_strlen($b[$i]) > mb_strlen($b[$best])) $best = $i; array_splice($b, $best, 1); $s = implode(' ', $b); }
    return $s;
}
function cck_x(string $x, string $mode = 'ar'): string
{
    $x = trim((string)preg_replace('/^[ \t]*(?:[-_=*][ \t]*){2,}$/mu', '', $x)); if (cpl_x_len($x) <= 280) return $x;
    return implode("\n\n", array_map(function ($p) { return cck_x_short($p); }, in_array($mode, ['ar_en', 'en_ar', 'both'], true) ? cck_x_parts($x) : [$x]));
}

/** ملاحظات للمراجعة لا تُطلق إعادة كتابة: أسلوب ولهجة وطول */
function cck_same_open(array $texts): bool
{
    $s = []; foreach ($texts as $t) { $f = preg_split('/[.!?؟\n]/u', trim($t))[0] ?? ''; $w = array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($f), -1, PREG_SPLIT_NO_EMPTY)); if (count($w) >= 5) $s[] = $w; }
    foreach ($s as $i => $a) for ($j = $i + 1; $j < count($s); $j++) if (count(array_intersect($a, $s[$j])) / min(count($a), count($s[$j])) >= 0.65) return true;
    return false;
}
function cck_notes(array $it, array $o): array
{
    if (($it['linkedin'] ?? null) === null) return []; $q = []; $w = function ($s) { return count(preg_split('/\s+/u', trim((string)$s), -1, PREG_SPLIT_NO_EMPTY)); };
    $car = ''; $ct = []; $lg = (string)($o['lang_img'] ?? 'ar'); $bi = in_array($lg, ['ar_en', 'en_ar', 'both'], true);
    foreach ((array)$it['carousel'] as $i => $s) { $x = ($s['title'] ?? '') . "\n" . ($s['body'] ?? ''); $car .= "\n" . $x; if (cck_lang($x, $lg, '') !== '') $ct[] = $i + 1; if ($w($s['title'] ?? '') > ($bi ? 14 : 7) || $w($s['body'] ?? '') > ($bi ? 32 : 16)) $lo[] = $i + 1; }
    if ($ct) $q[] = t('لغة الشرائح غير موحدة: الشريحة %s', implode('، ', $ct)); if (!empty($lo)) $q[] = t('نص طويل على الشريحة %s', implode('، ', $lo));
    if ($d = cck_dialect($it['linkedin'] . "\n" . $it['x'] . "\n" . $it['headline'] . $car, (string)($o['dialect'] ?? ''))) $q[] = t('كلمات من لهجة أخرى: %s', implode('، ', array_slice($d, 0, 5)));
    if (cck_same_open([(string)$it['linkedin'], (string)$it['x'], (string)($it['topic']['ig'] ?? '')])) $q[] = t('نصوص المنصات تبدأ بالجملة نفسها تقريبًا');
    if (preg_match_all('/منظومة متكاملة|حلول شاملة|حلول متكاملة|رؤية واضحة|أعلى المعايير|أفضل الحلول|end-to-end solutions?|full visibility/iu', $it['linkedin'] . "\n" . $it['x'], $m)) $q[] = t('عبارات عامة بلا تفصيل: %s', implode('، ', array_slice(array_unique($m[0]), 0, 4)));
    return $q;
}

/** كلمات النص المهمة بلا «ال» والضمائر الشائعة */
function cck_words(string $s): array
{
    $o = []; foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) as $w) { $w = (string)preg_replace('/^(?:و|ف)?(?:ال|لل|بال)/u', '', $w); $w = strtr($w, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']); if (mb_strlen($w) > 2) $o[$w] = 1; }
    return $o;
}
/** ما يتكرر بين منشورات الخطة: [رقم المنشور في القائمة => ملاحظات]، و$sim أفكار متشابهة */
function cck_repeats(array $rows, array &$sim = []): array
{
    $o = []; $sim = []; $gr = []; $tg = []; $en = []; $tw = [];
    foreach ($rows as $i => $r) {
        $ws = cck_words(($r['topic']['title'] ?? '') . ' ' . ($r['topic']['angle'] ?? '')); if (count($ws) > 4) { foreach ($tw as $j => $q) { $c = count(array_intersect_key($ws, $q)); if ($c / max(1, count($ws + $q)) >= 0.45) { $sim[$i] = (int)$rows[$j]['seq']; break; } } $tw[$i] = $ws; }
        if (($r['linkedin'] ?? null) === null) continue; $li = (string)$r['linkedin'];
        $b = trim((string)preg_replace('/#\S+/u', '', $li)); $w = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($b), -1, PREG_SPLIT_NO_EMPTY); $hit = [];
        for ($k = 0; $k + 8 <= count($w); $k++) { $g = implode(' ', array_slice($w, $k, 8)); if (isset($gr[$g]) && $gr[$g] !== $i) $hit[$gr[$g]] = 1; elseif (!isset($gr[$g])) $gr[$g] = $i; }
        if ($hit) $o[$i][] = t('جملة مكررة من المنشور %s', implode('، ', array_slice(array_map(function ($j) use ($rows) { return $rows[$j]['seq']; }, array_keys($hit)), 0, 4)));
        if (preg_match_all('/#(\S+)/u', $li, $m)) { $h = array_map('mb_strtolower', $m[1]); sort($h); $h = implode(' ', $h); if (isset($tg[$h])) $o[$i][] = t('الوسوم نفسها في المنشور %s', $rows[$tg[$h]]['seq']); else $tg[$h] = $i; }
        $ps = preg_split('/\n+/u', $b); $e = implode(' ', array_keys(cck_words((string)end($ps)))); if (mb_strlen($e) > 12) { if (isset($en[$e])) $o[$i][] = t('الخاتمة نفسها في المنشور %s', $rows[$en[$e]]['seq']); else $en[$e] = $i; }
    }
    return $o;
}

/** فكرة كاملة الخانات: تصنيف واحد، وخدمة وجمهور وهدف */
function cck_topic(array $t, array $o): array
{
    $one = function ($v, array $ok, string $d) { foreach (preg_split('/[|,،\/]+/u', mb_strtolower((string)$v)) as $x) { $x = trim($x); if (in_array($x, $ok, true)) return $x; } return $d; };
    $t['category'] = $one($t['category'] ?? '', array_keys(cpl_categories()), 'educational'); $t['objective'] = $one($t['objective'] ?? '', ['awareness', 'engagement', 'consideration', 'leads', 'conversion'], 'consideration');
    $sv = array_values(array_filter((array)($o['services'] ?? []), 'is_string')); if (trim((string)($t['service'] ?? '')) === '' && count($sv) === 1) $t['service'] = $sv[0];
    if (trim((string)($t['audience'] ?? '')) === '') { $a = trim((string)(preg_split('/[\n.،,؛;]/u', (string)($o['audience'] ?? ''))[0] ?? '')); if ($a !== '') $t['audience'] = mb_substr($a, 0, 120); }
    return $t;
}

/** تعليمات تضاف إلى الكتابة: ما استُعمل فلا يُعاد، والاسم الصحيح */
function cck_prompt_used(int $pid): string
{
    $q = db()->prepare('SELECT linkedin, image_prompt FROM cp_items WHERE plan_id = ? AND linkedin IS NOT NULL ORDER BY seq DESC LIMIT 12'); $q->execute([$pid]); $c = []; $h = []; $v = [];
    foreach ($q->fetchAll() as $r) { $b = trim((string)preg_replace('/#\S+/u', '', (string)$r['linkedin'])); $p = preg_split('/\n+/u', $b); $c[] = mb_substr(trim((string)end($p)), 0, 110); if (preg_match_all('/#\S+/u', (string)$r['linkedin'], $m)) foreach ($m[0] as $x) $h[$x] = ($h[$x] ?? 0) + 1; $v[] = implode(' ', array_slice(preg_split('/\s+/u', trim((string)$r['image_prompt'])), 0, 24)); }
    if (!$c) return ''; arsort($h); $h = array_keys(array_filter($h, function ($n) { return $n > 2; }));
    return "\nClosing lines already used (write a differently worded and differently built closing): " . implode(' | ', array_unique(array_filter($c))) . ($h ? "\nHashtags already overused (replace at least two with more specific ones): " . implode(' ', array_slice($h, 0, 8)) : '')
        . "\nVisual concepts already used (choose a different subject, place, camera distance and concept type): " . implode(' | ', array_filter($v));
}

/** منشور X بلغتين أطول من تغريدة: سلسلة من تغريدتين. فارغة إن كان يكفيه منشور واحد */
function cck_thread(string $x): array
{
    if (cpl_x_len($x) <= 280) return []; $p = cck_x_parts($x); if (count($p) !== 2) return [];
    foreach ($p as $s) if (cpl_x_len($s) > 280) return []; return $p;
}

/** تنظيف ما كتبه النموذج قبل الحفظ */
function cck_post(array $x, array $o): array
{
    foreach (['linkedin', 'x', 'ig'] as $k) if (isset($x[$k]) && is_string($x[$k])) $x[$k] = cck_phones($x[$k]);
    $n = (string)($o['arname'] ?? '') ?: cck_name((int)ws('id')); $fx = function ($s) use ($n) { return $n !== '' ? cck_name_fix((string)$s, $n) : (string)$s; };
    if (isset($x['linkedin']) && is_string($x['linkedin'])) $x['linkedin'] = cck_tidy($x['linkedin'], $n);
    if (isset($x['x']) && is_string($x['x'])) $x['x'] = cck_x($fx($x['x']), (string)($o['lang_x'] ?? 'ar'));
    if (isset($x['headline']) && is_string($x['headline'])) $x['headline'] = trim((string)preg_replace(['/\s*[|｜·•]\s*(?=\S)/u', '/\n{2,}/u'], "\n", str_replace('\n', "\n", $fx($x['headline']))));
    if (isset($x['ig']) && is_string($x['ig'])) $x['ig'] = mb_substr(cck_tidy(ai_strip_dashes($x['ig']), $n), 0, 2200);
    if (isset($x['carousel']) && is_array($x['carousel'])) foreach ($x['carousel'] as $i => $s) if (is_array($s)) foreach (['title', 'body'] as $k) if (isset($s[$k]) && is_string($s[$k])) $x['carousel'][$i][$k] = ai_strip_dashes($fx($s[$k]));
    return $x;
}

/** خيارات العنوان ونص إنستغرام: تُحفظ مع الفكرة */
function cck_extras(int $id, array $x): void
{
    $q = db()->prepare('SELECT topic FROM cp_items WHERE id = ?'); $q->execute([$id]); $t = json_decode((string)$q->fetchColumn(), true) ?: []; $o = $t;
    $al = []; foreach ((array)($x['headline_alts'] ?? []) as $h) if (is_string($h) && trim($h) !== '') $al[] = mb_substr(ai_strip_dashes((string)cck_post(['headline' => $h], [])['headline']), 0, 120); $t['alts'] = array_slice($al, 0, 3); $t['ig'] = is_string($x['ig'] ?? null) ? $x['ig'] : '';
    foreach (['alts', 'ig'] as $k) if (!$t[$k]) unset($t[$k]); if ($t !== $o) db()->prepare('UPDATE cp_items SET topic = ? WHERE id = ?')->execute([json_encode($t, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
}

/** منشورات فيها أرقام بلا مصدر: [[الترتيب, [الأرقام]]] */
function cck_unsourced(array $ids, array $p): array
{
    $o = []; foreach ($ids as $id) { $it = cpl_item((int)$id); if (!$it || $it['plan_id'] !== (int)$p['id'] || $it['linkedin'] === null || $it['status'] === 'approved') continue;
        $b = array_column(array_filter(cck_facts($it, $p, (int)ws('id')), function ($f) { return !$f[1]; }), 0); if ($b) $o[] = [$it['seq'], $b]; }
    return $o;
}
