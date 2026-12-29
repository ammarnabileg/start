<?php
/**
 * منشئ الحملات المتقدم: حملة ← مجموعات إعلانية ← إعلانات، لكل المنصات اللي زيرنيو بيدعمها.
 * المشروع بيتحفظ JSON في ad_builds، والإطلاق بيتم خطوة بخطوة (ab_launch_plan / ab_launch_step).
 */

/** المنصة الموحدة من منصة الحساب المربوط */
function ab_platform_of(string $connPlatform): string
{
    $m = ['facebook' => 'meta', 'instagram' => 'meta', 'metaads' => 'meta', 'linkedin' => 'linkedin', 'linkedinads' => 'linkedin',
        'tiktok' => 'tiktok', 'tiktokads' => 'tiktok', 'twitter' => 'x', 'xads' => 'x', 'pinterest' => 'pinterest', 'pinterestads' => 'pinterest',
        'googleads' => 'google', 'redditads' => 'reddit', 'microsoftads' => 'microsoft'];
    return $m[$connPlatform] ?? $connPlatform;
}

function ab_platform_label(string $p): string
{
    return ['meta' => 'Meta (Facebook / Instagram)', 'google' => 'Google Ads', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'pinterest' => 'Pinterest',
        'x' => 'X', 'reddit' => 'Reddit', 'microsoft' => 'Microsoft Ads', 'openai' => 'ChatGPT Ads'][$p] ?? $p;
}

/** بيانات مشروع جديد */
function ab_default_data(string $platform, string $connId, string $adAccountId, string $currency, string $accName): array
{
    $country = function_exists('ws_country') ? ws_country() : 'EG';
    $set = ab_default_adset($country, 1); $fm = ab_formats('traffic', ab_caps($platform)); if ($fm && !in_array($set['ads'][0]['format'] ?? '', $fm, true)) $set['ads'][0]['format'] = $fm[0]; // TikTok يقبل الفيديو فقط
    return [
        'v' => 1, 'platform' => $platform, 'connId' => $connId, 'adAccountId' => $adAccountId, 'currency' => $currency, 'accName' => $accName,
        'campaign' => ['name' => '', 'goal' => 'traffic', 'budgetLevel' => 'adset', 'budget' => ['amount' => '', 'type' => 'daily'], 'bidStrategy' => 'LOWEST_COST_WITHOUT_CAP',
            'bidAmount' => '', 'roasFloor' => '', 'startDate' => '', 'endDate' => '', 'offerEnd' => '', 'specialAdCategories' => [], 'pixelId' => '', 'event' => '', 'appId' => '', 'appUrl' => '', 'dest' => 'whatsapp', 'waNumber' => '', 'greet' => '', 'prefill' => '', 'beneficiary' => '', 'productSetId' => '', 'productSetName' => '', 'kind' => '', 'status' => 'PAUSED'],
        'adSets' => [$set],
    ];
}

/** تكلفة النتيجة في حملات الحساب نفسه وبالهدف نفسه خلال 90 يومًا، ليُبنى التوقع على أرقام الشركة لا على متوسط عام.
 *  يعيد لكل هدف: المقياس، والتكلفة (وللظهور تكلفة الألف)، والمدى الأوسط إن وُجدت 4 حملات فأكثر، وعدد الحملات. الهدف بلا بيانات كافية لا يظهر */
function ab_past_costs(Zernio $z, array $d): array
{
    $acc = preg_replace('~^act_~', '', (string)($d['adAccountId'] ?? '')); $cur = (string)($d['currency'] ?? ''); if ($acc === '') return [];
    $all = ads_campaigns_all($z, ['fromDate' => (new DateTime('-90 days'))->format('Y-m-d'), 'toDate' => (new DateTime())->format('Y-m-d')]);
    $re = ['lead_generation' => '/LEAD/', 'conversions' => '/SALES|CONVERSION|PURCHASE|VALUE/', 'catalog_sales' => '/CATALOG|SALES|PURCHASE/', 'messages' => '/MESSAG|CONVERSATION/', 'app_promotion' => '/APP_|INSTALL/', 'traffic' => 'traffic', 'awareness' => 'aware', 'video_views' => 'aware'];
    $o = [];
    foreach ($re as $goal => $q) {
        $k = $q === 'traffic' ? 'clicks' : ($q === 'aware' ? 'impressions' : 'conversions'); $sp = 0.0; $n = 0.0; $cs = []; $u = $k === 'impressions' ? 1000 : 1;
        foreach ($all as $c) {
            if (preg_replace('~^act_~', '', (string)($c['platformAdAccountId'] ?? '')) !== $acc || (string)($c['currency'] ?? '') !== $cur) continue;
            if ($k !== 'conversions') { if (ads_goal_class($c) !== $q) continue; }
            else { $og = $c['optimizationGoal'] ?? ''; $t = strtoupper((string)($c['platformObjective'] ?? '') . ' ' . (string)($c['goal'] ?? '') . ' ' . (is_array($og) ? implode(' ', array_filter($og, 'is_string')) : (string)$og)); if (!preg_match($q, $t) || $goal === 'conversions' && preg_match('/LEAD|MESSAG|CATALOG/', $t)) continue; }
            $s = (float)($c['metrics']['spend'] ?? 0); $v = (float)($c['metrics'][$k] ?? 0); if ($s <= 0) continue;
            $sp += $s; $n += $v; $cs[] = $v > 0 ? $s / $v * $u : INF; // حملة صرفت بلا نتيجة ترفع التكلفة ولا تُخفى
        }
        if ($n < ['conversions' => 20, 'clicks' => 100, 'impressions' => 5000][$k]) continue;
        sort($cs); $x = count($cs); $hi = $x >= 4 ? $cs[(int)floor(($x - 1) * .75)] : INF;
        $o[$goal] = ['k' => $k, 'c' => $sp / $n * $u, 'lo' => is_finite($hi) ? $cs[(int)floor(($x - 1) * .25)] : null, 'hi' => is_finite($hi) ? $hi : null, 'n' => $x];
    }
    return $o;
}
/** يفتح روابط الإعلانات قبل الإطلاق: هل تعمل، وكم تستغرق، وهل تناسب الجوال، وهل عليها بيكسل الحملة. لا يمنع الإطلاق */
function ab_check_links(array $d): array
{
    $us = [];
    foreach ($d['adSets'] ?? [] as $st) foreach ($st['ads'] ?? [] as $ad) foreach (array_merge([$ad['linkUrl'] ?? ''], ($ad['format'] ?? '') === 'carousel' ? array_column((array)($ad['cards'] ?? []), 'linkUrl') : []) as $u) if (preg_match('~^https://~i', $u = trim((string)$u))) $us[$u] = 1;
    $px = (string)($d['campaign']['pixelId'] ?? ''); $o = []; $all = count($us);
    foreach (array_slice(array_keys($us), 0, 6) as $u) {
        $t0 = microtime(true); $r = safe_fetch($u, ['max' => 1500000, 'timeout' => 8, 'ua' => 'Mozilla/5.0 (compatible; link-check)']); $ms = (int)round((microtime(true) - $t0) * 1000); $w = [];
        if (!empty($r['err']) && preg_match('~\((401|403|405|429|503)\)~', (string)$r['err'], $mm)) { $o[] = ['u' => $u, 'ok' => true, 'q' => true, 'msg' => [t('يمنع الموقع الفحص الآلي (%s). افتح الصفحة بنفسك للتأكد.', $mm[1])]]; continue; }
        if (!empty($r['err'])) { $o[] = ['u' => $u, 'ok' => false, 'msg' => [(string)$r['err']]]; continue; }
        $h = (string)($r['body'] ?? ''); $html = stripos((string)$r['type'], 'html') !== false;
        if ($ms > 4000) $w[] = t('بطيئة: استغرق فتحها %s ثانية.', round($ms / 1000, 1));
        if ($html && !preg_match('~<meta[^>]+name=["\']?viewport~i', $h)) $w[] = t('قد لا تكون مناسبة للجوال.');
        if (strtolower(preg_replace('~^www\.~i', '', (string)parse_url($u, PHP_URL_HOST))) !== strtolower(preg_replace('~^www\.~i', '', (string)parse_url($r['url'], PHP_URL_HOST)))) $w[] = t('تحوّل الزائر إلى موقع آخر: %s', (string)parse_url($r['url'], PHP_URL_HOST));
        if ($px !== '' && $html && strpos($h, $px) === false) $w[] = stripos($h, 'googletagmanager.com') !== false ? t('لم نجد البيكسل في الصفحة، وقد يكون مضافًا عبر Google Tag Manager.') : t('لم نجد بيكسل الحملة في الصفحة، فقد لا تُحتسب النتائج.');
        $o[] = ['u' => $u, 'ok' => true, 'msg' => $w];
    }
    return ['list' => $o, 'more' => max(0, $all - 6)];
}
/** أقرب المواسم خلال أربعة أشهر، مع موعد بدء مقترح قبلها بأسبوعين: [الاسم، يوم الموسم، البداية، النهاية، تقريبي] */
function ab_seasons(): array
{
    if (!function_exists('ps_seasons')) return [];
    $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz); $o = [];
    foreach (ps_seasons($now->modify('+1 day')->format('Y-m-d'), (clone $now)->modify('+120 days')->format('Y-m-d')) as $s) {
        $d = new DateTime($s['d'], $tz); $st = (clone $d)->modify('-14 days'); if ($st < $now) $st = clone $now;
        $en = in_array($s['n'], ['بداية رمضان', 'Ramadan begins'], true) ? (clone $d)->modify('+29 days') : $d; // رمضان شهر كامل لا يوم
        $o[] = ['n' => $s['n'], 'd' => $s['d'], 'dl' => fmt_date($d->format('Y-m-d') . ' 12:00', 'd/m/Y'), 's' => $st->format('Y-m-d') . 'T09:00', 'e' => $en->format('Y-m-d') . 'T23:59', 'x' => !empty($s['approx'])];
        if (count($o) >= 5) break;
    }
    return $o;
}

function ab_default_adset(string $country, int $n): array
{
    return [
        'id' => 's' . bin2hex(random_bytes(3)), 'name' => '', 'budget' => ['amount' => '', 'type' => 'daily'], 'optimizationGoal' => '',
        'targeting' => ['countries' => [$country], 'excludeCountries' => [], 'regions' => [], 'cities' => [], 'pins' => [], 'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all',
            'languages' => [], 'interests' => [], 'behaviors' => [], 'workPositions' => [], 'workIndustries' => [], 'workEmployers' => [], 'industries' => [], 'seniorities' => [], 'jobFunctions' => [], 'skills' => [], 'companySizes' => [], 'advantage' => 0, 'audienceId' => '', 'audienceExclude' => [],
            'placementsMode' => 'auto', 'placements' => [], 'userDevice' => [], 'userOs' => []],
        'ads' => [ab_default_ad()],
    ];
}

function ab_default_ad(): array
{
    return ['id' => 'a' . bin2hex(random_bytes(3)), 'name' => '', 'format' => 'image', 'headline' => '', 'body' => '', 'headlines' => [], 'bodies' => [],
        'cta' => 'LEARN_MORE', 'linkUrl' => '', 'imageUrl' => '', 'videoUrl' => '', 'thumbnailUrl' => '', 'cards' => [], 'leadGenFormId' => '', 'whatsappPhoneNumber' => '',
        'assets' => [], 'assetKind' => 'image', 'storyUrl' => '', 'catFmt' => '',
        'longHeadline' => '', 'bizName' => '', 'squareUrl' => '', 'logoUrl' => '', 'ytId' => ''];
}

function ab_list(int $wid): array
{
    $st = db()->prepare("SELECT id, name, platform, state, progress, updated_at, created_by" . (acc_allowed() === null ? '' : ', data') . " FROM ad_builds WHERE workspace_id = ? ORDER BY updated_at DESC LIMIT 100");
    $st->execute([$wid]); $out = [];
    foreach ($st->fetchAll() as $r) {
        if (isset($r['data'])) { if (!ab_allowed(['data' => json_decode((string)$r['data'], true) ?: []])) continue; unset($r['data']); }
        $pr = json_decode((string)$r['progress'], true) ?: []; unset($r['progress']);
        $r['started'] = !empty($pr['done']) || ($pr['inflight'] ?? null) !== null;
        $out[] = $r;
    }
    return $out;
}

/** هل يُسمح لهذا العضو بحساب هذا المشروع؟ */
function ab_allowed(array $b): bool { return acc_ok((string)($b['data']['connId'] ?? '')); }

/** بدأ إرسال المشروع إلى المنصة: لا تعديل ولا حذف بعدها */
function ab_started(array $b): bool { return !in_array($b['state'], ['draft', 'failed'], true) || !empty($b['progress']['done']) || ($b['progress']['inflight'] ?? null) !== null; }

/** تاريخ محلي (datetime-local) بتوقيت الشركة، أو null */
function ab_date($s): ?DateTime
{
    $s = is_string($s) ? trim($s) : ''; if (!preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$/', $s)) return null;
    try { return new DateTime($s, new DateTimeZone(site_timezone())); } catch (Throwable $e) { return null; }
}

/**
 * إعادة ربط الحساب من صفحة التكاملات تعطيه معرّفًا جديدًا، فتبقى الحملة على معرّف ملغى ويرد كل بحث بـ 404.
 * يرجع '' إن كان الربط سليمًا، 'fixed' إن وُجد حساب الإعلانات نفسه تحت اتصال آخر وحُفظ، و'lost' إن لم يعد متاحًا.
 */
function ab_relink(int $wid, array &$b, array $targets): string
{
    $d = $b['data']; if (ads_target($targets, (string)$d['connId'], (string)$d['adAccountId'])) return '';
    if (ab_started($b)) return 'lost'; // حملة بدأ إطلاقها: لا نغيّر حسابها من تلقاء أنفسنا
    foreach ($targets as $t) {
        if ((string)($t['acc']['id'] ?? '') !== (string)$d['adAccountId'] || ab_platform_of((string)($t['conn']['platform'] ?? '')) !== (string)$d['platform']) continue;
        $d['connId'] = (string)$t['conn']['_id']; $rv = ab_save($wid, (int)$b['id'], $d); if ($rv === '') return 'lost';
        $b['data'] = $d; $b['rev'] = $rv; return 'fixed';
    }
    return 'lost';
}

/** موقع الشركة كرابط https للإعلانات الجديدة، أو فارغ */
function ab_site(): string
{
    $u = function_exists('kb_get') ? trim((string)(kb_get((int)ws('id'))['contact']['website'] ?? '')) : ''; if ($u === '') return '';
    $u = preg_match('~^https?://~i', $u) ? preg_replace('~^http://~i', 'https://', $u) : 'https://' . $u;
    return filter_var($u, FILTER_VALIDATE_URL) ? $u : '';
}

/** اسم توقيت الشركة كما يُعرض: «الرياض (UTC+3)» */
function ab_tz_label(): string
{
    $z = site_timezone(); $n = ['Asia/Riyadh' => t('الرياض'), 'Africa/Cairo' => t('القاهرة'), 'Asia/Dubai' => t('دبي'), 'Asia/Kuwait' => t('الكويت'), 'Asia/Qatar' => t('الدوحة')][$z] ?? str_replace('_', ' ', (string)substr(strrchr('/' . $z, '/'), 1));
    $o = (new DateTime('now', new DateTimeZone($z)))->getOffset(); $h = intdiv(abs($o), 3600); $m = intdiv(abs($o) % 3600, 60);
    return $n . ' (UTC' . ($o < 0 ? '-' : '+') . $h . ($m ? ':' . sprintf('%02d', $m) : '') . ')';
}

/** مدة الحملة بالأيام. 0 = بلا نهاية */
function ab_days(array $d): int
{
    $e = ab_date($d['campaign']['endDate'] ?? ''); if (!$e) return 0;
    $now = new DateTime('now', new DateTimeZone(site_timezone())); $s = ab_date($d['campaign']['startDate'] ?? ''); if (!$s || $s < $now) $s = $now;
    return max(1, (int)ceil(($e->getTimestamp() - $s->getTimestamp()) / 86400));
}

/** مبلغ ميزانية بالقراءة نفسها التي تُرسل للمنصة: «1,000» ألف لا واحد، و«٥٠٠» خمسمئة لا صفر */
function ab_amt($v, array $d): float { return (float)ads_amount($v, (string)($d['currency'] ?? '')); }

/** كل الميزانيات الفعلية التي ستُرسل: [[المبلغ, النوع], ...] (الحملة وحدها مع CBO، وإلا كل المجموعات) */
function ab_budgets(array $d): array
{
    if (($d['campaign']['budgetLevel'] ?? '') === 'campaign' && ab_caps((string)($d['platform'] ?? ''))['cbo']) return [[ab_amt($d['campaign']['budget']['amount'] ?? 0, $d), (string)($d['campaign']['budget']['type'] ?? 'daily')]];
    return array_map(function ($s) use ($d) { return [ab_amt($s['budget']['amount'] ?? 0, $d), (string)($s['budget']['type'] ?? 'daily')]; }, array_values((array)($d['adSets'] ?? [])));
}
/** نسخ حملة على حسابات تانية (cloneOf): [adAccountId => ['id','name','state']] - عشان مانعملش نسختين لنفس الحساب */
function ab_copies(int $wid, int $srcId): array
{
    $st = db()->prepare("SELECT id, name, state, JSON_UNQUOTE(JSON_EXTRACT(data, '$.adAccountId')) AS acc FROM ad_builds WHERE workspace_id = ? AND CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.cloneOf')) AS UNSIGNED) = ?"); // MySQL لا يساوي رقم JSON بالنص المُرسل، فكانت النسخ الموجودة لا تظهر
    $st->execute([$wid, $srcId]);
    $out = []; foreach ($st->fetchAll() as $r) $out[(string)$r['acc']] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'state' => (string)$r['state']];
    return $out;
}

/** إجمالي الصرف اليومي المتوقع: مجموع كل المجموعات لا أولاها، والإجمالية تُقسم على الأيام. يعتمد عليه حد الصرف في الإطلاق الآلي */
function ab_main_budget(array $d): float
{
    $n = 0.0; $days = max(1, ab_days($d) ?: 1);
    foreach (ab_budgets($d) as [$a, $t]) $n += $t === 'lifetime' ? $a / $days : $a;
    return round($n, 2);
}

/** مجموع المبالغ كما أُدخلت (لتعديل ميزانية النسخ) */
function ab_total_budget(array $d): float { return round(array_sum(array_column(ab_budgets($d), 0)), 3); }

/** تغيير ميزانية نسخة: المبلغ هو الإجمالي، ويُوزع على المجموعات بنسبها */
function ab_scale_budget(array $d, float $amount): array
{
    if ($amount <= 0) return $d;
    $cbo = ($d['campaign']['budgetLevel'] ?? '') === 'campaign' && ab_caps((string)($d['platform'] ?? ''))['cbo'];
    if ($cbo) { $d['campaign']['budget']['amount'] = $amount; return $d; }
    $dec = ads_cur_decimals((string)($d['currency'] ?? '')); $w = array_column(ab_budgets($d), 0);
    if (array_sum($w) <= 0) $w = array_values((array)($d['shares'] ?? [])); // نسخة بعملة أخرى: النِّسب محفوظة والمبالغ فارغة
    if (count($w) !== count((array)$d['adSets']) || array_sum($w) <= 0) $w = array_fill(0, count((array)$d['adSets']), 1);
    $left = $amount; $sum = array_sum($w); $n = count($w); $k = 0;
    foreach ($d['adSets'] as $i => $st) { $v = $k === $n - 1 ? round($left, $dec) : floor($amount * $w[$k] / $sum * pow(10, $dec)) / pow(10, $dec); $left -= $v; $d['adSets'][$i]['budget']['amount'] = $v; $k++; }
    return $d;
}

/** عند الانتقال إلى حساب آخر: يفرغ ما يخص الحساب القديم. $lost = أسماء ما أُفرغ ليختاره المستخدم من جديد */
function ab_drop_account(array $d, bool $newConn, ?array &$lost = null): array
{
    $lost = []; $c = &$d['campaign'];
    foreach (['pixelId' => t('البيكسل'), 'productSetId' => t('الكتالوج'), 'appId' => t('التطبيق')] + ($newConn ? ['waNumber' => t('رقم واتساب')] : []) as $k => $n) if (!empty($c[$k])) { $lost[$n] = 1; $c[$k] = ''; if ($k === 'productSetId') $c['productSetName'] = ''; }
    foreach ((array)($d['adSets'] ?? []) as $i => $s) {
        if (!empty($s['targeting']['audienceId']) || !empty($s['targeting']['audienceExclude'])) $lost[t('الجماهير المخصصة')] = 1;
        $d['adSets'][$i]['targeting']['audienceId'] = ''; $d['adSets'][$i]['targeting']['audienceExclude'] = [];
        foreach ((array)($s['ads'] ?? []) as $j => $a) { if (!empty($a['leadGenFormId'])) $lost[t('نموذج العملاء')] = 1; $d['adSets'][$i]['ads'][$j]['leadGenFormId'] = ''; }
    }
    $lost = array_keys($lost);
    return $d;
}

