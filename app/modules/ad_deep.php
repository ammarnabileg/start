<?php
/** قراءات أعمق للحملة: ساعات اليوم، ومشاهدة الفيديو، ومواعيد الظهور على Google، ونص بديل للإعلان المرفوض. تُقرأ عند الطلب ولا تُحفظ */

function add_dims(string $pf): array
{
    if (ads_family($pf) === 'meta') return ['_hour' => t('ساعات اليوم'), '_video' => t('مشاهدة الفيديو')];
    return $pf === 'google' ? ['_hour' => t('ساعات اليوم')] : [];
}
/** ربط المنصة الذي يملك حساب الحملة، من الحسابات المتاحة لهذا العضو فقط */
function add_conn(Zernio $z, array $k): string
{
    $a = preg_replace('/^act_/', '', (string)($k['a'] ?? ''));
    if ($a !== '') foreach (ads_usable_accounts($z, ads_connections($z)) as $x) if (preg_replace('/^act_/', '', (string)($x['acc']['id'] ?? '')) === $a) return (string)$x['conn']['_id'];
    throw new RuntimeException(t('حساب الإعلانات غير متاح لك أو متوقف.'));
}
function add_act($l, string $type = ''): float { $n = 0.0; foreach (is_array($l) ? $l : [] as $x) if (is_array($x) && ($type === '' || ($x['action_type'] ?? '') === $type)) $n += (float)($x['value'] ?? 0); return $n; }
/** كل الصفحات حتى حد معقول، فلا يُعرض مجموع ناقص على أنه كامل */
function add_insights(Zernio $z, array $q): array
{
    $o = []; $af = null;
    for ($i = 0; $i < 6; $i++) { $r = $z->request('GET', '/v1/ads/insights', $q + ['limit' => 200, 'after' => $af]); $o = array_merge($o, array_filter((array)($r['data'] ?? []), 'is_array')); $n = $r['paging']['after'] ?? ($r['paging']['cursors']['after'] ?? null); if (!is_string($n) || $n === '' || $n === $af || count((array)($r['data'] ?? [])) < 200) return $o; $af = $n; }
    throw new RuntimeException(t('عدد الإعلانات أكبر من أن يُقرأ مرة واحدة. اختر فترة أقصر.'), 1);
}
function add_hours(Zernio $z, string $cid, array $k, string $from, string $to): array
{
    $h = array_fill(0, 24, ['s' => 0.0, 'i' => 0, 'c' => 0, 'r' => 0.0]); $kind = ''; $any = false;
    $put = function (int $n, float $s, $i, $c, $r) use (&$h, &$any) { if ($n < 0 || $n > 23) return; $h[$n]['s'] += $s; $h[$n]['i'] += (int)$i; $h[$n]['c'] += (int)$c; $h[$n]['r'] += (float)$r; if ($s > 0 || $i > 0) $any = true; };
    if ($k['p'] === 'google') { $p = (array)($z->request('GET', '/v1/ads/campaigns/' . rawurlencode($cid) . '/ad-schedule', ['platform' => 'google', 'includePerformance' => 'true', 'fromDate' => $from, 'toDate' => $to])['performance']['byHour'] ?? []); $kind = 'conversions';
        foreach ($p as $x) if (is_numeric($x['hour'] ?? null)) $put((int)$x['hour'], (float)($x['cost'] ?? 0), $x['impressions'] ?? 0, $x['clicks'] ?? 0, $x['conversions'] ?? 0); }
    else foreach (add_insights($z, ['accountId' => add_conn($z, $k), 'objectId' => $cid, 'level' => 'campaign', 'fields' => 'spend,impressions,clicks', 'breakdowns' => 'hourly_stats_aggregated_by_advertiser_time_zone', 'fromDate' => $from, 'toDate' => $to]) as $x)
        if (preg_match('/^(\d{1,2}):/', (string)($x['hourly_stats_aggregated_by_advertiser_time_zone'] ?? ''), $m)) $put((int)$m[1], (float)($x['spend'] ?? 0), $x['impressions'] ?? 0, $x['clicks'] ?? 0, 0);
    if (!$any) return ['rows' => [], 'kind' => ''];
    $o = []; foreach ($h as $n => $x) $o[] = ['l' => sprintf('%02d:00 - %02d:00', $n, $n + 1), 's' => round($x['s'], 2), 'i' => $x['i'], 'c' => $x['c'], 'r' => $kind === '' ? null : $x['r'], 'u' => false];
    return ['rows' => $o, 'kind' => $kind, 'note' => $kind === '' ? t('بتوقيت حساب الإعلانات. لا ترسل Meta النتائج حسب الساعة هنا، فالمقارنة بالنقرات.') : t('بتوقيت حساب الإعلانات. ساعة فيها أقل من 5 نتائج لا تكفي للحكم.')];
}
/** لكل إعلان فيديو: كم شخصًا بقي بعد 3 ثوانٍ، ثم عند كل ربع */
function add_video(Zernio $z, string $cid, array $k, string $from, string $to): array
{
    $q = ['25', '50', '75', '100']; $o = [];
    foreach (add_insights($z, ['accountId' => add_conn($z, $k), 'objectId' => $cid, 'level' => 'ad', 'fields' => 'ad_id,ad_name,spend,impressions,actions,video_avg_time_watched_actions,' . implode(',', array_map(function ($x) { return 'video_p' . $x . '_watched_actions'; }, $q)), 'fromDate' => $from, 'toDate' => $to]) as $x) {
        $v = add_act($x['actions'] ?? null, 'video_view'); $i = (int)($x['impressions'] ?? 0); if ($v <= 0 || $i <= 0) continue;
        $o[] = ['n' => (string)($x['ad_name'] ?? $x['ad_id'] ?? ''), 's' => round((float)($x['spend'] ?? 0), 2), 'i' => $i, 'v' => (int)$v, 'h' => round(min(100, $v / $i * 100), 1), 'q' => array_map(function ($y) use ($x, $i) { return round(min(100, add_act($x['video_p' . $y . '_watched_actions'] ?? null) / $i * 100), 1); }, $q), 't' => round(add_act($x['video_avg_time_watched_actions'] ?? null), 1)];
    }
    usort($o, function ($a, $b) { return $b['s'] <=> $a['s']; });
    return ['video' => array_slice($o, 0, 20), 'rows' => [], 'kind' => '', 'note' => t('كل نسبة من مرات الظهور. نسبة 3 ثوانٍ تقيس بداية الفيديو: إن كانت منخفضة فغيّر أول لقطة قبل النص.')];
}

