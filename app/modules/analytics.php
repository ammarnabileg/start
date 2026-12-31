<?php
/**
 * التحليلات: أداء المنشورات والمتابعين وأفضل وقت للنشر، وتحليلات صندوق الرسائل.
 * كل الدوال قراءة بس (GET).
 */

/** فترات التاريخ المتاحة بالأيام */
function an_ranges(): array
{
    return [7, 30, 90];
}

function an_range_days($v): int
{
    $v = (int)$v;
    return in_array($v, an_ranges(), true) ? $v : 30;
}

/** [fromDate, toDate] بصيغة Y-m-d */
function an_dates(int $days): array
{
    // عدد الأيام شامل اليوم، وبتوقيت الشركة لا بتوقيت الخادم
    $to = an_today();
    return [gmdate('Y-m-d', strtotime($to) - ($days - 1) * 86400), $to];
}

/** تاريخ اليوم بتوقيت الشركة */
function an_today(): string
{
    return (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
}

/**
 * ينفذ نداء ويرجع [data, error]. الخطأ رسالة لطيفة بدل ما الصفحة تقع.
 */
function an_try(callable $fn): array
{
    try {
        return [$fn(), null];
    } catch (ZernioException $ex) {
        $msg = $ex->getMessage();
        $st = (int)($ex->status ?? 0);
        if ($st === 402 || $st === 403 || stripos($msg, 'add-on') !== false || stripos($msg, 'addon') !== false || stripos($msg, 'upgrade') !== false || stripos($msg, 'plan') !== false) {
            return [null, t('الجزء ده محتاج إضافة التحليلات (Analytics add-on) في الاشتراك. صاحب الشركة يقدر يفعّلها من حساب التكامل.')];
        }
        if ($st === 400 || $st === 404 || $st === 422) {
            return [null, t('البيانات دي مش متاحة للحساب ده دلوقتي.')];
        }
        error_log('analytics ' . $st . ': ' . mb_substr($msg, 0, 300)); // نص المزوّد للسجل، لا للمستخدم
        return [null, $st === 429 ? t('عدد الطلبات كبير الآن. انتظر دقيقة ثم أعد المحاولة.') : t('تعذّر جلب هذا الجزء من خدمة النشر. حدّث الصفحة بعد قليل.')];
    } catch (Throwable $t) {
        return [null, t('حصلت مشكلة وإحنا بنجيب البيانات. جرب تاني بعد شوية.')];
    }
}

/**
 * نداء قراءة يعيد رد كل اتصال على حدة، ليُجمع كل نوع بيانات بالطريقة الصحيحة له.
 * الطلب الخاص بحساب يذهب إلى اتصاله فقط. اتصال فشل بينما نجح غيره: partial = true.
 */
function an_fan(Zernio $z, string $path, array $q): array
{
    if ((defined('DEMO_MODE') && DEMO_MODE) || !($z instanceof ZernioMulti) || !$z->isMulti()) return [$z->request('GET', $path, $q)];
    $ids = $z->connectionIds();
    $acc = (string)($q['accountId'] ?? $q['accountIds'] ?? '');
    if ($acc !== '' && strpos($acc, ',') === false && ($cid = $z->connectionOf($acc)) !== null) $ids = [$cid];
    $out = []; $error = null;
    foreach ($ids as $id) {
        $qq = $q;
        if (empty($qq['profileId'])) $qq['profileId'] = $z->profileOf($id);
        try { $out[] = $z->client($id)->request('GET', $path, $qq); }
        catch (ZernioException $e) { $error = $error ?: $e; $z->partial = true; }
    }
    if (!$out) throw $error ?: new ZernioException(t('غير معروف'));
    return $out;
}

/** جلب متوازٍ إلى الكاش بنفس توجيه an_fan: زمن الصفحة = أبطأ طلب لا مجموع الطلبات. $reqs = [[path, query], ...] */
function an_prefetch(Zernio $z, array $reqs): void
{
    try { Zernio::prefetchMany(an_route($z, $reqs)); } catch (Throwable $e) {} // تسريع فقط: الطلبات العادية تتولى الخطأ
}
/** كل أرقام هذا الجزء محفوظة عندنا، فلا انتظار؟ */
function an_saved(Zernio $z, array $reqs): bool
{
    if (defined('DEMO_MODE') && DEMO_MODE) return true;
    try { foreach (an_route($z, $reqs) as [$c, $l]) if (!$c->hasSaved($l)) return false; return true; } catch (Throwable $e) { return true; }
}
/** [[اتصال، قراءاته], ...] */
function an_route(Zernio $z, array $reqs): array
{
        if (!($z instanceof ZernioMulti)) return [[$z, $reqs]];
        $by = [];
        foreach ($reqs as [$path, $q]) {
            $acc = (string)($q['accountId'] ?? $q['accountIds'] ?? ''); $ids = $z->connectionIds();
            if ($acc !== '' && strpos($acc, ',') === false && ($cid = $z->connectionOf($acc)) !== null) $ids = [$cid];
            foreach ($ids as $id) { $qq = $q; if (empty($qq['profileId'])) $qq['profileId'] = $z->profileOf($id); $by[$id][] = [$path, $qq]; }
        }
        return array_map(function ($id) use ($z, $by) { return [$z->client((int)$id), $by[$id]]; }, array_keys($by));
}

/** معدل تفاعل منشور = التفاعل ÷ مرات الظهور. null لو لا توجد أرقام بعد (وليس صفرًا) */
function an_post_rate(array $an): ?float
{
    $imp = (float)($an['impressions'] ?? 0);
    if ($imp > 0) return an_engagement($an) / $imp * 100;
    return isset($an['engagementRate']) && (float)$an['engagementRate'] > 0 ? (float)$an['engagementRate'] : null;
}

/** رابط خارجي آمن للعرض (http/https فقط)، وإلا نص فارغ */
function an_safe_url($u): string
{
    $u = trim((string)$u);
    return preg_match('~^https?://~i', $u) ? $u : '';
}

function an_posts(Zernio $z, array $q): array
{
    $rs = an_fan($z, '/v1/analytics', $q);
    $out = $rs[0];
    if (count($rs) < 2) return $out;
    // أكثر من اتصال: نجمع ثم نعيد الترتيب والحد، وإلا ظهرت قائمتان ملصوقتان
    $posts = []; $total = 0; $pages = 1;
    foreach ($rs as $x) { $posts = array_merge($posts, (array)($x['posts'] ?? [])); $total += (int)($x['pagination']['total'] ?? count((array)($x['posts'] ?? []))); $pages = max($pages, (int)($x['pagination']['pages'] ?? 1)); }
    $by = (string)($q['sortBy'] ?? 'date'); $dir = ($q['order'] ?? 'desc') === 'asc' ? 1 : -1;
    $key = function ($p) use ($by) { $an = (array)($p['analytics'] ?? []); return $by === 'engagement' ? an_engagement($an) : ($by === 'date' ? (int)strtotime((string)($p['publishedAt'] ?? '')) : (float)($an[$by] ?? 0)); };
    usort($posts, function ($a, $b) use ($key, $dir) { return ($key($a) <=> $key($b)) * $dir; });
    // الحد يُطبّق على القوائم القصيرة (الأفضل/الأضعف) فقط؛ القوائم المقسّمة صفحات تحتاج كل ما وصل
    if (!empty($q['limit']) && (int)$q['limit'] < 50) $posts = array_slice($posts, 0, (int)$q['limit']);
    $out['posts'] = $posts;
    $out['pagination'] = ['total' => $total, 'pages' => $pages] + (array)($out['pagination'] ?? []);
    return $out;
}

function an_daily_metrics(Zernio $z, array $q): array
{
    return an_daily_full($z, $q)['dailyData'] ?? [];
}

function an_follower_stats(Zernio $z, array $q): array
{
    $rs = an_fan($z, '/v1/accounts/follower-stats', $q);
    $out = $rs[0];
    foreach (array_slice($rs, 1) as $x) { // stats مفهرسة برقم الحساب: بدون هذا كانت منحنيات الاتصال الثاني تضيع
        $out['accounts'] = array_merge((array)($out['accounts'] ?? []), (array)($x['accounts'] ?? []));
        $out['stats'] = (array)($out['stats'] ?? []) + (array)($x['stats'] ?? []);
    }
    return $out;
}

/**
 * #26: بنقارن متوسط التفاعل للمنشورات اللي فيها صفة معينة باللي مافيهاش (صورة، طول، هاشتاجات، سؤال، لينك، توقيت).
 * بنطلّع بس الفروق الكبيرة (30% أو أكتر) اللي ليها 3 منشورات على الأقل في كل ناحية. حسابات بس من غير AI.
 */
function an_post_insights(array $posts): array
{
    $tz = new DateTimeZone(site_timezone());
    $rows = [];
    foreach ($posts as $p) {
        $an = (array)($p['analytics'] ?? []);
        $er = an_post_rate($an); // نفس تعريف معدل التفاعل في باقي الصفحة
        if ($er === null) continue;
        $txt = (string)($p['content'] ?? '');
        $h = null; if (!empty($p['publishedAt'])) { try { $h = (int)(new DateTime((string)$p['publishedAt']))->setTimezone($tz)->format('G'); } catch (Exception $e) {} }
        $rows[] = ['er' => $er, 'f' => [
            'media' => !empty($p['thumbnailUrl']) || !empty($p['mediaItems']) || !empty($p['mediaType']),
            'short' => mb_strlen($txt) > 0 && mb_strlen($txt) < 100,
            'long' => mb_strlen($txt) > 500,
            'tags' => preg_match_all('/#\S+/u', $txt) >= 3,
            'ask' => (bool)preg_match('/[?؟]/u', $txt),
            'link' => (bool)preg_match('~https?://|www\.~i', $txt),
            'emoji' => (bool)preg_match('/^[\p{So}\x{1F300}-\x{1FAFF}]/u', trim($txt)),
            'evening' => $h !== null && $h >= 18 && $h <= 23,
            'morning' => $h !== null && $h >= 6 && $h <= 11,
        ]];
    }
    if (count($rows) < 6) return [];
    $label = ['media' => [t('المنشورات اللي فيها صورة أو فيديو بتجيب تفاعل %s مرة أكتر من اللي من غيرها.'), t('المنشورات اللي فيها صورة بتجيب تفاعل أقل %s مرة؛ جرّب منشورات نص.')],
        'short' => [t('المنشورات القصيرة (أقل من 100 حرف) تفاعلها أعلى %s مرة.'), t('المنشورات القصيرة تفاعلها أقل %s مرة؛ جمهورك بيحب التفاصيل.')],
        'long' => [t('المنشورات الطويلة (أكثر من 500 حرف) تفاعلها أعلى %s مرة.'), t('المنشورات الطويلة تفاعلها أقل %s مرة؛ اختصر.')],
        'tags' => [t('3 هاشتاجات أو أكتر بتزوّد التفاعل %s مرة.'), t('الهاشتاجات الكتير بتقلل التفاعل %s مرة؛ قللها.')],
        'ask' => [t('المنشورات اللي فيها سؤال بتجيب تفاعل %s مرة أكتر. اسأل جمهورك.'), t('المنشورات اللي فيها سؤال تفاعلها أقل %s مرة.')],
        'link' => [t('المنشورات اللي فيها لينك تفاعلها %s مرة أعلى.'), t('المنشورات اللي فيها لينك تفاعلها أقل %s مرة؛ حط اللينك في أول كومنت.')],
        'emoji' => [t('البداية بإيموجي بتزوّد التفاعل %s مرة.'), t('البداية بإيموجي بتقلل التفاعل %s مرة.')],
        'evening' => [t('النشر بالليل (6 لـ 11 م) بيجيب تفاعل %s مرة أكتر.'), t('النشر بالليل تفاعله أقل %s مرة.')],
        'morning' => [t('النشر الصبح (6 لـ 11 ص) بيجيب تفاعل %s مرة أكتر.'), t('النشر الصبح تفاعله أقل %s مرة.')]];
    $out = [];
    foreach (array_keys($label) as $k) {
        $y = []; $n = [];
        foreach ($rows as $r) { if ($r['f'][$k]) $y[] = $r['er']; else $n[] = $r['er']; }
        if (count($y) < 3 || count($n) < 3) continue;
        $ay = array_sum($y) / count($y); $anv = array_sum($n) / count($n);
        if ($ay <= 0 || $anv <= 0) continue;
        $ratio = $ay / $anv;
        if ($ratio >= 1.3) $out[] = ['k' => $k, 'up' => true, 'w' => $ratio, 'text' => sprintf($label[$k][0], number_format($ratio, 1)), 'n' => count($rows)];
        elseif ($ratio <= 0.77) $out[] = ['k' => $k, 'up' => false, 'w' => 1 / $ratio, 'text' => sprintf($label[$k][1], number_format(1 / $ratio, 1)), 'n' => count($rows)];
    }
    usort($out, function ($a, $b) { return $b['w'] <=> $a['w']; });
    return array_slice($out, 0, 5);
}

/** #48 الحملات = التاجات: تقرير واحد لكل حملة من منشورات الفترة */
function an_campaign_stats(array $posts): array
{
    $tm = an_tags_map(array_map(function ($p) { return (string)($p['_id'] ?? ''); }, $posts)); if (!$tm) return [];
    $out = [];
    foreach ($posts as $p) {
        foreach ($tm[(string)($p['_id'] ?? '')] ?? [] as $tg) {
            $an = (array)($p['analytics'] ?? []); $o = $out[$tg] ?? ['tag' => $tg, 'n' => 0, 'imp' => 0, 'eng' => 0, 'clicks' => 0];
            $o['n']++; $o['imp'] += (float)($an['impressions'] ?? 0); $o['eng'] += an_engagement($an); $o['clicks'] += (float)($an['clicks'] ?? 0);
            $out[$tg] = $o;
        }
    }
    foreach ($out as &$o) $o['er'] = $o['imp'] > 0 ? $o['eng'] / $o['imp'] * 100 : 0; unset($o);
    usort($out, function ($a, $b) { return $b['imp'] <=> $a['imp']; });
    return array_values($out);
}
/** #31 الهاشتاجات: متوسط التفاعل لكل هاشتاج اتستخدم في منشورين أو أكتر */
function an_hashtag_stats(array $posts): array
{
    $by = []; $all = [];
    foreach ($posts as $p) {
        $er = an_post_rate((array)($p['analytics'] ?? []));
        if ($er === null) continue; $all[] = $er;
        foreach (an_hashtags((string)($p['content'] ?? '')) as $tg) $by['#' . $tg][] = $er; // يفهم صيغة لينكدإن أيضًا
    }
    if (!$all) return [];
    $avg = array_sum($all) / count($all); $out = [];
    foreach ($by as $tg => $l) if (count($l) >= 2) $out[] = ['tag' => $tg, 'n' => count($l), 'er' => array_sum($l) / count($l), 'avg' => $avg];
    usort($out, function ($a, $b) { return $b['er'] <=> $a['er']; });
    return $out;
}
/** #27 نتايج تجارب A/B: بنقارن تفاعل النسختين (من نفس بيانات التحليلات) */
function an_ab_results(array $posts): array
{
    $by = []; foreach ($posts as $p) if (!empty($p['_id'])) $by[(string)$p['_id']] = $p;
    try { $st = db()->prepare('SELECT * FROM post_ab WHERE workspace_id = ? ORDER BY id DESC LIMIT 10'); $st->execute([(int)ws('id')]); $rows = $st->fetchAll(); } catch (Throwable $e) { return []; }
    $lim = function_exists('acc_allowed') && acc_allowed() !== null; // المقيّد لا يرى نص منشور ليس في حساباته
    if ($lim) $rows = array_filter($rows, function ($r) use ($by) { return isset($by[(string)$r['a_id']]) || isset($by[(string)$r['b_id']]); });
    $out = [];
    $pick = function ($id, $txt) use ($by, $lim) {
        if ($lim) $txt = t('منشور خارج حساباتك');
        $p = $by[$id] ?? null; if (!$p) return ['text' => $txt, 'er' => 0, 'imp' => 0, 'none' => true];
        $an = (array)($p['analytics'] ?? []); $imp = (float)($an['impressions'] ?? 0);
        return ['text' => (string)($p['content'] ?? $txt), 'imp' => $imp, 'er' => (float)(an_post_rate($an) ?? 0)];
    };
    foreach ($rows as $r) {
        $a = $pick((string)$r['a_id'], (string)$r['a_text']); $b = $pick((string)$r['b_id'], (string)$r['b_text']);
        // لا نعلن فائزًا من عيّنة صغيرة أو فرق لا يُذكر (أقل من 10%)
        $few = !empty($a['none']) || !empty($b['none']) || min($a['imp'], $b['imp']) < 100;
        $win = !$few && abs($a['er'] - $b['er']) > 0.1 * max($a['er'], $b['er']) ? ($a['er'] > $b['er'] ? 'a' : 'b') : '';
        $out[] = ['few' => $few, 'a' => empty($a['none']) ? $a : null, 'b' => empty($b['none']) ? $b : null, 'at' => $a['text'], 'bt' => $b['text'], 'win' => $win];
    }
    return $out;
}

function an_best_time(Zernio $z, array $q): array
{
    // الشركة ذات الاتصالين يصلها لكل ساعة صفّان: متوسط واحد موزون بعدد المنشورات، لا الأخير وحده
    $by = [];
    foreach (an_fan($z, '/v1/analytics/best-time', $q) as $r) foreach ((array)($r['slots'] ?? []) as $s) {
        $k = (int)($s['day_of_week'] ?? 0) . '-' . (int)($s['hour'] ?? 0); $n = max(1, (int)($s['post_count'] ?? 0));
        if (!isset($by[$k])) { $by[$k] = $s; continue; }
        $m = max(1, (int)($by[$k]['post_count'] ?? 0));
        $by[$k]['avg_engagement'] = ((float)($by[$k]['avg_engagement'] ?? 0) * $m + (float)($s['avg_engagement'] ?? 0) * $n) / ($m + $n); $by[$k]['post_count'] = (int)($by[$k]['post_count'] ?? 0) + (int)($s['post_count'] ?? 0);
    }
    return array_values($by);
}

function an_inbox(Zernio $z, string $what, array $q): array
{
    $allowed = ['volume', 'heatmap', 'source-breakdown', 'response-time', 'top-accounts'];
    if (!in_array($what, $allowed, true)) {
        throw new ZernioException('bad endpoint');
    }
    $rs = an_fan($z, '/v1/analytics/inbox/' . $what, $q);
    $out = $rs[0];
    if (count($rs) < 2) return $out;
    // أكثر من اتصال: القوائم تُضم، والسلسلة اليومية تُجمع باليوم، والملخص يُجمع (كان ملخص الاتصال الأول وحده هو الذي يظهر)
    foreach (array_slice($rs, 1) as $x) foreach ($x as $k => $v) {
        if ($k === 'summary' || !is_array($v) || ($v !== [] && array_keys($v) !== range(0, count($v) - 1))) continue;
        $out[$k] = array_merge((array)($out[$k] ?? []), $v);
    }
    if (!empty($out['timeseries'])) {
        $by = [];
        foreach ($out['timeseries'] as $row) { $d = (string)($row['date'] ?? ''); if (!isset($by[$d])) { $by[$d] = $row; continue; } foreach ($row as $k => $v) if ($k !== 'date' && is_numeric($v)) $by[$d][$k] = ($by[$d][$k] ?? 0) + $v; }
        ksort($by); $out['timeseries'] = array_values($by);
    }
    $sum = []; $n = 0;
    foreach ($rs as $x) {
        $s = (array)($x['summary'] ?? []);
        if ($what === 'response-time') { $w = (int)($s['sampleSize'] ?? 0); if ($w <= 0) continue; $n += $w; foreach ($s as $k => $v) if ($k !== 'sampleSize' && is_numeric($v)) $sum[$k] = ($sum[$k] ?? 0) + $v * $w; }
        else foreach ($s as $k => $v) if (is_numeric($v)) $sum[$k] = ($sum[$k] ?? 0) + $v;
    }
    if ($what === 'response-time') { foreach ($sum as $k => $v) $sum[$k] = $v / max(1, $n); $sum['sampleSize'] = $n; }
    if ($sum) $out['summary'] = $sum + (array)($out['summary'] ?? []);
    return $out;
}

/** فرق توقيت الشركة عن UTC بالساعات (لتحويل ساعات Zernio) */
function an_tz_offset_hours(): int
{
    try {
        $tz = new DateTimeZone(site_timezone());
        return (int)round($tz->getOffset(new DateTime('now', new DateTimeZone('UTC'))) / 3600);
    } catch (Throwable $t) {
        return 0;
    }
}

/** أسماء الأيام، المفتاح 0 = الاتنين ... 6 = الحد */
function an_day_names(): array
{
    return [t('الاتنين'), t('التلات'), t('الأربع'), t('الخميس'), t('الجمعة'), t('السبت'), t('الحد')];
}

/** ترتيب عرض الأيام من أول أسبوع الشركة، بالمفاتيح نفسها (0 = الاثنين) */
function an_day_order(): array { $s = (rp_week_start((int)ws('id')) + 6) % 7; return array_map(function ($i) use ($s) { return ($s + $i) % 7; }, range(0, 6)); }

/** يحول (يوم 0=الاتنين، ساعة UTC) لتوقيت الشركة */
function an_local_slot(int $dow0, int $hour): array
{
    $h = $hour + an_tz_offset_hours();
    $d = $dow0;
    while ($h < 0) { $h += 24; $d--; }
    while ($h > 23) { $h -= 24; $d++; }
    return [(($d % 7) + 7) % 7, $h];
}

function an_hour_label(int $h): string
{
    return ($h % 12 ?: 12) . ' ' . (lang() === 'ar' ? ($h < 12 ? 'ص' : 'م') : ($h < 12 ? 'AM' : 'PM'));
}

function an_num($n): string
{
    $n = (float)$n; $a = abs($n); // السالب يُختصر مثل الموجب، و999,950 تصبح 1M لا 1000K
    if ($a >= 999950) return round($n / 1000000, 1) . 'M';
    if ($a >= 10000) return round($n / 1000, 1) . 'K';
    if ($n != (int)$n && round($n, 1) == round($n)) $n = round($n);
    return number_format($n, ($n == (int)$n) ? 0 : 1);
}

function an_duration(?float $s): string
{
    if ($s === null) return '-';
    if ($s < 60) return t('%s ثانية', (int)round($s));
    // «ساعتين» لا «2 ساعة»؛ والكسور تبقى رقمًا
    $u = function (float $n, string $k, string $f) { return $n == (int)$n ? comp_pl((int)$n, comp_pl_forms($k)) : t($f, $n); };
    if ($s < 3570) return $u((float)round($s / 60), 'minute', '%s دقيقة');
    if ($s < 86400) return $u(round($s / 3600, 1), 'hour', '%s ساعة');
    return $u(round($s / 86400, 1), 'day', '%s يوم');
}

/** رسم أعمدة بسيط بالـ CSS. $items = [[label, value, title], ...] */
function an_bars(array $items, string $color = 'bg-brand-500', string $height = 'h-40'): string
{
    $max = 0;
    foreach ($items as $it) $max = max($max, (float)$it[1]);
    $out = '<div class="flex items-end gap-0.5 ' . $height . '" dir="ltr">';
    foreach ($items as $it) {
        $pct = $max > 0 ? max(2, round((float)$it[1] / $max * 100)) : 2;
        $out .= '<div class="flex-1 h-full flex items-end" title="' . e($it[2] ?? ($it[0] . ': ' . $it[1])) . '"><div class="w-full rounded-t ' . ($it[1] > 0 ? $color : 'bg-ink-200') . '" style="height:' . $pct . '%"></div></div>';
    }
    $out .= '</div>';
    if ($items) {
        $first = $items[0][0];
        $last = $items[count($items) - 1][0];
        $out .= '<div class="flex justify-between text-[11px] text-ink-500 mt-1" dir="ltr"><span>' . e($first) . '</span><span>' . e($last) . '</span></div>';
    }
    return $out;
}

/** شريط أفقي بنسبة */
function an_hbar(float $value, float $max, string $color = 'bg-brand-500'): string
{
    $pct = $max > 0 ? max(0, min(100, round($value / $max * 100))) : 0;
    return '<div class="h-2 rounded-full bg-ink-200 overflow-hidden"><div class="h-full ' . $color . ' rounded-full" style="width:' . $pct . '%"></div></div>';
}

/** صندوق رسالة لطيف (مش خطأ أحمر) */
function an_notice(string $msg): string
{
    return '<div class="rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-4 text-sm">' . e($msg) . '</div>';
}

/* ======================================================================
 * مركز التحليلات (الإصدار الجديد): فترات ومقارنة ورسوم وواجهات المنصات.
 * ====================================================================== */

/**
 * الفترة المختارة من الرابط: d=7/30/90 أو from/to مخصص.
 * بترجع: from, to, pfrom, pto (الفترة اللي قبلها بنفس الطول), len, days, custom
 */
function an_period(array $g): array
{
    $today = an_today(); // يوم الشركة: بتوقيت UTC كان اليوم الجديد يتأخر أو يسبق ساعات
    $ok = function ($s) { return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
    $from = $g['from'] ?? '';
    $to = $g['to'] ?? '';
    if ($ok($from) && $ok($to)) {
        if ($from > $to) [$from, $to] = [$to, $from];
        if ($to > $today) $to = $today; if ($from > $today) $from = $today;
        $len = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
        if ($len > 366) { $from = gmdate('Y-m-d', strtotime($to) - 365 * 86400); $len = 366; }
        $custom = true;
        $days = $len;
    } else {
        $days = an_range_days($g['d'] ?? 30);
        $to = $today;
        $from = gmdate('Y-m-d', strtotime($to) - ($days - 1) * 86400);
        $len = $days;
        $custom = false;
    }
    $pto = gmdate('Y-m-d', strtotime($from) - 86400);
    $pfrom = gmdate('Y-m-d', strtotime($pto) - ($len - 1) * 86400);
    $year = ($g['cmp'] ?? '') === 'y'; // التواريخ نفسها قبل سنة، فتُقارن المواسم ببعضها
    if ($year) { $pfrom = gmdate('Y-m-d', strtotime($from . ' -1 year UTC')); $pto = gmdate('Y-m-d', strtotime($pfrom . ' UTC') + ($len - 1) * 86400); }
    $cmp = an_compare_range($from, $to, $pfrom, $pto, $today);
    if ($year && $cmp && $cmp['partial']) { $cmp['pfrom'] = $pfrom; $cmp['pto'] = gmdate('Y-m-d', strtotime($pto . ' UTC') - 86400); }
    return compact('from', 'to', 'pfrom', 'pto', 'len', 'days', 'custom', 'today', 'cmp', 'year');
}

/**
 * مدى المقارنة العادلة: اليوم الجاري ناقص، فلا يُقارن بيوم كامل.
 * نستبعد اليوم من الفترة الحالية ونُسقط يومًا من السابقة: من آخرها لو الفترة أسابيع كاملة (فتبقى أيام
 * الأسبوع متقابلة: الاثنين مع الاثنين)، ومن أولها فيما عدا ذلك. null لو الفترة هي اليوم وحده.
 */
function an_compare_range(string $from, string $to, string $pfrom, string $pto, string $today): ?array
{
    if ($to < $today) return ['from' => $from, 'to' => $to, 'pfrom' => $pfrom, 'pto' => $pto, 'partial' => false];
    if ($from >= $today) return null;
    $weeks = ((int)round((strtotime($pto) - strtotime($pfrom)) / 86400) + 1) % 7 === 0;
    return ['from' => $from, 'to' => gmdate('Y-m-d', strtotime($today) - 86400), 'pfrom' => $weeks ? $pfrom : gmdate('Y-m-d', strtotime($pfrom) + 86400),
        'pto' => $weeks ? gmdate('Y-m-d', strtotime($pto) - 86400) : $pto, 'partial' => true];
}

/** مجموع المقاييس بين يومين من صفوف مفهرسة باليوم، مع التفاعل ومعدله */
function an_sum_range(array $by, string $from, string $to): array
{
    $t = ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'postCount' => 0];
    foreach ($by as $d => $m) if ($d >= $from && $d <= $to) foreach ($t as $k => $_) $t[$k] += (float)($m[$k] ?? 0);
    $t['engagement'] = an_engagement($t);
    $t['rate'] = an_rate($t['engagement'], $t['impressions']);
    return $t;
}

/** كل الأيام بين تاريخين (Y-m-d) */
function an_date_list(string $from, string $to): array
{
    $out = [];
    for ($t = strtotime($from); $t <= strtotime($to) && count($out) < 400; $t += 86400) $out[] = gmdate('Y-m-d', $t);
    return $out;
}

/** نسبة التغيير، null لو مفيش فترة سابقة نقارن بيها */
function an_change(float $cur, float $prev): ?float
{
    if ($prev == 0.0) return null;
    return ($cur - $prev) / abs($prev) * 100;
}

/** شارة ▲/▼ بنسبة التغيير عن الفترة السابقة */
function an_delta(float $cur, float $prev, bool $points = false, bool $lowerIsBetter = false): string
{
    $tone = function (bool $up) use ($lowerIsBetter) { return $up !== $lowerIsBetter ? 'text-lime-700' : 'text-red-600'; }; // «متابعون فُقدوا» الزيادة فيها سيئة
    $title = e(t('مقارنة بالفترة السابقة: %s', an_num($prev)));
    if ($points && ($prev > 0 || $cur <= 0)) { // بلا فترة سابقة: «جديد» كبقية الأرقام، لا فرق عن صفر
        $d = $cur - $prev;
        if (abs($d) < 0.005) return '<span class="text-xs text-ink-500" title="' . $title . '">- 0</span>';
        $up = $d > 0;
        return '<span class="text-xs font-semibold ' . $tone($up) . '" dir="ltr" title="' . $title . '">' . ($up ? '▲ +' : '▼ ') . e(number_format($d, 2)) . ' ' . e(t('نقطة')) . '</span>';
    }
    $c = an_change($cur, $prev);
    if ($c === null) {
        return $cur > 0
            ? '<span class="text-xs font-semibold text-brand-600" title="' . $title . '">' . e(t('جديد')) . '</span>'
            : '<span class="text-xs text-ink-500" title="' . $title . '">-</span>';
    }
    if (abs($c) < 0.05) return '<span class="text-xs text-ink-500" dir="ltr" title="' . $title . '">- 0%</span>';
    $up = $c > 0;
    return '<span class="text-xs font-semibold ' . $tone($up) . '" dir="ltr" title="' . $title . '"><span aria-hidden="true">' . ($up ? '▲' : '▼') . '</span> ' . e(($up ? '+' : '') . number_format($c, abs($c) >= 100 ? 0 : 1)) . '%</span>';
}

/** التفاعل = إعجابات + تعليقات + مشاركات + حفظ */
function an_engagement(array $m): float
{
    return (float)($m['likes'] ?? 0) + (float)($m['comments'] ?? 0) + (float)($m['shares'] ?? 0) + (float)($m['saves'] ?? 0);
}

function an_rate(float $eng, float $imp): float
{
    return $imp > 0 ? $eng / $imp * 100 : 0.0;
}

/** رسم خطي صغير (sparkline) */
function an_sparkline(array $vals, string $class = 'text-brand-600', string $h = 'h-9'): string
{
    $vals = array_values(array_map('floatval', $vals));
    $n = count($vals);
    if ($n < 2) return '<div class="' . $h . '"></div>';
    $mn = min($vals); $mx = max($vals);
    $pts = [];
    foreach ($vals as $i => $v) {
        $pts[] = round($i / ($n - 1) * 100, 2) . ',' . round(29 - ($mx > $mn ? ($v - $mn) / ($mx - $mn) * 27 : 14), 2);
    }
    $line = implode(' ', $pts);
    return '<svg viewBox="0 0 100 30" preserveAspectRatio="none" class="w-full ' . $h . ' ' . $class . '" dir="ltr" aria-hidden="true">'
        . '<polygon points="0,30 ' . $line . ' 100,30" fill="currentColor" opacity="0.12"/>'
        . '<polyline fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" vector-effect="non-scaling-stroke" points="' . $line . '"/></svg>';
}

/** حالة فاضية لطيفة */
function an_empty(string $title, string $hint = '', string $icon = 'chart'): string
{
    return ui_empty($title, $hint, $icon);
}

/** أعمدة أفقية: $rows = [[label, value], ...] مترتبة. بتعرض النسبة من المجموع */
function an_hbars(array $rows, string $color = 'bg-brand-500', int $limit = 8): string
{
    $total = 0; $max = 0;
    foreach ($rows as $r) { $total += (float)$r[1]; $max = max($max, (float)$r[1]); }
    $out = '<ul class="space-y-2">';
    foreach (array_slice($rows, 0, $limit) as $r) {
        $v = (float)$r[1];
        $pct = $total > 0 ? $v / $total * 100 : 0;
        $w = $max > 0 ? max(1.5, $v / $max * 100) : 0;
        $out .= '<li><div class="flex justify-between gap-2 text-xs mb-0.5"><span class="text-ink-800 truncate">' . e($r[0]) . '</span>'
            . '<span class="text-ink-500 tabular-nums shrink-0" dir="ltr">' . e(an_num($v)) . ' · ' . e(number_format($pct, 1)) . '%</span></div>'
            . '<div class="h-2 rounded-full bg-ink-100 overflow-hidden" role="presentation"><div class="h-full rounded-full ' . $color . '" style="width:' . round($w, 1) . '%"></div></div></li>';
    }
    return $out . '</ul>';
}

/** لون خلية الخريطة الحرارية (0..1) */
function an_heat_style(float $x): string
{
    if ($x <= 0) return 'background:rgb(var(--ink-200))';
    return 'background:rgb(var(--brand-600) / ' . round(0.15 + 0.85 * min(1, $x), 3) . ')';
}

/** خريطة حرارية أيام × ساعات. $grid[day0..6][hour0..23] = قيمة. $tip(d,h,v) بيرجع نص التلميح */
/** عدد المنشورات بصيغته: لا منشورات، منشور واحد، منشوران، 5 منشورات */
function an_posts_n(int $n): string
{
    return $n === 0 ? t('لا منشورات') : ($n === 1 ? t('منشور واحد') : ($n === 2 ? t('منشوران') : t('%s منشور', $n)));
}

function an_heatmap(array $grid, callable $tip, string $name = ''): string
{
    $mx = 0;
    foreach ($grid as $row) foreach ($row as $v) $mx = max($mx, (float)$v);
    $dn = an_day_names();
    $out = '<div class="overflow-x-auto"><table class="border-separate text-[10px] text-ink-500" style="border-spacing:2px" dir="ltr" aria-label="' . e($name !== '' ? $name : t('التفاعل حسب اليوم والساعة')) . '">';
    $out .= '<thead><tr><th></th>';
    for ($h = 0; $h < 24; $h++) $out .= '<th class="font-normal w-6">' . ($h % 3 === 0 ? e(lang() === 'ar' ? an_hour_label($h) : date('ga', mktime($h, 0, 0, 1, 1, 2000))) : '') . '</th>';
    $out .= '</tr></thead><tbody>';
    foreach (an_day_order() as $d) {
        $out .= '<tr><th class="font-normal text-end pe-1 whitespace-nowrap text-ink-600">' . e($dn[$d]) . '</th>';
        for ($h = 0; $h < 24; $h++) {
            $v = (float)($grid[$d][$h] ?? 0);
            $tt = e($tip($d, $h, $v));
            $out .= '<td class="an-cell w-6 h-6 min-w-[1.25rem] rounded" data-d="' . $d . '" data-h="' . $h . '" tabindex="' . ($d === 0 && $h === 0 ? 0 : -1) . '" style="' . an_heat_style($mx > 0 ? $v / $mx : 0) . '" title="' . $tt . '" aria-label="' . $tt . '"></td>';
        }
        $out .= '</tr>';
    }
    return $out . '</tbody></table></div>';
}

/* ---------- نداءات القراءة الجديدة ---------- */

function an_accounts(Zernio $z): array
{
    return $z->request('GET', '/v1/accounts', array_filter(['profileId' => zernio_profile()]))['accounts'] ?? [];
}

function an_daily_full(Zernio $z, array $q): array
{
    $rs = an_fan($z, '/v1/analytics/daily-metrics', $q);
    $out = $rs[0];
    foreach (array_slice($rs, 1) as $x) $out['dailyData'] = array_merge((array)($out['dailyData'] ?? []), (array)($x['dailyData'] ?? []));
    // نفس المنصة من أكثر من اتصال: صف واحد لا صفّان
    $pb = [];
    foreach ($rs as $x) foreach ((array)($x['platformBreakdown'] ?? []) as $row) {
        $k = (string)($row['platform'] ?? '');
        if (!isset($pb[$k])) { $pb[$k] = $row; continue; }
        foreach ($row as $f => $v) if ($f !== 'platform' && is_numeric($v)) $pb[$k][$f] = ($pb[$k][$f] ?? 0) + $v;
    }
    if ($pb) $out['platformBreakdown'] = array_values($pb);
    return $out;
}

function an_dashboard(Zernio $z, array $q): array
{
    return $z->request('GET', '/v1/analytics/dashboard', $q);
}

function an_content_decay(Zernio $z, array $q): array
{
    $by = [];
    foreach (an_fan($z, '/v1/analytics/content-decay', $q) as $r) foreach ((array)($r['buckets'] ?? []) as $s) {
        $k = (string)($s['bucket_label'] ?? $s['bucket_order'] ?? ''); $n = max(1, (int)($s['post_count'] ?? 0));
        if (!isset($by[$k])) { $by[$k] = $s; continue; }
        $m = max(1, (int)($by[$k]['post_count'] ?? 0));
        $by[$k]['avg_pct_of_final'] = ((float)($by[$k]['avg_pct_of_final'] ?? 0) * $m + (float)($s['avg_pct_of_final'] ?? 0) * $n) / ($m + $n); $by[$k]['post_count'] = (int)($by[$k]['post_count'] ?? 0) + (int)($s['post_count'] ?? 0);
    }
    return array_values($by);
}

function an_posting_frequency(Zernio $z, array $q): array
{
    $o = []; foreach (an_fan($z, '/v1/analytics/posting-frequency', $q) as $r) $o = array_merge($o, (array)($r['frequency'] ?? [])); return $o; // من يقرؤها يوزنها بعدد الأسابيع
}

function an_post_timeline(Zernio $z, string $postId): array
{
    return $z->request('GET', '/v1/analytics/post-timeline', ['postId' => $postId])['timeline'] ?? [];
}

/** واجهات الإحصائيات الأصلية لكل منصة */
function an_native_paths(): array
{
    return [
        'facebook' => '/v1/analytics/facebook/page-insights',
        'instagram' => '/v1/analytics/instagram/account-insights',
        'linkedin' => '/v1/analytics/linkedin/org-aggregate-analytics',
        'youtube' => '/v1/analytics/youtube/channel-insights',
        'tiktok' => '/v1/analytics/tiktok/account-insights',
        'googlebusiness' => '/v1/analytics/googlebusiness/performance',
    ];
}

function an_native_req(string $platform, string $accountId, string $from, string $to): array
{
    $paths = an_native_paths();
    $q = ['accountId' => $accountId, 'fromDate' => $from, 'toDate' => $to];
    if ($platform === 'facebook') $q['metrics'] = 'page_media_view,page_total_media_view_unique,page_post_engagements,page_views_total,page_video_views,followers_gained,followers_lost';
    if ($platform === 'linkedin') $q['metrics'] = 'impressions,unique_impressions,clicks,likes,comments,shares,engagement_rate,organic_followers_gained';
    if ($platform === 'instagram') $q['metrics'] = 'reach,views,accounts_engaged,total_interactions,profile_views,website_clicks';
    return [$paths[$platform], $q];
}
function an_native_insights(Zernio $z, string $platform, string $accountId, string $from, string $to): array
{
    if (!isset(an_native_paths()[$platform])) throw new ZernioException(t('المنصة دي مالهاش إحصائيات مباشرة.'));
    return $z->request('GET', ...an_native_req($platform, $accountId, $from, $to));
}

/** قراءات بيانات جمهور الحساب: [[path, query], ...]، والثانية أوقات تواجد متابعي إنستجرام */
function an_demo_reqs(string $platform, string $id): array
{
    $r = [['/v1/analytics/' . $platform . '/demographics', ['accountId' => $id] + ($platform === 'linkedin' ? ['breakdown' => 'function,seniority,industry,company_size,country'] : [])]];
    if ($platform === 'instagram') $r[] = ['/v1/analytics/instagram/online-followers', ['accountId' => $id]];
    return $r;
}
function an_demographics(Zernio $z, string $platform, string $accountId): array
{
    if (!in_array($platform, ['facebook', 'instagram', 'linkedin'], true)) throw new ZernioException(t('المنصة دي مالهاش بيانات جمهور.'));
    return $z->request('GET', ...an_demo_reqs($platform, $accountId)[0]);
}

function an_ig_online(Zernio $z, string $accountId): array
{
    return $z->request('GET', '/v1/analytics/instagram/online-followers', ['accountId' => $accountId]);
}

function an_gbp_keywords(Zernio $z, string $accountId, string $from, string $to): array
{
    return $z->request('GET', '/v1/analytics/googlebusiness/search-keywords', ['accountId' => $accountId, 'startMonth' => substr($from, 0, 7), 'endMonth' => substr($to, 0, 7)]);
}

function an_post_reactions(Zernio $z, string $platform, string $accountId, string $platformPostId): ?array
{
    if ($platform === 'facebook') return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/facebook-post-reactions', ['postId' => $platformPostId]);
    if ($platform === 'linkedin') return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/linkedin-post-reactions', ['urn' => $platformPostId, 'limit' => 100]);
    return null;
}

/* ======================================================================
 * المرحلة التانية: صحة الحساب، الانخفاض المفاجئ، التوقعات، الوسوم، تحليل المحتوى.
 * ====================================================================== */

/** مجموع مقاييس daily-metrics: [totals, byDate] */
function an_sum_daily($resp): array
{
    $t = ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'postCount' => 0];
    $by = [];
    foreach ((array)($resp['dailyData'] ?? []) as $d) {
        $m = (array)($d['metrics'] ?? []);
        foreach ($t as $k => $_) $t[$k] += $k === 'postCount' ? (int)($d['postCount'] ?? 0) : (float)($m[$k] ?? 0);
        // نجمع ولا نستبدل: اليوم الواحد قد يأتي من أكثر من اتصال
        $day = substr((string)($d['date'] ?? ''), 0, 10);
        foreach ($t as $k => $_) $by[$day][$k] = ($by[$day][$k] ?? 0) + ($k === 'postCount' ? (int)($d['postCount'] ?? 0) : (float)($m[$k] ?? 0));
    }
    ksort($by);
    $t['engagement'] = an_engagement($t);
    $t['rate'] = an_rate($t['engagement'], $t['impressions']);
    return [$t, $by];
}

