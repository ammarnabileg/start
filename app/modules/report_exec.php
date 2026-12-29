<?php
/**
 * تقرير الإدارة في صفحة واحدة، وسبب التغيّر حسب المنصة ونوع المحتوى، ومقارنة حسابين أو فترتين.
 * قراءة فقط: الأرقام نفسها التي يعرضها التقرير الكامل.
 */
function rpx_type(string $k): string { return ['image' => t('صور'), 'video' => t('فيديو'), 'reel' => t('ريلز'), 'reels' => t('ريلز'), 'story' => t('ستوري'), 'carousel' => t('ألبوم صور'), 'album' => t('ألبوم صور'), 'gif' => t('صورة متحركة'), 'text' => t('نص'), '' => t('نص')][strtolower($k)] ?? $k; }
function rpx_dir(string $s): string { return '<bdi dir="' . (preg_match('/\p{Arabic}/u', $s) ? 'rtl' : 'ltr') . '">' . e($s) . '</bdi>'; }
function rpx_signed(float $v): string { return ($v > 0 ? '+' : ($v < 0 ? '-' : '')) . an_num(abs($v)); }

/** فرق مرات الظهور موزعًا على مجموعات. الأكبر أثرًا في اتجاه التغيّر العام أولًا */
function rpx_split(array $cur, array $prev): array
{
    $o = []; foreach ($cur + $prev as $k => $_) $o[] = ['k' => (string)$k, 'cur' => (float)($cur[$k] ?? 0), 'prev' => (float)($prev[$k] ?? 0), 'd' => (float)($cur[$k] ?? 0) - (float)($prev[$k] ?? 0)];
    $dir = array_sum(array_column($o, 'd')) < 0 ? 1 : -1;
    usort($o, function ($a, $b) use ($dir) { return ($a['d'] <=> $b['d']) * $dir; });
    return $o;
}

/** لماذا تغيّرت مرات الظهور؟ null = لا مقارنة ممكنة */
function rpx_why(int $wid, array $R): ?array
{
    $c = $R['per']['cmp'] ?? null; $acc = $R['acc']; if (!$c) return null;
    $same = $c['from'] === $R['per']['from'] && $c['to'] === $R['per']['to']; $samP = $c['pfrom'] === $R['per']['pfrom'] && $c['pto'] === $R['per']['pto'];
    $a = $same ? $R['cur'] : rp_collect($wid, $c['from'], $c['to'], $acc, ['daily']); $b = $samP ? $R['prev'] : rp_collect($wid, $c['pfrom'], $c['pto'], $acc, ['daily']);
    if (!empty($a['errors']['daily']) || !empty($b['errors']['daily']) || !empty($a['errors']['all']) || !empty($b['errors']['all'])) return null;
    $im = function (array $x) { return array_map(function ($m) { return (float)($m['impressions'] ?? 0); }, (array)($x['pf'] ?? [])); };
    $w = ['cur' => (float)$a['totals']['impressions'], 'prev' => (float)$b['totals']['impressions'], 'posts' => [(int)$a['totals']['postCount'], (int)$b['totals']['postCount']], 'pf' => rpx_split($im($a), $im($b)), 'ty' => [], 'cut' => false, 'rg' => $c];
    $ty = []; $clients = rp_clients($wid); $ci = null; if ($acc !== '') foreach (rp_accounts($wid) as $x) if ((string)($x['_id'] ?? '') === $acc) $ci = $x['_ci'];
    foreach ([[$c['from'], $c['to']], [$c['pfrom'], $c['pto']]] as $i => $rg) {
        $ty[$i] = [];
        foreach ($clients as $n => $cl) {
            if ($ci !== null && $n !== $ci) continue;
            [$p, $err] = an_try(function () use ($cl, $acc, $rg) { return an_posts($cl['z'], ['profileId' => $cl['pid'], 'accountId' => $acc ?: null, 'fromDate' => $rg[0], 'toDate' => $rg[1], 'limit' => 100, 'page' => 1, 'sortBy' => 'date', 'order' => 'desc']); });
            if ($err) return $w; // المنصات تكفي بلا الأنواع
            if (count((array)($p['posts'] ?? [])) >= 100) $w['cut'] = true;
            foreach ((array)($p['posts'] ?? []) as $x) { $k = rpx_type((string)($x['mediaType'] ?? '')); $ty[$i][$k] = ($ty[$i][$k] ?? 0) + (float)($x['analytics']['impressions'] ?? 0); }
        }
    }
    $w['ty'] = rpx_split($ty[0], $ty[1]); return $w;
}