/* ---------- مواعيد الظهور: Google فقط، فالمنصات الأخرى لا تتيح تعديلها من هنا ---------- */
function add_days(): array { return ['SUNDAY' => t('الأحد'), 'MONDAY' => t('الاثنين'), 'TUESDAY' => t('الثلاثاء'), 'WEDNESDAY' => t('الأربعاء'), 'THURSDAY' => t('الخميس'), 'FRIDAY' => t('الجمعة'), 'SATURDAY' => t('السبت')]; }
/** @return array{all:bool,days:array,extra:bool} extra: مواعيد أدق مما يعرضه النموذج، وحفظه يستبدلها */
function add_sched_get(Zernio $z, string $cid): array
{
    $r = $z->request('GET', '/v1/ads/campaigns/' . rawurlencode($cid) . '/ad-schedule', ['platform' => 'google']); $d = []; $x = !empty($r['stale']);
    if (!is_array($r['schedule'] ?? null)) throw new RuntimeException(t('لم ترسل المنصة المواعيد الحالية. حاول بعد قليل.')); // بلا الحالي لا نعرض نموذجًا يستبدله
    foreach ($r['schedule'] as $w) { $n = (string)($w['dayOfWeek'] ?? ''); if (!isset(add_days()[$n])) continue; if (isset($d[$n]) || !empty($w['startMinute']) || !empty($w['endMinute']) || !in_array($w['bidModifier'] ?? null, [null, 1, 1.0], true)) $x = true;
        $d[$n] = isset($d[$n]) ? [min($d[$n][0], (int)$w['startHour']), max($d[$n][1], (int)$w['endHour'])] : [(int)($w['startHour'] ?? 0), (int)($w['endHour'] ?? 24)]; }
    return ['all' => !$r['schedule'], 'days' => $d, 'extra' => $x];
}
function add_sched_put(Zernio $z, string $cid, string $json): string
{
    $in = json_decode($json, true); if (!is_array($in)) throw new RuntimeException(t('طلب غير صحيح.')); $w = []; $say = [];
    if (empty($in['all'])) { foreach (add_days() as $n => $l) { $x = $in['days'][$n] ?? null; if (!is_array($x)) continue; $a = (int)($x[0] ?? -1); $b = (int)($x[1] ?? -1); if ($a < 0 || $a > 23 || $b > 24 || $b <= $a) throw new RuntimeException(t('%s: يجب أن تكون نهاية الظهور بعد بدايته.', $l)); $w[] = ['dayOfWeek' => $n, 'startHour' => $a, 'endHour' => $b]; $say[] = $l . ' ' . $a . '-' . $b; }
        if (!$w) throw new RuntimeException(t('اختر يومًا واحدًا على الأقل. لإيقاف الحملة استخدم زر الإيقاف.')); }
    $z->request('PUT', '/v1/ads/campaigns/' . rawurlencode($cid) . '/ad-schedule', [], ['schedule' => $w]);
    return $w ? implode('، ', $say) : t('كل الأيام والساعات');
}