/** صافي نمو المتابعين وعددهم من رد follower-stats */
function an_follower_totals($resp): array
{
    $growth = 0; $current = 0;
    foreach ((array)($resp['accounts'] ?? []) as $a) {
        $growth += (float)($a['growth'] ?? 0);
        $current += (float)($a['currentFollowers'] ?? 0);
    }
    return ['growth' => $growth, 'current' => $current];
}

/**
 * يكتشف الانخفاض المفاجئ (> $threshold%) في مرات الظهور أو المتابعين مقارنة بالفترة السابقة،
 * من بيانات متجمعة جاهزة (من غير نداءات).
 */
function an_drop_signals_from(array $cur, array $prev, array $folCur, array $folPrev, float $threshold = 30): array
{
    $out = [];
    $c = an_change((float)($cur['impressions'] ?? 0), (float)($prev['impressions'] ?? 0));
    if ($c !== null && $c <= -$threshold && (float)($prev['impressions'] ?? 0) >= 100) { // أرقام صغيرة جدًا: النسبة وحدها إنذار كاذب
        $out[] = ['metric' => 'impressions', 'current' => (float)$cur['impressions'], 'previous' => (float)$prev['impressions'], 'change' => round($c, 1)];
    }
    // المتابعين: بنقارن صافي الزيادة، أو العدد الحالي لو العدد نزل فعلاً
    $fc = (float)($folCur['current'] ?? 0); $fp = $fc - (float)($folCur['growth'] ?? 0);
    $c2 = an_change($fc, $fp);
    if ($c2 !== null && $c2 <= -$threshold) {
        $out[] = ['metric' => 'followers', 'current' => $fc, 'previous' => $fp, 'change' => round($c2, 1)];
    } else {
        $gc = (float)($folCur['growth'] ?? 0); $gp = (float)($folPrev['growth'] ?? 0);
        $c3 = $gp >= 5 ? an_change($gc, $gp) : null;
        if ($c3 !== null && $c3 <= -$threshold) {
            $out[] = ['metric' => 'followers_gained', 'current' => $gc, 'previous' => $gp, 'change' => round($c3, 1)];
        }
    }
    return $out;
}