/** يفرغ المبالغ ويحفظ نسبها (عند النسخ إلى حساب بعملة أخرى: 500 جنيه ليست 500 دولار) */
function ab_blank_budget(array $d): array
{
    $d['shares'] = array_map(function ($s) use ($d) { return ab_amt($s['budget']['amount'] ?? 0, $d); }, array_values((array)$d['adSets']));
    $d['campaign']['budget']['amount'] = ''; $d['campaign']['bidAmount'] = '';
    foreach ((array)$d['adSets'] as $i => $s) $d['adSets'][$i]['budget']['amount'] = '';
    return $d;
}

/** شكل المشروع القادم من المتصفح: الحقول المعروفة فقط وبأنواعها. الحساب والعملة والنسخة تبقى من المحفوظ */
/** أشكال الإعلان المتاحة مع هدف الحملة: الكتالوج شكل وحيد لهدفه، والرسائل وإعجابات الصفحة بلا مرن ولا تخصيص أماكن */
/** نوع حملة خاص بالمنصة: pmax وdemand_gen في Google، وsmart في TikTok، أو '' للعادية */
function ab_kind(array $d): string
{
    $k = (string)($d['campaign']['kind'] ?? ''); return in_array($k, ab_caps((string)$d['platform'])['kinds'] ?? [], true) ? $k : '';
}
function ab_formats(string $goal, array $C): array
{
    if ($goal === 'catalog_sales') return ['catalog'];
    return array_values(array_diff($C['formats'], ['catalog'], in_array($goal, ['messages', 'page_likes'], true) ? ['flex', 'placement'] : [], $goal === 'page_likes' ? ['carousel'] : []));
}
function ab_clean(array $in, array $old): array
{
    $def = ab_default_data((string)($old['platform'] ?? 'meta'), '', '', '', ''); $str = function ($v, int $n = 5000) { return is_scalar($v) ? mb_substr(trim((string)$v), 0, $n) : ''; };
    $bud = function ($b) use ($str) { return ['amount' => is_scalar($b['amount'] ?? '') ? (is_string($b['amount'] ?? '') ? $str($b['amount'] ?? '', 30) : $b['amount']) : '', 'type' => ($b['type'] ?? '') === 'lifetime' ? 'lifetime' : 'daily']; };
    $c = array_intersect_key((array)($in['campaign'] ?? []), $def['campaign']) + $def['campaign'];
    foreach (['name' => 200, 'goal' => 40, 'budgetLevel' => 20, 'bidStrategy' => 60, 'bidAmount' => 30, 'roasFloor' => 30, 'startDate' => 20, 'endDate' => 20, 'offerEnd' => 10, 'status' => 10, 'pixelId' => 60, 'event' => 60, 'appId' => 60, 'appUrl' => 500, 'dest' => 20, 'waNumber' => 20, 'greet' => 300, 'prefill' => 300, 'beneficiary' => 200, 'productSetId' => 40, 'productSetName' => 200, 'kind' => 20] as $k => $n) $c[$k] = $str($c[$k], $n);
    $c['budget'] = $bud((array)$c['budget']); $c['specialAdCategories'] = array_values(array_filter((array)$c['specialAdCategories'], 'is_string'));
    $sets = []; $dt = $def['adSets'][0]['targeting'];
    foreach (array_slice(array_values(array_filter((array)($in['adSets'] ?? []), 'is_array')), 0, 50) as $s) {
        $t = array_intersect_key((array)($s['targeting'] ?? []), $dt) + $dt;
        foreach ($t as $k => $v) { if (is_array($dt[$k])) $t[$k] = array_slice(array_values((array)$v), 0, 250); elseif (!is_scalar($v)) $t[$k] = $dt[$k]; }
        foreach ($t['cities'] as $k => $g) if (is_array($g) && !empty($g['radius'])) $t['cities'][$k]['radius'] = max(17, min(80, (int)$g['radius'])); // أقل من 17 كم حول مدينة = جمهور صفر على Meta
        $t['pins'] = array_values(array_filter(array_map(function ($x) use ($str) { // دبابيس الخريطة: إحداثيات صالحة ونصف قطر تقبله Meta (1 إلى 80 كم)
            if (!is_array($x) || !is_numeric($x['lat'] ?? null) || !is_numeric($x['lng'] ?? null) || abs($x['lat']) > 90 || abs($x['lng']) > 180) return null;
            return ['lat' => round((float)$x['lat'], 5), 'lng' => round((float)$x['lng'], 5), 'radius' => max(1, min(80, (int)($x['radius'] ?? 15))), 'name' => $str($x['name'] ?? '', 100), 'cc' => preg_match('/^[A-Z]{2}$/', (string)($x['cc'] ?? '')) ? $x['cc'] : ''];
        }, array_slice($t['pins'], 0, 50))));
        // نصف قطر المدينة أقل من 17 كم يعطي جمهورًا صفرًا على Meta
        $t['cities'] = array_values(array_filter(array_map(function ($g) { if (is_array($g) && !empty($g['radius'])) $g['radius'] = max(17, min(80, (int)$g['radius'])); return $g; }, $t['cities']), 'is_array'));
        $ads = [];
        foreach (array_slice(array_values(array_filter((array)($s['ads'] ?? []), 'is_array')), 0, 50) as $a) {
            $da = ab_default_ad(); $x = array_intersect_key($a, $da) + $da;
            foreach ($da as $k => $v) $x[$k] = is_array($v) ? array_slice(array_values((array)$x[$k]), 0, 10) : $str($x[$k]);
            if (preg_match('~(?:youtu\.be/|[?&]v=|/shorts/|/embed/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', $x['ytId'], $ym)) $x['ytId'] = $ym[1]; $x['assets'] = array_map($str, $x['assets']); $x['assetKind'] = $x['assetKind'] === 'video' ? 'video' : 'image';
            if ($old['platform'] === 'meta' && !in_array($x['format'], ab_formats($c['goal'], ab_caps('meta')), true) && in_array($x['format'], ['flex', 'placement', 'catalog', 'image', 'video', 'carousel'], true)) $x['format'] = ab_formats($c['goal'], ab_caps('meta'))[0];
            $x['headlines'] = array_map($str, $x['headlines']); $x['bodies'] = array_map($str, $x['bodies']);
            $x['cards'] = array_map(function ($cd) use ($str) { $o = []; foreach (['imageUrl', 'linkUrl', 'headline', 'description'] as $k) $o[$k] = $str(is_array($cd) ? ($cd[$k] ?? '') : '', 2000); return $o; }, $x['cards']);
            if (is_array($a['art'] ?? null)) $x['art'] = array_map($str, array_intersect_key($a['art'], array_flip(['concept', 'composition', 'palette', 'overlay', 'prompt'])));
            if (isset($a['angle'])) $x['angle'] = $str($a['angle'], 200);
            $ads[] = $x;
        }
        $sets[] = ['id' => $str($s['id'] ?? '', 20), 'name' => $str($s['name'] ?? '', 200), 'budget' => $bud((array)($s['budget'] ?? [])), 'optimizationGoal' => $str($s['optimizationGoal'] ?? '', 60), 'targeting' => $t, 'ads' => $ads];
    }
    return array_merge($old, ['campaign' => $c, 'adSets' => $sets]);
}

/** إطلاق توقف في منتصفه: يُسمح بتصحيح ما لم يُنشأ بعد فقط. ما أُنشئ على المنصة وترتيب الخطوات يبقيان كما هما. null = تغيّر الهيكل */
function ab_merge_partial(array $new, array $old, array $done): ?array
{
    $plan = ab_plan($old); if (count($new['adSets']) !== count($old['adSets'])) return null;
    $new['campaign'] = $old['campaign'];
    foreach ($done as $i) { $s = $plan[$i] ?? null; if (!isset($s['si'])) continue; $si = $s['si'];
        if (!isset($s['ai'])) { $new['adSets'][$si] = $old['adSets'][$si]; continue; }
        if ($s['ai'] === 0) $new['adSets'][$si] = ['ads' => $new['adSets'][$si]['ads'], 'split' => true] + $old['adSets'][$si]; // بدأت إعلانًا إعلانًا فتكمل كذلك
        $new['adSets'][$si]['ads'][$s['ai']] = $old['adSets'][$si]['ads'][$s['ai']]; }
    $np = ab_plan($new); foreach ($done as $i) if (array_diff_key((array)($np[$i] ?? []), ['ads' => 1]) != array_diff_key((array)($plan[$i] ?? []), ['ads' => 1])) return null; // ما اكتمل يبقى في مكانه
    return $new;
}

/** فحص الخادم قبل الإطلاق: لا نعتمد على فحص المتصفح. يرجع قائمة أخطاء. $only = أرقام المجموعات الباقية عند استكمال إطلاق توقف */
/** بصمة المجموعة: جمهورها وإعلاناتها بلا أسماء ولا ميزانية. بصمتان متساويتان = مجموعة مكررة */
function ab_set_key(array $st): string
{
    $t = (array)($st['targeting'] ?? []); $o = [];
    foreach ($t as $k => $v) {
        if (is_array($v)) { $v = array_map(function ($x) { return is_array($x) ? (string)($x['id'] ?? $x['key'] ?? (($x['lat'] ?? '') . ',' . ($x['lng'] ?? ''))) . '|' . ($x['radius'] ?? '') : (string)$x; }, $v); sort($v); if (!$v) continue; }
        elseif ($v === '' || $v === null || $v === false) continue;
        $o[$k] = $v;
    }
    ksort($o); $ads = array_map(function ($a) { unset($a['id'], $a['name'], $a['art'], $a['angle']); ksort($a); return json_encode($a); }, (array)($st['ads'] ?? [])); sort($ads);
    return md5(json_encode([$o, $ads]));
}
/** رقم واتساب بصيغة +9665… أو '' إن كان غير صالح */
function ab_phone($n): string
{
    $n = preg_replace('/[\s()\-.]+/', '', strtr((string)$n, array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)))); $n = preg_replace('/^00/', '+', $n);
    return preg_match('/^\+[1-9]\d{7,14}$/', $n) ? $n : '';
}
/** حقول إعلان المحادثة المشتركة بين منشئ الحملات وصفحة الترويج */
function ab_chat_fields(array $c): array
{
    $o = ['destination' => (string)$c['dest']]; if ($o['destination'] === 'whatsapp' && ($n = ab_phone($c['waNumber'] ?? '')) !== '') $o['whatsappPhoneNumber'] = $n;
    return $o;
}
/** شروط مواد Performance Max وDemand Gen. نسخة مطابقة منها في ad-builder.js (gErr) */
function ab_google_errors(array $ad, string $kind): array
{
    $S = ab_strings(); $E = []; $pm = $kind === 'pmax'; $yt = (string)($ad['ytId'] ?? ''); $hm = $pm ? 30 : 40;
    $h = ab_texts($ad, 'headline', 'headlines'); $b = ab_texts($ad, 'body', 'bodies'); $len = function (array $l) { return $l ? max(array_map('mb_strlen', $l)) : 0; }; $u = function ($v) { return (bool)preg_match('~^https://.~', (string)$v); };
    if (count($h) < ($pm ? 3 : 1)) $E[] = $pm ? $S['iG3H'] : $S['iHead']; if ($len($h) > $hm) $E[] = t('العنوان أطول من %s حرف', $hm);
    if (count($b) < ($pm ? 2 : 1)) $E[] = $pm ? $S['iG2D'] : $S['iBody']; if ($len($b) > 90) $E[] = t('النص أطول من %s حرف', 90);
    if ($pm && $b && min(array_map('mb_strlen', $b)) > 60) $E[] = $S['iG60'];
    if (($pm || $yt !== '') && (trim((string)($ad['longHeadline'] ?? '')) === '' || mb_strlen((string)$ad['longHeadline']) > 90)) $E[] = $S['iGLong'];
    if (trim((string)($ad['bizName'] ?? '')) === '' || mb_strlen((string)$ad['bizName']) > 25) $E[] = $S['iGBiz'];
    if ($yt !== '' && !preg_match('/^[A-Za-z0-9_-]{11}$/', $yt)) $E[] = $S['iGYt'];
    if (!$u($ad['logoUrl'] ?? '')) $E[] = $S['iGLogo'];
    foreach (['imageUrl', 'squareUrl'] as $k) if (($ad[$k] ?? '') !== '' && !$u($ad[$k])) { $E[] = $S['iImg']; break; }
    if ($pm ? !($u($ad['imageUrl']) && $u($ad['squareUrl'] ?? '')) : ($yt === '' && !$u($ad['imageUrl']) && !$u($ad['squareUrl'] ?? ''))) $E[] = $pm ? $S['iGImg2'] : $S['iGImg1'];
    if (!$u($ad['linkUrl'])) $E[] = $S['iLink'];
    return $E;
}
function ab_errors(array $d, ?array $only = null): array
{
    $S = ab_strings(); $C = ab_caps((string)$d['platform']); $c = $d['campaign']; $cur = (string)($d['currency'] ?? ''); $E = [];
    $https = function ($u) { return is_string($u) && filter_var($u, FILTER_VALIDATE_URL) && stripos($u, 'https://') === 0; };
    $cbo = $C['cbo'] && ($c['budgetLevel'] ?? '') === 'campaign'; $min = $cur === 'USD' ? (float)$C['minDaily'] : 0.0; $days = ab_days($d); // الحد الأدنى المعروف بالدولار فقط
    $bud = function (array $b, string $w) use (&$E, $cur, $C, $min, $c, $days, $S) {
        $ty = (string)($b['type'] ?? 'daily'); if (!in_array($ty, $C['budgetTypes'], true)) { $E[] = $w . t('نوع الميزانية غير مدعوم على هذه المنصة'); return; }
        $n = ads_amount($b['amount'] ?? '', $cur, $er, $ty === 'daily' ? $min : $min * max(1, $days)); if ($n === null) $E[] = $w . t('الميزانية: %s', $er);
        if ($ty === 'lifetime' && ($c['endDate'] ?? '') === '') $E[] = $w . t('الميزانية الإجمالية محتاجة تاريخ نهاية.');
    };
    if (trim((string)$c['name']) === '') $E[] = $S['iName'];
    if (!in_array($c['goal'], $C['goals'], true)) $E[] = $S['iGoal'];
    if ($cbo) $bud($c['budget'], '');
    $now = new DateTime('now', new DateTimeZone(site_timezone())); $s = ab_date($c['startDate']); $e = ab_date($c['endDate']);
    if (($c['startDate'] !== '' && !$s) || ($c['endDate'] !== '' && !$e)) $E[] = t('صيغة التاريخ غير صحيحة.');
    if ($only === null && $s && $s < (clone $now)->modify('-10 minutes')) $E[] = t('تاريخ البداية مضى. اختر تاريخًا قادمًا أو اتركه فارغًا.');
    if ($e && $e <= $now) $E[] = t('تاريخ النهاية مضى. اختر تاريخًا قادمًا.'); elseif ($e && $s && $e <= $s) $E[] = $S['iDates'];
    if (in_array($c['bidStrategy'], ['LOWEST_COST_WITH_BID_CAP', 'COST_CAP'], true) && ads_amount($c['bidAmount'], $cur) === null) $E[] = $S['iBid'];
    if ($c['bidStrategy'] === 'LOWEST_COST_WITH_MIN_ROAS' && !((float)$c['roasFloor'] > 0)) $E[] = $S['iRoas'];
    $kind = ab_kind($d); $gk = in_array($kind, ['pmax', 'demand_gen'], true);
    if ($gk && (count($d['adSets']) > 1 || count($d['adSets'][0]['ads'] ?? []) > 1)) $E[] = $S['iKindOne'];
    if ($kind === 'smart') {
        if (count($d['adSets']) > 1) $E[] = $S['iSmartOne'];
        if (!in_array($c['goal'], ['conversions', 'lead_generation', 'app_promotion'], true)) $E[] = $S['iSmartGoal'];
        elseif ($c['goal'] === 'lead_generation' && trim((string)$c['pixelId']) === '') $E[] = $S['iPixel'];
        if ($c['goal'] !== 'app_promotion' && !isset($S['eventsP']['tiktok'][$c['event'] ?? ''])) $E[] = $S['iEvent'];
    }
    if ($d['platform'] === 'reddit' && $c['goal'] === 'conversions' && !isset($S['eventsP']['reddit'][$c['event'] ?? ''])) $E[] = $S['iEvent'];
    $cat = $c['goal'] === 'catalog_sales'; if ($cat && !preg_match('/^\d{5,30}$/', (string)($c['productSetId'] ?? ''))) $E[] = $S['iPset'];
    if (($cat || $c['goal'] === 'conversions') && trim((string)($c['pixelId'] ?? '')) === '') $E[] = $S['iPixel']; elseif (($cat || $c['goal'] === 'conversions') && (string)$d['platform'] === 'meta' && ($c['event'] ?? '') === '') $E[] = $S['iEvent'];
    if ($c['goal'] === 'app_promotion' && (trim((string)($c['appId'] ?? '')) === '' || !$https($c['appUrl'] ?? ''))) $E[] = $S['iApp'];
    if ($c['goal'] === 'messages') {
        if (!in_array($c['dest'] ?? '', ['whatsapp', 'messenger', 'instagram_direct'], true)) $E[] = $S['iDest'];
        if (($c['dest'] ?? '') === 'whatsapp' && trim((string)($c['waNumber'] ?? '')) !== '' && ab_phone($c['waNumber']) === '') $E[] = $S['iWaNum'];
        if ((trim((string)($c['greet'] ?? '')) === '') !== (trim((string)($c['prefill'] ?? '')) === '')) $E[] = $S['iGreet'];
    }
    if ($only !== null) $E = []; // الحملة نفسها أُنشئت بالفعل
    if (!$d['adSets']) $E[] = $S['iNoSets'];
    if ($only === null) { $seen = []; foreach ($d['adSets'] as $si => $st) { $k = ab_set_key($st); if (isset($seen[$k])) $E[] = t('«%s» و«%s» متطابقتان في الجمهور والإعلانات، فستتنافسان على المشاهد نفسه. غيّر إحداهما أو احذفها.', trim((string)$d['adSets'][$seen[$k]]['name']) ?: t('مجموعة %s', $seen[$k] + 1), trim((string)$st['name']) ?: t('مجموعة %s', $si + 1)); else $seen[$k] = $si; } }
    foreach ($d['adSets'] as $si => $st) {
        if ($only !== null && !in_array($si, $only, true)) continue;
        $w = (trim((string)$st['name']) ?: t('مجموعة %s', $si + 1)) . ': '; $tg = $st['targeting'];
        if (!$cbo) $bud($st['budget'], $w);
        if (empty($tg['countries']) && empty($tg['regions']) && empty($tg['cities']) && (empty($tg['pins']) || empty($C['targeting']['pins']))) $E[] = $w . $S['iGeo'];
        if (array_diff((array)($tg['countries'] ?? []), ads_iso())) $E[] = $w . $S['iGeo'];
        if (!empty($C['targeting']['pins'])) foreach ((array)($tg['pins'] ?? []) as $pn) if (($pn['cc'] ?? '') === '') { $E[] = $w . t('لم نعرف دولة الدبوس «%s». احذفه وضعه من جديد على الخريطة.', trim((string)$pn['name']) ?: '-'); break; }
        if ((int)($tg['ageMin'] ?? 18) > (int)($tg['ageMax'] ?? 65)) $E[] = $w . t('أصغر سن أكبر من أكبر سن.');
        if (!empty($tg['advantage']) && !empty($C['targeting']['advantage']) && ((int)$tg['ageMin'] < 18 || (int)$tg['ageMin'] > 25 || (int)$tg['ageMax'] < 65)) $E[] = $w . $S['iAdv'];
        if ((string)$d['platform'] === 'meta' && trim((string)($c['beneficiary'] ?? '')) === '' && ab_eu($tg)) $E[] = $w . $S['iEu'];
        if (!empty($C['targeting']['placements']) && ($tg['placementsMode'] ?? 'auto') === 'manual' && empty($tg['placements'])) $E[] = $w . t('اختر موضع ظهور واحدًا على الأقل، أو اجعلها تلقائية.');
        if (!$st['ads']) $E[] = $w . $S['iNoAds'];
        if (count($st['ads']) > 1 && in_array('flex', array_column($st['ads'], 'format'), true)) $E[] = $w . $S['iFlexOne'];
        if ($C['multiAds'] !== 'none' && $C['maxAdsPerSet'] && count($st['ads']) > $C['maxAdsPerSet']) $E[] = $w . t('المنصة دي بتقبل %s إعلان بس في المجموعة', $C['maxAdsPerSet']);
        foreach (array_slice($st['ads'], 0, $C['multiAds'] === 'none' ? 1 : 50) as $ai => $ad) {
            $x = $w . (trim((string)$ad['name']) ?: t('إعلان %s', $ai + 1)) . ': ';
            if ($gk) { foreach (ab_google_errors($ad, $kind) as $ge) $E[] = $x . $ge; continue; }
            if (trim((string)$ad['body']) === '') $E[] = $x . $S['iBody']; if (abp_has_hole($ad)) $E[] = $x . $S['iHole'];
            if (!in_array($ad['cta'], $C['ctas'], true)) $E[] = $x . t('زر الإجراء غير مدعوم على هذه المنصة.');
            foreach (array_merge([$ad['headline']], (array)$ad['headlines']) as $h) if (mb_strlen((string)$h) > $C['maxHeadline']) { $E[] = $x . t('العنوان أطول من %s حرف', $C['maxHeadline']); break; }
            if ($C['maxBody'] && mb_strlen((string)$ad['body']) > $C['maxBody']) $E[] = $x . t('النص أطول من %s حرف', $C['maxBody']);
            if ($ad['format'] === 'image' && !$https($ad['imageUrl'])) $E[] = $x . $S['iImg'];
            if ($ad['format'] === 'video' && !$https($ad['videoUrl'])) $E[] = $x . $S['iVid'];
            if ($ad['format'] === 'flex') { $pool = array_filter((array)($ad['assets'] ?? []), 'strlen'); if (!$pool || count(array_filter($pool, $https)) !== count($pool)) $E[] = $x . $S['iFlex']; }
            if ($ad['format'] === 'placement' && (!$https(($ad['assetKind'] ?? '') === 'video' ? $ad['videoUrl'] : $ad['imageUrl']) || !$https($ad['storyUrl'] ?? ''))) $E[] = $x . $S['iPlaceMedia'];
            if ($ad['format'] === 'carousel') { if (count((array)$ad['cards']) < 2) $E[] = $x . $S['iCards']; else foreach ($ad['cards'] as $cd) if (!$https($cd['imageUrl'] ?? '') || (($cd['linkUrl'] ?? '') !== '' && !$https($cd['linkUrl']))) { $E[] = $x . t('كل كارت يحتاج صورة ورابطًا يبدآن بـ https://'); break; } }
            if (!in_array($ad['format'], ab_formats((string)$c['goal'], $C), true)) $E[] = $x . $S['iFormat'];
            if ($c['goal'] !== 'page_likes' && in_array((string)$d['platform'], ['meta', 'google', 'pinterest', 'linkedin', 'openai', 'reddit', 'microsoft'], true) && ($ad['format'] !== 'carousel' || $d['platform'] !== 'meta') && trim((string)$ad['headline']) === '') $E[] = $x . $S['iHead'];
            $noLink = in_array($c['goal'], ['lead_generation', 'page_likes', 'messages'], true) || in_array($ad['cta'], ['MESSAGE_PAGE', 'INSTAGRAM_MESSAGE', 'CALL_NOW'], true) || !empty($ad['leadGenFormId']); if ($kind === 'smart') $noLink = $c['goal'] === 'app_promotion';
            if (($ad['linkUrl'] !== '' || !$noLink) && !in_array($c['goal'], ['page_likes', 'messages'], true) && !$https($ad['linkUrl'])) $E[] = $x . $S['iLink'];
            if ($c['goal'] === 'lead_generation' && $C['leadForm'] && empty($ad['leadGenFormId'])) $E[] = $x . $S['iLeadForm'];
        }
    }
    return $E;
}