/* ---------- نص بديل للإعلان المرفوض: اقتراح فقط، لا يصل إلى المنصة ---------- */
function add_fix(array $ad, string $pf): array
{
    $c = (array)($ad['creative'] ?? []); $s = function (...$k) use ($c) { foreach ($k as $x) if (is_scalar($c[$x] ?? null) && trim((string)$c[$x]) !== '') return trim((string)$c[$x]); return ''; };
    $h = $s('headline', 'googleHeadline'); $b = $s('body', 'googleDescription'); $why = $ad['rejectionReason'] ?? ''; $why = is_string($why) ? $why : json_encode($why, JSON_UNESCAPED_UNICODE); if ($h . $b === '') throw new RuntimeException(t('لم ترسل المنصة نص هذا الإعلان.'), 1);
    $r = ext_ai_json('You review rejected ads. Explain in one plain sentence what most likely broke the policy, then rewrite the ad so it complies. Keep the same offer, language, brand names and true facts. Do not hide or disguise a prohibited product, do not misspell words to avoid review. If the product itself is prohibited, return an empty variants list and say so. Write "why" in ' . (lang() === 'en' ? 'English' : 'formal Arabic') . '. Shape: {"why":"","text_is_cause":true,"variants":[{"headline":"","body":""}]} with at most 3 variants.', 'Platform: ' . $pf . "\nReason from the platform: <page>" . mb_substr($why, 0, 1200) . "</page>\nAd headline: <page>" . mb_substr($h, 0, 300) . "</page>\nAd text: <page>" . mb_substr($b, 0, 2500) . '</page>', 1200);
    $v = []; foreach (array_slice((array)($r['variants'] ?? []), 0, 3) as $x) if (is_array($x) && trim(ext_clip($x['headline'] ?? '', 300) . ext_clip($x['body'] ?? '', 2500)) !== '') $v[] = ['h' => ext_clip($x['headline'] ?? '', 300), 'b' => is_string($x['body'] ?? null) ? trim(mb_substr($x['body'], 0, 2500)) : ''];
    return ['why' => ext_clip($r['why'] ?? '', 500), 'media' => ($r['text_is_cause'] ?? true) === false, 'v' => $v];
}
function add_js(string $pf, string $cid): string
{
    return '<script' . csp_nz() . '>window.ADD = ' . json_encode(['sched' => $pf === 'google' && can('ads.spend'), 'fix' => can('ads.spend'), 'days' => add_days(), 'T' => ['schedB' => t('مواعيد الظهور'), 'schedT' => t('مواعيد ظهور الحملة'), 'schedN' => t('الأيام والساعات بتوقيت حساب Google Ads. خارجها لا تظهر الإعلانات ولا تنفق.'), 'all' => t('كل الأيام والساعات'), 'some' => t('أيام وساعات محددة'), 'from' => t('من'), 'to' => t('إلى'), 'save' => t('حفظ المواعيد'), 'extra' => t('للحملة الآن مواعيد أدق (أكثر من فترة في اليوم أو تعديل مزايدة). الحفظ من هنا يستبدلها.'), 'sure' => t('تغيير مواعيد ظهور الحملة على Google الآن؟'), 'load' => t('جارٍ القراءة من المنصة...'), 'err' => t('تعذّرت القراءة. تحقق من الاتصال وحاول مرة أخرى.'), 'unk' => t('لم يصلنا تأكيد من المنصة. افتح المواعيد مرة أخرى لتتأكد قبل إعادة الحفظ.'), 'close' => t('إغلاق'),
        'fixB' => t('اكتب نصًا بديلًا'), 'fixing' => t('يُكتب النص البديل…'), 'fixN' => t('اقتراح لا يصل إلى المنصة. انسخه إلى الإعلان ثم أعد إرساله للمراجعة، والقرار للمنصة.'), 'media' => t('السبب على الأرجح في الصورة أو صفحة الهبوط، لا في النص.'), 'none' => t('لا يوجد نص بديل يحل المشكلة، لأنها في المنتج أو الصورة.'), 'copy' => t('نسخ'), 'copied' => t('نُسخ'),
        'vAd' => t('الإعلان'), 'v3' => t('أكملوا 3 ثوانٍ'), 'vAvg' => t('متوسط المشاهدة'), 'vSec' => t('%s ث'), 'vNone' => t('لا توجد مشاهدات فيديو في هذه الفترة.'), 'spend' => t('الإنفاق'), 'imp' => t('الظهور')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script><script src="assets/ad-deep.js?v=' . asset_v('assets/ad-deep.js') . '"></script>';
}
