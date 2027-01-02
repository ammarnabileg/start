<?php
/** تفصيل أرقام الحملة حسب الجمهور والمكان. قراءة مباشرة من المنصة عند الطلب، بلا حفظ */

/** التقسيمات المتاحة لكل منصة: المفتاح => الاسم. فارغة = لا تتيحها المنصة هنا */
function adb_dims(string $platform): array
{
    $f = ads_family($platform); $a = ['age' => t('العمر'), 'gender' => t('الجنس'), 'country' => t('الدولة')];
    if ($f === 'meta') return $a + ['region' => t('المنطقة'), 'publisher_platform' => t('المنصة'), 'platform_position' => t('مكان الظهور'), 'impression_device' => t('الجهاز')];
    if (strpos($platform, 'tiktok') === 0) return $a + ['language' => t('اللغة'), 'placement' => t('مكان الظهور')];
    if (strpos($platform, 'linkedin') === 0) return ['seniority' => t('المستوى الوظيفي'), 'job_function' => t('الوظيفة'), 'industry' => t('المجال'), 'company_size' => t('حجم الشركة'), 'country' => t('الدولة')];
    return [];
}

/** اسم الشريحة كما يفهمه المستخدم */
function adb_label(string $dim, string $v): string
{
    $k = strtolower(trim($v)); if ($k === '' || $k === 'unknown' || $k === 'none' || $k === '-1') return t('غير محدد');
    if ($dim === 'country' && preg_match('/^[a-z]{2}$/', $k)) return country_name($k);
    if ($dim === 'age' && preg_match('/^AGE_55_100$/i', $v)) return '55+';
    if (preg_match('~^urn:li:[^:]+:(.+)$~', $v, $u)) return t('غير معروف الاسم (%s)', $u[1]); // LinkedIn لا تذكر الاسم دائمًا، والرقم يُبقي الشرائح منفصلة
    if ($dim === 'age') return str_replace(['AGE_', '_'], ['', '-'], strtoupper($v));
    $m = ['male' => t('رجال'), 'female' => t('نساء'), 'audience_network' => 'Audience Network', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'messenger' => 'Messenger', 'threads' => 'Threads', 'feed' => t('آخر الأخبار'), 'instagram_stories' => t('قصص Instagram'), 'facebook_stories' => t('قصص Facebook'), 'instagram_reels' => t('ريلز Instagram'), 'facebook_reels' => t('ريلز Facebook'), 'marketplace' => 'Marketplace', 'search' => t('نتائج البحث'), 'desktop' => t('كمبيوتر'), 'iphone' => 'iPhone', 'ipad' => 'iPad', 'android_smartphone' => t('هاتف Android'), 'android_tablet' => t('جهاز Android لوحي')];
    return $m[$k] ?? (strpos($v, '_') !== false ? ucfirst(str_replace('_', ' ', $k)) : $v);
}