/** جملة أو جملتان بالأرقام، بلا تخمين */
function rpx_why_text(array $w): string
{
    $d = $w['cur'] - $w['prev']; if ($w['prev'] <= 0) return $w['cur'] > 0 ? t('لا مرات ظهور في الفترة السابقة لنقارن بها.') : '';
    $pc = $d / $w['prev'] * 100; if (abs($pc) < 5) return t('مرات الظهور قريبة من الفترة السابقة (%s).', "\u{2066}" . ($pc > 0 ? '+' : '') . number_format($pc, 1) . "%\u{2069}");
    $s = $d < 0 ? t('انخفضت مرات الظهور %s.', number_format(abs($pc), 0) . '%') : t('زادت مرات الظهور %s.', number_format($pc, 0) . '%');
    $top = $w['pf'][0] ?? null;
    if ($top && ($d < 0) === ($top['d'] < 0) && $top['d'] != 0.0 && count($w['pf']) > 1) $s .= ' ' . t('أكبر أثر من %s (%s).', platform_label($top['k']), "\u{2066}" . rpx_signed($top['d']) . "\u{2069}");
    if ($w['posts'][0] !== $w['posts'][1]) $s .= ' ' . t('نُشر %s منشورًا مقابل %s في الفترة السابقة.', $w['posts'][0], $w['posts'][1]);
    return $s;
}

function rpx_why_table(string $head, array $rows, callable $name, string $note = ''): string
{
    if (!$rows) return ''; $max = max(1, max(array_map(function ($r) { return abs($r['d']); }, $rows)));
    $td = 'padding:5px 6px;border-bottom:1px solid #F0F4F1;'; $al = is_rtl() ? 'right' : 'left';
    $o = '<table aria-label="' . e(t('ما الذي تغيّر ومن أين') . ': ' . $head) . '" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12px"><tr style="font-size:11px;color:#5C6862"><th scope="col" style="' . $td . 'text-align:' . $al . '">' . e($head) . '</th><th scope="col" style="' . $td . '">' . e(t('الفترة الحالية')) . '</th><th scope="col" style="' . $td . '">' . e(t('الفترة السابقة')) . '</th><th scope="col" colspan="2" style="' . $td . 'text-align:' . $al . '">' . e(t('الفرق')) . '</th></tr>';
    foreach (array_slice($rows, 0, 5) as $r) $o .= '<tr><td style="' . $td . 'font-weight:600">' . e($name($r['k'])) . '</td><td style="' . $td . 'text-align:center">' . rpx_dir(an_num($r['cur'])) . '</td><td style="' . $td . 'text-align:center">' . rpx_dir(an_num($r['prev'])) . '</td><td style="' . $td . 'white-space:nowrap">' . rpx_dir(rpx_signed($r['d'])) . '</td><td style="' . $td . 'width:22%"><div style="height:8px;border-radius:4px;width:' . (int)round(abs($r['d']) / $max * 100) . '%;background:' . ($r['d'] < 0 ? '#dc2626' : '#078248') . '"></div></td></tr>';
    return $o . '</table>' . ($note !== '' ? '<div style="font-size:10px;color:#5C6862;margin:3px 0 8px">' . $note . '</div>' : '');
}

