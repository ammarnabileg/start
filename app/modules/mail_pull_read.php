<?php
/** قراءة بيانات الأشخاص من نصوص الرسائل والمرفقات للربط بالسحب. قواعد ثابتة بلا ذكاء اصطناعي، ولا يُحفظ أي نص */
const MPS_EM = '[a-z0-9._%+\-]+@[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?(?:\.[a-z0-9\-]+)*\.[a-z]{2,}';
const MPS_NUM = '(?:\+|00)?\(?\d[\d ().\-\x{00a0}]{6,18}\d';
const MPS_BYE = '/^\W*(best|kind|warm|with)?\s*(regards|wishes|thanks|thank you|many thanks|sincerely|yours|cheers|respectfully|br|rgds)\b.{0,30}$|^\W*(مع )?(خالص |أطيب |وافر )?(التحية|التحيات|تحياتي|تحيات|الشكر|شكرا|شكرًا|شكراً|تقبلوا|وتفضلوا|الاحترام).{0,30}$/iu';
const MPS_CITY = ['riyadh|الرياض' => ['Riyadh', 'SA'], 'jeddah|jedda|جدة|جده' => ['Jeddah', 'SA'], 'dammam|الدمام' => ['Dammam', 'SA'], 'khobar|الخبر' => ['Khobar', 'SA'], 'jubail|الجبيل' => ['Jubail', 'SA'], 'makkah|mecca|مكة' => ['Makkah', 'SA'], 'madinah|medina|المدينة المنورة' => ['Madinah', 'SA'], 'dubai|دبي' => ['Dubai', 'AE'], 'abu dhabi|أبوظبي|أبو ظبي|ابوظبي' => ['Abu Dhabi', 'AE'], 'sharjah|الشارقة' => ['Sharjah', 'AE'], 'doha|الدوحة' => ['Doha', 'QA'], 'manama|المنامة' => ['Manama', 'BH'], 'kuwait city|مدينة الكويت' => ['Kuwait City', 'KW'], 'muscat|مسقط' => ['Muscat', 'OM'], 'cairo|القاهرة' => ['Cairo', 'EG'], 'giza|الجيزة' => ['Giza', 'EG'], 'alexandria|الإسكندرية|الاسكندرية' => ['Alexandria', 'EG'], 'amman|عمّان' => ['Amman', 'JO'], 'beirut|بيروت' => ['Beirut', 'LB'], 'baghdad|بغداد' => ['Baghdad', 'IQ'], 'casablanca|الدار البيضاء' => ['Casablanca', 'MA'], 'tunis|تونس العاصمة' => ['Tunis', 'TN'], 'istanbul|إسطنبول' => ['Istanbul', 'TR'], 'london|لندن' => ['London', 'GB'], 'singapore' => ['Singapore', 'SG'], 'bangalore|bengaluru' => ['Bengaluru', 'IN'], 'mumbai' => ['Mumbai', 'IN'], 'karachi' => ['Karachi', 'PK'], 'lahore' => ['Lahore', 'PK']];
const MPS_LAND = ['saudi arabia|k\.?s\.?a|السعودية' => 'SA', 'united arab emirates|u\.?a\.?e|الإمارات|الامارات' => 'AE', 'qatar|قطر' => 'QA', 'bahrain|البحرين' => 'BH', 'kuwait|الكويت' => 'KW', 'oman|عمان' => 'OM', 'egypt|مصر' => 'EG', 'jordan|الأردن' => 'JO', 'lebanon|لبنان' => 'LB', 'iraq|العراق' => 'IQ', 'morocco|المغرب' => 'MA', 'tunisia|تونس' => 'TN', 'turkey|türkiye|تركيا' => 'TR', 'united kingdom|u\.k' => 'GB', 'united states|usa' => 'US', 'india' => 'IN', 'pakistan' => 'PK'];

