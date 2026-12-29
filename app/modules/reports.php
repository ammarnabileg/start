<?php
/**
 * التقارير (أسبوعي/شهري للطباعة والإيميل)، الأهداف الشهرية، التنبيهات، ومقارنة الشركات.
 * كل نداءات Zernio هنا قراءة بس (GET). البيانات من نفس دوال app/modules/analytics.php.
 */

/* ---------- الاتصالات ---------- */

/** كل اتصالات خدمة النشر لشركة معينة: [['z' => Zernio, 'pid' => profileId|null, 'id' => connId], ...] */
function rp_clients(int $wid): array
{
    static $cache = [];
    if (!isset($cache[$wid])) {
        $cache[$wid] = [];
        foreach (connections('zernio', $wid) as $c) {
            $key = (string)($c['credentials']['api_key'] ?? '');
            if ($key === '') continue;
            $cache[$wid][] = ['z' => new Zernio($key), 'pid' => ($c['settings']['profile_id'] ?? null) ?: null, 'id' => (int)$c['id']];
        }
    }
    return $cache[$wid];
}

/** حسابات الشركة من كل الاتصالات، وكل حساب عليه رقم الاتصال (_ci) */
function rp_accounts(int $wid, ?string &$error = null): array
{
    $out = [];
    foreach (rp_clients($wid) as $i => $c) {
        [$r, $err] = an_try(function () use ($c) {
            return $c['z']->request('GET', '/v1/accounts', array_filter(['profileId' => $c['pid']]))['accounts'] ?? [];
        });
        if ($err) { $error = $error ?: $err; continue; }
        foreach ((array)$r as $a) { $a['_ci'] = $i; $out[] = $a; }
    }
    return $out;
}

function rp_acc_name(array $a): string
{
    return trim((string)($a['displayName'] ?? $a['username'] ?? ''));
}

function rp_tz(int $wid): string
{
    static $c = [];
    if (!isset($c[$wid])) {
        $st = db()->prepare("SELECT timezone FROM workspaces WHERE id = ?");
        $st->execute([$wid]);
        $tz = (string)$st->fetchColumn();
        $c[$wid] = in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Africa/Cairo';
    }
    return $c[$wid];
}

function rp_ws_name(int $wid): string
{
    $st = db()->prepare("SELECT name FROM workspaces WHERE id = ?");
    $st->execute([$wid]);
    return (string)$st->fetchColumn();
}

/** تاريخ ISO بتوقيت شركة معينة (بيشتغل كمان من غير شركة مفتوحة زي في الـ cron) */
function rp_fmt(?string $iso, string $tz, string $format = 'd/m/Y'): string
{
    if (!$iso) return '-';
    try {
        $d = new DateTime($iso);
        $d->setTimezone(new DateTimeZone($tz));
        return $d->format($format);
    } catch (Throwable $t) {
        return (string)$iso;
    }
}

/* ---------- الفترات ---------- */

/** الفترة: last_week = الاتنين للحد اللي فاتوا، last_month = الشهر اللي فات، custom = من/إلى */
function rp_period(string $kind, string $tz, string $from = '', string $to = '', ?int $wid = null): array
{
    $now = new DateTime('now', new DateTimeZone($tz));
    $wk = (clone $now)->modify('-' . (((int)$now->format('w') - rp_week_start($wid ?? (int)ws('id')) + 7) % 7) . ' days'); // أول يوم في أسبوع الشركة
    $ok = function ($s) { return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); };
    if ($kind === 'this_month') {
        // الوضع الحالي: من أول الشهر حتى اليوم، والمقارنة بالفترة المماثلة قبلها
        $f = (clone $now)->modify('first day of this month')->format('Y-m-d');
        $t = $now->format('Y-m-d');
    } elseif ($kind === 'this_week') {
        $f = $wk->format('Y-m-d');
        $t = $now->format('Y-m-d');
    } elseif ($kind === 'last_month') {
        $f = (clone $now)->modify('first day of last month')->format('Y-m-d');
        $t = (clone $now)->modify('last day of last month')->format('Y-m-d');
    } elseif ($kind === 'custom' && $ok($from) && $ok($to)) {
        $today = $now->format('Y-m-d');
        $f = min($from, $to); $t = max($from, $to);
        $f = min($f, $today); $t = min($t, $today); // لا أيام مستقبلية في أي طرف
        if ((strtotime($t) - strtotime($f)) / 86400 > 365) $f = gmdate('Y-m-d', strtotime($t) - 365 * 86400);
    } else {
        $kind = 'last_week';
        $mon = $wk->modify('-7 days');
        $f = $mon->format('Y-m-d');
        $t = $mon->modify('+6 days')->format('Y-m-d');
    }
    $len = (int)round((strtotime($t) - strtotime($f)) / 86400) + 1;
    $pto = gmdate('Y-m-d', strtotime($f) - 86400);
    $pfrom = gmdate('Y-m-d', strtotime($pto) - ($len - 1) * 86400);
    if ($kind === 'last_month') $pfrom = substr($pto, 0, 8) . '01'; // الشهر بالشهر السابق كاملًا، ولو اختلف عدد الأيام
    $today = $now->format('Y-m-d'); $cmp = null;
    if ($kind === 'this_week' || $kind === 'this_month') { // الأيام نفسها من الأسبوع أو الشهر الماضي، لا الأيام الملاصقة: الثلاثاء لا يُقارن بعطلة
        $back = function (string $d) use ($kind): string { if ($kind === 'this_week') return gmdate('Y-m-d', strtotime($d) - 7 * 86400); $m = (new DateTime($d))->modify('first day of last month'); return $m->format('Y-m-') . sprintf('%02d', min((int)$m->format('t'), (int)substr($d, 8))); };
        $pfrom = $back($f); $pto = $back($t); $y = gmdate('Y-m-d', strtotime($today) - 86400); // يوم اليوم ناقص: النسبة حتى أمس
        if ($f < $today) $cmp = ['from' => $f, 'to' => $y, 'pfrom' => $pfrom, 'pto' => $back($y), 'partial' => true];
    } else $cmp = an_compare_range($f, $t, $pfrom, $pto, $today);
    return ['kind' => $kind, 'from' => $f, 'to' => $t, 'pfrom' => $pfrom, 'pto' => $pto, 'len' => $len, 'today' => $today, 'cmp' => $cmp];
}

/** شهران بعدد أيام مختلف: يُذكر تحت سطر المقارنة. فارغ إن تساويا */
function rp_len_note(array $per): string
{
    $p = (int)round((strtotime($per['pto']) - strtotime($per['pfrom'])) / 86400) + 1;
    return $per['kind'] === 'last_month' && $p !== (int)$per['len'] ? t('عدد أيام الشهر %s، والسابق %s.', (int)$per['len'], $p) : '';
}

/* ---------- جمع بيانات التقرير ---------- */

/**
 * يجمع بيانات فترة من كل اتصالات الشركة.
 * $parts: daily, followers, top, inbox, response
 */
function rp_collect(int $wid, string $from, string $to, string $acc = '', array $parts = ['daily', 'followers', 'top', 'inbox', 'response']): array
{
    $R = [
        'daily' => [], 'pf' => [], 'totals' => ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'postCount' => 0],
        'fol' => ['gain' => 0.0, 'accounts' => []], 'top' => [],
        'inbox' => ['received' => 0, 'sent' => 0, 'conversations' => 0], 'resp' => ['sample' => 0, 'median' => null, 'mean' => null],
        'errors' => [],
    ];
    $clients = rp_clients($wid);
    if (!$clients) { $R['errors']['all'] = t('الشركة دي لسه مش مربوطة بخدمة النشر.'); return $R; }
    $accCi = null;
    if ($acc !== '') {
        $aErr = null;
        foreach (rp_accounts($wid, $aErr) as $a) if ((string)($a['_id'] ?? '') === $acc) $accCi = $a['_ci'];
        if ($accCi === null) { $R['errors']['all'] = $aErr ?: t('الحساب المطلوب غير موجود ضمن حسابات هذه الشركة.'); return $R; }
    }
    $medians = [];
    foreach ($clients as $i => $c) {
        if ($accCi !== null && $accCi !== $i) continue;
        $z = $c['z'];
        $base = ['profileId' => $c['pid'], 'accountId' => $acc ?: null, 'fromDate' => $from, 'toDate' => $to];
        if (in_array('daily', $parts, true)) {
            [$d, $err] = an_try(function () use ($z, $base) { return an_daily_full($z, $base); });
            if ($err) $R['errors']['daily'] = $err;
            foreach ((array)($d['dailyData'] ?? []) as $row) {
                $day = substr((string)($row['date'] ?? ''), 0, 10);
                $m = (array)($row['metrics'] ?? []);
                foreach ($R['totals'] as $k => $_) {
                    $v = $k === 'postCount' ? (int)($row['postCount'] ?? 0) : (float)($m[$k] ?? 0);
                    $R['totals'][$k] += $v;
                    $R['daily'][$day][$k] = ($R['daily'][$day][$k] ?? 0) + $v;
                }
            }
        }
        if (in_array('daily', $parts, true)) foreach ((array)($d['platformBreakdown'] ?? []) as $row) foreach (['impressions', 'postCount'] as $k) { $pk = (string)($row['platform'] ?? ''); $R['pf'][$pk][$k] = ($R['pf'][$pk][$k] ?? 0) + (float)($row[$k] ?? 0); }
        if (in_array('followers', $parts, true)) {
            $q = ['profileId' => $c['pid'], 'accountIds' => $acc ?: null, 'fromDate' => $from, 'toDate' => $to, 'granularity' => 'daily'];
            [$f, $err] = an_try(function () use ($z, $q) { return an_follower_stats($z, $q); });
            if ($err) $R['errors']['followers'] = $err;
            foreach ((array)($f['accounts'] ?? []) as $a) {
                $R['fol']['gain'] += (float)($a['growth'] ?? 0);
                $R['fol']['accounts'][] = $a;
            }
        }
        if (in_array('top', $parts, true)) {
            [$p, $err] = an_try(function () use ($z, $base) { return an_posts($z, $base + ['limit' => 5, 'page' => 1, 'sortBy' => 'engagement', 'order' => 'desc']); });
            if ($err) $R['errors']['top'] = $err;
            foreach ((array)($p['posts'] ?? []) as $post) $R['top'][] = $post;
        }
        $iq = ['fromDate' => $from, 'toDate' => $to, 'profileId' => $c['pid']];
        if (in_array('inbox', $parts, true) && $acc === '') {
            [$v, $err] = an_try(function () use ($z, $iq) { return an_inbox($z, 'volume', $iq); });
            if ($err) $R['errors']['inbox'] = $err;
            $s = (array)($v['summary'] ?? []);
            $R['inbox']['received'] += (int)($s['received'] ?? 0);
            $R['inbox']['sent'] += (int)($s['sent'] ?? 0);
            $R['inbox']['conversations'] += (int)($s['uniqueConversations'] ?? 0);
        }
        if (in_array('response', $parts, true) && $acc === '') {
            [$v, $err] = an_try(function () use ($z, $iq) { return an_inbox($z, 'response-time', $iq); });
            if ($err) $R['errors']['response'] = $err;
            $s = (array)($v['summary'] ?? []);
            if (!empty($s['sampleSize'])) {
                $R['resp']['sample'] += (int)$s['sampleSize'];
                $medians[] = [(float)($s['medianSeconds'] ?? 0), (float)($s['meanSeconds'] ?? 0), (int)$s['sampleSize']];
            }
        }
    }
    if ($medians) {
        $n = array_sum(array_column($medians, 2));
        $R['resp']['median'] = array_sum(array_map(function ($m) { return $m[0] * $m[2]; }, $medians)) / max(1, $n);
        $R['resp']['mean'] = array_sum(array_map(function ($m) { return $m[1] * $m[2]; }, $medians)) / max(1, $n);
    }
    usort($R['top'], function ($a, $b) { return an_engagement((array)($b['analytics'] ?? [])) <=> an_engagement((array)($a['analytics'] ?? [])); });
    $R['top'] = array_slice($R['top'], 0, 5);
    ksort($R['daily']);
    $R['totals']['engagement'] = an_engagement($R['totals']);
    $R['totals']['rate'] = an_rate($R['totals']['engagement'], (float)$R['totals']['impressions']);
    return $R;
}