/** روابط الصور المحفوظة داخل المنصة لا تفتحها منصة الإعلانات: نستبدلها برابط عام قبل الإرسال */
/** رابط مؤقت انتهى في مسودة: نعرض ملف المكتبة نفسه بدل صورة مكسورة، ويُرفع من جديد عند الإطلاق */
function ab_show_media(array $d, int $wid): array
{
    $f = function ($u) use ($wid) { return is_string($u) && media_temp_old($u) && ($i = media_by_public($wid, $u)) ? base_url() . '/index.php?p=media&file=' . $i : $u; };
    foreach ($d['adSets'] as $s => $st) foreach ($st['ads'] as $a => $ad) {
        foreach (['imageUrl', 'videoUrl', 'thumbnailUrl', 'storyUrl', 'squareUrl', 'logoUrl'] as $k) if (isset($ad[$k])) $d['adSets'][$s]['ads'][$a][$k] = $f($ad[$k]);
        if (!empty($ad['assets'])) $d['adSets'][$s]['ads'][$a]['assets'] = array_map($f, $ad['assets']);
        foreach ((array)($ad['cards'] ?? []) as $c => $x) $d['adSets'][$s]['ads'][$a]['cards'][$c]['imageUrl'] = $f($x['imageUrl'] ?? '');
    }
    return $d;
}
function ab_public_media(array $set, Zernio $z, int $wid, int $id): array
{
    $fix = function ($u) use ($z, $wid, $id) {
        if (!is_string($u) || $u === '') return $u;
        if (strpos($u, base_url() . '/') === 0 && preg_match('/[?&]p=media&(?:\w+=\w+&)*file=(\d+)/', $u, $m)) return media_public_url($z, $wid, (int)$m[1], 'ad', (string)$id);
        if (!media_temp_old($u)) return $u;
        if ($mid = media_by_public($wid, $u)) return media_public_url($z, $wid, $mid, 'ad', (string)$id);
        if (media_temp_old($u, 7)) throw new RuntimeException(t('انتهت صلاحية رابط «%s». اختر الملف من المكتبة من جديد.', preg_replace('~^.*/temp/\d{13}_[0-9a-f]+_~', '', $u)));
        return $u;
    };
    foreach ($set['ads'] as $i => $a) {
        foreach (['imageUrl', 'videoUrl', 'thumbnailUrl', 'storyUrl', 'squareUrl', 'logoUrl'] as $k) $set['ads'][$i][$k] = $fix($a[$k] ?? '');
        $set['ads'][$i]['assets'] = array_map($fix, (array)($a['assets'] ?? []));
        foreach ((array)($a['cards'] ?? []) as $j => $c) $set['ads'][$i]['cards'][$j]['imageUrl'] = $fix($c['imageUrl'] ?? '');
    }
    return $set;
}

/** أشكال تفحصها ميتا بلا إنشاء: الفيديو المرفوع والإعلان المرن خارجها */
function ab_can_check(array $ad): bool
{
    return $ad['format'] !== 'flex' && $ad['format'] !== 'video' && !($ad['format'] === 'placement' && ($ad['assetKind'] ?? '') === 'video');
}
/**
 * الخطوة التالية من الإطلاق. طريق واحد للصفحة وللمساعد: حجز ذري قبل الإرسال، فلا يرسل طلبان الخطوة نفسها ولو ضُغط الزر مرتين أو من جهازين.
 * يرجع ['ok', 'finished', 'unknown', 'busy', 'step', 'error', 'warn', 'progress']
 */
function ab_launch_next(Zernio $z, int $wid, int $id, ?float $cap = null): array
{
    $b = ab_get($wid, $id); if (!$b || !ab_allowed($b)) return ['ok' => false, 'error' => t('المشروع مش موجود')];
    $pr = $b['progress'] ?: ['v' => 2, 'ids' => ['campaign' => null, 'sets' => []], 'done' => [], 'inflight' => null, 'errors' => [], 'log' => []];
    if (($pr['inflight'] ?? null) !== null) {
        if ($b['state'] === 'launching' && time() - (int)($pr['at'] ?? 0) < 180) return ['ok' => false, 'busy' => true, 'error' => t('الإطلاق يعمل الآن من نافذة أخرى. انتظر لحظات ثم حدّث الصفحة.')];
        return ['ok' => false, 'unknown' => true, 'step' => $pr['inflight'], 'error' => t('خطوة أُرسلت ولم يصل ردها. افتح صفحة الحملات وتأكد هل أُنشئت قبل أن تكمل، حتى لا تتكرر.')];
    }
    $d = $b['data'];
    // حد الصرف يُفحص هنا مع كل خطوة: قد يغيّر زميل الميزانية بعد أن وافق المستخدم على الحد
    if ($cap !== null && ab_main_budget($d) > $cap + 0.001) return ['ok' => false, 'error' => t('لم تُطلق الحملة: ميزانيتها اليومية %s أكبر من الحد المسموح %s.', ads_money(ab_main_budget($d), (string)$d['currency']), ads_money($cap, (string)$d['currency']))];
    if (empty($pr['done'])) {
        if ($er = ab_errors($d)) return ['ok' => false, 'error' => implode("\n", array_slice($er, 0, 5)) . (count($er) > 5 ? "\n+" . (count($er) - 5) : '')];
        try { $tg = ads_target(ads_usable_accounts($z, ads_connections($z)), (string)$d['connId'], (string)$d['adAccountId']); } catch (Throwable $ex) { return ['ok' => false, 'error' => ads_err($ex)]; }
        if (!$tg) return ['ok' => false, 'error' => t('حساب الإعلانات غير متاح لك أو متوقف.')];
        $real = (string)($tg['acc']['currency'] ?? ''); if ($real !== '' && $real !== (string)$d['currency']) return ['ok' => false, 'error' => t('عملة الحساب الآن %s بينما كُتبت الميزانية بـ %s. أنشئ مشروعًا جديدًا على هذا الحساب.', $real, (string)$d['currency'])];
    }
    else { $only = []; foreach (ab_plan($d) as $k => $x) if (!in_array($k, (array)$pr['done'], true) && isset($x['si'])) $only[] = $x['si']; if ($er = ab_errors($d, $only)) return ['ok' => false, 'error' => implode("\n", array_slice($er, 0, 5))]; }
    if (($ab = ada_block($wid, $b)) !== '') return ['ok' => false, 'approval' => true, 'error' => $ab]; // اعتماد المالك إن فعّله، ومع كل خطوة: قد تُعدّل الحملة بعد توقف الإطلاق في منتصفه
    $plan = ab_plan($d); $i = null; foreach ($plan as $k => $x) if (!in_array($k, (array)$pr['done'], true)) { $i = $k; break; }
    if ($i === null) { ab_set_progress($wid, $id, 'launched', $pr); return ['ok' => true, 'finished' => true, 'progress' => $pr]; }
    $pr['inflight'] = $i; $pr['at'] = time(); if (empty($pr['key'][$i])) $pr['key'][$i] = bin2hex(random_bytes(8));
    if (!ab_claim($wid, $id, $b, $pr)) return ['ok' => false, 'busy' => true, 'error' => t('الإطلاق يعمل الآن من نافذة أخرى. انتظر لحظات ثم حدّث الصفحة.')];
    ignore_user_abort(true); // إغلاق الصفحة لا يقطع تسجيل النتيجة
    $d = ab_get($wid, $id)['data']; // الحفظ مقفول منذ الحجز: نقرأ آخر نسخة محفوظة
    if ($d != $b['data']) { $pr['inflight'] = null; ab_set_progress($wid, $id, $b['state'], $b['progress']); return ['ok' => false, 'error' => t('تغيّرت الحملة أثناء الإطلاق. راجعها ثم حاول مرة أخرى.')]; }
    // إعادة خطوة لم يصل ردها ترسل الطلب الأول نفسه بمفتاحه: مرور موعد البدء أو تجدد رابط الصورة كان يغيّر المفتاح فتتكرر الحملة
    $sIds = (array)($pr['ids'] ?? []) + ['campaign' => null, 'sets' => []]; $same = null;
    try {
        $sg = ab_payload($d, $plan[$i], $sIds); unset($sg['startDate']); $sg = sha1((string)json_encode($sg, JSON_INVALID_UTF8_SUBSTITUTE));
        if (($pr['sent'][$i]['sig'] ?? '') === $sg) $same = (array)$pr['sent'][$i]['body'];
        if ($same === null && isset($plan[$i]['si'])) { try { $d['adSets'][$plan[$i]['si']] = ab_public_media($d['adSets'][$plan[$i]['si']], $z, $wid, $id); } catch (Throwable $me) { throw new RuntimeException(t('تعذّر رفع صورة الإعلان: %s', ads_err($me))); } }
        if ($same === null) { $d = ab_fix_audiences($z, $d); $same = ab_payload($d, $plan[$i], $sIds); $pr['sent'][$i] = ['sig' => $sg, 'body' => $same]; ab_set_progress($wid, $id, 'launching', $pr); } // يُحفظ قبل الإرسال: انقطاع الخادم لا يضيّعه
        [, $warn, $pr['ids']] = ab_run_step($z, $d, $plan[$i], $sIds, (string)$pr['key'][$i], $same);
        $pr['done'][] = $i; unset($pr['errors'][$i], $pr['sent'][$i]); $pr['log'][] = ['i' => $i, 't' => date('H:i:s'), 'warn' => $warn]; $pr['inflight'] = null;
        $fin = count($pr['done']) >= count($plan); ab_set_progress($wid, $id, $fin ? 'launched' : 'launching', $pr);
        log_activity('ads.builder_step', $id . ' #' . $i . ($i === 0 ? ' ' . $b['name'] . ' ' . ab_main_budget($d) . ' ' . $d['currency'] . '/day ' . $d['adAccountId'] : ''));
        return ['ok' => true, 'step' => $i, 'warn' => $warn, 'finished' => $fin, 'progress' => $pr];
    } catch (Throwable $ex) {
        $unk = $ex instanceof AbCreatedNoId || ads_unknown($ex) || (int)($ex->status ?? 0) === 409; // 409: الطلب الأول ما زال قيد التنفيذ
        $msg = $ex instanceof AbCreatedNoId ? $ex->getMessage() : ads_err($ex, true);
        $pr['inflight'] = $unk ? $i : null; $pr['errors'][$i] = $msg; if (!$unk) unset($pr['key'][$i], $pr['sent'][$i]); ab_set_progress($wid, $id, 'failed', $pr);
        return ['ok' => false, 'unknown' => $unk, 'step' => $i, 'error' => $msg, 'progress' => $pr];
    }
}

