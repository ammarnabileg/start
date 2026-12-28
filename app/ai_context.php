<?php
/** ملخص بيانات الشركة الذي يجيب منه الذكاء الاصطناعي، بحدود صلاحيات العضو وحساباته (يُحفظ 10 دقائق في الجلسة) */
function assistant_context(bool $extended = false): string
{
    $wid = (int)ws('id');
    $al = acc_allowed(); // عضو مقيَّد بحسابات معينة: لا يدخل في السياق غيرها
    // المفتاح فيه كل ما يغيّر المحتوى: تغيير الدور أو الحسابات أو اللغة لا يعيد نسخة أوسع مما يحق له الآن
    $ck = $wid . ($extended ? 'x' : '') . '_' . substr(md5(json_encode([can('analytics.view'), can('inbox.reply'), can('posts.view'), $al])), 0, 10);
    $cache = $_SESSION['ai_ctx'][$ck] ?? null;
    if ($cache && $cache['t'] > time() - 600) return $cache['v'];

    $z = (function_exists('can') && !can('analytics.view')) ? null : zernio_or_null($err); // من غير صلاحية التحليلات: مفيش أرقام ولا رسايل في سياق الذكاء الاصطناعي
    $pid = zernio_profile();
    $ctx = ['company' => ws('name'), 'today' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d l'), 'timezone' => site_timezone()];
    if ($z) {
        $g = function (callable $f) { try { return $f(); } catch (Throwable $t) { return null; } };
        $acc = $g(function () use ($z, $pid) { return acc_filter($z->allAccounts($pid)); }) ?: [];
        $ctx['accounts'] = array_map(function ($a) {
            return ['platform' => $a['platform'] ?? '', 'name' => trim($a['displayName'] ?? $a['username'] ?? ''), 'followers' => $a['followersCount'] ?? null,
                'needs_reconnect' => !empty($a['needsReconnection'])];
        }, $acc);
        $tz0 = new DateTimeZone(site_timezone()); $to = (new DateTime('now', $tz0))->format('Y-m-d'); $from = (new DateTime('-29 days', $tz0))->format('Y-m-d');
        $scopes = $al === null ? [[]] : array_map(function ($i) { return ['accountId' => $i]; }, array_slice($al, 0, 6)); // المقيَّد: حسابًا حسابًا، لا مجموع الشركة
        $dayMap = [];
        foreach ($scopes as $sc) foreach ($g(function () use ($z, $pid, $from, $to, $sc) { return an_daily_metrics($z, ['profileId' => $pid, 'fromDate' => $from, 'toDate' => $to] + $sc); }) ?: [] as $r) {
            $d0 = (string)($r['date'] ?? ''); if (!isset($dayMap[$d0])) { $dayMap[$d0] = $r; continue; }
            foreach ((array)($r['metrics'] ?? []) as $k => $v) if (is_numeric($v)) $dayMap[$d0]['metrics'][$k] = ($dayMap[$d0]['metrics'][$k] ?? 0) + $v;
        }
        $daily = array_values($dayMap);
        $topBy = function (string $order) use ($g, $z, $pid, $from, $to, $scopes) {
            $l = []; foreach ($scopes as $sc) $l = array_merge($l, $g(function () use ($z, $pid, $from, $to, $order, $sc) { return an_posts($z, ['profileId' => $pid, 'fromDate' => $from, 'toDate' => $to, 'limit' => 8, 'sortBy' => 'engagement', 'order' => $order] + $sc)['posts'] ?? []; }) ?: []);
            if (count($scopes) > 1) { $en = function ($p) { $m = (array)($p['analytics'] ?? $p['metrics'] ?? []); return (float)($m['engagement'] ?? ((float)($m['likes'] ?? 0) + (float)($m['comments'] ?? 0) + (float)($m['shares'] ?? 0))); }; usort($l, function ($a, $b) use ($en, $order) { return $order === 'desc' ? $en($b) <=> $en($a) : $en($a) <=> $en($b); }); }
            return array_slice($l, 0, 8);
        };
        $sum = function ($rows) {
            $t = [];
            foreach ($rows as $r) foreach ((array)($r['metrics'] ?? []) as $k => $v) if (is_numeric($v)) $t[$k] = ($t[$k] ?? 0) + $v;
            return $t;
        };
        usort($daily, function ($a, $b) { return strcmp((string)($a['date'] ?? ''), (string)($b['date'] ?? '')); });
        $ctx['last_30_days_totals'] = $sum($daily);
        $ctx['last_7_days_totals'] = $sum(array_slice($daily, -7));
        $ctx['previous_7_days_totals'] = $sum(array_slice($daily, -14, 7));
        $ctx['daily_impressions_last_14'] = array_map(function ($r) { return [$r['date'] ?? '', (int)($r['metrics']['impressions'] ?? 0)]; }, array_slice($daily, -14));
        $posts = $topBy('desc');
        $ctx['top_posts_last_30_days'] = array_map(function ($p) {
            return ['platform' => $p['platform'] ?? '', 'date' => substr((string)($p['publishedAt'] ?? ''), 0, 10), 'text' => mb_substr(trim((string)($p['content'] ?? '')), 0, 120),
                'metrics' => array_intersect_key((array)($p['analytics'] ?? $p['metrics'] ?? []), array_flip(['impressions', 'reach', 'likes', 'comments', 'shares', 'clicks', 'engagementRate']))];
        }, $posts);
        $best = $al !== null ? [] : ($g(function () use ($z, $pid) { return an_best_time($z, ['profileId' => $pid]); }) ?: []); if (array_sum(array_map(fn($s) => (int)($s['post_count'] ?? 0), $best)) < 10) $best = []; // بيانات قليلة
        $ctx['best_times_utc'] = array_slice($best, 0, 6);
        $okPost = function ($p) use ($al) { foreach ((array)($p['platforms'] ?? []) as $x) if (is_array($x) && in_array(pub_acc_id($x['accountId'] ?? ''), $al, true)) return true; return false; };
        $up = null;
        if (can('posts.view')) {
            if ($al === null && !$extended) $ctx['scheduled_posts'] = (int)(($g(function () use ($z, $pid) { return $z->posts(['status' => 'scheduled', 'limit' => 1, 'profileId' => $pid]); }))['pagination']['total'] ?? 0);
            else { $sr = $g(function () use ($z, $pid) { return $z->posts(['status' => 'scheduled', 'limit' => 40, 'profileId' => $pid]); }) ?: []; $up = $sr['posts'] ?? []; if ($al !== null) $up = array_values(array_filter($up, $okPost)); $ctx['scheduled_posts'] = $al !== null ? count($up) : (int)($sr['pagination']['total'] ?? count($up)); }
        }
        $conv = [];
        if (can('inbox.reply')) $conv = array_values(array_filter($g(function () use ($z, $pid) { return $z->conversations(['limit' => 30, 'profileId' => $pid])['data'] ?? []; }) ?: [], function ($c) { return acc_ok((string)($c['accountId'] ?? '')); }));
        if (can('inbox.reply')) $ctx['inbox'] = ['conversations_loaded' => count($conv), 'unread_messages' => array_sum(array_map(function ($c) { return (int)($c['unreadCount'] ?? 0); }, $conv)),
            'by_platform' => array_count_values(array_map(function ($c) { return (string)($c['platform'] ?? ''); }, $conv))];
        if ($extended) {
            // بيانات زيادة للتحليلات: أضعف المنشورات، المجدول، وآخر رسائل العملاء
            $mapPost = function ($p) {
                return ['platform' => $p['platform'] ?? '', 'date' => substr((string)($p['publishedAt'] ?? ''), 0, 10), 'weekday' => !empty($p['publishedAt']) ? gmdate('l', strtotime((string)$p['publishedAt'])) : '',
                    'hour_utc' => !empty($p['publishedAt']) ? (int)gmdate('G', strtotime((string)$p['publishedAt'])) : null,
                    'media' => !empty($p['mediaItems']) ? (string)($p['mediaItems'][0]['type'] ?? 'media') : 'text', 'text' => mb_substr(trim((string)($p['content'] ?? '')), 0, 120),
                    'metrics' => array_intersect_key((array)($p['analytics'] ?? $p['metrics'] ?? []), array_flip(['impressions', 'reach', 'likes', 'comments', 'shares', 'clicks', 'engagementRate']))];
            };
            $ctx['top_posts_last_30_days'] = array_map($mapPost, $posts);
            $worst = $topBy('asc');
            $ctx['weakest_posts_last_30_days'] = array_map($mapPost, $worst);
            if ($up !== null) $ctx['upcoming_scheduled_posts'] = array_map(function ($p) {
                return ['when' => (string)($p['scheduledFor'] ?? ''), 'platforms' => array_values(array_filter(array_map(function ($x) { return is_array($x) ? ($x['platform'] ?? '') : (string)$x; }, (array)($p['platforms'] ?? [])))), 'text' => mb_substr(trim((string)($p['content'] ?? '')), 0, 100)];
            }, $up);
            if (can('inbox.reply')) $ctx['recent_customer_messages'] = array_values(array_filter(array_map(function ($c) {
                $m = $c['lastMessage'] ?? '';
                $m = is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m;
                return $m !== '' ? ['platform' => $c['platform'] ?? '', 'text' => mb_substr($m, 0, 140)] : null;
            }, $conv)));
            $ctx['daily_metrics_last_30'] = array_map(function ($r) { return array_merge(['date' => $r['date'] ?? ''], array_intersect_key((array)($r['metrics'] ?? []), array_flip(['impressions', 'reach', 'likes', 'comments', 'shares', 'clicks', 'followers']))); }, $daily);
        }
    }
    $v = (string)json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (count((array)($_SESSION['ai_ctx'] ?? [])) > 8) $_SESSION['ai_ctx'] = []; // لا تكبر الجلسة مع كثرة الشركات
    $_SESSION['ai_ctx'][$ck] = ['t' => time(), 'v' => $v];
    return $v;
}