/** تقرير كامل: الفترة الحالية + السابقة للمقارنة */
function rp_build(int $wid, array $per, string $acc = ''): array
{
    return [
        'ws' => rp_ws_name($wid),
        'tz' => rp_tz($wid),
        'per' => $per,
        'acc' => $acc,
        'cur' => $cur = rp_collect($wid, $per['from'], $per['to'], $acc),
        'prev' => empty($cur['errors']['all']) ? rp_collect($wid, $per['pfrom'], $per['pto'], $acc, ['daily', 'followers', 'inbox', 'response']) : ['errors' => $cur['errors']] + $cur,
        'ads' => $acc === '' ? rp_ads($wid, $per) : null,
        'generated' => gmdate('c'),
    ];
}

/** الإعلانات في التقرير: إجمالي لكل عملة + مقارنة بالفترة اللي قبلها + أعلى الحملات صرفًا (قراءة بس) */
function rp_ads(int $wid, array $per): ?array
{
    if (!function_exists('ads_campaigns') || !module_enabled('ads')) return null;
    $clients = rp_clients($wid); if (!$clients) return null;
    $fxd = getenv('UI_FIXTURES');
    // كل الاتصالات لا الأول وحده، ومع كل اتصال ملفه هو
    $get = function (string $from, string $to, string $fx) use ($clients, $fxd) {
        if ($fxd && is_file($fxd . '/' . $fx)) return json_decode((string)file_get_contents($fxd . '/' . $fx), true)['campaigns'] ?? [];
        $all = [];
        foreach ($clients as $c) $all = array_merge($all, ads_campaigns_all($c['z'], array_filter(['fromDate' => $from, 'toDate' => $to, 'profileId' => $c['pid']]), $mo, 10)); // كل الصفحات: أول 100 حملة وحدها تُنقص الإنفاق
        return ads_unique($all); // اتصالان بالحساب نفسه لا يضاعفان الإنفاق
    };
    [$cur, $err] = an_try(function () use ($get, $per) { return $get($per['from'], $per['to'], 'ads.json'); });
    if ($err) return ['error' => $err];
    [$prev, $prevErr] = an_try(function () use ($get, $per) { return $get($per['pfrom'], $per['pto'], 'ads_prev.json'); });
    $prev = $prevErr ? [] : (array)$prev; // تعذّر الفترة السابقة يخفي المقارنة فقط
    if (!$cur) return null;
    $agg = function (array $list) { $o = []; foreach ($list as $c) { $k = (string)($c['currency'] ?? ''); $m = $c['metrics'] ?? [];
        foreach (['spend', 'impressions', 'clicks'] as $f) $o[$k][$f] = ($o[$k][$f] ?? 0) + (float)($m[$f] ?? 0); $o[$k]['results'] = ($o[$k]['results'] ?? 0) + ads_results($m); } return $o; };
    usort($cur, function ($a, $b) { return ($b['metrics']['spend'] ?? 0) <=> ($a['metrics']['spend'] ?? 0); });
    return ['known' => !$prevErr && !empty($per['cmp']) && !$per['cmp']['partial'], 'tot' => $agg($cur), 'prev' => $agg($prev), 'top' => array_slice(array_filter($cur, function ($c) { return ($c['metrics']['spend'] ?? 0) > 0; }), 0, 5)];
}

/* ---------- عرض التقرير (للطباعة وللإيميل) ---------- */

function rp_pct_badge(float $cur, float $prev, bool $lowerIsBetter = false, bool $known = true): string
{
    if (!$known) return '<span style="color:#5C6862">' . e(t('المقارنة غير متاحة')) . '</span>'; // فشل جلب السابقة ليس صفرًا
    $c = an_change($cur, $prev);
    if ($c === null) return '<span style="color:#5C6862">' . e($cur > 0 ? t('جديد') : '-') . '</span>';
    if (abs($c) < 0.05) return '<span style="color:#5C6862" dir="ltr">0%</span>';
    $good = $lowerIsBetter ? $c < 0 : $c > 0;
    return '<span style="color:' . ($good ? '#15803d' : '#dc2626') . ';font-weight:600" dir="ltr">' . ($c > 0 ? '▲ +' : '▼ ') . e(number_format($c, abs($c) >= 100 ? 0 : 1)) . '%</span>';
}

/** رسم يومي: SVG للطباعة، أو جدول أعمدة للإيميل (برامج الإيميل كتير منها بيمنع SVG) */
function rp_chart(array $dates, array $vals, bool $email): string
{
    $n = count($vals);
    if ($n === 0) return '';
    // فترة طويلة: عمود لكل أسبوع (سنة كاملة في الإيميل كانت 365 عمودًا أرفع من أن تُرى)
    if ($n > 92) {
        $gd = []; $gv = [];
        foreach (array_chunk($vals, 7) as $i => $ch) { $gd[] = $dates[$i * 7]; $gv[] = array_sum($ch); }
        $dates = $gd; $vals = $gv; $n = count($vals);
    }
    $max = max(1, max($vals));
    if ($email) {
        $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;height:120px" dir="ltr"><tr>';
        foreach ($vals as $i => $v) {
            $h = (int)round($v / $max * 110);
            $out .= '<td valign="bottom" style="padding:0 1px;height:120px" title="' . e($dates[$i] . ': ' . an_num($v)) . '">'
                . '<div style="background:#078248;height:' . max(1, $h) . 'px;line-height:1px;font-size:1px;border-radius:2px 2px 0 0">&nbsp;</div></td>';
        }
        $out .= '</tr></table>';
        $out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:10px;color:#5C6862" dir="ltr"><tr><td width="50%" style="text-align:left">' . e(date('d/m', strtotime($dates[0]))) . '</td><td width="50%" style="text-align:right">' . e(date('d/m', strtotime($dates[$n - 1]))) . '</td></tr></table>';
        return $out;
    }
    $W = 680; $H = 170; $pad = 24;
    $bw = ($W - $pad) / $n;
    $svg = '<svg viewBox="0 0 ' . $W . ' ' . ($H + 18) . '" width="100%" role="img" aria-label="' . e(t('مرات الظهور في الفترة')) . '" style="display:block;direction:ltr;unicode-bidi:isolate">';
    foreach ([0, 0.5, 1] as $g) {
        $y = $H - $g * ($H - 10);
        $svg .= '<line x1="' . $pad . '" x2="' . $W . '" y1="' . $y . '" y2="' . $y . '" stroke="#DDE5E0" stroke-width="1"/>';
        $svg .= '<text x="0" y="' . ($y + 3) . '" font-size="9" fill="#5C6862">' . e(an_num($max * $g)) . '</text>';
    }
    foreach ($vals as $i => $v) {
        $h = $v / $max * ($H - 10);
        $x = $pad + $i * $bw + $bw * 0.15;
        $svg .= '<rect x="' . round($x, 1) . '" y="' . round($H - $h, 1) . '" width="' . round(max(1, $bw * 0.7), 1) . '" height="' . round($h, 1) . '" rx="2" fill="#078248"><title>' . e(date('d/m', strtotime($dates[$i])) . ': ' . an_num($v)) . '</title></rect>';
    }
    $step = max(1, (int)ceil($n / 8));
    for ($i = 0; $i < $n; $i += $step) {
        $svg .= '<text x="' . round($pad + $i * $bw + $bw / 2, 1) . '" y="' . ($H + 13) . '" font-size="9" fill="#5C6862" text-anchor="middle">' . e(date('d/m', strtotime($dates[$i]))) . '</text>';
    }
    return $svg . '</svg>';
}