/** حجز الخطوة: ينجح لطلب واحد فقط، لأن الشرط هو الحالة التي قرأها هذا الطلب */
function ab_claim(int $wid, int $id, array $b, array $pr): bool
{
    $st = db()->prepare("UPDATE ad_builds SET state = 'launching', progress = ? WHERE workspace_id = ? AND id = ? AND state = ? AND COALESCE(progress, '') = ?");
    $st->execute([json_encode($pr, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $wid, $id, $b['state'], (string)$b['progress_raw']]);
    return $st->rowCount() === 1;
}

/** بصمة نسخة البيانات: حفظ من نافذة قديمة لا يمحو تعديل زميل */
function ab_rev(string $json): string { return substr(sha1($json), 0, 12); }

function ab_get_raw(int $wid, int $id): ?array
{
    $st = db()->prepare("SELECT * FROM ad_builds WHERE workspace_id = ? AND id = ?");
    $st->execute([$wid, $id]);
    $r = $st->fetch();
    if (!$r) return null;
    $r['rev'] = ab_rev((string)$r['data']); $r['progress_raw'] = (string)$r['progress'];
    $r['data'] = json_decode((string)$r['data'], true) ?: [];
    $r['progress'] = $r['progress'] ? (json_decode((string)$r['progress'], true) ?: null) : null;
    return $r;
}

/** المشروع + تكملة حقول الاستهداف الجديدة للمشاريع القديمة */
function ab_get(int $wid, int $id): ?array
{
    $b = ab_get_raw($wid, $id); if (!$b || !is_array($b['data'] ?? null)) return $b;
    $def = ab_default_adset('EG', 1)['targeting'];
    foreach ((array)($b['data']['adSets'] ?? []) as $i => $st) $b['data']['adSets'][$i]['targeting'] = (array)($st['targeting'] ?? []) + $def;
    if (is_array($b['progress'] ?? null) && $b['progress']) $b['progress'] = ab_progress_now($b['data'], $b['progress']);
    return $b;
}

function ab_create(int $wid, array $data, string $name): int
{
    $st = db()->prepare("INSERT INTO ad_builds (workspace_id, name, platform, data, created_by) VALUES (?, ?, ?, ?, ?)");
    $st->execute([$wid, mb_substr($name, 0, 200), (string)$data['platform'], json_encode($data, JSON_UNESCAPED_UNICODE), (int)(current_user()['id'] ?? 0) ?: null]);
    return (int)db()->lastInsertId();
}

/** يحفظ المشروع ما لم يبدأ إطلاقه. يرجع بصمة النسخة الجديدة، أو '' إن كان مقفولًا */
function ab_save(int $wid, int $id, array $data, bool $partial = false): string
{
    $name = trim((string)($data['campaign']['name'] ?? '')) ?: t('حملة بدون اسم'); $js = json_encode($data, JSON_UNESCAPED_UNICODE); if ($js === false) return '';
    $w = "workspace_id = ? AND id = ? AND state IN ('draft','failed') AND (progress IS NULL OR progress = '' OR (progress LIKE '%\"done\":[]%' AND progress LIKE '%\"inflight\":null%'))"; // الإطلاق قد يبدأ بين القراءة والحفظ
    if ($partial) $w = "workspace_id = ? AND id = ? AND state = 'failed' AND progress LIKE '%\"inflight\":null%'"; // استكمال إطلاق توقف
    $st = db()->prepare("UPDATE ad_builds SET name = ?, data = ? WHERE $w"); $st->execute([mb_substr($name, 0, 200), $js, $wid, $id]);
    if (!$st->rowCount()) { $q = db()->prepare("SELECT data FROM ad_builds WHERE $w"); $q->execute([$wid, $id]); if ((string)$q->fetchColumn() !== $js) return ''; } // لا تغيير ≠ مقفول
    return ab_rev($js);
}

function ab_set_progress(int $wid, int $id, string $state, ?array $progress): void
{
    $st = db()->prepare("UPDATE ad_builds SET state = ?, progress = ? WHERE workspace_id = ? AND id = ?");
    $st->execute([$state, $progress === null ? null : json_encode($progress, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $wid, $id]);
}

/**
 * قدرات كل منصة في زيرنيو (من docs.zernio.com - POST /v1/ads/create و /v1/ads/campaigns و reach-estimate).
 * اللي مش موثق بوضوح مقفول عمدًا عشان ما يظهرش اختيار يفشل وقت الإطلاق.
 */
function ab_caps(string $p): array
{
    $metaCta = ['LEARN_MORE', 'SHOP_NOW', 'SIGN_UP', 'CONTACT_US', 'BOOK_NOW', 'ORDER_NOW', 'GET_QUOTE', 'GET_OFFER', 'BUY_NOW', 'APPLY_NOW', 'SUBSCRIBE', 'DOWNLOAD', 'SEE_MORE', 'SEE_MENU',
        'REGISTER_NOW', 'GET_DIRECTIONS', 'CALL_NOW', 'MESSAGE_PAGE', 'INSTAGRAM_MESSAGE', 'WATCH_VIDEO', 'INSTALL_MOBILE_APP', 'MAKE_AN_APPOINTMENT', 'BOOK_A_CONSULTATION', 'NO_BUTTON'];
    $base = ['goals' => ['traffic', 'awareness', 'engagement'], 'cbo' => false, 'budgetTypes' => ['daily', 'lifetime'], 'bid' => ['LOWEST_COST_WITHOUT_CAP'], 'special' => [],
        'targeting' => ['regions' => true, 'cities' => true, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false],
        'formats' => ['image'], 'multiText' => false, 'ctas' => ['LEARN_MORE'], 'maxHeadline' => 255, 'maxBody' => 0, 'maxAdsPerSet' => 0, 'whatsapp' => false, 'leadForm' => false,
        'opt' => [], 'reach' => false, 'validate' => false, 'campaignsEndpoint' => true, 'multiAds' => 'adSetId', 'minDaily' => 0, 'notes' => []];
    $c = [
        'meta' => ['goals' => ['traffic', 'engagement', 'awareness', 'video_views', 'lead_generation', 'conversions', 'messages', 'catalog_sales', 'app_promotion', 'page_likes'], 'cbo' => true,
            'opt' => ['traffic' => ['LANDING_PAGE_VIEWS', 'LINK_CLICKS', 'REACH'], 'awareness' => ['REACH', 'IMPRESSIONS'], 'engagement' => ['POST_ENGAGEMENT'], 'video_views' => ['THRUPLAY']],
            'bid' => ['LOWEST_COST_WITHOUT_CAP', 'LOWEST_COST_WITH_BID_CAP', 'COST_CAP', 'LOWEST_COST_WITH_MIN_ROAS'], 'special' => ['HOUSING', 'EMPLOYMENT', 'CREDIT', 'ISSUES_ELECTIONS_POLITICS'],
            'targeting' => ['regions' => true, 'cities' => true, 'excludeCountries' => false, 'interests' => true, 'work' => true, 'audience' => true, 'behaviors' => true, 'languages' => true, 'advantage' => true, 'pins' => true,
                'placements' => ['facebook_feed', 'facebook_stories', 'facebook_reels', 'instagram_feed', 'instagram_stories', 'instagram_reels', 'messenger', 'audience_network'], 'devices' => false],
            'formats' => ['image', 'video', 'carousel', 'flex', 'placement', 'catalog'], 'multiText' => true, 'ctas' => $metaCta, 'maxHeadline' => 255, 'leadForm' => true, 'reach' => true, 'validate' => true, 'multiAds' => 'creatives', 'maxAdsPerSet' => 50],
        'google' => ['kinds' => ['', 'pmax', 'demand_gen'], 'campaignsEndpoint' => false, 'goals' => ['traffic', 'awareness', 'engagement'], 'budgetTypes' => ['daily'], 'bid' => ['LOWEST_COST_WITHOUT_CAP', 'COST_CAP', 'LOWEST_COST_WITH_MIN_ROAS'],
            'targeting' => ['regions' => true, 'cities' => true, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false],
            'formats' => ['image'], 'ctas' => ['LEARN_MORE'], 'maxHeadline' => 30, 'maxBody' => 90, 'campaignsEndpoint' => false, 'maxAdsPerSet' => 3, 'notes' => ['googleSearch', 'googleBudget']],
        'linkedin' => ['goals' => ['traffic', 'engagement', 'awareness', 'video_views', 'lead_generation'], 'formats' => ['image', 'video'],
            'ctas' => ['LEARN_MORE', 'SIGN_UP', 'DOWNLOAD', 'SUBSCRIBE', 'REGISTER', 'JOIN', 'ATTEND', 'REQUEST_DEMO', 'VIEW_QUOTE', 'APPLY', 'SEE_MORE', 'SHOP_NOW', 'BUY_NOW'],
            'maxHeadline' => 400, 'leadForm' => true, 'reach' => true, 'minDaily' => 10, 'targeting' => ['regions' => true, 'cities' => false, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => true, 'b2b' => true, 'languages' => true, 'placements' => [], 'devices' => false], 'notes' => ['linkedinOrg']],
        'tiktok' => ['kinds' => ['', 'smart'], 'goals' => ['traffic', 'engagement', 'awareness', 'video_views', 'lead_generation', 'conversions', 'app_promotion'], 'opt' => ['video_views' => ['ENGAGED_VIEW', 'ENGAGED_VIEW_FIFTEEN']], 'formats' => ['video'],
            'ctas' => ['LEARN_MORE', 'SHOP_NOW', 'SIGN_UP', 'CONTACT_US', 'DOWNLOAD', 'BOOK_NOW', 'ORDER_NOW', 'APPLY_NOW', 'WATCH_NOW'], 'validate' => true, 'maxAdsPerSet' => 0,
            'targeting' => ['regions' => true, 'cities' => true, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false], 'notes' => ['tiktokVideo', 'tiktokGender']],
        'pinterest' => ['goals' => ['traffic', 'engagement', 'awareness', 'video_views'], 'maxHeadline' => 100, 'maxBody' => 500, 'reach' => true, 'campaignsEndpoint' => false, 'multiAds' => 'none', 'minDaily' => 5,
            'targeting' => ['regions' => true, 'cities' => false, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false], 'notes' => ['oneAdPerSet']],
        'x' => ['goals' => ['traffic', 'engagement', 'awareness', 'video_views', 'app_promotion'], 'maxHeadline' => 70, 'maxBody' => 280, 'reach' => true, 'campaignsEndpoint' => false, 'multiAds' => 'none', 'notes' => ['oneAdPerSet', 'xCard']],
        'reddit' => ['goals' => ['traffic', 'awareness', 'conversions', 'video_views', 'lead_generation'], 'formats' => ['image', 'video', 'carousel'],
            'ctas' => ['LEARN_MORE', 'SHOP_NOW', 'SIGN_UP', 'CONTACT_US', 'DOWNLOAD', 'GET_QUOTE', 'SUBSCRIBE', 'APPLY_NOW', 'BOOK_NOW', 'ORDER_NOW', 'INSTALL_MOBILE_APP'], 'maxHeadline' => 300, 'multiAds' => 'none', 'notes' => ['oneAdPerSet']],
        'openai' => ['goals' => ['traffic', 'awareness', 'conversions'], 'maxHeadline' => 50, 'maxBody' => 100, 'validate' => true, 'campaignsEndpoint' => false, 'multiAds' => 'none',
            'targeting' => ['regions' => false, 'cities' => false, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false], 'notes' => ['oneAdPerSet', 'countriesOnly']],
        'microsoft' => ['goals' => ['traffic'], 'budgetTypes' => ['daily'], 'maxHeadline' => 30, 'maxBody' => 90, 'campaignsEndpoint' => false, 'multiAds' => 'none',
            'targeting' => ['regions' => false, 'cities' => false, 'excludeCountries' => false, 'interests' => false, 'work' => false, 'audience' => false, 'placements' => [], 'devices' => false], 'notes' => ['oneAdPerSet', 'countriesOnly', 'msKeywords']],
    ];
    $r = array_replace_recursive($base, $c[$p] ?? []);
    foreach (['goals', 'budgetTypes', 'bid', 'special', 'formats', 'ctas', 'notes'] as $k) if (isset($c[$p][$k])) $r[$k] = $c[$p][$k]; // القوائم بتتبدل مش بتتدمج
    if (isset($c[$p]['targeting']['placements'])) $r['targeting']['placements'] = $c[$p]['targeting']['placements'];
    if ($r['multiAds'] === 'none') $r['maxAdsPerSet'] = 1;
    return $r;
}

/* ---------- استهداف B2B جاهز (لينكدإن) ----------
 * أرقام الأقدمية والوظيفة دي هي التصنيف الموحّد بتاع لينكدإن (نفسها في كل الحسابات).
 * الأقدمية: 3 مبتدئ، 4 خبير، 5 مدير، 6 مدير إدارة، 7 نائب رئيس، 8 الإدارة العليا، 9 شريك، 10 مالك */
function ab_li_seniority(): array
{
    return ['3' => t('مبتدئ'), '4' => t('خبير'), '5' => t('مدير'), '6' => t('مدير إدارة'), '7' => t('نائب رئيس'), '8' => t('الإدارة العليا (CXO)'), '9' => t('شريك'), '10' => t('مالك')];
}

function ab_li_functions(): array
{
    return ['1' => t('المحاسبة'), '4' => t('تطوير الأعمال'), '8' => t('الهندسة'), '9' => t('ريادة الأعمال'), '10' => t('المالية'), '12' => t('الموارد البشرية'), '13' => t('تقنية المعلومات'),
        '15' => t('التسويق'), '18' => t('العمليات'), '19' => t('إدارة المنتجات'), '20' => t('إدارة المشاريع'), '21' => t('المشتريات'), '25' => t('المبيعات')];
}

/** قوالب جاهزة: أقدمية + وظيفة + حجم شركة (القاعدة: معيارين أو تلاتة بس) */
function ab_li_presets(): array
{
    $S = ab_li_seniority(); $F = ab_li_functions();
    $sen = function (array $ids) use ($S) { return array_map(function ($i) use ($S) { return ['id' => 'urn:li:seniority:' . $i, 'name' => $S[$i]]; }, $ids); };
    $fn = function (array $ids) use ($F) { return array_map(function ($i) use ($F) { return ['id' => 'urn:li:function:' . $i, 'name' => $F[$i]]; }, $ids); };
    return [
        ['k' => 'exec', 'name' => t('صناع القرار في الشركات الكبيرة'), 'seniorities' => $sen(['7', '8', '10']), 'jobFunctions' => [], 'companySizes' => ['F', 'G', 'H', 'I']],
        ['k' => 'smb', 'name' => t('أصحاب الشركات الصغيرة والمتوسطة'), 'seniorities' => $sen(['8', '9', '10']), 'jobFunctions' => [], 'companySizes' => ['B', 'C', 'D']],
        ['k' => 'mkt', 'name' => t('قادة التسويق'), 'seniorities' => $sen(['5', '6', '7', '8']), 'jobFunctions' => $fn(['15']), 'companySizes' => []],
        ['k' => 'it', 'name' => t('قادة تقنية المعلومات'), 'seniorities' => $sen(['5', '6', '7', '8']), 'jobFunctions' => $fn(['13']), 'companySizes' => []],
        ['k' => 'buy', 'name' => t('المشتريات والعمليات'), 'seniorities' => $sen(['5', '6', '7']), 'jobFunctions' => $fn(['21', '18']), 'companySizes' => ['E', 'F', 'G', 'H', 'I']],
        ['k' => 'hr', 'name' => t('الموارد البشرية'), 'seniorities' => $sen(['5', '6', '7', '8']), 'jobFunctions' => $fn(['12']), 'companySizes' => []],
        ['k' => 'fin', 'name' => t('المالية'), 'seniorities' => $sen(['5', '6', '7', '8']), 'jobFunctions' => $fn(['10', '1']), 'companySizes' => []],
    ];
}

/** «اقترح من عملائي»: ملف عملاء الشركة (crm_lookalike) → استهداف لينكدإن */
function ab_icp_targeting(bool $any = false): array
{
    if (!function_exists('crm_lookalike')) return ['ok' => false];
    $L = crm_lookalike($any); if (empty($L['ok'])) return ['ok' => false, 'n' => (int)($L['n'] ?? 0)];
    $f = $L['filters']; $S = ab_li_seniority(); $F = ab_li_functions();
    $titles = mb_strtolower((string)($f['titles'] ?? ''));
    $sen = []; foreach (['owner' => '10', 'founder' => '10', 'partner' => '9', 'ceo' => '8', 'chief' => '8', 'cxo' => '8', 'general manager' => '7', 'vp' => '7', 'vice' => '7', 'director' => '6', 'head' => '6', 'manager' => '5',
        'مالك' => '10', 'مؤسس' => '10', 'صاحب' => '10', 'شريك' => '9', 'رئيس تنفيذي' => '8', 'الرئيس التنفيذي' => '8', 'مدير عام' => '8', 'المدير العام' => '8', 'نائب' => '7', 'رئيس قسم' => '6', 'مدير' => '5'] as $w => $id) if (mb_strpos($titles, $w) !== false) $sen[$id] = ['id' => 'urn:li:seniority:' . $id, 'name' => $S[$id]];
    $fn = []; foreach (['marketing' => '15', 'sales' => '25', 'operation' => '18', 'it ' => '13', 'technology' => '13', 'hr' => '12', 'human' => '12', 'finance' => '10', 'procure' => '21', 'purchas' => '21', 'engineer' => '8', 'business development' => '4', 'product' => '19',
        'تسويق' => '15', 'مبيعات' => '25', 'عمليات' => '18', 'تقنية' => '13', 'موارد بشرية' => '12', 'الموارد البشرية' => '12', 'مالية' => '10', 'مالي' => '10', 'مشتريات' => '21', 'هندس' => '8', 'تطوير الأعمال' => '4'] as $w => $id) if (mb_strpos($titles . ' ', $w) !== false) $fn[$id] = ['id' => 'urn:li:function:' . $id, 'name' => $F[$id]];
    // حجم الشركة: نطاقات الـ CRM (من,إلى) → حروف لينكدإن
    $map = [[1, 1, 'A'], [2, 10, 'B'], [11, 50, 'C'], [51, 200, 'D'], [201, 500, 'E'], [501, 1000, 'F'], [1001, 5000, 'G'], [5001, 10000, 'H'], [10001, PHP_INT_MAX, 'I']];
    $sizes = []; foreach ((array)($f['sizes'] ?? []) as $k) { [$a, $b] = array_map('intval', explode(',', (string)$k) + [0, 0]); if (!$b) $b = PHP_INT_MAX; foreach ($map as [$x, $y, $c]) if ($x <= $b && $y >= $a) $sizes[$c] = $c; }
    $cc = []; foreach (array_map('trim', explode(',', (string)($f['locations'] ?? ''))) as $loc) { $code = function_exists('country_code') ? country_code($loc) : ''; if ($code === '' && preg_match('/^[A-Z]{2}$/', $loc)) $code = $loc; if ($code !== '') $cc[] = $code; }
    return ['ok' => true, 'n' => (int)$L['n'], 'basis' => (string)$L['basis'], 'seniorities' => array_values($sen), 'jobFunctions' => array_values(array_slice($fn, 0, 2, true)), 'companySizes' => array_values($sizes), 'countries' => array_values(array_unique($cc)),
        'titles' => (string)($f['titles'] ?? ''), 'industry' => (string)($f['keywords'] ?? '')];
}

/** نصوص الواجهة */
function ab_strings(): array
{
    return [
        'b2bMeta' => t('استهداف الأعمال (Meta)'), 'workEmployers' => t('جهة العمل'), 'workIndustries' => t('مجال العمل'), 'behaviors' => t('السلوكيات'),
        'b2bLi' => t('استهداف الأعمال B2B (لينكدإن)'), 'b2bLiHint' => t('الأفضل: الوظيفة + الأقدمية معًا، واكتفِ بمعيارين أو ثلاثة حتى لا يضيق الجمهور.'),
        'industries' => t('الصناعة'), 'seniorities' => t('الأقدمية'), 'jobFunctions' => t('الوظيفة'), 'skills' => t('المهارات'), 'companySizes' => t('حجم الشركة (عدد الموظفين)'),
        'sizes' => ['A' => '1', 'B' => '2-10', 'C' => '11-50', 'D' => '51-200', 'E' => '201-500', 'F' => '501-1000', 'G' => '1001-5000', 'H' => '5001-10000', 'I' => '10000+'],
        'typeOne' => t('اكتب حرفًا واحدًا لعرض القائمة'), 'viaT' => t('الأسماء المقابلة في المنصة: %s'), 'indPh' => t('مثل: سيارات، بنوك، مقاولات'), 'typeToSearch' => t('اكتب للبحث…'),
        'languages' => t('اللغة'), 'langAr' => t('العربية'), 'langEn' => 'English', 'langHint' => t('في لينكدإن: لغة واحدة لكل مجموعة إعلانية؛ أنشئ مجموعة للعربية وأخرى للإنجليزية.'),
        'advantage' => t('Advantage+ للجمهور'), 'advantageHint' => t('يسمح لـ Meta بتوسيع الجمهور خارج اختياراتك عندما يتوقع نتائج أفضل. توصي به Meta لمعظم الحملات.'),
        'excludeAud' => t('استبعاد جمهور'), 'excludeAudHint' => t('مثل عملائك الحاليين أو من سجّلوا بالفعل: لا تدفع للوصول إليهم مرة أخرى.'),
        // مستشار الحملة: مختصر لتوصيات Meta/LinkedIn/Google/TikTok الرسمية ودراسات حالة B2B
        'casesT' => t('حملات مشابهة نجحت'), 'casesSame' => t('بنفس هدفك'), 'casesMore' => t('عرض الكل (%s)'), 'casesLess' => t('عرض أقل'), 'casesSrc' => t('المصدر'),
        'casesNote' => t('دراسات حالة منشورة من المنصات والوكالات. الأرقام كما أعلنها أصحابها.'),
        'stages' => ['target' => t('الاستهداف'), 'creative' => t('الإبداع'), 'budget' => t('الميزانية والمزايدة'), 'structure' => t('الهيكل والاختبار'), 'measure' => t('القياس')],
        'presets' => ab_li_presets(), 'presetsL' => t('قوالب جاهزة (بضغطة)'), 'presetHint' => t('القالب بيستبدل الأقدمية والوظيفة وحجم الشركة الحاليين. القاعدة: معيارين أو تلاتة بس، والجمهور 50 ألف أو أكتر.'),
        'icpBtn' => t('اقترح من عملائي'), 'icpFew' => t('لديك %s من العملاء المسجلين، ونحتاج إلى عميلين على الأقل لنستنتج منهم الاستهداف. أضف عملاءك أو اختر قالبًا جاهزًا.'), 'icpBare' => t('راجعنا %s من عملائك، لكن بياناتهم بلا مسمى وظيفي ولا حجم شركة. أكملها أو اختر قالبًا جاهزًا.'),
        'icpWon' => t('اعتمد الاستهداف على %s من عملائك الذين كسبتهم أو أبدوا اهتمامًا.'), 'icpAll' => t('اعتمد الاستهداف على كل عملائك (%s)، لأن من كسبتهم غير كافين بعد. راجعه قبل المتابعة.'), 'icpOpen' => t('فتح العملاء'), 'icpUrl' => (!page_module('crm_leads') || module_enabled(page_module('crm_leads'))) && (!page_permission('crm_leads') || can(page_permission('crm_leads'))) ? url('crm_leads') : '', 
        'adv' => [
            'leadGoal' => t('لعملاء B2B: هدف «العملاء المحتملون» مع نموذج داخل المنصة يحوّل أفضل بكثير من الزيارات (لينكدإن: 13% للنماذج مقابل 2.35% لصفحات الهبوط).'),
            'consolidate' => t('أكثر من 3 مجموعات: Meta توصي بالدمج حتى تصل كل مجموعة إلى نحو 50 نتيجة أسبوعيًا وتخرج من مرحلة التعلّم.'),
            'learning' => t('مرحلة التعلّم تحتاج نحو 50 نتيجة في 7 أيام: الميزانية اليومية لكل مجموعة ≈ تكلفة النتيجة المستهدفة × 7.'),
            'looseBid' => t('سقف التكلفة من البداية يبطّئ التعلّم: ابدأ بدون سقف (أو بسقف مرن) ثم أضفه بعد ظهور تكلفة حقيقية.'),
            'liB2b' => t('أضف استهداف B2B (الوظيفة + الأقدمية، أو الصناعة) أو جمهورًا مخصصًا؛ الموقع وحده واسع جدًا لحملات الشركات.'),
            'liHyper' => t('معايير كثيرة تضيّق الجمهور: لينكدإن توصي بمعيارين أو ثلاثة، والحجم المقترح 50 ألفًا فأكثر.'),
            'liPair' => t('لينكدإن توصي بدمج الوظيفة مع الأقدمية للوصول إلى صانعي القرار.'),
            'liLang' => t('لغة واحدة لكل مجموعة في لينكدإن: قسّمها إلى مجموعة عربية وأخرى إنجليزية.'),
            'liAds' => t('لينكدإن توصي بـ 3 إلى 5 إعلانات في كل مجموعة، وتعرض الأفضل أداءً تلقائيًا.'),
            'metaBroad' => t('اهتمامات كثيرة: Meta تنصح بجمهور أوسع (أو تفعيل Advantage+) وترك الإعلان نفسه يجذب الشخص المناسب.'),
            'metaVideo' => t('أضف فيديو عموديًا (9:16) بصوت: بيانات Meta تُظهر تكلفة أقل عندما يكون 20% على الأقل من الإعلانات بهذا الشكل.'),
            'exclude' => t('استبعد عملاءك الحاليين ومن سجّلوا بالفعل (جمهور مخصص) حتى لا تدفع للوصول إليهم مجددًا.'),
            'arabic' => t('الجمهور في دولة عربية ولا يوجد نص عربي: الإعلانات العربية (بلهجة السوق) تحقق تفاعلًا أعلى في المنطقة.'),
            'afterLaunch' => t('بعد الإطلاق: لا تحكم قبل 7 أيام (مرحلة التعلّم)، وزِد الميزانية بنحو 20% كل بضعة أيام، وقِس تكلفة العميل المؤهَّل لا تكلفة أي عميل.'),
        ],
        'back' => (is_rtl() ? '→ ' : '← ') . t('المشاريع'), 'untitled' => t('حملة بدون اسم'), 'lockedTag' => t('اتطلقت - للعرض بس'), 'autosave' => t('بيتحفظ لوحده'), 'saving' => t('بيحفظ...'), 'savedAt' => t('اتحفظ %s'), 'saveErr' => t('ما اتحفظش، هنجرب تاني'),
        'campaign' => t('الحملة'), 'adset' => t('المجموعة الإعلانية'), 'ad' => t('الإعلان'), 'setN' => t('مجموعة %s'), 'adN' => t('إعلان %s'), 'addSet' => t('مجموعة إعلانية'), 'addAd' => t('إعلان'), 'duplicate' => t('نسخ'), 'del' => t('امسح'),
        'simT' => t('النتائج المتوقعة'), 'simGo' => t('احسب من حملاتي السابقة'), 'simBusy' => t('جارٍ الحساب...'), 'simNo' => t('لا توجد حملات سابقة كافية بهذا الهدف في هذا الحساب خلال 90 يومًا.'), 'simBud' => t('أدخل الميزانية لتظهر النتائج المتوقعة.'), 'simD' => t('خلال %s يوم'), 'simC' => t('متوسط تكلفتك'), 'simN' => t('من حملاتك السابقة بالهدف نفسه (%s) خلال 90 يومًا. تقدير لا وعد، ورفع الميزانية كثيرًا يرفع التكلفة عادةً.'), 'simK' => ['conversions' => t('نتيجة'), 'clicks' => t('نقرة'), 'impressions' => t('ظهور')], 'simCK' => ['conversions' => t('للنتيجة'), 'clicks' => t('للنقرة'), 'impressions' => t('لكل ألف ظهور')], 'simUp' => t('ميزانية أعلى 20%'),
        'seaT' => t('مواسم قريبة'), 'seaH' => t('نقترح البدء قبل الموسم بأسبوعين، ويمكنك تغيير التاريخين.'), 'seaA' => t('تاريخ تقريبي حسب الرؤية'), 'seaQ' => t('استبدال التاريخين الحاليين بموسم «%s»؟'), 'seaOk' => t('ضُبط الموعد على «%s».'), 'nameSug' => t('اسم مقترح'), 'nameSugH' => t('المنصة والهدف والدولة والشهر، ليسهل البحث والمقارنة لاحقًا.'),
        'adAll' => t('استخدمه في كل المجموعات'), 'adAllH' => t('ينسخ هذا الإعلان إلى المجموعات الأخرى. ما كتبته فيها يبقى.'), 'adAllOk' => t('نُسخ الإعلان إلى %s مجموعة.'), 'adAllNo' => t('الإعلان موجود في كل المجموعات.'),
        'delQ' => t('تمسح ده؟'), 'copySuffix' => t('(نسخة)'), 'campName' => t('اسم الحملة'), 'goal' => t('الهدف'), 'budgetBid' => t('الميزانية والمزايدة'), 'schedule' => t('المواعيد والفئات الخاصة'),
        'cbo' => t('ميزانية على الحملة (CBO)'), 'abo' => t('ميزانية لكل مجموعة (ABO)'), 'cboHint' => t('المنصة بتوزع الميزانية على المجموعات حسب الأداء. الأنسب لما تكون عارف الجمهور الكسبان.'),
        'aboHint' => t('كل مجموعة ليها ميزانيتها. الأنسب للاختبار: تقارن جماهير بميزانيات متساوية.'), 'aboOnly' => t('المنصة دي الميزانية فيها على مستوى المجموعة.'), 'usesCbo' => t('بتستخدم ميزانية الحملة'),
        'amount' => t('المبلغ'), 'budgetType' => t('نوع الميزانية'), 'daily' => t('يومي'), 'lifetime' => t('إجمالي'), 'bidStrategy' => t('استراتيجية المزايدة'), 'bidAmount' => t('المبلغ المستهدف'), 'roasFloor' => t('أقل عائد مقبول (ROAS)'),
        'bids' => ['LOWEST_COST_WITHOUT_CAP' => t('أقل تكلفة (تلقائي)'), 'LOWEST_COST_WITH_BID_CAP' => t('حد أقصى للمزايدة'), 'COST_CAP' => t('حد أقصى للتكلفة'), 'LOWEST_COST_WITH_MIN_ROAS' => t('حد أدنى للعائد')],
        'bidHints' => ['LOWEST_COST_WITHOUT_CAP' => t('الأسهل والأسرع في التعلّم. ابدأ بيه لو مش متأكد.'), 'LOWEST_COST_WITH_BID_CAP' => t('بيحدد أقصى مبلغ في المزاد. ممكن يقلل الوصول لو الحد قليل.'),
            'COST_CAP' => t('بيحاول يخلي متوسط تكلفة النتيجة تحت الرقم ده.'), 'LOWEST_COST_WITH_MIN_ROAS' => t('للمبيعات: بيصرف بس لما العائد المتوقع فوق الرقم ده. محتاج Pixel ومبيعات مسجلة.')],
        'offerEnd' => t('آخر يوم في العرض (اختياري)'), 'offerEndH' => t('إن كان الإعلان عن عرض مؤقت، نبهناك إن بقيت الحملة تعمل بعده.'), 'offerFix' => t('أنهِ الحملة مع العرض'), 'iOffer' => t('ينتهي العرض يوم %s والحملة مستمرة بعده. حدّد تاريخ نهاية الحملة.'), 'iOfferPast' => t('انتهى العرض يوم %s. حدّث الإعلان أو التاريخ.'), 'start' => t('البداية (اختياري)'), 'end' => t('النهاية (مطلوبة للميزانية الإجمالية)'), 'special' => t('فئات خاصة'), 'specialHint' => t('لازم تختارها لو إعلانك عن سكن أو وظائف أو قروض أو سياسة، وإلا المنصة هترفضه.'),
        'specials' => ['HOUSING' => t('سكن وعقارات'), 'EMPLOYMENT' => t('وظائف'), 'CREDIT' => t('قروض وتمويل'), 'ISSUES_ELECTIONS_POLITICS' => t('سياسة وانتخابات')],
        'goals' => ['traffic' => [t('زيارات'), t('ناس تدخل موقعك')], 'engagement' => [t('تفاعل'), t('لايكات وتعليقات ومشاركات')], 'awareness' => [t('انتشار'), t('أكبر عدد يشوف إعلانك')],
            'video_views' => [t('مشاهدات فيديو'), t('ناس تتفرج على الفيديو')], 'lead_generation' => [t('عملاء محتملين'), t('فورم جوه المنصة')], 'conversions' => [t('مبيعات وتحويلات'), t('محتاج Pixel على موقعك')],
            'app_promotion' => [t('تحميل تطبيق'), t('تثبيت تطبيقك')], 'messages' => [t('محادثات'), t('ناس تراسلك على واتساب أو ماسنجر أو إنستجرام')], 'page_likes' => [t('إعجابات الصفحة'), t('متابعين للصفحة')], 'catalog_sales' => [t('مبيعات الكتالوج'), t('منتجات متجرك تظهر تلقائيًا لمن يهمه كل منتج')]],
        'setName' => t('اسم المجموعة'), 'locations' => t('الأماكن'), 'people' => t('الجمهور'), 'searchCountry' => t('ابحث عن دولة...'), 'exclude' => t('استبعد دول'),
        'groups' => ['gulf' => t('الخليج'), 'mena' => t('الشرق الأوسط وشمال أفريقيا'), 'levant' => t('الشام والعراق'), 'maghreb' => t('المغرب العربي'), 'eu' => t('أوروبا'), 'na' => t('أمريكا الشمالية')],
        'regionsCities' => t('مناطق ومدن'), 'searchGeo' => t('اكتب اسم مدينة أو منطقة...'), 'geoHint' => t('اكتب بالعربية أو الإنجليزية. إن كانت المدينة داخل دولة اخترتها، سنسألك أيهما تريد.'), 'city' => t('مدينة'), 'region' => t('منطقة'),
        'radiusQ' => t('نصف قطر حوالين المدينة بالكيلو (0 = المدينة نفسها، حتى 80):'), 'ageMin' => t('من سن'), 'ageMax' => t('لحد سن'), 'gender' => t('النوع'), 'gAll' => t('الكل'), 'gMale' => t('رجالة'), 'gFemale' => t('ستات'),
        'interests' => t('الاهتمامات'), 'searchInterest' => t('اكتب اهتمام وابحث (بالإنجليزي غالبًا أدق)...'), 'interestHint' => t('الاهتمامات بتتجاب من المنصة نفسها، والرقم جنبها حجم الجمهور.'),
        'workPositions' => t('المسميات الوظيفية'), 'searchWork' => t('مثلاً: Marketing Manager'), 'customAud' => t('جمهور مخصص'), 'audHint' => t('من صفحة الجماهير.'), 'none' => t('مفيش'),
        'placementsT' => t('أماكن الظهور'), 'plAuto' => t('تلقائي (موصى بيه)'), 'plManual' => t('يدوي'), 'plAutoHint' => t('المنصة بتختار أرخص مكان بيجيب نتايج. اختار يدوي بس لو عندك سبب.'),
        'placementsL' => ['facebook_feed' => t('فيد فيسبوك'), 'facebook_stories' => t('ستوري فيسبوك'), 'facebook_reels' => t('ريلز فيسبوك'), 'instagram_feed' => t('فيد انستجرام'), 'instagram_stories' => t('ستوري انستجرام'), 'instagram_reels' => t('ريلز انستجرام'), 'messenger' => t('ماسنجر'), 'audience_network' => t('شبكة الجمهور')],
        'devices' => t('الأجهزة'), 'devHint' => '', 'dev_mobile' => t('موبايل'), 'dev_desktop' => t('كمبيوتر'),
        'adName' => t('اسم الإعلان'), 'format' => t('الشكل'), 'formats' => ['image' => t('صورة'), 'video' => t('فيديو'), 'carousel' => t('كاروسيل'), 'flex' => t('مرن'), 'placement' => t('حسب المكان'), 'catalog' => t('كتالوج')],
        'fmtHints' => ['flex' => t('أضف حتى 10 صور أو 10 فيديوهات وخمسة عناوين وخمسة نصوص، وتختار ميتا أفضل توليفة لكل شخص. إعلان واحد فقط في المجموعة.'), 'placement' => t('ملف مربع أو 4:5 لصفحة المنشورات، وملف طولي 9:16 للستوري والريلز، في إعلان واحد.'), 'catalog' => t('تأخذ ميتا الصور والأسعار من الكتالوج. اكتب النص والرابط فقط.')],
        'kindL' => t('نوع الملفات'), 'assetN' => t('ملف %s'), 'addAsset' => t('أضف ملفًا'), 'feedMedia' => t('ملف صفحة المنشورات (1:1 أو 4:5)'), 'storyMedia' => t('ملف الستوري والريلز (9:16)'),
        'catFmtL' => t('طريقة عرض المنتجات'), 'catFmts' => ['' => t('تختارها ميتا'), 'single_image' => t('صورة منتج واحد'), 'carousel_images_multi_items' => t('كاروسيل منتجات'), 'carousel_images_single_item' => t('كاروسيل صور منتج واحد'), 'carousel_slideshows' => t('عرض شرائح')],
        'catTags' => t('يمكنك كتابة {{product.name}} أو {{product.price}} داخل النص، وتضع ميتا بيانات كل منتج مكانها.'),
        'pset' => t('مجموعة المنتجات'), 'psetId' => t('رقم مجموعة المنتجات'), 'psetPick' => t('اختر مجموعة'), 'psetH' => t('تجده في مدير التجارة على ميتا: الكتالوج، ثم المجموعات. الرقم للمجموعة وليس للكتالوج.'), 'psetNo' => t('تعذر تحميل الكتالوجات من هذا الربط. اكتب الرقم يدويًا.'),
        'iPset' => t('اكتب رقم مجموعة المنتجات (أرقام فقط)'), 'iFlex' => t('أضف صورة أو فيديو واحدًا على الأقل، وكل رابط يبدأ بـ https'), 'iFlexOne' => t('الإعلان المرن يعمل وحده في المجموعة. انقل الإعلانات الأخرى إلى مجموعة ثانية.'), 'iPlaceMedia' => t('أضف ملف صفحة المنشورات وملف الستوري، وكل رابط يبدأ بـ https'),
        'kindT' => t('نوع الحملة'), 'kinds' => ['' => [t('عادية'), t('تتحكم في المجموعات والإعلانات')], 'pmax' => ['Performance Max', t('إعلان واحد يوزعه Google على البحث ويوتيوب وGmail وDiscover والخرائط')], 'demand_gen' => ['Demand Gen', t('إعلان مرئي على يوتيوب وDiscover وGmail لمن لم يبحث عنك بعد')], 'smart' => ['Smart+', t('يدير TikTok الاستهداف والمزايدة والتوزيع بنفسه')]],
        'pmAud' => t('يختار Google الأشخاص في Performance Max بنفسه، فلا يُطبَّق السن ولا النوع. المكان واللغة يُطبَّقان.'), 'pmBidH' => t('يعمل هذا النوع لزيادة التحويلات، فيلزم أن يكون تتبع التحويلات مفعّلًا في حساب Google Ads.'), 'eventsP' => ['tiktok' => ['SHOPPING' => t('شراء'), 'FORM' => t('عميل محتمل'), 'ON_WEB_REGISTER' => t('إكمال تسجيل'), 'ON_WEB_CART' => t('إضافة إلى السلة'), 'INITIATE_ORDER' => t('بدء الدفع'), 'ON_WEB_DETAIL' => t('مشاهدة المحتوى')], 'reddit' => ['PURCHASE' => t('شراء'), 'LEAD' => t('عميل محتمل'), 'SIGN_UP' => t('إكمال تسجيل'), 'ADD_TO_CART' => t('إضافة إلى السلة'), 'PAGE_VISIT' => t('مشاهدة المحتوى')]],
        'longHead' => t('عنوان طويل'), 'longHeadH' => t('حتى 90 حرفًا.'), 'biz' => t('اسم النشاط'), 'bizH' => t('حتى 25 حرفًا، ويظهر بجانب الشعار.'), 'landUrl' => t('صورة عرضية (1.91:1)'), 'landH' => t('600×314 بكسل على الأقل.'), 'sqUrl' => t('صورة مربعة (1:1)'), 'sqH' => t('300×300 بكسل على الأقل.'), 'logoUrl' => t('الشعار (مربع)'), 'logoH' => t('128×128 بكسل على الأقل.'), 'yt' => t('فيديو يوتيوب (اختياري)'), 'ytH' => t('الصق رابط الفيديو.'), 'desc' => t('الوصف'), 'moreDesc' => t('أوصاف إضافية'), 'gTexts' => t('حتى 90 حرفًا لكل وصف.'),
        'iKindOne' => t('هذا النوع يقبل مجموعة واحدة وإعلانًا واحدًا. احذف الباقي أو اختر النوع العادي.'), 'iSmartOne' => t('Smart+ يقبل مجموعة واحدة. احذف الباقي أو اختر النوع العادي.'), 'iSmartGoal' => t('Smart+ يعمل مع ثلاثة أهداف فقط: المبيعات، والعملاء المحتملون، وتحميل التطبيق.'),
        'iG3H' => t('اكتب 3 عناوين مختلفة على الأقل'), 'iG2D' => t('اكتب وصفين مختلفين على الأقل'), 'iG60' => t('اجعل وصفًا واحدًا على الأقل 60 حرفًا أو أقل'), 'iGLong' => t('اكتب عنوانًا طويلًا حتى 90 حرفًا'), 'iGBiz' => t('اكتب اسم النشاط حتى 25 حرفًا'), 'iGYt' => t('رابط يوتيوب غير صحيح'), 'iGLogo' => t('أضف الشعار'), 'iGImg2' => t('أضف الصورة العرضية والصورة المربعة'), 'iGImg1' => t('أضف صورة عرضية أو مربعة، أو فيديو يوتيوب'),
        'vSkip' => t('ميتا لا تفحص هذا الشكل قبل الإنشاء'), 'media' => t('الصورة / الفيديو'),
        'imageUrl' => t('رابط الصورة'), 'imgHint' => t('JPG أو PNG برابط عام. الأفضل 1080×1350 (4:5) أو 1080×1080.'), 'videoUrl' => t('رابط الفيديو'), 'thumbUrl' => t('صورة الغلاف'),
        'cardN' => t('كارت %s'), 'addCard' => t('كارت'), 'cardDesc' => t('وصف'), 'copy' => t('النص'), 'headline' => t('العنوان'), 'body' => t('النص الأساسي'), 'bodyHint' => t('أول 125 حرف هي اللي بتبان قبل "عرض المزيد".'),
        'maxChars' => t('حد أقصى %s حرف'), 'moreHeadlines' => t('عناوين إضافية للاختبار'), 'moreBodies' => t('نصوص إضافية للاختبار'), 'variantHint' => t('المنصة بتجرب التوليفات وبتعرض الأحسن لكل شخص.'), 'addVariant' => t('نسخة'),
        'ctaT' => t('زر الإجراء والرابط'), 'cta' => t('زر الإجراء'), 'linkUrl' => t('الرابط'), 'waNumber' => t('رقم واتساب'), 'waHint' => t('لازم يكون مربوط بالصفحة على فيسبوك.'), 'leadForm' => t('رقم فورم العملاء المحتملين'), 'leadFormHint' => t('من صفحة العملاء المحتملين أو مدير الإعلانات.'),
        'ctas' => ['LEARN_MORE' => t('اعرف أكتر'), 'SHOP_NOW' => t('تسوق الآن'), 'SIGN_UP' => t('سجل'), 'CONTACT_US' => t('تواصل معنا'), 'BOOK_NOW' => t('احجز الآن'), 'ORDER_NOW' => t('اطلب الآن'), 'GET_QUOTE' => t('اطلب عرض سعر'),
            'GET_OFFER' => t('احصل على العرض'), 'BUY_NOW' => t('اشتري الآن'), 'APPLY_NOW' => t('قدّم الآن'), 'SUBSCRIBE' => t('اشترك'), 'DOWNLOAD' => t('تحميل'), 'SEE_MORE' => t('شوف المزيد'), 'SEE_MENU' => t('شوف المنيو'), 'REGISTER_NOW' => t('سجل الآن'),
            'GET_DIRECTIONS' => t('الاتجاهات'), 'CALL_NOW' => t('اتصل الآن'), 'MESSAGE_PAGE' => t('رسالة ماسنجر'), 'INSTAGRAM_MESSAGE' => t('رسالة انستجرام'), 'WATCH_VIDEO' => t('شاهد الفيديو'), 'INSTALL_MOBILE_APP' => t('ثبّت التطبيق'),
            'MAKE_AN_APPOINTMENT' => t('احجز موعد'), 'BOOK_A_CONSULTATION' => t('احجز استشارة'), 'NO_BUTTON' => t('من غير زرار'), 'REGISTER' => t('سجل'), 'JOIN' => t('انضم'), 'ATTEND' => t('احضر'), 'REQUEST_DEMO' => t('اطلب عرض توضيحي'),
            'VIEW_QUOTE' => t('شوف العرض'), 'APPLY' => t('قدّم'), 'WATCH_NOW' => t('شاهد الآن')],
        'summary' => t('الملخص'), 'structure' => t('الهيكل'), 'structTxt' => t('%s مجموعة · %s إعلان'), 'dailyTotal' => t('الميزانية اليومية'), 'monthly' => t('تقريبًا في الشهر'),
        'checks' => t('الفحص'), 'nErr' => t('%s لازم يتصلح'), 'allOk' => t('جاهزة'), 'noIssues' => t('مفيش ملاحظات.'), 'noRes' => t('مفيش نتايج'), 'searching' => t('بيدوّر...'), 'searchErr' => t('البحث فشل'),
        'iName' => t('اكتب اسم للحملة'), 'iGoal' => t('اختار هدف تدعمه المنصة'), 'iBudget' => t('حط ميزانية للحملة'), 'iLifeEnd' => t('الميزانية الإجمالية محتاجة تاريخ نهاية.'), 'iAdv' => t('مع Advantage+ يجب أن يكون أصغر سن بين 18 و25، وأكبر سن 65.'), 'iEu' => t('اكتب اسم الجهة المعلنة في خطوة الحملة. يلزم للإعلان في الاتحاد الأوروبي.'), 'iFormat' => t('هذه المنصة لا تقبل شكل الإعلان المختار عبر الربط. اختر صورة أو فيديو.'), 'iPixel' => t('اختر Pixel لقياس التحويلات.'), 'iEvent' => t('اختر الحدث الذي تريد زيادته.'), 'iApp' => t('أدخل رقم التطبيق ورابطه في المتجر.'), 'iPlace' => t('اختر موضع ظهور واحدًا على الأقل، أو اجعلها تلقائية.'), 'iAges' => t('أصغر سن أكبر من أكبر سن.'), 'pixel' => t('Pixel الموقع'), 'pixelNone' => t('اختر Pixel'), 'pixelId' => t('رقم الـ Pixel'), 'pixelEmpty' => t('لم نجد Pixel على هذا الحساب. اكتب رقمه، أو أنشئه من مدير الأحداث.'), 'event' => t('الحدث المطلوب'), 'events' => ['PURCHASE' => t('شراء'), 'LEAD' => t('عميل محتمل'), 'COMPLETE_REGISTRATION' => t('إكمال تسجيل'), 'ADD_TO_CART' => t('إضافة إلى السلة'), 'INITIATED_CHECKOUT' => t('بدء الدفع'), 'CONTACT' => t('تواصل'), 'SCHEDULE' => t('حجز موعد')], 'appId' => t('رقم التطبيق (App ID)'), 'appUrl' => t('رابط التطبيق في المتجر'), 'beneficiary' => t('الجهة المعلنة (للاتحاد الأوروبي)'), 'beneficiaryH' => t('الاسم القانوني للشركة التي يخصها الإعلان وتدفع ثمنه.'), 'formPick' => t('اختر نموذجًا'), 'formEmpty' => t('لم نجد نماذج على الصفحة. اكتب رقم النموذج.'), 'loadingL' => t('جارٍ التحميل...'), 'iDest' => t('اختر أين تُفتح المحادثة.'), 'iWaNum' => t('اكتب رقم واتساب مع رمز الدولة، مثل +966501234567.'), 'iGreet' => t('اكتب رسالة الترحيب والرسالة الجاهزة معًا، أو اتركهما فارغتين.'), 'iHead' => t('اكتب عنوان الإعلان.'), 'iTwin' => t('«%s» و«%s» متطابقتان في الجمهور والإعلانات، فستتنافسان على المشاهد نفسه. غيّر إحداهما أو احذفها.'), 'dest' => t('أين تُفتح المحادثة؟'), 'dests' => ['whatsapp' => t('واتساب'), 'messenger' => t('ماسنجر'), 'instagram_direct' => t('إنستجرام')], 'waNum' => t('رقم واتساب (اختياري)'), 'waNumH' => t('يجب أن يكون الرقم مربوطًا بصفحة فيسبوك. اتركه فارغًا لاستخدام الرقم المربوط.'), 'greet' => t('رسالة الترحيب (اختياري)'), 'greetPh' => t('أهلًا بك، كيف نساعدك؟'), 'prefill' => t('الرسالة الجاهزة للعميل (اختياري)'), 'prefillPh' => t('أريد معرفة التفاصيل'), 'chatCta' => t('راسلنا'), 'likeCta' => t('إعجاب بالصفحة'), 'noCtaMsg' => t('يفتح الإعلان محادثة معك مباشرة، فلا يحتاج إلى رابط أو زر.'), 'noCtaLike' => t('زر الإعجاب بالصفحة يُضاف تلقائيًا، فلا يحتاج الإعلان إلى رابط.'), 'optL' => t('اعرض الإعلان لمن'), 'optDef' => t('تلقائي (حسب الهدف)'), 'opts' => ['LANDING_PAGE_VIEWS' => t('ينتظر حتى تفتح الصفحة'), 'LINK_CLICKS' => t('يضغط على الرابط'), 'REACH' => t('لم يره من قبل (أوسع وصول)'), 'IMPRESSIONS' => t('يراه أكثر من مرة'), 'POST_ENGAGEMENT' => t('يتفاعل مع المنشور'), 'THRUPLAY' => t('يكمل الفيديو'), 'ENGAGED_VIEW' => t('يشاهد 6 ثوانٍ'), 'ENGAGED_VIEW_FIFTEEN' => t('يشاهد 15 ثانية')], 'nTips' => t('جاهز، ولديك %s نصائح'), 'askT' => t('أين يظهر الإعلان؟'), 'askQ' => t('%s داخل %s، والمنصة لا تقبل الاثنين معًا.'), 'askSmall' => t('%s فقط'), 'askBig' => t('كل %s'), 'askSmallH' => t('تُزال %s من الدول.'), 'askBigH' => t('يظهر الإعلان في الدولة كاملة.'), 'imgBad' => t('تعذّر فتح الصورة من هذا الرابط'), 'mapT' => t('الخريطة'), 'pinsN' => t('دبوس'), 'seePv' => t('شاهد المعاينة'), 'lost' => t('اربط حساب الإعلانات أولًا، ثم أعد المحاولة.'), 'linkAll' => t('استخدم هذا الرابط في كل الإعلانات'), 'linkDone' => t('وُضع الرابط في %s إعلان.'), 'oldDates' => t('أُزيلت مواعيد قديمة من هذه الحملة. اختر مواعيد جديدة إن أردت.'), 'iPast' => t('تاريخ النهاية مضى. اختر تاريخًا قادمًا.'), 'iMinAbout' => t('الحد الأدنى اليومي على هذه المنصة نحو %s. قد ترفض المنصة مبلغًا أقل.'), 'iMinDaily' => t('أقل ميزانية يومية على هذه المنصة %s'), 'iAmt' => t('المبلغ غير صحيح. اكتب رقمًا مثل 50 أو 1,250.'), 'iBodyLen' => t('النص أطول من %s حرف'), 'iCardMedia' => t('كل كارت يحتاج صورة ورابطًا يبدآن بـ https://'), 'lifeTotal' => t('الإجمالي الثابت'), 'forDays' => t('خلال %s يوم'), 'partOnly' => t('أُنشئ جزء من هذه الحملة على المنصة. يمكنك تصحيح المجموعات والإعلانات الباقية فقط، دون إضافة أو حذف.'), 'conflict' => t('عُدّلت هذه الحملة من نافذة أخرى. حدّث الصفحة لترى آخر نسخة، ولن نحفظ فوقها.'), 'audErr' => t('تعذّر جلب الجماهير المخصصة'), 'kept' => t('جمهور محفوظ'), 'ok' => t('تم'), 'cancel' => t('إلغاء'), 'iDates' => t('تاريخ النهاية قبل البداية'),
        'iBid' => t('حط المبلغ المستهدف للمزايدة'), 'iRoas' => t('حط أقل عائد مقبول'), 'iNoSets' => t('ضيف مجموعة إعلانية واحدة على الأقل'), 'iSetBudget' => t('حط ميزانية للمجموعة'), 'iGeo' => t('اختار دولة أو مدينة'),
        'iNarrowAge' => t('السن ضيق جدًا، الإعلان ممكن ما يوصلش'), 'iNoAds' => t('ضيف إعلان واحد على الأقل'), 'iMaxAds' => t('المنصة دي بتقبل %s إعلان بس في المجموعة'), 'iBody' => t('اكتب نص الإعلان'),
        'iHeadLen' => t('العنوان أطول من %s حرف'), 'iImg' => t('حط رابط صورة يبدأ بـ https'), 'iVid' => t('حط رابط الفيديو'), 'iCards' => t('الكاروسيل محتاج كارتين على الأقل'), 'iLink' => t('حط رابط يبدأ بـ https://'),
        'iLeadForm' => t('هدف العملاء المحتملين محتاج رقم فورم'), 'iWa' => t('رقم واتساب لازم يكون بالصيغة الدولية'), 'iRisk' => t('كلمة ممكن تتسبب في رفض الإعلان: "%s"'), 'iOverlap' => t('"%s" و"%s" نفس الجمهور بالظبط، هيتنافسوا على نفس الناس'),
        'adi' => adi_strings(), 'pol' => abp_policy(), 'holes' => abp_holes(), 'iHole' => t('أكمل ما بين القوسين [ ] في نص الإعلان'),
        'riskWords' => ['الأفضل', 'الأرخص', 'أرخص', 'مضمون', '100%', 'هل أنت', 'هل انت', 'guaranteed', 'cheapest', 'best in', 'are you'],
        'ai' => ['build' => t('ابني الحملة بالذكاء الاصطناعي'), 'buildIntro' => t('قولّي عاوز إيه، والذكاء الاصطناعي هيصمم الهيكل كامل: مجموعات بجماهير مختلفة، وفي كل مجموعة إعلانات بزوايا مختلفة، والميزانية مقسمة. بتراجعه قبل ما يتطبق.'),
            'brief' => t('الهدف والتفاصيل'), 'briefPh' => t('مثلاً: عاوز عملاء محتملين لخدمة إدارة السوشيال للشركات الصغيرة في السعودية والإمارات، عرض أول شهر بخصم 20%'), 'product' => t('المنتج أو الخدمة'), 'anyProduct' => t('- من قاعدة المعرفة -'), 'productPh' => t('اسم المنتج'),
            'dailyBudget' => t('الميزانية اليومية (%s)'), 'buildNote' => t('الصور والروابط هتفضل فاضية، ضيفها بعد التطبيق. الاهتمامات بتتجاب من المنصة نفسها.'), 'buildGo' => t('صمّم الحملة'), 'building' => t('بيصمم الهيكل والإعلانات... ممكن ياخد دقيقة'),
            'day' => t('يوم'), 'tips' => t('نصايح التنفيذ'), 'applyNote' => t('التطبيق هيستبدل المجموعات والإعلانات الحالية.'), 'again' => t('عدّل الطلب'), 'apply' => t('طبّق الهيكل'), 'replaceQ' => t('هيتمسح الهيكل الحالي ويتحط الجديد. نكمل؟'),
            'resolving' => t('بيجيب الاهتمامات من المنصة...'), 'applied' => t('اتطبق الهيكل. ضيف الصور والروابط.'), 'audFor' => t('جمهور مقترح لـ "%s"'), 'thinking' => t('بيفكر...'), 'applyAud' => t('طبّق الجمهور'), 'audBtn' => t('اقترح جمهور'),
            'trBtn' => t('نسخة بلغة أخرى'), 'trEn' => t('نسخة إنجليزية من الإعلان'), 'trAr' => t('نسخة عربية من الإعلان'), 'trWait' => t('تُكتب النسخة…'), 'briefBtn' => t('موجز الحملة'), 'copyT' => t('نسخ مقترحة للإعلان'), 'copyBtn' => t('اكتب نسخ'), 'writing' => t('بيكتب 3 نسخ...'), 'useThis' => t('استخدمها'), 'asNew' => t('كإعلان جديد'),
            'reviewT' => t('راجع الحملة'), 'reviewing' => t('بيراجع الحملة زي ميديا باير...'), 'high' => t('مهم'), 'medium' => t('متوسط'), 'low' => t('بسيط'), 'goThere' => t('روح'),
            'preview' => t('المعاينة'), 'sponsored' => t('مُموَّل'), 'noBody' => t('نص الإعلان هيظهر هنا'), 'noHead' => t('العنوان'), 'combos' => t('المنصة هتجرب %s توليفة من العناوين والنصوص'),
            'reachT' => t('حجم الجمهور المتوقع'), 'reachBtn' => t('احسب من المنصة'), 'estimating' => t('بيحسب...'), 'reachErr' => t('ما قدرناش نحسب'), 'reachNA' => t('المنصة ما رجعتش تقدير للاستهداف ده'), 'people' => t('شخص'),
            'dailyReach' => t('حوالي %s في اليوم'), 'notReady' => t('(تقدير مبدئي)'), 'noReach' => t('المنصة دي مش بتدي تقدير للوصول قبل الإطلاق.'), 'netErr' => t('الاتصال وقع')],
        'launch' => ['title' => t('الإطلاق'), 'stCamp' => t('إنشاء الحملة "%s"'), 'stSet' => t('إنشاء "%s" وأول إعلان'), 'stSetAds' => t('إنشاء "%s" و%s إعلان'), 'stAd' => t('إضافة "%s" لـ "%s"'),
            'lkGo' => t('افحص صفحات الهبوط'), 'lkBusy' => t('جارٍ فتح الصفحات...'), 'lkOk' => t('تعمل'), 'lkBad' => t('لا تعمل'), 'lkQ' => t('لم نتأكد'), 'lkNo' => t('لا توجد روابط في الإعلانات.'), 'lkMore' => t('فحصنا أول 6 روابط، وبقي %s.'), 'lkH' => t('نفتح كل صفحة مرة واحدة كما يفتحها الزائر. النتيجة للتنبيه ولا تمنع الإطلاق.'),
            'pausedNote' => t('كل حاجة بتتعمل متوقفة. بعد ما تراجعها على المنصة، شغّلها من صفحة الحملات.'), 'validate' => t('افحص على المنصة (من غير إنشاء)'), 'validating' => t('بيفحص...'), 'vOk' => t('المنصة قبلتها'),
            'confirm' => t('أوافق على إرسال %s خطوة إلى المنصة. ستُنشأ الحملة متوقفة، وميزانيتها عند التشغيل: %s'), 'spDay' => t('%s يوميًا'), 'spLife' => t('%s إجمالي'), 'resetErr' => t('تعذّر فتح الخطوة. حدّث الصفحة.'), 'go' => t('اطلق الحملة (متوقفة)'), 'resume' => t('كمّل الإطلاق من حيث وقف'), 'fixFirst' => t('صلّح الأخطاء الحمرا الأول.'),
            'done' => t('الحملة اتعملت على المنصة ومتوقفة.'), 'openCamps' => t('افتح الحملات'), 'noPerm' => t('الإطلاق لصاحب صلاحية الصرف.'), 'lastQ' => t('هنبعت الحملة للمنصة دلوقتي (متوقفة، من غير صرف). نكمل؟'),
            'unknown' => t('أُرسلت خطوة ولم يصل ردها. إن أعدت المحاولة خلال 24 ساعة دون تعديل الحملة فلن تُنشأ نسخة ثانية.'), 'markRetry' => t('اتأكدت إنها ما اتعملتش، جرّب تاني'), 'markRetryQ' => t('متأكد إنها ما اتعملتش على المنصة؟ لو اتعملت هتتكرر.'),
            'vSkip' => t('يُفحص عند إنشائه، بعد إنشاء مجموعته.'), 'netErr' => t('الاتصال وقع. هنحمّل الصفحة عشان نشوف وصلنا لفين.'), 'skipped' => t('المنصة دي إعلان واحد بس في كل مجموعة: %s إعلان زيادة مش هيتبعت.')],
        'iPinCc' => t('لم نعرف دولة الدبوس «%s». احذفه وضعه من جديد على الخريطة.'), 'notesT' => ['googleBudget' => t('جوجل: تُجمع ميزانيات المجموعات في ميزانية يومية واحدة للحملة، ويوزعها جوجل على المجموعات.'), 'googleSearch' => t('جوجل: الإعلان بيتعمل إعلان بحث. العنوان حتى 30 حرف والنص حتى 90.'), 'linkedinOrg' => t('لينكدإن: الإعلان بينزل باسم صفحة الشركة، والميزانية أقل حاجة 10 دولار في اليوم.'),
            'tiktokVideo' => t('تيك توك: فيديو بس.'), 'tiktokGender' => t('تيك توك ما بيقبلش استهداف النوع ولا سن تحت 18 من هنا.'), 'oneAdPerSet' => t('المنصة دي إعلان واحد بس في كل مجموعة. اعمل مجموعات أكتر بدل إعلانات أكتر.'),
            'xCard' => t('X: النص حتى 280 حرف، وكارت الموقع محتاج صورة وعنوان ورابط.'), 'countriesOnly' => t('المنصة دي بتستهدف بالدول بس.'), 'msKeywords' => t('مايكروسوفت: إعلان بحث بكلمات مفتاحية.')],
    ];
}

/* ===================== الإطلاق ===================== */

/** خطوات الإطلاق بالترتيب: حملة ← لكل مجموعة: أول إعلان (بيعمل المجموعة) ← باقي الإعلانات */
/** إعدادات اللوجو للإعلان (نفس شكل مخزون المحتوى). مع $fromInput بتتصفّى من إدخال المستخدم. */
function ab_logo_opts($src, bool $fromInput = false): array
{
    $s = is_array($src) ? ($fromInput ? $src : (array)($src['logo'] ?? [])) : [];
    $cl = function ($v, $lo, $hi, $d) { $v = is_numeric($v) ? (int)round($v) : $d; return max($lo, min($hi, $v)); };
    return [
        'logo_on' => array_key_exists('logo_on', $s) ? (int)!empty($s['logo_on']) : 1,
        'logo_x' => $cl($s['logo_x'] ?? null, 0, 100, 86),
        'logo_y' => $cl($s['logo_y'] ?? null, 0, 100, 9),
        'logo_w' => $cl($s['logo_w'] ?? null, 8, 45, 18),
        'logo_op' => $cl($s['logo_op'] ?? null, 30, 100, 100),
        'logo_tint' => in_array($s['logo_tint'] ?? '', ['orig', 'white', 'black'], true) ? $s['logo_tint'] : 'orig',
        'logo_plate' => in_array($s['logo_plate'] ?? '', ['none', 'light', 'dark'], true) ? $s['logo_plate'] : 'none',
    ];
}

/** هوية الشركة البصرية لبرومبت صور الإعلانات: الألوان والأسلوب من قاعدة المعرفة + لوحة ألوان اللوجو */
function ab_brand_visual(): string
{
    $wid = (int)ws('id'); $vs = (array)(kb_get($wid)['visual_style'] ?? []);
    $colors = trim((string)($vs['colors'] ?? '')); $style = trim((string)($vs['style'] ?? ''));
    $pal = function_exists('kb_logo_palette') ? kb_logo_palette($wid) : [];
    if ($pal) $colors = implode(', ', $pal) . (($colors !== '') ? '; ' . $colors : '');
    $out = array_filter([$colors !== '' ? 'colours: ' . $colors : '', $style !== '' ? 'style: ' . $style : '']);
    return $out ? mb_substr(implode('. ', $out), 0, 600) : '';
}

/** تطبيع استهداف جاية من الـ AI: أسماء الدول → ISO2، أعمار/جنس صالحة، اهتمامات نصية نظيفة */
function ab_normalize_targeting(array $t): array
{
    $valid = array_flip(ads_iso()); // كل دول العالم، لا دول دليل الشركة وحدها: وإلا حُذفت أمريكا وألمانيا من الاقتراح بصمت
    $cc = [];
    foreach ((array)($t['countries'] ?? []) as $c) {
        $c = trim((string)$c); if ($c === '') continue;
        $up = strtoupper($c);
        $iso = ($valid && isset($valid[$up])) ? $up : (function_exists('crm_country_iso') ? crm_country_iso($c) : (preg_match('/^[A-Za-z]{2}$/', $c) ? $up : ''));
        if ($iso !== '' && (!$valid || isset($valid[$iso])) && !in_array($iso, $cc, true)) $cc[] = $iso;
    }
    $t['countries'] = $cc;
    $amin = (int)($t['ageMin'] ?? 18); $amax = (int)($t['ageMax'] ?? 65);
    $amin = max(18, min(65, $amin ?: 18)); $amax = max(18, min(65, $amax ?: 65)); if ($amax < $amin) $amax = 65;
    $t['ageMin'] = $amin; $t['ageMax'] = $amax;
    $t['gender'] = in_array($t['gender'] ?? '', ['all', 'male', 'female'], true) ? $t['gender'] : 'all';
    foreach (['interestQueries', 'behaviorQueries', 'industryQueries', 'seniorityQueries', 'jobFunctionQueries', 'skillQueries', 'workQueries', 'placeQueries'] as $qk) {
        $t[$qk] = array_slice(array_values(array_filter(array_map(function ($q) { return trim((string)$q); }, (array)($t[$qk] ?? [])), function ($q) { return $q !== ''; })), 0, 8);
    }
    return $t;
}

function ab_plan(array $d, bool $legacy = false): array
{
    $C = ab_caps((string)$d['platform']); $steps = []; $goal = (string)($d['campaign']['goal'] ?? '');
    if ($legacy ? !in_array($d['platform'], ['pinterest', 'microsoft'], true) : $C['campaignsEndpoint'] && ab_kind($d) !== 'smart') $steps[] = ['k' => 'campaign'];
    foreach ($d['adSets'] as $si => $st) {
        if ($C['multiAds'] === 'creatives' && ($legacy || ab_batch($st, $goal))) { $steps[] = ['k' => 'set', 'si' => $si, 'ads' => count($st['ads'])]; continue; }
        foreach (array_values($st['ads']) as $ai => $ad) {
            if ($C['multiAds'] === 'none' && $ai > 0) break;
            $steps[] = $ai === 0 ? ['k' => 'set', 'si' => $si, 'ai' => 0] : ['k' => 'ad', 'si' => $si, 'ai' => $ai];
        }
    }
    return $steps;
}

/** هل تُرسل إعلانات المجموعة دفعة واحدة (creatives)؟ تقبل Meta فيها الصورة والفيديو البسيطين فقط؛ الدوّار والنصوص المتعددة ونماذج مختلفة تُرسل إعلانًا إعلانًا */
function ab_batch(array $st, string $goal): bool
{
    if ($goal === 'messages') return true; // مسار الرسائل يقبل كل الأشكال معًا
    if (!empty($st['split']) || $goal === 'page_likes' || count((array)$st['ads']) < 2) return false;
    $forms = [];
    foreach ($st['ads'] as $a) { if (!in_array($a['format'], ['image', 'video'], true) || ab_multi($a)) return false; $forms[(string)($a['leadGenFormId'] ?? '')] = 1; }
    return $goal !== 'lead_generation' ? !array_filter(array_keys($forms), 'strlen') : count($forms) === 1;
}
/** نصوص متعددة: عنوانان أو نصان فأكثر (غير متاحة مع الدوّار) */
function ab_multi(array $a): bool
{
    if (in_array($a['format'] ?? '', ['carousel', 'flex', 'catalog'], true)) return false;
    return count(array_filter(array_merge([$a['headline'] ?? ''], (array)($a['headlines'] ?? [])), 'strlen')) > 1 || count(array_filter(array_merge([$a['body'] ?? ''], (array)($a['bodies'] ?? [])), 'strlen')) > 1;
}
/** الهدف كما تسميه المنصة: أحداث العملاء المحتملين مرفوضة تحت conversions على Meta */
function ab_goal(string $goal, string $event, string $p): string
{
    return $goal === 'messages' ? 'engagement' : ($goal === 'conversions' && $p === 'meta' && in_array(strtoupper($event), ['LEAD', 'CONTACT', 'SCHEDULE', 'SUBMIT_APPLICATION'], true) ? 'lead_conversion' : $goal);
}
/** إطلاق بدأ بترتيب الخطوات القديم: ننقل ما اكتمل إلى الترتيب الحالي بدل أن نكرره */
function ab_progress_now(array $d, array $pr): array
{
    if (($pr['v'] ?? 0) >= 2 || (empty($pr['done']) && ($pr['inflight'] ?? null) === null)) return ['v' => 2] + $pr;
    $old = ab_plan($d, true); $new = ab_plan($d); $done = [];
    $to = function (int $i) use ($old, $new): array { $o = $old[$i] ?? null; if (!$o) return []; $r = []; foreach ($new as $k => $n) if ($n['k'] === 'campaign' ? $o['k'] === 'campaign' : ($n['si'] === ($o['si'] ?? -1) && (!isset($o['ai']) || $o['ai'] === ($n['ai'] ?? 0)))) $r[] = $k; return $r; };
    foreach ((array)($pr['done'] ?? []) as $i) $done = array_merge($done, $to((int)$i));
    sort($done); $pr['done'] = array_values(array_unique($done));
    if (($pr['inflight'] ?? null) !== null) { $x = $to((int)$pr['inflight']); $pr['inflight'] = $x ? $x[0] : null; }
    $er = []; foreach ((array)($pr['errors'] ?? []) as $i => $m) if ($x = $to((int)$i)) $er[$x[0]] = $m;
    $pr['errors'] = $er; if (!ab_caps((string)$d['platform'])['campaignsEndpoint'] && $d['platform'] !== 'google') $pr['ids']['campaign'] = null;
    return ['v' => 2] + $pr;
}

/** الاستهداف بصيغة زيرنيو */
/** حقول Meta التي مكانها جسم الطلب لا داخل targeting: المواضع اليدوية وجمهور Advantage+ */
function ab_delivery(array $tg, string $p): array
{
    if ($p !== 'meta') return [];
    $o = ['advantageAudience' => !empty($tg['advantage']) ? 1 : 0];
    if (($tg['placementsMode'] ?? 'auto') !== 'manual' || empty($tg['placements'])) return $o;
    $map = ['facebook_feed' => ['facebook', 'facebookPositions', 'feed'], 'facebook_stories' => ['facebook', 'facebookPositions', 'story'], 'facebook_reels' => ['facebook', 'facebookPositions', 'facebook_reels'],
        'instagram_feed' => ['instagram', 'instagramPositions', 'stream'], 'instagram_stories' => ['instagram', 'instagramPositions', 'story'], 'instagram_reels' => ['instagram', 'instagramPositions', 'reels'],
        'messenger' => ['messenger', 'messengerPositions', 'messenger_home'], 'audience_network' => ['audience_network', 'audienceNetworkPositions', 'classic']];
    $pp = ['publisherPlatforms' => []];
    foreach ($tg['placements'] as $k) if (isset($map[$k])) { [$pub, $pos, $v] = $map[$k]; $pp['publisherPlatforms'][] = $pub; $pp[$pos][] = $v; }
    $pp['publisherPlatforms'] = array_values(array_unique($pp['publisherPlatforms'])); if ($pp['publisherPlatforms']) $o['placements'] = $pp;
    return $o;
}
/** دول الاتحاد الأوروبي: الإعلان فيها يلزمه اسم الجهة المستفيدة (DSA) */
function ab_eu(array $tg): bool
{
    $cc = array_merge((array)($tg['countries'] ?? []), array_map(function ($g) { return (string)($g['cc'] ?? ''); }, array_merge((array)($tg['regions'] ?? []), (array)($tg['cities'] ?? []), (array)($tg['pins'] ?? []))));
    return (bool)array_intersect($cc, explode(' ', 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE'));
}
function ab_targeting(array $tg, string $p): array
{
    $o = [];
    $pins = $p === 'meta' ? (array)($tg['pins'] ?? []) : []; $geo = array_merge($tg['regions'] ?? [], $tg['cities'] ?? [], $pins);
    $coveredCc = array_values(array_unique(array_filter(array_map(function ($g) { return $g['cc'] ?? ''; }, $geo))));
    $cc = array_values(array_diff($tg['countries'] ?? [], $coveredCc)); // ميتا بترفض دولة ومدينة جواها مع بعض
    if ($cc) $o['countries'] = $cc;
    if ($pins) $o['customLocations'] = array_map(function ($x) { return array_filter(['latitude' => (float)$x['lat'], 'longitude' => (float)$x['lng'], 'radius' => (int)$x['radius'], 'distanceUnit' => 'kilometer', 'name' => (string)$x['name']], function ($v) { return $v !== ''; }); }, $pins);
    if (!empty($tg['regions'])) $o['regions'] = array_map(function ($g) { return ['key' => (string)$g['key']]; }, $tg['regions']);
    if (!empty($tg['cities'])) $o['cities'] = array_map(function ($g) use ($p) { $x = ['key' => (string)$g['key']]; if ($p === 'meta' && !empty($g['radius'])) { $x['radius'] = (int)$g['radius']; $x['distanceUnit'] = 'kilometer'; } return $x; }, $tg['cities']);
    if ($p !== 'openai' && $p !== 'microsoft') {
        $o['ageMin'] = max($p === 'tiktok' ? 18 : 13, (int)($tg['ageMin'] ?? 18)); $o['ageMax'] = min(65, (int)($tg['ageMax'] ?? 65));
        if ($p !== 'tiktok' && ($tg['gender'] ?? 'all') !== 'all') $o['gender'] = $tg['gender'];
    }
    $tg['interests'] = array_filter((array)($tg['interests'] ?? []), function ($x) { return is_array($x) && !empty($x['id']); });
    if ($tg['interests']) $o['interests'] = array_map(function ($x) { return ['id' => (string)$x['id'], 'name' => (string)$x['name']]; }, array_values($tg['interests']));
    // اللغات والجماهير (المخصصة/المشابهة): include + exclude
    $ids = function ($l) { return array_values(array_filter(array_map(function ($x) { return is_array($x) ? (string)($x['id'] ?? '') : (string)$x; }, (array)$l))); };
    if (!empty($tg['languages']) && in_array($p, ['meta', 'linkedin', 'google'], true)) $o['languages'] = array_values(array_map('strval', (array)$tg['languages']));
    if (in_array($p, ['meta', 'linkedin', 'tiktok'], true)) {
        if (!empty($tg['audienceId'])) $o['audienceInclude'] = [(string)$tg['audienceId']];
        if ($ex = $ids($tg['audienceExclude'] ?? [])) $o['audienceExclude'] = $ex;
    }
    if ($p === 'meta') {
        $pair = function ($l) { return array_values(array_map(function ($x) { return ['id' => (string)$x['id'], 'name' => (string)($x['name'] ?? '')]; }, (array)$l)); };
        foreach (['behaviors', 'workPositions', 'workEmployers', 'workIndustries'] as $k) if (!empty($tg[$k])) $o[$k] = $pair($tg[$k]);
    }
    if ($p === 'linkedin') {
        // B2B: الصناعة، حجم الشركة، الأقدمية، الوظيفة، المهارات (المسمى الوظيفي مايتجمعش مع الأقدمية/الوظيفة عند لينكدإن)
        foreach (['industries', 'seniorities', 'jobFunctions', 'skills'] as $k) if ($v = $ids($tg[$k] ?? [])) $o[$k] = $v;
        if (!empty($tg['companySizes'])) $o['companySizes'] = array_values(array_intersect(array_map('strval', (array)$tg['companySizes']), ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I']));
        if (!empty($tg['behaviors'])) $o['behaviors'] = array_map(function ($x) { return ['id' => (string)$x['id']]; }, (array)$tg['behaviors']);
    }
    return $o;
}

/** مواد Performance Max وDemand Gen، وفئات السن والنوع والاهتمامات لـ Demand Gen */
function ab_google_assets(array $st, string $kind): array
{
    $ad = $st['ads'][0]; $tg = $st['targeting']; $one = function ($k) use ($ad) { return array_values(array_filter([(string)($ad[$k] ?? '')], 'strlen')); };
    $yt = (string)($ad['ytId'] ?? ''); $video = $kind === 'demand_gen' && $yt !== '';
    $o = ['finalUrl' => (string)$ad['linkUrl'], 'headlines' => ab_texts($ad, 'headline', 'headlines'), 'descriptions' => ab_texts($ad, 'body', 'bodies'), 'businessName' => (string)($ad['bizName'] ?? ''),
        'images' => array_filter(['landscape' => $video ? [] : $one('imageUrl'), 'square' => $video ? [] : $one('squareUrl'), 'logo' => $one('logoUrl')])];
    if ($kind === 'pmax') return ['assetGroup' => $o + ['longHeadline' => (string)($ad['longHeadline'] ?? '')] + ($yt !== '' ? ['youtubeVideoId' => $yt] : [])];
    if ($video) $o += ['youtubeVideoIds' => [$yt], 'longHeadlines' => [(string)($ad['longHeadline'] ?? '')]];
    if (trim((string)$st['name']) !== '') $o['adGroupName'] = trim((string)$st['name']);
    $au = []; $a = (int)($tg['ageMin'] ?? 18); $z = (int)($tg['ageMax'] ?? 65);
    if ($a > 18 || $z < 65) { // Google يقبل فئات ثابتة: نأخذ أقرب فئة تشمل السن المطلوب
        $lo = 18; foreach ([25, 35, 45, 55, 65] as $v) if ($v <= $a) $lo = $v; $hi = null; if ($z < 65) foreach ([64, 54, 44, 34, 24] as $v) if ($v >= $z && $v > $lo) $hi = $v;
        $au['ageRanges'] = [array_filter(['min' => $lo, 'max' => $hi])];
    }
    if (in_array($tg['gender'] ?? 'all', ['male', 'female'], true)) $au['genders'] = [$tg['gender']];
    if ($in = array_values(array_filter(array_map(function ($x) { return is_array($x) && ctype_digit((string)($x['id'] ?? '')) ? (string)$x['id'] : ''; }, (array)($tg['interests'] ?? [])), 'strlen'))) $au['userInterests'] = array_slice($in, 0, 20);
    return ['demandGen' => $o + ($au ? ['audience' => $au] : [])];
}
/** النص الأساسي وبدائله بلا فراغات ولا تكرار: خمسة على الأكثر */
function ab_texts(array $ad, string $one, string $many): array
{
    return array_slice(array_values(array_unique(array_filter(array_merge([(string)($ad[$one] ?? '')], (array)($ad[$many] ?? [])), 'strlen'))), 0, 5);
}
function ab_creative(array $ad, array $C, string $goal, string $p = ''): array
{
    $o = ['name' => (string)($ad['name'] ?? ''), 'body' => (string)$ad['body']];
    if ($ad['headline'] !== '') $o['headline'] = (string)$ad['headline'];
    if (count($C['ctas']) > 1 || $C['ctas'][0] !== 'LEARN_MORE') $o['callToAction'] = (string)$ad['cta']; elseif ($ad['linkUrl'] !== '' && $p !== 'x') $o['callToAction'] = 'LEARN_MORE'; // X بلا أزرار
    if ($ad['linkUrl'] !== '') $o['linkUrl'] = (string)$ad['linkUrl'];
    if ($ad['format'] === 'image') $o['imageUrl'] = (string)$ad['imageUrl'];
    if ($ad['format'] === 'video') { if ($p === 'tiktok') $o['imageUrl'] = (string)$ad['videoUrl']; else $o['video'] = array_filter(['url' => (string)$ad['videoUrl'], 'thumbnailUrl' => (string)$ad['thumbnailUrl']]); }
    if ($ad['format'] === 'flex') { // إعلان مرن: ميتا تختار أفضل توليفة لكل شخص، وله حقوله الخاصة
        $pool = array_slice(array_values(array_filter((array)($ad['assets'] ?? []), 'strlen')), 0, 10);
        return ['name' => $o['name'], 'dynamicCreative' => array_filter([($ad['assetKind'] ?? '') === 'video' ? 'videoUrls' : 'imageUrls' => $pool,
            'titles' => ab_texts($ad, 'headline', 'headlines'), 'bodies' => ab_texts($ad, 'body', 'bodies'), 'linkUrls' => array_values(array_filter([(string)$ad['linkUrl']], 'strlen')), 'callToActionTypes' => [(string)$ad['cta']]])]
            + ($goal === 'lead_generation' && !empty($ad['leadGenFormId']) ? ['leadGenFormId' => (string)$ad['leadGenFormId']] : []);
    }
    if ($ad['format'] === 'placement') { // ملف للفيد وملف طولي للستوري والريلز في إعلان واحد
        $v = ($ad['assetKind'] ?? '') === 'video'; $k = $v ? 'videoUrl' : 'imageUrl';
        $o['placementAssets'] = [$v ? 'defaultVideoUrl' : 'defaultImageUrl' => (string)$ad[$k], 'rules' => [[$k => (string)($ad['storyUrl'] ?? ''),
            'placements' => ['publisherPlatforms' => ['facebook', 'instagram'], 'facebookPositions' => ['story', 'facebook_reels'], 'instagramPositions' => ['story', 'reels']]]]];
    }
    if ($ad['format'] === 'catalog' && !empty($ad['catFmt'])) $o['catalogFormat'] = (string)$ad['catFmt'];
    if ($ad['format'] === 'carousel') $o['carouselCards'] = array_map(function ($c) { return array_filter(['imageUrl' => $c['imageUrl'] ?? '', 'linkUrl' => $c['linkUrl'] ?? '', 'headline' => $c['headline'] ?? '', 'description' => $c['description'] ?? '']); }, $ad['cards'] ?? []);
    if ($C['multiText'] && ab_multi($ad)) {
        $hs = array_values(array_filter(array_merge([$ad['headline']], $ad['headlines'] ?? []), 'strlen')); $bs = array_values(array_filter(array_merge([$ad['body']], $ad['bodies'] ?? []), 'strlen'));
        if ($hs) $o['headlines'] = array_slice($hs, 0, 5); if ($bs) $o['bodies'] = array_slice($bs, 0, 5);
    }
    if ($goal === 'lead_generation' && !empty($ad['leadGenFormId'])) $o['leadGenFormId'] = (string)$ad['leadGenFormId'];
    if ($p === 'x') unset($o['callToAction']); // المنصة ترفضه
    if ($goal === 'page_likes') unset($o['callToAction'], $o['linkUrl']); // المنصة تثبّت زر الإعجاب بالصفحة
    return $o;
}

/** جسم الطلب لخطوة. $ids = ['campaign' => ..., 'sets' => [si => adSetId]] */
function ab_payload(array $d, array $step, array $ids, bool $validate = false): array
{
    $p = (string)$d['platform']; $C = ab_caps($p); $c = $d['campaign']; $amt = function ($v) use ($d) { return (float)ads_amount($v, (string)$d['currency']); }; $cbo = $C['cbo'] && $c['budgetLevel'] === 'campaign';
    $base = ['accountId' => (string)$d['connId'], 'adAccountId' => (string)$d['adAccountId']];
    $bid = function () use ($c, $C, $amt, $d) { $o = []; if (ab_kind($d) === 'smart') return $o; if (count($C['bid']) > 1 && ($c['bidStrategy'] ?? '') !== '' && $c['bidStrategy'] !== 'LOWEST_COST_WITHOUT_CAP') { $o['bidStrategy'] = $c['bidStrategy']; if (in_array($c['bidStrategy'], ['LOWEST_COST_WITH_BID_CAP', 'COST_CAP'], true)) $o['bidAmount'] = $amt($c['bidAmount']); if ($c['bidStrategy'] === 'LOWEST_COST_WITH_MIN_ROAS') $o['roasAverageFloor'] = (float)$c['roasFloor']; } return $o; };
    $ds = ab_date($c['startDate']); $de = ab_date($c['endDate']); // بتوقيت الشركة لا الخادم
    $dates = array_filter(['startDate' => $ds && $ds->getTimestamp() > time() ? $ds->format(DATE_ATOM) : '', 'endDate' => $de ? $de->format(DATE_ATOM) : '']);
    if ($step['k'] === 'campaign') {
        $o = $base + ['name' => (string)$c['name'], 'goal' => ab_goal((string)$c['goal'], (string)($c['event'] ?? ''), $p), 'status' => 'PAUSED'];
        if ($cbo) $o += ['budgetAmount' => $amt($c['budget']['amount']), 'budgetType' => $c['budget']['type']] + $bid();
        if (!empty($c['specialAdCategories'])) $o['specialAdCategories'] = array_values($c['specialAdCategories']);
        if ($validate) $o['validateOnly'] = true;
        return $o;
    }
    $st = $d['adSets'][$step['si']]; $kind = ab_kind($d);
    if ($kind === 'pmax' || $kind === 'demand_gen') { // طلب واحد ينشئ الحملة كلها متوقفة
        $o = $base + ['name' => (string)$c['name'], 'campaignName' => (string)$c['name'], 'campaignType' => $kind, 'status' => 'PAUSED', 'budgetAmount' => $amt($st['budget']['amount']), 'budgetType' => 'daily',
            'targeting' => array_intersect_key(ab_targeting($st['targeting'], $p), array_flip(['countries', 'regions', 'cities', 'languages']))] + $dates + $bid() + ab_google_assets($st, $kind);
        if ($validate) $o['validateOnly'] = true;
        return $o;
    }
    $own = !in_array($p, ['meta', 'google', 'reddit'], true); // هذه الثلاث تقبل اسم الحملة والمجموعة صراحة، وغيرها يشتق الأسماء من name وحده
    if ($step['k'] === 'ad') {
        $o = $base + ['adSetId' => (string)($ids['sets'][$step['si']] ?? ''), 'adStatus' => 'PAUSED', 'adName' => trim((string)($st['ads'][$step['ai']]['name'] ?? '')) ?: ($st['name'] ?: $c['name']) . ' - ' . t('إعلان %s', $step['ai'] + 1)] + ab_creative($st['ads'][$step['ai']], $C, $c['goal'], $p);
        if ($p === 'meta' && $kind !== 'smart' && !in_array($c['goal'], ['app_promotion', 'messages', 'page_likes'], true)) $o += adi_url_tags($st['ads'][$step['ai']]);
        if ($c['goal'] === 'catalog_sales') $o['promotedObject'] = ['productSetId' => (string)($c['productSetId'] ?? '')];
        if ($kind === 'smart') { $o += ['smartPlus' => true, 'status' => 'PAUSED']; unset($o['adStatus']); }
        unset($o['name']); if ($own) $o['name'] = $o['adName']; return $o;
    }
    $setName = trim((string)$st['name']) ?: ($c['name'] . ' - ' . ($step['si'] + 1));
    $o = $base + ['goal' => ab_goal((string)$c['goal'], (string)($c['event'] ?? ''), $p), 'adSetName' => $setName, 'status' => 'PAUSED', 'campaignStatus' => 'PAUSED', 'adSetStatus' => 'PAUSED', 'adStatus' => 'PAUSED', 'targeting' => ab_targeting($st['targeting'], $p)] + ab_delivery($st['targeting'], $p) + $dates;
    if (in_array($st['optimizationGoal'] ?? '', $C['opt'][$c['goal']] ?? [], true)) $o['optimizationGoal'] = (string)$st['optimizationGoal'];
    if ($c['goal'] === 'conversions' && ($c['pixelId'] ?? '') !== '') $o['promotedObject'] = array_filter(['pixelId' => (string)$c['pixelId'], 'customEventType' => (string)($c['event'] ?? '')]);
    if ($c['goal'] === 'catalog_sales') $o['promotedObject'] = array_filter(['productSetId' => (string)($c['productSetId'] ?? ''), 'pixelId' => (string)$c['pixelId'], 'customEventType' => (string)($c['event'] ?? '')]);
    if ($c['goal'] === 'app_promotion' && ($c['appId'] ?? '') !== '') $o['promotedObject'] = array_filter(['applicationId' => (string)$c['appId'], 'objectStoreUrl' => (string)($c['appUrl'] ?? '')]);
    if ($kind === 'smart') { // TikTok يدير الاستهداف والمزايدة، والميزانية للحملة
        $o['smartPlus'] = true; unset($o['optimizationGoal'], $o['campaignStatus'], $o['adSetStatus'], $o['adStatus']); $o['name'] = (string)$c['name'];
        $o['promotedObject'] = $c['goal'] === 'app_promotion' ? ['applicationId' => (string)$c['appId']] : ['pixelId' => (string)$c['pixelId'], 'customEventType' => (string)$c['event']];
    }
    if ($p === 'meta' && !in_array($c['goal'], ['app_promotion', 'messages', 'page_likes'], true)) { $tk = array_map('adi_url_tags', $C['multiAds'] === 'creatives' && ab_batch($st, (string)$c['goal']) ? array_values($st['ads']) : [$st['ads'][0] ?? []]); if ($tk && !in_array([], $tk, true)) $o += $tk[0]; } // الوسم للطلب كله
    if ($p === 'meta' && trim((string)($c['beneficiary'] ?? '')) !== '' && ab_eu($st['targeting'])) $o += ['dsaBeneficiary' => trim((string)$c['beneficiary']), 'dsaPayor' => trim((string)$c['beneficiary'])];
    if (!empty($ids['campaign']) && !$validate) $o['existingCampaignId'] = (string)$ids['campaign'];
    else $o['campaignName'] = $C['campaignsEndpoint'] || $p === 'google' ? (string)$c['name'] : (count($d['adSets']) > 1 ? $c['name'] . ' - ' . $setName : (string)$c['name']);
    if ($own && !isset($o['name'])) $o['name'] = $o['campaignName'] ?? $setName;
    // Google: الميزانية للحملة كلها، تُرسل مع أول مجموعة وترثها البقية
    if ($p === 'google' && !empty($o['existingCampaignId'])) unset($o['campaignStatus'], $o['startDate'], $o['endDate']);
    elseif ($p === 'google') $o += ['budgetAmount' => array_sum(array_map(function ($x) use ($amt) { return $amt($x['budget']['amount']); }, $d['adSets'])), 'budgetType' => 'daily'] + $bid();
    elseif (!$cbo) $o += ['budgetAmount' => $amt($st['budget']['amount']), 'budgetType' => $st['budget']['type']] + $bid();
    elseif (empty($ids['campaign']) || $validate) { $o += ['budgetAmount' => $amt($c['budget']['amount']), 'budgetType' => $c['budget']['type'], 'budgetLevel' => 'campaign'] + $bid(); }
    if (!empty($c['specialAdCategories']) && empty($o['existingCampaignId'])) $o['specialAdCategories'] = array_values($c['specialAdCategories']);
    if ($C['multiAds'] === 'creatives' && ab_batch($st, (string)$c['goal'])) {
        $o['creatives'] = array_map(function ($ad, $k) use ($C, $c, $p, $setName) { $x = ab_creative($ad, $C, $c['goal'], $p); if (trim($x['name']) === '') $x['name'] = $setName . ' - ' . t('إعلان %s', $k + 1); return $x; }, array_values($st['ads']), array_keys(array_values($st['ads'])));
        // رقم النموذج حقل للطلب كله لا لكل إعلان
        if ($c['goal'] !== 'messages') { $fm = (string)($o['creatives'][0]['leadGenFormId'] ?? ''); foreach ($o['creatives'] as $k => $x) unset($o['creatives'][$k]['leadGenFormId']); if ($fm !== '') $o['leadGenFormId'] = $fm; }
    } else {
        $first = ab_creative($st['ads'][0], $C, $c['goal'], $p); $o['adName'] = trim($first['name']) ?: $setName . ' - ' . t('إعلان %s', 1); unset($first['name']); $o += $first;
    }
    if ($c['goal'] === 'messages') { // مسار مستقل /v1/ads/messaging: بلا هدف ولا زر ولا رابط، والحملة القائمة ترفض حالة الحملة وفئاتها
        unset($o['goal']); $o += ['name' => $setName] + ab_chat_fields($c); if (!empty($o['existingCampaignId'])) unset($o['campaignStatus'], $o['specialAdCategories']);
        $hi = trim((string)($c['greet'] ?? '')); $pf = trim((string)($c['prefill'] ?? ''));
        $o['creatives'] = array_map(function ($x) use ($hi, $pf) {
            $x = array_intersect_key($x, array_flip(['headline', 'body', 'imageUrl', 'video', 'carouselCards'])); if (isset($x['carouselCards'])) $x['carouselCards'] = array_map(function ($k) { unset($k['linkUrl']); return $k; }, $x['carouselCards']);
            if ($hi !== '' && $pf !== '') $x['welcomeMessage'] = ['text' => $hi, 'prefillText' => $pf]; return $x;
        }, $o['creatives']);
    }
    if ($validate) $o['validateOnly'] = true;
    return $o;
}

/** يدوّر على id في رد زيرنيو بأي شكل */
function ab_find_id(array $r, array $keys): ?string
{
    foreach ($keys as $k) if (isset($r[$k]) && is_scalar($r[$k]) && (string)$r[$k] !== '') return (string)$r[$k];
    foreach ($r as $v) if (is_array($v)) { $x = ab_find_id($v, $keys); if ($x !== null) return $x; }
    return null;
}

/** المنصة نفّذت الطلب بس مارجّعتش الرقم: لازم مراجعة يدوية قبل أي إعادة (عشان مانعملش نسخة مكررة) */
class AbCreatedNoId extends RuntimeException {}

/** تنفيذ خطوة واحدة. بيرجع [ok, رسالة, ids محدّثة] */
/** إعلانات المحادثات لها مسار إنشاء خاص */
/** جماهير الحساب بمعرّف المنصة نفسه (ما يقبله الاستهداف)، مع المعرّف الداخلي القديم في zid. الاستهداف المحفوظ ليس جمهورًا مخصصًا */
function ab_audiences(Zernio $z, array $d): array
{
    $o = [];
    foreach (ads_audiences($z, (string)$d['connId'], (string)$d['adAccountId']) as $a) { $pid = (string)($a['platformAudienceId'] ?? ''); if ($pid === '' || ($a['type'] ?? '') === 'saved_targeting') continue; $o[] = ['id' => $pid, 'zid' => (string)($a['id'] ?? ''), 'name' => (string)($a['name'] ?? $pid), 'type' => (string)($a['type'] ?? '')]; }
    return $o;
}
/** حملات حُفظت بمعرّف داخلي: نستبدله بمعرّف المنصة قبل الإرسال، ونوقف الإطلاق إن لم نجده بدل الإعلان لجمهور آخر */
function ab_fix_audiences(Zernio $z, array $d): array
{
    $old = function ($id) { return (bool)preg_match('/^[a-f0-9]{24}$/', (string)$id); }; $map = null;
    $fix = function ($id) use ($z, $d, $old, &$map) { if (!$old($id)) return (string)$id; if ($map === null) $map = array_column(ab_audiences($z, $d), 'id', 'zid'); if (!isset($map[$id])) throw new RuntimeException(t('جمهور مخصص مختار في الحملة لم يعد متاحًا. اختر جمهورًا آخر من خطوة المجموعة.')); return (string)$map[$id]; };
    foreach ($d['adSets'] as $i => $st) {
        if (!empty($st['targeting']['audienceId'])) $d['adSets'][$i]['targeting']['audienceId'] = $fix($st['targeting']['audienceId']);
        foreach ((array)($st['targeting']['audienceExclude'] ?? []) as $k => $x) if (is_array($x)) $d['adSets'][$i]['targeting']['audienceExclude'][$k]['id'] = $fix($x['id'] ?? ''); else $d['adSets'][$i]['targeting']['audienceExclude'][$k] = $fix($x);
    }
    return $d;
}
function ab_create_path(array $d): string { return ($d['campaign']['goal'] ?? '') === 'messages' ? '/v1/ads/messaging' : '/v1/ads/create'; }
function ab_run_step(Zernio $z, array $d, array $step, array $ids, string $nonce = '', ?array $body = null): array
{
    $body = $body ?? ab_payload($d, $step, $ids);
    Zernio::$idem = $nonce === '' ? '' : 'ab-' . sha1($nonce . json_encode($body)); // إعادة الطلب نفسه بعد انقطاع ترجع النتيجة الأولى ولا تنشئ نسخة ثانية
    if ($step['k'] === 'campaign') {
        $r = $z->request('POST', '/v1/ads/campaigns', [], $body);
        $cid = ab_find_id($r, ['platformCampaignId', 'campaignId']) ?? ab_find_id($r['campaign'] ?? [], ['id', '_id']);
        if (!$cid) throw new AbCreatedNoId(t('الحملة اتعملت بس ما رجعش رقمها. افتح صفحة الحملات قبل ما تكمل.'));
        $ids['campaign'] = $cid; return [true, '', $ids, $r];
    }
    $r = $z->request('POST', ab_create_path($d), [], $body);
    if ($step['k'] === 'set') {
        $sid = ab_find_id($r, ['platformAdSetId', 'adSetId']) ?? ab_find_id($r['adSet'] ?? [], ['id', '_id']) ?? (ab_kind($d) === 'pmax' ? ab_find_id($r, ['platformCampaignId', 'campaignId']) : null); // Performance Max بلا مجموعات إعلانية
        if (!$sid) throw new AbCreatedNoId(t('مجموعة الإعلانات اتعملت بس ما رجعش رقمها. افتح صفحة الحملات قبل ما تكمل.'));
        $ids['sets'][$step['si']] = $sid;
        if (empty($ids['campaign'])) { $cid = ab_find_id($r, ['platformCampaignId', 'campaignId']); if ($cid && (ab_caps((string)$d['platform'])['campaignsEndpoint'] || $d['platform'] === 'google')) $ids['campaign'] = $cid; }
    }
    $warn = ab_find_id($r, ['warning', 'activation_failed']);
    return [true, (string)$warn, $ids, $r];
}

/** استخراج JSON من رد الذكاء الاصطناعي: بيشيل ```، وبيقفل الأقواس لو الرد اتقطع */
function ab_json(string $txt): ?array
{
    $txt = trim(preg_replace('/^```(?:json)?|```$/m', '', $txt));
    $i = strpos($txt, '{'); if ($i === false) return null; $txt = substr($txt, $i);
    $j = json_decode($txt, true); if (is_array($j)) return $j;
    $k = strrpos($txt, '}'); if ($k !== false) { $j = json_decode(substr($txt, 0, $k + 1), true); if (is_array($j)) return $j; }
    // رد مقطوع: نقفل النص والأقواس المفتوحة
    $stack = []; $inStr = false; $esc = false; $lastSafe = 0;
    for ($p = 0, $n = strlen($txt); $p < $n; $p++) { $c = $txt[$p];
        if ($inStr) { if ($esc) $esc = false; elseif ($c === '\\') $esc = true; elseif ($c === '"') $inStr = false; continue; }
        if ($c === '"') $inStr = true; elseif ($c === '{' || $c === '[') $stack[] = $c; elseif ($c === '}' || $c === ']') { array_pop($stack); $lastSafe = $p + 1; } elseif ($c === ',') $lastSafe = $p; }
    $cut = rtrim(substr($txt, 0, $lastSafe), " ,\n\r\t");
    $stack = []; $inStr = false; $esc = false;
    for ($p = 0, $n = strlen($cut); $p < $n; $p++) { $c = $cut[$p];
        if ($inStr) { if ($esc) $esc = false; elseif ($c === '\\') $esc = true; elseif ($c === '"') $inStr = false; continue; }
        if ($c === '"') $inStr = true; elseif ($c === '{' || $c === '[') $stack[] = $c; elseif ($c === '}' || $c === ']') array_pop($stack); }
    while ($stack) $cut .= array_pop($stack) === '{' ? '}' : ']';
    $j = json_decode($cut, true); return is_array($j) ? $j : null;
}

/** منشئ الحملات بطريقتين في مكان واحد (اتلغت «الحملة السريعة» كصفحة منفصلة): حملة كاملة، أو ترويج منشور / إعلان واحد */
function ab_mode_switch(string $cur): void
{
    echo '<nav class="ui-tabs" aria-label="' . e(t('نوع الحملة')) . '">';
    foreach (['ad_builder' => [t('حملة كاملة'), ['new' => 1]], 'ad_create' => [t('ترويج منشور أو إعلان واحد'), ['edit' => 1]]] as $k => [$l, $q])
        echo '<a href="' . e(url($k, $q)) . '"' . ($k === $cur ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    echo '</nav>';
}

/** بث حي لما يكتبه النموذج أثناء بناء الحملة: يرسل كل 0.6 ثانية ما اكتمل من الرد فعلًا، والسطر الذي يُكتب الآن */
class AbLive
{
    private $buf = ''; private $at = 0.0; private $plan; public $base = []; public $half = null;
    public function __construct(bool $plan) { $this->plan = $plan; }
    public function start(): void
    {
        ignore_user_abort(true); // إغلاق النافذة لا يترك الحملة مقفولة ولا يضيع تسجيل الاستهلاك
        header('Content-Type: text/event-stream; charset=utf-8'); header('Cache-Control: no-cache, no-transform'); header('X-Accel-Buffering: no');
        @ini_set('zlib.output_compression', '0'); while (ob_get_level() > 0) @ob_end_flush(); ob_implicit_flush(true);
    }
    public function send(array $d): void { echo 'data: ' . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n:" . str_repeat(' ', 8200) . "\n\n"; @flush(); }
    public function text(): string { return $this->buf; }
    public function reset(): void { $this->buf = ''; $this->at = 0.0; }
    public function add(string $d): void
    {
        if ($this->buf === '') $this->send(['s' => 'write']);
        $this->buf .= $d; if (microtime(true) - $this->at < 0.6) return; $this->at = microtime(true);
        $j = ab_json($this->buf) ?: []; $k = $this->plan ? 'adSets' : 'ads';
        if ($this->base) { $j[$k] = array_merge($this->base[$k] ?? [], array_values((array)($j[$k] ?? [])) ?: array_filter([$this->half])); $j += $this->base; } // ما كتبه النموذج السابق يبقى ظاهرًا
        $o = ['p' => $j ?: (object)[]];
        if ($this->plan && !empty($j['adSets']) && is_array($j['adSets'])) { foreach ($j['adSets'] as &$x) if (is_array($x) && !empty($x['targeting']) && is_array($x['targeting'])) $x['targeting'] = ab_normalize_targeting($x['targeting']); unset($x); $o['p'] = $j; }
        // النص المفتوح في آخر الرد: يُكتب الآن
        if (preg_match('/"([A-Za-z]+)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)$/su', $this->buf, $m)) { $t = json_decode('"' . preg_replace('/\\\\(u[0-9a-fA-F]{0,3})?$/', '', $m[2]) . '"'); $o['now'] = [$m[1], mb_substr(is_string($t) ? $t : '', -220)]; }
        $this->send($o);
    }
}
/**
 * يبني الخطة أو الإعلانات على أكثر من نموذج إن لزم: من توقف في منتصف الرد يبقى ما كتبه،
 * ويستلم نموذج آخر ما اكتمل والعنصر الذي توقف فيه، فيكتب الباقي وحده.
 */
function ab_live_build(AbLive $live, array $msgs, int $max, bool $plan, int $want): array
{
    $k = $plan ? 'adSets' : 'ads'; $have = []; $rest = []; $half = null; $last = null; $idle = 0; $keep = $GLOBALS['ai_skip'] ?? null;
    try { for ($try = 0; $try < 5; $try++) {
        $m = $msgs;
        if ($try) {
            if (!empty($GLOBALS['ai_deadline']) && $GLOBALS['ai_deadline'] - microtime(true) < 25) break;
            $live->send(['s' => 'resume', 'n' => count($have)]); $n = $want - count($have);
            if ($have || $half || $rest) $m[count($m) - 1]['content'] .= "\n\nبدأ نموذج آخر هذا العمل ثم توقف. أكمل من حيث توقف ولا تُعد ما اكتمل ولا تكرر فكرته أو جمهوره.\nما اكتمل: " . json_encode($rest + [$k => $have], JSON_UNESCAPED_UNICODE)
                . ($half ? "\nالعنصر الذي توقف في منتصفه (ابدأ به، واحتفظ بما كُتب فيه وأكمل حقوله الناقصة): " . json_encode($half, JSON_UNESCAPED_UNICODE) : '')
                . "\nأعد JSON بالشكل المطلوب نفسه، وفيه \"" . $k . "\" يحتوي على " . $n . ' فقط من العناصر الباقية' . (isset($rest['campaign']) ? '، دون الحقل campaign' : '') . '.';
        }
        $live->reset(); $live->base = $have || $rest ? $rest + [$k => $have] : []; $live->half = $half; $GLOBALS['ai_live_model'] = ''; $cut = false;
        try { $txt = (string)ai_chat($m, $max, 'ads_builder', function ($x) use ($live) { $live->add((string)$x); })['text']; }
        catch (AiException $e) { $last = $e; $cut = true; $txt = $live->text(); if ($txt === '') { if (!$have && !$rest) throw $e; break; } }
        $i = strpos($txt, '{'); $q = strrpos($txt, '}'); $whole = !$cut && $i !== false && $q !== false && is_array(json_decode(substr($txt, $i, $q - $i + 1), true));
        $j = ab_json($txt) ?: []; $got = array_values(array_filter((array)($j[$k] ?? []), 'is_array')); $new = count($got);
        if (!$whole && $got) { $half = array_pop($got); if (count($half) < 2) $half = null; } elseif ($whole) $half = null; // آخر عنصر في رد مقطوع غير مكتمل
        if (!isset($rest['campaign']) && !empty($j['campaign']) && is_array($j['campaign']) && ($whole || $new)) $rest['campaign'] = $j['campaign'];
        if (!empty($j['tips']) && is_array($j['tips'])) $rest['tips'] = $j['tips'];
        $names = array_map(function ($x) { return mb_strtolower(trim((string)($x['headline'] ?? $x['name'] ?? ''))); }, $have); $b4 = count($have);
        foreach ($got as $g) { $nm = mb_strtolower(trim((string)($g['headline'] ?? $g['name'] ?? ''))); if ($nm === '' || !in_array($nm, $names, true)) { $have[] = $g; $names[] = $nm; } }
        if (count($have) >= $want) break;
        if (($ml = (string)$GLOBALS['ai_live_model']) !== '') $GLOBALS['ai_skip'] = array_values(array_unique(array_merge((array)($GLOBALS['ai_skip'] ?? []), [$ml])));
        if (count($have) === $b4 && ++$idle > 1) break; // نموذجان لم يضيفا شيئًا
    } } finally { $GLOBALS['ai_skip'] = $keep; }
    if (!$have && $half && ($plan ? !empty($half['targeting']) : !empty($half['body']))) $have[] = $half;
    if (!$have) throw $last ?: new RuntimeException(t('الرد مكانش بالشكل المتوقع، جرّب تاني.'));
    return $rest + [$k => array_slice($have, 0, $want)];
}