/** أفضل عدد منشورات في الأسبوع من posting-frequency (موزون بعدد الأسابيع) */
function an_best_frequency(array $freq): ?int
{
    $agg = [];
    foreach ($freq as $f) {
        $k = (int)($f['posts_per_week'] ?? 0);
        $w = max(1, (int)($f['weeks_count'] ?? 1));
        $agg[$k] = $agg[$k] ?? ['w' => 0, 'r' => 0];
        $agg[$k]['w'] += $w;
        $agg[$k]['r'] += (float)($f['avg_engagement_rate'] ?? 0) * $w;
    }
    $best = null; $mx = 0;
    foreach ($agg as $k => $v) { if ($k < 1 || $v['w'] < 2) continue; /* أسبوع واحد لا يكفي للحكم */ $r = $v['r'] / $v['w']; if ($r > $mx) { $mx = $r; $best = $k; } }
    return $best;
}

/**
 * درجة صحة الحساب 0..100 = نمو (25) + معدل التفاعل مقابل الفترة السابقة (30) + انتظام النشر (30) + حالة الاتصال (15).
 * بيرجع ['score' => int, 'parts' => [[key, points, max, detail], ...]]
 */
function an_health_score(array $in): array
{
    // جزء بلا بيانات (null) لا يُحسب صفرًا: يُستبعد وتُعاد الدرجة إلى 100 من الأجزاء المتاحة
    $parts = [];
    // النمو: 12.5 = ثابت، 25 = نمو 2% أو أكثر، 0 = خسارة 2% أو أكثر
    if (($in['growth'] ?? null) !== null && (float)($in['followers'] ?? 0) > 0) {
        $cur = (float)$in['followers']; $g = (float)$in['growth'];
        $gp = $cur - $g > 0 ? $g / ($cur - $g) * 100 : 2.0;
        $parts[] = ['growth', round(max(0, min(25, 12.5 + $gp / 2 * 12.5)), 1), 25, $gp];
    }
    // التفاعل: 15 = مثل الفترة السابقة، 30 = ضعفها، 0 = صفر. بلا فترة سابقة: لا حكم
    if (($in['rate'] ?? null) !== null && (float)($in['ratePrev'] ?? 0) > 0) {
        $r = (float)$in['rate']; $rp = (float)$in['ratePrev'];
        $parts[] = ['engagement', round(max(0, min(30, $r / $rp * 15)), 1), 30, $r - $rp];
    }
    // الانتظام: منشورات في الأسبوع ÷ أفضل عدد (لو غير معروف: 3)
    if (($in['postsPerWeek'] ?? null) !== null) {
        $ppw = (float)$in['postsPerWeek']; $best = (float)($in['bestFrequency'] ?? 0) ?: 3;
        $parts[] = ['consistency', round(max(0, min(30, $ppw / $best * 30)), 1), 30, [$ppw, $best]];
    }
    // الاتصال: 15 لو كل الحسابات تعمل
    $tot = (int)($in['accounts'] ?? 0); $bad = (int)($in['needsReconnect'] ?? 0);
    if ($tot > 0) $parts[] = ['connection', round(15 * (1 - min($bad, $tot) / $tot), 1), 15, $bad];
    $got = 0; $max = 0;
    foreach ($parts as $p) { $got += $p[1]; $max += $p[2]; }
    // أقل من نصف الدرجة متاح: لا نعرض رقمًا مضللًا
    return ['score' => $max >= 50 ? (int)round($got / $max * 100) : null, 'max' => $max, 'parts' => $parts];
}