/** التقرير كـ HTML بستايل inline (نفس الشكل في صفحة الطباعة والإيميل) */
function rp_render(array $R, bool $email = false): string
{
    $rtl = is_rtl();
    $al = $rtl ? 'right' : 'left';
    $ar = $rtl ? 'left' : 'right';
    $cur = $R['cur']; $prev = $R['prev']; $per = $R['per'];
    $dmy = function ($d) { return date('d/m/Y', strtotime($d)); };
    $font = $rtl ? "'Segoe UI',Tahoma,Arial,sans-serif" : "-apple-system,'Segoe UI',Roboto,Arial,sans-serif";
    $card = 'border:1px solid #DDE5E0;border-radius:10px;padding:12px;';
    $h2 = 'font-size:15px;font-weight:700;color:#081510;margin:22px 0 8px;page-break-after:avoid;';
    $sec = function (string $key, string $title) use ($h2) { return '<h2 data-sec="' . $key . '" style="' . $h2 . '">' . e($title) . '</h2>'; };
    $cmp = $per['cmp'] ?? null;
    $o = '<div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="font-family:' . $font . ';color:#081510;font-size:13px;line-height:1.5;text-align:' . $al . '">';

    // الرأس: اسم الشركة والفترة بس (من غير شعارات)
    $title = $per['kind'] === 'this_month' ? t('تقرير الشهر الحالي') : ($per['kind'] === 'this_week' ? t('تقرير الأسبوع الحالي') : ($per['kind'] === 'last_month' ? t('التقرير الشهري') : ($per['kind'] === 'last_week' ? t('التقرير الأسبوعي') : t('تقرير الأداء'))));
    $o .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-bottom:2px solid #081510;margin-bottom:14px"><tr>'
        . '<td style="padding-bottom:10px;text-align:' . $al . '"><div role="heading" aria-level="1" style="font-size:22px;font-weight:800">' . e($R['ws']) . '</div>'
        . '<div style="font-size:14px;color:#2C3A33">' . e($title) . '</div></td>'
        . '<td style="padding-bottom:10px;text-align:' . $ar . ';font-size:12px;color:#424E48;vertical-align:bottom">'
        . '<div><bdi dir="ltr">' . e($dmy($per['from']) . ' - ' . $dmy($per['to'])) . '</bdi></div>'
        . '<div>' . e(t('مقارنة بـ')) . ' <bdi dir="ltr">' . e($cmp ? $dmy($cmp['pfrom']) . ' - ' . $dmy($cmp['pto']) : '-') . '</bdi>' . ($cmp && $cmp['partial'] ? ' (' . e(t('المقارَن: حتى أمس')) . ')' : '') . '</div>'
        . (($ln = rp_len_note($per)) !== '' ? '<div style="font-size:11px">' . e($ln) . '</div>' : '')
        . (!empty($R['accName']) ? '<div>' . e(t('الحساب: %s', $R['accName'])) . '</div>' : '')
        . '</td></tr></table>';

    if (!empty($cur['errors']['all'])) {
        return $o . '<p>' . e((string)$cur['errors']['all']) . '</p></div>';
    }

    // لو جزء أو أكتر من البيانات رجع بخطأ من خدمة النشر: نعرضه بوضوح بدل ما التقرير يبان فاضي بأصفار
    $errMsgs = [];
    foreach (['daily' => t('التحليلات'), 'followers' => t('المتابعين'), 'top' => t('أفضل المنشورات'), 'inbox' => t('الرسائل'), 'response' => t('وقت الرد')] as $ek => $elabel) {
        if (!empty($cur['errors'][$ek])) { $errMsgs[] = $elabel; error_log('report ' . $ek . ': ' . $cur['errors'][$ek]); $cur['errors'][$ek] = t('تعذّر جلب هذه البيانات الآن.'); }
    }
    if ($errMsgs) {
        $o .= '<div style="border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:10px;padding:10px 12px;margin-bottom:12px;font-size:12px">'
            . '<b>' . e(t('بعض الأرقام لم تصل:')) . '</b> ' . e(implode(lang() === 'ar' ? '، ' : ', ', $errMsgs)) . '</div>';
    }

    // ملخص الأرقام
    $ct = $cur['totals'];
    // النسب من أيام مكتملة: «هذا الشهر حتى اليوم» كان يقارن يومًا ناقصًا بيوم كامل
    $cc = $cmp ? an_sum_range($cur['daily'], $cmp['from'], $cmp['to']) : $ct;
    $pt = $cmp ? an_sum_range($prev['daily'], $cmp['pfrom'], $cmp['pto']) : $prev['totals'];
    $okD = $cmp && empty($prev['errors']['daily']); $okF = empty($prev['errors']['followers']);

    // كل الأرقام أصفار والخدمة ردّت من غير خطأ: مفيش نشاط في الفترة دي فعلاً - نقولها صراحة بدل صفحة أصفار تبان معطّلة
    $anyData = $ct['impressions'] + $ct['reach'] + $ct['engagement'] + $ct['postCount'] + abs($cur['fol']['gain']) + $cur['inbox']['received'] + $cur['inbox']['sent'] + count($cur['top']);
    if (!$errMsgs && $anyData <= 0) {
        $o .= '<div style="border:1px solid #fde68a;background:#fffbeb;color:#92400e;border-radius:10px;padding:12px 14px;margin-bottom:12px;font-size:13px">'
            . '<b>' . e(t('مفيش نشاط مسجّل في الفترة دي.')) . '</b> '
            . e(t('إن كنت تتوقع أرقامًا فجرّب فترة أطول أو حسابًا آخر. فترة «الشهر الماضي» تعرض الشهر الميلادي السابق وحده، ونشاط الشهر الحالي يظهر في «هذا الشهر حتى اليوم».')) . '</div>';
    }
    $kpis = [
        [t('مرات الظهور'), an_num($ct['impressions']), rp_pct_badge($cc['impressions'], $pt['impressions'], false, $okD), !empty($cur['errors']['daily'])],
        [t('الوصول'), an_num($ct['reach']), rp_pct_badge($cc['reach'], $pt['reach'], false, $okD), !empty($cur['errors']['daily'])],
        [t('التفاعل'), an_num($ct['engagement']), rp_pct_badge($cc['engagement'], $pt['engagement'], false, $okD), !empty($cur['errors']['daily'])],
        [t('معدل التفاعل'), number_format($ct['rate'], 2) . '%', rp_pct_badge($cc['rate'], $pt['rate'], false, $okD), !empty($cur['errors']['daily'])],
        [t('متابعين جداد'), ($cur['fol']['gain'] > 0 ? '+' : '') . an_num($cur['fol']['gain']), rp_pct_badge($cur['fol']['gain'], $prev['fol']['gain'], false, $okF), !empty($cur['errors']['followers'])],
        [t('منشورات اتنشرت'), an_num($ct['postCount']), rp_pct_badge($cc['postCount'], $pt['postCount'], false, $okD), !empty($cur['errors']['daily'])],
    ];
    $o .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="6" style="border-collapse:separate"><tr>';
    foreach ($kpis as $i => $k) {
        if ($i === 3) $o .= '</tr><tr>';
        $o .= '<td width="33%" style="' . $card . 'vertical-align:top;text-align:' . $al . '">'
            . '<div style="font-size:11px;color:#5C6862">' . e($k[0]) . '</div>'
            . ($k[3] ? '<div style="font-size:13px;color:#5F6D66;margin-top:4px">' . e(t('مش متاح')) . '</div>'
                : '<div style="font-size:22px;font-weight:800" dir="ltr"><bdi>' . e($k[1]) . '</bdi></div><div style="font-size:11px">' . $k[2] . ' <span style="color:#5F6D66">' . e(t('عن الفترة السابقة')) . '</span></div>')
            . '</td>';
    }
    $o .= '</tr></table>';
    if (empty($cur['errors']['daily'])) $o .= '<div style="font-size:10px;color:#5C6862">' . e(t('الوصول هو مجموع الوصول اليومي، ومعدل التفاعل = التفاعل ÷ مرات الظهور.')) . '</div>';

    // الرسم اليومي
    $dates = an_date_list($per['from'], $per['to']);
    $vals = array_map(function ($d) use ($cur) { return (float)($cur['daily'][$d]['impressions'] ?? 0); }, $dates);
    $o .= $sec('daily', count($dates) > 92 ? t('مرات الظهور أسبوعًا بأسبوع') : t('مرات الظهور يوم بيوم')) . '<div style="' . $card . '">';
    $o .= array_sum($vals) > 0 ? rp_chart($dates, $vals, $email) : '<div style="color:#5C6862;padding:16px 0;text-align:center">' . e($cur['errors']['daily'] ?? t('مفيش بيانات في الفترة دي.')) . '</div>';
    $o .= '</div>';

    // أفضل المنشورات
    $o .= $sec('top', t('أفضل المنشورات'));
    if (!$cur['top']) {
        $o .= '<div style="' . $card . 'color:#5C6862">' . e(!empty($cur['errors']['top']) ? $cur['errors']['top'] : t('مفيش منشورات اتنشرت في الفترة دي.')) . '</div>';
    } else {
        $th = 'font-size:11px;color:#5C6862;font-weight:600;padding:6px;border-bottom:1px solid #DDE5E0;text-align:';
        $o .= '<table aria-label="' . e(t('أفضل المنشورات')) . '" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12px"><tr>'
            . '<th scope="col" style="' . $th . $al . '">' . e(t('المنشور')) . '</th><th style="' . $th . 'center">' . e(t('مرات الظهور')) . '</th><th style="' . $th . 'center">' . e(t('التفاعل')) . '</th><th style="' . $th . 'center">' . e(t('معدل التفاعل')) . '</th></tr>';
        foreach ($cur['top'] as $p) {
            $an = (array)($p['analytics'] ?? []);
            $eng = an_engagement($an);
            $text = trim(preg_replace('/\{hashtag\|\\\\?#\|([^}]*)\}/u', '#$1', (string)($p['content'] ?? '')));
            $text = mb_substr(preg_replace('/\s+/u', ' ', $text), 0, 110);
            $td = 'padding:7px 6px;border-bottom:1px solid #F0F4F1;vertical-align:top;';
            $o .= '<tr><td style="' . $td . 'text-align:' . $al . '"><div>' . e($text !== '' ? $text : t('(منشور بدون نص)')) . '</div>'
                . '<div style="font-size:10px;color:#5C6862">' . e(platform_label((string)($p['platform'] ?? ''))) . ' · <bdi dir="ltr">' . e(rp_fmt($p['publishedAt'] ?? null, $R['tz'])) . '</bdi></div></td>'
                . '<td style="' . $td . 'text-align:center" dir="ltr">' . e(an_num($an['impressions'] ?? 0)) . '</td>'
                . '<td style="' . $td . 'text-align:center" dir="ltr">' . e(an_num($eng)) . '</td>'
                . '<td style="' . $td . 'text-align:center" dir="ltr">' . (($rt = an_post_rate($an)) === null ? '-' : e(number_format($rt, 2)) . '%') . '</td></tr>';
        }
        $o .= '</table>';
    }

    // المتابعين
    $o .= $sec('followers', t('المتابعين'));
    if (!$cur['fol']['accounts']) {
        $o .= '<div style="' . $card . 'color:#5C6862">' . e(!empty($cur['errors']['followers']) ? $cur['errors']['followers'] : t('مفيش بيانات متابعين.')) . '</div>';
    } else {
        $o .= '<table aria-label="' . e(t('المتابعين')) . '" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12px">';
        foreach ($cur['fol']['accounts'] as $a) {
            $g = (float)($a['growth'] ?? 0);
            $o .= '<tr><td style="padding:6px;border-bottom:1px solid #F0F4F1;text-align:' . $al . '"><b>' . e(rp_acc_name($a)) . '</b> <span style="color:#5C6862;font-size:11px">' . e(platform_label((string)($a['platform'] ?? ''))) . '</span></td>'
                . '<td style="padding:6px;border-bottom:1px solid #F0F4F1;text-align:' . $ar . '">' . e(isset($a['currentFollowers']) ? t('%s متابع', an_num($a['currentFollowers'])) : '-') . '</td>'
                . '<td style="padding:6px;border-bottom:1px solid #F0F4F1;text-align:' . $ar . ';color:' . ($g > 0 ? '#15803d' : ($g < 0 ? '#dc2626' : '#5C6862')) . '" dir="ltr">' . e(($g > 0 ? '+' : '') . an_num($g)) . '</td></tr>';
        }
        $o .= '</table>';
    }

    // الرسائل
    if ($R['acc'] === '') {
        $o .= $sec('inbox', t('ملخص الرسائل'));
        if (!empty($cur['errors']['inbox'])) {
            $o .= '<div style="' . $card . 'color:#5C6862">' . e($cur['errors']['inbox']) . '</div>';
        } else {
            $ib = $cur['inbox']; $pb = $prev['inbox'];
            $okI = empty($prev['errors']['inbox']) && !($cmp && $cmp['partial']) && $cmp; // لا سلسلة يومية هنا: يوم ناقص يعني لا مقارنة
            $cells = [
                [t('رسائل وصلت'), an_num($ib['received']), rp_pct_badge($ib['received'], $pb['received'], false, $okI)],
                [t('رسائل اتبعتت'), an_num($ib['sent']), rp_pct_badge($ib['sent'], $pb['sent'], false, $okI)],
                [t('محادثات'), an_num($ib['conversations']), rp_pct_badge($ib['conversations'], $pb['conversations'], false, $okI)],
                [t('وقت الرد المعتاد'), !empty($cur['errors']['response']) ? t('مش متاح') : an_duration($cur['resp']['median']), $cur['resp']['median'] !== null && $prev['resp']['median'] !== null ? rp_pct_badge($cur['resp']['median'], $prev['resp']['median'], true) : ''],
            ];
            $o .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="6" style="border-collapse:separate"><tr>';
            foreach ($cells as $c) {
                $o .= '<td width="25%" style="' . $card . 'text-align:' . $al . ';vertical-align:top"><div style="font-size:11px;color:#5C6862">' . e($c[0]) . '</div><div style="font-size:18px;font-weight:800">' . e($c[1]) . '</div><div style="font-size:11px">' . $c[2] . '</div></td>';
            }
            $o .= '</tr></table>';
        }
    }

    // الإعلانات
    if (!empty($R['ads'])) {
        $A = $R['ads'];
        $o .= $sec('ads', t('الإعلانات الممولة'));
        if (!empty($A['error'])) {
            $o .= '<div style="' . $card . 'color:#5C6862">' . e($A['error']) . '</div>';
        } else {
            foreach ($A['tot'] as $curr => $tt) {
                $pp = (empty($A['known']) ? null : ($A['prev'][$curr] ?? null)) ?? ['spend' => 0, 'impressions' => 0, 'clicks' => 0, 'results' => 0];
                $cpr = $tt['results'] > 0 ? $tt['spend'] / $tt['results'] : null; $pcpr = $pp['results'] > 0 ? $pp['spend'] / $pp['results'] : null;
                $cells = [
                    [t('الصرف') . ($curr ? ' (' . $curr . ')' : ''), ads_money($tt['spend'], $curr ?: null), $pp['spend'] ? rp_pct_badge($tt['spend'], $pp['spend']) : ''],
                    [t('مرات الظهور'), an_num($tt['impressions']), $pp['impressions'] ? rp_pct_badge($tt['impressions'], $pp['impressions']) : ''],
                    [t('النتايج'), an_num($tt['results']), $pp['results'] ? rp_pct_badge($tt['results'], $pp['results']) : ''],
                    [t('تكلفة النتيجة'), $cpr !== null ? ads_money($cpr, $curr ?: null) : '-', $cpr !== null && $pcpr ? rp_pct_badge($cpr, $pcpr, true) : ''],
                ];
                $o .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="6" style="border-collapse:separate"><tr>';
                foreach ($cells as $c) $o .= '<td width="25%" style="' . $card . 'text-align:' . $al . ';vertical-align:top"><div style="font-size:11px;color:#5C6862">' . e($c[0]) . '</div><div style="font-size:18px;font-weight:800">' . e($c[1]) . '</div><div style="font-size:11px">' . $c[2] . '</div></td>';
                $o .= '</tr></table>';
            }
            if ($A['top']) {
                $o .= '<table aria-label="' . e(t('أعلى الحملات صرفًا')) . '" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;margin-top:6px;font-size:12px"><tr style="color:#5C6862;font-size:11px">'
                    . '<th scope="col" style="font-weight:400;text-align:' . $al . '">' . e(t('أعلى الحملات صرفًا')) . '</th>' . implode('', array_map(function ($x) use ($al) { return '<th scope="col" style="font-weight:400;text-align:' . $al . '">' . e($x) . '</th>'; }, [t('الصرف'), t('النتايج'), 'CTR'])) . '</tr>';
                foreach ($A['top'] as $c) {
                    $m = $c['metrics'] ?? [];
                    $o .= '<tr style="border-top:1px solid #DDE5E0"><td style="text-align:' . $al . ';font-weight:600">' . e($c['campaignName'] ?? '') . '</td><td dir="ltr">' . e(ads_money($m['spend'] ?? 0, $c['currency'] ?? null)) . '</td><td>' . e(an_num(ads_results($m))) . '</td><td dir="ltr">' . e(number_format((float)($m['ctr'] ?? 0), 2)) . '%</td></tr>';
                }
                $o .= '</table>';
            }
        }
    }

    $o .= '<div style="margin-top:22px;padding-top:8px;border-top:1px solid #DDE5E0;font-size:10px;color:#5F6D66">'
        . e(t('اتعمل في %s · التواريخ بتوقيت %s', rp_fmt($R['generated'], $R['tz'], 'd/m/Y h:i A'), $R['tz'])) . '</div>';
    return $o . '</div>';
}