/** عملاء جدد وصفقات رابحة في أي مدى بتوقيت الشركة */
function rpx_crm(int $wid, string $from, string $to, bool $email = false): ?array
{
    if (!module_enabled('crm') || (!$email && !can('crm.view'))) return null; // البريد الدوري يعمل بلا عضو، ومحتواه لا يختاره إلا من يملك crm.view
    $db = new DateTimeZone(date_default_timezone_get()); $z = new DateTimeZone(rp_tz($wid));
    $f = (new DateTime($from, $z))->setTimezone($db)->format('Y-m-d H:i:s'); $t = (new DateTime($to, $z))->modify('+1 day')->setTimezone($db)->format('Y-m-d H:i:s');
    try { $q = db()->prepare("SELECT COALESCE(SUM(created_at >= ? AND created_at < ? AND COALESCE(source, '') <> 'import'), 0) n FROM crm_leads WHERE workspace_id = ?"); $q->execute([$f, $t, $wid]); return ['n' => (int)$q->fetchColumn(), 'w' => count(crm_sales($wid, $f, $t))]; }
    catch (Throwable $e) { return null; }
}

function rpx_head(string $ws, string $title, string $line, string $sub = ''): string
{
    $rtl = is_rtl();
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-bottom:2px solid #081510;margin-bottom:12px"><tr><td style="padding-bottom:8px"><div role="heading" aria-level="1" style="font-size:21px;font-weight:800">' . e($ws) . '</div><div style="font-size:14px;color:#2C3A33">' . e($title) . '</div></td>'
        . '<td style="padding-bottom:8px;text-align:' . ($rtl ? 'left' : 'right') . ';font-size:12px;color:#424E48;vertical-align:bottom"><div>' . $line . '</div>' . $sub . '</td></tr></table>';
}
function rpx_wrap(string $h): string { return '<div dir="' . (is_rtl() ? 'rtl' : 'ltr') . '" style="font-family:\'Segoe UI\',Tahoma,Arial,sans-serif;color:#081510;font-size:13px;line-height:1.5;text-align:' . (is_rtl() ? 'right' : 'left') . '">' . $h . '</div>'; }
function rpx_h2(string $k, string $s): string { return '<h2 data-sec="' . $k . '" style="font-size:14px;font-weight:700;color:#081510;margin:14px 0 6px;page-break-after:avoid">' . e($s) . '</h2>'; }
function rpx_cells(array $cells, int $per): string
{
    $o = '<table role="presentation" width="100%" cellpadding="0" cellspacing="6" style="border-collapse:separate;table-layout:fixed"><tr>';
    foreach ($cells as $i => $c) $o .= ($i && $i % $per === 0 ? '</tr><tr>' : '') . '<td style="border:1px solid #DDE5E0;border-radius:10px;padding:9px 11px;vertical-align:top"><div style="font-size:11px;color:#5C6862">' . e($c[0]) . '</div><div style="font-size:18px;font-size:clamp(14px,4vw,19px);font-weight:800;overflow-wrap:anywhere">' . rpx_dir($c[1]) . '</div><div style="font-size:11px">' . $c[2] . '</div></td>';
    return $o . '</tr></table>';
}