/** توقع المتابعين بعد $days يوم من نقاط follower-stats (null لو أقل من 7 نقط) */
function an_follower_forecast(array $points, int $days = 30): ?array
{
    // المحور السيني = عدد الأيام الفعلي منذ أول نقطة: الأيام الناقصة كانت تضاعف معدل النمو
    $xs = []; $ys = []; $t0 = null; $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    foreach ($points as $p) {
        $ts = strtotime(substr((string)($p['date'] ?? ''), 0, 10));
        if (!$ts || date('Y-m-d', $ts) >= $today) continue; // اليوم لم يكتمل: كان يغيّر المعدل باختلاف الفترة المعروضة
        $t0 = $t0 ?? $ts; $xs[] = ($ts - $t0) / 86400; $ys[] = (float)($p['followers'] ?? 0);
    }
    $n = count($ys);
    if ($n < 7) return null;
    $mx = array_sum($xs) / $n; $my = array_sum($ys) / $n; $num = 0; $den = 0;
    foreach ($xs as $i => $x) { $num += ($x - $mx) * ($ys[$i] - $my); $den += ($x - $mx) ** 2; }
    if ($den <= 0) return null;
    $m = $num / $den; $lp = end($points); $last = (float)($lp['followers'] ?? end($ys));
    // نبدأ من آخر عدد فعلي حتى لا يخالف التوقع العدد المعروض فوقه
    return ['perDay' => $m, 'value' => max(0, $last + $m * $days), 'last' => $last, 'n' => $n];
}

