<?php
/** إضافات صغيرة لصفحات الحملات: شرح الرقم، ورصيد حساب Meta، والمقارنة بالسنة الماضية. */

/** نفس الفترة قبل سنة بصيغة ads_custom_range. يوم 29 فبراير يصير 28 */
function ads_year_ago(string $from, string $to): string
{
    $y = function (string $d) { [$a, $m, $x] = array_map('intval', explode('-', $d)); $a--; return sprintf('%04d-%02d-%02d', $a, $m, checkdate($m, $x, $a) ? $x : 28); };
    return $y($from) . '_' . $y($to);
}
/** ما وراء كل رقم في البطاقات: معناه، وأكثر الحملات تأثيرًا في تغيّره. حساب مباشر بلا ذكاء اصطناعي */
function ads_why(array $list, array $prev, bool $cmpOk, callable $href, array $read): array
{
    $curs = array_unique(array_map(function ($c) { return (string)($c['currency'] ?? ''); }, $list)); $one = count($curs) === 1 ? (string)reset($curs) : null;
    $name = function ($c) { return (string)(($c['campaignName'] ?? '') ?: ($c['platformCampaignId'] ?? '')); }; $o = [];
    foreach (['spend', 'impressions', 'clicks', 'conversions'] as $k) {
        if ($k === 'spend' && $one === null) { $o[$k] = ['mix' => 1]; continue; } // عملات مختلفة لا تُقارن
        $f = function ($v) use ($k, $one) { return $k === 'spend' ? ads_money($v, $one ?: null) : ads_num($v); }; $now = $was = 0.0; $r = [];
        foreach ($list as $c) {
            $a = (float)($c['metrics'][$k] ?? 0); $b = (float)($prev[(string)($c['platformCampaignId'] ?? '')][$k] ?? 0); $now += $a; $was += $b;
            $r[] = [$name($c), $href($c), $a, $b];
        }
        if ($cmpOk) { $r = array_filter($r, function ($x) { return abs($x[2] - $x[3]) > 0.004; }); usort($r, function ($x, $y) { return abs($y[2] - $y[3]) <=> abs($x[2] - $x[3]); }); }
        else { $r = array_filter($r, function ($x) { return $x[2] > 0; }); usort($r, function ($x, $y) { return $y[2] <=> $x[2]; }); }
        $o[$k] = ['now' => $f($now), 'was' => $cmpOk ? $f($was) : '', 'rows' => array_map(function ($x) use ($f, $cmpOk) { $d = $x[2] - $x[3]; return ['n' => $x[0], 'h' => $x[1], 'v' => $cmpOk ? ($d > 0 ? '+' : '-') . $f(abs($d)) : $f($x[2]), 's' => $cmpOk ? "\u{2066}" . $f($x[3]) . "\u{2069}" . (lang() === 'en' ? ' → ' : ' ← ') . "\u{2066}" . $f($x[2]) . "\u{2069}" : '']; }, array_slice($r, 0, 3))];
    }
    $sp = $rs = []; $rows = [];
    foreach ($list as $c) {
        if (($read[(string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? '')]['g'] ?? '') !== 'result') continue;
        $cu = (string)($c['currency'] ?? ''); $a = (float)($c['metrics']['spend'] ?? 0); $n = (float)ads_results($c['metrics']); $sp[$cu] = ($sp[$cu] ?? 0) + $a; $rs[$cu] = ($rs[$cu] ?? 0) + $n;
        if ($a > 0) $rows[] = [$name($c), $href($c), $n > 0 ? $a / $n : INF, $a, $cu, $n];
    }
    if ($one === null) return $o + ['cpr' => ['mix' => 1]];
    usort($rows, function ($x, $y) { return [$y[2], $y[3]] <=> [$x[2], $x[3]]; }); // الأغلى أولًا، ومن أنفقت بلا نتيجة قبلها
    $o['cpr'] = ['calc' => ($rs[$one] ?? 0) > 0 ? ads_money($sp[$one], $one ?: null) . ' ÷ ' . ads_num($rs[$one]) . ' = ' . ads_money($sp[$one] / $rs[$one], $one ?: null) : '',
        'rows' => array_map(function ($x) { return ['n' => $x[0], 'h' => $x[1], 'v' => $x[2] === INF ? t('بلا نتائج') : ads_money($x[2], $x[4] ?: null), 's' => t('أنفقت %s', ads_money($x[3], $x[4] ?: null))]; }, array_slice($rows, 0, 3))];
    return $o;
}
/** حسابات Meta التي يراها العضو: [معرّف الربط، معرّف الحساب، الاسم] */
function ads_fin_accounts(array $rows): array
{
    $o = []; foreach ($rows as $r) if (preg_match('/^(facebook|instagram|meta)/', (string)($r['conn']['platform'] ?? ''))) foreach ((array)$r['accounts'] as $a) if (($i = (string)($a['id'] ?? '')) !== '' && !isset($o[$i])) $o[$i] = [(string)$r['conn']['_id'], $i, (string)(($a['name'] ?? '') ?: $i)];
    return array_slice(array_values($o), 0, 30);
}
function ads_finance(Zernio $z, string $conn, string $acc): array
{
    $ok = false; $al = ads_allowed_ids($z); foreach (ads_connections($z) as $c) if ((string)$c['_id'] === $conn) foreach (ads_ad_accounts($z, $conn) as $a) if ((string)($a['id'] ?? '') === $acc) $ok = $al === null || in_array($acc, $al, true);
    if (!$ok) throw new RuntimeException(t('هذا الحساب غير متاح لك.'));
    $r = $z->request('GET', '/v1/ads/accounts/finance', ['accountId' => $conn, 'adAccountId' => $acc]); if (!is_numeric($r['balance'] ?? null) && !is_numeric($r['amountSpent'] ?? null)) throw new RuntimeException(t('لم ترسل المنصة رصيد هذا الحساب.'));
    $cu = (string)($r['currency'] ?? ''); $m = function ($v) use ($cu) { return is_numeric($v) ? ads_money((float)$v, $cu ?: null) : ''; };
    $cap = is_numeric($r['spendCap'] ?? null) && $r['spendCap'] > 0 ? (float)$r['spendCap'] : null; $sp = (float)($r['amountSpent'] ?? 0);
    return ['bal' => $m($r['balance'] ?? null), 'spent' => $m($r['amountSpent'] ?? null), 'cap' => $cap ? $m($cap) : '', 'left' => $cap ? $m(max(0, $cap - $sp)) : '', 'low' => $cap && $sp >= .9 * $cap, 'pay' => can('ads.spend') ? mb_substr((string)($r['fundingSource']['displayString'] ?? ''), 0, 80) : ''];
}
function ads_small_strings(bool $cmpOk): array
{
    return ['why' => t('شرح الرقم'), 'close' => t('إغلاق'), 'mix' => t('حملاتك بعملات مختلفة، فلا يصح جمعها أو مقارنتها. صفِّ بحساب واحد لترى التفصيل.'), 'top' => $cmpOk ? t('أكثر الحملات تأثيرًا في التغيّر') : t('الحملات الأكبر في هذا الرقم'), 'none' => t('لا تغيّر عن الفترة السابقة.'), 'zero' => t('لا أرقام في هذه الفترة.'), 'was' => t('كان %s وصار %s.'), 'costly' => t('الأعلى تكلفة لكل نتيجة'),
        'd' => ['spend' => t('ما صرفته حملاتك على المنصات في هذه الفترة.'), 'impressions' => t('عدد مرات ظهور إعلاناتك، ومنها ظهورها للشخص نفسه أكثر من مرة.'), 'clicks' => t('عدد النقرات على إعلاناتك.'), 'conversions' => t('ما سجّلته المنصة من شراء أو تسجيل أو رسائل، حسب هدف كل حملة.'), 'cpr' => t('إنفاق حملات النتائج ÷ نتائجها. حملات الوعي والزيارات لا تدخل فيها.')],
        'fin' => t('رصيد حسابات Meta'), 'finH' => t('متاح لحسابات Meta فقط. بقية المنصات لا ترسل الرصيد.'), 'bal' => t('الرصيد أو المستحق'), 'spent' => t('إجمالي الإنفاق منذ إنشاء الحساب'), 'cap' => t('حد الإنفاق'), 'left' => t('المتبقي من الحد'), 'pay' => t('وسيلة الدفع'), 'noCap' => t('بلا حد'), 'low' => t('اقترب الحساب من حد الإنفاق، وستتوقف الإعلانات عند بلوغه.'), 'load' => t('جارٍ التحميل…'), 'err' => t('تعذّر التحميل. حاول مرة أخرى.'),
        'dense' => t('جدول مضغوط'), 'up' => t('انقل «%s» للأمام'), 'down' => t('انقل «%s» للخلف'), 'reset' => t('الترتيب الأصلي'), 'drag' => t('اسحب لتغيير الترتيب')];
}