/** تقرير الإدارة: صفحة A4 واحدة */
function rpx_exec(int $wid, array $R, bool $email = false): string
{
    $per = $R['per']; $cur = $R['cur']; $prev = $R['prev']; $cmp = $per['cmp']; $d = function ($x) { return date('d/m/Y', strtotime($x)); };
    $h = rpx_head($R['ws'], $per['kind'] === 'last_month' ? t('ملخص الإدارة الشهري') : t('ملخص الإدارة'), rpx_dir($d($per['from']) . ' - ' . $d($per['to'])), ($cmp ? '<div>' . e(t('مقارنة بـ')) . ' ' . rpx_dir($d($cmp['pfrom']) . ' - ' . $d($cmp['pto'])) . '</div>' : '') . (($ln = rp_len_note($per)) !== '' ? '<div style="font-size:11px">' . e($ln) . '</div>' : '') . (!empty($R['accName']) ? '<div>' . e(t('الحساب: %s', $R['accName'])) . '</div>' : ''));
    if (!empty($cur['errors']['all'])) return rpx_wrap($h . '<p>' . e((string)$cur['errors']['all']) . '</p>');
    $er = $cur['errors']; $na = t('مش متاح'); $ct = $cur['totals'];
    if ($er) $h .= '<p style="font-size:12px;color:#991b1b;margin:0 0 8px">' . e(t('بعض الأرقام لم تصل من المنصات، وتظهر أدناه «غير متاح».')) . '</p>';
    $cc = $cmp ? an_sum_range($cur['daily'], $cmp['from'], $cmp['to']) : $ct; $pt = $cmp ? an_sum_range($prev['daily'], $cmp['pfrom'], $cmp['pto']) : $prev['totals'];
    $okD = $cmp && empty($prev['errors']['daily']); $dl = !empty($er['daily']);
    $k = [];
    foreach (['impressions' => t('مرات الظهور'), 'reach' => t('الوصول'), 'engagement' => t('التفاعل'), 'postCount' => t('منشورات اتنشرت')] as $m => $l) $k[] = [$l, $dl ? $na : an_num($ct[$m]), $dl ? '' : rp_pct_badge((float)$cc[$m], (float)$pt[$m], false, $okD)];
    $k[] = [t('متابعين جداد'), !empty($er['followers']) ? $na : rpx_signed((float)$cur['fol']['gain']), !empty($er['followers']) ? '' : rp_pct_badge((float)$cur['fol']['gain'], (float)$prev['fol']['gain'], false, $cmp && !$cmp['partial'] && empty($prev['errors']['followers']))];
    if ($R['acc'] === '') $k[] = [t('وقت الرد المعتاد'), !empty($er['response']) ? $na : an_duration($cur['resp']['median']), $cur['resp']['median'] !== null && $prev['resp']['median'] !== null ? rp_pct_badge((float)$cur['resp']['median'], (float)$prev['resp']['median'], true) : ($cur['resp']['median'] === null && empty($er['response']) ? '<span style="color:#5C6862">' . e(t('لا رسائل كافية')) . '</span>' : '')];
    $h .= rpx_cells($k, 3);

    $w = rpx_why($wid, $R); $wt = $w ? rpx_why_text($w) : '';
    if ($wt !== '') {
        $h .= rpx_h2('why', t('ما الذي تغيّر ومن أين')) . '<p style="margin:0 0 6px">' . e($wt) . '</p>';
        $dr = function (string $a, string $b): string { return rpx_dir(date('d/m/Y', strtotime($a)) . ' - ' . date('d/m/Y', strtotime($b))); }; $rg = '<br>' . str_replace(['{a}', '{b}'], [$dr($w['rg']['from'], $w['rg']['to']), $dr($w['rg']['pfrom'], $w['rg']['pto'])], e(t('المدى: %s مقابل %s', '{a}', '{b}')));
        $t1 = rpx_why_table(t('المنصة'), $w['pf'], 'platform_label', e(t('المصدر: مجموع خدمة النشر لكل المنشورات التي نُشرت في الفترة، وهو أساس إجمالي التقرير.')) . $rg);
        $t2 = rpx_why_table(t('نوع المحتوى'), $w['ty'], 'strval', e(t('المصدر: قائمة المنشورات التي نُشرت في الفترة، حتى أحدث 100 منشور لكل ربط. قد يختلف مجموعها عن جدول المنصات.')) . ($w['cut'] ? ' ' . e(t('وصلت إحدى الفترتين إلى هذا الحد، فبعض منشوراتها غير محسوب هنا.')) : '') . $rg);
        $h .= $email ? $t1 . $t2 : '<div style="display:flex;flex-wrap:wrap;gap:4px 16px"><div style="flex:1 1 290px;min-width:0">' . $t1 . '</div><div style="flex:1 1 290px;min-width:0">' . $t2 . '</div></div>';
        $h .= '<div style="font-size:10px;color:#5C6862">' . e(t('الأرقام مرات ظهور.')) . '</div>';
    } elseif (!$w && $cmp) $h .= rpx_h2('why', t('ما الذي تغيّر ومن أين')) . '<p style="margin:0 0 6px;color:#5C6862">' . e(t('تعذّرت المقارنة لأن أرقام إحدى الفترتين لم تصل.')) . '</p>';

    $mon = $R['acc'] === '' && in_array($per['kind'], ['last_month', 'this_month'], true) ? substr($per['from'], 0, 7) : '';
    if ($mon !== '' && ($gs = array_intersect_key(rp_goals($wid, $mon), $gm = $email ? rp_goal_metrics() : rp_goal_metrics_mine()))) {
        $crm = rp_month_crm($wid, $mon); $v = ['impressions' => $dl ? null : $ct['impressions'], 'engagement' => $dl ? null : $ct['engagement'], 'posts' => $dl ? null : $ct['postCount'], 'followers' => !empty($er['followers']) ? null : $cur['fol']['gain'], 'response' => $cur['resp']['median'] === null ? null : round($cur['resp']['median'] / 60, 1)] + $crm;
        $el = $per['kind'] === 'last_month' ? 1.0 : max(0.0001, min(0.9999, ((int)substr($per['to'], 8) - 0.5) / (int)date('t', strtotime($per['from']))));
        $nm = ['soon' => [t('لم يبدأ بعد'), '#5C6862'], 'nodata' => [t('لا توجد بيانات'), '#5C6862'], 'hit' => [t('تحقّق'), '#15803d'], 'ok' => [t('على المسار'), '#15803d'], 'late' => [t('متأخر'), '#b45309'], 'miss' => [t('لم يتحقق'), '#dc2626']];
        $h .= rpx_h2('goals', t('أهداف الشهر')) . '<table aria-label="' . e(t('أهداف الشهر')) . '" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12px">';
        foreach ($gs as $m => $g) { $x = $v[$m] ?? null; $s = $nm[rp_goal_state($gm[$m]['lower'], (float)$g['target'], $x === null ? null : (float)$x, $el)]; $f = function ($n) use ($m) { return $n === null ? '-' : ($m === 'response' ? an_duration((float)$n * 60) : an_num($n)); };
            $h .= '<tr><td style="padding:4px 6px;border-bottom:1px solid #F0F4F1;font-weight:600">' . e($gm[$m]['label']) . '</td><td style="padding:4px 6px;border-bottom:1px solid #F0F4F1">' . e(t($gm[$m]['lower'] ? '%s، والهدف أقل من %s' : '%s من %s', $f($x), $f((float)$g['target']))) . '</td><td style="padding:4px 6px;border-bottom:1px solid #F0F4F1;font-weight:700;color:' . $s[1] . '">' . e($s[0]) . '</td></tr>'; }
        $h .= '</table>';
    }

    $s = $R['acc'] === '' ? rpx_crm($wid, $per['from'], $per['to'], $email) : null; $c2 = [];
    if ($s) { $sp = $cmp && !$cmp['partial'] ? rpx_crm($wid, $cmp['pfrom'], $cmp['pto'], $email) : null; $c2[] = [t('عملاء جدد'), an_num($s['n']), $sp ? rp_pct_badge($s['n'], $sp['n']) : '']; $c2[] = [t('صفقات رابحة'), an_num($s['w']), $sp ? rp_pct_badge($s['w'], $sp['w']) : '']; }
    if (!empty($R['ads']['tot'])) foreach (array_slice($R['ads']['tot'], 0, 2, true) as $cu => $tt) { $pp = !empty($R['ads']['known']) ? ($R['ads']['prev'][$cu] ?? null) : null; $c2[] = [t('الصرف') . ' · ' . t('الإعلانات'), ads_money($tt['spend'], $cu ?: null), $pp && $pp['spend'] ? rp_pct_badge($tt['spend'], $pp['spend']) : '']; }
    if ($c2) $h .= rpx_h2('sales', t('المبيعات والإعلانات')) . rpx_cells($c2, 4);

    if ($cur['top']) {
        $h .= rpx_h2('top', t('أفضل المنشورات')) . '<ol style="margin:0;padding-inline-start:20px;font-size:12px">';
        foreach (array_slice($cur['top'], 0, 3) as $p) { $an = (array)($p['analytics'] ?? []); $tx = mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/\{hashtag\|\\\\?#\|([^}]*)\}/u', '#$1', (string)($p['content'] ?? '')))), 0, 80);
            $h .= '<li style="margin-bottom:3px"><bdi>' . e($tx !== '' ? $tx : t('(منشور بدون نص)')) . '</bdi> <span style="color:#5C6862">' . e(platform_label((string)($p['platform'] ?? '')) . ' · ' . t('%s ظهور، %s تفاعل', an_num($an['impressions'] ?? 0), an_num(an_engagement($an)))) . '</span></li>'; }
        $h .= '</ol>';
    }
    return rpx_wrap($h . '<div style="margin-top:12px;padding-top:6px;border-top:1px solid #DDE5E0;font-size:10px;color:#5C6862">' . e(t('اتعمل في %s · التواريخ بتوقيت %s', rp_fmt($R['generated'], $R['tz'], 'd/m/Y h:i A'), $R['tz'])) . '</div>');
}

/* ---------- مقارنة حسابين أو فترتين ---------- */

/** طرفان: [الحساب، من، إلى، الاسم] */
function rpx_compare(int $wid, array $A, array $B): string
{
    $S = []; $d = function ($x) { return date('d/m/Y', strtotime($x)); };
    foreach ([$A, $B] as $i => $x) { $S[$i] = rp_collect($wid, $x['from'], $x['to'], $x['acc'], ['daily', 'followers']); $S[$i]['len'] = (int)round((strtotime($x['to']) - strtotime($x['from'])) / 86400) + 1; }
    $sr = $A['from'] === $B['from'] && $A['to'] === $B['to']; $nm = [];
    foreach ([$A, $B] as $i => $x) $nm[$i] = $A['acc'] === $B['acc'] ? $d($x['from']) . ' - ' . $d($x['to']) : $x['name'];
    $h = rpx_head(rp_ws_name($wid), $A['acc'] === $B['acc'] ? t('مقارنة فترتين') . ($A['acc'] !== '' ? ': ' . $A['name'] : '') : t('مقارنة حسابين'), $sr ? rpx_dir($d($A['from']) . ' - ' . $d($A['to'])) : '');
    if (!$sr && $A['acc'] !== $B['acc']) foreach ([$A, $B] as $x) $h .= '<div style="font-size:12px;color:#424E48">' . e($x['name']) . ': ' . rpx_dir($d($x['from']) . ' - ' . $d($x['to'])) . '</div>';
    foreach ($S as $i => $x) if (!empty($x['errors'])) $h .= '<p style="font-size:12px;color:#991b1b;margin:0 0 6px">' . e($nm[$i] . ': ' . (string)reset($x['errors'])) . '</p>';
    $avg = $S[0]['len'] !== $S[1]['len']; $today = (new DateTime('now', new DateTimeZone(rp_tz($wid))))->format('Y-m-d');
    $td = 'padding:8px;border-bottom:1px solid #F0F4F1;';
    $h .= '<table aria-label="' . e($A['acc'] === $B['acc'] ? t('مقارنة فترتين') : t('مقارنة حسابين')) . '" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px"><tr style="font-size:12px;color:#424E48"><th scope="col" style="' . $td . 'text-align:' . (is_rtl() ? 'right' : 'left') . '">' . e(t('المقياس')) . '</th>';
    foreach ([0, 1] as $i) $h .= '<th scope="col" style="' . $td . '"><span aria-hidden="true" style="display:inline-block;width:10px;height:10px;border-radius:3px;background:' . ['#078248', '#2a78d6'][$i] . '"></span> <bdi>' . e($nm[$i]) . '</bdi></th>';
    $h .= '<th scope="col" style="' . $td . '">' . e(t('الفرق')) . '</th></tr>';
    $row = function (string $l, ?float $a, ?float $b, string $u = '') use (&$h, $td) {
        $f = function (?float $v) use ($u) { return $v === null ? '-' : ($u === '%' ? number_format($v, 2) . '%' : ($u === '~' ? (abs($v) >= 100 ? an_num(round($v)) : number_format($v, 1)) : an_num($v))); };
        $df = $a === null || $b === null ? '-' : ($u === '%' ? ($a - $b > 0 ? '+' : '') . number_format($a - $b, 2) : (($c = an_change($a, $b)) === null ? '-' : ($c > 0 ? '+' : '') . number_format($c, 1) . '%'));
        $h .= '<tr><td style="' . $td . 'font-weight:600">' . e($l) . '</td><td style="' . $td . 'text-align:center">' . rpx_dir($f($a)) . '</td><td style="' . $td . 'text-align:center">' . rpx_dir($f($b)) . '</td><td style="' . $td . 'text-align:center">' . rpx_dir($df) . ($u === '%' && $df !== '-' ? ' ' . e(t('نقطة')) : '') . '</td></tr>';
    };
    $v = function (int $i, string $m) use ($S): ?float { return !empty($S[$i]['errors']['daily']) || !empty($S[$i]['errors']['all']) ? null : (float)$S[$i]['totals'][$m]; };
    foreach (['impressions' => t('مرات الظهور'), 'reach' => t('الوصول'), 'engagement' => t('التفاعل'), 'postCount' => t('منشورات اتنشرت')] as $m => $l) {
        $row($l, $v(0, $m), $v(1, $m));
        if ($avg && $m !== 'postCount') $row(t('%s في اليوم', $l), $v(0, $m) === null ? null : $v(0, $m) / $S[0]['len'], $v(1, $m) === null ? null : $v(1, $m) / $S[1]['len'], '~');
    }
    $row(t('معدل التفاعل'), $v(0, 'rate'), $v(1, 'rate'), '%');
    $fo = function (int $i) use ($S): ?float { return !empty($S[$i]['errors']['followers']) || !empty($S[$i]['errors']['all']) || !$S[$i]['fol']['accounts'] ? null : (float)$S[$i]['fol']['gain']; };
    $row(t('متابعين جداد'), $fo(0), $fo(1));
    $h .= '</table>' . ($avg ? '<p style="font-size:11px;color:#5C6862">' . e(t('الفترتان مختلفتان في الطول (%s و%s يومًا)، فقارن بمتوسط اليوم لا بالمجموع.', $S[0]['len'], $S[1]['len'])) . '</p>' : '') . ($A['to'] === $today || $B['to'] === $today ? '<p style="font-size:11px;color:#5C6862">' . e(t('اليوم الجاري لم يكتمل بعد.')) . '</p>' : '');
    $L = []; foreach ([$A, $B] as $i => $x) $L[$i] = array_map(function ($q) use ($S, $i) { return (float)($S[$i]['daily'][$q]['impressions'] ?? 0); }, an_date_list($x['from'], $x['to']));
    if (max(array_merge([0], ...$L)) > 0 && max(count($L[0]), count($L[1])) > 1) $h .= rpx_h2('daily', t('مرات الظهور يوم بيوم')) . rpx_lines($L, $nm);
    return rpx_wrap($h);
}

function rpx_lines(array $L, array $nm): string
{
    $W = 680; $H = 170; $p = 34; $mx = max(1, max(array_merge(...$L))); $n = max(count($L[0]), count($L[1])); $x = function ($i) use ($W, $p, $n) { return round($p + $i * ($W - $p - 8) / max(1, $n - 1), 1); }; $y = function ($v) use ($H, $mx) { return round($H - $v / $mx * ($H - 12), 1); };
    $s = '<svg viewBox="0 0 ' . $W . ' ' . ($H + 18) . '" width="100%" role="img" aria-label="' . e(t('مرات الظهور يوم بيوم') . ': ' . implode(' / ', $nm)) . '" style="display:block;direction:ltr">';
    foreach ([0, 0.5, 1] as $g) $s .= '<line x1="' . $p . '" x2="' . $W . '" y1="' . $y($mx * $g) . '" y2="' . $y($mx * $g) . '" stroke="#DDE5E0"/><text x="0" y="' . ($y($mx * $g) + 3) . '" font-size="9" fill="#5C6862">' . e(an_num($mx * $g)) . '</text>';
    foreach ([1, 0] as $i) { $s .= '<polyline fill="none" stroke="' . ['#078248', '#2a78d6'][$i] . '" stroke-width="2" stroke-linejoin="round" points="' . implode(' ', array_map(function ($k) use ($L, $i, $x, $y) { return $x($k) . ',' . $y($L[$i][$k]); }, array_keys($L[$i]))) . '"/>'; foreach ($L[$i] as $k => $v) $s .= '<circle cx="' . $x($k) . '" cy="' . $y($v) . '" r="6" fill="transparent"><title>' . e($nm[$i] . ' · ' . t('اليوم %s', $k + 1) . ': ' . an_num($v)) . '</title></circle>'; }
    for ($k = 0; $k < $n; $k += max(1, (int)ceil($n / 10))) $s .= '<text x="' . $x($k) . '" y="' . ($H + 13) . '" font-size="9" fill="#5C6862" text-anchor="middle">' . ($k + 1) . '</text>';
    return $s . '</svg><div style="font-size:10px;color:#5C6862">' . e(t('المحور الأفقي: رقم اليوم داخل كل فترة.')) . '</div>';
}

/** المتراكم يومًا بيوم مقابل خط الهدف (صفحة الأهداف) */
function rpx_goal_line(array $daily, string $month, float $target, string $m, string $label): string
{
    $n = (int)date('t', strtotime($month . '-01')); $last = min($n, (int)(max(array_merge([0], array_map(function ($d) use ($month) { return strpos($d, $month) === 0 ? (int)substr($d, 8) : 0; }, array_keys($daily)))))); if ($last < 2 || $target <= 0) return '';
    $c = []; $s = 0.0; for ($i = 1; $i <= $last; $i++) { $r = (array)($daily[$month . sprintf('-%02d', $i)] ?? []); $s += $m === 'engagement' ? an_engagement($r) : (float)($r[$m === 'posts' ? 'postCount' : $m] ?? 0); $c[$i] = $s; }
    $W = 560; $H = 110; $mx = max($target, $s, 1); $x = function ($i) use ($W, $n) { return round(4 + ($i - 1) * ($W - 8) / max(1, $n - 1), 1); }; $y = function ($v) use ($H, $mx) { return round($H - 4 - $v / $mx * ($H - 18), 1); };
    $o = '<figure class="glx-line"><svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e(t('%s: المتراكم يومًا بيوم مقابل الهدف', $label)) . '"><line x1="4" x2="' . ($W - 4) . '" y1="' . ($H - 4) . '" y2="' . ($H - 4) . '" class="ax"/><line x1="' . $x(1) . '" y1="' . $y($target / $n) . '" x2="' . $x($n) . '" y2="' . $y($target) . '" class="tg"/>';
    $o .= '<polyline class="ac" points="' . implode(' ', array_map(function ($i) use ($c, $x, $y) { return $x($i) . ',' . $y($c[$i]); }, array_keys($c))) . '"/><circle class="pt" cx="' . $x($last) . '" cy="' . $y($s) . '" r="4"/>';
    foreach ($c as $i => $v) $o .= '<rect x="' . ($x($i) - 9) . '" y="0" width="18" height="' . $H . '" fill="transparent"><title>' . e(sprintf('%02d/%s', $i, substr($month, 5)) . ' · ' . an_num($v) . ' · ' . t('خط الهدف: %s', an_num(round($target / $n * $i)))) . '</title></rect>';
    return $o . '</svg><figcaption><span><i class="ac"></i>' . e(t('المتراكم')) . '</span><span><i class="tg"></i>' . e(t('خط الهدف')) . '</span></figcaption></figure>';
}