/** رسالة HTML إلى أسطر. الرابط يبقى بجانب نصه بين ⟦⟧ فنعرف رقم الاتصال وLinkedIn وواتساب وموقعهما */
function mps_text(string $h, bool $html = true): string
{
    $h = substr($h, 0, 500000);
    if ($html) {
        $h = (string)preg_replace(['#<(script|style|head|title)\b[^>]*>.*?</\1>#si', '/<!--.*?-->/s', '/\s+/'], ['', '', ' '], $h);
        $h = (string)preg_replace_callback('#<a\b[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#si', function ($m) { $u = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')); return $m[3] . (preg_match('~^(tel:|mailto:|https?://)~i', $u) && strlen($u) < 400 ? ' ⟦' . strtr($u, ['⟦' => '', '⟧' => '', '<' => '', '>' => '']) . '⟧ ' : ''); }, $h);
        $h = (string)preg_replace(['#<(br|/p|/div|/tr|/table|/li|/h\d|p|div|tr|table|hr)\b[^>]*>#i', '#</t[dh]>#i'], ["\n", ' | '], $h); $h = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    $h = strtr(mb_scrub($h, 'UTF-8'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', "\r" => '']);
    $h = (string)preg_replace(['/[\x{200b}-\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{feff}]/u', '/[ \t\x{00a0}]+/u'], ['', ' '], $h);
    return implode("\n", array_values(array_filter(array_map(function ($l) { return trim($l, " |\t"); }, explode("\n", $h)), 'strlen')));
}
function mps_plain(string $l): string { return trim((string)preg_replace(['/⟦[^⟧]*⟧/u', '/\s+/u'], [' ', ' '], $l), " |,•·*_"); }

/** أزواج الاسم والبريد في سطر */
function mps_pairs(string $l): array
{
    $l = (string)preg_replace('/⟦mailto:([^⟧?]+)[^⟧]*⟧/iu', '<$1>', $l); $o = []; if (!preg_match_all('/(?:["\']?([^"<>;,:()\[\]⟦⟧|]{2,80}?)["\']?\s*[<(\[]\s*)?(' . MPS_EM . ')/iu', $l, $m, PREG_SET_ORDER)) return [];
    foreach ($m as $x) { $e = mb_strtolower(rtrim($x[2], '.')); $n = trim((string)$x[1]); if (strpos($n, '@') !== false) $n = ''; if (!isset($o[$e]) || $o[$e] === '') $o[$e] = $n; } return $o;
}
/** يفصل ما كتبه المرسل عن الرسائل المقتبسة والمعاد توجيهها. كل مقطع باسم صاحبه، ومع المستلمين في رأسه */
function mps_split(string $t): array
{
    $t = (string)preg_replace('/^(?:On|في|بتاريخ)\s[^\n]{5,160}\n?[^\n]{0,120}(?:wrote|كتب)[^\n]{0,80}:?\s*$/mu', "\n\$0\n", $t); $o = [['e' => '', 'n' => '', 't' => [], 'to' => []]]; $k = 0; $l = array_values(array_filter(array_map(function ($x) { return ltrim($x, '> '); }, explode("\n", $t)), 'strlen')); $c = count($l);
    for ($i = 0; $i < $c && $k < 30; $i++) {
        $x = $l[$i]; $who = null;
        if (preg_match('/^\W{0,3}(?:From|من)\W{0,3}:\s*(.*)$/iu', $x, $m)) { $s = $m[1] . ' ' . ($l[$i + 1] ?? ''); $p = mps_pairs($m[1]) ?: ($m[1] === '' || !preg_match('/^\W{0,3}(Sent|Date|To|تاريخ|إلى)/iu', $l[$i + 1] ?? '') ? mps_pairs($s) : []); $hd = false; for ($j = $i + 1; $j < min($c, $i + 5); $j++) if (preg_match('/^\W{0,3}(Sent|Date|To|Subject|تاريخ\S*|أرسلت|إلى|الموضوع|التاريخ)\W{0,3}:/iu', $l[$j])) $hd = true; if ($hd) $who = $p ?: ['' => trim(mps_plain($m[1]))]; }
        elseif (preg_match('/^(?:On|في|بتاريخ)\s.{5,240}(?:wrote|كتب)/iu', $x . ' ' . ($l[$i + 1] ?? ''), $m) && ($p = mps_pairs($m[0] . ' ' . (preg_match('/كتب/u', $m[0]) ? $x . ' ' . ($l[$i + 1] ?? '') : '')))) { $who = $p; if (!preg_match('/wrote|كتب/u', $x)) $i++; }
        if ($who !== null) { $k++; $e = (string)array_key_first($who); $n = (string)reset($who); $n = trim((string)preg_replace('/^.*(?:\d{1,2}:\d{2}(?:\s*[AP]M)?|\d{4})\W+(?=\p{L})/iu', '', $n)); $o[$k] = ['e' => $e, 'n' => preg_match('/\d/', $n) ? '' : $n, 't' => [], 'to' => []]; continue; }
        if ($k && !$o[$k]['t'] && preg_match('/^\W{0,3}(Sent|Date|To|Cc|Subject|Importance|تاريخ\S*|أرسلت|إلى|نسخة|الموضوع|التاريخ)\W{0,3}:(.*)$/iu', $x, $m)) { if (preg_match('/^(to|cc|إلى|نسخة)$/iu', $m[1])) $o[$k]['to'] += mps_pairs($m[2]); continue; }
        $o[$k]['t'][] = $x;
    }
    return array_map(function ($s) { $s['t'] = implode("\n", $s['t']); return $s; }, $o);
}

/** رقم بصيغة دولية، أو '' */
function mps_phone(string $p, string $cc): string
{
    $d = (string)preg_replace('/\D/', '', $p); if (strlen($d) < 7 || strlen($d) > 15 || preg_match('/^(\d)\1+$/', $d)) return ''; $p = trim($p); if (preg_match('/^\(?\+/', $p)) $p = '+' . (string)preg_replace('/\D/', '', str_replace('(0)', '', $p)); elseif (strpos($d, '00') === 0) $p = '+' . substr($d, 2);
    $n = crm_norm_phone($p, $cc ?: null); $z = strlen((string)preg_replace('/\D/', '', $n)); return $z >= 8 && $z <= 15 ? $n : '';
}
function mps_mob(string $n): bool { return (bool)preg_match('/^\+?(9665|9715|971[25]?5|974[3567]|973[36]|965[569]|968[79]|201|9627|9613|96170|9647|2126|2127|905|447|91[6-9]|923)/', $n); }
/** أرقام سطر بأنواعها: جوال ومكتب وفاكس وواتساب، والتحويلة */
function mps_nums(string $l, string $cc, bool $weak = false): array
{
    if (preg_match('/\b(vat|c\.?r\.?|iban|account no|p\.?\s?o\.?\s?box|zip|invoice|ref|order|ticket|meeting id|passcode)\b|ضريبي|سجل|ص\.?\s?ب|آيبان|حساب|فاتورة/iu', $l) && !preg_match('/\b(tel|phone|mob|mobile|fax)\b|جوال|هاتف/iu', $l)) return []; $o = []; $ty = function (string $lb, string $n, bool $lk) use ($weak): string {
        if (preg_match('/whats\s?app|واتس/iu', $lb)) return 'wa'; if (preg_match('/\bfax\b|\bf\b|فاكس/iu', $lb)) return 'fax'; if (preg_match('/\b(mobile|mob|cell|cellular|m|c)\b|جوال|موبايل|محمول|المحمول/iu', $lb)) return 'mob'; if (preg_match('/\b(tel|telephone|phone|office|direct|landline|t|p|o|d|ph)\b|هاتف|تليفون|المكتب|مباشر/iu', $lb)) return mps_mob($n) && !preg_match('/office|direct|landline|المكتب/iu', $lb) ? 'mob' : 'off'; return $weak && !$lk ? '' : (mps_mob($n) ? 'mob' : 'off'); };
    $put = function (string $t, string $n) use (&$o) { if ($t === '' || $n === '') return; foreach ($o as $v) if (substr($v, -9) === substr($n, -9) && $t !== 'wa') return; if (!isset($o[$t])) $o[$t] = $n; };
    if (preg_match_all('~⟦https?://(?:wa\.me/|(?:api|web)\.whatsapp\.com/send/?\?[^⟧]*?phone=)(?:%2B|\+)?(\d{8,15})~iu', $l, $m)) foreach ($m[1] as $x) $put('wa', '+' . $x);
    $s = (string)preg_replace('/⟦(?!tel:)[^⟧]*⟧/iu', ' ', $l); $s = (string)preg_replace_callback('/⟦tel:([^⟧]+)⟧/iu', function ($m) { return ' ⟦' . preg_replace('/[^\d+]/', '', rawurldecode($m[1])) . '⟧ '; }, $s); $s = (string)preg_replace('/' . MPS_EM . '/i', ' ', $s);
    if (preg_match_all('/(?<![\w@.\/\-])' . MPS_NUM . '(?![\w@])/u', $s, $m, PREG_OFFSET_CAPTURE)) { $end = 0; $last = ''; foreach ($m[0] as [$c, $at]) { $lb = (string)substr($s, $end, $at - $end); $lk = strpos($lb, '⟦') !== false; $end = $at + strlen($c); if (preg_match('/\d{4}\s?-\s?\d{1,2}\s?-\s?\d{1,2}$/', $c) || preg_match('/^\d{1,2}[.\-]\d{1,2}[.\-]\d{2,4}$/', $c)) continue; $n = mps_phone($c, $cc); if ($n === '') continue; $t = $ty(mb_substr(mb_scrub($lb, 'UTF-8'), -28), $n, $lk); $put($t, $n); if (preg_match('/^\W{0,4}(?:ext(?:ension)?|x|تحويلة|داخلي)\W{0,3}(\d{2,6})\b/iu', substr($s, $end), $x) && !isset($o['ext'])) $o['ext'] = $x[1]; } }
    return $o;
}
function mps_first(string $n): string { $w = preg_split('/[\s.,_\-]+/u', mb_strtolower((string)preg_replace('/^\s*(mr|mrs|ms|dr|eng|prof|م|د|أ)[.\s]+/iu', '', $n)), -1, PREG_SPLIT_NO_EMPTY) ?: []; return mb_strlen((string)($w[0] ?? '')) > 2 ? (string)$w[0] : ''; }
function mps_cc(string $em, string $t = ''): string { foreach (MPS_LAND as $r => $c) if ($t !== '' && preg_match('/(?<![\p{L}])(' . $r . ')(?![\p{L}])/iu', $t)) return $c; return preg_match('/\.(sa|ae|qa|bh|kw|om|eg|jo|lb|iq|ma|tn|tr|in|pk)$/i', $em, $m) ? strtoupper($m[1]) : ''; }

/** توقيع صاحب الرسالة: من سطر اسمه إلى آخره. توقيع يحمل بريد شخص آخر لا يُنسب إليه */
function mps_sig(string $name, string $em, string $t): array
{
    $t = mb_scrub($t, 'UTF-8'); $l = array_slice(explode("\n", $t), -45); $c = count($l); $at = -1; $loc = (string)strstr($em, '@', true); $fs = array_unique(array_filter([mps_first($name), mps_first((string)preg_replace('/\d+/', '', $loc))])); $weak = false;
    for ($i = $c - 1; $i >= 0 && $at < 0; $i--) { $p = mb_strtolower((string)preg_replace('/^\W*((mr|mrs|ms|dr|eng|prof|م|د|أ)[.\s]+)?/iu', '', mps_plain($l[$i]))); if ($p === '' || mb_strlen($p) > 90 || strpos($p, '@') !== false || preg_match('/^(dear|hi|hello|hey|عزيز|السلام)/iu', mps_plain($l[$i]))) continue; foreach ($fs as $f) if (mb_strpos($p, $f) === 0 && !preg_match('/^' . preg_quote($f, '/') . '\s*[,،!]/u', $p)) { $at = $i; break; } }
    if ($at < 0) for ($i = $c - 1; $i >= 0; $i--) if (preg_match(MPS_BYE, mps_plain($l[$i]))) { $at = $i + 1; break; } $nm = $at >= 0 && $at < $c;
    if (!$nm) { $at = max(0, $c - 8); $weak = true; } $b = []; foreach (array_slice($l, $at, 16) as $x) { if (preg_match('/confidential|disclaimer|this (e-?)?mail (and|is|may)|intended (only|recipient)|سرية|إخلاء مسؤولية|هذه الرسالة/iu', $x) || preg_match('/^\W*(From|من)\W{0,3}:/iu', $x)) break; $b[] = $x; }
    $all = implode("\n", $b); if (preg_match_all('/' . MPS_EM . '/i', $all, $m)) { $m = array_map('mb_strtolower', $m[0]); if (!in_array($em, $m, true)) { $d = mo_base($em); foreach ($m as $x) if (!mpl_team($x) && mo_base($x) === $d && ($weak || !array_filter($fs, function ($f) use ($x) { return strpos($x, $f) !== false; }))) return []; } }
    $o = []; $cc = mps_cc($em, $all); $ph = []; $role = -1;
    foreach ($b as $i => $x) { foreach (mps_nums($x, $cc, $weak) as $k => $v) if (!isset($ph[$k])) $ph[$k] = $v; $p = mps_plain($x);
        if (!isset($o['li']) && preg_match('~(?:https?://)?(?:[a-z]{2,3}\.)?linkedin\.com/in/[^\s⟧?#|]{3,120}~iu', $x, $m) && ($u = vendors_linkedin_in($m[0]))) $o['li'] = $u;
        if (!isset($o['web']) && preg_match_all('~(?:https?://|www\.)([a-z0-9.\-]+\.[a-z]{2,})~i', $x, $m)) foreach ($m[1] as $h) if (mo_base('x@' . preg_replace('/^www\./i', '', $h)) !== '' && mo_base('x@' . preg_replace('/^www\./i', '', $h)) === mo_base($em)) { $o['web'] = strtolower((string)preg_replace('/^www\./i', '', $h)); break; }
        if ($weak || $p === '' || mb_strlen($p) > 160) continue;
        if ($i < 5 && $role < 0) foreach (preg_split('/\s*[|•·]\s*|\s+[–—-]\s+|\s*[,،]\s+/u', $p) ?: [] as $z => $s) { if ($s === '' || mb_strlen($s) > 80 || preg_match('/[@\d]|https?|www\./i', $s) || preg_match('/[.!؟?]$/u', $s)) continue; if ($i === 0 && $z === 0) continue; if ($role < 0 && preg_match(MS_ROLE, $s)) { $o['title'] = $s; $role = $i; } elseif (!isset($o['dept']) && preg_match('/\b(department|dept|division|unit)\b|^(sales|marketing|procurement|finance|operations|engineering|technical|it|hr)( team)?$|^(قسم|إدارة|ادارة|وحدة) /iu', $s)) $o['dept'] = $s; }
        elseif ($i < 6 && !isset($o['dept']) && !preg_match('/[@\d]/', $p) && mb_strlen($p) <= 80 && preg_match('/\b(department|dept|division|unit)\b|^(قسم|إدارة|ادارة|وحدة) /iu', $p)) $o['dept'] = $p;
        if ($nm && $i < 3) foreach (preg_split('/\s*[|\/]\s*|\s+[–—-]\s+/u', $p) ?: [] as $s) if (preg_match('/^[\p{L}\p{M}.\'’ \-]{5,50}$/u', $s) && ($w = count(preg_split('/\s+/u', $s))) > 1 && $w < 6 && !preg_match(MS_ROLE, $s) && !preg_match(MPS_BYE, $s) && !preg_match('/\b(company|ltd|llc|inc|group|solutions|systems|trading|services|department|dept|division|unit|sector|office|team)\b|شركة|مؤسسة|مجموعة|قسم|إدارة|ادارة|وحدة|قطاع/iu', $s)) { $ar = (bool)preg_match('/\p{Arabic}/u', $s); if ($ar) $o['na'] = $o['na'] ?? $s; elseif ($i < 2 || array_filter($fs, function ($f) use ($s) { return mb_stripos($s, $f) !== false; })) $o['ne'] = $o['ne'] ?? $s; }
        if (!isset($o['addr']) && mb_strlen($p) >= 8 && preg_match('/\bp\.?\s?o\.?\s?box\b|\b(street|st\.|road|rd\.|avenue|tower|building|bldg|floor|district|suite)\b|شارع|طريق|حي |ص\.?\s?ب|برج|مبنى|الدور|الطابق/iu', $p) && !preg_match('/@/', $p)) $o['addr'] = mb_substr($p, 0, 160);
        if (!isset($o['city'])) foreach (MPS_CITY as $r => $v) if (preg_match('/(?<![\p{L}])(' . $r . ')(?![\p{L}])/iu', $p)) { $o['city'] = $v[0]; $o['country'] = $v[1]; if (!isset($o['addr']) && preg_match('/[,،\d\-]/u', $p) && mb_strlen($p) <= 120) $o['addr'] = $p; break; }
    }
    if (!isset($o['country']) && !$weak && ($x = mps_cc('', $all)) !== '') $o['country'] = $x; if ($role === 0 && isset($o['ne']) && $o['ne'] === ($o['title'] ?? '')) unset($o['ne']); return $o + $ph;
}

/** أشخاص مذكورون في النص مع اسمهم وأرقامهم القريبة. $ok يقبل البريد أو يرفضه */
function mps_found(string $t, string $em, callable $ok, string $via): array
{
    $o = []; $l = explode("\n", $t); $cap = '\p{Lu}[\p{L}\'’\-]+';
    foreach ($l as $i => $x) { if (stripos($x, '@') === false) continue; $x2 = (string)preg_replace('/⟦mailto:([^⟧?]+)[^⟧]*⟧/iu', ' $1 ', $x);
        if (!preg_match_all('/' . MPS_EM . '/i', $x2, $m, PREG_OFFSET_CAPTURE)) continue; $one = count(array_unique(array_map('mb_strtolower', array_column($m[0], 0)))) === 1;
        foreach ($m[0] as [$e, $at]) { $e = mb_strtolower(rtrim($e, '.')); if ($e === $em || isset($o[$e]) || !$ok($e)) continue; $bf = mb_substr(mb_scrub(substr($x2, 0, $at), 'UTF-8'), -90); if ($i && trim($bf, " :<(|") === '' ) $bf = mps_plain($l[$i - 1]); $bf = (string)preg_replace('/' . MPS_EM . '/i', ' ', $bf); $n = '';
            if (preg_match('/(?:زميلي|زميلتي|زميلنا|الأستاذة?|الاستاذة?|المهندسة?|السيدة?|الأخ|أ\.|م\.)\s*:?\s*((?:\p{Arabic}{2,}\s*){1,3}?)(?=[^\p{Arabic}\s]|\s+(?:على|عبر|بريد|وهو|وهي|في|من)|\s*$)/u', $bf, $z)) $n = trim($z[1]);
            elseif (preg_match('/((?:' . $cap . '\s+){1,3}' . $cap . ')\W{0,14}$/u', $bf, $z)) { $w = preg_split('/\s+/u', $z[1]); while ($w && preg_match('/^(please|contact|kindly|email|e-mail|mail|to|from|cc|dear|hi|hello|my|our|colleague|reach|call|regards|attention|attn|mr|mrs|ms|eng|dr|and|or|at|the|sales|manager)$/i', $w[0])) array_shift($w); $n = count($w) > 1 ? implode(' ', $w) : ''; }
            if ($n === '' && preg_match('/(?:colleague|contact|with|to|meet)\s+((?:' . $cap . '\s*){1,3})/u', $bf, $z)) $n = trim($z[1]); $d = ['n' => mpl_name($n, $e), 'via' => $via]; if ($one) $d += mps_nums((string)substr($x2, $at + strlen($e)), mps_cc($e, ''), false); $o[$e] = $d; if (count($o) > 25) return $o; }
    }
    return $o;
}

const MPS_OOO = '/automatic reply|auto(matic)?[- ]?reply|out of (the )?office|on (annual )?leave|on vacation|رد تلقائي|خارج المكتب|في إجازة/iu';
const MPS_LEFT = '/no longer (with|work|employed|part of|at)|(have |has )?left (the )?(company|organi[sz]ation)|last (working )?day (at|with|was)|my replacement|لم أعد أعمل|لم يعد يعمل|تركت (العمل|الشركة)|ترك العمل|انتقلت (إلى|من)|آخر يوم عمل/iu';
const MPS_NEW = '/(new|updated|changed)\s+(my\s+)?(e-?mail|address)|e-?mail (address )?(has )?(been )?changed|(بريدي|إيميلي|ايميلي|البريد) الجديد|تغيّ?ر (بريدي|إيميلي|ايميلي|البريد)/iu';

/** رسالة واحدة من الشخص: توقيعه، وما قاله عن نفسه، ومن ذكرهم. $m: own نص ما كتبه، all النص كله، sub العنوان */
function mps_read(string $name, string $em, array $m, callable $ok): array
{
    $own = (string)$m['own']; $o = ['me' => mps_sig($name, $em, $own), 'f' => [], 'left' => 0, 'new' => '']; $sg = mb_substr($own, 0, 6000); $sub = (string)($m['sub'] ?? '');
    if (preg_match('/(?:(?:call|reach|contact|text|whats\s?app|ring)\s+me\b|\bmy\s+(?:new\s+)?(?:mobile|cell|number|whats\s?app|phone)\b|رقمي|جوالي|موبايلي|واتسابي|(?:تواصل|تواصلوا|اتصل|كلمني|راسلني)\s*(?:معي|بي)?\s*(?:على|عبر))[^\d+\n]{0,35}(' . MPS_NUM . ')/iu', (string)preg_replace('/⟦[^⟧]*⟧/u', ' ', $sg), $x) && ($n = mps_phone($x[1], mps_cc($em))) !== '') $o['me'] += [mps_mob($n) ? 'mob' : 'off' => $n];
    $aw = (bool)preg_match(MPS_OOO, $sub . "\n" . mb_substr($sg, 0, 600)); $go = (bool)preg_match('/\bI(\'m|’m| am| have|\'ve|’ve| will be)?( now)? (no longer|left|leaving)|\bmy last (working )?day|\bmy replacement|لم أعد أعمل|تركت (العمل|الشركة)|انتقلت (إلى|من)|آخر يوم عمل لي/iu', $sg); $nw = (bool)preg_match(MPS_NEW, $sub . "\n" . $sg); $in = (bool)preg_match('/introduc|my colleague|copying|looping in|أعرّ?فك|زميلي|زميلتي|أضفت|في النسخة/iu', $sg);
    $o['f'] = mps_found($own, $em, $ok, $go ? 'rep' : ($aw ? 'ooo' : ($in ? 'int' : 'txt')));
    if ($go) $o['left'] = 1; if ($nw) foreach ($o['f'] as $e => $d) { similar_text((string)strstr($e, '@', true), (string)strstr($em, '@', true), $pc); if ($pc > 45 || (mps_first($name) !== '' && strpos($e, mps_first($name)) !== false)) { $o['new'] = $e; $o['f'][$e]['via'] = 'new'; $o['f'][$e]['n'] = $name; break; } }
    foreach (array_slice(mps_split((string)($m['all'] ?? '')), 1) as $s) { // المقتبس والمعاد توجيهه: صاحبه وتوقيعه والمستلمون
        if ($s['e'] !== '' && $s['e'] !== $em && $ok($s['e'])) { $d = mps_sig($s['n'], $s['e'], $s['t']); $o['f'][$s['e']] = ($o['f'][$s['e']] ?? []) + ['n' => mpl_name($s['n'], $s['e']), 'via' => 'fwd'] + $d; } foreach ($s['to'] as $e => $n) if ($e !== $em && !isset($o['f'][$e]) && $ok($e)) $o['f'][$e] = ['n' => mpl_name($n, $e), 'via' => 'fwd'];
    }
    return $o;
}
/** اسم من خاطبته، من التحية في أول رسالتك إليه */
function mps_hello(string $t): string
{
    foreach (array_slice(explode("\n", $t), 0, 4) as $l) if (preg_match('/^\W*(?:dear|hi|hello|hey|good (?:morning|afternoon|day))\s+(?:(?:mr|mrs|ms|dr|eng)\.?\s+)?(\p{L}[\p{L}\'’\-]+(?:\s\p{Lu}[\p{L}\'’\-]+)?)\s*[,،!:\-]?\s*$/iu', mps_plain($l), $m) || preg_match('/(?:عزيزي|عزيزتي|الأستاذة?|أستاذة?|المهندسة?|الأخ|أ\.|م\.)\s*(\p{Arabic}{3,}(?:\s\p{Arabic}{3,})?)(?:\s(?:المحترمة?|الكريمة?|الفاضلة?))?\s*[,،:]?\s*$/u', mps_plain($l), $m)) if (!preg_match('/^(all|team|sir|sirs|madam|everyone|both|there|colleagues?|gents|الكريم|المحترم|الفاضل)/iu', $m[1])) return mb_convert_case(trim((string)preg_replace('/\s(المحترم|الكريم|الفاضل)ة?$/u', '', $m[1])), preg_match('/\p{Arabic}/u', $m[1]) ? MB_CASE_LOWER : MB_CASE_TITLE, 'UTF-8');
    return '';
}

/** بطاقات اتصال مرفقة: قد يحمل الملف أكثر من بطاقة */
function mps_vcf(string $raw): array
{
    $o = []; $raw = (string)preg_replace(["/\r?\n[ \t]/", '/=\r?\n/'], '', mb_scrub($raw, 'UTF-8')); if (!preg_match_all('/BEGIN:VCARD(.*?)END:VCARD/is', $raw, $m)) return [];
    foreach (array_slice($m[1], 0, 50) as $v) { $q = []; foreach (preg_split('/\R/', $v) as $l) if (preg_match('/^(?:item\d+\.)?(FN|TITLE|EMAIL|TEL|URL|ORG|ADR)((?:;[^:]*)?):(.+)$/i', trim($l), $x)) { $s = $x[3]; if (stripos($x[2], 'QUOTED-PRINTABLE') !== false) $s = quoted_printable_decode($s); $q[] = [strtoupper($x[1]), strtoupper($x[2]), trim(strtr(mb_scrub($s, 'UTF-8'), ['\\,' => ',', '\\;' => ';', '\\n' => ' ']))]; }
        $d = []; $em = ''; foreach ($q as [$k, $a, $s]) { if ($k === 'EMAIL' && $em === '' && filter_var($s, FILTER_VALIDATE_EMAIL)) $em = mb_strtolower($s); elseif ($k === 'FN') $d['n'] = mb_substr($s, 0, 160); elseif ($k === 'TITLE') $d['title'] = $s; elseif ($k === 'ORG' && strpos($s, ';')) $d['dept'] = trim((string)(explode(';', $s)[1] ?? '')); elseif ($k === 'URL' && ($u = vendors_linkedin_in($s))) $d['li'] = $u; }
        if ($em === '') continue; foreach ($q as [$k, $a, $s]) if ($k === 'TEL' && ($n = mps_phone(str_ireplace('tel:', '', $s), mps_cc($em))) !== '') { $t = strpos($a, 'FAX') !== false ? 'fax' : (strpos($a, 'CELL') !== false || mps_mob($n) ? 'mob' : 'off'); $d[$t] = $d[$t] ?? $n; } $o[$em] = $d + ['via' => 'vcf']; }
    return $o;
}
/** مستند: المسؤولون المذكورون فيه، وأرقام السجل التجاري والتسجيل الضريبي */
function mps_doc(string $t, callable $ok): array
{
    $t = mps_text($t, false); $l = explode("\n", $t); $f = []; foreach ($l as $i => $x) { if (strpos($x, '@') === false) continue; foreach (mps_found($x, '', $ok, 'doc') as $e => $d) { if (isset($f[$e])) continue; $w = array_slice($l, max(0, $i - 5), 9); foreach ($w as $z) { foreach (mps_nums($z, mps_cc($e)) as $k => $v) $d += [$k => $v]; if (preg_match('/(?:prepared by|contact(?: person| name)?|sales (?:person|rep\w*)|account manager|attention|المسؤول|معد العرض|اسم المندوب|مندوب المبيعات)\s*[:\-]\s*([\p{L}][\p{L}\'’. \-]{3,45})/iu', $z, $m) && ($n = trim((string)preg_split('/\s{2,}|\b(tel|mobile|email|phone)\b/iu', $m[1])[0])) && mps_first($n) !== '' && (strpos($e, mps_first($n)) !== false || preg_match('/\p{Arabic}/u', $n))) $d['n'] = $n; if (!isset($d['title']) && mb_strlen($z) < 70 && !preg_match('/[@\d:]/', $z) && preg_match(MS_ROLE, $z)) $d['title'] = $z; } if (mpl_team($e)) unset($d['title']); $f[$e] = $d; } }
    $g = function (string $r) use ($t) { preg_match_all($r, $t, $m); return array_values(array_unique($m[1])); };
    return ['f' => $f, 'cr' => $g('/(?:\bC\.?\s?R\.?(?:\s?N(?:o|umber)?\.?)?\b|commercial reg\w*(?: n\w*\.?)?|السجل التجاري|سجل تجاري|س\.\s?ت)[^\d\n]{0,25}\n?(\d{7,10})\b/iu'), 'vat' => $g('/(?:\bVAT\b(?: reg\w*)?(?: n\w*\.?)?|\bTRN\b|tax (?:id|n\w*|reg\w*)|الرقم الضريبي|رقم التسجيل الضريبي|رقم ضريبي)[^\d\n]{0,30}\n?(\d{9,15})\b/iu')];
}
/** القيمة الأكثر تكرارًا، والأحدث عند التساوي. $l من الأحدث إلى الأقدم */
function mps_vote(array $l): array
{
    $o = []; foreach (['title', 'dept', 'mob', 'off', 'ext', 'fax', 'wa', 'li', 'web', 'addr', 'city', 'country', 'na', 'ne'] as $k) { $c = []; foreach ($l as $d) if (($v = (string)($d[$k] ?? '')) !== '') { $z = in_array($k, ['mob', 'off', 'fax', 'wa'], true) ? substr((string)preg_replace('/\D/', '', $v), -9) : mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]+/u', '', $v)); $c[$z] = [($c[$z][0] ?? 0) + 1, $c[$z][1] ?? $v]; } if (!$c) continue; $b = null; foreach ($c as $v) if (!$b || $v[0] > $b[0]) $b = $v; $o[$k] = $b[1]; if ($b[0] > 1) $o['v'][$k] = $b[0]; } return $o;
}