/** @return array{rows:array,kind:string,note:string} الصفوف مرتبة بالإنفاق، وما بعد العشرين يُجمع في «أخرى» */
function adb_rows(Zernio $z, string $cid, string $pf, string $from, string $to, string $dim): array
{
    $r = $z->request('GET', '/v1/ads/campaigns/' . rawurlencode($cid) . '/analytics', ['platform' => $pf ?: null, 'fromDate' => $from, 'toDate' => $to, 'breakdowns' => $dim]);
    $a = (array)($r['analytics'] ?? []); if (in_array($dim, (array)($a['unsupportedBreakdowns'] ?? []), true)) throw new RuntimeException(t('لا تتيح هذه المنصة هذا التقسيم.'), 1);
    if (!empty($a['breakdownErrors'])) throw new RuntimeException(t('تعذّرت قراءة هذا التقسيم من المنصة الآن. حاول بعد قليل.'));
    $src = (array)($a['breakdowns'] ?? []); $list = $src[$dim] ?? $src[['country' => 'country_code', 'publisher_platform' => 'platform'][$dim] ?? $dim] ?? []; $o = []; $has = ['conversions' => false, 'engagement' => false]; $seen = 0; $named = 0;
    foreach ((array)$list as $x) { if (!is_array($x)) continue;
        $v = ''; foreach (['name', $dim, $dim . '_code', 'country_code', 'platform', 'value'] as $k) if (isset($x[$k]) && is_scalar($x[$k]) && (string)$x[$k] !== '') { $v = (string)$x[$k]; break; }
        $seen++; if ($v !== '') $named++;
        $m = is_array($x['metrics'] ?? null) ? $x['metrics'] : $x; $l = adb_label($dim, $v); $q = $o[$l] ?? ['l' => $l, 's' => 0.0, 'i' => 0, 'c' => 0, 'conversions' => 0.0, 'engagement' => 0.0];
        $q['s'] += (float)($m['spend'] ?? 0); $q['i'] += (int)($m['impressions'] ?? 0); $q['c'] += (int)($m['clicks'] ?? 0);
        foreach (['conversions', 'engagement'] as $k) if (is_numeric($m[$k] ?? null)) { $q[$k] += (float)$m[$k]; if ((float)$m[$k] > 0) $has[$k] = true; } $o[$l] = $q; }
    if ($seen && !$named) throw new RuntimeException(t('وصلت أرقام من المنصة بلا أسماء شرائح، فلا يمكن عرضها.')); // لا نجمعها كلها في «غير محدد»
    $o = array_values($o); usort($o, function ($p, $q) { return ($q['s'] <=> $p['s']) ?: ($q['i'] <=> $p['i']); });
    if (count($o) > 20) { $rest = array_splice($o, 20); $s = ['l' => t('أخرى (%s)', count($rest))]; foreach (['s', 'i', 'c', 'conversions', 'engagement'] as $k) $s[$k] = array_sum(array_column($rest, $k)); $o[] = $s; }
    $kind = $has['conversions'] ? 'conversions' : ($has['engagement'] ? 'engagement' : ''); // نوع واحد للجدول كله، ولا عمود نتائج إن لم تذكرها المنصة
    return ['rows' => array_map(function ($x) use ($kind) { return ['l' => $x['l'], 's' => round($x['s'], 2), 'i' => $x['i'], 'c' => $x['c'], 'r' => $kind === '' ? null : $x[$kind], 'u' => $x['l'] === t('غير محدد')]; }, $o), 'kind' => $kind];
}

function adb_html(string $platform): string
{
    $d = add_dims($platform) + adb_dims($platform);
    return '<section class="card p-5" id="adb"><div class="flex flex-wrap items-center gap-2 mb-1"><b class="text-ink-900 me-auto">' . e(t('تفصيل الأرقام')) . '</b></div><div class="ui-tabs !my-2" role="group" aria-label="' . e(t('التقسيم')) . '"><button type="button" data-dim="" aria-pressed="true">' . e(t('أيام الأسبوع')) . '</button>'
        . implode('', array_map(function ($k, $l) { return '<button type="button" data-dim="' . e($k) . '" aria-pressed="false">' . e($l) . '</button>'; }, array_keys($d), $d)) . '</div>'
        . '<div id="adb-t" class="overflow-x-auto" aria-live="polite"></div><p class="text-xs text-ink-500 mt-2" id="adb-n"></p>' . ($d ? '' : '<p class="text-xs text-ink-500 mt-1">' . e(t('لا تتيح هذه المنصة تقسيم الأرقام حسب الجمهور من هنا.')) . '</p>') . '</section>'
        . '<script' . csp_nz() . '>window.ADB = ' . json_encode(['T' => ['days' => [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')], 'seg' => t('الشريحة'), 'spend' => t('الإنفاق'), 'imp' => t('الظهور'), 'clicks' => t('النقرات'), 'ctr' => t('نسبة النقر'), 'conversions' => t('النتائج'), 'engagement' => t('التفاعلات'), 'cpr' => t('تكلفة النتيجة'), 'cpe' => t('تكلفة التفاعل'), 'load' => t('جارٍ القراءة من المنصة...'), 'none' => t('لا أرقام لهذا التقسيم في هذه الفترة.'), 'err' => t('تعذّرت القراءة. تحقق من الاتصال وحاول مرة أخرى.'), 'again' => t('إعادة المحاولة'), 'best' => t('الأقل تكلفة'),
            'nWeek' => t('مجموع كل يوم في الفترة المعروضة. فترة أقصر من أسبوعين لا تكفي للحكم على يوم.'), 'nDim' => strpos($platform, 'linkedin') === 0 ? t('مقروءة الآن من LinkedIn. تتأخر الأرقام 12 إلى 24 ساعة، ولا تظهر الشرائح التي لها أقل من 3 تفاعلات.') : t('مقروءة الآن من المنصة. قد يختلف مجموعها قليلًا عن أرقام الحملة، لأن بعض الأشخاص لا يُعرف عمرهم أو مكانهم.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>';
}