/* ---------- الإيميل المجدول ---------- */

function rp_schedule(int $wid): array
{
    $d = ['workspace_id' => $wid, 'recipients' => '', 'frequency' => 'off', 'lang' => lang(), 'last_sent' => null, 'last_result' => null];
    try {
        $st = db()->prepare("SELECT * FROM report_schedules WHERE workspace_id = ?");
        $st->execute([$wid]);
        $r = $st->fetch();
        return $r ? $r + $d : $d;
    } catch (Throwable $t) {
        return $d;
    }
}

function rp_save_schedule(int $wid, string $recipients, string $freq, string $lang): void
{
    // تفعيل جديد أو تغيير التكرار: الموعد يُحسب من الآن، لا إرسال فوري لتقرير لم يطلبه أحد
    if ($freq !== 'off' && rp_schedule($wid)['frequency'] !== $freq) save_setting('rp_from_' . $wid, (string)time());
    db()->prepare("INSERT INTO report_schedules (workspace_id, recipients, frequency, lang, updated_at) VALUES (?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE recipients = VALUES(recipients), frequency = VALUES(frequency), lang = VALUES(lang), updated_at = NOW()")
        ->execute([$wid, $recipients, $freq, $lang]);
}

/** يفصل ويتأكد من الإيميلات. يرجع [صحيحة, غلط] */
function rp_parse_emails(string $s): array
{
    $ok = []; $bad = [];
    foreach (preg_split('/[\s,;]+/', $s) as $x) {
        $x = strtolower(trim($x));
        if ($x === '') continue;
        if (filter_var($x, FILTER_VALIDATE_EMAIL)) $ok[$x] = $x; else $bad[] = $x;
    }
    return [array_values($ok), $bad];
}