/** الهاشتاجات من النص (عربي ولاتيني). صيغة لينكدإن {hashtag|\#|X} مدعومة */
function an_hashtags(string $text): array
{
    $text = preg_replace('/\{hashtag\|\\\\?#\|([^}]+)\}/u', '#$1', $text);
    preg_match_all('/(?<![\p{L}\p{N}_&])#([\p{L}\p{M}\p{N}_]{2,60})/u', $text, $m);
    $out = [];
    foreach ($m[1] as $h) $out[mb_strtolower($h)] = true;
    return array_keys($out);
}

/** نص المنشور من غير صيغة لينكدإن للهاشتاجات/المنشن */
function an_plain_text(string $text): string
{
    $text = preg_replace('/\{hashtag\|\\\\?#\|([^}]+)\}/u', '#$1', $text);
    return preg_replace('/@\[([^\]]+)\]\([^)]*\)/u', '$1', $text);
}

function an_has_emoji(string $s): bool
{
    return (bool)preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{1F000}-\x{1F2FF}\x{2B00}-\x{2BFF}]/u', $s);
}

/** مجموعة من المنشورات: [count, avgImpressions, avgRate] */
function an_group_stats(array $posts): array
{
    // منشور بلا أرقام بعد لا يُحسب صفرًا في متوسط المعدل
    $n = count($posts); $imp = 0; $rate = 0; $k = 0;
    foreach ($posts as $p) { $an = (array)($p['analytics'] ?? []); $imp += (float)($an['impressions'] ?? 0); $r = an_post_rate($an); if ($r !== null) { $rate += $r; $k++; } }
    return [$n, $n ? $imp / $n : 0, $k ? $rate / $k : 0, $k];
}

