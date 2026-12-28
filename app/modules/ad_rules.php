<?php
/** قواعد الحملات: تنبيه داخل الموقع فقط. لا توقف حملة ولا تغيّر ميزانية. مطفأة حتى يفعّلها من يدير التنبيهات */
function adu_rules(): array
{
    return [
        'ad_cost_up' => ['label' => t('ارتفاع تكلفة نتيجة حملة'), 'unit' => t('% ارتفاع عن الأسبوع السابق'), 'default' => 40, 'min' => 10, 'max' => 1000, 'off' => 1, 'hint' => t('يقارن تكلفة النتيجة في آخر 7 أيام مكتملة بالأيام السبعة قبلها، للحملات النشطة التي سجّلت 5 نتائج على الأقل في كل أسبوع.')],
        'ad_ctr_drop' => ['label' => t('انخفاض نسبة النقر في حملة'), 'unit' => t('% انخفاض عن الأسبوع السابق'), 'default' => 30, 'min' => 10, 'max' => 100, 'off' => 1, 'hint' => t('للحملات النشطة التي ظهرت 1000 مرة على الأقل في كل أسبوع. الانخفاض كثيرًا ما يعني أن الجمهور ملّ الإعلان.')],
        'ad_no_result' => ['label' => t('حملة تنفق بلا نتيجة'), 'unit' => t('ظهور بلا أي نتيجة في 7 أيام'), 'default' => 5000, 'min' => 1000, 'max' => 10000000, 'off' => 1, 'hint' => t('للحملات النشطة التي هدفها نتيجة، مثل العملاء المحتملين والمبيعات والرسائل والتفاعل.')],
        'ad_rejected' => ['label' => t('حملة مرفوضة أو بها خطأ'), 'unit' => '', 'default' => 0, 'min' => 0, 'max' => 0, 'off' => 1, 'hint' => t('حملة رفضتها المنصة أو توقفت بسبب خطأ.')],
    ];
}

function adu_text(string $rule, array $d): string
{
    $n = (string)($d['name'] ?? '') . ' (' . ads_platform_label((string)($d['platform'] ?? '')) . ')'; $cur = (string)($d['cur'] ?? '') ?: null;
    switch ($rule) {
        case 'ad_cost_up': return t('تكلفة النتيجة في «%s» ارتفعت %s%% في آخر 7 أيام: %s بدل %s.', $n, (int)($d['pct'] ?? 0), ads_money((float)($d['now'] ?? 0), $cur), ads_money((float)($d['was'] ?? 0), $cur));
        case 'ad_ctr_drop': return t('نسبة النقر في «%s» انخفضت %s%% في آخر 7 أيام: %s%% بدل %s%%.', $n, (int)($d['pct'] ?? 0), number_format((float)($d['now'] ?? 0), 2), number_format((float)($d['was'] ?? 0), 2));
        case 'ad_no_result': return t('أنفقت «%s» %s في آخر 7 أيام وظهرت %s مرة بلا أي نتيجة.', $n, ads_money((float)($d['spend'] ?? 0), $cur), ads_num((float)($d['imp'] ?? 0)));
        case 'ad_rejected': return t('الحملة «%s» مرفوضة أو بها خطأ. افتحها لمعرفة السبب.', $n);
    }
    return $rule;
}