/** لو التقرير مستحق دلوقتي يرجع نوع الفترة، وإلا null */
const RP_HOUR = 8; // ساعة الإرسال بتوقيت الشركة
function rp_due(array $s, string $tz, bool $any = false): ?string
{
    if (!in_array($s['frequency'], ['weekly', 'monthly'], true) || trim((string)$s['recipients']) === '') return null;
    $now = new DateTime('now', new DateTimeZone($tz));
    $boundary = $s['frequency'] === 'weekly' ? (clone $now)->modify('monday this week')->setTime(0, 0) : (clone $now)->modify('first day of this month')->setTime(0, 0);
    if (!$any && $now->getTimestamp() < (clone $boundary)->setTime(RP_HOUR, 0)->getTimestamp()) return null; // أرقام اليوم الأخير تكتمل خلال الليل
    // آخر إرسال أو لحظة التفعيل، أيهما أحدث: الشاشة تعد بالاثنين القادم، فلا يصح الإرسال فور الحفظ
    $last = max($s['last_sent'] ? (int)strtotime($s['last_sent'] . ' UTC') : 0, (int)setting('rp_from_' . (int)($s['workspace_id'] ?? 0), 0));
    return $last < $boundary->getTimestamp() ? ($s['frequency'] === 'weekly' ? 'last_week' : 'last_month') : null;
}

/** موعد الإرسال القادم للعرض، أو null لو متوقف. مستحق الآن = وقت مضى */
function rp_next_send(array $s, string $tz): ?DateTime
{
    if (!in_array($s['frequency'], ['weekly', 'monthly'], true) || trim((string)$s['recipients']) === '') return null;
    $now = new DateTime('now', new DateTimeZone($tz));
    if (rp_due($s, $tz)) return $now;
    $pre = (int)$now->format('G') < RP_HOUR && ($s['frequency'] === 'weekly' ? $now->format('N') === '1' : $now->format('j') === '1') && rp_due($s, $tz, true); // صباح يوم الإرسال قبل موعده
    return $s['frequency'] === 'weekly' ? $now->modify($pre ? 'today' : 'next monday')->setTime(RP_HOUR, 0) : $now->modify($pre ? 'today' : 'first day of next month')->setTime(RP_HOUR, 0);
}

/** نتيجة آخر إرسال بكلام مفهوم بدل «test ok=1 fail=0» */
function rp_result_text(string $raw): string
{
    if (!preg_match('/ok=(\d+) fail=(\d+)/', $raw, $m)) return $raw;
    $test = strpos($raw, ' test ') !== false;
    if ((int)$m[2] === 0) return $test ? t('التجربة: أُرسل إلى %s', (int)$m[1]) : t('أُرسل إلى %s', (int)$m[1]);
    return $test ? t('التجربة: أُرسل إلى %s وفشل %s', (int)$m[1], (int)$m[2]) : t('أُرسل إلى %s وفشل %s', (int)$m[1], (int)$m[2]);
}

/** ما يُرسل في التقرير الدوري: full (الافتراضي) أو exec */
/** بصمة إعدادات الإرسال: تكشف حفظًا من صفحة فُتحت قبل تعديل زميل */
function rp_sched_base(int $wid): string { $s = rp_schedule($wid); return md5(json_encode([(string)$s['recipients'], (string)$s['frequency'], $s['frequency'] === 'off' && $s['recipients'] === '' ? '' : (string)$s['lang'], rp_mail_view($wid)])); }

/** الإعدادات المحفوظة للشركة كما يراها العضو: المقيّد بحسابات يرى ما يخص حساباته فقط */
function rp_presets(int $wid): array
{
    $al = acc_allowed(); $me = (int)(current_user()['id'] ?? 0); $adm = can('settings.manage') && $al === null; $o = [];
    foreach ((array)json_decode((string)setting('rp_presets_' . $wid, '[]'), true) as $x) if (is_array($x) && ($al === null || in_array((string)$x['a'], $al, true)))
        $o[] = ['id' => (string)$x['id'], 'n' => (string)$x['n'], 'q' => (string)$x['q'], 'p' => (string)$x['p'], 'f' => (string)$x['f'], 't' => (string)$x['t'], 'a' => (string)$x['a'], 'by' => (string)$x['un'], 'del' => $adm || (int)$x['u'] === $me];
    return $o;
}
/** حفظ إعداد: [نجح، رسالة]. الاسم نفسه من العضو نفسه يُحدَّث، وإعداد الزميل لا يُمس */
function rp_preset_save(int $wid, array $src): array
{
    $n = in_str($src, 'n', 30); $p = in_str($src, 'period', 20); $a = in_str($src, 'a', 80); $q = in_str($src, 'q', 5); $al = acc_allowed(); $u = current_user(); $me = (int)($u['id'] ?? 0);
    if (preg_replace('/[\s\p{C}]+/u', '', $n) === '') return [false, t('اكتب اسمًا للإعداد.')];
    if (!in_array($p, ['this_month', 'this_week', 'last_week', 'last_month', 'custom'], true) || !preg_match('/^[a-zA-Z0-9_\-]*$/', $a) || !in_array($q, ['', 'd7', 'd30', 'q', 'ytd'], true)) return [false, t('تعذّر حفظ هذا الإعداد. حدّث الصفحة وحاول مجددًا.')];
    $f = (string)in_date($src, 'from'); $t = (string)in_date($src, 'to'); if ($p === 'custom' && ($f === '' || $t === '' || $t < $f)) return [false, t('تواريخ الفترة المخصصة غير صحيحة. اخترها من جديد.')];
    if ($al !== null && !in_array($a, $al, true)) return [false, t('هذا الحساب غير متاح لك.')];
    $full = false; setting_json_edit('rp_presets_' . $wid, function (array $l) use ($n, $p, $a, $q, $f, $t, $me, $u, &$full): array {
        $k = array_values(array_filter($l, function ($x) use ($n, $me) { return !((int)$x['u'] === $me && $x['n'] === $n); }));
        if (count($k) >= 30) { $full = true; return $l; }
        array_unshift($k, ['id' => bin2hex(random_bytes(6)), 'n' => $n, 'q' => $q, 'p' => $p, 'f' => $f, 't' => $t, 'a' => $a, 'u' => $me, 'un' => mb_substr((string)($u['name'] ?? ''), 0, 60)]); return $k;
    });
    return $full ? [false, t('وصلت الشركة إلى 30 إعدادًا محفوظًا. احذف إعدادًا أولًا.')] : [true, t('حُفظ الإعداد لكل الشركة.')];
}
function rp_preset_del(int $wid, string $id): array
{
    $ok = false; foreach (rp_presets($wid) as $x) if ($x['id'] === $id) $ok = $x['del'] ? true : null;
    if ($ok === null) return [false, t('يحذف هذا الإعداد منشئه أو مدير الشركة.')]; // المفقود حذفه زميل من قبل: لا شيء يُمنع
    if ($ok) setting_json_edit('rp_presets_' . $wid, function (array $l) use ($id): array { return array_values(array_filter($l, function ($x) use ($id) { return (string)$x['id'] !== $id; })); });
    return [true, t('حُذف الإعداد.')];
}
function rp_mail_view(int $wid): string { return setting('rp_view_' . $wid, '') === 'exec' ? 'exec' : 'full'; }