/* ---------- وسوم المنشورات المحلية (جدول post_tags) ---------- */

function an_tags_available(): bool
{
    static $ok = null;
    if ($ok === null) {
        try { db()->query("SELECT 1 FROM post_tags LIMIT 1"); $ok = true; } catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/** [postId => [tag, ...]] للشركة الحالية */
/** وسوم المنشورات. $ids: منشورات بعينها فقط (الصفحة لا تقرأ وسوم الشركة كلها لتعرض بضع مئات) */
function an_tags_map(?array $ids = null): array
{
    if (!an_tags_available()) return [];
    if ($ids !== null) { $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen'))); if (!$ids) return []; }
    $st = db()->prepare('SELECT post_id, tag FROM post_tags WHERE workspace_id = ?' . ($ids !== null ? ' AND post_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '') . ' ORDER BY tag');
    $st->execute(array_merge([(int)ws('id')], $ids ?? []));
    $out = [];
    foreach ($st->fetchAll() as $r) $out[$r['post_id']][] = $r['tag'];
    return $out;
}

function an_clean_tag(string $t): string
{
    $t = trim(preg_replace('/\s+/u', ' ', $t));
    return mb_substr(ltrim($t, '#'), 0, 40);
}

/** يحفظ وسوم منشور (بيستبدل القديمة) */
function an_set_tags(string $postId, array $tags): void
{
    $wid = (int)ws('id');
    $pdo = db();
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction(); // فشل الإضافة لا يمسح الوسوم القديمة
    try {
    $pdo->prepare("DELETE FROM post_tags WHERE workspace_id = ? AND post_id = ?")->execute([$wid, $postId]);
    $ins = $pdo->prepare("INSERT IGNORE INTO post_tags (workspace_id, post_id, tag) VALUES (?, ?, ?)");
    foreach (array_slice(array_unique(array_filter(array_map('an_clean_tag', $tags))), 0, 10) as $t) $ins->execute([$wid, $postId, $t]);
    if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/* ---------- نداءات المرحلة التانية ---------- */

/** عضو مقيّد بحسابات معينة في الشركة الأخرى: لا يرى مجموعها من هنا أيضًا */
function an_other_ws_limited(int $wid): bool
{
    $uid = (int)(current_user()['id'] ?? 0);
    foreach (user_workspaces() as $w) if ((int)$w['id'] === $wid) { $r = (string)($w['my_role'] ?? $w['role'] ?? ''); if ($r === 'owner' || in_array('team.manage', (array)role_permissions($r, $wid), true)) return false; }
    $m = json_decode((string)setting('acc_perm_' . $wid, ''), true) ?: []; return !empty($m[$uid]);
}

/** توقيع المنشور مع حسابه: طلب التفاصيل يُقبل لمنشور ظهر في جدول هذا المستخدم فقط */
function an_post_sig(string $id, string $acc, string $ppid): string { return substr(hash_hmac('sha256', 'an|' . (int)ws('id') . '|' . $id . '|' . $acc . '|' . $ppid, thumb_key()), 0, 20); }

/** عميل لشركة تانية المستخدم عضو فيها (للمقارنة)، أو null */
function an_other_workspace_client(int $wid, ?string &$profile = null): ?Zernio
{
    $mine = false;
    foreach (user_workspaces() as $w) if ((int)$w['id'] === $wid) { $role = (string)($w['my_role'] ?? $w['role'] ?? ''); $mine = $role === 'owner' || (function_exists('role_permissions') && in_array('analytics.view', (array)role_permissions($role, $wid), true)); }
    if (!$mine || an_other_ws_limited($wid)) return null;
    $wq = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $wq->execute([$wid]); $wr = $wq->fetch(); if (!$wr || empty(ws_access_state($wr)['ok'])) return null; // شركة موقوفة أو منتهية: لا تُقرأ أرقامها من شركة أخرى
    $cs = array_values(array_filter(connections('zernio', $wid), function ($c) { return (string)($c['credentials']['api_key'] ?? '') !== ''; }));
    if (!$cs) return null;
    if (count($cs) === 1) $profile = $cs[0]['settings']['profile_id'] ?? null; // أكثر من اتصال: لكل اتصال ملفه، وتُجمع أرقامها كلها
    return ZernioMulti::forWorkspace($wid);
}

function an_yt_retention(Zernio $z, string $accountId, string $videoId): array
{
    return $z->request('GET', '/v1/analytics/youtube/video-retention', ['accountId' => $accountId, 'videoId' => $videoId]);
}

function an_yt_daily_views(Zernio $z, string $accountId, string $videoId, string $from, string $to): array
{
    return $z->request('GET', '/v1/analytics/youtube/daily-views', ['accountId' => $accountId, 'videoId' => $videoId, 'fromDate' => $from, 'toDate' => $to]);
}

function an_fb_earnings(Zernio $z, string $accountId, string $platformPostId): array
{
    return $z->request('GET', '/v1/analytics/facebook/post-earnings', ['accountId' => $accountId, 'postId' => $platformPostId]);
}

function an_fb_page_posts(Zernio $z, string $accountId, string $kind): array
{
    $path = $kind === 'tagged' ? 'facebook-tagged-posts' : 'facebook-visitor-posts';
    return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/' . $path, ['limit' => 10])['data'] ?? [];
}

/** تقرير جوجل أناليتكس (قراءة بس): الجلسات والمستخدمين من مصادر السوشيال */
function an_ga_social(Zernio $z, string $accountId, string $from, string $to): array
{
    return $z->request('POST', '/v1/analytics/googleanalytics/report', [], [
        'accountId' => $accountId,
        'dimensions' => ['sessionSource'],
        'metrics' => ['sessions', 'activeUsers', 'engagementRate'],
        'dateRanges' => [['startDate' => $from, 'endDate' => $to]],
        'dimensionFilter' => ['filter' => ['fieldName' => 'sessionDefaultChannelGroup', 'stringFilter' => ['matchType' => 'CONTAINS', 'value' => 'Social', 'caseSensitive' => false]]],
        'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
        'limit' => 250, // المجموع يُحسب من الصفوف: 15 صفًا كانت تنقص الإجمالي
    ]);
}