/** حساب بلا اتصال: هل تنطبق القواعد على حملة، بأرقام آخر أسبوع والأسبوع السابق. @return array<string,array> */
function adu_check(array $c, array $m, array $p, array $rules): array
{
    $o = []; $on = function ($k) use ($rules) { return !empty($rules[$k]['enabled']); }; $th = function ($k) use ($rules) { return (float)$rules[$k]['threshold']; };
    $res = function ($x) { return max((float)($x['conversions'] ?? 0), 0.0) ?: (float)($x['engagement'] ?? 0); }; $kind = function ($x) { return (float)($x['conversions'] ?? 0) > 0 ? 'c' : ((float)($x['engagement'] ?? 0) > 0 ? 'e' : ''); };
    [$s1, $i1, $k1, $s0, $i0, $k0] = [(float)($m['spend'] ?? 0), (float)($m['impressions'] ?? 0), (float)($m['clicks'] ?? 0), (float)($p['spend'] ?? 0), (float)($p['impressions'] ?? 0), (float)($p['clicks'] ?? 0)];
    if ($on('ad_cost_up') && $kind($m) !== '' && $kind($m) === $kind($p) && $res($m) >= 5 && $res($p) >= 5 && $s1 > 0 && $s0 > 0) { $a = $s1 / $res($m); $b = $s0 / $res($p); $up = ($a - $b) / $b * 100; if ($up >= $th('ad_cost_up')) $o['ad_cost_up'] = ['pct' => round($up), 'now' => $a, 'was' => $b]; }
    if ($on('ad_ctr_drop') && $i1 >= 1000 && $i0 >= 1000 && $k0 > 0) { $a = $k1 / $i1 * 100; $b = $k0 / $i0 * 100; $dn = ($b - $a) / $b * 100; if ($dn >= $th('ad_ctr_drop')) $o['ad_ctr_drop'] = ['pct' => round($dn), 'now' => $a, 'was' => $b]; }
    if ($on('ad_no_result') && $s1 > 0 && $i1 >= $th('ad_no_result') && $res($m) <= 0 && ads_goal_class($c) === 'result') $o['ad_no_result'] = ['spend' => $s1, 'imp' => $i1];
    return $o;
}

/** فحص اتصال واحد. بلا جلسة، لأن المهام الدورية تستدعيه، وكل 6 ساعات على الأكثر ما لم يُطلب الفحص يدويًا */
function adu_evaluate(int $wid, array $c, array $rules, array &$errors, bool $force = false): int
{
    $keys = array_values(array_filter(array_keys(adu_rules()), function ($k) use ($rules) { return !empty($rules[$k]['enabled']); })); if (!$keys) return 0;
    $sk = 'ads_rules_at_' . $wid . '_' . (int)$c['id']; if (!$force && (int)setting($sk, 0) > time() - 21600) return 0; save_setting($sk, (string)time());
    $now = new DateTime('now', new DateTimeZone(rp_tz($wid))); $ago = function (int $n) use ($now) { return (clone $now)->modify("-$n days")->format('Y-m-d'); }; $wk = $now->format('o-W'); $new = 0;
    $get = function (string $st, int $a, int $b) use ($c, $ago) {
        $o = []; for ($p = 1; $p <= 5; $p++) { $r = $c['z']->request('GET', '/v1/ads/campaigns', array_filter(['profileId' => $c['pid'], 'status' => $st, 'fromDate' => $ago($a), 'toDate' => $ago($b), 'limit' => 100, 'page' => $p])); $l = (array)($r['campaigns'] ?? []); foreach ($l as $x) $o[($x['platform'] ?? '') . '|' . ($x['platformCampaignId'] ?? '')] = $x; if ($p >= (int)($r['pagination']['pages'] ?? 1) || !$l) break; }
        return $o;
    };
    $add = function (string $rule, array $x, array $d) use ($wid, $wk) { $id = (string)($x['platformCampaignId'] ?? ''); if ($id === '') return 0;
        return rp_add_alert($wid, $rule, $rule . ':' . $id . ':' . $wk, $d + ['name' => mb_substr((string)($x['campaignName'] ?? $id), 0, 90), 'cid' => $id, 'platform' => (string)($x['platform'] ?? ''), 'cur' => (string)($x['currency'] ?? ''), 'acc' => (string)($x['accountId'] ?? '')]); };
    $num = array_diff($keys, ['ad_rejected']);
    if ($num) { [$r, $err] = an_try(function () use ($get) { return [$get('active', 7, 1), $get('active', 14, 8)]; });
        if ($err !== null) foreach ($num as $k) $errors[$k] = $err;
        else foreach ($r[0] as $id => $x) foreach (adu_check($x, (array)($x['metrics'] ?? []), (array)($r[1][$id]['metrics'] ?? []), $rules) as $rule => $d) $new += $add($rule, $x, $d); }
    if (in_array('ad_rejected', $keys, true)) { [$r, $err] = an_try(function () use ($get) { return $get('rejected', 7, 1) + $get('error', 7, 1); });
        if ($err !== null) $errors['ad_rejected'] = $err; else foreach ($r as $x) $new += $add('ad_rejected', $x, []); }
    return $new;
}