/** أول يوم في أسبوع الشركة (0 = الأحد): اليوم التالي لعطلتها الأسبوعية. من دولتها، وإلا فمن توقيتها. موعد الإرسال لا يتبعه، ويبقى الاثنين */
function rp_week_start(int $wid): int
{
    static $c = []; if (isset($c[$wid])) return $c[$wid]; $all = countries(); $cc = strtoupper((string)setting('country_' . $wid, ''));
    if (!isset($all[$cc])) { $cc = ''; $tz = rp_tz($wid); foreach ($all as $k => $x) if ($x['tz'] === $tz) { $cc = $k; break; } }
    $d = array_map(function ($x) { return (int)array_search($x, ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], true); }, $cc === '' ? [] : (array)$all[$cc]['weekend']);
    foreach ($d as $x) if (!in_array(($x + 1) % 7, $d, true)) return $c[$wid] = ($x + 1) % 7;
    return $c[$wid] = 1;
}
function rp_week_text(int $wid): string { $n = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')]; $s = rp_week_start($wid); return t('الأسبوع في التقرير من %s إلى %s.', $n[$s], $n[($s + 6) % 7]); }

/** يبعت التقرير لكل المستلمين. بيرجع [عدد اللي اتبعتلهم, عدد اللي فشل] */
function rp_send_report(int $wid, array $recipients, string $kind, string $lang, ?string $view = null): array
{
    $oldLang = $_COOKIE['lang'] ?? null;
    $_COOKIE['lang'] = $lang === 'ar' ? 'ar' : 'en';
    try {
        $per = rp_period($kind, rp_tz($wid), '', '', $wid);
        $R = rp_build($wid, $per);
        // لا نرسل للعملاء تقريرًا بأصفار سببها تعطل الخدمة: نُعدّه فشلًا فيُعاد لاحقًا
        if ($bad = (string)($R['cur']['errors']['all'] ?? $R['cur']['errors']['daily'] ?? '')) { $GLOBALS['rp_last_mail_error'] = $bad; return [0, count($recipients)]; }
        $subject = t('%s: تقرير الأداء %s', $R['ws'], date('d/m/Y', strtotime($per['from'])) . ' - ' . date('d/m/Y', strtotime($per['to'])));
        $html = '<!doctype html><html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            . '<body style="margin:0;padding:16px;background:#F0F4F1"><div style="max-width:720px;margin:0 auto;background:#ffffff;border-radius:12px;padding:20px">'
            . (($view ?? rp_mail_view($wid)) === 'exec' ? rpx_exec($wid, $R, true) : rp_render($R, true)) . '</div></body></html>';
    } finally {
        if ($oldLang === null) unset($_COOKIE['lang']); else $_COOKIE['lang'] = $oldLang;
    }
    // SMTP لو متظبط من إعدادات المنصة، وإلا mail() بتاعة الاستضافة
    $ok = 0; $fail = 0; $GLOBALS['rp_failed'] = [];
    foreach ($recipients as $to) {
        try {
            send_mail($to, $subject, $html, null, $wid);
            $ok++;
        } catch (Throwable $e) { // خطأ غير متوقع مع مستلم لا يوقف الباقين
            $fail++; $GLOBALS['rp_failed'][] = $to;
            $GLOBALS['rp_last_mail_error'] = $e instanceof MailException ? $e->getMessage() : t('حدث خطأ غير متوقع أثناء الإرسال.');
        }
    }
    return [$ok, $fail];
}

function rp_mark_sent(int $wid, string $result, bool $sent): void
{
    try {
        db()->prepare("INSERT INTO report_schedules (workspace_id, last_result, last_sent) VALUES (?, ?, " . ($sent ? 'UTC_TIMESTAMP()' : 'NULL') . ")
            ON DUPLICATE KEY UPDATE last_result = VALUES(last_result)" . ($sent ? ', last_sent = VALUES(last_sent)' : ''))
            ->execute([$wid, mb_substr($result, 0, 250)]);
    } catch (Throwable $t) {
    }
}

/** مفتاح الـ cron السري (بيتعمل مرة واحدة لكل تسطيبة) */
function rp_cron_token(): string
{
    $t = (string)setting('cron_token', '');
    if (strlen($t) < 32) {
        $t = bin2hex(random_bytes(20));
        save_setting('cron_token', $t);
    }
    return $t;
}

/* ---------- الأهداف ---------- */

/** المقاييس: lower = الأقل أحسن */
function rp_goal_metrics(): array
{
    return [
        'impressions' => ['label' => t('مرات الظهور'), 'lower' => false],
        'engagement' => ['label' => t('التفاعل'), 'lower' => false],
        'followers' => ['label' => t('متابعين جداد'), 'lower' => false],
        'posts' => ['label' => t('منشورات اتنشرت'), 'lower' => false],
        'response' => ['label' => t('وقت الرد المعتاد (بالدقائق)'), 'lower' => true],
    ] + (module_enabled('crm') ? ['won' => ['label' => t('صفقات رابحة'), 'lower' => false], 'sales' => ['label' => t('قيمة المبيعات') . (($c = crm_cur()) !== '' ? ' (' . $c . ')' : ''), 'lower' => false], 'leads_new' => ['label' => t('عملاء جدد'), 'lower' => false]] : []);
}
/** مقاييس تُحسب من بيانات العملاء، لا من المنصات */
function rp_goal_crm_keys(): array { return ['won' => 1, 'sales' => 1, 'leads_new' => 1]; }

/** ما يراه هذا المستخدم: أرقام عملاء الشركة وصفقاتها لمدير العملاء، كما في تقارير المبيعات */
function rp_goal_metrics_mine(): array { $m = rp_goal_metrics(); return can('crm.manage') || is_ws_owner() ? $m : array_diff_key($m, rp_goal_crm_keys()); }
function rp_goals(int $wid, string $month): array
{
    $st = db()->prepare("SELECT metric, target, achieved FROM report_goals WHERE workspace_id = ? AND month = ?");
    $st->execute([$wid, $month]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[$r['metric']] = $r;
    return $out;
}

/**
 * حالة هدف: حكم واحد يستعمله الملخص والبطاقات والسجل.
 * $elapsed = الجزء المنقضي من الشهر (0..1) محسوبًا بالساعة. ترجع: soon|nodata|hit|ok|late|miss
 */
function rp_goal_state(bool $lower, float $target, ?float $val, float $elapsed): string
{
    if ($elapsed <= 0) return 'soon';
    if ($val === null || $target <= 0) return 'nodata';
    if ($lower) return $val <= $target ? ($elapsed >= 1 ? 'hit' : 'ok') : ($elapsed >= 1 ? 'miss' : 'late');
    if ($val >= $target) return 'hit';
    if ($elapsed >= 1) return 'miss';
    return $val >= $target * $elapsed * 0.95 ? 'ok' : 'late';
}

/** الأرقام الفعلية لشهر (Y-m) لحد النهارده */
function rp_month_actuals(int $wid, string $month, ?array $only = null): array
{
    // مقاييس العملاء من قاعدة البيانات، ولا تنتظر المنصات ولا تتأثر بتعطلها
    $crm = rp_month_crm($wid, $month); $only = $only === null ? null : array_diff($only, array_keys($crm));
    if ($only === [] || !rp_clients($wid)) return ['values' => ['impressions' => null, 'engagement' => null, 'followers' => null, 'posts' => null, 'response' => null] + $crm, 'errors' => []];
    $r = rp_month_social($wid, $month); $r['values'] += $crm;
    if ($month === (new DateTime('now', new DateTimeZone(rp_tz($wid))))->format('Y-m')) { $k = 'goal.' . $wid . '.' . $month; $ok = array_filter($r['values'], fn($v) => $v !== null); if ($ok) mi_cache_put($k, $ok + (mi_cache_get($k, 3 * 86400) ?: [])); } // ما فشلت قراءته يبقى على آخر رقم سليم. // تقرؤها الرئيسية بلا طلب إلى المنصات
    return $r;
}
/** صفقات رابحة وعملاء جدد (بلا المستورد من ملف) في شهر بتوقيت الشركة. شهر لم يبدأ = بلا رقم */
function rp_month_crm(int $wid, string $month): array
{
    if (!module_enabled('crm')) return [];
    $db = new DateTimeZone(date_default_timezone_get()); $a = new DateTime($month . '-01 00:00:00', new DateTimeZone(rp_tz($wid))); if ($a->getTimestamp() > time()) return ['won' => null, 'sales' => null, 'leads_new' => null];
    $f = (clone $a)->setTimezone($db)->format('Y-m-d H:i:s'); $t = (clone $a)->modify('+1 month')->setTimezone($db)->format('Y-m-d H:i:s');
    try { $q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND created_at >= ? AND created_at < ? AND COALESCE(source, '') <> 'import'"); $q->execute([$wid, $f, $t]); $s = crm_sales($wid, $f, $t); return ['won' => (float)count($s), 'sales' => round((float)array_sum(array_column($s, 2)), 3), 'leads_new' => (float)$q->fetchColumn()]; } catch (Throwable $e) { return ['won' => null, 'sales' => null, 'leads_new' => null]; }
}
function rp_month_social(int $wid, string $month): array
{
    $tz = rp_tz($wid);
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $today = (new DateTime('now', new DateTimeZone($tz)))->format('Y-m-d');
    if ($from > $today) return ['values' => ['impressions' => null, 'engagement' => null, 'followers' => null, 'posts' => null, 'response' => null], 'errors' => []];
    if ($to > $today) $to = $today;
    $R = rp_collect($wid, $from, $to, '', ['daily', 'followers', 'response']);
    if (!empty($R['errors']['all'])) $R['errors'] += array_fill_keys(['daily', 'followers', 'response'], $R['errors']['all']);
    // جزء فشل جلبه = غير معروف (null) لا صفر، حتى لا يظهر الهدف متأخرًا أو يُحفظ رقم ناقص
    $d = empty($R['errors']['daily']); $fo = empty($R['errors']['followers']);
    return [
        'values' => [
            'impressions' => $d ? (float)$R['totals']['impressions'] : null,
            'engagement' => $d ? (float)$R['totals']['engagement'] : null,
            'followers' => $fo ? (float)$R['fol']['gain'] : null,
            'posts' => $d ? (float)$R['totals']['postCount'] : null,
            'response' => $R['resp']['median'] !== null ? round($R['resp']['median'] / 60, 1) : null,
        ],
        'daily' => $d ? $R['daily'] : [], // لرسم المتراكم مقابل خط الهدف
        'errors' => $R['errors'],
    ];
}

/* ---------- التنبيهات ---------- */

function rp_alert_rules(): array
{
    // min/max: حدود مقبولة لكل قاعدة (نزول أكثر من 100% مستحيل، وحد صفر يطلق التنبيه دائمًا)
    return [
        'post_above' => ['label' => t('منشور أداؤه أعلى من المتوسط'), 'unit' => t('% فوق المتوسط'), 'default' => 50, 'min' => 5, 'max' => 10000, 'hint' => t('منشور نُشر في آخر 7 أيام ومرات ظهوره أعلى من متوسط منشورات المنصة نفسها في آخر 30 يومًا بهذه النسبة.')],
        'impressions_drop' => ['label' => t('نزول مرات الظهور'), 'unit' => t('% نزول عن الأسبوع اللي قبله'), 'default' => 30, 'min' => 5, 'max' => 100, 'hint' => t('مقارنة آخر 7 أيام مكتملة بالأيام السبعة التي قبلها.')],
        'follower_drop' => ['label' => t('نقص المتابعين'), 'unit' => t('متابع أو أكتر في أسبوع'), 'default' => 5, 'min' => 1, 'max' => 100000, 'hint' => t('حساب خسر العدد ده من المتابعين أو أكتر في آخر 7 أيام.')],
        'reconnect' => ['label' => t('حساب محتاج إعادة ربط'), 'unit' => '', 'default' => 0, 'min' => 0, 'max' => 0, 'hint' => t('حساب الصلاحية بتاعته انتهت أو اتوقف.')],
        'post_below' => ['label' => t('منشور أداؤه ضعيف'), 'unit' => t('% تحت المتوسط'), 'default' => 50, 'min' => 5, 'max' => 100, 'hint' => t('منشور مضى عليه من يوم إلى 3 أيام وظهوره أقل من متوسط منشورات المنصة نفسها بهذه النسبة. فرصة لتعديله أو دعمه بإعلان.')],
        'post_failed' => ['label' => t('النشر فشل'), 'unit' => '', 'default' => 0, 'min' => 0, 'max' => 0, 'hint' => t('منشور ماتنشرش في آخر يومين، ومعاه السبب والحل المقترح.')],
        'unread_old' => ['label' => t('رسائل مستنية رد'), 'unit' => t('ساعة من غير قراءة'), 'default' => 24, 'min' => 1, 'max' => 720, 'hint' => t('محادثة فيها رسائل مش مقروءة بقالها أكتر من عدد الساعات ده.')],
    ] + (module_enabled('ads') ? adu_rules() : []);
}

/** اسم نوع التنبيه، ومنه تنبيهات المساعد الذكي التي ليست قاعدة قابلة للضبط */
function rp_alert_label(string $rule): string
{
    if ($rule === 'ai_anomaly') return t('ملاحظة من المساعد الذكي');
    return (string)(rp_alert_rules()[$rule]['label'] ?? t('تنبيه أداء'));
}

/** العضو المقيّد بحسابات معينة لا يرى تنبيهات غيرها. تنبيه قديم بلا رقم حساب يُخفى عنه احتياطًا */
function rp_alert_visible(array $d, ?array $allowed): bool
{
    return $allowed === null || in_array((string)($d['acc'] ?? ''), $allowed, true);
}

/** أحدث التنبيهات الظاهرة للمستخدم الحالي، ومعها البيانات مفكوكة في d */
function rp_alerts_list(int $wid, int $limit = 100): array
{
    $al = function_exists('acc_allowed') ? acc_allowed() : null; $ads = can('ads.view') && module_enabled('ads'); // تنبيهات الحملات لمن يرى الحملات
    $st = db()->prepare("SELECT * FROM alerts WHERE workspace_id = ? ORDER BY created_at DESC, id DESC LIMIT " . ($al === null && $ads ? max(1, $limit) : 500));
    $st->execute([$wid]);
    $out = [];
    foreach ($st->fetchAll() as $a) { $a['d'] = json_decode((string)$a['data'], true) ?: []; if (rp_alert_visible($a['d'], $al) && ($ads || strpos((string)$a['rule'], 'ad_') !== 0)) $out[] = $a; }
    return array_slice($out, 0, $limit);
}

function rp_rules_for(int $wid): array
{
    $out = [];
    foreach (rp_alert_rules() as $k => $r) $out[$k] = ['enabled' => empty($r['off']) ? 1 : 0, 'threshold' => (float)$r['default']];
    try {
        $st = db()->prepare("SELECT rule, enabled, threshold FROM alert_rules WHERE workspace_id = ?");
        $st->execute([$wid]);
        foreach ($st->fetchAll() as $r) {
            if (isset($out[$r['rule']])) { $df = rp_alert_rules()[$r['rule']]; $out[$r['rule']] = ['enabled' => (int)$r['enabled'], 'threshold' => max((float)$df['min'], min((float)$df['max'], (float)$r['threshold']))]; }
        }
    } catch (Throwable $t) {
    }
    return $out;
}

function rp_add_alert(int $wid, string $rule, string $fp, array $data): int
{
    $st = db()->prepare("INSERT IGNORE INTO alerts (workspace_id, rule, fingerprint, data, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())");
    $st->execute([$wid, $rule, mb_substr($fp, 0, 190), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    return $st->rowCount() > 0 ? 1 : 0; // تنبيه جديد فعلًا، لا مكرر
}

/**
 * يقيّم قواعد التنبيه لشركة ويسجل الجديد. محدود بمرة كل 15 دقيقة إلا لو $force.
 * بيرجع عدد التنبيهات الجديدة. $errors: أسماء القواعد التي تعذّر فحصها (فلا نقول «لا جديد» والخدمة معطلة).
 */
function rp_evaluate_alerts(int $wid, bool $force = false, ?array &$errors = null): int
{
    $errors = [];
    $key = 'alerts_eval_' . $wid;
    if (!$force && (int)setting($key, 0) > time() - 900) return 0;
    $clients = rp_clients($wid);
    if (!$clients) return 0;
    // الكرون وفتح الصفحة معًا: واحد فقط يفحص
    $lk = 'rp_alerts_' . $wid; $locked = true;
    try { $q = db()->prepare('SELECT GET_LOCK(?, 0)'); $q->execute([$lk]); $locked = (int)$q->fetchColumn() === 1; } catch (Throwable $e) {}
    if (!$locked) return 0;
    try {
        save_setting($key, (string)time());
        $new = 0;
        foreach ($clients as $c) { $rl = rp_rules_for($wid); $new += rp_evaluate_client($wid, $c, $rl, $errors) + adu_evaluate($wid, $c, $rl, $errors, $force && current_user()); }
        if (!$errors) save_setting('alerts_ok_' . $wid, (string)time());
        return $new;
    } finally {
        try { $q = db()->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {}
    }
}

/** ظهور منشور، أو null لو الأرقام لم تصل بعد (صفر من الخدمة يعني غالبًا لم تُزامَن) */
function rp_post_imp(array $p): ?float
{
    $v = (float)($p['analytics']['impressions'] ?? 0);
    return $v > 0 && ($p['syncStatus'] ?? '') !== 'pending' ? $v : null;
}

/** فحص القواعد على اتصال واحد. كل النوافذ أيام كاملة بتوقيت الشركة */
function rp_evaluate_client(int $wid, array $c, array $rules, array &$errors): int
{
    $z = $c['z']; $pid = $c['pid']; $new = 0;
    $now = new DateTime('now', new DateTimeZone(rp_tz($wid)));
    $today = $now->format('Y-m-d');
    $ago = function (int $n) use ($today) { return gmdate('Y-m-d', strtotime($today) - $n * 86400); };
    $week = $now->format('o-W');
    $on = function (string $k) use ($rules) { return !empty($rules[$k]['enabled']); };
    $try = function (array $keys, callable $fn) use (&$errors) {
        [$r, $err] = an_try($fn);
        if ($err !== null) { foreach ($keys as $k) $errors[$k] = $err; return null; }
        return $r;
    };
    $accOf = function (array $p) { return (string)($p['platforms'][0]['accountId']['_id'] ?? (is_string($p['platforms'][0]['accountId'] ?? null) ? $p['platforms'][0]['accountId'] : ($p['accountId'] ?? ''))); };

    if ($on('post_above') || $on('post_below')) {
        $keys = array_values(array_filter(['post_above', 'post_below'], $on));
        // نداء واحد للقاعدتين، وكل منشورات الشهر (حتى 300) لا أول 100
        $posts = $try($keys, function () use ($z, $pid, $today, $ago) {
            $all = [];
            for ($pg = 1; $pg <= 3; $pg++) {
                $r = an_posts($z, ['profileId' => $pid, 'fromDate' => $ago(29), 'toDate' => $today, 'limit' => 100, 'page' => $pg, 'sortBy' => 'date', 'order' => 'desc']);
                foreach ((array)($r['posts'] ?? []) as $p) if (!empty($p['_id'])) $all[(string)$p['_id']] = $p;
                if ($pg >= (int)($r['pagination']['pages'] ?? 1)) break;
            }
            return $all;
        });
        $byPl = [];
        foreach ((array)$posts as $id => $p) if (($v = rp_post_imp($p)) !== null) $byPl[(string)($p['platform'] ?? '')][$id] = [$v, (int)strtotime((string)($p['publishedAt'] ?? ''))];
        foreach ((array)$posts as $id => $p) {
            $pl = (string)($p['platform'] ?? '');
            if (!isset($byPl[$pl][$id])) continue;
            [$v, $ts] = $byPl[$pl][$id];
            if (!$ts) continue;
            $age = time() - $ts;
            // الأساس: منشورات المنصة نفسها دون المنشور نفسه، ومضى عليها 3 أيام فاستقرت أرقامها
            $base = [];
            foreach ($byPl[$pl] as $oid => [$ov, $ots]) if ((string)$oid !== (string)$id && $ots && $ots < time() - 3 * 86400) $base[] = $ov;
            if (count($base) < 3) continue;
            $avg = array_sum($base) / count($base);
            $data = ['imp' => $v, 'text' => mb_substr(trim(an_plain_text((string)($p['content'] ?? ''))), 0, 90), 'url' => an_safe_url($p['platformPostUrl'] ?? ''), 'platform' => $pl, 'acc' => $accOf($p)];
            $up = ($v - $avg) / $avg * 100;
            if ($on('post_above') && $age <= 7 * 86400 && $up >= $rules['post_above']['threshold']) $new += rp_add_alert($wid, 'post_above', 'post_above:' . $id, ['pct' => round($up)] + $data);
            if ($on('post_below') && count($base) >= 5 && $age >= 86400 && $age <= 3 * 86400 && -$up >= $rules['post_below']['threshold']) $new += rp_add_alert($wid, 'post_below', 'post_below:' . $id, ['pct' => round(-$up)] + $data);
        }
    }
    if ($on('post_failed')) {
        $fl = $try(['post_failed'], function () use ($z, $pid) { return $z->request('GET', '/v1/posts', array_filter(['profileId' => $pid, 'status' => 'failed', 'limit' => 50])); });
        foreach ((array)($fl['posts'] ?? []) as $p) {
            $when = (int)strtotime((string)($p['scheduledFor'] ?? $p['updatedAt'] ?? $p['createdAt'] ?? ''));
            if (!$when || $when < time() - 2 * 86400 || empty($p['_id'])) continue;
            $err = ''; $pl0 = '';
            foreach ((array)($p['platforms'] ?? []) as $pl) if (!empty($pl['errorMessage'])) { $err = (string)$pl['errorMessage']; $pl0 = (string)($pl['platform'] ?? ''); break; }
            // الحل المقترح يُحسب وقت العرض بلغة القارئ، لا بلغة من شغّل الفحص
            $new += rp_add_alert($wid, 'post_failed', 'post_failed:' . $p['_id'], ['text' => mb_substr(trim(an_plain_text((string)($p['content'] ?? ''))), 0, 80), 'err' => mb_substr($err, 0, 200), 'platform' => $pl0, 'acc' => $accOf($p)]);
        }
    }
    if ($on('impressions_drop')) {
        // 7 أيام مكتملة (حتى أمس) مقابل 7 قبلها: إدخال اليوم الناقص كان يضخّم النزول كل صباح
        $sums = $try(['impressions_drop'], function () use ($z, $pid, $ago) {
            $sum = function ($from, $to) use ($z, $pid) { $s = 0; foreach (an_daily_metrics($z, ['profileId' => $pid, 'fromDate' => $from, 'toDate' => $to]) as $row) $s += (float)($row['metrics']['impressions'] ?? 0); return $s; };
            return [$sum($ago(7), $ago(1)), $sum($ago(14), $ago(8))];
        });
        if ($sums && $sums[1] >= 100) {
            $drop = ($sums[1] - $sums[0]) / $sums[1] * 100;
            if ($drop >= $rules['impressions_drop']['threshold']) $new += rp_add_alert($wid, 'impressions_drop', 'impressions_drop:' . $c['id'] . ':' . $week, ['pct' => round($drop), 'cur' => $sums[0], 'prev' => $sums[1]]);
        }
    }
    if ($on('follower_drop')) {
        $f = $try(['follower_drop'], function () use ($z, $pid, $ago, $today) { return an_follower_stats($z, ['profileId' => $pid, 'fromDate' => $ago(7), 'toDate' => $today, 'granularity' => 'daily']); });
        foreach ((array)($f['accounts'] ?? []) as $a) {
            $g = (float)($a['growth'] ?? 0);
            if ($g < 0 && -$g >= $rules['follower_drop']['threshold']) $new += rp_add_alert($wid, 'follower_drop', 'follower_drop:' . ($a['_id'] ?? '') . ':' . $week, ['n' => -$g, 'name' => rp_acc_name($a), 'platform' => (string)($a['platform'] ?? ''), 'acc' => (string)($a['_id'] ?? '')]);
        }
    }
    if ($on('reconnect')) {
        $accs = $try(['reconnect'], function () use ($z, $pid) { return $z->request('GET', '/v1/accounts', array_filter(['profileId' => $pid]))['accounts'] ?? []; });
        if (is_array($accs) && !Zernio::$lastStale) ach_record((int)$wid, $accs);
        foreach ((array)$accs as $a) {
            if (!empty($a['needsReconnection']) || (isset($a['isActive']) && !$a['isActive'])) $new += rp_add_alert($wid, 'reconnect', 'reconnect:' . ($a['_id'] ?? '') . ':' . $week, ['name' => rp_acc_name($a), 'platform' => (string)($a['platform'] ?? ''), 'acc' => (string)($a['_id'] ?? '')]);
        }
    }
    if ($on('unread_old')) {
        $limit = time() - $rules['unread_old']['threshold'] * 3600;
        $convs = $try(['unread_old'], function () use ($z, $pid) { // حتى 3 صفحات: الأقدم (وهو المقصود) كان خارج أول 50
            $all = []; $cur = null;
            for ($i = 0; $i < 3; $i++) {
                $r = $z->conversations(array_filter(['limit' => 50, 'profileId' => $pid, 'cursor' => $cur]));
                $all = array_merge($all, (array)($r['data'] ?? []));
                $cur = !empty($r['pagination']['hasMore']) ? ($r['pagination']['nextCursor'] ?? null) : null;
                if (!$cur) break;
            }
            return $all;
        });
        foreach ((array)$convs as $conv) {
            $ut = (int)strtotime((string)($conv['updatedTime'] ?? ''));
            if (empty($conv['unreadCount']) || !$ut || $ut >= $limit || empty($conv['id'])) continue;
            $new += rp_add_alert($wid, 'unread_old', 'unread_old:' . $conv['id'] . ':' . $ut, ['name' => (string)(($conv['participantName'] ?? '') ?: ($conv['participantUsername'] ?? '')), 'n' => (int)$conv['unreadCount'], 'since' => $ut, 'platform' => (string)($conv['platform'] ?? ''), 'acc' => (string)($conv['accountId'] ?? '')]);
        }
    }
    return $new;
}

/** نص التنبيه بلغة المستخدم */
function rp_alert_text(string $rule, array $d): string
{
    switch ($rule) {
        case 'ad_cost_up': case 'ad_ctr_drop': case 'ad_no_result': case 'ad_rejected': return adu_text($rule, $d);
        case 'ai_anomaly':
            return (string)($d['title'] ?? '') . ((string)($d['detail'] ?? '') !== '' ? ' - ' . $d['detail'] : '');
        case 'post_above':
            return t('منشور على %s أداؤه أعلى من المتوسط بـ %s%% (%s مرة ظهور): %s', platform_label((string)($d['platform'] ?? '')), (int)($d['pct'] ?? 0), an_num($d['imp'] ?? 0), (string)($d['text'] ?? ''));
        case 'post_below':
            return t('منشور على %s ظهوره أقل من المتوسط بـ %s%% (%s مرة ظهور): %s', platform_label((string)($d['platform'] ?? '')), (int)($d['pct'] ?? 0), an_num($d['imp'] ?? 0), (string)($d['text'] ?? ''));
        case 'post_failed':
            $hint = ($d['err'] ?? '') !== '' && function_exists('ps_fail_hint') ? ps_fail_hint((string)$d['err']) : (string)($d['hint'] ?? '');
            return t('منشور ماتنشرش: %s', (string)($d['text'] ?? '') !== '' ? (string)$d['text'] : t('(منشور بدون نص)')) . (($d['err'] ?? '') !== '' ? ' - ' . $d['err'] : '') . ($hint !== '' ? ' - ' . t('الحل المقترح: %s', $hint) : '');
        case 'impressions_drop':
            return t('مرات الظهور نزلت %s%% في آخر 7 أيام (%s بدل %s).', (int)($d['pct'] ?? 0), an_num($d['cur'] ?? 0), an_num($d['prev'] ?? 0));
        case 'follower_drop':
            return t('الحساب %s (%s) خسر %s متابع في آخر 7 أيام.', (string)($d['name'] ?? ''), platform_label((string)($d['platform'] ?? '')), an_num($d['n'] ?? 0));
        case 'reconnect':
            return t('الحساب %s (%s) محتاج يتربط تاني.', (string)($d['name'] ?? ''), platform_label((string)($d['platform'] ?? '')));
        case 'unread_old':
            // المدة تُحسب وقت القراءة: الرقم المخزَّن كان يبقى «24 ساعة» بعد أسبوع
            $h = isset($d['since']) ? (int)floor((time() - (int)$d['since']) / 3600) : (int)($d['hours'] ?? 0);
            return t('رسائل غير مقروءة من %s (العدد: %s)، بانتظار الرد منذ %s.', (string)($d['name'] ?? '') !== '' ? (string)$d['name'] : t('عميل بلا اسم'), (int)($d['n'] ?? 0), an_duration($h * 3600.0));
    }
    return $rule;
}

/** عدد التنبيهات اللي لسه ما اتشافتش (لجرس التنبيهات في الهيدر) */
function alerts_unseen_count(int $workspaceId, bool $fresh = false): int
{
    static $cache = [];
    if ($fresh) unset($cache[$workspaceId]);
    if (!isset($cache[$workspaceId])) {
        try {
            $al = function_exists('acc_allowed') && (int)ws('id') === $workspaceId ? acc_allowed() : null;
            if ($al === null && ((int)ws('id') !== $workspaceId || can('ads.view') && module_enabled('ads'))) {
                $st = db()->prepare("SELECT COUNT(*) FROM alerts WHERE workspace_id = ? AND seen = 0");
                $st->execute([$workspaceId]);
                $cache[$workspaceId] = (int)$st->fetchColumn();
            } else { // نفس ما تعرضه الصفحة لهذا العضو، وإلا بقي الرقم على الجرس بلا تنبيه يفسّره
                $cache[$workspaceId] = count(array_filter(rp_alerts_list($workspaceId), function ($a) { return !(int)$a['seen']; }));
            }
        } catch (Throwable $t) {
            $cache[$workspaceId] = 0; // الجدول لسه ما اتعملش
        }
    }
    return $cache[$workspaceId];
}
